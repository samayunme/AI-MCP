<?php
/**
 * One action API for CartFunnel. The dashboard calls it over REST (POST ai-mcp/v1/cartfunnel/<action>)
 * and every MCP tool cf_<action> calls the same code, so both always behave the same.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_API {

	/** Actions that only read. Everything else changes the site. */
	const READ = array( 'list_funnels', 'get_funnel', 'get_step', 'get_analytics', 'get_dashboard', 'get_settings', 'search_products', 'export_funnel', 'list_leads', 'get_cartflows_status', 'list_templates', 'list_checkout_fields' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'ai-mcp/v1',
			'/cartfunnel/(?P<action>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
	}

	public static function can() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	public static function rest( WP_REST_Request $r ) {
		$params = $r->get_json_params();
		$params = is_array( $params ) ? $params : $r->get_params();
		unset( $params['action'] );
		$res = self::run( sanitize_key( $r->get_param( 'action' ) ), $params );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( $res->get_error_code(), $res->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response( $res );
	}

	private static function arg( $a, $k, $d = null ) {
		return isset( $a[ $k ] ) ? $a[ $k ] : $d;
	}

	private static function json_arg( $a, $k ) {
		$v = self::arg( $a, $k );
		if ( is_string( $v ) ) {
			$d = json_decode( $v, true );
			if ( null !== $d ) {
				return $d;
			}
		}
		return $v;
	}

	/** Runs an action. Returns data or WP_Error. */
	public static function run( $action, $a ) {
		$a = is_array( $a ) ? $a : array();
		switch ( $action ) {
			case 'list_funnels':
				return MoshAI_CF_Data::query_flows( sanitize_text_field( (string) self::arg( $a, 'search', '' ) ), sanitize_key( (string) self::arg( $a, 'status', '' ) ), (int) self::arg( $a, 'page', 1 ), (int) self::arg( $a, 'per_page', 20 ) );

			case 'get_funnel':
				$flow = MoshAI_CF_Data::flow( (int) self::arg( $a, 'id' ) );
				if ( ! $flow ) {
					return new WP_Error( 'cf_flow', 'Funnel not found. Use cf_list_funnels.' );
				}
				$row = MoshAI_CF_Data::flow_row( $flow->ID, true );
				if ( self::arg( $a, 'with_stats', true ) ) {
					$row['stats'] = MoshAI_CF_Analytics::flow_report( $flow->ID, (int) self::arg( $a, 'days', 30 ) )['totals'];
				}
				return $row;

			case 'list_templates':
				$out = array();
				foreach ( MoshAI_CF_Templates::funnels() as $k => $t ) {
					$out[] = array(
						'id'          => $k,
						'name'        => $t['name'],
						'description' => $t['description'],
						'steps'       => $t['steps'],
					);
				}
				return $out;

			case 'create_funnel':
				$products = self::json_arg( $a, 'products' );
				$id       = MoshAI_CF_Templates::create( sanitize_text_field( (string) self::arg( $a, 'title', '' ) ), sanitize_key( (string) self::arg( $a, 'template', 'blank' ) ), is_array( $products ) ? $products : array(), 'draft' === self::arg( $a, 'status' ) ? 'draft' : 'publish' );
				return is_wp_error( $id ) ? $id : MoshAI_CF_Data::flow_row( $id, true );

			case 'update_funnel':
				return MoshAI_CF_Data::update_flow( (int) self::arg( $a, 'id' ), $a );

			case 'duplicate_funnel':
				$id = MoshAI_CF_Data::duplicate_flow( (int) self::arg( $a, 'id' ) );
				return is_wp_error( $id ) ? $id : MoshAI_CF_Data::flow_row( $id, true );

			case 'delete_funnel':
				$res = MoshAI_CF_Data::delete_flow( (int) self::arg( $a, 'id' ) );
				return is_wp_error( $res ) ? $res : array( 'deleted' => (int) self::arg( $a, 'id' ) );

			case 'add_step':
				$settings = self::json_arg( $a, 'settings' );
				$pos      = self::arg( $a, 'position' );
				$id       = MoshAI_CF_Data::add_step( (int) self::arg( $a, 'funnel', self::arg( $a, 'flow' ) ), sanitize_key( (string) self::arg( $a, 'type', '' ) ), sanitize_text_field( (string) self::arg( $a, 'title', '' ) ), null === $pos || '' === $pos ? null : (int) $pos, is_array( $settings ) ? $settings : array() );
				return is_wp_error( $id ) ? $id : MoshAI_CF_Data::step_detail( $id );

			case 'get_step':
				$step = MoshAI_CF_Data::step( (int) self::arg( $a, 'id' ) );
				if ( ! $step ) {
					return new WP_Error( 'cf_step', 'Step not found.' );
				}
				$row                    = MoshAI_CF_Data::step_detail( $step->ID );
				$row['shortcodes']      = self::shortcodes( $row['type'] );
				return $row;

			case 'update_step':
				$data = array(
					'title'    => self::arg( $a, 'title' ),
					'slug'     => self::arg( $a, 'slug' ),
					'settings' => self::json_arg( $a, 'settings' ),
					'changes'  => self::json_arg( $a, 'changes' ),
				);
				return MoshAI_CF_Data::update_step( (int) self::arg( $a, 'id' ), array_filter( $data, function ( $v ) {
					return null !== $v;
				} ) );

			case 'reorder_steps':
				$order = self::json_arg( $a, 'order' );
				return MoshAI_CF_Data::reorder( (int) self::arg( $a, 'funnel', self::arg( $a, 'flow' ) ), is_array( $order ) ? $order : array() );

			case 'duplicate_step':
				$id = MoshAI_CF_Data::duplicate_step( (int) self::arg( $a, 'id' ) );
				return is_wp_error( $id ) ? $id : MoshAI_CF_Data::step_detail( $id );

			case 'delete_step':
				$res = MoshAI_CF_Data::delete_step( (int) self::arg( $a, 'id' ) );
				return is_wp_error( $res ) ? $res : array( 'deleted' => (int) self::arg( $a, 'id' ) );

			case 'ab_test':
				$id = (int) self::arg( $a, 'id' );
				if ( ! MoshAI_CF_Data::step( $id ) ) {
					return new WP_Error( 'cf_step', 'Step not found.' );
				}
				switch ( (string) self::arg( $a, 'do', self::arg( $a, 'ab_action', 'start' ) ) ) {
					case 'start':
						return MoshAI_CF_Front::ab_start( $id );
					case 'add_variant':
						$v = MoshAI_CF_Front::ab_add_variant( $id );
						return is_wp_error( $v ) ? $v : MoshAI_CF_Data::step_detail( $id );
					case 'split':
						$split = self::json_arg( $a, 'split' );
						return MoshAI_CF_Front::ab_split( $id, is_array( $split ) ? $split : array() );
					case 'winner':
						return MoshAI_CF_Front::ab_winner( $id, (int) self::arg( $a, 'winner' ) );
					case 'pause':
						return MoshAI_CF_Data::update_step( $id, array( 'changes' => array( 'ab.enabled' => 0 ) ) );
					case 'resume':
						return MoshAI_CF_Data::update_step( $id, array( 'changes' => array( 'ab.enabled' => 1 ) ) );
				}
				return new WP_Error( 'cf_ab', 'do must be start, add_variant, split, winner, pause or resume.' );

			case 'get_analytics':
				$flow = (int) self::arg( $a, 'id', self::arg( $a, 'funnel' ) );
				if ( ! MoshAI_CF_Data::flow( $flow ) ) {
					return new WP_Error( 'cf_flow', 'Funnel not found.' );
				}
				return MoshAI_CF_Analytics::flow_report( $flow, max( 1, min( 365, (int) self::arg( $a, 'days', 30 ) ) ) );

			case 'reset_analytics':
				return array( 'reset' => MoshAI_CF_Analytics::reset( (int) self::arg( $a, 'id' ) ) );

			case 'get_dashboard':
				return MoshAI_CF_Analytics::dashboard( max( 1, min( 365, (int) self::arg( $a, 'days', 30 ) ) ) );

			case 'list_leads':
				return MoshAI_CF_Analytics::leads( (int) self::arg( $a, 'id', self::arg( $a, 'funnel', 0 ) ), (int) self::arg( $a, 'page', 1 ), (int) self::arg( $a, 'per_page', 50 ) );

			case 'get_settings':
				$s                 = MoshAI_CF_Data::settings();
				$s['woocommerce']  = MoshAI_CartFunnel::woo();
				$s['elementor']    = defined( 'ELEMENTOR_VERSION' );
				$s['cartflows']    = MoshAI_CF_Porter::cartflows_status();
				$s['step_url_example'] = home_url( '/' . MoshAI_CF_Data::slug_base() . '/checkout/' );
				return $s;

			case 'update_settings':
				$changes = self::json_arg( $a, 'changes' );
				return MoshAI_CF_Data::update_settings( is_array( $changes ) ? $changes : array() );

			case 'search_products':
				return self::products( sanitize_text_field( (string) self::arg( $a, 'search', '' ) ), self::json_arg( $a, 'ids' ) );

			case 'list_checkout_fields':
				return MoshAI_CF_Checkout::field_list();

			case 'export_funnel':
				return MoshAI_CF_Porter::export( (int) self::arg( $a, 'id' ) );

			case 'import_funnel':
				$id = MoshAI_CF_Porter::import( self::json_arg( $a, 'data' ) );
				return is_wp_error( $id ) ? $id : MoshAI_CF_Data::flow_row( $id, true );

			case 'get_cartflows_status':
				return MoshAI_CF_Porter::cartflows_status();

			case 'import_cartflows':
				return MoshAI_CF_Porter::import_cartflows( (int) self::arg( $a, 'id', 0 ) );
		}
		return new WP_Error( 'cf_action', 'Unknown CartFunnel action: ' . $action );
	}

	public static function shortcodes( $type ) {
		$all = array(
			'landing'  => array( '[cartfunnel_next text="Get started"]' ),
			'optin'    => array( '[cartfunnel_optin]' ),
			'checkout' => array( '[cartfunnel_checkout]' ),
			'upsell'   => array( '[cartfunnel_offer_product]', '[cartfunnel_offer_yes]', '[cartfunnel_offer_no]' ),
			'downsell' => array( '[cartfunnel_offer_product]', '[cartfunnel_offer_yes]', '[cartfunnel_offer_no]' ),
			'thankyou' => array( '[cartfunnel_order_details]' ),
		);
		return isset( $all[ $type ] ) ? $all[ $type ] : array();
	}

	/** Products for the pickers: search by name / SKU, or look up IDs. */
	public static function products( $search, $ids = null ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'cf_woo', 'WooCommerce is not active.' );
		}
		if ( is_array( $ids ) && $ids ) {
			$found = array_map( 'intval', $ids );
		} elseif ( '' !== $search ) {
			$store = WC_Data_Store::load( 'product' );
			$found = $store->search_products( $search, '', true, false, 30 );
		} else {
			$found = wc_get_products(
				array(
					'limit'   => 30,
					'status'  => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
		}
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'intval', (array) $found ) ) ) as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || 'trash' === $p->get_status() ) {
				continue;
			}
			$img   = wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' );
			$out[] = array(
				'id'    => $p->get_id(),
				'name'  => wp_strip_all_tags( $p->get_formatted_name() ),
				'title' => $p->get_name(),
				'price' => (float) $p->get_price(),
				'price_html' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $p->get_price() ) ) ),
				'type'  => $p->get_type(),
				'image' => $img ? $img : '',
			);
		}
		return $out;
	}
}
