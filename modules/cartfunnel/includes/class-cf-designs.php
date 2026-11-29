<?php
/**
 * Prebuilt checkout designs: a checkout page and a matching thank-you page per design.
 *
 * Used by the Store Checkout screen (gallery with a live preview) and by REST:
 *   POST ai-mcp/v1/cartfunnel-designs/list    every design with preview HTML
 *   POST ai-mcp/v1/cartfunnel-designs/create  {design, title, store}   new funnel built from a design
 *   POST ai-mcp/v1/cartfunnel-designs/apply   {design, funnel}         restyle an existing funnel
 *
 * Pages are built from simple rows. Headings, text and shortcodes become native Elementor widgets
 * (or blocks without Elementor); badges, cards, quotes, FAQ and next steps are HTML widgets styled
 * by assets/cf-designs.css, which takes its colors from the theme like the rest of CartFunnel.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Designs {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ), 31 );
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ), 20 );
		}
	}

	/* ---------- Designs ---------- */

	public static function designs() {
		$review = __( 'Replace with a real review', 'ai-mcp' );
		$ty_steps = array(
			array( __( 'Check your inbox', 'ai-mcp' ), __( 'Your receipt and order details are on their way.', 'ai-mcp' ) ),
			array( __( 'Log in to your account', 'ai-mcp' ), __( 'Use the email you just ordered with.', 'ai-mcp' ) ),
			array( __( 'Get started', 'ai-mcp' ), __( 'Everything you bought is waiting for you.', 'ai-mcp' ) ),
		);
		$d = array(
			'classic'  => array(
				'name'     => __( 'Classic', 'ai-mcp' ),
				'tag'      => __( 'Two columns', 'ai-mcp' ),
				'desc'     => __( 'Form on the left, order summary on the right. Works for any store.', 'ai-mcp' ),
				'layout'   => 'two-column',
				'width'    => 1140,
				'checkout' => array(
					array( 'h', 2, __( 'Complete your order', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'Thank you! Your order is confirmed', 'ai-mcp' ) ),
					array( 'p', __( 'We have sent the details to your email.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
				),
			),
			'express'  => array(
				'name'     => __( 'Express', 'ai-mcp' ),
				'tag'      => __( 'One column', 'ai-mcp' ),
				'desc'     => __( 'A narrow single column that feels quick on phones and desktops.', 'ai-mcp' ),
				'layout'   => 'one-column',
				'width'    => 720,
				'checkout' => array(
					array( 'eyebrow', __( 'Fast checkout', 'ai-mcp' ) ),
					array( 'h', 2, __( 'Checkout', 'ai-mcp' ) ),
					array( 'p', __( 'Takes less than a minute.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'note', __( 'Questions? Reply to your receipt email and we will help.', 'ai-mcp' ) ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'You are all set', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
					array( 'steps', $ty_steps ),
				),
			),
			'course'   => array(
				'name'     => __( 'Course Enrollment', 'ai-mcp' ),
				'tag'      => __( 'Courses', 'ai-mcp' ),
				'desc'     => __( 'Enrollment headline, what they get, checkout and a short FAQ.', 'ai-mcp' ),
				'layout'   => 'modern',
				'width'    => 1140,
				'checkout' => array(
					array( 'eyebrow', __( 'Enrollment', 'ai-mcp' ) ),
					array( 'h', 1, __( 'You are one step away from starting', 'ai-mcp' ) ),
					array( 'p', __( 'Fill in your details, pay securely and get your login by email.', 'ai-mcp' ) ),
					array( 'badges', array( __( 'Access by email after payment', 'ai-mcp' ), __( 'Learn at your own pace', 'ai-mcp' ), __( 'Works on any device', 'ai-mcp' ) ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'faq', array(
						array( __( 'When do I get access?', 'ai-mcp' ), __( 'Right after payment we email your login details.', 'ai-mcp' ) ),
						array( __( 'Can I study on my phone?', 'ai-mcp' ), __( 'Yes, every lesson works on phone, tablet and desktop.', 'ai-mcp' ) ),
						array( __( 'What if it is not right for me?', 'ai-mcp' ), __( 'See our refund policy for how refunds work.', 'ai-mcp' ) ),
					) ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'Welcome aboard!', 'ai-mcp' ) ),
					array( 'p', __( 'Your enrollment is confirmed. Here is how to start.', 'ai-mcp' ) ),
					array( 'steps', array(
						array( __( 'Check your inbox', 'ai-mcp' ), __( 'Your login details are on their way.', 'ai-mcp' ) ),
						array( __( 'Log in', 'ai-mcp' ), __( 'Use the email you enrolled with.', 'ai-mcp' ) ),
						array( __( 'Start lesson one', 'ai-mcp' ), __( 'Go at your own pace, pick up where you left off.', 'ai-mcp' ) ),
					) ),
					array( 'sc', '[cartfunnel_order_details]' ),
				),
			),
			'trust'    => array(
				'name'     => __( 'Trust Builder', 'ai-mcp' ),
				'tag'      => __( 'Reassurance', 'ai-mcp' ),
				'desc'     => __( 'Security badges, three reassurance cards and customer reviews.', 'ai-mcp' ),
				'layout'   => 'two-column',
				'width'    => 1140,
				'checkout' => array(
					array( 'h', 2, __( 'Checkout with confidence', 'ai-mcp' ) ),
					array( 'badges', array( __( 'Real support team', 'ai-mcp' ), __( 'Clear refund policy', 'ai-mcp' ), __( 'No hidden fees', 'ai-mcp' ) ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'features', array(
						array( 'lock', __( 'Safe payment', 'ai-mcp' ), __( 'Your card details are encrypted and never stored on this site.', 'ai-mcp' ) ),
						array( 'chat', __( 'Help when you need it', 'ai-mcp' ), __( 'Reply to any email from us and a real person answers.', 'ai-mcp' ) ),
						array( 'shield', __( 'No surprises', 'ai-mcp' ), __( 'The total you see is the total you pay.', 'ai-mcp' ) ),
					) ),
					array( 'quotes', array(
						array( __( 'Smooth checkout and exactly what was promised.', 'ai-mcp' ), __( 'Customer name', 'ai-mcp' ), $review ),
						array( __( 'Fast, simple and the support team was great.', 'ai-mcp' ), __( 'Customer name', 'ai-mcp' ), $review ),
					) ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'Thank you for your trust', 'ai-mcp' ) ),
					array( 'p', __( 'Your order is confirmed and on its way to your inbox.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
					array( 'features', array(
						array( 'mail', __( 'Receipt sent', 'ai-mcp' ), __( 'Check your inbox (and spam folder) for the details.', 'ai-mcp' ) ),
						array( 'chat', __( 'Questions?', 'ai-mcp' ), __( 'Reply to the receipt email and we will help.', 'ai-mcp' ) ),
						array( 'star', __( 'Enjoy it', 'ai-mcp' ), __( 'We would love to hear how it goes.', 'ai-mcp' ) ),
					) ),
				),
			),
			'twostep'  => array(
				'name'     => __( 'Two-Step', 'ai-mcp' ),
				'tag'      => __( 'Details, then payment', 'ai-mcp' ),
				'desc'     => __( 'Contact details first, payment second. Less overwhelming for long forms.', 'ai-mcp' ),
				'layout'   => 'two-step',
				'width'    => 720,
				'checkout' => array(
					array( 'h', 2, __( 'Let us get you started', 'ai-mcp' ) ),
					array( 'p', __( 'Step 1: your details. Step 2: payment.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'Order confirmed', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
				),
			),
			'offer'    => array(
				'name'     => __( 'Bold Offer', 'ai-mcp' ),
				'tag'      => __( 'Sales', 'ai-mcp' ),
				'desc'     => __( 'Offer banner, big headline, refund note and reviews for promotions.', 'ai-mcp' ),
				'layout'   => 'two-column',
				'width'    => 1140,
				'checkout' => array(
					array( 'banner', __( 'Special offer: your price is locked in at checkout', 'ai-mcp' ) ),
					array( 'h', 1, __( 'Claim your offer', 'ai-mcp' ) ),
					array( 'p', __( 'Complete the form below to get started today.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'guarantee', __( 'Covered by our refund policy', 'ai-mcp' ), __( 'Not the right fit? Our refund policy explains how to get your money back.', 'ai-mcp' ) ),
					array( 'quotes', array(
						array( __( 'Worth every penny. I wish I had bought it sooner.', 'ai-mcp' ), __( 'Customer name', 'ai-mcp' ), $review ),
						array( __( 'Clear, practical and easy to follow.', 'ai-mcp' ), __( 'Customer name', 'ai-mcp' ), $review ),
						array( __( 'Great value for what you get.', 'ai-mcp' ), __( 'Customer name', 'ai-mcp' ), $review ),
					) ),
				),
				'thankyou' => array(
					array( 'banner', __( 'Your order went through', 'ai-mcp' ) ),
					array( 'h', 1, __( 'Great choice!', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
					array( 'steps', $ty_steps ),
				),
			),
			'minimal'  => array(
				'name'     => __( 'Minimal', 'ai-mcp' ),
				'tag'      => __( 'Clean', 'ai-mcp' ),
				'desc'     => __( 'Just the form and a small note. Lets your theme do the talking.', 'ai-mcp' ),
				'layout'   => 'one-column',
				'width'    => 640,
				'checkout' => array(
					array( 'h', 3, __( 'Checkout', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'note', __( 'Payments are processed securely.', 'ai-mcp' ) ),
				),
				'thankyou' => array(
					array( 'h', 2, __( 'Thanks for your order', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_order_details]' ),
				),
			),
			'service'  => array(
				'name'     => __( 'Service Booking', 'ai-mcp' ),
				'tag'      => __( 'Services', 'ai-mcp' ),
				'desc'     => __( 'For consultations, sessions and client work, with what happens next.', 'ai-mcp' ),
				'layout'   => 'modern',
				'width'    => 1140,
				'checkout' => array(
					array( 'eyebrow', __( 'Booking', 'ai-mcp' ) ),
					array( 'h', 1, __( 'Confirm your booking', 'ai-mcp' ) ),
					array( 'p', __( 'Pay now and we will contact you to schedule a time that suits you.', 'ai-mcp' ) ),
					array( 'sc', '[cartfunnel_checkout]' ),
					array( 'faq', array(
						array( __( 'When will you contact me?', 'ai-mcp' ), __( 'We reach out by email to agree on a time.', 'ai-mcp' ) ),
						array( __( 'Can I reschedule?', 'ai-mcp' ), __( 'Yes, just reply to our email.', 'ai-mcp' ) ),
					) ),
				),
				'thankyou' => array(
					array( 'h', 1, __( 'Booking received', 'ai-mcp' ) ),
					array( 'steps', array(
						array( __( 'We email you', 'ai-mcp' ), __( 'Look out for a message to pick your time.', 'ai-mcp' ) ),
						array( __( 'Pick a time', 'ai-mcp' ), __( 'Choose the slot that works best.', 'ai-mcp' ) ),
						array( __( 'Meet', 'ai-mcp' ), __( 'We get to work on your goals.', 'ai-mcp' ) ),
					) ),
					array( 'sc', '[cartfunnel_order_details]' ),
				),
			),
		);
		return apply_filters( 'cartfunnel_checkout_designs', $d );
	}

	/* ---------- Rendering ---------- */

	private static function icon( $name ) {
		$p = array(
			'check'  => 'M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 11-11-1.4-1.4z',
			'lock'   => 'M17 9V7A5 5 0 0 0 7 7v2H5v13h14V9h-2Zm-8-2a3 3 0 0 1 6 0v2H9V7Z',
			'chat'   => 'M4 4h16v12H7l-3 3V4Zm4 5v2h8V9H8Z',
			'shield' => 'M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Zm-1 14-4-4 1.4-1.4 2.6 2.6 5.6-5.6L18 9l-7 7Z',
			'mail'   => 'M3 5h18v14H3V5Zm2 2v.5l7 4.5 7-4.5V7H5Z',
			'star'   => 'm12 2 3 6.5 7 .8-5.2 4.8 1.4 7L12 17.6 5.8 21l1.4-7L2 9.3l7-.8L12 2Z',
		);
		$d = isset( $p[ $name ] ) ? $p[ $name ] : $p['check'];
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>';
	}

	/** HTML for the rows that have no native widget. */
	public static function html( $row ) {
		switch ( $row[0] ) {
			case 'eyebrow':
				return '<p class="cf-d-eyebrow"><span>' . esc_html( $row[1] ) . '</span></p>';
			case 'note':
				return '<p class="cf-d-note">' . esc_html( $row[1] ) . '</p>';
			case 'banner':
				return '<div class="cf-d-banner">' . self::icon( 'star' ) . '<span>' . esc_html( $row[1] ) . '</span></div>';
			case 'badges':
				$h = '';
				foreach ( $row[1] as $b ) {
					$h .= '<li>' . self::icon( 'check' ) . esc_html( $b ) . '</li>';
				}
				return '<ul class="cf-d-badges">' . $h . '</ul>';
			case 'features':
				$h = '';
				foreach ( $row[1] as $f ) {
					$h .= '<div class="cf-d-card"><span class="cf-d-icon">' . self::icon( $f[0] ) . '</span><strong>' . esc_html( $f[1] ) . '</strong><p>' . esc_html( $f[2] ) . '</p></div>';
				}
				return '<div class="cf-d-cards">' . $h . '</div>';
			case 'quotes':
				$h = '';
				foreach ( $row[1] as $q ) {
					$h .= '<figure class="cf-d-quote"><div class="cf-d-stars">★★★★★</div><blockquote>' . esc_html( $q[0] ) . '</blockquote><figcaption><strong>' . esc_html( $q[1] ) . '</strong><span>' . esc_html( $q[2] ) . '</span></figcaption></figure>';
				}
				return '<div class="cf-d-quotes">' . $h . '</div>';
			case 'faq':
				$h = '';
				foreach ( $row[1] as $q ) {
					$h .= '<details class="cf-d-faq-item"><summary>' . esc_html( $q[0] ) . '</summary><p>' . esc_html( $q[1] ) . '</p></details>';
				}
				return '<div class="cf-d-faq"><h3>' . esc_html__( 'Questions', 'ai-mcp' ) . '</h3>' . $h . '</div>';
			case 'steps':
				$h = '';
				foreach ( $row[1] as $i => $s ) {
					$h .= '<li><span class="cf-d-num">' . ( $i + 1 ) . '</span><div><strong>' . esc_html( $s[0] ) . '</strong><p>' . esc_html( $s[1] ) . '</p></div></li>';
				}
				return '<ol class="cf-d-steps">' . $h . '</ol>';
			case 'guarantee':
				return '<div class="cf-d-guarantee"><span class="cf-d-icon">' . self::icon( 'shield' ) . '</span><div><strong>' . esc_html( $row[1] ) . '</strong><p>' . esc_html( $row[2] ) . '</p></div></div>';
		}
		return '';
	}

	private static function eid() {
		return substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
	}

	private static function widget( $type, $settings ) {
		return array(
			'id'         => self::eid(),
			'elType'     => 'widget',
			'widgetType' => $type,
			'isInner'    => false,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}

	/** Elementor data for a page. */
	public static function elementor( $rows, $width ) {
		$w = array();
		foreach ( $rows as $r ) {
			if ( 'h' === $r[0] ) {
				$w[] = self::widget( 'heading', array( 'title' => $r[2], 'header_size' => 'h' . (int) $r[1], 'align' => 'center' ) );
			} elseif ( 'p' === $r[0] ) {
				$w[] = self::widget( 'text-editor', array( 'editor' => '<p style="text-align:center">' . esc_html( $r[1] ) . '</p>', 'align' => 'center' ) );
			} elseif ( 'sc' === $r[0] ) {
				$w[] = self::widget( 'shortcode', array( 'shortcode' => $r[1] ) );
			} else {
				$w[] = self::widget( 'html', array( 'html' => self::html( $r ) ) );
			}
		}
		return array(
			array(
				'id'       => self::eid(),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array(
					'content_width'  => 'boxed',
					'boxed_width'    => array( 'unit' => 'px', 'size' => (int) $width, 'sizes' => array() ),
					'flex_direction' => 'column',
					'css_classes'    => 'cf-design',
					'padding'        => array( 'unit' => 'px', 'top' => '56', 'right' => '20', 'bottom' => '64', 'left' => '20', 'isLinked' => false ),
					'flex_gap'       => array( 'unit' => 'px', 'size' => 18, 'column' => '18', 'row' => '18' ),
				),
				'elements' => $w,
			),
		);
	}

	/** Block editor markup for a page (sites without Elementor). */
	public static function blocks( $rows, $width ) {
		$h = '<!-- wp:group {"className":"cf-design","layout":{"type":"constrained","contentSize":"' . (int) $width . 'px"}} -->' . "\n" . '<div class="wp-block-group cf-design">';
		foreach ( $rows as $r ) {
			if ( 'h' === $r[0] ) {
				$t  = 'h' . (int) $r[1];
				$h .= "\n<!-- wp:heading {\"textAlign\":\"center\",\"level\":" . (int) $r[1] . "} -->\n<" . $t . ' class="wp-block-heading has-text-align-center">' . esc_html( $r[2] ) . '</' . $t . ">\n<!-- /wp:heading -->";
			} elseif ( 'p' === $r[0] ) {
				$h .= "\n<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">" . esc_html( $r[1] ) . "</p>\n<!-- /wp:paragraph -->";
			} elseif ( 'sc' === $r[0] ) {
				$h .= "\n<!-- wp:shortcode -->\n" . $r[1] . "\n<!-- /wp:shortcode -->";
			} else {
				$h .= "\n<!-- wp:html -->\n" . self::html( $r ) . "\n<!-- /wp:html -->";
			}
		}
		return $h . "\n</div>\n<!-- /wp:group -->\n";
	}

	/* ---------- Applying ---------- */

	/** Writes a design onto one step page (checkout or thank you). */
	public static function apply_step( $step_id, $design_id ) {
		$all  = self::designs();
		$type = MoshAI_CF_Data::step_type( $step_id );
		if ( ! isset( $all[ $design_id ] ) || ! in_array( $type, array( 'checkout', 'thankyou' ), true ) ) {
			return false;
		}
		$d     = $all[ $design_id ];
		$width = 'thankyou' === $type ? min( 900, (int) $d['width'] ) : (int) $d['width'];
		wp_update_post(
			array(
				'ID'           => (int) $step_id,
				'post_content' => self::blocks( $d[ $type ], $width ),
			)
		);
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $step_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $step_id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $step_id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $step_id, '_elementor_data', wp_slash( wp_json_encode( self::elementor( $d[ $type ], $width ) ) ) );
			delete_post_meta( $step_id, '_elementor_css' );
			delete_post_meta( $step_id, '_elementor_element_cache' );
			delete_post_meta( $step_id, '_elementor_page_assets' );
		}
		if ( 'checkout' === $type ) {
			MoshAI_CF_Data::update_step( $step_id, array( 'settings' => array( 'layout' => $d['layout'] ) ) );
		}
		update_post_meta( $step_id, '_cf_design', $design_id );
		return true;
	}

	/** Restyles every checkout and thank-you step of a funnel. */
	public static function apply( $flow_id, $design_id ) {
		if ( ! isset( self::designs()[ $design_id ] ) ) {
			return new WP_Error( 'cf_design', 'Unknown design. Use one of: ' . implode( ', ', array_keys( self::designs() ) ) );
		}
		if ( ! MoshAI_CF_Data::flow( $flow_id ) ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$done = 0;
		foreach ( MoshAI_CF_Data::steps( $flow_id ) as $id ) {
			$done += self::apply_step( $id, $design_id ) ? 1 : 0;
		}
		update_post_meta( $flow_id, '_cf_design', $design_id );
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		return array(
			'funnel' => MoshAI_CF_Data::flow_row( $flow_id, true ),
			'steps'  => $done,
		);
	}

	/** New checkout + thank-you funnel built from a design; optionally made the Store Checkout. */
	public static function create( $design_id, $title = '', $store = false ) {
		$all = self::designs();
		if ( ! isset( $all[ $design_id ] ) ) {
			return new WP_Error( 'cf_design', 'Unknown design.' );
		}
		$flow = MoshAI_CF_Templates::create( $title ? $title : $all[ $design_id ]['name'] . ' ' . __( 'Checkout', 'ai-mcp' ), 'checkout' );
		if ( is_wp_error( $flow ) ) {
			return $flow;
		}
		$res = self::apply( $flow, $design_id );
		$co  = MoshAI_CF_Data::first_step_of_type( $flow, 'checkout' );
		if ( $co ) {
			MoshAI_CF_Data::update_step( $co, array( 'settings' => array( 'keep_cart' => 1 ) ) );
		}
		if ( $store ) {
			$ok = MoshAI_CF_Data::update_settings( array( 'store_checkout' => $flow ) );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		return is_wp_error( $res ) ? $res : MoshAI_CF_Data::flow_row( $flow, true );
	}

	/* ---------- Preview ---------- */

	private static function mock_field( $label, $value = '', $cls = 'form-row-wide' ) {
		return '<p class="form-row ' . $cls . '"><label>' . esc_html( $label ) . ' <abbr class="required">*</abbr></label><span class="input-text cfd-fake">' . esc_html( $value ) . '</span></p>';
	}

	/** Static look-alike of the WooCommerce checkout, using the real class names. */
	public static function mock_checkout( $layout ) {
		$price = function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( 49 ) ) : '$49.00';
		$h  = '<div class="cf-checkout cf-layout-' . esc_attr( $layout ) . '"><div class="cf-trust"><span class="cf-trust-item">' . self::icon( 'shield' ) . esc_html__( 'Secure checkout', 'ai-mcp' ) . '</span><span class="cf-trust-item">' . self::icon( 'lock' ) . esc_html__( 'Encrypted payment details', 'ai-mcp' ) . '</span></div><div class="woocommerce">';
		if ( 'two-step' === $layout ) {
			$h .= '<div class="cf-steps-nav"><span class="is-active">' . esc_html__( 'Your details', 'ai-mcp' ) . '</span><span>' . esc_html__( 'Payment', 'ai-mcp' ) . '</span></div>';
		}
		$h .= '<div class="woocommerce-form-coupon-toggle"><div class="woocommerce-info">' . esc_html__( 'Have a coupon?', 'ai-mcp' ) . ' <u>' . esc_html__( 'Click here to enter your code', 'ai-mcp' ) . '</u></div></div>';
		$h .= '<form class="checkout woocommerce-checkout"><div id="customer_details" class="col2-set"><div class="col-1"><div class="woocommerce-billing-fields"><h3>' . esc_html__( 'Billing details', 'ai-mcp' ) . '</h3><div class="woocommerce-billing-fields__field-wrapper">';
		$h .= self::mock_field( __( 'First name', 'ai-mcp' ), 'Alex', 'form-row-first' ) . self::mock_field( __( 'Last name', 'ai-mcp' ), 'Morgan', 'form-row-last' ) . self::mock_field( __( 'Email address', 'ai-mcp' ), 'alex@example.com' ) . self::mock_field( __( 'Country / Region', 'ai-mcp' ), 'United States (US)' );
		$h .= '</div></div></div></div>';
		$h .= '<h3 id="order_review_heading">' . esc_html__( 'Your order', 'ai-mcp' ) . '</h3><div id="order_review" class="woocommerce-checkout-review-order"><table class="shop_table woocommerce-checkout-review-order-table"><thead><tr><th class="product-name">' . esc_html__( 'Product', 'ai-mcp' ) . '</th><th class="product-total">' . esc_html__( 'Subtotal', 'ai-mcp' ) . '</th></tr></thead><tbody><tr class="cart_item"><td class="product-name">' . esc_html__( 'Your product', 'ai-mcp' ) . ' <strong class="product-quantity">&times;&nbsp;1</strong></td><td class="product-total">' . esc_html( $price ) . '</td></tr></tbody><tfoot><tr class="cart-subtotal"><th>' . esc_html__( 'Subtotal', 'ai-mcp' ) . '</th><td>' . esc_html( $price ) . '</td></tr><tr class="order-total"><th>' . esc_html__( 'Total', 'ai-mcp' ) . '</th><td>' . esc_html( $price ) . '</td></tr></tfoot></table>';
		$h .= '<div id="payment" class="woocommerce-checkout-payment"><ul class="wc_payment_methods payment_methods methods"><li class="wc_payment_method"><span class="cfd-radio"></span> <label>' . esc_html__( 'Credit card', 'ai-mcp' ) . '</label><div class="payment_box"><p>' . esc_html__( 'Pay securely with your card.', 'ai-mcp' ) . '</p></div></li></ul><div class="form-row place-order"><div class="woocommerce-privacy-policy-text"><p>' . esc_html__( 'Your personal data will be used to process your order.', 'ai-mcp' ) . '</p></div><span class="button alt" id="place_order">' . esc_html__( 'Place order', 'ai-mcp' ) . '</span></div></div></div></form></div></div>';
		return $h;
	}

	public static function mock_thankyou() {
		$price = function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( 49 ) ) : '$49.00';
		$h  = '<div class="cf-ty-hero"><span class="cf-ty-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 11-11-1.4-1.4z"/></svg></span><div class="cf-ty-hero-text"><strong>' . esc_html__( 'Order #1042', 'ai-mcp' ) . '</strong><span>' . esc_html__( 'We sent your receipt to alex@example.com.', 'ai-mcp' ) . '</span></div></div>';
		$h .= '<div class="woocommerce cf-order-details"><div class="woocommerce-order"><ul class="woocommerce-order-overview"><li>' . esc_html__( 'Order number', 'ai-mcp' ) . '<strong>1042</strong></li><li>' . esc_html__( 'Date', 'ai-mcp' ) . '<strong>' . esc_html( date_i18n( get_option( 'date_format' ) ) ) . '</strong></li><li>' . esc_html__( 'Total', 'ai-mcp' ) . '<strong>' . esc_html( $price ) . '</strong></li><li>' . esc_html__( 'Payment method', 'ai-mcp' ) . '<strong>' . esc_html__( 'Credit card', 'ai-mcp' ) . '</strong></li></ul>';
		$h .= '<section class="woocommerce-order-details"><h2>' . esc_html__( 'Order details', 'ai-mcp' ) . '</h2><table class="shop_table order_details"><thead><tr><th class="product-name">' . esc_html__( 'Product', 'ai-mcp' ) . '</th><th class="product-total">' . esc_html__( 'Total', 'ai-mcp' ) . '</th></tr></thead><tbody><tr><td class="product-name">' . esc_html__( 'Your product', 'ai-mcp' ) . ' &times; 1</td><td>' . esc_html( $price ) . '</td></tr></tbody><tfoot><tr><th>' . esc_html__( 'Total', 'ai-mcp' ) . '</th><td>' . esc_html( $price ) . '</td></tr></tfoot></table></section></div></div>';
		return $h;
	}

	/** Preview HTML of one page of a design. */
	public static function preview( $d, $type ) {
		$width = 'thankyou' === $type ? min( 900, (int) $d['width'] ) : (int) $d['width'];
		$h     = '<div class="cf-design cfd-page" style="max-width:' . $width . 'px">';
		foreach ( $d[ $type ] as $r ) {
			if ( 'h' === $r[0] ) {
				$h .= '<h' . (int) $r[1] . ' class="cfd-h">' . esc_html( $r[2] ) . '</h' . (int) $r[1] . '>';
			} elseif ( 'p' === $r[0] ) {
				$h .= '<p class="cfd-p">' . esc_html( $r[1] ) . '</p>';
			} elseif ( 'sc' === $r[0] ) {
				$h .= 'checkout' === $type ? self::mock_checkout( $d['layout'] ) : self::mock_thankyou();
			} else {
				$h .= self::html( $r );
			}
		}
		// Previews are pictures, not forms: no buttons, links or toggles inside.
		$h = str_replace( array( '<details class="cf-d-faq-item">', '</details>', '<summary>', '</summary>' ), array( '<div class="cf-d-faq-item">', '</div>', '<div class="cfd-q">', '</div>' ), $h );
		return $h . '</div>';
	}

	public static function catalog( $with_preview = true ) {
		$out = array();
		foreach ( self::designs() as $id => $d ) {
			$row = array(
				'id'     => $id,
				'name'   => $d['name'],
				'tag'    => $d['tag'],
				'desc'   => $d['desc'],
				'layout' => $d['layout'],
			);
			if ( $with_preview ) {
				$row['checkout'] = self::preview( $d, 'checkout' );
				$row['thankyou'] = self::preview( $d, 'thankyou' );
			}
			$out[] = $row;
		}
		return $out;
	}

	/* ---------- REST ---------- */

	public static function routes() {
		register_rest_route(
			'ai-mcp/v1',
			'/cartfunnel-designs/(?P<action>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => array( 'MoshAI_CF_API', 'can' ),
			)
		);
	}

	public static function rest( WP_REST_Request $r ) {
		$a = $r->get_json_params();
		$a = is_array( $a ) ? $a : $r->get_params();
		$design = isset( $a['design'] ) ? sanitize_key( $a['design'] ) : '';
		switch ( sanitize_key( $r->get_param( 'action' ) ) ) {
			case 'list':
				$res = self::catalog( ! empty( $a['preview'] ) );
				break;
			case 'create':
				$res = self::create( $design, isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '', ! empty( $a['store'] ) );
				break;
			case 'apply':
				$res = self::apply( isset( $a['funnel'] ) ? (int) $a['funnel'] : 0, $design );
				break;
			default:
				$res = new WP_Error( 'cf_action', 'Unknown action. Use list, create or apply.' );
		}
		if ( is_wp_error( $res ) ) {
			return new WP_Error( $res->get_error_code(), $res->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response( $res );
	}

	/* ---------- Assets ---------- */

	private static function ver( $file ) {
		return MOSHAI_VERSION . '.' . (int) @filemtime( MOSHAI_CF_DIR . 'assets/' . $file );
	}

	public static function front_assets() {
		if ( class_exists( 'MoshAI_CF_Front' ) && MoshAI_CF_Front::current() ) {
			wp_enqueue_style( 'cartfunnel-designs', MOSHAI_CF_URL . 'assets/cf-designs.css', array(), self::ver( 'cf-designs.css' ) );
		}
	}

	public static function admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'cartfunnel' ) ) {
			return;
		}
		wp_enqueue_style( 'cartfunnel-front-preview', MOSHAI_CF_URL . 'assets/cf-front.css', array(), self::ver( 'cf-front.css' ) );
		wp_enqueue_style( 'cartfunnel-designs', MOSHAI_CF_URL . 'assets/cf-designs.css', array(), self::ver( 'cf-designs.css' ) );
		wp_enqueue_script( 'cartfunnel-designs', MOSHAI_CF_URL . 'assets/cf-designs.js', array(), self::ver( 'cf-designs.js' ), true );
		$current = 0;
		$s       = MoshAI_CF_Data::settings();
		if ( ! empty( $s['store_checkout'] ) ) {
			$current = (int) $s['store_checkout'];
		}
		$brand = class_exists( 'MoshAI_CF_Front' ) ? MoshAI_CF_Front::color( 0 ) : '';
		wp_localize_script(
			'cartfunnel-designs',
			'CartFunnelDesigns',
			array(
				'rest'    => esc_url_raw( rest_url( 'ai-mcp/v1/cartfunnel-designs/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'designs' => self::catalog( true ),
				'store'   => $current,
				'current' => $current ? (string) get_post_meta( $current, '_cf_design', true ) : '',
				'brand'   => $brand,
				'onBrand' => $brand && class_exists( 'MoshAI_CF_Front' ) ? MoshAI_CF_Front::on_color( $brand ) : '',
			)
		);
	}
}
