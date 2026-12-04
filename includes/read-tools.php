<?php
// Brownie for WordPress: Read tools (part 1).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 07: READ TOOLS (PART 1) ===================== */

class Brownie_Read_Tools {

	// Test connectivity and return Brownie version, active user, SEO plugin, and tools.
	public static function ping( array $args, array $context ): array {
		unset( $args, $context );
		$user     = wp_get_current_user();
		$settings = brownie_get_settings();

		return Brownie_Core::ok(
			array(
				'brownie_version' => BROWNIE_VERSION,
				'site_name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'site_url'        => home_url( '/' ),
				'user'            => array(
					'login' => $user ? $user->user_login : '',
					'roles' => $user ? array_values( (array) $user->roles ) : array(),
				),
				'paused'          => (bool) $settings['paused'],
				'seo_plugin'      => Brownie_Adapters::detect_seo_plugin(),
				'available_tools' => array_keys( Brownie_Registry::get_available_tools() ),
				'catalog_tools'   => array_values(
					array_filter(
						array_keys( Brownie_Registry::get_tools() ),
						static function ( $catalog_id ): bool {
							$catalog_tool = Brownie_Registry::get_tool( $catalog_id );
							return is_array( $catalog_tool ) && ! empty( $catalog_tool['external'] );
						}
					)
				),
			)
		);
	}

	// Return site environment details including WordPress/PHP versions, plugins, and content counts.
	public static function site_profile( array $args, array $context ): array {
		unset( $args, $context );
		global $wp_version;

		$theme            = wp_get_theme();
		$elementor_active = did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
		$elementor_ver    = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null;
		$atomic_editor    = false;

		if ( $elementor_active ) {
			$exp_v4        = get_option( 'elementor_experiment-e_atomic_elements', '' );
			$exp_editor_v4 = get_option( 'elementor_experiment-editor_v4', '' );
			$atomic_editor = ( 'active' === $exp_v4 || 'active' === $exp_editor_v4 );
		}

		$cache_plugin = 'none';
		if ( defined( 'LSCWP_V' ) ) {
			$cache_plugin = 'LiteSpeed Cache';
		} elseif ( defined( 'WP_ROCKET_VERSION' ) ) {
			$cache_plugin = 'WP Rocket';
		} elseif ( defined( 'W3TC' ) ) {
			$cache_plugin = 'W3 Total Cache';
		} elseif ( defined( 'WPCACHEHOME' ) || function_exists( 'wp_cache_serve_cache_file' ) ) {
			$cache_plugin = 'WP Super Cache';
		}

		$woo_active     = class_exists( 'WooCommerce' );
		$page_counts    = wp_count_posts( 'page' );
		$post_counts    = wp_count_posts( 'post' );
		$product_counts = $woo_active && post_type_exists( 'product' ) ? wp_count_posts( 'product' ) : null;

		return Brownie_Core::ok(
			array(
				'wp_version'      => $wp_version,
				'php_version'     => PHP_VERSION,
				'brownie_version' => BROWNIE_VERSION,
				'active_theme'    => array(
					'name'    => $theme->get( 'Name' ),
					'version' => $theme->get( 'Version' ),
				),
				'page_builder'    => array(
					'elementor'        => $elementor_active,
					'elementor_ver'    => $elementor_ver,
					'atomic_v4_editor' => $atomic_editor,
				),
				'seo_plugin'      => Brownie_Adapters::detect_seo_plugin(),
				'cache_plugin'    => $cache_plugin,
				'woocommerce'     => $woo_active,
				'published_count' => array(
					'pages'    => isset( $page_counts->publish ) ? (int) $page_counts->publish : 0,
					'posts'    => isset( $post_counts->publish ) ? (int) $post_counts->publish : 0,
					'products' => ( $product_counts && isset( $product_counts->publish ) ) ? (int) $product_counts->publish : 0,
				),
			)
		);
	}

	// List pages, posts, or products with pagination and basic metadata.
	public static function list_pages( array $args, array $context ): array {
		unset( $context );
		$post_type = $args['post_type'] ?? 'page';
		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => 1,
					'per_page'    => (int) ( $args['per_page'] ?? 50 ),
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$status   = $args['status'] ?? 'publish';

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => $status,
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $p ) {
			$items[] = array(
				'id'       => (int) $p->ID,
				'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'      => get_permalink( $p ),
				'status'   => $p->post_status,
				'modified' => $p->post_modified_gmt,
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	// Render a post or Elementor page and parse headings and plain text.
	public static function render_post_html_and_headings( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'error' => new WP_Error( 'not_found', __( 'Post not found.', 'brownie' ) ),
			);
		}

		$html         = '';
		$is_elementor = Brownie_Adapters::is_elementor_page( $post_id );

		ob_start();
		try {
			if ( $is_elementor && isset( \Elementor\Plugin::$instance->frontend ) ) {
				$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id );
			} else {
				$GLOBALS['post'] = $post;
				setup_postdata( $post );
				$html = (string) apply_filters( 'the_content', $post->post_content );
				wp_reset_postdata();
			}
		} finally {
			$stray = (string) ob_get_clean();
		}
		if ( '' === trim( $html ) && '' !== trim( $stray ) ) {
			$html = $stray;
		}

		return self::parse_html( $html ) + array(
			'post' => $post,
			'html' => $html,
		);
	}

	// Extract structured headings and visible plain text from rendered HTML.
	public static function parse_html( string $html ): array {
		$headings = array();
		$text     = '';

		$spaced_html = preg_replace( '#<br\s*/?>#i', ' $0', $html );
		$spaced_html = preg_replace( '#</(p|div|li|h[1-6]|tr|td|th|blockquote|section|article|header|footer|aside|main|nav)>#i', '$0 ', (string) $spaced_html );

		if ( '' !== trim( (string) $spaced_html ) && class_exists( 'DOMDocument' ) ) {
			$prev_err = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?><body>' . $spaced_html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_err );

			if ( $loaded ) {
				$xpath = new DOMXPath( $dom );
				foreach ( $xpath->query( '//script|//style|//noscript' ) as $remove_node ) {
					if ( $remove_node->parentNode ) {
						$remove_node->parentNode->removeChild( $remove_node );
					}
				}
				foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $h_node ) {
					$htext = trim( preg_replace( '/\s+/u', ' ', (string) $h_node->textContent ) );
					if ( '' !== $htext ) {
						$headings[] = array(
							'level' => strtolower( $h_node->nodeName ),
							'text'  => $htext,
						);
					}
				}
				$body = $dom->getElementsByTagName( 'body' )->item( 0 );
				$raw  = $body ? (string) $body->textContent : wp_strip_all_tags( (string) $spaced_html );
				$text = trim( preg_replace( '/\s+/u', ' ', $raw ) );
			}
		}

		if ( '' === $text && '' !== trim( (string) $spaced_html ) ) {
			$cleaned = preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', (string) $spaced_html );
			$text    = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $cleaned ) ) );
			if ( empty( $headings ) && preg_match_all( '/<(h[1-6])\b[^>]*>(.*?)<\/\1>/is', (string) $cleaned, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $m ) {
					$htext = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $m[2] ) ) );
					if ( '' !== $htext ) {
						$headings[] = array(
							'level' => strtolower( $m[1] ),
							'text'  => $htext,
						);
					}
				}
			}
		}

		return array(
			'headings' => $headings,
			'text'     => $text,
		);
	}

	// Return extracted headings and truncated plain text for a post.
	public static function page_text( array $args, array $context ): array {
		unset( $context );
		$post_id   = (int) $args['post_id'];
		$max_chars = (int) ( $args['max_chars'] ?? 6000 );
		$rendered  = self::render_post_html_and_headings( $post_id );

		if ( isset( $rendered['error'] ) ) {
			return Brownie_Core::error( 'not_found', $rendered['error']->get_error_message() );
		}

		$text      = $rendered['text'];
		$truncated = false;
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
				$text      = mb_substr( $text, 0, $max_chars, 'UTF-8' );
				$truncated = true;
			}
		} elseif ( strlen( $text ) > $max_chars ) {
			$text      = substr( $text, 0, $max_chars );
			$truncated = true;
		}

		return Brownie_Core::ok(
			array(
				'post_id'   => $post_id,
				'title'     => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
				'url'       => get_permalink( $post_id ),
				'headings'  => $rendered['headings'],
				'text'      => $text,
				'truncated' => $truncated,
			)
		);
	}

	// Summarize WordPress versions, updates, late cron jobs, and direct Site Health issues.
	public static function health_report( array $args, array $context ): array {
		unset( $args, $context );
		global $wpdb, $wp_version;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$core_updates   = get_site_transient( 'update_core' );

		$active_list = array();
		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}
			$pdata         = $all_plugins[ $plugin_file ];
			$update        = ( is_object( $plugin_updates ) && isset( $plugin_updates->response[ $plugin_file ]->new_version ) )
				? (string) $plugin_updates->response[ $plugin_file ]->new_version
				: null;
			$active_list[] = array(
				'file'           => $plugin_file,
				'name'           => (string) ( $pdata['Name'] ?? $plugin_file ),
				'version'        => (string) ( $pdata['Version'] ?? '' ),
				'update_version' => $update,
			);
		}

		$theme            = wp_get_theme();
		$theme_stylesheet = $theme->get_stylesheet();
		$theme_update     = ( is_object( $theme_updates ) && isset( $theme_updates->response[ $theme_stylesheet ]['new_version'] ) )
			? (string) $theme_updates->response[ $theme_stylesheet ]['new_version']
			: null;

		$core_update_ver = null;
		if ( is_object( $core_updates ) && ! empty( $core_updates->updates ) && is_array( $core_updates->updates ) ) {
			foreach ( $core_updates->updates as $upd ) {
				if ( isset( $upd->response ) && 'upgrade' === $upd->response && ! empty( $upd->current ) ) {
					$core_update_ver = (string) $upd->current;
					break;
				}
			}
		}

		$now         = time();
		$cron_array  = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$late_events = array();
		if ( is_array( $cron_array ) ) {
			foreach ( $cron_array as $ts => $hooks ) {
				$lateness = $now - (int) $ts;
				if ( $lateness > 600 && is_array( $hooks ) ) {
					foreach ( $hooks as $hook => $instances ) {
						$late_events[] = array(
							'hook'         => (string) $hook,
							'late_seconds' => $lateness,
						);
						if ( count( $late_events ) >= 20 ) {
							break 2;
						}
					}
				}
			}
		}

		$site_health_issues = array();
		$site_health_errors = 0;
		foreach ( array( 'update.php', 'misc.php', 'file.php', 'plugin.php', 'theme.php', 'class-wp-site-health.php' ) as $inc ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/' . $inc ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $inc;
			}
		}
		if ( class_exists( 'WP_Site_Health' ) ) {
			$health = null;
			$tests  = array();
			try {
				$health = WP_Site_Health::get_instance();
				$tests  = WP_Site_Health::get_tests();
			} catch ( Throwable $e ) {
				++$site_health_errors;
			}
			$direct = ( is_array( $tests ) && isset( $tests['direct'] ) && is_array( $tests['direct'] ) ) ? $tests['direct'] : array();
			foreach ( $direct as $test_key => $test ) {
				if ( empty( $test['test'] ) ) {
					continue;
				}
				try {
					$res = null;
					if ( is_string( $test['test'] ) && $health && method_exists( $health, 'get_test_' . $test['test'] ) ) {
						$res = $health->{'get_test_' . $test['test']}();
					} elseif ( is_callable( $test['test'] ) ) {
						$res = call_user_func( $test['test'] );
					}
					if ( is_array( $res ) && isset( $res['status'] ) && in_array( $res['status'], array( 'recommended', 'critical' ), true ) ) {
						$site_health_issues[] = array(
							'test'   => (string) $test_key,
							'status' => (string) $res['status'],
							'label'  => wp_strip_all_tags( (string) ( $res['label'] ?? '' ) ),
						);
					}
				} catch ( Throwable $e ) {
					++$site_health_errors;
				}
				Brownie_Guard::touch_inflight();
			}
		}

		return Brownie_Core::ok(
			array(
				'wp_version'          => $wp_version,
				'core_update'         => $core_update_ver,
				'php_version'         => PHP_VERSION,
				'db_version'          => $wpdb->db_version(),
				'memory_limit'        => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' ),
				'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'theme'               => array(
					'name'           => $theme->get( 'Name' ),
					'version'        => $theme->get( 'Version' ),
					'update_version' => $theme_update,
				),
				'plugins_total'       => count( $all_plugins ),
				'plugins_active'      => count( $active_list ),
				'active_plugins'      => $active_list,
				'late_cron_events'    => $late_events,
				'site_health_issues'  => $site_health_issues,
				'site_health_skipped' => $site_health_errors,
			)
		);
	}

	// Fetch and inspect robots.txt and the active XML sitemap.
	public static function sitemap_robots_check( array $args, array $context ): array {
		unset( $args, $context );

		$robots_url = home_url( '/robots.txt' );
		$r_resp     = wp_remote_get( $robots_url, array( 'timeout' => 10, 'redirection' => 3 ) );
		$robots     = array(
			'url'          => $robots_url,
			'http_code'    => 0,
			'size'         => 0,
			'sitemaps'     => array(),
			'disallow_all' => false,
			'error'        => '',
		);

		if ( is_wp_error( $r_resp ) ) {
			$robots['error'] = $r_resp->get_error_message();
		} else {
			$r_body              = (string) wp_remote_retrieve_body( $r_resp );
			$robots['http_code'] = (int) wp_remote_retrieve_response_code( $r_resp );
			$robots['size']      = strlen( $r_body );
			if ( preg_match_all( '/^Sitemap:\s*(.+)$/im', $r_body, $sm_matches ) ) {
				$robots['sitemaps'] = array_values( array_map( 'trim', $sm_matches[1] ) );
			}
			$in_star = false;
			foreach ( preg_split( '/\r?\n/', $r_body ) as $line ) {
				$line = trim( preg_replace( '/#.*$/', '', $line ) );
				if ( '' === $line ) {
					continue;
				}
				if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $m ) ) {
					$in_star = ( '*' === trim( $m[1] ) );
				} elseif ( $in_star && preg_match( '/^Disallow:\s*(.*)$/i', $line, $m ) ) {
					if ( '/' === trim( $m[1] ) ) {
						$robots['disallow_all'] = true;
					}
				}
			}
		}

		$sitemap_url    = home_url( '/wp-sitemap.xml' );
		$sitemap_source = 'core';
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'sitemap' ) ) {
			$sitemap_url    = home_url( '/sitemap_index.xml' );
			$sitemap_source = 'rankmath';
		} elseif ( defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Options' ) && WPSEO_Options::get( 'enable_xml_sitemap' ) ) {
			$sitemap_url    = home_url( '/sitemap_index.xml' );
			$sitemap_source = 'yoast';
		}

		$s_resp  = wp_remote_get(
			$sitemap_url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => 2 * 1024 * 1024,
			)
		);
		$sitemap = array(
			'url'           => $sitemap_url,
			'source'        => $sitemap_source,
			'http_code'     => 0,
			'sitemap_count' => 0,
			'url_count'     => 0,
			'error'         => '',
		);

		if ( is_wp_error( $s_resp ) ) {
			$sitemap['error'] = $s_resp->get_error_message();
		} else {
			$s_body                   = substr( (string) wp_remote_retrieve_body( $s_resp ), 0, 2 * 1024 * 1024 );
			$sitemap['http_code']     = (int) wp_remote_retrieve_response_code( $s_resp );
			$sitemap['sitemap_count'] = (int) preg_match_all( '/<sitemap\b/i', $s_body );
			$sitemap['url_count']     = (int) preg_match_all( '/<url\b/i', $s_body );
		}

		return Brownie_Core::ok(
			array(
				'search_engines_blocked' => ( '0' === (string) get_option( 'blog_public' ) ),
				'disallow_all'           => $robots['disallow_all'],
				'robots'                 => $robots,
				'sitemap'                => $sitemap,
			)
		);
	}

	// Audit WordPress security configuration, accounts, HTTPS, XML-RPC, and pending updates.
	public static function security_check( array $args, array $context ): array {
		unset( $args, $context );
		global $wpdb;

		$flags        = array();
		$admins       = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'user_login' ),
			)
		);
		$admin_logins = array();
		foreach ( $admins as $u ) {
			$admin_logins[] = (string) $u->user_login;
		}
		if ( count( $admin_logins ) > 3 ) {
			$flags[] = array(
				'id'       => 'many_admins',
				'severity' => 'medium',
				'title'    => sprintf( __( '%d administrator accounts exist', 'brownie' ), count( $admin_logins ) ),
				'details'  => implode( ', ', $admin_logins ),
				'fix'      => __( 'Review administrator users and downgrade accounts that do not need full admin access.', 'brownie' ),
			);
		}
		if ( get_user_by( 'login', 'admin' ) ) {
			$flags[] = array(
				'id'       => 'username_admin',
				'severity' => 'high',
				'title'    => __( 'A user named "admin" exists', 'brownie' ),
				'details'  => 'admin',
				'fix'      => __( 'Create a new administrator with a unique username and remove or replace the "admin" account.', 'brownie' ),
			);
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$flags[] = array(
				'id'       => 'wp_debug',
				'severity' => 'medium',
				'title'    => __( 'WP_DEBUG is turned on', 'brownie' ),
				'details'  => 'WP_DEBUG = true',
				'fix'      => __( 'Turn off WP_DEBUG in wp-config.php on a live site once troubleshooting is finished.', 'brownie' ),
			);
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			$flags[] = array(
				'id'       => 'wp_debug_display',
				'severity' => 'high',
				'title'    => __( 'PHP errors are shown on screen (WP_DEBUG_DISPLAY)', 'brownie' ),
				'details'  => 'WP_DEBUG_DISPLAY is enabled',
				'fix'      => __( 'Set define( "WP_DEBUG_DISPLAY", false ); in wp-config.php so visitors never see PHP errors.', 'brownie' ),
			);
		}
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$flags[] = array(
				'id'       => 'file_edit_allowed',
				'severity' => 'medium',
				'title'    => __( 'Theme/Plugin file editor is enabled', 'brownie' ),
				'details'  => 'DISALLOW_FILE_EDIT is not true',
				'fix'      => __( 'Add define( "DISALLOW_FILE_EDIT", true ); to wp-config.php to prevent code edits from wp-admin.', 'brownie' ),
			);
		}
		if ( ! is_ssl() || 0 !== strpos( home_url(), 'https://' ) ) {
			$flags[] = array(
				'id'       => 'not_https',
				'severity' => 'high',
				'title'    => __( 'Site is not using HTTPS', 'brownie' ),
				'details'  => home_url(),
				'fix'      => __( 'Install an SSL certificate and update WordPress/Site URLs to https://.', 'brownie' ),
			);
		}
		if ( get_option( 'users_can_register' ) && 'subscriber' !== get_option( 'default_role' ) ) {
			$flags[] = array(
				'id'       => 'open_registration_elevated',
				'severity' => 'high',
				'title'    => __( 'Anyone can register with an elevated default role', 'brownie' ),
				'details'  => 'default_role = ' . (string) get_option( 'default_role' ),
				'fix'      => __( 'In Settings -> General, disable Membership registration or set the New User Default Role to Subscriber.', 'brownie' ),
			);
		}
		if ( apply_filters( 'xmlrpc_enabled', true ) ) {
			$flags[] = array(
				'id'       => 'xmlrpc_enabled',
				'severity' => 'low',
				'title'    => __( 'XML-RPC is enabled', 'brownie' ),
				'details'  => 'xmlrpc_enabled = true',
				'fix'      => __( 'If you do not use Jetpack or the WordPress mobile app, block xmlrpc.php or disable it via a security plugin.', 'brownie' ),
			);
		}
		if ( 'wp_' === $wpdb->prefix ) {
			$flags[] = array(
				'id'       => 'default_table_prefix',
				'severity' => 'low',
				'title'    => __( 'Database uses the default wp_ table prefix', 'brownie' ),
				'details'  => 'prefix = wp_',
				'fix'      => __( 'Low priority: using a custom table prefix adds minor defense-in-depth.', 'brownie' ),
			);
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$inactive_count = max( 0, count( $all_plugins ) - count( $active_plugins ) );
		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$core_updates   = get_site_transient( 'update_core' );

		$pending_plugins = ( is_object( $plugin_updates ) && ! empty( $plugin_updates->response ) && is_array( $plugin_updates->response ) ) ? count( $plugin_updates->response ) : 0;
		$pending_themes  = ( is_object( $theme_updates ) && ! empty( $theme_updates->response ) && is_array( $theme_updates->response ) ) ? count( $theme_updates->response ) : 0;
		$pending_core    = false;
		if ( is_object( $core_updates ) && ! empty( $core_updates->updates ) ) {
			foreach ( (array) $core_updates->updates as $u ) {
				if ( isset( $u->response ) && 'upgrade' === $u->response ) {
					$pending_core = true;
					break;
				}
			}
		}
		if ( $pending_core || $pending_plugins > 0 || $pending_themes > 0 ) {
			$flags[] = array(
				'id'       => 'pending_updates',
				'severity' => $pending_core ? 'high' : 'medium',
				'title'    => __( 'Updates are waiting to be installed', 'brownie' ),
				'details'  => sprintf( 'Core: %s, Plugins: %d, Themes: %d', $pending_core ? 'yes' : 'no', $pending_plugins, $pending_themes ),
				'fix'      => __( 'Back up the site and install pending WordPress, plugin and theme updates.', 'brownie' ),
			);
		}
		if ( $inactive_count > 0 ) {
			$flags[] = array(
				'id'       => 'inactive_plugins',
				'severity' => 'low',
				'title'    => sprintf( __( '%d inactive plugin(s) installed', 'brownie' ), $inactive_count ),
				'details'  => (string) $inactive_count,
				'fix'      => __( 'Delete plugins you no longer use to reduce attack surface.', 'brownie' ),
			);
		}

		return Brownie_Core::ok(
			array(
				'admins_count'     => count( $admin_logins ),
				'admin_logins'     => $admin_logins,
				'inactive_plugins' => $inactive_count,
				'flags'            => $flags,
			)
		);
	}

	// Read and group recent PHP errors while redacting sensitive server paths, emails, and IPs.
	public static function php_errors( array $args, array $context ): array {
		unset( $context );
		$limit = (int) ( $args['limit'] ?? 20 );
		$types = (string) ( $args['types'] ?? 'all' );

		$candidates = array();
		if ( defined( 'WP_DEBUG_LOG' ) ) {
			if ( is_string( WP_DEBUG_LOG ) && '' !== trim( WP_DEBUG_LOG ) ) {
				$candidates[] = WP_DEBUG_LOG;
			} elseif ( true === WP_DEBUG_LOG ) {
				$candidates[] = WP_CONTENT_DIR . '/debug.log';
			}
		}
		$ini_log = (string) ini_get( 'error_log' );
		if ( '' !== $ini_log ) {
			$candidates[] = $ini_log;
		}

		$abs_real     = realpath( ABSPATH );
		$content_real = realpath( WP_CONTENT_DIR );
		$ini_real     = '' !== $ini_log ? realpath( $ini_log ) : false;

		$log_file = '';
		foreach ( $candidates as $cand ) {
			$real = realpath( $cand );
			if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) ) {
				continue;
			}
			$under_abs     = $abs_real && 0 === strpos( $real, $abs_real );
			$under_content = $content_real && 0 === strpos( $real, $content_real );
			$is_ini        = $ini_real && $real === $ini_real;
			if ( $under_abs || $under_content || $is_ini ) {
				$log_file = $real;
				break;
			}
		}

		if ( '' === $log_file ) {
			return Brownie_Core::ok(
				array(
					'found'   => false,
					'entries' => array(),
					'hint'    => __( 'No readable PHP error log found. To enable logging, add define( "WP_DEBUG", true ); define( "WP_DEBUG_LOG", true ); define( "WP_DEBUG_DISPLAY", false ); to wp-config.php.', 'brownie' ),
				)
			);
		}

		$size      = (int) filesize( $log_file );
		$max_bytes = 262144;
		$chunk     = '';
		$fh        = fopen( $log_file, 'rb' );
		if ( $fh ) {
			if ( $size > $max_bytes ) {
				fseek( $fh, -$max_bytes, SEEK_END );
			}
			$chunk = (string) fread( $fh, $max_bytes );
			fclose( $fh );
		}

		$abs_norm     = str_replace( '\\', '/', ABSPATH );
		$content_norm = str_replace( '\\', '/', WP_CONTENT_DIR );
		$redact       = static function ( string $s ) use ( $abs_norm, $content_norm ): string {
			$s = str_replace( '\\', '/', $s );
			$s = str_replace( $abs_norm, '', $s );
			$s = str_replace( $content_norm, 'wp-content', $s );
			$s = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $s );
			$s = preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', (string) $s );
			$s = preg_replace( '/\b(?:[0-9a-f]{1,4}:){3,7}[0-9a-f]{1,4}\b/i', '[ip]', (string) $s );
			return trim( (string) $s );
		};

		$grouped = array();
		foreach ( preg_split( '/\r?\n/', $chunk ) as $line ) {
			if ( ! preg_match( '/^\[([^\]]+)\]\s+PHP\s+(Fatal error|Parse error|Warning|Notice|Deprecated):\s*(.+)$/i', $line, $m ) ) {
				continue;
			}
			$raw_type = strtolower( $m[2] );
			$cat      = 'other';
			if ( false !== strpos( $raw_type, 'fatal' ) || false !== strpos( $raw_type, 'parse' ) ) {
				$cat = 'fatal';
			} elseif ( 'warning' === $raw_type ) {
				$cat = 'warning';
			} elseif ( 'notice' === $raw_type ) {
				$cat = 'notice';
			} elseif ( 'deprecated' === $raw_type ) {
				$cat = 'deprecated';
			}

			if ( 'all' !== $types && $cat !== $types ) {
				continue;
			}

			$msg = $redact( $m[3] );
			$key = $cat . '|' . $msg;
			$ts  = strtotime( $m[1] );
			$iso = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : $m[1];

			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array(
					'type'      => $cat,
					'message'   => substr( $msg, 0, 400 ),
					'count'     => 1,
					'last_seen' => $iso,
					'last_ts'   => $ts ? $ts : 0,
				);
			} else {
				++$grouped[ $key ]['count'];
				if ( ( $ts ? $ts : 0 ) >= $grouped[ $key ]['last_ts'] ) {
					$grouped[ $key ]['last_seen'] = $iso;
					$grouped[ $key ]['last_ts']   = $ts ? $ts : 0;
				}
			}
		}

		$list = array_values( $grouped );
		usort(
			$list,
			static function ( $a, $b ): int {
				return $b['last_ts'] <=> $a['last_ts'];
			}
		);
		$list = array_slice( $list, 0, $limit );
		foreach ( $list as &$item ) {
			unset( $item['last_ts'] );
		}
		unset( $item );

		return Brownie_Core::ok(
			array(
				'found'       => true,
				'file'        => ( $abs_real && 0 === strpos( $log_file, $abs_real ) ) ? $redact( $log_file ) : basename( $log_file ),
				'total_types' => count( $grouped ),
				'entries'     => $list,
			)
		);
	}

	// Read SEO metadata and character lengths for a single post.
	public static function seo_get( array $args, array $context ): array {
		unset( $context );
		$post_id = (int) $args['post_id'];
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return Brownie_Core::error( 'not_found', __( 'Post not found.', 'brownie' ) );
		}

		$fields = Brownie_Adapters::get_all_seo_fields( $post_id );
		$len    = static function ( string $s ): int {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
		};

		return Brownie_Core::ok(
			array(
				'post_id'    => $post_id,
				'post_title' => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
				'url'        => get_permalink( $post_id ),
				'seo_plugin' => $fields['seo_plugin'],
				'notice'     => ( 'none' === $fields['seo_plugin'] ) ? __( 'No SEO plugin detected; showing WordPress title and excerpt.', 'brownie' ) : '',
				'fields'     => array(
					'title'         => $fields['title'],
					'description'   => $fields['description'],
					'focus_keyword' => $fields['focus_keyword'],
					'canonical'     => $fields['canonical'],
					'robots'        => $fields['robots'],
					'social_image'  => $fields['social_image'],
				),
				'lengths'    => array(
					'title'         => $len( $fields['title'] ),
					'description'   => $len( $fields['description'] ),
					'focus_keyword' => $len( $fields['focus_keyword'] ),
					'canonical'     => $len( $fields['canonical'] ),
				),
			)
		);
	}

	// Return a paginated SEO audit list across posts, pages, or products.
	public static function seo_list( array $args, array $context ): array {
		unset( $context );
		$post_type   = $args['post_type'] ?? 'page';
		$status      = $args['status'] ?? 'publish';
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = (int) ( $args['per_page'] ?? 25 );
		$only_issues = ! empty( $args['only_issues'] );
		$plugin      = Brownie_Adapters::detect_seo_plugin();

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'seo_plugin'  => $plugin,
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$len = static function ( string $s ): int {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
		};

		$all_items    = array();
		$scan_limited = false;
		$query        = null;
		$posts_iter   = array();

		if ( $only_issues ) {
			$scan_cap = (int) apply_filters( 'brownie_scan_cap', 5000 );
			$scanned  = 0;
			for ( $batch = 1; ; $batch++ ) {
				$ids = get_posts(
					array(
						'post_type'      => $post_type,
						'post_status'    => $status,
						'orderby'        => 'ID',
						'order'          => 'ASC',
						'posts_per_page' => 200,
						'paged'          => $batch,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
				if ( empty( $ids ) ) {
					break;
				}
				update_meta_cache( 'post', $ids );
				foreach ( $ids as $bid ) {
					$posts_iter[] = (int) $bid;
				}
				$scanned += count( $ids );
				if ( count( $ids ) < 200 ) {
					break;
				}
				if ( $scanned >= $scan_cap ) {
					$scan_limited = true;
					break;
				}
			}
		} else {
			$query      = new WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => $status,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => $per_page,
					'paged'          => $page,
				)
			);
			$posts_iter = $query->posts;
		}

		foreach ( $posts_iter as $p ) {
			$p = get_post( $p );
			if ( ! $p ) {
				continue;
			}
			$seo    = Brownie_Adapters::get_all_seo_fields( (int) $p->ID );
			$t_len  = $len( $seo['title'] );
			$d_len  = $len( $seo['description'] );
			$issues = array();

			if ( 0 === $t_len ) {
				$issues[] = 'missing_title';
			} elseif ( $t_len > 60 ) {
				$issues[] = 'title_too_long';
			}
			if ( 0 === $d_len ) {
				$issues[] = 'missing_description';
			} elseif ( $d_len > 160 ) {
				$issues[] = 'description_too_long';
			}
			if ( '' === $seo['focus_keyword'] ) {
				$issues[] = 'missing_keyword';
			}
			if ( 'noindex' === $seo['robots'] ) {
				$issues[] = 'noindex';
			}

			if ( $only_issues && empty( $issues ) ) {
				continue;
			}

			$all_items[] = array(
				'id'            => (int) $p->ID,
				'title'         => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'           => get_permalink( $p ),
				'seo_title'     => $seo['title'],
				'description'   => $seo['description'],
				'focus_keyword' => $seo['focus_keyword'],
				'canonical'     => $seo['canonical'],
				'robots'        => $seo['robots'],
				'social_image'  => $seo['social_image'],
				'lengths'       => array(
					'title'       => $t_len,
					'description' => $d_len,
				),
				'issues'        => $issues,
			);
		}

		if ( $only_issues ) {
			$total       = count( $all_items );
			$total_pages = (int) ceil( $total / max( 1, $per_page ) );
			$items       = array_slice( $all_items, ( $page - 1 ) * $per_page, $per_page );
		} else {
			$items       = $all_items;
			$total       = (int) $query->found_posts;
			$total_pages = (int) $query->max_num_pages;
		}

		return Brownie_Core::ok(
			array(
				'seo_plugin'   => $plugin,
				'notice'       => ( 'none' === $plugin ) ? __( 'No SEO plugin detected.', 'brownie' ) : ( $scan_limited ? __( 'Large site: only the first 5,000 items were scanned for issues.', 'brownie' ) : '' ),
				'scan_limited' => $scan_limited,
				'items'        => $items,
				'page'         => $page,
				'per_page'     => $per_page,
				'total'        => $total,
				'total_pages'  => $total_pages,
			)
		);
	}

	// Audit H1 headings from rendered page content and live frontend HTML.
	public static function heading_check( array $args, array $context ): array {
		unset( $context );
		$post_type   = $args['post_type'] ?? 'page';
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = min( 20, (int) ( $args['per_page'] ?? 10 ) );
		$only_issues = ! empty( $args['only_issues'] );

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$source = ( isset( $args['source'] ) && 'content' === $args['source'] ) ? 'content' : 'live';

		$items = array();
		foreach ( $query->posts as $p ) {
			$content_rendered = self::render_post_html_and_headings( (int) $p->ID );
			$content_h1s      = array();
			foreach ( ( $content_rendered['headings'] ?? array() ) as $h ) {
				if ( 'h1' === $h['level'] ) {
					$content_h1s[] = $h['text'];
				}
			}
			$h1_content = count( $content_h1s );

			$h1_live  = null;
			$live_h1s = array();
			$used     = 'content';

			if ( 'live' === $source ) {
				$permalink = get_permalink( $p );
				$response  = $permalink ? wp_remote_get(
					add_query_arg( 'brownie_check', time(), $permalink ),
					array(
						'timeout'     => 10,
						'redirection' => 3,
					)
				) : null;
				if ( $response && ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$live_parsed = self::parse_html( (string) wp_remote_retrieve_body( $response ) );
					foreach ( ( $live_parsed['headings'] ?? array() ) as $h ) {
						if ( 'h1' === $h['level'] ) {
							$live_h1s[] = $h['text'];
						}
					}
					$h1_live = count( $live_h1s );
					$used    = 'live';
				}
			}

			Brownie_Guard::touch_inflight();

			$effective_count = ( null !== $h1_live ) ? $h1_live : $h1_content;
			$effective_texts = ( null !== $h1_live ) ? $live_h1s : $content_h1s;
			$issue           = '';
			if ( 0 === $effective_count ) {
				$issue = 'missing_h1';
			} elseif ( $effective_count > 1 ) {
				$issue = 'multiple_h1';
			}

			if ( $only_issues && '' === $issue ) {
				continue;
			}

			$items[] = array(
				'id'         => (int) $p->ID,
				'title'      => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'        => get_permalink( $p ),
				'h1_live'    => $h1_live,
				'h1_content' => $h1_content,
				'h1_count'   => $effective_count,
				'h1_texts'   => $effective_texts,
				'issue'      => $issue,
				'checked'    => $used,
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	// List image attachments with metadata and missing-alt filtering.
	public static function images_list( array $args, array $context ): array {
		unset( $context );
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = (int) ( $args['per_page'] ?? 50 );
		$missing_alt = ! empty( $args['missing_alt'] );
		$search      = isset( $args['search'] ) ? (string) $args['search'] : '';
		$ids         = isset( $args['ids'] ) && is_array( $args['ids'] ) ? array_map( 'intval', $args['ids'] ) : array();

		$q_args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( '' !== $search ) {
			$q_args['s'] = $search;
		}
		if ( ! empty( $ids ) ) {
			$q_args['post__in'] = $ids;
		}
		if ( $missing_alt ) {
			$q_args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_attachment_image_alt',
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		$query = new WP_Query( $q_args );
		$items = array();

		foreach ( $query->posts as $att ) {
			$url     = wp_get_attachment_url( $att->ID );
			$file    = get_attached_file( $att->ID );
			$alt     = (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true );
			$parent  = (int) $att->post_parent;
			$items[] = array(
				'id'           => (int) $att->ID,
				'url'          => $url ? $url : '',
				'file_name'    => $file ? basename( $file ) : '',
				'title'        => (string) $att->post_title,
				'alt'          => $alt,
				'caption'      => (string) $att->post_excerpt,
				'parent_id'    => $parent,
				'parent_title' => $parent > 0 ? html_entity_decode( get_the_title( $parent ), ENT_QUOTES, 'UTF-8' ) : '',
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	// Extract anchor URLs and text from rendered HTML.
	private static function extract_links_from_html( string $html ): array {
		$links = array();
		if ( '' === trim( $html ) ) {
			return $links;
		}
		if ( class_exists( 'DOMDocument' ) ) {
			$prev_err = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_err );

			if ( $loaded ) {
				$xpath = new DOMXPath( $dom );
				foreach ( $xpath->query( '//a[@href]' ) as $a ) {
					$href   = trim( (string) $a->getAttribute( 'href' ) );
					$anchor = trim( preg_replace( '/\s+/u', ' ', (string) $a->textContent ) );
					if ( '' !== $href ) {
						$links[] = array(
							'href'   => $href,
							'anchor' => $anchor,
						);
					}
				}
				return $links;
			}
		}
		if ( preg_match_all( '/<a\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$links[] = array(
					'href'   => trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ),
					'anchor' => trim( wp_strip_all_tags( $m[2] ) ),
				);
			}
		}
		return $links;
	}

	// Scan rendered pages for broken internal and optional external links with 1-hour caching.
	public static function broken_links( array $args, array $context ): array {
		unset( $context );
		$post_type        = $args['post_type'] ?? 'page';
		$page             = (int) ( $args['page'] ?? 1 );
		$per_page         = min( 20, (int) ( $args['per_page'] ?? 10 ) );
		$include_external = ! empty( $args['include_external'] );

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$home_host     = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$home_scheme   = (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$external_used = 0;
		$internal_http = 0;
		$capped        = false;
		$broken        = array();

		$check_http = static function ( string $url ): array {
			$tkey   = 'brownie_lnk_' . md5( $url );
			$cached = get_transient( $tkey );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			$resp = wp_safe_remote_head(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 3,
				)
			);
			$code = ! is_wp_error( $resp ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
			if ( is_wp_error( $resp ) || in_array( $code, array( 403, 405, 501 ), true ) ) {
				$resp = wp_safe_remote_get(
					$url,
					array(
						'timeout'             => 5,
						'redirection'         => 3,
						'limit_response_size' => 16384,
					)
				);
			}
			if ( is_wp_error( $resp ) ) {
				$res = array(
					'ok'     => false,
					'status' => 0,
					'reason' => $resp->get_error_message(),
				);
			} else {
				$code = (int) wp_remote_retrieve_response_code( $resp );
				$res  = array(
					'ok'     => ( $code > 0 && $code < 400 ),
					'status' => $code,
					'reason' => $code >= 400 ? sprintf( 'HTTP %d', $code ) : '',
				);
			}
			set_transient( $tkey, $res, HOUR_IN_SECONDS );
			return $res;
		};

		foreach ( $query->posts as $p ) {
			$rendered = self::render_post_html_and_headings( (int) $p->ID );
			$links    = self::extract_links_from_html( (string) ( $rendered['html'] ?? '' ) );
			$p_title  = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );

			foreach ( $links as $lnk ) {
				$href = $lnk['href'];
				if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '//' ) ) {
					$href = $home_scheme . ':' . $href;
				} elseif ( 0 === strpos( $href, '/' ) ) {
					$href = home_url( $href );
				} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
					$base = trailingslashit( (string) get_permalink( $p ) );
					$href = ( class_exists( 'WP_Http' ) && method_exists( 'WP_Http', 'make_absolute_url' ) )
						? WP_Http::make_absolute_url( $href, $base )
						: $base . ltrim( $href, './' );
				}

				$host        = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				$is_external = ( '' !== $host && $host !== $home_host );

				if ( $is_external ) {
					if ( ! $include_external || $external_used >= 30 ) {
						continue;
					}
					++$external_used;
					$check = $check_http( $href );
					if ( ! $check['ok'] ) {
						$broken[] = array(
							'post_id'    => (int) $p->ID,
							'post_title' => $p_title,
							'url'        => $href,
							'anchor'     => $lnk['anchor'],
							'status'     => $check['status'],
							'reason'     => $check['reason'],
							'external'   => true,
						);
					}
				} else {
					$target_id = (int) url_to_postid( $href );
					if ( $target_id > 0 ) {
						$tp = get_post( $target_id );
						if ( $tp && 'publish' === $tp->post_status ) {
							continue;
						}
					}
					$path = (string) wp_parse_url( $href, PHP_URL_PATH );
					if ( preg_match( '#\.(jpg|jpeg|png|gif|webp|svg|pdf|zip|css|js)$#i', $path ) ) {
						continue;
					}
					if ( false === get_transient( 'brownie_lnk_' . md5( $href ) ) ) {
						if ( $internal_http >= 40 ) {
							$capped = true;
							continue;
						}
						++$internal_http;
					}
					$check = $check_http( $href );
					if ( ! $check['ok'] ) {
						$broken[] = array(
							'post_id'    => (int) $p->ID,
							'post_title' => $p_title,
							'url'        => $href,
							'anchor'     => $lnk['anchor'],
							'status'     => $check['status'],
							'reason'     => $check['reason'],
							'external'   => false,
						);
					}
				}
			}
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'items'            => $broken,
				'pages_checked'    => count( $query->posts ),
				'external_checked' => $external_used,
				'internal_checked' => $internal_http,
				'note'             => $capped ? __( 'Stopped after 40 new internal link checks; run the same page again to check the rest (results are cached for 1 hour).', 'brownie' ) : '',
				'page'             => $page,
				'per_page'         => $per_page,
				'total'            => (int) $query->found_posts,
				'total_pages'      => (int) $query->max_num_pages,
			)
		);
	}

	// Find published pages with zero incoming internal links from content or menus.
	public static function orphan_pages( array $args, array $context ): array {
		unset( $context );
		$refresh = ! empty( $args['refresh'] );
		$cached  = $refresh ? false : get_transient( 'brownie_orphan_graph' );

		if ( is_array( $cached ) ) {
			return Brownie_Core::ok( $cached + array( 'cached' => true ) );
		}

		$allowed_types = Brownie_Adapters::allowed_post_types();
		$posts         = get_posts(
			array(
				'post_type'      => $allowed_types,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$limit_hit = ( count( $posts ) >= 300 );
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$incoming  = array();
		$url_map   = array();

		foreach ( $posts as $p ) {
			$incoming[ (int) $p->ID ] = 0;
			$perm                     = untrailingslashit( (string) get_permalink( $p ) );
			if ( '' !== $perm ) {
				$url_map[ $perm ] = (int) $p->ID;
			}
		}

		$started   = microtime( true );
		$timed_out = false;
		foreach ( $posts as $p ) {
			if ( microtime( true ) - $started > 40 ) {
				$timed_out = true;
				break;
			}
			$src_id   = (int) $p->ID;
			$rendered = self::render_post_html_and_headings( $src_id );
			$links    = self::extract_links_from_html( (string) ( $rendered['html'] ?? '' ) );
			foreach ( $links as $lnk ) {
				$href = $lnk['href'];
				if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '/' ) ) {
					$href = home_url( $href );
				}
				$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				if ( '' !== $host && $host !== $home_host ) {
					continue;
				}
				$clean_url = untrailingslashit( (string) strtok( $href, '#?' ) );
				$target_id = $url_map[ $clean_url ] ?? (int) url_to_postid( $href );
				if ( $target_id > 0 && $target_id !== $src_id && isset( $incoming[ $target_id ] ) ) {
					++$incoming[ $target_id ];
				}
			}
			Brownie_Guard::touch_inflight();
		}

		$menus = wp_get_nav_menus();
		if ( is_array( $menus ) ) {
			foreach ( $menus as $menu ) {
				$menu_items = wp_get_nav_menu_items( $menu->term_id );
				if ( ! is_array( $menu_items ) ) {
					continue;
				}
				foreach ( $menu_items as $mi ) {
					$target_id = 0;
					if ( ! empty( $mi->object_id ) && 'post_type' === ( $mi->type ?? '' ) ) {
						$target_id = (int) $mi->object_id;
					} elseif ( ! empty( $mi->url ) ) {
						$clean_url = untrailingslashit( (string) strtok( $mi->url, '#?' ) );
						$target_id = $url_map[ $clean_url ] ?? (int) url_to_postid( $mi->url );
					}
					if ( $target_id > 0 && isset( $incoming[ $target_id ] ) ) {
						++$incoming[ $target_id ];
					}
				}
			}
		}

		$front_id = (int) get_option( 'page_on_front' );
		$posts_id = (int) get_option( 'page_for_posts' );
		$orphans  = array();

		foreach ( $posts as $p ) {
			$pid = (int) $p->ID;
			if ( $pid === $front_id || $pid === $posts_id ) {
				continue;
			}
			if ( 0 === ( $incoming[ $pid ] ?? 0 ) ) {
				$orphans[] = array(
					'id'        => $pid,
					'title'     => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
					'url'       => get_permalink( $p ),
					'post_type' => $p->post_type,
				);
			}
		}

		$result = array(
			'items'     => $orphans,
			'total'     => count( $orphans ),
			'scanned'   => count( $posts ),
			'limit_hit' => $limit_hit,
			'cached'    => false,
		);
		if ( $timed_out ) {
			$result['incomplete'] = true;
			$result['note']       = __( 'Scan stopped after 40 seconds, so some links were not counted and some pages may be wrongly listed. Try again later or on a faster moment.', 'brownie' );
			return Brownie_Core::ok( $result );
		}
		set_transient( 'brownie_orphan_graph', $result, HOUR_IN_SECONDS );

		return Brownie_Core::ok( $result );
	}

	// List image attachments larger than KB or pixel dimension thresholds.
	public static function oversized_images( array $args, array $context ): array {
		unset( $context );
		$min_kb   = (int) ( $args['min_kb'] ?? 300 );
		$max_px   = (int) ( $args['max_px'] ?? 2560 );
		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );

		$scan_cap     = (int) apply_filters( 'brownie_image_scan_cap', 10000 );
		$scan_limited = false;
		$att_ids      = array();
		for ( $batch = 1; ; $batch++ ) {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post_status'    => 'inherit',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => 500,
					'paged'          => $batch,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( empty( $ids ) ) {
				break;
			}
			update_meta_cache( 'post', $ids );
			foreach ( $ids as $bid ) {
				$att_ids[] = (int) $bid;
			}
			if ( count( $ids ) < 500 ) {
				break;
			}
			if ( count( $att_ids ) >= $scan_cap ) {
				$scan_limited = true;
				break;
			}
		}

		$matches = array();
		foreach ( $att_ids as $att_id ) {
			$att_id = (int) $att_id;
			$meta   = wp_get_attachment_metadata( $att_id );
			$file   = get_attached_file( $att_id );
			$bytes  = 0;
			if ( is_array( $meta ) && ! empty( $meta['filesize'] ) ) {
				$bytes = (int) $meta['filesize'];
			} elseif ( $file && file_exists( $file ) ) {
				$bytes = (int) filesize( $file );
			}
			$kb     = (int) round( $bytes / 1024 );
			$width  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;

			if ( $kb > $min_kb || $width > $max_px || $height > $max_px ) {
				$att       = get_post( $att_id );
				$parent_id = $att ? (int) $att->post_parent : 0;
				$matches[] = array(
					'id'           => $att_id,
					'url'          => wp_get_attachment_url( $att_id ) ? wp_get_attachment_url( $att_id ) : '',
					'file_name'    => $file ? basename( $file ) : '',
					'bytes'        => $bytes,
					'kb'           => $kb,
					'width'        => $width,
					'height'       => $height,
					'dimensions'   => ( $width > 0 && $height > 0 ) ? ( $width . 'x' . $height ) : '',
					'parent_id'    => $parent_id,
					'parent_title' => $parent_id > 0 ? html_entity_decode( get_the_title( $parent_id ), ENT_QUOTES, 'UTF-8' ) : '',
				);
			}
		}

		usort(
			$matches,
			static function ( $a, $b ): int {
				return $b['bytes'] <=> $a['bytes'];
			}
		);

		$total       = count( $matches );
		$total_pages = (int) ceil( $total / $per_page );
		$slice       = array_slice( $matches, ( $page - 1 ) * $per_page, $per_page );
		foreach ( $slice as &$item ) {
			unset( $item['bytes'] );
		}
		unset( $item );

		return Brownie_Core::ok(
			array(
				'items'        => $slice,
				'scan_limited' => $scan_limited,
				'min_kb'       => $min_kb,
				'max_px'       => $max_px,
				'page'         => $page,
				'per_page'     => $per_page,
				'total'        => $total,
				'total_pages'  => $total_pages,
			)
		);
	}

	// Find image attachments not referenced in thumbnails, galleries, logos, post content, or Elementor data.
	public static function unused_images( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);

		$site_icon   = (int) get_option( 'site_icon' );
		$custom_logo = (int) get_theme_mod( 'custom_logo' );
		$items       = array();

		foreach ( $query->posts as $att ) {
			$att_id = (int) $att->ID;
			if ( $att_id === $site_icon || $att_id === $custom_logo ) {
				continue;
			}

			$is_thumb = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1",
					(string) $att_id
				)
			);
			if ( $is_thumb ) {
				continue;
			}

			$in_gallery = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND ( meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 1",
					(string) $att_id,
					$wpdb->esc_like( (string) $att_id ) . ',%',
					'%,' . $wpdb->esc_like( (string) $att_id ),
					'%,' . $wpdb->esc_like( (string) $att_id ) . ',%'
				)
			);
			if ( $in_gallery ) {
				continue;
			}

			$file      = get_attached_file( $att_id );
			$file_name = $file ? basename( $file ) : '';
			$base_name = '' !== $file_name ? preg_replace( '/(-scaled|-\d+x\d+)?(\.[^.]+)$/i', '$2', $file_name ) : '';

			$wp_img_like = '%' . $wpdb->esc_like( 'wp-image-' . $att_id ) . '%';
			if ( '' !== $base_name ) {
				$name_no_ext = pathinfo( $base_name, PATHINFO_FILENAME );
				$file_like   = '%' . $wpdb->esc_like( $name_no_ext ) . '%';
				$in_content  = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_type != 'revision' AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
						$wp_img_like,
						$file_like
					)
				);
			} else {
				$in_content = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_type != 'revision' AND post_content LIKE %s LIMIT 1",
						$wp_img_like
					)
				);
			}
			if ( $in_content ) {
				continue;
			}

			$el_id_like1 = '%' . $wpdb->esc_like( '"id":' . $att_id ) . '%';
			$el_id_like2 = '%' . $wpdb->esc_like( '"id": ' . $att_id ) . '%';
			if ( '' !== $base_name ) {
				$name_no_ext  = pathinfo( $base_name, PATHINFO_FILENAME );
				$file_like    = '%' . $wpdb->esc_like( $name_no_ext ) . '%';
				$in_elementor = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1",
						$el_id_like1,
						$el_id_like2,
						$file_like
					)
				);
			} else {
				$in_elementor = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1",
						$el_id_like1,
						$el_id_like2
					)
				);
			}
			if ( $in_elementor ) {
				continue;
			}

			$url     = wp_get_attachment_url( $att_id );
			$items[] = array(
				'id'        => $att_id,
				'url'       => $url ? $url : '',
				'file_name' => $file_name,
				'title'     => (string) $att->post_title,
				'uploaded'  => $att->post_date_gmt,
				'note'      => __( 'Probably unused — check before deleting.', 'brownie' ),
			);
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'scanned'     => count( $query->posts ),
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'note'        => __( 'Probably unused — check before deleting. Brownie never deletes media files.', 'brownie' ),
			)
		);
	}

	// List configured Rank Math redirects with pagination.
	public static function redirects_list( array $args, array $context ): array {
		unset( $context );
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$status   = (string) ( $args['status'] ?? 'all' );
		$res      = Brownie_Adapters::list_redirects( $page, $per_page, $status );

		return Brownie_Core::ok(
			array(
				'items'       => $res['items'],
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $res['total'],
				'total_pages' => (int) ceil( $res['total'] / $per_page ),
			)
		);
	}

	// List top logged 404 URIs from Rank Math or Brownie's built-in 404 table.
	public static function not_found_list( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$offset   = ( $page - 1 ) * $per_page;

		$rm_table    = $wpdb->prefix . 'rank_math_404_logs';
		$brownie_404 = brownie_table_404();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$has_rm   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_table ) ) === $rm_table );
		$rm_count = 0;
		if ( $has_rm ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rm_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$rm_table}`" );
		}

		if ( $has_rm && $rm_count > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT uri, times_accessed, accessed, referer FROM `{$rm_table}` ORDER BY times_accessed DESC, accessed DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
			$items = array();
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$items[] = array(
						'uri'       => (string) ( $r['uri'] ?? '' ),
						'hits'      => (int) ( $r['times_accessed'] ?? 0 ),
						'last_seen' => (string) ( $r['accessed'] ?? '' ),
						'referer'   => (string) ( $r['referer'] ?? '' ),
					);
				}
			}
			return Brownie_Core::ok(
				array(
					'source'      => 'rankmath',
					'items'       => $items,
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => $rm_count,
					'total_pages' => (int) ceil( $rm_count / $per_page ),
					'hint'        => '',
				)
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$b_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$brownie_404}`" );
		$items   = array();
		if ( $b_count > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT uri, hits, last_seen, referer FROM `{$brownie_404}` ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$items[] = array(
						'uri'       => (string) ( $r['uri'] ?? '' ),
						'hits'      => (int) ( $r['hits'] ?? 0 ),
						'last_seen' => (string) ( $r['last_seen'] ?? '' ),
						'referer'   => (string) ( $r['referer'] ?? '' ),
					);
				}
			}
		}

		$source = $has_rm ? 'rankmath' : 'brownie';
		if ( $b_count > 0 ) {
			$source = 'brownie';
		}

		return Brownie_Core::ok(
			array(
				'source'      => $source,
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $b_count,
				'total_pages' => (int) ceil( $b_count / $per_page ),
				'hint'        => ( 0 === $b_count ) ? __( "Turn on Rank Math 404 Monitor or Brownie's 404 log in Settings -> General.", 'brownie' ) : '',
			)
		);
	}

	// Return stored business info fields.
	public static function business_info_get( array $args, array $context ): array {
		unset( $args, $context );
		return Brownie_Core::ok(
			array(
				'fields' => Brownie_Adapters::get_business_info(),
			)
		);
	}

	// Build monthly activity report data with a 15-minute cached current site snapshot.
	public static function report_data( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$month = isset( $args['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $args['month'] )
			? (string) $args['month']
			: ( new DateTimeImmutable( 'first day of last month', $tz ) )->format( 'Y-m' );

		try {
			$start_local = new DateTimeImmutable( $month . '-01 00:00:00', $tz );
		} catch ( Throwable $e ) {
			return Brownie_Core::error( 'invalid_input', __( 'Month must be in YYYY-MM format.', 'brownie' ) );
		}
		$end_local = $start_local->modify( 'first day of next month' );
		$start_utc = $start_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$end_utc   = $end_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

		$log_table  = brownie_table_log();
		$jobs_table = brownie_table_jobs();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_tool_status = $wpdb->get_results( $wpdb->prepare( "SELECT tool, status, COUNT(*) AS cnt FROM `{$log_table}` WHERE created_at >= %s AND created_at < %s GROUP BY tool, status", $start_utc, $end_utc ), ARRAY_A );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM `{$log_table}` WHERE object_type = 'post' AND status = 'applied' AND tool != 'undo' AND created_at >= %s AND created_at < %s LIMIT 50", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$seo_filled = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'seo-update' AND status = 'applied' AND old_value = '' AND new_value != '' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$alts_added = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'images-update' AND field = 'alt' AND status = 'applied' AND old_value = '' AND new_value != '' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirects_created = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'redirect-create' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirects_switched = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'redirect-set-status' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$undos = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'undo' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs_rows = $wpdb->get_results( $wpdb->prepare( "SELECT job_id, ai_name, label, status, change_count, watchdog, created_at FROM `{$jobs_table}` WHERE created_at >= %s AND created_at < %s ORDER BY id DESC LIMIT 100", $start_utc, $end_utc ), ARRAY_A );

		$pages_touched = array();
		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $pid ) {
				$pid             = (int) $pid;
				$pages_touched[] = array(
					'id'    => $pid,
					'title' => get_post( $pid ) ? html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) : ( '#' . $pid ),
				);
			}
		}

		$jobs_summary = array();
		if ( is_array( $jobs_rows ) ) {
			foreach ( $jobs_rows as $jr ) {
				$wd_status = 'none';
				if ( ! empty( $jr['watchdog'] ) ) {
					$wd = json_decode( $jr['watchdog'], true );
					if ( is_array( $wd ) ) {
						$wd_status = ! empty( $wd['passed'] ) ? 'passed' : ( ! empty( $wd['inconclusive'] ) ? 'inconclusive' : 'failed' );
					}
				}
				$jobs_summary[] = array(
					'job_id'       => $jr['job_id'],
					'label'        => $jr['label'],
					'ai_name'      => $jr['ai_name'],
					'status'       => $jr['status'],
					'change_count' => (int) $jr['change_count'],
					'watchdog'     => $wd_status,
					'created_at'   => $jr['created_at'],
				);
			}
		}

		$guard     = brownie_get_guard();
		$incidents = array();
		foreach ( $guard['incidents'] as $inc ) {
			$t = (string) ( $inc['time'] ?? '' );
			if ( $t >= $start_utc && $t < $end_utc ) {
				$incidents[] = array(
					'type'    => (string) ( $inc['type'] ?? '' ),
					'tool'    => (string) ( $inc['tool'] ?? '' ),
					'message' => (string) ( $inc['message'] ?? '' ),
					'time'    => $t,
				);
			}
		}

		$refresh_snapshot = ! empty( $args['refresh'] );
		$snapshot         = $refresh_snapshot ? false : get_transient( 'brownie_report_snapshot' );
		if ( ! is_array( $snapshot ) ) {
			$seo_issue_counts = array();
			foreach ( Brownie_Adapters::allowed_post_types() as $pt ) {
				if ( ! post_type_exists( $pt ) ) {
					continue;
				}
				$res                     = self::seo_list(
					array(
						'post_type'   => $pt,
						'status'      => 'publish',
						'page'        => 1,
						'per_page'    => 1,
						'only_issues' => true,
					),
					array()
				);
				$seo_issue_counts[ $pt ] = ! empty( $res['ok'] ) ? (int) ( $res['data']['total'] ?? 0 ) : 0;
			}

			$missing_alt_q = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						'relation' => 'OR',
						array(
							'key'     => '_wp_attachment_image_alt',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_wp_attachment_image_alt',
							'value'   => '',
							'compare' => '=',
						),
					),
				)
			);

			$health_res         = self::health_report( array(), array() );
			$site_health_issues = ! empty( $health_res['ok'] ) ? count( $health_res['data']['site_health_issues'] ?? array() ) : 0;

			$snapshot = array(
				'site_health_issues' => $site_health_issues,
				'seo_issues_by_type' => $seo_issue_counts,
				'images_missing_alt' => (int) $missing_alt_q->found_posts,
				'cached_at'          => gmdate( 'Y-m-d H:i:s' ),
			);
			set_transient( 'brownie_report_snapshot', $snapshot, 15 * MINUTE_IN_SECONDS );
		}

		return Brownie_Core::ok(
			array(
				'month'              => $month,
				'changes_by_tool'    => is_array( $by_tool_status ) ? $by_tool_status : array(),
				'pages_touched_cnt'  => count( $pages_touched ),
				'pages_touched'      => $pages_touched,
				'seo_fields_filled'  => $seo_filled,
				'alts_added'         => $alts_added,
				'redirects_created'  => $redirects_created,
				'redirects_switched' => $redirects_switched,
				'undos'              => $undos,
				'jobs'               => $jobs_summary,
				'incidents'          => $incidents,
				'snapshot'           => $snapshot,
			)
		);
	}

	// List recent Brownie log entries with truncated old/new values and optional filters.
	public static function log_list( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = brownie_table_log();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['job_id'] ) ) {
			$where[]  = 'job_id = %s';
			$params[] = (string) $args['job_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		if ( ! empty( $args['tool'] ) ) {
			$where[]  = 'tool = %s';
			$params[] = (string) $args['tool'];
		}

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$rows_sql  = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total      = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			$row_params = array_merge( $params, array( $per_page, $offset ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $row_params ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ), ARRAY_A );
		}

		$cut = static function ( string $val ): string {
			if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
				return mb_strlen( $val, 'UTF-8' ) > 200 ? mb_substr( $val, 0, 200, 'UTF-8' ) . '...' : $val;
			}
			return strlen( $val ) > 200 ? substr( $val, 0, 200 ) . '...' : $val;
		};

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$items[] = array(
					'id'          => (int) $r['id'],
					'job_id'      => $r['job_id'],
					'tool'        => $r['tool'],
					'object_type' => $r['object_type'],
					'object_id'   => (int) $r['object_id'],
					'object_key'  => $cut( (string) ( $r['object_key'] ?? '' ) ),
					'field'       => $r['field'],
					'old_value'   => $cut( (string) $r['old_value'] ),
					'new_value'   => $cut( (string) $r['new_value'] ),
					'ai_name'     => $r['ai_name'],
					'status'      => $r['status'],
					'created_at'  => $r['created_at'],
				);
			}
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}
}

