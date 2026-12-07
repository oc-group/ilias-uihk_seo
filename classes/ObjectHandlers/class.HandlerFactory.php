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

class HandlerFactory
{
    /** @var class-string<AbstractSpecialPageHandler>[] every ref_id-less "special page" handler */
    private const SPECIAL_PAGES = [
        AccessibilityHandler::class,
        ImprintHandler::class,
    ];

    /**
     * @param string $obj_type
     * @return AbstractHandler
     */
    public static function forType(string $obj_type): AbstractHandler
    {
        return match ($obj_type) {
            "accessibility" => new AccessibilityHandler($obj_type),
            "blog" => new BlogHandler($obj_type),
            "dcl" => new DataCollectionHandler($obj_type),
            "frm" => new ForumHandler($obj_type),
            "htlm" => new HtlmHandler($obj_type),
            "impr" => new ImprintHandler($obj_type),
            "lm" => new LearningModuleHandler($obj_type),
            "wiki" => new WikiHandler($obj_type),
            default => new AbstractHandler($obj_type),
        };
    }

    /**
     * Safe before initILIAS(): no DIC or DB access.
     *
     * @param string $base_class
     * @param string $cmd_class
     * @return AbstractSpecialPageHandler|null
     */
    public static function forBaseClass(string $base_class, string $cmd_class = ""): ?AbstractSpecialPageHandler
    {
        foreach (self::SPECIAL_PAGES as $class) {
            $handler = new $class("");
            if ($handler->isBaseClass($base_class, $cmd_class)) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * Safe before initILIAS(): no DIC or DB access.
     *
     * @param string $page
     * @return AbstractSpecialPageHandler|null
     */
    public static function forPermalink(string $page): ?AbstractSpecialPageHandler
    {
        foreach (self::SPECIAL_PAGES as $class) {
            $handler = new $class("");
            if ($handler->getPermalink() === $page) {
                return $handler;
            }
        }

        return null;
    }

    /** @return string[] */
    public static function getReservedPermalinks(): array
    {
        $permalinks = [];
        foreach (self::SPECIAL_PAGES as $class) {
            $permalinks[] = (new $class(""))->getPermalink();
        }

        return $permalinks;
    }
}
