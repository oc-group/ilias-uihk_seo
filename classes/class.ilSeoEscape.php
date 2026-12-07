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

class ilSeoEscape
{
    /**
     * @param string $value
     * @return string
     */
    public static function html(string $value): string
    {
        return str_replace(
            ["{", "}"],
            ["&#123;", "&#125;"],
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")
        );
    }

    /**
     * @param string $value
     * @return string
     */
    public static function inertText(string $value): string
    {
        return str_replace(["<", ">", "\"", "'"], "", $value);
    }
}
