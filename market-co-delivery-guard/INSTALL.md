# Installation

1. Upload the `market-co-delivery-guard` folder to `wp-content/plugins/` (or install the ZIP from Plugins > Add New).
2. Activate `Market & Co - Delivery Guard` and make sure WooCommerce 8.0+ is active.
3. Visit WooCommerce > Delivery Locations to confirm the 6 axes and all seeded Lagos locations are present.
4. Add the selector with `[marketco_delivery_selector]`, the `Market & Co - Delivery Location` widget/block, or enable the header hook setting for themes that declare `add_theme_support( 'marketco_header_location' )`.
5. Open Settings in the plugin page, confirm HTTPS is active, then test the 8 acceptance cases in `tests/acceptance.md`.

# Notes

- Geolocation requires HTTPS.
- The plugin writes visitor location to localStorage, sessionStorage, PHP session, WooCommerce session, and a signed cookie.
- On cart and checkout the plugin defines `DONOTCACHEPAGE` and sends WooCommerce no-cache headers.
- Data cleanup on uninstall must be confirmed in Settings before `uninstall.php` removes options and tables.
