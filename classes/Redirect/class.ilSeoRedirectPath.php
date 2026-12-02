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

/**
 * The string rules of the redirect list: how a source address is normalised,
 * which keys a request is looked up under, when a prefix covers a path and what
 * a destination may look like.
 *
 * No DB and no DIC, so go.php can call it before ILIAS is initialised.
 *
 * A source is a path starting with "/", lowercase, without a trailing slash
 * ("/" alone is the root), optionally followed by "?" and a query string.
 * A source ending in "*" is a prefix rule and is stored without the star.
 */
final class ilSeoRedirectPath
{
    /** @var string match type: the path equals the source */
    public const MATCH_EXACT = "exact";

    /** @var string match type: the path equals the source or lies below it */
    public const MATCH_PREFIX = "prefix";

    /** @var int[] the HTTP codes an entry may answer with */
    public const CODES = [301, 302, 410];

    /** @var int characters a stored source may hold */
    public const MAX_SOURCE_LENGTH = 255;

    /** @var int characters a stored destination may hold */
    public const MAX_DESTINATION_LENGTH = 1000;

    /** @var int characters a stored note may hold */
    public const MAX_NOTE_LENGTH = 255;

    /**
     * A source as the list stores it.
     * @param string $raw what the administrator typed or the CSV holds
     * @return array{source: string, match: string}|null null when it is not a
     *     usable source
     */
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

    /**
     * A path in the shape sources are stored in. A request path arrives already
     * decoded and is passed here as it is.
     * @param string $path
     * @return string|null null for invalid UTF-8 and for dot segments
     */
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

    /**
     * A query string in the shape sources are stored in: decoded, lowercase,
     * without empty pairs, "key=" read as "key".
     * @param string $query
     * @return string
     */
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
     * The exact-match keys of a request, most specific first: the path with
     * the visitor's query string, then the path alone.
     * @param string $page the requested path as go.php holds it
     * @param string $query the visitor's query string, rewrite pair removed
     * @return string[] empty when the path cannot be a source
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

    /**
     * The path part of a stored source.
     * @param string $source
     * @return string
     */
    public static function pathOf(string $source): string
    {
        return explode("?", $source, 2)[0];
    }

    /**
     * Whether a prefix rule answers a path: the path is the prefix itself or
     * lies below it, never just a longer last segment ("/page" does not cover
     * "/pages").
     * @param string $prefix a stored prefix, without trailing slash
     * @param string $path a normalised path
     * @return bool
     */
    public static function prefixCovers(string $prefix, string $path): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . "/");
    }

    /**
     * Whether a destination is a local path or an absolute http(s) address
     * without credentials.
     * @param string $destination
     * @return bool
     */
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

    /**
     * The source key a destination would be looked up under, when it points
     * into this installation; null for another host.
     * @param string $destination a valid destination
     * @param string $http_path the installation's base address
     * @return string|null
     */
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
