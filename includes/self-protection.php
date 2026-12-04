<?php
// Brownie for WordPress: Self-protection (crash guard, error limit, watchdog, alerts).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 05: SELF-PROTECTION (CRASH GUARD, ERROR LIMIT, WATCHDOG, ALERTS) ===================== */

class Brownie_Guard {

	// Record the currently executing tool so fatal shutdowns can disable it.
	public static function set_inflight( string $tool_id ): void {
		update_option(
			'brownie_inflight',
			array(
				'tool'    => $tool_id,
				'started' => time(),
			),
			false
		);
	}

	// Clear the in-flight execution marker after a tool completes.
	public static function clear_inflight(): void {
		delete_option( 'brownie_inflight' );
	}

	// Refresh the in-flight timestamp during long healthy scans.
	public static function touch_inflight(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( is_array( $inflight ) && ! empty( $inflight['tool'] ) ) {
			$inflight['started'] = time();
			update_option( 'brownie_inflight', $inflight, false );
		}
	}

	// Check a live frontend URL and return an error message or empty string when healthy.
	public static function check_url( string $target, bool $must_exist, ?bool &$network_error = null ): string {
		$network_error = false;
		$response      = wp_remote_get(
			add_query_arg( 'brownie_check', time() . wp_rand( 100, 999 ), $target ),
			array(
				'timeout'     => 8,
				'redirection' => 3,
			)
		);
		if ( is_wp_error( $response ) ) {
			$network_error = true;
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code >= 500 ) {
			return sprintf( 'HTTP %d', $code );
		}
		if ( 404 === $code && $must_exist ) {
			return 'HTTP 404';
		}
		if ( $code >= 200 && $code < 300 && strlen( $body ) < 500 ) {
			return sprintf( 'Response body too short (%d bytes)', strlen( $body ) );
		}
		if ( false !== stripos( $body, 'There has been a critical error' ) ) {
			return 'Critical error text detected in response';
		}
		return '';
	}

	// Catch fatal errors during tool execution and disable the offending tool.
	public static function on_shutdown(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( ! is_array( $inflight ) || empty( $inflight['tool'] ) ) {
			return;
		}
		$err = error_get_last();
		if ( ! is_array( $err ) ) {
			return;
		}
		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR );
		if ( in_array( (int) $err['type'], $fatal_types, true ) ) {
			$msg = sprintf( '%s (%s:%d)', $err['message'] ?? 'Fatal error', basename( (string) ( $err['file'] ?? '' ) ), (int) ( $err['line'] ?? 0 ) );
			self::disable_tool( (string) $inflight['tool'], 'crash', $msg );
			self::clear_inflight();
		}
	}

	// Disable tools whose in-flight marker exceeded 120 seconds without completing.
	public static function check_stale_inflight(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( ! is_array( $inflight ) || empty( $inflight['tool'] ) || empty( $inflight['started'] ) ) {
			return;
		}
		if ( ( time() - (int) $inflight['started'] ) > 120 ) {
			self::disable_tool(
				(string) $inflight['tool'],
				'crash',
				__( 'Tool did not finish within 120 seconds (request died or timed out).', 'brownie' )
			);
			self::clear_inflight();
		}
	}

	// Track tool errors within a 60-minute window and disable after 5 errors.
	public static function record_error( string $tool_id, string $message ): void {
		$guard = brownie_get_guard();
		$now   = time();
		$list  = isset( $guard['errors'][ $tool_id ] ) && is_array( $guard['errors'][ $tool_id ] ) ? $guard['errors'][ $tool_id ] : array();
		$list  = array_values(
			array_filter(
				$list,
				static function ( $ts ) use ( $now ) {
					return ( $now - (int) $ts ) <= 3600;
				}
			)
		);
		$list[]                      = $now;
		$guard['errors'][ $tool_id ] = $list;
		brownie_update_guard( $guard );

		if ( count( $list ) >= 5 ) {
			self::disable_tool( $tool_id, 'too_many_errors', $message );
		}
	}

	// Mark a tool disabled by self-protection and record an incident.
	public static function disable_tool( string $tool_id, string $reason, string $message ): void {
		$guard = brownie_get_guard();

		$guard['disabled'][ $tool_id ] = array(
			'reason'  => $reason,
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'message' => substr( $message, 0, 500 ),
		);
		brownie_update_guard( $guard );

		$summary = ( 'crash' === $reason )
			? sprintf( __( 'Tool "%1$s" crashed and was disabled: %2$s', 'brownie' ), $tool_id, $message )
			: sprintf( __( 'Tool "%1$s" hit 5 errors in 60 minutes and was disabled: %2$s', 'brownie' ), $tool_id, $message );

		self::record_incident(
			array(
				'type'    => $reason,
				'tool'    => $tool_id,
				'job_id'  => '',
				'message' => $summary,
			)
		);
	}

	// Re-enable a guard-disabled tool and reset its recent error counter.
	public static function enable_tool( string $tool_id ): void {
		$guard = brownie_get_guard();
		unset( $guard['disabled'][ $tool_id ] );
		unset( $guard['errors'][ $tool_id ] );
		brownie_update_guard( $guard );
	}

	// Record a self-protection incident and send a throttled alert email.
	public static function record_incident( array $incident ): void {
		$guard = brownie_get_guard();
		$entry = array(
			'id'        => 'inc_' . bin2hex( random_bytes( 6 ) ),
			'type'      => (string) ( $incident['type'] ?? 'alert' ),
			'tool'      => (string) ( $incident['tool'] ?? '' ),
			'job_id'    => (string) ( $incident['job_id'] ?? '' ),
			'message'   => (string) ( $incident['message'] ?? '' ),
			'time'      => gmdate( 'Y-m-d H:i:s' ),
			'dismissed' => false,
		);

		array_unshift( $guard['incidents'], $entry );
		$guard['incidents'] = array_slice( $guard['incidents'], 0, 50 );
		brownie_update_guard( $guard );

		self::send_alert_email( $entry );
	}

	// Dismiss an open guard incident notice.
	public static function dismiss_incident( string $incident_id ): void {
		$guard = brownie_get_guard();
		foreach ( $guard['incidents'] as &$inc ) {
			if ( isset( $inc['id'] ) && $inc['id'] === $incident_id ) {
				$inc['dismissed'] = true;
			}
		}
		unset( $inc );
		brownie_update_guard( $guard );
	}

	// Verify live frontend pages touched by a job and auto-undo plus pause on failure.
	public static function run_watchdog( string $job_id ): array {
		global $wpdb;

		self::clear_inflight();

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM `{$log_table}` WHERE job_id = %s AND object_type = %s AND status = %s LIMIT 15", $job_id, 'post', 'applied' ) );

		$urls = array(
			array(
				'url'        => home_url( '/' ),
				'must_exist' => true,
			),
		);

		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $pid ) {
				if ( count( $urls ) >= 10 ) {
					break;
				}
				$pid  = (int) $pid;
				$post = get_post( $pid );
				if ( ! $post ) {
					continue;
				}
				$permalink = get_permalink( $pid );
				if ( ! $permalink ) {
					continue;
				}
				$exists = false;
				foreach ( $urls as $u ) {
					if ( $u['url'] === $permalink ) {
						$exists = true;
						break;
					}
				}
				if ( ! $exists ) {
					$urls[] = array(
						'url'        => $permalink,
						'must_exist' => ( 'publish' === $post->post_status ),
					);
				}
			}
		}

		$builtin_types = Brownie_Registry::builtin_object_types();
		$type_marks    = implode( ',', array_fill( 0, count( $builtin_types ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ext_rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT object_type, object_id, object_key FROM `{$log_table}` WHERE job_id = %s AND status = %s AND object_type NOT IN ({$type_marks}) LIMIT 50", array_merge( array( $job_id, 'applied' ), $builtin_types ) ), ARRAY_A );
		if ( is_array( $ext_rows ) && ! empty( $ext_rows ) ) {
			$by_type      = array();
			$keys_by_type = array();
			foreach ( $ext_rows as $er ) {
				$ot = sanitize_key( (string) ( $er['object_type'] ?? '' ) );
				if ( '' !== $ot ) {
					$by_type[ $ot ][] = (int) ( $er['object_id'] ?? 0 );
					if ( '' !== (string) ( $er['object_key'] ?? '' ) ) {
						$keys_by_type[ $ot ][] = (string) $er['object_key'];
					}
				}
			}
			$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			foreach ( $by_type as $ot => $obj_ids ) {
				if ( count( $urls ) >= 15 ) {
					break;
				}
				$ext = Brownie_Registry::get_extension_for_object_type( $ot );
				if ( ! $ext || empty( $ext['watchdog_urls'] ) || ! is_callable( $ext['watchdog_urls'] ) ) {
					continue;
				}
				try {
					$extra = call_user_func( $ext['watchdog_urls'], array_values( array_unique( $obj_ids ) ), $job_id, $ot, array_values( array_unique( $keys_by_type[ $ot ] ?? array() ) ) );
				} catch ( Throwable $e ) {
					$extra = array();
				}
				if ( ! is_array( $extra ) ) {
					continue;
				}
				foreach ( $extra as $entry ) {
					if ( count( $urls ) >= 15 ) {
						break;
					}
					$raw_url    = is_string( $entry ) ? $entry : ( is_array( $entry ) && isset( $entry['url'] ) && is_string( $entry['url'] ) ? $entry['url'] : '' );
					$must_exist = is_array( $entry ) && array_key_exists( 'must_exist', $entry ) ? (bool) $entry['must_exist'] : true;
					$clean_url  = esc_url_raw( trim( $raw_url ) );
					if ( '' === $clean_url ) {
						continue;
					}
					$scheme = strtolower( (string) wp_parse_url( $clean_url, PHP_URL_SCHEME ) );
					$host   = strtolower( (string) wp_parse_url( $clean_url, PHP_URL_HOST ) );
					if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || $host !== $home_host ) {
						continue;
					}
					$exists = false;
					foreach ( $urls as $u ) {
						if ( $u['url'] === $clean_url ) {
							$exists = true;
							break;
						}
					}
					if ( ! $exists ) {
						$urls[] = array(
							'url'        => $clean_url,
							'must_exist' => $must_exist,
						);
					}
				}
			}
		}

		$checked        = array();
		$failures       = array();
		$network_errors = 0;

		$wd_started = microtime( true );
		$wd_budget  = (int) apply_filters( 'brownie_watchdog_time_budget', 45 );
		$skipped    = array();

		foreach ( $urls as $item ) {
			$target = $item['url'];
			if ( ( microtime( true ) - $wd_started ) > $wd_budget ) {
				$skipped[] = $target;
				$checked[] = array(
					'url'    => $target,
					'ok'     => null,
					'reason' => 'skipped (time budget)',
				);
				continue;
			}
			$net_err = false;
			$reason  = self::check_url( $target, $item['must_exist'], $net_err );

			if ( '' !== $reason && ( microtime( true ) - $wd_started ) < ( $wd_budget - 10 ) ) {
				sleep( 2 );
				$reason = self::check_url( $target, $item['must_exist'], $net_err );
			}

			$checked[] = array(
				'url'    => $target,
				'ok'     => ( '' === $reason ),
				'reason' => $reason,
			);

			if ( '' !== $reason ) {
				$failures[] = $target . ' (' . $reason . ')';
				if ( $net_err ) {
					++$network_errors;
				}
			}
		}

		$tried        = count( $urls ) - count( $skipped );
		$inconclusive = ( 0 === $tried ) || ( ! empty( $failures ) && count( $failures ) === $tried && $network_errors === $tried );

		$result = array(
			'passed'       => empty( $failures ) && 0 < $tried,
			'inconclusive' => $inconclusive,
			'checked_at'   => gmdate( 'Y-m-d H:i:s' ),
			'urls'         => $checked,
			'failures'     => $failures,
			'skipped'      => $skipped,
			'partial'      => ! empty( $skipped ),
		);

		if ( $inconclusive ) {
			self::record_incident(
				array(
					'type'    => 'watchdog_inconclusive',
					'tool'    => '',
					'job_id'  => $job_id,
					'message' => sprintf(
						/* translators: 1: job id, 2: failure list */
						__( 'Watchdog could not reach the site for job %1$s, so nothing was undone. The site may block requests to itself. Please check the changed pages by hand. Details: %2$s', 'brownie' ),
						$job_id,
						implode( '; ', $failures )
					),
				)
			);
		} elseif ( ! $result['passed'] ) {
			Brownie_Core::undo_job( $job_id, 'Watchdog', 0 );
			Brownie_Core::mark_job_finished( $job_id, $result, 'watchdog_failed' );

			$settings           = brownie_get_settings();
			$settings['paused'] = true;
			brownie_update_settings( $settings );

			self::record_incident(
				array(
					'type'    => 'watchdog',
					'tool'    => '',
					'job_id'  => $job_id,
					'message' => sprintf(
						__( 'Watchdog failed for job %1$s. Job undone and Brownie paused. Failed URLs: %2$s', 'brownie' ),
						$job_id,
						implode( '; ', $failures )
					),
				)
			);
		}

		return $result;
	}

	// Send a throttled notification email to the configured alert address.
	public static function send_alert_email( array $incident ): void {
		$throttle = get_option( 'brownie_alert_throttle', array() );
		if ( ! is_array( $throttle ) ) {
			$throttle = array();
		}

		$type = $incident['type'];
		$now  = time();
		if ( isset( $throttle[ $type ] ) && ( $now - (int) $throttle[ $type ] ) < 900 ) {
			return;
		}

		$settings = brownie_get_settings();
		$to       = ( '' !== $settings['alert_email'] && is_email( $settings['alert_email'] ) )
			? $settings['alert_email']
			: get_option( 'admin_email' );

		if ( ! is_email( $to ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$what      = $type;
		if ( 'crash' === $type ) {
			$what = __( 'Tool crashed and disabled', 'brownie' );
		} elseif ( 'too_many_errors' === $type ) {
			$what = __( 'Tool hit error limit', 'brownie' );
		} elseif ( 'watchdog' === $type ) {
			$what = __( 'Site watchdog failed — job undone & Brownie paused', 'brownie' );
		} elseif ( 'watchdog_inconclusive' === $type ) {
			$what = __( 'Site watchdog could not reach the site — please check by hand', 'brownie' );
		}

		$subject = sprintf( '[Brownie] %s: %s', $site_name, $what );

		$lines = array(
			sprintf( __( 'Site: %s', 'brownie' ), home_url( '/' ) ),
			sprintf( __( 'Event: %s', 'brownie' ), $what ),
		);
		if ( ! empty( $incident['tool'] ) ) {
			$lines[] = sprintf( __( 'Tool: %s', 'brownie' ), $incident['tool'] );
		}
		if ( ! empty( $incident['job_id'] ) ) {
			$lines[] = sprintf( __( 'Job: %s', 'brownie' ), $incident['job_id'] );
		}
		$lines[] = sprintf( __( 'Time (UTC): %s', 'brownie' ), $incident['time'] );
		$lines[] = sprintf( __( 'Details: %s', 'brownie' ), $incident['message'] );
		$lines[] = '';
		$lines[] = sprintf( __( 'Brownie Home: %s', 'brownie' ), admin_url( 'admin.php?page=brownie' ) );
		$lines[] = sprintf( __( 'Activity log: %s', 'brownie' ), admin_url( 'admin.php?page=brownie-log&tab=changes' ) );

		$sent = wp_mail( $to, $subject, implode( "\n", $lines ) );
		if ( $sent ) {
			$throttle[ $type ] = $now;
			update_option( 'brownie_alert_throttle', $throttle, false );
		}
	}

	// Render global admin alert notices for open incidents outside the Home screen.
	public static function render_admin_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice_page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'brownie' === $notice_page ) {
			return;
		}
		$guard = brownie_get_guard();
		foreach ( $guard['incidents'] as $inc ) {
			if ( ! empty( $inc['dismissed'] ) ) {
				continue;
			}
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
			echo '<div class="notice notice-error">';
			echo '<p><strong>' . esc_html__( 'Brownie Alert:', 'brownie' ) . '</strong> ' . esc_html( $inc['message'] ) . ' ';
			echo '<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'brownie' ) . '</a></p>';
			echo '</div>';
		}
	}
}

