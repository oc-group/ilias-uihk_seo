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

/** Pages with no ref_id, also resolved by base class and permalink. */
abstract class AbstractSpecialPageHandler extends AbstractHandler
{
    /**
     * @return string
     */
    public function getPermalink(): string
    {
        throw new \LogicException(static::class . " must override getPermalink().");
    }

    /**
     * @param string $type
     * @return bool
     */
    abstract public function isType(string $type): bool;

    /**
     * For callers that only have the "baseClass" and "cmdClass" query parameters.
     *
     * @param string $base_class
     * @param string $cmd_class
     * @return bool
     */
    abstract public function isBaseClass(string $base_class, string $cmd_class = ""): bool;

    /**
     * Runs before ilInitialisation::initILIAS().
     *
     * @return void
     */
    abstract public function prepareEarlyDispatch(): void;

    /**
     * @return string
     */
    public function getCanonicalUrlOverride(): string
    {
        return ILIAS_HTTP_PATH . "/" . $this->getPermalink();
    }

    /**
     * @return string
     */
    public function getGotoRedirectTarget(): string
    {
        return $this->getPermalink();
    }
}
