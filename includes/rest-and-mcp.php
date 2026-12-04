<?php
// Brownie for WordPress: Direct door (REST API + scoped bearer auth + streamable HTTP MCP).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 09: DIRECT DOOR (REST API + SCOPED BEARER AUTH + STREAMABLE HTTP MCP) ===================== */

class Brownie_App_Connections {

	private const PAIR_OPTION_PREFIX  = 'brownie_pairing_';
	private const CLAIM_OPTION_PREFIX = 'brownie_pair_claim_';
	private const PAIRING_TTL_SECONDS = 60;
	private const DONE_PREFIX         = 'brownie_pair_done_';
	private const REJECT_PREFIX       = 'brownie_tok_rej_';

	private static string $authenticated_bearer_uuid = '';
	private static string $active_connection_uuid    = '';
	private static ?WP_Error $bearer_auth_error      = null;

	// Return supported AI harness definitions and their dedicated Application Password UUIDs.
	public static function harness_definitions(): array {
		return array(
			'dsh'            => array(
				'label'  => 'DSH',
				'app_id' => BROWNIE_DSH_APP_ID,
			),
			'claude-code'    => array(
				'label'  => 'Claude Code',
				'app_id' => 'b4f2a6d1-7c3e-4e1a-9f8b-1a2b3c4d5e01',
			),
			'codex'          => array(
				'label'  => 'OpenAI Codex',
				'app_id' => 'b4f2a6d1-7c3e-4e1a-9f8b-1a2b3c4d5e02',
			),
			'cursor'         => array(
				'label'  => 'Cursor / VS Code',
				'app_id' => 'b4f2a6d1-7c3e-4e1a-9f8b-1a2b3c4d5e03',
			),
			'claude-desktop' => array(
				'label'  => 'Claude Desktop',
				'app_id' => 'b4f2a6d1-7c3e-4e1a-9f8b-1a2b3c4d5e04',
			),
			'custom'         => array(
				'label'  => 'Other AI / MCP Client',
				'app_id' => 'b4f2a6d1-7c3e-4e1a-9f8b-1a2b3c4d5e05',
			),
		);
	}

	// Return harness metadata for a given harness slug, falling back to DSH.
	public static function get_harness( string $key ): array {
		$defs = self::harness_definitions();
		$key  = sanitize_key( $key );
		if ( isset( $defs[ $key ] ) ) {
			return $defs[ $key ] + array( 'key' => $key );
		}
		return $defs['dsh'] + array( 'key' => 'dsh' );
	}

	// Find the harness key matching an Application Password app_id.
	public static function harness_key_for_app_id( string $app_id ): string {
		foreach ( self::harness_definitions() as $key => $meta ) {
			if ( $meta['app_id'] === $app_id ) {
				return $key;
			}
		}
		return 'custom';
	}

	// Encode a username and Application Password into a URL-safe Brownie Bearer token.
	public static function encode_bearer_token( string $username, string $plain_password ): string {
		$clean_pw = (string) preg_replace( '/[^a-z\d]/i', '', $plain_password );
		return 'brn1_' . rtrim( strtr( base64_encode( $username . ':' . $clean_pw ), '+/', '-_' ), '=' );
	}

	// Read the incoming HTTP Authorization header across common server configurations.
	private static function read_authorization_header(): string {
		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) && is_string( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			return trim( $_SERVER['HTTP_AUTHORIZATION'] );
		}
		if ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) && is_string( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			return trim( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
		}
		if ( function_exists( 'apache_request_headers' ) ) {
			$headers = apache_request_headers();
			if ( is_array( $headers ) ) {
				foreach ( $headers as $k => $v ) {
					if ( 0 === strcasecmp( (string) $k, 'Authorization' ) && is_string( $v ) ) {
						return trim( $v );
					}
				}
			}
		}
		return '';
	}

	// Return the script file name of the current request (empty when unknown).
	private static function current_script_basename(): string {
		return isset( $_SERVER['SCRIPT_NAME'] ) && is_string( $_SERVER['SCRIPT_NAME'] ) ? basename( $_SERVER['SCRIPT_NAME'] ) : '';
	}

	// Check whether the current HTTP request targets a /brownie/v1/ REST route (prefix match only).
	private static function is_brownie_rest_request(): bool {
		$prefix = function_exists( 'rest_get_url_prefix' ) ? trim( rest_get_url_prefix(), '/' ) : 'wp-json';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		if ( '' !== $uri ) {
			$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
			// Accept both /wp-json/... and the "index.php" permalink form /index.php/wp-json/...
			foreach ( array( '', '/index.php' ) as $front ) {
				$base = rtrim( $home_path, '/' ) . $front . '/' . $prefix . '/brownie/v1';
				if ( 0 !== strpos( $uri, $base ) ) {
					continue;
				}
				$rest = substr( $uri, strlen( $base ) );
				if ( '' === $rest || '/' === $rest[0] ) {
					return true;
				}
			}
		}
		// The rest_route fallback is only valid when WordPress runs through the front controller.
		$script = self::current_script_basename();
		if ( '' !== $script && 'index.php' !== $script ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = isset( $_GET['rest_route'] ) ? $_GET['rest_route'] : ( isset( $_POST['rest_route'] ) ? $_POST['rest_route'] : '' );
		$rest_route = is_string( $raw ) ? wp_unslash( $raw ) : '';
		if ( 0 === strpos( $rest_route, '/brownie/v1' ) ) {
			$rest = substr( $rest_route, strlen( '/brownie/v1' ) );
			return '' === $rest || '/' === $rest[0];
		}
		return false;
	}

	// Detect entry points that are not the REST API (admin-ajax, XML-RPC, cron, login, wp-admin).
	private static function is_non_rest_entry_point(): bool {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return true;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		if ( in_array( self::current_script_basename(), array( 'admin-ajax.php', 'admin-post.php', 'xmlrpc.php', 'wp-login.php', 'wp-cron.php' ), true ) ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		return false !== strpos( $uri, '/wp-admin/' );
	}

	// Safety net: a Brownie bearer user must never act outside Brownie REST routes (admin screens, ajax, etc.).
	public static function block_bearer_outside_rest(): void {
		if ( '' !== self::$authenticated_bearer_uuid && self::is_non_rest_entry_point() ) {
			wp_set_current_user( 0 );
			wp_die( 'This Brownie token can only access Brownie routes.', '', array( 'response' => 403 ) );
		}
	}

	// Stop Brownie Application Passwords from authenticating outside Brownie REST routes (XML-RPC, Basic auth elsewhere).
	public static function filter_app_password_scope( $error, $user, $item, $password ) {
		if ( is_array( $item ) && self::is_brownie_password( $item ) && ( self::is_non_rest_entry_point() || ! self::is_brownie_rest_request() ) && $error instanceof WP_Error ) {
			$error->add( 'brownie_app_password_scope', __( 'This Application Password can only access Brownie routes.', 'brownie' ) );
		}
		return $error;
	}

	// Authenticate Brownie-scoped Bearer tokens (brn1_...) strictly on /brownie/v1/* routes.
	public static function authenticate_bearer_token( $user_id ) {
		self::$authenticated_bearer_uuid = '';
		self::$bearer_auth_error         = null;

		if ( (int) $user_id > 0 ) {
			return $user_id;
		}

		$header = self::read_authorization_header();
		if ( 0 !== stripos( $header, 'Bearer brn1_' ) ) {
			return $user_id;
		}

		if ( self::is_non_rest_entry_point() || ! self::is_brownie_rest_request() ) {
			self::$bearer_auth_error = new WP_Error(
				'brownie_app_password_scope',
				__( 'This Brownie token can only access Brownie routes.', 'brownie' ),
				array( 'status' => 403 )
			);
			return 0;
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) || ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			self::$bearer_auth_error = new WP_Error(
				'brownie_bearer_unavailable',
				__( 'Application Passwords are not available on this site.', 'brownie' ),
				array( 'status' => 403 )
			);
			return 0;
		}

		$token_body = substr( $header, 12 );
		$decoded    = base64_decode( strtr( $token_body, '-_', '+/' ), true );
		if ( ! is_string( $decoded ) || false === strpos( $decoded, ':' ) ) {
			self::$bearer_auth_error = new WP_Error(
				'brownie_invalid_token',
				__( 'Invalid Brownie bearer token.', 'brownie' ),
				array( 'status' => 401 )
			);
			return 0;
		}

		list( $login, $secret ) = explode( ':', $decoded, 2 );
		$clean_secret           = (string) preg_replace( '/[^a-z\d]/i', '', $secret );
		if ( '' === $login || '' === $clean_secret ) {
			self::$bearer_auth_error = new WP_Error(
				'brownie_invalid_token',
				__( 'Invalid Brownie bearer token.', 'brownie' ),
				array( 'status' => 401 )
			);
			return 0;
		}

		$user = get_user_by( 'login', $login );
		if ( ! $user ) {
			self::$bearer_auth_error = new WP_Error(
				'brownie_invalid_token',
				__( 'Invalid Brownie bearer token.', 'brownie' ),
				array( 'status' => 401 )
			);
			return 0;
		}

		$passwords = WP_Application_Passwords::get_user_application_passwords( (int) $user->ID );
		foreach ( $passwords as $item ) {
			if ( ! is_array( $item ) || empty( $item['password'] ) || empty( $item['uuid'] ) ) {
				continue;
			}
			if ( ! self::is_brownie_password( $item ) ) {
				continue;
			}
			// WordPress 6.8+ hashes Application Passwords with a fast hash, so use its own checker when it exists.
			$secret_ok = method_exists( 'WP_Application_Passwords', 'check_password' )
				? WP_Application_Passwords::check_password( $clean_secret, (string) $item['password'] )
				: wp_check_password( $clean_secret, (string) $item['password'], (int) $user->ID );
			if ( $secret_ok ) {
				WP_Application_Passwords::record_application_password_usage( (int) $user->ID, (string) $item['uuid'] );
				self::$authenticated_bearer_uuid = (string) $item['uuid'];
				return (int) $user->ID;
			}
		}

		// Remember the last rejected token for this user (hint for the Connections page); at most one write per 60 seconds.
		$reject_key = self::REJECT_PREFIX . (int) $user->ID;
		$last_reject = (int) get_transient( $reject_key );
		if ( time() - $last_reject >= 60 ) {
			set_transient( $reject_key, time(), 7 * DAY_IN_SECONDS );
		}

		self::$bearer_auth_error = new WP_Error(
			'brownie_invalid_token',
			__( 'Invalid or revoked Brownie bearer token.', 'brownie' ),
			array( 'status' => 401 )
		);
		return 0;
	}

	// Surface Bearer token authentication errors or confirm clean authentication to REST server.
	public static function filter_rest_authentication_errors( $result ) {
		if ( null !== self::$bearer_auth_error ) {
			return self::$bearer_auth_error;
		}
		if ( '' !== self::$authenticated_bearer_uuid ) {
			return true;
		}
		return $result;
	}

	// Return the authenticated Brownie Application Password UUID for the active request.
	public static function active_connection_uuid(): string {
		return self::$active_connection_uuid;
	}

	// Resolve client IP using an administrator-selected trusted proxy header when configured.
	public static function request_ip(): string {
		$settings   = brownie_get_settings();
		$header     = $settings['trusted_proxy_header'] ?? 'none';
		$server_key = 'x_forwarded_for' === $header ? 'HTTP_X_FORWARDED_FOR' : ( 'cf_connecting_ip' === $header ? 'HTTP_CF_CONNECTING_IP' : '' );
		if ( '' !== $server_key && isset( $_SERVER[ $server_key ] ) && is_string( $_SERVER[ $server_key ] ) ) {
			foreach ( explode( ',', $_SERVER[ $server_key ] ) as $candidate ) {
				$candidate = trim( $candidate );
				if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return $candidate;
				}
			}
		}
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? trim( $_SERVER['REMOTE_ADDR'] ) : '';
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : 'unknown';
	}

	// Record metadata-only access history for pairing and authenticated Brownie requests.
	private static function record_access( string $uuid, string $event, string $method, string $route, string $device = '' ): void {
		global $wpdb;
		$wpdb->insert(
			brownie_table_ai_access(),
			array(
				'password_uuid' => $uuid,
				'event'         => sanitize_key( $event ),
				'method'        => substr( sanitize_text_field( $method ), 0, 10 ),
				'route'         => substr( sanitize_text_field( $route ), 0, 120 ),
				'device'        => substr( sanitize_text_field( $device ), 0, 48 ),
				'client_ip'     => self::request_ip(),
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	// Check whether a pairing code's expiration timestamp has passed.
	public static function pairing_code_is_expired( int $expires_at, ?int $now = null ): bool {
		return $expires_at <= ( null === $now ? time() : $now );
	}

	// Compute a keyed HMAC hash for storing pairing codes without plaintext persistence.
	public static function pairing_hash( string $code ): string {
		return hash_hmac( 'sha256', $code, wp_salt( 'auth' ) );
	}

	// Build the connection slug from a host name (same rule as the Python skill: lowercase, runs of non [a-z0-9] become one underscore).
	public static function site_slug_for_host( string $host ): string {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $host ) ), '_' );
		return '' === $slug ? 'site' : $slug;
	}

	// Decide whether pairing over plain HTTP is acceptable (HTTPS, local/private hosts, or the wp-config opt-in).
	public static function http_pairing_allowed(): bool {
		if ( is_ssl() ) {
			return true;
		}
		if ( defined( 'BROWNIE_ALLOW_HTTP_PAIRING' ) && BROWNIE_ALLOW_HTTP_PAIRING ) {
			return true;
		}
		if ( 'local' === wp_get_environment_type() ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = trim( $host, '[]' );
		if ( '' === $host ) {
			return false;
		}
		if ( 'localhost' === $host ) {
			return true;
		}
		foreach ( array( '.localhost', '.local', '.test' ) as $suffix ) {
			if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		// A valid IP that is NOT public (loopback, private or reserved range) counts as local.
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}

	// Generate a 60-second single-use pairing key (brownie1:...).
	public static function make_pairing_key( int $user_id ): array {
		$code   = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$hash   = self::pairing_hash( $code );
		$now    = time();
		$record = array(
			'created'    => $now,
			'expires'    => $now + self::PAIRING_TTL_SECONDS,
			'created_by' => $user_id,
			'site_url'   => untrailingslashit( site_url( '/' ) ),
		);

		if ( ! add_option( self::PAIR_OPTION_PREFIX . $hash, $record, '', false ) ) {
			throw new RuntimeException( 'Could not create a unique pairing code.' );
		}

		$payload = wp_json_encode(
			array(
				'v'            => 1,
				'site_url'     => $record['site_url'],
				'pair_url'     => rest_url( 'brownie/v1/pair' ),
				'pairing_code' => $code,
			)
		);
		if ( ! is_string( $payload ) || '' === $payload ) {
			delete_option( self::PAIR_OPTION_PREFIX . $hash );
			throw new RuntimeException( 'Could not encode the pairing key.' );
		}

		$key = 'brownie1:' . rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' );
		return array(
			'key'     => $key,
			'hash'    => $hash,
			'expires' => $record['expires'],
		);
	}

	// Delete all pairing and claim options during uninstall cleanup.
	public static function delete_pairing_options(): void {
		global $wpdb;
		$like  = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( is_array( $names ) ) {
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}
		$like  = $wpdb->esc_like( self::CLAIM_OPTION_PREFIX ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( is_array( $names ) ) {
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}
	}

	// Purge expired pairing options during scheduled cleanup.
	public static function delete_expired_pairings(): void {
		global $wpdb;
		$like = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( ! is_array( $rows ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			$record = maybe_unserialize( $row->option_value );
			if ( ! is_array( $record ) || empty( $record['expires'] ) || (int) $record['expires'] <= time() ) {
				delete_option( $row->option_name );
				$hash = substr( (string) $row->option_name, strlen( self::PAIR_OPTION_PREFIX ) );
				delete_option( self::CLAIM_OPTION_PREFIX . $hash );
			}
		}
	}

	// Build a hashed transient key for pairing rate limits.
	private static function rate_key( string $kind, string $ip ): string {
		return 'brownie_pair_rate_' . $kind . '_' . hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	// Enforce per-IP attempt and success rate limits on /pair.
	private static function rate_limited( string $kind, string $ip, int $limit, int $window ): bool {
		$key   = self::rate_key( $kind, $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, $window );
		return false;
	}

	// Redeem a 60-second pairing code over HTTPS and return a scoped Application Password + Bearer token.
	public static function handle_pair( WP_REST_Request $request ): WP_REST_Response {
		if ( ! self::http_pairing_allowed() ) {
			return self::pair_error( 403 );
		}
		$ip = self::request_ip();
		if ( self::rate_limited( 'attempt', $ip, 5, 15 * MINUTE_IN_SECONDS ) ) {
			return self::pair_error( 429 );
		}

		$body = $request->get_json_params();
		$code = is_array( $body ) && isset( $body['pairing_code'] ) && is_string( $body['pairing_code'] ) ? $body['pairing_code'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $code ) ) {
			return self::pair_error( 401 );
		}

		$hash        = self::pairing_hash( $code );
		$option      = self::PAIR_OPTION_PREFIX . $hash;
		$claim       = self::CLAIM_OPTION_PREFIX . $hash;
		$pair_record = get_option( $option, false );
		if ( ! is_array( $pair_record ) || empty( $pair_record['expires'] ) || self::pairing_code_is_expired( (int) $pair_record['expires'] ) ) {
			delete_option( $option );
			return self::pair_error( 401 );
		}

		if ( ! add_option( $claim, time(), '', false ) ) {
			return self::pair_error( 401 );
		}
		if ( self::pairing_code_is_expired( (int) $pair_record['expires'] ) ) {
			delete_option( $claim );
			delete_option( $option );
			return self::pair_error( 401 );
		}

		$user = get_user_by( 'login', 'brownie-ai' );
		if ( ! $user || ! in_array( 'editor', (array) $user->roles, true ) || in_array( 'administrator', (array) $user->roles, true ) ) {
			delete_option( $claim );
			return self::pair_error( 409 );
		}
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			delete_option( $claim );
			return self::pair_error( 409 );
		}
		if ( self::rate_limited( 'success', $ip, 5, HOUR_IN_SECONDS ) ) {
			delete_option( $claim );
			return self::pair_error( 429 );
		}

		$harness_req = is_array( $body ) && isset( $body['harness'] ) && is_string( $body['harness'] ) ? $body['harness'] : 'dsh';
		$harness     = self::get_harness( $harness_req );

		$device = isset( $body['device'] ) && is_string( $body['device'] ) ? sanitize_text_field( $body['device'] ) : '';
		$device = trim( function_exists( 'mb_substr' ) ? mb_substr( $device, 0, 48 ) : substr( $device, 0, 48 ) );
		if ( '' === $device ) {
			$device = $harness['label'];
		}
		if ( preg_match( '/brownie1:|brn1_|[A-Za-z0-9_-]{32,}/i', $device ) ) {
			$device = $harness['label'];
		}
		$name    = sprintf( 'Brownie for %s - %s - %s', $harness['label'], $device, wp_date( 'Y-m-d' ) );
		$created = WP_Application_Passwords::create_new_application_password(
			(int) $user->ID,
			array(
				'name'   => $name,
				'app_id' => $harness['app_id'],
			)
		);
		if ( is_wp_error( $created ) || ! is_array( $created ) || empty( $created[0] ) || empty( $created[1]['uuid'] ) ) {
			delete_option( $claim );
			return self::pair_error( 500 );
		}

		$uuid             = (string) $created[1]['uuid'];
		$devices          = get_option( 'brownie_dsh_devices', array() );
		$devices          = is_array( $devices ) ? $devices : array();
		$devices[ $uuid ] = array(
			'user_id'    => (int) $user->ID,
			'harness'    => $harness['key'],
			'device'     => $device,
			'created'    => time(),
			'pairing_ip' => $ip,
		);
		update_option( 'brownie_dsh_devices', $devices, false );
		self::record_access( $uuid, 'pairing_redeemed', 'POST', '/brownie/v1/pair', $device );
		// Tell the admin's live status check that this key was used (no secrets stored).
		set_transient( self::DONE_PREFIX . $hash, array( 'by' => (int) ( $pair_record['created_by'] ?? 0 ), 'harness' => $harness['key'] ), 5 * MINUTE_IN_SECONDS );
		delete_option( $option );
		delete_option( $claim );

		global $wpdb;
		$wpdb->insert(
			brownie_table_log(),
			array(
				'job_id'      => '',
				'tool'        => 'app-connect',
				'object_type' => 'application',
				'object_id'   => 0,
				'object_key'  => $harness['key'],
				'field'       => 'app',
				'old_value'   => '',
				'new_value'   => '',
				'ai_name'     => $harness['label'],
				'user_id'     => (int) $user->ID,
				'status'      => 'connected',
				'message'     => sprintf(
					/* translators: %s: harness label */
					__( 'Brownie for %s pairing completed. See Connections for details.', 'brownie' ),
					$harness['label']
				),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'undone_at'   => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		$plain_pw = (string) $created[0];
		$response = new WP_REST_Response(
			array(
				'ok'    => true,
				'data'  => array(
					'site_name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'site_url'     => untrailingslashit( site_url( '/' ) ),
					'username'     => $user->user_login,
					'password'     => $plain_pw,
					'mcp_url'      => rest_url( 'brownie/v1/mcp' ),
					'rest_url'     => rest_url( 'brownie/v1/' ),
					'bearer_token' => self::encode_bearer_token( $user->user_login, $plain_pw ),
					'harness'      => $harness['key'],
				),
				'error' => null,
			),
			201
		);
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}

	// Build a uniform pairing error response so invalid codes do not leak state.
	private static function pair_error( int $status = 400 ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'    => false,
				'data'  => null,
				'error' => array(
					'code'    => 'pairing_failed',
					'message' => __( 'Brownie could not complete pairing. Check the code and try again.', 'brownie' ),
				),
			),
			$status
		);
	}

	// Add no-store and noindex headers to every /brownie/v1/pair response including errors.
	public static function protect_pair_response( $response, WP_REST_Server $server, WP_REST_Request $request ) {
		unset( $server );
		if ( '/brownie/v1/pair' !== (string) $request->get_route() ) {
			return $response;
		}
		if ( is_wp_error( $response ) ) {
			$response = rest_convert_error_to_response( $response );
		} elseif ( ! $response instanceof WP_REST_Response ) {
			$response = rest_ensure_response( $response );
		}
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'X-Robots-Tag', 'noindex' );
		}
		return $response;
	}

	// Check whether an Application Password belongs to any Brownie harness.
	public static function is_brownie_password( array $item ): bool {
		$app_id = (string) ( $item['app_id'] ?? '' );
		foreach ( self::harness_definitions() as $meta ) {
			if ( $meta['app_id'] === $app_id ) {
				return true;
			}
		}
		return 'Brownie AI' === ( $item['name'] ?? '' );
	}

	// Record device metadata when a Brownie Application Password is created.
	public static function on_password_created( int $user_id, array $item, string $plain_password, array $args ): void {
		unset( $plain_password, $args );
		if ( ! self::is_brownie_password( $item ) || empty( $item['uuid'] ) ) {
			return;
		}
		$uuid    = (string) $item['uuid'];
		$devices = get_option( 'brownie_dsh_devices', array() );
		$devices = is_array( $devices ) ? $devices : array();
		if ( isset( $devices[ $uuid ] ) ) {
			return;
		}
		$harness_key      = self::harness_key_for_app_id( (string) ( $item['app_id'] ?? '' ) );
		$harness          = self::get_harness( $harness_key );
		$devices[ $uuid ] = array(
			'user_id' => $user_id,
			'harness' => $harness_key,
			'device'  => $harness['label'],
			'created' => time(),
		);
		update_option( 'brownie_dsh_devices', $devices, false );
	}

	// Delete usage counters, reported names, and device metadata when a Brownie password is revoked.
	public static function on_password_deleted( int $user_id, array $item ): void {
		unset( $user_id );
		if ( ! self::is_brownie_password( $item ) || empty( $item['uuid'] ) ) {
			return;
		}
		global $wpdb;
		$uuid  = (string) $item['uuid'];
		$usage = brownie_table_ai_usage();
		$names = brownie_table_ai_names();
		$wpdb->delete( $usage, array( 'password_uuid' => $uuid ), array( '%s' ) );
		$wpdb->delete( $names, array( 'password_uuid' => $uuid ), array( '%s' ) );
		$devices = get_option( 'brownie_dsh_devices', array() );
		if ( is_array( $devices ) && isset( $devices[ $uuid ] ) ) {
			unset( $devices[ $uuid ] );
			update_option( 'brownie_dsh_devices', $devices, false );
		}
	}

	// Restrict Brownie Application Passwords to /brownie/v1/* routes and log request usage.
	public static function guard_and_track_request( $result, WP_REST_Server $server, WP_REST_Request $request ) {
		unset( $server );
		self::$active_connection_uuid = '';

		$uuid = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : '';
		if ( ! is_string( $uuid ) || '' === $uuid ) {
			$uuid = self::$authenticated_bearer_uuid;
		}
		if ( ! is_string( $uuid ) || '' === $uuid || ! class_exists( 'WP_Application_Passwords' ) ) {
			return $result;
		}
		$user_id = get_current_user_id();
		$item    = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! is_array( $item ) || ! self::is_brownie_password( $item ) ) {
			return $result;
		}

		self::$active_connection_uuid = $uuid;
		$route                        = (string) $request->get_route();
		$devices                      = get_option( 'brownie_dsh_devices', array() );
		$device                       = is_array( $devices ) && isset( $devices[ $uuid ]['device'] ) ? (string) $devices[ $uuid ]['device'] : '';
		self::record_access( $uuid, 'request', (string) $request->get_method(), $route, $device );
		if ( ! preg_match( '#^/brownie/v1(?:/|$)#', $route ) ) {
			return new WP_Error( 'brownie_app_password_scope', __( 'This Application Password can only access Brownie routes.', 'brownie' ), array( 'status' => 403 ) );
		}
		if ( '/brownie/v1/pair' !== $route ) {
			self::record_usage( $uuid, (string) $request->get_header( 'x_brownie_ai' ) );
		}
		return $result;
	}

	// Record daily call counts and reported AI names using portable update-then-insert queries.
	public static function record_usage( string $uuid, string $reported_name ): void {
		global $wpdb;
		$usage = brownie_table_ai_usage();
		$day   = wp_date( 'Y-m-d' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE `{$usage}` SET calls = calls + 1 WHERE password_uuid = %s AND usage_day = %s", $uuid, $day ) );
		if ( ! $updated ) {
			$suppress = $wpdb->suppress_errors( true );
			$inserted = $wpdb->insert(
				$usage,
				array(
					'password_uuid' => $uuid,
					'usage_day'     => $day,
					'calls'         => 1,
				),
				array( '%s', '%s', '%d' )
			);
			$wpdb->suppress_errors( $suppress );
			if ( false === $inserted ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "UPDATE `{$usage}` SET calls = calls + 1 WHERE password_uuid = %s AND usage_day = %s", $uuid, $day ) );
			}
		}

		self::record_client_name( $uuid, $reported_name );
	}

	// Store an AI client label without incrementing the request counter.
	public static function record_client_name( string $uuid, string $reported_name ): void {
		global $wpdb;
		$name = sanitize_text_field( $reported_name );
		$name = trim( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 ) );
		if ( '' === $name ) {
			return;
		}
		$names = brownie_table_ai_names();
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$name_updated = $wpdb->query( $wpdb->prepare( "UPDATE `{$names}` SET last_seen = %s WHERE password_uuid = %s AND ai_name = %s", $now, $uuid, $name ) );
		if ( ! $name_updated ) {
			$suppress      = $wpdb->suppress_errors( true );
			$name_inserted = $wpdb->insert(
				$names,
				array(
					'password_uuid' => $uuid,
					'ai_name'       => $name,
					'first_seen'    => $now,
					'last_seen'     => $now,
				),
				array( '%s', '%s', '%s', '%s' )
			);
			$wpdb->suppress_errors( $suppress );
			if ( false === $name_inserted ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "UPDATE `{$names}` SET last_seen = %s WHERE password_uuid = %s AND ai_name = %s", $now, $uuid, $name ) );
			}
		}
	}

	// Return all active Brownie Application Passwords by querying only users with Application Passwords meta.
	public static function get_connected_passwords(): array {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return array();
		}
		global $wpdb;
		$meta_key = defined( 'WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS' )
			? WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS
			: '_application_passwords';
		$user_ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $meta_key )
		);
		if ( ! is_array( $user_ids ) || empty( $user_ids ) ) {
			return array();
		}

		$connections = array();
		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( ! $user ) {
				continue;
			}
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
				if ( ! is_array( $item ) || ! self::is_brownie_password( $item ) ) {
					continue;
				}
				$connections[] = array( 'user' => $user, 'item' => $item );
			}
		}
		return $connections;
	}

	// Return unexpired unused pairing codes.
	public static function get_active_pairings(): array {
		global $wpdb;
		$like   = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$active = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$record = maybe_unserialize( $row->option_value );
				if ( is_array( $record ) && ! empty( $record['expires'] ) && (int) $record['expires'] > time() ) {
					$active[] = array(
						'hash'   => substr( (string) $row->option_name, strlen( self::PAIR_OPTION_PREFIX ) ),
						'record' => $record,
					);
				}
			}
		}
		return $active;
	}

	// Cancel an unused pairing code by hash.
	public static function cancel_pairing( string $hash ): bool {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
			return false;
		}
		$removed = delete_option( self::PAIR_OPTION_PREFIX . $hash );
		delete_option( self::CLAIM_OPTION_PREFIX . $hash );
		return $removed;
	}

	// Revoke a single Brownie Application Password connection.
	public static function revoke_connected_password( int $user_id, string $uuid ) {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'WP_Application_Passwords' ) || ! preg_match( '/^[a-f0-9-]{36}$/i', $uuid ) ) {
			return new WP_Error( 'brownie_revoke_denied', __( 'This Brownie connection could not be revoked.', 'brownie' ) );
		}

		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! is_array( $item ) || ! self::is_brownie_password( $item ) ) {
			return new WP_Error( 'brownie_connection_not_found', __( 'This Brownie connection could not be found.', 'brownie' ) );
		}

		return WP_Application_Passwords::delete_application_password( $user_id, $uuid );
	}

	// Return today's call count, 7-day call count, and recent reported AI names for one credential.
	public static function usage_for( string $uuid ): array {
		global $wpdb;
		$table       = brownie_table_ai_usage();
		$today       = wp_date( 'Y-m-d' );
		$tz          = wp_timezone();
		$start       = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-6 days' )->format( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$today_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT calls FROM `{$table}` WHERE password_uuid = %s AND usage_day = %s", $uuid, $today ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$week_count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(calls), 0) FROM `{$table}` WHERE password_uuid = %s AND usage_day >= %s AND usage_day <= %s", $uuid, $start, $today ) );
		$names_table = brownie_table_ai_names();
		$cutoff      = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$reported    = $wpdb->get_col( $wpdb->prepare( "SELECT ai_name FROM `{$names_table}` WHERE password_uuid = %s AND last_seen >= %s ORDER BY last_seen DESC LIMIT 10", $uuid, $cutoff ) );
		return array( 'today' => $today_count, 'week' => $week_count, 'reported_names' => is_array( $reported ) ? $reported : array() );
	}

	// Return the latest recorded client IP for a credential.
	private static function last_ip_for( string $uuid, string $fallback = '' ): string {
		global $wpdb;
		$table = brownie_table_ai_access();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ip = $wpdb->get_var( $wpdb->prepare( "SELECT client_ip FROM `{$table}` WHERE password_uuid = %s AND client_ip != '' ORDER BY id DESC LIMIT 1", $uuid ) );
		return is_string( $ip ) && '' !== $ip ? $ip : $fallback;
	}

	// Return recent metadata-only access events across Brownie credentials.
	private static function recent_access_history( int $limit = 100 ): array {
		global $wpdb;
		$table = brownie_table_ai_access();
		$limit = max( 1, min( 250, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT password_uuid, event, method, route, device, client_ip, created_at FROM `{$table}` ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	// Build the basic facts of every Brownie connection (no usage queries, so it stays cheap).
	private static function connection_base(): array {
		$devices = get_option( 'brownie_dsh_devices', array() );
		$devices = is_array( $devices ) ? $devices : array();
		$rows    = array();
		foreach ( self::get_connected_passwords() as $connection ) {
			$item        = $connection['item'];
			$uuid        = (string) $item['uuid'];
			$info        = isset( $devices[ $uuid ] ) && is_array( $devices[ $uuid ] ) ? $devices[ $uuid ] : array();
			$harness_key = (string) ( $info['harness'] ?? self::harness_key_for_app_id( (string) ( $item['app_id'] ?? '' ) ) );
			$created     = (int) ( $item['created'] ?? 0 );
			$last_used   = (int) ( $item['last_used'] ?? 0 );
			$ref         = $last_used > 0 ? $last_used : $created;
			$rows[]      = array(
				'uuid'       => $uuid,
				'user'       => $connection['user'],
				'item'       => $item,
				'harness'    => $harness_key,
				'label'      => self::get_harness( $harness_key )['label'],
				'device'     => (string) ( $info['device'] ?? '' ),
				'created'    => $created,
				'last_used'  => $last_used,
				'ref_time'   => $ref,
				'never_used' => 0 === $last_used,
			);
		}
		return $rows;
	}

	// Return connections not used (or, if never used, not created) within the given number of days.
	public static function stale_connections( int $days = 90 ): array {
		$limit = time() - ( max( 1, $days ) * DAY_IN_SECONDS );
		$stale = array();
		foreach ( self::connection_base() as $row ) {
			if ( $row['ref_time'] > 0 && $row['ref_time'] < $limit ) {
				$row['days_idle'] = (int) floor( ( time() - $row['ref_time'] ) / DAY_IN_SECONDS );
				$stale[]          = $row;
			}
		}
		return $stale;
	}

	// Return every connection with its 7-day call count, stale flag and last rejected-token time for the Connections cards.
	public static function connection_cards(): array {
		$stale = array();
		foreach ( self::stale_connections( 90 ) as $row ) {
			$stale[ $row['uuid'] ] = true;
		}
		$rows = self::connection_base();
		foreach ( $rows as $i => $row ) {
			$usage                  = self::usage_for( $row['uuid'] );
			$rows[ $i ]['week']     = (int) $usage['week'];
			$rows[ $i ]['stale']    = isset( $stale[ $row['uuid'] ] );
			$rows[ $i ]['rejected'] = (int) get_transient( self::REJECT_PREFIX . (int) $row['user']->ID );
		}
		return $rows;
	}

	// Live status of a pairing key for its creator: pending, connected or expired (the key itself is never sent).
	public static function ajax_pairing_status(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'brownie_pairing_status', 'nonce', false ) ) {
			wp_send_json_error( array( 'status' => 'denied' ), 403 );
		}
		$hash = isset( $_POST['hash'] ) && is_string( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
			wp_send_json_error( array( 'status' => 'denied' ), 400 );
		}
		$me   = get_current_user_id();
		$done = get_transient( self::DONE_PREFIX . $hash );
		if ( is_array( $done ) && (int) ( $done['by'] ?? 0 ) === $me ) {
			wp_send_json_success( array( 'status' => 'connected', 'ai' => self::get_harness( (string) ( $done['harness'] ?? '' ) )['label'] ) );
		}
		$record = get_option( self::PAIR_OPTION_PREFIX . $hash, false );
		if ( is_array( $record ) && (int) ( $record['created_by'] ?? 0 ) === $me && ! self::pairing_code_is_expired( (int) ( $record['expires'] ?? 0 ) ) ) {
			wp_send_json_success( array( 'status' => 'pending', 'ai' => '' ) );
		}
		wp_send_json_success( array( 'status' => 'expired', 'ai' => '' ) );
	}

	// Render the access-history table: the latest rows first, the rest inside a fold.
	public static function render_history_table( int $show = 5 ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$history = self::recent_access_history();
		if ( empty( $history ) ) {
			echo '<p>' . esc_html__( 'No access history has been recorded yet.', 'brownie' ) . '</p>';
			return;
		}
		$fmt  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$head = '<thead><tr><th>' . esc_html__( 'Time', 'brownie' ) . '</th><th>' . esc_html__( 'Event', 'brownie' ) . '</th><th>' . esc_html__( 'Device', 'brownie' ) . '</th><th>' . esc_html__( 'IP as seen by the site', 'brownie' ) . '</th><th>' . esc_html__( 'Request', 'brownie' ) . '</th></tr></thead>';
		// Build the table rows for a slice of the history.
		$rows = static function ( array $slice ) use ( $fmt ): string {
			$out = '';
			foreach ( $slice as $e ) {
				$out .= '<tr><td>' . esc_html( mysql2date( $fmt, (string) $e['created_at'] ) ) . '</td><td>' . esc_html( (string) $e['event'] ) . '</td><td>' . esc_html( (string) $e['device'] ?: '-' ) . '</td><td>' . esc_html( (string) $e['client_ip'] ?: '-' ) . '</td><td>' . esc_html( trim( (string) $e['method'] . ' ' . (string) $e['route'] ) ) . '</td></tr>';
			}
			return $out;
		};
		echo '<div style="overflow-x:auto;"><table class="widefat striped">' . $head . '<tbody>' . $rows( array_slice( $history, 0, $show ) ) . '</tbody></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every cell is escaped in $rows().
		$rest = array_slice( $history, $show );
		if ( $rest ) {
			echo '<details class="brownie-fold brownie-conn-more"><summary>' . esc_html( sprintf( /* translators: %d: number of older rows */ __( 'Show all (%d more)', 'brownie' ), count( $rest ) ) ) . '</summary><div style="overflow-x:auto;"><table class="widefat striped">' . $head . '<tbody>' . $rows( $rest ) . '</tbody></table></div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every cell is escaped in $rows().
		}
	}

	// Render the unused (still valid) pairing keys with their Cancel buttons.
	public static function render_unused_pairings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pairings = self::get_active_pairings();
		if ( empty( $pairings ) ) {
			return;
		}
		$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<h4><?php esc_html_e( 'Unused pairing codes', 'brownie' ); ?></h4>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Created', 'brownie' ); ?></th><th><?php esc_html_e( 'Expires', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead><tbody>
		<?php foreach ( $pairings as $pairing ) : $record = $pairing['record']; ?>
			<tr><td><?php echo esc_html( wp_date( $fmt, (int) $record['created'] ) ); ?></td><td><?php echo esc_html( wp_date( $fmt, (int) $record['expires'] ) ); ?></td><td><form method="post" style="display:inline;"><?php wp_nonce_field( 'brownie_pair_cancel_' . $pairing['hash'] ); ?><input type="hidden" name="brownie_connect_action" value="cancel_pairing" /><input type="hidden" name="pairing_hash" value="<?php echo esc_attr( $pairing['hash'] ); ?>" /><button type="submit" class="button button-small"><?php esc_html_e( 'Cancel', 'brownie' ); ?></button></form></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}

}

class Brownie_MCP_Server {

	// Maximum number of JSON-RPC messages accepted in one batch request.
	const MAX_BATCH = 20;

	// Check permission for the native /brownie/v1/mcp Streamable HTTP endpoint.
	public static function permission_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'brownie_auth_required',
				__( 'Authentication required.', 'brownie' ),
				array( 'status' => 401 )
			);
		}
		return current_user_can( 'edit_others_posts' );
	}

	// Handle Streamable HTTP MCP requests (POST JSON-RPC, GET 405, DELETE 200).
	public static function handle_request( WP_REST_Request $request ): WP_REST_Response {
		$method = strtoupper( (string) $request->get_method() );
		if ( 'GET' === $method ) {
			return new WP_REST_Response(
				array(
					'error' => __( 'Server-initiated SSE streams are not used; send JSON-RPC requests via POST.', 'brownie' ),
				),
				405
			);
		}
		if ( 'DELETE' === $method ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$raw = (string) $request->get_body();
		$decoded = json_decode( $raw );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return self::jsonrpc_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => null,
					'error'   => array(
						'code'    => -32700,
						'message' => 'Parse error: invalid JSON.',
					),
				),
				400
			);
		}

		if ( is_array( $decoded ) ) {
			if ( empty( $decoded ) ) {
				return self::jsonrpc_response( self::invalid_request_message(), 400 );
			}
			// Refuse oversized batches to keep a single request cheap.
			if ( count( $decoded ) > self::MAX_BATCH ) {
				return self::jsonrpc_response(
					array(
						'jsonrpc' => '2.0',
						'id'      => null,
						'error'   => array(
							'code'    => -32600,
							'message' => 'Batch too large: send at most 20 messages per request.',
						),
					),
					400
				);
			}
			$responses = array();
			foreach ( $decoded as $msg ) {
				if ( ! ( $msg instanceof stdClass ) ) {
					$responses[] = self::invalid_request_message();
					continue;
				}
				$message = json_decode( wp_json_encode( $msg ), true );
				$resp    = self::dispatch_message( is_array( $message ) ? $message : array(), $request );
				if ( null !== $resp ) {
					$responses[] = $resp;
				}
			}
			if ( empty( $responses ) ) {
				return self::accepted_response();
			}
			return self::jsonrpc_response( $responses, 200 );
		}

		if ( ! ( $decoded instanceof stdClass ) ) {
			return self::jsonrpc_response( self::invalid_request_message(), 400 );
		}
		$message = json_decode( wp_json_encode( $decoded ), true );
		$resp    = self::dispatch_message( is_array( $message ) ? $message : array(), $request );
		if ( null === $resp ) {
			return self::accepted_response();
		}
		return self::jsonrpc_response( $resp, 200 );
	}

	// Return HTTP 202 Accepted for JSON-RPC notifications with no id.
	private static function accepted_response(): WP_REST_Response {
		$response = new WP_REST_Response( null, 202 );
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}

	// Create a JSON-RPC Invalid Request error, including for malformed batch members.
	private static function invalid_request_message(): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => null,
			'error'   => array(
				'code'    => -32600,
				'message' => 'Invalid Request',
			),
		);
	}

	// Build a JSON-RPC REST response with Brownie headers.
	private static function jsonrpc_response( $payload, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $payload, $status );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}

	// Dispatch a single JSON-RPC 2.0 MCP message and return a reply array or null for notifications.
	private static function dispatch_message( array $msg, WP_REST_Request $request ): ?array {
		$has_id = array_key_exists( 'id', $msg ) && null !== $msg['id'];
		$id     = $has_id ? $msg['id'] : null;
		$method = isset( $msg['method'] ) && is_string( $msg['method'] ) ? $msg['method'] : '';
		$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();

		if ( '2.0' !== ( $msg['jsonrpc'] ?? '' ) || '' === $method ) {
			return array(
				'jsonrpc' => '2.0',
				'id'      => $has_id ? $id : null,
				'error'   => array(
					'code'    => -32600,
					'message' => 'Invalid Request',
				),
			);
		}

		if ( 0 === strpos( $method, 'notifications/' ) || ! $has_id ) {
			if ( 'notifications/initialized' === $method ) {
				$uuid = Brownie_App_Connections::active_connection_uuid();
				if ( '' !== $uuid ) {
					Brownie_App_Connections::record_client_name( $uuid, (string) $request->get_header( 'x_brownie_ai' ) );
				}
			}
			return null;
		}

		if ( 'initialize' === $method ) {
			$client_proto = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? $params['protocolVersion'] : '2025-03-26';
			$supported    = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
			$proto        = in_array( $client_proto, $supported, true ) ? $client_proto : '2025-03-26';

			if ( ! empty( $params['clientInfo']['name'] ) && is_string( $params['clientInfo']['name'] ) ) {
				$uuid = Brownie_App_Connections::active_connection_uuid();
				if ( '' !== $uuid ) {
					Brownie_App_Connections::record_client_name( $uuid, $params['clientInfo']['name'] );
				}
			}

			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'protocolVersion' => $proto,
					'capabilities'    => array(
						'tools' => array( 'listChanged' => false ),
					),
					'serverInfo'      => array(
						'name'    => 'brownie',
						'version' => BROWNIE_VERSION,
					),
					'instructions'    => "Brownie provides monitored, rate-limited, logged, and undoable WordPress access.\n"
						. "Workflow rules:\n"
						. "1. Start with `ping` or `site-profile` to inspect the site setup and available tools.\n"
						. "2. For write tools, preview with `dry_run: true` first when supported, and pass `expected_old` values when updating existing fields.\n"
						. "3. Wrap multi-edit tasks in `job-start` and `job-finish` so Brownie's live-site watchdog verifies changed URLs.\n"
						. '4. Never guess post IDs, URLs, or old values; always read them first.',
				),
			);
		}

		if ( 'ping' === $method ) {
			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => (object) array(),
			);
		}

		if ( 'tools/list' === $method ) {
			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'tools' => self::list_mcp_tools(),
				),
			);
		}

		if ( 'tools/call' === $method ) {
			$raw_name = isset( $params['name'] ) && is_string( $params['name'] ) ? trim( $params['name'] ) : '';
			if ( 0 === strpos( $raw_name, 'brownie/' ) ) {
				$raw_name = substr( $raw_name, 8 );
			}
			$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
			if ( '' === $raw_name ) {
				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'error'   => array(
						'code'    => -32602,
						'message' => 'Missing tool name.',
					),
				);
			}

			$ai_name = (string) $request->get_header( 'x_brownie_ai' );
			if ( '' === trim( $ai_name ) && ! empty( $args['ai_name'] ) && is_string( $args['ai_name'] ) ) {
				$ai_name = $args['ai_name'];
			}
			if ( '' === trim( $ai_name ) ) {
				$ai_name = self::default_ai_name_for_connection();
			}

			$context = array(
				'ai_name' => $ai_name,
				'job_id'  => isset( $args['job_id'] ) && is_string( $args['job_id'] ) ? $args['job_id'] : '',
				'dry_run' => ! empty( $args['dry_run'] ),
			);
			$res     = Brownie_Core::run_tool( $raw_name, $args, $context );
			$text    = (string) wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $text,
						),
					),
					'isError' => empty( $res['ok'] ),
				),
			);
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => -32601,
				'message' => sprintf( 'Method not found: %s', $method ),
			),
		);
	}

	// Derive a readable AI label from the active connection's harness metadata.
	private static function default_ai_name_for_connection(): string {
		$uuid = Brownie_App_Connections::active_connection_uuid();
		if ( '' === $uuid ) {
			return 'MCP Client';
		}
		$devices = get_option( 'brownie_dsh_devices', array() );
		if ( is_array( $devices ) && isset( $devices[ $uuid ]['harness'] ) ) {
			$harness = Brownie_App_Connections::get_harness( (string) $devices[ $uuid ]['harness'] );
			return 'MCP: ' . $harness['label'];
		}
		return 'MCP Client';
	}

	// Format all available Brownie tools for MCP tools/list responses.
	private static function list_mcp_tools(): array {
		$available = Brownie_Registry::get_available_tools();
		$out       = array();

		foreach ( $available as $tool_id => $tool ) {
			if ( ! current_user_can( $tool['capability'] ) ) {
				continue;
			}
			$schema = $tool['input_schema'];
			$props  = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();

			if ( 'write' === $tool['kind'] ) {
				if ( ! isset( $props['ai_name'] ) ) {
					$props['ai_name'] = array(
						'type'        => 'string',
						'description' => __( 'Optional name of the AI assistant.', 'brownie' ),
					);
				}
				if ( empty( $tool['manage_job'] ) ) {
					if ( ! isset( $props['job_id'] ) ) {
						$props['job_id'] = array(
							'type'        => 'string',
							'description' => __( 'Optional open Brownie job ID.', 'brownie' ),
						);
					}
					if ( ( empty( $tool['external'] ) || ! empty( $tool['supports_dry_run'] ) ) && ! isset( $props['dry_run'] ) ) {
						$props['dry_run'] = array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Preview changes without saving.', 'brownie' ),
						);
					}
				}
			}

			$schema['type']       = 'object';
			$schema['properties'] = empty( $props ) ? (object) array() : $props;

			$out[] = array(
				'name'        => $tool_id,
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'title'           => $tool['label'],
					'readOnlyHint'    => ( 'read' === $tool['kind'] ),
					'destructiveHint' => ( 'write' === $tool['kind'] && ! empty( $tool['destructive'] ) ),
					'idempotentHint'  => ! empty( $tool['idempotent'] ),
					'openWorldHint'   => false,
				),
			);
		}

		return $out;
	}
}

class Brownie_REST {

	// Register Brownie REST API and native MCP endpoints.
	public static function register_routes(): void {
		register_rest_route(
			'brownie/v1',
			'/pair',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'Brownie_App_Connections', 'handle_pair' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'brownie/v1',
			'/ping',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_ping' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);

		register_rest_route(
			'brownie/v1',
			'/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_tools' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);

		register_rest_route(
			'brownie/v1',
			'/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_run' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);

		register_rest_route(
			'brownie/v1',
			'/mcp',
			array(
				'methods'             => array( WP_REST_Server::CREATABLE, WP_REST_Server::READABLE, WP_REST_Server::DELETABLE ),
				'callback'            => array( 'Brownie_MCP_Server', 'handle_request' ),
				'permission_callback' => array( 'Brownie_MCP_Server', 'permission_check' ),
			)
		);
	}

	// Verify that the REST caller is logged in.
	public static function permission_check(): bool {
		return is_user_logged_in();
	}

	// Handle GET /brownie/v1/ping.
	public static function handle_ping( WP_REST_Request $request ): WP_REST_Response {
		$ai_name = (string) $request->get_header( 'x_brownie_ai' );
		$res     = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => $ai_name ) );
		return self::make_response( $res );
	}

	// Handle GET /brownie/v1/tools with enriched extension and safety metadata.
	public static function handle_tools(): WP_REST_Response {
		$tools          = Brownie_Registry::get_tools();
		$all_extensions = Brownie_Registry::get_registered_extensions();
		$list           = array();

		foreach ( $tools as $tool ) {
			if ( ! current_user_can( $tool['capability'] ) ) {
				continue;
			}

			$availability = Brownie_Registry::check_availability( (string) $tool['id'] );
			if ( ! $availability['available'] && empty( $tool['external'] ) ) {
				continue;
			}
			$is_external    = ! empty( $tool['external'] );
			$extension      = ( $is_external && ! empty( $tool['extension'] ) ) ? (string) $tool['extension'] : '';
			$extension_name = ( '' !== $extension && isset( $all_extensions[ $extension ]['name'] ) ) ? (string) $all_extensions[ $extension ]['name'] : '';
			$is_manage_job  = ! empty( $tool['manage_job'] );
			$is_write       = ( 'write' === ( $tool['kind'] ?? 'read' ) );
			if ( ! $is_write || $is_manage_job ) {
				$supports_dry_run = false;
			} elseif ( $is_external ) {
				$supports_dry_run = ! empty( $tool['supports_dry_run'] );
			} else {
				$supports_dry_run = true;
			}

			$list[] = array(
				'id'                 => $tool['id'],
				'label'              => (string) ( $tool['label'] ?? $tool['id'] ),
				'section'            => $tool['section'],
				'kind'               => $tool['kind'],
				'description'        => $tool['description'],
				'input_schema'       => $tool['input_schema'],
				'external'           => $is_external,
				'extension'          => $extension,
				'extension_name'     => $extension_name,
				'supports_dry_run'   => $supports_dry_run,
				'destructive'        => ( $is_write && ! empty( $tool['destructive'] ) ),
				'manage_job'         => $is_manage_job,
				'available'          => (bool) $availability['available'],
				'unavailable_reason' => (string) ( $availability['reason'] ?? '' ),
			);
		}

		return self::make_response( Brownie_Core::ok( array( 'tools' => $list ) ) );
	}

	// Handle POST /brownie/v1/run.
	public static function handle_run( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		if ( ! is_array( $body ) ) {
			return self::make_response( Brownie_Core::error( 'invalid_input', __( 'Request body must be JSON.', 'brownie' ) ) );
		}

		$tool_id = isset( $body['tool'] ) && is_string( $body['tool'] ) ? trim( $body['tool'] ) : '';
		if ( '' === $tool_id ) {
			return self::make_response( Brownie_Core::error( 'invalid_input', __( 'Missing "tool" parameter.', 'brownie' ) ) );
		}

		$args    = isset( $body['args'] ) && is_array( $body['args'] ) ? $body['args'] : array();
		$context = array(
			'ai_name' => (string) $request->get_header( 'x_brownie_ai' ),
			'job_id'  => isset( $body['job_id'] ) && is_string( $body['job_id'] ) ? $body['job_id'] : '',
			'dry_run' => ! empty( $body['dry_run'] ),
		);

		$res = Brownie_Core::run_tool( $tool_id, $args, $context );
		return self::make_response( $res );
	}

	// Map Brownie error codes to HTTP status codes.
	public static function status_for_error( string $code ): int {
		switch ( $code ) {
			case 'tool_unavailable':
			case 'forbidden':
				return 403;
			case 'invalid_job':
			case 'changed_since':
			case 'duplicate_redirect':
			case 'redirect_loop':
			case 'not_undoable':
				return 409;
			case 'rate_limited':
				return 429;
			case 'not_found':
				return 404;
			case 'tool_failed':
			case 'undo_failed':
				return 500;
			default:
				return 422;
		}
	}

	// Wrap a Brownie tool result into a WP_REST_Response with version header.
	private static function make_response( array $result ): WP_REST_Response {
		$status = 200;
		if ( empty( $result['ok'] ) ) {
			$code   = $result['error']['code'] ?? 'invalid_input';
			$status = self::status_for_error( $code );
		}

		$response = new WP_REST_Response( $result, $status );
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}
}

