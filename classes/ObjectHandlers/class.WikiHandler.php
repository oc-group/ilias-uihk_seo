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
 * Wiki page dispatch: a raw GET-superglobal write, no ilCtrl priming
 * (ilObjWikiGUI forwards internally based on cmd/wpg_id alone). Content
 * detection needs its own rule: wiki page content renders under screen-id
 * component "copgwpg" (the shared COPage renderer), not one of the generic
 * "content"/"view_content" scr values or the empty-scr catch-all.
 */
class WikiHandler extends AbstractHandler
{
    /**
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilRepositoryGUI::class;
        $_GET["cmd"] = "view";

        $param = $this->getSecondaryIdParam();
        if ($param !== null && $secondary_id !== 0) {
            $_GET["cmd"] = "viewPage";
            $_GET[$param] = $secondary_id;
        }
    }

    /**
     * Primes the ilCtrl chain straight to ilWikiPageGUI (see class
     * docblock). A page permalink already has its wpg_id; a wiki-root
     * permalink (secondary_id 0) resolves the wiki's own start page first.
     * Must run before ILIAS finishes initializing.
     * @param int $secondary_id
     * @return void
     */
    public function finalizeGotoDispatch(int $secondary_id): void
    {
        global $DIC;

        $wpg_id = $secondary_id;
        if ($wpg_id === 0) {
            $raw_ref_id = $_GET["ref_id"] ?? 0;
            $ref_id = is_scalar($raw_ref_id) ? (int) $raw_ref_id : 0;
            $wiki_id_row = $DIC->database()->fetchAssoc(
                $DIC->database()->queryF(
                    "SELECT obj_id FROM object_reference WHERE ref_id = %s;",
                    ["integer"],
                    [$ref_id]
                )
            );
            $wiki_id = $wiki_id_row !== null ? (int) $wiki_id_row["obj_id"] : 0;

            $start_page_id = $wiki_id !== 0
                ? \ilWikiPage::getPageIdForTitle($wiki_id, \ilObjWiki::_lookupStartPage($wiki_id))
                : null;
            if ($start_page_id === null) {
                // No matching wiki row or start page (deleted or empty).
                // Falls back to the pre-fix redirect instead of failing.
                return;
            }

            $wpg_id = $start_page_id;
            $_GET["wpg_id"] = $wpg_id;
        }

        $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
            \ilRepositoryGUI::class,
            \ilObjWikiGUI::class,
            \ilWikiPageGUI::class,
        ]);
        $_GET["cmdClass"] = strtolower(\ilWikiPageGUI::class);
        $_GET["cmd"] = "preview";
    }

    /**
     * The link-building counterpart of the pre-fix dispatch, deliberately
     * left unchanged: pageUrl()'s callers build this in a warm ilCtrl
     * session, where ilObjWikiGUI's own redirect (see class docblock) is an
     * ordinary browser hop, not a crawler-visible one.
     * @return array{0: class-string[], 1: string}
     */
    protected function getPageTarget(): ?array
    {
        return [[\ilRepositoryGUI::class, \ilObjWikiGUI::class], "viewPage"];
    }

    /**
     * A wiki page's own date lives on its COPage row; "il_wiki_page" keeps only
     * "create_date".
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return $this->copageLastChanges("wpg", $secondary_ids, $lang);
    }

    /**
     * A wiki page's title is per language and lives on the page's own row, not
     * its COPage one: "il_wiki_page" has primary key (id, lang). The "-" row is
     * the master language and the fallback when the requested language has no
     * page of its own.
     * @param int $secondary_id
     * @param string $lang
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        // Null for a page id with no row in that language at all, "" for one
        // whose row carries no title; the cast folds both into the same miss.
        $title = (string) \ilWikiPage::lookupTitle($secondary_id, $lang);
        if ($title === "" && $lang !== "-") {
            $title = (string) \ilWikiPage::lookupTitle($secondary_id, "-");
        }

        return $title;
    }

    /**
     * "copgwpg" is set by ilWikiPageGUI::setScreenIdComponent() only when a
     * request forwards into the page GUI for content viewing; the wiki
     * container's own admin/list screens use component "wiki" instead
     * (ilObjWikiGUI::getTabs()) and must not match here.
     * @param string $screen_id
     * @return bool
     */
    public function isContentScreen(string $screen_id): bool
    {
        [, , $forwarded_class, $cmd] = array_pad(explode("/", $screen_id, 4), 4, "");

        return $forwarded_class === "wiki_page" && !str_starts_with($cmd, "edit");
    }

    /**
     * Core's own page link, the one ilObjWikiGUI::getGotoLink() builds:
     * goto.php?target=wiki_<ref_id>_<page title>. It is not the wpage_<id>_<ref>
     * permalink the wiki page manager builds, because ilObjWikiGUI::_goto() cannot
     * serve that one to a visitor without read access (it ends in a TypeError, an
     * error page, instead of the info screen), and a visitor without read is
     * exactly who gets here. With the title form core answers them with the
     * wiki's info screen. The wiki root, and a page that no longer resolves,
     * take the object's link.
     * @param int $ref_id
     * @param int $secondary_id
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        $title = $secondary_id === 0 ? null : \ilWikiPage::lookupTitle($secondary_id);
        if ($title === null || $title === "") {
            return parent::coreGotoUrl($ref_id, $secondary_id);
        }

        return \ilObjWikiGUI::getGotoLink($ref_id, $title);
    }

    /**
     * The wiki page's read-only view.
     * @return string[]
     */
    public function getSecondaryViewCmds(): array
    {
        return ["viewPage"];
    }
}
