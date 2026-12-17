# Buyer Insights

Version 1.0.3

Review registered WooCommerce buyers, filter completed orders, compare top SKUs and export the current page to CSV.

## Requirements

WordPress 6.5 or later (tested up to 7.2.0), PHP 7.4 or later and active WooCommerce. The installed WooCommerce version may require a newer WordPress or PHP version. The report assumes simple products and one store currency. This is not for stores with variable products.

## Using the report

Activate the plugin and open **WooCommerce → Buyer Insights**. The menu, report, order requests and exports require `manage_woocommerce`.

1. Enter a display name, billing company or account email in **Company Name**. Partial matches work. The Customer Name column in the report and CSV uses only the company saved in the customer's current billing address. It stays blank if no company is saved.
2. Set optional dates and order totals. Both ends are inclusive. Click **Apply filters**.
3. Select a sortable heading to change the order. Buyers initially appear by descending lifetime value.
4. Use **Show orders** to load up to 25 orders at a time. Select an order number to open its WooCommerce editor. The report uses WooCommerce’s `get_order_number()` to show custom numbers from plugins such as WebToffee Sequential Order Number for WooCommerce. Edit links still use the internal order ID.
5. Select **Export Current View to CSV** to download the displayed buyer page. Apply any pending filter edits first.

## Sales tab

Open **WooCommerce → Buyer Insights → Sales**. Both tables start with the last 12 months through today. Choose two dates and select **Apply dates** to change both tables. The range includes both dates in store time and uses the creation date of each completed order linked to a registered buyer.

**Products** ranks products by units sold after itemized returns, with 25 rows per page. Published product names open the storefront in a new tab. Orders count once per product even when it appears on several lines. Best Month uses units sold, with the earliest calendar month winning ties.

**Best Months for Sales** includes all 12 calendar months, sorted by completed order count. Select **Top 5 days** under a month to see up to five days ranked by net sales. The reports combine matching months and days across years. Months without orders show zero totals.

Net sales use discounted product line totals before tax, excluding fees and shipping. Itemized refunds reduce sales on the original order date. Refunds without line items cannot be assigned to products and are excluded from these adjustments.

The products CSV covers every matching product across all pages. The months CSV contains the 12 monthly totals. Both exports use the applied dates, omit links and expandable rows, and refresh the data when downloaded.

## Reading the buyer numbers

| Metric | Calculation |
| --- | --- |
| Last order | Most recent qualifying order date in the store time zone (MM/DD/YY) |
| Lifetime value | Sum of matching completed order totals, without separate refund adjustments |
| Order count | Number of matching completed orders linked to an existing account |
| Average order value | Lifetime value divided by order count |
| Purchased Products | Up to three products ranked by units purchased |
| Top SKUs | Up to three current, nonempty SKUs ranked by units |
| Peak month | Calendar month with the most units per SKU across years in UTC. The earliest month wins ties. |

Lifetime value, average order value and expanded order totals use the store currency symbol, such as $12.34 for USD. The CSV uses the same format as the buyer table. Enter filter amounts as numbers without the symbol.

Order numbers open the WooCommerce editor in a new tab. Completed orders show dates as MM/DD/YY in store time. Select a SKU in Top 3 SKUs, Peak Month or SKU × Quantity to open the published storefront product in a new tab. Unpublished products have no link. Changing a catalog SKU affects historical summaries. A missing SKU falls back to the order item name in the expanded view. Reset filters for lifetime figures.

## Implementation and privacy

- `buyer-insights.php` registers the admin page, selects HPOS or legacy storage, aggregates orders in SQL and handles authenticated AJAX and CSV requests.
- `sales.php` aggregates product and calendar sales, renders the Sales tab and handles its two exports.
- `admin.js` loads order details on demand and manages row expansion and paging.
- `admin.css` styles the report and its scrollable table.
- `readme.txt` contains the WordPress directory metadata and changelog.

The report reads current order data directly without creating reporting tables or storing copies of customer records. The browser holds a signed copy of the current 25-row page for export. CSV files contain personal data. Keep downloads private and remember that search terms may appear in browser history and server logs.

## Changelog

### 1.0.3

* Add a Sales tab with a shared date range that defaults to the last 12 months.
* Rank products by units sold and show linked names, SKUs, net sales, order counts and best months.
* Rank all 12 months by completed orders and expand each month to see its five highest net sales days.
* Export products and monthly totals to separate plain-text CSV files.

### 1.0.2

* Show only the top three purchased products in the report and CSV, with no count of additional products.
* Open completed order numbers in a new tab and show order dates as MM/DD/YY in store time.
* Link SKUs in Top 3 SKUs, Peak Month and SKU × Quantity to published product pages in new tabs. CSV values remain plain text.

### 1.0.1

* Show and sort by the saved billing company in Customer Name. Leave it blank when missing. Display names and emails remain searchable.
* Show Last Order Date as MM/DD/YY and keep the time in expanded orders.
* Display custom WooCommerce order numbers, including WebToffee sequential numbers, while keeping edit links tied to the original order.
* Use the store currency symbol for monetary values and filter labels.
* Update report headings and match the CSV to the displayed company, date and currency formats.

### 1.0.0

Initial release with buyer metrics, filters, SKU insights, expandable orders and CSV export.

## Release checks

Run Plugin Check with WooCommerce active. On a staging store, verify both storage modes, guest exclusion, date boundaries, order totals, sorting, pagination and access restrictions. Compare a filtered CSV against the visible rows.
