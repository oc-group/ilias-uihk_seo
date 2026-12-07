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

/** Not a GUI class: it must stay free of request and ilCtrl state to serve both editing surfaces. */
class ilSeoMetadataEditor
{
    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /** @var ilLanguage */
    private ilLanguage $lng;

    /** @var ilSeo */
    private ilSeo $seo;

    /** @var ilSeoMetadataFields */
    private ilSeoMetadataFields $fields;

    /**
     * @param ilSeoPlugin $plugin
     * @param ilLanguage $lng
     * @param ilSeo $seo
     * @return void
     */
    public function __construct(ilSeoPlugin $plugin, ilLanguage $lng, ilSeo $seo)
    {
        $this->plugin = $plugin;
        $this->lng = $lng;
        $this->seo = $seo;
        $this->fields = new ilSeoMetadataFields($plugin, $lng);
    }

    /**
     * decode() reads back exactly this order: change one, change the other.
     *
     * @param array{permalink: string, title: string, description: string,
     *     note: string} $values
     * @param array<string,mixed>|null $seo_data stored row, null when the
     *     target has none yet
     * @return ILIAS\UI\Component\Input\Container\Form\FormInput[]
     */
    public function inputs(array $values, ?array $seo_data): array
    {
        return [
            $this->fields->permalinkInput($values),
            $this->fields->titleInput($values),
            $this->fields->descriptionInput($values),
            $this->indexInput($seo_data),
            $this->followInput($seo_data),
        ];
    }

    /**
     * A switched-off index group keeps the stored priority/frequency instead of resetting them.
     *
     * @param array<int|string,mixed> $data as returned by getData() on the form
     *     or the modal
     * @param array<string,mixed>|null $existing_seo_data stored row, null when
     *     the target has none yet, used only as the priority/frequency fallback
     *     while the index group is off
     * @return array{permalink: string, title: string, description: string,
     *     robots: string, priority: int, frequency: string}
     */
    public function decode(array $data, ?array $existing_seo_data): array
    {
        // null: index group switched off; otherwise [frequency, priority].
        $index = $data[3] ?? null;
        $follow = (bool) ($data[4] ?? false);

        $priority = $index !== null
            ? (int) ($index[1] ?? ilSeoPriority::DEFAULT_VALUE)
            : (int) ($existing_seo_data["priority"] ?? ilSeoPriority::DEFAULT_VALUE);
        $frequency = $index !== null
            ? (string) ($index[0] ?? "")
            : (string) ($existing_seo_data["frequency"] ?? "");

        return [
            "permalink" => trim((string) ($data[0] ?? "")),
            "title" => trim((string) ($data[1] ?? "")),
            "description" => trim((string) ($data[2] ?? "")),
            "robots" => ($index === null ? "noindex" : "index") . "," . ($follow ? "follow" : "nofollow"),
            "priority" => ilSeoPriority::normalize($priority),
            "frequency" => ilSeoFrequency::normalize($frequency),
        ];
    }

    /**
     * @param array<string,mixed>|null $seo_data stored row
     * @return ILIAS\UI\Component\Input\Container\Form\FormInput[]
     */
    public function inputsForRow(?array $seo_data): array
    {
        return $this->inputs(self::storedValues($seo_data), $seo_data);
    }

    /**
     * Verbatim: a suggestion must never overwrite what is saved.
     *
     * @param array<string,mixed>|null $seo_data stored row
     * @return array{permalink: string, title: string, description: string,
     *     note: string}
     */
    private static function storedValues(?array $seo_data): array
    {
        return [
            "permalink" => (string) ($seo_data["permalink"] ?? ""),
            "title" => (string) ($seo_data["title"] ?? ""),
            "description" => (string) ($seo_data["description"] ?? ""),
            "note" => "",
        ];
    }

    /**
     * @param array<string,mixed>|null $seo_data stored row, null when the
     *     target has none yet
     * @return string
     */
    public function submitLabel(?array $seo_data): string
    {
        return $this->fields->submitLabel($seo_data);
    }

    /**
     * @return ILIAS\UI\Component\MessageBox\MessageBox
     */
    public function pendingHomepageNotice(): ILIAS\UI\Component\MessageBox\MessageBox
    {
        global $DIC;

        return $DIC->ui()->factory()->messageBox()->info($this->plugin->txt("homepage_pending_notice"));
    }

    /**
     * $object is null once its ref_id stops resolving.
     *
     * @param int $ref_id
     * @param int $secondary_value secondary_id of the edited row, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @param ilObject|null $object the row's object, null when its ref_id no
     *     longer resolves
     * @return ILIAS\UI\Component\Item\Standard
     */
    public function head(
        int $ref_id,
        int $secondary_value,
        string $db_lang,
        ?ilObject $object
    ): ILIAS\UI\Component\Item\Standard {
        return $this->headFromRow(
            $ref_id,
            $secondary_value,
            $db_lang,
            $object,
            $this->seo->fetchById($ref_id, $secondary_value, $db_lang)
        );
    }

    /**
     * The row is required: null is a real state (no row yet), not "not passed".
     *
     * @param int $ref_id
     * @param int $secondary_value secondary_id of the edited row, 0 for the
     *     object itself
     * @param string $db_lang language of the edited row, "-" for the
     *     default-language one
     * @param ilObject|null $object the row's object, null when its ref_id no
     *     longer resolves
     * @param array<string,mixed>|null $seo_data the row, null when the target
     *     has none yet
     * @return ILIAS\UI\Component\Item\Standard
     */
    public function headFromRow(
        int $ref_id,
        int $secondary_value,
        string $db_lang,
        ?ilObject $object,
        ?array $seo_data
    ): ILIAS\UI\Component\Item\Standard {
        global $DIC;

        $factory = $DIC->ui()->factory();

        $obj_type = $object !== null ? $object->getType() : (string) ($seo_data["type"] ?? "");
        $icon = $factory->symbol()->icon()->standard($obj_type, $this->typeLabel($obj_type), "medium");

        /** @var ILIAS\UI\Component\Item\Standard */
        return $factory->item()->standard($this->headTitle($ref_id, $object, $secondary_value, $seo_data))
            ->withLeadIcon($icon)
            ->withDescription($object !== null ? $object->getDescription() : "")
            ->withProperties([
                ...$this->contextProperties($obj_type, $secondary_value, $object),
                ...$this->seo->properties($ref_id, $secondary_value, $db_lang),
                // Core escapes Item property keys, not their values.
                $this->lng->txt("language") => ilSeoEscape::html($this->displayLanguage($db_lang)),
            ]);
    }

    /**
     * Sub-fields keep their last value, so re-enabling the group never submits empty required fields.
     *
     * @param array<string,mixed>|null $seo_data stored row, null when the
     *     target has none yet
     * @return ILIAS\UI\Component\Input\Field\OptionalGroup
     */
    private function indexInput(?array $seo_data): ILIAS\UI\Component\Input\Field\OptionalGroup
    {
        global $DIC;

        $field_factory = $DIC->ui()->factory()->input()->field();

        $robots = (string) ($seo_data["robots"] ?? "");
        $frequency = ilSeoFrequency::normalize((string) ($seo_data["frequency"] ?? ""));
        $priority = ilSeoPriority::normalize((int) ($seo_data["priority"] ?? ilSeoPriority::DEFAULT_VALUE));

        /**
         * @psalm-suppress InvalidArgument ilSeoPriority::options() keys are int
         *     (PHP numeric-string key coercion); select()'s declared
         *     array<string,string> is Psalm-only, PHPStan agrees this is fine
         *     (see ilSeoPriority::options()).
         */
        return $field_factory->optionalGroup(
            [
                $field_factory->select(
                    $this->plugin->txt("frequency"),
                    ilSeoFrequency::options($this->plugin),
                    $this->plugin->txt("frequency_info")
                )
                    ->withDedicatedName("frequency")
                    ->withRequired(true)
                    ->withValue($frequency),
                $field_factory->select(
                    $this->plugin->txt("priority"),
                    ilSeoPriority::options(), // @phpstan-ignore-line argument.type
                    $this->plugin->txt("priority_info")
                )
                    ->withDedicatedName("priority")
                    ->withRequired(true)
                    ->withValue((string) $priority),
            ],
            $this->plugin->txt("index_page"),
            $this->plugin->txt("index_page_info")
        )
            ->withDedicatedName("index_group")
            ->withValue(
                ilSeoRobots::hasToken($robots, "noindex")
                ? null
                : [$frequency, (string) $priority]
            );
    }

    /**
     * Outside the index group: a page excluded from the index still passes link equity.
     *
     * @param array<string,mixed>|null $seo_data stored row, null when the
     *     target has none yet
     * @return ILIAS\UI\Component\Input\Field\Checkbox
     */
    private function followInput(?array $seo_data): ILIAS\UI\Component\Input\Field\Checkbox
    {
        global $DIC;

        return $DIC->ui()->factory()->input()->field()->checkbox(
            $this->plugin->txt("follow_links"),
            $this->plugin->txt("follow_links_info")
        )
            ->withDedicatedName("follow")
            ->withValue(ilSeoRobots::follows((string) ($seo_data["robots"] ?? "")));
    }

    /**
     * @param int $ref_id
     * @param ilObject|null $object
     * @param int $secondary_value secondary_id of the edited row, 0 for the
     *     object itself
     * @param array<string,mixed>|null $seo_data stored row
     * @return string
     */
    private function headTitle(int $ref_id, ?ilObject $object, int $secondary_value, ?array $seo_data): string
    {
        $seo_title = (string) ($seo_data["title"] ?? "");

        if ($object !== null) {
            return ($secondary_value !== 0 && $seo_title !== "") ? $seo_title : $object->getTitle();
        }

        $fallback = $seo_title !== "" ? $seo_title : (string) ($seo_data["permalink"] ?? "");

        return $fallback !== "" ? $fallback : "#" . $ref_id;
    }

    /**
     * @param string $obj_type
     * @param int $secondary_value secondary_id of the edited row, 0 for the
     *     object itself
     * @param ilObject|null $object
     * @return array<string,string>
     */
    private function contextProperties(string $obj_type, int $secondary_value, ?ilObject $object): array
    {
        $properties = [];

        if ($secondary_value !== 0 && $obj_type !== "") {
            $key = $this->plugin->txt("advanced_content_type_label");
            $properties[$key] = $this->plugin->txt("advanced_content_type_{$obj_type}");
        }

        if ($object === null) {
            $properties[$this->plugin->txt("target_missing_label")] = $this->plugin->txt("target_missing");
        }

        return $properties;
    }

    /**
     * @param string $obj_type
     * @return string
     */
    private function typeLabel(string $obj_type): string
    {
        return $obj_type !== "" ? $this->lng->txt("obj_{$obj_type}") : "";
    }

    /**
     * The default-language row is stored under a sentinel, not under its own code.
     *
     * @param string $db_lang
     * @return string
     */
    private function displayLanguage(string $db_lang): string
    {
        return $db_lang === "-" ? ilSeoLanguage::getDefaultLang() : $db_lang;
    }
}
