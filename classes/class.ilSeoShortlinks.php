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

/** Shortlinks win, case-insensitively; ilDB only, as go.php uses this before ILIAS init. */
class ilSeoShortlinks
{
    public const TABLE = "il_shortlinks";

    /** Characters core allows in an alias. */
    private const ALIAS_REGEXP = "/^[a-zA-Z0-9_-]+$/";

    private static ?bool $table_exists = null;

    /** @var array<string,true>|null */
    private static ?array $active_aliases = null;

    private ilDBInterface $db;

    public function __construct(ilDBInterface $db)
    {
        $this->db = $db;
    }

    /** null unless exactly one alias-like segment; outer slashes are ignored. */
    public static function singleSegment(string $path): ?string
    {
        $segment = trim($path, "/");

        return preg_match(self::ALIAS_REGEXP, $segment) === 1 ? $segment : null;
    }

    /** Returned as stored: core looks up that exact spelling. */
    public function findActiveAlias(string $segment): ?string
    {
        return $this->lookup($segment, true);
    }

    public function isReserved(string $permalink): bool
    {
        $segment = self::singleSegment($permalink);

        return $segment !== null && $this->lookup($segment, false) !== null;
    }

    /** Active aliases are read once per request. */
    public function isShadowed(string $permalink): bool
    {
        $segment = self::singleSegment($permalink);

        return $segment !== null && isset($this->activeAliases()[strtolower($segment)]);
    }

    /**
     * @param string[] $permalinks
     * @return array<string,bool>
     */
    public function collisions(array $permalinks): array
    {
        $candidates = [];
        foreach ($permalinks as $permalink) {
            $segment = self::singleSegment($permalink);
            if ($segment !== null) {
                $candidates[$permalink] = strtolower($segment);
            }
        }

        if ($candidates === [] || !$this->tableExists()) {
            return [];
        }

        // The table is small, so it is read whole once.
        $aliases = [];
        $res = $this->db->query("SELECT alias, active FROM " . self::TABLE);
        while ($row = $this->db->fetchAssoc($res)) {
            $key = strtolower((string) $row["alias"]);
            $aliases[$key] = ($aliases[$key] ?? false) || (int) $row["active"] === 1;
        }

        $collisions = [];
        foreach ($candidates as $permalink => $key) {
            if (isset($aliases[$key])) {
                $collisions[$permalink] = $aliases[$key];
            }
        }

        return $collisions;
    }

    /** @return array{alias: string, active: bool}|null */
    public function describe(string $permalink): ?array
    {
        $segment = self::singleSegment($permalink);
        if ($segment === null || !$this->tableExists()) {
            return null;
        }

        $res = $this->db->queryF(
            "SELECT alias, active FROM " . self::TABLE
            . " WHERE LOWER(alias) = LOWER(%s) ORDER BY active DESC",
            ["text"],
            [$segment]
        );
        $row = $this->db->fetchAssoc($res);

        return $row === null
            ? null
            : ["alias" => (string) $row["alias"], "active" => (int) $row["active"] === 1];
    }

    private function lookup(string $segment, bool $active_only): ?string
    {
        if (preg_match(self::ALIAS_REGEXP, $segment) !== 1 || !$this->tableExists()) {
            return null;
        }

        $res = $this->db->queryF(
            "SELECT alias FROM " . self::TABLE
            . " WHERE LOWER(alias) = LOWER(%s)" . ($active_only ? " AND active = 1" : "")
            . " ORDER BY active DESC",
            ["text"],
            [$segment]
        );
        $row = $this->db->fetchAssoc($res);

        return $row === null ? null : (string) $row["alias"];
    }

    /**
     * Lowercase alias => true; empty without the table.
     * @return array<string,true>
     */
    private function activeAliases(): array
    {
        if (self::$active_aliases !== null) {
            return self::$active_aliases;
        }

        $aliases = [];
        if ($this->tableExists()) {
            $res = $this->db->query("SELECT alias FROM " . self::TABLE . " WHERE active = 1");
            while ($row = $this->db->fetchAssoc($res)) {
                $aliases[strtolower((string) $row["alias"])] = true;
            }
        }

        return self::$active_aliases = $aliases;
    }

    /** Databases without core's update step have no table. */
    private function tableExists(): bool
    {
        return self::$table_exists ??= $this->db->tableExists(self::TABLE);
    }
}
