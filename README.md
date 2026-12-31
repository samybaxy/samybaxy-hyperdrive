# Samybaxy's Hyperdrive

Leaves out large plugins such as WooCommerce or LearnPress on the pages that do not need them.

WordPress loads every active plugin on every page. A blog post loads the shop, the courses and the forms too, even if it shows none of them. Samybaxy's Hyperdrive works out which plugins a page needs and leaves out the large ones that it does not.

How much this saves depends on the site: on the number of large plugins, and on how many pages can do without them. The debug widget and the Performance Insights page show it for your own pages.

**Version:** see `Stable tag` in `readme.txt`
**Requirements:** WordPress 6.4+, PHP 8.2+
**License:** GPLv2 or later

---

## Quick Start

### Installation
1. Plugin is located at `/wp-content/plugins/samybaxy-hyperdrive/`
2. Go to WordPress Admin → Plugins
3. Find "Samybaxy's Hyperdrive" and click "Activate"
4. Go to Settings → Samybaxy's Hyperdrive to enable filtering

### Enabling Features
1. **Enable Plugin Filtering**: Leaves plugins out of pages that do not need them
2. **Enable Debug Widget**: Shows administrators which plugins were loaded and left out

## What's Implemented

### Core System
- **MU-loader** (`mu-loader/shypdr-mu-loader.php`): decides, before WordPress loads plugins, which ones a request does not need
- **Payload** (`includes/class-mu-payload.php`): the one autoloaded option the MU-loader works with
- **Index** (`includes/class-requirements-cache.php`): what each page needs, updated when a post is saved
- **Dependency detector**: what has to be loaded together

### Detection System
The plugin automatically detects which plugins are needed via:

1. **URL-based detection**: Recognizes the addresses of shop, course, membership, affiliate, forum, event and form pages
2. **Content analysis**: Scans post content for shortcodes, blocks and Elementor widgets
3. **Site-wide content**: Headers, footers, popups, widgets, menus and theme files that can appear on any page
4. **Request signals**: Add-to-cart, download and referral links, and visitors with items in their cart
5. **Smart defaults**: Only large, known plugins and their add-ons can be left out; everything else always loads

### Plugins That Can Be Left Out
- **WooCommerce** and the add-ons that need it
- **LearnPress** and its add-ons
- **Forms**: Fluent Forms, JetFormBuilder, Contact Form 7
- **Memberships**: Restrict Content Pro
- **Affiliates**: AffiliateWP
- **Forums and events**: bbPress, The Events Calendar

Page builders and all other plugins always load.

### Safety Features
- Never filters WordPress admin area
- Never filters AJAX requests
- Never filters REST API requests
- Never filters WP-CRON requests
- Never filters sitemaps, feeds, previews and page-builder editors
- Maintains WordPress native plugin load order
- Loads all plugins whenever the filter is unsure or fails
- **Security:** Debug widget only visible to admins
- **Security:** Plugin info hidden from frontend users and visitors
- **Clean:** Nothing is logged unless you turn on Runtime Logging

### Admin Interface
Settings page at **Settings → Samybaxy's Hyperdrive** with:
- Enable/disable plugin filtering checkbox
- Enable/disable debug widget checkbox
- Essential Plugins page: which plugins can be left out, why, and a "Never restrict" switch for each
- Dependency map
- Recent log entries and Performance Insights, with Runtime Logging on
- Buttons to rebuild or clear the stored data

### Debug Widget
Floating widget that appears on frontend when enabled:
- **Admin only** - Only visible to logged-in administrators
- Frontend users and incognito visitors cannot see it (security)
- Shows how many plugins are active, loaded and left out, and lists them

## What the Filter Itself Costs

`php tests/tools/payload-bench.php` builds an invented site of 500 posts and 60 plugins. On one development computer with PHP 8.2 and without OPcache it printed:

- 25 KB of autoloaded data, decoded in 0.05 ms
- 1.1 ms per request for the MU-loader

The numbers differ from server to server. They say nothing about how much a site gains from the plugins that are left out.

## Code Architecture

```
samybaxy-hyperdrive/
├── samybaxy-hyperdrive.php   Main plugin file (entry point)
├── uninstall.php             Removes all stored data
├── includes/
│   ├── class-runtime.php        Hooks needed on every request
│   ├── class-mu-payload.php     Data for the MU-loader
│   ├── class-requirements-cache.php Index of what each page needs
│   ├── class-content-analyzer.php Content, templates, widgets and menus
│   ├── class-theme-files.php    What the theme's PHP files print
│   ├── class-menu-links.php     Menu links to content of plugins that were left out
│   ├── class-scan-guard.php     Posts that are too large to scan
│   ├── class-plugin-scanner.php Which plugins can be left out, and address rules
│   ├── class-dependency-detector.php Which plugins load together
│   ├── class-active-plugins.php Active plugins and their slugs
│   ├── ecosystems.php           Everything known about plugins by name
│   ├── class-ecosystems.php     Access to that list
│   ├── class-runtime-log.php    Runtime log and its statistics
│   ├── class-main.php           Settings pages (wp-admin only)
│   ├── class-admin-actions.php  Buttons on the settings pages (wp-admin only)
│   └── views/                   HTML of the settings pages and the debug widget
├── mu-loader/
│   └── shypdr-mu-loader.php     MU-plugin for early filtering
├── assets/
│   ├── css/
│   │   ├── debug-widget.css     Debug widget styling
│   │   └── admin-styles.css     Admin page styling
│   └── js/
│       └── debug-widget.js      Debug widget interactivity
└── README.md                    This file
```

## How It Works

### 1. Request comes in
```
User visits: /shop/products/
```

### 2. Plugin detects what's needed
```
URL detection: /shop/ → needs WooCommerce
Content analysis: find [product] shortcode
Request signals: items in the cart, a referral link?
Result: ['woocommerce']
```

### 3. Recursive dependency resolution
```
Load woocommerce
  → depends on nothing (core)
  → other plugins depend on woocommerce:
    - woocommerce-memberships ✓
    - woocommerce-subscriptions ✓
    - jet-woo-builder ✓

JetEngine, Elementor and everything else that is not a
restrictable plugin load on every page anyway.
```

### 4. WordPress loads the filtered plugin list
```
Instead of: 120 plugins
We load: the 120 without the large ones this page does not need
```

## Testing the Plugin

### Manual Testing
1. Go to Settings → Samybaxy's Hyperdrive
2. Check "Enable Plugin Filtering"
3. Check "Enable Debug Widget"
4. Save changes
5. Visit frontend pages with different content
6. Look for floating widget in bottom-right corner
7. With Runtime Logging on, check "Recent Log Entries" on the settings page

### Troubleshooting

**Widget not appearing?**
- Make sure "Enable Debug Widget" is checked in settings
- Clear browser cache
- Check if cookies/tracking are blocked

**Too few plugins loading?**
- Set the missing plugin to "Never restrict" on the Essential Plugins page
- With Runtime Logging on, "Recent Log Entries" shows what was left out
- All plugins load if fewer than 3 would remain

**Menu broken?**
- Go to Settings → Samybaxy's Hyperdrive
- Uncheck "Enable Plugin Filtering"
- Save
- This disables filtering while you investigate
- Without access to wp-admin: `define( 'SHYPDR_DISABLE', true );` in `wp-config.php`

**Form not submitting?**
- Set the form plugin to "Never restrict" on the Essential Plugins page

### When you need "Never restrict"

Hyperdrive cannot find everything that a site shows. Set the plugin that is needed to "Never restrict" when:

- custom code changes what a JetEngine query lists. Queries saved in the Query Builder are read, code that changes them is not
- custom code in a theme, a plugin or a snippet shows something of another plugin. Theme files are only searched for shortcodes, Elementor templates and WooCommerce carts
- something is missing on a page. The debug widget's "Left out" list names the plugins that were not loaded there

After you edit a JetEngine query, it can take a few minutes until the pages that use it load the right plugins. "Rebuild Now" starts this right away.

## Settings and Options

Stored in WordPress options:
- `shypdr_enabled` (bool): Enable/disable plugin filtering
- `shypdr_debug_enabled` (bool): Enable/disable debug widget
- `shypdr_essential_plugins` (array): User-customized essential plugins
- `shypdr_dependency_map` (array): Auto-detected plugin dependencies
- `shypdr_runtime_logging` (bool): Log a sample of requests to a file in the uploads folder
- `shypdr_mu_payload` (array): Data for the MU-loader, the only large option that is autoloaded

Constants for `wp-config.php`:
- `SHYPDR_DISABLE` (bool): Load every plugin on every page
- `SHYPDR_BYPASS_QUERY_KEYS` (comma-separated string or array): Query parameters that load every plugin
- `SHYPDR_MULTISITE` (bool): Filter on a multisite network

## Plugin Dependencies and Hooks

### WordPress Hooks Used
- `plugins_loaded`: Initialize core components
- `admin_menu`: Register settings page
- `admin_init`: Register settings fields
- `option_active_plugins` and `site_option_active_sitewide_plugins` (MU-loader): Filter the plugin lists before WordPress loads them
- `wp_enqueue_scripts`: Load debug widget CSS/JS
- `wp_footer`: Render debug widget HTML

### Plugin Conflicts
This plugin filters the `active_plugins` option when it is read, which could conflict with:
- Other plugin filters that modify plugin lists
- Must-use plugins that expect all plugins to load
- Custom plugin management systems

Generally safe because:
- Only filters frontend requests
- Admin always gets all plugins
- AJAX/REST API always get all plugins

## Extending the Plugin

### Adding a dependency

```php
add_filter( 'shypdr_dependency_map', function ( $map ) {
    $map['your-plugin-slug'] = [
        'depends_on'        => [ 'parent-plugin' ],
        'plugins_depending' => [],
    ];
    return $map;
} );
```

### Adding addresses that need a plugin

A keyword is a whole part of the address: `academy` finds `/academy/x/` and not `/academy-news/`.

```php
add_filter( 'shypdr_restriction_rules', function ( $rules ) {
    if ( isset( $rules['learnpress'] ) ) {
        $rules['learnpress']['keywords'][] = 'academy';
    }
    return $rules;
} );
```

### Loading a plugin on every page

```php
add_filter( 'shypdr_sitewide_plugins', function ( $slugs ) {
    $slugs[] = 'your-plugin-slug';
    return $slugs;
} );
```

Rebuild the data on the settings page after adding a filter.

### Teaching it another plugin

Add an entry to `includes/ecosystems.php`. The comment at its top explains the members. A plugin with `query_keys`, `cookies` or
`alias` also needs them in `mu-loader/shypdr-mu-loader.php`, which cannot load other files; a test compares the two.

## Changelog

### v6.0.2 (February 5, 2026)
🔗 **WordPress 6.5+ Plugin Dependencies Integration**
- ✨ **New:** Full integration with WordPress 6.5+ `WP_Plugin_Dependencies` API
- ✨ **New:** Native support for `Requires Plugins` header parsing
- ✨ **New:** Circular dependency detection using DFS with three-color marking (O(V+E) time complexity)
- ✨ **New:** Proper slug validation matching WordPress.org format (`/^[a-z0-9]+(-[a-z0-9]+)*$/`)
- ✨ **New:** Support for `wp_plugin_dependencies_slug` filter (premium/free plugin swapping)
- ✨ **New:** 5-layer dependency detection: WP Core → Header → Code Analysis → Pattern Matching → Known Ecosystems
- 🔧 **Improved:** MU-loader now uses database-stored dependency map when available
- 🔧 **Improved:** Automatic dependency map rebuild on plugin activation/deactivation
- 🔧 **Improved:** Version upgrade detection with automatic MU-loader updates
- 🔧 **Improved:** Extended class/constant/hook pattern detection for more plugins
- 🛡️ **Safety:** Circular dependency protection prevents infinite loops during resolution
- 🛡️ **Safety:** Max iteration limit (1000) as additional infinite loop protection
- 📊 **Stats:** New detection source tracking (wp_core, header, code, pattern, ecosystem)

### v6.0.1 (February 1, 2026)
🛒 **Checkout & Payment Gateway Fixes**
- 🐛 **Fixed:** Payment gateways (Stripe, PayPal, etc.) not loading on checkout pages
- ✨ **New:** Dynamic payment gateway detection for checkout/cart pages
- 🔧 **Improved:** Streamlined checkout plugin loading for better performance
- 🔧 **Improved:** Membership plugins now only load on checkout for logged-in users

### v6.0.0 (January 29, 2026)
🚀 **Official Rebrand & WordPress.org Submission**
- ⚠️ **Breaking:** Plugin renamed from "Turbo Charge" to "Samybaxy's Hyperdrive"
- ⚠️ **Breaking:** Slug changed from "turbo-charge" to "samybaxy-hyperdrive"
- ⚠️ **Breaking:** All prefixes changed from TC_/tc_ to SHYPDR_/shypdr_ (6-char distinctive prefix)
- ⚠️ **Breaking:** MU-loader renamed from tc-mu-loader.php to shypdr-mu-loader.php
- ✨ **New:** Extracted inline CSS to separate admin-styles.css file
- 🔧 **Improved:** WordPress.org plugin review compliance
- 🔧 **Improved:** All database options, transients, and post meta use new prefix
- 🔧 **Improved:** All CSS classes use new shypdr- prefix
- 📝 **Note:** Fresh installation required - settings from previous versions will not migrate

### v5.1.0 (December 14, 2025)
🧠 **Zero-Maintenance Dependency Detection**
- ✨ **New:** Heuristic Dependency Detection System with 4 intelligent methods
- ✨ **New:** WordPress 6.5+ "Requires Plugins" header support
- ✨ **New:** Code analysis for class_exists(), defined(), and hook patterns
- ✨ **New:** Pattern matching for naming conventions (jet-*, woocommerce-*, elementor-*)
- ✨ **New:** Database storage with automatic rebuild on plugin changes
- 🔧 **Improved:** Dependencies admin page with visual statistics dashboard
- 🔧 **Improved:** Auto-rebuild triggers on plugin activation/deactivation
- 🔧 **Improved:** Debug widget now shows scrollable full plugin lists
- 🐛 **Fixed:** Membership plugins now load on shop page for logged-in users
- 🐛 **Fixed:** Numeric output escaping in printf() calls
- 🗑️ **Removed:** Hardcoded dependency map (replaced with heuristic detection)
- ✅ **Compliance:** Complete internationalization (i18n) for WordPress.org
- ✅ **Compliance:** WordPress Coding Standards and Plugin Check compatibility

### v5.0.0 (December 5, 2025)
⚡ **Intelligent Scanner & Multi-Layer Caching**
- ✨ **New:** Intelligent Plugin Scanner with heuristic analysis (scores plugins 0-100)
- ✨ **New:** Dual-layer caching system (Requirements Cache + Detection Cache)
- ✨ **New:** Admin UI for managing essential plugins with visual cards
- ✨ **New:** Dynamic essential plugins (replaces static hardcoded whitelist)
- ✨ **New:** Requirements cache for O(1) hash lookups
- ✨ **New:** Content analyzer with intelligent shortcode/widget detection
- ✨ **New:** Filter hooks for developer extensibility (shypdr_essential_plugins, etc.)
- ✨ **New:** Automatic cache invalidation on content changes
- 🚀 **Performance:** 40-50% faster average filter time
- 🚀 **Performance:** 60-75% faster for cached requests (0.3-0.8ms vs 1.2-2.1ms)
- 🔧 **Improved:** More accurate essential plugin detection via heuristics
- 🔧 **Improved:** Better customization options through admin interface
- 🐛 **Fixed:** MU-loader cache early return bug
- 🐛 **Fixed:** Plugin scanner robustness with defensive checks

### v4.0.5 (August 2025)
🏭 **Production-Ready Stability Release**
- 🐛 **Fixed:** Removed all error_log statements for production performance
- 🔧 **Improved:** Implemented recursion guard pattern for safe filtering
- 🔧 **Improved:** Cleaned up temporary debug files and documentation
- ✅ **Stability:** Production-ready implementation with comprehensive error handling

### v4.0.4 (August 2025)
🛡️ **Hook Filtering Stability**
- ✨ **New:** Recursion guard mechanism to prevent infinite loops
- 🔧 **Improved:** Hook filtering reliability with dual protection
- 🔧 **Improved:** Enhanced type validation throughout codebase

### v4.0.3 (August 2025)
🚨 **Critical Bug Fix Release**
- 🐛 **Fixed:** Critical 502 errors caused by infinite recursion in plugin filtering
- 🐛 **Fixed:** Array type checking to prevent type errors
- 🔧 **Improved:** Error handling with try-catch-finally blocks

### v4.0.2 (August 2025)
🔍 **Debug & Monitoring Improvements**
- ✨ **New:** Elementor diagnostics for widget detection
- ✨ **New:** Debug widget for real-time performance monitoring on frontend
- 🔧 **Improved:** Admin settings page layout and usability
- 🔧 **Improved:** Enhanced performance logging with detailed statistics

### v4.0.1 (July 2025)
🔌 **Essential Plugins & Compatibility**
- ✨ **New:** Critical whitelist for essential plugins (Elementor, JetEngine, etc.)
- 🐛 **Fixed:** Jet Menu rendering issues on frontend
- 🔧 **Improved:** Enhanced dependency detection for plugin ecosystems

### v4.0.0 (July 2025)
🎉 **Initial Public Release**
- ✨ **New:** Core plugin filtering system with intelligent detection
- ✨ **New:** 50+ plugin dependency map covering major ecosystems
- ✨ **New:** URL-based detection for WooCommerce, LearnPress, membership pages
- ✨ **New:** Content analysis for shortcodes and page builder widgets
- ✨ **New:** User role detection for logged-in users and affiliates
- ✨ **New:** Recursive dependency resolver algorithm
- ✨ **New:** Safety fallbacks to prevent site breakage
- ✨ **New:** Admin settings page for configuration

## License

GPL v2 or later - Same as WordPress

## Debugging and Troubleshooting

### Logging
Nothing is logged by default. "Runtime Logging" on the settings page samples 10% of the filtered requests to a file in
the uploads folder for up to 7 days: the path of the address without its query string, and the plugins loaded and left out.

### Performance Data
With Runtime Logging on, the entries are shown in:
- **Settings → Samybaxy's Hyperdrive** → "Recent Log Entries" table
- Shows: time, URL, plugins loaded, plugins left out, reduction
- Expandable details for each request
- Clear button to reset logs

### Debugging Checklist

**If pages are slow:**
1. Go to Settings → Samybaxy's Hyperdrive
2. Check "Recent Log Entries" section
3. See how many plugins were left out
4. The Performance Insights page lists addresses where nothing is left out
5. If filtering is off, enable it

**If widget doesn't show:**
1. Enable "Enable Debug Widget" in settings
2. Log in as an administrator
3. Clear browser cache
4. Reload page

**If something breaks:**
1. Uncheck "Enable Plugin Filtering" in settings
2. Save and test
3. If that helps, turn filtering on again and set the plugin that is missing to "Never restrict"

**If reduction % is low:**
1. Check "Recent Log Entries"
2. See "Loaded on every page" on the settings page: it names what uses each plugin
3. See the Essential Plugins page for the plugins that can be left out at all

## Support

For issues or questions:
- **GitHub:** https://github.com/samybaxy/samybaxy-hyperdrive
- **Settings → Samybaxy's Hyperdrive** - See which plugins load where, and why
- **Debug widget** - Shows the plugins loaded and left out on the current page
- Disable filtering and test to isolate issues
