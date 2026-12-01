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
 * Blog posting dispatch: a redirect-free ilCtrl forward into ilBlogPostingGUI,
 * needed because ilRepositoryGUI plus a bare cmd cannot reach that nested class
 * on its own.
 */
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
     * Two direct parent-child ilCtrl hops (ilRepositoryGUI -> ilObjBlogGUI ->
     * ilBlogPostingGUI) plus setCmd(), so the permalink resolves within the
     * same request/response instead of a real HTTP redirect.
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
            // ilObjBlogGUI dispatches an empty cmd literally instead of falling back to its
            // default, so the blog's own view command is named here.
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

    /**
     * The same destination finalizeGotoDispatch() primes above, spelled as a
     * link.
     * @return array{0: class-string[], 1: string}
     */
    protected function getPageTarget(): ?array
    {
        return [
            [\ilRepositoryGUI::class, \ilObjBlogGUI::class, \ilBlogPostingGUI::class],
            "previewFullscreen",
        ];
    }

    /**
     * A posting permalink only serves the posting when the posting is active:
     * ilObjBlogGUI redirects "previewFullscreen" to the blog overview for an
     * inactive (draft/withdrawn) posting unless the visitor may contribute,
     * which an anonymous crawler never may.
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
     * A posting's own date lives on its COPage row; "il_blog_posting" keeps
     * only "created".
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return $this->copageLastChanges("blp", $secondary_ids, $lang);
    }

    /**
     * A posting's title lives on its own "il_blog_posting" row, keyed by the
     * posting id alone: the table has no lang column and Blog has no
     * multilingual mode at all, so the language plays no part. Missing row ->
     * "".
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
     * ilObjBlogGUI::renderFullScreen() calls ilTabsGUI::clearTargets() right
     * after dispatching previewFullscreen(), resetting the help screen-id
     * component to "" with no fallback, so a posting permalink's screen_id is
     * always "", matching none of the parent's screen-id clauses.
     * ilCtrl::getCmdClass()/getCmd() are untouched by clearTargets() (it only
     * calls $DIC->help()->setScreenIdComponent("")) and stay set to exactly
     * what finalizeGotoDispatch() primed, so they are used here as the fallback
     * content-view signal instead.
     * @return array{0: class-string, 1: string}
     */
    protected function getContentViewSignature(): ?array
    {
        return [\ilBlogPostingGUI::class, "previewFullscreen"];
    }

    /**
     * Navigation state of the blog's default view, each key on its own: the
     * month the side navigation expands (bmn, on the breadcrumb) or the preview
     * mode (prvm, which the preview sets on its own links, such as the way back
     * from a posting). Both together are a month link of the side navigation
     * shown with a posting, which selects that month's postings: not the
     * default view.
     * @param string[] $extra_keys
     * @return bool
     */
    public function acceptsListingQueryKeys(array $extra_keys): bool
    {
        sort($extra_keys);
        return in_array($extra_keys, [[], ["bmn"], ["prvm"]], true);
    }

    /**
     * The side navigation links every posting with the edit command. A user
     * without write permission is answered with the posting's public view; a
     * user with write permission edits, so that link stays.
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
     * Core's own posting permalink, handled by core's blog static-URL handler:
     * blog/<ref_id>/<posting_id>.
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

    /**
     * The posting's read-only views.
     * @return string[]
     */
    public function getSecondaryViewCmds(): array
    {
        return ["preview", "previewFullscreen"];
    }
}
