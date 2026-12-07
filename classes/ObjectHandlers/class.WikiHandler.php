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

/** Wiki pages render under screen-id "copgwpg", so the generic content rule does not match. */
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
     * A wiki-root permalink resolves the start page first. Must run before ILIAS finishes initializing.
     *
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
                // Deleted or empty wiki: core's redirect takes over.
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
     * Left as a plain link: ilObjWikiGUI's redirect is harmless for a logged-in browser.
     * @return array{0: class-string[], 1: string}
     */
    protected function getPageTarget(): ?array
    {
        return [[\ilRepositoryGUI::class, \ilObjWikiGUI::class], "viewPage"];
    }

    /**
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return $this->copageLastChanges("wpg", $secondary_ids, $lang);
    }

    /**
     * "-" is the master language and the fallback.
     *
     * @param int $secondary_id
     * @param string $lang
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        // The cast folds "no row" (null) and "no title" into one miss.
        $title = (string) \ilWikiPage::lookupTitle($secondary_id, $lang);
        if ($title === "" && $lang !== "-") {
            $title = (string) \ilWikiPage::lookupTitle($secondary_id, "-");
        }

        return $title;
    }

    /**
     * The wiki's admin screens use component "wiki" and must not match.
     *
     * @param string $screen_id
     * @return bool
     */
    public function isContentScreen(string $screen_id): bool
    {
        [, , $forwarded_class, $cmd] = array_pad(explode("/", $screen_id, 4), 4, "");

        return $forwarded_class === "wiki_page" && !str_starts_with($cmd, "edit");
    }

    /**
     * Not the wpage_ permalink: for visitors without read it ends in a TypeError.
     *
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

    /** @return string[] */
    public function getSecondaryViewCmds(): array
    {
        return ["viewPage"];
    }
}
