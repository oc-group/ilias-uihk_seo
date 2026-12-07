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

/**
 * @ilCtrl_isCalledBy ilSeoConfigGUI: ilObjComponentSettingsGUI
 * @ilCtrl_Calls ilSeoConfigGUI: ilSeoOverviewGUI, ilSeoSettingsGUI, ilSeoRedirectGUI
 */
class ilSeoConfigGUI extends ilPluginConfigGUI
{
    /** @var string default command: the bare "Configure" action core's plugin list builds */
    public const CMD_CONFIGURE = "configure";

    /** @var string first-level tab identifier for the Overview screen */
    private const TAB_OVERVIEW = "tab_overview";

    /** @var string first-level tab identifier for the Configuration screen */
    private const TAB_CONFIGURATION = "tab_configuration";

    /** @var string first-level tab identifier for the Redirect screen */
    private const TAB_REDIRECT = "tab_redirect";

    /** @var ilCtrlInterface */
    private ilCtrlInterface $ctrl;

    /** @var ilGlobalTemplateInterface */
    private ilGlobalTemplateInterface $tpl;

    /** @var ilTabsGUI */
    private ilTabsGUI $tabs;

    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /**
     * @return void
     */
    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->tabs = $DIC->tabs();

        $this->plugin = ilSeoPlugin::getInstance();
    }

    /**
     * @param string $cmd
     * @throws ilException if the command is not known
     * @return void
     */
    public function performCommand($cmd): void
    {
        $next_class = strtolower((string) $this->ctrl->getNextClass($this));

        if ($next_class === strtolower(ilSeoOverviewGUI::class)) {
            $this->forwardToOverview();
            return;
        }

        if ($next_class === strtolower(ilSeoSettingsGUI::class)) {
            $this->forwardToSettings();
            return;
        }

        if ($next_class === strtolower(ilSeoRedirectGUI::class)) {
            $this->forwardToRedirect();
            return;
        }

        switch ($cmd) {
            case self::CMD_CONFIGURE:
                $this->forwardToOverview();
                break;

            default:
                throw new ilException("Unknown command: '$cmd'");
        }
    }

    /**
     * @return void
     */
    private function forwardToOverview(): void
    {
        $this->initHeader(self::TAB_OVERVIEW, "screen_overview_title", "screen_overview_desc", ilSeoPlugin::iconPath("seo_overview"));
        ilSeoAccess::requireAdminWrite();
        $this->ctrl->forwardCommand(new ilSeoOverviewGUI());
    }

    /**
     * @return void
     */
    private function forwardToSettings(): void
    {
        $this->initHeader(
            self::TAB_CONFIGURATION,
            "screen_config_title",
            "screen_config_desc",
            // Resolved through the skin, so an override is honoured.
            ilUtil::getImagePath("standard/icon_adm.svg")
        );
        ilSeoAccess::requireAdminWrite();
        $this->ctrl->forwardCommand(new ilSeoSettingsGUI());
    }

    /**
     * @return void
     */
    private function forwardToRedirect(): void
    {
        $this->initHeader(
            self::TAB_REDIRECT,
            "screen_redirect_title",
            "screen_redirect_desc",
            ilUtil::getImagePath("standard/icon_adm.svg")
        );
        ilSeoAccess::requireAdminWrite();
        $this->ctrl->forwardCommand(new ilSeoRedirectGUI());
    }

    /**
     * ilPluginConfigGUI already set a generic title and description, so both are replaced.
     *
     * @param string $active_tab one of the TAB_* constants
     * @param string $title_key
     * @param string $desc_key
     * @param string $icon_path web path of the icon file
     * @return void
     */
    private function initHeader(string $active_tab, string $title_key, string $desc_key, string $icon_path): void
    {
        $this->tabs->addTab(
            self::TAB_OVERVIEW,
            $this->plugin->txt("screen_overview_title"),
            $this->ctrl->getLinkTargetByClass([self::class, ilSeoOverviewGUI::class], ilSeoOverviewGUI::CMD_SHOW)
        );
        $this->tabs->addTab(
            self::TAB_CONFIGURATION,
            $this->plugin->txt("screen_config_title"),
            $this->ctrl->getLinkTargetByClass([self::class, ilSeoSettingsGUI::class], ilSeoSettingsGUI::CMD_SHOW)
        );
        $this->tabs->addTab(
            self::TAB_REDIRECT,
            $this->plugin->txt("screen_redirect_title"),
            $this->ctrl->getLinkTargetByClass([self::class, ilSeoRedirectGUI::class], ilSeoRedirectGUI::CMD_SHOW)
        );
        $this->tabs->activateTab($active_tab);

        $this->tpl->setTitle($this->plugin->txt($title_key));
        $this->tpl->setDescription($this->plugin->txt($desc_key));
        $this->tpl->setTitleIcon($icon_path);
    }
}
