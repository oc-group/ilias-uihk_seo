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

/**
 * The ILIAS accessibility control concept page has no ref_id and no goto
 * target. Core links to it by ilCtrl, either below the start-up GUI
 * (baseClass=ilStartUpGUI, cmdClass=ilAccessibilityControlConceptGUI, the
 * shape the login page uses) or as a base class of its own, and exempts only
 * the first shape from the login redirect of an installation without public
 * section. This handler holds the reserved permalink and answers it with the
 * first shape, so the page is served to anonymous visitors either way.
 * "accessibility" is a pseudo-type: no ILIAS object type carries that id
 * (the administration object is "accs").
 */
class AccessibilityHandler extends AbstractSpecialPageHandler
{
    /** @var string reserved permalink for the accessibility control concept page */
    private const PERMALINK = "accessibility/";

    /**
     * The accessibility page's reserved permalink.
     * @return string
     */
    public function getPermalink(): string
    {
        return self::PERMALINK;
    }

    /**
     * Detect the page via its pseudo-type string, e.g. the target prefix
     * parsed in ilSeoUIHookGUI::gotoHook() or ilSeoLinkTargetResolver.
     * @param string $type
     * @return bool
     */
    public function isType(string $type): bool
    {
        return $type === "accessibility";
    }

    /**
     * Detect the page in a request or link: its own base class, or the
     * start-up GUI base class with the control concept GUI as command class.
     * Both comparisons ignore case, since ilCtrl does and the links carry the
     * lower-case spelling.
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
     * Populate the GET superglobal for the early, pre-initILIAS short-circuit:
     * the start-up GUI with the control concept GUI as command class, the
     * shape core exempts from the login redirect.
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
