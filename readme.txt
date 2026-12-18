=== WPNoinlink ===
Contributors: hparviz
Donate link: https://hparviz.ir
Tags: seo, crawl, noindex, woocommerce, links
Requires at least: 5.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops Google from discovering filter, sort, cart and login URLs by turning those links into href-less elements that still work.

== Description ==

WPNoinlink keeps search engines from finding low-value URLs such as faceted filters, sorting, add-to-cart, login and replytocom links, which otherwise fill Google Search Console with "Discovered - currently not indexed" pages. Matching links are rendered without an href and keep working for visitors through JavaScript.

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
* Background scan finds hidden addresses that still appear outside links (attributes, <link rel>, JSON-LD).
* Settings history of the last 10 changes, with one-click restore.
* Admin-bar counter, block-editor "Hide from crawlers" format, Elementor attribute data-wpnl-hide|1.
* WPML / Polylang language prefixes, multisite, JSON import/export, GitHub release updates, .pot file.
* Dry run: count what would be hidden without changing anything.
* Live preview of rule changes on a real page before saving.
* Detects the theme and filter / wishlist / compare / cache plugins and suggests rules and tips.
* Before / after Googlebot dashboard (first week vs latest week, 90-day chart with settings changes).
* English and Persian interface (follows the WordPress language, or choose it in the settings).
* Automation, each with its own on/off switch: cache purge after saving rules, warning when rules hide important pages, robots.txt conflict check, weekly e-mail report, background sitemap scan (a few pages per hour).
* Tools → Site Health checks: link conversion off, a forgotten dry run, suggested rules not active, robots.txt conflicts and a missing XML sitemap.
* Dashboard widget with the hidden links of the home page and the Googlebot numbers of the last 7 days.
* WP-CLI: wp wpnl status | test | enable | disable | dry-run | export | import | reset | analyze | bgscan | log | purge | robots | risky | report
* Same output for users and bots (no cloaking).

== Developer hooks ==
wpnl_rules, wpnl_exclude_rules, wpnl_presets, wpnl_seo_rules, wpnl_language_prefixes,
wpnl_should_convert ($bool, $url, $attrs), wpnl_should_process, wpnl_convert_ajax ($bool, $action),
wpnl_scan_targets, wpnl_client_ip, wpnl_convert_html( $html ) helper.

== Changelog ==
= 1.8.0 =
* Settings history in the Tools tab: the last 10 changes of the settings (saved, imported, suggested rules added, recommended settings restored, WP-CLI), each with the rules and ready-made groups it added or removed and who made it. One click puts back the version before a change; the restore can be undone too.
* The background scan also finds addresses that your rules hide but that still appear outside links: in a sorting drop-down (option value), data-* attributes of a filter widget, <link rel> tags in the head, iframes or structured data (JSON-LD). WPNoinlink only changes links, and Google can pick up addresses from these places too. They are listed with the page they were found on, and counted in the scan card, the scan notice and wp wpnl bgscan.

= 1.7.0 =
* Yoast SEO and Rank Math: the "Detected on your site" card shows which noindex sections (tags, author archives, …) the "SEO plugin noindex" preset follows, or that none is set yet, with a link to the plugin's noindex settings.
* Detected plugins that only need advice (Elementor, cache plugins) are marked "no rules needed", so nothing seems left to switch on.
* Background scan: new option "Repeat every 30 days". The scan runs again a month after the last one and e-mails the links that are new and still visible to Google. Nothing new, no e-mail.
* Links that are new since the previous scan are marked, counted in the scan card and the notice, and flagged in a new column of the CSV.

= 1.6.0 =
* Site Health: when rules suggested for your theme or plugins are not active, add them with one click right there.
* Download the links found by the background scan as CSV: each link, the page it was found on and the rule that hides it (if any). Opens in Excel and Google Sheets, Persian addresses included.
* Notice on the other admin screens when the background scan has finished, with the number of suggestions and a link to them.
* Integration tests on real WordPress + WooCommerce run on every change.

= 1.5.0 =
* The background scan shows the page each link was found on, so you can see where it comes from (a filter widget, a menu, a page).
* New checks in Tools → Site Health: link conversion off, a dry run left on for 14 days, suggested rules for your theme or plugins not active, robots.txt blocking hidden pages, and no XML sitemap for the background scan.
* New dashboard widget: status, hidden links of the home page and Googlebot hits of the last 7 days.
* New WP-CLI command wp wpnl bgscan: scans every page of the sitemap at once, without the time limits of the browser, and prints the suggestions (also as CSV or JSON).

= 1.4.6 =
* "Scan again" button once the background scan has finished, and a started or restarted scan now runs right away while the Tools tab is open.
* Clearer background scan text in the Automation card, with a link to the scan.
* Automated tests for the plugin language and the background scan, so the fixes of 1.4.4 and 1.4.5 stay fixed.

= 1.4.5 =
* Fix: choosing Persian as the plugin language on a site in another language now translates the plugin screens too (before, only the text direction changed).

= 1.4.4 =
* Background scan always reaches the end: it saves after every page and each step has a time limit, so a slow or failing page no longer stops it.
* New "Scan now" button finishes the background scan in a few minutes while the Tools tab is open; the hourly scan still carries on when the page is closed.
* "Show rule suggestions" now jumps to the result and says plainly when no new rule is needed, with the list of links that were found.
* Hidden-link counter of the home page in the admin bar on admin screens and at the top of the settings page.

= 1.4.3 =
* Release zips now come with signed SLSA build provenance (.intoto.jsonl), so anyone can verify they were built on GitHub from this repository.
* The GPL license text (LICENSE) is included in the plugin.

= 1.4.2 =
* Plugin header and translation call cleaned up for the WordPress.org Plugin Check.

= 1.4.1 =
* "Check now" button and last-check time in the Automatic updates card.
* "Check again" on Dashboard > Updates now asks GitHub right away instead of using the 6-hour cache.

= 1.4.0 =
* Automatic page-cache purge after the rules change (LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround, Breeze, Nginx Helper, Autoptimize).
* Warning, on save and in the live preview, when rules would hide the home page, shop, categories, products, posts or pages.
* robots.txt check: lists rules whose URLs robots.txt blocks, so Google cannot see their noindex.
* Weekly e-mail report (off by default) with a "send test report" button.
* Background scan of the whole site from the XML sitemap, 5 pages per hour (off by default), with rule suggestions.
* Admin-bar counter now also shows on narrow screens (WordPress hides plugin toolbar items below 783 px).
* Two editions: GitHub (updates from GitHub releases) and WordPress.org (no self-updater).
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
