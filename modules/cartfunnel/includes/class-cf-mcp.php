<?php
/**
 * MCP tools for CartFunnel. Every tool cf_<action> runs MoshAI_CF_API::run( <action> ), the same
 * code the dashboard uses. An AI can build whole funnels, set products, bumps and offers, run
 * A/B tests, read analytics and import from CartFlows.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_MCP {

	public static function init() {
		add_filter( 'moshai_mcp_tools', array( __CLASS__, 'tools' ), 16 );
		add_filter( 'moshai_mcp_call', array( __CLASS__, 'call' ), 10, 3 );
		add_filter( 'moshai_tool_is_write', array( __CLASS__, 'is_write' ), 10, 3 );
		add_filter( 'moshai_tool_scope', array( __CLASS__, 'scope' ), 10, 3 );
		add_filter( 'moshai_activity_summary', array( __CLASS__, 'summary' ), 10, 4 );
	}

	public static function is_write( $write, $name, $args ) {
		if ( 0 !== strpos( $name, 'cf_' ) ) {
			return $write;
		}
		return ! in_array( substr( $name, 3 ), MoshAI_CF_API::READ, true );
	}

	public static function scope( $scope, $name, $args ) {
		return 0 === strpos( $name, 'cf_' ) ? 'shop' : $scope;
	}

	public static function summary( $s, $tool, $a, $r ) {
		if ( '' !== $s || 0 !== strpos( $tool, 'cf_' ) ) {
			return $s;
		}
		$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
		switch ( $tool ) {
			case 'cf_create_funnel':
				return 'CartFunnel: created funnel "' . ( isset( $a['title'] ) ? $a['title'] : '' ) . '"';
			case 'cf_update_step':
				return 'CartFunnel: updated step "' . get_the_title( $id ) . '"';
			case 'cf_delete_funnel':
				return 'CartFunnel: deleted funnel #' . $id;
			case 'cf_delete_step':
				return 'CartFunnel: deleted step #' . $id;
			case 'cf_import_cartflows':
				return 'CartFunnel: imported funnels from CartFlows';
		}
		return 'CartFunnel: ' . str_replace( '_', ' ', substr( $tool, 3 ) ) . ( $id ? ' #' . $id : '' );
	}

	public static function tools( $tools ) {
		$t    = 'MoshAI_MCP';
		$id   = array( 'type' => 'integer' );
		$prod = array(
			'type'        => 'array',
			'description' => 'Products: [{"product": 12, "quantity": 1, "discount_type": "none|percent|amount|price", "discount_value": 0, "default": false}]',
			'items'       => array( 'type' => 'object' ),
		);

		$tools[] = $t::tool( 'cf_list_funnels', 'List CartFunnel funnels (sales funnels) with status, step types and URL.', array( 'search' => array( 'type' => 'string' ), 'status' => array( 'type' => 'string', 'enum' => array( 'live', 'draft' ) ), 'page' => $id ) );
		$tools[] = $t::tool( 'cf_get_funnel', 'One funnel: every step (id, type, title, URL, editor link, A/B variants, what it sells) and 30-day stats.', array( 'id' => $id, 'days' => $id ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_list_templates', 'Funnel templates for cf_create_funnel: blank, checkout, sales, upsell, leads, webinar.' );
		$tools[] = $t::tool(
			'cf_create_funnel',
			'Create a funnel from a template. Each step gets a ready page (Elementor layout when Elementor is active). products go to the checkout step.',
			array(
				'title'    => array( 'type' => 'string' ),
				'template' => array( 'type' => 'string', 'enum' => array_keys( MoshAI_CF_Templates::funnels() ) ),
				'products' => $prod,
				'status'   => array( 'type' => 'string', 'enum' => array( 'live', 'draft' ) ),
			),
			array( 'title' )
		);
		$tools[] = $t::tool( 'cf_update_funnel', 'Rename a funnel or set it live / draft (draft steps are only visible to editors).', array( 'id' => $id, 'title' => array( 'type' => 'string' ), 'status' => array( 'type' => 'string', 'enum' => array( 'live', 'draft' ) ) ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_duplicate_funnel', 'Copy a funnel with all its steps and pages (the copy is a draft).', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_delete_funnel', 'Move a funnel and its step pages to the Trash.', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool(
			'cf_add_step',
			'Add a step to a funnel. type: landing, optin, checkout, upsell, downsell, thankyou. position: 0-based index (default: at the end, before a final thank-you step).',
			array(
				'funnel'   => $id,
				'type'     => array( 'type' => 'string', 'enum' => array_keys( MoshAI_CF_Data::types() ) ),
				'title'    => array( 'type' => 'string' ),
				'position' => $id,
				'settings' => array( 'type' => 'object' ),
			),
			array( 'funnel', 'type' )
		);
		$tools[] = $t::tool( 'cf_get_step', 'One step with every setting (products, order bumps, offer, fields, layout, navigation, A/B) and the shortcodes it uses.', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool(
			'cf_update_step',
			'Change a step. title, slug, settings (replaces whole keys) and/or changes (dot paths). Checkout keys: products, product_options (none|single|multiple), allow_quantity, keep_cart, bumps [{product, quantity, discount_type, discount_value, title, label, description, position: before_checkout|after_customer|before_payment|after_payment, enabled}], layout (two-column|one-column|two-step|modern), primary_color, button_text, heading, coupon_field, order_notes, fields {"billing_company": {"enabled": 0}, "billing_phone": {"required": 1, "label": "Phone", "width": "half"}}. Upsell/downsell: product, quantity, discount_type, discount_value, yes_next, no_next, yes_text, no_text. Optin: fields {first_name,last_name,phone}, button_text, webhook_url, consent. Thank you: order_details, message, redirect_url. All: template (canvas|full_width|theme), noindex, custom_css, next_step.',
			array(
				'id'       => $id,
				'title'    => array( 'type' => 'string' ),
				'slug'     => array( 'type' => 'string' ),
				'settings' => array( 'type' => 'object' ),
				'changes'  => array( 'type' => 'object', 'description' => 'dot path => value, e.g. {"bumps.0.title": "Add the workbook"}' ),
			),
			array( 'id' )
		);
		$tools[] = $t::tool( 'cf_reorder_steps', 'Set the order of a funnel\'s steps.', array( 'funnel' => $id, 'order' => array( 'type' => 'array', 'items' => $id ) ), array( 'funnel', 'order' ) );
		$tools[] = $t::tool( 'cf_duplicate_step', 'Copy a step (page and settings) right after itself.', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_delete_step', 'Move a step to the Trash and take it out of its funnel.', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool(
			'cf_ab_test',
			'A/B split test a step. do: start (creates variant B if needed), add_variant, split ({"<step id>": 50, ...} must add up to 100), winner (winner = step id; the others go to Trash), pause, resume.',
			array(
				'id'     => $id,
				'do'     => array( 'type' => 'string', 'enum' => array( 'start', 'add_variant', 'split', 'winner', 'pause', 'resume' ) ),
				'split'  => array( 'type' => 'object' ),
				'winner' => $id,
			),
			array( 'id', 'do' )
		);
		$tools[] = $t::tool( 'cf_get_analytics', 'Funnel analytics for the last N days: visits, unique visitors, conversions, conversion rate, revenue, order bumps and offers per step (A/B variants included), plus a daily series.', array( 'id' => $id, 'days' => $id ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_get_dashboard', 'Store-wide funnel results for the last N days: revenue, orders, visits, conversion rate, top funnels, latest funnel orders.', array( 'days' => $id ) );
		$tools[] = $t::tool( 'cf_list_leads', 'Emails collected by optin steps (one funnel or all).', array( 'id' => $id, 'page' => $id ) );
		$tools[] = $t::tool( 'cf_get_settings', 'CartFunnel settings (Store Checkout funnel, step URL base, noindex, analytics) and CartFlows status.' );
		$tools[] = $t::tool( 'cf_update_settings', 'Change CartFunnel settings: {"changes": {"store_checkout": <funnel id or 0>, "slug_base": "funnel", "noindex": 1, "exclude_admins": 1, "primary_color": "#f06335"}}. store_checkout sends the WooCommerce checkout page to that funnel\'s checkout step.', array( 'changes' => array( 'type' => 'object' ) ), array( 'changes' ) );
		$tools[] = $t::tool( 'cf_search_products', 'Find WooCommerce products for funnels by name or SKU (or ids).', array( 'search' => array( 'type' => 'string' ), 'ids' => array( 'type' => 'array', 'items' => $id ) ) );
		$tools[] = $t::tool( 'cf_list_checkout_fields', 'WooCommerce checkout fields (keys for the field editor in cf_update_step settings.fields).' );
		$tools[] = $t::tool( 'cf_export_funnel', 'Export a funnel (steps, page content, Elementor layouts, settings) as JSON.', array( 'id' => $id ), array( 'id' ) );
		$tools[] = $t::tool( 'cf_import_funnel', 'Import a funnel from cf_export_funnel JSON (arrives as a draft).', array( 'data' => array( 'type' => 'object' ) ), array( 'data' ) );
		$tools[] = $t::tool( 'cf_get_cartflows_status', 'CartFlows funnels on this site and which ones were already imported into CartFunnel.' );
		$tools[] = $t::tool( 'cf_import_cartflows', 'Copy CartFlows funnels into CartFunnel (steps, pages, Elementor layouts, products, order bumps, offers). id = one CartFlows funnel, 0 = all. CartFlows is not changed. Imports arrive as drafts.', array( 'id' => $id ) );
		return $tools;
	}

	public static function call( $result, $name, $a ) {
		if ( null !== $result || 0 !== strpos( $name, 'cf_' ) ) {
			return $result;
		}
		return MoshAI_CF_API::run( substr( $name, 3 ), is_array( $a ) ? $a : array() );
	}
}
