=== Buyer Insights ===
Contributors: Ben Dishler, CBT Hospitality Supplies
Author URI: https://bendishler.com
Tags: woocommerce, reporting
Requires at least: 6.5
Tested up to: 7.2.0
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Review registered WooCommerce buyers, filter completed orders, compare top SKUs and export the current page to CSV.

== Description ==

Buyer Insights adds a report under WooCommerce for users with the manage_woocommerce capability. Buyers appear in descending order of lifetime value by default.

* Search by display name, account email or billing company.
* Filter by order date and individual order total.
* Sort by buyer name, last order date, lifetime value, order count or average order value.
* Compare product summaries, the three leading SKUs and their peak months.
* Expand a buyer to view completed orders with edit links, totals and quantities.
* Export the visible buyer rows, excluding order details.

The plugin supports High-Performance Order Storage (HPOS) and legacy order storage. It is designed for simple products and single-currency stores.

Developed by [Ben Dishler - CBT Hospitality Supplies](https://bendishler.com).

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin ZIP under Plugins > Add Plugin > Upload Plugin.
3. Activate Buyer Insights.
4. Open WooCommerce > Buyer Insights.

== Frequently Asked Questions ==

= Which orders count? =

Only completed orders linked to existing WordPress accounts count. Guest orders are excluded. Date filters use order creation dates in the store time zone, including both selected dates.

= How do filters affect lifetime value? =

Lifetime value sums matching order totals. Average order value divides that sum by the matching order count. Reset the filters for all-time figures.

= How are SKUs ranked? =

The report ranks current SKUs by units purchased. Peak month combines units across years in UTC. Ties go to the earliest calendar month. Products without a SKU still appear in order details.

= What does the CSV contain? =

The CSV includes the current page of up to 25 buyers in the displayed order. It contains personal data, including buyer names and email addresses. Store exports securely.

== Changelog ==

= 1.0.0 =
* Initial release with buyer metrics, filters, SKU insights, expandable orders and CSV export.
