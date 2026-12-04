<?php
// Brownie for WordPress: Admin — health, reports, business info, connections.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 11C: ADMIN — HEALTH, REPORTS, BUSINESS INFO, CONNECTIONS ===================== */

class Brownie_Admin_Screens_C {

	// Render the SEO & Health -> Health checks tab.
	public static function render_health_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}

		$checks = array(
			'site-profile'         => array( 'label' => __( 'Site Profile', 'brownie' ), 'args' => array() ),
			'health-report'        => array( 'label' => __( 'Health Report', 'brownie' ), 'args' => array() ),
			'security-check'       => array( 'label' => __( 'Security Check', 'brownie' ), 'args' => array() ),
			'php-errors'           => array( 'label' => __( 'PHP Errors', 'brownie' ), 'args' => array( 'limit' => 20, 'types' => 'all' ) ),
			'sitemap-robots-check' => array( 'label' => __( 'Sitemap & Robots', 'brownie' ), 'args' => array() ),
			'broken-links'         => array( 'label' => __( 'Broken Links', 'brownie' ), 'args' => array( 'page' => 1, 'per_page' => 20 ) ),
			'orphan-pages'         => array( 'label' => __( 'Orphan Pages', 'brownie' ), 'args' => array( 'refresh' => true ) ),
		);

		if ( isset( $_POST['brownie_run_health_check'] ) ) {
			$cid = sanitize_key( wp_unslash( $_POST['brownie_run_health_check'] ) );
			if ( isset( $checks[ $cid ] ) ) {
				check_admin_referer( 'brownie_health_' . $cid );
				$args = $checks[ $cid ]['args'];
				if ( 'broken-links' === $cid && ! empty( $_POST['include_external'] ) ) {
					$args['include_external'] = true;
				}
				$res = Brownie_Core::run_tool( $cid, $args, Brownie_Admin::manual_context() );
				set_transient(
					'brownie_health_cache_' . $cid,
					array(
						'time'   => gmdate( 'Y-m-d H:i:s' ),
						'result' => $res,
					),
					HOUR_IN_SECONDS
				);
			}
		}
		?>
		<div class="brownie-tab-body">
			<div class="brownie-cards">
			<?php foreach ( $checks as $cid => $meta ) : ?>
				<?php
				$tool = Brownie_Registry::get_tool( $cid );
				if ( ! $tool || ! current_user_can( $tool['capability'] ) ) {
					continue;
				}
				$avail = Brownie_Registry::check_availability( $cid );
				?>
				<div class="brownie-card">
					<h3><?php echo esc_html( $meta['label'] ); ?></h3>
					<p class="description"><?php echo esc_html( $tool['description'] ); ?></p>
					<?php if ( ! $avail['available'] ) : ?>
						<p><span class="brownie-badge brownie-badge-off"><?php echo esc_html( $avail['message'] ); ?></span></p>
					<?php else : ?>
						<form method="post" style="margin-top:8px;">
							<?php wp_nonce_field( 'brownie_health_' . $cid ); ?>
							<?php if ( 'broken-links' === $cid ) : ?>
								<label style="display:block; margin-bottom:6px;">
									<input type="checkbox" name="include_external" value="1" />
									<?php esc_html_e( 'Include external links', 'brownie' ); ?>
								</label>
							<?php endif; ?>
							<button type="submit" name="brownie_run_health_check" value="<?php echo esc_attr( $cid ); ?>" class="button button-primary">
								<?php esc_html_e( 'Run check', 'brownie' ); ?>
							</button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			</div>

			<?php foreach ( $checks as $cid => $meta ) : ?>
				<?php
				$tool = Brownie_Registry::get_tool( $cid );
				if ( ! $tool || ! current_user_can( $tool['capability'] ) ) {
					continue;
				}
				$cached = get_transient( 'brownie_health_cache_' . $cid );
				if ( ! is_array( $cached ) || empty( $cached['result'] ) ) {
					continue;
				}
				$res  = $cached['result'];
				$time = (string) ( $cached['time'] ?? '' );
				?>
				<div class="brownie-box">
					<h3 style="margin-top:0;">
						<?php echo esc_html( $meta['label'] ); ?>
						<small style="font-weight:normal; color:#646970;">(<?php echo brownie_time( $time ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>)</small>
					</h3>
					<?php self::render_health_result( $cid, $res ); ?>
					<details style="margin-top:8px;"><summary style="cursor:pointer;"><?php esc_html_e( 'Raw JSON', 'brownie' ); ?></summary>
						<pre class="brownie-pre"><?php echo esc_html( (string) wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
					</details>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	// Render formatted health output for a specific diagnostic check.
	private static function render_health_result( string $cid, array $res ): void {
		if ( empty( $res['ok'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $res['error']['message'] ?? '' ) . '</p></div>';
			return;
		}
		$d = $res['data'];

		if ( 'security-check' === $cid ) {
			$flags = (array) ( $d['flags'] ?? array() );
			if ( empty( $flags ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No security flags found.', 'brownie' ) . '</span></p>';
				return;
			}
			echo '<table class="widefat striped"><thead><tr><th>Severity</th><th>Issue</th><th>Details</th><th>Fix</th></tr></thead><tbody>';
			foreach ( $flags as $f ) {
				$sev   = (string) ( $f['severity'] ?? 'low' );
				$badge = 'high' === $sev ? 'brownie-badge-off' : ( 'medium' === $sev ? 'brownie-badge-warn' : 'brownie-badge-paused' );
				echo '<tr><td><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( strtoupper( $sev ) ) . '</span></td>';
				echo '<td><strong>' . esc_html( $f['title'] ?? '' ) . '</strong></td>';
				echo '<td><code>' . esc_html( $f['details'] ?? '' ) . '</code></td>';
				echo '<td>' . esc_html( $f['fix'] ?? '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			return;
		}

		if ( 'health-report' === $cid ) {
			$issues = (array) ( $d['site_health_issues'] ?? array() );
			echo '<p><strong>WP:</strong> ' . esc_html( (string) ( $d['wp_version'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>PHP:</strong> ' . esc_html( (string) ( $d['php_version'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>Active plugins:</strong> ' . esc_html( (string) ( $d['plugins_active'] ?? 0 ) ) . '</p>';
			if ( empty( $issues ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No direct Site Health issues.', 'brownie' ) . '</span></p>';
			} else {
				echo '<ul>';
				foreach ( $issues as $iss ) {
					$badge = ( 'critical' === ( $iss['status'] ?? '' ) ) ? 'brownie-badge-off' : 'brownie-badge-warn';
					echo '<li style="margin-bottom:4px;"><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( (string) ( $iss['status'] ?? '' ) ) . '</span> ' . esc_html( (string) ( $iss['label'] ?? '' ) ) . '</li>';
				}
				echo '</ul>';
			}
			return;
		}

		if ( 'php-errors' === $cid ) {
			if ( empty( $d['found'] ) ) {
				echo '<p class="description">' . esc_html( (string) ( $d['hint'] ?? __( 'No error log found.', 'brownie' ) ) ) . '</p>';
				return;
			}
			$entries = (array) ( $d['entries'] ?? array() );
			if ( empty( $entries ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No PHP errors in recent log.', 'brownie' ) . '</span></p>';
				return;
			}
			echo '<table class="widefat striped"><thead><tr><th>Type</th><th>Count</th><th>Last Seen</th><th>Message</th></tr></thead><tbody>';
			foreach ( $entries as $e ) {
				$badge = ( 'fatal' === ( $e['type'] ?? '' ) ) ? 'brownie-badge-off' : ( 'warning' === ( $e['type'] ?? '' ) ? 'brownie-badge-warn' : 'brownie-badge-paused' );
				echo '<tr><td><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( (string) ( $e['type'] ?? '' ) ) . '</span></td>';
				echo '<td>' . esc_html( (string) ( $e['count'] ?? 1 ) ) . '</td>';
				echo '<td>' . brownie_time( (string) ( $e['last_seen'] ?? '' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td><code>' . esc_html( (string) ( $e['message'] ?? '' ) ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
			return;
		}

		if ( 'sitemap-robots-check' === $cid ) {
			echo '<p>';
			if ( ! empty( $d['search_engines_blocked'] ) ) {
				echo '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'Search engines discouraged (blog_public=0)', 'brownie' ) . '</span> ';
			}
			if ( ! empty( $d['disallow_all'] ) ) {
				echo '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'robots.txt has Disallow: /', 'brownie' ) . '</span> ';
			}
			if ( empty( $d['search_engines_blocked'] ) && empty( $d['disallow_all'] ) ) {
				echo '<span class="brownie-badge brownie-badge-ok">' . esc_html__( 'Indexing allowed', 'brownie' ) . '</span>';
			}
			echo '</p>';
			echo '<p><strong>robots.txt:</strong> HTTP ' . esc_html( (string) ( $d['robots']['http_code'] ?? 0 ) ) . ' (' . esc_html( (string) ( $d['robots']['size'] ?? 0 ) ) . ' bytes)</p>';
			echo '<p><strong>Sitemap (' . esc_html( (string) ( $d['sitemap']['source'] ?? '' ) ) . '):</strong> HTTP ' . esc_html( (string) ( $d['sitemap']['http_code'] ?? 0 ) ) . ', ' . esc_html( (string) ( $d['sitemap']['sitemap_count'] ?? 0 ) ) . ' sitemaps, ' . esc_html( (string) ( $d['sitemap']['url_count'] ?? 0 ) ) . ' URLs</p>';
			return;
		}

		Brownie_Admin::render_result_box( $res );
	}

	// Render the Activity log -> Reports tab with cached snapshot refresh option.
	public static function render_reports_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$tz      = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$def     = ( new DateTimeImmutable( 'first day of last month', $tz ) )->format( 'Y-m' );
		$month   = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : $def;
		$refresh = ! empty( $_GET['refresh_snapshot'] );

		$res     = Brownie_Core::run_tool(
			'report-data',
			array(
				'month'   => $month,
				'refresh' => $refresh,
			),
			Brownie_Admin::manual_context()
		);
		$csv_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'brownie_export_csv',
					'month'  => $month,
				),
				admin_url( 'admin-post.php' )
			),
			'brownie_export_csv'
		);
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box brownie-no-print" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="brownie-log" />
				<input type="hidden" name="tab" value="reports" />
				<label for="br_month"><strong><?php esc_html_e( 'Month:', 'brownie' ); ?></strong></label>
				<input type="month" id="br_month" name="month" value="<?php echo esc_attr( $month ); ?>" />
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Load Report', 'brownie' ); ?></button>
				<button type="submit" name="refresh_snapshot" value="1" class="button"><?php esc_html_e( 'Refresh Snapshot', 'brownie' ); ?></button>
				<button type="button" class="button" onclick="window.print();"><?php esc_html_e( 'Print', 'brownie' ); ?></button>
				<a class="button button-secondary" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download CSV', 'brownie' ); ?></a>
			</form>

			<?php if ( empty( $res['ok'] ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $res['error']['message'] ?? '' ); ?></p></div>
			<?php else : ?>
				<?php
				$d = $res['data'];
				// Remember that a report was opened once (the Home checklist reads this flag).
				if ( ! get_option( 'brownie_first_report_seen' ) ) {
					update_option( 'brownie_first_report_seen', 1, false );
				}
				?>
				<div class="brownie-box">
					<h2 style="margin-top:0;"><?php echo esc_html( sprintf( __( 'Site Report — %s', 'brownie' ), $d['month'] ) ); ?></h2>
					<div class="brownie-cards">
						<div class="brownie-card"><h3><?php esc_html_e( 'Activity', 'brownie' ); ?></h3>
							<p>
								<strong><?php esc_html_e( 'Pages touched:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['pages_touched_cnt'] ); ?><br />
								<strong><?php esc_html_e( 'SEO fields filled:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['seo_fields_filled'] ); ?><br />
								<strong><?php esc_html_e( 'Alt texts added:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['alts_added'] ); ?><br />
								<strong><?php esc_html_e( 'Redirects created / switched:', 'brownie' ); ?></strong> <?php echo esc_html( $d['redirects_created'] . ' / ' . $d['redirects_switched'] ); ?><br />
								<strong><?php esc_html_e( 'Undos:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['undos'] ); ?>
							</p>
						</div>
						<div class="brownie-card"><h3><?php esc_html_e( 'Current Snapshot', 'brownie' ); ?></h3>
							<p>
								<strong><?php esc_html_e( 'Site Health issues:', 'brownie' ); ?></strong> <?php echo esc_html( (string) ( $d['snapshot']['site_health_issues'] ?? 0 ) ); ?><br />
								<strong><?php esc_html_e( 'Images missing alt:', 'brownie' ); ?></strong> <?php echo esc_html( (string) ( $d['snapshot']['images_missing_alt'] ?? 0 ) ); ?><br />
								<?php foreach ( (array) ( $d['snapshot']['seo_issues_by_type'] ?? array() ) as $pt => $cnt ) : ?>
									<strong><?php echo esc_html( ucfirst( $pt ) . ' SEO issues:' ); ?></strong> <?php echo esc_html( (string) $cnt ); ?><br />
								<?php endforeach; ?>
								<?php if ( ! empty( $d['snapshot']['cached_at'] ) ) : ?>
									<small class="description"><?php esc_html_e( 'Snapshot updated:', 'brownie' ); ?> <?php echo brownie_time( (string) $d['snapshot']['cached_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></small>
								<?php endif; ?>
							</p>
						</div>
					</div>

					<h3><?php esc_html_e( 'Changes by Tool & Status', 'brownie' ); ?></h3>
					<table class="widefat striped" style="max-width:600px;">
						<thead><tr><th><?php esc_html_e( 'Tool', 'brownie' ); ?></th><th><?php esc_html_e( 'Status', 'brownie' ); ?></th><th><?php esc_html_e( 'Count', 'brownie' ); ?></th></tr></thead>
						<tbody>
						<?php if ( empty( $d['changes_by_tool'] ) ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'No activity in this month.', 'brownie' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $d['changes_by_tool'] as $row ) : ?>
								<tr><td><code><?php echo esc_html( $row['tool'] ); ?></code></td><td><?php echo esc_html( $row['status'] ); ?></td><td><?php echo esc_html( (string) $row['cnt'] ); ?></td></tr>
							<?php endforeach; ?>
						<?php endif; ?>
						</tbody>
					</table>

					<?php if ( ! empty( $d['jobs'] ) ) : ?>
						<h3><?php esc_html_e( 'Jobs', 'brownie' ); ?></h3>
						<table class="widefat striped">
							<thead><tr><th>Job</th><th>Label</th><th>AI</th><th>Status</th><th>Changes</th><th>Watchdog</th><th>Created</th></tr></thead>
							<tbody>
							<?php foreach ( $d['jobs'] as $j ) : ?>
								<tr>
									<td><code><?php echo esc_html( $j['job_id'] ); ?></code></td>
									<td><?php echo esc_html( $j['label'] ); ?></td>
									<td><?php echo esc_html( $j['ai_name'] ); ?></td>
									<td><?php echo esc_html( $j['status'] ); ?></td>
									<td><?php echo esc_html( (string) $j['change_count'] ); ?></td>
									<td><?php echo esc_html( $j['watchdog'] ); ?></td>
									<td><?php echo brownie_time( (string) $j['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>

					<?php if ( ! empty( $d['incidents'] ) ) : ?>
						<h3><?php esc_html_e( 'Incidents', 'brownie' ); ?></h3>
						<ul>
						<?php foreach ( $d['incidents'] as $inc ) : ?>
							<li><?php echo brownie_time( (string) $inc['time'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> — <strong><?php echo esc_html( $inc['type'] ); ?></strong>: <?php echo esc_html( $inc['message'] ); ?></li>
						<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	// Render the SEO & Health -> Business info tab with multiline EOL normalization.
	public static function render_business_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$action_res = null;
		$biz_apply  = array();

		if ( isset( $_POST['brownie_biz_submit'] ) ) {
			check_admin_referer( 'brownie_biz_save' );
			$dry_run = ( 'preview' === sanitize_key( wp_unslash( $_POST['brownie_biz_submit'] ) ) );
			$posted  = isset( $_POST['biz'] ) && is_array( $_POST['biz'] ) ? wp_unslash( $_POST['biz'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();
			$args    = array();
			$exp     = array();

			foreach ( Brownie_Adapters::business_fields() as $f ) {
				$nv = isset( $posted[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $posted[ $f ] ) : '';
				$ov = isset( $olds[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $olds[ $f ] ) : '';
				if ( $nv !== $ov ) {
					$args[ $f ] = $nv;
					$exp[ $f ]  = $ov;
				}
			}
			if ( empty( $args ) ) {
				Brownie_Admin::set_notice( __( 'No business info fields were changed.', 'brownie' ) );
			} else {
				$args['expected_old'] = $exp;
				$action_res           = Brownie_Core::run_tool( 'business-info-update', $args, Brownie_Admin::manual_context( $dry_run ) );
				if ( $dry_run && ! empty( $action_res['ok'] ) ) {
					foreach ( $exp as $f => $ov ) {
						$biz_apply['biz'][ $f ]          = $args[ $f ];
						$biz_apply['expected_old'][ $f ] = $ov;
					}
				}
			}
		}

		$get_res = Brownie_Core::run_tool( 'business-info-get', array(), Brownie_Admin::manual_context() );
		$fields  = ! empty( $get_res['ok'] ) ? ( $get_res['data']['fields'] ?? array() ) : Brownie_Adapters::get_business_info();
		$labels  = array(
			'name'          => __( 'Business Name', 'brownie' ),
			'phone'         => __( 'Phone', 'brownie' ),
			'email'         => __( 'Email', 'brownie' ),
			'address_line1' => __( 'Address Line 1', 'brownie' ),
			'address_line2' => __( 'Address Line 2', 'brownie' ),
			'city'          => __( 'City', 'brownie' ),
			'region'        => __( 'State / Region', 'brownie' ),
			'postal_code'   => __( 'Postal Code', 'brownie' ),
			'country'       => __( 'Country', 'brownie' ),
			'hours'         => __( 'Opening Hours', 'brownie' ),
			'website'       => __( 'Website URL', 'brownie' ),
			'facebook'      => __( 'Facebook URL', 'brownie' ),
			'instagram'     => __( 'Instagram URL', 'brownie' ),
			'tiktok'        => __( 'TikTok URL', 'brownie' ),
			'youtube'       => __( 'YouTube URL', 'brownie' ),
			'linkedin'      => __( 'LinkedIn URL', 'brownie' ),
		);
		?>
		<div class="brownie-tab-body">
			<?php if ( null !== $action_res ) : ?>
				<?php
				$biz_apply_html = '';
				if ( ! empty( $biz_apply ) ) {
					$biz_apply_html = Brownie_Admin::apply_now_form( 'brownie_biz_save', 'brownie_biz_submit', $biz_apply, __( 'Apply these changes exactly as previewed.', 'brownie' ) );
				}
				Brownie_Admin::render_result_box( $action_res, __( 'Business Info Update Result', 'brownie' ), $biz_apply_html );
				?>
			<?php endif; ?>

			<div class="brownie-box">
				<p><?php esc_html_e( 'Store your business details once and display them anywhere with shortcodes. Full address shortcode:', 'brownie' ); ?>
					<code>[brownie_info field="address"]</code>
					<button type="button" class="button button-small" data-brownie-copy="[brownie_info field=&quot;address&quot;]">Copy</button>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'brownie_biz_save' ); ?>
					<table class="form-table">
					<?php foreach ( Brownie_Adapters::business_fields() as $f ) : ?>
						<?php
						$val = (string) ( $fields[ $f ] ?? '' );
						$sc  = '[brownie_info field="' . $f . '"]';
						?>
						<tr>
							<th><label for="biz_<?php echo esc_attr( $f ); ?>"><?php echo esc_html( $labels[ $f ] ?? $f ); ?></label></th>
							<td>
								<input type="hidden" name="expected_old[<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( $val ); ?>" />
								<?php if ( 'hours' === $f ) : ?>
									<textarea id="biz_<?php echo esc_attr( $f ); ?>" name="biz[<?php echo esc_attr( $f ); ?>]" rows="3" class="regular-text"><?php echo esc_textarea( $val ); ?></textarea>
								<?php else : ?>
									<input type="text" id="biz_<?php echo esc_attr( $f ); ?>" name="biz[<?php echo esc_attr( $f ); ?>]" class="regular-text" value="<?php echo esc_attr( $val ); ?>" />
								<?php endif; ?>
								<code style="margin-left:8px;"><?php echo esc_html( $sc ); ?></code>
								<button type="button" class="button button-small" data-brownie-copy="<?php echo esc_attr( $sc ); ?>"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</table>
					<p>
						<button type="submit" name="brownie_biz_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					</p>
				</form>
			</div>

		</div>
		<?php
	}

	// Render the Connections tabbed screen.
	public static function render_connections_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		Brownie_Admin::render_tabbed_page(
			__( 'Connections', 'brownie' ),
			'brownie-connect',
			array(
				'ai'      => __( 'AI connections', 'brownie' ),
				'plugins' => __( 'Companion plugins', 'brownie' ),
			),
			'ai',
			array(
				'ai'      => array( __CLASS__, 'render_connect_page' ),
				'plugins' => array( 'Brownie_Admin_Screens_D', 'render_plugins_tab' ),
			)
		);
	}

	// Build a cross-platform Python installer for Claude Code and Codex brownie-connect skills.
	private static function build_skill_installer_script(): string {
		return <<<'SCRIPT'
#!/usr/bin/env python3
"""Install Brownie's Claude Code and Codex skills on Windows, macOS, or Linux."""
import base64
import os
from pathlib import Path

FILES = {
    'brownie_pair.py': 'IyEvdXNyL2Jpbi9lbnYgcHl0aG9uMwppbXBvcnQgYXJncGFyc2UsIGJhc2U2NCwgaXBhZGRyZXNzLCBqc29uLCBvcywgcmUsIHNodXRpbCwgc29ja2V0LCBzeXMsIHVybGxpYi5wYXJzZSwgdXJsbGliLnJlcXVlc3QsIHVybGxpYi5lcnJvciwgc3VicHJvY2VzcwoKZGVmIGI2NHVybF9kZWNvZGUocyk6CiAgICBzID0gcy5zdHJpcCgpCiAgICBzICs9ICI9IiAqICgtbGVuKHMpICUgNCkKICAgIHJldHVybiBiYXNlNjQudXJsc2FmZV9iNjRkZWNvZGUocy5lbmNvZGUoImFzY2lpIikpLmRlY29kZSgidXRmLTgiKQoKIyBSZXR1cm4gdGhlIGxvd2VyY2FzZSBob3N0IG5hbWUgb2YgYSBVUkwgKG5vIHBvcnQsIG5vIGNyZWRlbnRpYWxzKS4KZGVmIHVybF9ob3N0KHVybCk6CiAgICB0cnk6CiAgICAgICAgaG9zdCA9IHVybGxpYi5wYXJzZS51cmxwYXJzZSh1cmwgaWYgIi8vIiBpbiB1cmwgZWxzZSAiLy8iICsgdXJsKS5ob3N0bmFtZQogICAgZXhjZXB0IFZhbHVlRXJyb3I6CiAgICAgICAgaG9zdCA9IE5vbmUKICAgIHJldHVybiAoaG9zdCBvciAiIikubG93ZXIoKQoKIyBUdXJuIGEgc2l0ZSBVUkwgaW50byB0aGUgc2hhcmVkIHNsdWc6IGxvd2VyY2FzZSBob3N0LCBydW5zIG9mIG5vbiBbYS16MC05XSBiZWNvbWUgb25lIHVuZGVyc2NvcmUuCmRlZiBzbHVnaWZ5KHVybCk6CiAgICByZXR1cm4gcmUuc3ViKHIiW15hLXowLTldKyIsICJfIiwgdXJsX2hvc3QodXJsKSkuc3RyaXAoIl8iKSBvciAic2l0ZSIKCiMgRGVjaWRlIHdoZXRoZXIgYSBwYWlyaW5nIFVSTCBtYXkgYmUgdXNlZDogSFRUUFMgYWx3YXlzLCBwbGFpbiBIVFRQIG9ubHkgZm9yIGxvY2FsIG9yIHByaXZhdGUgaG9zdHMuCmRlZiBwYWlyX3VybF9hbGxvd2VkKHVybCk6CiAgICBwYXJzZWQgPSB1cmxsaWIucGFyc2UudXJscGFyc2UodXJsKQogICAgaWYgcGFyc2VkLnNjaGVtZSA9PSAiaHR0cHMiOgogICAgICAgIHJldHVybiBUcnVlCiAgICBpZiBwYXJzZWQuc2NoZW1lICE9ICJodHRwIjoKICAgICAgICByZXR1cm4gRmFsc2UKICAgIGhvc3QgPSB1cmxfaG9zdCh1cmwpCiAgICBpZiBob3N0ID09ICJsb2NhbGhvc3QiIG9yIGhvc3QuZW5kc3dpdGgoKCIubG9jYWxob3N0IiwgIi5sb2NhbCIsICIudGVzdCIpKToKICAgICAgICByZXR1cm4gVHJ1ZQogICAgdHJ5OgogICAgICAgIGlwID0gaXBhZGRyZXNzLmlwX2FkZHJlc3MoaG9zdCkKICAgIGV4Y2VwdCBWYWx1ZUVycm9yOgogICAgICAgIHJldHVybiBGYWxzZQogICAgcmV0dXJuIGlwLmlzX2xvb3BiYWNrIG9yIGlwLmlzX3ByaXZhdGUKCiMgUXVvdGUgYSB2YWx1ZSBhcyBhIFRPTUwgYmFzaWMgc3RyaW5nLCBlc2NhcGluZyBiYWNrc2xhc2ggYW5kIGRvdWJsZSBxdW90ZSBhbmQgcmVmdXNpbmcgY29udHJvbCBjaGFyYWN0ZXJzLgpkZWYgdG9tbF9zdHIodmFsdWUpOgogICAgdmFsdWUgPSBzdHIodmFsdWUpCiAgICBpZiBhbnkob3JkKGNoKSA8IDMyIG9yIG9yZChjaCkgPT0gMTI3IGZvciBjaCBpbiB2YWx1ZSk6CiAgICAgICAgcmFpc2UgVmFsdWVFcnJvcigiY29udHJvbCBjaGFyYWN0ZXJzIGFyZSBub3QgYWxsb3dlZCBpbiBjb25maWcgdmFsdWVzIikKICAgIHJldHVybiAnIicgKyB2YWx1ZS5yZXBsYWNlKCJcXCIsICJcXFxcIikucmVwbGFjZSgnIicsICdcXCInKSArICciJwoKZGVmIGxvYWRfc2l0ZXMocGF0aCk6CiAgICBpZiBvcy5wYXRoLmV4aXN0cyhwYXRoKToKICAgICAgICB3aXRoIG9wZW4ocGF0aCwgInIiLCBlbmNvZGluZz0idXRmLTgiKSBhcyBmOgogICAgICAgICAgICByZXR1cm4ganNvbi5sb2FkKGYpCiAgICByZXR1cm4ge30KCmRlZiBzYXZlX3NpdGVzKHBhdGgsIGRhdGEpOgogICAgb3MubWFrZWRpcnMob3MucGF0aC5kaXJuYW1lKHBhdGgpLCBleGlzdF9vaz1UcnVlKQogICAgd2l0aCBvcGVuKHBhdGgsICJ3IiwgZW5jb2Rpbmc9InV0Zi04IikgYXMgZjoKICAgICAgICBqc29uLmR1bXAoZGF0YSwgZiwgaW5kZW50PTIpCiAgICBvcy5jaG1vZChwYXRoLCAwbzYwMCkKCmRlZiB1cGRhdGVfY29kZXhfdG9tbChzbHVnLCBtY3BfdXJsLCB0b2tlbik6CiAgICBjZmdfZGlyID0gb3MucGF0aC5leHBhbmR1c2VyKCJ+Ly5jb2RleCIpCiAgICBvcy5tYWtlZGlycyhjZmdfZGlyLCBleGlzdF9vaz1UcnVlKQogICAgY2ZnX3BhdGggPSBvcy5wYXRoLmpvaW4oY2ZnX2RpciwgImNvbmZpZy50b21sIikKICAgIHNlY3Rpb25fbmFtZSA9IGYibWNwX3NlcnZlcnMuYnJvd25pZV97c2x1Z30iCiAgICBibG9jayA9ICgKICAgICAgICBmIlt7c2VjdGlvbl9uYW1lfV1cbiIKICAgICAgICBmInVybCA9IHt0b21sX3N0cihtY3BfdXJsKX1cbiIKICAgICAgICBmJ2h0dHBfaGVhZGVycyA9IHt7ICJBdXRob3JpemF0aW9uIiA9IHt0b21sX3N0cigiQmVhcmVyICIgKyB0b2tlbil9LCAiWC1Ccm93bmllLUFJIiA9ICJPcGVuQUkgQ29kZXgiIH19XG4nCiAgICApCiAgICBleGlzdGluZyA9ICIiCiAgICBpZiBvcy5wYXRoLmV4aXN0cyhjZmdfcGF0aCk6CiAgICAgICAgd2l0aCBvcGVuKGNmZ19wYXRoLCAiciIsIGVuY29kaW5nPSJ1dGYtOCIpIGFzIGY6CiAgICAgICAgICAgIGV4aXN0aW5nID0gZi5yZWFkKCkKICAgIHBhdHRlcm4gPSByZS5jb21waWxlKHJmIig/bXMpXlxbe3JlLmVzY2FwZShzZWN0aW9uX25hbWUpfVxdXG4uKj8oPz1eXFt8XFopIikKICAgIGlmIHBhdHRlcm4uc2VhcmNoKGV4aXN0aW5nKToKICAgICAgICB1cGRhdGVkID0gcGF0dGVybi5zdWIoYmxvY2sgKyAiXG4iLCBleGlzdGluZykKICAgIGVsc2U6CiAgICAgICAgdXBkYXRlZCA9IGV4aXN0aW5nLnJzdHJpcCgpICsgKCJcblxuIiBpZiBleGlzdGluZy5zdHJpcCgpIGVsc2UgIiIpICsgYmxvY2sKICAgIHdpdGggb3BlbihjZmdfcGF0aCwgInciLCBlbmNvZGluZz0idXRmLTgiKSBhcyBmOgogICAgICAgIGYud3JpdGUodXBkYXRlZCkKICAgIG9zLmNobW9kKGNmZ19wYXRoLCAwbzYwMCkKCiMgUGFpciB3aXRoIHRoZSBzaXRlLCBzYXZlIGNyZWRlbnRpYWxzIGxvY2FsbHksIGFuZCByZWdpc3RlciB0aGUgTUNQIHNlcnZlciB3aXRoIHRoZSBjaG9zZW4gdG9vbC4KZGVmIG1haW4oKToKICAgIHAgPSBhcmdwYXJzZS5Bcmd1bWVudFBhcnNlcigpCiAgICBwLmFkZF9hcmd1bWVudCgia2V5IikKICAgIHAuYWRkX2FyZ3VtZW50KCItLWhhcm5lc3MiLCBkZWZhdWx0PSJjbGF1ZGUtY29kZSIsIGNob2ljZXM9WyJjbGF1ZGUtY29kZSIsICJjb2RleCIsICJjdXJzb3IiLCAiY3VzdG9tIl0pCiAgICBhcmdzID0gcC5wYXJzZV9hcmdzKCkKICAgIHJhdyA9IGFyZ3Mua2V5LnN0cmlwKCkKICAgIGlmIG5vdCByYXcuc3RhcnRzd2l0aCgiYnJvd25pZTE6Iik6CiAgICAgICAgc3lzLmV4aXQoIkludmFsaWQga2V5OiBleHBlY3RlZCBicm93bmllMTouLi4iKQogICAgdHJ5OgogICAgICAgIHBheWxvYWQgPSBqc29uLmxvYWRzKGI2NHVybF9kZWNvZGUocmF3W2xlbigiYnJvd25pZTE6Iik6XSkpCiAgICAgICAgc2l0ZV91cmwgPSBwYXlsb2FkWyJzaXRlX3VybCJdLnJzdHJpcCgiLyIpCiAgICAgICAgY29kZSA9IHBheWxvYWRbInBhaXJpbmdfY29kZSJdCiAgICBleGNlcHQgKFZhbHVlRXJyb3IsIEtleUVycm9yLCBUeXBlRXJyb3IpOgogICAgICAgIHN5cy5leGl0KCJUaGUgcGFpcmluZyBrZXkgY291bGQgbm90IGJlIHJlYWQuIENyZWF0ZSBhIG5ldyBrZXkgaW4gQnJvd25pZSA+IENvbm5lY3Rpb25zIGFuZCB0cnkgYWdhaW4uIikKICAgIHBhaXJfdXJsID0gcGF5bG9hZC5nZXQoInBhaXJfdXJsIikgb3IgZiJ7c2l0ZV91cmx9L3dwLWpzb24vYnJvd25pZS92MS9wYWlyIgogICAgaWYgbm90IHBhaXJfdXJsX2FsbG93ZWQocGFpcl91cmwpOgogICAgICAgIHN5cy5leGl0KCJSZWZ1c2luZyB0byBwYWlyIG92ZXIgcGxhaW4gaHR0cDovLy4gVXNlIGFuIGh0dHBzOi8vIHNpdGUgKG9yIGEgbG9jYWwvcHJpdmF0ZSBkZXZlbG9wbWVudCBob3N0KS4iKQogICAga2V5X2hvc3QgPSB1cmxfaG9zdChzaXRlX3VybCkKICAgIHNsdWcgPSBzbHVnaWZ5KHNpdGVfdXJsKQogICAgcmVxX2JvZHkgPSBqc29uLmR1bXBzKHsKICAgICAgICAicGFpcmluZ19jb2RlIjogY29kZSwKICAgICAgICAiaGFybmVzcyI6IGFyZ3MuaGFybmVzcywKICAgICAgICAiZGV2aWNlIjogc29ja2V0LmdldGhvc3RuYW1lKClbOjQ4XSwKICAgIH0pLmVuY29kZSgidXRmLTgiKQogICAgcmVxID0gdXJsbGliLnJlcXVlc3QuUmVxdWVzdChwYWlyX3VybCwgZGF0YT1yZXFfYm9keSwgaGVhZGVycz17IkNvbnRlbnQtVHlwZSI6ICJhcHBsaWNhdGlvbi9qc29uIn0sIG1ldGhvZD0iUE9TVCIpCiAgICB0cnk6CiAgICAgICAgd2l0aCB1cmxsaWIucmVxdWVzdC51cmxvcGVuKHJlcSwgdGltZW91dD0yMCkgYXMgcmVzcDoKICAgICAgICAgICAgcmVzID0ganNvbi5sb2FkcyhyZXNwLnJlYWQoKS5kZWNvZGUoInV0Zi04IikpCiAgICBleGNlcHQgdXJsbGliLmVycm9yLkhUVFBFcnJvciBhcyBlOgogICAgICAgIHN5cy5leGl0KGYiUGFpcmluZyBmYWlsZWQgKEhUVFAge2UuY29kZX0pOiBleHBpcmVkLCBhbHJlYWR5IHVzZWQsIG9yIEhUVFBTIHJlcXVpcmVkLiIpCiAgICBleGNlcHQgdXJsbGliLmVycm9yLlVSTEVycm9yIGFzIGU6CiAgICAgICAgc3lzLmV4aXQoZiJDb3VsZCBub3QgcmVhY2ggdGhlIHNpdGUgKHtlLnJlYXNvbn0pLiBDaGVjayB0aGUgYWRkcmVzcyBhbmQgeW91ciBpbnRlcm5ldCBjb25uZWN0aW9uLiIpCiAgICBleGNlcHQgVmFsdWVFcnJvcjoKICAgICAgICBzeXMuZXhpdCgiVGhlIHNpdGUgZ2F2ZSBhbiB1bmV4cGVjdGVkIHJlcGx5LiBDaGVjayB0aGF0IEJyb3duaWUgaXMgYWN0aXZlIGFuZCB0cnkgYSBuZXcga2V5LiIpCiAgICBpZiBub3QgaXNpbnN0YW5jZShyZXMsIGRpY3QpIG9yIG5vdCByZXMuZ2V0KCJvayIpIG9yIG5vdCBpc2luc3RhbmNlKHJlcy5nZXQoImRhdGEiKSwgZGljdCk6CiAgICAgICAgc3lzLmV4aXQoIlBhaXJpbmcgZmFpbGVkLiIpCiAgICBkID0gcmVzWyJkYXRhIl0KICAgIHRyeToKICAgICAgICBpZiB1cmxfaG9zdChkWyJzaXRlX3VybCJdKSAhPSBrZXlfaG9zdDoKICAgICAgICAgICAgc3lzLmV4aXQoIlN0b3BwZWQ6IHRoZSBzaXRlIGFuc3dlcmVkIHdpdGggYSBkaWZmZXJlbnQgYWRkcmVzcyB0aGFuIHRoZSBwYWlyaW5nIGtleS4gTm90aGluZyB3YXMgc2F2ZWQuIikKICAgICAgICByZXN0X3VybCA9IGQuZ2V0KCJyZXN0X3VybCIpIG9yIChzaXRlX3VybCArICIvd3AtanNvbi9icm93bmllL3YxLyIpCiAgICAgICAgc2l0ZXNfcGF0aCA9IG9zLnBhdGguZXhwYW5kdXNlcigifi8uY29uZmlnL2Jyb3duaWUvc2l0ZXMuanNvbiIpCiAgICAgICAgc2l0ZXMgPSBsb2FkX3NpdGVzKHNpdGVzX3BhdGgpCiAgICAgICAgc2l0ZXNbc2x1Z10gPSB7CiAgICAgICAgICAgICJzaXRlX25hbWUiOiBkWyJzaXRlX25hbWUiXSwKICAgICAgICAgICAgInNpdGVfdXJsIjogZFsic2l0ZV91cmwiXSwKICAgICAgICAgICAgInJlc3RfdXJsIjogcmVzdF91cmwsCiAgICAgICAgICAgICJtY3BfdXJsIjogZFsibWNwX3VybCJdLAogICAgICAgICAgICAidXNlcm5hbWUiOiBkWyJ1c2VybmFtZSJdLAogICAgICAgICAgICAiYmVhcmVyX3Rva2VuIjogZFsiYmVhcmVyX3Rva2VuIl0sCiAgICAgICAgfQogICAgICAgIHNhdmVfc2l0ZXMoc2l0ZXNfcGF0aCwgc2l0ZXMpCiAgICBleGNlcHQgS2V5RXJyb3I6CiAgICAgICAgc3lzLmV4aXQoIlRoZSBzaXRlIHJlcGx5IHdhcyBpbmNvbXBsZXRlLiBVcGRhdGUgQnJvd25pZSBvbiB0aGUgc2l0ZSBhbmQgdHJ5IGEgbmV3IGtleS4iKQogICAgaWYgYXJncy5oYXJuZXNzID09ICJjb2RleCI6CiAgICAgICAgdHJ5OgogICAgICAgICAgICB1cGRhdGVfY29kZXhfdG9tbChzbHVnLCBkWyJtY3BfdXJsIl0sIGRbImJlYXJlcl90b2tlbiJdKQogICAgICAgIGV4Y2VwdCBWYWx1ZUVycm9yIGFzIGU6CiAgICAgICAgICAgIHN5cy5leGl0KGYiU2F2ZWQgc2l0ZSBsb2NhbGx5LCBidXQgY291bGQgbm90IHdyaXRlIHRoZSBDb2RleCBjb25maWc6IHtlfSIpCiAgICAgICAgcHJpbnQoZidDb25uZWN0ZWQgIntkWyJzaXRlX25hbWUiXX0iICh7ZFsic2l0ZV91cmwiXX0pIGZvciBPcGVuQUkgQ29kZXggW3NsdWc6IHtzbHVnfV0uJykKICAgIGVsaWYgYXJncy5oYXJuZXNzID09ICJjbGF1ZGUtY29kZSI6CiAgICAgICAgY2xhdWRlID0gc2h1dGlsLndoaWNoKCJjbGF1ZGUiKSBvciBzaHV0aWwud2hpY2goImNsYXVkZS5jbWQiKQogICAgICAgIGlmIG5vdCBjbGF1ZGU6CiAgICAgICAgICAgIHByaW50KGYnU2F2ZWQgIntkWyJzaXRlX25hbWUiXX0iIFtzbHVnOiB7c2x1Z31dLiBicm93bmllX2NhbGwucHkgd29ya3Mgbm93LicpCiAgICAgICAgICAgIHByaW50KCJDbGF1ZGUgQ29kZSdzIENMSSAoY2xhdWRlKSB3YXMgbm90IGZvdW5kLCBzbyB0aGUgbmF0aXZlIE1DUCBjb25uZWN0aW9uIHdhcyBub3QgYWRkZWQuIikKICAgICAgICAgICAgcmV0dXJuCiAgICAgICAgc3VicHJvY2Vzcy5ydW4oW2NsYXVkZSwgIm1jcCIsICJyZW1vdmUiLCBmImJyb3duaWVfe3NsdWd9Il0sIHN0ZG91dD1zdWJwcm9jZXNzLkRFVk5VTEwsIHN0ZGVycj1zdWJwcm9jZXNzLkRFVk5VTEwpCiAgICAgICAgciA9IHN1YnByb2Nlc3MucnVuKFsKICAgICAgICAgICAgY2xhdWRlLCAibWNwIiwgImFkZCIsICItLXRyYW5zcG9ydCIsICJodHRwIiwgIi0tc2NvcGUiLCAidXNlciIsCiAgICAgICAgICAgIGYiYnJvd25pZV97c2x1Z30iLCBkWyJtY3BfdXJsIl0sCiAgICAgICAgICAgICItLWhlYWRlciIsIGYiQXV0aG9yaXphdGlvbjogQmVhcmVyIHtkWydiZWFyZXJfdG9rZW4nXX0iLAogICAgICAgICAgICAiLS1oZWFkZXIiLCAiWC1Ccm93bmllLUFJOiBDbGF1ZGUgQ29kZSIsCiAgICAgICAgXSwgc3Rkb3V0PXN1YnByb2Nlc3MuREVWTlVMTCwgc3RkZXJyPXN1YnByb2Nlc3MuUElQRSwgdGV4dD1UcnVlKQogICAgICAgIGlmIHIucmV0dXJuY29kZSAhPSAwOgogICAgICAgICAgICBzeXMuZXhpdCgiU2F2ZWQgc2l0ZSBsb2NhbGx5LCBidXQgY2xhdWRlIG1jcCBhZGQgZmFpbGVkLiBicm93bmllX2NhbGwucHkgd29ya3Mgbm93LiIpCiAgICAgICAgcHJpbnQoZidDb25uZWN0ZWQgIntkWyJzaXRlX25hbWUiXX0iICh7ZFsic2l0ZV91cmwiXX0pIGZvciBDbGF1ZGUgQ29kZSBbc2x1Zzoge3NsdWd9XS4nKQogICAgZWxzZToKICAgICAgICBwcmludChmJ0Nvbm5lY3RlZCAie2RbInNpdGVfbmFtZSJdfSIgKHtkWyJzaXRlX3VybCJdfSkgW3NsdWc6IHtzbHVnfV0uJykKICAgIHByaW50KGYiTUNQIFVSTDoge2RbJ21jcF91cmwnXX0iKQogICAgcHJpbnQoIlJlc3RhcnQgc2Vzc2lvbiAob3IgcnVuIC9tY3ApIHRvIGxvYWQgbmF0aXZlIE1DUCB0b29scywgb3IgdXNlIGJyb3duaWVfY2FsbC5weSBpbW1lZGlhdGVseSBpbiB0aGlzIGNoYXQuIikKCmlmIF9fbmFtZV9fID09ICJfX21haW5fXyI6CiAgICBtYWluKCkK',
    'brownie_call.py': 'IyEvdXNyL2Jpbi9lbnYgcHl0aG9uMwppbXBvcnQganNvbiwgb3MsIHN5cywgdXJsbGliLnJlcXVlc3QsIHVybGxpYi5lcnJvcgoKZGVmIG1haW4oKToKICAgIGlmIGxlbihzeXMuYXJndikgPCAzOgogICAgICAgIHN5cy5leGl0KCJVc2FnZTogYnJvd25pZV9jYWxsLnB5IDxzbHVnPiA8cGluZ3x0b29sc3xydW4+IFt0b29sX2lkXSBbanNvbl9hcmdzXSBbLS1kcnktcnVuXSBbLS1qb2IgSk9CX0lEXSIpCiAgICBzbHVnLCBhY3Rpb24gPSBzeXMuYXJndlsxXSwgc3lzLmFyZ3ZbMl0KICAgIHdpdGggb3Blbihvcy5wYXRoLmV4cGFuZHVzZXIoIn4vLmNvbmZpZy9icm93bmllL3NpdGVzLmpzb24iKSwgInIiLCBlbmNvZGluZz0idXRmLTgiKSBhcyBmOgogICAgICAgIHNpdGVzID0ganNvbi5sb2FkKGYpCiAgICBpZiBzbHVnIG5vdCBpbiBzaXRlczoKICAgICAgICBzeXMuZXhpdChmIlVua25vd24gc2l0ZSBzbHVnICd7c2x1Z30nLiBBdmFpbGFibGU6IHsnLCAnLmpvaW4oc2l0ZXMua2V5cygpKX0iKQogICAgc2l0ZSA9IHNpdGVzW3NsdWddCiAgICBiYXNlID0gKHNpdGUuZ2V0KCJyZXN0X3VybCIpIG9yIHNpdGVbInNpdGVfdXJsIl0ucnN0cmlwKCIvIikgKyAiL3dwLWpzb24vYnJvd25pZS92MSIpLnJzdHJpcCgiLyIpCiAgICBoZWFkZXJzID0geyJBdXRob3JpemF0aW9uIjogIkJlYXJlciAiICsgc2l0ZVsiYmVhcmVyX3Rva2VuIl0sICJYLUJyb3duaWUtQUkiOiAiQWdlbnQgU2tpbGwifQogICAgaWYgYWN0aW9uIGluICgicGluZyIsICJ0b29scyIpOgogICAgICAgIHJlcSA9IHVybGxpYi5yZXF1ZXN0LlJlcXVlc3QoZiJ7YmFzZX0ve2FjdGlvbn0iLCBoZWFkZXJzPWhlYWRlcnMsIG1ldGhvZD0iR0VUIikKICAgIGVsaWYgYWN0aW9uID09ICJydW4iOgogICAgICAgIHRvb2wgPSBzeXMuYXJndlszXQogICAgICAgIGFyZ3MgPSBqc29uLmxvYWRzKHN5cy5hcmd2WzRdKSBpZiBsZW4oc3lzLmFyZ3YpID4gNCBhbmQgbm90IHN5cy5hcmd2WzRdLnN0YXJ0c3dpdGgoIi0tIikgZWxzZSB7fQogICAgICAgIGRyeV9ydW4gPSAiLS1kcnktcnVuIiBpbiBzeXMuYXJndgogICAgICAgIGpvYl9pZCA9ICIiCiAgICAgICAgaWYgIi0tam9iIiBpbiBzeXMuYXJndjoKICAgICAgICAgICAgaWR4ID0gc3lzLmFyZ3YuaW5kZXgoIi0tam9iIikKICAgICAgICAgICAgaWYgaWR4ICsgMSA8IGxlbihzeXMuYXJndik6CiAgICAgICAgICAgICAgICBqb2JfaWQgPSBzeXMuYXJndltpZHggKyAxXQogICAgICAgIGJvZHkgPSBqc29uLmR1bXBzKHsidG9vbCI6IHRvb2wsICJhcmdzIjogYXJncywgImRyeV9ydW4iOiBkcnlfcnVuLCAiam9iX2lkIjogam9iX2lkfSkuZW5jb2RlKCJ1dGYtOCIpCiAgICAgICAgaGVhZGVyc1siQ29udGVudC1UeXBlIl0gPSAiYXBwbGljYXRpb24vanNvbiIKICAgICAgICByZXEgPSB1cmxsaWIucmVxdWVzdC5SZXF1ZXN0KGYie2Jhc2V9L3J1biIsIGRhdGE9Ym9keSwgaGVhZGVycz1oZWFkZXJzLCBtZXRob2Q9IlBPU1QiKQogICAgZWxzZToKICAgICAgICBzeXMuZXhpdCgiQWN0aW9uIG11c3QgYmUgcGluZywgdG9vbHMsIG9yIHJ1bi4iKQogICAgdHJ5OgogICAgICAgIHdpdGggdXJsbGliLnJlcXVlc3QudXJsb3BlbihyZXEsIHRpbWVvdXQ9NjApIGFzIHJlc3A6CiAgICAgICAgICAgIHByaW50KHJlc3AucmVhZCgpLmRlY29kZSgidXRmLTgiKSkKICAgIGV4Y2VwdCB1cmxsaWIuZXJyb3IuSFRUUEVycm9yIGFzIGU6CiAgICAgICAgcHJpbnQoZS5yZWFkKCkuZGVjb2RlKCJ1dGYtOCIpKQogICAgICAgIHN5cy5leGl0KDEpCiAgICBleGNlcHQgdXJsbGliLmVycm9yLlVSTEVycm9yIGFzIGU6CiAgICAgICAgc3lzLmV4aXQoZiJDb3VsZCBub3QgcmVhY2ggdGhlIHNpdGUgKHtlLnJlYXNvbn0pLiBDaGVjayB0aGUgYWRkcmVzcyBhbmQgeW91ciBpbnRlcm5ldCBjb25uZWN0aW9uLiIpCgppZiBfX25hbWVfXyA9PSAiX19tYWluX18iOgogICAgbWFpbigpCg==',
    'SKILL.md': 'LS0tCm5hbWU6IGJyb3duaWUtY29ubmVjdApkZXNjcmlwdGlvbjogQ29ubmVjdCBhbmQgdXNlIFdvcmRQcmVzcyBzaXRlcyB2aWEgQnJvd25pZSB1c2luZyBhIDEtbWludXRlIHBhaXJpbmcgY29kZSAoYnJvd25pZTE6Li4uKSBvciBzYXZlZCBzaXRlIHNsdWcuCi0tLQojIEJyb3duaWUgV29yZFByZXNzIENvbm5lY3QgJiBSdW4KCldoZW4gdGhlIHVzZXIgcHJvdmlkZXMgYSBgYnJvd25pZTE6Li4uYCBwYWlyaW5nIGtleSBhbmQgYXNrcyB0byBhZGQgb3IgY29ubmVjdCBhIFdvcmRQcmVzcyBzaXRlOgowLiBVc2UgYHB5dGhvbmAgKG9yIGBweSAtM2ApIHRvIHJ1biB0aGUgc2NyaXB0cyBvbiBXaW5kb3dzLCBhbmQgYHB5dGhvbjNgIG9uIG1hY09TL0xpbnV4OyB0aGUgZXhhbXBsZXMgYmVsb3cgc2hvdyBgcHl0aG9uM2AuCjEuIFJ1biBgcHl0aG9uMyBzY3JpcHRzL2Jyb3duaWVfcGFpci5weSAiPEtFWT4iIC0taGFybmVzcyBjbGF1ZGUtY29kZWAgKHVzZSBgLS1oYXJuZXNzIGNvZGV4YCB3aGVuIHJ1bm5pbmcgaW5zaWRlIE9wZW5BSSBDb2RleCkgcmVsYXRpdmUgdG8gdGhpcyBza2lsbCBkaXJlY3RvcnkuCjIuIE5ldmVyIHByaW50IG9yIGluc3BlY3QgYH4vLmNvbmZpZy9icm93bmllL3NpdGVzLmpzb25gLCBgfi8uY2xhdWRlLmpzb25gLCBvciBgfi8uY29kZXgvY29uZmlnLnRvbWxgIGNyZWRlbnRpYWxzIGluIGNoYXQuCjMuIEZvciBpbW1lZGlhdGUgd29yayBpbiB0aGUgY3VycmVudCBzZXNzaW9uIGJlZm9yZSBNQ1AgcmVsb2FkcywgY2FsbCB0b29scyB2aWE6CiAgIC0gYHB5dGhvbjMgc2NyaXB0cy9icm93bmllX2NhbGwucHkgPHNsdWc+IHBpbmdgCiAgIC0gYHB5dGhvbjMgc2NyaXB0cy9icm93bmllX2NhbGwucHkgPHNsdWc+IHRvb2xzYAogICAtIGBweXRob24zIHNjcmlwdHMvYnJvd25pZV9jYWxsLnB5IDxzbHVnPiBydW4gPHRvb2xfaWQ+ICc8anNvbl9hcmdzPicgWy0tZHJ5LXJ1bl0gWy0tam9iIDxqb2JfaWQ+XWAKNC4gQWx3YXlzIHJ1biBgLS1kcnktcnVuYCBmaXJzdCBvbiB3cml0ZSB0b29scyBhbmQgd3JhcCBtdWx0aS1wYWdlIGVkaXRzIGluIGBqb2Itc3RhcnRgIGFuZCBgam9iLWZpbmlzaGAuCg=='
}
HOME = Path.home()
DESTINATIONS = (
    HOME / ".claude" / "skills" / "brownie-connect",
    HOME / ".codex" / "skills" / "brownie-connect",
)
for destination in DESTINATIONS:
    (destination / "scripts").mkdir(parents=True, exist_ok=True)
    for name, encoded in FILES.items():
        target = destination / "SKILL.md" if name == "SKILL.md" else destination / "scripts" / name
        target.write_bytes(base64.b64decode(encoded))
        if os.name != "nt":
            target.chmod(0o600)
print("Installed brownie-connect skills for Claude Code and Codex.")
print("Pairing keys and bearer tokens are not part of this installer.")
SCRIPT;
	}

	// Render the "Your connected AIs" cards (or the empty state).
	private static function render_connection_cards(): void {
		$cards = Brownie_App_Connections::connection_cards();
		if ( empty( $cards ) ) {
			?>
			<div class="brownie-conn-empty">
				<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'No AI connected yet', 'brownie' ); ?></strong>
				<?php // One-line hint only; the main "+ Connect an AI" button sits right below. ?>
				<span><?php esc_html_e( 'Use "+ Connect an AI" below to add one.', 'brownie' ); ?></span>
			</div>
			<?php
			return;
		}
		echo '<div class="brownie-conn-list">';
		foreach ( $cards as $c ) {
			$uid      = (int) $c['user']->ID;
			$ago      = $c['ref_time'] > 0 ? human_time_diff( $c['ref_time'] ) : '';
			$rejected = $c['rejected'] > max( $c['last_used'], $c['created'] );
			if ( $c['never_used'] ) {
				$state = $c['stale']
					? sprintf( /* translators: %s: time span */ __( 'This connection was created %s ago and has never been used. If you no longer need it, revoke it.', 'brownie' ), $ago )
					: __( 'This connection was created but the AI has not used it yet. It may still be setting up.', 'brownie' );
			} elseif ( $c['stale'] ) {
				$state = sprintf( /* translators: %s: time span */ __( 'The AI last used this connection %s ago. Unused connections are a risk, so revoke it if you no longer need it.', 'brownie' ), $ago );
			} else {
				$state = sprintf( /* translators: %s: time span */ __( 'Working: the AI last used this connection %s ago.', 'brownie' ), $ago );
			}
			?>
			<div class="brownie-conn-card<?php echo $c['stale'] ? ' is-stale' : ''; ?>">
				<div class="brownie-conn-head">
					<strong><?php echo esc_html( $c['label'] ); ?></strong>
					<?php if ( $c['stale'] ) : ?><span class="brownie-badge brownie-badge-warn"><?php esc_html_e( 'Not used for 90+ days', 'brownie' ); ?></span><?php endif; ?>
				</div>
				<p class="brownie-conn-meta">
					<?php if ( '' !== $c['device'] ) : ?><span><?php echo esc_html( sprintf( /* translators: %s: device name */ __( 'Device: %s', 'brownie' ), $c['device'] ) ); ?></span><?php endif; ?>
					<span><?php echo esc_html( sprintf( /* translators: %s: user login */ __( 'User: %s', 'brownie' ), $c['user']->user_login ) ); ?></span>
					<span><?php echo esc_html( $c['never_used'] ? __( 'Never used', 'brownie' ) : sprintf( /* translators: %s: time span */ __( 'Last used %s ago', 'brownie' ), $ago ) ); ?></span>
					<span><?php echo esc_html( sprintf( /* translators: %d: number of calls */ _n( '%d call in the last 7 days', '%d calls in the last 7 days', $c['week'], 'brownie' ), $c['week'] ) ); ?></span>
				</p>
				<?php if ( $rejected ) : ?>
					<p class="brownie-conn-reject"><?php echo esc_html( sprintf( /* translators: %s: time span */ __( 'A token for this account was rejected %s ago — the AI may have an old or wrong token. Make a new connection and revoke the old one.', 'brownie' ), human_time_diff( $c['rejected'] ) ) ); ?></p>
				<?php endif; ?>
				<div class="brownie-conn-actions">
					<details class="brownie-fold brownie-conn-status"><summary><?php esc_html_e( 'Status', 'brownie' ); ?></summary><p><?php echo esc_html( $state ); ?></p></details>
					<form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Revoke this Brownie connection? The AI will lose access immediately.', 'brownie' ) ) ); ?>);">
						<?php wp_nonce_field( 'brownie_revoke_connection_' . $uid . '_' . $c['uuid'] ); ?>
						<input type="hidden" name="brownie_connect_action" value="revoke_connection" />
						<input type="hidden" name="connection_user_id" value="<?php echo esc_attr( (string) $uid ); ?>" />
						<input type="hidden" name="connection_uuid" value="<?php echo esc_attr( $c['uuid'] ); ?>" />
						<button type="submit" class="button<?php echo $c['stale'] ? ' brownie-conn-hot' : ''; ?>"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
					</form>
				</div>
			</div>
			<?php
		}
		echo '</div>';
	}

	// Render the "+ Connect an AI" wizard: choose an AI, copy one thing, watch the live status.
	private static function render_connect_wizard( array $w ): void {
		$labels = array(
			'claude-code'    => __( 'Claude Code', 'brownie' ),
			'claude-desktop' => __( 'Claude Desktop', 'brownie' ),
			'codex'          => __( 'Codex (app, CLI or IDE)', 'brownie' ),
			'dsh'            => __( 'DSH', 'brownie' ),
			'other'          => __( 'Other app (Cursor, VS Code, Windsurf…)', 'brownie' ),
		);
		$short  = array(
			'claude-code' => 'Claude Code',
			'codex'       => 'Codex',
			'dsh'         => 'DSH',
		);
		$ai     = (string) $w['ai'];
		$ai_uid = $w['pair_user'] ? (int) $w['pair_user']->ID : 0;
		$msg    = "Save the script below as brownie_skill_installer.py and run it with Python 3 (on Windows: py -3 brownie_skill_installer.py), then tell me when it is done.\n\n```python\n" . self::build_skill_installer_script() . "\n```\n";
		$key_ai = isset( $short[ $ai ] ) ? $short[ $ai ] : 'Claude Code';
		?>
		<details class="brownie-fold brownie-conn-wizard" id="brownie-conn-wizard"<?php echo $w['open'] ? ' open' : ''; ?> data-live-wait="<?php esc_attr_e( 'Waiting for the AI to use the key…', 'brownie' ); ?>" data-live-ok="<?php esc_attr_e( 'Connected:', 'brownie' ); ?>" data-live-exp="<?php esc_attr_e( 'Key expired — create a new one', 'brownie' ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
			<summary class="button button-primary brownie-conn-plus"><?php esc_html_e( '+ Connect an AI', 'brownie' ); ?></summary>
			<div class="brownie-conn-panelbox">
				<?php if ( ! $w['pair_ok'] ) : ?>
					<div class="brownie-conn-setup">
						<p><strong><?php esc_html_e( 'First, one quick step:', 'brownie' ); ?></strong> <?php esc_html_e( 'Brownie connects AIs through a dedicated "brownie-ai" account with the Editor role, so an AI never gets admin power.', 'brownie' ); ?></p>
						<?php if ( ! get_user_by( 'login', 'brownie-ai' ) && current_user_can( 'create_users' ) ) : ?>
							<form method="post" action="<?php echo esc_url( $w['form_url'] ); ?>">
								<?php wp_nonce_field( 'brownie_connect_create_user' ); ?>
								<input type="hidden" name="brownie_connect_action" value="create_user" />
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Create the brownie-ai Editor account', 'brownie' ); ?></button>
							</form>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'A "brownie-ai" user exists but is not a plain Editor (or you cannot create users). Change its role to Editor, then reload this page.', 'brownie' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<fieldset class="brownie-conn-choices">
					<legend><?php esc_html_e( 'Step 1: Which AI do you use?', 'brownie' ); ?></legend>
					<?php foreach ( $labels as $k => $label ) : ?>
						<label class="brownie-conn-choice"><input type="radio" name="brownie_conn_ai" value="<?php echo esc_attr( $k ); ?>" <?php checked( $ai, $k ); ?> /><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>

				<?php // Claude Code and Codex: install the skill once, then pair with a key. ?>
				<div class="brownie-conn-panel" data-conn-ai="claude-code codex">
					<h4><?php esc_html_e( 'Step 2: Connect Claude Code or Codex', 'brownie' ); ?></h4>
					<p><strong><?php esc_html_e( 'First time only:', 'brownie' ); ?></strong> <?php esc_html_e( 'copy the setup message and paste it into the AI chat. The AI saves and runs the installer for you.', 'brownie' ); ?></p>
					<p><button type="button" class="button" data-brownie-copy="#br_conn_setup_msg"><?php esc_html_e( 'Copy setup message', 'brownie' ); ?></button></p>
					<details class="brownie-fold"><summary><?php esc_html_e( 'Show the script', 'brownie' ); ?></summary>
						<textarea id="br_conn_setup_msg" rows="5" readonly class="large-text code" onclick="this.select();"><?php echo esc_textarea( $msg ); ?></textarea>
					</details>
					<?php self::render_pair_step( $w, array( 'claude-code', 'codex' ), 'claude-code', $key_ai ); ?>
				</div>

				<?php // DSH: pairing key only. ?>
				<div class="brownie-conn-panel" data-conn-ai="dsh">
					<h4><?php esc_html_e( 'Step 2: Connect DSH', 'brownie' ); ?></h4>
					<?php self::render_pair_step( $w, array( 'dsh' ), 'dsh', 'DSH' ); ?>
				</div>

				<?php // Claude Desktop: create a connection and copy the JSON. ?>
				<div class="brownie-conn-panel" data-conn-ai="claude-desktop">
					<h4><?php esc_html_e( 'Step 2: Connect Claude Desktop', 'brownie' ); ?></h4>
					<?php self::render_pw_step( $w, $ai_uid, 'claude-desktop', 'claude-desktop' ); ?>
				</div>

				<?php // Other app: create a connection and copy the standard MCP JSON. ?>
				<div class="brownie-conn-panel" data-conn-ai="other">
					<h4><?php esc_html_e( 'Step 2: Connect another app', 'brownie' ); ?></h4>
					<?php self::render_pw_step( $w, $ai_uid, 'custom', 'other' ); ?>
				</div>

				<?php if ( is_string( $w['hash'] ) && '' !== $w['hash'] ) : ?>
					<div class="brownie-conn-live" data-hash="<?php echo esc_attr( $w['hash'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'brownie_pairing_status' ) ); ?>" data-secs="<?php echo esc_attr( (string) max( 1, min( 60, (int) $w['expires'] - time() ) ) ); ?>">
						<h4><?php esc_html_e( 'Step 3: Live status', 'brownie' ); ?></h4>
						<div class="brownie-conn-bar"><i></i></div>
						<p class="brownie-conn-live-msg" aria-live="polite"><?php esc_html_e( 'Waiting for the AI to use the key…', 'brownie' ); ?> <span class="brownie-conn-secs"></span></p>
						<a class="button" href="<?php echo esc_url( $w['reload'] ); ?>" hidden><?php esc_html_e( 'Reload connections', 'brownie' ); ?></a>
					</div>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	// Render "Then: Create pairing key" for one panel, plus the new key when it belongs to this panel.
	private static function render_pair_step( array $w, array $ais, string $default_ai, string $ai_label ): void {
		$mine = in_array( (string) $w['ai'], $ais, true ) || ( '' === (string) $w['ai'] && $default_ai === $ais[0] );
		?>
		<p><strong><?php echo esc_html( 'dsh' === $default_ai ? __( 'Create a pairing key:', 'brownie' ) : __( 'Then:', 'brownie' ) ); ?></strong></p>
		<form method="post" action="<?php echo esc_url( $w['form_url'] ); ?>">
			<?php wp_nonce_field( 'brownie_create_pairing' ); ?>
			<input type="hidden" name="brownie_connect_action" value="create_pairing" />
			<input type="hidden" name="connect_ai" value="<?php echo esc_attr( $default_ai ); ?>" data-conn-ai-field />
			<button type="submit" class="button button-primary" <?php disabled( ! $w['can_pair'] ); ?>><?php esc_html_e( 'Create pairing key', 'brownie' ); ?></button>
		</form>
		<?php if ( $mine && is_string( $w['key'] ) && '' !== $w['key'] ) : ?>
			<div class="brownie-conn-key">
				<code id="br_pair_key"><?php echo esc_html( $w['key'] ); ?></code>
				<p><button type="button" class="button button-small" data-brownie-copy="#br_pair_key"><?php esc_html_e( 'Copy pairing key', 'brownie' ); ?></button></p>
				<p><?php esc_html_e( 'Paste this into', 'brownie' ); ?> <strong data-conn-ai-name><?php echo esc_html( $ai_label ); ?></strong> <?php esc_html_e( 'and say:', 'brownie' ); ?> <em><?php esc_html_e( 'connect Brownie with this key.', 'brownie' ); ?></em>
				</p>
				<p class="description"><?php esc_html_e( 'The key works once and expires in 60 seconds. It will not be shown again. Treat it like a temporary password.', 'brownie' ); ?></p>
			</div>
		<?php endif; ?>
		<?php
	}

	// Render "Create connection" for Claude Desktop / Other app and the one copy box after it is made.
	private static function render_pw_step( array $w, int $ai_uid, string $harness, string $ai_key ): void {
		if ( $ai_uid > 0 ) :
			?>
			<form method="post" action="<?php echo esc_url( $w['form_url'] ); ?>">
				<?php wp_nonce_field( 'brownie_connect_app_pw_' . $ai_uid ); ?>
				<input type="hidden" name="brownie_connect_action" value="create_app_pw" />
				<input type="hidden" name="connect_user_id" value="<?php echo esc_attr( (string) $ai_uid ); ?>" />
				<input type="hidden" name="connect_harness" value="<?php echo esc_attr( $harness ); ?>" />
				<input type="hidden" name="connect_ai" value="<?php echo esc_attr( $ai_key ); ?>" />
				<input type="hidden" name="connect_wizard" value="1" />
				<button type="submit" class="button button-primary" <?php disabled( ! $w['can_pw'] ); ?>><?php esc_html_e( 'Create connection', 'brownie' ); ?></button>
			</form>
			<?php
		else :
			echo '<p class="description">' . esc_html__( 'Create the brownie-ai account first (see above).', 'brownie' ) . '</p>';
		endif;
		if ( $w['pw_done'] !== $harness || ! is_string( $w['bearer'] ) ) {
			return;
		}
		$name = 'brownie_' . $w['slug'];
		if ( 'claude-desktop' === $harness ) {
			$cfg = array( 'mcpServers' => array( $name => array( 'command' => 'npx', 'args' => array( '-y', 'mcp-remote@0.17.4', $w['mcp_url'], '--header', 'Authorization:${BROWNIE_AUTH}' ), 'env' => array( 'BROWNIE_AUTH' => 'Bearer ' . $w['bearer'] ) ) ) );
		} else {
			$cfg = array( 'mcpServers' => array( $name => array( 'url' => $w['mcp_url'], 'headers' => array( 'Authorization' => 'Bearer ' . $w['bearer'], 'X-Brownie-AI' => 'MCP client' ) ) ) );
		}
		?>
		<div class="brownie-conn-key">
			<p><strong><?php esc_html_e( 'Copy now — this will not be shown again.', 'brownie' ); ?></strong></p>
			<textarea id="br_conn_json_<?php echo esc_attr( $ai_key ); ?>" rows="8" readonly class="large-text code"><?php echo esc_textarea( (string) wp_json_encode( $cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
			<p><button type="button" class="button button-small" data-brownie-copy="#br_conn_json_<?php echo esc_attr( $ai_key ); ?>"><?php esc_html_e( 'Copy JSON', 'brownie' ); ?></button></p>
			<?php if ( 'claude-desktop' === $harness ) : ?>
				<p><?php esc_html_e( 'Paste it into your Claude Desktop config file (merge it with what is there), save, then restart Claude Desktop.', 'brownie' ); ?><br /><code>Windows: %APPDATA%\Claude\claude_desktop_config.json</code><br /><code>macOS: ~/Library/Application Support/Claude/claude_desktop_config.json</code></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Paste it into your app\'s MCP settings. If your app uses "servers" instead of "mcpServers" (for example VS Code), rename that line.', 'brownie' ); ?></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'This text contains your access token. Do not share it, and revoke the connection above if it leaks.', 'brownie' ); ?></p>
		</div>
		<?php
	}

	// Render the Connections -> AI connections tab.
	public static function render_connect_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$selected_user_id      = isset( $_REQUEST['connect_user_id'] ) ? (int) $_REQUEST['connect_user_id'] : 0;
		$selected_harness      = isset( $_REQUEST['connect_harness'] ) ? sanitize_key( wp_unslash( $_REQUEST['connect_harness'] ) ) : 'claude-code';
		$generated_pw          = null;
		$generated_bearer      = null;
		$generated_harness     = $selected_harness;
		$generated_pairing_key = null;
		$generated_pairing_hash = '';
		// Expiry time of a pairing key made on this request (0 when none was made).
		$generated_pairing_exp = 0;
		$from_wizard           = false;
		// Which AI the wizard was working on (keeps the right choice selected after a form post).
		$wizard_ai             = isset( $_POST['connect_ai'] ) ? sanitize_key( wp_unslash( $_POST['connect_ai'] ) ) : '';
		if ( ! in_array( $wizard_ai, array( 'claude-code', 'claude-desktop', 'codex', 'dsh', 'other' ), true ) ) {
			$wizard_ai = '';
		}
		$test_result           = null;
		$app_pw_avail          = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		// Whether pairing over this site's URL is allowed (HTTPS or a local/private host).
		$http_pair_ok          = Brownie_App_Connections::http_pairing_allowed();

		if ( isset( $_POST['brownie_connect_action'] ) ) {
			$act = sanitize_key( wp_unslash( $_POST['brownie_connect_action'] ) );
			if ( 'create_user' === $act ) {
				check_admin_referer( 'brownie_connect_create_user' );
				if ( ! current_user_can( 'create_users' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to create users.', 'brownie' ) );
				} elseif ( get_user_by( 'login', 'brownie-ai' ) ) {
					$u                = get_user_by( 'login', 'brownie-ai' );
					$selected_user_id = $u ? (int) $u->ID : 0;
					Brownie_Admin::set_notice( __( 'User "brownie-ai" already exists and has been selected.', 'brownie' ) );
				} else {
					$raw_email = isset( $_POST['ai_email'] ) ? trim( (string) wp_unslash( $_POST['ai_email'] ) ) : '';
					if ( '' !== $raw_email ) {
						$clean_email = sanitize_email( $raw_email );
						if ( '' === $clean_email || ! is_email( $clean_email ) ) {
							Brownie_Admin::set_notice( __( 'Please enter a valid email address, or leave it blank to use a generated local address.', 'brownie' ) );
							$clean_email = '';
						}
					} else {
						$host        = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
						$safe_host   = ( '' !== $host && false === filter_var( $host, FILTER_VALIDATE_IP ) ) ? sanitize_text_field( $host ) : 'site.local';
						$clean_email = 'brownie-ai@' . $safe_host . '.invalid';
						if ( ! is_email( $clean_email ) ) {
							$clean_email = 'brownie-ai@site.local.invalid';
						}
					}

					if ( '' !== $clean_email ) {
						$uid = wp_insert_user(
							array(
								'user_login' => 'brownie-ai',
								'user_pass'  => wp_generate_password( 24, true, true ),
								'user_email' => $clean_email,
								'role'       => 'editor',
							)
						);
						if ( is_wp_error( $uid ) ) {
							Brownie_Admin::set_notice( $uid->get_error_message() );
						} else {
							$selected_user_id = (int) $uid;
							Brownie_Admin::set_notice( __( 'Created user "brownie-ai" (Editor role).', 'brownie' ) );
						}
					}
				}
			} elseif ( 'create_app_pw' === $act && $selected_user_id > 0 ) {
				check_admin_referer( 'brownie_connect_app_pw_' . $selected_user_id );
				$harness_key       = isset( $_POST['connect_harness'] ) ? sanitize_key( wp_unslash( $_POST['connect_harness'] ) ) : 'custom';
				$harness_meta      = Brownie_App_Connections::get_harness( $harness_key );
				$generated_harness = $harness_meta['key'];
				$selected_harness  = $harness_meta['key'];
				if ( ! current_user_can( 'edit_user', $selected_user_id ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to edit that user.', 'brownie' ) );
				} elseif ( ! class_exists( 'WP_Application_Passwords' ) || ! wp_is_application_passwords_available() ) {
					Brownie_Admin::set_notice( __( 'Application Passwords are not available on this site.', 'brownie' ) );
				} else {
					$pw_label = sprintf( 'Brownie for %s - %s', $harness_meta['label'], wp_date( 'Y-m-d' ) );
					$created  = WP_Application_Passwords::create_new_application_password(
						$selected_user_id,
						array(
							'name'   => $pw_label,
							'app_id' => $harness_meta['app_id'],
						)
					);
					if ( is_wp_error( $created ) ) {
						Brownie_Admin::set_notice( $created->get_error_message() );
					} else {
						$user_obj         = get_userdata( $selected_user_id );
						$generated_pw     = WP_Application_Passwords::chunk_password( $created[0] );
						$generated_bearer = $user_obj ? Brownie_App_Connections::encode_bearer_token( $user_obj->user_login, (string) $created[0] ) : null;
						// A connection made from the wizard shows only its one copy box (raw secrets stay out of the main path).
						$from_wizard      = ! empty( $_POST['connect_wizard'] );
						// A connection made from the wizard shows only its one copy box (raw secrets stay out of the main path).
						$from_wizard      = ! empty( $_POST['connect_wizard'] );
					}
				}
			} elseif ( 'create_pairing' === $act ) {
				check_admin_referer( 'brownie_create_pairing' );
				$ai_user = get_user_by( 'login', 'brownie-ai' );
				if ( ! current_user_can( 'manage_options' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to create a pairing code.', 'brownie' ) );
				} elseif ( ! $http_pair_ok || ! $app_pw_avail ) {
					Brownie_Admin::set_notice( __( 'Pairing needs HTTPS and WordPress Application Passwords.', 'brownie' ) );
				} elseif ( ! $ai_user || ! in_array( 'editor', (array) $ai_user->roles, true ) || in_array( 'administrator', (array) $ai_user->roles, true ) ) {
					Brownie_Admin::set_notice( __( 'Create or select the brownie-ai Editor account before making a pairing key.', 'brownie' ) );
				} else {
					try {
						$pairing               = Brownie_App_Connections::make_pairing_key( get_current_user_id() );
						$generated_pairing_key = $pairing['key'];
						$generated_pairing_hash = (string) $pairing['hash'];
						$generated_pairing_exp = (int) $pairing['expires'];
						$generated_pairing_hash = (string) $pairing['hash'];
					} catch ( Throwable $error ) {
						unset( $error );
						Brownie_Admin::set_notice( __( 'Brownie could not create a pairing code. Please try again.', 'brownie' ) );
					}
				}
			} elseif ( 'cancel_pairing' === $act ) {
				$pairing_hash = isset( $_POST['pairing_hash'] ) && is_string( $_POST['pairing_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['pairing_hash'] ) ) : '';
				check_admin_referer( 'brownie_pair_cancel_' . $pairing_hash );
				Brownie_Admin::set_notice( Brownie_App_Connections::cancel_pairing( $pairing_hash ) ? __( 'Unused pairing code cancelled.', 'brownie' ) : __( 'That pairing code was already used or expired.', 'brownie' ) );
			} elseif ( 'revoke_connection' === $act ) {
				$connection_user_id = isset( $_POST['connection_user_id'] ) ? absint( $_POST['connection_user_id'] ) : 0;
				$connection_uuid    = isset( $_POST['connection_uuid'] ) && is_string( $_POST['connection_uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['connection_uuid'] ) ) : '';
				check_admin_referer( 'brownie_revoke_connection_' . $connection_user_id . '_' . $connection_uuid );
				if ( ! current_user_can( 'manage_options' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to revoke Brownie connections.', 'brownie' ) );
				} else {
					$revoked = Brownie_App_Connections::revoke_connected_password( $connection_user_id, $connection_uuid );
					Brownie_Admin::set_notice( is_wp_error( $revoked ) ? $revoked->get_error_message() : __( 'Brownie connection revoked. The AI can no longer access this site.', 'brownie' ) );
				}
			} elseif ( 'test_connection' === $act && $selected_user_id > 0 ) {
				check_admin_referer( 'brownie_connect_test_' . $selected_user_id );
				$prev_user_id = get_current_user_id();
				wp_set_current_user( $selected_user_id );
				try {
					$test_result = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => 'ConnectTest' ) );
				} finally {
					wp_set_current_user( $prev_user_id );
				}
			}
		}

		$users = get_users(
			array(
				'role__in' => array( 'editor', 'administrator' ),
				'orderby'  => 'login',
			)
		);
		if ( 0 === $selected_user_id ) {
			$ai_u = get_user_by( 'login', 'brownie-ai' );
			if ( $ai_u ) {
				$selected_user_id = (int) $ai_u->ID;
			} elseif ( ! empty( $users ) ) {
				$selected_user_id = (int) $users[0]->ID;
			}
		}
		$selected_user = $selected_user_id > 0 ? get_userdata( $selected_user_id ) : false;
		$rest_base     = rest_url( 'brownie/v1/' );
		$mcp_url       = rest_url( 'brownie/v1/mcp' );
		$user_login    = $selected_user ? $selected_user->user_login : 'brownie-ai';
		$site_slug     = Brownie_App_Connections::site_slug_for_host( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$pair_user = get_user_by( 'login', 'brownie-ai' );
		$pair_ok   = $pair_user && in_array( 'editor', (array) $pair_user->roles, true ) && ! in_array( 'administrator', (array) $pair_user->roles, true );
		if ( null !== $generated_pairing_key || null !== $generated_pw ) {
			nocache_headers();
		}
		?>
		<?php $this_url = admin_url( 'admin.php?page=brownie-connect&tab=ai' ); ?>
		<div class="brownie-tab-body">
			<?php if ( ! $http_pair_ok ) : ?>
				<div class="notice notice-warning"><p><strong><?php esc_html_e( 'Warning:', 'brownie' ); ?></strong> <?php esc_html_e( 'This site does not appear to use HTTPS. WordPress disables Application Passwords over plain HTTP by default, and sending credentials without HTTPS is unsafe. If this is a trusted private network, you can allow pairing by adding define( \'BROWNIE_ALLOW_HTTP_PAIRING\', true ); to wp-config.php.', 'brownie' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $app_pw_avail ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'WordPress Application Passwords are currently unavailable on this site.', 'brownie' ); ?></p></div>
			<?php endif; ?>

			<?php // Section 1: one card per connected AI. ?>
			<h3 class="brownie-conn-h"><?php esc_html_e( 'Your connected AIs', 'brownie' ); ?></h3>
			<?php self::render_connection_cards(); ?>

			<?php // Section 2: the connect wizard (a fold, so it also works without JavaScript). ?>
			<?php
			$wizard_open = $wizard_ai || null !== $generated_pairing_key || null !== $generated_pw || ( isset( $_POST['brownie_connect_action'] ) && 'create_user' === $_POST['brownie_connect_action'] );
			self::render_connect_wizard(
				array(
					'open'      => (bool) $wizard_open,
					'ai'        => $wizard_ai,
					'pair_ok'   => (bool) $pair_ok,
					'can_pair'  => $pair_ok && $http_pair_ok && $app_pw_avail,
					'can_pw'    => $pair_ok && $app_pw_avail,
					'pair_user' => $pair_user,
					'key'       => $generated_pairing_key,
					'hash'      => $generated_pairing_hash,
					'expires'   => $generated_pairing_exp,
					'pw_done'   => $from_wizard && null !== $generated_bearer ? $generated_harness : '',
					'bearer'    => $generated_bearer,
					'mcp_url'   => $mcp_url,
					'slug'      => $site_slug,
					'form_url'  => $this_url . '#brownie-conn-wizard',
					'reload'    => $this_url,
				)
			);
			?>

			<?php // Section 3: latest access events, the rest in a fold. ?>
			<h3 class="brownie-conn-h"><?php esc_html_e( 'Recent access history', 'brownie' ); ?></h3>
			<div class="brownie-box">
				<?php if ( 'none' === ( brownie_get_settings()['trusted_proxy_header'] ?? 'none' ) ) : ?>
					<p class="description"><?php esc_html_e( 'If your site is behind a proxy, this may be the proxy\'s IP.', 'brownie' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-settings&tab=advanced' ) ); ?>"><?php esc_html_e( 'Settings → Advanced', 'brownie' ); ?></a></p>
				<?php endif; ?>
				<?php Brownie_App_Connections::render_history_table( 5 ); ?>
				<p class="description"><?php esc_html_e( 'AI and device names are supplied by the connecting software and are not verified identities.', 'brownie' ); ?></p>
			</div>

			<?php // Section 4: Advanced (the old manual setup, pairing notes and the full installer). ?>
			<details class="brownie-fold brownie-box brownie-conn-adv" id="brownie-conn-advanced"<?php echo ( isset( $_GET['connect_user_id'] ) || ( null !== $generated_pw && ! $from_wizard ) || null !== $test_result ) ? ' open' : ''; ?>>
				<summary><strong><?php esc_html_e( 'Advanced', 'brownie' ); ?></strong> <span class="description"><?php esc_html_e( 'manual tokens, config snippets, pairing notes and the full skill installer', 'brownie' ); ?></span></summary>
				<div>
					<h4><?php esc_html_e( 'Pairing over HTTP', 'brownie' ); ?></h4>
					<p class="description"><?php esc_html_e( 'A pairing key is single-use and expires after 60 seconds. It never contains the long-term Application Password. Pairing needs HTTPS (or a local/private host) and always uses the brownie-ai Editor account.', 'brownie' ); ?></p>
					<?php Brownie_App_Connections::render_unused_pairings(); ?>
					<h4><?php esc_html_e( 'Full skill installer (Claude Code and Codex)', 'brownie' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Save this Python 3 script as brownie_skill_installer.py and run it. It works on Windows, macOS, and Linux and installs the skill into both ~/.claude/skills/ and ~/.codex/skills/. It contains no pairing keys or credentials.', 'brownie' ); ?></p>
					<textarea id="br_skill_installer" rows="6" readonly class="large-text code" onclick="this.select();"><?php echo esc_textarea( self::build_skill_installer_script() ); ?></textarea>
					<p><button type="button" class="button button-small" data-brownie-copy="#br_skill_installer"><?php esc_html_e( 'Copy installer script', 'brownie' ); ?></button></p>
			<h4><?php esc_html_e( 'Manual MCP / REST setup (Claude Code, Codex, Cursor, VS Code)', 'brownie' ); ?></h4>
				<div class="brownie-conn-manual">
				<p class="description"><?php esc_html_e( 'Prefer a direct MCP URL + Bearer token snippet instead of the guided steps? Generate a scoped credential below for any harness.', 'brownie' ); ?></p>

				<form method="get" style="margin-bottom:12px;">
					<input type="hidden" name="page" value="brownie-connect" />
					<input type="hidden" name="tab" value="ai" />
					<label for="connect_user_id"><strong><?php esc_html_e( 'User:', 'brownie' ); ?></strong></label>
					<select id="connect_user_id" name="connect_user_id" onchange="this.form.submit()">
						<?php foreach ( $users as $u ) : ?>
							<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( $selected_user_id, (int) $u->ID ); ?>>
								<?php echo esc_html( $u->user_login . ' (' . implode( ', ', (array) $u->roles ) . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</form>

				<?php if ( $selected_user && in_array( 'administrator', (array) $selected_user->roles, true ) ) : ?>
					<?php // Warn (without blocking) when the chosen account is an Administrator. ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'This user is an Administrator. The AI will be able to run admin-only Brownie tools (for example Security Check). Use the brownie-ai Editor account unless you need that.', 'brownie' ); ?></p></div>
				<?php endif; ?>

				<?php if ( $selected_user && $app_pw_avail ) : ?>
					<form method="post" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
						<?php wp_nonce_field( 'brownie_connect_app_pw_' . $selected_user_id ); ?>
						<input type="hidden" name="brownie_connect_action" value="create_app_pw" />
						<input type="hidden" name="connect_user_id" value="<?php echo esc_attr( (string) $selected_user_id ); ?>" />
						<label for="connect_harness"><strong><?php esc_html_e( 'AI Harness:', 'brownie' ); ?></strong></label>
						<select id="connect_harness" name="connect_harness">
							<?php foreach ( Brownie_App_Connections::harness_definitions() as $h_key => $h_meta ) : ?>
								<option value="<?php echo esc_attr( $h_key ); ?>" <?php selected( $selected_harness, $h_key ); ?>><?php echo esc_html( $h_meta['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Generate scoped token & snippet', 'brownie' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( null !== $generated_pw && ! $from_wizard ) : ?>
					<div class="brownie-box" style="margin-top:12px; border-left:4px solid #2271b1;">
						<p><strong><?php esc_html_e( 'Copy now — these credentials will not be shown again.', 'brownie' ); ?></strong></p>
						<?php if ( 'claude-code' === $generated_harness && null !== $generated_bearer ) : ?>
							<?php $cmd = sprintf( 'claude mcp add --transport http --scope user brownie_%s %s --header "Authorization: Bearer %s" --header "X-Brownie-AI: Claude Code"', $site_slug, $mcp_url, $generated_bearer ); ?>
							<p><strong><?php esc_html_e( 'Claude Code (one-line terminal command):', 'brownie' ); ?></strong></p>
							<textarea id="br_snippet_cmd" rows="3" readonly class="large-text code"><?php echo esc_textarea( $cmd ); ?></textarea>
							<p><button type="button" class="button button-small" data-brownie-copy="#br_snippet_cmd"><?php esc_html_e( 'Copy command', 'brownie' ); ?></button></p>
						<?php elseif ( 'codex' === $generated_harness && null !== $generated_bearer ) : ?>
							<?php
							$env_var    = 'BROWNIE_' . strtoupper( preg_replace( '/[^A-Z0-9]/i', '_', $site_slug ) ) . '_TOKEN';
							$codex_cli  = sprintf( "export %s='%s'\ncodex mcp add brownie_%s --url %s --bearer-token-env-var %s", $env_var, $generated_bearer, $site_slug, $mcp_url, $env_var );
							$codex_toml = sprintf( "[mcp_servers.brownie_%s]\nurl = \"%s\"\nhttp_headers = { \"Authorization\" = \"Bearer %s\", \"X-Brownie-AI\" = \"OpenAI Codex\" }", $site_slug, $mcp_url, $generated_bearer );
							?>
							<p><strong><?php esc_html_e( 'OpenAI Codex CLI:', 'brownie' ); ?></strong></p>
							<textarea id="br_snippet_cmd" rows="3" readonly class="large-text code"><?php echo esc_textarea( $codex_cli ); ?></textarea>
							<p><button type="button" class="button button-small" data-brownie-copy="#br_snippet_cmd"><?php esc_html_e( 'Copy CLI command', 'brownie' ); ?></button></p>
							<p><strong><?php esc_html_e( 'Or add to ~/.codex/config.toml (for Codex Desktop / IDE / CLI):', 'brownie' ); ?></strong></p>
							<textarea id="br_snippet_toml" rows="4" readonly class="large-text code"><?php echo esc_textarea( $codex_toml ); ?></textarea>
							<p><button type="button" class="button button-small" data-brownie-copy="#br_snippet_toml"><?php esc_html_e( 'Copy config.toml block', 'brownie' ); ?></button></p>
						<?php elseif ( in_array( $generated_harness, array( 'cursor', 'claude-desktop' ), true ) && null !== $generated_bearer ) : ?>
							<?php
							$json_cfg = ( 'claude-desktop' === $generated_harness )
								? wp_json_encode( array( 'mcpServers' => array( 'brownie_' . $site_slug => array( 'command' => 'npx', 'args' => array( '-y', 'mcp-remote@0.17.4', $mcp_url, '--header', 'Authorization:${BROWNIE_AUTH}' ), 'env' => array( 'BROWNIE_AUTH' => 'Bearer ' . $generated_bearer ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
								: wp_json_encode( array( 'mcpServers' => array( 'brownie_' . $site_slug => array( 'url' => $mcp_url, 'headers' => array( 'Authorization' => 'Bearer ' . $generated_bearer, 'X-Brownie-AI' => 'Cursor' ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
							?>
							<p><strong><?php esc_html_e( 'MCP JSON configuration:', 'brownie' ); ?></strong></p>
							<textarea id="br_snippet_json" rows="7" readonly class="large-text code"><?php echo esc_textarea( (string) $json_cfg ); ?></textarea>
							<p><button type="button" class="button button-small" data-brownie-copy="#br_snippet_json"><?php esc_html_e( 'Copy JSON', 'brownie' ); ?></button></p>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'These commands contain your token. Your terminal may save them in its history. To avoid that, use "Connect an AI" above: the pairing script adds the token without it appearing in your terminal history.', 'brownie' ); ?></p>

						<p>
							<strong><?php esc_html_e( 'Application Password:', 'brownie' ); ?></strong>
							<code id="br_app_pw"><?php echo esc_html( $generated_pw ); ?></code>
							<button type="button" class="button button-small" data-brownie-copy="#br_app_pw"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
						</p>
						<?php if ( null !== $generated_bearer ) : ?>
							<p>
								<strong><?php esc_html_e( 'Bearer Token:', 'brownie' ); ?></strong>
								<code id="br_bearer_tok" style="overflow-wrap:anywhere;"><?php echo esc_html( $generated_bearer ); ?></code>
								<button type="button" class="button button-small" data-brownie-copy="#br_bearer_tok"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
							</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<table class="form-table" style="margin-top:12px;">
					<tr>
						<th><?php esc_html_e( 'Built-in MCP URL', 'brownie' ); ?></th>
						<td><code><?php echo esc_html( $mcp_url ); ?></code> <span class="description"><?php esc_html_e( '(Streamable HTTP, no external MCP plugin required)', 'brownie' ); ?></span></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'REST Base URL', 'brownie' ); ?></th>
						<td><code><?php echo esc_html( $rest_base ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Username', 'brownie' ); ?></th>
						<td><code><?php echo esc_html( $user_login ); ?></code></td>
					</tr>
				</table>

				<?php if ( $selected_user ) : ?>
					<form method="post">
						<?php wp_nonce_field( 'brownie_connect_test_' . $selected_user_id ); ?>
						<input type="hidden" name="brownie_connect_action" value="test_connection" />
						<input type="hidden" name="connect_user_id" value="<?php echo esc_attr( (string) $selected_user_id ); ?>" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Test user permissions', 'brownie' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( null !== $test_result ) : ?>
					<div style="margin-top:12px;">
						<?php Brownie_Admin::render_result_box( $test_result, __( 'Connection Test Result', 'brownie' ) ); ?>
					</div>
				<?php endif; ?>
			</div>
				</div>
			</details>
		</div>
		<?php
	}
}
