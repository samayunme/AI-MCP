<?php
/**
 * Checkout steps: their own products and prices, order bumps, product options (let buyers pick
 * products and quantities), field editor, layouts, button text, Store Checkout (replaces the
 * WooCommerce checkout page) and the hand-off to the next step after the order.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Checkout {

	/** @var int|null Checkout step for this request (cached). */
	private static $step = null;

	public static function init() {
		add_shortcode( 'cartfunnel_checkout', array( __CLASS__, 'sc_checkout' ) );
		add_filter( 'woocommerce_is_checkout', array( __CLASS__, 'is_checkout' ) );
		add_action( 'template_redirect', array( __CLASS__, 'store_checkout' ), 6 );
		add_action( 'cartfunnel_route_step', array( __CLASS__, 'setup' ), 10, 2 );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'hidden_field' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'prices' ), 20 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 50 );
		add_filter( 'woocommerce_enable_order_notes_field', array( __CLASS__, 'order_notes' ), 50 );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'button_text' ), 50 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_processed' ), 10, 3 );
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'received_url' ), 50, 2 );
		add_action( 'wc_ajax_cartfunnel_bump', array( __CLASS__, 'ajax_bump' ) );
		add_action( 'wc_ajax_cartfunnel_options', array( __CLASS__, 'ajax_options' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		// Order bumps, in the position each bump asks for.
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'bumps_before_checkout' ), 20 );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'bumps_after_customer' ), 20 );
		add_action( 'woocommerce_review_order_before_payment', array( __CLASS__, 'bumps_before_payment' ), 20 );
		add_action( 'woocommerce_review_order_after_payment', array( __CLASS__, 'bumps_after_payment' ), 20 );
		add_action( 'woocommerce_checkout_before_order_review_heading', array( __CLASS__, 'product_options' ), 5 );
	}

	/* ---------- Context ---------- */

	/** Checkout step this request belongs to: the page itself, the posted checkout or the AJAX refresh. */
	public static function step() {
		if ( null !== self::$step ) {
			return self::$step;
		}
		$id = 0;
		$p  = MoshAI_CF_Front::current();
		if ( $p ) {
			$id = (int) $p->ID;
		} elseif ( isset( $_POST['_cartfunnel_step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$id = absint( $_POST['_cartfunnel_step'] ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( isset( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$data = array();
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore
			$id = isset( $data['_cartfunnel_step'] ) ? absint( $data['_cartfunnel_step'] ) : 0;
		}
		if ( $id && ( ! MoshAI_CF_Data::step( $id ) || 'checkout' !== MoshAI_CF_Data::step_type( $id ) ) ) {
			$id = 0;
		}
		if ( did_action( 'wp' ) || wp_doing_ajax() || isset( $_GET['wc-ajax'] ) ) { // phpcs:ignore
			self::$step = $id;
		}
		return $id;
	}

	public static function settings() {
		$id = self::step();
		return $id ? MoshAI_CF_Data::step_settings( $id ) : null;
	}

	public static function is_checkout( $is ) {
		$p = MoshAI_CF_Front::current();
		if ( $p && 'checkout' === MoshAI_CF_Data::step_type( $p->ID ) ) {
			return true;
		}
		return $is;
	}

	public static function body_class( $classes ) {
		$s = self::settings();
		if ( $s && MoshAI_CF_Front::current() ) {
			$classes[] = 'cf-layout-' . $s['layout'];
			$classes[] = 'woocommerce-checkout';
		}
		return $classes;
	}

	/* ---------- Store Checkout: the WooCommerce checkout page goes to a funnel ---------- */

	public static function store_checkout() {
		$flow = (int) MoshAI_CF_Data::setting( 'store_checkout' );
		if ( ! $flow || MoshAI_CF_Front::current() || wp_doing_ajax() || ! function_exists( 'is_checkout' ) ) {
			return;
		}
		if ( ! is_checkout() || is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) || isset( $_GET['pay_for_order'] ) ) { // phpcs:ignore
			return;
		}
		$f = MoshAI_CF_Data::flow( $flow );
		if ( ! $f || 'publish' !== $f->post_status ) {
			return;
		}
		$step = MoshAI_CF_Data::first_step_of_type( $flow, 'checkout' );
		if ( $step ) {
			wp_safe_redirect( add_query_arg( 'cf_store', 1, get_permalink( $step ) ) );
			exit;
		}
	}

	/* ---------- Cart setup when a checkout step opens ---------- */

	public static function setup( $p, $type ) {
		if ( 'checkout' !== $type || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		self::$step = (int) $p->ID;
		$s          = MoshAI_CF_Data::step_settings( $p->ID );
		if ( empty( $s['coupon_field'] ) ) {
			remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		}
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		$store = isset( $_GET['cf_store'] ) || ! empty( $s['keep_cart'] ); // phpcs:ignore
		if ( ! $s['products'] || ( $store && ! WC()->cart->is_empty() ) ) {
			return; // Use whatever is already in the cart.
		}
		if ( isset( $_GET['add-to-cart'] ) ) { // phpcs:ignore
			return;
		}
		$rows = $s['products'];
		if ( 'single' === $s['product_options'] ) {
			$pick = $rows[0];
			foreach ( $rows as $r ) {
				if ( ! empty( $r['default'] ) ) {
					$pick = $r;
					break;
				}
			}
			$rows = array( $pick );
		} elseif ( 'multiple' === $s['product_options'] ) {
			$def  = array_values( array_filter( $rows, function ( $r ) {
				return ! empty( $r['default'] );
			} ) );
			$rows = $def ? $def : array( $rows[0] );
		}
		WC()->cart->empty_cart();
		foreach ( $rows as $r ) {
			self::add( $r, $p->ID );
		}
	}

	/** Price after a discount. type: none, percent (off), amount (off), price (fixed price). */
	public static function price( $product, $type, $value ) {
		$base = (float) $product->get_price();
		switch ( $type ) {
			case 'percent':
				return max( 0, round( $base * ( 1 - min( 100, (float) $value ) / 100 ), wc_get_price_decimals() ) );
			case 'amount':
				return max( 0, $base - (float) $value );
			case 'price':
				return max( 0, (float) $value );
		}
		return $base;
	}

	/** Adds a product row to the cart with CartFunnel data. Handles variations and variable parents. */
	public static function add( $row, $step_id, $extra = array() ) {
		$product = wc_get_product( (int) $row['product'] );
		if ( ! $product || ! $product->is_purchasable() ) {
			return false;
		}
		$parent    = $product->get_id();
		$variation = 0;
		$attrs     = array();
		if ( $product->is_type( 'variation' ) ) {
			$parent    = $product->get_parent_id();
			$variation = $product->get_id();
			$attrs     = $product->get_variation_attributes();
		} elseif ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && $child->is_purchasable() && $child->is_in_stock() ) {
					$variation = $child->get_id();
					$attrs     = $child->get_variation_attributes();
					$product   = $child;
					break;
				}
			}
			if ( ! $variation ) {
				return false;
			}
		}
		$data = array_merge(
			array(
				'cf_step' => (int) $step_id,
				'cf_row'  => (int) $row['product'],
			),
			$extra
		);
		if ( ! empty( $row['discount_type'] ) && 'none' !== $row['discount_type'] ) {
			$data['cf_price'] = self::price( $product, $row['discount_type'], isset( $row['discount_value'] ) ? $row['discount_value'] : 0 );
		}
		try {
			return WC()->cart->add_to_cart( $parent, max( 1, (int) ( isset( $row['quantity'] ) ? $row['quantity'] : 1 ) ), $variation, $attrs, $data );
		} catch ( Exception $e ) {
			return false;
		}
	}

	public static function prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['cf_price'] ) && isset( $item['data'] ) && is_object( $item['data'] ) ) {
				$item['data']->set_price( (float) $item['cf_price'] );
			}
		}
	}

	/* ---------- Checkout output ---------- */

	public static function sc_checkout( $atts ) {
		$p = MoshAI_CF_Front::current();
		if ( ! $p || 'checkout' !== MoshAI_CF_Data::step_type( $p->ID ) ) {
			return current_user_can( 'edit_posts' ) ? '<p class="cf-admin-note">' . esc_html__( 'CartFunnel: the checkout form only works on checkout steps.', 'ai-mcp' ) . '</p>' : '';
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		$s = MoshAI_CF_Data::step_settings( $p->ID );
		$h = '';
		if ( WC()->cart->is_empty() && current_user_can( 'edit_posts' ) ) {
			$h .= '<p class="cf-admin-note">' . esc_html__( 'CartFunnel: the cart is empty. Add products to this checkout step (Products tab), or open it after adding something to the cart.', 'ai-mcp' ) . '</p>';
		}
		if ( ! empty( $s['heading'] ) ) {
			$h .= '<h3 class="cf-checkout-heading">' . esc_html( $s['heading'] ) . '</h3>';
		}
		$trust = '<div class="cf-trust"><span class="cf-trust-item"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Zm-1 14-4-4 1.4-1.4 2.6 2.6 5.6-5.6L18 9l-7 7Z"/></svg>' . esc_html__( 'Secure checkout', 'ai-mcp' ) . '</span><span class="cf-trust-item"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 9V7A5 5 0 0 0 7 7v2H5v13h14V9h-2Zm-8-2a3 3 0 0 1 6 0v2H9V7Zm4 10.7V19h-2v-1.3a2 2 0 1 1 2 0Z"/></svg>' . esc_html__( 'Encrypted payment details', 'ai-mcp' ) . '</span></div>';
		$trust = apply_filters( 'cartfunnel_checkout_trust', $trust, $p->ID );
		return $h . '<div class="cf-checkout cf-layout-' . esc_attr( $s['layout'] ) . '">' . $trust . do_shortcode( '[woocommerce_checkout]' ) . '</div>';
	}

	public static function hidden_field() {
		$id = self::step();
		if ( $id ) {
			echo '<input type="hidden" name="_cartfunnel_step" value="' . esc_attr( $id ) . '">';
		}
	}

	public static function button_text( $text ) {
		$s = self::settings();
		return ( $s && ! empty( $s['button_text'] ) ) ? $s['button_text'] : $text;
	}

	public static function order_notes( $on ) {
		$s = self::settings();
		return ( $s && empty( $s['order_notes'] ) ) ? false : $on;
	}

	/** Field editor: hide, require, relabel and resize billing / shipping fields. */
	public static function fields( $fields ) {
		$s = self::settings();
		if ( ! $s ) {
			return $fields;
		}
		if ( empty( $s['order_notes'] ) ) {
			unset( $fields['order']['order_comments'] );
		}
		if ( empty( $s['fields'] ) ) {
			return $fields;
		}
		foreach ( array( 'billing', 'shipping', 'account', 'order' ) as $group ) {
			if ( empty( $fields[ $group ] ) ) {
				continue;
			}
			$half = 0;
			foreach ( $fields[ $group ] as $key => $f ) {
				if ( ! isset( $s['fields'][ $key ] ) ) {
					continue;
				}
				$o = $s['fields'][ $key ];
				if ( isset( $o['enabled'] ) && ! $o['enabled'] && 'billing_email' !== $key ) {
					unset( $fields[ $group ][ $key ] );
					continue;
				}
				if ( isset( $o['required'] ) ) {
					$fields[ $group ][ $key ]['required'] = (bool) $o['required'];
				}
				if ( isset( $o['label'] ) && '' !== $o['label'] ) {
					$fields[ $group ][ $key ]['label'] = $o['label'];
				}
				if ( isset( $o['placeholder'] ) && '' !== $o['placeholder'] ) {
					$fields[ $group ][ $key ]['placeholder'] = $o['placeholder'];
				}
				if ( isset( $o['priority'] ) && $o['priority'] ) {
					$fields[ $group ][ $key ]['priority'] = (int) $o['priority'];
				}
				if ( isset( $o['width'] ) ) {
					$cls = isset( $fields[ $group ][ $key ]['class'] ) ? (array) $fields[ $group ][ $key ]['class'] : array();
					$cls = array_diff( $cls, array( 'form-row-wide', 'form-row-first', 'form-row-last' ) );
					if ( 'half' === $o['width'] ) {
						$cls[] = 0 === $half % 2 ? 'form-row-first' : 'form-row-last';
						$half++;
					} else {
						$cls[] = 'form-row-wide';
					}
					$fields[ $group ][ $key ]['class'] = array_values( $cls );
				}
			}
		}
		return $fields;
	}

	/** The list of WooCommerce checkout fields, for the field editor. */
	public static function field_list() {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}
		$out = array();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$country = WC()->countries->get_base_country();
			foreach ( WC()->countries->get_address_fields( $country, $group . '_' ) as $key => $f ) {
				$out[] = array(
					'key'      => $key,
					'group'    => $group,
					'label'    => isset( $f['label'] ) ? wp_strip_all_tags( (string) $f['label'] ) : $key,
					'required' => ! empty( $f['required'] ),
				);
			}
		}
		$out[] = array(
			'key'      => 'order_comments',
			'group'    => 'order',
			'label'    => __( 'Order notes', 'ai-mcp' ),
			'required' => false,
		);
		return $out;
	}

	/* ---------- Order hand-off ---------- */

	public static function line_item( $item, $cart_key, $values, $order ) {
		if ( ! empty( $values['cf_bump'] ) ) {
			$item->add_meta_data( '_cf_bump', sanitize_key( $values['cf_bump'] ), true );
		}
	}

	public static function order_processed( $order_id, $posted, $order ) {
		$step = self::step();
		if ( ! $step ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		$control = MoshAI_CF_Data::control( $step );
		$order->update_meta_data( '_cf_flow', MoshAI_CF_Data::step_flow( $control ) );
		$order->update_meta_data( '_cf_step', $step );
		$next = MoshAI_CF_Front::next_step( $step );
		if ( $next ) {
			$url = add_query_arg(
				array(
					'cf_order' => $order->get_id(),
					'cf_key'   => $order->get_order_key(),
				),
				get_permalink( $next )
			);
			$order->update_meta_data( '_cf_next_url', esc_url_raw( $url ) );
		}
		$order->save();
	}

	/** After payment the customer lands on the next funnel step instead of the order-received page. */
	public static function received_url( $url, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $url;
		}
		$next = (string) $order->get_meta( '_cf_next_url' );
		return $next ? $next : $url;
	}

	/* ---------- Order bumps ---------- */

	public static function bumps_before_checkout() {
		self::bumps( 'before_checkout' );
	}

	public static function bumps_after_customer() {
		self::bumps( 'after_customer' );
	}

	public static function bumps_before_payment() {
		self::bumps( 'before_payment' );
	}

	public static function bumps_after_payment() {
		self::bumps( 'after_payment' );
	}

	private static function in_cart( $key, $value ) {
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item[ $key ] ) && (string) $item[ $key ] === (string) $value ) {
				return true;
			}
		}
		return false;
	}

	public static function bumps( $position ) {
		$id = self::step();
		$s  = $id ? MoshAI_CF_Data::step_settings( $id ) : null;
		if ( ! $s || empty( $s['bumps'] ) || ! WC()->cart ) {
			return;
		}
		foreach ( $s['bumps'] as $b ) {
			if ( empty( $b['enabled'] ) || $b['position'] !== $position ) {
				continue;
			}
			$product = wc_get_product( (int) $b['product'] );
			if ( ! $product || ! $product->is_purchasable() ) {
				continue;
			}
			$price   = self::price( $product, $b['discount_type'], $b['discount_value'] ) * max( 1, (int) $b['quantity'] );
			$regular = (float) $product->get_price() * max( 1, (int) $b['quantity'] );
			$html    = $price < $regular ? wc_format_sale_price( $regular, $price ) : wc_price( $price );
			$checked = self::in_cart( 'cf_bump', $b['id'] );
			$style   = $b['color'] ? ' style="--cf-bump:' . esc_attr( $b['color'] ) . '"' : '';
			echo '<div class="cf-bump' . ( $checked ? ' is-on' : '' ) . '" data-bump="' . esc_attr( $b['id'] ) . '"' . $style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<label class="cf-bump-head"><input type="checkbox" class="cf-bump-toggle" data-step="' . esc_attr( $id ) . '" data-bump="' . esc_attr( $b['id'] ) . '"' . checked( $checked, true, false ) . '> <span>' . esc_html( $b['label'] ) . '</span></label>';
			echo '<div class="cf-bump-body">';
			if ( $b['image'] && $product->get_image_id() ) {
				echo '<div class="cf-bump-img">' . wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ) . '</div>';
			}
			echo '<div class="cf-bump-text"><strong class="cf-bump-title">' . esc_html( $b['title'] ? $b['title'] : $product->get_name() ) . '</strong> <span class="cf-bump-price">' . wp_kses_post( $html ) . '</span>';
			if ( $b['description'] ) {
				echo '<div class="cf-bump-desc">' . wp_kses_post( wpautop( $b['description'] ) ) . '</div>';
			}
			echo '</div></div></div>';
		}
	}

	private static function verify() {
		if ( ! check_ajax_referer( 'cartfunnel_front', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Please refresh the page and try again.', 'ai-mcp' ) ), 403 );
		}
		$step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		if ( ! $step || 'checkout' !== MoshAI_CF_Data::step_type( $step ) || ! MoshAI_CF_Data::step( $step ) ) {
			wp_send_json_error( array( 'message' => 'Unknown step.' ), 400 );
		}
		return $step;
	}

	public static function ajax_bump() {
		$step = self::verify();
		$bid  = isset( $_POST['bump'] ) ? sanitize_key( wp_unslash( $_POST['bump'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$on   = ! empty( $_POST['on'] ) && 'false' !== $_POST['on']; // phpcs:ignore
		$s    = MoshAI_CF_Data::step_settings( $step );
		$bump = null;
		foreach ( $s['bumps'] as $b ) {
			if ( $b['id'] === $bid ) {
				$bump = $b;
			}
		}
		if ( ! $bump ) {
			wp_send_json_error( array( 'message' => 'Unknown order bump.' ), 400 );
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( isset( $item['cf_bump'] ) && $item['cf_bump'] === $bid ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		if ( $on ) {
			self::add( $bump, $step, array( 'cf_bump' => $bid ) );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'on' => $on ) );
	}

	/* ---------- Product options ---------- */

	public static function product_options() {
		$id = self::step();
		$s  = $id ? MoshAI_CF_Data::step_settings( $id ) : null;
		if ( ! $s || ! $s['products'] || ( 'none' === $s['product_options'] && empty( $s['allow_quantity'] ) ) || ! MoshAI_CF_Front::current() ) {
			return;
		}
		$in   = array();
		$qtys = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item['cf_row'] ) && empty( $item['cf_bump'] ) ) {
				$in[]                          = (int) $item['cf_row'];
				$qtys[ (int) $item['cf_row'] ] = (int) $item['quantity'];
			}
		}
		$type = 'single' === $s['product_options'] ? 'radio' : 'checkbox';
		echo '<div class="cf-options" data-step="' . esc_attr( $id ) . '" data-mode="' . esc_attr( $s['product_options'] ) . '"><h3>' . esc_html( 'none' === $s['product_options'] ? __( 'Your products', 'ai-mcp' ) : __( 'Choose your option', 'ai-mcp' ) ) . '</h3>';
		foreach ( $s['products'] as $r ) {
			$product = wc_get_product( (int) $r['product'] );
			if ( ! $product ) {
				continue;
			}
			$on    = in_array( (int) $r['product'], $in, true );
			$price = self::price( $product, $r['discount_type'], $r['discount_value'] );
			$qty   = isset( $qtys[ (int) $r['product'] ] ) ? $qtys[ (int) $r['product'] ] : (int) $r['quantity'];
			echo '<label class="cf-option' . ( $on ? ' is-on' : '' ) . '">';
			if ( 'none' !== $s['product_options'] ) {
				echo '<input type="' . esc_attr( $type ) . '" name="cf_option" value="' . esc_attr( $r['product'] ) . '"' . checked( $on, true, false ) . '>';
			}
			echo '<span class="cf-option-img">' . wp_kses_post( $product->get_image( 'thumbnail' ) ) . '</span><span class="cf-option-name">' . esc_html( $product->get_name() ) . '</span><span class="cf-option-price">' . wp_kses_post( $price < (float) $product->get_price() ? wc_format_sale_price( (float) $product->get_price(), $price ) : wc_price( $price ) ) . '</span>';
			if ( ! empty( $s['allow_quantity'] ) ) {
				echo '<input type="number" class="cf-option-qty" min="1" step="1" value="' . esc_attr( max( 1, $qty ) ) . '" data-product="' . esc_attr( $r['product'] ) . '">';
			}
			echo '</label>';
		}
		echo '</div>';
	}

	public static function ajax_options() {
		$step = self::verify();
		$s    = MoshAI_CF_Data::step_settings( $step );
		$pick = isset( $_POST['items'] ) ? (array) wp_unslash( $_POST['items'] ) : array(); // phpcs:ignore
		$rows = array();
		foreach ( $s['products'] as $r ) {
			$rows[ (int) $r['product'] ] = $r;
		}
		$chosen = array();
		foreach ( $pick as $it ) {
			$pid = isset( $it['product'] ) ? absint( $it['product'] ) : 0;
			if ( ! isset( $rows[ $pid ] ) ) {
				continue;
			}
			$row = $rows[ $pid ];
			if ( ! empty( $s['allow_quantity'] ) && isset( $it['qty'] ) ) {
				$row['quantity'] = max( 1, min( 999, absint( $it['qty'] ) ) );
			}
			$chosen[] = $row;
		}
		if ( 'single' === $s['product_options'] ) {
			$chosen = array_slice( $chosen, 0, 1 );
		}
		if ( ! $chosen ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one product.', 'ai-mcp' ) ), 400 );
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['cf_row'] ) && empty( $item['cf_bump'] ) ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		foreach ( $chosen as $row ) {
			self::add( $row, $step );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'count' => count( $chosen ) ) );
	}
}
