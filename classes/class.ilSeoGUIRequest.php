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

use ILIAS\Repository\BaseGUIRequest;

/** POST first, then query string; an absent parameter reads as empty. */
class ilSeoGUIRequest
{
    use BaseGUIRequest;

    /**
     * @param \ILIAS\HTTP\Services $http
     * @param \ILIAS\Refinery\Factory $refinery
     * @param array<string, mixed>|null $passed_query_params
     * @param array<string, mixed>|null $passed_post_data
     * @return void
     */
    public function __construct(
        \ILIAS\HTTP\Services $http,
        \ILIAS\Refinery\Factory $refinery,
        ?array $passed_query_params = null,
        ?array $passed_post_data = null
    ) {
        $this->initRequest($http, $refinery, $passed_query_params, $passed_post_data);
    }

    /**
     * A scalar "ids" yields [].
     * @return string[]
     */
    public function getIds(): array
    {
        return $this->strArray("ids");
    }

    /**
     * @return string
     */
    public function getMassEditIndex(): string
    {
        return $this->str("index");
    }

    /**
     * @return string
     */
    public function getMassEditFollow(): string
    {
        return $this->str("follow");
    }

    /**
     * A string, so "unchanged" stays distinct from 0.
     *
     * @return string
     */
    public function getMassEditPriority(): string
    {
        return $this->str("priority");
    }

    /**
     * @return string
     */
    public function getMassEditFrequency(): string
    {
        return $this->str("frequency");
    }
}
