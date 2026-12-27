=== StoreWhy – Sales Analytics & Change Timeline for WooCommerce ===
Contributors: lukystile
Tags: woocommerce analytics, sales report, woocommerce reports, product views, change log
Requires at least: 6.3
Tested up to: 7.2
Stable tag: 1.3.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce analytics with context: daily sales, product views and add-to-cart in one report, next to what changed on your site that day.

== Description ==

Most reports tell you *what* happened: sales went down on Tuesday. **StoreWhy**, a WooCommerce analytics and sales report plugin, puts your numbers next to *what changed on your site* that day, so the likely reason is right there: a promo banner was removed, a free-shipping bar was switched off, a product went out of stock, a price changed, a plugin was updated.

**[Try the live demo](https://founder.cognitolab.net/storewhy-demo/index.html)**: a real WooCommerce store in your browser, with a year of sample sales and changes to look through. No install needed.

* **What stood out.** StoreWhy spots the days when the whole store was well above or below its usual level, for revenue and for product views, and lists what changed on the site around them. Each day is compared with the median of the same weekday over the four weeks before it, so a quiet Sunday is not flagged for being a Sunday, and days with very few orders are not judged at all, so two orders instead of four is not called a 50% drop. Consecutive unusual days are grouped into one episode.
* **What happened on this day?** Open any day to see its revenue, orders, product views and add-to-cart next to the usual level for that weekday, the changes recorded on the site that day and in the days before it, your notes, and the day's best sellers.
* **Where buyers came from.** Revenue and orders by source (search engines, direct, email, ads, social networks, AI assistants, other websites) for the last 30 days against the 30 before, from the order attribution WooCommerce already records. When most of a drop is in one source, StoreWhy says so, because then the reason is more likely in your traffic than on your site.
* **Notes for what happened off the site.** A newsletter, an ad campaign, a supplier delay: write it down for the day it happened and it appears next to your numbers and in the change timeline. If you use Sitekeel, it shows your notes too.
* **Two simple charts** for the last 30 days: revenue and product views per day, with a marker on every day something changed on the site.
* **Day-by-day table** with orders, revenue, product views, add-to-cart, and the list of changes for that day.
* **Top products** with views, add-to-cart, units sold, revenue and a views-to-purchase rate.
* **A change timeline, recorded automatically:** products published or taken offline, price, sale price and stock status changes, shipping zones and methods, payment methods switched on or off, taxes and tax rates, coupons published or expired, plugin and theme activations, switches and updates, pages published or taken offline, menus, site address and permalink changes.
* **More detail with other CognitoLab plugins:** Heralda bars switched on or off or rescheduled, ProofBlocks banners, counters and pricing tables added to or removed from live pages, Filigrane setting changes, and changes AI agents made through Tillkeeper. Nothing extra to set up: if those plugins are active, their changes show up.
* **Always up to date.** A new order, a status change or a refund recounts that day in the background. On first use StoreWhy fills in the last 30 days from your existing orders.

= Private by design =

Product views are counted by a tiny script on the product page, so page caching does not hide them. The request carries only the product ID: no cookies, no IP addresses, nothing stored about the visitor. Bots, requests from other sites and bursts of repeated requests are ignored, and store staff are not counted. You can switch view counting off at any time.

If you already use **Burst Statistics** or **Independent Analytics**, StoreWhy can read product views from their tables instead, so you see the same numbers in both places and get view history from before StoreWhy was installed. Its own counter then stays off. You can switch back in the settings.

Where buyers came from is added up per day from what WooCommerce saved on the orders: a source name such as "google" or "newsletter", a number of orders and a sum. StoreWhy adds no tracking of its own for this.

The change timeline stores IDs, types and before/after values of settings only - never customer names, emails, addresses or order contents.

= Correlation, not blame =

StoreWhy shows what changed *around* a change in your numbers. It does not claim one caused the other - that is for you to judge.

== External services ==

This plugin does not connect to any external service. All numbers are calculated on your own site.

== Installation ==

1. Install and activate WooCommerce, then StoreWhy.
2. Open **WooCommerce → StoreWhy**. The last 30 days are filled in from your orders within a few minutes; product views start counting from the moment you activate the plugin.

== Frequently Asked Questions ==

= Why did my WooCommerce sales drop? =

Open **WooCommerce → StoreWhy** and find the day the numbers changed. The day-by-day table shows orders, revenue, product views and add-to-cart next to everything that changed on the site that day, such as a price change, a product going out of stock, a removed promo banner or a plugin update. StoreWhy shows what changed around the drop; deciding whether it caused it is up to you.

= How does StoreWhy decide a day was unusual? =

It compares the day with the median of the same weekday over the four weeks before it. A day counts as unusual when revenue moves 40% or more (60% for product views) and the change is also bigger than normal day-to-day noise for that volume. Days when the store usually gets fewer than 3 orders (or 30 product views) are skipped. Developers can change these with the `stwy_anomaly_threshold`, `stwy_min_baselines` and `stwy_min_sigma` filters.

= When do the first unusual days show up? =

Each day needs four weeks of history before it. StoreWhy fills in the last 30 days of orders on first use, so sales comparisons start right away; product views are counted from the day you activate the plugin, so view comparisons start four weeks later.

= Can StoreWhy use my analytics plugin for product views? =

Yes, if it is Burst Statistics or Independent Analytics. StoreWhy finds them automatically and offers them in the settings. The views are read from that plugin's own tables on your site, and the last 30 days are recounted when you switch. Product views from other analytics services are not read.

= What should I put in a note? =

Anything that happened off the site and could move your numbers: a newsletter, an ad campaign, a sale on a marketplace, a shipping delay. Notes are short (up to 200 characters). Please keep customer details out of them.

= Where do the order numbers come from? =

From your WooCommerce orders with a paid or on-hold status, minus refunds, grouped by the day the order was placed in your site's time zone.

= Where does "Where buyers came from" come from? =

From WooCommerce's own order attribution (WooCommerce 8.5 or later, under **WooCommerce → Settings → Advanced → Features**). It notes how the buyer reached your shop on the visit in which they ordered. Orders without it, such as older or imported ones, are listed as "Not recorded". Developers can sort orders into other channels with the `stwy_order_channel` filter.

= Does it support High-Performance Order Storage (HPOS)? =

Yes.

= Will it slow my shop down? =

No. Order numbers are counted in the background by WooCommerce's scheduler, never while a page loads. On product pages StoreWhy adds one small deferred script that sends a single request.

= Do I need a cookie banner for the view counter? =

StoreWhy sets no cookies and stores nothing on the visitor's device or about the visitor. Whether your site needs a consent banner depends on everything else you run; StoreWhy adds nothing to it.

= What happens to my data if I uninstall? =

StoreWhy's daily numbers are removed. The change timeline is shared with other CognitoLab plugins that use it and is removed when the last of them is uninstalled.

== Screenshots ==

1. Revenue and product views per day, with markers on days something changed on the site.
2. The day-by-day table: a drop in views and sales next to the change made that day.
3. Top products with the views-to-purchase rate.
4. What happened on one day: the numbers next to the usual level for that weekday, where buyers came from, and what changed on the site.
5. Where buyers came from over the last 30 days, compared with the 30 days before.
6. What stood out: unusual days with the changes made around them.

== Changelog ==

= 1.3.0 =
* New: "Where buyers came from" on the dashboard. Revenue and orders by source for the last 30 days against the 30 before, with revenue per day for each source, taken from WooCommerce's order attribution. No tracking is added.
* New: the page of a day shows each source next to its usual level for that weekday, and an unusual revenue day says when most of the difference is in one source.
* Changed: wide tables scroll inside the page on phones.
* For developers: the `stwy_order_channel` filter and the `stwy_event_after` action.
* Notes written on a product or page in Sitekeel 1.2 are shown with that product or page.
* Fix: on a multisite network, a change made to another site in the same request was recorded on the wrong site.
* The last 60 days are counted by source in the background after the update.

= 1.2.0 =
* New: "What happened on this day?" page. Open any day from the table, the episode cards or the date picker to see its numbers next to the usual level for that weekday, the changes on the site that day and in the days before it, your notes and the day's best sellers.
* New: notes. Write down what happened off the site, such as a newsletter or an ad campaign. Notes are kept in the shared change timeline, so Sitekeel shows them too, and they are listed first among the changes around an unusual day.
* New: product views can come from Burst Statistics or Independent Analytics, if one of them is active. StoreWhy's own counter stays available and is used when neither is present.
* New: the change timeline also records shipping zones and methods, payment methods switched on or off, taxes and tax rates, coupons published, taken offline or expired, menus, site address, permalink and registration changes. A payment method switched off the day sales dropped now shows up next to it.
* Fix: several plugins activated or updated in one bulk action are now each recorded, not only the last one. Changes made and undone within the same save are no longer recorded.
* For developers: the `stwy_day_page_after` action.

= 1.1.0 =
* New: "What stood out" on the dashboard. Days when the whole store's revenue or product views were well above or below the usual level for that weekday, grouped into episodes, each with the changes recorded on the site around it and a plain note that happening at the same time does not prove a cause.
* New: AI agent requests that waited for approval in Tillkeeper, and rejected or failed ones, now appear in the change timeline with their own wording.
* For developers: the `stwy_anomaly_threshold`, `stwy_min_baselines`, `stwy_min_sigma` and `stwy_lookback_days` filters, and the `stwy_episode_card_after` action.

= 1.0.0 =
* First public release.
* Revenue and product-view charts for the last 30 days with change markers.
* Daily orders, revenue, product views and add-to-cart; top products.
* Automatic change timeline for WordPress, WooCommerce and CognitoLab plugins.
* Anonymous, cache-friendly product view counter with bot, cross-site and burst filtering.
* Background recount on order changes; 30-day backfill on first use.
