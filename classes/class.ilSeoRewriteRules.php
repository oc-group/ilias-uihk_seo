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

/** Targets must stay under Customizing/ or data/: composer du wipes the webroot. */
class ilSeoRewriteRules
{
    /** @var ilSeoPlugin */
    private ilSeoPlugin $plugin;

    /**
     * @return string
     */
    private function apacheTargetPath(): string
    {
        return ilSeoPlugin::PLUGIN_FS_DIR . "/assets/apache.conf";
    }

    /**
     * @return string
     */
    private function nginxTargetPath(): string
    {
        return ilSeoPlugin::PLUGIN_FS_DIR . "/assets/nginx.conf";
    }

    /**
     * @param ilSeoPlugin $plugin
     * @return void
     */
    public function __construct(ilSeoPlugin $plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * Only picks which config the status panel shows first.
     *
     * @return bool
     */
    public static function isNginx(): bool
    {
        $software = $_SERVER["SERVER_SOFTWARE"] ?? "";

        return stripos($software, "nginx") !== false;
    }

    /**
     * @return string
     */
    public function apacheDisplayPath(): string
    {
        return ltrim(ilSeoPlugin::PLUGIN_DIR, "./") . "/assets/apache.conf";
    }

    /**
     * @return string
     */
    public function nginxDisplayPath(): string
    {
        return ltrim(ilSeoPlugin::PLUGIN_DIR, "./") . "/assets/nginx.conf";
    }

    /**
     * @return string|null
     */
    public function apacheConfigContents(): ?string
    {
        return $this->readFile($this->apacheTargetPath());
    }

    /**
     * At vhost level these rules run before the public/.htaccess catch-all.
     *
     * @return string
     */
    public function apacheIncludeSnippet(): string
    {
        $plugin_dir = realpath(ilSeoPlugin::PLUGIN_FS_DIR) ?: ilSeoPlugin::PLUGIN_FS_DIR;

        return "IncludeOptional " . $plugin_dir . "/assets/apache.conf";
    }

    /**
     * @return string
     */
    public function nginxPortFixSnippet(): string
    {
        return implode("\n", [
            "location ~ ^(.+\.php)(/.+)?\$ {",
            "    fastcgi_split_path_info ^(.+\.php)(/.+)?\$;",
            "    fastcgi_pass unix:/run/php/php-fpm.sock;",
            "    include fastcgi_params;",
            "    fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;",
            "    fastcgi_param PATH_INFO \$fastcgi_path_info;",
            "    fastcgi_param HTTP_HOST \$http_host;",
            "}",
        ]);
    }

    /**
     * Built in memory: no nginx file is written. Escape with ilSeoEscape::html() when embedding.
     *
     * @return string
     */
    public function nginxConfigContents(): string
    {
        $nginx = $this->plugin->getTemplate("default/tpl.nginx.conf", false, true);
        $nginx->setVariable("ILIAS_HTTP_PATH", ILIAS_HTTP_PATH);
        $nginx->setVariable("ILIAS_RELATIVE_PATH", parse_url(ILIAS_HTTP_PATH, PHP_URL_PATH));

        return $nginx->get();
    }

    /**
     * null before the first apply() or when the file is unreadable.
     *
     * @param string $target
     * @return string|null
     */
    private function readFile(string $target): ?string
    {
        if (!is_file($target)) {
            return null;
        }

        $content = file_get_contents($target);

        return $content !== false ? $content : null;
    }

    /**
     * ILIAS_RELATIVE_PATH is unused by the template: only domain-root installs are supported.
     *
     * @return bool false when the file could not be written
     */
    public function apply(): bool
    {
        $apache = $this->plugin->getTemplate("default/tpl.apache.conf", false, true);
        $apache->setVariable("ILIAS_HTTP_PATH", ILIAS_HTTP_PATH);
        $apache->setVariable("ILIAS_RELATIVE_PATH", parse_url(ILIAS_HTTP_PATH, PHP_URL_PATH));

        return file_put_contents($this->apacheTargetPath(), $apache->get()) !== false;
    }

    /**
     * @return bool false only when the rewrite itself failed
     */
    public function remove(): bool
    {
        $apache_removed = $this->removeFile($this->apacheTargetPath());
        $nginx_removed = $this->removeFile($this->nginxTargetPath());

        return $apache_removed && $nginx_removed;
    }

    /**
     * false only when an existing file could not be deleted.
     *
     * @param string $target
     * @return bool false only when an existing file could not be deleted
     */
    private function removeFile(string $target): bool
    {
        if (!is_file($target)) {
            return true;
        }

        return unlink($target);
    }
}
