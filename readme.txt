=== Samybaxy's Hyperdrive ===
Contributors: samybaxy
Donate link: https://github.com/samybaxy/samybaxy-hyperdrive/blob/main/DONATE.md
Tags: performance, optimization, speed, caching, conditional-loading
Requires at least: 6.4
Tested up to: 6.9
Stable tag: 6.2.0
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Leaves out large plugins such as WooCommerce or LearnPress on the pages that do not need them.

== Description ==

**Current Version:** 6.2.0

WordPress loads every active plugin on every page. A blog post loads the shop, the courses and the forms too, even if it shows none of them.

Samybaxy's Hyperdrive works out which plugins a page needs and leaves out the large ones that it does not. How much this saves depends on your site: on the number of large plugins, and on how many pages can do without them. The debug widget and the Performance Insights page show it for your own pages.

= Key Features =

* **Fewer plugins per page** - large plugins and their add-ons load only where they are needed
* **Little to set up** - switch filtering on; every plugin can be set to "Never restrict"
* **Automatic dependency resolution** - plugins that need each other load together
* **Pre-computed page index** - what each page needs is worked out when it is saved, not when it is visited
* **When unsure, load** - every plugin loads when the filter cannot tell what a request needs
* **Admin-only debug widget** - shows which plugins were loaded and left out

= How It Works =

1. When a page is saved, Hyperdrive looks for shortcodes, blocks and widgets in it and stores which plugins they belong to.
2. A small file in the mu-plugins folder runs before the other plugins. It looks up the requested page and leaves out the plugins that are not needed.
3. Everything that is not on the list of plugins that can be left out loads as usual.

= Detection =

The plugin automatically detects which plugins are needed via:

1. **URL-based detection** - Recognizes the addresses of shop, course, membership, affiliate, forum, event and form pages
2. **Content analysis** - Scans post content for shortcodes, blocks and Elementor widgets
3. **Dependency resolution** - Automatically loads all required plugin dependencies
4. **Site-wide content** - Headers, footers, popups, widgets, menus and theme files that can appear on any page
5. **Request signals** - Add-to-cart, download and referral links, and visitors with items in their cart
6. **Smart defaults** - Only large, known plugins and their add-ons can be left out; everything else always loads

= Plugins That Can Be Left Out =

* **WooCommerce** and the add-ons that need it
* **LearnPress** and its add-ons
* **Forms** - Fluent Forms, JetFormBuilder, Contact Form 7
* **Memberships** - Restrict Content Pro
* **Affiliates** - AffiliateWP
* **Forums and events** - bbPress, The Events Calendar

Page builders and all other plugins always load.

= Safety Features =

* Never filters WordPress admin area
* Never filters AJAX requests
* Never filters REST API requests
* Never filters WP-CRON requests
* Never filters sitemaps, feeds, previews and page-builder editors
* Maintains WordPress native plugin load order
* Loads all plugins whenever the filter is unsure or fails
* **Security:** Debug widget only visible to administrators
* **Security:** Plugin info hidden from frontend users and visitors
* **Clean:** Nothing is logged unless you turn on Runtime Logging

= What the Filter Itself Costs =

With an invented site of 500 posts and 60 plugins (`tests/tools/payload-bench.php` in the GitHub repository, PHP 8.2, one development computer):

* The data that is read on every request is about 25 KB, decoded in about 0.05 ms.
* The MU-loader takes about 1.1 ms per request without OPcache.

= Admin Interface =

Settings page at **Settings > Samybaxy's Hyperdrive** with:
* Enable/disable plugin filtering checkbox
* Enable/disable debug widget checkbox
* Essential Plugins page: which plugins can be left out, why, and a "Never restrict" switch for each
* List of the plugins that load on every page, and what uses them
* Dependency map viewer with statistics
* Recent log entries and Performance Insights (with Runtime Logging on)
* Buttons to rebuild or clear the stored data

= Debug Widget =

Floating widget that appears on frontend when enabled:
* **Admin only** - Only visible to logged-in administrators
* Frontend users and incognito visitors cannot see it (security)
* Shows how many plugins are active, loaded and left out, and lists them
* Opens with a click

== Installation ==

= Automatic Installation =

1. Upload the plugin files to `/wp-content/plugins/samybaxy-hyperdrive/` directory
2. Go to WordPress Admin > Plugins
3. Find "Samybaxy's Hyperdrive" and click "Activate"
4. Go to Settings > Samybaxy's Hyperdrive
5. Check "Enable Plugin Filtering"
6. Save changes

Then check your important pages, checkout above all.

= MU-Loader =

Filtering has to happen before WordPress loads plugins. A small file in the mu-plugins folder does that; without it nothing is filtered. It is installed when you activate the plugin.

If the folder is not writable, Settings > Samybaxy's Hyperdrive says so. Click "Install MU-Loader Now" there after changing the permissions, or copy the file yourself:
* From: `wp-content/plugins/samybaxy-hyperdrive/mu-loader/shypdr-mu-loader.php`
* To: `wp-content/mu-plugins/shypdr-mu-loader.php`

= Manual Installation =

1. Download the plugin files
2. Extract to `/wp-content/plugins/samybaxy-hyperdrive/`
3. Activate from WordPress Admin > Plugins
4. Enable filtering in Settings > Samybaxy's Hyperdrive

== Frequently Asked Questions ==

= Does it work with WooCommerce? =

Yes. It loads on shop, cart, checkout and account pages, on pages that contain its shortcodes, blocks or widgets, for its request addresses, and for visitors with items in their cart. The add-ons that need it load together with it.

= Does it work with JetEngine? =

Yes. JetEngine always loads. JetFormBuilder and JetWooBuilder can be left out of pages that do not use them.

= Does it work with Elementor? =

Yes. Elementor always loads. Its pages, templates and popups are searched for widgets of the plugins that can be left out.

= What if plugins break? =

If a page misses something, set the plugin it belongs to to "Never restrict" on the Essential Plugins page. You can also turn filtering off in Settings > Samybaxy's Hyperdrive.

If you cannot reach wp-admin, add this line to `wp-config.php`. Every plugin then loads on every page:

`define( 'SHYPDR_DISABLE', true );`

= Does it require configuration? =

Only switching filtering on. What each page needs is found automatically, and the Essential Plugins page lets you keep any plugin loaded everywhere.

= What about WordPress admin? =

Admin always loads all plugins (safe by design). Filtering only happens on frontend pages.

= Can I disable it temporarily? =

Yes, go to Settings > Samybaxy's Hyperdrive and uncheck "Enable Plugin Filtering".

= Does it work with caching plugins? =

Yes. Pages that come from a page cache do not run WordPress, so filtering helps with the requests that the cache does not answer. When a caching plugin fills its cache, all plugins are loaded.

= Will it improve my Google ranking? =

We cannot promise that. Page speed is one of many things search engines look at, and how much faster your pages become depends on your site.

= Is it safe? =

WordPress admin, AJAX, REST API and cron requests always load every plugin, and so does every page the plugin is unsure about. It cannot know everything a theme or plugin does in its own code, so check your important pages, checkout above all, after turning filtering on.

= How much memory does it use? =

The data read on every request is one option. In our benchmark with 500 indexed posts it takes about 25 KB.

= How fast is the filter? =

About 1.1 ms per request in the same benchmark without OPcache. The result depends on your server and the number of plugins.

= Can I customize which plugins are essential? =

Yes! Go to Settings > Samybaxy's Hyperdrive > Essential Plugins and tick "Never restrict".

= How do I debug if something breaks? =

1. Go to Settings > Samybaxy's Hyperdrive
2. Turn on "Runtime Logging" and browse the site; "Recent Log Entries" then shows which plugins were loaded
3. Enable "Debug Widget" to see the same for the page you are on (admin only)
4. Temporarily disable filtering to verify it's the cause

= Does it work with multisite? =

Filtering on networks is new and off by default: every plugin loads as usual. To try it, on a test network first, add this line to `wp-config.php`:

`define( 'SHYPDR_MULTISITE', true );`

Each site has its own settings, index and log. Both the plugins of the site and those activated for the whole network can be left out. After a plugin is activated or deactivated for the network, a site filters again as soon as it has been scanned. Only network administrators can install the MU-loader file.

= My page builder or tool needs all plugins while editing. What can I do? =

The editors of Elementor, Beaver Builder, Divi, Oxygen, Bricks, Breakdance, WPBakery, Thrive Architect, Brizy, Avada and SiteOrigin are recognised. For another one, name the parameter it adds to the address in `wp-config.php`. Requests with one of these parameters load every plugin:

`define( 'SHYPDR_BYPASS_QUERY_KEYS', 'my_editor,other_editor' );`

= Can a post be too large to be scanned? =

Yes, if it needs more memory than PHP is allowed to use. After two failed attempts the post is skipped, every plugin loads where it is shown, and the settings page lists it. It is scanned again after it is edited or after Clear Caches.

= When do I need "Never restrict"? =

Hyperdrive cannot find everything that a site shows. Set the plugin that is needed to "Never restrict" on the Essential Plugins page when:

* **Custom code changes what a JetEngine query lists.** The queries saved in the Query Builder are read, but not code that changes them. Set the plugin that the listed items belong to, for example WooCommerce for products.
* **Custom code in a theme, a plugin or a snippet shows something of another plugin.** Theme files are only searched for shortcodes, Elementor templates and WooCommerce carts.
* **Something is missing on a page.** Switch on the debug widget and open the page: "Left out" names the plugins that were not loaded there.

= How are JetEngine queries handled? =

A listing that uses a saved query loads the plugins of what the query lists: WooCommerce for products, LearnPress for courses. If it cannot be told what a query lists, as with relations, every plugin loads on the pages that use it. After you edit a query, it can take a few minutes until these pages load the right plugins. "Rebuild Now" on the settings page starts this right away.

= What should I check after turning filtering on, or after an update? =

Look at these pages in a private browser window: the home page, a post, a page with a form, your shop, cart, checkout and account pages, and every page with a product or course listing. Clear your page cache first. Place a test order if you have a shop.

== Screenshots ==

1. The main settings page with options to Manage Essential Plugins, Plugin Dependencies, and rebuild cache.
2. The settings subpage where you can manage your essential plugin list and see why each plugin can be left out.
3. The settings subpage where you can manage and map plugin dependencies.
4. The frontPage with Debug bar displaying plugin filteration data.
5. GTMetrix score for Dev environment without optimizations for over 124 plugins.
6. GTMetrix score for Dev environment running Optimization with NitroPack only on WPEngine Host.
7. GTMetrix score for Dev environment running Optimization with NitroPack and HyperDrive on WPEngine Host.

== Changelog ==

= 6.2.0 - December 31, 2026 =
This release changes which plugins load on some pages. After the update Hyperdrive scans the site again by itself. Check your most important pages, and set a plugin to "Never restrict" if a page misses it.

* ✨ **New: only real add-ons are left out together with a large plugin.** A plugin counts as an add-on when it says so or is known to be one. Similar names are no longer enough.
* ✨ **New: the Essential Plugins page works as a switch.** It lists the plugins that can be left out, says why, and has "Never restrict" for each. If you ticked plugins there before, confirm your choice once.
* ✨ **New: widgets, menus, block themes, reusable blocks and theme files are scanned.** What they use loads on every page that shows them, and the settings page says what needs each plugin.
* ✨ **New: queries saved in JetEngine's Query Builder are read**, so that a listing of products loads WooCommerce. If custom code changes what a query lists, set the plugin it needs to "Never restrict".
* ℹ️ **Reading JetEngine queries is new** and has not been tested with every JetEngine version. If a listing is empty, set the plugin it needs to "Never restrict".
* ✨ **New: menu links to products and courses** stay in the menu without loading the plugin they belong to.
* ✨ **New: multisite support, if you ask for it.** Add `define('SHYPDR_MULTISITE', true);` to `wp-config.php`. Without it, every plugin loads on every site of a network.
* 🐛 **Fixed: Elementor templates counted for pages that never show them**, which kept plugins loaded for no reason.
* 🐛 **Fixed: words in addresses are compared as a whole.** `/productivity/` is no longer taken for a product page, and your shop's own addresses are used, translated ones included.
* 🐛 **Fixed: "page not found" errors** that could follow when WordPress stored its address rules while plugins were left out.
* 🐛 **Fixed: restricted plugins could be deactivated for good.** If another plugin saved the active-plugins list on a page where Hyperdrive was hiding plugins, the shortened list was stored. Hidden plugins are now put back before saving.
* 🐛 **Fixed: links that work through a query string lost their plugin.** WooCommerce download, add-to-cart, order-again and pay-for-order links, AffiliateWP `?ref=` links and LearnPress `lp-ajax` requests now load the plugin they need on any page. So do visitors with items in their cart.
* 🐛 **Fixed: sitemaps, feeds, previews and page-builder editors** now always load every plugin.
* 🐛 **Fixed: pages whose requirements were known but not found.** The home page, pages with something after their slug (`/my-account/orders/`, `/page/2/`), non-Latin slugs, `.html` permalinks and plain permalinks are now recognised.
* 🐛 **Fixed: the per-page index went stale.** Block-editor, scheduled and WP-CLI saves are now recorded, a second save within 60 seconds is no longer skipped, and changing plugins no longer empties the index.
* 🐛 **Fixed: the MU-loader file now updates itself after a background auto-update**, without waiting for someone to open wp-admin.
* 🐛 **Fixed: a possible fatal error on the settings page** right after the MU-loader was installed.
* 🔒 **Security: the optional runtime log** no longer records query strings, uses a random file name, and turns itself off after 7 days. Old log files are deleted on update.
* 🔒 **Security: MU-loader installation errors** now show fixed messages only.
* ⚡ **Faster saves and deletes.** Deleting a post no longer looks up every indexed page.
* ➕ **Added: `define('SHYPDR_DISABLE', true);`** in `wp-config.php` turns filtering off. `SHYPDR_BYPASS_QUERY_KEYS` adds your own query keys that skip filtering.
* ⚡ **Large sites are scanned in steps** in the background. A page that is too large for PHP's memory no longer stops the scan.
* ⚡ **Less to load:** the data read on every request is smaller, and admin code loads in wp-admin only.
* 🧹 **Deleting the plugin** now removes everything it stored.

= 6.1.10 - December 31, 2026 =
* 🐛 **Fixed: WooCommerce payment callbacks could be filtered.** Payment gateways that confirm payments through WooCommerce's `wc-api` endpoint (`/?wc-api=...` or `/wc-api/.../`) could reach the site while WooCommerce was restricted on that URL, so the callback was never handled and no error was shown. Both forms now bypass filtering, the same way `wc-ajax` requests already do.

= 6.1.9 - May 28, 2026 =
🐛 **Bug fixes + cleanup pass: lookup table refills correctly after plugin changes, MU-loader no longer thrashes the object cache, dead code removed**

* 🐛 **Fixed: per-URL requirements lookup was never rebuilt by cron after plugin activation/deactivation.** `shypdr_run_deferred_rebuild()` (the cron event scheduled on every plugin activate/deactivate and after every Hyperdrive upgrade) rebuilt the dependency map, restrictable set, and sitewide-plugins set — but skipped `rebuild_lookup_table()`. Combined with `handle_plugin_change()` clearing `shypdr_url_requirements` synchronously, this meant the lookup stayed empty until the user manually clicked Rebuild or until `save_post` slowly refilled it one page at a time. Both deferred cron paths now delegate to the same unified `shypdr_run_full_rebuild()` used by the manual button.
* 🐛 **Fixed: MU-loader busted the alloptions object cache on every cache-miss frontend request.** A defensive `wp_cache_delete('alloptions', 'options')` call (added in 6.1.3) ran inside the per-request `option_active_plugins` filter, forcing the next `get_option()` on hosts with a persistent object cache (Redis on WP Engine, Memcached, etc.) to rehit the DB. The cache was never actually at risk of getting poisoned — WordPress caches the raw pre-filter option value, not the filtered result — so the delete was unnecessary work that defeated the very `get_option()` performance optimization the MU-loader relies on. Removed.
* 🧹 **Removed: dead `SHYPDR_Asset_Optimizer` class.** Leftover from the 6.1.5 / 6.1.6 removal of the Frontend Optimizations feature. Class autoloaded on demand so it never cost runtime, but it added 163 lines of confusing dead code to the SVN distribution. Page-cache plugins (NitroPack, WP Rocket, LiteSpeed) handle resource hints and emoji removal correctly with dependency-aware engines — Hyperdrive should not duplicate that work.
* 🧹 **Consolidated: "Rebuild Requirements Cache" and "Rebuild Now (All)" merged into a single "Rebuild Now" button.** The two-button design caused user confusion — neither button alone gave a complete rebuild (one analyzed pages, the other rebuilt the dependency graph). The new single button runs the full rebuild: dependency map → restrictable set → sitewide plugins → per-URL lookup → MU payload.
* ➕ **Added: "Clear Caches" button.** Wipes every Hyperdrive-built data source (lookup table, sitewide plugins, dependency map, restrictable set, restriction rules, MU payload, rebuild timestamp, detection/content-scan transients) to zero. Companion to Rebuild Now: without a baseline of zero, you cannot tell whether a rebuild actually changed the underlying data or simply re-stamped the timestamp. Workflow: Clear Caches → confirm counters read 0 → Rebuild Now → confirm counters read N. User settings (`shypdr_enabled`, debug, runtime_logging) are not touched.
* 🐛 **Fixed: legacy `rebuild_requirements_cache` action path now stamps `shypdr_last_rebuild_at`.** Triggering the rebuild via a stale bookmark or external POST used to leave the timestamp unchanged, causing the admin_init safety net to mistakenly classify the freshly-rebuilt payload as stale and run an extra inline rebuild on the next admin page load.
* 🧹 **MU-loader: tightened error handling.** The `option_active_plugins` filter's catch block now traps `\Throwable` instead of `\Exception`, so a type error inside dependency expansion falls back to "return unfiltered" instead of yielding a 500.
* 🧹 **MU-loader: deduplicated cache-warmer User-Agent list.** `lscache_runner` was listed twice.

= 6.1.8 - May 26, 2026 =
🛡️ **Reliability fix: no more silently missing data on hosts with broken WP-Cron**

The 6.1.7 sitewide-plugins fix relied on WP-Cron to actually run the rebuild. On WP Engine (and other traffic-dependent cron hosts) the scheduled event could sit in the queue indefinitely, leaving the menu cart and other header widgets empty until someone manually ran `wp eval` to trigger the rebuild. 6.1.8 closes those gaps:

* 🐛 **Fixed: synchronous safety net on admin_init.** A new `shypdr_admin_init_safety_net()` runs for plugin-editors. If the cached payload is stale (never rebuilt, > 24h old, or `shypdr_sitewide_plugins` missing entirely), it rebuilds the sitewide-plugins set + payload inline and shows a one-shot admin notice. Throttled to one attempt per 5 minutes.
* ➕ **Added: "Rebuild Now (All)" admin button.** New button on the Hyperdrive settings page that forces every data source to rebuild synchronously — dependency map, restrictable set, sitewide plugins, MU payload. Surfaces per-step results in a success notice. Use this whenever conditional loading isn't behaving as expected and you don't want to wait on cron.
* 🐛 **Fixed: activation handler now runs synchronously on small sites.** When a site has < 50 `elementor_library` templates AND < 100 active plugins, the activation handler runs all rebuilds inline instead of scheduling a deferred cron event. Eliminates the "I activated but nothing happened" UX on hosts where cron never fires. Larger sites stay on the deferred path so activation doesn't 502 PHP-FPM.
* ➕ **Added: `shypdr_last_rebuild_at` timestamp.** Every successful rebuild stamps this option so the safety net can detect cron drift. Also surfaced in the settings page ("Last full rebuild: 12 minutes ago").

= 6.1.7 - May 26, 2026 =
* 🐛 **Fixed: site-wide header/footer widgets render empty when their underlying plugin is filtered.** Hyperdrive previously decided whether to load a plugin (e.g. WooCommerce) by looking only at the current URL's content. That broke any widget placed in an Elementor Pro Theme Builder header/footer that depended on a restrictable plugin — most visibly the WooCommerce menu cart, which silently rendered empty on every non-WooCommerce page.
* ➕ **Added: site-wide plugins set.** A new `shypdr_sitewide_plugins` option lists plugins required by templates whose conditions include `include/general` (or whose template_type is header/footer/single/archive/search-results/error-404). The MU-loader merges this set into the "needed" plugins on every request, so anything in the header/footer always has its dependencies loaded.
* ➕ **Added: explicit Elementor Pro WooCommerce widget map.** `woocommerce-menu-cart`, `woocommerce-mini-cart`, and the full Single Product Builder widget set are now mapped directly instead of relying on prefix heuristics.
* ➕ **Added: `save_post_elementor_library` hook.** Editing a header/footer template now schedules a debounced rebuild of the sitewide set, so widget changes propagate to the MU-loader payload automatically.
* 🔧 **MU payload version bumped to v2** — existing installs get a fresh payload on next admin page view via the regular upgrade path.

= 6.1.6 - May 26, 2026 =
* 🗑️ **Removed: Frontend Optimizations setting.** The NitroPack-complementary tweaks checkbox (preconnect hints, heartbeat throttle, emoji removal) has been removed from the settings page. These concerns are handled by the page-cache plugin.

= 6.1.5 - May 26, 2026 =
🛑 **Critical fix: remove JS-defer feature + defer ALL synchronous heavy work to cron**

The blanket JS-defer feature shipped in 6.1.0 caused critical errors on Elementor + WooCommerce + FunnelKit sites no matter how careful the blocklist. It's removed entirely — page-cache plugins (NitroPack, WP Rocket, LiteSpeed) already handle JS deferral correctly with dependency-aware engines. Hyperdrive should not duplicate that work.

A line-by-line review of the plugin also turned up three more synchronous-heavy-work paths that could 502 PHP-FPM on large sites:

* 🛑 **JS-defer feature removed.** The `defer_non_critical_scripts()` method, its blocklist, and its `wp_enqueue_scripts:9999` hook are gone. The Frontend Optimizations toggle still controls preconnect hints, heartbeat throttle, and emoji removal — those are safe.
* 🐛 **Fixed: activating/deactivating any plugin no longer 502s.** `handle_plugin_activation()` and `handle_plugin_deactivation()` were rebuilding the dependency map + restrictable set synchronously inside the activation HTTP request — same 50-150 plugin-file reads that 6.1.2 deferred for our own activation. Now they only clear caches inline and schedule a debounced `shypdr_deferred_rebuild` cron event 15 s out, so bulk activations coalesce into one rebuild.
* 🐛 **Fixed: plugin upgrade no longer 502s the next admin page load.** `shypdr_check_version_upgrade()` ran the same heavy rebuild on `admin_init` after every version bump. Now it does only the MU-loader file refresh + version-bump synchronously and schedules the rebuild to the same `shypdr_deferred_rebuild` cron event.
* 🐛 **Fixed: Essential Plugins tab no longer 502s on fresh installs.** When `shypdr_plugin_analysis` wasn't in the DB yet, opening the tab triggered a synchronous `scan_active_plugins()` that read up to 500KB per plugin × N plugins. Now it shows a "Scan pending" notice and queues the same cron event.
* 🧹 **Cleanup: removed unused `SHYPDR_Main::get_essential_plugins()`** (dead code — no callers).
* 🛡️ **Deactivation now uses `wp_clear_scheduled_hook()`** to unschedule both deferred-scan and deferred-rebuild events robustly.

**Upgrade impact:** critical for any install that's been hitting 502s when activating plugins, upgrading Hyperdrive, or opening the Essential Plugins tab. JS-defer users will lose that specific feature — re-enable in their page-cache plugin instead.

= 6.1.4 - May 26, 2026 =
🛡️ **Fix: JS defer feature was too aggressive, causing critical errors on Elementor/WooCommerce/FunnelKit sites**

The NitroPack-complementary frontend optimizations toggle includes a JS defer feature that applied `defer` to all footer scripts not in a short blocklist. On sites using Elementor, WooCommerce checkout, or FunnelKit, this broke scripts that depend on synchronous execution order, resulting in a "There has been a critical error" page.

* 🐛 **Fixed: expanded blocklist** — Elementor frontend, WooCommerce cart/checkout scripts, FunnelKit checkout JS, AffiliateWP tracking, and NitroPack itself are now always excluded from deferral.
* 🐛 **Fixed: skip scripts loaded in `<head>`** — head scripts must always execute synchronously; deferring them causes ordering races with footer dependents.
* 🐛 **Fixed: skip scripts with `after` inline data** — previously only `before` inline data was checked. Scripts with `after` inline code also assume synchronous execution.
* 🐛 **Fixed: skip scripts whose direct deps include a head or blocklisted script** — prevents deferring a footer script that relies on a synchronous predecessor.

= 6.1.3 - May 26, 2026 =
🛡️ **Critical fix: prevent filtered plugin list from poisoning persistent object cache (Redis/Memcached)**

On sites using a persistent object cache (e.g., WP Engine Redis), the `option_active_plugins` filter value could be stored in the cache after a frontend request. Subsequent requests — including wp-admin — would then read the cached filtered list, causing WooCommerce, AffiliateWP, and other filtered plugins to appear fully deactivated site-wide, not just on the filtered page.

* 🐛 **Fixed: `wp_cache_delete('active_plugins', 'options')` and `wp_cache_delete('alloptions', 'options')` are now called immediately after filtering** so the filtered value is never persisted in Redis/Memcached. The next request re-reads from the database and gets the full unfiltered list.

**Upgrade impact:** critical for any site running a persistent object cache. Sites on default WordPress (no Redis/Memcached) were not affected but the fix is harmless for them.

= 6.1.2 - May 26, 2026 =
🛡️ **Hotfix: prevent 502 Bad Gateway on activation for large-install sites**

On sites with 100+ active plugins, the activation handler did synchronous file I/O (reading up to 50KB from every active plugin file for dependency detection) inside the activation HTTP request — and the post-activation admin page load did even heavier reads (up to 500KB per plugin) for the essential-plugin scanner. Both could exceed PHP-FPM timeout on managed hosts (WP Engine, Kinsta, etc.) and return 502 Bad Gateway.

* 🐛 **Fixed: activation handler is now near-instant.** Only sets defaults, copies the MU-loader, and writes an empty payload. The heavy dependency-map rebuild, restrictable-set scan, and lookup-table rebuild are deferred to a background `shypdr_deferred_initial_scan` WP-Cron event scheduled ~30 seconds after activation.
* 🐛 **Fixed: first-time-setup admin hook no longer runs the heavy scanner.** Previously called `scan_active_plugins()` (which reads every plugin file) on the first admin page load — also a 502 risk. Now just verifies the MU-loader is present and ensures the deferred cron is scheduled.
* 🛡️ **Safety: all rebuild calls wrapped in `try/Throwable`** so a buggy class can never break activation.
* 🛡️ **Safety: background task raises memory limit and `set_time_limit(300)`** so the deferred scan can complete even on very large sites without PHP-FPM constraints.
* 🔧 **Cleanup: deactivation now unschedules any pending deferred-scan cron event** so a deactivated plugin can't leave orphan cron entries.

**Upgrade impact:** existing installs see zero behaviour change after upgrade — the deferred scan only fires if `shypdr_needs_setup` is set, which is only true after a fresh activation. Sites already running 6.1.1 continue using the data their activation already populated.

= 6.1.1 - May 25, 2026 =
🚀 Consolidated patch release validated against a 154-plugin production WooCommerce / membership / LMS site (see PERFORMANCE-AUDIT-2026.md). Folds in every internal iteration since 6.1.0 into a single stable release.

**⚡ Phase 1 — MU-loader overhead removed**
* 🔧 Improved: 5 → 1 DB query in the MU-loader. The five separate per-request `$wpdb->get_var()` calls are collapsed into a single autoloaded `shypdr_mu_payload` option that piggybacks on the alloptions cache (≈ free read).
* 🔧 Improved: ~110 KB less PHP parsed per frontend request. Admin-only classes (Plugin Scanner, Dependency Detector, Content Analyzer) load lazily via PSR-style autoloader instead of unconditional require.
* 🔧 Improved: Frontend transient log writes removed from cache-miss hot path; runtime logging now writes to a rotated file when explicitly enabled.

**🎯 Phase 2 — Frontend optimizations that complement page-cache plugins**
* ✨ New: Plugin-aware preconnect hints — Hyperdrive only adds `js.stripe.com` on checkout, `player.vimeo.com` on Presto pages, etc. Selective rather than generic.
* ✨ New: Pre-cache hardening — Heartbeat slowed to 60 s on frontend, emoji detection removed so cache plugins snapshot lighter HTML once.
* ✨ New: Automatic page-cache purge on `shypdr_enabled` toggle / restrictable rebuild. Supports NitroPack, WP Rocket, LiteSpeed, WP Super Cache, W3 Total Cache, Cache Enabler, SiteGround Optimizer.
* 🛡️ Safety: All Phase 2 features behind a single **Frontend Optimizations** toggle (default OFF on upgrade).

**📊 Phase 3 — Performance Insights tab**
* ✨ New: Admin tab answering "is Hyperdrive actually helping?" using the rotated runtime log. Zero frontend cost.
* ✨ New: Per-URL-pattern breakdown (median reduction %, PHP wall time, loaded/total) so similar pages collapse together.
* ✨ New: "Filtering isn't helping" callout surfaces URL patterns where median reduction is 0% across 3+ samples.
* 🔧 Improved: `elapsed_ms` captured per log entry via REQUEST_TIME_FLOAT (no extra I/O).

**🛡️ Deactivation safety**
* 🐛 Fixed: MU-loader file is removed on deactivation so filtering stops on the next request (WordPress always loads MU-plugins regardless of activation state).
* 🐛 Fixed: `shypdr_mu_payload` is dropped on deactivation as a second safety net.
* 🛡️ Safety: MU-loader self-checks `active_plugins` / `active_sitewide_plugins` and bails if the main plugin is no longer active.
* 🔧 Improved: User preferences preserved across deactivation cycles — only removed on uninstall.

= 6.1.0 - March 7, 2026 =
🏗️ Architecture Overhaul: Whitelist to Blacklist Model
* 🔄 Breaking: MU-loader now uses blacklist architecture — loads everything by default, only restricts known-heavy plugins
* ✨ New: Automatic restrictable plugin detection based on ecosystem analysis
* ✨ New: DB-driven restriction rules — no more hardcoded keyword-to-plugin mappings
* ✨ New: Lightweight plugins (user-switching, analytics, utilities) always load automatically
* ✨ New: New plugins auto-load on frontend without code changes
* ✨ New: Ecosystem child detection via dependency map and slug prefix matching
* 🔧 Improved: Plugin scanner builds restrictable set on activation/deactivation
* 🔧 Improved: Admin override support for manual restrictable/unrestricted lists
* 🛡️ Safety: No restrictable set = no filtering (safe fallback)
* 🛡️ Safety: Search pages load all ecosystems to prevent missing results
* 🐛 Fixed: user-switching plugin no longer filtered out
* 🐛 Fixed: WooCommerce extensions (subscriptions, coupons) load on my-account page
* 🐛 Fixed: AffiliateWP addons load on affiliate/partner pages

= 6.0.2 - February 5, 2026 =
🔗 WordPress 6.5+ Plugin Dependencies Integration
* ✨ New: Full integration with WordPress 6.5+ WP_Plugin_Dependencies API
* ✨ New: Native support for Requires Plugins header parsing
* ✨ New: Circular dependency detection using DFS with three-color marking
* ✨ New: Proper slug validation matching WordPress.org format
* ✨ New: Support for wp_plugin_dependencies_slug filter (premium/free plugin swapping)
* ✨ New: 5-layer dependency detection hierarchy
* 🔧 Improved: MU-loader now uses database-stored dependency map
* 🔧 Improved: Automatic dependency map rebuild on plugin changes
* 🔧 Improved: Version upgrade detection with automatic MU-loader updates
* 🛡️ Safety: Circular dependency protection prevents infinite loops
* 🛡️ Safety: Max iteration limit as additional protection

= 6.0.1 - February 1, 2026 =
🛒 Checkout & Payment Gateway Fixes
* 🐛 Fixed: Payment gateways (Stripe, PayPal, etc.) not loading on checkout pages
* ✨ New: Dynamic payment gateway detection for checkout/cart pages
* 🔧 Improved: Streamlined checkout plugin loading for better performance
* 🔧 Improved: Membership plugins now only load on checkout for logged-in users

= 6.0.0 - January 29, 2026 =
🚀 Official Rebrand & WordPress.org Submission
* ⚠️ Breaking: Complete plugin rename from "Turbo Charge" to "Samybaxy's Hyperdrive"
* ⚠️ Breaking: Slug changed from "turbo-charge" to "samybaxy-hyperdrive"
* ⚠️ Breaking: All prefixes changed from TC_/tc_ to SHYPDR_/shypdr_ (6-char distinctive prefix)
* ⚠️ Breaking: MU-loader renamed from tc-mu-loader.php to shypdr-mu-loader.php
* ✨ New: Extracted inline CSS to separate admin-styles.css file
* 🔧 Improved: WordPress.org plugin review compliance
* 🔧 Improved: All database options, transients, and post meta use new prefix
* 🔧 Improved: All CSS classes use new shypdr- prefix
* 📝 Note: Fresh installation required - settings from previous versions will not migrate

= 5.1.0 - December 14, 2025 =
🧠 Zero-Maintenance Dependency Detection
* ✨ New: Heuristic Dependency Detection System with 4 intelligent methods
* ✨ New: WordPress 6.5+ "Requires Plugins" header support
* ✨ New: Code analysis for class_exists(), defined(), and hook patterns
* ✨ New: Pattern matching for naming conventions (jet-*, woocommerce-*, elementor-*)
* ✨ New: Database storage with automatic rebuild on plugin changes
* 🔧 Improved: Dependencies admin page with visual statistics dashboard
* 🔧 Improved: Auto-rebuild triggers on plugin activation/deactivation
* 🔧 Improved: Debug widget now shows scrollable full plugin lists
* 🐛 Fixed: Membership plugins now load on shop page for logged-in users
* 🐛 Fixed: Numeric output escaping in printf() calls
* 🗑️ Removed: Hardcoded dependency map (replaced with heuristic detection)
* ✅ Compliance: Complete internationalization (i18n) for WordPress.org
* ✅ Compliance: WordPress Coding Standards and Plugin Check compatibility

= 5.0.0 - December 5, 2025 =
⚡ Intelligent Scanner & Multi-Layer Caching
* ✨ New: Intelligent Plugin Scanner with heuristic analysis (scores plugins 0-100)
* ✨ New: Dual-layer caching system (Requirements Cache + Detection Cache)
* ✨ New: Admin UI for managing essential plugins with visual cards
* ✨ New: Dynamic essential plugins (replaces static hardcoded whitelist)
* ✨ New: Requirements cache for O(1) hash lookups
* ✨ New: Content analyzer with intelligent shortcode/widget detection
* ✨ New: Filter hooks for developer extensibility (shypdr_essential_plugins, etc.)
* ✨ New: Automatic cache invalidation on content changes
* 🚀 Performance: 40-50% faster average filter time
* 🚀 Performance: 60-75% faster for cached requests (0.3-0.8ms vs 1.2-2.1ms)
* 🔧 Improved: More accurate essential plugin detection via heuristics
* 🔧 Improved: Better customization options through admin interface
* 🐛 Fixed: MU-loader cache early return bug
* 🐛 Fixed: Plugin scanner robustness with defensive checks

= 4.0.5 - August 2025 =
🏭 Production-Ready Stability Release
* 🐛 Fixed: Removed all error_log statements for production performance
* 🔧 Improved: Implemented recursion guard pattern for safe filtering
* 🔧 Improved: Cleaned up temporary debug files and documentation
* ✅ Stability: Production-ready implementation with comprehensive error handling

= 4.0.4 - August 2025 =
🛡️ Hook Filtering Stability
* ✨ New: Recursion guard mechanism to prevent infinite loops
* 🔧 Improved: Hook filtering reliability with dual protection
* 🔧 Improved: Enhanced type validation throughout codebase

= 4.0.3 - August 2025 =
🚨 Critical Bug Fix Release
* 🐛 Fixed: Critical 502 errors caused by infinite recursion in plugin filtering
* 🐛 Fixed: Array type checking to prevent type errors
* 🔧 Improved: Error handling with try-catch-finally blocks

= 4.0.2 - August 2025 =
🔍 Debug & Monitoring Improvements
* ✨ New: Elementor diagnostics for widget detection
* ✨ New: Debug widget for real-time performance monitoring on frontend
* 🔧 Improved: Admin settings page layout and usability
* 🔧 Improved: Enhanced performance logging with detailed statistics

= 4.0.1 - July 2025 =
🔌 Essential Plugins & Compatibility
* ✨ New: Critical whitelist for essential plugins (Elementor, JetEngine, etc.)
* 🐛 Fixed: Jet Menu rendering issues on frontend
* 🔧 Improved: Enhanced dependency detection for plugin ecosystems

= 4.0.0 - July 2025 =
🎉 Initial Public Release
* ✨ New: Core plugin filtering system with intelligent detection
* ✨ New: 50+ plugin dependency map covering major ecosystems
* ✨ New: URL-based detection for WooCommerce, LearnPress, membership pages
* ✨ New: Content analysis for shortcodes and page builder widgets
* ✨ New: User role detection for logged-in users and affiliates
* ✨ New: Recursive dependency resolver algorithm
* ✨ New: Safety fallbacks to prevent site breakage
* ✨ New: Admin settings page for configuration

== Upgrade Notice ==

= 6.2.0 =
Fixes many cases where a needed plugin was left out, protects the list of active plugins and secures the optional runtime log. Changes which plugins load on some pages: check your most important pages after updating.

= 6.1.10 =
Fixes WooCommerce payment gateway callbacks (wc-api) being missed on some sites. Recommended for all WooCommerce stores.

= 6.0.1 =
🛒 Fixes payment gateway loading on checkout pages. Recommended update for all WooCommerce users.

= 6.0.0 =
⚠️ BREAKING CHANGE: Complete plugin rename to "Samybaxy's Hyperdrive". Fresh installation required - settings from "Turbo Charge" will not migrate. Please reconfigure after upgrade.

= 5.1.0 =
🧠 Major update with automatic dependency detection! Zero manual maintenance required. Dependencies auto-detected via 4 intelligent methods.

= 5.0.0 =
⚡ Major architecture update with intelligent plugin scanner and dual-layer caching. Performance improvements of 40-75% on filtering operations.

= 4.0.5 =
🏭 Production-ready stability release. Recommended for all users on 4.x versions.

== Technical Details ==

= Performance =

* The MU-loader reads one autoloaded option. Finding a page in the index is one array lookup; the plugin list is gone through once.
* Pages are analysed when they are saved and in a daily rebuild, not when they are visited.

= Architecture =

* **MU-loader** - decides before WordPress loads plugins
* **Payload** - the one option the MU-loader works with
* **Index** - which plugins each page needs
* **Content analyzer** - content, templates, widgets, menus and theme files
* **Plugin scanner** - which plugins can be left out
* **Dependency detector** - which plugins load together

== Credits ==

Developed by samybaxy with a focus on performance, safety, and zero configuration.

Special thanks to the WordPress community for their feedback and testing.