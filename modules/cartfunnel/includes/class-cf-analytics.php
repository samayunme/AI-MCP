<?php
/**
 * Analytics: visits, unique visitors, conversions and revenue per step per day, plus optin leads.
 *
 * Conversions: landing = visitor moved on to the next step, optin = form sent, checkout = order
 * paid or on hold, upsell / downsell = offer accepted (and paid), thank you = visits only.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Analytics {

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_status' ), 10, 4 );
	}

	public static function table( $which = 'stats' ) {
		global $wpdb;
		return $wpdb->prefix . ( 'leads' === $which ? 'cartfunnel_leads' : 'cartfunnel_stats' );
	}

	public static function maybe_install() {
		if ( get_option( 'cartfunnel_db' ) === MoshAI_CartFunnel::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				flow_id bigint(20) unsigned NOT NULL DEFAULT 0,
				step_id bigint(20) unsigned NOT NULL DEFAULT 0,
				visits int(10) unsigned NOT NULL DEFAULT 0,
				uniques int(10) unsigned NOT NULL DEFAULT 0,
				conversions int(10) unsigned NOT NULL DEFAULT 0,
				revenue decimal(16,4) NOT NULL DEFAULT 0,
				bumps int(10) unsigned NOT NULL DEFAULT 0,
				bump_revenue decimal(16,4) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_step (day,step_id),
				KEY flow_day (flow_id,day)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'leads' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				flow_id bigint(20) unsigned NOT NULL DEFAULT 0,
				step_id bigint(20) unsigned NOT NULL DEFAULT 0,
				email varchar(190) NOT NULL DEFAULT '',
				first_name varchar(100) NOT NULL DEFAULT '',
				last_name varchar(100) NOT NULL DEFAULT '',
				phone varchar(50) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY flow_id (flow_id),
				KEY email (email)
			) $c;"
		);
		update_option( 'cartfunnel_db', MoshAI_CartFunnel::DB_VERSION, true );
	}

	private static function skip() {
		if ( is_preview() || ( MoshAI_CF_Data::setting( 'exclude_admins' ) && current_user_can( 'edit_posts' ) ) ) {
			return true;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse/i', $ua );
	}

	private static function bump( $step_id, $cols ) {
		global $wpdb;
		$step_id = (int) $step_id;
		$flow    = MoshAI_CF_Data::step_flow( MoshAI_CF_Data::control( $step_id ) );
		$day     = current_time( 'Y-m-d' );
		$names   = array( 'visits', 'uniques', 'conversions', 'revenue', 'bumps', 'bump_revenue' );
		$vals    = array();
		$sets    = array();
		foreach ( $names as $n ) {
			$v      = isset( $cols[ $n ] ) ? $cols[ $n ] : 0;
			$vals[] = in_array( $n, array( 'revenue', 'bump_revenue' ), true ) ? (float) $v : (int) $v;
			$sets[] = "$n = $n + VALUES($n)";
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare( "INSERT INTO $table (day, flow_id, step_id, visits, uniques, conversions, revenue, bumps, bump_revenue) VALUES (%s, %d, %d, %d, %d, %d, %f, %d, %f) ON DUPLICATE KEY UPDATE " . implode( ', ', $sets ), array_merge( array( $day, $flow, $step_id ), $vals ) );
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function visit( $step_id ) {
		if ( self::skip() ) {
			return;
		}
		$cookie = 'cf_u_' . (int) $step_id;
		$unique = empty( $_COOKIE[ $cookie ] );
		if ( $unique && ! headers_sent() ) {
			setcookie( $cookie, '1', time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		self::bump(
			$step_id,
			array(
				'visits'  => 1,
				'uniques' => $unique ? 1 : 0,
			)
		);
	}

	public static function conversion( $step_id, $revenue = 0, $bumps = 0, $bump_revenue = 0 ) {
		if ( is_preview() ) {
			return;
		}
		self::bump(
			$step_id,
			array(
				'conversions'  => 1,
				'revenue'      => $revenue,
				'bumps'        => $bumps,
				'bump_revenue' => $bump_revenue,
			)
		);
	}

	/** Checkout and offer orders count once they are paid (or on hold for offline payments). */
	public static function order_status( $order_id, $from, $to, $order ) {
		if ( ! in_array( $to, array( 'processing', 'completed', 'on-hold' ), true ) ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || ! $order->get_meta( '_cf_step' ) || $order->get_meta( '_cf_tracked' ) ) {
			return;
		}
		$bumps = 0;
		$brev  = 0;
		foreach ( $order->get_items() as $item ) {
			if ( $item->get_meta( '_cf_bump' ) ) {
				$bumps++;
				$brev += (float) $item->get_total();
			}
		}
		$order->update_meta_data( '_cf_tracked', 1 );
		$order->save_meta_data();
		self::conversion( (int) $order->get_meta( '_cf_step' ), (float) $order->get_total(), $bumps, $brev );
	}

	/* ---------- Leads ---------- */

	public static function add_lead( $flow, $step, $lead ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'leads' ),
			array(
				'flow_id'    => (int) $flow,
				'step_id'    => (int) $step,
				'email'      => substr( (string) $lead['email'], 0, 190 ),
				'first_name' => substr( (string) $lead['first_name'], 0, 100 ),
				'last_name'  => substr( (string) $lead['last_name'], 0, 100 ),
				'phone'      => substr( (string) $lead['phone'], 0, 50 ),
				'created'    => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function leads( $flow = 0, $page = 1, $per = 50 ) {
		global $wpdb;
		$t     = self::table( 'leads' );
		$where = $flow ? $wpdb->prepare( 'WHERE flow_id = %d', $flow ) : '';
		$per   = max( 1, min( 500, (int) $per ) );
		$off   = ( max( 1, (int) $page ) - 1 ) * $per;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t $where" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t $where ORDER BY id DESC LIMIT %d OFFSET %d", $per, $off ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $rows ? $rows : array(),
			'total' => $total,
			'page'  => max( 1, (int) $page ),
			'pages' => (int) ceil( $total / $per ),
		);
	}

	/* ---------- Reports ---------- */

	private static function since( $days ) {
		return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
	}

	private static function rate( $conv, $uniques ) {
		return $uniques > 0 ? round( $conv / $uniques * 100, 1 ) : 0;
	}

	/** Per step (variants included) totals for one funnel. */
	public static function flow_report( $flow_id, $days = 30 ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT step_id, SUM(visits) visits, SUM(uniques) uniques, SUM(conversions) conversions, SUM(revenue) revenue, SUM(bumps) bumps, SUM(bump_revenue) bump_revenue FROM $t WHERE flow_id = %d AND day >= %s GROUP BY step_id", $flow_id, self::since( $days ) ), ARRAY_A ); // phpcs:ignore
		$by   = array();
		foreach ( (array) $rows as $r ) {
			$by[ (int) $r['step_id'] ] = $r;
		}
		$steps  = array();
		$totals = array(
			'visits'      => 0,
			'uniques'     => 0,
			'orders'      => 0,
			'revenue'     => 0,
			'bumps'       => 0,
			'bump_revenue' => 0,
			'offers'      => 0,
			'offer_revenue' => 0,
		);
		$all   = MoshAI_CF_Data::steps( $flow_id );
		$first = $all ? $all[0] : 0;
		foreach ( $all as $sid ) {
			$s   = MoshAI_CF_Data::step_settings( $sid );
			$ids = array_merge( array( $sid ), array_map( 'intval', (array) $s['ab']['variants'] ) );
			foreach ( $ids as $i => $id ) {
				$r    = isset( $by[ $id ] ) ? $by[ $id ] : array();
				$type = MoshAI_CF_Data::step_type( $sid );
				$row  = array(
					'id'          => $id,
					'title'       => get_the_title( $id ),
					'type'        => $type,
					'variant'     => $i > 0,
					'visits'      => (int) ( isset( $r['visits'] ) ? $r['visits'] : 0 ),
					'uniques'     => (int) ( isset( $r['uniques'] ) ? $r['uniques'] : 0 ),
					'conversions' => (int) ( isset( $r['conversions'] ) ? $r['conversions'] : 0 ),
					'revenue'     => round( (float) ( isset( $r['revenue'] ) ? $r['revenue'] : 0 ), 2 ),
					'bumps'       => (int) ( isset( $r['bumps'] ) ? $r['bumps'] : 0 ),
					'bump_revenue' => round( (float) ( isset( $r['bump_revenue'] ) ? $r['bump_revenue'] : 0 ), 2 ),
				);
				$row['rate'] = self::rate( $row['conversions'], $row['uniques'] );
				$steps[]     = $row;
				$totals['visits']  += $row['visits'];
				if ( $sid === $first ) {
					$totals['uniques'] += $row['uniques'];
				}
				if ( 'checkout' === $type ) {
					$totals['orders']       += $row['conversions'];
					$totals['revenue']      += $row['revenue'];
					$totals['bumps']        += $row['bumps'];
					$totals['bump_revenue'] += $row['bump_revenue'];
				} elseif ( MoshAI_CF_Offers::is_offer( $type ) ) {
					$totals['offers']        += $row['conversions'];
					$totals['offer_revenue'] += $row['revenue'];
					$totals['revenue']       += $row['revenue'];
				}
			}
		}
		$totals['revenue']    = round( $totals['revenue'], 2 );
		$totals['rate']       = self::rate( $totals['orders'], $totals['uniques'] );
		$totals['avg_order']  = $totals['orders'] ? round( $totals['revenue'] / $totals['orders'], 2 ) : 0;
		return array(
			'days'     => (int) $days,
			'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '$',
			'totals'   => $totals,
			'steps'    => $steps,
			'series'   => self::series( $flow_id, $days ),
		);
	}

	/** Revenue and visits per day (for the charts). */
	public static function series( $flow_id, $days ) {
		global $wpdb;
		$t     = self::table();
		$where = $flow_id ? $wpdb->prepare( 'AND flow_id = %d', $flow_id ) : '';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(visits) visits, SUM(revenue) revenue, SUM(conversions) conversions FROM $t WHERE day >= %s $where GROUP BY day", self::since( $days ) ), ARRAY_A ); // phpcs:ignore
		$by    = array();
		foreach ( (array) $rows as $r ) {
			$by[ $r['day'] ] = $r;
		}
		$out   = array();
		$start = strtotime( self::since( $days ) );
		for ( $i = 0; $i < (int) $days; $i++ ) {
			$d     = gmdate( 'Y-m-d', $start + $i * DAY_IN_SECONDS );
			$out[] = array(
				'day'     => $d,
				'visits'  => isset( $by[ $d ] ) ? (int) $by[ $d ]['visits'] : 0,
				'revenue' => isset( $by[ $d ] ) ? round( (float) $by[ $d ]['revenue'], 2 ) : 0,
			);
		}
		return $out;
	}

	/** Whole store: totals, chart, best funnels and the latest funnel orders. */
	public static function dashboard( $days = 30 ) {
		global $wpdb;
		$t     = self::table();
		$since = self::since( $days );
		$flows = $wpdb->get_results( $wpdb->prepare( "SELECT flow_id, SUM(visits) visits, SUM(revenue) revenue FROM $t WHERE day >= %s GROUP BY flow_id ORDER BY revenue DESC, visits DESC LIMIT 6", $since ), ARRAY_A ); // phpcs:ignore
		$top   = array();
		$tot   = array(
			'revenue' => 0,
			'orders'  => 0,
			'visits'  => 0,
			'uniques' => 0,
			'offers'  => 0,
			'bumps'   => 0,
		);
		foreach ( MoshAI_CF_Data::query_flows( '', '', 1, 100 )['items'] as $f ) {
			$rep              = self::flow_report( $f['id'], $days );
			$tot['revenue']  += $rep['totals']['revenue'];
			$tot['orders']   += $rep['totals']['orders'];
			$tot['visits']   += $rep['totals']['visits'];
			$tot['uniques']  += $rep['totals']['uniques'];
			$tot['offers']   += $rep['totals']['offers'];
			$tot['bumps']    += $rep['totals']['bumps'];
		}
		foreach ( (array) $flows as $r ) {
			if ( MoshAI_CF_Data::flow( $r['flow_id'] ) ) {
				$top[] = array(
					'id'      => (int) $r['flow_id'],
					'title'   => get_the_title( $r['flow_id'] ),
					'visits'  => (int) $r['visits'],
					'revenue' => round( (float) $r['revenue'], 2 ),
				);
			}
		}
		$orders = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			$list = wc_get_orders(
				array(
					'limit'      => 8,
					'orderby'    => 'date',
					'order'      => 'DESC',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'key'     => '_cf_flow',
							'compare' => 'EXISTS',
						),
					),
				)
			);
			foreach ( $list as $o ) {
				$orders[] = array(
					'id'     => $o->get_id(),
					'number' => $o->get_order_number(),
					'name'   => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
					'total'  => html_entity_decode( wp_strip_all_tags( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ) ),
					'status' => wc_get_order_status_name( $o->get_status() ),
					'funnel' => get_the_title( (int) $o->get_meta( '_cf_flow' ) ),
					'date'   => $o->get_date_created() ? $o->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '',
					'edit'   => $o->get_edit_order_url(),
				);
			}
		}
		$tot['revenue'] = round( $tot['revenue'], 2 );
		$tot['rate']    = self::rate( $tot['orders'], $tot['uniques'] );
		return array(
			'days'     => (int) $days,
			'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '$',
			'totals'   => $tot,
			'series'   => self::series( 0, $days ),
			'top'      => $top,
			'orders'   => $orders,
		);
	}

	public static function reset( $flow_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'flow_id' => (int) $flow_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}
}
