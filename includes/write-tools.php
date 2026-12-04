<?php
// Brownie for WordPress: Write tools + job tools.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 08: WRITE TOOLS + JOB TOOLS ===================== */

class Brownie_Write_Tools {

	// Open a batch job for grouping multiple write operations.
	public static function job_start( array $args, array $context ): array {
		$label   = (string) $args['label'];
		$ai_name = ! empty( $args['ai_name'] ) ? (string) $args['ai_name'] : $context['ai_name'];
		$job_id  = Brownie_Core::create_job( $label, $ai_name, (int) $context['user_id'] );

		return Brownie_Core::ok(
			array(
				'job_id'  => $job_id,
				'label'   => $label,
				'ai_name' => $ai_name,
				'status'  => 'open',
			)
		);
	}

	// Close an open job and run the live-site watchdog across changed pages.
	public static function job_finish( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$job_id = (string) $args['job_id'];
		$job    = Brownie_Core::get_job( $job_id );
		if ( ! $job ) {
			return Brownie_Core::error( 'not_found', __( 'Job not found.', 'brownie' ) );
		}
		if ( 'open' !== $job['status'] ) {
			return Brownie_Core::error( 'invalid_job', sprintf( __( 'Job is already %s.', 'brownie' ), $job['status'] ) );
		}

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS cnt FROM `{$log_table}` WHERE job_id = %s GROUP BY status", $job_id ), ARRAY_A );

		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$counts[ $r['status'] ] = (int) $r['cnt'];
			}
		}

		$watchdog = Brownie_Guard::run_watchdog( $job_id );
		if ( ! empty( $watchdog['passed'] ) || ! empty( $watchdog['inconclusive'] ) ) {
			Brownie_Core::mark_job_finished( $job_id, $watchdog, 'finished' );
		}

		$updated_job = Brownie_Core::get_job( $job_id );

		return Brownie_Core::ok(
			array(
				'job_id'   => $job_id,
				'status'   => $updated_job ? $updated_job['status'] : 'finished',
				'counts'   => $counts,
				'watchdog' => $watchdog,
			)
		);
	}

	// Update SEO fields on a single post with expected_old checks and dry-run support.
	public static function seo_update( array $args, array $context ): array {
		$plugin = Brownie_Adapters::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			return Brownie_Core::error( 'no_seo_plugin', __( 'No supported SEO plugin (Rank Math or Yoast SEO) is active.', 'brownie' ) );
		}

		$post_id = (int) $args['post_id'];
		if ( ! get_post( $post_id ) ) {
			return Brownie_Core::error( 'not_found', __( 'Post not found.', 'brownie' ) );
		}

		$allowed_fields = array( 'title', 'description', 'focus_keyword', 'canonical', 'robots', 'social_image' );
		$expected_old   = isset( $args['expected_old'] ) && is_array( $args['expected_old'] ) ? $args['expected_old'] : array();
		$changes        = array();

		$resolved_social = null;
		if ( array_key_exists( 'social_image', $args ) ) {
			$resolved_social = Brownie_Adapters::resolve_social_image( (string) $args['social_image'], true );
			if ( is_wp_error( $resolved_social ) ) {
				return Brownie_Core::error( $resolved_social->get_error_code(), $resolved_social->get_error_message() );
			}
		}

		foreach ( $allowed_fields as $field ) {
			if ( ! array_key_exists( $field, $args ) ) {
				continue;
			}
			$has_expected = array_key_exists( $field, $expected_old );
			$exp_val      = $has_expected ? (string) $expected_old[ $field ] : '';

			if ( 'social_image' === $field ) {
				$resolved      = $resolved_social;
				$sanitized_new = $resolved['url'];
				$img_id        = (int) $resolved['id'];
				if ( $has_expected && '' !== trim( $exp_val ) && ctype_digit( trim( $exp_val ) ) ) {
					$exp_res = Brownie_Adapters::resolve_social_image( $exp_val, false );
					if ( ! is_wp_error( $exp_res ) ) {
						$exp_val = $exp_res['url'];
					}
				}
				$changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $post_id,
						'field'        => 'social_image',
						'new_value'    => $sanitized_new,
						'requested'    => $sanitized_new,
						'has_expected' => $has_expected,
						'expected_old' => $exp_val,
						'reader'       => static function () use ( $post_id ): string {
							return Brownie_Adapters::get_seo_field( $post_id, 'social_image' );
						},
						'writer'       => static function ( string $val ) use ( $post_id, $img_id, $sanitized_new ): void {
							$use_id = ( '' === $val ) ? 0 : ( $val === $sanitized_new ? $img_id : null );
							Brownie_Adapters::set_seo_field( $post_id, 'social_image', $val, $use_id );
						},
					)
				);
				continue;
			}

			$sanitized_new = Brownie_Adapters::sanitize_seo_value( $field, (string) $args[ $field ] );
			$changes[]     = Brownie_Core::apply_field_change(
				array(
					'context'      => $context,
					'object_type'  => 'post',
					'object_id'    => $post_id,
					'field'        => $field,
					'new_value'    => $sanitized_new,
					'requested'    => trim( (string) $args[ $field ] ),
					'has_expected' => $has_expected,
					'expected_old' => $exp_val,
					'reader'       => static function () use ( $post_id, $field ): string {
						return Brownie_Adapters::get_seo_field( $post_id, $field );
					},
					'writer'       => static function ( string $val ) use ( $post_id, $field ): void {
						Brownie_Adapters::set_seo_field( $post_id, $field, $val );
					},
				)
			);
		}

		if ( empty( $changes ) ) {
			return Brownie_Core::error( 'invalid_input', __( 'Provide at least one SEO field to update.', 'brownie' ) );
		}

		return Brownie_Core::ok(
			array(
				'post_id'    => $post_id,
				'seo_plugin' => $plugin,
				'dry_run'    => ! empty( $context['dry_run'] ),
				'changes'    => $changes,
			)
		);
	}

	// Update alt text, title, and caption for 1 to 100 image attachments.
	public static function images_update( array $args, array $context ): array {
		$items   = $args['images'];
		$results = array();

		foreach ( $items as $item ) {
			$att_id = (int) $item['id'];
			$post   = get_post( $att_id );
			if ( ! $post || 'attachment' !== $post->post_type || 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
				$results[] = array(
					'id'      => $att_id,
					'error'   => 'not_found',
					'message' => __( 'Image attachment not found.', 'brownie' ),
					'changes' => array(),
				);
				continue;
			}
			if ( ! current_user_can( 'edit_post', $att_id ) ) {
				$results[] = array(
					'id'      => $att_id,
					'error'   => 'forbidden',
					'message' => __( 'You do not have permission to edit this image.', 'brownie' ),
					'changes' => array(),
				);
				continue;
			}

			$expected_old = isset( $item['expected_old'] ) && is_array( $item['expected_old'] ) ? $item['expected_old'] : array();
			$att_changes  = array();

			foreach ( array( 'alt', 'title', 'caption' ) as $field ) {
				if ( ! array_key_exists( $field, $item ) ) {
					continue;
				}
				$requested     = trim( (string) $item[ $field ] );
				$prepared      = Brownie_Adapters::prepare_attachment_value( $att_id, $field, $requested );
				$att_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'attachment',
						'object_id'    => $att_id,
						'field'        => $field,
						'new_value'    => $prepared,
						'requested'    => $requested,
						'has_expected' => array_key_exists( $field, $expected_old ),
						'expected_old' => (string) ( $expected_old[ $field ] ?? '' ),
						'reader'       => static function () use ( $att_id, $field ): string {
							return Brownie_Adapters::read_attachment_field( $att_id, $field );
						},
						'writer'       => static function ( string $val ) use ( $att_id, $field ): void {
							Brownie_Adapters::write_attachment_field( $att_id, $field, $val );
						},
					)
				);
			}

			$results[] = array(
				'id'      => $att_id,
				'changes' => $att_changes,
			);
		}

		return Brownie_Core::ok(
			array(
				'dry_run' => ! empty( $context['dry_run'] ),
				'results' => $results,
			)
		);
	}

	// Create a new Rank Math redirect while guarding against duplicates and loops.
	public static function redirect_create( array $args, array $context ): array {
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$source      = Brownie_Adapters::normalize_redirect_source( (string) $args['source'] );
		$destination = (string) $args['destination'];
		if ( '' === $source ) {
			return Brownie_Core::error( 'invalid_input', __( 'The source path is empty after cleaning. Send a path like "old-page/".', 'brownie' ) );
		}
		$type       = (int) ( $args['type'] ?? 301 );
		$comparison = (string) ( $args['comparison'] ?? 'exact' );

		if ( 'exact' === $comparison && Brownie_Adapters::has_exact_active_duplicate( $source ) ) {
			return Brownie_Core::error( 'duplicate_redirect', __( 'An active exact redirect already exists for this source.', 'brownie' ) );
		}

		if ( ! empty( $context['dry_run'] ) ) {
			$change_id = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'redirect',
					'object_id'   => 0,
					'field'       => 'status',
					'old_value'   => 'inactive',
					'new_value'   => 'active',
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'dry_run',
					'message'     => sprintf( 'Dry run create redirect %s -> %s (%d)', $source, $destination, $type ),
				)
			);
			return Brownie_Core::ok(
				array(
					'dry_run'     => true,
					'source'      => $source,
					'destination' => $destination,
					'type'        => $type,
					'comparison'  => $comparison,
					'change_id'   => $change_id,
				)
			);
		}

		$created = Brownie_Adapters::create_redirect( $source, $destination, $type, $comparison );
		if ( is_wp_error( $created ) ) {
			return Brownie_Core::error( $created->get_error_code(), $created->get_error_message() );
		}

		$redirect_id = (int) $created;
		$change_id   = Brownie_Core::insert_log(
			array(
				'job_id'      => $context['job_id'],
				'tool'        => $context['tool'],
				'object_type' => 'redirect',
				'object_id'   => $redirect_id,
				'field'       => 'status',
				'old_value'   => 'inactive',
				'new_value'   => 'active',
				'ai_name'     => $context['ai_name'],
				'user_id'     => $context['user_id'],
				'status'      => 'applied',
				'message'     => sprintf( '%s -> %s (%d)', $source, $destination, $type ),
			)
		);

		if ( '' !== $context['job_id'] ) {
			global $wpdb;
			$jobs_table = brownie_table_jobs();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
		}

		return Brownie_Core::ok(
			array(
				'id'          => $redirect_id,
				'source'      => $source,
				'destination' => $destination,
				'type'        => $type,
				'comparison'  => $comparison,
				'status'      => 'active',
				'change_id'   => $change_id,
			)
		);
	}

	// Switch an existing Rank Math redirect between active and inactive.
	public static function redirect_set_status( array $args, array $context ): array {
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$id     = (int) $args['id'];
		$status = (string) $args['status'];
		$row    = Brownie_Adapters::get_redirect( $id );
		if ( ! $row ) {
			return Brownie_Core::error( 'not_found', __( 'Redirect not found.', 'brownie' ) );
		}

		$change = Brownie_Core::apply_field_change(
			array(
				'context'      => $context,
				'object_type'  => 'redirect',
				'object_id'    => $id,
				'field'        => 'status',
				'new_value'    => $status,
				'has_expected' => false,
				'expected_old' => '',
				'reader'       => static function () use ( $id ): string {
					$r = Brownie_Adapters::get_redirect( $id );
					return $r ? (string) ( $r['status'] ?? '' ) : '';
				},
				'writer'       => static function ( string $val ) use ( $id ): void {
					Brownie_Adapters::set_redirect_status( $id, $val );
				},
			)
		);

		return Brownie_Core::ok(
			array(
				'id'      => $id,
				'dry_run' => ! empty( $context['dry_run'] ),
				'change'  => $change,
			)
		);
	}

	// Replace visible plain text in post content and Elementor text nodes with dry-run and count guards.
	public static function find_replace( array $args, array $context ): array {
		$find           = (string) $args['find'];
		$replace        = (string) ( $args['replace'] ?? '' );
		$case_sensitive = array_key_exists( 'case_sensitive', $args ) ? (bool) $args['case_sensitive'] : true;
		$max_posts      = min( 50, max( 1, (int) ( $args['max_posts'] ?? 20 ) ) );

		$find_len = function_exists( 'mb_strlen' ) ? mb_strlen( $find, 'UTF-8' ) : strlen( $find );
		if ( $find_len < 3 ) {
			return Brownie_Core::error( 'invalid_input', __( 'Search text ("find") must be at least 3 characters.', 'brownie' ) );
		}

		if ( preg_match( '/[<>]/', $replace ) && ! current_user_can( 'unfiltered_html' ) ) {
			return Brownie_Core::error( 'forbidden', __( 'The replacement contains < or >. Only users allowed to post unfiltered HTML can insert HTML.', 'brownie' ) );
		}

		$allowed_types = Brownie_Adapters::allowed_post_types();
		$post_types    = ! empty( $args['post_types'] ) && is_array( $args['post_types'] )
			? array_values( array_intersect( $args['post_types'], $allowed_types ) )
			: $allowed_types;
		if ( empty( $post_types ) ) {
			return Brownie_Core::error( 'wrong_post_type', __( 'No allowed post types selected.', 'brownie' ) );
		}

		$q_args = array(
			'post_type'      => $post_types,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $max_posts,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);
		if ( ! empty( $args['post_ids'] ) && is_array( $args['post_ids'] ) ) {
			$q_args['post__in'] = array_map( 'intval', $args['post_ids'] );
		}

		$query             = new WP_Query( $q_args );
		$scanned_posts     = count( $query->posts );
		$total_found_posts = (int) $query->found_posts;
		$scan_limited      = ( $total_found_posts > $scanned_posts );
		$scan_note         = $scan_limited
			? sprintf(
				/* translators: 1: scanned post count, 2: total matching post count */
				__( 'Only the first %1$d of %2$d posts (ordered by ID) were scanned. Pass post_ids or raise max_posts (up to 50) to cover more posts.', 'brownie' ),
				$scanned_posts,
				$total_found_posts
			)
			: '';

		$plans                = array();
		$total_matches        = 0;
		$planned_field_writes = 0;

		foreach ( $query->posts as $p ) {
			$pid = (int) $p->ID;
			if ( ! Brownie_Adapters::is_allowed_post_type( $p->post_type ) || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			$c_count  = 0;
			$new_cont = Brownie_Adapters::replace_in_plain_text( (string) $p->post_content, $find, $replace, $case_sensitive, $c_count );
			$snippets = $c_count > 0 ? Brownie_Adapters::extract_snippets( (string) $p->post_content, $find, $case_sensitive, 3 ) : array();

			$el_count = 0;
			$new_el   = '';
			$old_el   = '';
			if ( Brownie_Adapters::is_elementor_page( $pid ) ) {
				$old_el = (string) get_post_meta( $pid, '_elementor_data', true );
				if ( '' !== $old_el ) {
					$decoded = json_decode( $old_el, true );
					if ( is_array( $decoded ) ) {
						$el_snips = array();
						$walked   = Brownie_Adapters::walk_replace_strings( $decoded, $find, $replace, $case_sensitive, $el_count, $el_snips );
						if ( $el_count > 0 ) {
							$new_el = (string) wp_json_encode( $walked );
							if ( count( $snippets ) < 3 ) {
								$snippets = array_slice( array_merge( $snippets, $el_snips ), 0, 3 );
							}
						}
					}
				}
			}

			if ( $c_count > 0 || $el_count > 0 ) {
				$total_matches += ( $c_count + $el_count );
				if ( $c_count > 0 ) {
					++$planned_field_writes;
				}
				if ( $el_count > 0 ) {
					++$planned_field_writes;
				}
				$plans[] = array(
					'post'            => $p,
					'content_matches' => $c_count,
					'new_content'     => $new_cont,
					'el_matches'      => $el_count,
					'new_el'          => $new_el,
					'snippets'        => $snippets,
					'old_content'     => (string) $p->post_content,
					'old_el'          => $old_el,
				);
			}
			Brownie_Guard::touch_inflight();
		}

		if ( array_key_exists( 'expected_count', $args ) && (int) $args['expected_count'] !== $total_matches ) {
			$cid = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'post',
					'object_id'   => 0,
					'field'       => 'find_replace',
					'old_value'   => (string) $total_matches,
					'new_value'   => (string) (int) $args['expected_count'],
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'skipped_old_mismatch',
					'message'     => sprintf( 'Expected %d match(es), found %d.', (int) $args['expected_count'], $total_matches ),
				)
			);
			$mismatch_data = array(
				'dry_run'        => ! empty( $context['dry_run'] ),
				'skipped'        => true,
				'status'         => 'skipped_old_mismatch',
				'expected_count' => (int) $args['expected_count'],
				'actual_count'   => $total_matches,
				'change_id'      => $cid,
				'posts_scanned'  => $scanned_posts,
				'posts_found'    => $total_found_posts,
				'scan_limited'   => $scan_limited,
			);
			if ( $scan_limited ) {
				$mismatch_data['note'] = $scan_note;
			}
			return Brownie_Core::ok( $mismatch_data );
		}

		if ( empty( $context['dry_run'] ) && $planned_field_writes > 1 ) {
			$rate_check = Brownie_Core::check_rate_limit( $planned_field_writes );
			if ( is_wp_error( $rate_check ) ) {
				return Brownie_Core::error( 'rate_limited', $rate_check->get_error_message() );
			}
		}

		$results = array();
		foreach ( $plans as $plan ) {
			$p     = $plan['post'];
			$pid   = (int) $p->ID;
			$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );

			if ( ! empty( $context['dry_run'] ) ) {
				$results[] = array(
					'id'                => $pid,
					'title'             => $title,
					'content_matches'   => $plan['content_matches'],
					'elementor_matches' => $plan['el_matches'],
					'snippets'          => $plan['snippets'],
					'status'            => 'dry_run',
				);
				continue;
			}

			$field_changes = array();
			if ( $plan['content_matches'] > 0 ) {
				$new_c           = $plan['new_content'];
				$field_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $pid,
						'field'        => 'content',
						'new_value'    => $new_c,
						'has_expected' => true,
						'expected_old' => $plan['old_content'],
						'reader'       => static function () use ( $pid ): string {
							$post = get_post( $pid );
							return $post ? (string) $post->post_content : '';
						},
						'writer'       => static function ( string $val ) use ( $pid ): void {
							Brownie_Adapters::write_post_content( $pid, $val );
						},
					)
				);
			}
			if ( $plan['el_matches'] > 0 ) {
				$new_e           = $plan['new_el'];
				$field_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $pid,
						'field'        => 'elementor_data',
						'new_value'    => $new_e,
						'has_expected' => true,
						'expected_old' => $plan['old_el'],
						'reader'       => static function () use ( $pid ): string {
							return (string) get_post_meta( $pid, '_elementor_data', true );
						},
						'writer'       => static function ( string $val ) use ( $pid ): void {
							update_post_meta( $pid, '_elementor_data', wp_slash( $val ) );
							Brownie_Adapters::clear_elementor_post_css( $pid );
							clean_post_cache( $pid );
						},
					)
				);
			}

			$compact = array();
			foreach ( $field_changes as $fc ) {
				$compact[] = array(
					'field'     => $fc['field'],
					'status'    => $fc['status'],
					'change_id' => $fc['change_id'],
				);
			}
			$results[] = array(
				'id'                => $pid,
				'title'             => $title,
				'content_matches'   => $plan['content_matches'],
				'elementor_matches' => $plan['el_matches'],
				'changes'           => $compact,
			);
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'dry_run'       => ! empty( $context['dry_run'] ),
				'total_matches' => $total_matches,
				'posts_matched' => count( $plans ),
				'posts_scanned' => $scanned_posts,
				'posts_found'   => $total_found_posts,
				'scan_limited'  => $scan_limited,
				'note'          => $scan_note,
				'results'       => $results,
			)
		);
	}

	// Update stored business info option fields used by [brownie_info].
	public static function business_info_update( array $args, array $context ): array {
		$expected_old = isset( $args['expected_old'] ) && is_array( $args['expected_old'] ) ? $args['expected_old'] : array();
		$changes      = array();

		foreach ( Brownie_Adapters::business_fields() as $field ) {
			if ( array_key_exists( $field, $args ) && '' !== trim( (string) $args[ $field ] ) && '' === Brownie_Adapters::sanitize_business_field( $field, (string) $args[ $field ] ) ) {
				return Brownie_Core::error( 'invalid_input', sprintf( __( 'Field "%s" is not a valid value. Nothing was saved.', 'brownie' ), $field ) );
			}
		}

		foreach ( Brownie_Adapters::business_fields() as $field ) {
			if ( ! array_key_exists( $field, $args ) ) {
				continue;
			}
			$requested = trim( (string) $args[ $field ] );
			$clean     = Brownie_Adapters::sanitize_business_field( $field, (string) $args[ $field ] );
			$changes[] = Brownie_Core::apply_field_change(
				array(
					'context'      => $context,
					'object_type'  => 'option',
					'object_id'    => 0,
					'field'        => $field,
					'new_value'    => $clean,
					'requested'    => $requested,
					'has_expected' => array_key_exists( $field, $expected_old ),
					'expected_old' => (string) ( $expected_old[ $field ] ?? '' ),
					'reader'       => static function () use ( $field ): string {
						return Brownie_Adapters::get_business_field( $field );
					},
					'writer'       => static function ( string $val ) use ( $field ): void {
						Brownie_Adapters::set_business_field( $field, $val );
					},
				)
			);
		}

		if ( empty( $changes ) ) {
			return Brownie_Core::error( 'invalid_input', __( 'Provide at least one business info field to update.', 'brownie' ) );
		}

		return Brownie_Core::ok(
			array(
				'dry_run' => ! empty( $context['dry_run'] ),
				'changes' => $changes,
			)
		);
	}

	// Purge detected page/builder caches when confirm is true.
	public static function cache_clear( array $args, array $context ): array {
		if ( empty( $args['confirm'] ) && empty( $context['dry_run'] ) ) {
			return Brownie_Core::error( 'confirm_required', __( 'Set confirm to true to clear caches.', 'brownie' ) );
		}

		$detected = Brownie_Adapters::detect_caches();
		$req      = isset( $args['targets'] ) && is_array( $args['targets'] ) ? $args['targets'] : array( 'all-detected' );
		$targets  = in_array( 'all-detected', $req, true )
			? $detected
			: array_values( array_intersect( $req, $detected ) );

		if ( ! empty( $context['dry_run'] ) ) {
			return Brownie_Core::ok(
				array(
					'dry_run'  => true,
					'detected' => $detected,
					'targets'  => $targets,
				)
			);
		}

		$cleared = array();
		foreach ( $targets as $target ) {
			$ok        = Brownie_Adapters::clear_cache_target( $target );
			$change_id = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'cache',
					'object_id'   => 0,
					'field'       => $target,
					'old_value'   => '',
					'new_value'   => $ok ? 'cleared' : 'failed',
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => $ok ? 'applied' : 'failed',
					'message'     => __( 'cannot be undone (nothing to restore)', 'brownie' ),
				)
			);
			if ( $ok && '' !== $context['job_id'] ) {
				global $wpdb;
				$jobs_table = brownie_table_jobs();
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
			}
			$cleared[] = array(
				'target'    => $target,
				'status'    => $ok ? 'applied' : 'failed',
				'change_id' => $change_id,
			);
		}

		return Brownie_Core::ok(
			array(
				'dry_run'  => false,
				'detected' => $detected,
				'cleared'  => $cleared,
			)
		);
	}

	// Undo a single change by log ID.
	public static function undo_change( array $args, array $context ): array {
		return Brownie_Core::undo_change( (int) $args['change_id'], $context['ai_name'], (int) $context['user_id'] );
	}

	// Undo an entire job in reverse chronological order.
	public static function undo_job( array $args, array $context ): array {
		return Brownie_Core::undo_job( (string) $args['job_id'], $context['ai_name'], (int) $context['user_id'] );
	}
}

