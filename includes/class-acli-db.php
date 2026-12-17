<?php
/**
 * Click storage.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the clicks table, writes clicks and purges old ones.
 */
class ACLI_DB {

	/**
	 * Clicks table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'acli_clicks';
	}

	/**
	 * Creates or upgrades the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			clicked_at datetime NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			program varchar(40) NOT NULL DEFAULT '',
			merchant varchar(100) NOT NULL DEFAULT '',
			product varchar(191) NOT NULL DEFAULT '',
			label varchar(191) NOT NULL DEFAULT '',
			button varchar(40) NOT NULL DEFAULT '',
			section varchar(150) NOT NULL DEFAULT '',
			position smallint(5) unsigned NOT NULL DEFAULT 0,
			device varchar(10) NOT NULL DEFAULT '',
			url text NOT NULL,
			PRIMARY KEY  (id),
			KEY clicked_at (clicked_at),
			KEY post_id (post_id, clicked_at),
			KEY program (program, clicked_at),
			KEY product (product)
		) {$charset};";

		dbDelta( $sql );
		update_option( 'acli_db_version', ACLI_DB_VERSION );
	}

	/**
	 * Stores one click.
	 *
	 * @param array $click Sanitised click data.
	 * @return int|false Insert ID.
	 */
	public static function insert( array $click ) {
		global $wpdb;
		$row = array(
			'clicked_at' => current_time( 'mysql', true ),
			'post_id'    => (int) $click['post_id'],
			'program'    => (string) $click['program'],
			'merchant'   => (string) $click['merchant'],
			'product'    => (string) $click['product'],
			'label'      => (string) $click['label'],
			'button'     => (string) $click['button'],
			'section'    => (string) $click['section'],
			'position'   => (int) $click['position'],
			'device'     => (string) $click['device'],
			'url'        => (string) $click['url'],
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table write.
		$ok = $wpdb->insert( self::table(), $row, array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ) );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Deletes clicks older than the retention setting. 0 keeps everything.
	 */
	public static function purge_old() {
		global $wpdb;
		$days = (int) ACLI_Plugin::get_option( 'retention_days' );
		/**
		 * Filters how many days of clicks to keep. 0 keeps everything.
		 *
		 * @param int $days Days.
		 */
		$days = (int) apply_filters( 'acli_retention_days', $days );
		if ( $days <= 0 ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE clicked_at < %s', $table, $cutoff ) );
	}
}
