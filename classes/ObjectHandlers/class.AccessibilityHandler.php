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

namespace ilSeo\ObjectHandlers;

/** Core exempts only the ilStartUpGUI link shape from the login redirect. */
class AccessibilityHandler extends AbstractSpecialPageHandler
{
    /** @var string reserved permalink for the accessibility control concept page */
    private const PERMALINK = "accessibility/";

    /**
     * @return string
     */
    public function getPermalink(): string
    {
        return self::PERMALINK;
    }

    /**
     * @param string $type
     * @return bool
     */
    public function isType(string $type): bool
    {
        return $type === "accessibility";
    }

    /**
     * Case-insensitive, like ilCtrl.
     *
     * @param string $base_class
     * @param string $cmd_class
     * @return bool
     */
    public function isBaseClass(string $base_class, string $cmd_class = ""): bool
    {
        $gui_class = strtolower(\ilAccessibilityControlConceptGUI::class);
        $base_class = strtolower($base_class);

        return $base_class === $gui_class
            || ($base_class === strtolower(\ilStartUpGUI::class) && strtolower($cmd_class) === $gui_class);
    }

    /**
     * @return void
     */
    public function prepareEarlyDispatch(): void
    {
        $_GET["baseClass"] = \ilStartUpGUI::class;
        $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
            \ilStartUpGUI::class,
            \ilAccessibilityControlConceptGUI::class,
        ]);
        $_GET["cmdClass"] = strtolower(\ilAccessibilityControlConceptGUI::class);
        unset($_GET["cmd"]);
    }
}
