=== Wareferry for JD Logistics ===
Contributors: davefx
Tags: woocommerce, fulfillment, jd logistics, warehouse, tracking
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 10.0
WC tested up to: 11.3
Stable tag: 0.1.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Send WooCommerce orders to your JD Logistics warehouse, keep stock in sync and track every parcel, without giving JDL access to your store.

== Description ==

Wareferry connects your WooCommerce store with your JD Logistics (JDL) overseas warehouse (their "Fulfillment Center"), using your own JDL account. Your stock sits in the JDL warehouse; the plugin sends each order there, and JDL picks, packs and ships it.

I built it because most fulfilment connectors work the other way round: they ask for your WooCommerce API keys and then read your whole store. Wareferry pushes each order to the warehouse with only the fields needed to ship it. JD Logistics never gets credentials to your store.

**Heads-up:** the plugin is written against JDL's official API documentation and fully tested against a simulated warehouse, but it has not been run against a live JDL account yet. On development sites it uses the simulated warehouse automatically.

= Free version =

No order limits, no trial period.

* Your own JDL credentials, environment (pre-production or production) and site (US or EU), with a connection test.
* A "Fulfilled by" selector on products and variations, and an optional SKU override for JDL.
* Send an order from the order screen; acceptance is checked in the background.
* JDL order number, waybill and carrier tracking on the order, tracking history on demand, cancellation while the order has not been picked.
* Tracking number and link in the customer emails and in My Account, and for Advanced Shipment Tracking or WooCommerce Shipment Tracking if you use them.
* A "Fulfilled by" column and filter on the products list, and "Fulfilled by" in bulk edit.
* Masked request log (no personal data or secrets) for troubleshooting, and a section in WooCommerce → Status.

= Several fulfillers in one store =

Wareferry is a family of plugins, one per fulfiller (JD Logistics, WINIT and more to come). With more than one active, they work as one: a single fulfilment panel on each order, a single orders column, a warning if products are left assigned to a fulfiller whose plugin is gone, and Tools → "Wareferry: switch fulfiller" to move products from one fulfiller to another with a preview.

= Pro =

For stores that ship in volume:

* Automatic sending when an order reaches a status, bulk actions, tracking updates every two hours and, optionally, order completion on delivery.
* Stock sync every hour from JDL's batches, minus orders the warehouse has not reserved yet, with a minimum shelf life to sell.
* Batches and expiry dates: per-product panel, a batch report with CSV export, a weekly "batches expiring" email, an optional "Best before" date on product pages, and traceability (which batch each order received, with a recall search).
* Several JDL warehouses chosen by destination country.
* Routing rules when a product is stocked at more than one fulfiller (by country, by stock, by priority), a "partially shipped" email, scheduled switches and re-sending of unpicked orders.
* Cost estimate before sending, and product registration at JDL from WooCommerce.

= Compatibility =

* WooCommerce High-Performance Order Storage (HPOS) and the legacy order storage.
* WooCommerce Cart and Checkout blocks.
* Translations: Spanish; Chinese (draft).

= Disclaimer =

Wareferry for JD Logistics is an independent project. It is not affiliated with, endorsed by or sponsored by JD Logistics, JD.com or any of their companies. "JD Logistics" and "JDL" are used only to describe what the plugin connects to.

== External services ==

The "More plugins" link at the bottom of this plugin's settings (WooCommerce > Settings > Integration) lists the author's other plugins from a list included in this plugin; nothing is downloaded. When an administrator opens it, the browser shows those plugins' icons from WordPress.org (ps.w.org), as WordPress's own plugin installer does.

== Frequently Asked Questions ==

= Do I need a JD Logistics account? =

Yes: a JD FOP (fulfilment) account with stock in a JDL warehouse, and an application on JDL's open platform (iopen.jdl.com) authorised for it. The plugin uses your own contract and credentials; it does not sell logistics services or act as an intermediary.

= Does it work with HPOS? =

Yes. The plugin declares compatibility with High-Performance Order Storage and only reads and writes order data through the WooCommerce order API.

= How do I try it without a JDL account? =

On sites whose environment type is `local` or `development`, the plugin uses a simulated warehouse that accepts orders, makes up JDL order and tracking numbers and moves them along a fake timeline. You can turn it on elsewhere by adding `define( 'WFJDL_MOCK_API', true );` to `wp-config.php`. Never use it on a live store: simulated orders are not shipped.

= Does JD Logistics get access to my store? =

No. Many fulfilment connectors ask you for WooCommerce API keys or a shop manager account, which lets the logistics company read all your orders and customers. This plugin works the other way round: your store sends each order to the warehouse, and JD Logistics never gets credentials to your store.

= What data is sent to JD Logistics? =

Only what is needed to ship an order that goes to the warehouse: the recipient's name, address, phone and email, and the SKUs and quantities. It goes to JDL's US or EU gateway, whichever your account belongs to. Other orders, other customers and your order history are never sent. Nothing is sent when customers browse your store or check out.

== Changelog ==

= 0.1.3 =
* Pro: fixed a fatal error ("Class WC_Email not found") that could stop the Pro version from loading.
* On local and development sites, the settings screen and the connection test say when the simulated warehouse is in use and how to turn it off, and its warehouse and service lists are no longer kept after switching to the real API.
* The "More plugins" list is included in the plugin: nothing is downloaded from davefx.com any more.
* An order check that finds the same state again no longer adds an order note.
* The fulfiller assigned to each order line is no longer shown as item meta on the order screen.
* Pro: the batches panel shows only on products this plugin handles, with a Warehouse column when the batches are in more than one warehouse.
* Pro: the batch report names variations in plain text.

= 0.1.2 =
* When the store cancels or fully refunds an order already sent, the plugin asks JD Logistics to cancel it too.
* The site administrator gets an email when JD Logistics rejects an order (filter `wfjdl_failure_notice_recipient` to change or turn off the recipient).
* An unexpected error while sending an order no longer leaves it stuck: it is checked again like a connection error.
* Pro: one order that fails during the scheduled tracking sync no longer stops the others.
* Pro stock sync: an incomplete or malformed stock answer from JD Logistics stops the sync and changes nothing, instead of setting products to 0.
* Pro stock sync: orders cancelled at the warehouse while still open in the store count as pending; refunded units do not.
* Pro stock sync: the stock is moved by the difference, so a sale made while the sync runs is not given back; products are saved only when their batches change; only one run at a time, and a run that reads too slowly writes nothing.
* Stock rows that belong to another cargo owner on the same JD account are ignored.
* The styles of the "More plugins" list are loaded with wp_add_inline_style() instead of a <style> tag.

= 0.1.1 =
* Optional "Order reference prefix" setting: goes before the order number in the reference sent to the warehouse, so stores that share one warehouse account, or a reinstalled store numbering again, do not have orders rejected as duplicates.

= 0.1.0 =
* First release: settings, order flow, tracking, cancellation, privacy text, Spanish and Chinese (draft) translations.
* Wareferry family layer: one panel and one orders column for every fulfiller, conflict warnings, assistant to switch fulfillers.
