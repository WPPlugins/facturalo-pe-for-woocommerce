=== Facturalo.pe for WooCommerce ===
Contributors: facturalo
Tags: sunat, peru, electronic invoicing, invoice, boleta
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Issue Peruvian SUNAT electronic invoices and receipts (boleta and factura) from your WooCommerce store, automatically when an order is completed.

== Description ==

**Facturalo.pe for WooCommerce** connects your WooCommerce store with SUNAT (Peru) to issue
**electronic invoices (factura) and receipts (boleta)** automatically. When an order reaches
the status you choose (Completed by default), the plugin builds the document from the order
data and sends it to **Facturalo.pe**, which files it with SUNAT. SUNAT's response (accepted
or rejected) and the PDF and XML links are stored on the order.

It is designed for Peruvian online stores that use WooCommerce and need **SUNAT electronic
invoicing** without manual work: the customer chooses receipt or invoice at checkout, enters
their DNI or RUC, pays, and receives the document by e-mail.

You need a Facturalo.pe account and an API key. Get one at
[https://facturalo.pe](https://facturalo.pe). All the plugin features are included. Test (demo)
documents work with any Facturalo.pe plan. To issue live documents, the Facturalo.pe service
requires a paid plan (monthly, annual, or pay-per-use API with prepaid balance); the Free plan
does not include WooCommerce.

= What this plugin does =

* **Automatic emission** of a boleta (with DNI) or a factura (with RUC) when an order reaches
  the trigger status.
* **Checkout fields** (WooCommerce Checkout block): the customer chooses the document type and
  enters their DNI or RUC; for a factura, also the business name and fiscal address. With
  on-screen validation (DNI = 8 digits, RUC = 11 digits).
* **Test (demo) and Live environments**, each with its own API key and its own document series.
* **Per-series, per-environment correlativo counter**, kept inside WordPress.
* **"Facturalo.pe" admin screen**: list of issued documents, their SUNAT status, a "Check
  status" action, and per-order status with an "Issue now" button to retry.
* **"Download document (PDF)" link** in My Account (orders list and order detail) and in the
  customer order e-mails.
* Compatible with WooCommerce **High-Performance Order Storage (HPOS)**.

= Who is it for =

WooCommerce stores in Peru that issue electronic documents to SUNAT: e-commerce selling
physical or digital products, services, or subscriptions. If you already use Facturalo.pe for
your invoicing, this plugin automates emission from WooCommerce.

= Languages =

The plugin is available in English and Spanish (Spain and Peru). It follows the language of
your WordPress site.

== External services ==

This plugin relies on the Facturalo.pe API to issue electronic documents and file them with
SUNAT, the Peruvian tax authority. It needs a Facturalo.pe account. The API address is
https://api.facturalo.pe unless you change it in the settings.

* **When a document is issued** (automatically, if you enabled automatic emission, or when you
  click "Issue now" on an order): the plugin sends your API key; the customer's document type
  and number, name or business name, address and e-mail; the order number, items (SKU,
  description, quantity, price and tax type) and shipping; and the currency, date, series,
  document number, tax settings and whether to e-mail the customer. It also says that the
  request comes from WooCommerce. If "E-mail the PDF to the customer" is on, Facturalo.pe
  e-mails the document to the customer.
* **When you click "Check status"**: it sends your API key and the document ID.
* **When you open the settings with an API key saved for the current environment**: it downloads
  the public SUNAT catalogs, at most once every 12 hours if the download works. No API key or
  customer data is sent.
* **When someone opens a PDF, XML or CDR link**: their browser connects to the address of that
  file, provided by Facturalo.pe.

Nothing is sent to Facturalo.pe until you save an API key.

The service is provided by Facturalo.pe (https://facturalo.pe):
[terms of service](https://facturalo.pe/terminos), [privacy policy](https://facturalo.pe/privacidad).

== Source code ==

The checkout block in `build/` is compiled from the source in `src/`, included in this plugin.
To build it, use Node.js 20 or later and run this in the plugin folder:

`npm ci`
`npm run build`

`assets/js/order-metabox.js` is not compiled or minified.

== Installation ==

1. Install and activate WooCommerce, and use the WooCommerce Checkout **block** on your
   checkout page.
2. In **Plugins > Add New**, search for "Facturalo.pe for WooCommerce" and click
   **Install Now**.
3. Activate **Facturalo.pe for WooCommerce**.
4. Go to **WooCommerce > Facturalo.pe > Settings**.
5. Choose the environment, enter your API key (`sk_test_...` for demo, `sk_live_...` for
   production), set the boleta and factura series, pick the trigger status and enable
   automatic emission.


The "Document information" fields appear in the Checkout block, right before the payment
methods. The plugin does not edit your Checkout page.

== Frequently Asked Questions ==

= Do I need a Facturalo.pe account? =

Yes. This plugin is only the connector; the electronic documents are issued by Facturalo.pe
to SUNAT. Create an account and get an API key at https://facturalo.pe.

= Does it issue both boleta and factura? =

Yes. The customer chooses at checkout: a boleta requires a DNI, and a factura requires a RUC,
business name and fiscal address. Orders without this data, such as those created by hand in
the admin, are issued as a boleta without a customer document.

= Which series should I use? =

Use a series that only WooCommerce issues (for example F900 / B900). The plugin keeps its own
correlativo counter; if another system issues on the same series, SUNAT will reject the
duplicated correlativos.

= What happens if emission fails? =

The order gets a note with the error, the status is marked as "error", and an "Issue now"
button appears to retry after fixing the data. The exact payload and response are shown under
"Technical detail" on the order.

= Does the customer need an account to download the document? =

No. The Facturalo.pe PDF URL is public; the link is shown on the order and in the e-mail.

= Does it work with the classic (shortcode) checkout? =

No. The boleta and factura fields only appear in the WooCommerce Checkout **block**. Orders from
the classic checkout don't have this data and are issued as a boleta without a customer document.

= Which languages are included? =

English and Spanish (Spain and Peru).

= How do I turn on the log? =

It is off by default. Add `define( 'FACTURALO_WC_DEBUG', true );` to `wp-config.php` and see
**WooCommerce > Status > Logs**. It only records the type of request and its result, never API
keys or customer data.

= Is it free? =

The plugin is free and open source (GPL), with no locked features. Facturalo.pe is a separate
service: test documents work with any plan, and live documents require a paid plan, including
the pay-per-use API plan. The Free plan does not include WooCommerce. See https://facturalo.pe/precios.

== Screenshots ==

1. Checkout: the customer chooses boleta or factura and enters the DNI or RUC.
2. Plugin settings: environment, API keys, series and defaults.
3. Admin list of issued documents with their SUNAT status.
4. Facturalo.pe status on the order, with a button to retry.

== Changelog ==

= 1.0.7 =
* Restaurants and hotels: the IGV rate now follows the year of issue (10.5% in 2026, 15% in 2027, 18% from 2028). Stores on the old 10.5% option move to it automatically.

= 1.0.6 =
* Security: the API URL only accepts https://. Any other value falls back to https://api.facturalo.pe.
* Translations are no longer bundled; they are delivered by translate.wordpress.org.

= 1.0.5 =
* Privacy: the debug log no longer stores customer data. It is off by default and uses the WooCommerce logs. The old api.log file is deleted.
* Fixed: customers could not place an order when the billing address was the same as the shipping address, because the DNI/RUC fields were hidden. They now appear right before the payment methods.
* The plugin no longer edits the Checkout page.
* The SUNAT catalogs are only downloaded after you save an API key.
* Fixed the Settings link in the plugins list.
* Fixed the list of documents in stores without HPOS: it showed every order.
* English and Spanish: translated the texts that were only in one language.
* Requires WordPress 6.8 or later.
* Includes the source code of the checkout block and how to build it.

= 1.0.4 =
* IGV now uses the rate set for your company in Facturalo.pe by default (18% unless you change it).
* The special rate for restaurants and hotels is now 10.5% (2026). The old 10% option was removed: stores using it move to 10.5%.

= 1.0.3 =
* Tested with WordPress 7.1 and WooCommerce 11.3.
* The checkout block now loads React from WordPress instead of bundling its own copy (ready for React 19).
* Declares WooCommerce as a required plugin.
* The storefront checkout no longer loads the block editor scripts (lighter page, no console errors for guests).

= 1.0.2 =
* The document is now issued before WooCommerce sends the order status email, so the "order complete" email includes the PDF download link.

= 1.0.1 =
* Identifies requests as coming from WooCommerce so the Facturalo.pe console can show where each document was issued.

= 1.0.0 =
* Initial release: automatic emission of SUNAT boletas and facturas from WooCommerce through the Facturalo.pe API v3.

== Upgrade Notice ==

= 1.0.7 =
Restaurants and hotels: required before 1 January 2027. SUNAT rejects 10.5% from that date; the plugin now sends 15% in 2027.

= 1.0.6 =
Security: the API URL only accepts https://.

= 1.0.5 =
Important: fixes the checkout when billing and shipping addresses are the same. The debug log no longer stores customer data. Requires WordPress 6.8 or later.

= 1.0.4 =
Restaurants and hotels: the 10% IGV rate ended in 2025 and is now 10.5%. Other stores use the rate set for their company in Facturalo.pe.

= 1.0.3 =
Compatibility update for WordPress 7.1 and WooCommerce 11.3. Requires WordPress 6.6 or later.

= 1.0.1 =
Minor update: no configuration changes needed.

= 1.0.0 =
Initial release.
