<?php
/**
 * Report queries.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Aggregates clicks for the admin screens, CSV export and add-ons.
 */
class ACLI_Reports {

	/**
	 * Report dimensions: column grouped on, and the label column.
	 *
	 * @return array<string, array>
	 */
	public static function dimensions() {
		$dims = array(
			'page'     => array(
				'column' => 'post_id',
				'label'  => __( 'Page', 'abrv-affiliate-click-insights' ),
			),
			'product'  => array(
				'column' => 'product',
				'label'  => __( 'Product', 'abrv-affiliate-click-insights' ),
			),
			'merchant' => array(
				'column' => 'merchant',
				'label'  => __( 'Merchant', 'abrv-affiliate-click-insights' ),
			),
			'program'  => array(
				'column' => 'program',
				'label'  => __( 'Affiliate program', 'abrv-affiliate-click-insights' ),
			),
			'button'   => array(
				'column' => 'button',
				'label'  => __( 'Link type', 'abrv-affiliate-click-insights' ),
			),
			'section'  => array(
				'column' => 'section',
				'label'  => __( 'Section', 'abrv-affiliate-click-insights' ),
			),
			'position' => array(
				'column' => 'position',
				'label'  => __( 'Position on page', 'abrv-affiliate-click-insights' ),
			),
			'device'   => array(
				'column' => 'device',
				'label'  => __( 'Device', 'abrv-affiliate-click-insights' ),
			),
		);
		return apply_filters( 'acli_dimensions', $dims );
	}

	/**
	 * Date range presets in days.
	 *
	 * @return array<int, string>
	 */
	public static function range_presets() {
		$presets = array(
			7   => __( 'Last 7 days', 'abrv-affiliate-click-insights' ),
			30  => __( 'Last 30 days', 'abrv-affiliate-click-insights' ),
			90  => __( 'Last 90 days', 'abrv-affiliate-click-insights' ),
			365 => __( 'Last 12 months', 'abrv-affiliate-click-insights' ),
		);
		/**
		 * Filters the date range presets (days => label).
		 *
		 * @param array $presets Presets.
		 */
		return apply_filters( 'acli_range_presets', $presets );
	}

	/**
	 * Builds a range from days back, ending now. Dates are UTC.
	 *
	 * @param int $days Days.
	 * @return array{from: string, to: string, days: int}
	 */
	public static function range_from_days( $days ) {
		$days    = max( 1, (int) $days );
		$to      = time();
		$from    = strtotime( gmdate( 'Y-m-d 00:00:00', $to - ( $days - 1 ) * DAY_IN_SECONDS ) );
		return array(
			'from' => gmdate( 'Y-m-d H:i:s', $from ),
			'to'   => gmdate( 'Y-m-d H:i:s', $to ),
			'days' => $days,
		);
	}

	/**
	 * The range before this one, same length. Used for comparisons.
	 *
	 * @param array $range Range.
	 * @return array
	 */
	public static function previous_range( array $range ) {
		$from = strtotime( $range['from'] . ' UTC' );
		$to   = strtotime( $range['to'] . ' UTC' );
		$len  = $to - $from;
		return array(
			'from' => gmdate( 'Y-m-d H:i:s', $from - $len - 1 ),
			'to'   => gmdate( 'Y-m-d H:i:s', $from - 1 ),
			'days' => $range['days'],
		);
	}

	/**
	 * WHERE clause for a range plus optional exact-match filters.
	 *
	 * @param array $range   Range.
	 * @param array $filters Column => value.
	 * @return string Prepared SQL fragment.
	 */
	protected static function where( array $range, array $filters = array() ) {
		global $wpdb;
		$sql     = $wpdb->prepare( 'clicked_at BETWEEN %s AND %s', $range['from'], $range['to'] );
		$allowed = array( 'post_id', 'program', 'merchant', 'product', 'button', 'section', 'device', 'position' );
		foreach ( $filters as $column => $value ) {
			if ( ! in_array( $column, $allowed, true ) || '' === (string) $value ) {
				continue;
			}
			$format = in_array( $column, array( 'post_id', 'position' ), true ) ? '%d' : '%s';
			$sql   .= $wpdb->prepare( " AND {$column} = {$format}", $value ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- whitelisted column and format.
		}
		return $sql;
	}

	/**
	 * Total clicks in a range.
	 *
	 * @param array $range   Range.
	 * @param array $filters Filters.
	 * @return int
	 */
	public static function total( array $range, array $filters = array() ) {
		global $wpdb;
		$table = ACLI_DB::table();
		$where = self::where( $range, $filters );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared in where().
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
	}

	/**
	 * Clicks per day, with empty days filled in. Days are in the site's time zone.
	 *
	 * @param array $range   Range.
	 * @param array $filters Filters.
	 * @return array<string, int> Y-m-d => clicks.
	 */
	public static function daily( array $range, array $filters = array() ) {
		global $wpdb;
		$table  = ACLI_DB::table();
		$where  = self::where( $range, $filters );
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared in where().
		$rows = $wpdb->get_results( "SELECT clicked_at FROM {$table} WHERE {$where}", ARRAY_A );

		$days  = array();
		$start = strtotime( $range['from'] . ' UTC' ) + $offset;
		$end   = strtotime( $range['to'] . ' UTC' ) + $offset;
		for ( $t = strtotime( gmdate( 'Y-m-d', $start ) . ' UTC' ); $t <= $end; $t += DAY_IN_SECONDS ) {
			$days[ gmdate( 'Y-m-d', $t ) ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$day = gmdate( 'Y-m-d', strtotime( $row['clicked_at'] . ' UTC' ) + $offset );
			if ( isset( $days[ $day ] ) ) {
				++$days[ $day ];
			}
		}
		return $days;
	}

	/**
	 * Top values for a dimension.
	 *
	 * @param string $dimension Dimension key.
	 * @param array  $range     Range.
	 * @param array  $filters   Filters.
	 * @param int    $limit     Rows (0 = all).
	 * @return array[] Rows with key, label, clicks, share, extra.
	 */
	public static function top( $dimension, array $range, array $filters = array(), $limit = 50 ) {
		global $wpdb;
		$dims = self::dimensions();
		if ( ! isset( $dims[ $dimension ] ) ) {
			return array();
		}
		$column = $dims[ $dimension ]['column'];
		$table  = ACLI_DB::table();
		$where  = self::where( $range, $filters );
		$limit  = (int) $limit;
		$lim    = $limit > 0 ? $wpdb->prepare( ' LIMIT %d', $limit ) : '';

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whitelisted column, prepared where.
		$rows = $wpdb->get_results( "SELECT {$column} AS k, COUNT(*) AS clicks, MAX(label) AS sample_label, MAX(merchant) AS sample_merchant, MAX(url) AS sample_url FROM {$table} WHERE {$where} GROUP BY {$column} ORDER BY clicks DESC{$lim}", ARRAY_A );

		$total = max( 1, self::total( $range, $filters ) );
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'key'      => (string) $row['k'],
				'label'    => self::label_for( $dimension, $row ),
				'clicks'   => (int) $row['clicks'],
				'share'    => round( 100 * (int) $row['clicks'] / $total, 1 ),
				'merchant' => (string) $row['sample_merchant'],
				'url'      => (string) $row['sample_url'],
			);
		}

		/**
		 * Filters report rows. Pro adds earnings and earnings per click here.
		 *
		 * @param array  $out       Rows.
		 * @param string $dimension Dimension.
		 * @param array  $range     Range.
		 * @param array  $filters   Filters.
		 */
		return apply_filters( 'acli_report_rows', $out, $dimension, $range, $filters );
	}

	/**
	 * Human label for a grouped value.
	 *
	 * @param string $dimension Dimension.
	 * @param array  $row       Query row.
	 * @return string
	 */
	protected static function label_for( $dimension, array $row ) {
		$key = (string) $row['k'];
		switch ( $dimension ) {
			case 'page':
				if ( ! (int) $key ) {
					return __( 'Home, archives and other pages', 'abrv-affiliate-click-insights' );
				}
				$title = get_the_title( (int) $key );
				/* translators: %d: post ID */
				return '' !== $title ? $title : sprintf( __( '(no title) #%d', 'abrv-affiliate-click-insights' ), (int) $key );
			case 'product':
				$sample = trim( (string) $row['sample_label'] );
				return '' !== $sample ? $sample . ' (' . $key . ')' : $key;
			case 'program':
				return ACLI_Programs::label( $key );
			case 'position':
				/* translators: %d: link number */
				return $key ? sprintf( __( 'Affiliate link #%d', 'abrv-affiliate-click-insights' ), (int) $key ) : __( 'Unknown', 'abrv-affiliate-click-insights' );
			default:
				return '' !== $key ? $key : __( '(none)', 'abrv-affiliate-click-insights' );
		}
	}
}
