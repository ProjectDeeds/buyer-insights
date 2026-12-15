# Buyer Insights

Version 1.0.0

Review registered WooCommerce buyers, filter completed orders, compare top SKUs and export the current page to CSV.

## Requirements

WordPress 6.5 or later (tested up to 7.2.0), PHP 7.4 or later and active WooCommerce. The installed WooCommerce version may require a newer WordPress or PHP version. The report assumes simple products and one store currency. This is not for stores with variable products.

## Using the report

Activate the plugin and open **WooCommerce → Buyer Insights**. The menu, report, order requests and exports require `manage_woocommerce`.

1. Enter a display name, billing company or account email in **Company Name**. Partial matches work.
2. Set optional dates and order totals. Both ends are inclusive. Click **Apply filters**.
3. Select a sortable heading to change the order. Buyers initially appear by descending lifetime value.
4. Use **Show orders** to load up to 25 orders at a time. Select an order ID to open its WooCommerce editor.
5. Select **Export Current View to CSV** to download the displayed buyer page. Apply any pending filter edits first.

## Reading the numbers

| Metric | Calculation |
| --- | --- |
| Last order | Most recent qualifying order creation time in the store time zone |
| Lifetime value | Sum of matching completed order totals, without separate refund adjustments |
| Order count | Number of matching completed orders linked to an existing account |
| Average order value | Lifetime value divided by order count |
| Products | Three leading products by units and a count of additional products |
| Top SKUs | Up to three current, nonempty SKUs ranked by units |
| Peak month | Calendar month with the most units per SKU across years in UTC. The earliest month wins ties. |

Changing a catalog SKU affects historical summaries. A missing SKU falls back to the order item name in the expanded view. Reset filters for lifetime figures.

## Implementation and privacy

- `buyer-insights.php` registers the admin page, selects HPOS or legacy storage, aggregates orders in SQL and handles authenticated AJAX and CSV requests.
- `admin.js` loads order details on demand and manages row expansion and paging.
- `admin.css` styles the report and its scrollable table.
- `readme.txt` contains the WordPress directory metadata and changelog.

The report reads current order data directly without creating reporting tables or storing copies of customer records. The browser holds a signed copy of the current 25-row page for export. CSV files contain personal data. Keep downloads private and remember that search terms may appear in browser history and server logs.

## Release checks

Run Plugin Check with WooCommerce active. On a staging store, verify both storage modes, guest exclusion, date boundaries, order totals, sorting, pagination and access restrictions. Compare a filtered CSV against the visible rows.
