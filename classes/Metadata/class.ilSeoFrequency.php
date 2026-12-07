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

/** A KS Select throws on a value outside its options, so every screen must offer this same set. */
class ilSeoFrequency
{
    /** @var string value a row falls back to when it holds nothing usable */
    public const DEFAULT_VALUE = "monthly";

    /** @var string[] the whole vocabulary, in sitemaps.org's own order */
    public const VALUES = ["always", "hourly", "daily", "weekly", "monthly", "yearly", "never"];

    /**
     * @param string $frequency stored frequency value
     * @return string
     */
    public static function normalize(string $frequency): string
    {
        $value = strtolower(trim($frequency));

        return in_array($value, self::VALUES, true) ? $value : self::DEFAULT_VALUE;
    }

    /**
     * @param string $frequency stored frequency value
     * @return string
     */
    public static function langKey(string $frequency): string
    {
        return "frequency_" . self::normalize($frequency);
    }

    /**
     * @param ilSeoPlugin $plugin
     * @return array<string,string>
     */
    public static function options(ilSeoPlugin $plugin): array
    {
        $options = [];

        foreach (self::VALUES as $value) {
            $options[$value] = $plugin->txt(self::langKey($value));
        }

        return $options;
    }
}
