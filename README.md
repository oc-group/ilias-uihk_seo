# SEO UI plugin for ILIAS
Add SEO functionalities to ILIAS, including multilingual metadata, per-language hreflang tags in the sitemap, and a language switcher in the GlobalScreen metabar.

## Credits

Developed by **OC Open Consulting SB Srl** as part of the Horizon Europe project
[**DIAMETER**](https://www.diameter-eu.org/).

![Funded by the European Union](docs/FundedbytheEU_logo.png)

Funded by the European Union under Grant Agreement No 101177422. Views and opinions expressed are
however those of the author(s) only and do not necessarily reflect those of the European Union or
the European Commission. Neither the European Union nor the granting authority can be held
responsible for them.

## Web Server Requirements

Permalink routing works under both Apache and nginx, but the two are handled differently. On
activation, and again every time you save the configuration, the plugin writes an Apache block into
`assets/apache.conf`, inside its own plugin directory. It does **not** write into
`public/.htaccess`: ILIAS's own setup regenerates that file on every build, which would silently
discard a block written there. nginx has no equivalent managed file; its block is only generated in
memory, for the Configuration screen's permalink-routing panel to show, and an administrator pastes
it in by hand.

#### Apache

- **A vhost directive is required, once per installation**, added by an administrator to the
  Apache vhost configuration (not `public/.htaccess`). Place it directly inside the `<VirtualHost>`
  block, **outside** any `<Directory>` block. If your vhost already has this line inside a
  `<Directory>` block together with `RewriteOptions Inherit` (the placement used up to ILIAS 10),
  it is not in place for ILIAS 11: move it to the `<VirtualHost>` block and delete the
  `RewriteOptions Inherit` line. The Configuration screen's permalink-routing panel shows this
  exact line, built from this installation's own absolute path:

  ```apache
  <VirtualHost *:80>
      # ... DocumentRoot, <Directory> and the rest of your vhost ...
      IncludeOptional /path/to/ilias/public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/Seo/assets/apache.conf
  </VirtualHost>
  ```

  Placement matters. `public/.htaccess` ends with a catch-all shortlink rule that answers every
  one-segment path (`/my-page/`) with an empty 404 before anything declared inside a `<Directory>`
  block gets a chance to run. Rules at vhost level run first, so every permalink, one segment or
  many, reaches the plugin.

  Use the **absolute** path shown by the panel, not a path relative to your ILIAS root:
  `IncludeOptional` resolves a relative path against Apache's `ServerRoot`, not against the
  vhost, so a relative path here loads nothing and fails silently. This is the
  only step to repeat by hand: once it is in place, every later regeneration of
  `assets/apache.conf` applies automatically on the next Apache reload.
- **`mod_rewrite` must be enabled.** The block is wrapped in `<IfModule mod_rewrite.c>`, so without
  the module it is silently skipped and every permalink 404s.
- **A regenerated `assets/apache.conf` is not picked up until Apache is reloaded**, since
  `IncludeOptional` is parsed at startup/reload rather than on every
  request. This applies to any content change to the file, including an ordinary configuration save.
  The permalink-routing panel states this explicitly.
- `assets/apache.conf` is owned entirely by the plugin and rewritten in full on every activation and
  configuration save. **Do not edit it by hand.**
- The block's final rule carries `QSA`, so a permalink visited with a query string such as
  `?utm_source=newsletter` keeps it. An installation that applied the rules before this release
  has to regenerate `assets/apache.conf` (save the configuration) and reload Apache for the
  parameter to reach ILIAS.
- The same rule carries `B`, which escapes the path before Apache puts it into the `page`
  parameter. Without it an encoded `&` in the path (`/slug%26page%3Devil/`) is decoded, splits
  the query and makes a slug that was never requested resolve. With it such a request answers
  404, as on nginx. The same regeneration and reload apply.

#### nginx

The plugin's block takes over the server's `location /`, and nginx accepts only one
`location /` per server, so the block replaces what is there today. An administrator must:

1. Open `Administration` -> `Plugins` -> `Seo` -> `Configure` -> `Configuration`, and copy the
   generated block shown behind the panel's nginx button.
2. In the site's `server {}` block, remove the existing `location /` and anything that only serves
   it:
   - on a default server, that is `location / { try_files $uri $uri/ =404; }`;
   - on ILIAS 11 with the shortlink block from ILIAS's own documentation
     (`components/ILIAS/StaticURL/CONFIGURATION.md`), remove both its `location /` and its
     `location @shortlink`, and **keep** its `location ^~ /go/`.
3. Paste the copied block in their place.
4. Check and reload nginx (`nginx -t`, then `nginx -s reload`). A leftover `location /` makes
   `nginx -t` fail with `duplicate location "/"`.
5. Repeat these steps whenever `ILIAS_HTTP_PATH` changes, or after any plugin update that changes
   the generated block.

ILIAS 11 shortlinks keep working without their own nginx block: the plugin forwards a one segment
address that matches an active shortlink to `goto.php/shortlink/<alias>`.

This requires the standard ILIAS PHP-FPM location already present in the server block. Because that
is a regex location and the SEO block is a plain prefix location, nginx checks the regex location
first, so a native `PATH_INFO` script (such as `goto.php/crs/128/`) is never hijacked by the
rewrite.

The block sends `/go/` links to `goto.php` and `data/<a>/<b>/<c>` requests to `wac.php`. It does not
replace ILIAS's own nginx PHP and `data/` protection rules, which the server block still needs: the
plugin rule alone does not stop PHP execution of files at a shallower depth under `data/`.
It also does not replace core's own rewrites for `goto_*.html` and `<client>_user_` links, which
the server block still needs.

#### Both web servers

The web server user needs write access to `assets/` for the Apache file. A failed write is never
silent: activation reports it, and so does the configuration screen's save and its
permalink-routing panel. The plugin still activates in that case, with everything but permalink
routing working. nginx needs no write access anywhere, since its block is never written to disk.

## Installation

### Download the plugin

From the ILIAS directory, run:

```sh
mkdir -p public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
cd public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
git clone -b release_11 https://github.com/oc-group/ilias-uihk_seo Seo
```

### Install Composer dependencies

```sh
cd Seo
composer install --no-dev
```

### Install the plugin

Return to the ILIAS root directory (one level above `public/`) and run:

```sh
composer du
```

**Never pass `--no-scripts`.** The plugin's object-level metadata editor is reached through a ctrl
base class of its own; until the post-autoload-dump scripts run, ILIAS cannot route to it, and its
forms fail to save with nothing logged.

Then, in ILIAS Administration:

1. Go into `Administration` -> `Extending ILIAS` -> `Plugins`
2. Look for the name of this plugin
3. Click on `Actions` -> `Install`

### Public visibility

A permalink only serves content that an **anonymous** visitor may open. Grant the `Anonymous` role
`read` (and `visible`) on every object you intend to publish, otherwise the page is excluded from the
sitemap and the permalink resolves to the login screen. The **Overview** screen shows the resulting
per-row sitemap status, including `not public`.

## Updating

Replacing the plugin directory does **not** carry over the dependency tree, because it is
gitignored and does not ship with the code. Run all four steps, in this order.

1. Update the sources:

```sh
cd public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/Seo
git pull
```

2. Reinstall the dependency tree, from the plugin directory:

```sh
composer install --no-dev
```

3. Regenerate the class map and the artifacts. **From the ILIAS directory, not the plugin directory:**

```sh
cd /path/to/ilias
composer du
```

4. In ILIAS Administration:

- `Extending ILIAS` -> `Plugins` -> this plugin -> `Actions` -> `Update`. **Run this after every
  version bump, without exception.** Skipping it does more than postpone the update: the artifacts
  rebuilt in step 3 now carry the new version, ILIAS sees a pending update, and the plugin stops
  loading at the next request. Nothing is logged, and the plugin list still shows it as active; the
  plugin simply contributes nothing to any page until the action is run.
- `Languages` -> `Refresh Languages`, whenever a release renames or adds translation keys. `composer du`
  does not do this. Without it the affected screens display raw key names such as
  `screen_overview_title` instead of their labels.

The generated web server rules are rewritten only when the plugin is activated or the configuration is
saved, never by `git pull` or `composer du`. After updating, open the plugin's `Configure` screen and
save the configuration so `assets/apache.conf` is regenerated, then reload the web server (Apache only
reads the file at reload; nginx needs the regenerated block pasted again, as described above).

When the update comes with a move from ILIAS 10 to ILIAS 11, also check the web server wiring
under [Web Server Requirements](#web-server-requirements): on Apache the `IncludeOptional` line
moves out of the `<Directory>` block, and on nginx a shortlink block from the ILIAS documentation
has to give way to the plugin's block.

## Administration

Everything the plugin offers an administrator is reached the ordinary way ILIAS reaches any
plugin's own settings: `Administration` -> `Extending ILIAS` -> `Plugins` -> **Seo** ->
`Configure`. That one entry point opens two tabs.

| Tab | What it opens |
|---|---|
| **Overview** | Every ILIAS object that has SEO metadata. Filter by language, robots and update frequency; bulk-edit robots, priority and frequency; edit or delete a single page's metadata. Also shows each row's sitemap status. |
| **Configuration** | The installation's SEO settings, described below. |

`Configure` opens on Overview when no tab is named, and switches to Configuration when that tab is
clicked.

**Who sees this.** The `Configure` action itself appears for anyone who can reach
`Administration` -> `Extending ILIAS` -> `Plugins` at all: core builds that link purely from the
existence of the plugin's configuration class, with no permission check of its own. Reaching
either tab is a separate, stricter question: both re-check `write` on the administration root on
every request, and a user without it is redirected to their starting page with a "no permission"
message rather than seeing either screen's content.

### Configuration

`Administration` -> `Extending ILIAS` -> `Plugins` -> `Seo` -> `Configure` -> **Configuration**
tab. One screen, one form, two sections:

- **Settings**: website title. Saving this form is also
  what regenerates the permalink rewrite files (see Web Server Requirements above).
- **Language**: the active SEO languages, one default (master) plus any secondary ones, with
  a page count and translation percentage per language. Stored as JSON under the `seo_langs`
  config key. The default language is always active, whatever its own checkbox says.

## Cron Jobs

One cron job ships with the plugin; it is **inactive by default** and must be activated under
`Administration` -> `System Settings and Maintenance` -> `Cron Jobs`.

| Job | What it does |
|---|---|
| **Sitemap builder** | Writes `sitemap.xml` in the ILIAS root and adds the `Sitemap:` line to `robots.txt`. When no page is publishable it removes the file and the `robots.txt` line again. Search engines find the sitemap through that `Sitemap:` line; the plugin does not ping them. Uninstalling the plugin removes the cron job, every generated sitemap file and the `Sitemap:` line as well. |

Without it no `sitemap.xml` is ever produced.

## Public API

This is the funded, open-source base plugin. Other plugins can build against it. That integration
surface is thirteen methods across four classes, each marked with an `@api` PHPDoc tag on the
method itself: their signatures are not changed casually, because outside consumers depend on
them. Every method but one only reads; `deleteForPage()`
is the sole write, and it is the plugin's single writer of SEO metadata, so the contract adds no
write path of its own.

`ilSeo`:

- `fetchCrawlableKeys()`: bulk crawlable-key read
- `lastChangeForType()`: object-type last-change lookup
- `fetchAllRows()`: bulk full-row read
- `fetchById()`: single-row metadata read
- `hasPublicAccess()`: public-access test
- `fetchLangsFor()`: languages a page has SEO data for
- `deleteForPage()`: delete one page's stored metadata in every language it has (the sole write)

`ilSeoLinkTargetResolver`:

- `resolveGotoTarget()`, `resolveIntLinkTarget()`, `resolveExtLinkTarget()`: link target resolution

`ilSeoReachability`:

- `unreachableRefIds()`: unreachable ref ids

`ilSeoRobots`:

- `follows()`, `langKey()`: robots follow test and label

Nothing else in this codebase, including any other public method on these same four classes, is
part of that contract.

## Architecture Notes

The plugin injects `<meta>` tags and hreflang `<link>` elements into the page head, and adds a
language switcher to the GlobalScreen metabar when multiple SEO languages are active. Its
administration screens are reached through core's own plugin-configuration route. The plugin's one
ctrl base class is reserved for the object-level metadata editor and the metabar quick form. Every
one of these classes is resolved from the same generated ilCtrl artifacts, which is why
`composer du` must always run its post-autoload-dump scripts (see Installation).
