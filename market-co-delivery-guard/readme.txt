=== Market & Co - Delivery Guard ===
Contributors: Market & Co
Tags: woocommerce, delivery, lagos, geolocation, gifting
Requires at least: 6.5
Tested up to: 6.5
Requires PHP: 8.1
WC requires at least: 8.0
Stable tag: 1.0.7
License: GPLv2 or later

Location-based delivery guard, delivery fees, and gift orders for Market & Co in Lagos.

== Description ==

Market & Co - Delivery Guard solves the Lagos mainland delivery problem that WooCommerce shipping zones cannot handle. It seeds six editable delivery axes with approximate GPS coordinates, detects the nearest active location with Haversine distance, blocks orders outside delivery areas, and allows gift orders to recipient addresses inside delivery areas.

Features:

* Six seeded axes and all Lagos mainland locations from the project brief.
* Editable axis fees, location coordinates, radii, active flags, and bulk actions.
* Geolocation prompt with REST/AJAX fallback and 24-hour suppression after a negative result.
* Add-to-cart and checkout enforcement on the server for simple and variable products.
* Dynamic delivery fee from the database, including recipient fees for gift orders.
* Gift order meta saved with HPOS-compatible order methods and shown in WooCommerce admin.
* Selector as a widget, Gutenberg block, shortcode, and optional theme header hook.
* HTTPS admin warning, no-cache headers on cart/checkout, signed location cookie, and uninstall cleanup with confirmation.
* Visual Banner Styles tab with color pickers, typography controls, button styles, positioning, custom banner text, and a live preview saved as a generated stylesheet.

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/` or install the ZIP via Plugins > Add New.
2. Activate the plugin with WooCommerce 8.0+ active.
3. Go to WooCommerce > Delivery Locations and review the seeded axes and locations.
4. Place `[marketco_delivery_selector]` in a page, use the widget/block, or enable the theme header hook setting.
5. Confirm the site uses HTTPS and run the tests below.

See `INSTALL.md` for the short install guide and `tests/acceptance.md` for the full acceptance checklist.

== Testing ==

1. In Yaba, click Allow Location. Expected: Yaba is detected, add-to-cart works, checkout fee is ₦2,500.
2. In Lekki, click Allow Location. Expected: order buttons are disabled, checkout is hidden, blocked message is shown.
3. As an outside visitor, enable gifting and select Festac as recipient. Expected: ordering is allowed and the fee is ₦3,500.
4. Edit Axis 4 fee to ₦2,800. Expected: checkout fee becomes ₦2,800 without code changes.
5. Add Lekki Phase 1 to Axis 6. Expected: it appears in every delivery selector immediately.
6. Disable Yaba. Expected: GPS in Yaba returns outside zones.
7. Refresh the page. Expected: location persists and the prompt does not reappear.
8. Deny GPS on mobile Chrome. Expected: manual dropdown still works and the prompt does not loop.

== Changelog ==

= 1.0.6 =
* Added dismiss buttons to the allow-location prompt and the outside-delivery notice so visitors can keep browsing. Add-to-cart remains blocked until a valid delivery location or exception is selected.

= 1.0.5 =
* Added more padding and spacing around the checkout delivery summary.

= 1.0.4 =
* Changed the checkout delivery summary background to white.

= 1.0.3 =
* Restored the Add to cart label as soon as a delivery location is available instead of leaving a stale Select Delivery Location label on cached pages.

= 1.0.2 =
* Kept the selected location and its fee attached to the visitor after refresh, even when a stale session or failed state request is present.
* Added a delivery location and fee summary to the WooCommerce checkout order review.

= 1.0.1 =
* Fixed the JavaScript error after choosing a delivery area manually.
* Hide the delivery area banner as soon as a location is saved and keep it hidden on later visits.
* Made saved location state restore deterministic after a visitor cache refresh.

= 1.0.0 =
* Initial production release.
