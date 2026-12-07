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

class ForumHandler extends AbstractHandler
{
    /**
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilRepositoryGUI::class;

        $param = $this->getSecondaryIdParam();
        if ($param === null || $secondary_id === 0) {
            return;
        }

        $_GET["cmd"] = "viewThread";
        $_GET[$param] = $secondary_id;
    }

    /**
     * cmdNode priming, because a redirect would drop thr_pk. Must run before ILIAS finishes initializing.
     *
     * @param int $secondary_id
     * @return void
     */
    public function finalizeGotoDispatch(int $secondary_id): void
    {
        $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
            \ilRepositoryGUI::class,
            \ilObjForumGUI::class,
        ]);
        $_GET["cmdClass"] = strtolower(\ilObjForumGUI::class);

        if ($secondary_id === 0) {
            return;
        }

        $_GET["cmd"] = "viewThread";
    }

    /** @return array{0: class-string[], 1: string} */
    protected function getPageTarget(): ?array
    {
        return [[\ilRepositoryGUI::class, \ilObjForumGUI::class], "viewThread"];
    }

    /**
     * The stored subject is entity-encoded and this lookup does not decode it.
     *
     * @param int $secondary_id
     * @param string $lang
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        return html_entity_decode(\ilObjForum::_lookupThreadSubject($secondary_id), ENT_QUOTES, "UTF-8");
    }

    /**
     * thr_update stays NULL, so the newest activated post dates the thread.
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
            "SELECT pos_thr_fk, MAX(COALESCE(pos_update, pos_date)) AS last_change FROM frm_posts
            WHERE pos_status = " . $db->quote(1, "integer") . "
            AND " . $db->in("pos_thr_fk", $secondary_ids, false, "integer") . "
            GROUP BY pos_thr_fk"
        );

        return self::toDateMap($db, $res, "pos_thr_fk");
    }

    /**
     * Legacy target read by ilObjForumGUI::_goto(): frm_<ref_id>_<thread_id>.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        if ($secondary_id === 0) {
            return parent::coreGotoUrl($ref_id, $secondary_id);
        }

        return \ilLink::_getStaticLink($ref_id, "frm", true, (string) $secondary_id);
    }

    /** @return string[] */
    public function getSecondaryViewCmds(): array
    {
        return ["viewThread"];
    }
}
