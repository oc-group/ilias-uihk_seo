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

use ILIAS\HTTP\Response\ResponseHeader;

/** Object and administration "write" are separate rights; static for partial bootstraps. */
final class ilSeoAccess
{
    /**
     * Not core's "visible" check, which would offer screens that then refuse.
     *
     * @return bool
     */
    public static function hasAdminWrite(): bool
    {
        global $DIC;

        return $DIC->rbac()->system()->checkAccess("write", (int) SYSTEM_FOLDER_ID);
    }

    /**
     * @param int $ref_id ref_id of the object whose metadata is being edited
     * @return bool
     */
    public static function canEditObject(int $ref_id): bool
    {
        global $DIC;

        return $DIC->access()->checkAccess("write", "", $ref_id);
    }

    /**
     * Either right is enough: both save paths that lead to this screen need only one.
     *
     * @param int $ref_id ref_id of the object the confirmation screen is acting
     *     on
     * @return bool
     */
    public static function canConfirmHomepage(int $ref_id): bool
    {
        return self::canEditObject($ref_id) || self::hasAdminWrite();
    }

    /**
     * Never land on a command of the caller, which would refuse again.
     *
     * @return void
     */
    public static function requireAdminWrite(): void
    {
        global $DIC;

        if (self::hasAdminWrite()) {
            return;
        }

        $DIC->ui()->mainTemplate()->setOnScreenMessage(
            "failure",
            ilSeoPlugin::getInstance()->txt("err_no_permission"),
            true
        );

        ilInitialisation::redirectToStartingPage();
    }

    /**
     * For fetch() calls, which cannot follow the redirect.
     *
     * @return void
     */
    public static function requireAdminWriteAsync(): void
    {
        global $DIC;

        if (self::hasAdminWrite()) {
            return;
        }

        $response = $DIC->http()->response()
            ->withStatus(403)
            ->withHeader(ResponseHeader::CONTENT_TYPE, "application/json; charset=utf-8")
            ->withHeader(ResponseHeader::CONTENT_LENGTH, "0")
            ->withHeader(ResponseHeader::CACHE_CONTROL, "no-store")
            ->withHeader(ResponseHeader::X_CONTENT_TYPE_OPTIONS, "nosniff");

        $DIC->http()->saveResponse($response);
        $DIC->http()->sendResponse();
        $DIC->http()->close();
    }
}
