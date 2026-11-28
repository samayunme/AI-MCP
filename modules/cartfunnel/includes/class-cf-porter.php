<?php
/**
 * Moving funnels around: export a funnel to JSON, import it on any site, and import funnels
 * from CartFlows (steps, page content, Elementor layouts, products, order bumps and offers).
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Porter {

	const META_KEEP = array( '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_wp_page_template', '_thumbnail_id' );

	/* ---------- Export / import ---------- */

	public static function export( $flow_id ) {
		$flow = MoshAI_CF_Data::flow( $flow_id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$steps = array();
		foreach ( MoshAI_CF_Data::steps( $flow->ID ) as $i => $sid ) {
			$p    = get_post( $sid );
			$meta = array();
			foreach ( self::META_KEEP as $k ) {
				$v = get_post_meta( $sid, $k, true );
				if ( '' !== $v && false !== $v ) {
					$meta[ $k ] = $v;
				}
			}
			$s = MoshAI_CF_Data::step_settings( $sid );
			unset( $s['ab'] );
			foreach ( array( 'next_step', 'yes_next', 'no_next' ) as $k ) {
				if ( ! empty( $s[ $k ] ) ) {
					$pos     = array_search( (int) $s[ $k ], MoshAI_CF_Data::steps( $flow->ID ), true );
					$s[ $k ] = false === $pos ? 0 : 'index:' . $pos;
				}
			}
			$steps[] = array(
				'type'     => MoshAI_CF_Data::step_type( $sid ),
				'title'    => $p->post_title,
				'slug'     => $p->post_name,
				'content'  => $p->post_content,
				'settings' => $s,
				'meta'     => $meta,
			);
		}
		return array(
			'cartfunnel' => '1',
			'title'      => $flow->post_title,
			'exported'   => gmdate( 'c' ),
			'site'       => home_url(),
			'steps'      => $steps,
		);
	}

	public static function import( $data ) {
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
		if ( ! is_array( $data ) || empty( $data['cartfunnel'] ) || ! isset( $data['steps'] ) || ! is_array( $data['steps'] ) ) {
			return new WP_Error( 'cf_import', 'This is not a CartFunnel export file.' );
		}
		$flow = MoshAI_CF_Data::create_flow( sanitize_text_field( isset( $data['title'] ) ? $data['title'] : '' ), 'draft' );
		if ( is_wp_error( $flow ) ) {
			return $flow;
		}
		$ids = array();
		foreach ( $data['steps'] as $st ) {
			$type = isset( $st['type'] ) ? sanitize_key( $st['type'] ) : 'landing';
			$sets = isset( $st['settings'] ) && is_array( $st['settings'] ) ? $st['settings'] : array();
			$sets = self::drop_missing_products( $sets );
			$id   = MoshAI_CF_Data::add_step( $flow, $type, sanitize_text_field( isset( $st['title'] ) ? $st['title'] : '' ), count( $ids ), $sets, wp_kses_post( isset( $st['content'] ) ? (string) $st['content'] : '' ) );
			if ( is_wp_error( $id ) ) {
				continue;
			}
			foreach ( (array) ( isset( $st['meta'] ) ? $st['meta'] : array() ) as $k => $v ) {
				if ( in_array( $k, self::META_KEEP, true ) && '_thumbnail_id' !== $k ) {
					update_post_meta( $id, $k, wp_slash( $v ) );
				}
			}
			MoshAI_CF_Data::template_meta( $id );
			$ids[] = $id;
		}
		// Links saved as "index:N" point to the new step IDs.
		foreach ( $ids as $id ) {
			$s       = get_post_meta( $id, '_cf_settings', true );
			$s       = is_array( $s ) ? $s : array();
			$changed = false;
			foreach ( array( 'next_step', 'yes_next', 'no_next' ) as $k ) {
				if ( isset( $s[ $k ] ) && is_string( $s[ $k ] ) && 0 === strpos( $s[ $k ], 'index:' ) ) {
					$n       = (int) substr( $s[ $k ], 6 );
					$s[ $k ] = isset( $ids[ $n ] ) ? $ids[ $n ] : 0;
					$changed = true;
				}
			}
			if ( $changed ) {
				update_post_meta( $id, '_cf_settings', $s );
			}
		}
		return $flow;
	}

	private static function drop_missing_products( $s ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			unset( $s['products'], $s['bumps'], $s['product'] );
			return $s;
		}
		foreach ( array( 'products', 'bumps' ) as $k ) {
			if ( isset( $s[ $k ] ) && is_array( $s[ $k ] ) ) {
				$s[ $k ] = array_values(
					array_filter(
						$s[ $k ],
						function ( $r ) {
							return is_array( $r ) && ! empty( $r['product'] ) && wc_get_product( (int) $r['product'] );
						}
					)
				);
			}
		}
		if ( ! empty( $s['product'] ) && ! wc_get_product( (int) $s['product'] ) ) {
			$s['product'] = 0;
		}
		return $s;
	}

	/* ---------- CartFlows ---------- */

	/** How many CartFlows funnels exist (even when CartFlows itself is switched off). */
	public static function cartflows_status() {
		global $wpdb;
		$count    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','private')", 'cartflows_flow' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$imported = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_cf_from_cartflows' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$flows    = array();
		if ( $count ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','private') ORDER BY ID DESC LIMIT 100", 'cartflows_flow' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $r ) {
				$done    = get_posts(
					array(
						'post_type'   => MoshAI_CF_Data::FLOW,
						'post_status' => array( 'publish', 'draft' ),
						'meta_key'    => '_cf_from_cartflows', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value'  => $r->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
						'fields'      => 'ids',
						'numberposts' => 1,
					)
				);
				$steps   = get_post_meta( $r->ID, 'wcf-steps', true );
				$flows[] = array(
					'id'       => (int) $r->ID,
					'title'    => $r->post_title,
					'status'   => $r->post_status,
					'steps'    => is_array( $steps ) ? count( $steps ) : 0,
					'imported' => $done ? (int) $done[0] : 0,
				);
			}
		}
		return array(
			'active'         => MoshAI_CartFunnel::cartflows_active(),
			'store_checkout' => MoshAI_CartFunnel::cartflows_store_checkout(),
			'funnels'        => $count,
			'imported'       => $imported,
			'flows'          => $flows,
		);
	}

	/**
	 * Imports one CartFlows funnel (or all with $cf_flow = 0). Already imported funnels are skipped.
	 * CartFlows stays untouched: nothing is deleted or changed there.
	 */
	public static function import_cartflows( $cf_flow = 0 ) {
		$status = self::cartflows_status();
		$ids    = $cf_flow ? array( (int) $cf_flow ) : wp_list_pluck( $status['flows'], 'id' );
		$out    = array();
		foreach ( $ids as $fid ) {
			$src = get_post( $fid );
			if ( ! $src || 'cartflows_flow' !== $src->post_type ) {
				$out[] = array(
					'cartflows_id' => $fid,
					'error'        => 'Not a CartFlows funnel.',
				);
				continue;
			}
			$exists = get_posts(
				array(
					'post_type'   => MoshAI_CF_Data::FLOW,
					'post_status' => array( 'publish', 'draft' ),
					'meta_key'    => '_cf_from_cartflows', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'  => $fid, // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'      => 'ids',
					'numberposts' => 1,
				)
			);
			if ( $exists ) {
				$out[] = array(
					'cartflows_id' => $fid,
					'funnel'       => (int) $exists[0],
					'skipped'      => 'Already imported.',
				);
				continue;
			}
			$out[] = self::import_one( $src );
		}
		return array( 'results' => $out );
	}

	private static function import_one( $src ) {
		$flow = MoshAI_CF_Data::create_flow( $src->post_title, 'draft' );
		if ( is_wp_error( $flow ) ) {
			return array(
				'cartflows_id' => $src->ID,
				'error'        => $flow->get_error_message(),
			);
		}
		update_post_meta( $flow, '_cf_from_cartflows', $src->ID );
		$list  = get_post_meta( $src->ID, 'wcf-steps', true );
		$list  = is_array( $list ) ? $list : array();
		$ids   = array();
		$map   = array();
		$notes = array();
		foreach ( $list as $row ) {
			$sid  = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$step = get_post( $sid );
			if ( ! $step ) {
				continue;
			}
			$type = isset( $row['type'] ) ? (string) $row['type'] : (string) get_post_meta( $sid, 'wcf-step-type', true );
			$type = isset( MoshAI_CF_Data::types()[ $type ] ) ? $type : 'landing';
			$new  = MoshAI_CF_Data::copy_post( $sid, $step->post_title );
			if ( is_wp_error( $new ) ) {
				continue;
			}
			// Drop CartFlows' own meta from the copy, keep page builder data.
			foreach ( array_keys( get_post_meta( $new ) ) as $k ) {
				if ( 0 === strpos( $k, 'wcf-' ) || 0 === strpos( $k, 'wcf_' ) || 0 === strpos( $k, '_wcf' ) || 0 === strpos( $k, 'cartflows' ) ) {
					delete_post_meta( $new, $k );
				}
			}
			wp_update_post(
				array(
					'ID'           => $new,
					'post_name'    => $step->post_name,
					'post_content' => self::convert_shortcodes( $step->post_content ),
				)
			);
			update_post_meta( $new, '_cf_flow', $flow );
			update_post_meta( $new, '_cf_type', $type );
			update_post_meta( $new, '_cf_from_cartflows', $sid );
			update_post_meta( $new, '_cf_settings', MoshAI_CF_Data::sanitize_settings( $type, self::settings_from_cartflows( $sid, $type ) ) );
			$data = get_post_meta( $new, '_elementor_data', true );
			if ( $data ) {
				$decoded = is_array( $data ) ? $data : json_decode( (string) $data, true );
				if ( is_array( $decoded ) ) {
					$changed = 0;
					$decoded = self::convert_elementor( $decoded, $changed );
					if ( $changed ) {
						update_post_meta( $new, '_elementor_data', wp_slash( wp_json_encode( $decoded ) ) );
						/* translators: 1: number of widgets, 2: step title */
						$notes[] = sprintf( __( '%1$d CartFlows widgets on "%2$s" became CartFunnel shortcodes.', 'ai-mcp' ), $changed, $step->post_title );
					}
				}
				delete_post_meta( $new, '_elementor_css' );
				delete_post_meta( $new, '_elementor_element_cache' );
			}
			$ids[]       = $new;
			$map[ $sid ] = $new;
		}
		update_post_meta( $flow, '_cf_steps', $ids );
		MoshAI_CF_Data::remap_links( $ids, $map );
		if ( class_exists( '\Elementor\Plugin' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		return array(
			'cartflows_id' => $src->ID,
			'funnel'       => $flow,
			'title'        => $src->post_title,
			'steps'        => count( $ids ),
			'notes'        => $notes,
		);
	}

	private static function cf_discount( $type ) {
		$map = array(
			'discount_percent' => 'percent',
			'discount_price'   => 'amount',
			'coupon'           => 'none',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : 'none';
	}

	/** Reads CartFlows step meta into CartFunnel settings. */
	private static function settings_from_cartflows( $sid, $type ) {
		$m = function ( $k, $d = '' ) use ( $sid ) {
			$v = get_post_meta( $sid, $k, true );
			return '' === $v || null === $v ? $d : $v;
		};
		$s = array();
		if ( 'checkout' === $type ) {
			$rows = $m( 'wcf-checkout-products', array() );
			$prod = array();
			foreach ( (array) $rows as $r ) {
				if ( ! is_array( $r ) || empty( $r['product'] ) ) {
					continue;
				}
				$prod[] = array(
					'product'        => (int) $r['product'],
					'quantity'       => isset( $r['quantity'] ) ? (int) $r['quantity'] : 1,
					'discount_type'  => self::cf_discount( isset( $r['discount_type'] ) ? $r['discount_type'] : '' ),
					'discount_value' => isset( $r['discount_value'] ) ? (float) $r['discount_value'] : 0,
				);
			}
			$s['products'] = $prod;
			$bumps         = array();
			$list          = $m( 'wcf-order-bumps', array() );
			if ( is_array( $list ) && $list ) {
				foreach ( $list as $b ) {
					if ( ! is_array( $b ) || empty( $b['product'] ) ) {
						continue;
					}
					$bumps[] = array(
						'enabled'        => isset( $b['status'] ) ? ( $b['status'] ? 1 : 0 ) : 1,
						'product'        => (int) $b['product'],
						'quantity'       => isset( $b['quantity'] ) ? (int) $b['quantity'] : 1,
						'discount_type'  => self::cf_discount( isset( $b['discount_type'] ) ? $b['discount_type'] : '' ),
						'discount_value' => isset( $b['discount_value'] ) ? (float) $b['discount_value'] : 0,
						'title'          => isset( $b['title'] ) ? $b['title'] : '',
						'label'          => isset( $b['label'] ) ? $b['label'] : '',
						'description'    => isset( $b['desc_text'] ) ? $b['desc_text'] : ( isset( $b['desc'] ) ? $b['desc'] : '' ),
						'position'       => self::bump_position( isset( $b['position'] ) ? $b['position'] : '' ),
					);
				}
			} elseif ( $m( 'wcf-order-bump-product' ) ) {
				$p       = $m( 'wcf-order-bump-product' );
				$bumps[] = array(
					'enabled'        => 'yes' === $m( 'wcf-order-bump', 'yes' ) ? 1 : 0,
					'product'        => (int) ( is_array( $p ) ? reset( $p ) : $p ),
					'quantity'       => (int) $m( 'wcf-order-bump-product-quantity', 1 ),
					'discount_type'  => self::cf_discount( $m( 'wcf-order-bump-discount' ) ),
					'discount_value' => (float) $m( 'wcf-order-bump-discount-value', 0 ),
					'label'          => $m( 'wcf-order-bump-label' ),
					'description'    => $m( 'wcf-order-bump-desc' ),
					'position'       => self::bump_position( $m( 'wcf-order-bump-position' ) ),
				);
			}
			$s['bumps'] = $bumps;
			$layout     = (string) $m( 'wcf-checkout-layout', 'two-column' );
			$s['layout'] = in_array( $layout, array( 'one-column', 'two-column', 'two-step' ), true ) ? $layout : ( 'modern-checkout' === $layout ? 'modern' : 'two-column' );
			$btn        = (string) $m( 'wcf-checkout-place-order-button-text' );
			if ( $btn ) {
				$s['button_text'] = $btn;
			}
			if ( 'yes' === $m( 'wcf-show-coupon-field' ) || 'no' === $m( 'wcf-show-coupon-field' ) ) {
				$s['coupon_field'] = 'yes' === $m( 'wcf-show-coupon-field' ) ? 1 : 0;
			}
			$color = (string) $m( 'wcf-primary-color' );
			if ( $color ) {
				$s['primary_color'] = $color;
			}
			$opt = (string) $m( 'wcf-product-options', 'force-all' );
			$s['product_options'] = 'single-selection' === $opt ? 'single' : ( 'multiple-selection' === $opt ? 'multiple' : 'none' );
			$s['allow_quantity']  = 'yes' === $m( 'wcf-enable-product-options' ) ? 1 : 0;
		} elseif ( 'upsell' === $type || 'downsell' === $type ) {
			$p                   = $m( 'wcf-offer-product' );
			$s['product']        = (int) ( is_array( $p ) ? reset( $p ) : $p );
			$s['quantity']       = (int) $m( 'wcf-offer-quantity', 1 );
			$s['discount_type']  = self::cf_discount( $m( 'wcf-offer-discount' ) );
			$s['discount_value'] = (float) $m( 'wcf-offer-discount-value', 0 );
			$yes                 = (int) $m( 'wcf-yes-next-step', 0 );
			$no                  = (int) $m( 'wcf-no-next-step', 0 );
			if ( $yes ) {
				$s['yes_next'] = $yes;
			}
			if ( $no ) {
				$s['no_next'] = $no;
			}
		} elseif ( 'thankyou' === $type ) {
			$url = (string) $m( 'wcf-tq-redirect-link' );
			if ( 'yes' === $m( 'wcf-show-tq-redirect-section' ) && $url ) {
				$s['redirect_url'] = $url;
			}
		}
		$css = (string) $m( 'wcf-custom-css' );
		if ( $css ) {
			$s['custom_css'] = $css;
		}
		return $s;
	}

	private static function bump_position( $p ) {
		$map = array(
			'before-checkout' => 'before_checkout',
			'after-customer'  => 'after_customer',
			'after-order'     => 'before_payment',
			'after-payment'   => 'after_payment',
		);
		return isset( $map[ $p ] ) ? $map[ $p ] : 'before_payment';
	}

	public static function convert_shortcodes( $content ) {
		$map = array(
			'[cartflows_checkout'      => '[cartfunnel_checkout',
			'[cartflows_order_details' => '[cartfunnel_order_details',
			'[cartflows_optin'         => '[cartfunnel_optin',
			'[cartflows_offer_yes_link' => '[cartfunnel_offer_yes',
			'[cartflows_offer_no_link' => '[cartfunnel_offer_no',
			'[cartflows_next_step_link' => '[cartfunnel_next',
			'[cartflows_navigation'    => '[cartfunnel_next',
		);
		return str_replace( array_keys( $map ), array_values( $map ), (string) $content );
	}

	/** CartFlows Elementor widgets only run inside CartFlows, so they become Shortcode widgets. */
	private static function convert_elementor( $elements, &$changed ) {
		$map = array(
			'checkout-form'         => '[cartfunnel_checkout]',
			'wcf-checkout-form'     => '[cartfunnel_checkout]',
			'order-details-form'    => '[cartfunnel_order_details]',
			'wcf-order-details-form' => '[cartfunnel_order_details]',
			'optin-form'            => '[cartfunnel_optin]',
			'wcf-optin-form'        => '[cartfunnel_optin]',
			'offer-yes-no-button'   => '[cartfunnel_offer_yes] [cartfunnel_offer_no]',
			'offer-yes-no-link'     => '[cartfunnel_offer_yes] [cartfunnel_offer_no]',
			'next-step-button'      => '[cartfunnel_next]',
			'wcf-next-step-button'  => '[cartfunnel_next]',
			'offer-product-title'   => '[cartfunnel_offer_product image="no" description="no"]',
			'offer-product-price'   => '',
			'offer-product-image'   => '',
			'offer-product-description' => '',
		);
		foreach ( $elements as $i => $el ) {
			if ( isset( $el['widgetType'] ) && array_key_exists( $el['widgetType'], $map ) ) {
				$sc              = $map[ $el['widgetType'] ];
				$elements[ $i ]  = array(
					'id'         => isset( $el['id'] ) ? $el['id'] : substr( md5( uniqid( '', true ) ), 0, 7 ),
					'elType'     => 'widget',
					'widgetType' => 'shortcode',
					'isInner'    => isset( $el['isInner'] ) ? $el['isInner'] : false,
					'settings'   => array( 'shortcode' => $sc ),
					'elements'   => array(),
				);
				$changed++;
				continue;
			}
			if ( isset( $el['widgetType'] ) && in_array( $el['widgetType'], array( 'text-editor', 'shortcode', 'html' ), true ) && isset( $el['settings'] ) ) {
				foreach ( array( 'editor', 'shortcode', 'html' ) as $k ) {
					if ( isset( $el['settings'][ $k ] ) && is_string( $el['settings'][ $k ] ) && false !== strpos( $el['settings'][ $k ], '[cartflows' ) ) {
						$elements[ $i ]['settings'][ $k ] = self::convert_shortcodes( $el['settings'][ $k ] );
						$changed++;
					}
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = self::convert_elementor( $el['elements'], $changed );
			}
		}
		return $elements;
	}
}
