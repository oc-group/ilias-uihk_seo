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
 * The rows of the Redirects tab: the administrator's entries and the
 * automatic ones of the slug history, filtered, counted and paged as one
 * list. The CSV export reads the repository alone, so it stays manual.
 */
final class ilSeoRedirectCombinedList
{
    /** @var ilSeoRedirectRepository */
    private ilSeoRedirectRepository $repository;

    /** @var ilSeoRedirectHistory */
    private ilSeoRedirectHistory $history;

    /** @var array<int,array<string,mixed>>|null derived once per instance */
    private ?array $automatic = null;

    /**
     * @param ilDBInterface $db
     * @return void
     */
    public function __construct(ilDBInterface $db)
    {
        $this->repository = new ilSeoRedirectRepository($db);
        $this->history = new ilSeoRedirectHistory($db);
    }

    /**
     * @param array<string,mixed> $filter q, code, status, match, origin
     * @param int $offset
     * @param int $limit 0 for no limit
     * @return array<int,array<string,mixed>> rows with row_id and origin
     */
    public function fetch(array $filter, int $offset = 0, int $limit = 0): array
    {
        $origin = $this->origin($filter);
        if ($origin === ilSeoRedirectHistory::ORIGIN_MANUAL) {
            return $this->manual($this->repository->fetchList($filter, $offset, $limit));
        }

        $automatic = $this->automaticRows($filter);
        if ($origin === ilSeoRedirectHistory::ORIGIN_HISTORY) {
            return $this->slice($automatic, $offset, $limit);
        }

        // By source, a manual row before an automatic one on a tie.
        $rows = array_merge($this->manual($this->repository->fetchList($filter)), $automatic);
        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a["source_path"], (string) $b["source_path"])
            ?: ($a["origin"] === $b["origin"] ? 0 : ($a["origin"] === ilSeoRedirectHistory::ORIGIN_MANUAL ? -1 : 1)));

        return $this->slice($rows, $offset, $limit);
    }

    /**
     * @param array<string,mixed> $filter
     * @return int
     */
    public function count(array $filter): int
    {
        $origin = $this->origin($filter);
        $manual = $origin === ilSeoRedirectHistory::ORIGIN_HISTORY ? 0 : $this->repository->count($filter);
        $automatic = $origin === ilSeoRedirectHistory::ORIGIN_MANUAL ? 0 : count($this->automaticRows($filter));

        return $manual + $automatic;
    }

    /**
     * @param array<string,mixed> $filter
     * @return string manual, history or "" for both
     */
    private function origin(array $filter): string
    {
        $origin = (string) ($filter["origin"] ?? "");

        return in_array($origin, [ilSeoRedirectHistory::ORIGIN_MANUAL, ilSeoRedirectHistory::ORIGIN_HISTORY], true)
            ? $origin
            : "";
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function manual(array $rows): array
    {
        foreach ($rows as $key => $row) {
            $rows[$key]["row_id"] = (string) (int) $row["redirect_id"];
            $rows[$key]["origin"] = ilSeoRedirectHistory::ORIGIN_MANUAL;
            $rows[$key]["source"] = (string) $row["source_path"]
                . ($row["match_type"] === ilSeoRedirectPath::MATCH_PREFIX ? "*" : "");
        }

        return $rows;
    }

    /**
     * The repository's filters in SQL, applied here to rows never stored.
     *
     * @param array<string,mixed> $filter
     * @return array<int,array<string,mixed>>
     */
    private function automaticRows(array $filter): array
    {
        $this->automatic ??= $this->history->fetch();

        $search = trim((string) ($filter["q"] ?? ""));
        $code = (int) ($filter["code"] ?? 0);
        $status = (string) ($filter["status"] ?? "");
        $match = (string) ($filter["match"] ?? "");

        if (
            ($code > 0 && $code !== 301)
            || $status === "inactive"
            || $match === ilSeoRedirectPath::MATCH_PREFIX
        ) {
            return [];
        }

        return array_values(array_filter(
            $this->automatic,
            static fn (array $row): bool => $search === ""
                || mb_stripos((string) $row["source"], $search, 0, "UTF-8") !== false
                || mb_stripos((string) $row["destination"], $search, 0, "UTF-8") !== false
        ));
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param int $offset
     * @param int $limit 0 for no limit
     * @return array<int,array<string,mixed>>
     */
    private function slice(array $rows, int $offset, int $limit): array
    {
        return array_slice($rows, $offset, $limit > 0 ? $limit : null);
    }
}
