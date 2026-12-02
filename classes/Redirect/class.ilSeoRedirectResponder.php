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
 * Answers a request from the redirect list, for go.php.
 *
 * Runs with the database only: ILIAS is not initialised, so a redirect or a
 * 410 costs one or two queries and no session.
 */
final class ilSeoRedirectResponder
{
    /**
     * Answer the request and end it when an active entry matches and the
     * address is no live permalink; return silently otherwise. A failing
     * lookup, such as a missing table before the plugin update ran, never
     * takes the permalinks down with it.
     * @param ilDBInterface $db
     * @param string $page the requested path as go.php holds it
     * @param string $query the visitor's query string, rewrite pair removed
     * @param string $http_path the installation's base address
     * @return void
     */
    public static function answer(ilDBInterface $db, string $page, string $query, string $http_path): void
    {
        $repository = new ilSeoRedirectRepository($db);

        try {
            $entry = $repository->findForRequest($page, ltrim($query, "?"));
            if ($entry === null || self::isLivePermalink($db, $page)) {
                return;
            }

            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "HEAD") {
                $repository->recordHit((int) $entry["redirect_id"]);
            }
        } catch (Throwable $e) {
            error_log("Seo: redirect list not available: " . $e->getMessage());
            return;
        }

        $code = (int) $entry["http_code"];
        if ($code === 410) {
            http_response_code(410);
            header("Content-Type: text/html; charset=utf-8");
            header("X-Robots-Tag: noindex");
            echo "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>410 Gone</title></head>"
                . "<body><h1>410 Gone</h1></body></html>";
            exit;
        }

        header("Location: " . self::location((string) $entry["destination"], $http_path), true, $code);
        exit;
    }

    /**
     * Whether the address is a live permalink or a special page: the page wins
     * over any redirect, so routing carries on instead of answering the entry.
     * @param ilDBInterface $db
     * @param string $page the requested path as go.php holds it
     * @return bool
     */
    private static function isLivePermalink(ilDBInterface $db, string $page): bool
    {
        $slug = trim(mb_strtolower($page, "UTF-8"), "/");
        if ($slug === "") {
            return false;
        }

        $permalink = $slug . "/";
        if (\ilSeo\ObjectHandlers\HandlerFactory::forPermalink($permalink) !== null) {
            return true;
        }

        $res = $db->queryF(
            "SELECT permalink FROM " . ilSeoPlugin::TABLE_DATA . " WHERE permalink = %s",
            ["text"],
            [$permalink]
        );

        return $db->fetchAssoc($res) !== null;
    }

    /**
     * The Location value of a destination: a local path is relative to the
     * installation's base address, an absolute address is used as stored.
     * @param string $destination
     * @param string $http_path
     * @return string
     */
    public static function location(string $destination, string $http_path): string
    {
        $destination = preg_replace("/[\\x00-\\x1f\\x7f]/", "", $destination) ?? "";

        return str_starts_with($destination, "/") ? rtrim($http_path, "/") . $destination : $destination;
    }
}
