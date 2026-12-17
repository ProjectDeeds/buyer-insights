=== Buyer Insights ===
Contributors: Ben Dishler, CBT Hospitality Supplies
Author URI: https://bendishler.com
Tags: woocommerce, reporting
Requires at least: 6.5
Tested up to: 7.2.0
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Review registered WooCommerce buyers, filter completed orders, compare top SKUs and export the current page to CSV.

== Description ==

Buyer Insights adds a report under WooCommerce for users with the manage_woocommerce capability. Buyers appear in descending order of lifetime value by default.

* Search by display name, account email or billing company.
* Filter by order date and individual order total.
* Sort by billing company, last order date, lifetime value, order count or average order value.
* Compare the top three products by units purchased, the three leading SKUs and their peak months.
* Expand a buyer to view completed orders with dates, totals and quantities. Order numbers open the editor in a new tab.
* Select a SKU to open its published storefront product page in a new tab.
* Export the visible buyer rows, excluding order details.

The Sales tab ranks products by units sold and months by completed order count. Select Top 5 days under a month to see the days with the highest net sales. Both tables default to the last 12 months and share an inclusive date range in store time. Matching calendar months and days are combined across years.

Net sales use discounted product totals less itemized refunds on the original order date. Shipping, fees, taxes and refunds without product lines are excluded.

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

= What do the Sales exports contain? =

The products CSV includes all matching products across all pages. The months CSV includes all 12 monthly totals. Both use the applied date range and omit links and day breakdowns.

= What does the Buyers CSV contain? =

The CSV includes the current page of up to 25 buyers in the displayed order. Customer Name shows only the company saved in the customer's billing address and stays blank if it is missing. Store exports securely.

== Changelog ==

= 1.0.3 =
* Add a Sales tab with a shared date range that defaults to the last 12 months.
* Rank products by units sold and show linked names, SKUs, net sales, order counts and best months.
* Rank all 12 months by completed orders and expand each month to see its five highest net sales days.
* Export products and monthly totals to separate plain-text CSV files.

= 1.0.2 =
* Show only the top three purchased products in the report and CSV, with no count of additional products.
* Open completed order numbers in a new tab and show order dates as MM/DD/YY in store time.
* Link SKUs in Top 3 SKUs, Peak Month and SKU × Quantity to published product pages in new tabs. CSV values remain plain text.

= 1.0.1 =
* Show and sort by the saved billing company in Customer Name. Leave it blank when missing. Display names and emails remain searchable.
* Show Last Order Date as MM/DD/YY and keep the time in expanded orders.
* Display custom WooCommerce order numbers, including WebToffee sequential numbers, while keeping edit links tied to the original order.
* Use the store currency symbol for monetary values and filter labels.
* Update report headings and match the CSV to the displayed company, date and currency formats.

= 1.0.0 =
* Initial release with buyer metrics, filters, SKU insights, expandable orders and CSV export.
