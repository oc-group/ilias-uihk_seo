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

use ilSeo\ObjectHandlers\AbstractHandler;
use ilSeo\ObjectHandlers\AbstractSpecialPageHandler;
use ilSeo\ObjectHandlers\HandlerFactory;

/**
 * Resolves an anchor href to a SEO-relevant object target. Shared by
 * ilSeoUIHookGUI::rewritePermalinks() (rewrites the anchor) and the graph
 * builder cron job (records the target as an edge instead).
 */
class ilSeoLinkTargetResolver
{
    /** @var array<string,string[]> obj_type => read-only view cmds, so an edit/moderate link is not taken for content */
    private const SECONDARY_ID_VIEW_CMDS = [
        "blog" => ["preview", "previewFullscreen"],
        "dcl" => ["renderRecord"],
        "frm" => ["viewThread"],
        "lm" => ["resume"],
        "wiki" => ["viewPage"],
    ];

    /**
     * The query keys every listing-row link may carry. A link with any other
     * key (rtoken, item_ref_id, sort_by, a secondary-id key, ...) carries state
     * or targets something finer than the object's default view, so it is left
     * alone, except for the keys the object type's handler declares as
     * navigation state (AbstractHandler::getIgnoredListingQueryKeys()).
     * @var string[]
     */
    private const LISTING_QUERY_KEYS = ["baseclass", "cmdclass", "cmdnode", "ref_id", "cmd"];

    /** @var string[] base classes under which a listing row opens an object's view */
    private const LISTING_BASE_CLASSES = ["ilrepositorygui", "ilwikihandlergui"];

    /**
     * Resolve a href to a SEO target, trying the goto scheme first, then an
     * in-page ilCtrl link carrying a secondary-id key, then a plain
     * repository-listing row.
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveTarget(string $href): ?array
    {
        return self::resolveGotoTarget($href)
            ?? self::resolveSecondaryIdTarget($href)
            ?? self::resolveListingRowTarget($href);
    }

    /**
     * Resolve a href to the permalink path that replaces it, with a leading
     * slash ("/slug/", "/" for the homepage), or null when the href must stay
     * as it is: it points to another host, it names no SEO-relevant object,
     * the object has no SEO row for the language, or the stored permalink is
     * broken or shadowed by a core shortlink (see ilSeoPermalink::outgoing()).
     * Shared by the page-HTML
     * rewrite (ilSeoUIHookGUI) and the footer modification
     * (ilSeoLayoutProvider).
     * @param string $href decoded href
     * @param ilSeo $seo
     * @param string $lang DB language key (ilSeoLanguage::toDbLang())
     * @return string|null
     */
    public static function resolvePermalinkPath(string $href, ilSeo $seo, string $lang): ?string
    {
        // An external href such as example.org/goto.php/blog/5 names another
        // site's object, never this one's: leave it untouched.
        if (!self::isSameSiteHref($href)) {
            return null;
        }

        // A same-site ilCtrl link to a special page (e.g. the accessibility
        // control concept) names it by class, with no ref id to resolve.
        $link_handler = self::resolveSpecialPageLink($href);
        if ($link_handler !== null) {
            return "/" . $link_handler->getGotoRedirectTarget();
        }

        $target = self::resolveGotoTarget($href)
            ?? self::resolveSecondaryIdTarget($href)
            ?? self::resolveReaderViewTarget($href);
        if ($target === null) {
            // A listing row needs the object's type to be recognised; only an
            // object with an SEO row is worth that lookup.
            $row_ref_id = self::listingRowRefId($href);
            if ($row_ref_id === null || $seo->fetchById($row_ref_id, 0, $lang) === null) {
                return null;
            }

            $target = self::resolveListingRowTarget($href);
            if ($target === null) {
                return null;
            }
        }

        $special_handler = HandlerFactory::forType($target["type"]);
        if ($special_handler instanceof AbstractSpecialPageHandler) {
            // Special page (e.g. imprint) has no ref id.
            return "/" . $special_handler->getGotoRedirectTarget();
        }

        // Normalize to the "-" sentinel for the default-language row; a
        // literal language code would miss it.
        $data = $seo->fetchById($target["ref_id"], $target["secondary_id"], $lang);
        if ($data === null) {
            // Not handled by SEO plugin.
            return null;
        }

        $permalink = ilSeoPermalink::outgoing($data);
        if ($permalink === null) {
            // Broken or shortlink-shadowed permalink stored for this row:
            // leave the original href untouched.
            return null;
        }

        return "/" . $permalink;
    }

    /**
     * Load, ahead of the per-link lookups, the SEO rows of every object the
     * given hrefs name: one query for all of them (ilSeo::prefetch()), plus one
     * to preload the type of each listing-row object that has a row. Only
     * reads the hrefs; a link it cannot attribute to an object is skipped, and
     * resolvePermalinkPath() answers every link the same with or without this.
     * @param string[] $hrefs decoded hrefs
     * @param ilSeo $seo
     * @param string $lang DB language key (ilSeoLanguage::toDbLang())
     * @return void
     */
    public static function prefetchTargets(array $hrefs, ilSeo $seo, string $lang): void
    {
        global $DIC;

        $keys = [];
        $listing_ref_ids = [];
        foreach ($hrefs as $href) {
            if (!self::isSameSiteHref($href)) {
                continue;
            }

            $target = self::resolveGotoTarget($href)
                ?? self::resolveSecondaryIdTarget($href)
                ?? self::resolveReaderViewTarget($href);
            if ($target !== null) {
                // A special page has no ref id: nothing to load for it.
                if ($target["ref_id"] > 0) {
                    $keys[] = [$target["ref_id"], $target["secondary_id"]];
                }
                continue;
            }

            $ref_id = self::listingRowRefId($href);
            if ($ref_id !== null) {
                $keys[] = [$ref_id, 0];
                $listing_ref_ids[$ref_id] = true;
            }
        }

        $seo->prefetch($keys, $lang);

        $with_row = array_filter(
            array_keys($listing_ref_ids),
            static fn (int $ref_id): bool => $seo->fetchById($ref_id, 0, $lang) !== null
        );
        if ($with_row !== []) {
            $DIC["ilObjDataCache"]->preloadReferenceCache($with_row, false);
        }
    }

    /**
     * Match a same-site ilias.php link that opens a special page by its
     * baseClass (and cmdClass), for the special pages with no goto target.
     * The match is the handler's own (AbstractSpecialPageHandler::isBaseClass()).
     * Extra query keys (cmdNode, cmd) do not matter: the page has no state.
     * @param string $href
     * @return AbstractSpecialPageHandler|null
     */
    private static function resolveSpecialPageLink(string $href): ?AbstractSpecialPageHandler
    {
        $parts = parse_url($href);
        if (
            $parts === false
            || isset($parts["fragment"])
            || !isset($parts["query"])
            || !self::isIliasEntryPointPath($parts["path"] ?? "")
        ) {
            return null;
        }

        parse_str($parts["query"], $query);
        $query = array_change_key_case($query);
        if (!is_string($query["baseclass"] ?? null) || (isset($query["cmdclass"]) && !is_string($query["cmdclass"]))) {
            return null;
        }

        return HandlerFactory::forBaseClass($query["baseclass"], $query["cmdclass"] ?? "");
    }

    /**
     * Match a repository-listing row link: a same-site ilias.php link that
     * opens one object's default view and nothing finer. The conditions, all
     * required:
     *  - the path is ilias.php, on this host or relative, with no fragment;
     *  - the base class, when present, is ilrepositorygui or ilwikihandlergui;
     *  - the query holds only baseClass, cmdClass, cmdNode, ref_id and cmd
     *    (so no rtoken, item_ref_id, sort or secondary-id key);
     *  - ref_id is one positive integer;
     *  - cmdClass is absent or is the object type's own GUI class
     *    (AbstractHandler::isOwnGuiClass(), case-insensitive), so a tab or
     *    sub-screen link such as Export (cmdClass=ilexportgui) stays native;
     *  - cmd is empty, or is the object type's own default-view command
     *    (AbstractHandler::getDefaultViewCmd(), case-insensitive).
     * The secondary id is always 0: the row names the object itself. Whether
     * that object has a permalink is the caller's lookup.
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveListingRowTarget(string $href): ?array
    {
        $row = self::listingRowCandidate($href);
        if ($row === null) {
            return null;
        }

        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        $query = array_change_key_case($query);
        $type = ilObject::_lookupType($row["ref_id"], true);
        $handler = HandlerFactory::forType($type);
        if (array_diff($row["extra_keys"], $handler->getIgnoredListingQueryKeys()) !== []) {
            return null;
        }

        if (!self::opensDefaultView($handler, strtolower($query["cmd"] ?? ""), strtolower($query["cmdclass"] ?? ""))) {
            return null;
        }

        return ["type" => $type, "ref_id" => $row["ref_id"], "secondary_id" => 0];
    }

    /**
     * The ref id of a repository-listing row link, from the link alone (no
     * lookup): the conditions of resolveListingRowTarget() that read only the
     * href. Null when the href is not such a link.
     * @param string $href
     * @return int|null
     */
    private static function listingRowRefId(string $href): ?int
    {
        return self::listingRowCandidate($href)["ref_id"] ?? null;
    }

    /**
     * The conditions of a repository-listing row link that read only the
     * href: the ref id, and the lower-case query keys beyond
     * LISTING_QUERY_KEYS. Those extra keys are acceptable only when the object
     * type's handler declares them navigation state, which needs the type and
     * is decided by resolveListingRowTarget().
     * @param string $href
     * @return array{ref_id: int, extra_keys: string[]}|null
     */
    private static function listingRowCandidate(string $href): ?array
    {
        $parts = parse_url($href);
        if (
            $parts === false
            || isset($parts["fragment"])
            || !isset($parts["query"])
            || !self::isSameSiteHref($href)
            || !self::isIliasEntryPointPath((string) ($parts["path"] ?? ""))
        ) {
            return null;
        }

        parse_str($parts["query"], $query);
        $extra_keys = [];
        foreach ($query as $key => $value) {
            if (!is_string($value)) {
                return null;
            }
            if (!in_array(strtolower((string) $key), self::LISTING_QUERY_KEYS, true)) {
                $extra_keys[] = strtolower((string) $key);
            }
        }

        $query = array_change_key_case($query);
        if (!isset($query["ref_id"]) || !ctype_digit($query["ref_id"]) || (int) $query["ref_id"] < 1) {
            return null;
        }

        if (isset($query["baseclass"]) && !in_array(strtolower($query["baseclass"]), self::LISTING_BASE_CLASSES, true)) {
            return null;
        }

        return ["ref_id" => (int) $query["ref_id"], "extra_keys" => $extra_keys];
    }

    /**
     * Whether a command and a command class, both lower case, open the
     * object type's own default view: the command is empty or the type's
     * default-view command, and the command class is empty or names the
     * type's own GUI class (both decided by the type's handler).
     * @param AbstractHandler $handler
     * @param string $cmd
     * @param string $cmd_class
     * @return bool
     */
    private static function opensDefaultView(AbstractHandler $handler, string $cmd, string $cmd_class): bool
    {
        if ($cmd !== "" && $cmd !== $handler->getDefaultViewCmd()) {
            return false;
        }

        return $cmd_class === "" || $handler->isOwnGuiClass($cmd_class);
    }

    /**
     * Whether a URL path is this installation's ilias.php entry point,
     * relative or under the configured base path.
     * @param string $path
     * @return bool
     */
    private static function isIliasEntryPointPath(string $path): bool
    {
        $base_path = defined("ILIAS_HTTP_PATH") ? (string) parse_url((string) ILIAS_HTTP_PATH, PHP_URL_PATH) : "";
        if ($base_path !== "" && str_starts_with($path, $base_path)) {
            $path = substr($path, strlen($base_path));
        }

        return preg_match('#^(?:\./|/)?ilias\.php$#', $path) === 1;
    }

    /**
     * Match the goto.php/go/ static-URL scheme, /go/xyz/123, /goto.php/xyz/123,
     * or /goto.php?target=xyz_123[_456]. The target parameter may follow
     * others (/goto.php?client_id=abc&target=xyz_123).
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveGotoTarget(string $href): ?array
    {
        if (preg_match("/\/go(?:to\.php)?\/([a-z]+)\/([0-9]+)(?:\/([0-9]+))?/", $href, $matches)) {
            return [
                "type" => $matches[1],
                "ref_id" => (int) $matches[2],
                "secondary_id" => isset($matches[3]) ? (int) $matches[3] : 0,
            ];
        }

        if (preg_match("/goto\.php\?(?:[^&#]*&)*target=([a-z]+)_([0-9]+)(?:_([0-9]+))?/", $href, $matches)) {
            return [
                "type" => $matches[1],
                "ref_id" => (int) $matches[2],
                "secondary_id" => isset($matches[3]) ? (int) $matches[3] : 0,
            ];
        }

        return null;
    }

    /**
     * Match an in-page ilCtrl link carrying "ref_id" plus a
     * ilSeo::SECONDARY_ID_KEYS param, gated by SECONDARY_ID_VIEW_CMDS so an
     * edit/moderate action is never mistaken for the content view.
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveSecondaryIdTarget(string $href): ?array
    {
        $link = self::secondaryIdLink($href);
        if ($link === null) {
            return null;
        }

        // Mirrors ilSeo::SECONDARY_ID_KEYS' keys; a mismatch surfaces as a
        // static-analysis error, not a silent gap.
        $allowed_cmds = array_map("strtolower", self::SECONDARY_ID_VIEW_CMDS[$link["target"]["type"]]);
        // Not a read-only view cmd for this type (e.g. edit/moderate/delete):
        // never rewrite.
        return in_array($link["cmd"], $allowed_cmds, true) ? $link["target"] : null;
    }

    /**
     * Match an in-page ilCtrl link to a secondary page that is not a view
     * command, but through which the current user can only ever reach the
     * public view of that same page (AbstractHandler::opensViewForReader(): a
     * blog posting's edit link for a user without write permission). It
     * depends on the current user, so it is not part of resolveTarget().
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveReaderViewTarget(string $href): ?array
    {
        $link = self::secondaryIdLink($href);
        if ($link === null) {
            return null;
        }

        $handler = HandlerFactory::forType($link["target"]["type"]);
        return $handler->opensViewForReader($link["cmd_class"], $link["cmd"], $link["target"]["ref_id"])
            ? $link["target"]
            : null;
    }

    /**
     * Read an in-page ilCtrl link carrying "ref_id" plus a
     * ilSeo::SECONDARY_ID_KEYS param.
     * @param string $href
     * @return array{cmd: string, cmd_class: string, target: array{type: string, ref_id: int, secondary_id: int}}|null
     */
    private static function secondaryIdLink(string $href): ?array
    {
        $query_string = parse_url($href, PHP_URL_QUERY);
        if (!is_string($query_string) || $query_string === "") {
            return null;
        }

        parse_str($query_string, $query);
        if (!isset($query["ref_id"]) || $query["ref_id"] === "") {
            return null;
        }

        foreach (ilSeo::SECONDARY_ID_KEYS as $type => $param_name) {
            if (!isset($query[$param_name]) || $query[$param_name] === "") {
                continue;
            }

            return [
                "cmd" => strtolower((string) ($query["cmd"] ?? "")),
                "cmd_class" => strtolower((string) ($query["cmdClass"] ?? "")),
                "target" => [
                    "type" => $type,
                    "ref_id" => (int) $query["ref_id"],
                    "secondary_id" => (int) $query[$param_name],
                ],
            ];
        }

        return null;
    }

    /**
     * Resolve one getInternalLinks() entry (author-inserted <IntLink>) to a
     * graph edge target. Distinct input shape from resolveTarget() above (a
     * structured array, not an href), kept as its own method rather than folded
     * into the goto-URL parsers.
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param array{Target: string, Type: string, TargetFrame?: string, Anchor?: string} $int_link
     * @return array{ref_id: int, secondary_id: int}|null
     */
    public static function resolveIntLinkTarget(array $int_link): ?array
    {
        $id = self::lastIdSegment((string) ($int_link["Target"] ?? ""));
        if ($id === null) {
            return null;
        }

        return match ($int_link["Type"] ?? "") {
            // Despite the "obj" in Target, the trailing id is already a ref_id,
            // not an obj_id: no _getAllReferences() hop needed.
            "RepositoryItem" => self::firstSeoEnabledRef([$id], 0),
            // The trailing id is the lm page's own obj_id; the container ref_id
            // still needs the lm_id lookup.
            "PageObject" => self::resolveViaContainer(ilLMObject::_lookupContObjID($id), $id),
            // Same shape as PageObject, container resolved via the wiki's own
            // id lookup.
            "WikiPage" => self::resolveViaContainer((int) (ilWikiPage::lookupWikiId($id) ?? 0), $id),
            default => null,
        };
    }

    /**
     * Resolve one <ExtLink Href="..."> (author-inserted external link) to a
     * graph edge target, only when the href is same-site and matches one of
     * this plugin's own stored permalinks. ILIAS core's own ExtLinkMapper only
     * recognizes goto.php/go/ URL shapes, not this plugin's rewritten
     * permalinks, so it cannot be reused here.
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param string $href
     * @return array{ref_id: int, secondary_id: int}|null
     */
    public static function resolveExtLinkTarget(string $href): ?array
    {
        global $DIC;

        if (!self::isSameSiteHref($href)) {
            return null;
        }

        $permalink = self::extractPermalinkPath($href);
        if ($permalink === null) {
            return null;
        }

        $data = (new ilSeoPermalinkResolver($DIC->database()))->fetchByPermalink($permalink);
        return $data !== null
            ? ["ref_id" => (int) $data["ref_id"], "secondary_id" => (int) $data["secondary_id"]]
            : null;
    }

    /**
     * The numeric id embedded in an "il_..." Target string is always its last
     * "_"-separated segment, regardless of type (same technique ilPageLinker's
     * own getLinkXML() and LinkManager's copy-mapping use to read it back).
     * @param string $target
     * @return int|null
     */
    private static function lastIdSegment(string $target): ?int
    {
        if (!str_starts_with($target, "il_")) {
            return null;
        }

        // $target already passed str_starts_with() above, so explode() is
        // always non-empty and end() can never be false here.
        $parts = explode("_", $target);
        $last = end($parts);
        return ctype_digit($last) ? (int) $last : null;
    }

    /**
     * Resolve a PageObject/WikiPage Target's container id to a ref_id, then
     * apply the same SEO-enabled tie-break as the RepositoryItem case.
     * @param int $container_obj_id
     * @param int $secondary_id
     * @return array{ref_id: int, secondary_id: int}|null
     */
    private static function resolveViaContainer(int $container_obj_id, int $secondary_id): ?array
    {
        if ($container_obj_id === 0) {
            return null;
        }

        return self::firstSeoEnabledRef(array_values(ilObject::_getAllReferences($container_obj_id)), $secondary_id);
    }

    /**
     * An object can have multiple references; only one worth recording as a
     * graph edge target: the first that is itself SEO-enabled at this
     * secondary_id.
     * @param int[] $ref_ids
     * @param int $secondary_id
     * @return array{ref_id: int, secondary_id: int}|null
     */
    private static function firstSeoEnabledRef(array $ref_ids, int $secondary_id): ?array
    {
        $seo = new ilSeo();
        foreach ($ref_ids as $ref_id) {
            if ($seo->fetchById($ref_id, $secondary_id) !== null) {
                return ["ref_id" => $ref_id, "secondary_id" => $secondary_id];
            }
        }

        return null;
    }

    /**
     * A relative href (no host at all) is same-site by definition; an absolute
     * one must match this installation's own configured host.
     * @param string $href
     * @return bool
     */
    public static function isSameSiteHref(string $href): bool
    {
        $host = parse_url($href, PHP_URL_HOST);
        if ($host === null || $host === false) {
            return true;
        }

        return defined("ILIAS_HTTP_PATH") && $host === parse_url((string) ILIAS_HTTP_PATH, PHP_URL_HOST);
    }

    /**
     * Strip scheme/host and ILIAS_HTTP_PATH's own base path, normalizing to the
     * trailing-slash shape ilSeoPermalinkResolver::fetchByPermalink() expects
     * (mirrors go.php's own "$page" shape, which is always "/"-terminated).
     * @param string $href
     * @return string|null
     */
    private static function extractPermalinkPath(string $href): ?string
    {
        $path = (string) parse_url($href, PHP_URL_PATH);
        if ($path === "") {
            return null;
        }

        $base_path = defined("ILIAS_HTTP_PATH") ? (string) parse_url((string) ILIAS_HTTP_PATH, PHP_URL_PATH) : "";
        if ($base_path !== "" && str_starts_with($path, $base_path)) {
            $path = substr($path, strlen($base_path));
        }

        $path = ltrim($path, "/");
        if ($path === "") {
            // The site root: fetchByPermalink("") is exactly how it finds a
            // homepage row.
            return "";
        }

        return str_ends_with($path, "/") ? $path : $path . "/";
    }
}
