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

/** Not a GUI class: it must stay free of request and ilCtrl state to be usable from any form. */
class ilSeoMetadataFields
{
    /** @var int bytes the permalink field accepts, the column's own width; public because ilSeoInitialValues fits its suggestion to it */
    public const PERMALINK_MAX_LENGTH = 255;

    /** @var int bytes the title field accepts, and the ceiling any preset title is cut to */
    private const TITLE_MAX_LENGTH = 250;

    /** @var int bytes the description field accepts; public because ilSeoInitialValues cuts its seed to it */
    public const DESCRIPTION_MAX_LENGTH = 250;

    /** @var string the permalink field's own dedicated name */
    public const PERMALINK_KEY = "permalink";

    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /** @var ilLanguage */
    private ilLanguage $lng;

    /**
     * @param ilSeoPlugin $plugin
     * @param ilLanguage $lng
     * @return void
     */
    public function __construct(ilSeoPlugin $plugin, ilLanguage $lng)
    {
        $this->plugin = $plugin;
        $this->lng = $lng;
    }

    /**
     * Full-page render only: addJavaScript() is discarded on async requests.
     *
     * @param ilGlobalTemplateInterface $tpl
     * @return void
     */
    public static function injectPermalinkAssets(ilGlobalTemplateInterface $tpl): void
    {
        $tpl->addJavaScript(ilSeoPlugin::PLUGIN_DIR . "/templates/js/seo-permalink.js");

        // Escaped \uXXXX: a later DOMDocument pass would rewrite raw UTF-8 keys.
        $json = json_encode(ilSeoPermalink::clientRules(), JSON_UNESCAPED_SLASHES) ?: "{}";

        $tpl->addOnLoadCode("il.SeoPermalink.init({$json});");
    }

    /**
     * The limit must not drop below stored rows (withValue() throws); empty means homepage.
     *
     * @param array{permalink: string, title: string, description: string, note: string} $values
     * @return ILIAS\UI\Component\Input\Field\Text
     */
    public function permalinkInput(array $values): ILIAS\UI\Component\Input\Field\Text
    {
        global $DIC;

        $factory = $DIC->ui()->factory();
        $refinery = $DIC->refinery();
        $shortlinks = new ilSeoShortlinks($DIC->database());

        return $factory->input()->field()->text(
            $this->plugin->txt("slug"),
            $this->permalinkInfo($values["note"], $shortlinks->describe($values["permalink"]))
        )
            ->withDedicatedName(self::PERMALINK_KEY)
            ->withMaxLength(self::PERMALINK_MAX_LENGTH)
            // Only the renderer knows the field id; bind() tolerates running before init().
            ->withAdditionalOnLoadCode(
                static fn (string $id): string => "il.SeoPermalink.bind('{$id}');"
            )
            ->withAdditionalTransformation(
                // Normalize first, so the constraints see the final permalink.
                $refinery->custom()->transformation(
                    static fn (string $value): string => ilSeoPermalink::normalize($value)
                )
            )
            ->withAdditionalTransformation(
                // strlen(), not mb_strlen(): the limit is a byte count.
                $refinery->custom()->constraint(
                    static fn (string $value): bool => strlen($value) <= self::PERMALINK_MAX_LENGTH,
                    sprintf($this->plugin->txt("permalink_too_long"), self::PERMALINK_MAX_LENGTH)
                )
            )
            ->withAdditionalTransformation(
                // A shortlink owns its address; an unchanged stored value passes so shadowed rows stay editable.
                $refinery->custom()->constraint(
                    static fn (string $value): bool => ($values["note"] === "" && $value === $values["permalink"])
                        || !$shortlinks->isReserved($value),
                    $this->plugin->txt("permalink_shortlink_reserved")
                )
            )
            ->withValue($values["permalink"]);
    }

    /**
     * @param array{permalink: string, title: string, description: string, note: string} $values
     * @return ILIAS\UI\Component\Input\Field\Text
     */
    public function titleInput(array $values): ILIAS\UI\Component\Input\Field\Text
    {
        global $DIC;

        return $DIC->ui()->factory()->input()->field()->text(
            $this->plugin->txt("title"),
            $this->plugin->txt("title_info")
        )
            ->withDedicatedName("title")
            ->withRequired(true, ilSeoFormValidation::mandatory($this->plugin))
            ->withMaxLength(self::TITLE_MAX_LENGTH)
            // withValue() throws above the limit, which counts bytes: hence mb_strcut().
            ->withValue(mb_strcut($values["title"], 0, self::TITLE_MAX_LENGTH));
    }

    /**
     * No mb_strcut() needed: Textarea refuses an over-long value on save, not at build time.
     *
     * @param array{permalink: string, title: string, description: string, note: string} $values
     * @return ILIAS\UI\Component\Input\Field\Textarea
     */
    public function descriptionInput(array $values): ILIAS\UI\Component\Input\Field\Textarea
    {
        global $DIC;

        return $DIC->ui()->factory()->input()->field()->textarea(
            $this->plugin->txt("description"),
            $this->plugin->txt("description_info")
        )
            ->withDedicatedName("description")
            ->withMaxLimit(self::DESCRIPTION_MAX_LENGTH)
            ->withValue($values["description"]);
    }

    /**
     * @param array<string,mixed>|null $seo_data row for the edited target, null
     *     when unsaved
     * @return string
     */
    public function submitLabel(?array $seo_data): string
    {
        return $seo_data === null ? $this->lng->txt("save") : $this->plugin->txt("update");
    }

    /**
     * Without the note a suggested value looks like a saved one.
     *
     * @param string $note lang key from ilSeoInitialValues::initialValues(), ""
     *     for no note
     * @param array{alias: string, active: bool}|null $shortlink the core
     *     shortlink the value on screen collides with, null for none
     * @return string
     */
    private function permalinkInfo(string $note, ?array $shortlink): string
    {
        $info = $this->plugin->txt("permalink_info");
        if ($note !== "") {
            $info .= "<br/>" . $this->plugin->txt($note);
        }
        if ($shortlink !== null) {
            $info .= "<br/>" . sprintf(
                $this->plugin->txt($shortlink["active"] ? "permalink_shortlink_shadowed" : "permalink_shortlink_inactive"),
                ilSeoEscape::html($shortlink["alias"])
            );
        }

        return $info;
    }
}
