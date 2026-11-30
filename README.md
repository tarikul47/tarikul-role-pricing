# Role Pricing & Checkout Fields (WooCommerce)

Percentage price rules per user role, plus conditional checkout fields that are saved to the order and shown in the admin order screen and in order emails.

Version 0.1.0 - by Tarikul Islam.

## Features
- WooCommerce > Role Pricing: a percentage discount (0-90%) per user role. Needs `manage_woocommerce`; values are sanitized and checked against real roles.
- Price filters for simple and variation products. If a user has several roles, the best discount applies. The variation price cache is role-aware. Normal prices are kept on admin screens (for example when editing orders).
- Checkout fields: "I am buying for a company" checkbox, a "Company VAT / Tax ID" field that is shown and required only when the box is ticked (JavaScript toggle for UX, **server-side** validation for the rule), and a "Preferred delivery window" select.
- Values are saved with the WooCommerce order CRUD API (HPOS compatibility declared) and shown, escaped, on the admin order screen and in HTML and plain-text order emails.

## Install
1. WordPress with WooCommerce active, using the classic (shortcode) checkout.
2. Copy the `tarikul-role-pricing` folder to `wp-content/plugins/` (or upload the zip) and activate.
3. WooCommerce > Role Pricing: set a percentage for a role, for example Customer 20%.

## Limitations
- Classic (shortcode) checkout only; the Checkout block needs different APIs and is not covered.
- Discounts change the price returned by `get_price`; sale-price display, tax display, and caching plugins are not specially handled. Exclude cart, checkout and account pages (and logged-in users) from page caching.
- No per-product or per-category rules, no tiered quantity pricing.
- The VAT / Tax ID is only checked for format, not against an external service.
- No automated tests yet.
