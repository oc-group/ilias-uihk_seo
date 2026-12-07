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

class ilSeoLanguage
{
    /**
     * Also reached from go.php before initILIAS() has registered "lng".
     *
     * @return string
     */
    public static function getDefaultLang(): string
    {
        global $DIC;

        $default = (new ilSeoSettings())->getDefaultLang();

        if ($default !== "" && in_array($default, ilLanguage::_getInstalledLanguages(), true)) {
            return $default;
        }

        if (isset($DIC["lng"])) {
            return $DIC->language()->getDefaultLanguage();
        }

        return self::resolveSiteDefaultLangWithoutLng();
    }

    /**
     * Mirrors ilLanguage::__construct(): client ini default, overridden by the "language" setting.
     *
     * @return string
     */
    private static function resolveSiteDefaultLangWithoutLng(): string
    {
        global $DIC;

        if (!isset($DIC["ilDB"])) {
            return "-";
        }

        $default = "en";

        $ilias_ini = new ilIniFile("./ilias.ini.php");
        $ilias_ini->read();
        $web_dir = $ilias_ini->readVariable("clients", "path");
        $default_client_id = $ilias_ini->readVariable("clients", "default");

        $client_ini = new ilIniFile("./{$web_dir}/{$default_client_id}/client.ini.php");
        $client_ini->read();
        $ini_default = (string) $client_ini->readVariable("language", "default");
        if ($ini_default !== "") {
            $default = $ini_default;
        }

        $setting = new ilSetting();
        $setting_default = (string) $setting->get("language", "");
        if ($setting_default !== "") {
            $default = $setting_default;
        }

        return $default;
    }

    /**
     * "-" marks the default-language row. DB-facing only, never shown to users.
     *
     * @param string $lang
     * @return string
     */
    public static function toDbLang(string $lang): string
    {
        return $lang === self::getDefaultLang() ? "-" : $lang;
    }
}
