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

/** Not a GUI class: reads neither the request nor ilCtrl state. */
class ilSeoInitialValues
{
    /** @var int cycle guard: levels the permalink walk may climb, since ilTree::getParentId() detects no cycles */
    private const CONTAINER_MAX_DEPTH = 20;

    /** @var ilSeo */
    private ilSeo $seo;

    /**
     * @param ilSeo $seo
     * @return void
     */
    public function __construct(ilSeo $seo)
    {
        $this->seo = $seo;
    }

    /**
     * A secondary row never takes the object's description, which summarises the whole object.
     *
     * @param array<string,mixed>|null $seo_data row for the edited target, null
     *     when unsaved
     * @param ilObject $object
     * @param int $secondary_value secondary_id of the edited target, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @return array{permalink: string, title: string, description: string,
     *     note: string}
     */
    public function initialValues(?array $seo_data, ilObject $object, int $secondary_value, string $db_lang): array
    {
        if ($seo_data !== null) {
            return [
                "permalink" => (string) ($seo_data["permalink"] ?? ""),
                "title" => (string) ($seo_data["title"] ?? ""),
                "description" => (string) ($seo_data["description"] ?? ""),
                "note" => "",
            ];
        }

        $suggestion = $this->suggestedPermalink($object, $secondary_value, $db_lang);

        return [
            "permalink" => $suggestion["permalink"],
            "title" => $this->targetTitle($object, $secondary_value, $db_lang),
            "description" => $secondary_value === 0 ? $this->targetDescription($object) : "",
            "note" => $suggestion["note"],
        ];
    }

    /**
     * Not getDescription(), which cuts at 128 chars; the field limit counts bytes.
     *
     * @param ilObject $object
     * @return string
     */
    private function targetDescription(ilObject $object): string
    {
        return mb_strcut(
            $object->getLongDescription(),
            0,
            ilSeoMetadataFields::DESCRIPTION_MAX_LENGTH
        );
    }

    /**
     * @param ilObject $object
     * @param int $secondary_value secondary_id of the edited target, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @return string
     */
    private function targetTitle(ilObject $object, int $secondary_value, string $db_lang): string
    {
        return $secondary_value === 0
            ? $object->getTitle()
            : HandlerFactory::forType($object->getType())->itemTitle($secondary_value, $db_lang);
    }

    /**
     * Leaf is targetTitle(): for secondary rows the object title is already the prefix.
     *
     * @param ilObject $object
     * @param int $secondary_value secondary_id of the edited target, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @return array{permalink: string, note: string}
     */
    private function suggestedPermalink(ilObject $object, int $secondary_value, string $db_lang): array
    {
        $leaf = ilSeoPermalink::normalize($this->targetTitle($object, $secondary_value, $db_lang));

        // A bare prefix would collide on save, so nothing is suggested.
        if ($leaf === "" && $secondary_value === 0) {
            return ["permalink" => "", "note" => ""];
        }

        $prefix = $this->containerPermalink($object->getRefId(), $secondary_value, $db_lang);
        $note = $prefix === "" ? "permalink_suggested" : "permalink_suggested_inherited";

        if ($leaf === "") {
            // DCL records have no title: the id stands in, but only under a container path.
            if ($prefix === "") {
                return ["permalink" => "", "note" => ""];
            }

            $leaf = (string) $secondary_value;
            $note = "permalink_suggested_numbered";
        }

        $permalink = self::fit($prefix === "" ? $leaf : ilSeoPermalink::normalize($prefix . $leaf));

        // A reserved suggestion would only be refused on save.
        if (ilSeoPermalink::isReserved($permalink)) {
            return ["permalink" => "", "note" => ""];
        }

        return ["permalink" => $permalink, "note" => $note];
    }

    /**
     * Over the limit withValue() throws. Cutting is safe only because a suggestion is not published yet.
     *
     * @param string $permalink already normalized, may be ""
     * @return string
     */
    private static function fit(string $permalink): string
    {
        if (strlen($permalink) <= ilSeoMetadataFields::PERMALINK_MAX_LENGTH) {
            return $permalink;
        }

        return ilSeoPermalink::normalize(
            mb_strcut($permalink, 0, ilSeoMetadataFields::PERMALINK_MAX_LENGTH - 1)
        );
    }

    /**
     * A homepage ancestor stops the walk with an empty prefix.
     *
     * @param int $ref_id
     * @param int $secondary_value secondary_id of the edited target, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @return string a valid, "/"-terminated permalink, or "" when there is
     *     none or the nearest configured ancestor is the homepage
     */
    private function containerPermalink(int $ref_id, int $secondary_value, string $db_lang): string
    {
        global $DIC;

        // A secondary row never climbs past its own object.
        if ($secondary_value !== 0) {
            return $this->objectPermalink($ref_id, $db_lang) ?? "";
        }

        $tree = $DIC->repositoryTree();

        $current = $ref_id;
        for ($depth = 0; $depth < self::CONTAINER_MAX_DEPTH; $depth++) {
            if ($current === ROOT_FOLDER_ID) {
                return "";
            }

            // null: not in the tree; 0: tree root reached.
            $parent = $tree->getParentId($current);
            if ($parent === null || $parent === 0) {
                return "";
            }

            $permalink = $this->objectPermalink($parent, $db_lang);
            if ($permalink !== null) {
                return $permalink;
            }

            $current = $parent;
        }

        return "";
    }

    /**
     * null (no row: keep climbing) and "" (homepage: stop here) must stay distinguishable.
     *
     * @param int $ref_id
     * @param string $db_lang "-" for the default-language row
     * @return string|null a valid, "/"-terminated permalink; "" for the
     *     homepage; or null when no row exists
     */
    private function objectPermalink(int $ref_id, string $db_lang): ?string
    {
        $row = $this->seo->fetchById($ref_id, 0, $db_lang);
        if ($row === null && $db_lang !== "-") {
            $row = $this->seo->fetchById($ref_id, 0, "-");
        }

        if ($row === null) {
            return null;
        }

        $permalink = (string) ($row["permalink"] ?? "");

        return ilSeoPermalink::isValid($permalink, $permalink === "") ? $permalink : null;
    }
}
