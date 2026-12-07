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

/** plan() serves preview and write, so the preview matches apply(). */
class ilSeoRedirectCsv
{
    public const MODE_ADD_UPDATE = "add_update";

    public const MODE_ADD_ONLY = "add_only";

    public const ADDED = "added";

    public const UPDATED = "updated";

    public const SKIPPED = "skipped";

    public const MAX_BYTES = 1048576;

    public const MAX_RECORDS = 5000;

    /**
     * Export header and import column names.
     * @var string[]
     */
    private const COLUMNS = ["source", "code", "destination", "note", "active"];

    private ilSeoRedirectRepository $repository;

    private ilSeoRedirectValidator $validator;

    public function __construct(ilDBInterface $db, string $http_path)
    {
        $this->repository = new ilSeoRedirectRepository($db);
        $this->validator = new ilSeoRedirectValidator($db, $http_path);
    }

    /** @return array{ error: string|null, lines: array<int,array<string,mixed>>, counts: array<string,int> } */
    public function plan(string $csv, string $mode): array
    {
        $counts = [self::ADDED => 0, self::UPDATED => 0, self::SKIPPED => 0];
        $error = $this->contentError($csv);
        if ($error !== null) {
            return ["error" => $error, "lines" => [], "counts" => $counts];
        }

        $stream = $this->openStream($csv);
        if ($stream === false) {
            return ["error" => "redirect_csv_unreadable", "lines" => [], "counts" => $counts];
        }

        $columns = $this->readHeader($stream, $csv);
        if (!isset($columns["source"], $columns["code"])) {
            fclose($stream);
            return ["error" => "redirect_csv_header", "lines" => [], "counts" => $counts];
        }

        $separator = $this->separator($csv);
        $lines = [];
        $seen = [];
        $number = 1;
        while (is_array($record = fgetcsv($stream, 0, $separator, "\"", ""))) {
            $number++;
            if ($record === [null]) {
                continue;
            }
            if (count($lines) >= self::MAX_RECORDS) {
                fclose($stream);
                return ["error" => "redirect_csv_too_many", "lines" => [], "counts" => $counts];
            }

            $line = $this->planLine($number, $record, $columns, $mode, $seen);
            $counts[$line["status"]]++;
            $lines[] = $line;
        }
        fclose($stream);

        return ["error" => null, "lines" => $lines, "counts" => $counts];
    }

    /** @return array{ error: string|null, lines: array<int,array<string,mixed>>, counts: array<string,int> } */
    public function apply(string $csv, string $mode): array
    {
        $plan = $this->plan($csv, $mode);
        foreach ($plan["lines"] as $line) {
            if ($line["status"] === self::SKIPPED) {
                continue;
            }

            $existing = $this->repository->fetchBySource($line["entry"]["source"]);
            if ($existing === null) {
                $this->repository->insert($line["entry"]);
                continue;
            }
            $this->repository->update((int) $existing["redirect_id"], $line["entry"]);
        }

        return $plan;
    }

    /** A returned string is a language key: the content cannot be read. */
    private function contentError(string $csv): ?string
    {
        if (strlen($csv) > self::MAX_BYTES) {
            return "redirect_csv_too_large";
        }

        return mb_check_encoding($csv, "UTF-8") ? null : "redirect_csv_not_utf8";
    }

    /**
     * Strips the byte order mark and rewinds.
     * @return resource|false
     */
    private function openStream(string $csv)
    {
        $stream = fopen("php://memory", "r+");
        if ($stream === false) {
            return false;
        }

        fwrite($stream, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
        rewind($stream);

        return $stream;
    }

    private function separator(string $csv): string
    {
        $first = (string) strtok(str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv, "\n");

        return substr_count($first, ";") > substr_count($first, ",") ? ";" : ",";
    }

    /**
     * @param resource $stream
     * @return array<string,int>
     */
    private function readHeader($stream, string $csv): array
    {
        $header = fgetcsv($stream, 0, $this->separator($csv), "\"", "");
        $columns = [];
        foreach (is_array($header) ? $header : [] as $index => $name) {
            $columns[strtolower(trim((string) $name))] = $index;
        }

        return $columns;
    }

    /** BOM for spreadsheets; formula-like cells are prefixed with an apostrophe. */
    public function export(): string
    {
        $stream = fopen("php://memory", "r+");
        if ($stream === false) {
            return "";
        }

        fputcsv($stream, self::COLUMNS, ",", "\"", "");
        foreach ($this->repository->fetchList([]) as $row) {
            $source = (string) $row["source_path"] . ($row["match_type"] === ilSeoRedirectPath::MATCH_PREFIX ? "*" : "");
            fputcsv($stream, [
                self::inert($source),
                (int) $row["http_code"],
                self::inert((string) $row["destination"]),
                self::inert((string) $row["note"]),
                (int) $row["is_active"],
            ], ",", "\"", "");
        }

        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF" . $content;
    }

    private static function inert(string $cell): string
    {
        return $cell !== "" && in_array($cell[0], ["=", "+", "-", "@", "\t", "\r"], true) ? "'" . $cell : $cell;
    }

    /**
     * @param array<int,mixed> $record
     * @param array<string,int> $columns
     * @param array<string,bool> $seen
     * @param-out array<string,bool> $seen
     * @return array<string,mixed>
     */
    private function planLine(int $number, array $record, array $columns, string $mode, array &$seen): array
    {
        $cell = static fn (string $name): string => isset($columns[$name])
            ? trim((string) ($record[$columns[$name]] ?? ""))
            : "";
        $line = [
            "line" => $number,
            "source" => $cell("source"),
            "status" => self::SKIPPED,
            "reason" => null,
            "warnings" => [],
            "entry" => null,
        ];

        $active = self::parseActive($cell("active"));
        if ($active === null) {
            $line["reason"] = ["redirect_err_active", $cell("active")];
            return $line;
        }

        $normalized = ilSeoRedirectPath::normalizeSource($line["source"]);
        $existing = $normalized === null ? null : $this->repository->fetchBySource($normalized["source"]);
        $result = $this->validator->check([
            "source" => $line["source"],
            "code" => $cell("code"),
            "destination" => $cell("destination"),
            "note" => $cell("note"),
            "active" => $active,
        ], $existing === null ? null : (int) $existing["redirect_id"]);

        $line["warnings"] = $result["warnings"];
        if ($result["entry"] === null) {
            $line["reason"] = $result["errors"][0];
            return $line;
        }

        $line["entry"] = $result["entry"];
        $line["source"] = $result["entry"]["source"];

        return $this->classify($line, $existing, $mode, $seen);
    }

    /**
     * @param array<string,mixed> $line
     * @param array<string,mixed>|null $existing
     * @param array<string,bool> $seen
     * @param-out array<string,bool> $seen
     * @return array<string,mixed>
     */
    private function classify(array $line, ?array $existing, string $mode, array &$seen): array
    {
        $entry = $line["entry"];
        $source = (string) $entry["source"];
        $repeated = isset($seen[$source]);
        $known = $existing !== null || $repeated;

        if ($known && $mode === self::MODE_ADD_ONLY) {
            $line["entry"] = null;
            $line["reason"] = ["redirect_skip_exists"];
            return $line;
        }
        if ($existing !== null && !$repeated && $this->isUnchanged($existing, $entry)) {
            $line["reason"] = ["redirect_skip_unchanged"];
            return $line;
        }

        $seen[$source] = true;
        $line["status"] = $known ? self::UPDATED : self::ADDED;

        return $line;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $entry
     */
    private function isUnchanged(array $row, array $entry): bool
    {
        return $row["match_type"] === $entry["match"]
            && (int) $row["http_code"] === $entry["code"]
            && (string) $row["destination"] === $entry["destination"]
            && (string) $row["note"] === $entry["note"]
            && ((int) $row["is_active"] === 1) === $entry["active"];
    }

    /** null: unknown spelling. An empty cell means active. */
    private static function parseActive(string $value): ?bool
    {
        return match (strtolower($value)) {
            "", "1", "yes", "y", "true", "on" => true,
            "0", "no", "n", "false", "off" => false,
            default => null,
        };
    }
}
