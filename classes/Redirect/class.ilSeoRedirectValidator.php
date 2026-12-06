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
 * Decides whether a redirect entry may be stored, and what to warn about.
 *
 * A message is a pair of a language key and an optional value for its "%s".
 * Errors refuse the entry, warnings do not.
 */
class ilSeoRedirectValidator
{
    /** @var string[] legacy core link paths the web server leaves to core, as in the rewrite template */
    private const CORE_PASS_THROUGH = [
        "~^/?goto_.*_(wiki_wpage.*|usr_[a-z]+|[a-z]+_[0-9]+.*)\.html$~",
        "~^/?[^/]*_user_~",
    ];

    /** @var ilDBInterface */
    private ilDBInterface $db;

    /** @var ilSeoRedirectRepository */
    private ilSeoRedirectRepository $repository;

    /** @var string */
    private string $http_path;

    /**
     * @param ilDBInterface $db
     * @param string $http_path the installation's base address
     * @return void
     */
    public function __construct(ilDBInterface $db, string $http_path)
    {
        $this->db = $db;
        $this->repository = new ilSeoRedirectRepository($db);
        $this->http_path = $http_path;
    }

    /**
     * @param array{
     *     source: string,
     *     match?: string,
     *     code: int|string,
     *     destination: string,
     *     note: string,
     *     active: bool
     * } $input
     * @param int|null $own_id the entry being edited, may keep its source
     * @return array{
     *     entry: array<string,mixed>|null,
     *     errors: array<int,array<int,string>>,
     *     warnings: array<int,array<int,string>>
     * }
     */
    public function check(array $input, ?int $own_id = null): array
    {
        $normalized = ilSeoRedirectPath::normalizeSource($input["source"]);
        if ($normalized === null) {
            return $this->refused([["redirect_err_source_invalid"]], []);
        }

        $source = $normalized["source"];
        $prefix = $normalized["match"] === ilSeoRedirectPath::MATCH_PREFIX
            || ($input["match"] ?? "") === ilSeoRedirectPath::MATCH_PREFIX;
        $match = $prefix ? ilSeoRedirectPath::MATCH_PREFIX : ilSeoRedirectPath::MATCH_EXACT;
        $code = (int) $input["code"];
        $destination = $code === 410 ? "" : trim($input["destination"]);
        $note = trim($input["note"]);

        $errors = array_merge(
            $this->fieldErrors($source, $match, $code, $destination, $note),
            $this->reservedErrors($source),
            $this->sourceConflicts($source, $match),
            $this->duplicateErrors($source, $own_id)
        );
        $routing = $this->routingNotices($source, $match, $destination, $own_id);
        $errors = array_merge($errors, $routing["errors"]);

        if ($errors !== []) {
            return $this->refused($errors, $routing["warnings"]);
        }

        return [
            "entry" => [
                "source" => $source,
                "match" => $match,
                "code" => $code,
                "destination" => $destination,
                "note" => $note,
                "active" => $input["active"],
            ],
            "errors" => [],
            "warnings" => $routing["warnings"],
        ];
    }

    /**
     * @param array<int,array<int,string>> $errors
     * @param array<int,array<int,string>> $warnings
     * @return array{
     *     entry: null,
     *     errors: array<int,array<int,string>>,
     *     warnings: array<int,array<int,string>>
     * }
     */
    private function refused(array $errors, array $warnings): array
    {
        return ["entry" => null, "errors" => $errors, "warnings" => $warnings];
    }

    /**
     * The errors of the values themselves, before anything is looked up.
     * @param string $source
     * @param string $match
     * @param int $code
     * @param string $destination empty for a 410
     * @param string $note
     * @return array<int,array<int,string>>
     */
    private function fieldErrors(string $source, string $match, int $code, string $destination, string $note): array
    {
        $errors = [];
        if ($match === ilSeoRedirectPath::MATCH_PREFIX && str_contains($source, "?")) {
            $errors[] = ["redirect_err_prefix_query"];
        }
        if (mb_strlen($source, "UTF-8") > ilSeoRedirectPath::MAX_SOURCE_LENGTH) {
            $errors[] = ["redirect_err_source_long"];
        }
        if (mb_strlen($note, "UTF-8") > ilSeoRedirectPath::MAX_NOTE_LENGTH) {
            $errors[] = ["redirect_err_note_long"];
        }
        if (!in_array($code, ilSeoRedirectPath::CODES, true)) {
            $errors[] = ["redirect_err_code"];
        } elseif ($code !== 410 && $destination === "") {
            $errors[] = ["redirect_err_destination_required"];
        } elseif ($code !== 410 && !ilSeoRedirectPath::isValidDestination($destination)) {
            $errors[] = ["redirect_err_destination_invalid"];
        }

        return $errors;
    }

    /**
     * A first segment core owns ("go": the web server hands the whole subtree to
     * core, so go.php never sees it) cannot be a redirect source, with a query
     * string or as a prefix rule either. So is a legacy core link (goto_*.html,
     * <client>_user_<login>), which the web server leaves to core. The plugin's own error pages
     * (ilSeoPermalink::RESERVED_PERMALINKS, "/404", "/410") are refused as an
     * exact source.
     * @param string $source normalised
     * @return array<int,array<int,string>>
     */
    private function reservedErrors(string $source): array
    {
        $slug = trim(ilSeoRedirectPath::pathOf($source), "/");
        $first = explode("/", $slug, 2)[0];

        if (in_array($first, ilSeoPermalink::RESERVED_FIRST_SEGMENTS, true)) {
            return [["redirect_err_reserved", "/" . $first]];
        }

        foreach (self::CORE_PASS_THROUGH as $pattern) {
            if (preg_match($pattern, ilSeoRedirectPath::pathOf($source)) === 1) {
                return [["redirect_err_reserved", ilSeoRedirectPath::pathOf($source)]];
            }
        }

        // The plugin's own error pages: exact address only, a query string is
        // left alone like in sourceConflicts().
        return $source === ilSeoRedirectPath::pathOf($source) && in_array($slug . "/", ilSeoPermalink::RESERVED_PERMALINKS, true)
            ? [["redirect_err_own_page", "/" . $slug]]
            : [];
    }

    /**
     * @param string $source
     * @param int|null $own_id
     * @return array<int,array<int,string>>
     */
    private function duplicateErrors(string $source, ?int $own_id): array
    {
        $existing = $this->repository->fetchBySource($source);

        return $existing !== null && (int) $existing["redirect_id"] !== $own_id
            ? [["redirect_err_duplicate", $source]]
            : [];
    }

    /**
     * What the destination does to the source: a loop is an error, a chain a
     * warning.
     * @param string $source
     * @param string $match
     * @param string $destination
     * @param int|null $own_id
     * @return array{
     *     errors: array<int,array<int,string>>,
     *     warnings: array<int,array<int,string>>
     * }
     */
    private function routingNotices(string $source, string $match, string $destination, ?int $own_id): array
    {
        $none = ["errors" => [], "warnings" => []];
        if ($destination === "" || !ilSeoRedirectPath::isValidDestination($destination)) {
            return $none;
        }

        $target = ilSeoRedirectPath::destinationKey($destination, $this->http_path);
        if ($target === null) {
            return $none;
        }

        $loops = $match === ilSeoRedirectPath::MATCH_PREFIX
            ? ilSeoRedirectPath::prefixCovers($source, ilSeoRedirectPath::pathOf($target))
            : $target === $source;
        if ($loops) {
            return ["errors" => [["redirect_err_self"]], "warnings" => []];
        }

        return $this->isChain($target, $own_id)
            ? ["errors" => [], "warnings" => [["redirect_warn_chain", $target]]]
            : $none;
    }

    /**
     * Whether another active entry answers the destination, so the visitor
     * would need a second hop that is never followed.
     * @param string $target a source key
     * @param int|null $own_id
     * @return bool
     */
    public function isChain(string $target, ?int $own_id = null): bool
    {
        $parts = explode("?", $target, 2);
        $hit = $this->repository->findForRequest($parts[0], $parts[1] ?? "");

        return $hit !== null && (int) $hit["redirect_id"] !== $own_id;
    }

    /**
     * What a source would shadow if it were stored: a live permalink, a
     * special page, a generated file, the start page or a core shortlink.
     * @param string $source normalised
     * @param string $match
     * @return array<int,array<int,string>>
     */
    private function sourceConflicts(string $source, string $match): array
    {
        $path = ilSeoRedirectPath::pathOf($source);
        $has_query = $source !== $path;
        if ($path === "/" && !$has_query) {
            return [["redirect_err_root"]];
        }
        if ($match === ilSeoRedirectPath::MATCH_PREFIX && $path === "/") {
            return [["redirect_err_prefix_root"]];
        }
        if ($has_query) {
            return [];
        }

        $slug = trim($path, "/");
        if (ilSeoSitemapBuilderCronJob::resolveStaticFile($slug) !== null) {
            return [["redirect_err_static", $slug]];
        }

        $permalink = $slug . "/";
        $resolver = new ilSeoPermalinkResolver($this->db);
        if ($resolver->fetchByPermalink($permalink) !== null || HandlerFactory::forPermalink($permalink) !== null) {
            return [["redirect_err_permalink", $permalink]];
        }

        if ($match === ilSeoRedirectPath::MATCH_PREFIX) {
            $res = $this->db->query(
                "SELECT permalink FROM " . ilSeoPlugin::TABLE_DATA . " WHERE "
                . $this->db->like("permalink", "text", $permalink . "%")
            );
            $row = $this->db->fetchAssoc($res);
            if ($row !== null) {
                return [["redirect_err_permalink", (string) $row["permalink"]]];
            }
        }

        if ($match === ilSeoRedirectPath::MATCH_EXACT && (new ilSeoShortlinks($this->db))->isReserved($permalink)) {
            return [["redirect_err_shortlink", $slug]];
        }

        return [];
    }
}
