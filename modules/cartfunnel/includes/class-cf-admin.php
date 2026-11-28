<?php
/**
 * CartFunnel admin: its own menu (Dashboard, Funnels, Store Checkout, Settings), a one-page app
 * that talks to the CartFunnel API, a launcher tab inside AI MCP and a box on the step editor.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Admin {

	const SLUG = 'cartfunnel';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'moshai_admin_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'add_meta_boxes_' . MoshAI_CF_Data::STEP, array( __CLASS__, 'meta_box' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
	}

	public static function cap() {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	public static function pages() {
		return array(
			self::SLUG                => array( __( 'Dashboard', 'ai-mcp' ), 'dashboard' ),
			self::SLUG . '-funnels'   => array( __( 'Funnels', 'ai-mcp' ), 'funnels' ),
			self::SLUG . '-store'     => array( __( 'Store Checkout', 'ai-mcp' ), 'store' ),
			self::SLUG . '-settings'  => array( __( 'Settings', 'ai-mcp' ), 'settings' ),
		);
	}

	public static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M2 3h16l-5.5 6.5V16l-5 2v-8.5z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function menu() {
		add_menu_page( 'CartFunnel', 'CartFunnel', self::cap(), self::SLUG, array( __CLASS__, 'page' ), self::icon(), 56 );
		foreach ( self::pages() as $slug => $p ) {
			add_submenu_page( self::SLUG, $p[0] . ' - CartFunnel', $p[0], self::cap(), $slug, array( __CLASS__, 'page' ) );
		}
	}

	/** Editing a step in WordPress keeps the CartFunnel menu open. */
	public static function parent_file( $file ) {
		global $typenow;
		return MoshAI_CF_Data::STEP === $typenow ? self::SLUG : $file;
	}

	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, self::SLUG ) ) {
			$classes .= ' cartfunnel-admin';
		}
		return $classes;
	}

	public static function tab( $tabs ) {
		$tabs['cartfunnel'] = array( 'CartFunnel', self::cap(), 'dashicons-filter', array( __CLASS__, 'launcher' ), 'site' );
		return $tabs;
	}

	/** AI MCP > CartFunnel: a short launcher, the full app lives in its own menu. */
	public static function launcher() {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		$h   = '<div class="mx-page-head"><div><h2>CartFunnel</h2><p class="mx-help">' . esc_html__( 'Sales funnels for WooCommerce: checkout pages, order bumps, upsells, downsells, optins, thank-you pages, A/B tests and analytics.', 'ai-mcp' ) . '</p></div><div class="mx-row"><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Open CartFunnel', 'ai-mcp' ) . '</a></div></div>';
		$h  .= '<div class="mx-grid mx-grid-2"><div class="mx-card"><h2><span class="dashicons dashicons-filter"></span>' . esc_html__( 'Get started', 'ai-mcp' ) . '</h2><ol><li>' . esc_html__( 'Create a funnel from a template.', 'ai-mcp' ) . '</li><li>' . esc_html__( 'Pick the products on the checkout step and add an order bump.', 'ai-mcp' ) . '</li><li>' . esc_html__( 'Design each step with Elementor or the block editor.', 'ai-mcp' ) . '</li><li>' . esc_html__( 'Optional: make it your Store Checkout so every cart goes through it.', 'ai-mcp' ) . '</li></ol></div>';
		$h  .= '<div class="mx-card"><h2><span class="dashicons dashicons-superhero"></span>' . esc_html__( 'Let an AI build it', 'ai-mcp' ) . '</h2><p>' . esc_html__( 'Connected MCP apps get 25 cf_ tools. Try:', 'ai-mcp' ) . '</p><ul class="mx-seo-prompts"><li><code class="moshai-copy">Build a sales funnel for my Logo Design course with a workbook order bump and a 1:1 review upsell.</code></li><li><code class="moshai-copy">Import my CartFlows funnels into CartFunnel.</code></li><li><code class="moshai-copy">Which funnel step loses the most visitors this month?</code></li></ul></div></div>';
		MoshAI_Kses::out( $h );
	}

	public static function meta_box() {
		add_meta_box( 'cartfunnel-step', 'CartFunnel', array( __CLASS__, 'meta_box_html' ), MoshAI_CF_Data::STEP, 'side', 'high' );
	}

	public static function meta_box_html( $post ) {
		$flow  = MoshAI_CF_Data::step_flow( MoshAI_CF_Data::control( $post->ID ) );
		$types = MoshAI_CF_Data::types();
		$type  = MoshAI_CF_Data::step_type( $post->ID );
		echo '<p><strong>' . esc_html( $types[ $type ][0] ) . '</strong> ' . esc_html__( 'step in', 'ai-mcp' ) . ' <em>' . esc_html( get_the_title( $flow ) ) . '</em></p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-funnels#/step/' . $post->ID ) ) . '">' . esc_html__( 'Step settings', 'ai-mcp' ) . '</a> <a class="button-link" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-funnels#/funnel/' . $flow ) ) . '">' . esc_html__( 'Back to funnel', 'ai-mcp' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Shortcodes:', 'ai-mcp' ) . ' <code>' . esc_html( implode( ' ', MoshAI_CF_API::shortcodes( $type ) ) ) . '</code></p>';
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'cartfunnel-admin', MOSHAI_CF_URL . 'assets/cf-admin.css', array(), MOSHAI_VERSION );
		wp_enqueue_script( 'cartfunnel-admin', MOSHAI_CF_URL . 'assets/cf-admin.js', array(), MOSHAI_VERSION, true );
		$types = array();
		foreach ( MoshAI_CF_Data::types() as $k => $t ) {
			$types[ $k ] = array(
				'label' => $t[0],
				'color' => $t[1],
			);
		}
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification
		$pages = self::pages();
		wp_localize_script(
			'cartfunnel-admin',
			'CartFunnelAdmin',
			array(
				'rest'       => esc_url_raw( rest_url( 'ai-mcp/v1/cartfunnel/' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'start'      => isset( $pages[ $page ] ) ? $pages[ $page ][1] : 'dashboard',
				'types'      => $types,
				'templates'  => MoshAI_CF_API::run( 'list_templates', array() ),
				'woo'        => MoshAI_CartFunnel::woo(),
				'elementor'  => defined( 'ELEMENTOR_VERSION' ),
				'cartflows'  => MoshAI_CartFunnel::cartflows_active(),
				'cfStore'    => MoshAI_CartFunnel::cartflows_store_checkout(),
				'currency'   => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '$',
				'version'    => MOSHAI_VERSION,
				'urls'       => array(
					'base'     => admin_url( 'admin.php?page=' . self::SLUG ),
					'funnels'  => admin_url( 'admin.php?page=' . self::SLUG . '-funnels' ),
					'orders'   => class_exists( 'WooCommerce' ) ? admin_url( 'admin.php?page=wc-orders' ) : '',
					'products' => admin_url( 'edit.php?post_type=product' ),
					'aimcp'    => admin_url( 'admin.php?page=moshai-mcp' ),
				),
			)
		);
	}

	public static function page() {
		echo '<div class="wrap cfa-wrap"><h1 class="screen-reader-text">CartFunnel</h1><div id="cartfunnel-app" class="cfa"><div class="cfa-loading">' . esc_html__( 'Loading CartFunnel…', 'ai-mcp' ) . '</div></div>';
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'CartFunnel needs WooCommerce for checkout, offers and analytics. Landing and optin steps work without it.', 'ai-mcp' ) . '</p></div>';
		}
		echo '</div>';
	}
}
