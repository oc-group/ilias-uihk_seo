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

/** Fallback for object types without a dedicated handler. */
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
     * @return string|null
     */
    public function getSecondaryIdParam(): ?string
    {
        return \ilSeo::SECONDARY_ID_KEYS[$this->obj_type] ?? null;
    }

    /**
     * Runs before ilInitialisation::initILIAS().
     *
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
     * Without cmdNode/cmdClass ilRepositoryGUI redirects to the same URL instead of rendering.
     *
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
            // A class missing from the ilCtrl structure is left to ilCtrl's own resolution.
            unset($_GET["cmdNode"], $_GET["cmdClass"]);
        }
    }

    /** @return class-string|null */
    protected function cmdNodeGuiClass(): ?string
    {
        return \ilSeoInitialisation::objectGuiClassFor($this->obj_type);
    }

    /**
     * A user with only "visible" is dispatched anyway: core answers that case.
     *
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
     * Must stay a core URL: a plugin permalink here would loop.
     *
     * @param int $ref_id
     * @param int $secondary_id 0 for the object itself
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        return \ilLink::_getStaticLink($ref_id, $this->obj_type);
    }

    /**
     * Read per type from _getCommands(); only after initILIAS(): needs objDefinition.
     *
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
     * So edit or moderate links to the same page are never taken for content.
     * @return string[]
     */
    public function getSecondaryViewCmds(): array
    {
        return [];
    }

    /**
     * Decided on the whole set: a harmless key can select content together with another.
     *
     * @param string[] $extra_keys
     * @return bool
     */
    public function acceptsListingQueryKeys(array $extra_keys): bool
    {
        return $extra_keys === [];
    }

    /**
     * Depends on the current user: only after initILIAS().
     *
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
     * Any other cmdClass is a sub-screen to leave alone. Only after initILIAS(): needs objDefinition.
     *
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
     * @return string
     */
    protected function dispatchCmd(): string
    {
        return "view";
    }

    /**
     * @return array{0: class-string[], 1: string}|null [ilCtrl class chain,
     *     cmd]
     */
    protected function getPageTarget(): ?array
    {
        return null;
    }

    /**
     * @param int $secondary_id
     * @return array<string, int|string>
     */
    protected function getPageParams(int $secondary_id): array
    {
        return [];
    }

    /**
     * No "transl" parameter: a wiki or LM page without that translation ends on error.php.
     *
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
            // ilCtrl keeps parameters for the whole request.
            $ctrl->setParameterByClass($leaf, $key, null);
        }

        return $url;
    }

    /**
     * Content "scr" values, or "component//" except the login/logout screens.
     *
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
     * No $lang: core only ever reads page activation on the "-" row.
     *
     * @param int $secondary_id
     * @param int $user_id visitor the reachability is judged for
     * @return bool
     */
    public function isPageReachable(int $secondary_id, int $user_id): bool
    {
        return true;
    }

    /**
     * A secondary_id left out falls back to the object-level date.
     *
     * @param int[] $secondary_ids
     * @param string $lang SEO row language, "-" for the default sentinel
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return [];
    }

    /**
     * DCL records have no title, so DataCollectionHandler does not override this.
     *
     * @param int $secondary_id
     * @param string $lang SEO row language, "-" for the default sentinel
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        return "";
    }

    /**
     * For types dispatched by a fixed permalink instead of a stored row.
     *
     * @return string|null
     */
    public function getPermalink(): ?string
    {
        return null;
    }

    /**
     * Activity is not filtered: a scheduled page is reachable while "active" is still 0.
     *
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

        // The requested language wins over "-", whatever the row order.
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
     * For types whose help screen-id cannot be trusted.
     *
     * @return array{0: class-string, 1: string}|null [cmdClass, cmd]
     */
    protected function getContentViewSignature(): ?array
    {
        return null;
    }

    /**
     * clearTargets() wipes the screen-id but not ilCtrl's cmd/cmdClass, which are lowercase.
     *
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
