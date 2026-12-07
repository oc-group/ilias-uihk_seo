<?php

/**
 * This file is part of Seo UI Plugin for ILIAS,
 * developed by OC Open Consulting to enable
 * SEO functionalities in ILIAS.
 *
 * @author Vincenzo Padula <vincenzo@oc-group.eu>
 * @copyright 2026 OC Open Consulting SB Srl
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

final class ilSeoSettings
{
    /** @var string ilSetting module every key below is stored under */
    public const MODULE = "plugin_" . ilSeoPlugin::PLUGIN_ID;

    /** @var string site name published in the og:site_name tag */
    private const KEY_WEB_TITLE = "web_title";

    /** @var string JSON object: {"default": string, "secondary": string[]} */
    private const KEY_LANGUAGES = "seo_langs";

    /** @var ilSetting */
    private ilSetting $store;

    /**
     * ilSetting caches per module, so repeated construction costs no query.
     *
     * @return void
     */
    public function __construct()
    {
        $this->store = new ilSetting(self::MODULE);
    }

    /**
     * A stored "" bypasses ilSetting's default, so it is treated as unset.
     *
     * @return string
     */
    public function getWebTitle(): string
    {
        return $this->getString(self::KEY_WEB_TITLE, ILIAS_HTTP_PATH);
    }

    /**
     * @param string $web_title
     * @return void
     */
    public function setWebTitle(string $web_title): void
    {
        $this->setString(self::KEY_WEB_TITLE, $web_title);
    }

    /**
     * Not validated: ilSeoLanguage::getDefaultLang() does that.
     *
     * @return string
     */
    public function getDefaultLang(): string
    {
        $default = $this->languages()["default"] ?? "";

        return is_string($default) ? $default : "";
    }

    /** @return string[] */
    public function getSecondaryLangs(): array
    {
        $secondary = $this->languages()["secondary"] ?? [];
        if (!is_array($secondary)) {
            return [];
        }

        return array_values(array_filter($secondary, "is_string"));
    }

    /**
     * @param string $default
     * @param string[] $secondary
     * @return void
     */
    public function setLanguages(string $default, array $secondary): void
    {
        $config = [
            "default" => $default,
            "secondary" => array_values($secondary),
        ];

        $this->setString(self::KEY_LANGUAGES, json_encode($config) ?: "{}");
    }

    /** @return array<string, mixed> */
    private function languages(): array
    {
        $decoded = json_decode($this->getString(self::KEY_LANGUAGES, "{}"), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param string $key
     * @param string $default
     * @return string
     */
    private function getString(string $key, string $default): string
    {
        return (string) $this->store->get($key, $default);
    }

    /**
     * @param string $key
     * @param string $value
     * @return void
     */
    private function setString(string $key, string $value): void
    {
        $this->store->set($key, $value);
    }
}
