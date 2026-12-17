<?php

/**
 * Plugin Name:       ABRV Affiliate Click Insights
 * Plugin URI:        https://plugins.abrv.co.uk/affiliate-click-insights/
 * Description:       See which pages, products, merchants and affiliate programs get your affiliate clicks. Counts clicks without cookies, redirects or personal data.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            ABRV Plugins
 * Author URI:        https://plugins.abrv.co.uk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       abrv-affiliate-click-insights
 *
 * @package AffiliateClickInsights
 */
defined( 'ABSPATH' ) || exit;
// When the free and Pro copies are both installed, only one may load. Freemius
// switches to the copy being activated and deactivates the other.
// Everything below sits inside the else block so PHP does not declare its
// functions twice (top-level functions are declared before any return runs).
if ( function_exists( 'acli_fs' ) ) {
    acli_fs()->set_basename( false, __FILE__ );
} elseif ( !defined( 'ACLI_VERSION' ) ) {
    define( 'ACLI_VERSION', '1.1.1' );
    define( 'ACLI_DB_VERSION', '1' );
    define( 'ACLI_FILE', __FILE__ );
    define( 'ACLI_DIR', plugin_dir_path( __FILE__ ) );
    define( 'ACLI_URL', plugin_dir_url( __FILE__ ) );
    if ( file_exists( ACLI_DIR . 'vendor/freemius/start.php' ) ) {
        /**
         * Freemius SDK instance: licensing, upgrades and Pro updates.
         *
         * @return Freemius
         */
        function acli_fs() {
            global $acli_fs;
            if ( !isset( $acli_fs ) ) {
                require_once ACLI_DIR . 'vendor/freemius/start.php';
                $acli_fs = fs_dynamic_init( array(
                    'id'               => '48587',
                    'slug'             => 'abrv-affiliate-click-insights',
                    'premium_slug'     => 'abrv-affiliate-click-insights-premium',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_429518313b3b9f4de3d4675d3e829',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'acli-reports',
                        'contact' => false,
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $acli_fs;
        }

        acli_fs();
        do_action( 'acli_fs_loaded' );
        acli_fs()->add_action( 'after_uninstall', 'acli_uninstall_cleanup' );
    }
    /**
     * Removes all plugin data. Runs when the plugin is deleted from the Plugins screen.
     */
    function acli_uninstall_cleanup() {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}acli_clicks" );
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aclip_earnings" );
        // phpcs:enable
        foreach ( array(
            'acli_settings',
            'acli_db_version',
            'aclip_db_version',
            'aclip_imports',
            'aclip_health',
            'aclip_last_weekly',
            'aclip_last_alert'
        ) as $option ) {
            delete_option( $option );
        }
        wp_clear_scheduled_hook( 'acli_daily' );
        wp_clear_scheduled_hook( 'aclip_daily' );
    }

    require_once ACLI_DIR . 'includes/class-acli-plugin.php';
    require_once ACLI_DIR . 'includes/class-acli-programs.php';
    require_once ACLI_DIR . 'includes/class-acli-db.php';
    require_once ACLI_DIR . 'includes/class-acli-tracker.php';
    require_once ACLI_DIR . 'includes/class-acli-reports.php';
    if ( is_admin() ) {
        require_once ACLI_DIR . 'includes/class-acli-admin.php';
    }
    register_activation_hook( __FILE__, array('ACLI_Plugin', 'activate') );
    register_deactivation_hook( __FILE__, array('ACLI_Plugin', 'deactivate') );
    add_action( 'plugins_loaded', array('ACLI_Plugin', 'init') );
    /**
     * Loads Pro features when a Pro licence is active. The pro__premium_only folder
     * is left out of the free wordpress.org build.
     */
    function acli_load_pro() {
        if ( !function_exists( 'acli_fs' ) ) {
            return;
        }
    }

    add_action( 'acli_loaded', 'acli_load_pro' );
}