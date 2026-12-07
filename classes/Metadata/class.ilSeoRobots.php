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

/** Always compare whole tokens: "nofollow" contains "follow". */
class ilSeoRobots
{
    public const DEFAULT_VALUE = "index,follow";

    /** @return string[] */
    public static function tokens(string $robots): array
    {
        $tokens = array_map(
            fn (string $token): string => strtolower(trim($token)),
            explode(",", $robots)
        );

        return array_values(array_filter($tokens, fn (string $token): bool => $token !== ""));
    }

    public static function hasToken(string $robots, string $token): bool
    {
        return in_array(strtolower(trim($token)), self::tokens($robots), true);
    }

    /**
     * Only an explicit "nofollow" stops link equity.
     * @api External contract: do not change the signature.
     */
    public static function follows(string $robots): bool
    {
        return !self::hasToken($robots, "nofollow");
    }

    /**
     * Canonical order and spelling, safe to write back.
     * @return array{0:string,1:string}
     */
    public static function directives(string $robots): array
    {
        return [
            self::hasToken($robots, "noindex") ? "noindex" : "index",
            self::follows($robots) ? "follow" : "nofollow",
        ];
    }

    /** @api External contract: do not change the signature. */
    public static function langKey(string $robots): string
    {
        [$index, $follow] = self::directives($robots);

        return "robots_{$index}_{$follow}";
    }
}
