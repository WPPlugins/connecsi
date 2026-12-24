=== Connecsi – Affiliate & Influencer Marketing for WooCommerce ===
Contributors: connecsi
Tags: affiliate, affiliate program, influencer marketing, woocommerce affiliate, coupon codes
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce affiliate plugin that also finds the creators. Give each one a discount code and track sales and commission. No cut of your sales.

== Description ==

Connecsi is an affiliate plugin for WooCommerce that also finds the affiliates. Search creators, give each one a discount code, and see what every creator sells. Influencer marketing and affiliate marketing, together in your store.

= Affiliate marketing =

* A discount code for every creator, created in your store when you both sign the deal
* Every order matched to its creator, by code first, then by link
* Commission worked out after discounts and refunds
* Gift codes for free products. They never earn commission

= Influencer marketing =

* Search creators on YouTube, Instagram and TikTok
* Check them with the Aura Score, from 0 to 100
* Post an Offer and let creators apply
* Plan with Helix: your goal and budget become a creator mix

= A flat price =

The free plan includes 5 active affiliates and unlimited creator search. Paid plans add more. We take no cut of your sales, and you pay your creators directly.

= Safe for your store =

Connecsi has read-only access. The plugin only creates and switches off its own discount codes. Your other coupons are never touched.

= How it works =

You work with creators in Connecsi itself (app.connecsi.net). The Connecsi page in your WordPress admin shows whether your store is connected, with links to Connecsi. Connecsi opens in a new tab, so your WordPress admin stays clean.

This plugin is a connector to Connecsi, an external service. It sends nothing until an administrator presses **Connect to Connecsi**. The section "External services" below lists every piece of data it sends, when, and where.

== Installation ==

1. Install and activate the plugin (WooCommerce 8.5 or later is required).
2. Open **Connecsi** in the WordPress admin menu and press **Connect to Connecsi**.
3. Approve the read-only access WooCommerce shows you.
4. Create your Connecsi account, or, if you already have one, confirm the sign-in link we email you.
5. Open Connecsi from the Connecsi page in your WordPress admin and sign in with the same email address.

== Frequently Asked Questions ==

= Is there a free affiliate plugin for WooCommerce? =

Yes, this one. The free Connecsi plan includes 5 active affiliates and unlimited creator search. Paid plans add more.

= How is this different from other WooCommerce affiliate plugins? =

Many affiliate plugins wait until affiliates sign up. With Connecsi you can go and find them: search creators, check them with the Aura Score, or post an Offer and let them apply.

= How do I track affiliate sales with coupon codes? =

Each creator gets their own coupon code, created in your store when you both sign the deal. Every order with that code counts for that creator. Without a code, the creator's link counts.

= Can I use it for influencer marketing too? =

Yes. Work with creators for a fee, for a commission, for both, or for a free product.

= How is the commission calculated? =

On what the shopper paid, without tax and shipping, after refunds, at the rate you agreed with the creator.

= Do you take a cut of my sales? =

No. You pay a flat plan price and pay your creators directly.

= Will it change my own coupons? =

No. The plugin only creates and switches off its own codes.

= Do you add a tracking script or cookie to my store? =

One small script and, only with the shopper's consent, one cookie. When a shopper arrives through a creator's Connecsi link, the script keeps the link's random click number in a first-party cookie (`connecsi_click`, up to 180 days) on your store's own domain, and only after the shopper accepts marketing cookies on your cookie banner. It reads that consent through the WP Consent API, so it needs a cookie banner plugin that supports it; without one, no cookie is ever set and Connecsi uses WooCommerce's built-in order attribution instead. No pixel, and nothing is sent from the shopper's browser to Connecsi.

= Does it work with the block checkout and High-Performance Order Storage? =

Yes. The plugin adds nothing to the cart or checkout. It reads orders only through WooCommerce's order functions, and at checkout it saves the consented click number on the new order.

= Where do I get help? =

Write to support@connecsi.net or use the Support tab on this page.

== External services ==

This plugin connects your store to **Connecsi**, a software service run by Connecsi (https://connecsi.net). The service is needed for everything the plugin does: finding and scoring creators, Helix plans, affiliate deals and the sales report. The plugin talks to two addresses:

* **https://jjyyfjqirqxxqdglywfw.supabase.co/functions/v1/woo-plugin**: Connecsi's server. The plugin calls it, and Connecsi calls back to your store's REST route `/wp-json/connecsi/v1/instruction`.
* **https://app.connecsi.net**: the Connecsi app. The plugin only links to it; it opens in a new tab when you click a link on the Connecsi page, and nothing from it is loaded into your WordPress admin.

Nothing is sent until an administrator presses **Connect to Connecsi**. After that:

* **When you connect:** your store's name, address (URL) and WordPress admin address, country, currency, WordPress, WooCommerce and plugin versions, whether WooCommerce order attribution is on, and the connecting administrator's email address, name, WordPress user number and language. Connecsi uses these to create or find your Connecsi account. WooCommerce then asks you to approve **read-only** access for Connecsi. That access cannot change your store.
* **If you ask for the set-up link again:** the email address you type, so Connecsi can send the link there.
* **For each paid order and each refund:** sent in the background within minutes. The list follows below.
* **If Connecsi asks for your store's facts:** up to 100 product names, categories and prices, your shipping countries, and one total of your sales in the last 30 days, so Connecsi can describe what your store sells. No customer or order details.
* **Discount codes:** Connecsi can ask the plugin to create, check, read or switch off the discount codes for your creator deals. The plugin only ever changes codes it created; your own coupons are never touched.
* **When you deactivate, disconnect or uninstall:** the plugin tells Connecsi, which pauses or stops. On disconnect and uninstall, Connecsi deletes its read-only access and the plugin switches off the codes it created.

For each paid order and each refund, the plugin sends:

* the order or refund number, dates and amounts (total, tax, shipping, discounts);
* the discount codes used;
* the creator-link click number saved at checkout, if the shopper consented to the cookie;
* WooCommerce's order attribution: the source of the visit, the referring site, and the landing address with only its creator-link and campaign parameters;
* for a registered buyer, a scrambled customer reference. It is made inside your store from WooCommerce's customer number with a key that never leaves the store. It is used only to recognise returning customers for creator commission, and to stop creators earning commission on their own purchases.

This lets Connecsi show which sales each creator brought. **No customer names, email addresses, postal addresses, phone numbers, IP addresses or browser details are sent.** They are left out inside your store, before anything is sent.

Every message between your store and Connecsi is signed with a secret that only your store and Connecsi hold. A message that is too old, or one seen before, is refused.

Connecsi's [Terms of Service](https://connecsi.net/terms/), [Privacy Policy](https://connecsi.net/privacy/) and [Data Processing Agreement](https://connecsi.net/legal/dpa/).

== Privacy ==

The plugin adds suggested text to **Settings › Privacy › Policy Guide** that explains what your store shares with Connecsi. The plugin adds no pixel. Its one cookie (`connecsi_click`) is set only after the shopper accepts marketing cookies, through the WP Consent API, and is listed for consent plugins that show a cookie list.

== Screenshots ==

1. Affiliate and influencer marketing in your store. Connecsi sits in your WordPress menu, next to your products.
2. A discount code for every creator. Created in your store when you and the creator sign the deal.
3. See what every creator sells. Sales, orders and commission for each creator. We take no cut.
4. Check a creator before you say yes. The Aura Score rates creators from 0 to 100.
5. Let Helix plan your campaign. Your goal and budget become a creator plan.
6. Or let creators come to you. Post an Offer and choose from the creators who answer.
7. Read-only access to your store. You approve the connection. The plugin only touches the codes it created itself.

== Changelog ==

= 0.1.4 =
* On a store without a consent plugin that supports the WP Consent API, the plugin no longer adds its storefront script at all, so WordPress logs no notice about it.
* Tested with WooCommerce 11.4.1.
* The Connecsi page in WordPress lists only what connecting does today.

= 0.1.3 =
* The Connecsi page in WordPress no longer embeds the Connecsi app in a frame. It shows the connection status and links that open Connecsi in a new tab.
* An instruction from Connecsi is now marked as used in a single database step, so two copies that arrive at the same moment can never both be accepted.

= 0.1.2 =
* Creator links: with the shopper's consent to marketing cookies, the click number from a creator's Connecsi link is kept in a first-party cookie and saved on the order, so a sale without a creator code can be credited to the creator whose link brought it. A creator's discount code still comes first.

= 0.1.1 =
* When your store reconnects to Connecsi, the creator codes it switched off at the disconnect are switched back on.

= 0.1.0 =
* First version.

== Upgrade Notice ==

= 0.1.4 =
Small fixes, tested with WooCommerce 11.4.1. Your connection to Connecsi is kept.
