<?php
/**
 * Product and calendar sales reports.
 *
 * @package Buyer_Insights
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Utilities\OrderUtil;

add_action( 'admin_post_buyer_insights_sales_csv', 'buyer_insights_sales_csv' );

function buyer_insights_sales_url( $args = array() ) {
	return add_query_arg(
		$args + array(
			'page'     => 'buyer-insights',
			'tab'      => 'sales',
			'_wpnonce' => wp_create_nonce( 'buyer_insights_view' ),
		),
		admin_url( 'admin.php' )
	);
}

function buyer_insights_tabs( $active ) {
	$tabs = array(
		'buyers' => array( 'Buyers', admin_url( 'admin.php?page=buyer-insights' ) ),
		'sales'  => array( 'Sales', buyer_insights_sales_url() ),
	);
	echo '<nav class="nav-tab-wrapper" aria-label="Buyer Insights reports">';
	foreach ( $tabs as $key => $tab ) {
		$current = $active === $key;
		printf(
			'<a class="%s" aria-current="%s" href="%s">%s</a>',
			esc_attr( $current ? 'nav-tab nav-tab-active' : 'nav-tab' ),
			$current ? 'page' : 'false',
			esc_url( $tab[1] ),
			esc_html( $tab[0] )
		);
	}
	echo '</nav>';
}

function buyer_insights_sales_dates( $source ) {
	$dates = array_intersect_key( $source, array_flip( array( 'start', 'end' ) ) );
	if ( ! $dates ) {
		$today = current_datetime();
		$dates = array(
			'start' => $today->modify( '-1 year +1 day' )->format( 'Y-m-d' ),
			'end'   => $today->format( 'Y-m-d' ),
		);
	}
	$f = buyer_insights_filters( $dates );
	if ( ! $f['start'] || ! $f['end'] || $f['start'] < '1000-01-01' || $f['end'] > '9999-12-30' ) {
		wp_die( 'Choose both a start date and an end date.', '', 400 );
	}
	return $f;
}

/** Apply store offsets at each DST boundary without requiring MySQL time zone tables. */
function buyer_insights_local_date_sql( $f, &$args ) {
	$zone   = wp_timezone();
	$start  = new DateTimeImmutable( $f['start'], $zone );
	$end    = new DateTimeImmutable( $f['end'], $zone );
	$shifts = $zone->getTransitions( $start->getTimestamp(), $end->modify( '+1 day' )->getTimestamp() );
	$offset = $start->getOffset();
	if ( ! $shifts || count( $shifts ) < 2 ) {
		$args[] = $offset;
		return 'DATE_ADD(r.placed, INTERVAL %d SECOND)';
	}
	$sql = 'CASE';
	foreach ( array_slice( $shifts, 1 ) as $shift ) {
		$sql   .= ' WHEN r.placed < %s THEN DATE_ADD(r.placed, INTERVAL %d SECOND)';
		$args[] = gmdate( 'Y-m-d H:i:s', $shift['ts'] );
		$args[] = $offset;
		$offset = $shift['offset'];
	}
	$args[] = $offset;
	return $sql . ' ELSE DATE_ADD(r.placed, INTERVAL %d SECOND) END';
}

/** Group refunds by original order item before joining to avoid duplicating sales. */
function buyer_insights_sales_rows( $f, $products ) {
	global $wpdb;
	list( $scope, $args ) = buyer_insights_scope( $f );
	$items                = $wpdb->prefix . 'woocommerce_order_items';
	$meta                 = $wpdb->prefix . 'woocommerce_order_itemmeta';
	$refunds              = OrderUtil::custom_orders_table_usage_is_enabled()
		? "SELECT id AS refund_id,parent_order_id AS original_id FROM {$wpdb->prefix}wc_orders WHERE type='shop_order_refund' AND status <> 'trash'"
		: "SELECT ID AS refund_id,post_parent AS original_id FROM {$wpdb->posts} WHERE post_type='shop_order_refund' AND post_status <> 'trash'";
	$date_args            = array();
	$local                = buyer_insights_local_date_sql( $f, $date_args );
	$fields               = "SUBSTR($local,6,5) AS period_key";
	$group                = 'period_key';
	$join                 = '';
	$where                = '';
	if ( $products ) {
		$fields = "SUBSTR($local,6,2) AS period_key, pid.meta_value AS product_id,
			(SELECT sku.meta_value FROM {$wpdb->postmeta} sku
				WHERE sku.post_id=CAST(pid.meta_value AS UNSIGNED) AND sku.meta_key='_sku'
				ORDER BY sku.meta_id LIMIT 1) AS product_sku,
			MAX(COALESCE(NULLIF(prod.post_title,''),i.order_item_name)) AS product_name,
			SUM(CAST(q.meta_value AS DECIMAL(26,8)) + COALESCE(adj.units,0)) AS units";
		$group .= ', pid.meta_value';
		$join   = "JOIN $meta pid ON pid.order_item_id=i.order_item_id AND pid.meta_key='_product_id'
			JOIN $meta q ON q.order_item_id=i.order_item_id AND q.meta_key='_qty'
			LEFT JOIN {$wpdb->posts} prod ON prod.ID=CAST(pid.meta_value AS UNSIGNED) AND prod.post_type='product'";
		$where  = 'WHERE CAST(pid.meta_value AS UNSIGNED)>0';
	}
	return buyer_insights_query(
		"SELECT $fields, COUNT(DISTINCT r.oid) AS sales_count,
			SUM(COALESCE(CAST(t.meta_value AS DECIMAL(26,8)),0) + COALESCE(adj.net,0)) AS net
		FROM ($scope) r
		LEFT JOIN $items i ON i.order_id=r.oid AND i.order_item_type='line_item'
		$join
		LEFT JOIN $meta t ON t.order_item_id=i.order_item_id AND t.meta_key='_line_total'
		LEFT JOIN (
			SELECT rf.original_id, CAST(ref.meta_value AS UNSIGNED) AS original_item,
				SUM(CAST(rt.meta_value AS DECIMAL(26,8))) AS net,
				SUM(CAST(rq.meta_value AS DECIMAL(26,8))) AS units
			FROM ($refunds) rf
			JOIN $items ri ON ri.order_id=rf.refund_id AND ri.order_item_type='line_item'
			JOIN $meta ref ON ref.order_item_id=ri.order_item_id AND ref.meta_key='_refunded_item_id'
			LEFT JOIN $meta rt ON rt.order_item_id=ri.order_item_id AND rt.meta_key='_line_total'
			LEFT JOIN $meta rq ON rq.order_item_id=ri.order_item_id AND rq.meta_key='_qty'
			GROUP BY rf.original_id,CAST(ref.meta_value AS UNSIGNED)
		) adj ON adj.original_id=r.oid AND adj.original_item=i.order_item_id
		$where GROUP BY $group ORDER BY period_key",
		array_merge( $date_args, $args )
	);
}

function buyer_insights_month_name( $number ) {
	global $wp_locale;
	return $wp_locale->get_month( $number );
}

function buyer_insights_sales_products( $f ) {
	$products = array();
	foreach ( buyer_insights_sales_rows( $f, true ) as $row ) {
		$id = (int) $row['product_id'];
		if ( ! isset( $products[ $id ] ) ) {
			$products[ $id ] = array(
				'product_id' => $id,
				'code'       => (string) $row['product_sku'],
				'name'       => $row['product_name'],
				'units'      => 0,
				'net'        => 0,
				'orders'     => 0,
				'peak'       => '',
				'best'       => -INF,
			);
		}
		$product            = &$products[ $id ];
		$product['units']  += (float) $row['units'];
		$product['net']    += (float) $row['net'];
		$product['orders'] += (int) $row['sales_count'];
		if ( $row['units'] > $product['best'] ) {
			$product['best'] = (float) $row['units'];
			$product['peak'] = buyer_insights_month_name( $row['period_key'] );
		}
		unset( $product );
	}
	usort(
		$products,
		static function ( $a, $b ) {
			$rank = $b['units'] <=> $a['units'];
			return $rank ? $rank : $a['product_id'] <=> $b['product_id'];
		}
	);
	return $products;
}

function buyer_insights_sales_months( $f ) {
	$months = array();
	for ( $n = 1; $n <= 12; ++$n ) {
		$months[ $n ] = array(
			'name'  => buyer_insights_month_name( $n ),
			'count' => 0,
			'net'   => 0,
			'days'  => array(),
		);
	}
	foreach ( buyer_insights_sales_rows( $f, false ) as $row ) {
		list( $month, $day )              = array_map( 'intval', explode( '-', $row['period_key'] ) );
		$months[ $month ]['count']       += (int) $row['sales_count'];
		$months[ $month ]['net']         += (float) $row['net'];
		$months[ $month ]['days'][ $day ] = (float) $row['net'];
	}
	foreach ( $months as $n => $month ) {
		arsort( $month['days'], SORT_NUMERIC );
		$months[ $n ]['days'] = array_slice( $month['days'], 0, 5, true );
	}
	array_multisort( array_column( $months, 'count' ), SORT_DESC, array_keys( $months ), SORT_ASC, $months );
	return $months;
}

function buyer_insights_sales_headers( $type ) {
	return 'products' === $type
		? array( 'SKU', 'Product Name', 'Items Sold', 'Net Sales', 'Orders', 'Best Month' )
		: array( 'Month', 'Total Completed Sales', 'Net Total' );
}

function buyer_insights_sales_cells( $row, $type ) {
	if ( 'products' === $type ) {
		return array(
			$row['code'],
			$row['name'],
			$row['units'],
			buyer_insights_money( $row['net'] ),
			$row['orders'],
			$row['peak'],
		);
	}
	return array( $row['name'], $row['count'], buyer_insights_money( $row['net'] ) );
}

function buyer_insights_sales_export_rows( $rows, $type ) {
	yield buyer_insights_sales_headers( $type );
	foreach ( $rows as $row ) {
		$cells = buyer_insights_sales_cells( $row, $type );
		foreach ( $cells as $index => $value ) {
			$cells[ $index ] = wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		yield $cells;
	}
}

function buyer_insights_sales_csv() {
	buyer_insights_guard();
	check_admin_referer( 'buyer_insights_sales_csv' );
	$type = buyer_insights_input( $_POST, 'report' );
	if ( ! in_array( $type, array( 'products', 'months' ), true ) ) {
		wp_die( 'Invalid report.', '', 400 );
	}
	$f    = buyer_insights_sales_dates( $_POST );
	$rows = 'products' === $type ? buyer_insights_sales_products( $f ) : buyer_insights_sales_months( $f );
	buyer_insights_send_csv( buyer_insights_sales_export_rows( $rows, $type ), 'buyer-insights-' . $type );
}

function buyer_insights_sales_heading( $type, $f ) {
	?>
	<div class="buyer-insights-footer">
		<h2><?php echo 'products' === $type ? 'Products' : 'Best Months for Sales'; ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="buyer_insights_sales_csv">
			<input type="hidden" name="report" value="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="start" value="<?php echo esc_attr( $f['start'] ); ?>">
			<input type="hidden" name="end" value="<?php echo esc_attr( $f['end'] ); ?>">
			<?php wp_nonce_field( 'buyer_insights_sales_csv', '_wpnonce', false ); ?>
			<button class="button"><?php echo 'products' === $type ? 'Export All Products to CSV' : 'Export Months to CSV'; ?></button>
		</form>
	</div>
	<?php
}

function buyer_insights_sales_days( $month ) {
	?>
	<details class="buyer-insights-days">
		<summary class="button button-small">Top 5 days<span class="screen-reader-text"> for <?php echo esc_html( $month['name'] ); ?></span></summary>
		<?php if ( $month['days'] ) : ?>
			<table class="widefat">
				<thead><tr><th scope="col">Day</th><th scope="col">Net Sales</th></tr></thead>
				<tbody>
				<?php foreach ( $month['days'] as $day => $net ) : ?>
					<tr><td><?php echo esc_html( $month['name'] . ' ' . $day ); ?></td><td><?php echo esc_html( buyer_insights_money( $net ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p>No completed sales.</p>
		<?php endif; ?>
	</details>
	<?php
}

function buyer_insights_sales_table( $type, $rows ) {
	?>
	<div class="buyer-insights-scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr( 'products' === $type ? 'Product sales' : 'Monthly sales' ); ?>">
	<table class="widefat striped buyer-insights-sales">
		<thead><tr>
		<?php foreach ( buyer_insights_sales_headers( $type ) as $header ) : ?>
			<th scope="col"><?php echo esc_html( $header ); ?></th>
		<?php endforeach; ?>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="6">No products sold in this range.</td></tr>
		<?php endif; ?>
		<?php foreach ( $rows as $row ) : ?>
			<tr>
			<?php foreach ( buyer_insights_sales_cells( $row, $type ) as $index => $value ) : ?>
				<td>
				<?php if ( 'products' === $type && 1 === $index && buyer_insights_product_url( $row ) ) : ?>
					<a href="<?php echo esc_url( buyer_insights_product_url( $row ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $value ); ?><span class="screen-reader-text"> (opens in a new tab)</span></a>
				<?php else : ?>
					<?php echo esc_html( $value ); ?>
				<?php endif; ?>
				<?php
				if ( 'months' === $type && 0 === $index ) {
					buyer_insights_sales_days( $row );
				}
				?>
				</td>
			<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php
}

function buyer_insights_sales_page( $view ) {
	$f        = buyer_insights_sales_dates( $view );
	$products = buyer_insights_sales_products( $f );
	$pages    = max( 1, (int) ceil( count( $products ) / 25 ) );
	$page     = min( $pages, max( 1, (int) buyer_insights_input( $view, 'product_page' ) ) );
	$range    = array(
		'start' => $f['start'],
		'end'   => $f['end'],
	);
	?>
	<div id="buyer-insights" class="wrap">
		<h1>Buyer Insights</h1>
		<?php buyer_insights_tabs( 'sales' ); ?>
		<form class="buyer-insights-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="buyer-insights">
			<input type="hidden" name="tab" value="sales">
			<?php wp_nonce_field( 'buyer_insights_view', '_wpnonce', false ); ?>
			<label>Start date<input type="date" name="start" required value="<?php echo esc_attr( $f['start'] ); ?>"></label>
			<label>End date<input type="date" name="end" required value="<?php echo esc_attr( $f['end'] ); ?>"></label>
			<button class="button button-primary">Apply dates</button>
			<a class="button" href="<?php echo esc_url( buyer_insights_sales_url() ); ?>">Last 12 months</a>
		</form>
		<p>Both reports include completed orders from registered buyers, using order dates in store time. Net sales exclude shipping, fees and tax and reflect discounts and itemized refunds.</p>
		<?php buyer_insights_sales_heading( 'products', $f ); ?>
		<p>Products and their best months are ranked by units sold after returns.</p>
		<?php buyer_insights_sales_table( 'products', array_slice( $products, ( $page - 1 ) * 25, 25 ) ); ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="buyer-insights-footer" aria-label="Product pages">
				<?php if ( $page > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( buyer_insights_sales_url( $range + array( 'product_page' => $page - 1 ) ) ); ?>">Previous</a>
				<?php endif; ?>
				<?php echo esc_html( "Page $page of $pages" ); ?>
				<?php if ( $page < $pages ) : ?>
					<a class="button" href="<?php echo esc_url( buyer_insights_sales_url( $range + array( 'product_page' => $page + 1 ) ) ); ?>">Next</a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
		<?php buyer_insights_sales_heading( 'months', $f ); ?>
		<p>Months rank by completed order count. Expand a month for its highest net sales days. Matching calendar months and days combine across years.</p>
		<?php buyer_insights_sales_table( 'months', buyer_insights_sales_months( $f ) ); ?>
	</div>
	<?php
}
