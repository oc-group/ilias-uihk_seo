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

class ilSeo
{
    /** @var array<string,string> obj_type => id_key */
    public const SECONDARY_ID_KEYS = [
        "blog" => "blpg",
        "dcl" => "record_id",
        "frm" => "thr_pk",
        "lm" => "obj_id",
        "wiki" => "wpg_id",
    ];

    /** @var ilDBInterface */
    protected ilDBInterface $db;

    /** @var ilLanguage */
    protected ilLanguage $lng;

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    /** @var array<int,array<string,mixed>> */
    protected array $redirect_notices = [];

    /** @var array<string, array<string, mixed>|null> cache of web data */
    protected static array $pages = [];

    public function __construct()
    {
        global $DIC;

        $this->db = $DIC->database();
        $this->lng = $DIC->language();

        $this->plugin = ilSeoPlugin::getInstance();
    }

    /**
     * A permalink request always is: go.php dispatched it to the public view.
     *
     * @return bool
     */
    public static function isPageIntendedForWeb(): bool
    {
        if (defined("IL_SEO_PERMALINK_REQUEST")) {
            return true;
        }

        return self::isContentScreenRequest();
    }

    /**
     * @return bool
     */
    private static function isContentScreenRequest(): bool
    {
        global $DIC;

        $screen_id = $DIC->help()->getScreenId();
        $handler = HandlerFactory::forType(self::resolveObjTypeFromRequest());

        if ($handler->isContentScreen($screen_id)) {
            return true;
        }

        $logger = ilLoggerFactory::getLogger(ilSeoPlugin::PLUGIN_ID);
        $logger->debug("Screen id not intended for web: '{$screen_id}'");
        return false;
    }

    /**
     * @return string obj_type, or "" when "ref_id" is absent (e.g. imprint,
     *     login/logout)
     */
    private static function resolveObjTypeFromRequest(): string
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("ref_id")) {
            return "";
        }

        $ref_id = $query->retrieve("ref_id", $DIC->refinery()->kindlyTo()->int());
        return (string) ilObject::_lookupType($ref_id, true);
    }

    /**
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param int $ref_id
     * @return bool
     */
    public function hasPublicAccess(int $ref_id): bool
    {
        global $DIC;

        $access = $DIC->access();

        return $access->checkAccessOfUser(ANONYMOUS_USER_ID, "read", "", $ref_id);
    }

    /**
     * @param string $type of the object
     * @return ilSeoSecondaryComponent|null secondary key and id
     */
    public function getSecondaryComponentFromRequest(string $type): ?ilSeoSecondaryComponent
    {
        global $DIC;

        $key = self::SECONDARY_ID_KEYS[$type] ?? null;
        if ($key == null) {
            return null;
        }

        $query = $DIC->http()->wrapper()->query();

        if ($query->has($key)) {
            return new ilSeoSecondaryComponent(
                $key,
                $query->retrieve($key, $DIC->refinery()->kindlyTo()->int())
            );
        }

        if ($type === "wiki") {
            // Wiki pages are also addressed by title ("page") or by neither parameter.
            $resolved = $this->getWikiSecondaryComponentFromPageParam()
                ?? $this->getWikiSecondaryComponentFromStartPage();
            if ($resolved !== null) {
                return $resolved;
            }
        }

        return null;
    }

    /**
     * @return ilSeoSecondaryComponent|null
     */
    private function getWikiSecondaryComponentFromPageParam(): ?ilSeoSecondaryComponent
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("page") || !$query->has("ref_id")) {
            return null;
        }

        $refinery = $DIC->refinery();
        $ref_id = $query->retrieve("ref_id", $refinery->kindlyTo()->int());
        $page_title = $query->retrieve("page", $refinery->kindlyTo()->string());

        if ($page_title === "") {
            return null;
        }

        $wiki_id = ilObject::_lookupObjId($ref_id);
        $wpg_id = ilWikiPage::getPageIdForTitle($wiki_id, ilWikiUtil::makeDbTitle($page_title));

        return $wpg_id !== null
            ? new ilSeoSecondaryComponent(self::SECONDARY_ID_KEYS["wiki"], $wpg_id)
            : null;
    }

    /**
     * Mirrors NavigationManager's start-page fallback.
     *
     * @return ilSeoSecondaryComponent|null
     */
    private function getWikiSecondaryComponentFromStartPage(): ?ilSeoSecondaryComponent
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has("ref_id") || $query->has("wpg_id") || $query->has("page")) {
            return null;
        }

        $refinery = $DIC->refinery();
        $cmd_class = $query->has("cmdClass")
            ? strtolower($query->retrieve("cmdClass", $refinery->kindlyTo()->string()))
            : "";
        $cmd = $query->has("cmd") ? $query->retrieve("cmd", $refinery->kindlyTo()->string()) : "";

        $is_wiki_page_view = ($cmd_class === "ilobjwikigui" && $cmd === "viewPage")
            || ($cmd_class === "ilwikipagegui" && $cmd === "viewPage");
        if (!$is_wiki_page_view) {
            return null;
        }

        $ref_id = $query->retrieve("ref_id", $refinery->kindlyTo()->int());
        $wiki_id = ilObject::_lookupObjId($ref_id);
        $wpg_id = ilWikiPage::getPageIdForTitle($wiki_id, ilObjWiki::_lookupStartPage($wiki_id));

        return $wpg_id !== null
            ? new ilSeoSecondaryComponent(self::SECONDARY_ID_KEYS["wiki"], $wpg_id)
            : null;
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang raw DB value, "-" for the default-language row
     * @return string
     */
    private static function cacheKey(int $ref_id, int $secondary_id, string $lang): string
    {
        return "{$ref_id}.{$secondary_id}.{$lang}";
    }

    /**
     * Every write or delete must call this: nothing else invalidates the cache.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return void
     */
    private static function forgetCached(int $ref_id, int $secondary_id, string $lang): void
    {
        unset(self::$pages[self::cacheKey($ref_id, $secondary_id, $lang)]);
    }

    /**
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return array<string, mixed>|null
     */
    public function fetchById(int $ref_id, int $secondary_id = 0, string $lang = "-"): ?array
    {
        $key = self::cacheKey($ref_id, $secondary_id, $lang);

        // null is a cached "no row", so not isset().
        if (array_key_exists($key, self::$pages)) {
            return self::$pages[$key];
        }

        $res = $this->db->queryF(
            "SELECT * FROM " . ilSeoPlugin::TABLE_DATA . " WHERE ref_id = %s AND secondary_id = %s AND lang = %s;",
            ["integer", "integer", "text"],
            [$ref_id, $secondary_id, $lang]
        );

        $data = $this->db->fetchAssoc($res) ?? null;

        self::$pages[$key] = $data;
        return $data;
    }

    /** @var int most keys one prefetch() query carries */
    private const PREFETCH_CHUNK = 500;

    /**
     * Two independent IN lists may return unasked key pairs; they are real rows, so cached too.
     *
     * @param list<array{0: int, 1: int}> $keys [ref_id, secondary_id] pairs
     * @param string $lang raw DB value, "-" for the default-language row
     * @return void
     */
    public function prefetch(array $keys, string $lang): void
    {
        $missing = [];
        foreach ($keys as [$ref_id, $secondary_id]) {
            $key = self::cacheKey($ref_id, $secondary_id, $lang);
            if (!array_key_exists($key, self::$pages)) {
                $missing[$key] = [$ref_id, $secondary_id];
            }
        }

        foreach (array_chunk($missing, self::PREFETCH_CHUNK, true) as $chunk) {
            $res = $this->db->query(
                "SELECT * FROM " . ilSeoPlugin::TABLE_DATA
                . " WHERE lang = " . $this->db->quote($lang, "text")
                . " AND " . $this->db->in("ref_id", array_unique(array_column($chunk, 0)), false, "integer")
                . " AND " . $this->db->in("secondary_id", array_unique(array_column($chunk, 1)), false, "integer")
            );
            while ($data = $this->db->fetchAssoc($res)) {
                self::$pages[self::cacheKey((int) $data["ref_id"], (int) $data["secondary_id"], (string) $data["lang"])] = $data;
            }
            foreach (array_keys($chunk) as $key) {
                if (!array_key_exists($key, self::$pages)) {
                    self::$pages[$key] = null;
                }
            }
        }
    }

    /**
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @return list<array{ref_id:int, secondary_id:int, lang:string,
     *     type:string, title:string, permalink:string, robots:string}>
     */
    public function fetchAllRows(): array
    {
        $rows = [];

        $res = $this->db->query(
            "SELECT ref_id, secondary_id, lang, type, title, permalink, robots FROM " . ilSeoPlugin::TABLE_DATA
        );
        while ($row = $this->db->fetchAssoc($res)) {
            $rows[] = [
                "ref_id" => (int) $row["ref_id"],
                "secondary_id" => (int) $row["secondary_id"],
                "lang" => (string) $row["lang"],
                "type" => (string) $row["type"],
                "title" => (string) $row["title"],
                "permalink" => (string) $row["permalink"],
                "robots" => (string) $row["robots"],
            ];
        }

        return $rows;
    }

    /**
     * Unfiltered: deactivated languages are reported too.
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param int $ref_id
     * @param int $secondary_id
     * @return string[]
     */
    public function fetchLangsFor(int $ref_id, int $secondary_id = 0): array
    {
        $res = $this->db->queryF(
            "SELECT DISTINCT lang FROM " . ilSeoPlugin::TABLE_DATA . " WHERE ref_id = %s AND secondary_id = %s;",
            ["integer", "integer"],
            [$ref_id, $secondary_id]
        );

        $langs = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $langs[] = ($row["lang"] === "-") ? ilSeoLanguage::getDefaultLang() : $row["lang"];
        }

        return $langs;
    }

    /**
     * @return array<string,int> lang => page count
     */
    public function countByLanguage(): array
    {
        $counts = [];

        $res = $this->db->query(
            "SELECT lang, COUNT(*) AS cnt FROM " . ilSeoPlugin::TABLE_DATA . " GROUP BY lang"
        );
        while ($row = $this->db->fetchAssoc($res)) {
            $counts[$row["lang"]] = (int) $row["cnt"];
        }

        return $counts;
    }

    /**
     * Denominator of the per-language translation percentages.
     *
     * @return int
     */
    public function countDistinctPages(): int
    {
        $res = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM (
                SELECT DISTINCT ref_id, secondary_id FROM " . ilSeoPlugin::TABLE_DATA . "
            ) t"
        );
        $row = $this->db->fetchAssoc($res);

        return (int) ($row["cnt"] ?? 0);
    }

    /**
     * Keys are "<ref_id>.<secondary_id>".
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param string[] $object_level_types type values matched only at
     *     secondary_id = 0
     * @param string[] $sub_page_types type values matched only at secondary_id
     *     <> 0
     * @return array<string,bool> "<ref_id>.<secondary_id>" => true
     */
    public function fetchCrawlableKeys(array $object_level_types, array $sub_page_types): array
    {
        $res = $this->db->query(
            "SELECT DISTINCT ref_id, secondary_id FROM " . ilSeoPlugin::TABLE_DATA . "
            WHERE (" . $this->db->in("type", $object_level_types, false, "text") . " AND secondary_id = 0)
            OR (" . $this->db->in("type", $sub_page_types, false, "text") . " AND secondary_id <> 0)"
        );

        $keys = [];
        while ($row = $this->db->fetchAssoc($res)) {
            $keys[(int) $row["ref_id"] . "." . (int) $row["secondary_id"]] = true;
        }

        return $keys;
    }

    /**
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * @param string $type the SEO row's own "type" column value
     * @param int[] $secondary_ids
     * @param string $lang DB lang value, "-" for the default-language sentinel
     * @return array<int, string> secondary_id => last-changed date in the DB's
     *     own datetime format, only for the secondary_ids the handler actually
     *     reports
     */
    public function lastChangeForType(string $type, array $secondary_ids, string $lang): array
    {
        return HandlerFactory::forType($type)->lastChangesFor($secondary_ids, $lang);
    }

    /**
     * Separate from save() so the homepage flow can test uniqueness before writing.
     *
     * @param string $permalink
     * @param int $ref_id the row that would claim it; excluded from the
     *     collision check
     * @param int $secondary_id
     * @return bool
     */
    public function isPermalinkTaken(string $permalink, int $ref_id, int $secondary_id): bool
    {
        $res = $this->db->queryF(
            "SELECT * FROM " . ilSeoPlugin::TABLE_DATA . "
            WHERE permalink = %s
            AND NOT (ref_id = %s AND secondary_id = %s)",
            ["text", "integer", "integer"],
            [$permalink, $ref_id, $secondary_id]
        );

        return $this->db->fetchAssoc($res) !== null;
    }

    /**
     * $is_homepage tells a deliberately empty permalink from a blank one.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @param string $permalink
     * @param string $title
     * @param string $description
     * @param string $robots index, follow
     * @param int $priority
     * @param string $frequency
     * @param bool $is_homepage whether this row is the one page marked as the
     *     site's homepage
     * @return bool success
     */
    public function save(
        int $ref_id,
        int $secondary_id,
        string $lang,
        string $permalink,
        string $title,
        string $description,
        string $robots,
        int $priority,
        string $frequency,
        bool $is_homepage = false
    ): bool {
        if (!ilSeoPermalink::isValid($permalink, $is_homepage) || ilSeoPermalink::isReserved($permalink)) {
            return false;
        }

        try {
            if ($this->isPermalinkTaken($permalink, $ref_id, $secondary_id)) {
                // lang is excluded, so a stale row in another language is not read as a self-match.
                return false;
            }

            $this->db->replace(
                ilSeoPlugin::TABLE_DATA,
                [
                    "ref_id" => ["integer", $ref_id],
                    "secondary_id" => ["integer", $secondary_id],
                    "lang" => ["text", $lang],
                ],
                [
                    "permalink" => ["text", $permalink],
                    "title" => ["text", $title],
                    "description" => ["text", $description],
                    "robots" => ["text", $robots],
                    "priority" => ["integer", $priority],
                    "frequency" => ["text", $frequency],
                    "type" => ["text", ilObject::_lookupType($ref_id, true)],
                ]
            );

            self::forgetCached($ref_id, $secondary_id, $lang);

            // The homepage "" is no address to redirect from, so no history.
            if ($permalink !== "") {
                $this->db->insert(
                    ilSeoPlugin::TABLE_HISTORY,
                    [
                        "permalink" => ["text", $permalink],
                        "ref_id" => ["integer", $ref_id],
                        "secondary_id" => ["integer", $secondary_id],
                        "lang" => ["text", $lang],
                        "timestamp" => ["integer", strtotime("now")],
                        "title" => ["text", $title],
                        "description" => ["text", $description],
                    ]
                );
            }

            $this->resolveRedirects($permalink, $ref_id, $title);

            return true;
        } catch (Exception $e) {
            // Only the log tells this apart from the collision return above.
            ilLoggerFactory::getLogger(ilSeoPlugin::PLUGIN_ID)->error("ilSeo::save() failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Never fails the save: go.php already skips redirects for live permalinks.
     *
     * @param string $permalink
     * @param int $ref_id
     * @param string $title
     * @return void
     */
    private function resolveRedirects(string $permalink, int $ref_id, string $title): void
    {
        $this->redirect_notices = [];

        try {
            $label = ilObject::_lookupType($ref_id, true) . " " . $title . " (ref_id " . $ref_id . ")";
            $this->redirect_notices = ilSeoRedirectConflicts::resolve($this->db, $permalink, $label);
            ilSeoRedirectConflicts::announce($this->redirect_notices, $permalink);
        } catch (Throwable $e) {
            ilLoggerFactory::getLogger(ilSeoPlugin::PLUGIN_ID)->error("Seo: redirect list check failed: " . $e->getMessage());
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function getRedirectNotices(): array
    {
        return $this->redirect_notices;
    }

    /**
     * @param int $ref_id
     * @param int $secondary_value
     * @param string $lang
     * @return array<string,ILIAS\UI\Component\Symbol\Icon\Icon>
     */
    public function properties(int $ref_id, int $secondary_value = 0, string $lang = "-"): array
    {
        global $DIC;

        $factory = $DIC->ui()->factory();

        $not = $this->fetchById($ref_id, $secondary_value, $lang) != null ? "" : "not_";
        $enabled_icon = $factory->symbol()->icon()->custom(
            ilUtil::getImagePath("standard/icon_{$not}ok.svg"),
            $this->plugin->txt("{$not}enabled")
        );

        $not = $this->hasPublicAccess($ref_id) ? "" : "not_";
        $public_icon = $factory->symbol()->icon()->custom(
            ilUtil::getImagePath("standard/icon_{$not}ok.svg"),
            $this->plugin->txt("page_{$not}public")
        );

        // cont_public_access is not loaded in the plugin configuration context.
        $this->lng->loadLanguageModule("content");

        return [
            $this->plugin->txt("metadata") => $enabled_icon,
            $this->lng->txt("cont_public_access") => $public_icon,
        ];
    }

    /**
     * Not save(): the permalink is untouched, so no history row or duplicate check is needed.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @param string|null $robots
     * @param int|null $priority
     * @param string|null $frequency
     * @return void
     */
    public function updateCrawlDirectives(
        int $ref_id,
        int $secondary_id,
        string $lang,
        ?string $robots,
        ?int $priority,
        ?string $frequency
    ): void {
        $values = [];

        if ($robots !== null) {
            $values["robots"] = ["text", $robots];
        }

        if ($priority !== null) {
            $values["priority"] = ["integer", $priority];
        }

        if ($frequency !== null) {
            $values["frequency"] = ["text", $frequency];
        }

        if ($values === []) {
            return;
        }

        $this->db->update(
            ilSeoPlugin::TABLE_DATA,
            $values,
            [
                "ref_id" => ["integer", $ref_id],
                "secondary_id" => ["integer", $secondary_id],
                "lang" => ["text", $lang],
            ]
        );

        self::forgetCached($ref_id, $secondary_id, $lang);
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @param string $lang
     * @return void
     */
    public function delete(
        int $ref_id,
        int $secondary_id = 0,
        string $lang = "-"
    ): void {
        $this->db->manipulateF(
            "DELETE FROM " . ilSeoPlugin::TABLE_DATA . " WHERE ref_id = %s AND secondary_id = %s AND lang = %s;",
            ["integer", "integer", "text"],
            [$ref_id, $secondary_id, $lang]
        );

        self::forgetCached($ref_id, $secondary_id, $lang);
    }

    /**
     * Languages come from the table: fetchLangsFor() merges "-" with the site code.
     *
     * @api Signature is a contract for an outside consumer: do not
     * change or remove it casually.
     * The only write among these contract methods; every other one only reads.
     * @param int $ref_id
     * @param int $secondary_id
     * @return void
     */
    public function deleteForPage(int $ref_id, int $secondary_id): void
    {
        $res = $this->db->queryF(
            "SELECT lang FROM " . ilSeoPlugin::TABLE_DATA . " WHERE ref_id = %s AND secondary_id = %s;",
            ["integer", "integer"],
            [$ref_id, $secondary_id]
        );

        while ($row = $this->db->fetchAssoc($res)) {
            $this->delete($ref_id, $secondary_id, (string) $row["lang"]);
        }
    }

    /**
     * @param int $ref_id
     * @return void
     */
    public function deleteForRefId(int $ref_id): void
    {
        $res = $this->db->queryF(
            "SELECT secondary_id, lang FROM " . ilSeoPlugin::TABLE_DATA . " WHERE ref_id = %s;",
            ["integer"],
            [$ref_id]
        );

        while ($row = $this->db->fetchAssoc($res)) {
            $this->delete($ref_id, (int) $row["secondary_id"], (string) $row["lang"]);
        }

        $this->db->manipulateF(
            "DELETE FROM " . ilSeoPlugin::TABLE_HISTORY . " WHERE ref_id = %s;",
            ["integer"],
            [$ref_id]
        );
    }
}
