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

/** "resume" lets the presentation resolve its own current page when none is addressed. */
class LearningModuleHandler extends AbstractHandler
{
    /**
     * @param int $secondary_id
     * @return void
     */
    public function prepareGotoDispatch(int $secondary_id): void
    {
        $_GET["baseClass"] = \ilLMPresentationGUI::class;
        $_GET["cmd"] = "resume";

        $param = $this->getSecondaryIdParam();
        if ($param !== null && $secondary_id !== 0) {
            $_GET[$param] = $secondary_id;
        }
    }

    /**
     * Core's default "continue" resumes the user's last position: never rewrite it.
     *
     * @return string
     */
    public function getDefaultViewCmd(): string
    {
        return "view";
    }

    /**
     * ilLMPresentationGUI is its own baseClass, so nothing is primed.
     * @return class-string|null
     */
    protected function cmdNodeGuiClass(): ?string
    {
        return null;
    }

    /** @return array{0: class-string[], 1: string} */
    protected function getPageTarget(): ?array
    {
        return [[\ilLMPresentationGUI::class], "resume"];
    }

    /**
     * "resume" is a direct call, so generic detection never matches and the SEO button would be missing.
     * @return array{0: class-string, 1: string}
     */
    protected function getContentViewSignature(): ?array
    {
        return [\ilLMPresentationGUI::class, "resume"];
    }

    /**
     * Same check as core: inactive pages render a placeholder instead of content.
     *
     * @param int $secondary_id
     * @param int $user_id
     * @return bool
     */
    public function isPageReachable(int $secondary_id, int $user_id): bool
    {
        if ($secondary_id === 0 || \ilLMObject::_lookupType($secondary_id) !== "pg") {
            // No page addressed, or a chapter: the LM resolves an active page itself.
            return true;
        }

        return \ilLMPage::_lookupActive(
            $secondary_id,
            $this->obj_type,
            (bool) (new \ilSetting("lm"))->get("time_scheduled_page_activation")
        );
    }

    /**
     * The mode argument matters: the default CHAPTER_TITLE returns the parent chapter's title.
     *
     * @param int $secondary_id
     * @param string $lang
     * @return string
     */
    public function itemTitle(int $secondary_id, string $lang): string
    {
        $lm_id = \ilLMObject::_lookupContObjID($secondary_id);
        if ($lm_id === 0) {
            return "";
        }

        if (\ilLMObject::_lookupType($secondary_id) === "st") {
            return \ilStructureObject::_getPresentationTitle(
                $secondary_id,
                \ilLMObject::CHAPTER_TITLE,
                false,
                false,
                false,
                $lm_id,
                $lang
            );
        }

        return \ilLMPageObject::_getPresentationTitle(
            $secondary_id,
            \ilLMObject::PAGE_TITLE,
            false,
            false,
            false,
            $lm_id,
            $lang
        );
    }

    /**
     * "lm_data.last_update" is not written on edits, so the COPage date is used.
     *
     * @param int[] $secondary_ids
     * @param string $lang
     * @return array<int, string>
     */
    public function lastChangesFor(array $secondary_ids, string $lang): array
    {
        return $this->copageLastChanges($this->obj_type, $secondary_ids, $lang);
    }

    /**
     * Core's shapes: pg/<page>_<ref> and st/<chapter>_<ref>.
     *
     * @param int $ref_id
     * @param int $secondary_id
     * @return string
     */
    public function coreGotoUrl(int $ref_id, int $secondary_id): string
    {
        $type = $secondary_id === 0 ? "" : \ilLMObject::_lookupType($secondary_id);
        if ($type !== "pg" && $type !== "st") {
            return parent::coreGotoUrl($ref_id, $secondary_id);
        }

        return \ilLink::_getStaticLink(null, $type, true, $secondary_id . "_" . $ref_id);
    }

    /** @return string[] */
    public function getSecondaryViewCmds(): array
    {
        return ["resume"];
    }
}
