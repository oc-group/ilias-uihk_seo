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

/** Priming avoids core's 302; no ilDclCache, which needs $DIC->event() before initILIAS(). */
class DataCollectionHandler extends AbstractHandler
{
    /**
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilRepositoryGUI::class;
        $_GET["cmd"] = "listRecords";

        $param = $this->getSecondaryIdParam();
        if ($param === null || $secondary_id === 0) {
            return;
        }

        $_GET[$param] = $secondary_id;

        foreach ($this->getPageParams($secondary_id) as $key => $value) {
            $_GET[$key] = $value;
        }
    }

    /**
     * @param int $secondary_id
     * @return void
     */
    public function finalizeGotoDispatch(int $secondary_id): void
    {
        if ($secondary_id === 0) {
            $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
                \ilRepositoryGUI::class,
                \ilObjDataCollectionGUI::class,
                \ilDclRecordListGUI::class,
            ]);
            $_GET["cmdClass"] = strtolower(\ilDclRecordListGUI::class);
            $_GET["cmd"] = "listRecords";
            return;
        }

        $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
            \ilRepositoryGUI::class,
            \ilObjDataCollectionGUI::class,
            \ilDclDetailedViewGUI::class,
        ]);
        $_GET["cmdClass"] = strtolower(\ilDclDetailedViewGUI::class);
        $_GET["cmd"] = "renderRecord";
    }

    /** @return array{0: class-string[], 1: string} */
    protected function getPageTarget(): ?array
    {
        return [
            [\ilRepositoryGUI::class, \ilObjDataCollectionGUI::class, \ilDclDetailedViewGUI::class],
            "renderRecord",
        ];
    }

    /**
     * @param int $secondary_id
     * @return array<string, int|string>
     */
    protected function getPageParams(int $secondary_id): array
    {
        global $DIC;

        $record_row = $DIC->database()->fetchAssoc(
            $DIC->database()->queryF(
                "SELECT table_id FROM il_dcl_record WHERE id = %s;",
                ["integer"],
                [$secondary_id]
            )
        );

        if ($record_row === null) {
            return [];
        }

        $table_id = (int) $record_row["table_id"];
        $params = ["table_id" => $table_id];

        $tableview_row = $DIC->database()->fetchAssoc(
            $DIC->database()->queryF(
                "SELECT id FROM il_dcl_tableview WHERE table_id = %s ORDER BY tableview_order ASC, id ASC LIMIT 1;",
                ["integer"],
                [$table_id]
            )
        );
        if ($tableview_row !== null) {
            $params["tableview_id"] = (int) $tableview_row["id"];
        }

        return $params;
    }

    /**
     * Detailed View must be active: core gates every visitor on it, root included.
     *
     * @param int $secondary_id
     * @param int $user_id
     * @return bool
     */
    public function isPageReachable(int $secondary_id, int $user_id): bool
    {
        if ($secondary_id === 0) {
            return true;
        }

        $record = \ilDclCache::getRecordCache($secondary_id);
        if ($record->getId() === 0) {
            // Record no longer exists.
            return false;
        }

        $tableview_id = $record->getTable()->getFirstTableViewId($user_id);
        if ($tableview_id === null) {
            return false;
        }

        if (!\ilDclDetailedViewDefinition::exists($tableview_id)) {
            return false;
        }

        return (new \ilDclDetailedViewDefinition($tableview_id))->isActive();
    }

    /**
     * Falls back to the creation date; the COPage belongs to the table view, not the record.
     *
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        global $DIC;
        $db = $DIC->database();

        $res = $db->query(
            "SELECT id, COALESCE(last_update, create_date) AS last_change FROM il_dcl_record
            WHERE " . $db->in("id", $secondary_ids, false, "integer")
        );

        return self::toDateMap($db, $res, "id");
    }

    /**
     * Neither the screen-id nor the COPage flow identifies a record view.
     * @return array{0: class-string, 1: string}
     */
    protected function getContentViewSignature(): ?array
    {
        return [\ilDclDetailedViewGUI::class, "renderRecord"];
    }

    /**
     * Even the root listRecords() is forwarded into ilDclRecordListGUI.
     *
     * @param string $screen_id "component/scr/sub_scr", per
     *     ilHelpGUI::getScreenId()
     * @return bool
     */
    public function isContentScreen(string $screen_id): bool
    {
        global $DIC;

        if (parent::isContentScreen($screen_id)) {
            return true;
        }

        return $DIC->ctrl()->getCmdClass() === strtolower(\ilDclRecordListGUI::class)
            && $DIC->ctrl()->getCmd() === "listRecords";
    }

    /**
     * Format read by ilObjDataCollectionGUI::_goto(): dcl_<ref>_<table>_<tableview>_<record>.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        $params = $secondary_id === 0 ? [] : $this->getPageParams($secondary_id);
        if (!isset($params["table_id"])) {
            return parent::coreGotoUrl($ref_id, $secondary_id);
        }

        return \ilLink::_getStaticLink(
            $ref_id,
            "dcl",
            true,
            $params["table_id"] . "_" . ($params["tableview_id"] ?? 0) . "_" . $secondary_id
        );
    }

    /** @return string[] */
    public function getSecondaryViewCmds(): array
    {
        return ["renderRecord"];
    }
}
