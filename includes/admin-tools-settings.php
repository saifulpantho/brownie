<?php
// Brownie for WordPress: Admin — tools boxes grid, settings.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 11D: ADMIN — TOOLS BOXES GRID, SETTINGS ===================== */

class Brownie_Admin_Screens_D {

	// Render the Tools page as category boxes with per-box master checkmarks, search/filter, and non-scrolling Try-it panel.
	public static function render_tools_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$can_manage     = current_user_can( 'manage_options' );
		$settings       = brownie_get_settings();
		$guard          = brownie_get_guard();
		$section_order  = array( 'Info', 'SEO', 'Redirects', 'Content', 'Maintenance', 'Reports', 'Jobs', 'Log' );
		$grouped        = array();
		$runnable       = array();
		$all_extensions = Brownie_Registry::get_registered_extensions();

		foreach ( Brownie_Registry::get_tools() as $tool ) {
			$may_run = current_user_can( $tool['capability'] );
			if ( $may_run ) {
				$runnable[ $tool['id'] ] = $tool;
			}
			if ( ! $can_manage && ! $may_run ) {
				continue;
			}
			$grouped[ $tool['section'] ][] = $tool;
		}
		$extra_sections = array_diff( array_keys( $grouped ), $section_order );
		$all_sections   = array_merge( $section_order, $extra_sections );

		$try_id = '';
		if ( isset( $_REQUEST['try'] ) && is_string( $_REQUEST['try'] ) ) {
			$try_id = sanitize_text_field( wp_unslash( $_REQUEST['try'] ) );
		} elseif ( isset( $_REQUEST['tool'] ) && is_string( $_REQUEST['tool'] ) ) {
			$try_id = sanitize_text_field( wp_unslash( $_REQUEST['tool'] ) );
		}
		$posted = Brownie_Admin::handle_try_post( $runnable );
		if ( is_array( $posted ) ) {
			$try_id = $posted['tool'];
		}

		$pending_plugins = 0;
		if ( $can_manage ) {
			foreach ( array_keys( $all_extensions ) as $ext_plugin ) {
				if ( ! Brownie_Registry::is_extension_approved( (string) $ext_plugin ) ) {
					++$pending_plugins;
				}
			}
		}
		$try_tool = ( '' !== $try_id ) ? Brownie_Registry::get_tool( $try_id ) : null;
		// A search text in the URL (?s=) pre-fills the search box and opens matching boxes.
		$search_q = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		?>
		<div class="wrap brownie-wrap">
			<?php Brownie_Admin::render_header( __( 'Tools', 'brownie' ) ); ?>

			<?php if ( $pending_plugins > 0 ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					echo esc_html( sprintf( /* translators: %d: number of plugins */ _n( '%d companion plugin waits for approval.', '%d companion plugins wait for approval.', $pending_plugins, 'brownie' ), $pending_plugins ) );
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>"><?php esc_html_e( 'Review companion plugins', 'brownie' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php if ( is_array( $try_tool ) && isset( $runnable[ $try_id ] ) ) : ?>
				<?php $try_reason = Brownie_Admin::tool_unavailable_reason( $try_id ); ?>
				<?php if ( '' === $try_reason ) : ?>
					<?php Brownie_Admin::render_try_form( $try_tool, ( is_array( $posted ) && $posted['tool'] === $try_id ) ? $posted : array() ); ?>
				<?php else : ?>
					<div class="brownie-try-panel" id="brownie-try-<?php echo esc_attr( $try_id ); ?>">
						<div style="display:flex; align-items:center; justify-content:space-between;">
							<h3 style="margin:0;"><?php echo esc_html( $try_tool['label'] ); ?></h3>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>" class="button button-small"><?php esc_html_e( 'Close Try it', 'brownie' ); ?></a>
						</div>
						<p><?php echo esc_html( sprintf( /* translators: %s: reason */ __( 'This tool cannot be used right now: %s.', 'brownie' ), $try_reason ) ); ?></p>
						<?php if ( is_array( $posted ) && $posted['tool'] === $try_id && is_array( $posted['res'] ) ) : ?>
							<?php Brownie_Admin::render_result_box( $posted['res'], __( 'Tool Output', 'brownie' ) ); ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<form id="brownie-tool-switches" method="post">
					<?php wp_nonce_field( 'brownie_save_tools' ); ?>
					<input type="hidden" name="brownie_action" value="save_tools" />
				</form>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<span class="brownie-presets-label"><?php esc_html_e( 'Quick presets (they only change the switches below; press Save to keep them)', 'brownie' ); ?></span>
				<div class="brownie-presets" role="group" aria-label="<?php esc_attr_e( 'Presets', 'brownie' ); ?>">
					<button type="button" class="button" data-brownie-preset="read"><?php esc_html_e( 'Read-only', 'brownie' ); ?></button>
					<button type="button" class="button" data-brownie-preset="seo"><?php esc_html_e( 'SEO only', 'brownie' ); ?></button>
					<button type="button" class="button" data-brownie-preset="all"><?php esc_html_e( 'Everything', 'brownie' ); ?></button>
				</div>
			<?php endif; ?>

			<div class="brownie-tool-toolbar">
				<input type="search" id="brownie-tool-search" value="<?php echo esc_attr( $search_q ); ?>" placeholder="<?php esc_attr_e( 'Filter tools by name or description...', 'brownie' ); ?>" style="min-width:240px;" />
				<div class="brownie-tool-pills">
					<button type="button" class="button brownie-tool-pill is-active" data-filter="all"><?php esc_html_e( 'All', 'brownie' ); ?></button>
					<button type="button" class="button brownie-tool-pill" data-filter="on"><?php esc_html_e( 'On', 'brownie' ); ?></button>
					<button type="button" class="button brownie-tool-pill" data-filter="off"><?php esc_html_e( 'Off', 'brownie' ); ?></button>
					<button type="button" class="button brownie-tool-pill" data-filter="read"><?php esc_html_e( 'Read', 'brownie' ); ?></button>
					<button type="button" class="button brownie-tool-pill" data-filter="write"><?php esc_html_e( 'Write', 'brownie' ); ?></button>
					<button type="button" class="button brownie-tool-pill" data-filter="ext"><?php esc_html_e( 'Extensions', 'brownie' ); ?></button>
				</div>
				<?php if ( $can_manage ) : ?>
					<div style="margin-left:auto; display:flex; gap:6px; flex-wrap:wrap;">
						<button type="button" class="button" id="brownie-enable-visible"><?php esc_html_e( 'Check all visible', 'brownie' ); ?></button>
						<button type="button" class="button" id="brownie-disable-visible"><?php esc_html_e( 'Uncheck all visible', 'brownie' ); ?></button>
						<button type="submit" form="brownie-tool-switches" class="button button-primary"><?php esc_html_e( 'Save Tool Switches', 'brownie' ); ?></button>
					</div>
				<?php endif; ?>
			</div>

			<div class="brownie-tool-grid" id="brownie-tool-grid">
			<?php foreach ( $all_sections as $section ) : ?>
				<?php if ( empty( $grouped[ $section ] ) ) { continue; } ?>
				<?php
				$box_tools = $grouped[ $section ];
				$box_on    = 0;
				$box_ext   = false;
				foreach ( $box_tools as $bt ) {
					// A tool switched off by the guard counts as OFF even if its checkbox is ticked.
					if ( ! empty( $settings['tools'][ $bt['id'] ] ) && empty( $guard['disabled'][ $bt['id'] ] ) ) {
						++$box_on;
					}
					if ( ! empty( $bt['external'] ) ) {
						$box_ext = true;
					}
				}
				?>
				<?php
				// Open the box that holds the searched tool or the Try it target (the script also restores boxes the user opened).
				$force_open = false;
				foreach ( $box_tools as $bt ) {
					if ( ( '' !== $try_id && $bt['id'] === $try_id ) || ( '' !== $search_q && false !== strpos( strtolower( $bt['id'] . ' ' . $bt['label'] . ' ' . $bt['description'] ), strtolower( $search_q ) ) ) ) {
						$force_open = true;
					}
				}
				$box_key = sanitize_key( $section );
				?>
				<details class="brownie-fold brownie-tool-box" data-box="<?php echo esc_attr( $box_key ); ?>" data-box-section="<?php echo esc_attr( strtolower( $section ) ); ?>"<?php echo $force_open ? ' open data-forced="1"' : ''; ?>>
					<summary class="brownie-tool-box-head">
						<span><?php echo esc_html( $section ); ?></span>
						<?php if ( $box_ext ) : ?>
							<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Extension', 'brownie' ); ?></span>
						<?php endif; ?>
						<span class="brownie-tool-box-count"><?php echo esc_html( sprintf( /* translators: 1: tools on, 2: tools total */ __( '%1$d of %2$d on', 'brownie' ), $box_on, count( $box_tools ) ) ); ?></span>
						<?php if ( $can_manage ) : ?>
							<?php /* translators: %s: box name */ $master_label = sprintf( __( 'Turn all %s tools on or off', 'brownie' ), $section ); ?>
							<input type="checkbox" class="brownie-switch brownie-box-master" role="switch" aria-checked="false" data-label="<?php echo esc_attr( $master_label ); ?>" aria-label="<?php echo esc_attr( $master_label ); ?>" title="<?php esc_attr_e( 'Toggle all tools in this box', 'brownie' ); ?>" />
						<?php endif; ?>
					</summary>
					<div class="brownie-tool-list">
					<?php foreach ( $box_tools as $tool ) : ?>
						<?php
						$tid        = (string) $tool['id'];
						$enabled    = ! empty( $settings['tools'][ $tid ] );
						$guard_info = $guard['disabled'][ $tid ] ?? null;
						$reason     = Brownie_Admin::tool_unavailable_reason( $tid );
						$may_run    = isset( $runnable[ $tid ] );
						$is_ext     = ! empty( $tool['external'] );
						$try_url    = add_query_arg(
							array(
								'page' => 'brownie-tools',
								'try'  => $tid,
							),
							admin_url( 'admin.php' )
						) . '#brownie-try-' . rawurlencode( $tid );
						$search_hay = strtolower( $tid . ' ' . $tool['label'] . ' ' . $tool['description'] . ' ' . $section );
						?>
						<div class="brownie-tool-row<?php echo '' !== $reason ? ' is-unavailable' : ''; ?><?php echo ( $try_id === $tid ) ? ' is-active-try' : ''; ?>"
							id="brownie-tool-<?php echo esc_attr( $tid ); ?>"
							data-kind="<?php echo esc_attr( $tool['kind'] ); ?>"
							data-box="<?php echo esc_attr( $box_key ); ?>"
							data-enabled="<?php echo $enabled ? '1' : '0'; ?>"
							<?php echo is_array( $guard_info ) ? 'data-guard="1"' : ''; ?>
							data-ext="<?php echo $is_ext ? '1' : '0'; ?>"
							data-search="<?php echo esc_attr( $search_hay ); ?>">
							<div style="padding-top:2px;">
								<?php if ( $can_manage ) : ?>
									<input type="checkbox" class="brownie-switch brownie-tool-cb" role="switch" aria-label="<?php echo esc_attr( $tool['label'] ); ?>" form="brownie-tool-switches" name="tools[<?php echo esc_attr( $tid ); ?>]" value="1" data-orig="<?php echo $enabled ? '1' : '0'; ?>" <?php checked( $enabled ); ?> />
								<?php else : ?>
									<span class="brownie-badge <?php echo $enabled ? 'brownie-badge-ok' : 'brownie-badge-paused'; ?>"><?php echo $enabled ? esc_html__( 'On', 'brownie' ) : esc_html__( 'Off', 'brownie' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="brownie-tool-row-main">
								<div class="brownie-tool-row-title">
									<strong><?php echo esc_html( $tool['label'] ); ?></strong>
									<code style="font-size:11px;"><?php echo esc_html( $tid ); ?></code>
									<span class="brownie-badge <?php echo 'read' === $tool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>">
										<?php echo esc_html( $tool['kind'] ); ?>
									</span>
									<?php if ( is_array( $guard_info ) ) : ?>
										<span class="brownie-dot-red" title="<?php echo esc_attr( ( $guard_info['reason'] ?? '' ) . ': ' . ( $guard_info['message'] ?? '' ) ); ?>"></span>
									<?php endif; ?>
									<?php if ( '' !== $reason ) : ?>
										<span class="description" style="font-size:11px;"><?php echo esc_html( $reason ); ?></span>
									<?php endif; ?>
								</div>
								<?php
								// Short first line always shows; the full text folds out under "More".
								$desc_full  = trim( (string) $tool['description'] );
								$desc_parts = preg_split( '/(?<=[.!?])\s+|\R/', $desc_full, 2 );
								$desc_short = (string) $desc_parts[0];
								$desc_more  = isset( $desc_parts[1] ) && '' !== trim( $desc_parts[1] );
								?>
								<div class="brownie-tool-row-desc"><?php echo esc_html( $desc_short ); ?></div>
								<?php if ( $desc_more ) : ?>
									<details class="brownie-fold brownie-more"><summary><?php esc_html_e( 'More', 'brownie' ); ?></summary><div><?php echo esc_html( $desc_full ); ?></div></details>
								<?php endif; ?>
							</div>
							<div class="brownie-tool-row-actions">
								<?php if ( is_array( $guard_info ) && $can_manage ) : ?>
									<button type="submit" form="brownie-enable-<?php echo esc_attr( $tid ); ?>" class="button button-small"><?php esc_html_e( 'Turn on', 'brownie' ); ?></button>
								<?php endif; ?>
								<?php if ( $may_run ) : ?>
									<?php if ( '' === $reason ) : ?>
										<a href="<?php echo esc_url( $try_url ); ?>" class="button button-small brownie-try-link"><?php esc_html_e( 'Try it', 'brownie' ); ?></a>
									<?php else : ?>
										<span class="button button-small disabled" aria-disabled="true" title="<?php echo esc_attr( $reason ); ?>"><?php esc_html_e( 'Try it', 'brownie' ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
					</div>
				</details>
			<?php endforeach; ?>
			</div>

			<?php if ( $can_manage ) : ?>
				<div class="brownie-sticky-save">
					<button type="submit" form="brownie-tool-switches" class="button button-primary button-large"><?php esc_html_e( 'Save Tool Switches', 'brownie' ); ?></button>
					<span id="brownie-unsaved-note" class="description"></span>
				</div>
				<?php foreach ( $guard['disabled'] as $tid => $info ) : ?>
					<form id="brownie-enable-<?php echo esc_attr( $tid ); ?>" method="post" style="display:none;">
						<?php wp_nonce_field( 'brownie_enable_tool_' . $tid ); ?>
						<input type="hidden" name="brownie_action" value="enable_tool" />
						<input type="hidden" name="tool_id" value="<?php echo esc_attr( $tid ); ?>" />
					</form>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// Render the Settings tabbed screen.
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		Brownie_Admin::render_tabbed_page(
			__( 'Settings', 'brownie' ),
			'brownie-settings',
			array(
				'general'  => __( 'General', 'brownie' ),
				'safety'   => __( 'Safety limits', 'brownie' ),
				'advanced' => __( 'Advanced', 'brownie' ),
			),
			'general',
			array(
				'general'  => array( __CLASS__, 'render_settings_general_tab' ),
				'safety'   => array( __CLASS__, 'render_settings_safety_tab' ),
				'advanced' => array( __CLASS__, 'render_settings_advanced_tab' ),
			)
		);
	}

	// Open a Settings tab form with nonce and settings_group identifier.
	private static function settings_form_open( string $group ): void {
		?>
		<form method="post">
			<?php wp_nonce_field( 'brownie_save_settings' ); ?>
			<input type="hidden" name="brownie_action" value="save_settings" />
			<input type="hidden" name="settings_group" value="<?php echo esc_attr( $group ); ?>" />
		<?php
	}

	// Render the Settings -> General tab.
	public static function render_settings_general_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings    = brownie_get_settings();
		$admin_email = get_option( 'admin_email' );
		?>
		<div class="brownie-tab-body">
			<?php self::settings_form_open( 'general' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="brownie_alert_email"><?php esc_html_e( 'Alert email', 'brownie' ); ?></label></th>
						<td>
							<input type="email" id="brownie_alert_email" name="alert_email" class="regular-text" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" placeholder="<?php echo esc_attr( $admin_email ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave empty to use the site admin email.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto cache purge', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="auto_purge" value="1" <?php checked( $settings['auto_purge'] ); ?> />
								<?php esc_html_e( 'Clear the page cache for pages Brownie changes', 'brownie' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( '404 logging', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="log_404" value="1" <?php checked( $settings['log_404'] ); ?> />
								<?php esc_html_e( 'Log 404 errors with Brownie', 'brownie' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turn on when Rank Math 404 Monitor is not used.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Editor access', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="editors_php_errors" value="1" <?php checked( $settings['editors_php_errors'] ); ?> />
								<?php esc_html_e( 'Allow editors to read PHP errors', 'brownie' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	// Render the Settings -> Safety limits tab with live speed meter.
	public static function render_settings_safety_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = brownie_get_settings();
		$usage    = Brownie_Core::get_rate_usage();
		?>
		<div class="brownie-tab-body">
			<div class="brownie-card" style="max-width:360px; margin-bottom:14px;">
				<h3><?php esc_html_e( 'Speed meter', 'brownie' ); ?></h3>
				<p>
					<strong><?php esc_html_e( 'Changes this minute:', 'brownie' ); ?></strong>
					<?php echo esc_html( $usage['minute'] . ' / ' . $settings['rate_per_minute'] ); ?><br />
					<strong><?php esc_html_e( 'Changes this hour:', 'brownie' ); ?></strong>
					<?php echo esc_html( $usage['hour'] . ' / ' . $settings['rate_per_hour'] ); ?>
				</p>
			</div>
			<?php self::settings_form_open( 'safety' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="brownie_rate_min"><?php esc_html_e( 'Changes per minute', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_rate_min" name="rate_per_minute" min="1" max="1000" value="<?php echo esc_attr( (string) $settings['rate_per_minute'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="brownie_rate_hour"><?php esc_html_e( 'Changes per hour', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_rate_hour" name="rate_per_hour" min="1" max="50000" value="<?php echo esc_attr( (string) $settings['rate_per_hour'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="brownie_retention"><?php esc_html_e( 'Log retention days', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_retention" name="retention_days" min="1" max="3650" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" /></td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	// Render the Settings -> Advanced tab with proxy header selection, environment info, and self-test.
	public static function render_settings_advanced_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = brownie_get_settings();
		$seo       = Brownie_Adapters::detect_seo_plugin();
		$redirects = Brownie_Adapters::redirects_available();
		$abilities = function_exists( 'wp_register_ability' );
		$selftest  = Brownie_Admin::get_selftest();
		?>
		<div class="brownie-tab-body">
			<?php self::settings_form_open( 'advanced' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="brownie_proxy_header"><?php esc_html_e( 'Trusted proxy header', 'brownie' ); ?></label></th>
						<td>
							<select id="brownie_proxy_header" name="trusted_proxy_header">
								<option value="none" <?php selected( $settings['trusted_proxy_header'], 'none' ); ?>><?php esc_html_e( 'None', 'brownie' ); ?></option>
								<option value="x_forwarded_for" <?php selected( $settings['trusted_proxy_header'], 'x_forwarded_for' ); ?>>X-Forwarded-For</option>
								<option value="cf_connecting_ip" <?php selected( $settings['trusted_proxy_header'], 'cf_connecting_ip' ); ?>>CF-Connecting-IP</option>
							</select>
							<p class="description"><?php esc_html_e( 'Only choose a header when your hosting proxy sets it and direct visitors cannot spoof it.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall cleanup', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="remove_data_on_uninstall" value="1" <?php checked( $settings['remove_data_on_uninstall'] ); ?> />
								<?php esc_html_e( 'Remove all Brownie data when the plugin is deleted', 'brownie' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Environment', 'brownie' ); ?></h3>
				<p>
					<strong><?php esc_html_e( 'Version:', 'brownie' ); ?></strong> <?php echo esc_html( BROWNIE_VERSION ); ?><br />
					<strong><?php esc_html_e( 'SEO plugin:', 'brownie' ); ?></strong> <?php echo esc_html( $seo ); ?><br />
					<strong><?php esc_html_e( 'Redirects:', 'brownie' ); ?></strong> <?php echo $redirects ? esc_html__( 'Yes (Rank Math)', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?><br />
					<strong><?php esc_html_e( 'Native MCP Endpoint:', 'brownie' ); ?></strong> <code><?php echo esc_html( rest_url( 'brownie/v1/mcp' ) ); ?></code><br />
					<strong><?php esc_html_e( 'Abilities API / MCP:', 'brownie' ); ?></strong> <?php echo $abilities ? esc_html__( 'Yes', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?>
				</p>
			</div>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Self-Test', 'brownie' ); ?></h3>
				<p><?php esc_html_e( 'Runs ping, site-profile, seo-list, seo-update dry run and watchdog loopback.', 'brownie' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'brownie_selftest' ); ?>
					<input type="hidden" name="brownie_action" value="run_selftest" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Run self-test', 'brownie' ); ?></button>
				</form>
			</div>

			<?php if ( null !== $selftest ) : ?>
				<h3><?php esc_html_e( 'Self-Test Results', 'brownie' ); ?></h3>
				<table class="widefat striped" style="max-width:780px; margin-bottom:20px;">
					<thead><tr><th><?php esc_html_e( 'Step', 'brownie' ); ?></th><th><?php esc_html_e( 'Result', 'brownie' ); ?></th><th><?php esc_html_e( 'Details', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $selftest as $row ) : ?>
						<tr>
							<td><code><?php echo esc_html( $row['step'] ); ?></code></td>
							<td><?php echo $row['ok'] ? '<span class="brownie-badge brownie-badge-ok">' . esc_html__( 'PASS', 'brownie' ) . '</span>' : '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'FAIL', 'brownie' ) . '</span>'; ?></td>
							<td><?php echo esc_html( $row['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	// Render the Connections -> Companion plugins tab.
	public static function render_plugins_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$extensions = Brownie_Registry::get_registered_extensions();
		$locked     = Brownie_Registry::is_allowlist_locked();
		$approved   = Brownie_Registry::get_approved_plugins();
		?>
		<div class="brownie-tab-body">
			<div class="brownie-box" id="brownie-approved-plugins" style="margin-top:14px;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Approved Plugins', 'brownie' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Companion plugins must be explicitly approved here before Brownie exposes their tools to AI assistants, REST, MCP, Undo, or Watchdog. Check the tool list before approving. After approval every tool starts OFF in Brownie -> Tools.', 'brownie' ); ?>
				</p>
				<?php if ( $locked ) : ?>
					<div class="notice notice-info inline">
						<p><?php esc_html_e( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php. Approvals cannot be modified from the admin UI while this constant is defined.', 'brownie' ); ?></p>
					</div>
				<?php endif; ?>
				<?php
				$revoke_confirm = get_transient( 'brownie_revoke_confirm_' . get_current_user_id() );
				if ( ! $locked && is_array( $revoke_confirm ) && ! empty( $revoke_confirm['plugin'] ) && in_array( (string) $revoke_confirm['plugin'], $approved, true ) ) :
					$rc_plugin = (string) $revoke_confirm['plugin'];
					?>
					<div class="notice notice-warning inline">
						<p>
							<?php
							printf(
								/* translators: 1: plugin basename, 2: number of changes */
								esc_html__( '"%1$s" still has %2$d change(s) that can be undone. Revoking means Brownie can no longer undo them or check them with the Watchdog.', 'brownie' ),
								esc_html( $rc_plugin ),
								(int) $revoke_confirm['count']
							);
							?>
						</p>
						<form method="post" style="margin:0 0 10px;">
							<?php wp_nonce_field( 'brownie_revoke_ext_' . $rc_plugin ); ?>
							<input type="hidden" name="brownie_action" value="revoke_extension" />
							<input type="hidden" name="plugin" value="<?php echo esc_attr( $rc_plugin ); ?>" />
							<input type="hidden" name="confirm_revoke" value="1" />
							<button type="submit" class="button"><?php esc_html_e( 'Revoke anyway', 'brownie' ); ?></button>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( empty( $extensions ) && empty( $approved ) ) : ?>
					<p><?php esc_html_e( 'No companion plugins have registered extensions with Brownie.', 'brownie' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plugin', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Plugin Path', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Tools', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Action', 'brownie' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $extensions as $plugin => $ext ) : ?>
							<?php
							$is_approved = in_array( $plugin, $approved, true );
							$tool_count  = isset( $ext['tools'] ) && is_array( $ext['tools'] ) ? count( $ext['tools'] ) : 0;
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $ext['name'] ); ?></strong>
									<?php if ( ! empty( $ext['description'] ) ) : ?>
										<br /><span class="description"><?php echo esc_html( (string) $ext['description'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><code><?php echo esc_html( $plugin ); ?></code></td>
								<td>
									<?php if ( 0 === $tool_count ) : ?>
										0
									<?php else : ?>
										<details>
											<summary><?php echo esc_html( (string) $tool_count ); ?></summary>
											<ul style="margin:6px 0 0 0;">
												<?php foreach ( $ext['tools'] as $etid => $etool ) : ?>
													<li>
														<code><?php echo esc_html( (string) $etid ); ?></code>
														<span class="brownie-badge <?php echo 'read' === $etool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>"><?php echo esc_html( (string) $etool['kind'] ); ?></span>
														<?php if ( 'write' === $etool['kind'] && empty( $etool['supports_dry_run'] ) ) : ?>
															<span class="description"><?php esc_html_e( '(no preview)', 'brownie' ); ?></span>
														<?php endif; ?>
														<br /><span class="description"><?php echo esc_html( (string) $etool['label'] ); ?> &middot; <?php echo esc_html( (string) $etool['capability'] ); ?></span>
													</li>
												<?php endforeach; ?>
											</ul>
										</details>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $locked ) : ?>
										<?php if ( $is_approved ) : ?>
											<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Approved', 'brownie' ); ?></span>
										<?php endif; ?>
										<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php elseif ( $is_approved ) : ?>
										<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Approved', 'brownie' ); ?></span>
									<?php else : ?>
										<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Pending Approval', 'brownie' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $locked ) : ?>
										<span class="description"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php elseif ( $is_approved ) : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_revoke_ext_' . $plugin ); ?>
											<input type="hidden" name="brownie_action" value="revoke_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( $plugin ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
										</form>
									<?php else : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_approve_ext_' . $plugin ); ?>
											<input type="hidden" name="brownie_action" value="approve_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( $plugin ); ?>" />
											<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Approve', 'brownie' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( array_diff( $approved, array_keys( $extensions ) ) as $inactive_plugin ) : ?>
							<tr>
								<td><em><?php esc_html_e( 'Unknown (not active)', 'brownie' ); ?></em></td>
								<td><code><?php echo esc_html( (string) $inactive_plugin ); ?></code></td>
								<td>&mdash;</td>
								<td><span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Approved, not active', 'brownie' ); ?></span></td>
								<td>
									<?php if ( $locked ) : ?>
										<span class="description"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php else : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_revoke_ext_' . $inactive_plugin ); ?>
											<input type="hidden" name="brownie_action" value="revoke_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( (string) $inactive_plugin ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}

