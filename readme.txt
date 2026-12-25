=== Nexura Redirects – 301 Redirects, 404 Monitor & DB Migration ===
Contributors: prokashsarker2026, nexurasecurity
Tags: redirect, 301 redirect, redirection, 404, search replace
Requires at least: 5.6
Tested up to: 7.2
Stable tag: 1.2.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

301 redirect manager with 404 monitor, automatic redirects when a URL changes, regex rules, CSV import and serialized-safe search and replace.

== Description ==

**Nexura Redirects** is a lightweight **301 redirect manager**, **404 error monitor** and **database search and replace** tool for WordPress. Use it when you change permalinks, move to a new domain, clean up broken links or switch from another redirect plugin.

You manage everything from one screen in your dashboard. There is no account to create and no server configuration to edit.

### Key Features

= 301 Redirect Manager =
Create, edit, search and delete **301, 302, 303, 307 and 308 redirects**. Send visitors to another page or to any external URL, sort rules into groups, and see how often and when each redirect was last used.

= 404 Error Monitor =
Log every **404 "Page Not Found"** request with its URL, hit count, referrer, user agent and IP address. Turn any entry into a redirect with one click.

= Automatic Redirects When a URL Changes =
Change the slug of a published post, page or public custom post type and a 301 redirect from the old URL is created for you. When a parent page moves, its **child pages are redirected too**.

= Regex Redirects =
Redirect whole sections with regular expressions and capture groups (`$1`, `$2`). Patterns are checked when you save them, so a typo cannot silently break a rule.

= Serialized Search and Replace =
Move your database from one domain to another. PHP serialized data keeps its correct string lengths, and URLs inside JSON, as used by **Elementor**, are replaced as well. A dry run shows what would change first.

= Site Relocation, HTTPS and www =
Redirect an entire site to a new domain, force **HTTPS** (also behind Cloudflare and other proxies), add or remove **www**, and point old domains to your main one with site aliases.

= Import and Export =
Import **CSV, JSON or Apache .htaccess** redirects. Export to CSV, JSON, Apache or Nginx rules, for all redirects or a single group.

= Privacy Controls =
Store full IP addresses, anonymized ones or none. Choose separately how long redirect logs and 404 logs are kept; old entries are removed every day.

### Problems It Solves

* **"Too many redirects" (`ERR_TOO_MANY_REDIRECTS`):** chains such as A → B → A are detected and stopped before they reach the browser.
* **Trailing slashes:** `/page` and `/page/` match the same rule.
* **UTM and tracking parameters:** a redirect still works when `?utm_source=...` is added, and you can pass the parameters on to the target.
* **Non-English URLs:** Bangla, Arabic, Japanese, Cyrillic and other scripts work, whether you type them normally or paste the encoded version.
* **WordPress in a subdirectory:** rules work for sites installed in a folder such as `example.com/blog`.
* **Growing log tables:** log retention keeps your database small.

### Switching From Another Redirect Plugin

Export your redirects as CSV and upload the file in the Import tab. Column names from **Redirection**, **Rank Math**, **Yoast SEO Premium** and similar plugins are recognised, including regex rules and status codes. Disabled rules and redirects you already have are skipped.

== Installation ==

1. In your dashboard go to **Plugins > Add New** and search for "Nexura Redirects", or upload the plugin ZIP file.
2. Click **Install Now**, then **Activate**.
3. Follow the short setup wizard.
4. Open **Redirects** in the admin menu to add your first redirect.

== Frequently Asked Questions ==

= How do I create a 301 redirect in WordPress? =
Open **Redirects** in the admin menu, enter the old path (for example `/old-page/`) as Source URL and the new page as Target URL, then click **Add redirect**. The code 301 (Moved Permanently) is selected by default.

= Why is my redirect not working? =
Check these first:

1. Clear your page cache and CDN cache. A cached page is served before WordPress runs.
2. Test in a private window. Browsers remember 301 redirects.
3. Make sure no other redirect plugin or server rule handles the same URL.
4. Rules cannot apply to real files on the server, such as images or PDFs, because those requests normally do not reach WordPress.

= How do I fix "too many redirects"? =
Nexura Redirects stops loops between its own rules. If the error remains, look for a second plugin, an `.htaccess` rule or a CDN setting that redirects the same URL, and check that both addresses in **Settings > General** use the right protocol and domain.

= Can I redirect to another domain? =
Yes. Enter the full address, for example `https://example.com/page`, as the target.

= Does it support regex or wildcard redirects? =
Yes. Tick **Regular Expression (Regex)** and use a pattern such as `^/blog/(.*)` with the target `/news/$1`.

= Will UTM parameters be kept? =
Choose **Pass query parameters to target** in the Options tab and parameters such as `?utm_source=facebook` are added to the target URL.

= Can I redirect all 404 pages automatically? =
No. Sending every missing page to the homepage is treated as a soft 404 by search engines. Use the 404 log to redirect the URLs that matter to a relevant page.

= Will the search and replace break Elementor pages? =
It is built to keep them intact: serialized data is rewritten with correct lengths and JSON data is handled too. Damaged data is left unchanged. As with any database tool, make a backup and run the dry run first, then use Elementor's **Regenerate CSS** tool afterwards.

= Does the plugin slow down my website? =
Redirects are looked up with indexed database queries, and only on front-end pages. No scripts or styles are loaded for visitors.

= Can I turn off the logs? =
Yes. Set redirect logs or 404 logs to "No logs" in the Options tab.

= Is it GDPR friendly? =
You control what is stored: full, anonymized or no IP addresses, and how long logs are kept. All data can be deleted with one button.

= What happens when I uninstall the plugin? =
Its tables and settings are removed. Export your redirects first if you want to keep them. Settings of other Nexura plugins are not touched.

== Screenshots ==

1. Redirects: add, edit and search your 301, 302, 303, 307 and 308 redirects.
2. 404 monitor: see broken URLs and create a redirect with one click.
3. Search and replace: migrate a domain with a dry run first.
4. Import redirects from CSV, JSON or .htaccess.
5. Site settings: relocation, aliases, HTTPS and preferred domain.
6. Options: log retention, IP privacy and matching behaviour.

== Changelog ==

= 1.2.0 =
* Important fix: Search and Replace could overwrite rows in tables with a combined primary key. Every row is now updated individually.
* Important fix: "Delete plugin data" and uninstalling no longer remove the settings of other Nexura plugins.
* Security: Search and Replace no longer creates PHP objects from database content.
* Security: Regex captures can no longer turn a local target into a redirect to another domain.
* Security: The setup wizard only installs a plugin for users allowed to install plugins, and only when they tick the box.
* Security: 404 log exports are protected against spreadsheet formulas.
* New: URLs inside JSON, such as Elementor data, are replaced during a migration.
* New: Child pages are redirected when the slug of their parent changes.
* New: Import .htaccess rules, Redirection JSON files, and Rank Math and Yoast CSV files with their status codes and regex rules.
* New: Export Apache and Nginx rules, and export a single group.
* New: Option to leave post GUIDs unchanged during search and replace.
* Fix: Redirect loops across several rules are detected.
* Fix: Bangla, Arabic and other encoded URLs are saved and matched correctly.
* Fix: Regex patterns starting with a slash work, and invalid patterns are rejected.
* Fix: Force HTTPS no longer loops behind Cloudflare Flexible SSL or a load balancer.
* Fix: A preferred domain that contradicts the Site Address no longer causes a loop.
* Fix: Rules with query parameters take priority, and parameters match in any order.
* Fix: The case-insensitive option can now be turned off.
* Fix: Visits with very long user agents or referrers are logged, and the first 404 counts as one hit.
* Fix: CSV files with a byte order mark, semicolons or no header row are imported completely, and uploads work on Windows servers.
* Fix: Results of an import are shown, and searches are kept when changing pages.
* Fix: Targets such as `example.com/page` or a path on a subdirectory install are saved as working URLs.
* Fix: Deleting a group moves its redirects to the default group.
* Fix: Tables are created and upgraded on multisite and after background updates.
* Tweak: Removed form fields that had no effect.
* Tweak: Compatible with WordPress 7.2 and the CSV changes in PHP 8.4.

= 1.1.2 =
* Fix: Prevented MySQL strict mode (NO_ZERO_DATE) errors during table creation on modern MySQL 5.7+ / 8.0+ and MariaDB.
* Fix: Resolved external URL redirect stripping and safely enabled external redirection with allowed_redirect_hosts filter.
* Fix: Implemented full CSV import parsing with header detection and auto-format detection.
* Fix: Added scheduled daily WP-Cron log pruning task for redirect and 404 logs based on retention settings.
* Fix: Added real visitor IP detection behind Cloudflare proxies (HTTP_CF_CONNECTING_IP) and IP validation.
* Fix: Added dedicated Migration (Serialized Search & Replace) tab in admin interface with memory-safe chunking.
* Fix: Implemented single delete and bulk delete with CSRF nonce verification in 404 list table.
* Fix: Added pre-population of source URL when clicking "Add Redirect" from 404 logs.
* Fix: Scoped admin asset enqueuing strictly to plugin pages and post edit screens.
* Fix: Synchronized Setup Wizard option keys with plugin settings.
* Fix: Resolved infinite circular redirect loop on permalink change reversals.
* Tweak: Optimized database pagination queries across all list tables to remove slow subqueries.

= 1.1.1 =
* Fix: Fully implemented backend logic for the Site tab (Relocate, Canonical Domains, HTTPS, Aliases).
* Fix: Auto Redirects now correctly respect the "Monitor URL changes" setting.
* Fix: Logger engine now strictly follows privacy settings for Redirect Logs, 404 Logs, and IP Logging.
* Fix: Missing form tags and button types in Import/Export tab preventing imports.
* Fix: "Delete plugin data" button now correctly deletes plugin data from the database.
* Fix: Uninstall routine now safely drops all orphaned groups and options data.
* Tweak: Resolved all PHPCS warnings and improved SQL query safety across the codebase.

= 1.1.0 =
* Enhancement: Massive SEO improvements in plugin description and tags.
* Feature: Added full translation support with POT file and 10 default languages (bn_BD, de_DE, fr_FR, es_ES, it_IT, pt_BR, nl_NL, ru_RU, ja, ar).
* Tweak: Refactored and improved UI text for a better user experience.

= 1.0.9 =
* Initial public release with Core Redirects, 404 Monitor, and Serialized Search & Replace.

== Upgrade Notice ==

= 1.2.0 =
Important: fixes data loss in Search and Replace on some tables, keeps other Nexura plugins' settings on uninstall, stops redirect loops and adds WordPress 7.2 support.
