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

use ILIAS\UI\Component\Input\Container\Filter\FilterInput;

class ilSeoRedirectForms
{
    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /** @var ilLanguage */
    private ilLanguage $lng;

    /** @var \ILIAS\UI\Factory */
    private \ILIAS\UI\Factory $factory;

    /**
     * @param ilSeoPlugin $plugin
     * @param \ILIAS\UI\Factory $factory
     * @return void
     */
    public function __construct(ilSeoPlugin $plugin, \ILIAS\UI\Factory $factory)
    {
        global $DIC;

        $this->plugin = $plugin;
        $this->lng = $DIC->language();
        $this->factory = $factory;
    }

    /**
     * @return array<string,mixed>
     */
    public static function emptyValues(): array
    {
        return [
            "source" => "",
            "match" => ilSeoRedirectPath::MATCH_EXACT,
            "code" => "301",
            "destination" => "",
            "note" => "",
            "active" => true,
        ];
    }

    /**
     * PHP casts numeric keys to int, but the input compares strings.
     * @param array<int|string,string> $options
     * @return array<string,string>
     */
    private function codeOptions(array $options): array
    {
        $typed = [];
        foreach ($options as $key => $label) {
            $typed[(string) $key] = $label;
        }

        return $typed;
    }

    /**
     * @param array<string,mixed> $values field values by field key
     * @param string $action the form action URL
     * @return \ILIAS\UI\Component\Input\Container\Form\Standard
     */
    public function entryForm(array $values, string $action): \ILIAS\UI\Component\Input\Container\Form\Standard
    {
        $field = $this->factory->input()->field();

        $inputs = [
            "source" => $field->text($this->plugin->txt("redirect_source"), $this->plugin->txt("redirect_source_info"))
                ->withRequired(true, ilSeoFormValidation::mandatory($this->plugin))
                ->withMaxLength(ilSeoRedirectPath::MAX_SOURCE_LENGTH)
                ->withDedicatedName("redirect_source")
                ->withValue((string) $values["source"]),
            "match" => $field->select($this->plugin->txt("redirect_match"), [
                ilSeoRedirectPath::MATCH_EXACT => $this->plugin->txt("redirect_match_exact"),
                ilSeoRedirectPath::MATCH_PREFIX => $this->plugin->txt("redirect_match_prefix"),
            ], $this->plugin->txt("redirect_match_info"))
                ->withRequired(true)
                ->withDedicatedName("redirect_match")
                ->withValue((string) $values["match"]),
            "code" => $field->select($this->plugin->txt("redirect_code"), $this->codeOptions([
                "301" => $this->plugin->txt("redirect_code_301"),
                "302" => $this->plugin->txt("redirect_code_302"),
                "410" => $this->plugin->txt("redirect_code_410"),
            ]))
                ->withRequired(true)
                ->withDedicatedName("redirect_code")
                ->withValue((string) $values["code"]),
            "destination" => $field->text(
                $this->plugin->txt("redirect_destination"),
                $this->plugin->txt("redirect_destination_info")
            )
                ->withMaxLength(ilSeoRedirectPath::MAX_DESTINATION_LENGTH)
                ->withDedicatedName("redirect_destination")
                ->withValue((string) $values["destination"]),
            "note" => $field->text($this->plugin->txt("redirect_note"))
                ->withMaxLength(ilSeoRedirectPath::MAX_NOTE_LENGTH)
                ->withDedicatedName("redirect_note")
                ->withValue((string) $values["note"]),
            "active" => $field->checkbox($this->plugin->txt("redirect_active_field"))
                ->withDedicatedName("redirect_active")
                ->withValue((bool) $values["active"]),
        ];

        return $this->factory->input()->container()->form()->standard($action, $inputs);
    }

    /**
     * @param string $action the form action URL
     * @param string $submit_cmd
     * @param string $cancel_cmd
     * @return ilPropertyFormGUI
     */
    public function uploadForm(string $action, string $submit_cmd, string $cancel_cmd): ilPropertyFormGUI
    {
        $form = new ilPropertyFormGUI();
        $form->setFormAction($action);
        $form->setTitle($this->plugin->txt("redirect_import"));
        $form->setMultipart(true);

        $file = new ilFileInputGUI($this->plugin->txt("redirect_csv_file"), "redirect_csv");
        $file->setRequired(true);
        $file->setSuffixes(["csv", "txt"]);
        $file->setInfo($this->plugin->txt("redirect_csv_file_info"));
        $form->addItem($file);

        $mode = new ilSelectInputGUI($this->plugin->txt("redirect_csv_mode"), "redirect_mode");
        $mode->setOptions([
            ilSeoRedirectCsv::MODE_ADD_UPDATE => $this->plugin->txt("redirect_csv_mode_add_update"),
            ilSeoRedirectCsv::MODE_ADD_ONLY => $this->plugin->txt("redirect_csv_mode_add_only"),
        ]);
        $form->addItem($mode);

        $form->addCommandButton($submit_cmd, $this->plugin->txt("redirect_csv_preview"));
        $form->addCommandButton($cancel_cmd, $this->lng->txt("cancel"));

        return $form;
    }

    /**
     * @return array<string,FilterInput>
     */
    public function filterInputs(): array
    {
        $field = $this->factory->input()->field();

        return [
            "q" => $field->text($this->plugin->txt("redirect_filter_search")),
            "code" => $field->select($this->plugin->txt("redirect_code"), $this->codeOptions(["301" => "301", "302" => "302", "410" => "410"])),
            "status" => $field->select($this->plugin->txt("redirect_status"), [
                "active" => $this->plugin->txt("redirect_active"),
                "inactive" => $this->plugin->txt("redirect_inactive"),
            ]),
            "match" => $field->select($this->plugin->txt("redirect_match"), [
                ilSeoRedirectPath::MATCH_EXACT => $this->plugin->txt("redirect_match_exact"),
                ilSeoRedirectPath::MATCH_PREFIX => $this->plugin->txt("redirect_match_prefix"),
            ]),
            "origin" => $field->select($this->plugin->txt("redirect_origin"), [
                ilSeoRedirectHistory::ORIGIN_MANUAL => $this->plugin->txt("redirect_origin_manual"),
                ilSeoRedirectHistory::ORIGIN_HISTORY => $this->plugin->txt("redirect_origin_history"),
            ]),
        ];
    }
}
