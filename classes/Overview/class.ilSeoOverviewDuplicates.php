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

/** Scoped per language: equal titles in two languages are not duplicate content. */
class ilSeoOverviewDuplicates
{
    public const NONE = "";

    public const TITLE = "title";

    public const DESCRIPTION = "description";

    public const BOTH = "both";

    private ilDBInterface $db;

    /** @var array<string,bool>|null */
    private ?array $duplicate_titles = null;

    /** @var array<string,bool>|null */
    private ?array $duplicate_descriptions = null;

    public function __construct(ilDBInterface $db)
    {
        $this->db = $db;
    }

    public static function langKey(string $status): string
    {
        return "duplicate_metadata_" . $status;
    }

    /**
     * @param array<int|string, array<string, mixed>> $rows
     * @return array<int|string, string>
     */
    public function classify(array $rows): array
    {
        $duplicate_titles = $this->duplicateTitles();
        $duplicate_descriptions = $this->duplicateDescriptions();

        $classified = [];
        foreach ($rows as $key => $row) {
            $lang = (string) ($row["lang"] ?? "");
            $has_title_dup = isset($duplicate_titles[$this->pairKey($lang, (string) ($row["title"] ?? ""))]);
            $has_description_dup = isset($duplicate_descriptions[$this->pairKey($lang, (string) ($row["description"] ?? ""))]);

            $classified[$key] = match (true) {
                $has_title_dup && $has_description_dup => self::BOTH,
                $has_title_dup => self::TITLE,
                $has_description_dup => self::DESCRIPTION,
                default => self::NONE,
            };
        }

        return $classified;
    }

    private function pairKey(string $lang, string $value): string
    {
        return $lang . "\0" . $value;
    }

    /**
     * Across the whole table, not just the current page.
     * @return array<string,bool>
     */
    private function duplicateTitles(): array
    {
        if ($this->duplicate_titles !== null) {
            return $this->duplicate_titles;
        }

        $res = $this->db->query(
            "SELECT lang, title FROM " . ilSeoPlugin::TABLE_DATA
            . " WHERE title != ''"
            . " GROUP BY lang, title"
            . " HAVING COUNT(*) > 1"
        );

        $set = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $set[$this->pairKey((string) $row["lang"], (string) $row["title"])] = true;
        }

        return $this->duplicate_titles = $set;
    }

    /**
     * Across the whole table, not just the current page.
     * @return array<string,bool>
     */
    private function duplicateDescriptions(): array
    {
        if ($this->duplicate_descriptions !== null) {
            return $this->duplicate_descriptions;
        }

        $res = $this->db->query(
            "SELECT lang, description FROM " . ilSeoPlugin::TABLE_DATA
            . " WHERE description != ''"
            . " GROUP BY lang, description"
            . " HAVING COUNT(*) > 1"
        );

        $set = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $set[$this->pairKey((string) $row["lang"], (string) $row["description"])] = true;
        }

        return $this->duplicate_descriptions = $set;
    }
}
