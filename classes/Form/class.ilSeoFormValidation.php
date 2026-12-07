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

/** Shared by the three SEO forms, so they enforce one rule with one wording. */
class ilSeoFormValidation
{
    /**
     * The framework default accepts a blank-only value, which is then stored empty.
     *
     * @param ilSeoPlugin $plugin
     * @return ILIAS\Refinery\Constraint
     */
    public static function mandatory(ilSeoPlugin $plugin): ILIAS\Refinery\Constraint
    {
        global $DIC;

        return $DIC->refinery()->custom()->constraint(
            static fn (mixed $value): bool => trim((string) $value) !== "",
            $plugin->txt("field_required")
        );
    }

    /**
     * Saves end in a redirect, so the on-screen message is the only place a field error survives.
     *
     * @param array<int|string, ILIAS\UI\Component\Input\Input> $inputs already
     *     run through withRequest()
     * @param ilSeoPlugin $plugin
     * @return string
     */
    public static function failureMessage(array $inputs, ilSeoPlugin $plugin): string
    {
        foreach ($inputs as $input) {
            if (!$input instanceof ILIAS\UI\Implementation\Component\Input\Field\FormInput) {
                continue;
            }

            $error = trim((string) $input->getError());
            if ($error !== "") {
                return sprintf(
                    $plugin->txt("metadata_not_saved_invalid"),
                    $input->getLabel() . ": " . $error
                );
            }
        }

        return $plugin->txt("metadata_not_saved");
    }
}
