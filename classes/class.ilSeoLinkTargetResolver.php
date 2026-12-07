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

class ilSeoLinkTargetResolver
{
    /**
     * Any other key carries state or a finer target, except the handler's navigation keys.
     * @var string[]
     */
    private const LISTING_QUERY_KEYS = ["baseclass", "cmdclass", "cmdnode", "ref_id", "cmd"];

    /** @var string[] base classes under which a listing row opens an object's view */
    private const LISTING_BASE_CLASSES = ["ilrepositorygui", "ilwikihandlergui"];

    /**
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
     * null: the href must stay as it is.
     *
     * @param string $href decoded href
     * @param ilSeo $seo
     * @param string $lang DB language key (ilSeoLanguage::toDbLang())
     * @return string|null
     */
    public static function resolvePermalinkPath(string $href, ilSeo $seo, string $lang): ?string
    {
        // Another host's goto link names another site's object.
        if (!self::isSameSiteHref($href)) {
            return null;
        }

        // Special pages are named by class, with no ref_id.
        $link_handler = self::resolveSpecialPageLink($href);
        if ($link_handler !== null) {
            return "/" . $link_handler->getGotoRedirectTarget();
        }

        $target = self::resolveGotoTarget($href)
            ?? self::resolveSecondaryIdTarget($href)
            ?? self::resolveReaderViewTarget($href);
        if ($target === null) {
            // Only objects with an SEO row are worth the type lookup.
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
            // Special pages have no ref_id.
            return "/" . $special_handler->getGotoRedirectTarget();
        }

        // "-" keys the default-language row.
        $data = $seo->fetchById($target["ref_id"], $target["secondary_id"], $lang);
        if ($data === null) {
            // Not handled by the SEO plugin.
            return null;
        }

        $permalink = ilSeoPermalink::outgoing($data);
        if ($permalink === null) {
            // Broken or shadowed permalink: keep the original href.
            return null;
        }

        return "/" . $permalink;
    }

    /**
     * Optimisation only: results are the same without it.
     *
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
                // A special page has no ref_id.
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
     * Extra query keys do not matter: the page has no state.
     *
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
     * Only an object's own default view; tab and sub-screen links stay native.
     *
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
        if (!$handler->acceptsListingQueryKeys($row["extra_keys"])) {
            return null;
        }

        if (!self::opensDefaultView($handler, strtolower($query["cmd"] ?? ""), strtolower($query["cmdclass"] ?? ""))) {
            return null;
        }

        return ["type" => $type, "ref_id" => $row["ref_id"], "secondary_id" => 0];
    }

    /**
     * @param string $href
     * @return int|null
     */
    private static function listingRowRefId(string $href): ?int
    {
        return self::listingRowCandidate($href)["ref_id"] ?? null;
    }

    /**
     * Extra keys are accepted only if the type's handler declares them navigation state.
     *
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
     * Gated on view commands, so edit or moderate links are never rewritten.
     *
     * @param string $href
     * @return array{type: string, ref_id: int, secondary_id: int}|null
     */
    public static function resolveSecondaryIdTarget(string $href): ?array
    {
        $link = self::secondaryIdLink($href);
        if ($link === null) {
            return null;
        }

        $handler = HandlerFactory::forType($link["target"]["type"]);
        $allowed_cmds = array_map("strtolower", $handler->getSecondaryViewCmds());
        // Not a view command: never rewrite.
        return in_array($link["cmd"], $allowed_cmds, true) ? $link["target"] : null;
    }

    /**
     * Depends on the current user, so not part of resolveTarget().
     *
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
            // The trailing id is already a ref_id, despite the "obj" in Target.
            "RepositoryItem" => self::firstSeoEnabledRef([$id], 0),
            "PageObject" => self::resolveViaContainer(ilLMObject::_lookupContObjID($id), $id),
            "WikiPage" => self::resolveViaContainer((int) (ilWikiPage::lookupWikiId($id) ?? 0), $id),
            default => null,
        };
    }

    /**
     * Core's ExtLinkMapper only knows goto.php and go/ URLs.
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
     * The id is always the last "_" segment, whatever the type.
     *
     * @param string $target
     * @return int|null
     */
    private static function lastIdSegment(string $target): ?int
    {
        if (!str_starts_with($target, "il_")) {
            return null;
        }

        // str_starts_with() passed above, so end() cannot be false.
        $parts = explode("_", $target);
        $last = end($parts);
        return ctype_digit($last) ? (int) $last : null;
    }

    /**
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
     * Among several references, the first SEO-enabled one.
     *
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
     * Same trailing-slash shape as go.php's $page.
     *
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
            // "" is how fetchByPermalink() finds the homepage row.
            return "";
        }

        return str_ends_with($path, "/") ? $path : $path . "/";
    }
}
