# Acceptance tests

Run these on a staging WordPress 6.5+ / WooCommerce 8.0+ install over HTTPS with a browser profile that has no `marketco_location` storage/cookie.

## 1. Yaba geolocation

1. Open the shop as a new visitor.
2. Click Allow Location in the prompt.
3. Allow browser location from coordinates near `6.5090, 3.3650`.
4. **Expected:** toast says `Great! We deliver to Yaba - ₦2,500`; add-to-cart is enabled; checkout fee label contains `Delivery - Axis 4 (Yaba) - ₦2,500`.

## 2. Lekki outside zone

1. Use a fresh browser profile and simulate coordinates near `6.4470, 3.5350`.
2. Click Allow Location.
3. **Expected:** the blocked notice is shown, add-to-cart buttons have class `marketco-add-to-cart-disabled`, checkout controls are hidden, and direct cart/checkout/add-to-cart requests are rejected server-side.

## 3. Gifting exception

1. Remain outside the zones.
2. Tick `This order is a gift for someone in your delivery area`.
3. Complete recipient name, phone, address, and select Festac.
4. **Expected:** add-to-cart and checkout are re-enabled; fee is `₦3,500`; placed order has `_marketco_is_gift = yes`, recipient meta, `_marketco_delivery_zone = Festac`, `_marketco_delivery_axis = Axis 6`, and `_marketco_delivery_fee = 3500.00`; admin order view shows the GIFT ORDER badge.

## 4. Live fee edit

1. In WooCommerce > Delivery Locations > Axis, edit Axis 4 fee from `2500` to `2800`.
2. With a Yaba delivery address/session, open cart and checkout.
3. **Expected:** fee is `₦2,800` with no code deployment.

## 5. New location appears immediately

1. In Locations, add `Lekki Phase 1` to Axis 6 with Lagos mainland coordinates and radius `2.5`.
2. Open any page containing `[marketco_delivery_selector]`, the widget/block, or the manual selector.
3. **Expected:** `Lekki Phase 1` is present under the Axis 6 optgroup immediately.

## 6. Disabled location

1. Deactivate the Yaba location.
2. Run geolocation near `6.5090, 3.3650`.
3. **Expected:** REST/AJAX response has `in_zone: false` and visitor state is marked outside.

## 7. Persistence

1. Select Yaba and refresh the page twice.
2. **Expected:** selector still shows Yaba, no geolocation prompt is displayed, and PHP/WooCommerce session plus localStorage/sessionStorage all contain the selection.

## 8. Permission denied / manual fallback

1. Use mobile Chrome, clear site data, open the shop, and deny location permission.
2. **Expected:** the prompt closes, manual selector opens, manual dropdown works, and the prompt does not return for 24 hours.

## 9. Manual selection UX

1. Open the shop with no saved location, deny location detection, and select Yaba from the manual selector.
2. **Expected:** no JavaScript console error, the `Choose your delivery area` banner closes immediately, add-to-cart is enabled, and the selection and hidden banner survive a refresh.

## 10. Persistent checkout details

1. Select Yaba, refresh twice, add any product to the cart, and open checkout.
2. **Expected:** the selector still shows Yaba, the checkout order review shows `Deliver to: Yaba (Axis 4) — Delivery fee: ₦2,500`, and the cart total includes the same delivery fee.

## 11. Add to cart after location selection

1. Open a cached shop/product page with no saved location, select any in-zone delivery area, then reload the page.
2. **Expected:** the button reads `Add to cart` (or the normal product label), is enabled, adds the product to the cart, and checkout is reachable.

## Server-side checks

* `woocommerce_add_to_cart_validation` returns false for outside visitors with no gift/pickup and adds an error notice.
* `woocommerce_checkout_process` and `woocommerce_after_checkout_validation` reject the same state.
* `woocommerce_cart_calculate_fees` always reads active axis fees from the database at request time.
* `wc_get_order( $order_id )->get_meta( '_marketco_is_gift' )` works with HPOS enabled.
