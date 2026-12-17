<?php
/**
 * Bootstrap, options and lifecycle.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
class ACLI_Plugin {

	const OPTION = 'acli_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'programs'       => array(),
			'custom_rules'   => '',
			'retention_days' => 365,
			'skip_editors'   => 1,
			'setup_done'     => 0,
		);
	}

	/**
	 * Reads one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get_option( $key ) {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Capability needed to see reports and change settings.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to view reports and change settings.
		 *
		 * @param string $capability Default manage_options.
		 */
		return apply_filters( 'acli_capability', 'manage_options' );
	}

	/**
	 * Hooks everything up.
	 */
	public static function init() {
		if ( get_option( 'acli_db_version' ) !== ACLI_DB_VERSION ) {
			ACLI_DB::install();
		}

		ACLI_Tracker::init();
		add_action( 'acli_daily', array( 'ACLI_DB', 'purge_old' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );

		if ( is_admin() ) {
			ACLI_Admin::init();
		}

		/**
		 * Fires once Affiliate Click Insights has loaded. Add-ons hook in here.
		 */
		do_action( 'acli_loaded' );
	}

	/**
	 * Activation: create table, schedule clean-up.
	 */
	public static function activate() {
		ACLI_DB::install();
		if ( ! get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
		if ( ! wp_next_scheduled( 'acli_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'acli_daily' );
		}
	}

	/**
	 * Deactivation: stop scheduled jobs. Data stays until uninstall.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'acli_daily' );
		wp_clear_scheduled_hook( 'aclip_daily' );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you click a link to an affiliate partner, this site records the page you clicked from, the link you clicked, its position on the page, and whether you used a phone or a computer. It does not set cookies, store your IP address or browser details, or build a profile of you. These counts are used to see which content is useful to readers.', 'abrv-affiliate-click-insights' ) . '</p>';
		wp_add_privacy_policy_content( 'ABRV Affiliate Click Insights', wp_kses_post( $text ) );
	}
}
