<?php
// Brownie for WordPress: Safety core.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 04: SAFETY CORE ===================== */

class Brownie_Core {

	private const MAX_INPUT_DEPTH = 5;

	// Build a standard success envelope.
	public static function ok( $data ): array {
		return array(
			'ok'    => true,
			'data'  => $data,
			'error' => null,
		);
	}

	// Build a standard error envelope.
	public static function error( string $code, string $message ): array {
		return array(
			'ok'    => false,
			'data'  => null,
			'error' => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	// Execute a registered tool with availability, permission, schema, rate-limit, job, and crash-guard checks.
	public static function run_tool( string $tool_id, array $args = array(), array $context = array() ): array {
		$tool  = Brownie_Registry::get_tool( $tool_id );
		$avail = Brownie_Registry::check_availability( $tool_id );

		if ( ! $avail['available'] ) {
			return self::error( 'tool_unavailable', $avail['message'] );
		}

		if ( ! current_user_can( $tool['capability'] ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to run this tool.', 'brownie' ) );
		}

		$ai_raw = '';
		if ( isset( $context['ai_name'] ) && is_string( $context['ai_name'] ) && '' !== trim( $context['ai_name'] ) && 'Unknown AI' !== $context['ai_name'] ) {
			$ai_raw = $context['ai_name'];
		} elseif ( isset( $args['ai_name'] ) && is_string( $args['ai_name'] ) && '' !== trim( $args['ai_name'] ) ) {
			$ai_raw = $args['ai_name'];
		}
		$ai_name = '' !== $ai_raw ? substr( sanitize_text_field( $ai_raw ), 0, 60 ) : 'Unknown AI';
		if ( '' === $ai_name ) {
			$ai_name = 'Unknown AI';
		}
		// A request authenticated by a Brownie connection must not pose as a dashboard "Manual:" change.
		if ( class_exists( 'Brownie_App_Connections' ) && '' !== Brownie_App_Connections::active_connection_uuid() && 0 === stripos( ltrim( $ai_name ), 'manual:' ) ) {
			$ai_name = substr( 'AI: ' . trim( substr( ltrim( $ai_name ), 7 ) ), 0, 60 );
			if ( 'AI:' === trim( $ai_name ) ) {
				$ai_name = 'AI';
			}
		}

		$dry_run = self::to_bool( $context['dry_run'] ?? false ) || self::to_bool( $args['dry_run'] ?? false );

		$job_id = '';
		if ( isset( $context['job_id'] ) && is_scalar( $context['job_id'] ) && '' !== trim( (string) $context['job_id'] ) ) {
			$job_id = trim( sanitize_text_field( (string) $context['job_id'] ) );
		} elseif ( isset( $args['job_id'] ) && is_scalar( $args['job_id'] ) ) {
			$job_id = trim( sanitize_text_field( (string) $args['job_id'] ) );
		}

		$schema_props = isset( $tool['input_schema']['properties'] ) ? (array) $tool['input_schema']['properties'] : array();
		if ( isset( $schema_props['job_id'] ) && empty( $args['job_id'] ) && '' !== $job_id ) {
			$args['job_id'] = $job_id;
		}

		$normalized = self::normalize_input( $args, $tool['input_schema'] );
		if ( is_wp_error( $normalized ) ) {
			return self::error( 'invalid_input', $normalized->get_error_message() );
		}

		if ( in_array( $tool_id, array( 'seo-update', 'seo-get', 'page-text' ), true ) && isset( $normalized['post_id'] ) ) {
			$target = get_post( (int) $normalized['post_id'] );
			if ( $target && ! Brownie_Adapters::is_allowed_post_type( $target->post_type ) ) {
				return self::error(
					'wrong_post_type',
					sprintf( __( 'Brownie only works on these content types: %s.', 'brownie' ), implode( ', ', Brownie_Adapters::allowed_post_types() ) )
				);
			}
		}

		// Enforce object-level read/edit permissions on built-in post tools.
		if ( empty( $tool['external'] ) && isset( $normalized['post_id'] ) && (int) $normalized['post_id'] > 0 ) {
			$perm_post_id = (int) $normalized['post_id'];
			if ( get_post( $perm_post_id ) ) {
				$perm_cap = ( 'write' === $tool['kind'] ) ? 'edit_post' : 'read_post';
				if ( ! current_user_can( $perm_cap, $perm_post_id ) ) {
					return self::error( 'forbidden', __( 'You do not have permission to access this post.', 'brownie' ) );
				}
			}
		}

		// Enforce post type permissions when listing non-published content.
		if ( in_array( $tool_id, array( 'list-pages', 'seo-list' ), true ) ) {
			$perm_status = isset( $normalized['status'] ) ? (string) $normalized['status'] : 'publish';
			$perm_type   = isset( $normalized['post_type'] ) ? (string) $normalized['post_type'] : 'page';
			$perm_object = get_post_type_object( $perm_type );
			if ( $perm_object && 'publish' !== $perm_status ) {
				$needs = array( $perm_object->cap->edit_others_posts );
				if ( in_array( $perm_status, array( 'private', 'any' ), true ) ) {
					$needs[] = $perm_object->cap->read_private_posts;
				}
				foreach ( $needs as $needed_cap ) {
					if ( ! current_user_can( $needed_cap ) ) {
						return self::error( 'forbidden', __( 'You do not have permission to list content with this status.', 'brownie' ) );
					}
				}
			}
		}

		if ( 'seo-update' === $tool_id && isset( $normalized['post_id'] ) ) {
			if ( ! get_post( (int) $normalized['post_id'] ) ) {
				return self::error( 'not_found', __( 'Post not found.', 'brownie' ) );
			}
			if ( ! current_user_can( 'edit_post', (int) $normalized['post_id'] ) ) {
				return self::error( 'forbidden', __( 'You do not have permission to edit this post.', 'brownie' ) );
			}
		}

		$is_write      = ( 'write' === $tool['kind'] );
		$is_manage_job = ! empty( $tool['manage_job'] );
		$auto_job      = false;

		if ( $is_write && $dry_run && $is_manage_job ) {
			return self::error( 'dry_run_unsupported', __( 'Job and undo management tools cannot be previewed with dry_run. Nothing was changed.', 'brownie' ) );
		}

		if ( $is_write && $dry_run && ! empty( $tool['external'] ) && empty( $tool['supports_dry_run'] ) ) {
			return self::error( 'dry_run_unsupported', __( 'This companion tool cannot preview changes (it does not support dry runs). Nothing was changed.', 'brownie' ) );
		}

		if ( $is_write && ! $is_manage_job && ! $dry_run ) {
			$rate_check = self::check_rate_limit( self::count_planned_changes( $tool_id, $normalized ) );
			if ( is_wp_error( $rate_check ) ) {
				return self::error( 'rate_limited', $rate_check->get_error_message() );
			}
		}

		if ( $is_write && ! $is_manage_job ) {
			if ( '' !== $job_id ) {
				$job = self::get_job( $job_id );
				if ( ! $job || 'open' !== $job['status'] ) {
					return self::error( 'invalid_job', __( 'Provided job_id does not exist or is not open.', 'brownie' ) );
				}
			} else {
				$job_id   = self::create_job( $tool_id, $ai_name, get_current_user_id() );
				$auto_job = true;
			}
		}

		$exec_context = array(
			'tool'    => $tool_id,
			'ai_name' => $ai_name,
			'user_id' => get_current_user_id(),
			'job_id'  => $job_id,
			'dry_run' => $dry_run,
		);

		Brownie_Guard::set_inflight( $tool_id );

		try {
			$result = call_user_func( $tool['callback'], $normalized, $exec_context );
			Brownie_Guard::clear_inflight();
			if ( is_wp_error( $result ) ) {
				$result = self::error( (string) $result->get_error_code(), $result->get_error_message() );
			} elseif ( ! is_array( $result ) || ! array_key_exists( 'ok', $result ) ) {
				$result = self::error( 'bad_tool_result', sprintf( __( 'Tool "%s" returned an invalid result. Companion tools must return Brownie_Core::ok() or Brownie_Core::error().', 'brownie' ), $tool_id ) );
			}
		} catch ( Throwable $e ) {
			Brownie_Guard::clear_inflight();
			self::insert_log(
				array(
					'job_id'      => $job_id,
					'tool'        => $tool_id,
					'object_type' => '',
					'object_id'   => 0,
					'field'       => '',
					'old_value'   => '',
					'new_value'   => '',
					'ai_name'     => $ai_name,
					'user_id'     => get_current_user_id(),
					'status'      => 'failed',
					'message'     => substr( $e->getMessage(), 0, 500 ),
				)
			);
			Brownie_Guard::record_error( $tool_id, $e->getMessage() );
			return self::error( 'tool_failed', sprintf( __( 'Tool error: %s', 'brownie' ), $e->getMessage() ) );
		}

		// A successful real write makes the cached site report snapshot stale.
		if ( $is_write && ! $dry_run && ! empty( $result['ok'] ) ) {
			delete_transient( 'brownie_report_snapshot' );
		}

		if ( $is_write && ! $dry_run && ! empty( $result['ok'] ) && 0 !== strpos( $ai_name, 'Manual:' ) ) {
			set_transient(
				'brownie_ai_active',
				array(
					'ai_name' => $ai_name,
					'tool'    => $tool_id,
					'time'    => gmdate( 'Y-m-d H:i:s' ),
				),
				5 * MINUTE_IN_SECONDS
			);
		}

		if ( $auto_job && '' !== $job_id ) {
			if ( $dry_run || empty( $result['ok'] ) ) {
				self::mark_job_finished( $job_id );
			} else {
				$watchdog = Brownie_Guard::run_watchdog( $job_id );
				if ( ! empty( $watchdog['passed'] ) || ! empty( $watchdog['inconclusive'] ) ) {
					self::mark_job_finished( $job_id, $watchdog );
				}
				if ( isset( $result['data'] ) && is_array( $result['data'] ) ) {
					$result['data']['job_id']   = $job_id;
					$result['data']['watchdog'] = $watchdog;
				}
			}
		}

		return $result;
	}

	// Convert scalar/boolean representations to a PHP bool.
	public static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (bool) (int) $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( 'true', 'yes', 'on' ), true );
		}
		return false;
	}

	// Validate, coerce, and filter input parameters against a tool's JSON schema.
	public static function normalize_input( $input, array $schema, int $depth = 0 ) {
		if ( $depth > self::MAX_INPUT_DEPTH ) {
			return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
		}
		if ( is_object( $input ) ) {
			$input = (array) $input;
		}
		if ( ! is_array( $input ) ) {
			if ( null === $input || '' === $input ) {
				$input = array();
			} else {
				return new WP_Error( 'invalid_input', __( 'Input must be an object.', 'brownie' ) );
			}
		}

		$properties = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
		$required   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$output     = array();

		foreach ( $properties as $key => $prop ) {
			if ( array_key_exists( $key, $input ) ) {
				$val = self::coerce_value( $input[ $key ], is_array( $prop ) ? $prop : array(), (string) $key, $depth );
				if ( is_wp_error( $val ) ) {
					return $val;
				}
				$output[ $key ] = $val;
			} elseif ( is_array( $prop ) && array_key_exists( 'default', $prop ) ) {
				$output[ $key ] = $prop['default'];
			}
		}

		if ( isset( $schema['additionalProperties'] ) && true === $schema['additionalProperties'] ) {
			foreach ( $input as $raw_key => $raw_val ) {
				if ( is_string( $raw_key ) && array_key_exists( $raw_key, $properties ) ) {
					continue;
				}
				$clean_key = self::clean_additional_key( (string) $raw_key );
				if ( '' === $clean_key || array_key_exists( $clean_key, $properties ) || array_key_exists( $clean_key, $output ) ) {
					continue;
				}
				$sanitized_val = self::sanitize_additional_value( $raw_val, $depth + 1 );
				if ( is_wp_error( $sanitized_val ) ) {
					return $sanitized_val;
				}
				$output[ $clean_key ] = $sanitized_val;
			}
		}

		foreach ( $required as $req_key ) {
			$allow_empty = ! empty( $properties[ $req_key ]['allow_empty'] );
			if ( ! array_key_exists( $req_key, $output ) || null === $output[ $req_key ] || ( '' === $output[ $req_key ] && ! $allow_empty ) || ( is_array( $output[ $req_key ] ) && empty( $output[ $req_key ] ) ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Missing required field: %s', 'brownie' ), $req_key ) );
			}
		}

		return $output;
	}

	// Clean an additional property key while preserving plain mixed-case identifiers.
	private static function clean_additional_key( string $key ): string {
		if ( preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $key ) ) {
			return $key;
		}
		return sanitize_key( $key );
	}

	// Recursively sanitize values passed under additionalProperties.
	private static function sanitize_additional_value( $value, int $depth ) {
		if ( $depth > self::MAX_INPUT_DEPTH ) {
			return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return wp_check_invalid_utf8( $value );
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			if ( array() === $value ) {
				return array();
			}
			$is_list = ( array_values( $value ) === $value );
			$out     = array();
			foreach ( $value as $k => $v ) {
				$clean = self::sanitize_additional_value( $v, $depth + 1 );
				if ( is_wp_error( $clean ) ) {
					return $clean;
				}
				if ( $is_list ) {
					$out[] = $clean;
				} else {
					$sk = self::clean_additional_key( (string) $k );
					if ( '' !== $sk ) {
						$out[ $sk ] = $clean;
					}
				}
			}
			return $out;
		}
		return new WP_Error( 'invalid_input', __( 'Unsupported value type in input.', 'brownie' ) );
	}

	// Coerce and validate a single value against its schema field definition.
	private static function coerce_value( $value, array $schema, string $path, int $depth = 0 ) {
		$type = $schema['type'] ?? 'string';

		if ( 'integer' === $type || 'number' === $type ) {
			if ( is_bool( $value ) || is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a number.', 'brownie' ), $path ) );
			}
			if ( is_string( $value ) ) {
				$value = trim( $value );
			}
			if ( ! is_numeric( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be numeric.', 'brownie' ), $path ) );
			}
			$num = ( 'integer' === $type ) ? (int) $value : (float) $value;
			if ( isset( $schema['minimum'] ) && $num < $schema['minimum'] ) {
				$num = ( 'integer' === $type ) ? (int) $schema['minimum'] : (float) $schema['minimum'];
			}
			if ( isset( $schema['maximum'] ) && $num > $schema['maximum'] ) {
				$num = ( 'integer' === $type ) ? (int) $schema['maximum'] : (float) $schema['maximum'];
			}
			if ( isset( $schema['enum'] ) && ! in_array( $num, $schema['enum'], true ) ) {
				return new WP_Error(
					'invalid_input',
					sprintf( __( 'Field "%1$s" must be one of: %2$s.', 'brownie' ), $path, implode( ', ', $schema['enum'] ) )
				);
			}
			return $num;
		}

		if ( 'boolean' === $type ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			if ( is_numeric( $value ) ) {
				return (bool) (int) $value;
			}
			if ( is_string( $value ) ) {
				$low = strtolower( trim( $value ) );
				if ( in_array( $low, array( 'true', '1', 'yes', 'on' ), true ) ) {
					return true;
				}
				if ( in_array( $low, array( 'false', '0', 'no', 'off', '' ), true ) ) {
					return false;
				}
			}
			return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a boolean.', 'brownie' ), $path ) );
		}

		if ( 'string' === $type ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a string.', 'brownie' ), $path ) );
			}
			$str = ! empty( $schema['preserve_whitespace'] ) ? (string) $value : trim( (string) $value );
			if ( isset( $schema['enum'] ) && ! in_array( $str, $schema['enum'], true ) ) {
				return new WP_Error(
					'invalid_input',
					sprintf( __( 'Field "%1$s" must be one of: %2$s.', 'brownie' ), $path, implode( ', ', $schema['enum'] ) )
				);
			}
			return $str;
		}

		if ( 'object' === $type ) {
			if ( is_object( $value ) ) {
				$value = (array) $value;
			}
			if ( ! is_array( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be an object.', 'brownie' ), $path ) );
			}
			return self::normalize_input( $value, $schema, $depth + 1 );
		}

		if ( 'array' === $type ) {
			if ( $depth + 1 > self::MAX_INPUT_DEPTH ) {
				return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
			}
			if ( ! is_array( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be an array.', 'brownie' ), $path ) );
			}
			$list = array_values( $value );
			if ( isset( $schema['minItems'] ) && count( $list ) < (int) $schema['minItems'] ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%1$s" requires at least %2$d item(s).', 'brownie' ), $path, (int) $schema['minItems'] ) );
			}
			if ( isset( $schema['maxItems'] ) && count( $list ) > (int) $schema['maxItems'] ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%1$s" allows at most %2$d item(s).', 'brownie' ), $path, (int) $schema['maxItems'] ) );
			}
			if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				$out = array();
				foreach ( $list as $idx => $item ) {
					$coerced = self::coerce_value( $item, $schema['items'], $path . '[' . $idx . ']', $depth + 1 );
					if ( is_wp_error( $coerced ) ) {
						return $coerced;
					}
					$out[] = $coerced;
				}
				return $out;
			}
			return $list;
		}

		return $value;
	}

	// Estimate the number of field changes a write call will make for rate limiting.
	private static function count_planned_changes( string $tool_id, array $args ): int {
		if ( 'seo-update' === $tool_id ) {
			$n = 0;
			foreach ( array( 'title', 'description', 'focus_keyword', 'canonical', 'robots', 'social_image' ) as $f ) {
				if ( array_key_exists( $f, $args ) ) {
					++$n;
				}
			}
			return max( 1, $n );
		}
		if ( 'images-update' === $tool_id ) {
			$n = 0;
			foreach ( (array) ( $args['images'] ?? array() ) as $img ) {
				foreach ( array( 'alt', 'title', 'caption' ) as $f ) {
					if ( is_array( $img ) && array_key_exists( $f, $img ) ) {
						++$n;
					}
				}
			}
			return max( 1, $n );
		}
		if ( 'business-info-update' === $tool_id ) {
			$n = 0;
			foreach ( Brownie_Adapters::business_fields() as $f ) {
				if ( array_key_exists( $f, $args ) ) {
					++$n;
				}
			}
			return max( 1, $n );
		}
		if ( 'cache-clear' === $tool_id ) {
			$targets = isset( $args['targets'] ) && is_array( $args['targets'] ) ? $args['targets'] : array( 'all-detected' );
			if ( in_array( 'all-detected', $targets, true ) ) {
				return max( 1, count( Brownie_Adapters::detect_caches() ) );
			}
			return max( 1, count( $targets ) );
		}
		if ( 'find-replace' === $tool_id ) {
			if ( ! empty( $args['post_ids'] ) && is_array( $args['post_ids'] ) ) {
				return max( 1, min( 50, count( $args['post_ids'] ) ) );
			}
			return 1;
		}

		$tool = Brownie_Registry::get_tool( $tool_id );
		if ( is_array( $tool ) && ! empty( $tool['external'] ) && ! empty( $tool['extension'] ) ) {
			$ext = Brownie_Registry::get_extension( (string) $tool['extension'] );
			if ( $ext && ! empty( $ext['count_changes'] ) && is_callable( $ext['count_changes'] ) ) {
				try {
					$count = call_user_func( $ext['count_changes'], $tool_id, $args );
					if ( is_numeric( $count ) ) {
						return max( 1, (int) $count );
					}
				} catch ( Throwable $e ) {
					unset( $e );
				}
			}
		}

		return 1;
	}

	// Verify that planned field changes fit within configured per-minute and hourly limits.
	public static function check_rate_limit( int $planned = 1 ) {
		$settings = brownie_get_settings();
		$windows  = array(
			array( 60, (int) $settings['rate_per_minute'], __( 'Per-minute', 'brownie' ) ),
			array( 3600, (int) $settings['rate_per_hour'], __( 'Hourly', 'brownie' ) ),
		);

		foreach ( $windows as $w ) {
			list( $seconds, $limit, $label ) = $w;
			if ( $planned > $limit ) {
				return new WP_Error(
					'rate_limited',
					sprintf(
						/* translators: 1: window label, 2: planned changes, 3: limit */
						__( '%1$s limit: this call would make %2$d changes but the limit is %3$d. Split it into smaller calls.', 'brownie' ),
						$label,
						$planned,
						$limit
					)
				);
			}
			$wait = self::rate_wait( $seconds, $limit, $planned );
			if ( $wait > 0 ) {
				return new WP_Error(
					'rate_limited',
					sprintf(
						/* translators: 1: window label, 2: planned changes, 3: seconds */
						__( '%1$s write limit reached (this call needs room for %2$d changes). Try again in %3$d second(s).', 'brownie' ),
						$label,
						$planned,
						$wait
					)
				);
			}
		}
		return true;
	}

	// Compute seconds until enough rate-limit slots expire for planned changes.
	private static function rate_wait( int $seconds, int $limit, int $planned ): int {
		global $wpdb;
		$log_table = brownie_table_log();
		$now       = time();
		$cut       = gmdate( 'Y-m-d H:i:s', $now - $seconds );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut ) );
		$over  = $count + $planned - $limit;
		if ( $over <= 0 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$time = $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s ORDER BY created_at ASC, id ASC LIMIT 1 OFFSET %d", 'applied', 'undo', $cut, $over - 1 ) );
		return $time ? max( 1, $seconds - ( $now - (int) strtotime( $time . ' UTC' ) ) ) : $seconds;
	}

	// Return current applied-change counts for the minute and hour windows.
	public static function get_rate_usage(): array {
		global $wpdb;
		$log_table = brownie_table_log();
		$now       = time();
		$cut_min   = gmdate( 'Y-m-d H:i:s', $now - 60 );
		$cut_hour  = gmdate( 'Y-m-d H:i:s', $now - 3600 );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$minute = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut_min ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hour   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut_hour ) );

		return array(
			'minute' => $minute,
			'hour'   => $hour,
		);
	}

	// Insert a new open job row and return its generated job_id.
	public static function create_job( string $label, string $ai_name, int $user_id ): string {
		global $wpdb;

		$job_id = 'job_' . bin2hex( random_bytes( 8 ) );
		$wpdb->insert(
			brownie_table_jobs(),
			array(
				'job_id'       => $job_id,
				'ai_name'      => substr( $ai_name, 0, 60 ),
				'label'        => substr( sanitize_text_field( $label ), 0, 190 ),
				'user_id'      => $user_id,
				'status'       => 'open',
				'change_count' => 0,
				'watchdog'     => null,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'finished_at'  => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
		return $job_id;
	}

	// Fetch a single job row by job_id.
	public static function get_job( string $job_id ): ?array {
		global $wpdb;
		$table = brownie_table_jobs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE job_id = %s", $job_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	// Mark a job finished with optional watchdog output and status.
	public static function mark_job_finished( string $job_id, ?array $watchdog = null, string $status = 'finished' ): void {
		global $wpdb;
		$data   = array(
			'status'      => $status,
			'finished_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		$format = array( '%s', '%s' );
		if ( null !== $watchdog ) {
			$data['watchdog'] = wp_json_encode( $watchdog );
			$format[]         = '%s';
		}
		$wpdb->update( brownie_table_jobs(), $data, array( 'job_id' => $job_id ), $format, array( '%s' ) );
	}

	// Insert a single entry into the Brownie change log table.
	public static function insert_log( array $entry ): int {
		global $wpdb;
		$wpdb->insert(
			brownie_table_log(),
			array(
				'job_id'      => (string) ( $entry['job_id'] ?? '' ),
				'tool'        => (string) ( $entry['tool'] ?? '' ),
				'object_type' => (string) ( $entry['object_type'] ?? '' ),
				'object_id'   => (int) ( $entry['object_id'] ?? 0 ),
				'object_key'  => substr( (string) ( $entry['object_key'] ?? '' ), 0, 191 ),
				'field'       => (string) ( $entry['field'] ?? '' ),
				'old_value'   => (string) ( $entry['old_value'] ?? '' ),
				'new_value'   => (string) ( $entry['new_value'] ?? '' ),
				'ai_name'     => (string) ( $entry['ai_name'] ?? '' ),
				'user_id'     => (int) ( $entry['user_id'] ?? 0 ),
				'status'      => (string) ( $entry['status'] ?? '' ),
				'message'     => isset( $entry['message'] ) ? (string) $entry['message'] : null,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'undone_at'   => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	// Apply a single field change with expected_old check, dry-run preview, read-back verify, and logging.
	public static function apply_field_change( array $params ): array {
		global $wpdb;

		$context      = $params['context'];
		$object_type  = $params['object_type'];
		$object_id    = (int) $params['object_id'];
		$object_key   = isset( $params['object_key'] ) ? (string) $params['object_key'] : '';
		$field        = $params['field'];
		$new_value    = (string) $params['new_value'];
		$has_expected = ! empty( $params['has_expected'] );
		$expected_old = $has_expected ? (string) $params['expected_old'] : '';
		$reader       = $params['reader'];
		$writer       = $params['writer'];

		$current = (string) call_user_func( $reader );

		if ( $has_expected && $expected_old !== $current ) {
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'skipped_old_mismatch',
					'message'     => __( 'Expected old value does not match current value.', 'brownie' ),
				)
			);
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $current,
				'status'    => 'skipped_old_mismatch',
				'change_id' => $change_id,
			);
		}

		if ( ! empty( $context['dry_run'] ) ) {
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'dry_run',
					'message'     => __( 'Dry run preview.', 'brownie' ),
				)
			);
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $current,
				'status'    => 'dry_run',
				'change_id' => $change_id,
			);
		}

		call_user_func( $writer, $new_value );
		$read_back = (string) call_user_func( $reader );

		if ( $read_back !== $new_value ) {
			call_user_func( $writer, $current );
			$restored  = ( (string) call_user_func( $reader ) === $current );
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'failed',
					'message'     => sprintf(
						/* translators: 1: value read back, 2: restore result */
						__( 'Read-back value differed from written value (read back: "%1$s"). Old value %2$s.', 'brownie' ),
						substr( $read_back, 0, 200 ),
						$restored ? __( 'restored', 'brownie' ) : __( 'could NOT be restored — check this field by hand', 'brownie' )
					),
				)
			);
			Brownie_Guard::record_error( $context['tool'], 'Read-back verification failed for ' . $field );
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $read_back,
				'restored'  => $restored,
				'status'    => 'failed',
				'change_id' => $change_id,
			);
		}

		$change_id = self::insert_log(
			array(
				'job_id'      => $context['job_id'],
				'tool'        => $context['tool'],
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'object_key'  => $object_key,
				'field'       => $field,
				'old_value'   => $current,
				'new_value'   => $new_value,
				'ai_name'     => $context['ai_name'],
				'user_id'     => $context['user_id'],
				'status'      => 'applied',
				'message'     => null,
			)
		);

		if ( '' !== $context['job_id'] ) {
			$jobs_table = brownie_table_jobs();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
		}

		if ( 'post' === $object_type && $object_id > 0 && function_exists( 'brownie_maybe_purge_post' ) ) {
			brownie_maybe_purge_post( $object_id );
		}

		$out = array(
			'field'     => $field,
			'old'       => $current,
			'new'       => $new_value,
			'read_back' => $read_back,
			'status'    => 'applied',
			'change_id' => $change_id,
		);
		if ( isset( $params['requested'] ) && (string) $params['requested'] !== $new_value ) {
			$out['adjusted'] = __( 'The value was cleaned before saving (tags or extra spaces removed, or length cut). "new" shows what was saved.', 'brownie' );
		}
		return $out;
	}

	// Undo a single applied change by log ID if the target field still matches new_value.
	public static function undo_change( int $change_id, string $ai_name = 'Admin', int $user_id = 0 ): array {
		global $wpdb;

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$log_table}` WHERE id = %d", $change_id ), ARRAY_A );

		if ( ! $row ) {
			return self::error( 'not_found', __( 'Log entry not found.', 'brownie' ) );
		}
		if ( 'applied' !== $row['status'] ) {
			return self::error( 'invalid_input', __( 'Only applied changes can be undone.', 'brownie' ) );
		}

		$object_type = (string) $row['object_type'];
		$object_id   = (int) $row['object_id'];
		$object_key  = (string) ( $row['object_key'] ?? '' );
		$field       = (string) $row['field'];
		$old_value   = (string) $row['old_value'];
		$new_value   = (string) $row['new_value'];

		if ( 'cache' === $object_type ) {
			return self::error( 'not_undoable', __( 'Cache clears cannot be undone (there is nothing to restore).', 'brownie' ) );
		}

		if ( in_array( $object_type, array( 'post', 'attachment' ), true ) && $user_id > 0 && ! user_can( $user_id, 'edit_post', $object_id ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to undo changes on this post.', 'brownie' ) );
		}
		if ( 'option' === $object_type && $user_id > 0 && ! user_can( $user_id, 'edit_others_posts' ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to undo business info changes.', 'brownie' ) );
		}

		if ( ! in_array( $object_type, array( 'post', 'attachment', 'redirect', 'option' ), true ) ) {
			$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
			if ( ! $ext || empty( $ext['can_undo'] ) || ! is_callable( $ext['can_undo'] ) ) {
				return self::error( 'forbidden', __( 'Undo is not permitted for this object type.', 'brownie' ) );
			}
			try {
				$allowed = call_user_func( $ext['can_undo'], $user_id, $object_type, $object_id, $field, $object_key );
			} catch ( Throwable $e ) {
				return self::error( 'forbidden', __( 'You do not have permission to undo this change.', 'brownie' ) );
			}
			if ( true !== $allowed ) {
				return self::error( 'forbidden', __( 'You do not have permission to undo this change.', 'brownie' ) );
			}
		}

		$current = self::read_object_field( $object_type, $object_id, $field, $object_key );
		if ( is_wp_error( $current ) ) {
			return self::error( $current->get_error_code(), $current->get_error_message() );
		}

		if ( (string) $current !== $new_value ) {
			return self::error( 'changed_since', __( 'Cannot undo because the current value was changed after Brownie edited it.', 'brownie' ) );
		}

		$write_res = self::write_object_field( $object_type, $object_id, $field, $old_value, $object_key );
		if ( is_wp_error( $write_res ) ) {
			return self::error( $write_res->get_error_code(), $write_res->get_error_message() );
		}

		$read_back = self::read_object_field( $object_type, $object_id, $field, $object_key );
		if ( is_wp_error( $read_back ) || (string) $read_back !== $old_value ) {
			return self::error( 'undo_failed', __( 'Undo write could not be verified on read-back.', 'brownie' ) );
		}

		if ( 'post' === $object_type && $object_id > 0 && function_exists( 'brownie_maybe_purge_post' ) ) {
			brownie_maybe_purge_post( $object_id );
		}

		$wpdb->update(
			$log_table,
			array(
				'status'    => 'undone',
				'undone_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $change_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		$undo_log_id = self::insert_log(
			array(
				'job_id'      => $row['job_id'],
				'tool'        => 'undo',
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'object_key'  => $object_key,
				'field'       => $field,
				'old_value'   => $new_value,
				'new_value'   => $old_value,
				'ai_name'     => $ai_name,
				'user_id'     => $user_id,
				'status'      => 'applied',
				'message'     => sprintf( __( 'Undid change #%d', 'brownie' ), $change_id ),
			)
		);

		return self::ok(
			array(
				'undone_change_id' => $change_id,
				'undo_log_id'      => $undo_log_id,
				'object_type'      => $object_type,
				'object_id'        => $object_id,
				'field'            => $field,
				'restored_value'   => $old_value,
			)
		);
	}

	// Undo all applied changes in a job in reverse chronological order.
	public static function undo_job( string $job_id, string $ai_name = 'Admin', int $user_id = 0 ): array {
		global $wpdb;

		$job = self::get_job( $job_id );
		if ( ! $job ) {
			return self::error( 'not_found', __( 'Job not found.', 'brownie' ) );
		}

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM `{$log_table}` WHERE job_id = %s AND status = %s AND tool != %s ORDER BY id DESC", $job_id, 'applied', 'undo' ), ARRAY_A );

		$undone  = array();
		$refused = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$cid = (int) $row['id'];
				$res = self::undo_change( $cid, $ai_name, $user_id );
				if ( $res['ok'] ) {
					$undone[] = $cid;
				} else {
					$refused[] = array(
						'change_id' => $cid,
						'code'      => $res['error']['code'] ?? 'error',
						'message'   => $res['error']['message'] ?? '',
					);
				}
			}
		}

		self::mark_job_finished( $job_id, null, 'undone' );

		return self::ok(
			array(
				'job_id'  => $job_id,
				'undone'  => $undone,
				'refused' => $refused,
			)
		);
	}

	// Read the current stored value of any built-in or extension field.
	private static function read_object_field( string $object_type, int $object_id, string $field, string $object_key = '' ) {
		if ( 'post' === $object_type ) {
			$post = get_post( $object_id );
			if ( ! $post ) {
				return new WP_Error( 'not_found', __( 'Post no longer exists.', 'brownie' ) );
			}
			if ( 'content' === $field ) {
				return (string) $post->post_content;
			}
			if ( 'elementor_data' === $field ) {
				return (string) get_post_meta( $object_id, '_elementor_data', true );
			}
			return Brownie_Adapters::get_seo_field( $object_id, $field );
		}

		if ( 'attachment' === $object_type ) {
			$post = get_post( $object_id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return new WP_Error( 'not_found', __( 'Attachment no longer exists.', 'brownie' ) );
			}
			if ( 'alt' === $field ) {
				return (string) get_post_meta( $object_id, '_wp_attachment_image_alt', true );
			}
			if ( 'title' === $field ) {
				return (string) $post->post_title;
			}
			if ( 'caption' === $field ) {
				return (string) $post->post_excerpt;
			}
			return new WP_Error( 'invalid_input', __( 'Unknown attachment field.', 'brownie' ) );
		}

		if ( 'redirect' === $object_type ) {
			if ( ! Brownie_Adapters::redirects_available() ) {
				return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
			}
			$redirection = Brownie_Adapters::get_redirect( $object_id );
			if ( ! $redirection ) {
				return new WP_Error( 'not_found', __( 'Redirect not found.', 'brownie' ) );
			}
			if ( 'status' === $field ) {
				return (string) ( $redirection['status'] ?? '' );
			}
			return new WP_Error( 'invalid_input', __( 'Unknown redirect field.', 'brownie' ) );
		}

		if ( 'option' === $object_type ) {
			if ( ! in_array( $field, Brownie_Adapters::business_fields(), true ) ) {
				return new WP_Error( 'invalid_input', __( 'Unknown business info field.', 'brownie' ) );
			}
			return Brownie_Adapters::get_business_field( $field );
		}

		$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
		if ( ! $ext || empty( $ext['read_object'] ) || ! is_callable( $ext['read_object'] ) ) {
			return new WP_Error( 'invalid_input', __( 'Unknown object type.', 'brownie' ) );
		}

		try {
			$val = call_user_func( $ext['read_object'], $object_type, $object_id, $field, $object_key );
		} catch ( Throwable $e ) {
			return new WP_Error( 'undo_failed', $e->getMessage() );
		}

		if ( is_wp_error( $val ) ) {
			return $val;
		}
		if ( null === $val || false === $val ) {
			return new WP_Error( 'not_found', __( 'Object or field could not be read.', 'brownie' ) );
		}
		if ( ! is_scalar( $val ) ) {
			return new WP_Error( 'undo_failed', __( 'Extension returned an invalid value on read-back.', 'brownie' ) );
		}
		return (string) $val;
	}

	// Restore a previous field value during undo for built-in or extension object types.
	private static function write_object_field( string $object_type, int $object_id, string $field, string $value, string $object_key = '' ) {
		if ( 'post' === $object_type ) {
			if ( 'content' === $field ) {
				return Brownie_Adapters::write_post_content( $object_id, $value );
			}
			if ( 'elementor_data' === $field ) {
				if ( '' === $value ) {
					delete_post_meta( $object_id, '_elementor_data' );
				} else {
					update_post_meta( $object_id, '_elementor_data', wp_slash( $value ) );
				}
				Brownie_Adapters::clear_elementor_post_css( $object_id );
				clean_post_cache( $object_id );
				return true;
			}
			$res = Brownie_Adapters::set_seo_field( $object_id, $field, $value );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return true;
		}

		if ( 'attachment' === $object_type ) {
			if ( in_array( $field, array( 'alt', 'title', 'caption' ), true ) ) {
				Brownie_Adapters::write_attachment_field( $object_id, $field, $value );
				return true;
			}
			return new WP_Error( 'invalid_input', __( 'Unknown attachment field.', 'brownie' ) );
		}

		if ( 'redirect' === $object_type ) {
			if ( 'status' === $field ) {
				$status = ( 'active' === $value ) ? 'active' : 'inactive';
				return Brownie_Adapters::set_redirect_status( $object_id, $status );
			}
			return new WP_Error( 'invalid_input', __( 'Unknown redirect field.', 'brownie' ) );
		}

		if ( 'option' === $object_type ) {
			if ( ! in_array( $field, Brownie_Adapters::business_fields(), true ) ) {
				return new WP_Error( 'invalid_input', __( 'Unknown business info field.', 'brownie' ) );
			}
			Brownie_Adapters::set_business_field( $field, $value );
			return true;
		}

		$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
		if ( ! $ext || empty( $ext['write_object'] ) || ! is_callable( $ext['write_object'] ) ) {
			return new WP_Error( 'invalid_input', __( 'Unknown object type.', 'brownie' ) );
		}

		try {
			$res = call_user_func( $ext['write_object'], $object_type, $object_id, $field, $value, $object_key );
		} catch ( Throwable $e ) {
			return new WP_Error( 'undo_failed', $e->getMessage() );
		}

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( false === $res ) {
			return new WP_Error( 'undo_failed', __( 'Extension failed to restore the previous value.', 'brownie' ) );
		}
		return true;
	}
}

