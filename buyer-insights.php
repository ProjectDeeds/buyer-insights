<?php
/**
 * Plugin Name: Buyer Insights
 * Description: Completed order analytics for registered WooCommerce buyers.
 * Version: 1.0.3
 * Author: Ben Dishler, CBT Hospitality Supplies
 * Author URI: https://bendishler.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * Text Domain: buyer-insights
 *
 * @package Buyer_Insights
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Automattic\WooCommerce\Utilities\FeaturesUtil;

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( FeaturesUtil::class ) ) {
			FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

if ( ! is_admin() ) {
	return;
}

require_once __DIR__ . '/sales.php';

add_action( 'admin_menu', 'buyer_insights_menu', 60 );
add_action( 'wp_ajax_buyer_insights_orders', 'buyer_insights_orders' );
add_action( 'admin_post_buyer_insights_csv', 'buyer_insights_csv' );

function buyer_insights_menu() {
	if ( ! class_exists( OrderUtil::class ) ) {
		return;
	}
	$hook = add_submenu_page( 'woocommerce', 'Buyer Insights', 'Buyer Insights', 'manage_woocommerce', 'buyer-insights', 'buyer_insights_page' );
	if ( $hook ) {
		add_action( "load-$hook", 'buyer_insights_assets' );
	}
}

function buyer_insights_assets() {
	wp_enqueue_style( 'buyer-insights', plugins_url( 'admin.css', __FILE__ ), array(), '1.0.3' );
	wp_enqueue_script( 'buyer-insights', plugins_url( 'admin.js', __FILE__ ), array(), '1.0.3', true );
}

function buyer_insights_guard() {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! class_exists( OrderUtil::class ) ) {
		wp_die( 'Access denied.', '', 403 );
	}
}

function buyer_insights_input( $source, $key, $fallback = '' ) {
	if ( ! isset( $source[ $key ] ) ) {
		return $fallback;
	}
	if ( ! is_string( $source[ $key ] ) ) {
		wp_die( 'Invalid parameter.', '', 400 );
	}
	return sanitize_text_field( wp_unslash( $source[ $key ] ) );
}

function buyer_insights_filters( $source ) {
	$f = array();
	foreach ( array( 'company', 'start', 'end', 'min', 'max' ) as $key ) {
		$f[ $key ] = buyer_insights_input( $source, $key );
	}
	foreach ( array( 'start', 'end' ) as $key ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $f[ $key ], wp_timezone() );
		if ( '' !== $f[ $key ] && ( ! $date || $date->format( 'Y-m-d' ) !== $f[ $key ] ) ) {
			wp_die( 'Enter valid dates.', '', 400 );
		}
	}
	foreach ( array( 'min', 'max' ) as $key ) {
		if ( '' !== $f[ $key ] && ! preg_match( '/^\d{1,12}(?:\.\d{1,8})?$/D', $f[ $key ] ) ) {
			wp_die( 'Enter nonnegative order values.', '', 400 );
		}
	}
	if ( strlen( $f['company'] ) > 400 || ( $f['end'] && $f['start'] > $f['end'] ) ||
		( '' !== $f['min'] && '' !== $f['max'] && $f['min'] > $f['max'] ) ) {
		wp_die( 'Check the search length and range limits.', '', 400 );
	}
	return $f;
}

/** Return a reusable order relation and its positional parameters. */
function buyer_insights_scope( $f, $buyers = array() ) {
	global $wpdb;
	$args = array();
	if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
		$id    = 'o.id';
		$buyer = 'o.customer_id';
		$date  = 'o.date_created_gmt';
		$total = 'o.total_amount';
		$from  = "{$wpdb->prefix}wc_orders o JOIN {$wpdb->users} u ON u.ID=o.customer_id
			WHERE o.type='shop_order' AND o.status='wc-completed'";
	} else {
		$id    = 'o.ID';
		$buyer = 'CAST(c.meta_value AS UNSIGNED)';
		$date  = 'o.post_date_gmt';
		$total = 'CAST(t.meta_value AS DECIMAL(26,8))';
		$from  = "{$wpdb->posts} o
			JOIN {$wpdb->postmeta} c ON c.post_id=o.ID AND c.meta_key='_customer_user'
			JOIN {$wpdb->postmeta} t ON t.post_id=o.ID AND t.meta_key='_order_total'
			JOIN {$wpdb->users} u ON u.ID=$buyer
			WHERE o.post_type='shop_order' AND o.post_status='wc-completed'";
	}
	$sql = "SELECT $id AS oid, u.ID AS uid,
		$date AS placed, $total AS amount FROM $from AND u.ID>0";
	if ( $buyers ) {
		$sql .= ' AND u.ID IN (' . implode( ',', array_fill( 0, count( $buyers ), '%d' ) ) . ')';
		$args = array_values( $buyers );
	} elseif ( '' !== $f['company'] ) {
		$sql .= " AND (u.display_name LIKE %s OR u.user_email LIKE %s OR EXISTS
			(SELECT 1 FROM {$wpdb->usermeta} m WHERE m.user_id=u.ID AND m.meta_key='billing_company' AND m.meta_value LIKE %s))";
		$args = array_fill( 0, 3, '%' . $wpdb->esc_like( $f['company'] ) . '%' );
	}
	foreach ( array(
		'start' => '>=',
		'end'   => '<',
	) as $key => $op ) {
		if ( $f[ $key ] ) {
			$day    = new DateTimeImmutable( $f[ $key ], wp_timezone() );
			$sql   .= " AND $date $op %s";
			$args[] = gmdate( 'Y-m-d H:i:s', ( 'end' === $key ? $day->modify( '+1 day' ) : $day )->getTimestamp() );
		}
	}
	foreach ( array(
		'min' => '>=',
		'max' => '<=',
	) as $key => $op ) {
		if ( '' !== $f[ $key ] ) {
			$sql   .= " AND $total $op CAST(%s AS DECIMAL(26,8))";
			$args[] = $f[ $key ];
		}
	}
	return array( $sql, $args );
}

/** Only internal SQL fragments reach this function. All request values are bound. */
function buyer_insights_query( $sql, $args ) {
	global $wpdb;
	// SQL aggregates avoid loading all orders. Read once per request to keep buyer data fresh
	// without persisting customer details or maintaining cross-table cache invalidation.
	// Templates use internal fragments and allowlisted ordering. All values are bound below.
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	if ( $wpdb->last_error ) {
		wp_die( 'Unable to read the order report.', '', 500 );
	}
	return $rows;
}

function buyer_insights_buyers( $f, $sort, $direction, $page ) {
	global $wpdb;
	list( $scope, $args ) = buyer_insights_scope( $f );
	$args[]               = ( $page - 1 ) * 25;
	$column               = in_array( $sort, array( 'buyer_name', 'ltv', 'orders_count', 'aov', 'latest' ), true ) ? $sort : 'ltv';
	$order                = 'asc' === $direction ? 'ASC' : 'DESC';
	return buyer_insights_query(
		"SELECT uid,COALESCE((SELECT m.meta_value FROM {$wpdb->usermeta} m
			WHERE m.user_id=r.uid AND m.meta_key='billing_company'
			ORDER BY m.umeta_id ASC LIMIT 1),'') AS buyer_name,
			MAX(placed) AS latest,SUM(amount) AS ltv,
			COUNT(*) AS orders_count,AVG(amount) AS aov FROM ($scope) r
			GROUP BY uid ORDER BY $column $order,uid ASC LIMIT 26 OFFSET %d",
		$args
	);
}

/** Aggregate only the current page. Detail mode groups by order instead of buyer/month. */
function buyer_insights_items( $f, $ids, $detail = false ) {
	global $wpdb;
	if ( ! $ids ) {
		return array();
	}
	if ( $detail ) {
		$scope = "SELECT order_id AS oid,order_id AS bucket,'00' AS period,order_item_id,order_item_name
			FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type='line_item'
			AND order_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		$args  = array_values( $ids );
	} else {
		list( $orders, $args ) = buyer_insights_scope( $f, $ids );
		$scope                 = "SELECT oid,uid AS bucket,SUBSTR(placed,6,2) AS period,i.order_item_id,i.order_item_name
			FROM ($orders) r JOIN {$wpdb->prefix}woocommerce_order_items i ON i.order_id=r.oid
			WHERE i.order_item_type='line_item'";
	}
	$meta = $wpdb->prefix . 'woocommerce_order_itemmeta';
	$rows = buyer_insights_query(
		"SELECT bucket,period,p.meta_value AS product_id,s.meta_value AS sku,
			MAX(x.order_item_name) AS title,SUM(CAST(q.meta_value AS DECIMAL(26,8))) AS units
			FROM ($scope) x
			JOIN $meta p ON p.order_item_id=x.order_item_id AND p.meta_key='_product_id'
			JOIN $meta q ON q.order_item_id=x.order_item_id AND q.meta_key='_qty'
			LEFT JOIN {$wpdb->postmeta} s ON s.post_id=CAST(p.meta_value AS UNSIGNED) AND s.meta_key='_sku'
			GROUP BY bucket,period,p.meta_value,s.meta_value ORDER BY bucket,period,p.meta_value",
		$args
	);
	$data = array();
	foreach ( $rows as $row ) {
		$id  = $row['bucket'];
		$sku = trim( (string) $row['sku'] );
		$key = '' === $sku ? 'id-' . $row['product_id'] . '-' . $row['title'] : 'sku-' . $sku;
		if ( ! isset( $data[ $id ][ $key ] ) ) {
			$data[ $id ][ $key ] = array(
				'sku'    => $sku,
				'product_id' => (int) $row['product_id'],
				'title'  => $row['title'],
				'units'  => 0,
				'months' => array(),
			);
		}
		$item                     = &$data[ $id ][ $key ];
		$item['units']           += (float) $row['units'];
		$month                    = $row['period'];
		$item['months'][ $month ] = ( $item['months'][ $month ] ?? 0 ) + (float) $row['units'];
		unset( $item );
	}
	return $data;
}

/** Resolve only displayed SKUs, once per product per request. */
function buyer_insights_product_url( $item ) {
	static $urls = array();
	$id = $item['product_id'];
	if ( $id < 1 || ( isset( $item['sku'] ) && '' === $item['sku'] ) ) {
		return '';
	}
	if ( ! isset( $urls[ $id ] ) ) {
		$post = get_post( $id );
		$urls[ $id ] = $post && 'product' === $post->post_type && 'publish' === $post->post_status
			? esc_url_raw( get_permalink( $post ), array( 'http', 'https' ) ) : '';
	}
	return $urls[ $id ];
}

function buyer_insights_summary( $items, &$linked_cells ) {
	$linked_cells = array();
	uasort(
		$items,
		static function ( $a, $b ) {
			$rank = $b['units'] <=> $a['units'];
			return $rank ? $rank : strcmp( $a['sku'], $b['sku'] );
		}
	);
	$products = array();
	$top      = array();
	$peaks    = array();
	foreach ( $items as $item ) {
		if ( count( $products ) < 3 ) {
			$products[] = $item['title'] . ' × ' . $item['units'];
		}
		if ( '' !== $item['sku'] && count( $top ) < 3 ) {
			$url   = buyer_insights_product_url( $item );
			$label = esc_html( $item['sku'] );
			if ( $url ) {
				$label = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s<span class="screen-reader-text"> (opens in a new tab)</span></a>', esc_url( $url ), $label );
			}
			arsort( $item['months'] );
			$month   = (int) array_key_first( $item['months'] );
			$units   = ' × ' . $item['units'];
			$period  = ' — ' . date_i18n( 'M', gmmktime( 12, 0, 0, $month, 1, 2020 ), true );
			$top[]   = $item['sku'] . $units;
			$peaks[] = $item['sku'] . $period;
			$linked_cells[6][] = $label . esc_html( $units );
			$linked_cells[7][] = $label . esc_html( $period );
		}
	}
	return array( implode( "\n", $products ), implode( "\n", $top ), implode( "\n", $peaks ) );
}

function buyer_insights_date( $gmt ) {
	return get_date_from_gmt( $gmt, 'm/d/y' );
}

function buyer_insights_money( $amount ) {
	$symbol = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return $symbol . number_format( (float) $amount, wc_get_price_decimals(), '.', '' );
}

function buyer_insights_page() {
	buyer_insights_guard();
	$view = array();
	if ( isset( $_GET['_wpnonce'] ) ) {
		check_admin_referer( 'buyer_insights_view' );
		$view = $_GET;
	}
	if ( 'sales' === buyer_insights_input( $view, 'tab' ) ) {
		buyer_insights_sales_page( $view );
		return;
	}
	$f       = buyer_insights_filters( $view );
	$headers = array(
		'buyer_name'   => 'Customer Name',
		'latest'       => 'Last Ordered',
		'ltv'          => 'Lifetime Value (LTV)',
		'orders_count' => 'Order Count',
		'aov'          => 'Average Order Value (AOV)',
		'products'     => 'Purchased Products',
		'skus'         => 'Top 3 SKUs',
		'peaks'        => 'Peak Month',
	);
	$sort    = buyer_insights_input( $view, 'sort', 'ltv' );
	if ( ! isset( array_slice( $headers, 0, 5, true )[ $sort ] ) ) {
		$sort = 'ltv';
	}
	$dir   = 'asc' === buyer_insights_input( $view, 'direction' ) ? 'asc' : 'desc';
	$page  = min( 1000000, max( 1, (int) buyer_insights_input( $view, 'buyer_page' ) ) );
	$rows  = buyer_insights_buyers( $f, $sort, $dir, $page );
	$more  = count( $rows ) > 25;
	$rows  = array_slice( $rows, 0, 25 );
	$items = buyer_insights_items( $f, array_column( $rows, 'uid' ) );
	$csv   = array( array_values( $headers ) );
	$base  = admin_url( 'admin.php?page=buyer-insights' );
	$url   = add_query_arg(
		array_map( 'rawurlencode', $f ) + array(
			'sort'      => $sort,
			'direction' => $dir,
			'_wpnonce'  => wp_create_nonce( 'buyer_insights_view' ),
		),
		$base
	);
	?>
<div class="wrap" id="buyer-insights" data-filters="<?php echo esc_attr( wp_json_encode( $f ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'buyer_insights_orders' ) ); ?>">
    <h1>Buyer Insights</h1>
    <?php buyer_insights_tabs( 'buyers' ); ?>
    <p>Registered buyers with completed orders. Dates use store time. All metrics, including LTV, reflect matching orders only.</p>
    <form method="get" class="buyer-insights-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
        <input type="hidden" name="page" value="buyer-insights">
        <input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>">
        <input type="hidden" name="direction" value="<?php echo esc_attr( $dir ); ?>">
        <?php wp_nonce_field( 'buyer_insights_view', '_wpnonce', false ); ?>
        <label>Company Name<input type="search" name="company" maxlength="100" placeholder="Name, company or email" value="<?php echo esc_attr( $f['company'] ); ?>"></label>
        <?php
			foreach ( array(
				'start' => 'Start Date',
				'end'   => 'End Date',
				'min'   => 'Min Order Value (' . get_woocommerce_currency_symbol() . ')',
				'max'   => 'Max Order Value (' . get_woocommerce_currency_symbol() . ')',
			) as $key => $label ) :
				?>
        <label><?php echo esc_html( $label ); ?>
            <input <?php echo in_array( $key, array( 'min', 'max' ), true ) ? 'type="number" min="0" step="any"' : 'type="date"'; ?> name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $f[ $key ] ); ?>">
        </label>
        <?php endforeach; ?>
        <button class="button button-primary">Apply filters</button>
        <a class="button" href="<?php echo esc_url( $base ); ?>">Reset</a>
    </form>
    <p>Products and current SKUs are ranked by units. Peak month combines years, with ties going to the earliest month. Totals assume a single store currency.</p>
    <div class="buyer-insights-scroll" tabindex="0" role="region" aria-label="Buyer report">
        <table class="widefat striped">
            <thead>
                <tr>
                    <?php foreach ( $headers as $key => $label ) : ?>
                    <?php if ( in_array( $key, array( 'products', 'skus', 'peaks' ), true ) ) : ?>
                    <th scope="col"><?php echo esc_html( $label ); ?></th>
                    <?php else : ?>
                    <?php $next = $key === $sort ? ( 'asc' === $dir ? 'desc' : 'asc' ) : ( 'buyer_name' === $key ? 'asc' : 'desc' ); ?>
                    <th scope="col" aria-sort="<?php echo esc_attr( $key === $sort ? $dir . 'ending' : 'none' ); ?>">
                        <a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'sort'      => $key,
									'direction' => $next,
								),
								$url
							)
						);
						?>
									"><?php echo esc_html( $label ); ?> <?php echo $key === $sort ? ( 'asc' === $dir ? '↑' : '↓' ) : '↕'; ?></a>
                    </th>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! $rows ) : ?>
                <tr>
                    <td colspan="8">No matching buyers on this page.</td>
                </tr>
                <?php endif; ?>
                <?php
			foreach ( $rows as $row ) :
				$id    = (int) $row['uid'];
				$cells = array_merge(
					array(
						$row['buyer_name'],
						buyer_insights_date( $row['latest'] ),
						buyer_insights_money( $row['ltv'] ),
						$row['orders_count'],
						buyer_insights_money( $row['aov'] ),
					),
					buyer_insights_summary( $items[ $id ] ?? array(), $linked_cells )
				);
				$csv[] = $cells;
				?>
                <tr class="buyer-insights-buyer">
                    <?php foreach ( $cells as $index => $cell ) : ?>
                    <td><span><?php echo isset( $linked_cells[ $index ] ) ? wp_kses_post( implode( "\n", $linked_cells[ $index ] ) ) : esc_html( $cell ); ?></span>
                        <?php if ( 0 === $index ) : ?>
                        <button type="button" class="button button-small buyer-insights-toggle" data-id="<?php echo esc_attr( $id ); ?>" aria-expanded="false" aria-controls="buyer-insights-orders-<?php echo esc_attr( $id ); ?>">Show orders</button>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <tr hidden id="buyer-insights-orders-<?php echo esc_attr( $id ); ?>">
                    <td colspan="8" aria-live="polite"></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="buyer-insights-footer">
        <nav aria-label="Buyer pages">
            <?php if ( $page > 1 ) : ?>
            <a class="button" href="<?php echo esc_url( add_query_arg( 'buyer_page', $page - 1, $url ) ); ?>">Previous</a>
            <?php endif; ?>
            Page <?php echo esc_html( $page ); ?>
            <?php if ( $more ) : ?>
            <a class="button" href="<?php echo esc_url( add_query_arg( 'buyer_page', $page + 1, $url ) ); ?>">Next</a>
            <?php endif; ?>
        </nav>
        <?php if ( $rows ) : ?>
        <?php $snapshot = base64_encode( wp_json_encode( $csv ) ); ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="buyer_insights_csv">
            <input type="hidden" name="snapshot" value="<?php echo esc_attr( $snapshot ); ?>">
            <?php wp_nonce_field( 'buyer_insights_csv', 'buyer_insights_csv_nonce', false ); ?>
            <input type="hidden" name="signature" value="<?php echo esc_attr( wp_hash( $snapshot . '|' . get_current_user_id() ) ); ?>">
            <button class="button">Export Current View to CSV</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php
}

function buyer_insights_csv() {
	buyer_insights_guard();
	check_admin_referer( 'buyer_insights_csv', 'buyer_insights_csv_nonce' );
	$snapshot = buyer_insights_input( $_POST, 'snapshot' );
	if ( ! hash_equals( wp_hash( $snapshot . '|' . get_current_user_id() ), buyer_insights_input( $_POST, 'signature' ) ) ) {
		wp_die( 'Invalid export signature.', '', 403 );
	}
	$rows = json_decode( base64_decode( $snapshot, true ), true );
	if ( ! is_array( $rows ) || count( $rows ) > 26 ) {
		wp_die( 'Invalid export.', '', 400 );
	}
	buyer_insights_send_csv( $rows, 'buyer-insights' );
}

function buyer_insights_send_csv( $rows, $filename ) {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '.csv"' );
	$output = fopen( 'php://output', 'w' );
	echo "\xEF\xBB\xBF";
	foreach ( $rows as $row ) {
		foreach ( $row as $key => $value ) {
			if ( preg_match( '/^[\p{Z}\p{C}]*[=+@\-＝＋＠－]/u', $value ) ) {
				$row[ $key ] = "'" . $value;
			}
		}
		fputcsv( $output, $row, ',', '"', '' );
	}
	exit;
}

function buyer_insights_orders() {
	buyer_insights_guard();
	check_ajax_referer( 'buyer_insights_orders', 'nonce' );
	$f    = buyer_insights_filters( $_POST );
	$id   = (int) buyer_insights_input( $_POST, 'buyer' );
	$page = (int) buyer_insights_input( $_POST, 'number' );
	if ( $id < 1 || $page < 1 || $page > 1000000 ) {
		wp_send_json_error( null, 400 );
	}
	list( $scope, $args ) = buyer_insights_scope( $f, array( $id ) );
	$args[]               = ( $page - 1 ) * 25;
	$rows                 = buyer_insights_query( "$scope ORDER BY placed DESC,oid DESC LIMIT 26 OFFSET %d", $args );
	$more                 = count( $rows ) > 25;
	$rows                 = array_slice( $rows, 0, 25 );
	$items                = buyer_insights_items( $f, array_column( $rows, 'oid' ), true );
	$result               = array();
	foreach ( $rows as $row ) {
		$oid   = (int) $row['oid'];
		$order = wc_get_order( $oid );
		$number = $order ? $order->get_order_number() : '';
		$lines = array();
		foreach ( $items[ $oid ] ?? array() as $item ) {
			$lines[] = array(
				'label' => '' === $item['sku'] ? $item['title'] . ' (no SKU)' : $item['sku'],
				'url'   => buyer_insights_product_url( $item ),
				'units' => $item['units'],
			);
		}
		$result[] = array(
			'id'    => $oid,
			'number' => '' === $number ? (string) $oid : $number,
			'url'   => esc_url_raw( admin_url( OrderUtil::custom_orders_table_usage_is_enabled() ? "admin.php?page=wc-orders&action=edit&id=$oid" : "post.php?post=$oid&action=edit" ) ),
			'date'  => buyer_insights_date( $row['placed'] ),
			'total' => buyer_insights_money( $row['amount'] ),
			'items' => $lines,
		);
	}
	wp_send_json_success(
		array(
			'rows' => $result,
			'more' => $more,
		)
	);
}
