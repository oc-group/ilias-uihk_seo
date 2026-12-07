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

/** One session slot, never consumed on read; every successful save clears it. */
class ilSeoPendingHomepage
{
    /** @var string ilSession key; one slot for the whole session, see class docblock */
    private const SESSION_KEY = "seo_pending_homepage";

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang stored-row language, "-" for the default-language row
     * @param string $title
     * @param string $description
     * @param string $robots
     * @param int $priority
     * @param string $frequency
     * @param string $return_url where both the confirm and the cancel action
     *     lead back to
     * @return void
     */
    public static function stash(
        int $ref_id,
        int $secondary_id,
        string $lang,
        string $title,
        string $description,
        string $robots,
        int $priority,
        string $frequency,
        string $return_url
    ): void {
        ilSession::set(self::SESSION_KEY, [
            "ref_id" => $ref_id,
            "secondary_id" => $secondary_id,
            "lang" => $lang,
            "title" => $title,
            "description" => $description,
            "robots" => $robots,
            "priority" => $priority,
            "frequency" => $frequency,
            "return_url" => $return_url,
        ]);
    }

    /** @return array<string,mixed>|null */
    public static function peek(): ?array
    {
        $pending = ilSession::get(self::SESSION_KEY);

        return is_array($pending) ? $pending : null;
    }

    /**
     * Only the exact row, so a draft never leaks into another page's form.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return array<string,mixed>|null
     */
    public static function peekFor(int $ref_id, int $secondary_id, string $lang): ?array
    {
        $pending = self::peek();
        if ($pending === null) {
            return null;
        }

        $matches = (int) ($pending["ref_id"] ?? null) === $ref_id
            && (int) ($pending["secondary_id"] ?? null) === $secondary_id
            && (string) ($pending["lang"] ?? null) === $lang;

        return $matches ? $pending : null;
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return bool
     */
    public static function isPendingFor(int $ref_id, int $secondary_id, string $lang): bool
    {
        return self::peekFor($ref_id, $secondary_id, $lang) !== null;
    }

    /**
     * @return void
     */
    public static function clear(): void
    {
        ilSession::clear(self::SESSION_KEY);
    }

    /**
     * Called after every successful save, so a stale draft cannot resurface.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return void
     */
    public static function clearIfMatches(int $ref_id, int $secondary_id, string $lang): void
    {
        if (self::peekFor($ref_id, $secondary_id, $lang) !== null) {
            self::clear();
        }
    }

    /**
     * @param array<string,mixed>|null $seo_data the row as stored, null when
     *     there is none
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return array<string,mixed>|null
     */
    public static function mergeIntoSeoData(?array $seo_data, int $ref_id, int $secondary_id, string $lang): ?array
    {
        $pending = self::peekFor($ref_id, $secondary_id, $lang);
        if ($pending === null) {
            return $seo_data;
        }

        return array_merge($seo_data ?? [], [
            "permalink" => "",
            "title" => $pending["title"],
            "description" => $pending["description"],
            "robots" => $pending["robots"],
            "priority" => $pending["priority"],
            "frequency" => $pending["frequency"],
        ]);
    }
}
