<?php
// Brownie for WordPress: Front-end extras (shortcode, 404 logger, admin-bar badge, auto cache purge).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 13: FRONT-END EXTRAS (SHORTCODE, 404 LOGGER, ADMIN-BAR BADGE, AUTO CACHE PURGE) ===================== */

// Render [brownie_info field="..." link="1"] shortcodes from stored business info.
function brownie_shortcode_info( $atts ): string {
	$atts = shortcode_atts(
		array(
			'field' => '',
			'link'  => '0',
		),
		is_array( $atts ) ? $atts : array(),
		'brownie_info'
	);

	$field = sanitize_key( (string) $atts['field'] );
	$link  = Brownie_Core::to_bool( $atts['link'] );
	$info  = Brownie_Adapters::get_business_info();

	if ( 'address' === $field ) {
		$lines = array();
		if ( '' !== $info['address_line1'] ) {
			$lines[] = esc_html( $info['address_line1'] );
		}
		if ( '' !== $info['address_line2'] ) {
			$lines[] = esc_html( $info['address_line2'] );
		}
		$city_line = trim( implode( ', ', array_filter( array( $info['city'], $info['region'], $info['postal_code'] ) ) ) );
		if ( '' !== $city_line ) {
			$lines[] = esc_html( $city_line );
		}
		if ( '' !== $info['country'] ) {
			$lines[] = esc_html( $info['country'] );
		}
		return implode( '<br />', $lines );
	}

	if ( ! array_key_exists( $field, $info ) ) {
		return '';
	}

	$val = (string) $info[ $field ];
	if ( '' === $val ) {
		return '';
	}

	if ( 'hours' === $field ) {
		return nl2br( esc_html( $val ) );
	}

	if ( $link ) {
		if ( 'phone' === $field ) {
			$tel = preg_replace( '/[^0-9+]/', '', $val );
			if ( '' !== $tel ) {
				return '<a href="' . esc_attr( 'tel:' . $tel ) . '">' . esc_html( $val ) . '</a>';
			}
		} elseif ( 'email' === $field ) {
			return '<a href="' . esc_attr( 'mailto:' . $val ) . '">' . esc_html( $val ) . '</a>';
		} elseif ( in_array( $field, array( 'website', 'facebook', 'instagram', 'tiktok', 'youtube', 'linkedin' ), true ) ) {
			return '<a href="' . esc_url( $val ) . '" target="_blank" rel="noopener">' . esc_html( $val ) . '</a>';
		}
	}

	return esc_html( $val );
}

// Log non-bot frontend 404 paths using portable SQL without query strings or PII.
function brownie_log_404_request(): void {
	if ( ! is_404() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$settings = brownie_get_settings();
	if ( empty( $settings['log_404'] ) ) {
		return;
	}

	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
	if ( '' !== $ua && preg_match( '/(bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headless|curl|wget|python-requests|go-http-client)/i', $ua ) ) {
		return;
	}

	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( '' === $req_uri ) {
		return;
	}
	$path = wp_parse_url( $req_uri, PHP_URL_PATH );
	if ( ! is_string( $path ) || '' === $path ) {
		return;
	}
	if ( preg_match( '/\.(css|js|jpg|jpeg|png|gif|webp|svg|ico|woff|woff2|ttf|eot|map|pdf|zip|xml|txt)$/i', $path ) ) {
		return;
	}

	$uri  = substr( $path, 0, 255 );
	$tkey = 'brownie_404_' . md5( $uri );
	if ( get_transient( $tkey ) ) {
		return;
	}
	set_transient( $tkey, 1, MINUTE_IN_SECONDS );

	$referer = '';
	if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
		$ref_raw   = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		$ref_parts = wp_parse_url( $ref_raw );
		if ( is_array( $ref_parts ) && ! empty( $ref_parts['host'] ) ) {
			$referer = substr( ( $ref_parts['scheme'] ?? 'https' ) . '://' . $ref_parts['host'] . ( $ref_parts['path'] ?? '/' ), 0, 255 );
		}
	}
	$now = gmdate( 'Y-m-d H:i:s' );

	global $wpdb;
	$table = brownie_table_404();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$existing_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE uri = %s LIMIT 1", $uri ) );
	if ( $existing_id ) {
		if ( '' !== $referer ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hits = hits + 1, last_seen = %s, referer = %s WHERE id = %d", $now, $referer, (int) $existing_id ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hits = hits + 1, last_seen = %s WHERE id = %d", $now, (int) $existing_id ) );
		}
	} else {
		$suppress = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert(
			$table,
			array(
				'uri'        => $uri,
				'hits'       => 1,
				'first_seen' => $now,
				'last_seen'  => $now,
				'referer'    => $referer,
			),
			array( '%s', '%d', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
		if ( false === $inserted ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hits = hits + 1, last_seen = %s WHERE uri = %s", $now, $uri ) );
		}
	}
}

// Show an "AI at work" indicator in the WordPress admin bar during active AI sessions.
function brownie_admin_bar_badge( WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		return;
	}
	$ai_name = '';
	$active  = get_transient( 'brownie_ai_active' );
	if ( is_array( $active ) && ! empty( $active['ai_name'] ) ) {
		$ai_name = (string) $active['ai_name'];
	} else {
		global $wpdb;
		$jobs_table = brownie_table_jobs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$open_ai = $wpdb->get_var( $wpdb->prepare( "SELECT ai_name FROM `{$jobs_table}` WHERE status = %s AND ai_name NOT LIKE %s AND created_at >= %s ORDER BY id DESC LIMIT 1", 'open', $wpdb->esc_like( 'Manual:' ) . '%', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		if ( is_string( $open_ai ) && '' !== $open_ai ) {
			$ai_name = $open_ai;
		}
	}

	if ( '' === $ai_name ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'id'    => 'brownie-ai-active',
			'title' => '✨ ' . esc_html( sprintf( __( 'AI at work: %s', 'brownie' ), $ai_name ) ),
			'href'  => admin_url( 'admin.php?page=brownie-log&tab=changes' ),
		)
	);
}

// Automatically purge page cache for a post modified by Brownie when auto_purge is enabled.
function brownie_maybe_purge_post( int $post_id ): void {
	$settings = brownie_get_settings();
	if ( empty( $settings['auto_purge'] ) ) {
		return;
	}
	try {
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_post', $post_id );
		}
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}
	} catch ( Throwable $e ) {
		unset( $e );
	}
}

