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

/** "impr" is ILIAS's own goto prefix for the imprint. */
class ImprintHandler extends AbstractSpecialPageHandler
{
    private const PERMALINK = "legal-notice/";

    public function getPermalink(): string
    {
        return self::PERMALINK;
    }

    public function isType(string $type): bool
    {
        return $type === "impr";
    }

    public function isBaseClass(string $base_class, string $cmd_class = ""): bool
    {
        return $base_class === \ilImprintGUI::class;
    }

    public function prepareEarlyDispatch(): void
    {
        $_GET["baseClass"] = \ilImprintGUI::class;
        $_GET["cmd"] = "preview";
    }
}
