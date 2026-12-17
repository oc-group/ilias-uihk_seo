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

/**
 * The 301 answers given for old permalinks (the slug history), derived at
 * read time for the Redirects list. Nothing is stored; a permalink is here
 * only when a request for it is answered with the 301 today.
 */
final class ilSeoRedirectHistory
{
    /** @var string origin of an entry the administrator keeps */
    public const ORIGIN_MANUAL = "manual";

    /** @var string origin of an entry derived from the slug history */
    public const ORIGIN_HISTORY = "history";

    /** @var int 2000-01-01: no redirect is older than the plugin */
    private const EARLIEST_TIME = 946684800;

    /** @var string row id prefix: never a number, so no action can address such a row */
    public const ROW_ID_PREFIX = "auto-";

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
     * @param string $row_id
     * @return bool
     */
    public static function isAutomaticRowId(string $row_id): bool
    {
        return str_starts_with($row_id, self::ROW_ID_PREFIX);
    }

    /**
     * One row per old permalink, sorted by source. Left out is whatever
     * answers differently: a core path, a shortlink, an active redirect
     * entry, a special page, a live permalink, an orphan, an unusable target.
     *
     * @return array<int,array<string,mixed>> rows shaped like the redirect
     *     table's, plus row_id, origin and source (the old permalink)
     */
    public function fetch(): array
    {
        $resolver = new ilSeoPermalinkResolver($this->db);
        $targets = $resolver->fetchHistoryTargets();
        if ($targets === []) {
            return [];
        }

        $timeline = $resolver->fetchHistoryTimeline();

        $manual = (new ilSeoRedirectRepository($this->db))->fetchActiveSources();
        $rows = [];
        foreach ($targets as $old => $target) {
            $new = $target["permalink"];
            $path = $this->reachablePath($old);
            if (
                $path === null
                || !ilSeoPermalinkResolver::isRedirectTarget($new)
                || $this->answeredBeforeLookup($old, $path, $manual)
            ) {
                continue;
            }

            $rows[] = [
                "row_id" => self::ROW_ID_PREFIX . md5($path),
                "origin" => self::ORIGIN_HISTORY,
                "source_path" => $path,
                "source" => "/" . $old,
                "match_type" => ilSeoRedirectPath::MATCH_EXACT,
                "http_code" => 301,
                "destination" => "/" . $new,
                "note" => "",
                "is_active" => 1,
                "created_at" => $this->startedAt($old, $timeline[$target["key"]] ?? []),
                "hits" => null,
                "last_hit" => null,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a["source_path"], $b["source_path"]));

        return $rows;
    }

    /**
     * @param string|int|null $time a stored time
     * @return int|null null for zero, negative, before 2000 or in the future
     */
    public static function plausibleTime(string|int|null $time): ?int
    {
        $time = (int) $time;

        return $time >= self::EARLIEST_TIME && $time <= time() + 86400
            ? $time
            : null;
    }

    /**
     * When the redirect began: the save that replaced the old permalink, the
     * first row of that page after the old one's last row. Without such a row
     * the permalink changed outside a save, and the last save of the old
     * permalink is the earliest it can have begun.
     *
     * @param string $old
     * @param array<int,array{permalink: string, timestamp: int}> $rows
     *     the page's rows, oldest first
     * @return int|null
     */
    private function startedAt(string $old, array $rows): ?int
    {
        $last = 0;
        foreach ($rows as $row) {
            if (
                $row["permalink"] === $old
                && $row["timestamp"] > $last
                && self::plausibleTime($row["timestamp"]) !== null
            ) {
                $last = $row["timestamp"];
            }
        }
        if ($last === 0) {
            return null;
        }

        foreach ($rows as $row) {
            if (
                $row["permalink"] !== $old
                && $row["timestamp"] >= $last
                && self::plausibleTime($row["timestamp"]) !== null
            ) {
                return $row["timestamp"];
            }
        }

        return $last;
    }

    /**
     * @param string $permalink an old permalink such as "old-name/"
     * @return string|null its path, null when no request reaches the lookup
     */
    private function reachablePath(string $permalink): ?string
    {
        // The shape a request must have; excludes "", dots and capitals.
        if ($permalink === "" || preg_match("/^([a-z0-9][a-z0-9-]*\/)+$/s", $permalink) !== 1) {
            return null;
        }
        // Core subtrees never arrive here; the error pages are no slugs.
        if (ilSeoPermalink::isReserved($permalink) || HandlerFactory::forPermalink($permalink) !== null) {
            return null;
        }

        return ilSeoRedirectPath::requestKeys($permalink, "")[0] ?? null;
    }

    /**
     * @param string $permalink
     * @param string $path normalised path of the permalink
     * @param array<int,array{source_path: string, match_type: string}> $manual
     * @return bool
     */
    private function answeredBeforeLookup(string $permalink, string $path, array $manual): bool
    {
        if ($this->shortlinkWins($permalink)) {
            return true;
        }

        // An entry with a query only answers a request carrying that query.
        foreach ($manual as $entry) {
            $source = $entry["source_path"];
            if ($entry["match_type"] === ilSeoRedirectPath::MATCH_PREFIX) {
                if (ilSeoRedirectPath::prefixCovers($source, $path)) {
                    return true;
                }
            } elseif ($source === $path) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $permalink
     * @return bool
     */
    private function shortlinkWins(string $permalink): bool
    {
        return (new ilSeoShortlinks($this->db))->isShadowed($permalink);
    }
}
