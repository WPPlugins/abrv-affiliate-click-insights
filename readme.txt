=== ABRV Affiliate Click Insights ===
Contributors: jadereynolds, freemius
Tags: affiliate, affiliate links, click tracking, amazon associates, analytics
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which pages, products and merchants get your affiliate clicks. No cookies, no redirects, no link rewriting.

== Description ==

Most affiliate sites can't answer a simple question: which posts, products and buttons actually send readers to the shop?

General analytics tools treat affiliate links as plain outbound URLs. Link cloakers can count clicks, but only if you rewrite every link through a redirect.

ABRV Affiliate Click Insights counts clicks on the affiliate links you already have. Pick the programs you use, and every click on one of their links is recorded with the page, the product and the merchant. The link itself is never changed.

= Works with the programs you use =

Tick the programs you work with. Built in:

* Amazon Associates (all Amazon stores and amzn.to short links)
* Awin
* CJ Affiliate
* Impact
* Rakuten Advertising
* ShareASale
* Partnerize
* Skimlinks
* Sovrn Commerce (VigLink)
* eBay Partner Network
* Webgains
* Tradedoubler
* ClickBank
* FlexOffers
* Admitad

Using something else? Add any domain (for example booking.com), or a path on your own site for cloaked links such as /go/ or /recommends/ from Pretty Links or ThirstyAffiliates.

= Reports that understand affiliate links =

* **Pages**: which posts send the most clicks.
* **Products**: Amazon products by ASIN, eBay items, and the shop page behind network deep links.
* **Merchants**: the actual shop, even when the link goes through Awin, CJ, Rakuten or Impact.
* **Programs**: how your clicks split between networks.
* **Buttons & placement**: buttons, images, table links and text links, the section heading above each link, and its position on the page.
* **Devices**: phone or computer.
* Click any row to drill in: the products on one page, or the pages that send clicks to one merchant.
* Last 7 days, 30 days, 90 days or 12 months, a clicks per day chart, change against the previous period, CSV export and a dashboard widget.

= Privacy friendly =

* No cookies, local storage or visitor IDs.
* No IP addresses or browser details are stored.
* Each click stores only the page, the link, its text and position, and whether the visitor was on a phone or computer.
* Click data stays in your WordPress database. It is never sent to us or any third party.
* Clicks from logged-in editors are skipped, so testing your own links doesn't skew the numbers.

Check with your own adviser whether your site needs consent for this kind of counting where you operate.

= Pro =

ABRV Affiliate Click Insights Pro is a separate plugin, available from plugins.abrv.co.uk. It adds earnings per click (import your earnings reports from any network), custom date ranges and period comparison, link health checks for missing tracking tags and missing rel="sponsored", and weekly email reports with drop alerts. This free plugin is complete on its own: every report in it works with no limits and it never stops counting.

== Installation ==

1. Install and activate the plugin.
2. Go to **Affiliate Clicks → Settings** and tick the affiliate programs you use.
3. Visit a post in a private browser window and click one of your affiliate links.
4. Open **Affiliate Clicks → Reports**.

== Frequently Asked Questions ==

= Does it change or redirect my links? =

No. Your links stay exactly as they are. A small script sends a note to your own site when a reader clicks one.

= Does it work with caching plugins? =

Yes. The script is static and the click is sent to the WordPress REST API, which page caches don't cache for POST requests.

= Will ad blockers stop it? =

The script loads from your own site and talks only to your own site, so most ad blockers leave it alone. Some strict blocking lists can still block it.

= Why don't my own clicks show up? =

Clicks from logged-in users who can edit posts are skipped by default. Test in a private window, or turn the setting off.

= Can I tag a button so I know which one was clicked? =

Yes. Add `data-acli-button="hero"` (or any name) to the link or a wrapper around it. Add `data-acli-label="Product name"` to give an image link a readable name.

= What happens to my data if I delete the plugin? =

Deleting the plugin from the Plugins screen removes its table and settings. Deactivating keeps them.

== Privacy ==

This plugin stores, in your own database, the page, link URL, link text, position on the page, nearest heading, and device type (phone or computer) of each affiliate link click. It sets no cookies and stores no IP addresses, user agents or user IDs, and click data is never sent to external services. To stop one visitor flooding the counter, a salted hash of their IP address is kept for two minutes and then discarded. Suggested text is added to your privacy policy guide under Settings → Privacy.

= Freemius (optional) =

The plugin uses the Freemius SDK for an optional opt-in. Nothing is sent unless you choose to opt in when you activate the plugin. If you do, basic site and plugin information (site URL, WordPress and PHP versions, plugin version, admin name and email) is sent to Freemius so we can send updates and support. You can opt out at any time from the plugin's Account page. Freemius terms: https://freemius.com/terms/ and privacy policy: https://freemius.com/privacy/

== Screenshots ==

1. Overview with clicks per day and top pages, products, merchants and programs.
2. Choose the affiliate programs you use.
3. Products report with drill-down.
4. Buttons & placement report.

== Changelog ==

= 1.1.1 =
* The click flood guard now limits each visitor instead of the whole site.

= 1.1.0 =
* Renamed to ABRV Affiliate Click Insights.
* Buttons & placement and Devices reports, and 90-day and 12-month ranges, are now in the free plugin.
* Readme documents the optional Freemius opt-in.

= 1.0.5 =
* Pro: better column guesses for Amazon UK reports (Total Earnings), and grouped products such as "Other" are treated as no product.

= 1.0.4 =
* Pro: import earnings reports that only give totals (no date column). Pick the period and the earnings are spread across that program's clicks.

= 1.0.3 =
* Tested with WordPress 7.2.
* Code tidy-ups from Plugin Check.

= 1.0.2 =
* Fix: activating Pro while the free version is active no longer causes a fatal error. Freemius now switches to the Pro copy.

= 1.0.1 =
* Pro loader now fully removed from the free build.

= 1.0.0 =
* First release.
