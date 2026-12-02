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
 * What a newly saved permalink does to the redirect list: the page wins.
 *
 * An active exact entry with the same address is deactivated and its note
 * records why; an active prefix rule stays and only reports that the page is
 * excluded from it (go.php skips a redirect for a live permalink). The editor
 * is told through an info message, never an error.
 */
final class ilSeoRedirectConflicts
{
    /** @var string notice kind: an exact entry was deactivated */
    public const EXACT = "exact";

    /** @var string notice kind: a prefix rule covers the address and stays */
    public const PREFIX = "prefix";

    /**
     * Resolve the conflicts of a saved permalink.
     * @param ilDBInterface $db
     * @param string $permalink the saved permalink, such as "courses/"
     * @param string $label what owns it, for the note of a deactivated entry
     * @return array<int,array<string,mixed>>
     */
    public static function resolve(ilDBInterface $db, string $permalink, string $label): array
    {
        $path = ilSeoRedirectPath::normalizePath($permalink);
        if ($permalink === "" || $path === null) {
            return [];
        }

        $repository = new ilSeoRedirectRepository($db);
        $notices = [];
        foreach ($repository->fetchActiveExact($path) as $row) {
            $marker = sprintf("[auto %s] deactivated: now the permalink of %s", date("Y-m-d"), $label);
            $repository->deactivate((int) $row["redirect_id"], self::appendMarker((string) $row["note"], $marker));
            $notices[] = self::notice(self::EXACT, $row);
        }
        foreach ($repository->fetchActivePrefixes() as $row) {
            if (ilSeoRedirectPath::prefixCovers((string) $row["source_path"], $path)) {
                $notices[] = self::notice(self::PREFIX, $row);
            }
        }

        return $notices;
    }

    /**
     * Show the notices to the editor as info messages kept for the next page.
     * @param array<int,array<string,mixed>> $notices
     * @param string $permalink
     * @return void
     */
    public static function announce(array $notices, string $permalink): void
    {
        global $DIC;

        if ($notices === [] || !isset($DIC["tpl"])) {
            return;
        }

        $plugin = ilSeoPlugin::getInstance();
        foreach ($notices as $notice) {
            $summary = $notice["code"] === 410
                ? $plugin->txt("redirect_summary_gone")
                : sprintf($plugin->txt("redirect_summary_to"), (string) $notice["code"], $notice["destination"]);
            $key = $notice["kind"] === self::EXACT ? "redirect_page_wins_exact" : "redirect_page_wins_prefix";
            $address = "/" . $permalink;
            $source = $notice["kind"] === self::PREFIX ? $notice["source"] . "*" : $notice["source"] . "/";
            $text = sprintf($plugin->txt($key), $address, $source, $summary);
            $DIC->ui()->mainTemplate()->setOnScreenMessage("info", ilSeoEscape::html($text), true);
        }
    }

    /**
     * @param string $kind
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function notice(string $kind, array $row): array
    {
        return [
            "kind" => $kind,
            "source" => (string) $row["source_path"],
            "code" => (int) $row["http_code"],
            "destination" => (string) $row["destination"],
        ];
    }

    /**
     * Add the marker to a note, keeping the stored length limit: the old note
     * gives way, the marker never does.
     * @param string $note
     * @param string $marker
     * @return string
     */
    private static function appendMarker(string $note, string $marker): string
    {
        $room = ilSeoRedirectPath::MAX_NOTE_LENGTH - mb_strlen($marker, "UTF-8") - 1;
        $kept = $room > 0 ? mb_substr($note, 0, $room, "UTF-8") : "";

        return trim($kept . " " . $marker);
    }
}
