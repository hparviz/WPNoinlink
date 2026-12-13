=== WPNoinlink ===
Contributors: Hamid Parviz
Donate link: https://hparviz.ir
Tags: seo, crawl, noindex, woocommerce, links
Requires at least: 5.7
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Stops Google from *discovering* functional URLs (filters, sorting, add-to-cart, login, replytocom ...)
by turning matching <a href> links into href-less elements that navigate via JavaScript.

Author: Hamid Parviz — https://hparviz.ir — Telegram: https://t.me/hparvizir
Source and releases: https://github.com/hparviz/WPNoinlink

== How it works ==
<a href="/shop/?orderby=price" class="x">Price</a>
becomes
<a data-wpnl="L3Nob3AvP29yZGVyYnk9cHJpY2U=" role="link" tabindex="0" class="x">Price</a>

== Features ==
* Whole-page output buffer (any theme / page builder) + front-end AJAX responses (HTML and JSON).
* WooCommerce-ready defaults, Yoast SEO / Rank Math noindex sync, custom/exclude/class rules.
* Rule syntax: ?param  ?param=value  ?filter_*  /path/*  */feed/  regex:...
* noindex (meta robots + X-Robots-Tag) on matching URLs requested directly.
* Matching URLs removed from WordPress, Yoast and Rank Math sitemaps.
* Verified-Googlebot crawl report (reverse + forward DNS).
* Search Console CSV analyzer and site scanner that suggest rules.
* Admin-bar counter, block-editor "Hide from crawlers" format, Elementor attribute data-wpnl-hide|1.
* WPML / Polylang language prefixes, multisite, JSON import/export, GitHub release updates, .pot file.
* Dry run: count what would be hidden without changing anything.
* Live preview of rule changes on a real page before saving.
* Detects the theme and filter / wishlist / compare / cache plugins and suggests rules and tips.
* Before / after Googlebot dashboard (first week vs latest week, 90-day chart with settings changes).
* English and Persian interface (follows the WordPress language, or choose it in the settings).
* WP-CLI: wp wpnl status | test | enable | disable | dry-run | export | import | reset | analyze | log
* Same output for users and bots (no cloaking).

== Developer hooks ==
wpnl_rules, wpnl_exclude_rules, wpnl_presets, wpnl_seo_rules, wpnl_language_prefixes,
wpnl_should_convert ($bool, $url, $attrs), wpnl_should_process, wpnl_convert_ajax ($bool, $action),
wpnl_scan_targets, wpnl_client_ip, wpnl_convert_html( $html ) helper.

== Changelog ==
= 1.3.0 =
* Dry-run mode with statistics, and an orange outline for would-be-hidden links in debug mode.
* Live preview: see how many links of a real page your unsaved rules hide, and which ones change.
* Theme / plugin detection (Woodmart, Flatsome, WOOF, YITH, JetSmartFilters, Elementor, LiteSpeed, WPML …) with one-click suggested rules and a welcome notice after activation.
* Googlebot report: before / after comparison and a chart of up to 90 days that marks settings changes.
* English base language with a full Persian translation; plugin language setting (same as WordPress, Persian or English).
* WP-CLI commands (wp wpnl …).
* Automated tests and GitHub Actions for tests and releases.
= 1.2.0 =
* Automatic updates from the official repository github.com/hparviz/WPNoinlink (no setting needed).
* Redesigned settings page: header, cards, toggle switches, author sidebar (site, Telegram, LinkedIn, GitHub) and update status.
= 1.1.1 =
* Click script printed inline and excluded from LiteSpeed/WP Rocket delay; admin-bar counter filled in the browser (works with ESI); scanner reads pages in the browser with timeouts; CSV analyzer handles URLs containing commas; new rules ?layout, ?shop_layout, ?login, lost-password/register links.
= 1.1.0 =
* Search Console analyzer, site scanner, Googlebot report, SEO-plugin sync, noindex for matching URLs,
  sitemap filtering, AJAX conversion, admin-bar counter, editor integration, WPML/Polylang,
  multisite, import/export, GitHub updates, translations.
= 1.0.0 =
* First release.
