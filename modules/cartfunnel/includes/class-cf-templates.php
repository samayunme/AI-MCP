<?php
/**
 * Starter funnels and the default layout of every step type. With Elementor active each step gets
 * a ready Elementor layout (heading, text, button and a Shortcode widget), so it opens straight in
 * the Elementor editor. Without Elementor the same layout is saved as block editor content.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Templates {

	/** Funnel templates shown on "Create new funnel". */
	public static function funnels() {
		return array(
			'blank'    => array(
				'name'        => __( 'Start from scratch', 'ai-mcp' ),
				'description' => __( 'An empty funnel. Add the steps you need.', 'ai-mcp' ),
				'steps'       => array(),
			),
			'checkout' => array(
				'name'        => __( 'Checkout + Thank you', 'ai-mcp' ),
				'description' => __( 'A focused checkout page for one product, then a custom thank-you page.', 'ai-mcp' ),
				'steps'       => array( 'checkout', 'thankyou' ),
			),
			'sales'    => array(
				'name'        => __( 'Sales funnel', 'ai-mcp' ),
				'description' => __( 'Sales page, checkout with an order bump, one-click upsell, downsell and thank you.', 'ai-mcp' ),
				'steps'       => array( 'landing', 'checkout', 'upsell', 'downsell', 'thankyou' ),
			),
			'upsell'   => array(
				'name'        => __( 'Checkout + Upsell', 'ai-mcp' ),
				'description' => __( 'Checkout, an upsell offer right after the order, then thank you.', 'ai-mcp' ),
				'steps'       => array( 'checkout', 'upsell', 'thankyou' ),
			),
			'leads'    => array(
				'name'        => __( 'Lead magnet', 'ai-mcp' ),
				'description' => __( 'Collect emails with a free download, then show a thank-you page.', 'ai-mcp' ),
				'steps'       => array( 'optin', 'thankyou' ),
			),
			'webinar'  => array(
				'name'        => __( 'Landing + Checkout', 'ai-mcp' ),
				'description' => __( 'Sales page that leads to checkout and a thank-you page.', 'ai-mcp' ),
				'steps'       => array( 'landing', 'checkout', 'thankyou' ),
			),
		);
	}

	/** Builds a funnel from a template. $products: product IDs for the checkout step. */
	public static function create( $title, $template = 'blank', $products = array(), $status = 'publish' ) {
		$all = self::funnels();
		if ( ! isset( $all[ $template ] ) ) {
			return new WP_Error( 'cf_template', 'Unknown template. Use one of: ' . implode( ', ', array_keys( $all ) ) );
		}
		$flow = MoshAI_CF_Data::create_flow( $title ? $title : $all[ $template ]['name'], $status );
		if ( is_wp_error( $flow ) ) {
			return $flow;
		}
		$titles = array(
			'landing'  => __( 'Sales page', 'ai-mcp' ),
			'optin'    => __( 'Get the free guide', 'ai-mcp' ),
			'checkout' => __( 'Checkout', 'ai-mcp' ),
			'upsell'   => __( 'Special offer', 'ai-mcp' ),
			'downsell' => __( 'One last offer', 'ai-mcp' ),
			'thankyou' => __( 'Thank you', 'ai-mcp' ),
		);
		foreach ( $all[ $template ]['steps'] as $type ) {
			$settings = array();
			if ( 'checkout' === $type && $products ) {
				$settings['products'] = MoshAI_CF_Data::clean_products( $products );
			}
			MoshAI_CF_Data::add_step( $flow, $type, $titles[ $type ], count( MoshAI_CF_Data::steps( $flow ) ), $settings );
		}
		return $flow;
	}

	/* ---------- Step layouts ---------- */

	private static function blocks( $type ) {
		$b = array(
			'landing'  => array(
				array( 'h1', __( 'Turn visitors into customers', 'ai-mcp' ) ),
				array( 'p', __( 'Say what you sell, who it is for and the result they get. Keep it short and specific.', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_next text="' . __( 'Get started', 'ai-mcp' ) . '"]' ),
			),
			'optin'    => array(
				array( 'h1', __( 'Get the free guide', 'ai-mcp' ) ),
				array( 'p', __( 'Enter your email and we will send it straight to your inbox.', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_optin]' ),
			),
			'checkout' => array(
				array( 'h2', __( 'Complete your order', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_checkout]' ),
			),
			'upsell'   => array(
				array( 'h1', __( 'Wait! Your order is not complete yet', 'ai-mcp' ) ),
				array( 'p', __( 'Add this to your order with one click. This offer is only shown once.', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_offer_product]' ),
				array( 'sc', '[cartfunnel_offer_yes] [cartfunnel_offer_no]' ),
			),
			'downsell' => array(
				array( 'h1', __( 'How about this instead?', 'ai-mcp' ) ),
				array( 'p', __( 'A lighter version at a lower price, only on this page.', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_offer_product]' ),
				array( 'sc', '[cartfunnel_offer_yes] [cartfunnel_offer_no]' ),
			),
			'thankyou' => array(
				array( 'h1', __( 'Thank you! Your order is confirmed', 'ai-mcp' ) ),
				array( 'p', __( 'We have sent the details to your email.', 'ai-mcp' ) ),
				array( 'sc', '[cartfunnel_order_details]' ),
			),
		);
		return isset( $b[ $type ] ) ? $b[ $type ] : $b['landing'];
	}

	/** Saves the default layout of a step type on a new step. */
	public static function apply_layout( $id, $type ) {
		$blocks = self::blocks( $type );
		$html   = '';
		foreach ( $blocks as $bl ) {
			if ( 'sc' === $bl[0] ) {
				$html .= "<!-- wp:shortcode -->\n" . $bl[1] . "\n<!-- /wp:shortcode -->\n\n";
			} elseif ( 'p' === $bl[0] ) {
				$html .= "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">" . esc_html( $bl[1] ) . "</p>\n<!-- /wp:paragraph -->\n\n";
			} else {
				$level = (int) substr( $bl[0], 1 );
				$html .= '<!-- wp:heading {"textAlign":"center","level":' . $level . "} -->\n<" . $bl[0] . ' class="wp-block-heading has-text-align-center">' . esc_html( $bl[1] ) . '</' . $bl[0] . ">\n<!-- /wp:heading -->\n\n";
			}
		}
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $html,
			)
		);
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( self::elementor( $type, $blocks ) ) ) );
		}
	}

	private static function eid() {
		return substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
	}

	/** Elementor layout: one boxed container with the step's widgets. */
	private static function elementor( $type, $blocks ) {
		$widgets = array();
		foreach ( $blocks as $bl ) {
			if ( 'sc' === $bl[0] ) {
				$widgets[] = array(
					'id'         => self::eid(),
					'elType'     => 'widget',
					'widgetType' => 'shortcode',
					'isInner'    => false,
					'settings'   => array( 'shortcode' => $bl[1] ),
					'elements'   => array(),
				);
			} elseif ( 'p' === $bl[0] ) {
				$widgets[] = array(
					'id'         => self::eid(),
					'elType'     => 'widget',
					'widgetType' => 'text-editor',
					'isInner'    => false,
					'settings'   => array(
						'editor' => '<p style="text-align:center">' . esc_html( $bl[1] ) . '</p>',
						'align'  => 'center',
					),
					'elements'   => array(),
				);
			} else {
				$widgets[] = array(
					'id'         => self::eid(),
					'elType'     => 'widget',
					'widgetType' => 'heading',
					'isInner'    => false,
					'settings'   => array(
						'title'       => $bl[1],
						'header_size' => $bl[0],
						'align'       => 'center',
					),
					'elements'   => array(),
				);
			}
		}
		$width = 'checkout' === $type ? 1140 : 860;
		return array(
			array(
				'id'       => self::eid(),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array(
					'content_width' => 'boxed',
					'boxed_width'   => array(
						'unit'  => 'px',
						'size'  => $width,
						'sizes' => array(),
					),
					'flex_direction' => 'column',
					'padding'       => array(
						'unit'     => 'px',
						'top'      => '60',
						'right'    => '20',
						'bottom'   => '60',
						'left'     => '20',
						'isLinked' => false,
					),
					'flex_gap'      => array(
						'unit'   => 'px',
						'size'   => 20,
						'column' => '20',
						'row'    => '20',
					),
				),
				'elements' => $widgets,
			),
		);
	}
}
