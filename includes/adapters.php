<?php
// Brownie for WordPress: Adapters (SEO, redirects, elementor content, business info, cache).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 06: ADAPTERS (SEO, REDIRECTS, ELEMENTOR CONTENT, BUSINESS INFO, CACHE) ===================== */

class Brownie_Adapters {

	// Detect the active supported SEO plugin (Rank Math or Yoast).
	public static function detect_seo_plugin(): string {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			return 'yoast';
		}
		return 'none';
	}

	// Return post meta keys mapped for the detected SEO plugin.
	public static function seo_meta_map( string $plugin ): array {
		if ( 'rankmath' === $plugin ) {
			return array(
				'title'           => 'rank_math_title',
				'description'     => 'rank_math_description',
				'focus_keyword'   => 'rank_math_focus_keyword',
				'canonical'       => 'rank_math_canonical_url',
				'robots'          => 'rank_math_robots',
				'social_image'    => 'rank_math_facebook_image',
				'social_image_id' => 'rank_math_facebook_image_id',
			);
		}
		if ( 'yoast' === $plugin ) {
			return array(
				'title'           => '_yoast_wpseo_title',
				'description'     => '_yoast_wpseo_metadesc',
				'focus_keyword'   => '_yoast_wpseo_focuskw',
				'canonical'       => '_yoast_wpseo_canonical',
				'robots'          => '_yoast_wpseo_meta-robots-noindex',
				'social_image'    => '_yoast_wpseo_opengraph-image',
				'social_image_id' => '_yoast_wpseo_opengraph-image-id',
			);
		}
		return array();
	}

	// Read a single normalized SEO field value for a post.
	public static function get_seo_field( int $post_id, string $field ): string {
		$plugin = self::detect_seo_plugin();
		$map    = self::seo_meta_map( $plugin );

		if ( 'robots' === $field ) {
			if ( 'rankmath' === $plugin ) {
				$raw = get_post_meta( $post_id, $map['robots'], true );
				if ( is_array( $raw ) ) {
					if ( in_array( 'noindex', $raw, true ) ) {
						return 'noindex';
					}
					if ( in_array( 'index', $raw, true ) ) {
						return 'index';
					}
				}
				return 'default';
			}
			if ( 'yoast' === $plugin ) {
				$raw = (string) get_post_meta( $post_id, $map['robots'], true );
				if ( '1' === $raw ) {
					return 'noindex';
				}
				if ( '2' === $raw ) {
					return 'index';
				}
				return 'default';
			}
			return 'default';
		}

		if ( isset( $map[ $field ] ) ) {
			return (string) get_post_meta( $post_id, $map[ $field ], true );
		}
		return '';
	}

	// Read all supported SEO fields for a post, falling back to post title/excerpt when no SEO plugin is active.
	public static function get_all_seo_fields( int $post_id ): array {
		$plugin = self::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			$post = get_post( $post_id );
			return array(
				'seo_plugin'    => 'none',
				'title'         => $post ? (string) $post->post_title : '',
				'description'   => $post ? wp_strip_all_tags( (string) $post->post_excerpt ) : '',
				'focus_keyword' => '',
				'canonical'     => '',
				'robots'        => 'default',
				'social_image'  => '',
			);
		}
		return array(
			'seo_plugin'    => $plugin,
			'title'         => self::get_seo_field( $post_id, 'title' ),
			'description'   => self::get_seo_field( $post_id, 'description' ),
			'focus_keyword' => self::get_seo_field( $post_id, 'focus_keyword' ),
			'canonical'     => self::get_seo_field( $post_id, 'canonical' ),
			'robots'        => self::get_seo_field( $post_id, 'robots' ),
			'social_image'  => self::get_seo_field( $post_id, 'social_image' ),
		);
	}

	// Return content types Brownie is permitted to read or edit.
	public static function allowed_post_types(): array {
		$types = apply_filters( 'brownie_post_types', array( 'page', 'post', 'product' ) );
		return is_array( $types ) ? array_values( array_filter( $types, 'is_string' ) ) : array( 'page', 'post' );
	}

	// Check whether a post type is allowed by Brownie.
	public static function is_allowed_post_type( string $post_type ): bool {
		return in_array( $post_type, self::allowed_post_types(), true );
	}

	// Normalize CRLF/CR line endings to LF so HTML form submissions match database values.
	public static function normalize_eol( string $value ): string {
		return str_replace( array( "\r\n", "\r" ), "\n", $value );
	}

	// Clean single-line text while preserving percent-encoded SEO tokens.
	public static function clean_text( string $value ): string {
		$value = wp_check_invalid_utf8( $value );
		$value = wp_strip_all_tags( $value, true );
		$value = preg_replace( '/[\r\n\t ]+/u', ' ', $value );
		return trim( (string) $value );
	}

	// Clean multi-line text while keeping line breaks.
	public static function clean_multiline( string $value ): string {
		$value = wp_check_invalid_utf8( $value );
		$value = wp_strip_all_tags( $value, false );
		$value = self::normalize_eol( (string) $value );
		$value = preg_replace( '/[\t ]+/u', ' ', $value );
		$value = preg_replace( '/ *\n */u', "\n", (string) $value );
		return trim( (string) $value );
	}

	// Sanitize a specific SEO field value before saving.
	public static function sanitize_seo_value( string $field, string $value ): string {
		if ( 'canonical' === $field || 'social_image' === $field ) {
			$trimmed = trim( $value );
			return '' === $trimmed ? '' : esc_url_raw( $trimmed );
		}
		if ( 'robots' === $field ) {
			$v = strtolower( trim( $value ) );
			return in_array( $v, array( 'default', 'index', 'noindex' ), true ) ? $v : 'default';
		}
		return self::clean_text( $value );
	}

	// Resolve an attachment ID or image URL into a normalized URL and ID pair.
	public static function resolve_social_image( string $raw, bool $check_cap = true ) {
		$trimmed = trim( $raw );
		if ( '' === $trimmed ) {
			return array(
				'url' => '',
				'id'  => 0,
			);
		}
		if ( ctype_digit( $trimmed ) ) {
			$att_id = (int) $trimmed;
			$post   = get_post( $att_id );
			if ( ! $post || 'attachment' !== $post->post_type || 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
				return new WP_Error( 'not_found', __( 'Social image attachment not found.', 'brownie' ) );
			}
			if ( $check_cap && ! current_user_can( 'edit_post', $att_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to use this image attachment.', 'brownie' ) );
			}
			$url = wp_get_attachment_url( $att_id );
			if ( ! $url ) {
				return new WP_Error( 'not_found', __( 'Could not resolve attachment URL.', 'brownie' ) );
			}
			return array(
				'url' => (string) $url,
				'id'  => $att_id,
			);
		}
		$url = esc_url_raw( $trimmed );
		if ( '' === $url ) {
			return new WP_Error( 'invalid_input', __( 'Invalid social image URL.', 'brownie' ) );
		}
		$att_id = (int) attachment_url_to_postid( $url );
		return array(
			'url' => $url,
			'id'  => $att_id,
		);
	}

	// Prepare an attachment field value matching how WordPress stores it in the database.
	public static function prepare_attachment_value( int $att_id, string $field, string $value ): string {
		if ( 'alt' === $field ) {
			$clean = self::clean_text( $value );
			return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 255, 'UTF-8' ) : substr( $clean, 0, 255 );
		}
		if ( 'title' === $field ) {
			$clean = self::clean_text( $value );
			return (string) wp_unslash( sanitize_post_field( 'post_title', wp_slash( $clean ), $att_id, 'db' ) );
		}
		if ( 'caption' === $field ) {
			$clean = self::clean_multiline( $value );
			return (string) wp_unslash( sanitize_post_field( 'post_excerpt', wp_slash( $clean ), $att_id, 'db' ) );
		}
		return $value;
	}

	// Read a single attachment field value.
	public static function read_attachment_field( int $att_id, string $field ): string {
		if ( 'alt' === $field ) {
			return (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
		}
		$p = get_post( $att_id );
		if ( ! $p ) {
			return '';
		}
		return 'title' === $field ? (string) $p->post_title : (string) $p->post_excerpt;
	}

	// Write a prepared attachment field value and clean attachment cache.
	public static function write_attachment_field( int $att_id, string $field, string $value ): void {
		if ( 'alt' === $field ) {
			if ( '' === $value ) {
				delete_post_meta( $att_id, '_wp_attachment_image_alt' );
			} else {
				update_post_meta( $att_id, '_wp_attachment_image_alt', wp_slash( $value ) );
			}
		} elseif ( 'title' === $field ) {
			wp_update_post( wp_slash( array( 'ID' => $att_id, 'post_title' => $value ) ) );
		} elseif ( 'caption' === $field ) {
			wp_update_post( wp_slash( array( 'ID' => $att_id, 'post_excerpt' => $value ) ) );
		}
		clean_post_cache( $att_id );
	}

	// Normalize a redirect source URL or path into the relative format Rank Math stores.
	public static function normalize_redirect_source( string $source ): string {
		$source = trim( $source );
		if ( preg_match( '#^https?://#i', $source ) || 0 === strpos( $source, '//' ) ) {
			$parts  = wp_parse_url( $source );
			$source = ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		}
		$source    = (string) preg_replace( '/#.*$/', '', $source );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = trim( $home_path, '/' );
		$source    = ltrim( $source, '/' );
		if ( '' !== $home_path && 0 === strpos( $source, $home_path . '/' ) ) {
			$source = substr( $source, strlen( $home_path ) + 1 );
		}
		return ltrim( self::clean_text( $source ), '/' );
	}

	// Write a single SEO field to the active SEO plugin and refresh Yoast indexables if needed.
	public static function set_seo_field( int $post_id, string $field, string $value, ?int $social_image_id = null ) {
		$plugin = self::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			return new WP_Error( 'no_seo_plugin', __( 'No supported SEO plugin (Rank Math or Yoast SEO) is active.', 'brownie' ) );
		}
		$map = self::seo_meta_map( $plugin );
		if ( ! isset( $map[ $field ] ) ) {
			return new WP_Error( 'invalid_input', sprintf( __( 'Unknown SEO field: %s', 'brownie' ), $field ) );
		}

		if ( 'robots' === $field ) {
			$clean = self::sanitize_seo_value( 'robots', $value );
			if ( 'rankmath' === $plugin ) {
				$existing = get_post_meta( $post_id, $map['robots'], true );
				$arr      = is_array( $existing ) ? $existing : array();
				$arr      = array_values( array_diff( $arr, array( 'index', 'noindex' ) ) );
				if ( 'index' === $clean || 'noindex' === $clean ) {
					$arr[] = $clean;
				}
				if ( empty( $arr ) ) {
					delete_post_meta( $post_id, $map['robots'] );
				} else {
					update_post_meta( $post_id, $map['robots'], $arr );
				}
			} elseif ( 'yoast' === $plugin ) {
				if ( 'noindex' === $clean ) {
					update_post_meta( $post_id, $map['robots'], '1' );
				} elseif ( 'index' === $clean ) {
					update_post_meta( $post_id, $map['robots'], '2' );
				} else {
					delete_post_meta( $post_id, $map['robots'] );
				}
			}
			clean_post_cache( $post_id );
			if ( 'yoast' === $plugin ) {
				self::refresh_yoast_indexable( $post_id );
			}
			return $clean;
		}

		if ( 'social_image' === $field ) {
			$clean       = self::sanitize_seo_value( 'social_image', $value );
			$id_to_store = $social_image_id;
			if ( null === $id_to_store && '' !== $clean ) {
				$id_to_store = (int) attachment_url_to_postid( $clean );
			}
			if ( '' === $clean ) {
				delete_post_meta( $post_id, $map['social_image'] );
				delete_post_meta( $post_id, $map['social_image_id'] );
			} else {
				update_post_meta( $post_id, $map['social_image'], wp_slash( $clean ) );
				if ( $id_to_store > 0 ) {
					update_post_meta( $post_id, $map['social_image_id'], $id_to_store );
				} else {
					delete_post_meta( $post_id, $map['social_image_id'] );
				}
			}
			clean_post_cache( $post_id );
			if ( 'yoast' === $plugin ) {
				self::refresh_yoast_indexable( $post_id );
			}
			return $clean;
		}

		$meta_key = $map[ $field ];
		$clean    = self::sanitize_seo_value( $field, $value );

		if ( '' === $clean ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, wp_slash( $clean ) );
		}

		clean_post_cache( $post_id );

		if ( 'yoast' === $plugin ) {
			self::refresh_yoast_indexable( $post_id );
		}

		return $clean;
	}

	// Rebuild Yoast SEO's indexable record after updating post meta directly.
	private static function refresh_yoast_indexable( int $post_id ): void {
		if ( ! function_exists( 'YoastSEO' ) ) {
			return;
		}
		try {
			$yoast = YoastSEO();
			if ( ! is_object( $yoast ) || ! isset( $yoast->classes ) ) {
				return;
			}
			$watcher_class = '\Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher';
			if ( class_exists( $watcher_class ) ) {
				$watcher = $yoast->classes->get( $watcher_class );
				if ( is_object( $watcher ) && method_exists( $watcher, 'build_indexable' ) ) {
					$watcher->build_indexable( $post_id );
				}
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}

	// Check whether Rank Math Redirections classes are active.
	public static function redirects_available(): bool {
		return class_exists( '\RankMath\Redirections\DB' ) && class_exists( '\RankMath\Redirections\Redirection' );
	}

	// List Rank Math redirects with pagination and status filtering.
	public static function list_redirects( int $page = 1, int $per_page = 50, string $status = 'all' ): array {
		if ( ! self::redirects_available() ) {
			return array( 'items' => array(), 'total' => 0 );
		}
		$args = array(
			'limit' => $per_page,
			'paged' => max( 1, $page ),
		);
		if ( 'all' !== $status ) {
			$args['status'] = $status;
		}
		$res   = \RankMath\Redirections\DB::get_redirections( $args );
		$rows  = isset( $res['redirections'] ) && is_array( $res['redirections'] ) ? $res['redirections'] : array();
		$count = isset( $res['count'] ) ? (int) $res['count'] : count( $rows );

		$items = array();
		foreach ( $rows as $row ) {
			$sources = maybe_unserialize( $row['sources'] ?? '' );
			$items[] = array(
				'id'          => (int) ( $row['id'] ?? 0 ),
				'sources'     => is_array( $sources ) ? $sources : array(),
				'destination' => (string) ( $row['url_to'] ?? '' ),
				'type'        => (int) ( $row['header_code'] ?? 301 ),
				'status'      => (string) ( $row['status'] ?? '' ),
				'hits'        => (int) ( $row['hits'] ?? 0 ),
			);
		}

		return array(
			'items' => $items,
			'total' => $count,
		);
	}

	// Fetch a single Rank Math redirect row by ID.
	public static function get_redirect( int $id ): ?array {
		if ( ! self::redirects_available() ) {
			return null;
		}
		$row = \RankMath\Redirections\DB::get_redirection_by_id( $id, 'all' );
		return is_array( $row ) && ! empty( $row['id'] ) ? $row : null;
	}

	// Switch a Rank Math redirect between active and inactive.
	public static function set_redirect_status( int $id, string $status ) {
		if ( ! self::redirects_available() ) {
			return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
		}
		$status = ( 'active' === $status ) ? 'active' : 'inactive';
		\RankMath\Redirections\DB::change_status( array( $id ), $status );
		return true;
	}

	// Check whether an exact active redirect already matches the normalized source path.
	public static function has_exact_active_duplicate( string $source ): bool {
		if ( ! self::redirects_available() ) {
			return false;
		}
		$key = strtolower( rtrim( self::normalize_redirect_source( $source ), '/' ) );
		if ( '' === $key ) {
			return false;
		}
		for ( $page = 1; $page <= 50; $page++ ) {
			$res  = \RankMath\Redirections\DB::get_redirections(
				array(
					'limit'  => 200,
					'paged'  => $page,
					'status' => 'active',
				)
			);
			$rows = isset( $res['redirections'] ) && is_array( $res['redirections'] ) ? $res['redirections'] : array();
			foreach ( $rows as $row ) {
				if ( isset( $row['status'] ) && 'active' !== $row['status'] ) {
					continue;
				}
				$sources = maybe_unserialize( $row['sources'] ?? '' );
				if ( ! is_array( $sources ) ) {
					continue;
				}
				foreach ( $sources as $src ) {
					if ( ! is_array( $src ) || 'exact' !== ( $src['comparison'] ?? 'exact' ) ) {
						continue;
					}
					$pattern = strtolower( trim( (string) ( $src['pattern'] ?? '' ), '/' ) );
					if ( $pattern === $key ) {
						return true;
					}
				}
			}
			if ( count( $rows ) < 200 ) {
				break;
			}
		}
		return false;
	}

	// Create a new Rank Math redirect while guarding against duplicates and loops.
	public static function create_redirect( string $source, string $destination, int $type = 301, string $comparison = 'exact' ) {
		if ( ! self::redirects_available() ) {
			return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
		}

		$clean_source = self::normalize_redirect_source( $source );
		$clean_dest   = ( 0 === strpos( $destination, '/' ) )
			? '/' . ltrim( self::clean_text( $destination ), '/' )
			: esc_url_raw( $destination );

		if ( '' === $clean_source || '' === $clean_dest ) {
			return new WP_Error( 'invalid_input', __( 'Both source and destination are required.', 'brownie' ) );
		}

		if ( 'exact' === $comparison && self::has_exact_active_duplicate( $clean_source ) ) {
			return new WP_Error( 'duplicate_redirect', __( 'An active exact redirect already exists for this source.', 'brownie' ) );
		}

		$redirection = \RankMath\Redirections\Redirection::from(
			array(
				'sources'     => array(
					array(
						'pattern'    => $clean_source,
						'comparison' => $comparison,
					),
				),
				'url_to'      => $clean_dest,
				'header_code' => $type,
				'status'      => 'active',
			)
		);

		if ( method_exists( $redirection, 'is_infinite_loop' ) && $redirection->is_infinite_loop() ) {
			return new WP_Error( 'redirect_loop', __( 'This redirect would create an infinite loop.', 'brownie' ) );
		}

		$new_id = (int) $redirection->save();
		if ( $new_id <= 0 ) {
			return new WP_Error( 'tool_failed', __( 'Failed to save redirect.', 'brownie' ) );
		}

		return $new_id;
	}

	// Replace occurrences only in visible text segments outside HTML tags and comments.
	public static function replace_in_plain_text( string $text, string $find, string $replace, bool $case_sensitive, int &$count ): string {
		$count = 0;
		if ( '' === $find || '' === $text ) {
			return $text;
		}
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $text;
		}
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 || '' === $part ) {
				continue;
			}
			$c = 0;
			if ( $case_sensitive ) {
				$parts[ $i ] = str_replace( $find, $replace, $part, $c );
			} else {
				$res = preg_replace_callback(
					'/' . preg_quote( $find, '/' ) . '/iu',
					static function () use ( $replace ): string {
						return $replace;
					},
					$part,
					-1,
					$c
				);
				if ( null === $res ) {
					$c = 0;
				} else {
					$parts[ $i ] = $res;
				}
			}
			$count += $c;
		}
		return $count > 0 ? implode( '', $parts ) : $text;
	}

	// Identify Elementor structural or style keys that must never be modified by find-replace.
	public static function is_elementor_structural_key( $key ): bool {
		if ( ! is_string( $key ) ) {
			return false;
		}
		if ( '' !== $key && '_' === $key[0] ) {
			return true;
		}
		if ( in_array( strtolower( $key ), array( 'styles', 'interactions', 'editor_settings', 'custom_css', 'variants', 'props', 'meta' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/(^|_)(id|eltype|widgettype|isinner|align|alignment|size|unit|tag|position|layout|direction|justify|width|height|type|style|view|shape|skin|icon|selected_icon|library|value|url|link|image|images|gallery|video|class|classes|css|color|background|family|weight|transform|decoration|animation|duration|delay|border|radius|padding|margin|gap|ratio|order|overflow|display|font|line_height|letter_spacing|word_spacing|z_index|motion_fx|sticky|hide_desktop|hide_tablet|hide_mobile|template|query|source|anchor|hover|transition|blend_mode|filters|shadow|opacity|repeat|attachment)(_(mobile|tablet|laptop|widescreen|mobile_extra|tablet_extra|hover|active))?$/i', $key );
	}

	// Walk decoded Elementor JSON and replace visible text strings only.
	public static function walk_replace_strings( $node, string $find, string $replace, bool $case_sensitive, int &$count, array &$snippets ) {
		if ( is_string( $node ) ) {
			$c   = 0;
			$new = self::replace_in_plain_text( $node, $find, $replace, $case_sensitive, $c );
			if ( $c > 0 ) {
				$count += $c;
				if ( count( $snippets ) < 3 ) {
					$snippets = array_merge( $snippets, self::extract_snippets( $node, $find, $case_sensitive, 3 - count( $snippets ) ) );
				}
			}
			return $new;
		}
		if ( is_array( $node ) ) {
			if ( array_key_exists( '$$type', $node ) ) {
				$ptype = is_string( $node['$$type'] ) ? $node['$$type'] : '';
				if ( array_key_exists( 'value', $node ) && preg_match( '/^(string|(escaped-)?html(-v\d+)?)$/', $ptype ) ) {
					$node['value'] = self::walk_replace_strings( $node['value'], $find, $replace, $case_sensitive, $count, $snippets );
				}
				return $node;
			}
			foreach ( $node as $k => $v ) {
				if ( self::is_elementor_structural_key( $k ) ) {
					continue;
				}
				$node[ $k ] = self::walk_replace_strings( $v, $find, $replace, $case_sensitive, $count, $snippets );
			}
		}
		return $node;
	}

	// Extract up to $max plain-text context snippets around matches for previewing.
	public static function extract_snippets( string $text, string $find, bool $case_sensitive, int $max = 3 ): array {
		$snippets = array();
		$plain    = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) preg_replace( '/<[^>]*>/', ' ', $text ) ) ) );
		if ( '' === $plain ) {
			$plain = $text;
		}
		$offset = 0;
		$len_f  = function_exists( 'mb_strlen' ) ? mb_strlen( $find, 'UTF-8' ) : strlen( $find );
		$len_p  = function_exists( 'mb_strlen' ) ? mb_strlen( $plain, 'UTF-8' ) : strlen( $plain );
		while ( count( $snippets ) < $max && $offset < $len_p ) {
			if ( function_exists( 'mb_stripos' ) && function_exists( 'mb_strpos' ) && function_exists( 'mb_substr' ) ) {
				$pos = $case_sensitive ? mb_strpos( $plain, $find, $offset, 'UTF-8' ) : mb_stripos( $plain, $find, $offset, 'UTF-8' );
				if ( false === $pos ) {
					break;
				}
				$start      = max( 0, $pos - 40 );
				$end        = min( $len_p, $pos + $len_f + 40 );
				$snip       = ( $start > 0 ? '…' : '' ) . mb_substr( $plain, $start, $end - $start, 'UTF-8' ) . ( $end < $len_p ? '…' : '' );
				$snippets[] = $snip;
				$offset     = $pos + max( 1, $len_f );
			} else {
				$pos = $case_sensitive ? strpos( $plain, $find, $offset ) : stripos( $plain, $find, $offset );
				if ( false === $pos ) {
					break;
				}
				$start      = max( 0, $pos - 40 );
				$snip       = ( $start > 0 ? '...' : '' ) . substr( $plain, $start, $len_f + 80 );
				$snippets[] = $snip;
				$offset     = $pos + max( 1, $len_f );
			}
		}
		return $snippets;
	}

	// Delete generated Elementor CSS for a specific post after editing its data.
	public static function clear_elementor_post_css( int $post_id ): void {
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				$css = \Elementor\Core\Files\CSS\Post::create( $post_id );
				if ( is_object( $css ) && method_exists( $css, 'delete' ) ) {
					$css->delete();
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
	}

	// Write exact post_content without kses/rel mutation so read-back matches verbatim.
	public static function write_post_content( int $post_id, string $value ) {
		kses_remove_filters();
		if ( function_exists( 'wp_remove_targeted_link_rel_filters' ) ) {
			wp_remove_targeted_link_rel_filters();
		}
		try {
			$updated = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post_id,
						'post_content' => $value,
					)
				),
				true
			);
		} finally {
			kses_init();
			if ( function_exists( 'wp_init_targeted_link_rel_filters' ) ) {
				wp_init_targeted_link_rel_filters();
			}
		}
		clean_post_cache( $post_id );
		return is_wp_error( $updated ) ? $updated : true;
	}

	// Check whether a post was built with Elementor.
	public static function is_elementor_page( int $post_id ): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		if ( 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return true;
		}
		if ( isset( \Elementor\Plugin::$instance->documents ) ) {
			$doc = \Elementor\Plugin::$instance->documents->get( $post_id );
			if ( $doc && method_exists( $doc, 'is_built_with_elementor' ) && $doc->is_built_with_elementor() ) {
				return true;
			}
		}
		return false;
	}

	// Return supported business info field keys.
	public static function business_fields(): array {
		return array(
			'name',
			'phone',
			'email',
			'address_line1',
			'address_line2',
			'city',
			'region',
			'postal_code',
			'country',
			'hours',
			'website',
			'facebook',
			'instagram',
			'tiktok',
			'youtube',
			'linkedin',
		);
	}

	// Return all business info fields with string defaults.
	public static function get_business_info(): array {
		$saved = get_option( 'brownie_business', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::business_fields() as $field ) {
			$out[ $field ] = isset( $saved[ $field ] ) ? (string) $saved[ $field ] : '';
		}
		return $out;
	}

	// Read a single business info field.
	public static function get_business_field( string $field ): string {
		$all = self::get_business_info();
		return $all[ $field ] ?? '';
	}

	// Sanitize a business info field value according to its field type.
	public static function sanitize_business_field( string $field, string $value ): string {
		if ( 'email' === $field ) {
			return sanitize_email( trim( $value ) );
		}
		if ( in_array( $field, array( 'website', 'facebook', 'instagram', 'tiktok', 'youtube', 'linkedin' ), true ) ) {
			$trimmed = trim( $value );
			return '' === $trimmed ? '' : esc_url_raw( $trimmed );
		}
		if ( 'hours' === $field ) {
			return self::clean_multiline( $value );
		}
		return self::clean_text( $value );
	}

	// Save a single business info field and return the sanitized value.
	public static function set_business_field( string $field, string $value ): string {
		$all           = self::get_business_info();
		$clean         = self::sanitize_business_field( $field, $value );
		$all[ $field ] = $clean;
		update_option( 'brownie_business', $all, false );
		return $clean;
	}

	// Detect active page/builder caches on the site.
	public static function detect_caches(): array {
		$detected = array();
		if ( defined( 'LSCWP_V' ) ) {
			$detected[] = 'litespeed';
		}
		if ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) ) {
			$detected[] = 'elementor';
		}
		if ( defined( 'WP_ROCKET_VERSION' ) || function_exists( 'rocket_clean_domain' ) ) {
			$detected[] = 'wp-rocket';
		}
		if ( defined( 'W3TC' ) || function_exists( 'w3tc_flush_all' ) ) {
			$detected[] = 'w3tc';
		}
		if ( defined( 'WPCACHEHOME' ) || function_exists( 'wp_cache_clear_cache' ) ) {
			$detected[] = 'wp-super-cache';
		}
		return $detected;
	}

	// Flush a detected cache target by slug.
	public static function clear_cache_target( string $target ): bool {
		try {
			if ( 'litespeed' === $target && defined( 'LSCWP_V' ) ) {
				do_action( 'litespeed_purge_all' );
				return true;
			}
			if ( 'elementor' === $target && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				return true;
			}
			if ( 'wp-rocket' === $target && function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
				return true;
			}
			if ( 'w3tc' === $target && function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
				return true;
			}
			if ( 'wp-super-cache' === $target && function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
				return true;
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
		return false;
	}
}

