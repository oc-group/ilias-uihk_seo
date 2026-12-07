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

use ILIAS\Cron\CronJob;
use ILIAS\Cron\Job\JobProvider;

class ilSeoPlugin extends ilUserInterfaceHookPlugin implements JobProvider
{
    /** @var string */
    public const PLUGIN_ID = "seo";

    /** @var string */
    public const PLUGIN_NAME = "Seo";

    /** @var string */
    public const PLUGIN_DIR = "./Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/Seo";

    /** @var string filesystem path to the plugin root, for include/require and file access */
    public const PLUGIN_FS_DIR = __DIR__ . "/..";

    /** @var string */
    public const PREFIX = "ui_uihk_seo";

    /** @var string */
    public const TABLE_DATA = "ui_uihk_seo_data";

    /** @var string */
    public const TABLE_HISTORY = "ui_uihk_seo_history";

    /** @var string */
    public const TABLE_REDIRECT = "ui_uihk_seo_redirect";

    /** @var self|null */
    protected static ?self $instance = null;

    /** @var ilLogger */
    public ilLogger $logger;

    /** @var ilSeoRewriteRules */
    protected ilSeoRewriteRules $rules;

    /**
     * Rewrite rules are wired before the GlobalScreen guard: lifecycle hooks run without it.
     *
     * @return void
     */
    protected function init(): void
    {
        global $DIC;

        if (self::$instance === null) {
            self::$instance = $this;
        }

        include_once self::PLUGIN_FS_DIR . "/vendor/autoload.php";

        $this->logger = ilLoggerFactory::getLogger(self::PLUGIN_ID);
        $this->rules = new ilSeoRewriteRules($this);

        if (!isset($DIC["global_screen"])) {
            return;
        }

        $this->provider_collection->setModificationProvider(new ilSeoLayoutProvider($DIC, $this));
        $this->provider_collection->setMetaBarProvider(new ilSeoMetaBarProvider($DIC, $this));
    }

    /**
     * @return self
     */
    public static function getInstance(): self
    {
        global $DIC;

        if (self::$instance == null) {
            /** @var ilComponentFactory */
            $component_factory = $DIC["component.factory"];

            /** @var self */
            $plugin = $component_factory->getPlugin(self::PLUGIN_ID);
            self::$instance = $plugin;
        }

        return self::$instance;
    }

    /**
     * Must match the plugin directory name.
     *
     * @return string
     */
    public function getPluginName(): string
    {
        return self::PLUGIN_NAME;
    }

    /**
     * @param string $name icon file name without the extension
     * @return string
     */
    public static function iconPath(string $name): string
    {
        return self::PLUGIN_DIR . "/templates/images/{$name}.svg";
    }

    /**
     * Each step stands alone: an exception here would abort the uninstall halfway.
     *
     * @return void
     */
    protected function afterUninstall(): void
    {
        global $DIC;
        $failed = [];

        try {
            if (!$this->rules->remove()) {
                $failed[] = "rewrite rules";
                $this->reportRulesNotRemoved();
            }
        } catch (Throwable $e) {
            $failed[] = "rewrite rules";
            $this->logger->error("Seo: uninstall could not remove the rewrite rules: {$e->getMessage()}");
        }

        try {
            (new ilSetting(ilSeoSettings::MODULE))->deleteAll();
            $this->logger->info("Seo: uninstall removed the settings");
        } catch (Throwable $e) {
            $failed[] = "settings";
            $this->logger->error("Seo: uninstall could not remove the settings: {$e->getMessage()}");
        }

        try {
            $DIC->cron()->repository()->unregisterJob($this->getPluginName(), []);
            $this->logger->info("Seo: uninstall removed the cron job rows");
        } catch (Throwable $e) {
            $failed[] = "cron jobs";
            $this->logger->error("Seo: uninstall could not remove the cron job rows: {$e->getMessage()}");
        }

        try {
            (new ilSeoSitemapBuilderCronJob($this))->removeGeneratedFiles();
            $this->logger->info("Seo: uninstall removed the generated sitemap files and the robots.txt line");
        } catch (Throwable $e) {
            $failed[] = "sitemap files";
            $this->logger->error("Seo: uninstall could not remove the sitemap files: {$e->getMessage()}");
        }

        foreach ([self::TABLE_DATA, self::TABLE_HISTORY, self::TABLE_REDIRECT] as $table) {
            try {
                if ($this->db->tableExists($table)) {
                    $this->db->dropTable($table);
                    if ($this->db->sequenceExists($table)) {
                        $this->db->dropSequence($table);
                    }
                    $this->logger->info("Seo: uninstall dropped table {$table}");
                }
            } catch (Throwable $e) {
                $failed[] = $table;
                $this->logger->error("Seo: uninstall could not drop table {$table}: {$e->getMessage()}");
            }
        }

        if ($failed !== []) {
            $this->logger->error("Seo: uninstall left behind: " . implode(", ", $failed));
        }
    }

    /**
     * Throws because callers ignore the return value; the activation still stands.
     *
     * @throws ilException if the rewrite rules could not be written
     * @return bool
     */
    public function activate(): bool
    {
        if (!parent::activate()) {
            return false;
        }

        if (!$this->rules->apply()) {
            throw new ilException(
                "Seo: the plugin is active, but the permalink rewrite rules could not be written. "
                . "Permalinks stay broken until the file is writable and the settings are saved again."
            );
        }

        return true;
    }

    /**
     * Not thrown: disabling must always work, and other exceptions become a fatal error.
     *
     * @return bool
     */
    public function deactivate(): bool
    {
        if (!parent::deactivate()) {
            return false;
        }

        if (!$this->rules->remove()) {
            $this->reportRulesNotRemoved();
        }

        return true;
    }

    /**
     * Leftover rules keep routing unknown paths to the plugin.
     *
     * @return void
     */
    private function reportRulesNotRemoved(): void
    {
        global $DIC;

        $message = "Seo: the permalink rewrite rules could not be removed. Delete the block "
            . "between the two ilias-uihk_seo markers by hand.";

        $this->logger->error($message);

        if (isset($DIC["tpl"])) {
            $DIC->ui()->mainTemplate()->setOnScreenMessage("failure", $message, true);
        }
    }

    /**
     * ILIAS raises "deleteReference" right before the ref_id is removed.
     *
     * @param string $a_component
     * @param string $a_event
     * @param array<string, mixed> $a_parameter
     * @return void
     */
    public function handleEvent(string $a_component, string $a_event, array $a_parameter): void
    {
        if ($a_component !== "components/ILIAS/ILIASObject" || $a_event !== "deleteReference") {
            return;
        }

        $ref_id = (int) ($a_parameter["ref_id"] ?? 0);
        if ($ref_id > 0) {
            (new ilSeo())->deleteForRefId($ref_id);
        }
    }

    /** @return list<CronJob> */
    public function getCronJobInstances(): array
    {
        $instances = [
            new ilSeoSitemapBuilderCronJob($this),
        ];

        return $instances;
    }

    /**
     * @param string $jobId
     * @return CronJob
     */
    public function getCronJobInstance(string $jobId): CronJob
    {
        foreach ($this->getCronJobInstances() as $cron_job) {
            if ($jobId === $cron_job->getId()) {
                return $cron_job;
            }
        }

        throw new OutOfBoundsException("Could not find any job for id '{$jobId}'");
    }
}
