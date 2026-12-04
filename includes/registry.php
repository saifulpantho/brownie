<?php
// Brownie for WordPress: Settings + tool registry.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 03: SETTINGS + TOOL REGISTRY ===================== */

// Return default plugin settings.
function brownie_default_settings(): array {
	return array(
		'paused'                   => false,
		'tools'                    => array(),
		'approved_plugins'         => array(),
		'alert_email'              => '',
		'rate_per_minute'          => 120,
		'rate_per_hour'            => 1000,
		'retention_days'           => 90,
		'remove_data_on_uninstall' => false,
		'log_404'                  => false,
		'auto_purge'               => true,
		'editors_php_errors'       => false,
		'trusted_proxy_header'     => 'none',
	);
}

// Return default self-protection guard state.
function brownie_default_guard(): array {
	return array(
		'disabled'  => array(),
		'incidents' => array(),
		'errors'    => array(),
	);
}

// Load and normalize Brownie settings merged with defaults and tool switches.
function brownie_get_settings(): array {
	$saved    = get_option( 'brownie_settings', array() );
	$defaults = brownie_default_settings();
	$merged   = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

	$merged['paused']                   = ! empty( $merged['paused'] );
	$merged['alert_email']              = is_string( $merged['alert_email'] ) ? $merged['alert_email'] : '';
	$merged['rate_per_minute']          = max( 1, min( 1000, (int) $merged['rate_per_minute'] ) );
	$merged['rate_per_hour']            = max( 1, min( 50000, (int) $merged['rate_per_hour'] ) );
	$merged['retention_days']           = max( 1, min( 3650, (int) $merged['retention_days'] ) );
	$merged['remove_data_on_uninstall'] = ! empty( $merged['remove_data_on_uninstall'] );
	$merged['log_404']                  = ! empty( $merged['log_404'] );
	$merged['auto_purge']               = array_key_exists( 'auto_purge', $merged ) ? ! empty( $merged['auto_purge'] ) : true;
	$merged['editors_php_errors']       = ! empty( $merged['editors_php_errors'] );
	$merged['trusted_proxy_header']     = in_array( $merged['trusted_proxy_header'], array( 'none', 'x_forwarded_for', 'cf_connecting_ip' ), true ) ? $merged['trusted_proxy_header'] : 'none';

	$approved_raw = is_array( $merged['approved_plugins'] ) ? $merged['approved_plugins'] : array();
	$approved     = array();
	foreach ( $approved_raw as $plugin_file ) {
		if ( ! is_string( $plugin_file ) ) {
			continue;
		}
		$clean = trim( wp_normalize_path( $plugin_file ) );
		if ( '' !== $clean && false === strpos( $clean, '..' ) ) {
			$approved[] = $clean;
		}
	}
	$merged['approved_plugins'] = array_values( array_unique( $approved ) );

	$off_by_default = array( 'find-replace', 'cache-clear' );
	$tools_map      = is_array( $merged['tools'] ) ? $merged['tools'] : array();
	foreach ( Brownie_Registry::get_tools() as $tool_id => $tool ) {
		if ( ! array_key_exists( $tool_id, $tools_map ) ) {
			if ( ! empty( $tool['external'] ) ) {
				$tools_map[ $tool_id ] = false;
			} else {
				$tools_map[ $tool_id ] = ! in_array( $tool_id, $off_by_default, true );
			}
		} else {
			$tools_map[ $tool_id ] = (bool) $tools_map[ $tool_id ];
		}
	}
	$merged['tools'] = $tools_map;

	return $merged;
}

// Persist Brownie settings and clear cached tool definitions.
function brownie_update_settings( array $settings ): bool {
	$updated = update_option( 'brownie_settings', $settings, false );
	Brownie_Registry::reset_cache();
	return $updated;
}

// Load self-protection guard data.
function brownie_get_guard(): array {
	$saved    = get_option( 'brownie_guard', array() );
	$defaults = brownie_default_guard();
	$guard    = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

	$guard['disabled']  = is_array( $guard['disabled'] ) ? $guard['disabled'] : array();
	$guard['incidents'] = is_array( $guard['incidents'] ) ? $guard['incidents'] : array();
	$guard['errors']    = is_array( $guard['errors'] ) ? $guard['errors'] : array();

	return $guard;
}

// Persist self-protection guard data.
function brownie_update_guard( array $guard ): bool {
	return update_option( 'brownie_guard', $guard, false );
}

class Brownie_Registry {

	private const BUILTIN_OBJECT_TYPES = array( 'post', 'attachment', 'redirect', 'option', 'cache', 'application' );

	private static ?array $tools = null;
	private static array $extensions = array();
	private static array $object_type_owners = array();
	private static array $extension_tool_owners = array();

	// Clear cached tool registry so updated settings or extensions take effect.
	public static function reset_cache(): void {
		self::$tools = null;
	}

	// Discover companion plugin extensions on init priority 5.
	public static function load_extensions(): void {
		if ( ! did_action( 'brownie_register_extensions' ) ) {
			do_action( 'brownie_register_extensions' );
		}
		self::reset_cache();
	}

	// Check whether approved extensions are locked by wp-config.php.
	public static function is_allowlist_locked(): bool {
		return defined( 'BROWNIE_APPROVED_PLUGINS' ) && is_array( BROWNIE_APPROVED_PLUGINS );
	}

	// Return normalized list of approved companion plugin basenames.
	public static function get_approved_plugins(): array {
		if ( self::is_allowlist_locked() ) {
			$source = BROWNIE_APPROVED_PLUGINS;
		} else {
			$raw_settings = get_option( 'brownie_settings', array() );
			$source       = ( is_array( $raw_settings ) && isset( $raw_settings['approved_plugins'] ) && is_array( $raw_settings['approved_plugins'] ) )
				? $raw_settings['approved_plugins']
				: array();
		}

		$out = array();
		foreach ( $source as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$clean = trim( wp_normalize_path( $item ) );
			if ( '' !== $clean && false === strpos( $clean, '..' ) ) {
				$out[] = $clean;
			}
		}
		return array_values( array_unique( $out ) );
	}

	// Check whether a specific companion plugin is approved.
	public static function is_extension_approved( string $plugin ): bool {
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( '' === $plugin ) {
			return false;
		}
		return in_array( $plugin, self::get_approved_plugins(), true );
	}

	// Report a rejected companion extension under WP_DEBUG.
	private static function reject_extension( string $plugin, string $why ): bool {
		_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: extension "%1$s" was not registered. %2$s', $plugin, $why ) ), '2.2.1' );
		return false;
	}

	// Resolve filesystem root of an active plugin or mu-plugin for callback verification.
	private static function plugin_code_root( string $plugin ): ?array {
		$active    = (array) get_option( 'active_plugins', array() );
		$is_active = in_array( $plugin, $active, true );
		if ( ! $is_active && is_multisite() ) {
			$network   = (array) get_site_option( 'active_sitewide_plugins', array() );
			$is_active = isset( $network[ $plugin ] );
		}
		if ( $is_active ) {
			$plugins_dir = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
			if ( false === strpos( $plugin, '/' ) ) {
				return array( $plugins_dir . $plugin, true );
			}
			return array( $plugins_dir . dirname( $plugin ) . '/', false );
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
			$mu_dir = trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
			if ( false === strpos( $plugin, '/' ) && is_file( $mu_dir . $plugin ) ) {
				return array( $mu_dir, false );
			}
		}
		return null;
	}

	// Return source file defining a callable using reflection.
	private static function callable_file( $callback ): string {
		try {
			if ( $callback instanceof Closure || ( is_string( $callback ) && false === strpos( $callback, '::' ) ) ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( is_string( $callback ) ) {
				$ref = new ReflectionMethod( $callback );
			} elseif ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
		} catch ( Throwable $e ) {
			return '';
		}
		$file = $ref->getFileName();
		return is_string( $file ) ? wp_normalize_path( $file ) : '';
	}

	// Verify that a callback is defined inside the claiming plugin's own files.
	private static function callback_belongs_to( $callback, array $root ): bool {
		$file = self::callable_file( $callback );
		if ( '' === $file ) {
			return false;
		}
		list( $path, $single ) = $root;
		$paths = array( $path );
		$real  = realpath( $path );
		if ( is_string( $real ) ) {
			$real    = wp_normalize_path( $real );
			$paths[] = $single ? $real : trailingslashit( $real );
		}
		foreach ( $paths as $candidate ) {
			if ( $single ? ( $file === $candidate ) : ( 0 === strpos( $file, $candidate ) ) ) {
				return true;
			}
		}
		return false;
	}

	// Enforce minimum capability strength for companion read and write tools.
	private static function capability_is_too_weak( string $cap, string $kind ): bool {
		if ( in_array( $cap, array( 'read', 'exist', 'level_0' ), true ) ) {
			return true;
		}
		$low_roles = array( 'subscriber', 'customer' );
		if ( 'write' === $kind ) {
			$low_roles = array_merge( $low_roles, array( 'contributor', 'author' ) );
		}
		foreach ( $low_roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	// Register a companion plugin extension and validate all callbacks, object types, and tools.
	public static function register_extension( array $config ): bool {
		$raw_plugin = isset( $config['plugin'] ) && is_string( $config['plugin'] ) ? trim( $config['plugin'] ) : '';
		if ( '' === $raw_plugin || false !== strpos( $raw_plugin, '..' ) ) {
			return false;
		}
		$plugin = trim( wp_normalize_path( plugin_basename( $raw_plugin ) ) );
		if ( '' === $plugin || false !== strpos( $plugin, '..' ) ) {
			return false;
		}

		$root = self::plugin_code_root( $plugin );
		if ( null === $root ) {
			return self::reject_extension( $plugin, 'That plugin is not active. Pass plugin_basename( __FILE__ ) from your main plugin file.' );
		}
		$callbacks = array();
		foreach ( array( 'can_undo', 'read_object', 'write_object', 'watchdog_urls', 'count_changes' ) as $cb_key ) {
			if ( isset( $config[ $cb_key ] ) && is_callable( $config[ $cb_key ] ) ) {
				$callbacks[ $cb_key ] = $config[ $cb_key ];
			}
		}
		if ( isset( $config['tools'] ) && is_array( $config['tools'] ) ) {
			foreach ( $config['tools'] as $t_key => $t ) {
				if ( is_array( $t ) && ! empty( $t['callback'] ) && is_callable( $t['callback'] ) ) {
					$callbacks[ 'tool ' . ( is_string( $t['id'] ?? null ) ? $t['id'] : (string) $t_key ) ] = $t['callback'];
				}
			}
		}
		foreach ( $callbacks as $cb_name => $cb ) {
			if ( ! self::callback_belongs_to( $cb, $root ) ) {
				return self::reject_extension( $plugin, sprintf( 'Callback "%s" is not defined inside this plugin\'s own files.', $cb_name ) );
			}
		}

		$name = isset( $config['name'] ) && is_string( $config['name'] ) ? sanitize_text_field( $config['name'] ) : '';
		if ( '' === $name ) {
			return false;
		}
		$description = isset( $config['description'] ) && is_string( $config['description'] ) ? sanitize_text_field( $config['description'] ) : '';

		if ( isset( self::$extensions[ $plugin ] ) ) {
			foreach ( self::$object_type_owners as $ot => $owner ) {
				if ( $owner === $plugin ) {
					unset( self::$object_type_owners[ $ot ] );
				}
			}
			foreach ( self::$extension_tool_owners as $tid => $owner ) {
				if ( $owner === $plugin ) {
					unset( self::$extension_tool_owners[ $tid ] );
				}
			}
		}

		$builtin_tools = self::get_builtin_tools();

		$object_types = array();
		if ( isset( $config['object_types'] ) && is_array( $config['object_types'] ) ) {
			foreach ( $config['object_types'] as $raw_ot ) {
				if ( ! is_string( $raw_ot ) ) {
					continue;
				}
				$ot = sanitize_key( $raw_ot );
				if ( '' === $ot || strlen( $ot ) > 20 ) {
					continue;
				}
				if ( in_array( $ot, self::BUILTIN_OBJECT_TYPES, true ) ) {
					continue;
				}
				if ( isset( self::$object_type_owners[ $ot ] ) && self::$object_type_owners[ $ot ] !== $plugin ) {
					continue;
				}
				self::$object_type_owners[ $ot ] = $plugin;
				$object_types[]                  = $ot;
			}
		}
		$object_types = array_values( array_unique( $object_types ) );

		$tools = array();
		if ( isset( $config['tools'] ) && is_array( $config['tools'] ) ) {
			foreach ( $config['tools'] as $key => $tool ) {
				if ( ! is_array( $tool ) ) {
					continue;
				}
				$raw_tid = isset( $tool['id'] ) && is_string( $tool['id'] ) ? $tool['id'] : ( is_string( $key ) ? $key : '' );
				$tid     = sanitize_key( $raw_tid );
				if ( '' === $tid || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $tid ) || strlen( $tid ) > 60 ) {
					_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: tool ID "%s" was skipped. Use only lowercase letters, digits and dashes (max 60 characters), e.g. "my-plugin-update".', $raw_tid ) ), '2.2.0' );
					continue;
				}
				if ( isset( $builtin_tools[ $tid ] ) ) {
					continue;
				}
				if ( isset( self::$extension_tool_owners[ $tid ] ) && self::$extension_tool_owners[ $tid ] !== $plugin ) {
					continue;
				}
				if ( empty( $tool['callback'] ) || ! is_callable( $tool['callback'] ) ) {
					continue;
				}

				$kind = ( isset( $tool['kind'] ) && 'write' === $tool['kind'] ) ? 'write' : 'read';
				$cap  = ( isset( $tool['capability'] ) && is_string( $tool['capability'] ) && '' !== trim( $tool['capability'] ) )
					? sanitize_text_field( $tool['capability'] )
					: 'manage_options';
				if ( self::capability_is_too_weak( $cap, $kind ) ) {
					_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: tool "%1$s" was skipped because capability "%2$s" is too weak for a %3$s tool. Use e.g. "edit_posts" (read) or "edit_others_posts" (write).', $tid, $cap, $kind ) ), '2.2.1' );
					continue;
				}
				$section = ( isset( $tool['section'] ) && is_string( $tool['section'] ) && '' !== trim( $tool['section'] ) )
					? sanitize_text_field( $tool['section'] )
					: $name;
				$label   = ( isset( $tool['label'] ) && is_string( $tool['label'] ) && '' !== trim( $tool['label'] ) )
					? sanitize_text_field( $tool['label'] )
					: $tid;
				$desc    = ( isset( $tool['description'] ) && is_string( $tool['description'] ) )
					? sanitize_text_field( $tool['description'] )
					: '';
				$schema  = ( isset( $tool['input_schema'] ) && is_array( $tool['input_schema'] ) )
					? $tool['input_schema']
					: array(
						'type'       => 'object',
						'properties' => (object) array(),
					);
				if ( empty( $schema['type'] ) ) {
					$schema['type'] = 'object';
				}

				self::$extension_tool_owners[ $tid ] = $plugin;
				$tools[ $tid ]                       = array(
					'id'               => $tid,
					'section'          => $section,
					'label'            => $label,
					'description'      => $desc,
					'kind'             => $kind,
					'capability'       => $cap,
					'idempotent'       => ! empty( $tool['idempotent'] ),
					'destructive'      => ( 'write' === $kind && ! empty( $tool['destructive'] ) ),
					'input_schema'     => $schema,
					'callback'         => $tool['callback'],
					'manage_job'       => false,
					'supports_dry_run' => ( 'write' === $kind && isset( $tool['supports_dry_run'] ) && true === $tool['supports_dry_run'] ),
					'external'         => true,
					'extension'        => $plugin,
				);
			}
		}

		self::$extensions[ $plugin ] = array(
			'plugin'        => $plugin,
			'name'          => $name,
			'description'   => $description,
			'tools'         => $tools,
			'object_types'  => $object_types,
			'can_undo'      => ( isset( $config['can_undo'] ) && is_callable( $config['can_undo'] ) ) ? $config['can_undo'] : null,
			'read_object'   => ( isset( $config['read_object'] ) && is_callable( $config['read_object'] ) ) ? $config['read_object'] : null,
			'write_object'  => ( isset( $config['write_object'] ) && is_callable( $config['write_object'] ) ) ? $config['write_object'] : null,
			'watchdog_urls' => ( isset( $config['watchdog_urls'] ) && is_callable( $config['watchdog_urls'] ) ) ? $config['watchdog_urls'] : null,
			'count_changes' => ( isset( $config['count_changes'] ) && is_callable( $config['count_changes'] ) ) ? $config['count_changes'] : null,
		);

		self::reset_cache();
		return true;
	}

	// Return all registered companion extensions (approved or pending).
	public static function get_registered_extensions(): array {
		return self::$extensions;
	}

	// Return a single approved extension by plugin basename, or null.
	public static function get_extension( string $plugin ): ?array {
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( '' === $plugin || ! isset( self::$extensions[ $plugin ] ) || ! self::is_extension_approved( $plugin ) ) {
			return null;
		}
		return self::$extensions[ $plugin ];
	}

	// Return the approved extension owning a custom object type.
	public static function get_extension_for_object_type( string $object_type ): ?array {
		$object_type = sanitize_key( $object_type );
		if ( '' === $object_type || in_array( $object_type, self::BUILTIN_OBJECT_TYPES, true ) ) {
			return null;
		}
		$plugin = self::$object_type_owners[ $object_type ] ?? '';
		if ( '' === $plugin ) {
			return null;
		}
		return self::get_extension( $plugin );
	}

	// Count applied log rows belonging to a given registered extension.
	public static function count_undoable_extension_changes( string $plugin ): int {
		global $wpdb;
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( empty( self::$extensions[ $plugin ]['object_types'] ) ) {
			return 0;
		}
		$types = array_values( self::$extensions[ $plugin ]['object_types'] );
		$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = %s AND tool != %s AND object_type IN ({$marks})", array_merge( array( 'applied', 'undo' ), $types ) ) );
	}

	// Return built-in object types reserved by core Brownie tools.
	public static function builtin_object_types(): array {
		return self::BUILTIN_OBJECT_TYPES;
	}

	// Build the built-in tool definitions with dynamic allowed post types.
	private static function get_builtin_tools(): array {
		$raw_settings       = get_option( 'brownie_settings', array() );
		$editors_php_errors = is_array( $raw_settings ) && ! empty( $raw_settings['editors_php_errors'] );

		// Derive allowed post_type enum dynamically from brownie_post_types filter.
		$allowed_post_types = Brownie_Adapters::allowed_post_types();
		if ( empty( $allowed_post_types ) ) {
			$allowed_post_types = array( 'page', 'post' );
		}
		$default_post_type = in_array( 'page', $allowed_post_types, true ) ? 'page' : $allowed_post_types[0];

		return array(
			'ping'                 => array(
				'id'           => 'ping',
				'section'      => 'Info',
				'label'        => __( 'Ping', 'brownie' ),
				'description'  => __( 'Tests the connection and returns Brownie status, active user, SEO plugin and available tools. Run this first to orient yourself.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'ping' ),
			),
			'site-profile'         => array(
				'id'           => 'site-profile',
				'section'      => 'Info',
				'label'        => __( 'Site Profile', 'brownie' ),
				'description'  => __( 'Returns WordPress/PHP versions, active theme, page builder, SEO plugin, cache plugin, WooCommerce status and content counts. Use this to understand the site setup.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'site_profile' ),
			),
			'list-pages'           => array(
				'id'           => 'list-pages',
				'section'      => 'Info',
				'label'        => __( 'List Pages', 'brownie' ),
				'description'  => __( 'Returns a paginated list of pages, posts or products with IDs, titles, URLs and modified dates. Use this to find post IDs before inspecting or editing.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'enum'        => $allowed_post_types,
							'default'     => $default_post_type,
							'description' => __( 'Content type to list.', 'brownie' ),
						),
						'status'    => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'any' ),
							'default'     => 'publish',
							'description' => __( 'Post status filter.', 'brownie' ),
						),
						'page'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'list_pages' ),
			),
			'page-text'            => array(
				'id'           => 'page-text',
				'section'      => 'Info',
				'label'        => __( 'Page Text', 'brownie' ),
				'description'  => __( 'Renders a page (including Elementor) and extracts its headings and plain text. Use this to read actual page content before writing SEO metadata.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'WordPress post or page ID.', 'brownie' ),
						),
						'max_chars' => array(
							'type'    => 'integer',
							'minimum' => 200,
							'maximum' => 20000,
							'default' => 6000,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'page_text' ),
			),
			'health-report'        => array(
				'id'           => 'health-report',
				'section'      => 'Info',
				'label'        => __( 'Health Report', 'brownie' ),
				'description'  => __( 'Summarizes core, theme and plugin versions, waiting updates, late cron jobs and direct Site Health issues. Read-only check using stored update data.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'health_report' ),
			),
			'sitemap-robots-check' => array(
				'id'           => 'sitemap-robots-check',
				'section'      => 'Info',
				'label'        => __( 'Sitemap & Robots Check', 'brownie' ),
				'description'  => __( 'Fetches robots.txt and the active XML sitemap to verify search engine access and count entries. Flags Disallow-all rules or blocked indexing.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'sitemap_robots_check' ),
			),
			'security-check'       => array(
				'id'           => 'security-check',
				'section'      => 'Info',
				'label'        => __( 'Security Check', 'brownie' ),
				'description'  => __( 'Checks WordPress security configuration, admin users, debug flags, HTTPS, XML-RPC and pending updates. Returns severity flags with plain-English fixes.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'manage_options',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'security_check' ),
			),
			'php-errors'           => array(
				'id'           => 'php-errors',
				'section'      => 'Info',
				'label'        => __( 'PHP Errors', 'brownie' ),
				'description'  => __( 'Reads the tail of the PHP debug log, groups identical messages with counts and redacts sensitive paths, emails and IPs. Filter by error type or limit.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => $editors_php_errors ? 'edit_others_posts' : 'manage_options',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'types' => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'fatal', 'warning', 'notice', 'deprecated' ),
							'default' => 'all',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'php_errors' ),
			),
			'seo-get'              => array(
				'id'           => 'seo-get',
				'section'      => 'SEO',
				'label'        => __( 'SEO Get', 'brownie' ),
				'description'  => __( 'Reads SEO title, description, focus keyword, canonical URL, robots directive and social image for one post. Use this before making targeted SEO edits.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'seo_get' ),
			),
			'seo-list'             => array(
				'id'           => 'seo-list',
				'section'      => 'SEO',
				'label'        => __( 'SEO List', 'brownie' ),
				'description'  => __( 'Returns a paginated SEO audit table with fields, lengths, robots status and issue flags across posts or pages. Set only_issues to true to focus on problems.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'   => array(
							'type'    => 'string',
							'enum'    => $allowed_post_types,
							'default' => $default_post_type,
						),
						'status'      => array(
							'type'    => 'string',
							'enum'    => array( 'publish', 'draft', 'pending', 'private', 'any' ),
							'default' => 'publish',
						),
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 25,
						),
						'only_issues' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'seo_list' ),
			),
			'heading-check'        => array(
				'id'           => 'heading-check',
				'section'      => 'SEO',
				'label'        => __( 'Heading Check', 'brownie' ),
				'description'  => __( 'Checks pages for live and content H1 heading counts and flags missing or multiple H1s. Max 20 pages per call.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'   => array(
							'type'    => 'string',
							'enum'    => $allowed_post_types,
							'default' => $default_post_type,
						),
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 10,
						),
						'only_issues' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'source'      => array(
							'type'    => 'string',
							'enum'    => array( 'live', 'content' ),
							'default' => 'live',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'heading_check' ),
			),
			'images-list'          => array(
				'id'           => 'images-list',
				'section'      => 'SEO',
				'label'        => __( 'Images List', 'brownie' ),
				'description'  => __( 'Lists image attachments with file name, title, alt text, caption and parent post. Filter by missing_alt, search text or specific IDs.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'missing_alt' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'search'      => array(
							'type'    => 'string',
							'default' => '',
						),
						'ids'         => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'images_list' ),
			),
			'broken-links'         => array(
				'id'           => 'broken-links',
				'section'      => 'SEO',
				'label'        => __( 'Broken Links', 'brownie' ),
				'description'  => __( 'Scans rendered page content for internal (and optionally external) links that return HTTP 400+ errors. Checks up to 20 pages per call with 1-hour result caching.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'        => array(
							'type'    => 'string',
							'enum'    => $allowed_post_types,
							'default' => $default_post_type,
						),
						'page'             => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'         => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 10,
						),
						'include_external' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'broken_links' ),
			),
			'orphan-pages'         => array(
				'id'           => 'orphan-pages',
				'section'      => 'SEO',
				'label'        => __( 'Orphan Pages', 'brownie' ),
				'description'  => __( 'Finds published pages with zero incoming internal links from content or navigation menus. Caches the site link graph for 1 hour unless refresh is true.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'orphan_pages' ),
			),
			'oversized-images'     => array(
				'id'           => 'oversized-images',
				'section'      => 'SEO',
				'label'        => __( 'Oversized Images', 'brownie' ),
				'description'  => __( 'Lists image attachments exceeding the size (KB) or dimension (px) thresholds, sorted largest first. Read-only check to spot heavy media files.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'min_kb'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100000,
							'default' => 300,
						),
						'max_px'   => array(
							'type'    => 'integer',
							'minimum' => 100,
							'maximum' => 20000,
							'default' => 2560,
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'oversized_images' ),
			),
			'seo-update'           => array(
				'id'           => 'seo-update',
				'section'      => 'SEO',
				'label'        => __( 'SEO Update', 'brownie' ),
				'description'  => __( 'Updates SEO title, description, focus keyword, canonical URL, robots directive or social image on one post. Supports expected_old checks and dry_run previews.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'title'         => array( 'type' => 'string' ),
						'description'   => array( 'type' => 'string' ),
						'focus_keyword' => array( 'type' => 'string' ),
						'canonical'     => array( 'type' => 'string' ),
						'robots'        => array(
							'type' => 'string',
							'enum' => array( 'default', 'index', 'noindex' ),
						),
						'social_image'  => array(
							'type'        => 'string',
							'description' => __( 'Attachment ID (preferred), image URL, or empty string to clear.', 'brownie' ),
						),
						'expected_old'  => array(
							'type'       => 'object',
							'properties' => array(
								'title'         => array( 'type' => 'string' ),
								'description'   => array( 'type' => 'string' ),
								'focus_keyword' => array( 'type' => 'string' ),
								'canonical'     => array( 'type' => 'string' ),
								'robots'        => array(
									'type' => 'string',
									'enum' => array( 'default', 'index', 'noindex' ),
								),
								'social_image'  => array( 'type' => 'string' ),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'seo_update' ),
			),
			'images-update'        => array(
				'id'           => 'images-update',
				'section'      => 'SEO',
				'label'        => __( 'Images Update', 'brownie' ),
				'description'  => __( 'Updates alt text, title or caption for 1 to 100 image attachments without touching media files. Changing only alt text on up to 100 images fits the default per-minute change limit (120). Supports expected_old checks and dry_run previews.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'images' ),
					'properties' => array(
						'images' => array(
							'type'     => 'array',
							'minItems' => 1,
							// Up to 100 images per call (raised from 20 in 2.5.0 so big alt-text jobs need fewer approvals).
							'maxItems' => 100,
							'items'    => array(
								'type'       => 'object',
								'required'   => array( 'id' ),
								'properties' => array(
									'id'           => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'alt'          => array( 'type' => 'string' ),
									'title'        => array( 'type' => 'string' ),
									'caption'      => array( 'type' => 'string' ),
									'expected_old' => array(
										'type'       => 'object',
										'properties' => array(
											'alt'     => array( 'type' => 'string' ),
											'title'   => array( 'type' => 'string' ),
											'caption' => array( 'type' => 'string' ),
										),
									),
								),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'images_update' ),
			),
			'redirects-list'       => array(
				'id'           => 'redirects-list',
				'section'      => 'Redirects',
				'label'        => __( 'Redirects List', 'brownie' ),
				'description'  => __( 'Lists configured Rank Math redirects with sources, destination, HTTP type, status and hit count. Requires Rank Math Redirections.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'status'   => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'active', 'inactive' ),
							'default' => 'all',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'redirects_list' ),
			),
			'not-found-list'       => array(
				'id'           => 'not-found-list',
				'section'      => 'Redirects',
				'label'        => __( '404 Not Found List', 'brownie' ),
				'description'  => __( 'Lists top logged 404 URLs ordered by hit count from Rank Math 404 Monitor or Brownie 404 log. Use this to spot broken URLs needing redirects.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'not_found_list' ),
			),
			'redirect-create'      => array(
				'id'           => 'redirect-create',
				'section'      => 'Redirects',
				'label'        => __( 'Create Redirect', 'brownie' ),
				'description'  => __( 'Creates a new Rank Math redirect while refusing exact duplicates and redirect loops. Undoing switches the redirect inactive rather than deleting it.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'source', 'destination' ),
					'properties' => array(
						'source'      => array( 'type' => 'string' ),
						'destination' => array( 'type' => 'string' ),
						'type'        => array(
							'type'    => 'integer',
							'enum'    => array( 301, 302, 307 ),
							'default' => 301,
						),
						'comparison'  => array(
							'type'    => 'string',
							'enum'    => array( 'exact', 'contains', 'start', 'end' ),
							'default' => 'exact',
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'redirect_create' ),
			),
			'redirect-set-status'  => array(
				'id'           => 'redirect-set-status',
				'section'      => 'Redirects',
				'label'        => __( 'Set Redirect Status', 'brownie' ),
				'description'  => __( 'Switches an existing Rank Math redirect between active and inactive. Redirects are never deleted.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id', 'status' ),
					'properties' => array(
						'id'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'status' => array(
							'type' => 'string',
							'enum' => array( 'active', 'inactive' ),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'redirect_set_status' ),
			),
			'find-replace'         => array(
				'id'           => 'find-replace',
				'section'      => 'Content',
				'label'        => __( 'Find & Replace', 'brownie' ),
				'description'  => __( 'Replaces visible plain text (never inside HTML tags, block markup or Elementor layout settings) in post content and Elementor text across allowed post types. Run a dry_run first and pass its total as expected_count.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'find', 'replace' ),
					'properties' => array(
						'find'           => array(
							'type'                => 'string',
							'preserve_whitespace' => true,
							'description'         => __( 'Plain text to search for (minimum 3 characters).', 'brownie' ),
						),
						'replace'        => array(
							'type'                => 'string',
							'allow_empty'         => true,
							'preserve_whitespace' => true,
							'default'             => '',
							'description'         => __( 'Plain replacement text (may be empty).', 'brownie' ),
						),
						'case_sensitive' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'post_types'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'post_ids'       => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'expected_count' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'max_posts'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 20,
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'find_replace' ),
			),
			'business-info-get'    => array(
				'id'           => 'business-info-get',
				'section'      => 'Content',
				'label'        => __( 'Get Business Info', 'brownie' ),
				'description'  => __( 'Reads stored business details such as name, phone, email, address, opening hours and social links. Use this before updating business fields.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'business_info_get' ),
			),
			'business-info-update' => array(
				'id'           => 'business-info-update',
				'section'      => 'Content',
				'label'        => __( 'Update Business Info', 'brownie' ),
				'description'  => __( 'Updates stored business info fields used by [brownie_info] shortcodes. Supports expected_old checks, dry_run previews and full undo.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'name'          => array( 'type' => 'string' ),
						'phone'         => array( 'type' => 'string' ),
						'email'         => array( 'type' => 'string' ),
						'address_line1' => array( 'type' => 'string' ),
						'address_line2' => array( 'type' => 'string' ),
						'city'          => array( 'type' => 'string' ),
						'region'        => array( 'type' => 'string' ),
						'postal_code'   => array( 'type' => 'string' ),
						'country'       => array( 'type' => 'string' ),
						'hours'         => array( 'type' => 'string' ),
						'website'       => array( 'type' => 'string' ),
						'facebook'      => array( 'type' => 'string' ),
						'instagram'     => array( 'type' => 'string' ),
						'tiktok'        => array( 'type' => 'string' ),
						'youtube'       => array( 'type' => 'string' ),
						'linkedin'      => array( 'type' => 'string' ),
						'expected_old'  => array(
							'type'       => 'object',
							'properties' => array(
								'name'          => array( 'type' => 'string' ),
								'phone'         => array( 'type' => 'string' ),
								'email'         => array( 'type' => 'string' ),
								'address_line1' => array( 'type' => 'string' ),
								'address_line2' => array( 'type' => 'string' ),
								'city'          => array( 'type' => 'string' ),
								'region'        => array( 'type' => 'string' ),
								'postal_code'   => array( 'type' => 'string' ),
								'country'       => array( 'type' => 'string' ),
								'hours'         => array( 'type' => 'string' ),
								'website'       => array( 'type' => 'string' ),
								'facebook'      => array( 'type' => 'string' ),
								'instagram'     => array( 'type' => 'string' ),
								'tiktok'        => array( 'type' => 'string' ),
								'youtube'       => array( 'type' => 'string' ),
								'linkedin'      => array( 'type' => 'string' ),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'business_info_update' ),
			),
			'unused-images'        => array(
				'id'           => 'unused-images',
				'section'      => 'Maintenance',
				'label'        => __( 'Unused Images', 'brownie' ),
				'description'  => __( 'Finds oldest image attachments not referenced as featured images, WooCommerce galleries, logos or inside post/Elementor content. Read-only; review before deleting.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'unused_images' ),
			),
			'cache-clear'          => array(
				'id'           => 'cache-clear',
				'section'      => 'Maintenance',
				'label'        => __( 'Clear Cache', 'brownie' ),
				'description'  => __( 'Flushes detected page or Elementor CSS caches when confirm is true. Logged for audit but cannot be undone.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'targets' => array(
							'type'    => 'array',
							'default' => array( 'all-detected' ),
							'items'   => array(
								'type' => 'string',
								'enum' => array( 'litespeed', 'elementor', 'wp-rocket', 'w3tc', 'wp-super-cache', 'all-detected' ),
							),
						),
						'confirm' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Must be true to actually purge caches.', 'brownie' ),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'cache_clear' ),
			),
			'report-data'          => array(
				'id'           => 'report-data',
				'section'      => 'Reports',
				'label'        => __( 'Monthly Report Data', 'brownie' ),
				'description'  => __( 'Summarizes Brownie changes, jobs, watchdog outcomes and incidents for a given month plus current SEO and health issue counts.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'month'   => array(
							'type'        => 'string',
							'description' => __( 'Month in YYYY-MM format (defaults to last month).', 'brownie' ),
						),
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'report_data' ),
			),
			'job-start'            => array(
				'id'           => 'job-start',
				'section'      => 'Jobs',
				'label'        => __( 'Start Job', 'brownie' ),
				'description'  => __( 'Opens a batch job so multiple write calls are grouped under one label and verified together at the end. Pass the returned job_id to write tools.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'label' ),
					'properties' => array(
						'label'   => array( 'type' => 'string' ),
						'ai_name' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'job_start' ),
			),
			'job-finish'           => array(
				'id'           => 'job-finish',
				'section'      => 'Jobs',
				'label'        => __( 'Finish Job', 'brownie' ),
				'description'  => __( 'Closes an open job, runs the site watchdog across changed pages and returns a summary. Automatically undoes the job and pauses Brownie if any check fails.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'job_id' ),
					'properties' => array(
						'job_id' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'job_finish' ),
			),
			'undo-change'          => array(
				'id'           => 'undo-change',
				'section'      => 'Jobs',
				'label'        => __( 'Undo Change', 'brownie' ),
				'description'  => __( 'Reverts a single applied change by its log ID if nothing else edited that field since. Records the undo itself in the change log.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'change_id' ),
					'properties' => array(
						'change_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'undo_change' ),
			),
			'undo-job'             => array(
				'id'           => 'undo-job',
				'section'      => 'Jobs',
				'label'        => __( 'Undo Job', 'brownie' ),
				'description'  => __( 'Reverts all applied changes in a job in reverse order and reports any fields refused because they changed since.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'job_id' ),
					'properties' => array(
						'job_id' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'undo_job' ),
			),
			'log-list'             => array(
				'id'           => 'log-list',
				'section'      => 'Log',
				'label'        => __( 'Log List', 'brownie' ),
				'description'  => __( 'Lists recent Brownie log entries with old and new values truncated to 200 characters. Filter by job_id, status or tool.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'job_id'   => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'tool'     => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'log_list' ),
			),
		);
	}

	// Return all built-in tools plus tools from approved companion extensions.
	public static function get_tools(): array {
		if ( null !== self::$tools ) {
			return self::$tools;
		}

		$tools = self::get_builtin_tools();

		foreach ( self::$extensions as $plugin => $ext ) {
			if ( ! self::is_extension_approved( $plugin ) ) {
				continue;
			}
			if ( empty( $ext['tools'] ) || ! is_array( $ext['tools'] ) ) {
				continue;
			}
			foreach ( $ext['tools'] as $tid => $tool ) {
				if ( isset( $tools[ $tid ] ) ) {
					continue;
				}
				$tools[ $tid ] = $tool;
			}
		}

		self::$tools = $tools;
		return self::$tools;
	}

	// Return all registered tool IDs.
	public static function get_tool_ids(): array {
		return array_keys( self::get_tools() );
	}

	// Return a single tool definition by ID.
	public static function get_tool( string $tool_id ): ?array {
		$tools = self::get_tools();
		return $tools[ $tool_id ] ?? null;
	}

	// Check whether a tool is currently available (not paused, switched off, or guard-disabled).
	public static function check_availability( string $tool_id ): array {
		$tool = self::get_tool( $tool_id );
		if ( null === $tool ) {
			return array(
				'available' => false,
				'reason'    => 'unknown',
				'message'   => sprintf( __( 'Unknown tool: %s', 'brownie' ), $tool_id ),
			);
		}

		$settings = brownie_get_settings();
		$guard    = brownie_get_guard();

		if ( $settings['paused'] && 'write' === $tool['kind'] ) {
			return array(
				'available' => false,
				'reason'    => 'paused',
				'message'   => __( 'Brownie is paused. Write and job tools are temporarily blocked.', 'brownie' ),
			);
		}

		if ( empty( $settings['tools'][ $tool_id ] ) ) {
			return array(
				'available' => false,
				'reason'    => 'switched_off',
				'message'   => sprintf( __( 'Tool "%s" is switched off in Brownie settings.', 'brownie' ), $tool_id ),
			);
		}

		if ( ! empty( $guard['disabled'][ $tool_id ] ) ) {
			$info = $guard['disabled'][ $tool_id ];
			return array(
				'available' => false,
				'reason'    => 'guard_disabled',
				'message'   => sprintf(
					__( 'Tool "%1$s" was disabled by Brownie self-protection (%2$s).', 'brownie' ),
					$tool_id,
					$info['reason'] ?? 'guard'
				),
			);
		}

		return array(
			'available' => true,
			'reason'    => '',
			'message'   => '',
		);
	}

	// Return all currently available tools.
	public static function get_available_tools(): array {
		$available = array();
		foreach ( self::get_tools() as $tool_id => $tool ) {
			$check = self::check_availability( $tool_id );
			if ( $check['available'] ) {
				$available[ $tool_id ] = $tool;
			}
		}
		return $available;
	}
}

