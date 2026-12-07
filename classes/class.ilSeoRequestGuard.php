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

/** ilCtrl skips the rtoken check when cmdClass is omitted, so each GUI checks itself. */
class ilSeoRequestGuard
{
    /**
     * @param string $cmd the command about to run
     * @param string[] $protected the GUI's state-changing commands
     * @return bool
     */
    public static function refuses(string $cmd, array $protected): bool
    {
        return in_array($cmd, $protected, true) && !self::hasValidToken();
    }

    /**
     * Fails closed.
     *
     * @return bool
     */
    public static function hasValidToken(): bool
    {
        global $DIC;

        $query = $DIC->http()->wrapper()->query();
        if (!$query->has(ilCtrlInterface::PARAM_CSRF_TOKEN)) {
            return false;
        }

        try {
            $sent = $query->retrieve(
                ilCtrlInterface::PARAM_CSRF_TOKEN,
                $DIC->refinery()->kindlyTo()->string()
            );
        } catch (\Throwable $e) {
            return false;
        }

        return (new ilCtrlTokenRepository())->getToken()->verifyWith($sent);
    }
}
