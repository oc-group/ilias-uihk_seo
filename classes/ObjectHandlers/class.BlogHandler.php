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

/** ilRepositoryGUI plus a bare cmd cannot reach the nested posting GUI. */
class BlogHandler extends AbstractHandler
{
    /**
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilRepositoryGUI::class;
        $_GET["cmd"] = "";

        $param = $this->getSecondaryIdParam();
        if ($param !== null && $secondary_id !== 0) {
            $_GET[$param] = $secondary_id;
        }
    }

    /**
     * ilCtrl priming avoids an HTTP redirect.
     *
     * @param int $secondary_id
     * @return void
     */
    public function finalizeGotoDispatch(int $secondary_id): void
    {
        if ($secondary_id === 0) {
            $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
                \ilRepositoryGUI::class,
                \ilObjBlogGUI::class,
            ]);
            $_GET["cmdClass"] = strtolower(\ilObjBlogGUI::class);
            // ilObjBlogGUI dispatches an empty cmd literally, so the view command is named.
            $_GET["cmd"] = "render";
            return;
        }

        $_GET["cmdNode"] = \ilSeoInitialisation::buildCidPath([
            \ilRepositoryGUI::class,
            \ilObjBlogGUI::class,
            \ilBlogPostingGUI::class,
        ]);
        $_GET["cmdClass"] = strtolower(\ilBlogPostingGUI::class);
        $_GET["cmd"] = "previewFullscreen";
    }

    /** @return array{0: class-string[], 1: string} */
    protected function getPageTarget(): ?array
    {
        return [
            [\ilRepositoryGUI::class, \ilObjBlogGUI::class, \ilBlogPostingGUI::class],
            "previewFullscreen",
        ];
    }

    /**
     * Inactive postings redirect to the blog overview for non-contributors.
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

        return \ilBlogPosting::_lookupActive($secondary_id, "blp");
    }

    /**
     * "il_blog_posting" only has "created"; the change date is on the COPage row.
     *
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return $this->copageLastChanges("blp", $secondary_ids, $lang);
    }

    /**
     * @param int $secondary_id
     * @param string $lang
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        global $DIC;

        $posting = $DIC->blog()->internal()->domain()->posting()->getById($secondary_id);

        return $posting !== null ? $posting->getTitle() : "";
    }

    /**
     * renderFullScreen() calls clearTargets(), leaving the screen-id empty.
     * @return array{0: class-string, 1: string}
     */
    protected function getContentViewSignature(): ?array
    {
        return [\ilBlogPostingGUI::class, "previewFullscreen"];
    }

    /**
     * bmn or prvm alone is navigation state; both together select a month's postings.
     *
     * @param string[] $extra_keys
     * @return bool
     */
    public function acceptsListingQueryKeys(array $extra_keys): bool
    {
        sort($extra_keys);
        return in_array($extra_keys, [[], ["bmn"], ["prvm"]], true);
    }

    /**
     * The side navigation links postings with the edit command; readers get the public view.
     *
     * @param string $cmd_class
     * @param string $cmd
     * @param int $ref_id
     * @return bool
     */
    public function opensViewForReader(string $cmd_class, string $cmd, int $ref_id): bool
    {
        global $DIC;

        return $cmd_class === "ilblogpostinggui"
            && $cmd === "edit"
            && !$DIC->access()->checkAccess("write", "", $ref_id);
    }

    /**
     * @param int $ref_id
     * @param int $secondary_id
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        if ($secondary_id === 0) {
            return parent::coreGotoUrl($ref_id, $secondary_id);
        }

        return \ilLink::_getStaticLink($ref_id, "blog", true, (string) $secondary_id);
    }

    /** @return string[] */
    public function getSecondaryViewCmds(): array
    {
        return ["preview", "previewFullscreen"];
    }
}
