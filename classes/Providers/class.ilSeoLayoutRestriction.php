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

use ILIAS\GlobalScreen\ScreenContext\Stack\CalledContexts;

/** Core's lower-priority modifications must win on restricted screens. */
final class ilSeoLayoutRestriction
{
    /** @var string unique identifier of the LTI screen context */
    private const LTI_CONTEXT = "lti";

    /**
     * @param CalledContexts $screen_context_stack
     * @return string|null the additional-data key or context that restricts the layout, null when none does
     */
    public static function find(CalledContexts $screen_context_stack): ?string
    {
        $additional_data = $screen_context_stack->current()->getAdditionalData();
        $restricting_keys = [
            \ilTestPlayerLayoutProvider::TEST_PLAYER_KIOSK_MODE_ENABLED,
            \ILIAS\Test\Presentation\PrintLayoutProvider::TEST_CONTEXT_PRINT,
            \ilHTMLExportViewLayoutProvider::HTML_EXPORT_RENDERING,
            \ilLMHtmlExportViewLayoutProvider::LM_HTML_EXPORT_RENDERING,
            \ilLMGSToolProvider::LM_OFFLINE,
            \ilLSPlayer::GS_DATA_LS_KIOSK_MODE,
            \ILIAS\Init\StartupSequence\StartUpSequenceLayoutProvider::FORCED_STARTUP_STEP,
        ];
        foreach ($restricting_keys as $key) {
            if ($additional_data->is($key, true)) {
                return self::restricted($key);
            }
        }

        // There is no public constant for the LTI context identifier.
        if (in_array(self::LTI_CONTEXT, $screen_context_stack->getStackAsArray(), true)) {
            return self::restricted(self::LTI_CONTEXT);
        }

        return null;
    }

    private static function restricted(string $reason): string
    {
        ilLoggerFactory::getLogger(ilSeoPlugin::PLUGIN_ID)->debug("Seo: restricted layout ({$reason}), no layout modification.");
        return $reason;
    }
}
