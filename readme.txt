=== WPNoinlink ===
Contributors: hparviz
Donate link: https://hparviz.ir
Tags: seo, crawl, noindex, woocommerce, links
Requires at least: 5.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.22.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops Google from discovering filter, sort, cart and login URLs by turning those links into href-less elements that still work.

== Description ==

On shops and blogs, Google finds thousands of low-value addresses through ordinary links: product filters, sorting, add-to-cart, login, `replytocom` and similar. Search Console then fills up with "Discovered - currently not indexed" pages and crawl budget is wasted on them.

WPNoinlink stops the problem where it starts. Links that match your rules are printed without an `href`, so search engines have nothing to discover. For visitors nothing changes: a small script keeps every converted link working on click, with the keyboard and with a middle click. Visitors and search engines get the same HTML (no cloaking).

Author: Hamid Parviz - [hparviz.ir](https://hparviz.ir) - [Telegram](https://t.me/hparvizir) - [Instagram](https://www.instagram.com/hparvizir/)
Source code: [github.com/hparviz/WPNoinlink](https://github.com/hparviz/WPNoinlink)

= How it works =

A link that matches a rule, for example:

`<a href="/shop/?orderby=price" class="x">Price</a>`

is printed as:

`<a data-wpnl="L3Nob3AvP29yZGVyYnk9cHJpY2U=" role="link" tabindex="0" class="x">Price</a>`

The address is kept in the `data-wpnl` attribute and opened by the script when the link is used.

= Features =

* Converts links in the whole page (any theme or page builder) and in front-end AJAX responses (HTML and JSON).
* Ready-made rule groups for WooCommerce, comments, login and feeds, plus your own rules, exceptions and CSS classes.
* Optional: hide every URL parameter except a list of allowed ones (language, page numbers).
* Rule syntax: `?param`, `?param=value`, `?filter_*`, `/path/*`, `*/feed/` and `regex:...`
* noindex (meta robots and `X-Robots-Tag`) for matching URLs that are opened directly, and removal of matching URLs from the WordPress, Yoast SEO and Rank Math sitemaps.
* Follows the noindex settings of Yoast SEO and Rank Math.
* Three-step setup for new sites: rules for your theme and plugins, a look at a real page, then switch on or start with a dry run.
* Site check: one button opens the main pages like a visitor and says whether the links are hidden, a cache shows an old copy, the right pages have noindex and the server is quick enough.
* Dry run: counts what would be hidden without changing anything.
* Live preview of unsaved rule changes on a real page.
* Detects your theme and filter, wishlist, compare and cache plugins and suggests rules.
* Search Console analyzer (Excel, CSV or zip export) and site scanner that suggest rules, and rule suggestions from what verified Googlebot actually crawls.
* Clean-up of old URLs: a temporary sitemap of the hidden addresses Google already knows, so that it sees their noindex sooner, with a progress count from verified Googlebot visits.
* Optional: analyze a server access log to see Googlebot visits that a page cache answered.
* Background scan of the whole site from the XML sitemap. It also lists hidden addresses that still appear outside links (data attributes, `<link rel>` tags, JSON-LD).
* Removes next / previous page links (`<link rel="next">`, `<link rel="prev">`) to hidden URLs from the head.
* Verified-Googlebot crawl report (reverse and forward DNS) with a before / after comparison and a 90-day chart.
* Hidden pages with clicks: compares the Performance export of Search Console with your rules, so that no page that brings visitors is hidden by mistake.
* Optional weekly check that hidden URLs still answer with noindex.
* Settings history of the last 10 changes, with one-click restore.
* Automation, each with its own switch: page-cache purge after saving rules, warning when rules would hide important pages, robots.txt conflict check, weekly e-mail report.
* Site Health checks, dashboard widget and admin-bar counter of hidden links.
* Block-editor format "Hide from crawlers" and the Elementor attribute `data-wpnl-hide|1`.
* Information for support: versions and settings as text to copy, without site address, e-mail or IP addresses.
* WPML and Polylang language prefixes, multisite, JSON import / export.
* English and Persian interface.
* WP-CLI: `wp wpnl status | test | enable | disable | dry-run | export | import | reset | analyze | cleanup | exports | clicks | access-log | bgscan | noindex-check | log | purge | robots | risky | report`

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the plugin folder to `/wp-content/plugins/`.
2. Activate it on the Plugins screen.
3. Open Settings > WPNoinlink. The recommended WooCommerce rules are on by default. On a new site a setup in three short steps opens: it suggests rules for your theme and plugins and shows what is hidden on a real page. You can skip it.
4. In the last step choose "Switch on" or "Dry run first". In a dry run the plugin only counts the links it would hide, so you can check the numbers before going live.
5. Press "Check now" in the card "Check the site" of the Tools tab: it says whether everything works, and what to do if not. You can also check the counter in the admin bar, or use "URL tester" and the live preview in the settings.
6. Clear your page cache once after changing the rules (the plugin does this for the common cache plugins).

== Frequently Asked Questions ==

= Do converted links still work for visitors? =

Yes. They open on click, Enter and middle click, exactly like before. Only the `href` attribute is missing from the HTML.

= Is this cloaking? =

No. Every visitor, search engine or not, receives the same HTML.

= Does it replace noindex or robots.txt? =

No, it works before them: Google cannot crawl or report an address it never discovers. Matching URLs that are opened directly still get noindex, and the plugin warns when robots.txt blocks them, because a blocked page cannot show its noindex to Google.

= Which links should I hide? =

Addresses that only change the view of a page you already have indexed: filters, sorting, pagination parameters of filters, add-to-cart, wishlist, compare, login and `replytocom`. Never hide your products, categories, posts or pages; the plugin warns you if a rule would.

= I use the GitHub edition of this plugin. Can I switch? =

Yes. Update both editions to 1.17.4 or newer, deactivate the old one, activate the new one, then delete the old one. Both editions use the same settings, so nothing is lost. Only one of them can be active.

= How do I see the result? =

Tools > Background scan and the Googlebot report show the effect on your site. In Search Console the number of "Discovered - currently not indexed" pages usually goes down over a few weeks.

== Screenshots ==

1. Settings: rule groups, URL tester and the counter of hidden links.
2. Ready-made rule groups for WooCommerce, comments, login, search and feeds.
3. Live preview of unsaved rules, with a warning when an important page would be hidden.
4. Comparison of Search Console exports over time (example data).
5. Hidden pages that still get clicks from Google (example data).
6. Verified Googlebot requests before and after (example data).

== Developer hooks ==

Filters: `wpnl_rules`, `wpnl_exclude_rules`, `wpnl_allowed_params`, `wpnl_presets`, `wpnl_seo_rules`, `wpnl_language_prefixes`, `wpnl_should_convert` ($bool, $url, $attrs), `wpnl_should_process`, `wpnl_convert_ajax` ($bool, $action), `wpnl_scan_targets`, `wpnl_client_ip`, `wpnl_cloudflare_ranges`, `wpnl_bgscan_sitemaps`.

Function: `wpnl_convert_html( $html )`.

== Changelog ==

= 1.22.0 =
* New: the card "Suggested robots.txt" in the Tools tab finds three hidden mistakes: a file longer than the 500 KB that Google reads, rules without a "User-agent" line above them, and robots with a block of their own that miss the lines for all robots.
* Tools → Site Health warns when Google ignores a part of robots.txt, and `wp wpnl robots` lists the mistakes.
* Fixed: rules above the first "User-agent" line could end up in the block of the last robot in the suggested text. They are now taken out, with the reason.
* Fixed: a robots.txt that starts with a byte order mark (BOM) is read in full.

= 1.21.0 =
* New: "Pages 2 and later" in the settings. The numbered pages of an archive (/page/2/ and later) can get noindex, with Yoast SEO, with Rank Math and without an SEO plugin. Page 1 and all links stay as they are.
* Choose the sections one by one: authors, tags, categories, blog, shop, product categories, and product tags, brands and attributes. All are off by default.
* The robots.txt check warns when robots.txt keeps Google from seeing this noindex.

= 1.20.0 =
* New: "Suggested robots.txt" in the Tools tab. The plugin reads the robots.txt of the site, compares it with your rules and gives the whole corrected text to copy, with the reason for each change. Nothing is changed on the site.
* It takes out the lines that keep Google from seeing the noindex of hidden URLs, joins repeated blocks, takes out blocks that only let a robot in, and adds the sitemap when it is missing. The "add to cart" lines of WooCommerce stay unless you tick a box.
* WP-CLI: `wp wpnl robots --suggest` prints the corrected text.

= 1.19.1 =
* The warning about important pages no longer counts sections that Yoast SEO or Rank Math itself has set to noindex, such as categories. A calm note says that their links are hidden too. A category, post or product that is set to index on its own still gives the warning.
* The warning says where the rule is set: your custom rules or the name of the preset.
* "The settings were saved" is shown next to these messages.

= 1.19.0 =
* New: "Check the site" in the Tools tab. One button opens the home page, the shop, a category, a few products, the cart and a sorted page like a visitor who is not logged in. It says whether the links are hidden, which cache still shows an old copy, whether the right pages have noindex (and whether another plugin set it) and whether the server is slow, with what to do.
* The live preview works on hosts whose firewall refused it and on very large pages: the browser sends only a short list of links, not the whole page. When it still fails, it says why.
* The author card and the plugin list link to Instagram.

= 1.18.3 =
* "Hide all other parameters too" no longer hides links to a chosen variation of a WooCommerce product (`attribute_*`, for example color and size). To hide them on purpose, add the rule `?attribute_*`.
* New: a warning when this option hides the only link to a product. The live preview and the setup show it for the chosen page, the settings page and the dashboard widget for the home page, with the parameter to allow.

= 1.18.2 =
* Fixed: on very large pages, such as a product page with more than 1 MB of structured data (JSON-LD), no links were hidden. The live preview, the site scan and links with very long content read such pages completely too. Clear the page cache once after this update.

= 1.18.1 =
* Fixed: with Elementor on WordPress 6.9 or newer no links were hidden, and the dry run counted none. Elementor switches off the output buffer of WordPress that the plugin used; the plugin now uses its own buffer in that case. Clear the page cache once after this update.

= 1.18.0 =
* New: setup in three short steps. It suggests rules for your theme and plugins, shows on a real page of your site how many links are hidden and whether an important page is among them, and lets you switch on or start with a dry run. It opens by itself only on a new site and can be skipped; on other sites open it from "Help" on the settings page.
* New in the Tools tab: information for support. One button copies the versions, theme, cache plugin and changed settings, without site address, e-mail addresses, IP addresses or the secret sitemap address.
* Messages such as "Settings saved" are shown below the banner of the settings page instead of inside it.
* The Persian translation of the note about addresses outside links names `<a href>` correctly.

= 1.17.4 =
* The plugin exists in two editions, on WordPress.org (Noinlink) and on GitHub (WPNoinlink), which share their settings. Activating one while the other is active now shows a clear message instead of a fatal error.
* Deleting one edition keeps the settings and reports while the other one is still installed.
* Fixed: with the plugin language set to Persian and no Persian translation installed, the English texts were shown right to left.

= 1.17.3 =
* Fixed: the live preview said "The page could not be loaded" on hosts whose firewall refuses requests that contain HTML. The server now opens the page itself in that case.

= 1.17.2 =
* Fixed: on WordPress 7.2 the live preview showed 0 of 0 links for many pages. Only the number in the preview was wrong, the links of the site were hidden as before.
* Fixed: a clean-up started before 1.17.1 still counted files such as wp-emoji-release.min.js among the old URLs.
* Fixed: the live preview now also counts hidden links that are buttons (element type "button").

= 1.17.1 =
* Fixed: reading an Excel export needed about 30 MB of memory for every sheet, so a Performance export could stop with a memory error. A small file now needs about 1 MB.
* Fixed: the weekly noindex check warned about files such as wp-emoji-release.min.js?ver=7.1. "Hide all other parameters too" now leaves scripts, styles, pictures and other files alone; they are also left out of the clean-up and the rule suggestions.
* The allowed parameters now say that only the name of a parameter belongs there, not a file or an address.

= 1.17.0 =
* Fixed: the weekly e-mail report was not sent by itself in 1.16.0 (an error in WP-Cron). "Send a test report now" worked. If you use the weekly report, please update.
* New in the Tools tab: hidden pages with clicks from Google. Upload the Excel export of the Performance report and see which URLs your rules hide although they bring visitors, with clicks, impressions and the rule. Add an exception for exactly these addresses with one button.
* The warning about rules that hide important pages now also knows the pages with clicks from that export.
* New: weekly noindex check, off by default. Opens 5 hidden URLs once a week and warns in the dashboard widget, the weekly e-mail and Site Health when one has no noindex.
* Exceptions that end with "?", such as /brand/samsung/?, mean this page without parameters; its filters stay hidden.
* WP-CLI: wp wpnl clicks and wp wpnl noindex-check.

= 1.16.0 =
* New in "Compare Search Console exports": where did the URLs go? Upload the export of "Crawled - currently not indexed" and of "Excluded by 'noindex' tag" and see how many URLs moved to noindex, how many are still there and how many are in neither list.
* The chart shows both reasons on one scale. An upload form of its own adds exports only to the comparison.
* A reminder after four weeks, or when the clean-up is almost done and the last list was full, in the Tools tab, the dashboard widget and the weekly e-mail. It stops after twelve weeks.
* The card and the guide explain what happens to old URLs in Search Console, step by step. The README on GitHub now has the complete guide.

= 1.15.1 =
* The guide now explains every section step by step: what it is for, which buttons to press, how to read the result and what to do about a warning. It covers the settings that had no explanation, Site Health, the dashboard widget, the settings history and WP-CLI, with five new pictures.
* Fixed: in Persian, the settings history showed rules such as "?color" with the question mark on the wrong side.

= 1.15.0 =
* New in "Clean up old URLs in Google": how many old URLs Googlebot visited on each of the last days, and about how long the rest takes. It also tells you when the sitemap would end before that.
* New in the same card: "Check 10 old URLs" opens ten random URLs of the list one after another and shows whether they answer and have noindex. It only runs when you press the button.
* "Is Google recognised?" writes to the database only until the first confirmed visit of the day, and warns when Google was recognised before and no longer is. The weekly e-mail and the dashboard widget show the warning too.

= 1.14.0 =
* New in the Googlebot tab: "Is Google recognised?". It shows how many visits that called themselves Googlebot could be confirmed. When a CDN other than Cloudflare hides the visitors' addresses, choose the header that holds them and enter the addresses of the CDN; the header is only believed from there. Site Health warns when no visit can be confirmed.
* New in "Clean up old URLs in Google": the last requests for the temporary sitemap, with the time, the visitor (Google, not confirmed, or someone else), the status code and the time the answer took. That shows whether a "Couldn't fetch" in Search Console ever reached WordPress.

= 1.13.1 =
* Fix: a visit from Googlebot could wait for a DNS lookup before it got the page or the temporary sitemap. On hosts with slow DNS that took ten seconds or more, and Search Console could show "Couldn't fetch". Addresses that Google publishes now need no lookup, and every other lookup runs after the answer was sent.
* The setup guide shows real pictures of the current version.

= 1.13.0 =
* New in Tools: "Compare Search Console exports". Every Excel or zip export you upload is remembered; a newer export of the same reason shows the chart of the report, how many addresses left it, how many are new and which rules already hide the new ones.
* The progress of "Clean up old URLs in Google" is now also in the dashboard widget, the weekly e-mail and Site Health. They tell you when the temporary sitemap has ended, is paused, or was not read by Google within 14 days.
* WP-CLI: wp wpnl exports.
* Fix: on the Plugins screen a part of the plugin description was a link to the Plugins screen itself.

= 1.12.1 =
* Setup guide: own sections with pictures for the clean-up of old URLs and for the server access log (where to find the file in cPanel and DirectAdmin). The Search Console section now also mentions Excel files, and the example chart has the colors of the real report.
* Persian text: the number of pages in the log result is now in the right place.

= 1.12.0 =
* New in Tools: "Clean up old URLs in Google". Upload the export of a Search Console report; the addresses your rules hide go into a temporary sitemap with a secret address that you submit once in Search Console, so that Google crawls them again sooner and sees their noindex. A progress bar counts the addresses verified Googlebot has visited again. The sitemap ends when all are visited or after 90 days, and pauses when noindex is off. Real pages and add-to-cart addresses are never put in it.
* The Search Console analyzer also reads Excel files (.xlsx) and the zip file of the CSV export.
* New, optional: analyze a server access log (cPanel, DirectAdmin; plain, .gz or .tar.gz). It shows the Googlebot visits that a page cache answered without WordPress, suggests rules and ticks off old URLs in the clean-up. The file is read once and not kept.
* WP-CLI: wp wpnl cleanup and wp wpnl access-log.
* Fix: a text in the Googlebot report called the purple part of the chart red.

= 1.11.0 =
* New option, off by default: "Hide all other parameters too". Every address of the site with a URL parameter that is not in the "Allowed parameters" list is hidden and gets noindex, without a rule for each filter plugin. Language and page-number parameters are in the list from the start, the page parameters of WordPress (p, page_id, paged …) are always allowed, and an address that also has a parameter that is not allowed (?filter_x=1&lang=en) stays hidden.
* The live preview, URL tester, robots.txt check, settings history and wp wpnl status know the new option. Developers: filter wpnl_allowed_params.
* Fix: changing "Remove next / previous page links to hidden URLs" now purges the page cache like the other options.

= 1.10.0 =
* Googlebot report: rule suggestions from what verified Googlebot actually crawls. Filter, sorting and action addresses that Googlebot requested in the last 30 days and that no rule hides yet are counted under the rule that would hide them, most requested first, and can be added with one click. Rules that would hide the home page, shop, categories, products, posts or pages are not selected, and WordPress query variables (?p, ?page_id, ?paged …) are never suggested.
* WP-CLI: wp wpnl log --suggest lists the same suggestions.

= 1.9.0 =
* New option, on by default: remove next / previous page links (<link rel="next">, <link rel="prev">) to hidden URLs from the head. Themes and SEO plugins print them on paginated filter pages, and Google discovers URLs from them like from links.
* GitHub updates on servers with a slow connection to GitHub: more time to connect and a second try, for the update check and the download, and a clear message when GitHub still cannot be reached (instead of "cURL error 28").
* Googlebot report: the colours in the legend now match the chart.

= 1.8.1 =
* Every value read from the request (form fields, uploaded files, AJAX action, referrer, user agent, IP address) is now sanitized as soon as it is read.
* WordPress 6.9 and later: page links are converted through the output buffer of WordPress itself. On older versions the plugin closes its own buffer explicitly, and the buffer of front-end AJAX responses is closed explicitly too. The WordPress sitemaps are filtered without an output buffer.
* The Cloudflare visitor IP is only trusted for requests that really come from Cloudflare, and the Googlebot check makes at most 30 DNS lookups per hour.
* Suggested rules can no longer contain spaces or line breaks.
* The background scan gets the sitemap addresses from WordPress, Yoast SEO and Rank Math, so it also works with plain permalinks.
* The WordPress.org edition comes without translation files; translations come from translate.wordpress.org.
* Readme: installation steps and frequently asked questions.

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
