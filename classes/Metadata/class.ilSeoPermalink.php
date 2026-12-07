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

use ilSeo\ObjectHandlers\HandlerFactory;

/** Hand-written transliteration table: ext-intl and ext-iconv are not required by ILIAS. */
class ilSeoPermalink
{
    /** @var string shape of a valid permalink: one or more "/"-terminated segments, each starting with a letter or digit */
    public const PERMALINK_REGEXP = "/^([a-z0-9][a-z0-9-]*\/)+$/s";

    /** @var string[] first segments owned by ILIAS core ("go": short links, "data": file delivery); no permalink may start with one */
    public const RESERVED_FIRST_SEGMENTS = ["go", "data"];

    /** @var string[] addresses of the plugin's own error pages (the web server template points its 404 handler at 404/; 410/ is kept for the same family): reserved exactly, not as a subtree, since only the page itself is the plugin's */
    public const RESERVED_PERMALINKS = ["404/", "410/"];

    /** @var string regexp character class a normalized permalink may contain; clientRules() ships it to the browser too */
    public const ALLOWED_CHARS = "a-z0-9/";

    /** @var string what a run outside ALLOWED_CHARS collapses into; shared with the client side like ALLOWED_CHARS */
    public const SEPARATOR = "-";

    /** @var array<string,string> diacritic and digraph Latin letters mapped to the plain ASCII a URL reader expects */
    private const TRANSLITERATIONS = [
        "À" => "A", "Á" => "A", "Â" => "A", "Ã" => "A", "Ā" => "A", "Ă" => "A", "Ą" => "A",
        "à" => "a", "á" => "a", "â" => "a", "ã" => "a", "ā" => "a", "ă" => "a", "ą" => "a",
        "Ä" => "Ae", "ä" => "ae", "Å" => "Aa", "å" => "aa", "Æ" => "Ae", "æ" => "ae",
        "Ç" => "C", "Ć" => "C", "Ĉ" => "C", "Ċ" => "C", "Č" => "C",
        "ç" => "c", "ć" => "c", "ĉ" => "c", "ċ" => "c", "č" => "c",
        "Ð" => "D", "Đ" => "D", "Ď" => "D", "ð" => "d", "đ" => "d", "ď" => "d",
        "È" => "E", "É" => "E", "Ê" => "E", "Ë" => "E", "Ē" => "E", "Ĕ" => "E", "Ė" => "E", "Ę" => "E", "Ě" => "E",
        "è" => "e", "é" => "e", "ê" => "e", "ë" => "e", "ē" => "e", "ĕ" => "e", "ė" => "e", "ę" => "e", "ě" => "e",
        "Ĝ" => "G", "Ğ" => "G", "Ġ" => "G", "Ģ" => "G", "ĝ" => "g", "ğ" => "g", "ġ" => "g", "ģ" => "g",
        "Ĥ" => "H", "Ħ" => "H", "ĥ" => "h", "ħ" => "h",
        "Ì" => "I", "Í" => "I", "Î" => "I", "Ï" => "I", "Ĩ" => "I", "Ī" => "I", "Ĭ" => "I", "Į" => "I", "İ" => "I",
        "ì" => "i", "í" => "i", "î" => "i", "ï" => "i", "ĩ" => "i", "ī" => "i", "ĭ" => "i", "į" => "i", "ı" => "i",
        "Ĵ" => "J", "ĵ" => "j", "Ķ" => "K", "ķ" => "k",
        "Ĺ" => "L", "Ļ" => "L", "Ľ" => "L", "Ŀ" => "L", "Ł" => "L",
        "ĺ" => "l", "ļ" => "l", "ľ" => "l", "ŀ" => "l", "ł" => "l",
        "Ñ" => "N", "Ń" => "N", "Ņ" => "N", "Ň" => "N", "Ŋ" => "N",
        "ñ" => "n", "ń" => "n", "ņ" => "n", "ň" => "n", "ŋ" => "n",
        "Ò" => "O", "Ó" => "O", "Ô" => "O", "Õ" => "O", "Ō" => "O", "Ŏ" => "O", "Ő" => "O",
        "ò" => "o", "ó" => "o", "ô" => "o", "õ" => "o", "ō" => "o", "ŏ" => "o", "ő" => "o",
        "Ö" => "Oe", "ö" => "oe", "Ø" => "Oe", "ø" => "oe", "Œ" => "Oe", "œ" => "oe",
        "Ŕ" => "R", "Ŗ" => "R", "Ř" => "R", "ŕ" => "r", "ŗ" => "r", "ř" => "r",
        "Ś" => "S", "Ŝ" => "S", "Ş" => "S", "Š" => "S", "Ș" => "S",
        "ś" => "s", "ŝ" => "s", "ş" => "s", "š" => "s", "ș" => "s",
        "Ţ" => "T", "Ť" => "T", "Ŧ" => "T", "Ț" => "T", "ţ" => "t", "ť" => "t", "ŧ" => "t", "ț" => "t",
        "Ù" => "U", "Ú" => "U", "Û" => "U", "Ũ" => "U", "Ū" => "U", "Ŭ" => "U", "Ů" => "U", "Ű" => "U", "Ų" => "U",
        "ù" => "u", "ú" => "u", "û" => "u", "ũ" => "u", "ū" => "u", "ŭ" => "u", "ů" => "u", "ű" => "u", "ų" => "u",
        "Ü" => "Ue", "ü" => "ue",
        "Ŵ" => "W", "ŵ" => "w", "Ý" => "Y", "Ŷ" => "Y", "Ÿ" => "Y", "ý" => "y", "ŷ" => "y", "ÿ" => "y",
        "Ź" => "Z", "Ż" => "Z", "Ž" => "Z", "ź" => "z", "ż" => "z", "ž" => "z",
        "Þ" => "Th", "þ" => "th", "ß" => "ss", "ẞ" => "Ss",
    ];

    /**
     * "" is valid only for the homepage row.
     *
     * @param string $permalink
     * @param bool $is_homepage whether this permalink belongs to the row marked
     *     as homepage
     * @return bool
     */
    public static function isValid(string $permalink, bool $is_homepage = false): bool
    {
        if ($is_homepage) {
            return $permalink === "";
        }

        return $permalink !== "" && preg_match(self::PERMALINK_REGEXP, $permalink) === 1;
    }

    /**
     * Disallowed characters become separators, not removed, so words stay readable. Idempotent.
     *
     * @param string $raw
     * @return string
     */
    public static function normalize(string $raw): string
    {
        $permalink = strtr(trim($raw), self::TRANSLITERATIONS);
        $permalink = mb_strtolower($permalink, "UTF-8");
        $permalink = preg_replace("#[^" . self::ALLOWED_CHARS . "]+#", self::SEPARATOR, $permalink) ?? $permalink;

        // Per segment; empty segments drop out, collapsing "//" and outer slashes.
        $segments = [];
        foreach (explode("/", $permalink) as $segment) {
            $segment = trim($segment, self::SEPARATOR);
            if ($segment !== "") {
                $segments[] = $segment;
            }
        }

        return $segments === [] ? "" : implode("/", $segments) . "/";
    }

    /**
     * @param string $permalink
     * @return bool
     */
    public static function isReserved(string $permalink): bool
    {
        $first = explode("/", $permalink, 2)[0];

        return in_array($permalink, HandlerFactory::getReservedPermalinks(), true)
            || in_array($permalink, self::RESERVED_PERMALINKS, true)
            || in_array(strtolower($first), self::RESERVED_FIRST_SEGMENTS, true);
    }

    /**
     * null when invalid, reserved or shadowed by a shortlink: every emitter goes through here.
     *
     * @param array<string,mixed>|null $row a data row, null when there is none
     * @return string|null the permalink without a leading slash, "" for the
     *     homepage
     */
    public static function outgoing(?array $row): ?string
    {
        global $DIC;

        if ($row === null) {
            return null;
        }

        $permalink = (string) $row["permalink"];
        if (!self::isValid($permalink, $permalink === "") || self::isReserved($permalink)) {
            return null;
        }

        return (new ilSeoShortlinks($DIC->database()))->isShadowed($permalink) ? null : $permalink;
    }

    /**
     * Rules shipped to seo-permalink.js so it holds no copy; normalize() stays the authority.
     *
     * @return array{transliterations: array<string,string>, allowed: string,
     *     separator: string}
     */
    public static function clientRules(): array
    {
        return [
            "transliterations" => self::TRANSLITERATIONS,
            "allowed" => self::ALLOWED_CHARS,
            "separator" => self::SEPARATOR,
        ];
    }
}
