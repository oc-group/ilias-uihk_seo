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

/** Database only: ILIAS is not initialised. */
final class ilSeoRedirectResponder
{
    /**
     * A failing lookup (e.g. missing table before the update) must not take permalinks down.
     *
     * @param ilDBInterface $db
     * @param string $page the requested path as go.php holds it
     * @param string $query the visitor's query string, rewrite pair removed
     * @param string $http_path the installation's base address
     * @param string $ilias_root absolute path of the ILIAS root, for the 410 page
     * @return void
     */
    public static function answer(
        ilDBInterface $db,
        string $page,
        string $query,
        string $http_path,
        string $ilias_root
    ): void {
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
            header("X-Robots-Tag: noindex");
            self::respondGone($ilias_root);
        }

        header("Location: " . self::location((string) $entry["destination"], $http_path), true, $code);
        exit;
    }

    /**
     * Falls back to a plain 410 if ILIAS cannot be initialised.
     *
     * @param string $ilias_root
     * @return never
     */
    private static function respondGone(string $ilias_root): never
    {
        try {
            // Core resolves some asset paths relative to cwd.
            chdir($ilias_root . "/public");
            ilSeoInitialisation::dropVisitorQuery();
            ilInitialisation::initILIAS();
            ilSeoInitialisation::respondGone();
        } catch (Throwable $e) {
            error_log("Seo: redirect 410 page not available: " . $e->getMessage());
        }

        http_response_code(410);
        header("Content-Type: text/plain; charset=utf-8");
        echo "410 Gone";
        exit;
    }

    /**
     * The page wins over any redirect.
     *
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
