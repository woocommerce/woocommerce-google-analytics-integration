=== Google Analytics for WooCommerce ===
Contributors: woocommerce, automattic, claudiosanches, bor0, royho, laurendavissmith001, cshultz88, mmjones, tomalec, neosinner
Tags: woocommerce, google analytics
Requires at least: 7.0
Tested up to: 7.1
Stable tag: 2.5.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Provides integration between Google Analytics and WooCommerce.

== Description ==

This plugin provides the integration between Google Analytics and the WooCommerce plugin. You can link a referral to a purchase and add transaction information to your Google Analytics data. It supports Global Site Tag (GA4) and eCommerce event tracking.

Please visit the [documentation page for additional information](https://woocommerce.com/document/google-analytics-integration/).

Contributions are welcome via the [GitHub repository](https://github.com/woocommerce/woocommerce-google-analytics-integration).

== Installation ==

1. Download the plugin file to your computer and unzip it
2. Using an FTP program, or your hosting control panel, upload the unzipped plugin folder to your WordPress installation’s wp-content/plugins/ directory.
3. Activate the plugin from the Plugins menu within the WordPress admin.
4. Don't forget to enable e-commerce tracking in your Google Analytics account: [https://support.google.com/analytics/answer/1009612?hl=en](https://support.google.com/analytics/answer/1009612?hl=en)

Or use the automatic installation wizard through your admin panel, just search for this plugin's name.

== Frequently Asked Questions ==

= Where can I find the setting for this plugin? =

This plugin will add the settings to the Integration tab, found in the WooCommerce → Settings menu.

= I don't see the code on my site. Where is it? =

We purposefully don't track admin visits to the site. Log out of the site (or open a Google Chrome Incognito window) and check if the code is there for non-admins.

Also please make sure to enter your Google Analytics ID under WooCommerce → Settings → Integrations.

= My code is there. Why is it still not tracking sales?  =

Duplicate Google Analytics code causes a conflict in tracking. Remove any other Google Analytics plugins or code from your site to avoid duplication and conflicts in tracking.

== Screenshots ==

1. Google Analytics Integration Settings.

== Changelog ==

= 2.5.0 - 2026-12-02 =
* Add - Send the `view_cart` event when the cart page is viewed, with a setting to turn it off.
* Fix - Block checkout events no longer count Product Bundles, Composite Products or Mix and Match items twice in the event value.
* Fix - Keep cart events right after coupons and removals.
* Fix - Keep coupon and discounted cart values up to date in classic checkout shipping and payment events.
* Fix - Report `add_to_cart` from block product grid buttons only once the store accepts the add, so refused adds are no longer counted.
* Fix - Report decimal quantities (for example 0.5 kg) correctly in add to cart and remove from cart events.
* Fix - Send `add_to_cart` once, not twice, for a click on the "Add to cart" button of a block product grid.
* Fix - Send `add_to_cart` once, not twice, when "Redirect to the cart page after successful addition" is off.
* Fix - Send add_shipping_info on classic checkouts with one shipping method.
* Fix - Send the right product, price and quantity for repeated adds and page-read prices.
* Fix - Send the unit price, not the line total, as the item price in cart and checkout events, and send the coupon on classic checkout events.
* Fix - Stop sending the purchase event for failed and cancelled orders, so a later successful payment for the same order is still tracked.
* Fix - Trim spaces around the tracking ID.
* Update - Bump the minimum required WooCommerce version to 11.2 and the compatibility version to 11.3.

= 2.4.5 - 2026-11-24 =
* Fix - Keep cart events right after coupons and removals.
* Fix - Send `add_to_cart` once, not twice, for a click on the "Add to cart" button of a block product grid.
* Fix - Send add_shipping_info on classic checkouts with one shipping method.
* Fix - Send the right product, price and quantity for repeated adds and page-read prices.
* Fix - Trim spaces around the tracking ID.
* Update - Bump the minimum required WooCommerce version to 11.2 and the compatibility version to 11.3.

= 2.4.4 - 2026-10-20 =
* Dev - Add shared npm scripts, a pre-commit hook, Dependabot for GitHub Actions and a Node 24 pin.
* Dev - Declare GPL-3.0-or-later in package metadata to match the plugin header.
* Dev - Require yoast/phpunit-polyfills 1.1.5 or newer for PHP 8.5.
* Dev - Run the JavaScript unit tests in CI and update the README.
* Fix - Send `add_to_cart` once, not twice, when "Redirect to the cart page after successful addition" is off.
* Fix - Stop sending the purchase event for failed and cancelled orders, so a later successful payment for the same order is still tracked.

[See changelog for all versions](https://raw.githubusercontent.com/woocommerce/woocommerce-google-analytics-integration/trunk/changelog.txt).
