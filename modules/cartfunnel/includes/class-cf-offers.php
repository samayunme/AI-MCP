<?php
/**
 * Upsell and downsell steps after the order.
 *
 * Accepting an offer:
 *   - Orders not paid yet with an offline method (bank transfer, cheque, cash on delivery): the
 *     offer is added straight to the same order. True one click.
 *   - Orders paid online: a separate order is created for the offer and the customer pays it on
 *     the WooCommerce pay page (saved cards make that one or two clicks), then continues the funnel.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Offers {

	const OFFLINE = array( 'bacs', 'cheque', 'cod' );

	public static function init() {
		add_action( 'cartfunnel_route_step', array( __CLASS__, 'route' ), 10, 2 );
		add_shortcode( 'cartfunnel_offer_product', array( __CLASS__, 'sc_product' ) );
		add_shortcode( 'cartfunnel_offer_yes', array( __CLASS__, 'sc_yes' ) );
		add_shortcode( 'cartfunnel_offer_no', array( __CLASS__, 'sc_no' ) );
	}

	public static function is_offer( $type ) {
		return 'upsell' === $type || 'downsell' === $type;
	}

	public static function route( $p, $type ) {
		if ( ! self::is_offer( $type ) || empty( $_GET['cf_offer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$choice = 'yes' === $_GET['cf_offer'] ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification
		$order  = MoshAI_CF_Front::order_from_request();
		if ( ! $order ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$done_key = '_cf_offer_' . MoshAI_CF_Data::control( $p->ID );
		if ( $order->get_meta( $done_key ) ) {
			$url = MoshAI_CF_Front::next_url( $p->ID, (string) $order->get_meta( $done_key ) );
			wp_safe_redirect( $url ? $url : home_url( '/' ) );
			exit;
		}
		$order->update_meta_data( $done_key, $choice );
		$order->save();
		if ( 'no' === $choice ) {
			$order->add_order_note( sprintf( /* translators: %s step title */ __( 'CartFunnel: offer "%s" declined.', 'ai-mcp' ), get_the_title( $p->ID ) ) );
			$url = MoshAI_CF_Front::next_url( $p->ID, 'no' );
			wp_safe_redirect( $url ? $url : $order->get_checkout_order_received_url() );
			exit;
		}
		$url = self::accept( $order, $p->ID );
		wp_safe_redirect( $url );
		exit;
	}

	/** Offer product, quantity and price for a step. */
	public static function offer( $step_id ) {
		$s = MoshAI_CF_Data::step_settings( $step_id );
		$p = $s['product'] ? wc_get_product( (int) $s['product'] ) : null;
		if ( $p && $p->is_type( 'variable' ) ) {
			$children = $p->get_children();
			$p        = $children ? wc_get_product( $children[0] ) : null;
		}
		if ( ! $p ) {
			return null;
		}
		$qty = max( 1, (int) $s['quantity'] );
		return array(
			'product'  => $p,
			'quantity' => $qty,
			'unit'     => MoshAI_CF_Checkout::price( $p, $s['discount_type'], $s['discount_value'] ),
			'regular'  => (float) $p->get_price(),
		);
	}

	private static function can_merge( $order ) {
		return ! $order->get_date_paid() && in_array( $order->get_payment_method(), self::OFFLINE, true ) && in_array( $order->get_status(), array( 'pending', 'on-hold', 'processing' ), true );
	}

	public static function accept( $order, $step_id ) {
		$offer = self::offer( $step_id );
		$next  = MoshAI_CF_Front::next_url( $step_id, 'yes' );
		$next  = $next ? $next : $order->get_checkout_order_received_url();
		if ( ! $offer ) {
			return $next;
		}
		$total = $offer['unit'] * $offer['quantity'];
		$title = get_the_title( $step_id );
		if ( self::can_merge( $order ) ) {
			$item_id = $order->add_product(
				$offer['product'],
				$offer['quantity'],
				array(
					'subtotal' => $total,
					'total'    => $total,
				)
			);
			if ( $item_id ) {
				wc_add_order_item_meta( $item_id, '_cf_offer', MoshAI_CF_Data::control( $step_id ) );
			}
			$order->calculate_totals();
			$order->add_order_note( sprintf( /* translators: 1: product, 2: step */ __( 'CartFunnel: offer accepted, %1$s added to this order (%2$s).', 'ai-mcp' ), $offer['product']->get_name(), $title ) );
			$order->save();
			MoshAI_CF_Analytics::conversion( $step_id, $total );
			return $next;
		}
		// Paid online: the offer becomes its own order, paid on the WooCommerce pay page.
		$child = wc_create_order(
			array(
				'customer_id' => $order->get_customer_id(),
				'created_via' => 'cartfunnel',
			)
		);
		if ( is_wp_error( $child ) ) {
			return $next;
		}
		$child->set_address( $order->get_address( 'billing' ), 'billing' );
		$child->set_address( $order->get_address( 'shipping' ), 'shipping' );
		$child->add_product(
			$offer['product'],
			$offer['quantity'],
			array(
				'subtotal' => $total,
				'total'    => $total,
			)
		);
		$child->set_payment_method( $order->get_payment_method() );
		$child->set_currency( $order->get_currency() );
		$child->calculate_totals();
		$child->update_meta_data( '_cf_flow', $order->get_meta( '_cf_flow' ) );
		$child->update_meta_data( '_cf_step', (int) $step_id );
		$child->update_meta_data( '_cf_parent_order', $order->get_id() );
		$child->update_meta_data( '_cf_next_url', esc_url_raw( $next ) );
		$child->set_status( 'pending', __( 'CartFunnel offer order, waiting for payment.', 'ai-mcp' ) );
		$child->save();
		$order->add_order_note( sprintf( /* translators: 1: product, 2: order number */ __( 'CartFunnel: offer accepted, %1$s. Payment requested in order #%2$s.', 'ai-mcp' ), $offer['product']->get_name(), $child->get_order_number() ) );
		if ( (float) $child->get_total() <= 0 ) {
			$child->payment_complete();
			return $next;
		}
		return $child->get_checkout_payment_url();
	}

	/* ---------- Shortcodes ---------- */

	private static function step() {
		$p = MoshAI_CF_Front::current();
		return ( $p && self::is_offer( MoshAI_CF_Data::step_type( $p->ID ) ) ) ? $p : null;
	}

	public static function sc_product( $atts ) {
		$p = self::step();
		if ( ! $p ) {
			return '';
		}
		$offer = self::offer( $p->ID );
		if ( ! $offer ) {
			return current_user_can( 'edit_posts' ) ? '<p class="cf-admin-note">' . esc_html__( 'CartFunnel: pick the offer product in this step\'s settings.', 'ai-mcp' ) . '</p>' : '';
		}
		$atts  = shortcode_atts(
			array(
				'image'       => 'yes',
				'description' => 'yes',
			),
			$atts,
			'cartfunnel_offer_product'
		);
		$prod  = $offer['product'];
		$total = $offer['unit'] * $offer['quantity'];
		$reg   = $offer['regular'] * $offer['quantity'];
		$h     = '<div class="cf-offer-card">';
		if ( 'yes' === $atts['image'] && $prod->get_image_id() ) {
			$h .= '<div class="cf-offer-img">' . $prod->get_image( 'woocommerce_single' ) . '</div>';
		}
		$h .= '<div class="cf-offer-info"><h3 class="cf-offer-title">' . esc_html( $prod->get_name() ) . ( $offer['quantity'] > 1 ? ' &times; ' . (int) $offer['quantity'] : '' ) . '</h3>';
		$h .= '<p class="cf-offer-price">' . ( $total < $reg ? wc_format_sale_price( $reg, $total ) : wc_price( $total ) ) . '</p>';
		if ( 'yes' === $atts['description'] ) {
			$desc = $prod->get_short_description() ? $prod->get_short_description() : wp_trim_words( wp_strip_all_tags( $prod->get_description() ), 40 );
			$h   .= $desc ? '<div class="cf-offer-desc">' . wp_kses_post( wpautop( $desc ) ) . '</div>' : '';
		}
		return wp_kses_post( $h . '</div></div>' );
	}

	private static function link( $choice, $atts, $tag ) {
		$p = self::step();
		if ( ! $p ) {
			return '';
		}
		$s    = MoshAI_CF_Data::step_settings( $p->ID );
		$atts = shortcode_atts(
			array(
				'text'  => 'yes' === $choice ? $s['yes_text'] : $s['no_text'],
				'class' => '',
			),
			$atts,
			$tag
		);
		$url  = add_query_arg( array_merge( MoshAI_CF_Front::passthrough(), array( 'cf_offer' => $choice ) ), get_permalink( $p->ID ) );
		if ( ! MoshAI_CF_Front::order_from_request() ) {
			$url = '#';
		}
		$cls = 'yes' === $choice ? 'cf-button cf-offer-yes' : 'cf-offer-no';
		return '<a class="' . esc_attr( trim( $cls . ' ' . $atts['class'] ) ) . '" href="' . esc_url( $url ) . '" rel="nofollow">' . esc_html( $atts['text'] ) . '</a>';
	}

	public static function sc_yes( $atts ) {
		return self::link( 'yes', $atts, 'cartfunnel_offer_yes' );
	}

	public static function sc_no( $atts ) {
		return self::link( 'no', $atts, 'cartfunnel_offer_no' );
	}
}
