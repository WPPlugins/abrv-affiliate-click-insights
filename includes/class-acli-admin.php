<?php
/**
 * Admin screens: reports, settings, CSV export and dashboard widget.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class ACLI_Admin {

	const SLUG = 'acli-reports';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_acli_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ACLI_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu pages.
	 */
	public static function menu() {
		$cap = ACLI_Plugin::capability();
		add_menu_page( __( 'Affiliate Clicks', 'abrv-affiliate-click-insights' ), __( 'Affiliate Clicks', 'abrv-affiliate-click-insights' ), $cap, self::SLUG, array( __CLASS__, 'render_reports' ), 'dashicons-chart-bar', 58 );
		add_submenu_page( self::SLUG, __( 'Reports', 'abrv-affiliate-click-insights' ), __( 'Reports', 'abrv-affiliate-click-insights' ), $cap, self::SLUG, array( __CLASS__, 'render_reports' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'abrv-affiliate-click-insights' ), __( 'Settings', 'abrv-affiliate-click-insights' ), $cap, 'acli-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=acli-settings' ) ) . '">' . esc_html__( 'Settings', 'abrv-affiliate-click-insights' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin CSS on our screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( $hook, 'acli' ) || 'index.php' === $hook ) {
			wp_enqueue_style( 'acli-admin', ACLI_URL . 'assets/css/acli-admin.css', array(), ACLI_VERSION );
		}
	}

	/**
	 * Prompts the owner to pick their programs until they do.
	 */
	public static function setup_notice() {
		if ( ! current_user_can( ACLI_Plugin::capability() ) ) {
			return;
		}
		$targets = ACLI_Programs::for_script();
		if ( $targets['hosts'] || $targets['paths'] ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'affiliate-clicks_page_acli-settings' === $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'ABRV Affiliate Click Insights:', 'abrv-affiliate-click-insights' ),
			esc_html__( 'choose the affiliate programs you use so clicks can start counting.', 'abrv-affiliate-click-insights' ),
			esc_url( admin_url( 'admin.php?page=acli-settings' ) ),
			esc_html__( 'Choose programs', 'abrv-affiliate-click-insights' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Registers the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'acli_settings_group',
			ACLI_Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => ACLI_Plugin::defaults(),
			)
		);
	}

	/**
	 * Cleans submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$current  = wp_parse_args( (array) get_option( ACLI_Plugin::OPTION, array() ), ACLI_Plugin::defaults() );
		$presets  = array_keys( ACLI_Programs::presets() );
		$programs = isset( $input['programs'] ) ? array_map( 'sanitize_key', (array) $input['programs'] ) : array();

		$lines = array();
		$raw   = isset( $input['custom_rules'] ) ? (string) $input['custom_rules'] : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = sanitize_text_field( $line );
			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}

		$retention_choices = array_keys( self::retention_choices() );
		$retention         = isset( $input['retention_days'] ) ? (int) $input['retention_days'] : 365;

		$clean = array(
			'programs'       => array_values( array_intersect( $programs, $presets ) ),
			'custom_rules'   => implode( "\n", array_slice( $lines, 0, 50 ) ),
			'retention_days' => in_array( $retention, $retention_choices, true ) ? $retention : 365,
			'skip_editors'   => empty( $input['skip_editors'] ) ? 0 : 1,
			'setup_done'     => 1,
		);

		/**
		 * Filters cleaned settings. Add-ons keep their own keys here.
		 *
		 * @param array $clean   Clean settings.
		 * @param array $input   Raw input.
		 * @param array $current Previous settings.
		 */
		return apply_filters( 'acli_sanitize_settings', $clean, $input, $current );
	}

	/**
	 * Retention options.
	 *
	 * @return array<int, string>
	 */
	public static function retention_choices() {
		return array(
			90  => __( '90 days', 'abrv-affiliate-click-insights' ),
			180 => __( '6 months', 'abrv-affiliate-click-insights' ),
			365 => __( '1 year', 'abrv-affiliate-click-insights' ),
			730 => __( '2 years', 'abrv-affiliate-click-insights' ),
			0   => __( 'Keep everything', 'abrv-affiliate-click-insights' ),
		);
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings() {
		if ( ! current_user_can( ACLI_Plugin::capability() ) ) {
			return;
		}
		$opt      = ACLI_Plugin::OPTION;
		$selected = (array) ACLI_Plugin::get_option( 'programs' );
		?>
		<div class="wrap acli-wrap">
			<h1><?php esc_html_e( 'ABRV Affiliate Click Insights settings', 'abrv-affiliate-click-insights' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'acli_settings_group' ); ?>

				<h2><?php esc_html_e( 'Affiliate programs you use', 'abrv-affiliate-click-insights' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Only clicks on links to the programs ticked here are counted. Links stay exactly as you wrote them; nothing is redirected or rewritten.', 'abrv-affiliate-click-insights' ); ?></p>
				<div class="acli-programs">
					<?php foreach ( ACLI_Programs::presets() as $slug => $program ) : ?>
						<label class="acli-program">
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[programs][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected, true ) ); ?> />
							<strong><?php echo esc_html( $program['label'] ); ?></strong>
							<span class="acli-hosts"><?php echo esc_html( implode( ', ', array_slice( $program['hosts'], 0, 4 ) ) . ( count( $program['hosts'] ) > 4 ? ', …' : '' ) ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>

				<h2><?php esc_html_e( 'Other programs and cloaked links', 'abrv-affiliate-click-insights' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'One per line, as "Name | domain" or "Name | /path/". Use a domain for programs not listed above (for example "Booking.com | booking.com"). Use a path for links cloaked on your own site, such as Pretty Links or ThirstyAffiliates (for example "Cloaked | /go/").', 'abrv-affiliate-click-insights' ); ?>
				</p>
				<textarea name="<?php echo esc_attr( $opt ); ?>[custom_rules]" rows="6" class="large-text code" placeholder="Booking.com | booking.com&#10;Cloaked links | /go/"><?php echo esc_textarea( (string) ACLI_Plugin::get_option( 'custom_rules' ) ); ?></textarea>

				<h2><?php esc_html_e( 'Data', 'abrv-affiliate-click-insights' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="acli-retention"><?php esc_html_e( 'Keep clicks for', 'abrv-affiliate-click-insights' ); ?></label></th>
						<td>
							<select id="acli-retention" name="<?php echo esc_attr( $opt ); ?>[retention_days]">
								<?php foreach ( self::retention_choices() as $days => $label ) : ?>
									<option value="<?php echo esc_attr( $days ); ?>" <?php selected( (int) ACLI_Plugin::get_option( 'retention_days' ), $days ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Your own clicks', 'abrv-affiliate-click-insights' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[skip_editors]" value="1" <?php checked( (int) ACLI_Plugin::get_option( 'skip_editors' ), 1 ); ?> /> <?php esc_html_e( "Don't count clicks from logged-in editors and admins", 'abrv-affiliate-click-insights' ); ?></label>
						</td>
					</tr>
				</table>

				<?php
				/**
				 * Fires at the end of the settings form. Add-ons print their fields here.
				 *
				 * @param string $opt Option name to use in field names.
				 */
				do_action( 'acli_settings_fields', $opt );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Reports
	 * ------------------------------------------------------------------- */

	/**
	 * Report tabs.
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		$tabs = array(
			'overview' => __( 'Overview', 'abrv-affiliate-click-insights' ),
			'page'     => __( 'Pages', 'abrv-affiliate-click-insights' ),
			'product'  => __( 'Products', 'abrv-affiliate-click-insights' ),
			'merchant' => __( 'Merchants', 'abrv-affiliate-click-insights' ),
			'program'   => __( 'Programs', 'abrv-affiliate-click-insights' ),
			'placement' => __( 'Buttons & placement', 'abrv-affiliate-click-insights' ),
			'device'    => __( 'Devices', 'abrv-affiliate-click-insights' ),
		);
		/**
		 * Filters report tabs. A tab whose key is a dimension renders as a table automatically;
		 * other keys render through the acli_render_tab_{key} action.
		 *
		 * @param array $tabs Tabs.
		 */
		return apply_filters( 'acli_report_tabs', $tabs );
	}

	/**
	 * Filters from the query string.
	 *
	 * @return array
	 */
	public static function current_filters() {
		$filters = array();
		foreach ( array( 'post_id', 'program', 'merchant', 'product', 'button', 'section', 'device' ) as $col ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only report filters.
			if ( isset( $_GET[ 'f_' . $col ] ) && '' !== $_GET[ 'f_' . $col ] ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$filters[ $col ] = sanitize_text_field( wp_unslash( $_GET[ 'f_' . $col ] ) );
			}
		}
		return $filters;
	}

	/**
	 * Date range from the query string.
	 *
	 * @return array
	 */
	public static function current_range() {
		$presets = ACLI_Reports::range_presets();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days  = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
		$days  = isset( $presets[ $days ] ) ? $days : 30;
		$range = ACLI_Reports::range_from_days( $days );
		/**
		 * Filters the report range. Pro reads custom from/to dates here.
		 *
		 * @param array $range Range with from, to (UTC) and days.
		 */
		return apply_filters( 'acli_report_range', $range );
	}

	/**
	 * Report URL keeping the current range and filters.
	 *
	 * @param array $args Args to change.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		$keep = array( 'page' => self::SLUG );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( array( 'tab', 'range', 'from', 'to', 'compare', 'f_post_id', 'f_program', 'f_merchant', 'f_product', 'f_button', 'f_section', 'f_device' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET[ $key ] ) && '' !== $_GET[ $key ] ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$keep[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		$args = array_merge( $keep, $args );
		$args = array_filter(
			$args,
			static function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * CSV export link for a dimension, keeping range and filters.
	 *
	 * @param string $dimension Dimension.
	 * @return string
	 */
	public static function export_url( $dimension ) {
		$query = wp_parse_url( self::url( array( 'action' => 'acli_export', 'dimension' => $dimension ) ), PHP_URL_QUERY );
		return wp_nonce_url( admin_url( 'admin-post.php?' . $query ), 'acli_export' );
	}

	/**
	 * Reports screen.
	 */
	public static function render_reports() {
		if ( ! current_user_can( ACLI_Plugin::capability() ) ) {
			return;
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
		$tab     = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		$range   = self::current_range();
		$filters = self::current_filters();
		?>
		<div class="wrap acli-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Affiliate clicks', 'abrv-affiliate-click-insights' ); ?></h1>

			<div class="acli-toolbar">
				<form method="get" class="acli-range">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
					<?php foreach ( $filters as $col => $val ) : ?>
						<input type="hidden" name="<?php echo esc_attr( 'f_' . $col ); ?>" value="<?php echo esc_attr( $val ); ?>" />
					<?php endforeach; ?>
					<select name="range" onchange="this.form.submit()">
						<?php foreach ( ACLI_Reports::range_presets() as $days => $label ) : ?>
							<option value="<?php echo esc_attr( $days ); ?>" <?php selected( (int) $range['days'], (int) $days ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php
					/**
					 * Fires inside the range form. Pro adds custom dates and comparison here.
					 *
					 * @param array $range Range.
					 */
					do_action( 'acli_report_toolbar', $range );
					?>
					<noscript><?php submit_button( __( 'Apply', 'abrv-affiliate-click-insights' ), 'secondary', '', false ); ?></noscript>
				</form>
				<?php if ( 'overview' !== $tab && isset( ACLI_Reports::dimensions()[ $tab ] ) ) : ?>
					<a class="button" href="<?php echo esc_url( self::export_url( $tab ) ); ?>"><?php esc_html_e( 'Export CSV', 'abrv-affiliate-click-insights' ); ?></a>
				<?php endif; ?>
			</div>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php self::render_filter_bar( $filters ); ?>

			<?php
			if ( 'overview' === $tab ) {
				self::render_overview( $range, $filters );
			} elseif ( 'placement' === $tab ) {
				self::render_placement( $range, $filters );
			} elseif ( isset( ACLI_Reports::dimensions()[ $tab ] ) && ! has_action( 'acli_render_tab_' . $tab ) ) {
				self::render_table( $tab, ACLI_Reports::top( $tab, $range, $filters, 200 ), $range );
			} else {
				/**
				 * Renders a custom report tab.
				 *
				 * @param array $range   Range.
				 * @param array $filters Filters.
				 */
				do_action( 'acli_render_tab_' . $tab, $range, $filters );
			}

			if ( ! defined( 'ACLI_PRO_VERSION' ) ) {
				self::render_pro_note();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Shows active drill-down filters with a way to clear them.
	 *
	 * @param array $filters Filters.
	 */
	protected static function render_filter_bar( array $filters ) {
		if ( ! $filters ) {
			return;
		}
		echo '<div class="acli-filters"><span>' . esc_html__( 'Showing clicks for:', 'abrv-affiliate-click-insights' ) . '</span>';
		foreach ( $filters as $col => $val ) {
			$label = $val;
			if ( 'post_id' === $col ) {
				$label = (int) $val ? get_the_title( (int) $val ) : __( 'Home, archives and other pages', 'abrv-affiliate-click-insights' );
			} elseif ( 'program' === $col ) {
				$label = ACLI_Programs::label( $val );
			}
			printf(
				'<a class="acli-chip" href="%s" title="%s">%s &times;</a>',
				esc_url( self::url( array( 'f_' . $col => null ) ) ),
				esc_attr__( 'Remove filter', 'abrv-affiliate-click-insights' ),
				esc_html( $label )
			);
		}
		echo '</div>';
	}

	/**
	 * Overview tab.
	 *
	 * @param array $range   Range.
	 * @param array $filters Filters.
	 */
	public static function render_overview( array $range, array $filters ) {
		$total    = ACLI_Reports::total( $range, $filters );
		$previous = ACLI_Reports::total( ACLI_Reports::previous_range( $range ), $filters );
		$daily    = ACLI_Reports::daily( $range, $filters );
		$pages    = ACLI_Reports::top( 'page', $range, $filters, 5 );
		$products = ACLI_Reports::top( 'product', $range, $filters, 5 );
		$merch    = ACLI_Reports::top( 'merchant', $range, $filters, 5 );
		$programs = ACLI_Reports::top( 'program', $range, $filters, 5 );

		if ( ! $total && ! $previous && ! $filters ) {
			$targets = ACLI_Programs::for_script();
			echo '<div class="acli-empty"><h2>' . esc_html__( 'No affiliate clicks yet', 'abrv-affiliate-click-insights' ) . '</h2><p>';
			if ( $targets['hosts'] || $targets['paths'] ) {
				esc_html_e( 'Tracking is on. Clicks appear here a moment after a visitor clicks an affiliate link. Your own clicks are skipped while you are logged in, so test in a private window.', 'abrv-affiliate-click-insights' );
			} else {
				printf(
					/* translators: %s: settings link */
					esc_html__( 'Start by %s.', 'abrv-affiliate-click-insights' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=acli-settings' ) ) . '">' . esc_html__( 'choosing the affiliate programs you use', 'abrv-affiliate-click-insights' ) . '</a>'
				);
			}
			echo '</p></div>';
			return;
		}

		$change = $previous ? round( 100 * ( $total - $previous ) / $previous ) : null;
		$top    = $programs ? $programs[0]['label'] : '—';
		?>
		<div class="acli-tiles">
			<div class="acli-tile">
				<span class="acli-tile-label"><?php esc_html_e( 'Affiliate clicks', 'abrv-affiliate-click-insights' ); ?></span>
				<span class="acli-tile-value"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
				<?php if ( null !== $change ) : ?>
					<span class="acli-tile-delta <?php echo $change >= 0 ? 'is-up' : 'is-down'; ?>">
						<?php
						/* translators: %s: percent change */
						echo esc_html( sprintf( __( '%s vs previous period', 'abrv-affiliate-click-insights' ), ( $change >= 0 ? '+' : '' ) . $change . '%' ) );
						?>
					</span>
				<?php endif; ?>
			</div>
			<div class="acli-tile">
				<span class="acli-tile-label"><?php esc_html_e( 'Clicks per day', 'abrv-affiliate-click-insights' ); ?></span>
				<span class="acli-tile-value"><?php echo esc_html( number_format_i18n( $total / max( 1, count( $daily ) ), 1 ) ); ?></span>
			</div>
			<div class="acli-tile">
				<span class="acli-tile-label"><?php esc_html_e( 'Top program', 'abrv-affiliate-click-insights' ); ?></span>
				<span class="acli-tile-value acli-tile-text"><?php echo esc_html( $top ); ?></span>
			</div>
		</div>

		<div class="acli-card">
			<h2><?php esc_html_e( 'Clicks per day', 'abrv-affiliate-click-insights' ); ?></h2>
			<?php self::render_chart( $daily ); ?>
		</div>

		<div class="acli-grid">
			<?php
			self::render_mini( __( 'Top pages', 'abrv-affiliate-click-insights' ), 'page', $pages );
			self::render_mini( __( 'Top products', 'abrv-affiliate-click-insights' ), 'product', $products );
			self::render_mini( __( 'Top merchants', 'abrv-affiliate-click-insights' ), 'merchant', $merch );
			self::render_mini( __( 'Programs', 'abrv-affiliate-click-insights' ), 'program', $programs );
			?>
		</div>
		<?php
		do_action( 'acli_after_overview', $range, $filters );
	}

	/**
	 * Daily bar chart as inline SVG.
	 *
	 * @param array $daily Y-m-d => clicks.
	 */
	public static function render_chart( array $daily ) {
		$max   = max( 1, max( $daily ? $daily : array( 0 ) ) );
		$n     = max( 1, count( $daily ) );
		$w     = 720;
		$h     = 160;
		$gap   = $n > 60 ? 0 : 2;
		$bar   = ( $w - $gap * ( $n - 1 ) ) / $n;
		$i     = 0;
		$fmt   = get_option( 'date_format' );
		$keys  = array_keys( $daily );
		echo '<div class="acli-chart"><svg viewBox="0 0 ' . (int) $w . ' ' . (int) ( $h + 20 ) . '" role="img" aria-label="' . esc_attr__( 'Clicks per day', 'abrv-affiliate-click-insights' ) . '" preserveAspectRatio="none">';
		echo '<line x1="0" y1="' . (int) $h . '" x2="' . (int) $w . '" y2="' . (int) $h . '" class="acli-axis" />';
		foreach ( $daily as $day => $count ) {
			$bh = $count ? max( 2, round( $h * $count / $max ) ) : 0;
			$x  = round( $i * ( $bar + $gap ), 2 );
			printf(
				'<rect x="%1$s" y="%2$s" width="%3$s" height="%4$s" rx="2" class="acli-bar"><title>%5$s</title></rect>',
				esc_attr( $x ),
				esc_attr( $h - $bh ),
				esc_attr( round( $bar, 2 ) ),
				esc_attr( $bh ),
				esc_html( date_i18n( $fmt, strtotime( $day ) ) . ': ' . number_format_i18n( $count ) )
			);
			++$i;
		}
		echo '</svg>';
		if ( $keys ) {
			echo '<div class="acli-chart-axis"><span>' . esc_html( date_i18n( $fmt, strtotime( reset( $keys ) ) ) ) . '</span><span>' . esc_html(
				/* translators: %s: highest daily clicks */
				sprintf( __( 'Busiest day: %s clicks', 'abrv-affiliate-click-insights' ), number_format_i18n( $max ) )
			) . '</span><span>' . esc_html( date_i18n( $fmt, strtotime( end( $keys ) ) ) ) . '</span></div>';
		}
		echo '</div>';
	}

	/**
	 * Drill-down link for a row.
	 *
	 * @param string $dimension Dimension.
	 * @param array  $row       Row.
	 * @return string URL or empty.
	 */
	protected static function drill_url( $dimension, array $row ) {
		$map = array(
			'page'     => array( 'f_post_id', 'product' ),
			'product'  => array( 'f_product', 'page' ),
			'merchant' => array( 'f_merchant', 'product' ),
			'program'  => array( 'f_program', 'merchant' ),
		);
		if ( ! isset( $map[ $dimension ] ) ) {
			return '';
		}
		return self::url(
			array(
				$map[ $dimension ][0] => $row['key'],
				'tab'                 => $map[ $dimension ][1],
			)
		);
	}

	/**
	 * Small top-5 card for the overview.
	 *
	 * @param string $title     Card title.
	 * @param string $dimension Dimension.
	 * @param array  $rows      Rows.
	 */
	protected static function render_mini( $title, $dimension, array $rows ) {
		echo '<div class="acli-card"><h2>' . esc_html( $title ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="description">' . esc_html__( 'No clicks in this period.', 'abrv-affiliate-click-insights' ) . '</p></div>';
			return;
		}
		echo '<table class="acli-mini"><tbody>';
		foreach ( $rows as $row ) {
			printf(
				'<tr><td><a href="%1$s">%2$s</a><span class="acli-share" style="width:%3$s%%"></span></td><td class="num">%4$s</td></tr>',
				esc_url( self::drill_url( $dimension, $row ) ),
				esc_html( $row['label'] ),
				esc_attr( min( 100, $row['share'] ) ),
				esc_html( number_format_i18n( $row['clicks'] ) )
			);
		}
		echo '</tbody></table>';
		printf( '<p class="acli-more"><a href="%s">%s</a></p></div>', esc_url( self::url( array( 'tab' => $dimension ) ) ), esc_html__( 'See all', 'abrv-affiliate-click-insights' ) );
	}

	/**
	 * Columns for a full report table.
	 *
	 * @param string $dimension Dimension.
	 * @return array<string, string>
	 */
	public static function columns( $dimension ) {
		$dims = ACLI_Reports::dimensions();
		$cols = array(
			'label'  => $dims[ $dimension ]['label'],
			'clicks' => __( 'Clicks', 'abrv-affiliate-click-insights' ),
			'share'  => __( 'Share', 'abrv-affiliate-click-insights' ),
		);
		if ( 'product' === $dimension ) {
			$cols = array_slice( $cols, 0, 1, true ) + array( 'merchant' => __( 'Merchant', 'abrv-affiliate-click-insights' ) ) + array_slice( $cols, 1, null, true );
		}
		/**
		 * Filters report table columns. Pro adds earnings columns.
		 *
		 * @param array  $cols      Key => heading.
		 * @param string $dimension Dimension.
		 */
		return apply_filters( 'acli_report_columns', $cols, $dimension );
	}

	/**
	 * Placement tab: link type, section heading and position.
	 *
	 * @param array $range   Range.
	 * @param array $filters Filters.
	 */
	public static function render_placement( $range, $filters ) {
		echo '<p class="description">' . esc_html__( 'Which kinds of links get clicked, under which headings, and how far down the page. Tag your own buttons with data-acli-button="name" to see them by name.', 'abrv-affiliate-click-insights' ) . '</p>';
		foreach ( array(
			'button'   => __( 'Link type', 'abrv-affiliate-click-insights' ),
			'section'  => __( 'Section heading', 'abrv-affiliate-click-insights' ),
			'position' => __( 'Position among affiliate links', 'abrv-affiliate-click-insights' ),
		) as $dimension => $title ) {
			echo '<h2>' . esc_html( $title ) . ' <a class="button button-small" href="' . esc_url( self::export_url( $dimension ) ) . '">' . esc_html__( 'CSV', 'abrv-affiliate-click-insights' ) . '</a></h2>';
			$rows = ACLI_Reports::top( $dimension, $range, $filters, 'position' === $dimension ? 0 : 50 );
			if ( 'position' === $dimension ) {
				usort(
					$rows,
					static function ( $a, $b ) {
						return (int) $a['key'] - (int) $b['key'];
					}
				);
			}
			self::render_table( $dimension, $rows, $range );
		}
	}

	/**
	 * Full report table.
	 *
	 * @param string $dimension Dimension.
	 * @param array  $rows      Rows.
	 * @param array  $range     Range.
	 */
	public static function render_table( $dimension, array $rows, array $range ) {
		$cols = self::columns( $dimension );
		echo '<div class="acli-card acli-card-flush"><table class="widefat striped acli-table"><thead><tr>';
		foreach ( $cols as $key => $heading ) {
			echo '<th scope="col" class="' . esc_attr( 'col-' . $key ) . '">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="' . count( $cols ) . '">' . esc_html__( 'No clicks in this period.', 'abrv-affiliate-click-insights' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $cols as $key => $heading ) {
				echo '<td class="' . esc_attr( 'col-' . $key ) . '">';
				switch ( $key ) {
					case 'label':
						$link = self::drill_url( $dimension, $row );
						echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $row['label'] ) . '</a>' : esc_html( $row['label'] );
						if ( 'page' === $dimension && (int) $row['key'] ) {
							echo ' <a class="acli-ext" href="' . esc_url( get_permalink( (int) $row['key'] ) ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr__( 'View page', 'abrv-affiliate-click-insights' ) . '">&#8599;</a>';
						}
						break;
					case 'clicks':
						echo esc_html( number_format_i18n( $row['clicks'] ) );
						break;
					case 'share':
						echo '<span class="acli-bar-cell"><span style="width:' . esc_attr( min( 100, $row['share'] ) ) . '%"></span></span> ' . esc_html( number_format_i18n( $row['share'], 1 ) ) . '%';
						break;
					default:
						/**
						 * Filters a custom cell's HTML. Return escaped HTML.
						 *
						 * @param string $html      Cell HTML.
						 * @param string $key       Column key.
						 * @param array  $row       Row.
						 * @param string $dimension Dimension.
						 */
						echo wp_kses_post( apply_filters( 'acli_report_cell', isset( $row[ $key ] ) ? esc_html( (string) $row[ $key ] ) : '', $key, $row, $dimension ) );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Brief note about Pro. Shown only on the reports screen.
	 */
	protected static function render_pro_note() {
		?>
		<div class="acli-pro-note">
			<strong><?php esc_html_e( 'Want to know what each click earns?', 'abrv-affiliate-click-insights' ); ?></strong>
			<?php esc_html_e( 'ABRV Affiliate Click Insights Pro is a separate add-on. It adds earnings per click from your imported earnings reports, custom date ranges and period comparison, link health checks for missing tracking tags and rel="sponsored", and weekly email reports.', 'abrv-affiliate-click-insights' ); ?>
			<?php if ( function_exists( 'acli_fs' ) ) : ?>
				<a href="<?php echo esc_url( acli_fs()->get_upgrade_url() ); ?>"><?php esc_html_e( 'See Pro plans', 'abrv-affiliate-click-insights' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * CSV export
	 * ------------------------------------------------------------------- */

	/**
	 * Makes a CSV cell safe to open in spreadsheet apps.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Streams a report as CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( ACLI_Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to export these reports.', 'abrv-affiliate-click-insights' ), 403 );
		}
		check_admin_referer( 'acli_export' );

		$dimension = isset( $_GET['dimension'] ) ? sanitize_key( $_GET['dimension'] ) : 'page';
		if ( ! isset( ACLI_Reports::dimensions()[ $dimension ] ) ) {
			wp_die( esc_html__( 'Unknown report.', 'abrv-affiliate-click-insights' ), 400 );
		}
		$range   = self::current_range();
		$filters = self::current_filters();
		$rows    = ACLI_Reports::top( $dimension, $range, $filters, 0 );
		$cols    = self::columns( $dimension );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="affiliate-clicks-' . $dimension . '-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to output.
		fputcsv( $out, array_merge( array( 'key' ), array_values( $cols ) ) );
		foreach ( $rows as $row ) {
			$line = array( self::csv_safe( $row['key'] ) );
			foreach ( array_keys( $cols ) as $key ) {
				$line[] = self::csv_safe( isset( $row[ $key ] ) ? $row[ $key ] : '' );
			}
			fputcsv( $out, $line );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Dashboard widget
	 * ------------------------------------------------------------------- */

	/**
	 * Registers the dashboard widget.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( ACLI_Plugin::capability() ) ) {
			wp_add_dashboard_widget( 'acli_dashboard', __( 'Affiliate clicks, last 7 days', 'abrv-affiliate-click-insights' ), array( __CLASS__, 'render_dashboard_widget' ) );
		}
	}

	/**
	 * Dashboard widget body.
	 */
	public static function render_dashboard_widget() {
		$range    = ACLI_Reports::range_from_days( 7 );
		$total    = ACLI_Reports::total( $range );
		$previous = ACLI_Reports::total( ACLI_Reports::previous_range( $range ) );
		$pages    = ACLI_Reports::top( 'page', $range, array(), 5 );
		echo '<p class="acli-widget-total"><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong> ' . esc_html__( 'clicks', 'abrv-affiliate-click-insights' );
		if ( $previous ) {
			$change = round( 100 * ( $total - $previous ) / $previous );
			echo ' <span class="acli-tile-delta ' . ( $change >= 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( ( $change >= 0 ? '+' : '' ) . $change . '%' ) . '</span>';
		}
		echo '</p>';
		self::render_chart( ACLI_Reports::daily( $range ) );
		if ( $pages ) {
			echo '<table class="acli-mini"><tbody>';
			foreach ( $pages as $row ) {
				echo '<tr><td>' . esc_html( $row['label'] ) . '</td><td class="num">' . esc_html( number_format_i18n( $row['clicks'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="acli-more"><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open reports', 'abrv-affiliate-click-insights' ) . '</a></p>';
	}
}
