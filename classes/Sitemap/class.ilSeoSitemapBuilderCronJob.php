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
use ILIAS\Cron\Job\JobResult;
use ILIAS\Cron\Job\Schedule\JobScheduleType;

class ilSeoSitemapBuilderCronJob extends CronJob
{
    /** @var string */
    public const CRON_JOB_ID = ilSeoPlugin::PLUGIN_ID . "_sitemap_builder";

    /** @var string */
    public const SITEMAP_FILE_NAME = "sitemap.xml";

    /** @var string */
    public const SITEMAP_INDEX_FILE_NAME = "sitemap-index.xml";

    /** @var string */
    public const ROBOTS_FILE_NAME = "robots.txt";

    /** @var ilSeoPlugin */
    protected ilSeoPlugin $plugin;

    /** @var ilDBInterface */
    protected ilDBInterface $db;

    /** @var ilSeo */
    protected ilSeo $seo;

    /**
     * @param ilSeoPlugin $plugin
     */
    public function __construct($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * @return string
     */
    public function getId(): string
    {
        return self::CRON_JOB_ID;
    }

    /**
     * @return string
     */
    public function getTitle(): string
    {
        return $this->plugin->txt("sitemap_builder");
    }

    /**
     * @return string
     */
    public function getDescription(): string
    {
        return $this->plugin->txt("sitemap_builder_info");
    }

    /**
     * @return JobScheduleType
     */
    public function getDefaultScheduleType(): JobScheduleType
    {
        return JobScheduleType::IN_DAYS;
    }

    /**
     * @return int
     */
    public function getDefaultScheduleValue(): ?int
    {
        return 1;
    }

    /**
     * @return bool
     */
    public function hasAutoActivation(): bool
    {
        return false;
    }

    /**
     * @return bool
     */
    public function hasFlexibleSchedule(): bool
    {
        return true;
    }

    /**
     * @return bool
     */
    public function hasCustomSettings(): bool
    {
        return false;
    }

    /**
     * @return bool
     */
    public function isManuallyExecutable(): bool
    {
        return true;
    }

    /**
     * @return JobResult
     */
    public function run(): JobResult
    {
        global $DIC;

        $this->db = $DIC->database();
        $this->seo = new ilSeo();

        $pages = $this->fetchPublishablePages();
        $this->logRunSummary($pages);

        if ($pages === []) {
            return $this->deleteSitemap();
        }

        try {
            $generator = $this->createGenerator();
            $this->addUrls($generator, $pages);
            $generator->flush();
            $generator->finalize();
            $generator->updateRobots();
        } catch (Throwable $e) {
            $this->plugin->logger->error("Sitemap generation failed: " . $e->getMessage());
            return $this->result(JobResult::STATUS_FAIL, "Cannot create the sitemap. Check logs for details.");
        }

        $pages_count = count($pages);
        return $this->result(JobResult::STATUS_OK, "Sitemap successfully generated with {$pages_count} urls.");
    }

    /**
     * The query applies only the SQL-decidable gates; ilSeoSitemapStatus decides the rest.
     * @return array<int, array<string, mixed>>
     */
    protected function fetchPublishablePages(): array
    {
        $res = $this->db->query(
            "SELECT s.ref_id, s.secondary_id, s.lang, s.type, s.permalink, s.robots, s.priority, s.frequency,
                d.has_object, d.last_change
            FROM " . ilSeoPlugin::TABLE_DATA . " s
            INNER JOIN (" . ilSeoSitemapStatus::objectDateSubquery($this->db) . ") d ON d.ref_id = s.ref_id
            WHERE " . $this->db->in("s.lang", ilSeoSitemapStatus::activeDbLangs(), false, "text") . "
            ORDER BY s.permalink ASC;"
        );

        $candidates = [];
        while ($page = $this->db->fetchAssoc($res)) {
            $candidates[] = $page;
        }

        $shortlinks = new ilSeoShortlinks($this->db);
        $pages = [];
        foreach ((new ilSeoSitemapStatus($this->seo))->classify($candidates) as $index => $verdict) {
            if (!ilSeoSitemapStatus::isInSitemap($verdict["status"])) {
                continue;
            }

            // Shadowed or reserved addresses are answered by something else, so they are not listed.
            $row = $candidates[$index] ?? null;
            if ($row === null) {
                continue;
            }

            $shadowed = (string) $row["permalink"];
            if (ilSeoPermalink::isReserved($shadowed) || $shortlinks->isShadowed($shadowed)) {
                continue;
            }

            $pages[] = array_merge($row, $verdict);
        }

        return $pages;
    }

    /**
     * The only record of the rows the query never returned.
     *
     * @param array<int, array<string, mixed>> $pages
     * @return void
     */
    protected function logRunSummary(array $pages): void
    {
        $written = count($pages);

        $without_lastmod = count(array_filter(
            $pages,
            fn (array $page): bool => $page["status"] === ilSeoSitemapStatus::IN_NO_DATE
        ));

        $row = $this->db->fetchAssoc(
            $this->db->query("SELECT COUNT(*) AS cnt FROM " . ilSeoPlugin::TABLE_DATA)
        );
        $skipped = max(0, (int) ($row["cnt"] ?? 0) - $written);

        $this->plugin->logger->info(
            "Sitemap run: {$written} urls, {$without_lastmod} without lastmod, {$skipped} rows skipped as unpublishable."
        );
    }

    /**
     * Not under public/: composer du wipes it on every ILIAS 10 build.
     *
     * @return string
     */
    protected static function storageDir(): string
    {
        return ilSeoPlugin::PLUGIN_FS_DIR . "/assets";
    }

    /**
     * @param string $page
     * @return string|null
     */
    public static function resolveStaticFile(string $page): ?string
    {
        return match ($page) {
            self::SITEMAP_FILE_NAME, self::SITEMAP_INDEX_FILE_NAME, self::ROBOTS_FILE_NAME =>
                self::storageDir() . "/" . $page,
            default => null,
        };
    }

    /**
     * @throws InvalidArgumentException if the save directory is not writable
     * @return \Icamys\SitemapGenerator\SitemapGenerator
     */
    protected function createGenerator(): \Icamys\SitemapGenerator\SitemapGenerator
    {
        $config = new \Icamys\SitemapGenerator\Config();
        $config->setBaseURL(ILIAS_HTTP_PATH);
        $config->setSaveDirectory(self::storageDir());

        $generator = new \Icamys\SitemapGenerator\SitemapGenerator($config);
        $generator->setMaxURLsPerSitemap(50000); // protocol maximum
        $generator->setSitemapFileName(self::SITEMAP_FILE_NAME);
        $generator->setSitemapIndexFileName(self::SITEMAP_INDEX_FILE_NAME);
        $generator->setSitemapStylesheet(ilSeoPlugin::PLUGIN_DIR . "/assets/sitemap.xsl");

        return $generator;
    }

    /**
     * @param \Icamys\SitemapGenerator\SitemapGenerator $generator
     * @param array<int, array<string, mixed>> $pages
     * @return void
     */
    protected function addUrls(\Icamys\SitemapGenerator\SitemapGenerator $generator, array $pages): void
    {
        $alternates = $this->groupAlternates($pages);
        $timezone = new DateTimeZone(ilTimeZone::_getDefaultTimeZone() ?: "UTC");

        foreach ($pages as $page) {
            // One malformed row costs one URL, not the whole sitemap.
            $permalink = (string) $page["permalink"];
            // Here an empty permalink is the homepage by construction.
            if (!ilSeoPermalink::isValid($permalink, $permalink === "")) {
                $this->plugin->logger->warning("Sitemap: skipping malformed permalink '{$permalink}'.");
                continue;
            }

            // Omitted, not "now": a zero date would format as year -1.
            $raw_last_change = (string) ($page["last_change"] ?? "");
            $last_change = ilSeoSitemapStatus::hasUsableDate($raw_last_change)
                ? new DateTime($raw_last_change, $timezone)
                : null;

            $generator->addURL(
                "/" . $permalink,
                $last_change,
                ilSeoFrequency::normalize((string) ($page["frequency"] ?? "")),
                round((float) ilSeoPriority::normalize((int) ($page["priority"] ?? ilSeoPriority::DEFAULT_VALUE)) / 10.0, 1),
                $alternates[self::pageKey($page)] ?? []
            );
        }
    }

    /**
     * @param array<int, array<string, mixed>> $pages
     * @return array<string, array<int, array{hreflang: string, href: string}>>
     */
    protected function groupAlternates(array $pages): array
    {
        $alternates = [];

        foreach ($pages as $page) {
            $key = self::pageKey($page);
            $href = ILIAS_HTTP_PATH . "/" . $page["permalink"];

            if ((string) $page["lang"] !== "-") {
                $alternates[$key][] = ["hreflang" => (string) $page["lang"], "href" => $href];
                continue;
            }

            // Default-language row: also emit x-default.
            $alternates[$key][] = ["hreflang" => ilSeoLanguage::getDefaultLang(), "href" => $href];
            $alternates[$key][] = ["hreflang" => "x-default", "href" => $href];
        }

        return $alternates;
    }

    /**
     * @param array<string, mixed> $page
     * @return string
     */
    protected static function pageKey(array $page): string
    {
        return $page["ref_id"] . "." . $page["secondary_id"];
    }

    /**
     * @return JobResult
     */
    protected function deleteSitemap(): JobResult
    {
        $this->removeGeneratedFiles();

        return $this->result(
            JobResult::STATUS_NO_ACTION,
            "No sitemap written: there are no public web pages."
        );
    }

    /**
     * Above the per-file URL limit there are numbered parts plus an index.
     *
     * @return string[] absolute paths of the files that exist
     */
    public static function existingSitemapFiles(): array
    {
        $dir = self::storageDir();
        $files = [];
        foreach (glob($dir . "/sitemap*.xml") ?: [] as $path) {
            $name = basename($path);
            if (
                $name === self::SITEMAP_FILE_NAME
                || $name === self::SITEMAP_INDEX_FILE_NAME
                || preg_match('/^sitemap\d+\.xml$/', $name) === 1
            ) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * Removed, not emptied: an empty file is invalid XML.
     *
     * @return void
     */
    public function removeGeneratedFiles(): void
    {
        foreach (self::existingSitemapFiles() as $path) {
            if (!unlink($path)) {
                $this->plugin->logger->error("Cannot remove {$path}.");
            }
        }

        $this->removeSitemapFromRobots();
    }

    /**
     * @return void
     */
    protected function removeSitemapFromRobots(): void
    {
        $robots_path = self::storageDir() . "/" . self::ROBOTS_FILE_NAME;
        if (!is_file($robots_path)) {
            return;
        }

        $content = file_get_contents($robots_path);
        if ($content === false) {
            return;
        }

        $lines = array_filter(
            explode(PHP_EOL, $content),
            fn (string $line): bool => !str_starts_with($line, "Sitemap:")
        );

        if (file_put_contents($robots_path, implode(PHP_EOL, $lines)) === false) {
            $this->plugin->logger->error("Cannot write {$robots_path}.");
        }
    }

    /**
     * @param int $status
     * @param string $message
     * @return JobResult
     */
    protected function result(int $status, string $message): JobResult
    {
        $result = new JobResult();
        $result->setStatus($status);
        $result->setMessage($message);
        return $result;
    }
}
