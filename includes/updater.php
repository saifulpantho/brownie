<?php
// Brownie for WordPress: GitHub updater with download check.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 12: GITHUB UPDATER WITH DOWNLOAD CHECK ===================== */

define( 'BROWNIE_GITHUB_REPO', 'Saifulpantho/brownie' );

class Brownie_Updater {

	// Hook WordPress plugin update checks, info modal, SHA-256 verification, and folder naming.
	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_folder' ), 10, 4 );
	}

	// Return plugin basename relative to wp-content/plugins.
	private static function plugin_slug(): string {
		return plugin_basename( BROWNIE_FILE );
	}

	// Restrict update downloads to HTTPS GitHub hosts.
	private static function is_allowed_github_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		if ( ! isset( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}
		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		return in_array( $host, array( 'github.com', 'api.github.com', 'objects.githubusercontent.com' ), true );
	}

	// Fetch and cache the latest GitHub release metadata with backup fallback.
	private static function get_release(): ?array {
		$cached = get_transient( 'brownie_github_release' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( get_transient( 'brownie_github_retry' ) ) {
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$api_url  = 'https://api.github.com/repos/' . BROWNIE_GITHUB_REPO . '/releases/latest';
		$response = wp_remote_get(
			$api_url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Brownie-WordPress-Plugin/' . BROWNIE_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) || empty( $data['assets'] ) || ! is_array( $data['assets'] ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$zip_url = '';
		$sha_url = '';
		foreach ( $data['assets'] as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
				continue;
			}
			if ( 'brownie.zip' === $asset['name'] ) {
				$zip_url = (string) $asset['browser_download_url'];
			} elseif ( 'brownie.zip.sha256' === $asset['name'] ) {
				$sha_url = (string) $asset['browser_download_url'];
			}
		}

		if ( '' === $zip_url || '' === $sha_url || ! self::is_allowed_github_url( $zip_url ) || ! self::is_allowed_github_url( $sha_url ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			return null;
		}

		$release = array(
			'version'   => ltrim( (string) $data['tag_name'], 'vV' ),
			'zip_url'   => $zip_url,
			'sha_url'   => $sha_url,
			'changelog' => isset( $data['body'] ) ? (string) $data['body'] : '',
			'published' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
		);

		set_transient( 'brownie_github_release', $release, 12 * HOUR_IN_SECONDS );
		set_transient( 'brownie_github_release_backup', $release, 7 * DAY_IN_SECONDS );
		return $release;
	}

	// Inject Brownie release availability into WordPress update transient.
	public static function check_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$release = self::get_release();
		if ( ! $release || empty( $release['version'] ) ) {
			return $transient;
		}

		$plugin_file = self::plugin_slug();
		$item        = (object) array(
			'id'          => 'github.com/' . BROWNIE_GITHUB_REPO,
			'slug'        => dirname( $plugin_file ),
			'plugin'      => $plugin_file,
			'new_version' => $release['version'],
			'url'         => 'https://github.com/' . BROWNIE_GITHUB_REPO,
			'package'     => $release['zip_url'],
			'tested'      => get_bloginfo( 'version' ),
		);
		if ( version_compare( $release['version'], BROWNIE_VERSION, '>' ) ) {
			$transient->response[ $plugin_file ] = $item;
			unset( $transient->no_update[ $plugin_file ] );
		} else {
			$item->new_version                    = BROWNIE_VERSION;
			$item->package                        = '';
			$transient->no_update[ $plugin_file ] = $item;
		}

		return $transient;
	}

	// Populate the WordPress View Details modal with Brownie changelog and metadata.
	public static function plugin_info( $res, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) ) {
			return $res;
		}

		$expected_slug = dirname( self::plugin_slug() );
		if ( $args->slug !== $expected_slug && 'brownie' !== $args->slug ) {
			return $res;
		}

		$release = self::get_release();
		if ( ! $release ) {
			return $res;
		}

		return (object) array(
			'name'          => 'Brownie',
			'slug'          => $expected_slug,
			'version'       => $release['version'],
			'author'        => '<a href="https://github.com/' . esc_attr( BROWNIE_GITHUB_REPO ) . '">Saiful Pantho</a>',
			'homepage'      => 'https://github.com/' . BROWNIE_GITHUB_REPO,
			'download_link' => $release['zip_url'],
			'last_updated'  => $release['published'],
			'sections'      => array(
				'description' => esc_html__( "Your AI's little magic helper inside WordPress.", 'brownie' ),
				'changelog'   => nl2br( esc_html( $release['changelog'] ) ),
			),
		);
	}

	// Download and verify SHA-256 checksum before WordPress installs a Brownie update.
	public static function verify_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		if ( ! is_string( $package ) ) {
			return $reply;
		}
		$hook_extra = is_array( $hook_extra ) ? $hook_extra : array();

		$plugin_file = self::plugin_slug();
		$release     = self::get_release();

		$is_brownie = ( isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $plugin_file )
			|| ( is_array( $release ) && ! empty( $release['zip_url'] ) && $package === $release['zip_url'] );

		if ( ! $is_brownie ) {
			return $reply;
		}

		if ( ! $release || empty( $release['sha_url'] ) || ! self::is_allowed_github_url( $package ) || ! self::is_allowed_github_url( $release['sha_url'] ) ) {
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		$tmp_file = download_url( $package );
		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}

		$sha_resp = wp_remote_get(
			$release['sha_url'],
			array(
				'timeout' => 15,
				'headers' => array(
					'User-Agent' => 'Brownie-WordPress-Plugin/' . BROWNIE_VERSION,
				),
			)
		);

		if ( is_wp_error( $sha_resp ) || 200 !== (int) wp_remote_retrieve_response_code( $sha_resp ) ) {
			@unlink( $tmp_file );
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		$sha_body = trim( (string) wp_remote_retrieve_body( $sha_resp ) );
		$parts    = preg_split( '/\s+/', $sha_body );
		$expected = isset( $parts[0] ) ? strtolower( trim( $parts[0] ) ) : '';
		$actual   = strtolower( (string) hash_file( 'sha256', $tmp_file ) );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $expected, $actual ) ) {
			@unlink( $tmp_file );
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		return $tmp_file;
	}

	// Rename extracted release folder to "brownie/" during plugin upgrades.
	public static function fix_source_folder( $source, $remote_source, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		global $wp_filesystem;

		if ( is_wp_error( $source ) || ! is_string( $source ) || ! is_string( $remote_source ) ) {
			return $source;
		}
		$hook_extra = is_array( $hook_extra ) ? $hook_extra : array();

		$plugin_file = self::plugin_slug();
		$is_brownie  = ( isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $plugin_file )
			|| file_exists( trailingslashit( $source ) . 'brownie.php' );

		if ( ! $is_brownie ) {
			return $source;
		}

		$desired = trailingslashit( $remote_source ) . 'brownie/';
		if ( trailingslashit( $source ) === $desired ) {
			return $source;
		}

		if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) {
			return $desired;
		}

		return $source;
	}
}

