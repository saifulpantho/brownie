<?php
// Brownie for WordPress: Admin — menu, home (with extensions), try it, activity log.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 11A: ADMIN — MENU, HOME (WITH EXTENSIONS), TRY IT, ACTIVITY LOG ===================== */

// Format a UTC timestamp into the site's local timezone with a UTC tooltip.
function brownie_time( string $utc ): string {
	$utc = trim( $utc );
	if ( '' === $utc || '0000-00-00 00:00:00' === $utc ) {
		return '-';
	}
	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$local  = get_date_from_gmt( $utc, $format );
	return '<span title="' . esc_attr( 'UTC ' . $utc ) . '">' . esc_html( $local ) . '</span>';
}

class Brownie_Admin {

	private static ?array $undo_notice  = null;
	private static ?array $selftest     = null;
	private static ?string $form_notice = null;

	// Register admin menu, legacy redirects, action handlers, and CSV export.
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy_pages' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_post_brownie_export_csv', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	// Load Brownie's stylesheet and script only on Brownie admin screens.
	public static function enqueue_assets( string $hook = '' ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'brownie' ) && false === strpos( $hook, 'brownie' ) ) {
			return;
		}
		$url = plugins_url( 'assets/', BROWNIE_FILE );
		wp_enqueue_style( 'brownie-admin', $url . 'admin.css', array(), BROWNIE_VERSION );
		wp_enqueue_script( 'brownie-admin', $url . 'admin.js', array(), BROWNIE_VERSION, true );
		// Strings the script shows (translatable).
		wp_localize_script(
			'brownie-admin',
			'brownieL10n',
			array(
				'close'   => __( 'Close', 'brownie' ),
				'copied'  => __( 'Copied', 'brownie' ),
				'some'    => __( 'Some tools on', 'brownie' ),
				'count'   => __( '%1$d of %2$d on', 'brownie' ),
				'unsaved' => __( 'unsaved change(s)', 'brownie' ),
				'preset'  => __( 'Preset applied — press Save to keep it', 'brownie' ),
			)
		);
	}

	// Return the menu icon as a data URI built from the mono SVG file (cached for the request).
	private static function menu_icon(): string {
		static $uri = null;
		if ( null === $uri ) {
			$file = plugin_dir_path( BROWNIE_FILE ) . 'assets/brownie-icon-mono.svg';
			$svg  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			$uri  = '' !== $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : 'dashicons-buddicons-replies'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		return $uri;
	}

	// Count active Brownie connections once per request (same helper the Connections page uses).
	public static function connection_count(): int {
		static $n = null;
		if ( null === $n ) {
			$n = count( Brownie_App_Connections::get_connected_passwords() );
		}
		return $n;
	}

	// Return a small inline SVG icon by name (stroke icons that follow the text colour).
	public static function icon( string $name ): string {
		$paths = array(
			'check'   => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'changes' => '<path d="M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4"/>',
			'ai'      => '<rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 7V4M9 13h.01M15 13h.01"/>',
			'tools'   => '<path d="M4 8h10M18 8h2M4 16h2M10 16h10"/><circle cx="16" cy="8" r="2"/><circle cx="8" cy="16" r="2"/>',
			'empty'   => '<path d="M4 13l3-8h10l3 8v6H4v-6zM4 13h5l1 2h4l1-2h5"/>',
		);
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	// Print a simple empty state: icon, one line and an optional button.
	public static function empty_state( string $text, string $url = '', string $label = '' ): void {
		echo '<div class="brownie-empty">' . self::icon( 'empty' ) . '<p>' . esc_html( $text ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( '' !== $url && '' !== $label ) {
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
	}

	// Register the 6 top-level Brownie admin menu entries.
	public static function add_menu(): void {
		add_menu_page(
			__( 'Brownie', 'brownie' ),
			__( 'Brownie', 'brownie' ),
			'edit_others_posts',
			'brownie',
			array( __CLASS__, 'render_dashboard_page' ),
			self::menu_icon(),
			65
		);

		$submenus = array(
			array( 'brownie', __( 'Home', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_dashboard_page' ) ),
			array( 'brownie-seo', __( 'SEO & Health', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_seo_health_page' ) ),
			array( 'brownie-tools', __( 'Tools', 'brownie' ), 'edit_others_posts', array( 'Brownie_Admin_Screens_D', 'render_tools_page' ) ),
			array( 'brownie-log', __( 'Activity log', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_log_page' ) ),
			array( 'brownie-connect', __( 'Connections', 'brownie' ), 'manage_options', array( 'Brownie_Admin_Screens_C', 'render_connections_page' ) ),
			array( 'brownie-settings', __( 'Settings', 'brownie' ), 'manage_options', array( 'Brownie_Admin_Screens_D', 'render_settings_page' ) ),
		);

		foreach ( $submenus as $sm ) {
			add_submenu_page( 'brownie', $sm[1], $sm[1], $sm[2], $sm[0], $sm[3] );
		}
	}

	// Build a Manual execution context for admin UI actions.
	public static function manual_context( bool $dry_run = false, string $job_id = '' ): array {
		$user  = wp_get_current_user();
		$login = ( $user && $user->exists() ) ? $user->user_login : 'user';
		return array(
			'ai_name' => 'Manual: ' . $login,
			'dry_run' => $dry_run,
			'job_id'  => $job_id,
		);
	}

	// Render the night-sky header band (icon, title, version, page title, status pill) and notices.
	public static function render_header( string $title = '' ): void {
		$settings = brownie_get_settings();
		$limits   = $settings['rate_per_minute'] > 0 && $settings['rate_per_hour'] > 0;
		$ais      = current_user_can( 'manage_options' ) ? self::connection_count() : -1;
		// Header icon image (replace assets/brownie-icon.webp to change it).
		$icon_url = plugins_url( 'assets/brownie-icon.webp', BROWNIE_FILE );
		$parts    = array();
		if ( $ais >= 0 ) {
			/* translators: %d: number of connected AIs */
			$parts[] = sprintf( _n( '%d AI connected', '%d AIs connected', $ais, 'brownie' ), $ais );
		}
		$parts[] = $limits ? __( 'Safety limits on', 'brownie' ) : __( 'Safety limits off', 'brownie' );
		?>
		<div class="brownie-band">
			<img class="brownie-logo" src="<?php echo esc_url( $icon_url ); ?>" width="52" height="52" alt="" />
			<h1><?php esc_html_e( 'Brownie', 'brownie' ); ?></h1>
			<span class="brownie-ver">v<?php echo esc_html( BROWNIE_VERSION ); ?></span>
			<?php if ( '' !== $title ) : ?>
				<span class="brownie-band-title"><?php echo esc_html( $title ); ?></span>
			<?php endif; ?>
			<span class="brownie-status-pill"><span class="brownie-dot<?php echo ( $limits && 0 !== $ais && ! $settings['paused'] ) ? '' : ' is-warn'; ?>"></span><?php echo esc_html( implode( ' · ', $parts ) ); ?></span>
		</div>
		<hr class="wp-header-end" />
		<?php
		if ( null !== self::$form_notice ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( self::$form_notice ) . '</p></div>';
		}
		if ( null !== self::$undo_notice ) {
			if ( ! empty( self::$undo_notice['ok'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Undo completed successfully.', 'brownie' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( self::$undo_notice['error']['message'] ?? __( 'Undo failed.', 'brownie' ) ) . '</p></div>';
			}
		}
	}

	// Set a one-request admin notice message.
	public static function set_notice( string $msg ): void {
		self::$form_notice = $msg;
	}

	// Return the validated current tab slug or the default tab.
	public static function current_tab( array $allowed, string $default ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return in_array( $tab, $allowed, true ) ? $tab : $default;
	}

	// Render rounded pill tabs for a multi-tab screen (same links as before).
	public static function render_tabs( string $page_slug, array $tabs, string $current ): void {
		echo '<nav class="nav-tab-wrapper brownie-tabs brownie-no-print">';
		foreach ( $tabs as $key => $label ) {
			$url    = add_query_arg(
				array(
					'page' => $page_slug,
					'tab'  => $key,
				),
				admin_url( 'admin.php' )
			);
			$active = (string) $key === $current;
			echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	// Capture tab body first so form notices show above tabs inside the header.
	public static function render_tabbed_page( string $title, string $page_slug, array $tabs, string $default, array $callbacks ): void {
		$current = self::current_tab( array_keys( $tabs ), $default );
		ob_start();
		call_user_func( $callbacks[ $current ] );
		$body = (string) ob_get_clean();
		echo '<div class="wrap brownie-wrap">';
		self::render_header( $title );
		self::render_tabs( $page_slug, $tabs, $current );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	// Render the SEO & Health tabbed screen.
	public static function render_seo_health_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		self::render_tabbed_page(
			__( 'SEO & Health', 'brownie' ),
			'brownie-seo',
			array(
				'seo'       => __( 'SEO', 'brownie' ),
				'images'    => __( 'Images', 'brownie' ),
				'redirects' => __( 'Redirects & 404s', 'brownie' ),
				'health'    => __( 'Health checks', 'brownie' ),
				'business'  => __( 'Business info', 'brownie' ),
			),
			'seo',
			array(
				'seo'       => array( 'Brownie_Admin_Screens_B', 'render_seo_page' ),
				'images'    => array( 'Brownie_Admin_Screens_B', 'render_images_page' ),
				'redirects' => array( 'Brownie_Admin_Screens_B', 'render_redirects_page' ),
				'health'    => array( 'Brownie_Admin_Screens_C', 'render_health_page' ),
				'business'  => array( 'Brownie_Admin_Screens_C', 'render_business_page' ),
			)
		);
	}

	// Map legacy v1/v2 page slugs to the reorganized 6-menu structure.
	public static function legacy_redirect_url( array $query ): string {
		$page = isset( $query['page'] ) && is_string( $query['page'] ) ? sanitize_key( $query['page'] ) : '';
		$tab  = isset( $query['tab'] ) && is_string( $query['tab'] ) ? sanitize_key( $query['tab'] ) : '';
		$map  = array(
			'brownie-run'       => array( 'brownie-tools', '' ),
			'brownie-images'    => array( 'brownie-seo', 'images' ),
			'brownie-redirects' => array( 'brownie-seo', 'redirects' ),
			'brownie-health'    => array( 'brownie-seo', 'health' ),
			'brownie-reports'   => array( 'brownie-log', 'reports' ),
			'brownie-business'  => array( 'brownie-seo', 'business' ),
		);
		$args = $query;
		if ( isset( $map[ $page ] ) ) {
			$args['page'] = $map[ $page ][0];
			if ( '' !== $map[ $page ][1] ) {
				$args['tab'] = $map[ $page ][1];
			} else {
				unset( $args['tab'] );
			}
			if ( 'brownie-run' === $page && isset( $args['tool'] ) && ! isset( $args['try'] ) ) {
				$args['try'] = $args['tool'];
			}
		} elseif ( 'brownie' === $page && in_array( $tab, array( 'tools', 'log', 'settings' ), true ) ) {
			$legacy = array(
				'tools'    => array( 'brownie-tools', '' ),
				'log'      => array( 'brownie-log', 'changes' ),
				'settings' => array( 'brownie-settings', '' ),
			);
			$args['page'] = $legacy[ $tab ][0];
			if ( '' !== $legacy[ $tab ][1] ) {
				$args['tab'] = $legacy[ $tab ][1];
			} else {
				unset( $args['tab'] );
			}
		} else {
			return '';
		}
		return add_query_arg( urlencode_deep( $args ), admin_url( 'admin.php' ) );
	}

	// Redirect legacy page URLs before WordPress checks submenu capabilities.
	public static function redirect_legacy_pages(): void {
		if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return;
		}
		$url = self::legacy_redirect_url( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $url ) {
			return;
		}
		wp_safe_redirect( $url );
		exit;
	}

	// Render a tool result box with table view, optional Apply-now form, and Raw JSON toggle.
	public static function render_result_box( array $res, string $heading = '', string $after_html = '' ): void {
		echo '<div class="brownie-box">';
		if ( '' !== $heading ) {
			echo '<h3 style="margin-top:0;">' . esc_html( $heading ) . '</h3>';
		}
		if ( empty( $res['ok'] ) ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html( $res['error']['code'] ?? 'error' ) . ':</strong> ' . esc_html( $res['error']['message'] ?? '' ) . '</p></div>';
		} else {
			$data = $res['data'];
			if ( isset( $data['changes'] ) && is_array( $data['changes'] ) ) {
				self::render_changes_table( $data['changes'] );
			} elseif ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
				$flat = array();
				foreach ( $data['results'] as $r ) {
					if ( ! empty( $r['changes'] ) && is_array( $r['changes'] ) ) {
						foreach ( $r['changes'] as $c ) {
							$c['target_id'] = $r['id'] ?? '';
							$flat[]         = $c;
						}
					} else {
						$flat[] = $r;
					}
				}
				if ( ! empty( $flat ) && isset( $flat[0]['field'] ) ) {
					self::render_changes_table( $flat );
				} else {
					self::render_kv_or_items( $data );
				}
			} elseif ( isset( $data['change'] ) && is_array( $data['change'] ) ) {
				self::render_changes_table( array( $data['change'] ) );
			} else {
				self::render_kv_or_items( $data );
			}
			if ( isset( $data['watchdog'] ) && is_array( $data['watchdog'] ) ) {
				self::render_watchdog_box( $data['watchdog'] );
			}
		}
		if ( '' !== $after_html ) {
			echo $after_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<details style="margin-top:10px;"><summary style="cursor:pointer;">' . esc_html__( 'Raw JSON', 'brownie' ) . '</summary>';
		echo '<pre class="brownie-pre">' . esc_html( (string) wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
		echo '</details></div>';
	}

	// Render escaped hidden form inputs from a nested array.
	public static function hidden_inputs( array $data, string $prefix = '' ): string {
		$out = '';
		foreach ( $data as $k => $v ) {
			$name = '' === $prefix ? (string) $k : $prefix . '[' . $k . ']';
			if ( is_array( $v ) ) {
				$out .= self::hidden_inputs( $v, $name );
			} else {
				$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_bool( $v ) ? ( $v ? '1' : '0' ) : (string) $v ) . '" />';
			}
		}
		return $out;
	}

	// Build a preview-first Apply-now confirmation form carrying previewed values.
	public static function apply_now_form( string $nonce_action, string $button_name, array $hidden, string $intro, string $confirm = '' ): string {
		$html    = '<div class="brownie-apply-now" style="margin-top:12px; padding-top:10px; border-top:1px solid #dcdcde;">';
		$html   .= '<p style="margin-top:0;">' . esc_html( $intro ) . '</p>';
		$html   .= '<form method="post">';
		$html   .= wp_nonce_field( $nonce_action, '_wpnonce', false, false );
		$html   .= self::hidden_inputs( $hidden );
		$onclick = '' !== $confirm ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '';
		$html   .= '<button type="submit" name="' . esc_attr( $button_name ) . '" value="apply" class="button button-primary"' . $onclick . '>' . esc_html__( 'Apply now', 'brownie' ) . '</button>';
		$html   .= '</form></div>';
		return $html;
	}

	// Render a readable diff table for field changes.
	public static function render_changes_table( array $changes ): void {
		if ( empty( $changes ) ) {
			echo '<p>' . esc_html__( 'No field changes.', 'brownie' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		if ( isset( $changes[0]['target_id'] ) ) {
			echo '<th>' . esc_html__( 'Target', 'brownie' ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Field', 'brownie' ) . '</th><th>' . esc_html__( 'Old', 'brownie' ) . '</th><th>' . esc_html__( 'New', 'brownie' ) . '</th><th>' . esc_html__( 'Status', 'brownie' ) . '</th></tr></thead><tbody>';
		foreach ( $changes as $c ) {
			echo '<tr>';
			if ( isset( $changes[0]['target_id'] ) ) {
				echo '<td>#' . esc_html( (string) ( $c['target_id'] ?? '' ) ) . '</td>';
			}
			echo '<td><code>' . esc_html( (string) ( $c['field'] ?? '' ) ) . '</code></td>';
			echo '<td>' . esc_html( self::short( (string) ( $c['old'] ?? '' ), 120 ) ) . '</td>';
			echo '<td>' . esc_html( self::short( (string) ( $c['new'] ?? '' ), 120 ) ) . '</td>';
			echo '<td><strong>' . esc_html( (string) ( $c['status'] ?? '' ) ) . '</strong></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	// Render key-value pairs or list items from tool output data.
	private static function render_kv_or_items( $data ): void {
		if ( ! is_array( $data ) ) {
			echo '<p>' . esc_html( (string) $data ) . '</p>';
			return;
		}
		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			echo '<p><strong>' . esc_html__( 'Items:', 'brownie' ) . '</strong> ' . esc_html( (string) count( $data['items'] ) );
			if ( isset( $data['total'] ) ) {
				echo ' / ' . esc_html( (string) $data['total'] );
			}
			echo '</p>';
			if ( ! empty( $data['items'] ) && is_array( $data['items'][0] ) ) {
				$cols = array_keys( $data['items'][0] );
				echo '<table class="widefat striped"><thead><tr>';
				foreach ( $cols as $col ) {
					echo '<th>' . esc_html( (string) $col ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $data['items'] as $row ) {
					echo '<tr>';
					foreach ( $cols as $col ) {
						$v = $row[ $col ] ?? '';
						if ( is_array( $v ) || is_object( $v ) ) {
							$v = wp_json_encode( $v );
						}
						echo '<td>' . esc_html( self::short( (string) $v, 140 ) ) . '</td>';
					}
					echo '</tr>';
				}
				echo '</tbody></table>';
			}
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $data as $k => $v ) {
			if ( 'watchdog' === $k ) {
				continue;
			}
			if ( is_array( $v ) || is_object( $v ) ) {
				$v = wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} elseif ( is_bool( $v ) ) {
				$v = $v ? 'true' : 'false';
			}
			echo '<tr><th style="width:200px;"><code>' . esc_html( (string) $k ) . '</code></th><td>' . esc_html( self::short( (string) $v, 300 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	// Render a Watchdog status badge and failure summary.
	public static function render_watchdog_box( array $wd ): void {
		if ( ! empty( $wd['passed'] ) ) {
			echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'Watchdog passed', 'brownie' ) . '</span></p>';
		} elseif ( ! empty( $wd['inconclusive'] ) ) {
			echo '<p><span class="brownie-badge brownie-badge-paused">' . esc_html__( 'Watchdog could not check', 'brownie' ) . '</span> ' . esc_html( implode( '; ', (array) ( $wd['failures'] ?? array() ) ) ) . '</p>';
		} else {
			echo '<p><span class="brownie-badge brownie-badge-off">' . esc_html__( 'Watchdog failed — job undone', 'brownie' ) . '</span> ' . esc_html( implode( '; ', (array) ( $wd['failures'] ?? array() ) ) ) . '</p>';
		}
	}

	// Process Brownie admin POST/GET actions with nonce and capability verification.
	public static function handle_actions(): void {
		if ( ! is_admin() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'brownie' ) ) {
			return;
		}

		if ( isset( $_GET['brownie_action'] ) && 'dismiss_incident' === $_GET['brownie_action'] && isset( $_GET['incident_id'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$inc_id = sanitize_text_field( wp_unslash( $_GET['incident_id'] ) );
			check_admin_referer( 'brownie_dismiss_' . $inc_id );
			Brownie_Guard::dismiss_incident( $inc_id );
			wp_safe_redirect( admin_url( 'admin.php?page=brownie' ) );
			exit;
		}

		// Hide the Getting started card for this user (nonce-protected link).
		if ( isset( $_GET['brownie_action'] ) && 'hide_checklist' === $_GET['brownie_action'] ) {
			check_admin_referer( 'brownie_hide_checklist' );
			update_user_meta( get_current_user_id(), 'brownie_hide_checklist', 1 );
			wp_safe_redirect( admin_url( 'admin.php?page=brownie' ) );
			exit;
		}

		if ( ! isset( $_POST['brownie_action'] ) ) {
			return;
		}

		$action = sanitize_text_field( wp_unslash( $_POST['brownie_action'] ) );

		if ( 'toggle_pause' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_toggle_pause' );
			$settings           = brownie_get_settings();
			$settings['paused'] = ! $settings['paused'];
			brownie_update_settings( $settings );
			self::$form_notice = $settings['paused']
				? __( 'Brownie has been paused.', 'brownie' )
				: __( 'Brownie has been resumed.', 'brownie' );
		} elseif ( 'enable_tool' === $action && isset( $_POST['tool_id'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$tool_id = sanitize_text_field( wp_unslash( $_POST['tool_id'] ) );
			check_admin_referer( 'brownie_enable_tool_' . $tool_id );
			Brownie_Guard::enable_tool( $tool_id );
			self::$form_notice = sprintf( __( 'Tool "%s" has been turned back on.', 'brownie' ), $tool_id );
		} elseif ( 'run_selftest' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_selftest' );
			self::$selftest = self::execute_selftest();
		} elseif ( 'save_tools' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_save_tools' );
			$settings = brownie_get_settings();
			$posted   = isset( $_POST['tools'] ) && is_array( $_POST['tools'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tools'] ) ) : array();
			foreach ( Brownie_Registry::get_tool_ids() as $tid ) {
				$settings['tools'][ $tid ] = isset( $posted[ $tid ] );
			}
			brownie_update_settings( $settings );
			self::$form_notice = __( 'Tool switches saved.', 'brownie' );
		} elseif ( 'save_settings' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_save_settings' );
			$group    = isset( $_POST['settings_group'] ) ? sanitize_key( wp_unslash( $_POST['settings_group'] ) ) : '';
			$settings = brownie_get_settings();
			if ( 'general' === $group ) {
				$email_raw = isset( $_POST['alert_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['alert_email'] ) ) ) : '';
				if ( '' !== $email_raw && ! is_email( $email_raw ) ) {
					self::$form_notice = __( 'Invalid alert email address. Settings were not saved.', 'brownie' );
					return;
				}
				$settings['alert_email']        = $email_raw;
				$settings['log_404']            = ! empty( $_POST['log_404'] );
				$settings['auto_purge']         = ! empty( $_POST['auto_purge'] );
				$settings['editors_php_errors'] = ! empty( $_POST['editors_php_errors'] );
			} elseif ( 'safety' === $group ) {
				$settings['rate_per_minute'] = max( 1, min( 1000, (int) ( $_POST['rate_per_minute'] ?? 120 ) ) );
				$settings['rate_per_hour']   = max( 1, min( 50000, (int) ( $_POST['rate_per_hour'] ?? 1000 ) ) );
				$settings['retention_days']  = max( 1, min( 3650, (int) ( $_POST['retention_days'] ?? 90 ) ) );
			} elseif ( 'advanced' === $group ) {
				$settings['remove_data_on_uninstall'] = ! empty( $_POST['remove_data_on_uninstall'] );
				$proxy_header                         = isset( $_POST['trusted_proxy_header'] ) ? sanitize_key( wp_unslash( $_POST['trusted_proxy_header'] ) ) : 'none';
				$settings['trusted_proxy_header']     = in_array( $proxy_header, array( 'none', 'x_forwarded_for', 'cf_connecting_ip' ), true ) ? $proxy_header : 'none';
			} else {
				self::$form_notice = __( 'Unknown settings section. Nothing was saved.', 'brownie' );
				return;
			}
			brownie_update_settings( $settings );
			self::$form_notice = __( 'Settings saved.', 'brownie' );
		} elseif ( 'approve_extension' === $action && isset( $_POST['plugin'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$plugin = trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) ) );
			check_admin_referer( 'brownie_approve_ext_' . $plugin );
			if ( Brownie_Registry::is_allowlist_locked() ) {
				self::$form_notice = __( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php.', 'brownie' );
			} else {
				$registered = Brownie_Registry::get_registered_extensions();
				if ( isset( $registered[ $plugin ] ) ) {
					$settings                       = brownie_get_settings();
					$settings['approved_plugins'][] = $plugin;
					$settings['approved_plugins']   = array_values( array_unique( $settings['approved_plugins'] ) );
					brownie_update_settings( $settings );
					brownie_update_settings( brownie_get_settings() );
					self::$form_notice = sprintf(
						/* translators: %s: extension name */
						__( 'Approved extension "%s". All of its tools start OFF; switch on the ones you want in Brownie -> Tools.', 'brownie' ),
						$registered[ $plugin ]['name']
					);
				} else {
					self::$form_notice = __( 'Extension is not currently registered.', 'brownie' );
				}
			}
		} elseif ( 'revoke_extension' === $action && isset( $_POST['plugin'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$plugin = trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) ) );
			check_admin_referer( 'brownie_revoke_ext_' . $plugin );
			$undoable = Brownie_Registry::is_allowlist_locked() ? 0 : Brownie_Registry::count_undoable_extension_changes( $plugin );
			if ( Brownie_Registry::is_allowlist_locked() ) {
				self::$form_notice = __( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php.', 'brownie' );
			} elseif ( $undoable > 0 && empty( $_POST['confirm_revoke'] ) ) {
				set_transient(
					'brownie_revoke_confirm_' . get_current_user_id(),
					array(
						'plugin' => $plugin,
						'count'  => $undoable,
					),
					10 * MINUTE_IN_SECONDS
				);
				self::$form_notice = sprintf(
					/* translators: %d: number of changes */
					_n( 'Not revoked yet: this plugin made %d change that can still be undone. After revoking, Brownie can no longer undo it. Undo it first in the Activity log, or confirm below (Brownie -> Connections -> Companion plugins).', 'Not revoked yet: this plugin made %d changes that can still be undone. After revoking, Brownie can no longer undo them. Undo them first in the Activity log, or confirm below (Brownie -> Connections -> Companion plugins).', $undoable, 'brownie' ),
					$undoable
				);
			} else {
				delete_transient( 'brownie_revoke_confirm_' . get_current_user_id() );
				$settings                     = brownie_get_settings();
				$registered                   = Brownie_Registry::get_registered_extensions();
				$settings['approved_plugins'] = array_values(
					array_filter(
						$settings['approved_plugins'],
						static function ( $p ) use ( $plugin ): bool {
							return $p !== $plugin;
						}
					)
				);
				if ( isset( $registered[ $plugin ]['tools'] ) && is_array( $registered[ $plugin ]['tools'] ) ) {
					foreach ( array_keys( $registered[ $plugin ]['tools'] ) as $tid ) {
						unset( $settings['tools'][ $tid ] );
					}
				}
				brownie_update_settings( $settings );
				$known    = Brownie_Registry::get_tool_ids();
				$settings = get_option( 'brownie_settings', array() );
				if ( is_array( $settings ) && isset( $settings['tools'] ) && is_array( $settings['tools'] ) ) {
					foreach ( array_keys( $settings['tools'] ) as $tid ) {
						if ( ! in_array( $tid, $known, true ) ) {
							unset( $settings['tools'][ $tid ] );
						}
					}
					brownie_update_settings( $settings );
				}
				self::$form_notice = sprintf(
					/* translators: %s: plugin basename */
					__( 'Revoked approval for "%s".', 'brownie' ),
					$plugin
				);
			}
		} elseif ( 'undo_change' === $action && isset( $_POST['change_id'] ) ) {
			$change_id         = (int) $_POST['change_id'];
			check_admin_referer( 'brownie_undo_change_' . $change_id );
			self::$undo_notice = Brownie_Core::run_tool( 'undo-change', array( 'change_id' => $change_id ), self::manual_context() );
			if ( 'tool_unavailable' === ( self::$undo_notice['error']['code'] ?? '' ) && current_user_can( 'manage_options' ) ) {
				self::$undo_notice = Brownie_Core::undo_change( $change_id, self::manual_context()['ai_name'], get_current_user_id() );
			}
		} elseif ( 'undo_job' === $action && isset( $_POST['job_id'] ) ) {
			$job_id            = sanitize_text_field( wp_unslash( $_POST['job_id'] ) );
			check_admin_referer( 'brownie_undo_job_' . $job_id );
			self::$undo_notice = Brownie_Core::run_tool( 'undo-job', array( 'job_id' => $job_id ), self::manual_context() );
			if ( 'tool_unavailable' === ( self::$undo_notice['error']['code'] ?? '' ) && current_user_can( 'manage_options' ) ) {
				self::$undo_notice = Brownie_Core::undo_job( $job_id, self::manual_context()['ai_name'], get_current_user_id() );
			}
		}
	}

	// Format an object reference including text object_key when present.
	public static function format_log_object( string $object_type, int $object_id, string $object_key = '' ): string {
		if ( 0 === $object_id && '' !== $object_key ) {
			return $object_type . '#' . $object_key;
		}
		if ( '' !== $object_key ) {
			return $object_type . '#' . $object_id . ' (' . $object_key . ')';
		}
		return $object_type . '#' . $object_id;
	}

	// Export filtered Brownie log rows as a formula-safe UTF-8 CSV download.
	public static function handle_export_csv(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
		}
		check_admin_referer( 'brownie_export_csv' );
		global $wpdb;

		$f_job    = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$f_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$f_tool   = isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '';
		$f_ai     = isset( $_GET['ai_name'] ) ? sanitize_text_field( wp_unslash( $_GET['ai_name'] ) ) : '';
		// Read the "Who" drop-down choice (an AI name), passed along to the CSV export.
		$f_who    = isset( $_GET['who'] ) ? sanitize_text_field( wp_unslash( $_GET['who'] ) ) : '';
		$f_month  =isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';

		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $f_job ) {
			$where[]  = 'job_id = %s';
			$params[] = $f_job;
		}
		if ( '' !== $f_status ) {
			$where[]  = 'status = %s';
			$params[] = $f_status;
		}
		if ( '' !== $f_tool ) {
			$where[]  = 'tool = %s';
			$params[] = $f_tool;
		}
		if ( '' !== $f_ai ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_ai;
		}
		// Apply the "Who" choice to the same ai_name column.
		if ( '' !== $f_who ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_who;
		}
		if ( '' !== $f_month ) {
			$tz          = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$start_local = new DateTimeImmutable( $f_month . '-01 00:00:00', $tz );
			$end_local   = $start_local->modify( 'first day of next month' );
			$where[]     = 'created_at >= %s';
			$params[]    = $start_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$where[]     = 'created_at < %s';
			$params[]    = $end_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}

		$table     = brownie_table_log();
		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT 50000";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = ! empty( $params ) ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		$safe_cell = static function ( $val ): string {
			$s = (string) $val;
			if ( '' !== $s && in_array( $s[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $s;
			}
			return $s;
		};

		$filename = 'brownie-log-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fwrite( $out, "\xEF\xBB\xBF" );
			fputcsv( $out, array( 'id', 'time', 'job', 'tool', 'object', 'object_key', 'field', 'old', 'new', 'AI', 'user', 'status', 'message' ) );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$local_time = get_date_from_gmt( (string) $r['created_at'], 'Y-m-d H:i:s' );
					$u          = (int) $r['user_id'] > 0 ? get_userdata( (int) $r['user_id'] ) : false;
					$user_login = $u ? $u->user_login : (string) $r['user_id'];
					$obj_key    = (string) ( $r['object_key'] ?? '' );
					fputcsv(
						$out,
						array(
							$safe_cell( $r['id'] ),
							$safe_cell( $local_time ),
							$safe_cell( $r['job_id'] ),
							$safe_cell( $r['tool'] ),
							$safe_cell( self::format_log_object( (string) $r['object_type'], (int) $r['object_id'], $obj_key ) ),
							$safe_cell( $obj_key ),
							$safe_cell( $r['field'] ),
							$safe_cell( $r['old_value'] ),
							$safe_cell( $r['new_value'] ),
							$safe_cell( $r['ai_name'] ),
							$safe_cell( $user_login ),
							$safe_cell( $r['status'] ),
							$safe_cell( (string) ( $r['message'] ?? '' ) ),
						)
					);
				}
			}
			fclose( $out );
		}
		exit;
	}

	// Return current-request self-test results if executed.
	public static function get_selftest(): ?array {
		return self::$selftest;
	}

	// Run core diagnostic checks for ping, site-profile, seo-list, dry-run seo-update, and watchdog loopback.
	private static function execute_selftest(): array {
		$results = array();

		$ping      = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => 'SelfTest' ) );
		$results[] = array(
			'step'    => 'ping',
			'ok'      => ! empty( $ping['ok'] ),
			'message' => ! empty( $ping['ok'] ) ? __( 'Connected and responded.', 'brownie' ) : ( $ping['error']['message'] ?? '' ),
		);

		$profile   = Brownie_Core::run_tool( 'site-profile', array(), array( 'ai_name' => 'SelfTest' ) );
		$results[] = array(
			'step'    => 'site-profile',
			'ok'      => ! empty( $profile['ok'] ),
			'message' => ! empty( $profile['ok'] ) ? sprintf( 'WP %s / PHP %s', $profile['data']['wp_version'] ?? '', $profile['data']['php_version'] ?? '' ) : ( $profile['error']['message'] ?? '' ),
		);

		$seo_list  = Brownie_Core::run_tool( 'seo-list', array( 'per_page' => 1 ), array( 'ai_name' => 'SelfTest' ) );
		$first_id  = ! empty( $seo_list['data']['items'][0]['id'] ) ? (int) $seo_list['data']['items'][0]['id'] : 0;
		$results[] = array(
			'step'    => 'seo-list (1 row)',
			'ok'      => ! empty( $seo_list['ok'] ),
			'message' => ! empty( $seo_list['ok'] ) ? sprintf( __( 'Returned %d item(s).', 'brownie' ), count( $seo_list['data']['items'] ?? array() ) ) : ( $seo_list['error']['message'] ?? '' ),
		);

		if ( 'none' === Brownie_Adapters::detect_seo_plugin() ) {
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => true,
				'message' => __( 'Skipped: no SEO plugin (Rank Math or Yoast) on this site.', 'brownie' ),
			);
		} elseif ( $first_id > 0 ) {
			$dry       = Brownie_Core::run_tool(
				'seo-update',
				array(
					'post_id' => $first_id,
					'title'   => get_the_title( $first_id ),
				),
				array(
					'ai_name' => 'SelfTest',
					'dry_run' => true,
				)
			);
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => ! empty( $dry['ok'] ),
				'message' => ! empty( $dry['ok'] )
					? sprintf( __( 'Dry run succeeded on post #%d.', 'brownie' ), $first_id )
					: ( $dry['error']['message'] ?? '' ),
			);
		} else {
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => false,
				'message' => __( 'No published page found to test.', 'brownie' ),
			);
		}

		$net_err   = false;
		$wd_reason = Brownie_Guard::check_url( home_url( '/' ), true, $net_err );
		$results[] = array(
			'step'    => 'watchdog loopback',
			'ok'      => ( '' === $wd_reason ),
			'message' => ( '' === $wd_reason )
				? __( 'Home page loopback check passed.', 'brownie' )
				: sprintf(
					/* translators: %s: failure reason */
					__( '%s — This host may block the site from checking itself; the watchdog will report "could not check" instead of undoing.', 'brownie' ),
					$wd_reason
				),
		);

		return $results;
	}

	// Render the Brownie Home screen with status, Working Extensions, alerts, connections, and recent jobs.
	public static function render_dashboard_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		global $wpdb;

		$can_manage = current_user_can( 'manage_options' );
		$settings   = brownie_get_settings();
		$guard      = brownie_get_guard();
		$jobs_table = brownie_table_jobs();

		// Count enabled read/write tools for quick visibility.
		$read_on  = 0;
		$write_on = 0;
		foreach ( Brownie_Registry::get_tools() as $tid => $tool ) {
			if ( ! empty( $settings['tools'][ $tid ] ) && empty( $guard['disabled'][ $tid ] ) ) {
				if ( 'read' === ( $tool['kind'] ?? 'read' ) ) {
					++$read_on;
				} elseif ( ! $settings['paused'] ) {
					++$write_on;
				}
			}
		}

		// Count all tools and the ones that are on (for the "Tools on" tile and checklist).
		$tools_total = 0;
		$tools_on    = 0;
		foreach ( Brownie_Registry::get_tools() as $tid => $tool ) {
			++$tools_total;
			if ( ! empty( $settings['tools'][ $tid ] ) && empty( $guard['disabled'][ $tid ] ) ) {
				++$tools_on;
			}
		}
		// Count changes logged in the last 7 days (same table as the Activity log).
		$log_table    = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$week_changes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		$ai_count     = self::connection_count();
		// Getting-started steps: label, hint, done flag, button link (empty when the user may not open it).
		$connect_url = $can_manage ? admin_url( 'admin.php?page=brownie-connect&tab=ai' ) : '';
		$steps       = array(
			array( __( 'Create the AI user', 'brownie' ), __( 'A safe Editor account called brownie-ai.', 'brownie' ), (bool) get_user_by( 'login', 'brownie-ai' ), $connect_url, __( 'Create user', 'brownie' ) ),
			array( __( 'Connect an AI', 'brownie' ), __( 'Pair Claude, Codex, DSH or another assistant.', 'brownie' ), $ai_count > 0, $connect_url, __( 'Connect', 'brownie' ) ),
			array( __( 'Turn on tools', 'brownie' ), __( 'Choose what your AI may do.', 'brownie' ), $tools_on > 0, admin_url( 'admin.php?page=brownie-tools' ), __( 'Open Tools', 'brownie' ) ),
			array( __( 'Get your first report', 'brownie' ), __( 'Open the monthly site report once.', 'brownie' ), (bool) get_option( 'brownie_first_report_seen' ) || false !== get_transient( 'brownie_report_snapshot' ), admin_url( 'admin.php?page=brownie-log&tab=reports' ), __( 'Open Reports', 'brownie' ) ),
		);
		$steps_done  = count( array_filter( array_column( $steps, 2 ) ) );
		$show_start  = $steps_done < count( $steps ) && ! get_user_meta( get_current_user_id(), 'brownie_hide_checklist', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs = $wpdb->get_results( "SELECT * FROM `{$jobs_table}` ORDER BY id DESC LIMIT 5", ARRAY_A );

		$open_incidents = array_filter(
			$guard['incidents'],
			static function ( $inc ) {
				return empty( $inc['dismissed'] );
			}
		);
		$incident_jobs  = array();
		foreach ( $open_incidents as $inc ) {
			if ( ! empty( $inc['job_id'] ) ) {
				$incident_jobs[] = (string) $inc['job_id'];
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$failed_jobs   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$jobs_table}` WHERE status = %s AND created_at >= %s ORDER BY id DESC LIMIT 20", 'watchdog_failed', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ), ARRAY_A );
		$failed_jobs   = is_array( $failed_jobs ) ? array_values(
			array_filter(
				$failed_jobs,
				static function ( $j ) use ( $incident_jobs ) {
					return ! in_array( (string) $j['job_id'], $incident_jobs, true );
				}
			)
		) : array();
		$has_attention = ! empty( $open_incidents ) || ! empty( $guard['disabled'] ) || ! empty( $failed_jobs );

		// Build companion extensions summary for Home.
		$registered_exts = Brownie_Registry::get_registered_extensions();
		$approved_exts   = Brownie_Registry::get_approved_plugins();
		$working_exts    = array();
		$pending_exts    = array();
		$inactive_exts   = array();

		foreach ( $registered_exts as $ext_plugin => $ext_data ) {
			$ext_tools = isset( $ext_data['tools'] ) && is_array( $ext_data['tools'] ) ? $ext_data['tools'] : array();
			if ( in_array( $ext_plugin, $approved_exts, true ) ) {
				$enabled_cnt = 0;
				foreach ( array_keys( $ext_tools ) as $etid ) {
					if ( ! empty( $settings['tools'][ $etid ] ) && empty( $guard['disabled'][ $etid ] ) ) {
						++$enabled_cnt;
					}
				}
				$working_exts[] = array(
					'plugin'      => $ext_plugin,
					'name'        => (string) ( $ext_data['name'] ?? $ext_plugin ),
					'description' => (string) ( $ext_data['description'] ?? '' ),
					'total_tools' => count( $ext_tools ),
					'on_tools'    => $enabled_cnt,
				);
			} else {
				$pending_exts[] = array(
					'plugin'      => $ext_plugin,
					'name'        => (string) ( $ext_data['name'] ?? $ext_plugin ),
					'total_tools' => count( $ext_tools ),
				);
			}
		}
		foreach ( array_diff( $approved_exts, array_keys( $registered_exts ) ) as $inactive_plugin ) {
			$inactive_exts[] = (string) $inactive_plugin;
		}
		?>
		<div class="wrap brownie-wrap">
			<?php self::render_header( __( 'Home', 'brownie' ) ); ?>

			<?php if ( $show_start ) : ?>
				<div class="brownie-start" id="brownie-getting-started">
					<div class="brownie-start-head">
						<h3><?php esc_html_e( 'Getting started', 'brownie' ); ?></h3>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=brownie&brownie_action=hide_checklist' ), 'brownie_hide_checklist' ) ); ?>"><?php esc_html_e( 'Hide', 'brownie' ); ?></a>
					</div>
					<div class="brownie-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) count( $steps ) ); ?>" aria-valuenow="<?php echo esc_attr( (string) $steps_done ); ?>"><span style="transform:scaleX(<?php echo esc_attr( (string) ( $steps_done / count( $steps ) ) ); ?>);"></span></div>
					<div class="brownie-start-count"><?php echo esc_html( sprintf( /* translators: 1: steps done, 2: total steps */ __( '%1$d of %2$d done', 'brownie' ), $steps_done, count( $steps ) ) ); ?></div>
					<ul class="brownie-steps">
						<?php foreach ( $steps as $step ) : ?>
							<li class="<?php echo $step[2] ? 'is-done' : ''; ?>">
								<span class="brownie-step-mark"><?php echo $step[2] ? self::icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="brownie-step-text"><strong><?php echo esc_html( $step[0] ); ?></strong><small><?php echo esc_html( $step[1] ); ?></small></span>
								<?php if ( ! $step[2] && '' !== $step[3] ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $step[3] ); ?>"><?php echo esc_html( $step[4] ); ?></a>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="brownie-tiles">
				<div class="brownie-tile"><span class="brownie-chip is-amber"><?php echo self::icon( 'changes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><span class="brownie-tile-num"><?php echo esc_html( (string) $week_changes ); ?></span><span class="brownie-tile-label"><?php esc_html_e( 'Changes this week', 'brownie' ); ?></span></span></div>
				<div class="brownie-tile"><span class="brownie-chip is-blue"><?php echo self::icon( 'ai' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><span class="brownie-tile-num"><?php echo esc_html( (string) $ai_count ); ?></span><span class="brownie-tile-label"><?php esc_html_e( 'Connected AIs', 'brownie' ); ?></span></span></div>
				<div class="brownie-tile"><span class="brownie-chip is-mint"><?php echo self::icon( 'tools' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><span class="brownie-tile-num"><?php echo esc_html( $tools_on . ' of ' . $tools_total ); ?></span><span class="brownie-tile-label"><?php esc_html_e( 'Tools on', 'brownie' ); ?></span></span></div>
			</div>
			<?php // One line of quick links under the tiles: connections (admins only) and the activity log. ?>
			<p class="description">
				<?php if ( $can_manage ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=ai' ) ); ?>"><?php esc_html_e( 'Manage connections →', 'brownie' ); ?></a> &nbsp;|&nbsp;
				<?php endif; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes' ) ); ?>"><?php esc_html_e( 'See all activity →', 'brownie' ); ?></a>
			</p>

			<div class="brownie-box brownie-status-card" style="display:flex; align-items:center; gap:18px; flex-wrap:wrap;">
				<div>
					<h3 style="margin:0 0 8px 0;"><?php esc_html_e( 'Status', 'brownie' ); ?></h3>
					<?php if ( $settings['paused'] ) : ?>
						<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Paused', 'brownie' ); ?></span>
					<?php else : ?>
						<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Working', 'brownie' ); ?></span>
					<?php endif; ?>
					<span class="description" style="margin-left:10px;">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: read tools count, 2: write tools count */
								__( '%1$d Read tools ON · %2$d Write tools ON', 'brownie' ),
								$read_on,
								$write_on
							)
						);
						?>
					</span>
				</div>
				<?php if ( $can_manage ) : ?>
					<form method="post" style="margin-left:auto;">
						<?php wp_nonce_field( 'brownie_toggle_pause' ); ?>
						<input type="hidden" name="brownie_action" value="toggle_pause" />
						<button type="submit" class="button <?php echo $settings['paused'] ? 'button-primary' : 'button-secondary'; ?> button-hero">
							<?php echo $settings['paused'] ? esc_html__( 'Resume Brownie', 'brownie' ) : esc_html__( 'Pause Brownie', 'brownie' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>

			<div class="brownie-box" id="brownie-working-extensions">
				<div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
					<h3 style="margin:0;"><?php esc_html_e( 'Working Extensions', 'brownie' ); ?></h3>
					<?php if ( $can_manage ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>"><?php esc_html_e( 'Manage companion plugins →', 'brownie' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( empty( $working_exts ) && ( ! $can_manage || ( empty( $pending_exts ) && empty( $inactive_exts ) ) ) ) : ?>
					<?php self::empty_state( __( 'No companion plugin extensions are active right now.', 'brownie' ), $can_manage ? admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) : '', __( 'Manage companion plugins', 'brownie' ) ); ?>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Extension', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Tools ON', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Action', 'brownie' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $working_exts as $wext ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $wext['name'] ); ?></strong><br />
									<code><?php echo esc_html( $wext['plugin'] ); ?></code>
									<?php if ( '' !== $wext['description'] ) : ?>
										<div class="description"><?php echo esc_html( $wext['description'] ); ?></div>
									<?php endif; ?>
								</td>
								<td><span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Working', 'brownie' ); ?></span></td>
								<td><strong><?php echo esc_html( $wext['on_tools'] . ' / ' . $wext['total_tools'] ); ?></strong></td>
								<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>"><?php esc_html_e( 'Configure tools', 'brownie' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						<?php if ( $can_manage ) : ?>
							<?php foreach ( $pending_exts as $pext ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $pext['name'] ); ?></strong><br /><code><?php echo esc_html( $pext['plugin'] ); ?></code></td>
									<td><span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Pending approval', 'brownie' ); ?></span></td>
									<td><?php echo esc_html( '0 / ' . $pext['total_tools'] ); ?></td>
									<td><a class="button button-small button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>"><?php esc_html_e( 'Review & approve', 'brownie' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
							<?php foreach ( $inactive_exts as $iext ) : ?>
								<tr>
									<td><code><?php echo esc_html( $iext ); ?></code></td>
									<td><span class="brownie-badge brownie-badge-warn"><?php esc_html_e( 'Approved, plugin inactive', 'brownie' ); ?></span></td>
									<td>&mdash;</td>
									<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>"><?php esc_html_e( 'Review', 'brownie' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<h3><?php esc_html_e( 'Needs attention', 'brownie' ); ?></h3>
			<?php if ( ! $has_attention ) : ?>
				<p class="brownie-all-clear"><span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Nothing needs attention.', 'brownie' ); ?></span></p>
			<?php else : ?>
				<table class="widefat striped" style="margin-bottom:20px;">
					<thead><tr><th><?php esc_html_e( 'Time', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Message', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $guard['disabled'] as $tid => $info ) : ?>
						<tr>
							<td><?php echo brownie_time( (string) ( $info['time'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $info['reason'] ?? '' ); ?> (<code><?php echo esc_html( $tid ); ?></code>)</td>
							<td><?php echo esc_html( $info['message'] ?? '' ); ?></td>
							<td>
								<?php if ( $can_manage ) : ?>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'brownie_enable_tool_' . $tid ); ?>
										<input type="hidden" name="brownie_action" value="enable_tool" />
										<input type="hidden" name="tool_id" value="<?php echo esc_attr( $tid ); ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Turn back on', 'brownie' ); ?></button>
									</form>
								<?php else : ?>
									-
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $open_incidents as $inc ) : ?>
						<?php
						$dismiss_url = wp_nonce_url(
							add_query_arg(
								array(
									'page'           => 'brownie',
									'brownie_action' => 'dismiss_incident',
									'incident_id'    => $inc['id'],
								),
								admin_url( 'admin.php' )
							),
							'brownie_dismiss_' . $inc['id']
						);
						?>
						<tr>
							<td><?php echo brownie_time( (string) ( $inc['time'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $inc['type'] ?? '' ); ?></td>
							<td><?php echo esc_html( $inc['message'] ?? '' ); ?></td>
							<td>
								<?php if ( $can_manage ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'brownie' ); ?></a>
								<?php else : ?>
									-
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $failed_jobs as $fj ) : ?>
						<tr>
							<td><?php echo brownie_time( (string) $fj['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td>watchdog_failed</td>
							<td>
								<?php
								echo esc_html( sprintf( /* translators: %s: job label */ __( 'The watchdog failed for job "%s" in the last 7 days and the job was undone.', 'brownie' ), (string) $fj['label'] ) );
								?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( (string) $fj['job_id'] ) ) ); ?>"><code><?php echo esc_html( (string) $fj['job_id'] ); ?></code></a>
							</td>
							<td>-</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Last 5 Jobs', 'brownie' ); ?></h3>
			<?php if ( empty( $jobs ) ) : ?>
				<div class="brownie-box"><?php self::empty_state( __( 'No jobs recorded yet.', 'brownie' ), admin_url( 'admin.php?page=brownie-tools' ), __( 'Open Tools', 'brownie' ) ); ?></div>
			<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job ID', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'AI', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Label', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Changes', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Watchdog', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Created', 'brownie' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! empty( $jobs ) ) : ?>
					<?php foreach ( $jobs as $j ) : ?>
						<?php
						$wd_text = '-';
						if ( ! empty( $j['watchdog'] ) ) {
							$wd = json_decode( $j['watchdog'], true );
							if ( is_array( $wd ) ) {
								if ( ! empty( $wd['passed'] ) ) {
									$wd_text = __( 'Passed', 'brownie' );
								} elseif ( ! empty( $wd['inconclusive'] ) ) {
									$wd_text = __( 'Could not check', 'brownie' );
								} else {
									$wd_text = __( 'Failed', 'brownie' );
								}
							}
						}
						?>
						<tr>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $j['job_id'] ) ) ); ?>"><code><?php echo esc_html( $j['job_id'] ); ?></code></a></td>
							<td><?php echo esc_html( $j['ai_name'] ); ?></td>
							<td><?php echo esc_html( $j['label'] ); ?></td>
							<td><?php echo esc_html( $j['status'] ); ?></td>
							<td><?php echo esc_html( (string) $j['change_count'] ); ?></td>
							<td><?php echo esc_html( $wd_text ); ?></td>
							<td><?php echo brownie_time( (string) $j['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes' ) ); ?>"><?php esc_html_e( 'See all activity', 'brownie' ); ?></a></p>
		</div>
		<?php
	}

	// Return a plain-English reason if a tool cannot run right now, or empty string.
	public static function tool_unavailable_reason( string $tool_id ): string {
		$check = Brownie_Registry::check_availability( $tool_id );
		if ( ! empty( $check['available'] ) ) {
			return '';
		}
		switch ( $check['reason'] ?? '' ) {
			case 'paused':
				return __( 'Brownie is paused', 'brownie' );
			case 'switched_off':
				return __( 'Switched off by admin', 'brownie' );
			case 'guard_disabled':
				return __( 'Turned off by self-protection', 'brownie' );
		}
		return (string) ( $check['message'] ?? __( 'Not available', 'brownie' ) );
	}

	// Determine the Try-it interaction mode for a tool.
	public static function tool_try_mode( array $tool ): string {
		if ( 'write' !== ( $tool['kind'] ?? '' ) ) {
			return 'read';
		}
		if ( ! empty( $tool['manage_job'] ) ) {
			return 'job';
		}
		if ( ! empty( $tool['external'] ) && empty( $tool['supports_dry_run'] ) ) {
			return 'nopreview';
		}
		return 'preview';
	}

	// Handle a posted Try-it form submission and return execution context plus result.
	public static function handle_try_post( array $runnable ): ?array {
		if ( ! isset( $_POST['brownie_run_submit'] ) ) {
			return null;
		}
		$tool_id = isset( $_POST['tool'] ) ? sanitize_text_field( wp_unslash( $_POST['tool'] ) ) : '';
		if ( '' === $tool_id ) {
			return null;
		}
		check_admin_referer( 'brownie_run_tool_' . $tool_id );
		$out = array(
			'tool'       => $tool_id,
			'res'        => null,
			'mode'       => sanitize_key( wp_unslash( $_POST['brownie_run_submit'] ) ),
			'raw'        => isset( $_POST['arg'] ) && is_array( $_POST['arg'] ) ? wp_unslash( $_POST['arg'] ) : array(),
			'send_empty' => isset( $_POST['send_empty'] ) && is_array( $_POST['send_empty'] ) ? wp_unslash( $_POST['send_empty'] ) : array(),
			'job_id'     => isset( $_POST['brownie_job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['brownie_job_id'] ) ) : '',
		);
		if ( ! isset( $runnable[ $tool_id ] ) ) {
			$out['res'] = Brownie_Core::error( 'forbidden', __( 'You do not have permission to run this tool.', 'brownie' ) );
			return $out;
		}
		$args = self::extract_schema_args( $runnable[ $tool_id ]['input_schema'], $out['raw'], $out['send_empty'] );
		if ( is_wp_error( $args ) ) {
			$out['res'] = Brownie_Core::error( 'invalid_input', $args->get_error_message() );
		} else {
			$out['res'] = Brownie_Core::run_tool( $tool_id, $args, self::manual_context( 'preview' === $out['mode'], $out['job_id'] ) );
		}
		return $out;
	}

	// Render the dedicated Try-it panel for a selected tool with collapsible parameter reference.
	public static function render_try_form( array $tool, array $posted = array() ): void {
		$mode       = self::tool_try_mode( $tool );
		$raw        = $posted['raw'] ?? array();
		$send_empty = $posted['send_empty'] ?? array();
		$job_id     = $posted['job_id'] ?? '';
		$props      = isset( $tool['input_schema']['properties'] ) ? (array) $tool['input_schema']['properties'] : array();
		$required   = isset( $tool['input_schema']['required'] ) && is_array( $tool['input_schema']['required'] ) ? $tool['input_schema']['required'] : array();
		$additional = ! empty( $tool['input_schema']['additionalProperties'] );
		$tid        = (string) $tool['id'];
		$close_url  = admin_url( 'admin.php?page=brownie-tools' );
		?>
		<div class="brownie-try-panel" id="brownie-try-<?php echo esc_attr( $tid ); ?>">
			<div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
				<h3 style="margin:0;">
					<?php echo esc_html( $tool['label'] ); ?>
					<code><?php echo esc_html( $tid ); ?></code>
					<span class="brownie-badge <?php echo 'read' === $tool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>"><?php echo esc_html( $tool['kind'] ); ?></span>
				</h3>
				<a href="<?php echo esc_url( $close_url ); ?>" class="button button-small"><?php esc_html_e( 'Close Try it', 'brownie' ); ?></a>
			</div>
			<p><?php echo esc_html( $tool['description'] ); ?></p>

			<?php if ( ! empty( $props ) ) : ?>
				<details style="margin-bottom:10px;">
					<summary style="cursor:pointer; font-weight:600;"><?php esc_html_e( 'Parameters reference', 'brownie' ); ?></summary>
					<table class="widefat striped" style="margin-top:8px;">
						<thead><tr><th><?php esc_html_e( 'Input', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Required', 'brownie' ); ?></th><th><?php esc_html_e( 'Default', 'brownie' ); ?></th><th><?php esc_html_e( 'Allowed Values', 'brownie' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $props as $pname => $pschema ) : ?>
							<?php
							$pschema = is_array( $pschema ) ? $pschema : array();
							$def     = array_key_exists( 'default', $pschema ) ? wp_json_encode( $pschema['default'] ) : '-';
							$enum    = isset( $pschema['enum'] ) && is_array( $pschema['enum'] ) ? implode( ', ', $pschema['enum'] ) : '-';
							?>
							<tr>
								<td><code><?php echo esc_html( (string) $pname ); ?></code></td>
								<td><?php echo esc_html( (string) ( $pschema['type'] ?? 'string' ) ); ?></td>
								<td><?php echo in_array( $pname, $required, true ) ? esc_html__( 'Yes', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?></td>
								<td><code><?php echo esc_html( (string) $def ); ?></code></td>
								<td><?php echo esc_html( $enum ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'brownie_run_tool_' . $tid ); ?>
				<input type="hidden" name="tool" value="<?php echo esc_attr( $tid ); ?>" />
				<?php if ( empty( $props ) && ! $additional ) : ?>
					<p class="description"><?php esc_html_e( 'This tool takes no inputs.', 'brownie' ); ?></p>
				<?php elseif ( ! empty( $props ) ) : ?>
					<table class="form-table">
						<?php foreach ( $props as $key => $prop ) : ?>
							<?php self::render_schema_field( (string) $key, (array) $prop, in_array( $key, $required, true ), $raw ); ?>
						<?php endforeach; ?>
					</table>
				<?php endif; ?>

				<?php
				$empty_opts = self::schema_send_empty_fields( $props, $required );
				$has_more   = ( 'preview' === $mode || 'nopreview' === $mode ) || $additional || ! empty( $empty_opts );
				?>
				<?php if ( $has_more ) : ?>
					<details class="brownie-more-options" style="margin:8px 0;">
						<summary style="cursor:pointer;"><?php esc_html_e( 'More options', 'brownie' ); ?></summary>
						<div style="padding:8px 0;">
							<?php if ( 'preview' === $mode || 'nopreview' === $mode ) : ?>
								<p>
									<label for="brownie_job_id_<?php echo esc_attr( $tid ); ?>"><strong><?php esc_html_e( 'Optional Job ID:', 'brownie' ); ?></strong></label>
									<input type="text" id="brownie_job_id_<?php echo esc_attr( $tid ); ?>" name="brownie_job_id" value="<?php echo esc_attr( $job_id ); ?>" placeholder="job_..." />
								</p>
							<?php endif; ?>
							<?php foreach ( $empty_opts as $eo ) : ?>
								<label style="display:block; font-size:12px; margin-bottom:3px;">
									<input type="checkbox" name="<?php echo esc_attr( $eo['name'] ); ?>" value="1" />
									<?php
									/* translators: %s: input name */
									echo esc_html( sprintf( __( 'Send empty: %s', 'brownie' ), $eo['label'] ) );
									?>
								</label>
							<?php endforeach; ?>
							<?php if ( $additional ) : ?>
								<?php $extra_json = isset( $raw['__additional_json'] ) ? (string) $raw['__additional_json'] : '{}'; ?>
								<p>
									<label for="arg___additional_json_<?php echo esc_attr( $tid ); ?>"><strong><code><?php esc_html_e( 'Additional JSON', 'brownie' ); ?></code></strong></label><br />
									<textarea id="arg___additional_json_<?php echo esc_attr( $tid ); ?>" name="arg[__additional_json]" rows="4" class="large-text code"><?php echo esc_textarea( $extra_json ); ?></textarea>
									<span class="description"><?php esc_html_e( 'Optional JSON object for additional key/value parameters.', 'brownie' ); ?></span>
								</p>
							<?php endif; ?>
						</div>
					</details>
				<?php endif; ?>

				<p>
					<?php if ( 'read' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="run" class="button button-primary"><?php esc_html_e( 'Run', 'brownie' ); ?></button>
					<?php elseif ( 'job' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="apply" class="button button-primary" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Apply this write tool?', 'brownie' ) ) ); ?>);"><?php esc_html_e( 'Run', 'brownie' ); ?></button>
					<?php elseif ( 'nopreview' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="apply" class="button button-primary" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( "This tool can't show a preview. Apply anyway?", 'brownie' ) ) ); ?>);"><?php esc_html_e( 'Apply', 'brownie' ); ?></button>
					<?php else : ?>
						<button type="submit" name="brownie_run_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					<?php endif; ?>
				</p>
			</form>

			<?php
			if ( ! empty( $posted ) && is_array( $posted['res'] ?? null ) ) {
				$apply_html = '';
				if ( 'preview' === $mode && 'preview' === ( $posted['mode'] ?? '' ) && ! empty( $posted['res']['ok'] ) ) {
					$apply_html = self::apply_now_form(
						'brownie_run_tool_' . $tid,
						'brownie_run_submit',
						array(
							'tool'           => $tid,
							'arg'            => $raw,
							'send_empty'     => $send_empty,
							'brownie_job_id' => $job_id,
						),
						__( 'Apply exactly what was previewed above.', 'brownie' ),
						__( 'Apply this write tool?', 'brownie' )
					);
				}
				self::render_result_box( $posted['res'], __( 'Tool Output', 'brownie' ), $apply_html );
			}
			?>
		</div>
		<?php
	}

	// Build list of optional string fields that can be explicitly sent empty.
	private static function schema_send_empty_fields( array $props, array $required ): array {
		$out = array();
		foreach ( $props as $key => $prop ) {
			$prop = (array) $prop;
			$type = $prop['type'] ?? 'string';
			if ( 'boolean' === $type || ( isset( $prop['enum'] ) && is_array( $prop['enum'] ) ) || 'integer' === $type || 'number' === $type || 'array' === $type ) {
				continue;
			}
			if ( 'object' === $type ) {
				$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
				if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) {
					continue;
				}
				foreach ( array_keys( $subprops ) as $sk ) {
					$out[] = array(
						'name'  => 'send_empty[' . $key . '][' . $sk . ']',
						'label' => $key . '.' . $sk,
					);
				}
				continue;
			}
			if ( ! in_array( $key, $required, true ) ) {
				$out[] = array(
					'name'  => 'send_empty[' . $key . ']',
					'label' => (string) $key,
				);
			}
		}
		return $out;
	}

	// Render a single HTML form control from a tool schema property.
	private static function render_schema_field( string $key, array $prop, bool $is_required, array $posted ): void {
		$type     = $prop['type'] ?? 'string';
		$val      = $posted[ $key ] ?? ( $prop['default'] ?? '' );
		$req_mark = $is_required ? ' <span style="color:#dc2626;">*</span>' : '';
		$desc     = isset( $prop['description'] ) ? (string) $prop['description'] : '';
		?>
		<tr>
			<th scope="row"><label for="arg_<?php echo esc_attr( $key ); ?>"><code><?php echo esc_html( $key ); ?></code><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label></th>
			<td>
				<?php if ( 'boolean' === $type ) : ?>
					<input type="checkbox" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $val ) ); ?> />
				<?php elseif ( isset( $prop['enum'] ) && is_array( $prop['enum'] ) ) : ?>
					<select id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]">
						<?php if ( ! $is_required ) : ?>
							<option value=""><?php esc_html_e( '-- select --', 'brownie' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $prop['enum'] as $opt ) : ?>
							<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $val, (string) $opt ); ?>><?php echo esc_html( (string) $opt ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'integer' === $type || 'number' === $type ) : ?>
					<input type="number" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $val ); ?>"
						<?php echo isset( $prop['minimum'] ) ? 'min="' . esc_attr( (string) $prop['minimum'] ) . '"' : ''; ?>
						<?php echo isset( $prop['maximum'] ) ? 'max="' . esc_attr( (string) $prop['maximum'] ) . '"' : ''; ?> />
				<?php elseif ( 'object' === $type ) : ?>
					<?php
					$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
					if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) :
						$json_obj = is_string( $val ) ? $val : wp_json_encode( is_array( $val ) ? $val : (object) array(), JSON_PRETTY_PRINT );
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="4" class="large-text code"><?php echo esc_textarea( (string) $json_obj ); ?></textarea>
						<p class="description"><?php esc_html_e( 'JSON object.', 'brownie' ); ?></p>
					<?php else : ?>
						<fieldset style="border:1px solid #dcdcde; padding:10px; border-radius:4px;">
							<?php
							$subvals = is_array( $val ) ? $val : array();
							foreach ( $subprops as $sk => $sp ) :
								$sv = $subvals[ $sk ] ?? '';
								?>
								<div style="margin-bottom:6px;">
									<label style="display:inline-block; min-width:130px;"><code><?php echo esc_html( $sk ); ?></code></label>
									<?php if ( isset( $sp['enum'] ) && is_array( $sp['enum'] ) ) : ?>
										<select name="arg[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $sk ); ?>]">
											<option value="">--</option>
											<?php foreach ( $sp['enum'] as $opt ) : ?>
												<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $sv, (string) $opt ); ?>><?php echo esc_html( (string) $opt ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php else : ?>
										<input type="text" class="regular-text" name="arg[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $sk ); ?>]" value="<?php echo esc_attr( (string) $sv ); ?>" />
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</fieldset>
					<?php endif; ?>
				<?php elseif ( 'array' === $type ) : ?>
					<?php
					$items_schema = isset( $prop['items'] ) && is_array( $prop['items'] ) ? $prop['items'] : array();
					$item_type    = $items_schema['type'] ?? 'string';
					if ( 'object' === $item_type ) :
						$ex_props = isset( $items_schema['properties'] ) ? (array) $items_schema['properties'] : array();
						$ex_item  = array();
						foreach ( $ex_props as $ek => $ep ) {
							$ex_item[ $ek ] = ( 'integer' === ( $ep['type'] ?? '' ) ) ? 1 : '';
						}
						$json_val = is_string( $val ) ? $val : wp_json_encode( array( $ex_item ), JSON_PRETTY_PRINT );
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="5" class="large-text code"><?php echo esc_textarea( (string) $json_val ); ?></textarea>
						<p class="description"><?php esc_html_e( 'JSON array of objects.', 'brownie' ); ?></p>
					<?php elseif ( isset( $items_schema['enum'] ) && is_array( $items_schema['enum'] ) ) : ?>
						<?php
						$sel_arr = is_array( $val ) ? $val : array();
						foreach ( $items_schema['enum'] as $opt ) :
							?>
							<label style="margin-right:12px;">
								<input type="checkbox" name="arg[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( (string) $opt ); ?>" <?php checked( in_array( (string) $opt, $sel_arr, true ) ); ?> />
								<?php echo esc_html( (string) $opt ); ?>
							</label>
						<?php endforeach; ?>
					<?php else : ?>
						<?php $csv_val = is_array( $val ) ? implode( ', ', $val ) : (string) $val; ?>
						<input type="text" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" class="regular-text" value="<?php echo esc_attr( $csv_val ); ?>" placeholder="<?php esc_attr_e( 'Comma-separated list', 'brownie' ); ?>" />
					<?php endif; ?>
				<?php else : ?>
					<?php
					$long_fields = array( 'description', 'caption', 'find', 'replace', 'content', 'hours', 'message' );
					if ( in_array( $key, $long_fields, true ) ) :
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="3" class="large-text"><?php echo esc_textarea( (string) $val ); ?></textarea>
					<?php else : ?>
						<input type="text" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" class="regular-text" value="<?php echo esc_attr( (string) $val ); ?>" />
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	// Extract and coerce posted Try-it inputs into normalized tool arguments.
	private static function extract_schema_args( array $schema, array $raw, array $send_empty ) {
		$props    = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
		$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$out      = array();

		foreach ( $props as $key => $prop ) {
			$type   = $prop['type'] ?? 'string';
			$is_req = in_array( $key, $required, true );

			if ( 'boolean' === $type ) {
				$out[ $key ] = ! empty( $raw[ $key ] );
				continue;
			}
			if ( 'object' === $type ) {
				$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
				if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) {
					$json_str = isset( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
					if ( '' !== $json_str ) {
						$decoded = json_decode( $json_str, true );
						if ( ! is_array( $decoded ) ) {
							return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must contain valid JSON.', 'brownie' ), $key ) );
						}
						$out[ $key ] = $decoded;
					}
					continue;
				}
				$subraw   = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
				$subempty = isset( $send_empty[ $key ] ) && is_array( $send_empty[ $key ] ) ? $send_empty[ $key ] : array();
				$obj      = array();
				foreach ( $subraw as $sk => $sv ) {
					if ( '' !== (string) $sv || ! empty( $subempty[ $sk ] ) ) {
						$obj[ $sk ] = (string) $sv;
					}
				}
				if ( ! empty( $obj ) ) {
					$out[ $key ] = $obj;
				}
				continue;
			}
			if ( 'array' === $type ) {
				$items_schema = isset( $prop['items'] ) && is_array( $prop['items'] ) ? $prop['items'] : array();
				$item_type    = $items_schema['type'] ?? 'string';
				$val          = $raw[ $key ] ?? '';
				if ( 'object' === $item_type ) {
					$decoded = json_decode( (string) $val, true );
					if ( ! is_array( $decoded ) ) {
						return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must contain valid JSON.', 'brownie' ), $key ) );
					}
					$out[ $key ] = $decoded;
				} elseif ( is_array( $val ) ) {
					$out[ $key ] = array_values( $val );
				} elseif ( '' !== trim( (string) $val ) ) {
					$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) $val ) ), 'strlen' ) );
					if ( 'integer' === $item_type ) {
						$parts = array_map( 'intval', $parts );
					}
					$out[ $key ] = $parts;
				}
				continue;
			}
			$val = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
			if ( '' !== $val || $is_req || ! empty( $send_empty[ $key ] ) ) {
				$out[ $key ] = $val;
			}
		}

		if ( ! empty( $schema['additionalProperties'] ) && isset( $raw['__additional_json'] ) ) {
			$extra_str = trim( (string) $raw['__additional_json'] );
			if ( '' !== $extra_str && '{}' !== $extra_str ) {
				$decoded = json_decode( $extra_str, true );
				if ( ! is_array( $decoded ) ) {
					return new WP_Error( 'invalid_input', __( 'Additional JSON must be a valid JSON object.', 'brownie' ) );
				}
				foreach ( $decoded as $dk => $dv ) {
					if ( ! array_key_exists( $dk, $out ) ) {
						$out[ $dk ] = $dv;
					}
				}
			}
		}

		return $out;
	}

	// Render the Activity log tabbed screen.
	public static function render_log_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		self::render_tabbed_page(
			__( 'Activity log', 'brownie' ),
			'brownie-log',
			array(
				'changes' => __( 'Changes', 'brownie' ),
				'reports' => __( 'Reports', 'brownie' ),
			),
			'changes',
			array(
				'changes' => array( __CLASS__, 'render_changes_tab' ),
				'reports' => array( 'Brownie_Admin_Screens_C', 'render_reports_page' ),
			)
		);
	}

	// List distinct AI names from the last 90 days (max 50, sorted) for the "Who" drop-down.
	private static function who_options( string $table, string $selected ): array {
		global $wpdb;
		// Only look back 90 days so the list stays short.
		$since = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		// Table name comes from the plugin itself; the date and the limit go through prepare.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT ai_name FROM `{$table}` WHERE created_at >= %s AND ai_name <> '' ORDER BY ai_name ASC LIMIT %d", $since, 50 ) );
		$names = is_array( $names ) ? array_map( 'strval', $names ) : array();
		// Keep the chosen name in the list even when it is older than 90 days.
		if ( '' !== $selected && ! in_array( $selected, $names, true ) ) {
			$names[] = $selected;
			sort( $names );
		}
		return $names;
	}

	// Render the Changes tab with filtering, job summary, CSV export, and undo buttons.
	public static function render_changes_tab(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		global $wpdb;

		$page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 50;
		$offset   = ( $page - 1 ) * $per_page;

		$f_job    = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$f_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$f_tool   = isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '';
		$f_ai     = isset( $_GET['ai_name'] ) ? sanitize_text_field( wp_unslash( $_GET['ai_name'] ) ) : '';
		// Read the "Who" drop-down choice (an AI name).
		$f_who    = isset( $_GET['who'] ) ? sanitize_text_field( wp_unslash( $_GET['who'] ) ) : '';

		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $f_job ) {
			$where[]  = 'job_id = %s';
			$params[] = $f_job;
		}
		if ( '' !== $f_status ) {
			$where[]  = 'status = %s';
			$params[] = $f_status;
		}
		if ( '' !== $f_tool ) {
			$where[]  = 'tool = %s';
			$params[] = $f_tool;
		}
		if ( '' !== $f_ai ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_ai;
		}
		// Apply the "Who" choice to the same ai_name column.
		if ( '' !== $f_who ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_who;
		}

		$table     = brownie_table_log();
		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$rows_sql  = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ), ARRAY_A );
		}

		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$csv_url     = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'brownie_export_csv',
					'job_id'  => $f_job,
					'status'  => $f_status,
					'tool'    => $f_tool,
					'ai_name' => $f_ai,
					'who'     => $f_who,
				),
				admin_url( 'admin-post.php' )
			),
			'brownie_export_csv'
		);
		// Names for the "Who" drop-down, built from the same log table.
		$who_names = self::who_options( brownie_table_log(), $f_who );
		// Link that clears only the "Who" filter and keeps the other filters.
		$who_clear_url = remove_query_arg( array( 'who', 'paged' ) );

		$job_box = null;
		if ( '' !== $f_job ) {
			$job_box = Brownie_Core::get_job( $f_job );
		}
		?>
		<div class="brownie-tab-body">
			<form method="get" style="margin:14px 0;">
				<input type="hidden" name="page" value="brownie-log" />
				<input type="hidden" name="tab" value="changes" />
				<input type="text" name="job_id" value="<?php echo esc_attr( $f_job ); ?>" placeholder="<?php esc_attr_e( 'Job ID', 'brownie' ); ?>" />
				<input type="text" name="tool" value="<?php echo esc_attr( $f_tool ); ?>" placeholder="<?php esc_attr_e( 'Tool', 'brownie' ); ?>" />
				<input type="text" name="ai_name" value="<?php echo esc_attr( $f_ai ); ?>" placeholder="<?php esc_attr_e( 'AI Name', 'brownie' ); ?>" />
					<?php // "Who" drop-down: everyone, or one AI name from the last 90 days. ?>
					<select name="who" aria-label="<?php esc_attr_e( 'Who', 'brownie' ); ?>">
						<option value=""><?php esc_html_e( 'Everyone', 'brownie' ); ?></option>
						<?php foreach ( $who_names as $wn ) : ?>
							<option value="<?php echo esc_attr( $wn ); ?>" <?php selected( $f_who, $wn ); ?>><?php echo esc_html( $wn ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( '' !== $f_who ) : ?>
						<?php // Shown only while the "Who" filter is active. ?>
						<a href="<?php echo esc_url( $who_clear_url ); ?>"><?php esc_html_e( 'Clear', 'brownie' ); ?></a>
					<?php endif; ?>
				<select name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'brownie' ); ?></option>
					<?php foreach ( array( 'applied', 'dry_run', 'skipped_old_mismatch', 'failed', 'undone' ) as $st ) : ?>
						<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $f_status, $st ); ?>><?php echo esc_html( $st ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes' ) ); ?>"><?php esc_html_e( 'Reset', 'brownie' ); ?></a>
				<a class="button button-secondary" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download CSV', 'brownie' ); ?></a>
			</form>

			<?php if ( is_array( $job_box ) ) : ?>
				<?php
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_counts_rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS cnt FROM `{$table}` WHERE job_id = %s AND tool != 'undo' GROUP BY status", $f_job ), ARRAY_A );
				$job_counts      = array();
				$has_applied     = false;
				if ( is_array( $job_counts_rows ) ) {
					foreach ( $job_counts_rows as $jc ) {
						$job_counts[] = $jc['status'] . ': ' . (int) $jc['cnt'];
						if ( 'applied' === $jc['status'] && (int) $jc['cnt'] > 0 ) {
							$has_applied = true;
						}
					}
				}
				$wd = ! empty( $job_box['watchdog'] ) ? json_decode( (string) $job_box['watchdog'], true ) : null;
				?>
				<div class="brownie-box">
					<h3 style="margin-top:0;"><?php echo esc_html__( 'Job:', 'brownie' ) . ' ' . esc_html( $job_box['label'] ); ?> (<code><?php echo esc_html( $job_box['job_id'] ); ?></code>)</h3>
					<p>
						<strong><?php esc_html_e( 'AI:', 'brownie' ); ?></strong> <?php echo esc_html( $job_box['ai_name'] ); ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Status:', 'brownie' ); ?></strong> <?php echo esc_html( $job_box['status'] ); ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Created:', 'brownie' ); ?></strong> <?php echo brownie_time( (string) $job_box['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Finished:', 'brownie' ); ?></strong> <?php echo brownie_time( (string) ( $job_box['finished_at'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</p>
					<p><strong><?php esc_html_e( 'Counts:', 'brownie' ); ?></strong> <?php echo esc_html( ! empty( $job_counts ) ? implode( ', ', $job_counts ) : '-' ); ?></p>
					<?php if ( is_array( $wd ) ) : ?>
						<?php self::render_watchdog_box( $wd ); ?>
					<?php endif; ?>
					<?php if ( $has_applied ) : ?>
						<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Undo the whole job in reverse order?', 'brownie' ) ); ?>');">
							<?php wp_nonce_field( 'brownie_undo_job_' . $f_job ); ?>
							<input type="hidden" name="brownie_action" value="undo_job" />
							<input type="hidden" name="job_id" value="<?php echo esc_attr( $f_job ); ?>" />
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Undo whole job', 'brownie' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Job', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Tool', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Object', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Field', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Old Value', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'New Value', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'AI', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Time', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Undo', 'brownie' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="11"><?php esc_html_e( 'No log entries found.', 'brownie' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $r ) : ?>
						<?php
						$obj_display = self::format_log_object(
							(string) $r['object_type'],
							(int) $r['object_id'],
							(string) ( $r['object_key'] ?? '' )
						);
						?>
						<tr>
							<td><?php echo esc_html( (string) $r['id'] ); ?></td>
							<td>
								<?php if ( '' !== $r['job_id'] ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $r['job_id'] ) ) ); ?>"><code><?php echo esc_html( $r['job_id'] ); ?></code></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $r['tool'] ); ?></td>
							<td><?php echo esc_html( self::short( $obj_display, 80 ) ); ?></td>
							<td><?php echo esc_html( $r['field'] ); ?></td>
							<td><?php echo esc_html( self::short( (string) $r['old_value'] ) ); ?></td>
							<td><?php echo esc_html( self::short( (string) $r['new_value'] ) ); ?></td>
							<td><?php echo esc_html( $r['ai_name'] ); ?></td>
							<td><?php echo esc_html( $r['status'] ); ?></td>
							<td><?php echo brownie_time( (string) $r['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td>
								<?php if ( 'applied' === $r['status'] && 'undo' !== $r['tool'] && 'cache' !== $r['object_type'] ) : ?>
									<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Undo this change?', 'brownie' ) ); ?>');">
										<?php wp_nonce_field( 'brownie_undo_change_' . (int) $r['id'] ); ?>
										<input type="hidden" name="brownie_action" value="undo_change" />
										<input type="hidden" name="change_id" value="<?php echo esc_attr( (string) $r['id'] ); ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Undo', 'brownie' ); ?></button>
									</form>
								<?php elseif ( 'applied' === $r['status'] && 'cache' === $r['object_type'] ) : ?>
									<span class="description"><?php esc_html_e( 'Not undoable', 'brownie' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $page,
								'total'   => $total_pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	// Safely truncate a string on multibyte boundaries for admin display.
	public static function short( string $val, int $len = 120 ): string {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $val, 'UTF-8' ) > $len ? mb_substr( $val, 0, $len, 'UTF-8' ) . '…' : $val;
		}
		return strlen( $val ) > $len ? wp_html_excerpt( $val, $len, '…' ) : $val;
	}
}

