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
    /** @var string core's own table of shortlinks */
    public const TABLE = "il_shortlinks";

    /** @var string the characters core allows in an alias */
    private const ALIAS_REGEXP = "/^[a-zA-Z0-9_-]+$/";

    /** @var bool|null whether the table exists, memoized per request */
    private static ?bool $table_exists = null;

    /** @var array<string,true>|null active aliases, lowercase, per request */
    private static ?array $active_aliases = null;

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
     * null unless exactly one alias-like segment; outer slashes are ignored.
     *
     * @param string $path a request path or a stored permalink
     * @return string|null
     */
    public static function singleSegment(string $path): ?string
    {
        $segment = trim($path, "/");

        return preg_match(self::ALIAS_REGEXP, $segment) === 1 ? $segment : null;
    }

    /**
     * Returned as stored: core looks up that exact spelling.
     *
     * @param string $segment
     * @return string|null null when no active shortlink carries it
     */
    public function findActiveAlias(string $segment): ?string
    {
        return $this->lookup($segment, true);
    }

    /**
     * @param string $permalink a normalized permalink such as "about/"
     * @return bool
     */
    public function isReserved(string $permalink): bool
    {
        $segment = self::singleSegment($permalink);

        return $segment !== null && $this->lookup($segment, false) !== null;
    }

    /**
     * Active aliases are read once per request.
     *
     * @param string $permalink a stored permalink such as "about/"
     * @return bool
     */
    public function isShadowed(string $permalink): bool
    {
        $segment = self::singleSegment($permalink);

        return $segment !== null && isset($this->activeAliases()[strtolower($segment)]);
    }

    /**
     * @param string[] $permalinks stored permalinks
     * @return array<string,bool> permalink => whether the colliding shortlink
     *     is active; permalinks without a collision are absent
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

    /**
     * @param string $permalink
     * @return array{alias: string, active: bool}|null null when none collides
     */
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

    /**
     * @param string $segment
     * @param bool $active_only
     * @return string|null the stored alias
     */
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
     *
     * @return array<string,true> lowercase alias => true, empty when the table
     *     is absent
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

    /**
     * Databases without core's update step have no table.
     *
     * @return bool
     */
    private function tableExists(): bool
    {
        return self::$table_exists ??= $this->db->tableExists(self::TABLE);
    }
}
