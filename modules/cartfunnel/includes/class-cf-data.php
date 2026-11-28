<?php
/**
 * CartFunnel data: the funnel and step post types, global settings and every change to funnels
 * and steps. All writes go through here so the dashboard, the MCP tools and imports behave the same.
 *
 * Funnel  = post type cartfunnel_flow (private). Meta _cf_steps: ordered step IDs.
 * Step    = post type cartfunnel_step (public page). Meta _cf_flow, _cf_type, _cf_settings.
 * A/B     = variant steps carry _cf_ab_parent; the control step keeps settings.ab.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Data {

	const FLOW     = 'cartfunnel_flow';
	const STEP     = 'cartfunnel_step';
	const OPTION   = 'cartfunnel_settings';
	const REWRITES = '1.0';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'moshai_seo_post_types', array( __CLASS__, 'hide_from_seo' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'hide_from_sitemap' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'admin_init', array( __CLASS__, 'elementor_support' ) );
	}

	/* ---------- Post types ---------- */

	public static function register() {
		register_post_type(
			self::FLOW,
			array(
				'label'           => __( 'Funnels', 'ai-mcp' ),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
			)
		);
		register_post_type(
			self::STEP,
			array(
				'labels'              => array(
					'name'          => __( 'Funnel steps', 'ai-mcp' ),
					'singular_name' => __( 'Funnel step', 'ai-mcp' ),
					'edit_item'     => __( 'Edit step', 'ai-mcp' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'hierarchical'        => false,
				'query_var'           => true,
				'rewrite'             => array(
					'slug'       => self::slug_base(),
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'custom-fields', 'elementor' ),
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
			)
		);
	}

	public static function slug_base() {
		$base = sanitize_title( (string) self::setting( 'slug_base' ) );
		return $base ? $base : 'funnel';
	}

	public static function maybe_flush() {
		$sig = self::REWRITES . ':' . self::slug_base();
		if ( get_option( 'cartfunnel_rewrites' ) !== $sig ) {
			flush_rewrite_rules( false );
			update_option( 'cartfunnel_rewrites', $sig, true );
		}
	}

	/** Lets Elementor edit steps (Elementor > Settings > Post types). */
	public static function elementor_support() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return;
		}
		$types = get_option( 'elementor_cpt_support', array( 'page', 'post' ) );
		$types = is_array( $types ) ? $types : array( 'page', 'post' );
		if ( ! in_array( self::STEP, $types, true ) ) {
			$types[] = self::STEP;
			update_option( 'elementor_cpt_support', array_values( array_unique( $types ) ) );
		}
	}

	public static function hide_from_seo( $types ) {
		unset( $types[ self::STEP ], $types[ self::FLOW ] );
		return $types;
	}

	public static function hide_from_sitemap( $types ) {
		unset( $types[ self::STEP ] );
		return $types;
	}

	/* ---------- Global settings ---------- */

	public static function defaults() {
		return array(
			'store_checkout'  => 0,
			'slug_base'       => 'funnel',
			'noindex'         => 1,
			'exclude_admins'  => 1,
			'primary_color'   => '#f06335',
			'disable_cartflows_conflict' => 0,
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	public static function update_settings( $changes ) {
		$s        = self::settings();
		$defaults = self::defaults();
		foreach ( (array) $changes as $k => $v ) {
			if ( ! array_key_exists( $k, $defaults ) ) {
				return new WP_Error( 'cf_setting', sprintf( 'Unknown setting "%s". Known: %s', $k, implode( ', ', array_keys( $defaults ) ) ) );
			}
			if ( 'store_checkout' === $k ) {
				$v = (int) $v;
				if ( $v && ( ! get_post( $v ) || self::FLOW !== get_post_type( $v ) ) ) {
					return new WP_Error( 'cf_setting', 'store_checkout must be a funnel ID (or 0 to turn it off).' );
				}
				if ( $v && ! self::first_step_of_type( $v, 'checkout' ) ) {
					return new WP_Error( 'cf_setting', 'That funnel has no checkout step.' );
				}
			} elseif ( 'slug_base' === $k ) {
				$v = sanitize_title( (string) $v );
				$v = $v ? $v : 'funnel';
			} elseif ( 'primary_color' === $k ) {
				$v = sanitize_hex_color( (string) $v );
				$v = $v ? $v : '#f06335';
			} else {
				$v = $v ? 1 : 0;
			}
			$s[ $k ] = $v;
		}
		update_option( self::OPTION, $s, true );
		return $s;
	}

	/* ---------- Step types and their settings ---------- */

	public static function types() {
		return array(
			'landing'  => array( __( 'Landing', 'ai-mcp' ), '#3b82f6' ),
			'optin'    => array( __( 'Optin', 'ai-mcp' ), '#8b5cf6' ),
			'checkout' => array( __( 'Checkout', 'ai-mcp' ), '#f06335' ),
			'upsell'   => array( __( 'Upsell', 'ai-mcp' ), '#10b981' ),
			'downsell' => array( __( 'Downsell', 'ai-mcp' ), '#f59e0b' ),
			'thankyou' => array( __( 'Thank you', 'ai-mcp' ), '#64748b' ),
		);
	}

	/** Default settings for a step type. Every key here can be changed by dot path. */
	public static function step_defaults( $type ) {
		$common = array(
			'template'   => 'canvas',
			'noindex'    => 1,
			'custom_css' => '',
			'next_step'  => 0,
			'ab'         => array(
				'enabled'  => 0,
				'variants' => array(),
				'split'    => array(),
			),
		);
		switch ( $type ) {
			case 'checkout':
				return array_merge(
					$common,
					array(
						'products'        => array(),
						'product_options' => 'none',
						'allow_quantity'  => 0,
						'keep_cart'       => 0,
						'bumps'           => array(),
						'layout'          => 'two-column',
						'primary_color'   => '',
						'button_text'     => '',
						'heading'         => '',
						'coupon_field'    => 1,
						'order_notes'     => 1,
						'fields'          => array(),
					)
				);
			case 'upsell':
			case 'downsell':
				return array_merge(
					$common,
					array(
						'product'        => 0,
						'quantity'       => 1,
						'discount_type'  => 'none',
						'discount_value' => 0,
						'yes_next'       => 0,
						'no_next'        => 0,
						'yes_text'       => 'upsell' === $type ? __( 'Yes, add this to my order', 'ai-mcp' ) : __( 'Yes, I want this deal', 'ai-mcp' ),
						'no_text'        => __( 'No thanks', 'ai-mcp' ),
					)
				);
			case 'optin':
				return array_merge(
					$common,
					array(
						'fields'      => array(
							'first_name' => 1,
							'last_name'  => 0,
							'phone'      => 0,
						),
						'button_text' => __( 'Send it to me', 'ai-mcp' ),
						'webhook_url' => '',
						'consent'     => '',
					)
				);
			case 'thankyou':
				return array_merge(
					$common,
					array(
						'order_details' => 1,
						'redirect_url'  => '',
						'message'       => '',
					)
				);
			default:
				return array_merge(
					$common,
					array( 'button_text' => __( 'Continue', 'ai-mcp' ) )
				);
		}
	}

	/* ---------- Readers ---------- */

	public static function flow( $id ) {
		$p = get_post( (int) $id );
		return ( $p && self::FLOW === $p->post_type ) ? $p : null;
	}

	public static function step( $id ) {
		$p = get_post( (int) $id );
		return ( $p && self::STEP === $p->post_type ) ? $p : null;
	}

	public static function step_type( $id ) {
		$t = (string) get_post_meta( (int) $id, '_cf_type', true );
		return isset( self::types()[ $t ] ) ? $t : 'landing';
	}

	public static function step_flow( $id ) {
		return (int) get_post_meta( (int) $id, '_cf_flow', true );
	}

	/** Control step of an A/B variant (or the step itself). */
	public static function control( $id ) {
		$parent = (int) get_post_meta( (int) $id, '_cf_ab_parent', true );
		return $parent ? $parent : (int) $id;
	}

	public static function step_settings( $id ) {
		$saved = get_post_meta( (int) $id, '_cf_settings', true );
		$saved = is_array( $saved ) ? $saved : array();
		return self::merge( self::step_defaults( self::step_type( $id ) ), $saved );
	}

	private static function merge( $defaults, $saved ) {
		foreach ( $saved as $k => $v ) {
			if ( isset( $defaults[ $k ] ) && is_array( $defaults[ $k ] ) && is_array( $v ) && self::is_assoc( $defaults[ $k ] ) ) {
				$defaults[ $k ] = self::merge( $defaults[ $k ], $v );
			} else {
				$defaults[ $k ] = $v;
			}
		}
		return $defaults;
	}

	private static function is_assoc( $a ) {
		return array() === $a ? false : array_keys( $a ) !== range( 0, count( $a ) - 1 );
	}

	/** Ordered step IDs of a funnel (controls only, variants are listed under their control). */
	public static function steps( $flow_id ) {
		$ids = get_post_meta( (int) $flow_id, '_cf_steps', true );
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		$out = array();
		foreach ( $ids as $id ) {
			if ( self::step( $id ) && 'trash' !== get_post_status( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	public static function first_step_of_type( $flow_id, $type ) {
		foreach ( self::steps( $flow_id ) as $id ) {
			if ( self::step_type( $id ) === $type ) {
				return $id;
			}
		}
		return 0;
	}

	public static function edit_url( $id ) {
		if ( defined( 'ELEMENTOR_VERSION' ) && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return admin_url( 'post.php?post=' . (int) $id . '&action=elementor' );
		}
		return admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
	}

	public static function step_row( $id ) {
		$p        = get_post( $id );
		$settings = self::step_settings( $id );
		$variants = array();
		foreach ( (array) $settings['ab']['variants'] as $vid ) {
			if ( self::step( $vid ) ) {
				$variants[] = array(
					'id'     => (int) $vid,
					'title'  => get_the_title( $vid ),
					'url'    => get_permalink( $vid ),
					'edit'   => self::edit_url( $vid ),
					'weight' => isset( $settings['ab']['split'][ $vid ] ) ? (int) $settings['ab']['split'][ $vid ] : 0,
				);
			}
		}
		return array(
			'id'         => (int) $id,
			'title'      => $p ? $p->post_title : '',
			'type'       => self::step_type( $id ),
			'slug'       => $p ? $p->post_name : '',
			'url'        => get_permalink( $id ),
			'edit'       => self::edit_url( $id ),
			'elementor'  => 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ),
			'ab'         => ! empty( $settings['ab']['enabled'] ),
			'ab_weight'  => isset( $settings['ab']['split'][ $id ] ) ? (int) $settings['ab']['split'][ $id ] : 100,
			'variants'   => $variants,
			'summary'    => self::summary( $id, $settings ),
		);
	}

	/** One line about what the step sells, shown in the steps list. */
	private static function summary( $id, $s ) {
		$type = self::step_type( $id );
		if ( 'checkout' === $type ) {
			$names = array();
			foreach ( (array) $s['products'] as $row ) {
				$prod = function_exists( 'wc_get_product' ) ? wc_get_product( (int) ( isset( $row['product'] ) ? $row['product'] : 0 ) ) : null;
				if ( $prod ) {
					$names[] = $prod->get_name();
				}
			}
			$txt = $names ? implode( ', ', $names ) : __( 'Uses the cart', 'ai-mcp' );
			if ( $s['bumps'] ) {
				/* translators: %d number of order bumps */
				$txt .= ' · ' . sprintf( _n( '%d order bump', '%d order bumps', count( $s['bumps'] ), 'ai-mcp' ), count( $s['bumps'] ) );
			}
			return $txt;
		}
		if ( 'upsell' === $type || 'downsell' === $type ) {
			$prod = function_exists( 'wc_get_product' ) && $s['product'] ? wc_get_product( (int) $s['product'] ) : null;
			return $prod ? $prod->get_name() : __( 'No offer product yet', 'ai-mcp' );
		}
		return '';
	}

	public static function flow_row( $id, $full = false ) {
		$p     = get_post( $id );
		$steps = self::steps( $id );
		$row   = array(
			'id'       => (int) $id,
			'title'    => $p->post_title,
			'status'   => 'publish' === $p->post_status ? 'live' : 'draft',
			'date'     => mysql2date( get_option( 'date_format' ), $p->post_date ),
			'steps'    => count( $steps ),
			'types'    => array_map( array( __CLASS__, 'step_type' ), $steps ),
			'url'      => $steps ? get_permalink( $steps[0] ) : '',
			'store'    => (int) self::setting( 'store_checkout' ) === (int) $id,
		);
		if ( $full ) {
			$row['steps'] = array_map( array( __CLASS__, 'step_row' ), $steps );
		}
		return $row;
	}

	public static function query_flows( $search = '', $status = '', $page = 1, $per = 20 ) {
		$args = array(
			'post_type'      => self::FLOW,
			'post_status'    => 'live' === $status ? 'publish' : ( 'draft' === $status ? 'draft' : array( 'publish', 'draft' ) ),
			'posts_per_page' => max( 1, min( 100, (int) $per ) ),
			'paged'          => max( 1, (int) $page ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			's'              => $search,
		);
		$q    = new WP_Query( $args );
		return array(
			'items' => array_map(
				function ( $p ) {
					return MoshAI_CF_Data::flow_row( $p->ID );
				},
				$q->posts
			),
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
			'page'  => max( 1, (int) $page ),
		);
	}

	/* ---------- Writers ---------- */

	public static function create_flow( $title, $status = 'publish' ) {
		$id = wp_insert_post(
			array(
				'post_type'   => self::FLOW,
				'post_title'  => $title ? $title : __( 'New funnel', 'ai-mcp' ),
				'post_status' => 'draft' === $status ? 'draft' : 'publish',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_cf_steps', array() );
		return (int) $id;
	}

	public static function update_flow( $id, $data ) {
		$flow = self::flow( $id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$post = array( 'ID' => $flow->ID );
		if ( isset( $data['title'] ) ) {
			$post['post_title'] = sanitize_text_field( (string) $data['title'] );
		}
		if ( isset( $data['status'] ) ) {
			$post['post_status'] = in_array( $data['status'], array( 'live', 'publish' ), true ) ? 'publish' : 'draft';
		}
		if ( count( $post ) > 1 ) {
			$res = wp_update_post( $post, true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return self::flow_row( $flow->ID, true );
	}

	/**
	 * Adds a step. $position: index in the funnel (null = at the end, before the thank-you page
	 * when the funnel already ends with one).
	 */
	public static function add_step( $flow_id, $type, $title = '', $position = null, $settings = array(), $content = null ) {
		$flow = self::flow( $flow_id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$types = self::types();
		if ( ! isset( $types[ $type ] ) ) {
			return new WP_Error( 'cf_type', 'Unknown step type. Use one of: ' . implode( ', ', array_keys( $types ) ) );
		}
		$title = $title ? $title : $types[ $type ][0];
		$id    = wp_insert_post(
			array(
				'post_type'    => self::STEP,
				'post_title'   => $title,
				'post_name'    => sanitize_title( $title . '-' . $flow->ID ),
				'post_status'  => 'publish',
				'post_content' => null === $content ? '' : $content,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_cf_flow', $flow->ID );
		update_post_meta( $id, '_cf_type', $type );
		update_post_meta( $id, '_cf_settings', self::sanitize_settings( $type, is_array( $settings ) ? $settings : array() ) );
		if ( null === $content ) {
			MoshAI_CF_Templates::apply_layout( $id, $type );
		}
		self::template_meta( $id );
		$steps = self::steps( $flow->ID );
		if ( null === $position || '' === $position ) {
			$last     = end( $steps );
			$position = ( $steps && 'thankyou' === self::step_type( $last ) && 'thankyou' !== $type ) ? count( $steps ) - 1 : count( $steps );
		}
		$position = max( 0, min( count( $steps ), (int) $position ) );
		array_splice( $steps, $position, 0, array( (int) $id ) );
		update_post_meta( $flow->ID, '_cf_steps', $steps );
		return (int) $id;
	}

	/** Keeps the page template in sync with the step "template" setting. */
	public static function template_meta( $id ) {
		$s = self::step_settings( $id );
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$map = array(
				'canvas'      => 'elementor_canvas',
				'full_width'  => 'elementor_header_footer',
				'theme'       => 'default',
			);
			update_post_meta( $id, '_wp_page_template', isset( $map[ $s['template'] ] ) ? $map[ $s['template'] ] : 'default' );
		}
	}

	/**
	 * Updates a step. $data: title, slug, settings (replaces those keys) and/or changes (dot paths
	 * such as "bumps.0.title" or "products").
	 */
	public static function update_step( $id, $data ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return new WP_Error( 'cf_step', 'Step not found.' );
		}
		$post = array( 'ID' => $step->ID );
		if ( isset( $data['title'] ) && '' !== $data['title'] ) {
			$post['post_title'] = sanitize_text_field( (string) $data['title'] );
		}
		if ( isset( $data['slug'] ) && '' !== $data['slug'] ) {
			$post['post_name'] = sanitize_title( (string) $data['slug'] );
		}
		if ( count( $post ) > 1 ) {
			$res = wp_update_post( $post, true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$saved = get_post_meta( $step->ID, '_cf_settings', true );
		$saved = is_array( $saved ) ? $saved : array();
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			foreach ( $data['settings'] as $k => $v ) {
				$saved[ sanitize_key( $k ) ] = $v;
			}
		}
		if ( isset( $data['changes'] ) && is_array( $data['changes'] ) ) {
			foreach ( $data['changes'] as $path => $v ) {
				$saved = self::set_path( $saved, (string) $path, $v );
			}
		}
		$clean = self::sanitize_settings( self::step_type( $step->ID ), $saved );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		update_post_meta( $step->ID, '_cf_settings', $clean );
		self::template_meta( $step->ID );
		return self::step_detail( $step->ID );
	}

	private static function set_path( $arr, $path, $value ) {
		$keys = explode( '.', $path );
		$ref  = &$arr;
		foreach ( $keys as $i => $k ) {
			if ( count( $keys ) - 1 === $i ) {
				$ref[ $k ] = $value;
				break;
			}
			if ( ! isset( $ref[ $k ] ) || ! is_array( $ref[ $k ] ) ) {
				$ref[ $k ] = array();
			}
			$ref = &$ref[ $k ];
		}
		unset( $ref );
		return $arr;
	}

	/** Cleans step settings against the type's defaults. */
	public static function sanitize_settings( $type, $s ) {
		$d   = self::step_defaults( $type );
		$out = array();
		foreach ( $d as $k => $def ) {
			if ( ! array_key_exists( $k, $s ) ) {
				continue;
			}
			$v = $s[ $k ];
			switch ( $k ) {
				case 'products':
					$out[ $k ] = self::clean_products( $v );
					break;
				case 'bumps':
					$out[ $k ] = self::clean_bumps( $v );
					break;
				case 'fields':
					$out[ $k ] = 'optin' === $type ? array_map( 'intval', array_intersect_key( (array) $v, $d['fields'] ) ) : self::clean_fields( $v );
					break;
				case 'ab':
					$v         = is_array( $v ) ? $v : array();
					$out[ $k ] = array(
						'enabled'  => empty( $v['enabled'] ) ? 0 : 1,
						'variants' => array_values( array_filter( array_map( 'intval', isset( $v['variants'] ) ? (array) $v['variants'] : array() ) ) ),
						'split'    => array_map( 'intval', isset( $v['split'] ) ? (array) $v['split'] : array() ),
					);
					break;
				case 'custom_css':
					$out[ $k ] = wp_strip_all_tags( (string) $v );
					break;
				case 'webhook_url':
				case 'redirect_url':
					$out[ $k ] = esc_url_raw( (string) $v );
					break;
				case 'message':
				case 'consent':
					$out[ $k ] = wp_kses_post( (string) $v );
					break;
				case 'primary_color':
					$out[ $k ] = (string) sanitize_hex_color( (string) $v );
					break;
				case 'template':
					$out[ $k ] = in_array( $v, array( 'canvas', 'full_width', 'theme' ), true ) ? $v : 'canvas';
					break;
				case 'layout':
					$out[ $k ] = in_array( $v, array( 'two-column', 'one-column', 'two-step', 'modern' ), true ) ? $v : 'two-column';
					break;
				case 'product_options':
					$out[ $k ] = in_array( $v, array( 'none', 'single', 'multiple' ), true ) ? $v : 'none';
					break;
				case 'discount_type':
					$out[ $k ] = in_array( $v, array( 'none', 'percent', 'amount', 'price' ), true ) ? $v : 'none';
					break;
				case 'discount_value':
					$out[ $k ] = max( 0, (float) $v );
					break;
				default:
					if ( is_int( $def ) ) {
						$out[ $k ] = (int) $v;
					} elseif ( is_array( $def ) ) {
						$out[ $k ] = (array) $v;
					} else {
						$out[ $k ] = sanitize_text_field( (string) $v );
					}
			}
		}
		return $out;
	}

	public static function clean_products( $rows ) {
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( is_numeric( $r ) ) {
				$r = array( 'product' => (int) $r );
			}
			if ( ! is_array( $r ) || empty( $r['product'] ) ) {
				continue;
			}
			$out[] = array(
				'product'        => (int) $r['product'],
				'quantity'       => max( 1, (int) ( isset( $r['quantity'] ) ? $r['quantity'] : 1 ) ),
				'discount_type'  => isset( $r['discount_type'] ) && in_array( $r['discount_type'], array( 'none', 'percent', 'amount', 'price' ), true ) ? $r['discount_type'] : 'none',
				'discount_value' => max( 0, (float) ( isset( $r['discount_value'] ) ? $r['discount_value'] : 0 ) ),
				'default'        => empty( $r['default'] ) ? 0 : 1,
			);
		}
		return $out;
	}

	public static function clean_bumps( $rows ) {
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( ! is_array( $r ) || empty( $r['product'] ) ) {
				continue;
			}
			$out[] = array(
				'id'             => ! empty( $r['id'] ) ? sanitize_key( $r['id'] ) : substr( md5( uniqid( '', true ) ), 0, 8 ),
				'enabled'        => isset( $r['enabled'] ) && ! $r['enabled'] ? 0 : 1,
				'product'        => (int) $r['product'],
				'quantity'       => max( 1, (int) ( isset( $r['quantity'] ) ? $r['quantity'] : 1 ) ),
				'discount_type'  => isset( $r['discount_type'] ) && in_array( $r['discount_type'], array( 'none', 'percent', 'amount', 'price' ), true ) ? $r['discount_type'] : 'none',
				'discount_value' => max( 0, (float) ( isset( $r['discount_value'] ) ? $r['discount_value'] : 0 ) ),
				'title'          => sanitize_text_field( isset( $r['title'] ) ? (string) $r['title'] : '' ),
				'label'          => sanitize_text_field( isset( $r['label'] ) && '' !== $r['label'] ? (string) $r['label'] : __( 'Yes, add it to my order', 'ai-mcp' ) ),
				'description'    => wp_kses_post( isset( $r['description'] ) ? (string) $r['description'] : '' ),
				'position'       => isset( $r['position'] ) && in_array( $r['position'], array( 'before_checkout', 'after_customer', 'before_payment', 'after_payment' ), true ) ? $r['position'] : 'before_payment',
				'image'          => empty( $r['image'] ) && isset( $r['image'] ) ? 0 : 1,
				'color'          => (string) sanitize_hex_color( isset( $r['color'] ) ? (string) $r['color'] : '' ),
			);
		}
		return $out;
	}

	public static function clean_fields( $fields ) {
		$out = array();
		foreach ( (array) $fields as $key => $f ) {
			$key = sanitize_key( $key );
			if ( ! $key || ! is_array( $f ) ) {
				continue;
			}
			$row = array();
			if ( isset( $f['enabled'] ) ) {
				$row['enabled'] = $f['enabled'] ? 1 : 0;
			}
			if ( isset( $f['required'] ) ) {
				$row['required'] = $f['required'] ? 1 : 0;
			}
			foreach ( array( 'label', 'placeholder' ) as $t ) {
				if ( isset( $f[ $t ] ) ) {
					$row[ $t ] = sanitize_text_field( (string) $f[ $t ] );
				}
			}
			if ( isset( $f['width'] ) && in_array( $f['width'], array( 'full', 'half' ), true ) ) {
				$row['width'] = $f['width'];
			}
			if ( isset( $f['priority'] ) ) {
				$row['priority'] = (int) $f['priority'];
			}
			$out[ $key ] = $row;
		}
		return $out;
	}

	public static function step_detail( $id ) {
		$row             = self::step_row( $id );
		$row['flow']     = self::step_flow( self::control( $id ) );
		$row['settings'] = self::step_settings( $id );
		$row['control']  = self::control( $id );
		$row['flow_title'] = get_the_title( $row['flow'] );
		$row['siblings'] = array();
		foreach ( self::steps( $row['flow'] ) as $sid ) {
			$row['siblings'][] = array(
				'id'    => $sid,
				'title' => get_the_title( $sid ),
				'type'  => self::step_type( $sid ),
			);
		}
		return $row;
	}

	public static function reorder( $flow_id, $order ) {
		$flow = self::flow( $flow_id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$current = self::steps( $flow->ID );
		$order   = array_values( array_intersect( array_map( 'intval', (array) $order ), $current ) );
		foreach ( $current as $id ) {
			if ( ! in_array( $id, $order, true ) ) {
				$order[] = $id;
			}
		}
		update_post_meta( $flow->ID, '_cf_steps', $order );
		return self::flow_row( $flow->ID, true );
	}

	/** Copies a step post with all its meta. Returns the new ID (not yet placed in a funnel). */
	public static function copy_post( $id, $title = null ) {
		$src = get_post( $id );
		if ( ! $src ) {
			return new WP_Error( 'cf_step', 'Step not found.' );
		}
		$new = wp_insert_post(
			array(
				'post_type'    => self::STEP,
				'post_title'   => null === $title ? $src->post_title . ' ' . __( '(copy)', 'ai-mcp' ) : $title,
				'post_status'  => 'publish',
				'post_content' => $src->post_content,
				'post_excerpt' => $src->post_excerpt,
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$skip = array( '_edit_lock', '_edit_last', '_cf_ab_parent', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets' );
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $v ) {
				add_post_meta( $new, $key, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		return (int) $new;
	}

	public static function duplicate_step( $id ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return new WP_Error( 'cf_step', 'Step not found.' );
		}
		$flow = self::step_flow( $id );
		$new  = self::copy_post( $id );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$s       = get_post_meta( $new, '_cf_settings', true );
		$s       = is_array( $s ) ? $s : array();
		$s['ab'] = array(
			'enabled'  => 0,
			'variants' => array(),
			'split'    => array(),
		);
		update_post_meta( $new, '_cf_settings', $s );
		$steps = self::steps( $flow );
		$pos   = array_search( (int) $id, $steps, true );
		array_splice( $steps, false === $pos ? count( $steps ) : $pos + 1, 0, array( $new ) );
		update_post_meta( $flow, '_cf_steps', $steps );
		return $new;
	}

	public static function delete_step( $id ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return new WP_Error( 'cf_step', 'Step not found.' );
		}
		$control = self::control( $id );
		if ( $control !== (int) $id ) {
			MoshAI_CF_Front::ab_remove_variant( $control, (int) $id );
		} else {
			$s = self::step_settings( $id );
			foreach ( (array) $s['ab']['variants'] as $vid ) {
				wp_trash_post( (int) $vid );
			}
			$flow  = self::step_flow( $id );
			$steps = array_values( array_diff( self::steps( $flow ), array( (int) $id ) ) );
			update_post_meta( $flow, '_cf_steps', $steps );
		}
		wp_trash_post( $step->ID );
		return true;
	}

	public static function duplicate_flow( $id ) {
		$flow = self::flow( $id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		$new = self::create_flow( $flow->post_title . ' ' . __( '(copy)', 'ai-mcp' ), 'draft' );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$ids = array();
		$map = array();
		foreach ( self::steps( $flow->ID ) as $sid ) {
			$copy = self::copy_post( $sid, get_the_title( $sid ) );
			if ( is_wp_error( $copy ) ) {
				continue;
			}
			update_post_meta( $copy, '_cf_flow', $new );
			$s       = get_post_meta( $copy, '_cf_settings', true );
			$s       = is_array( $s ) ? $s : array();
			$s['ab'] = array(
				'enabled'  => 0,
				'variants' => array(),
				'split'    => array(),
			);
			update_post_meta( $copy, '_cf_settings', $s );
			$ids[]       = $copy;
			$map[ $sid ] = $copy;
		}
		self::remap_links( $ids, $map );
		update_post_meta( $new, '_cf_steps', $ids );
		return (int) $new;
	}

	/** After copying a funnel, point next_step / yes_next / no_next to the new step IDs. */
	public static function remap_links( $ids, $map ) {
		foreach ( $ids as $sid ) {
			$s       = get_post_meta( $sid, '_cf_settings', true );
			$s       = is_array( $s ) ? $s : array();
			$changed = false;
			foreach ( array( 'next_step', 'yes_next', 'no_next' ) as $k ) {
				if ( ! empty( $s[ $k ] ) ) {
					$s[ $k ]  = isset( $map[ (int) $s[ $k ] ] ) ? $map[ (int) $s[ $k ] ] : 0;
					$changed = true;
				}
			}
			if ( $changed ) {
				update_post_meta( $sid, '_cf_settings', $s );
			}
		}
	}

	public static function delete_flow( $id ) {
		$flow = self::flow( $id );
		if ( ! $flow ) {
			return new WP_Error( 'cf_flow', 'Funnel not found.' );
		}
		foreach ( self::steps( $flow->ID ) as $sid ) {
			$s = self::step_settings( $sid );
			foreach ( (array) $s['ab']['variants'] as $vid ) {
				wp_trash_post( (int) $vid );
			}
			wp_trash_post( $sid );
		}
		if ( (int) self::setting( 'store_checkout' ) === (int) $flow->ID ) {
			self::update_settings( array( 'store_checkout' => 0 ) );
		}
		wp_trash_post( $flow->ID );
		return true;
	}

	/** Keeps funnels clean when a step is deleted for good from the Trash. */
	public static function on_delete( $post_id ) {
		if ( self::STEP !== get_post_type( $post_id ) ) {
			return;
		}
		$flow = self::step_flow( $post_id );
		if ( $flow ) {
			$ids = get_post_meta( $flow, '_cf_steps', true );
			if ( is_array( $ids ) ) {
				update_post_meta( $flow, '_cf_steps', array_values( array_diff( array_map( 'intval', $ids ), array( (int) $post_id ) ) ) );
			}
		}
	}
}
