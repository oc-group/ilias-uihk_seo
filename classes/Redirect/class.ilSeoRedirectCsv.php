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
 * CSV import and export of the redirect list.
 *
 * The file has a header row naming the columns source, code, destination, note
 * and active; the first two are required and the order is free. The separator
 * is "," or ";", read from the header row. A source ending in "*" is a prefix
 * rule. The same plan() serves the preview and the write, so what the preview
 * counts is what apply() does.
 */
class ilSeoRedirectCsv
{
    /** @var string import mode: a known source is updated */
    public const MODE_ADD_UPDATE = "add_update";

    /** @var string import mode: a known source is left alone */
    public const MODE_ADD_ONLY = "add_only";

    /** @var string line status */
    public const ADDED = "added";

    /** @var string line status */
    public const UPDATED = "updated";

    /** @var string line status */
    public const SKIPPED = "skipped";

    /** @var int bytes an import file may hold */
    public const MAX_BYTES = 1048576;

    /** @var int records an import file may hold */
    public const MAX_RECORDS = 5000;

    /** @var string[] the export header, also the import column names */
    private const COLUMNS = ["source", "code", "destination", "note", "active"];

    /** @var ilSeoRedirectRepository */
    private ilSeoRedirectRepository $repository;

    /** @var ilSeoRedirectValidator */
    private ilSeoRedirectValidator $validator;

    /**
     * @param ilDBInterface $db
     * @param string $http_path the installation's base address
     * @return void
     */
    public function __construct(ilDBInterface $db, string $http_path)
    {
        $this->repository = new ilSeoRedirectRepository($db);
        $this->validator = new ilSeoRedirectValidator($db, $http_path);
    }

    /**
     * What an import would do, without writing.
     * @param string $csv the file content
     * @param string $mode one of the MODE_* constants
     * @return array{
     *     error: string|null,
     *     lines: array<int,array<string,mixed>>,
     *     counts: array<string,int>
     * }
     *     error is a language key when the file as a whole is refused; every
     *     line holds line, source, status, reason, warnings and entry
     */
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

    /**
     * Write what plan() reports.
     * @param string $csv
     * @param string $mode
     * @return array{
     *     error: string|null,
     *     lines: array<int,array<string,mixed>>,
     *     counts: array<string,int>
     * }
     */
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

    /**
     * @param string $csv
     * @return string|null a language key when the content cannot be read at all
     */
    private function contentError(string $csv): ?string
    {
        if (strlen($csv) > self::MAX_BYTES) {
            return "redirect_csv_too_large";
        }

        return mb_check_encoding($csv, "UTF-8") ? null : "redirect_csv_not_utf8";
    }

    /**
     * @param string $csv
     * @return resource|false the content without its byte order mark, rewound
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

    /**
     * The separator the header row uses.
     * @param string $csv
     * @return string
     */
    private function separator(string $csv): string
    {
        $first = (string) strtok(str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv, "\n");

        return substr_count($first, ";") > substr_count($first, ",") ? ";" : ",";
    }

    /**
     * Read the header row.
     * @param resource $stream
     * @param string $csv
     * @return array<string,int> lowercase column name => position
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

    /**
     * The whole list as CSV text: UTF-8 with a byte order mark so a
     * spreadsheet opens it correctly. A cell a spreadsheet would read as a
     * formula is prefixed with an apostrophe.
     * @return string
     */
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

    /**
     * @param string $cell
     * @return string
     */
    private static function inert(string $cell): string
    {
        return $cell !== "" && in_array($cell[0], ["=", "+", "-", "@", "\t", "\r"], true) ? "'" . $cell : $cell;
    }

    /**
     * @param int $number
     * @param array<int,mixed> $record
     * @param array<string,int> $columns
     * @param string $mode
     * @param array<string,bool> $seen sources already planned in this file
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
     * Decide add, update or skip for a valid line.
     * @param array<string,mixed> $line
     * @param array<string,mixed>|null $existing the stored entry, if any
     * @param string $mode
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
     * @return bool
     */
    private function isUnchanged(array $row, array $entry): bool
    {
        return $row["match_type"] === $entry["match"]
            && (int) $row["http_code"] === $entry["code"]
            && (string) $row["destination"] === $entry["destination"]
            && (string) $row["note"] === $entry["note"]
            && ((int) $row["is_active"] === 1) === $entry["active"];
    }

    /**
     * @param string $value
     * @return bool|null null for a value that is none of the known spellings;
     *     an empty cell means active
     */
    private static function parseActive(string $value): ?bool
    {
        return match (strtolower($value)) {
            "", "1", "yes", "y", "true", "on" => true,
            "0", "no", "n", "false", "off" => false,
            default => null,
        };
    }
}
