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

use ILIAS\Data\Meta\Html\OpenGraph\TagCollection;
use ILIAS\Data\Meta\Html\Tag;

class ilSeoTagCollection extends TagCollection
{
    /**
     * Core's stale "Tag[]|Generator" docblock misleads Psalm.
     * @psalm-suppress InvalidReturnType
     * @psalm-suppress InvalidReturnStatement
     * @return Generator<int, Tag>
     */
    public function getTags(): Generator
    {
        array_unshift($this->tags, new ilSeoReadmeTag(true));
        $this->tags[] = new ilSeoReadmeTag(false);
        return parent::getTags();
    }
}
