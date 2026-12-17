<?php
/**
 * Front-end click beacon and the REST endpoint that records it.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records affiliate clicks.
 */
class ACLI_Tracker {

	const REST_NAMESPACE = 'acli/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Should this visitor's clicks be skipped (site editors testing their own links)?
	 *
	 * @return bool
	 */
	protected static function skip_current_user() {
		return ACLI_Plugin::get_option( 'skip_editors' ) && current_user_can( 'edit_posts' );
	}

	/**
	 * Loads the beacon script.
	 */
	public static function enqueue() {
		$targets = ACLI_Programs::for_script();
		if ( ( ! $targets['hosts'] && ! $targets['paths'] ) || self::skip_current_user() || is_preview() ) {
			return;
		}

		wp_enqueue_script( 'acli-tracker', ACLI_URL . 'assets/js/acli-tracker.js', array(), ACLI_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script(
			'acli-tracker',
			'acliConfig',
			array(
				'endpoint' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/e' ) ),
				'postId'   => is_singular() ? (int) get_queried_object_id() : 0,
				'hosts'    => $targets['hosts'],
				'paths'    => $targets['paths'],
			)
		);
	}

	/**
	 * Registers the public beacon route.
	 */
	public static function routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/e',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'record' ),
				// Public on purpose: anonymous visitors send the beacon. Input is validated below.
				'permission_callback' => '__return_true',
				'args'                => array(
					'url'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'post'     => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'label'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'button'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'section'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'position' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Is the request from a known bot or crawler?
	 *
	 * @return bool
	 */
	protected static function is_bot() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return true;
		}
		return (bool) preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse|pingdom|monitor|curl|wget|python|httpclient|facebookexternalhit/i', $ua );
	}

	/**
	 * Per-visitor flood guard so one script can't fill the table or crowd out real clicks.
	 * The visitor is identified by a salted hash of their IP address, kept for two minutes
	 * only; the IP itself is never stored.
	 *
	 * @return bool True if under the limit.
	 */
	protected static function under_rate_limit() {
		/**
		 * Filters the most clicks recorded per minute from one visitor.
		 *
		 * @param int $limit Default 30.
		 */
		$limit = (int) apply_filters( 'acli_rate_limit_per_minute', 30 );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'acli_rl_' . substr( wp_hash( $ip . '|' . gmdate( 'YmdHi' ) ), 0, 20 );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Records a click.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function record( WP_REST_Request $request ) {
		$none = new WP_REST_Response( null, 204 );

		$url = esc_url_raw( substr( trim( (string) $request['url'] ), 0, 2048 ), array( 'http', 'https' ) );
		if ( ! $url || self::is_bot() ) {
			return $none;
		}

		$program = ACLI_Programs::match( $url );
		if ( ! $program ) {
			return $none;
		}

		$post_id = absint( $request['post'] );
		if ( $post_id && 'publish' !== get_post_status( $post_id ) ) {
			$post_id = 0;
		}

		if ( ! self::under_rate_limit() ) {
			return new WP_REST_Response( null, 429 );
		}

		$info  = ACLI_Programs::describe( $url, $program );
		$click = array(
			'post_id'  => $post_id,
			'program'  => $program,
			'merchant' => $info['merchant'],
			'product'  => $info['product'],
			'label'    => mb_substr( sanitize_text_field( (string) $request['label'] ), 0, 191 ),
			'button'   => substr( sanitize_title( (string) $request['button'] ), 0, 40 ),
			'section'  => mb_substr( sanitize_text_field( (string) $request['section'] ), 0, 150 ),
			'position' => min( 999, absint( $request['position'] ) ),
			'device'   => wp_is_mobile() ? 'mobile' : 'desktop',
			'url'      => $url,
		);

		/**
		 * Filters a click before it is stored. Return false to drop it.
		 *
		 * @param array|false     $click   Click data.
		 * @param WP_REST_Request $request Request.
		 */
		$click = apply_filters( 'acli_pre_record_click', $click, $request );
		if ( ! $click ) {
			return $none;
		}

		$id = ACLI_DB::insert( $click );
		if ( $id ) {
			/**
			 * Fires after a click is stored.
			 *
			 * @param int   $id    Row ID.
			 * @param array $click Click data.
			 */
			do_action( 'acli_click_recorded', $id, $click );
		}

		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
