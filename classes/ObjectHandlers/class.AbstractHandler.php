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

namespace ilSeo\ObjectHandlers;

/**
 * Generic per-object-type behavior: dispatch through ilRepositoryGUI to the
 * type's own GUI class with a plain command, and a generic screen-id content
 * rule. Serves every object type with no dedicated handler (e.g. a course or
 * category) and is the base class the dedicated handlers extend. A type that
 * differs overrides dispatchCmd() or the dispatch methods themselves.
 */
class AbstractHandler
{
    /** @var string */
    protected string $obj_type;

    /** @var array<string,string> obj_type => default-view command, read once per request */
    private static array $default_view_cmds = [];

    /**
     * @param string $obj_type
     * @return void
     */
    public function __construct(string $obj_type)
    {
        $this->obj_type = $obj_type;
    }

    /**
     * The secondary_id GET param name for this type, if it has one.
     * @return string|null
     */
    public function getSecondaryIdParam(): ?string
    {
        return \ilSeo::SECONDARY_ID_KEYS[$this->obj_type] ?? null;
    }

    /**
     * Populate the GET superglobal before ilInitialisation::initILIAS().
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilRepositoryGUI::class;
        $_GET["cmd"] = $this->dispatchCmd();

        $param = $this->getSecondaryIdParam();
        if ($param === null || $secondary_id === 0) {
            return;
        }

        $_GET[$param] = $secondary_id;
    }

    /**
     * Prime cmdNode and cmdClass for the type's own GUI class.
     * ilCtrl reads them once, while the ilCtrl context is built; without them
     * ilRepositoryGUI redirects back to the same URL instead of rendering.
     * @param int $secondary_id
     * @return void
     */
    public function finalizeGotoDispatch(int $secondary_id): void
    {
        $gui_class = $this->cmdNodeGuiClass();
        if ($gui_class === null) {
            return;
        }

        try {
            $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
                \ilRepositoryGUI::class,
                $gui_class,
            ]);
            $_GET["cmdClass"] = strtolower($gui_class);
        } catch (\ilCtrlException) {
            // A class missing from the ilCtrl structure is left to ilCtrl's
            // own resolution.
            unset($_GET["cmdNode"], $_GET["cmdClass"]);
        }
    }

    /**
     * The GUI class below ilRepositoryGUI that cmdNode and cmdClass name, or
     * null when the dispatch needs no priming.
     * @return class-string|null
     */
    protected function cmdNodeGuiClass(): ?string
    {
        return \ilSeoInitialisation::objectGuiClassFor($this->obj_type);
    }

    /**
     * Whether the current user may be handed the object a permalink resolved
     * to, decided by go.php after ILIAS is initialised and before the core
     * dispatch. Read permission on the object by default; a type whose
     * permalink addresses something with its own access rule overrides it.
     * A user without it who can still see the object (visible) is dispatched
     * anyway: core answers that case itself.
     * @param int $ref_id
     * @param int $secondary_id 0 for the object itself
     * @return bool
     */
    public function isAccessGranted(int $ref_id, int $secondary_id): bool
    {
        global $DIC;

        return (bool) $DIC->access()->checkAccess("read", "", $ref_id);
    }

    /**
     * The URL of core's own permalink for what this ref_id and secondary_id
     * address, which go.php hands a visitor over to when that visitor cannot
     * be served the plugin's view (no read, but visible): core's goto then
     * applies its own rule for the type (info screen, join form, login, error).
     * Built with core's static-link API, so the shape is whatever the running
     * version produces. It is a core URL on purpose: it must not be a
     * permalink of this plugin, or the visitor would be sent round in a circle.
     *
     * The object's own core link by default; a type with a sub-item core can
     * address overrides this, and falls back to this when it cannot build the
     * exact target.
     * @param int $ref_id
     * @param int $secondary_id 0 for the object itself
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        return \ilLink::_getStaticLink($ref_id, $this->obj_type);
    }

    /**
     * The command a repository listing row uses to open the object type's
     * default view, lower case, read from the "default" entry of the type's
     * ilObj<class_name>Access::_getCommands(): the command the listing's
     * title link carries. The command alone is ambiguous across types:
     * "render" is the default view of a data collection or a category, but
     * the Edit action of a blog, whose public view is "preview". Empty string
     * when the type has no such command (an empty command in a link opens the
     * default view of any type and needs no entry). Needs the object
     * definition service, so it is for call sites after initILIAS().
     * Read once per type and request.
     * @return string
     */
    public function getDefaultViewCmd(): string
    {
        return self::$default_view_cmds[$this->obj_type] ??= $this->readDefaultViewCmd();
    }

    /**
     * @return string
     */
    protected function readDefaultViewCmd(): string
    {
        global $DIC;

        $class = "ilObj" . $DIC["objDefinition"]->getClassName($this->obj_type) . "Access";
        if (!class_exists($class)) {
            return "";
        }

        foreach ($class::_getCommands() as $command) {
            if (!empty($command["default"])) {
                return strtolower((string) ($command["cmd"] ?? ""));
            }
        }

        return "";
    }

    /**
     * The commands, as ilCtrl writes them, that open the read-only view of one
     * of the type's secondary pages (a posting, a thread, a page), so that an
     * edit or moderate link to the same page is never taken for content. None
     * by default: a type without secondary pages has no such link.
     * @return string[]
     */
    public function getSecondaryViewCmds(): array
    {
        return [];
    }

    /**
     * Whether a repository listing-row link of this type that carries these
     * query keys besides the standard ones (lower case, unordered) still opens
     * the type's default view: the keys are navigation state the default view
     * ignores or merely pre-selects. The decision is on the whole set, since a
     * key that is navigation state alone can select content together with
     * another. By default only a link without extra keys qualifies.
     * @param string[] $extra_keys
     * @return bool
     */
    public function acceptsListingQueryKeys(array $extra_keys): bool
    {
        return $extra_keys === [];
    }

    /**
     * Whether a link to one of the type's secondary pages, with this command
     * class and command (both lower case), leads the current user to the
     * public view of that same page, although the command is not a view
     * command. Depends on the current user, so it is for call sites after
     * initILIAS(). False by default.
     * @param string $cmd_class
     * @param string $cmd
     * @param int $ref_id
     * @return bool
     */
    public function opensViewForReader(string $cmd_class, string $cmd, int $ref_id): bool
    {
        return false;
    }

    /**
     * Whether a cmdClass names the GUI class of the object type itself, as
     * core's object definition registers it ("ilObj<class_name>GUI"),
     * compared case-insensitively. Any other cmdClass in a link is a
     * sub-screen of the object (export, learning progress, ...), which the
     * listing-row rewrite must leave alone. False for a type the object
     * definition does not know. Needs the object definition service, so it
     * is for call sites after initILIAS().
     * @param string $cmd_class
     * @return bool
     */
    public function isOwnGuiClass(string $cmd_class): bool
    {
        global $DIC;

        $class_name = $DIC["objDefinition"]->getClassName($this->obj_type);
        return $class_name !== "" && strcasecmp("ilObj" . $class_name . "GUI", $cmd_class) === 0;
    }

    /**
     * The command a permalink dispatches to on the type's own GUI class.
     * @return string
     */
    protected function dispatchCmd(): string
    {
        return "view";
    }

    /**
     * The ilCtrl class chain and cmd that open an addressed sub-item's own
     * view. This is the link counterpart of
     * prepareGotoDispatch()/finalizeGotoDispatch(), which prime that same
     * destination for an incoming permalink. Null by default: the generic
     * fallback handler addresses no sub-item at all.
     * @return array{0: class-string[], 1: string}|null [ilCtrl class chain,
     *     cmd]
     */
    protected function getPageTarget(): ?array
    {
        return null;
    }

    /**
     * Query parameters the sub-item's view needs beyond ref_id and this type's
     * own secondary_id param. Empty by default: only a DCL record is addressed
     * by more than its own id.
     * @param int $secondary_id
     * @return array<string, int|string>
     */
    protected function getPageParams(int $secondary_id): array
    {
        return [];
    }

    /**
     * The URL of exactly the page this ref_id and secondary_id address, for the
     * call sites that must send a user back to the page they were on rather
     * than to the object holding it. The object's own permanent link when no
     * sub-item is addressed, or when this type has no sub-item view of its own.
     *
     * Deliberately no language parameter: "transl" is core's own
     * content-translation selector on exactly these screens, and a wiki or LM
     * page with no translation row in the language passed does not fall back,
     * it ends the request on error.php. The landing page resolves the language
     * the way it always has.
     * @param int $ref_id
     * @param int $secondary_id 0 for the object itself
     * @return string
     */
    public function pageUrl(int $ref_id, int $secondary_id): string
    {
        global $DIC;

        $param = $this->getSecondaryIdParam();
        if ($param === null || $secondary_id === 0) {
            return \ilLink::_getLink($ref_id);
        }

        $target = $this->getPageTarget();
        if ($target === null) {
            return \ilLink::_getLink($ref_id);
        }

        $ctrl = $DIC->ctrl();

        [$chain, $cmd] = $target;
        $leaf = $chain[count($chain) - 1];
        $params = ["ref_id" => $ref_id, $param => $secondary_id] + $this->getPageParams($secondary_id);

        foreach ($params as $key => $value) {
            $ctrl->setParameterByClass($leaf, $key, $value);
        }
        $url = $ctrl->getLinkTargetByClass($chain, $cmd);
        foreach (array_keys($params) as $key) {
            // ilCtrl keeps a parameter for the rest of the request, so a link
            // built after this one would otherwise inherit the page just left.
            $ctrl->setParameterByClass($leaf, $key, null);
        }

        return $url;
    }

    /**
     * Generic content-screen rule: known content "scr" values, or a
     * "component//" pattern (empty scr/sub_scr) excluding the anonymous
     * login/logout screens.
     * @param string $screen_id "component/scr/sub_scr", per
     *     ilHelpGUI::getScreenId()
     * @return bool
     */
    public function isContentScreen(string $screen_id): bool
    {
        [$component, $scr] = array_pad(explode("/", $screen_id, 3), 2, "");

        if (
            in_array($scr, ["content", "view_content", "forums_threads"], true)
            || ($component === "repository" && $scr !== "")
            || (bool) preg_match("/\/(\/(?!login|logout))/", $screen_id)
        ) {
            return true;
        }

        return $this->matchesContentViewSignature();
    }

    /**
     * Whether the page a permalink addresses can actually be opened by the
     * given visitor, beyond the object-level "read" permission the caller
     * already checked. True by default: only the types with a page-level gate
     * of their own override this.
     *
     * Deliberately no $lang, unlike lastChangesFor()/itemTitle():
     * ilPageObject::_writeActive() only ever writes the "-" row, and every
     * LM/Blog activation gate in core reads it with the default "-" lang, so a
     * translated COPage row's active column is never consulted at presentation
     * time. Passing $lang here would drop pages ILIAS still serves.
     * @param int $secondary_id
     * @param int $user_id visitor the reachability is judged for
     * @return bool
     */
    public function isPageReachable(int $secondary_id, int $user_id): bool
    {
        return true;
    }

    /**
     * The last-modified date of each addressed sub-item, keyed by secondary_id,
     * in the DB's own datetime format. Empty by default: only the types that
     * keep a date per sub-item override this, and a secondary_id left out of
     * the result falls back to the object-level date.
     * @param int[] $secondary_ids
     * @param string $lang SEO row language, "-" for the default sentinel
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return [];
    }

    /**
     * The title of one addressed sub-item, for the places that must name the
     * item itself rather than the object containing it.
     *
     * Empty by default, and empty for a secondary_id that no longer resolves.
     * DataCollectionHandler deliberately does not override it: il_dcl_record
     * has no title column and core names a record only by id or ordinal
     * position, so there is nothing to return that ILIAS itself would recognize
     * as that record's name.
     * @param int $secondary_id
     * @param string $lang SEO row language, "-" for the default sentinel
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        return "";
    }

    /**
     * The plugin-internal reserved permalink for this handler's object, for
     * types dispatched by a fixed value instead of a stored row (e.g. the
     * imprint, which has no ref_id to key a permalink row on). Null by default:
     * only ImprintHandler overrides this.
     * @return string|null
     */
    public function getPermalink(): ?string
    {
        return null;
    }

    /**
     * last_change of the COPage rows the given page ids address, preferring the
     * requested language over the "-" canonical one (the same resolution the
     * permalink dispatch applies to the page it renders). Page activity is not
     * filtered: an unreachable page is already withheld by isPageReachable(),
     * and a scheduled-activation page is reachable while its stored "active"
     * flag is still 0.
     * @param string $parent_type
     * @param int[] $page_ids
     * @param string $lang
     * @return array<int, string>
     */
    protected function copageLastChanges(string $parent_type, array $page_ids, string $lang): array
    {
        global $DIC;
        $db = $DIC->database();

        $res = $db->query(
            "SELECT page_id, lang, last_change FROM page_object
            WHERE parent_type = " . $db->quote($parent_type, "text") . "
            AND " . $db->in("page_id", $page_ids, false, "integer") . "
            AND " . $db->in("lang", array_values(array_unique([$lang, "-"])), false, "text")
        );

        // A row in the requested language always wins over the "-" one for the
        // same page, whichever order the two arrive in.
        $dates = [];
        $is_exact = [];
        while ($row = $db->fetchAssoc($res)) {
            $page_id = (int) $row["page_id"];
            if (($row["last_change"] ?? null) === null || ($is_exact[$page_id] ?? false)) {
                continue;
            }

            $dates[$page_id] = (string) $row["last_change"];
            $is_exact[$page_id] = (string) $row["lang"] === $lang;
        }

        return $dates;
    }

    /**
     * Fold a "<id>, last_change" result set into an id => date map, dropping
     * the rows that carry no date at all.
     * @param \ilDBInterface $db
     * @param \ilDBStatement $res
     * @param string $id_column
     * @return array<int, string>
     */
    protected static function toDateMap(\ilDBInterface $db, \ilDBStatement $res, string $id_column): array
    {
        $dates = [];
        while ($row = $db->fetchAssoc($res)) {
            if (($row["last_change"] ?? null) !== null) {
                $dates[(int) $row[$id_column]] = (string) $row["last_change"];
            }
        }

        return $dates;
    }

    /**
     * The content-view GUI class + cmd this handler's public view ultimately
     * dispatches to, for types whose help screen-id cannot be trusted (see
     * BlogHandler/DataCollectionHandler). Null by default: most types'
     * screen-id check above is sufficient on its own.
     * @return array{0: class-string, 1: string}|null [cmdClass, cmd]
     */
    protected function getContentViewSignature(): ?array
    {
        return null;
    }

    /**
     * Fallback signal for isContentScreen() when the screen-id check fails:
     * ilTabsGUI::clearTargets() only calls
     * $DIC->help()->setScreenIdComponent(""), never touching ilCtrl's
     * cmd/cmdClass state, so a handler whose content view sets its screen-id
     * via a path that later gets cleared can still be recognized here.
     * ilCtrl::getCmdClass() always returns a lowercase class name (or "" if
     * unset), hence the strtolower() on the signature side.
     * @return bool
     */
    private function matchesContentViewSignature(): bool
    {
        global $DIC;

        $signature = $this->getContentViewSignature();
        if ($signature === null) {
            return false;
        }

        [$cmd_class, $cmd] = $signature;

        return $DIC->ctrl()->getCmdClass() === strtolower($cmd_class)
            && $DIC->ctrl()->getCmd() === $cmd;
    }
}
