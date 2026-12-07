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

use ILIAS\Data\Meta\Html\Tag;

class ilSeoPropertyTag extends Tag
{
    /**
     * @param string $property
     * @param string $value
     */
    public function __construct(
        protected string $property,
        protected string $value
    ) {
    }

    /**
     * @return string
     */
    public function toHtml(): string
    {
        $property = ilSeoEscape::html($this->property);
        $value = ilSeoEscape::html($this->value);
        return "<meta property=\"{$property}\" content=\"{$value}\" />";
    }
}
