<?php
/**
 * Step pages on the front end: access rules, canvas template, noindex, custom CSS, A/B split,
 * navigation to the next step, the optin form and the general shortcodes.
 *
 * Shortcodes:
 *   [cartfunnel_next text="Continue"]      button to the next step
 *   [cartfunnel_optin]                     optin form (optin steps)
 *   [cartfunnel_checkout]                  checkout form (checkout steps, see class-cf-checkout.php)
 *   [cartfunnel_offer_product]             offer product card (upsell / downsell steps)
 *   [cartfunnel_offer_yes] [cartfunnel_offer_no]  accept / decline buttons
 *   [cartfunnel_order_details]             order summary (thank-you steps)
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_CF_Front {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 5 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_shortcode( 'cartfunnel_next', array( __CLASS__, 'sc_next' ) );
		add_shortcode( 'cartfunnel_optin', array( __CLASS__, 'sc_optin' ) );
		add_shortcode( 'cartfunnel_order_details', array( __CLASS__, 'sc_order_details' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/** The step being viewed, or null. */
	public static function current() {
		if ( ! is_singular( MoshAI_CF_Data::STEP ) ) {
			return null;
		}
		$p = get_queried_object();
		return $p instanceof WP_Post ? $p : null;
	}

	public static function current_type() {
		$p = self::current();
		return $p ? MoshAI_CF_Data::step_type( $p->ID ) : '';
	}

	public static function body_class( $classes ) {
		$p = self::current();
		if ( $p ) {
			$classes[] = 'cartfunnel-step';
			$classes[] = 'cartfunnel-' . MoshAI_CF_Data::step_type( $p->ID );
			$classes[] = self::color( $p->ID ) ? 'cf-brand' : 'cf-theme-colors';
		}
		return $classes;
	}

	/* ---------- Routing ---------- */

	public static function route() {
		$p = self::current();
		if ( ! $p ) {
			return;
		}
		MoshAI_CartFunnel::safely(
			function () use ( $p ) {
				MoshAI_CF_Front::route_step( $p );
			}
		);
	}

	public static function route_step( $p ) {
		$control = MoshAI_CF_Data::control( $p->ID );
		$flow    = MoshAI_CF_Data::flow( MoshAI_CF_Data::step_flow( $control ) );
		if ( ! $flow || ( 'publish' !== $flow->post_status && ! current_user_can( 'edit_posts' ) ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		nocache_headers();
		// A/B split: visitors of the control step may be sent to a variant (and stay on it).
		if ( $control === (int) $p->ID ) {
			$pick = self::ab_pick( $control );
			if ( $pick && $pick !== (int) $p->ID ) {
				wp_safe_redirect( add_query_arg( self::passthrough(), get_permalink( $pick ) ) );
				exit;
			}
		}
		// Arrived from a previous step: count its conversion (landing pages).
		if ( isset( $_GET['cf_from'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$from = (int) $_GET['cf_from']; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $from && in_array( MoshAI_CF_Data::step_type( $from ), array( 'landing' ), true ) && MoshAI_CF_Data::step_flow( MoshAI_CF_Data::control( $from ) ) === $flow->ID ) {
				MoshAI_CF_Analytics::conversion( $from, 0 );
			}
		}
		$type = MoshAI_CF_Data::step_type( $p->ID );
		if ( 'optin' === $type && 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['cartfunnel_optin'] ) ) { // phpcs:ignore
			self::optin_submit( $p );
		}
		if ( 'thankyou' === $type ) {
			$s     = MoshAI_CF_Data::step_settings( $p->ID );
			$order = self::order_from_request();
			if ( $order && $s['redirect_url'] ) {
				MoshAI_CF_Analytics::visit( $p->ID );
				wp_redirect( $s['redirect_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect
				exit;
			}
		}
		do_action( 'cartfunnel_route_step', $p, $type );
		MoshAI_CF_Analytics::visit( $p->ID );
	}

	/** Query args that travel from step to step. */
	public static function passthrough() {
		$keep = array();
		foreach ( array( 'cf_order', 'cf_key', 'cf_lead', 'cf_from' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$keep[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		return $keep;
	}

	/** The order handed to offer and thank-you steps (?cf_order=ID&cf_key=wc_order_...). */
	public static function order_from_request() {
		if ( ! function_exists( 'wc_get_order' ) || empty( $_GET['cf_order'] ) || empty( $_GET['cf_key'] ) ) { // phpcs:ignore
			return null;
		}
		$order = wc_get_order( absint( $_GET['cf_order'] ) ); // phpcs:ignore
		if ( ! $order || ! hash_equals( (string) $order->get_order_key(), sanitize_text_field( wp_unslash( $_GET['cf_key'] ) ) ) ) { // phpcs:ignore
			return null;
		}
		return $order;
	}

	/* ---------- Navigation ---------- */

	/**
	 * Next step after $step_id. $branch: "yes" / "no" for offers. Order of checks: the step's own
	 * next_step / yes_next / no_next, then the funnel order (an accepted upsell skips the downsell
	 * that follows it).
	 */
	public static function next_step( $step_id, $branch = '' ) {
		$control = MoshAI_CF_Data::control( $step_id );
		$s       = MoshAI_CF_Data::step_settings( $control );
		$type    = MoshAI_CF_Data::step_type( $control );
		if ( 'yes' === $branch && ! empty( $s['yes_next'] ) && MoshAI_CF_Data::step( $s['yes_next'] ) ) {
			return (int) $s['yes_next'];
		}
		if ( 'no' === $branch && ! empty( $s['no_next'] ) && MoshAI_CF_Data::step( $s['no_next'] ) ) {
			return (int) $s['no_next'];
		}
		if ( ! empty( $s['next_step'] ) && MoshAI_CF_Data::step( $s['next_step'] ) ) {
			return (int) $s['next_step'];
		}
		$steps = MoshAI_CF_Data::steps( MoshAI_CF_Data::step_flow( $control ) );
		$pos   = array_search( $control, $steps, true );
		if ( false === $pos ) {
			return 0;
		}
		for ( $i = $pos + 1; $i < count( $steps ); $i++ ) {
			$t = MoshAI_CF_Data::step_type( $steps[ $i ] );
			if ( 'upsell' === $type && 'yes' === $branch && 'downsell' === $t ) {
				continue;
			}
			return (int) $steps[ $i ];
		}
		return 0;
	}

	/** URL of the next step, carrying the order / lead along. */
	public static function next_url( $step_id, $branch = '', $args = array() ) {
		$next = self::next_step( $step_id, $branch );
		if ( ! $next ) {
			return '';
		}
		$args = array_merge( self::passthrough(), $args );
		unset( $args['cf_from'] );
		$args['cf_from'] = (int) $step_id;
		return add_query_arg( array_map( 'rawurlencode', $args ), get_permalink( $next ) );
	}

	/* ---------- A/B split ---------- */

	/** Picks the version a visitor sees and remembers it in a cookie for 30 days. */
	public static function ab_pick( $control ) {
		$s = MoshAI_CF_Data::step_settings( $control );
		if ( empty( $s['ab']['enabled'] ) || empty( $s['ab']['variants'] ) ) {
			return 0;
		}
		$ids = array_merge( array( (int) $control ), array_map( 'intval', (array) $s['ab']['variants'] ) );
		$ids = array_values( array_filter( $ids, array( 'MoshAI_CF_Data', 'step' ) ) );
		$cookie = 'cf_ab_' . $control;
		if ( isset( $_COOKIE[ $cookie ] ) && in_array( (int) $_COOKIE[ $cookie ], $ids, true ) ) {
			return (int) $_COOKIE[ $cookie ];
		}
		$weights = array();
		$total   = 0;
		foreach ( $ids as $id ) {
			$w              = isset( $s['ab']['split'][ $id ] ) ? max( 0, (int) $s['ab']['split'][ $id ] ) : (int) floor( 100 / count( $ids ) );
			$weights[ $id ] = $w;
			$total         += $w;
		}
		$pick = (int) $control;
		if ( $total > 0 ) {
			$r = wp_rand( 1, $total );
			foreach ( $weights as $id => $w ) {
				$r -= $w;
				if ( $r <= 0 ) {
					$pick = (int) $id;
					break;
				}
			}
		}
		if ( ! headers_sent() ) {
			setcookie( $cookie, (string) $pick, time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		return $pick;
	}

	public static function ab_start( $control ) {
		if ( MoshAI_CF_Data::control( $control ) !== (int) $control ) {
			return new WP_Error( 'cf_ab', 'Start the test on the original step, not on a variant.' );
		}
		$s = MoshAI_CF_Data::step_settings( $control );
		if ( empty( $s['ab']['variants'] ) ) {
			$v = self::ab_add_variant( $control );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			$s = MoshAI_CF_Data::step_settings( $control );
		}
		$s['ab']['enabled'] = 1;
		return MoshAI_CF_Data::update_step( $control, array( 'settings' => array( 'ab' => $s['ab'] ) ) );
	}

	public static function ab_add_variant( $control ) {
		if ( ! MoshAI_CF_Data::step( $control ) ) {
			return new WP_Error( 'cf_step', 'Step not found.' );
		}
		$s   = MoshAI_CF_Data::step_settings( $control );
		$new = MoshAI_CF_Data::copy_post( $control, get_the_title( $control ) . ' ' . sprintf( /* translators: %s letter */ __( '(variant %s)', 'ai-mcp' ), chr( 66 + count( (array) $s['ab']['variants'] ) ) ) );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		update_post_meta( $new, '_cf_ab_parent', (int) $control );
		$vs                    = (array) $s['ab']['variants'];
		$vs[]                  = (int) $new;
		$ids                   = array_merge( array( (int) $control ), $vs );
		$split                 = array();
		$each                  = (int) floor( 100 / count( $ids ) );
		foreach ( $ids as $i => $id ) {
			$split[ $id ] = 0 === $i ? 100 - $each * ( count( $ids ) - 1 ) : $each;
		}
		$s['ab']['variants'] = $vs;
		$s['ab']['split']    = $split;
		// Variants share the control's settings but never run their own test.
		$vset       = MoshAI_CF_Data::step_settings( $control );
		$vset['ab'] = array(
			'enabled'  => 0,
			'variants' => array(),
			'split'    => array(),
		);
		update_post_meta( $new, '_cf_settings', $vset );
		MoshAI_CF_Data::update_step( $control, array( 'settings' => array( 'ab' => $s['ab'] ) ) );
		return (int) $new;
	}

	public static function ab_remove_variant( $control, $variant ) {
		$s                   = MoshAI_CF_Data::step_settings( $control );
		$s['ab']['variants'] = array_values( array_diff( array_map( 'intval', (array) $s['ab']['variants'] ), array( (int) $variant ) ) );
		unset( $s['ab']['split'][ $variant ] );
		if ( ! $s['ab']['variants'] ) {
			$s['ab']['enabled'] = 0;
			$s['ab']['split']   = array();
		}
		return MoshAI_CF_Data::update_step( $control, array( 'settings' => array( 'ab' => $s['ab'] ) ) );
	}

	public static function ab_split( $control, $split ) {
		$s     = MoshAI_CF_Data::step_settings( $control );
		$ids   = array_merge( array( (int) $control ), array_map( 'intval', (array) $s['ab']['variants'] ) );
		$clean = array();
		foreach ( $ids as $id ) {
			$clean[ $id ] = isset( $split[ $id ] ) ? max( 0, min( 100, (int) $split[ $id ] ) ) : 0;
		}
		if ( 100 !== array_sum( $clean ) ) {
			return new WP_Error( 'cf_ab', 'The traffic split must add up to 100.' );
		}
		$s['ab']['split'] = $clean;
		return MoshAI_CF_Data::update_step( $control, array( 'settings' => array( 'ab' => $s['ab'] ) ) );
	}

	/** Ends the test: the winner takes the control's place in the funnel, the others go to Trash. */
	public static function ab_winner( $control, $winner ) {
		$control = (int) $control;
		$winner  = (int) $winner;
		$s       = MoshAI_CF_Data::step_settings( $control );
		$ids     = array_merge( array( $control ), array_map( 'intval', (array) $s['ab']['variants'] ) );
		if ( ! in_array( $winner, $ids, true ) ) {
			return new WP_Error( 'cf_ab', 'The winner must be the original step or one of its variants.' );
		}
		$flow = MoshAI_CF_Data::step_flow( $control );
		foreach ( $ids as $id ) {
			if ( $id !== $winner ) {
				wp_trash_post( $id );
			}
		}
		$off = array(
			'enabled'  => 0,
			'variants' => array(),
			'split'    => array(),
		);
		if ( $winner !== $control ) {
			delete_post_meta( $winner, '_cf_ab_parent' );
			update_post_meta( $winner, '_cf_flow', $flow );
			$steps = MoshAI_CF_Data::steps( $flow );
			$all   = get_post_meta( $flow, '_cf_steps', true );
			$all   = is_array( $all ) ? array_map( 'intval', $all ) : $steps;
			$pos   = array_search( $control, $all, true );
			if ( false !== $pos ) {
				$all[ $pos ] = $winner;
			}
			update_post_meta( $flow, '_cf_steps', array_values( $all ) );
		}
		MoshAI_CF_Data::update_step( $winner, array( 'settings' => array( 'ab' => $off ) ) );
		return MoshAI_CF_Data::flow_row( $flow, true );
	}

	/* ---------- Template, robots, assets ---------- */

	public static function template( $template ) {
		$p = self::current();
		if ( ! $p ) {
			return $template;
		}
		$page_tpl = (string) get_post_meta( $p->ID, '_wp_page_template', true );
		if ( 0 === strpos( $page_tpl, 'elementor_' ) && defined( 'ELEMENTOR_VERSION' ) ) {
			return $template; // Elementor Canvas / Full width handle it.
		}
		$s = MoshAI_CF_Data::step_settings( $p->ID );
		if ( 'canvas' === $s['template'] ) {
			return MOSHAI_CF_DIR . 'templates/canvas.php';
		}
		if ( 'theme' === $s['template'] || 'full_width' === $s['template'] ) {
			$page = locate_template( array( 'page.php', 'singular.php', 'index.php' ) );
			return $page ? $page : $template;
		}
		return $template;
	}

	public static function robots( $robots ) {
		$p = self::current();
		if ( $p ) {
			$s = MoshAI_CF_Data::step_settings( $p->ID );
			if ( ! empty( $s['noindex'] ) || MoshAI_CF_Data::setting( 'noindex' ) ) {
				$robots['noindex']  = true;
				$robots['nofollow'] = true;
				unset( $robots['max-image-preview'] );
			}
		}
		return $robots;
	}

	public static function color( $step_id = 0 ) {
		$c = '';
		if ( $step_id ) {
			$s = MoshAI_CF_Data::step_settings( $step_id );
			$c = isset( $s['primary_color'] ) ? (string) $s['primary_color'] : '';
		}
		if ( $c ) {
			return $c;
		}
		$g = (string) MoshAI_CF_Data::setting( 'primary_color' );
		// The stock orange means "not chosen": pages then take their colors from the theme.
		return ( $g && '#f06335' !== strtolower( $g ) ) ? $g : '';
	}

	/** Black or white text, whichever reads better on $hex. */
	public static function on_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#fff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $w * $c;
		}
		return $lum > 0.4 ? '#000' : '#fff';
	}

	public static function assets() {
		$p = self::current();
		if ( ! $p ) {
			return;
		}
		wp_enqueue_style( 'cartfunnel-front', MOSHAI_CF_URL . 'assets/cf-front.css', array(), MOSHAI_VERSION . '.' . (int) @filemtime( MOSHAI_CF_DIR . 'assets/cf-front.css' ) );
		$s   = MoshAI_CF_Data::step_settings( $p->ID );
		$brand = self::color( $p->ID );
		$css   = $brand ? '.cartfunnel-step{--cf-brand:' . esc_attr( $brand ) . ';--cf-on-brand:' . esc_attr( self::on_color( $brand ) ) . ';}' : '';
		if ( ! empty( $s['custom_css'] ) ) {
			$css .= "\n" . wp_strip_all_tags( (string) $s['custom_css'] );
		}
		if ( '' !== $css ) {
			wp_add_inline_style( 'cartfunnel-front', $css );
		}
		wp_enqueue_script( 'cartfunnel-front', MOSHAI_CF_URL . 'assets/cf-front.js', array( 'jquery' ), MOSHAI_VERSION, true );
		wp_localize_script(
			'cartfunnel-front',
			'CartFunnel',
			array(
				'step'    => (int) $p->ID,
				'type'    => MoshAI_CF_Data::step_type( $p->ID ),
				'ajax'    => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( '%%endpoint%%' ) : '',
				'nonce'   => wp_create_nonce( 'cartfunnel_front' ),
				'layout'  => isset( $s['layout'] ) ? $s['layout'] : '',
				'i18n'    => array(
					'next'    => __( 'Continue to payment', 'ai-mcp' ),
					'back'    => __( 'Back', 'ai-mcp' ),
					'wait'    => __( 'Please wait…', 'ai-mcp' ),
				),
			)
		);
	}

	/* ---------- Shortcodes ---------- */

	public static function sc_next( $atts ) {
		$p = self::current();
		if ( ! $p ) {
			return '';
		}
		$s    = MoshAI_CF_Data::step_settings( $p->ID );
		$atts = shortcode_atts(
			array(
				'text'  => isset( $s['button_text'] ) && $s['button_text'] ? $s['button_text'] : __( 'Continue', 'ai-mcp' ),
				'class' => '',
				'url'   => '',
			),
			$atts,
			'cartfunnel_next'
		);
		$url  = $atts['url'] ? $atts['url'] : self::next_url( $p->ID );
		if ( ! $url ) {
			return current_user_can( 'edit_posts' ) ? '<p class="cf-admin-note">' . esc_html__( 'CartFunnel: this is the last step, so the button has nowhere to go. Add a step after it.', 'ai-mcp' ) . '</p>' : '';
		}
		return '<p class="cf-next-wrap"><a class="cf-button ' . esc_attr( $atts['class'] ) . '" href="' . esc_url( $url ) . '">' . esc_html( $atts['text'] ) . '</a></p>';
	}

	public static function sc_optin( $atts ) {
		$p = self::current();
		if ( ! $p || 'optin' !== MoshAI_CF_Data::step_type( $p->ID ) ) {
			return current_user_can( 'edit_posts' ) ? '<p class="cf-admin-note">' . esc_html__( 'CartFunnel: the optin form only works on optin steps.', 'ai-mcp' ) . '</p>' : '';
		}
		$s      = MoshAI_CF_Data::step_settings( $p->ID );
		$f      = $s['fields'];
		$err    = isset( $_GET['cf_error'] ) ? sanitize_text_field( wp_unslash( $_GET['cf_error'] ) ) : ''; // phpcs:ignore
		$h      = '<form class="cf-optin" method="post" action="">';
		if ( $err ) {
			$h .= '<p class="cf-error">' . esc_html__( 'Please enter a valid email address.', 'ai-mcp' ) . '</p>';
		}
		$h .= '<input type="hidden" name="cartfunnel_optin" value="1">' . wp_nonce_field( 'cartfunnel_optin_' . $p->ID, '_cfnonce', true, false );
		$h .= '<div class="cf-optin-row">';
		if ( ! empty( $f['first_name'] ) ) {
			$h .= '<p class="cf-field"><label>' . esc_html__( 'First name', 'ai-mcp' ) . '<input type="text" name="cf_first_name" autocomplete="given-name" required></label></p>';
		}
		if ( ! empty( $f['last_name'] ) ) {
			$h .= '<p class="cf-field"><label>' . esc_html__( 'Last name', 'ai-mcp' ) . '<input type="text" name="cf_last_name" autocomplete="family-name"></label></p>';
		}
		$h .= '</div><p class="cf-field"><label>' . esc_html__( 'Email', 'ai-mcp' ) . '<input type="email" name="cf_email" autocomplete="email" required></label></p>';
		if ( ! empty( $f['phone'] ) ) {
			$h .= '<p class="cf-field"><label>' . esc_html__( 'Phone', 'ai-mcp' ) . '<input type="tel" name="cf_phone" autocomplete="tel"></label></p>';
		}
		if ( ! empty( $s['consent'] ) ) {
			$h .= '<p class="cf-consent"><label><input type="checkbox" name="cf_consent" value="1" required> ' . wp_kses_post( $s['consent'] ) . '</label></p>';
		}
		$h .= '<p style="display:none"><label>Website<input type="text" name="cf_website" tabindex="-1" autocomplete="off"></label></p>';
		$h .= '<p><button type="submit" class="cf-button">' . esc_html( $s['button_text'] ) . '</button></p></form>';
		return $h;
	}

	private static function optin_submit( $p ) {
		if ( ! isset( $_POST['_cfnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_cfnonce'] ) ), 'cartfunnel_optin_' . $p->ID ) ) {
			return;
		}
		if ( ! empty( $_POST['cf_website'] ) ) {
			return; // Honeypot.
		}
		$email = isset( $_POST['cf_email'] ) ? sanitize_email( wp_unslash( $_POST['cf_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'cf_error', 'email', get_permalink( $p->ID ) ) );
			exit;
		}
		$lead = array(
			'email'      => $email,
			'first_name' => isset( $_POST['cf_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_first_name'] ) ) : '',
			'last_name'  => isset( $_POST['cf_last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_last_name'] ) ) : '',
			'phone'      => isset( $_POST['cf_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_phone'] ) ) : '',
		);
		$control = MoshAI_CF_Data::control( $p->ID );
		$id      = MoshAI_CF_Analytics::add_lead( MoshAI_CF_Data::step_flow( $control ), $p->ID, $lead );
		MoshAI_CF_Analytics::conversion( $p->ID, 0 );
		$s = MoshAI_CF_Data::step_settings( $p->ID );
		if ( $s['webhook_url'] ) {
			wp_remote_post(
				$s['webhook_url'],
				array(
					'timeout'  => 5,
					'blocking' => false,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'body'     => wp_json_encode(
						array_merge(
							$lead,
							array(
								'funnel' => get_the_title( MoshAI_CF_Data::step_flow( $control ) ),
								'step'   => get_the_title( $p->ID ),
								'site'   => home_url(),
								'date'   => gmdate( 'c' ),
							)
						)
					),
				)
			);
		}
		do_action( 'cartfunnel_optin', $lead, $p->ID, $id );
		$next = self::next_url( $p->ID, '', array( 'cf_lead' => (int) $id ) );
		wp_safe_redirect( $next ? $next : add_query_arg( 'cf_done', 1, get_permalink( $p->ID ) ) );
		exit;
	}

	public static function sc_order_details( $atts ) {
		$p = self::current();
		if ( ! $p ) {
			return '';
		}
		$s     = MoshAI_CF_Data::step_settings( $p->ID );
		$order = self::order_from_request();
		$h     = '';
		if ( ! empty( $s['message'] ) ) {
			$h .= '<div class="cf-thankyou-message">' . wp_kses_post( $s['message'] ) . '</div>';
		}
		if ( ! $order ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return $h . '<div class="cf-admin-note">' . esc_html__( 'CartFunnel preview: the order summary shows here after a real checkout. Place a test order through this funnel to see it.', 'ai-mcp' ) . '</div>';
			}
			return $h . ( isset( $_GET['cf_lead'] ) ? '' : '<p class="cf-muted">' . esc_html__( 'Thanks for stopping by.', 'ai-mcp' ) . '</p>' ); // phpcs:ignore
		}
		if ( empty( $s['order_details'] ) ) {
			return $h;
		}
		ob_start();
		if ( ! $order->has_status( 'failed' ) ) {
			echo '<div class="cf-ty-hero"><span class="cf-ty-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 11-11-1.4-1.4z"/></svg></span>';
			/* translators: %s: order number */
			echo '<div class="cf-ty-hero-text"><strong>' . sprintf( esc_html__( 'Order #%s', 'ai-mcp' ), esc_html( $order->get_order_number() ) ) . '</strong>';
			/* translators: %s: billing email */
			echo '<span>' . sprintf( esc_html__( 'We sent your receipt to %s.', 'ai-mcp' ), esc_html( $order->get_billing_email() ) ) . '</span></div></div>';
		}
		echo '<div class="woocommerce cf-order-details">';
		wc_get_template( 'checkout/thankyou.php', array( 'order' => $order ) );
		echo '</div>';
		return $h . ob_get_clean();
	}
}
