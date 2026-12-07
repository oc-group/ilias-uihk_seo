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

/** No DB or DIC: go.php calls this before ILIAS is initialised. */
final class ilSeoRedirectPath
{
    public const MATCH_EXACT = "exact";

    public const MATCH_PREFIX = "prefix";

    /** @var int[] */
    public const CODES = [301, 302, 410];

    public const MAX_SOURCE_LENGTH = 255;

    public const MAX_DESTINATION_LENGTH = 1000;

    public const MAX_NOTE_LENGTH = 255;

    /** @return array{source: string, match: string}|null */
    public static function normalizeSource(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === "" || $raw[0] !== "/" || preg_match("/[\\x00-\\x20\\x7f#\\\\]/", $raw) === 1) {
            return null;
        }

        $match = self::MATCH_EXACT;
        if (str_ends_with($raw, "*")) {
            $match = self::MATCH_PREFIX;
            $raw = substr($raw, 0, -1);
        }

        $parts = explode("?", $raw, 2);
        $path = self::normalizePath(rawurldecode($parts[0]));
        if ($path === null || ($match === self::MATCH_PREFIX && isset($parts[1]))) {
            return null;
        }

        $query = isset($parts[1]) ? self::normalizeQuery($parts[1]) : "";

        return [
            "source" => $query === "" ? $path : $path . "?" . $query,
            "match" => $match,
        ];
    }

    /** Request paths arrive already decoded. */
    public static function normalizePath(string $path): ?string
    {
        if (!mb_check_encoding($path, "UTF-8")) {
            return null;
        }

        $path = mb_strtolower("/" . ltrim($path, "/"), "UTF-8");
        $path = preg_replace("#/{2,}#", "/", $path) ?? $path;
        foreach (explode("/", $path) as $segment) {
            if ($segment === "." || $segment === "..") {
                return null;
            }
        }

        return $path === "/" ? "/" : rtrim($path, "/");
    }

    public static function normalizeQuery(string $query): string
    {
        $pairs = [];
        foreach (explode("&", ltrim($query, "?")) as $pair) {
            $pair = rtrim(mb_strtolower(urldecode($pair), "UTF-8"), "=");
            if ($pair !== "") {
                $pairs[] = $pair;
            }
        }

        return implode("&", $pairs);
    }

    /**
     * Most specific first.
     * @return string[]
     */
    public static function requestKeys(string $page, string $query): array
    {
        $path = self::normalizePath($page);
        if ($path === null) {
            return [];
        }

        $query = self::normalizeQuery($query);

        return $query === "" ? [$path] : [$path . "?" . $query, $path];
    }

    public static function pathOf(string $source): string
    {
        return explode("?", $source, 2)[0];
    }

    /** "/page" does not cover "/pages". */
    public static function prefixCovers(string $prefix, string $path): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . "/");
    }

    public static function isValidDestination(string $destination): bool
    {
        if (
            $destination === ""
            || mb_strlen($destination, "UTF-8") > self::MAX_DESTINATION_LENGTH
            || preg_match("/[\\x00-\\x20\\x7f\\\\]/", $destination) === 1
        ) {
            return false;
        }

        if ($destination[0] === "/") {
            return !str_starts_with($destination, "//");
        }

        $parts = parse_url($destination);
        $slashes = strpos($destination, "//");
        if ($parts === false || $slashes === false) {
            return false;
        }

        $authority = explode("/", substr($destination, $slashes + 2), 2)[0];

        return in_array(strtolower($parts["scheme"] ?? ""), ["http", "https"], true)
            && ($parts["host"] ?? "") !== ""
            && !str_contains($authority, "@");
    }

    public static function destinationKey(string $destination, string $http_path): ?string
    {
        if ($destination[0] !== "/") {
            $own = parse_url(rtrim($http_path, "/"));
            $target = parse_url($destination);
            $same_host = strtolower($target["host"] ?? "") === strtolower($own["host"] ?? "")
                && ($target["port"] ?? null) === ($own["port"] ?? null);
            if (!$same_host) {
                return null;
            }

            $destination = substr($target["path"] ?? "/", strlen($own["path"] ?? ""))
                . (isset($target["query"]) ? "?" . $target["query"] : "");
            $destination = "/" . ltrim($destination, "/");
        }

        $parts = explode("?", $destination, 2);
        $path = self::normalizePath(rawurldecode($parts[0]));
        if ($path === null) {
            return null;
        }

        $query = self::normalizeQuery($parts[1] ?? "");

        return $query === "" ? $path : $path . "?" . $query;
    }
}
