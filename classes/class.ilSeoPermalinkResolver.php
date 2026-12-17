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

class ilSeoPermalinkResolver
{
    /** @var string newest rename first; the rest settles a tie */
    private const HISTORY_ORDER = "h.timestamp DESC, d.ref_id ASC, d.secondary_id ASC, d.lang ASC";

    /** @var ilDBInterface */
    private ilDBInterface $db;

    /**
     * @param ilDBInterface $db
     */
    public function __construct(ilDBInterface $db)
    {
        $this->db = $db;
    }

    /**
     * @param string $permalink
     * @return array<string, mixed>|null
     */
    public function fetchByPermalink(string $permalink): ?array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . ilSeoPlugin::TABLE_DATA . " WHERE permalink = %s;",
            ["text"],
            [$permalink]
        );
        return $this->db->fetchAssoc($res) ?? null;
    }

    /**
     * @param string $permalink
     * @return string|null
     */
    public function getPermalinkFromHistory(string $permalink): ?string
    {
        $res = $this->db->queryF(
            "SELECT d.permalink
            FROM " . $this->historyJoin() . "
            WHERE h.permalink = %s
            ORDER BY " . self::HISTORY_ORDER . "
            LIMIT 1;",
            ["text"],
            [$permalink]
        );

        $row = $this->db->fetchAssoc($res);
        return $row ? $row["permalink"] : null;
    }

    /**
     * The answer of getPermalinkFromHistory() for every old permalink,
     * in one query. A permalink a data row holds today is left out: that
     * page is served and the history is never asked. The winner per old
     * permalink is the first row of the same order.
     *
     * @return array<string,array{permalink: string, key: string}> old
     *     permalink => its answer and the page it belongs to (historyKey())
     */
    public function fetchHistoryTargets(): array
    {
        $res = $this->db->query(
            "SELECT h.permalink AS old_permalink, d.permalink AS new_permalink,
            d.ref_id, d.secondary_id, d.lang
            FROM " . $this->historyJoin() . "
            WHERE NOT EXISTS (
                SELECT 1 FROM " . ilSeoPlugin::TABLE_DATA . " cur WHERE cur.permalink = h.permalink
            )
            ORDER BY h.permalink ASC, " . self::HISTORY_ORDER
        );

        $targets = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $old = (string) $row["old_permalink"];
            if (!isset($targets[$old])) {
                $targets[$old] = [
                    "permalink" => (string) $row["new_permalink"],
                    "key" => self::historyKey(
                        (int) $row["ref_id"],
                        (int) $row["secondary_id"],
                        (string) $row["lang"]
                    ),
                ];
            }
        }

        return $targets;
    }

    /**
     * Every history row with a time, per page, oldest first. A row is the
     * permalink a save wrote at that time, so the row after the last one of
     * an old permalink is the save that replaced it.
     *
     * @return array<string,array<int,array{permalink: string,
     *     timestamp: int}>> historyKey() => rows
     */
    public function fetchHistoryTimeline(): array
    {
        $res = $this->db->query(
            "SELECT permalink, ref_id, secondary_id, lang, timestamp FROM "
            . ilSeoPlugin::TABLE_HISTORY . " WHERE timestamp > 0
            ORDER BY timestamp ASC"
        );

        $timeline = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $key = self::historyKey(
                (int) $row["ref_id"],
                (int) $row["secondary_id"],
                (string) $row["lang"]
            );
            $timeline[$key][] = [
                "permalink" => (string) $row["permalink"],
                "timestamp" => (int) $row["timestamp"],
            ];
        }

        return $timeline;
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return string the identity of a page in the history
     */
    public static function historyKey(int $ref_id, int $secondary_id, string $lang): string
    {
        return $ref_id . "." . $secondary_id . "." . $lang;
    }

    /**
     * Only a non-empty, non-reserved permalink is redirected to; any other
     * answer of the history is a 404.
     *
     * @param string|null $target what getPermalinkFromHistory() returned
     * @return bool
     */
    public static function isRedirectTarget(?string $target): bool
    {
        return $target !== null && $target !== "" && !ilSeoPermalink::isReserved($target);
    }

    /**
     * An orphaned history row has no data row and so never joins.
     *
     * @return string
     */
    private function historyJoin(): string
    {
        return ilSeoPlugin::TABLE_HISTORY . " h
            INNER JOIN " . ilSeoPlugin::TABLE_DATA . " d
            ON h.ref_id = d.ref_id
            AND h.secondary_id = d.secondary_id
            AND h.lang = d.lang";
    }
}
