<?php
/**
 * CartFunnel module: sales funnels for WooCommerce, in the spirit of CartFlows.
 *
 * Funnels are made of steps (landing, optin, checkout, upsell, downsell, thank you). Each step is a
 * real page you design with Elementor or the block editor. Checkout steps replace the WooCommerce
 * checkout with their own products, order bumps, product options, layouts and fields. Offers run
 * after the order, analytics count every visit and sale, and steps can be A/B split tested.
 *
 * Folder layout (one job per file):
 *   includes/class-cf-data.php       post types, settings, funnels and steps (create, clone, reorder, delete)
 *   includes/class-cf-templates.php  starter funnels and page layouts (Elementor-ready)
 *   includes/class-cf-front.php      step pages, shortcodes, navigation, A/B split, optin forms
 *   includes/class-cf-checkout.php   checkout steps: products, bumps, product options, fields, layouts
 *   includes/class-cf-offers.php     upsells and downsells after the order
 *   includes/class-cf-analytics.php  visits, conversions and revenue per step
 *   includes/class-cf-porter.php     export, import and import from CartFlows
 *   includes/class-cf-api.php        one action API shared by the dashboard (REST) and MCP tools
 *   includes/class-cf-mcp.php        MCP tools so an AI can build and tune funnels
 *   includes/class-cf-admin.php      CartFunnel menu and dashboard app
 *   includes/class-cf-designs.php    prebuilt checkout + thank-you designs with a live preview
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MOSHAI_CF_DIR', __DIR__ . '/' );
define( 'MOSHAI_CF_URL', MOSHAI_URL . 'modules/cartfunnel/' );

foreach ( array( 'data', 'templates', 'front', 'checkout', 'offers', 'analytics', 'porter', 'api', 'mcp', 'admin', 'designs' ) as $moshai_cf_part ) {
	require_once MOSHAI_CF_DIR . 'includes/class-cf-' . $moshai_cf_part . '.php';
}
unset( $moshai_cf_part );

class MoshAI_CartFunnel {

	const DB_VERSION = '1.0';

	public static function init() {
		MoshAI_CF_Data::init();
		MoshAI_CF_Analytics::maybe_install();
		add_action( 'init', array( __CLASS__, 'upgrade_templates' ), 30 );
		add_action( 'added_post_meta', array( __CLASS__, 'new_step_template' ), 10, 4 );
		MoshAI_CF_API::init();
		MoshAI_CF_MCP::init();
		MoshAI_CF_Designs::init();
		if ( is_admin() ) {
			MoshAI_CF_Admin::init();
		}
		if ( self::woo() ) {
			MoshAI_CF_Front::init();
			MoshAI_CF_Checkout::init();
			MoshAI_CF_Offers::init();
			MoshAI_CF_Analytics::init();
		}
	}

	/**
	 * 1.2.1: steps show the site header and footer by default. Steps still on the old
	 * "canvas" default move to "full_width" once.
	 */
	public static function upgrade_templates() {
		if ( get_option( 'cartfunnel_tpl_121' ) ) {
			return;
		}
		update_option( 'cartfunnel_tpl_121', 1, false );
		$ids = get_posts(
			array(
				'post_type'      => MoshAI_CF_Data::STEP,
				'post_status'    => 'any',
				'posts_per_page' => 500,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$saved = get_post_meta( $id, '_cf_settings', true );
			if ( is_array( $saved ) && ( ! isset( $saved['template'] ) || 'canvas' === $saved['template'] ) ) {
				$saved['template'] = 'full_width';
				update_post_meta( $id, '_cf_settings', $saved );
			}
			MoshAI_CF_Data::template_meta( $id );
		}
	}

	/** New steps (and copies without a template) get the site header and footer. */
	public static function new_step_template( $meta_id, $post_id, $key, $value ) {
		if ( '_cf_settings' !== $key || ! is_array( $value ) || isset( $value['template'] ) ) {
			return;
		}
		$value['template'] = 'full_width';
		update_post_meta( $post_id, '_cf_settings', $value );
	}

	/** WooCommerce is needed for checkout, offers and analytics. Landing and optin pages work without it. */
	public static function woo() {
		return class_exists( 'WooCommerce' );
	}

	/** CartFlows is installed and active (it can run next to CartFunnel). */
	public static function cartflows_active() {
		return defined( 'CARTFLOWS_VER' ) || class_exists( 'Cartflows_Loader' );
	}

	/** CartFlows Store Checkout redirects every checkout page to its own funnel. Warn about it. */
	public static function cartflows_store_checkout() {
		if ( ! self::cartflows_active() ) {
			return 0;
		}
		$common = get_option( '_cartflows_common', array() );
		$id     = is_array( $common ) && ! empty( $common['global_checkout'] ) ? (int) $common['global_checkout'] : 0;
		if ( ! $id ) {
			$id = (int) get_option( '_cartflows_store_checkout', 0 );
		}
		return $id;
	}

	/** Small safety net: front-end hooks never take a page down. Errors are logged instead. */
	public static function safely( $fn, $fallback = null ) {
		try {
			return call_user_func( $fn );
		} catch ( Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'CartFunnel: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' ); // phpcs:ignore
			}
			return $fallback;
		}
	}
}
