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

/** ilDB only: go.php resolves requests before ILIAS is initialised. */
class ilSeoRedirectRepository
{
    /** @var string */
    public const TABLE = "ui_uihk_seo_redirect";

    /** @var ilDBInterface */
    private ilDBInterface $db;

    /**
     * @param ilDBInterface $db
     * @return void
     */
    public function __construct(ilDBInterface $db)
    {
        $this->db = $db;
    }

    /**
     * Exact beats prefix, with query beats without, longest prefix wins.
     *
     * @param string $page the requested path as go.php holds it
     * @param string $query the visitor's query string, rewrite pair removed
     * @return array<string,mixed>|null
     */
    public function findForRequest(string $page, string $query): ?array
    {
        $keys = ilSeoRedirectPath::requestKeys($page, $query);
        if ($keys === []) {
            return null;
        }

        $res = $this->db->query(
            "SELECT * FROM " . self::TABLE
            . " WHERE is_active = 1 AND match_type = " . $this->db->quote(ilSeoRedirectPath::MATCH_EXACT, "text")
            . " AND " . $this->db->in("source_path", $keys, false, "text")
        );
        $found = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $found[(string) $row["source_path"]] = $row;
        }
        foreach ($keys as $key) {
            if (isset($found[$key])) {
                return $found[$key];
            }
        }

        $path = $keys[array_key_last($keys)];
        $best = null;
        $res = $this->db->query(
            "SELECT * FROM " . self::TABLE
            . " WHERE is_active = 1 AND match_type = " . $this->db->quote(ilSeoRedirectPath::MATCH_PREFIX, "text")
        );
        while ($row = $this->db->fetchAssoc($res)) {
            $prefix = (string) $row["source_path"];
            if (
                ilSeoRedirectPath::prefixCovers($prefix, $path)
                && ($best === null || strlen($prefix) > strlen((string) $best["source_path"]))
            ) {
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * @param string $path a normalised path
     * @return array<int,array<string,mixed>>
     */
    public function fetchActiveExact(string $path): array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE is_active = 1 AND match_type = %s AND source_path = %s",
            ["text", "text"],
            [ilSeoRedirectPath::MATCH_EXACT, $path]
        );
        $rows = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public function fetchActivePrefixes(): array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE is_active = 1 AND match_type = %s",
            ["text"],
            [ilSeoRedirectPath::MATCH_PREFIX]
        );
        $rows = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * What findForRequest() can answer with, without the rest of the row.
     *
     * @return array<int,array{source_path: string, match_type: string}>
     */
    public function fetchActiveSources(): array
    {
        $res = $this->db->query("SELECT source_path, match_type FROM " . self::TABLE . " WHERE is_active = 1");
        $rows = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $rows[] = ["source_path" => (string) $row["source_path"], "match_type" => (string) $row["match_type"]];
        }

        return $rows;
    }

    /**
     * @param int $id
     * @param string $note
     * @return void
     */
    public function deactivate(int $id, string $note): void
    {
        $this->db->update(
            self::TABLE,
            ["is_active" => ["integer", 0], "note" => ["text", $note]],
            ["redirect_id" => ["integer", $id]]
        );
    }

    /**
     * @param int $id
     * @return void
     */
    public function recordHit(int $id): void
    {
        $this->db->manipulateF(
            "UPDATE " . self::TABLE . " SET hits = hits + 1, last_hit = %s WHERE redirect_id = %s",
            ["integer", "integer"],
            [time(), $id]
        );
    }

    /**
     * @param int $id
     * @return array<string,mixed>|null
     */
    public function fetch(int $id): ?array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE redirect_id = %s",
            ["integer"],
            [$id]
        );

        $row = $this->db->fetchAssoc($res);

        return is_array($row) ? $row : null;
    }

    /**
     * @param string $source a normalised source
     * @return array<string,mixed>|null
     */
    public function fetchBySource(string $source): ?array
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE source_path = %s",
            ["text"],
            [$source]
        );

        $row = $this->db->fetchAssoc($res);

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string,mixed> $filter q, code, status, match; "" meaning all
     * @param int $offset
     * @param int $limit 0 for no limit
     * @return array<int,array<string,mixed>>
     */
    public function fetchList(array $filter, int $offset = 0, int $limit = 0): array
    {
        $sql = "SELECT * FROM " . self::TABLE . $this->where($filter) . " ORDER BY source_path ASC";
        if ($limit > 0) {
            $this->db->setLimit($limit, $offset);
        }

        $rows = [];
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchAssoc($res)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string,mixed> $filter
     * @return int
     */
    public function count(array $filter = []): int
    {
        $res = $this->db->query("SELECT COUNT(*) cnt FROM " . self::TABLE . $this->where($filter));
        $row = $this->db->fetchAssoc($res);

        return (int) ($row["cnt"] ?? 0);
    }

    /**
     * @param array<string,mixed> $entry the stored values by column key
     * @return int the new id
     */
    public function insert(array $entry): int
    {
        $id = $this->db->nextId(self::TABLE);
        $this->db->insert(self::TABLE, [
            "redirect_id" => ["integer", $id],
            "source_path" => ["text", $entry["source"]],
            "match_type" => ["text", $entry["match"]],
            "http_code" => ["integer", $entry["code"]],
            "destination" => ["text", $entry["destination"]],
            "note" => ["text", $entry["note"]],
            "is_active" => ["integer", $entry["active"] ? 1 : 0],
            "hits" => ["integer", 0],
            "last_hit" => ["integer", null],
            "created_at" => ["integer", time()],
        ]);

        return $id;
    }

    /**
     * @param int $id
     * @param array<string,mixed> $entry the stored values by column key
     * @return void
     */
    public function update(int $id, array $entry): void
    {
        $this->db->update(
            self::TABLE,
            [
                "source_path" => ["text", $entry["source"]],
                "match_type" => ["text", $entry["match"]],
                "http_code" => ["integer", $entry["code"]],
                "destination" => ["text", $entry["destination"]],
                "note" => ["text", $entry["note"]],
                "is_active" => ["integer", $entry["active"] ? 1 : 0],
            ],
            ["redirect_id" => ["integer", $id]]
        );
    }

    /**
     * @param int[] $ids
     * @param bool $active
     * @return void
     */
    public function setActive(array $ids, bool $active): void
    {
        if ($ids === []) {
            return;
        }

        $this->db->manipulate(
            "UPDATE " . self::TABLE . " SET is_active = " . $this->db->quote($active ? 1 : 0, "integer")
            . " WHERE " . $this->db->in("redirect_id", $ids, false, "integer")
        );
    }

    /**
     * @param int[] $ids
     * @return void
     */
    public function delete(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->db->manipulate(
            "DELETE FROM " . self::TABLE . " WHERE " . $this->db->in("redirect_id", $ids, false, "integer")
        );
    }

    /**
     * @param array<string,mixed> $filter
     * @return string
     */
    private function where(array $filter): string
    {
        $where = [];

        $search = trim((string) ($filter["q"] ?? ""));
        if ($search !== "") {
            $needle = "%" . $search . "%";
            $where[] = "(" . $this->db->like("source_path", "text", $needle)
                . " OR " . $this->db->like("destination", "text", $needle)
                . " OR " . $this->db->like("note", "text", $needle) . ")";
        }
        if ((int) ($filter["code"] ?? 0) > 0) {
            $where[] = "http_code = " . $this->db->quote((int) $filter["code"], "integer");
        }
        if (in_array($filter["status"] ?? "", ["active", "inactive"], true)) {
            $where[] = "is_active = " . $this->db->quote($filter["status"] === "active" ? 1 : 0, "integer");
        }
        if (in_array($filter["match"] ?? "", [ilSeoRedirectPath::MATCH_EXACT, ilSeoRedirectPath::MATCH_PREFIX], true)) {
            $where[] = "match_type = " . $this->db->quote((string) $filter["match"], "text");
        }

        return $where === [] ? "" : " WHERE " . implode(" AND ", $where);
    }
}
