<?php
// Brownie for WordPress: Admin — SEO, images, redirects screens.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 11B: ADMIN — SEO, IMAGES, REDIRECTS SCREENS ===================== */

class Brownie_Admin_Screens_B {

	// Render the SEO & Health -> SEO tab with preview-first batch editing.
	public static function render_seo_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$allowed_types = Brownie_Adapters::allowed_post_types();
		$raw_pt        = isset( $_REQUEST['post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : 'page';
		$post_type     = in_array( $raw_pt, $allowed_types, true ) ? $raw_pt : ( $allowed_types[0] ?? 'page' );
		$only_issues   = ! empty( $_REQUEST['only_issues'] );
		$paged         = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;

		$save_summary = null;
		$heading_res  = null;

		if ( isset( $_POST['brownie_seo_submit'] ) ) {
			check_admin_referer( 'brownie_seo_save' );
			$mode    = sanitize_key( wp_unslash( $_POST['brownie_seo_submit'] ) );
			$dry_run = ( 'preview' === $mode );
			$rows    = isset( $_POST['seo'] ) && is_array( $_POST['seo'] ) ? wp_unslash( $_POST['seo'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();

			$changed_calls = array();
			foreach ( $rows as $pid => $fields ) {
				$pid = (int) $pid;
				if ( $pid <= 0 || ! is_array( $fields ) ) {
					continue;
				}
				$old_row = isset( $olds[ $pid ] ) && is_array( $olds[ $pid ] ) ? $olds[ $pid ] : array();
				$args    = array( 'post_id' => $pid );
				$exp     = array();
				$dirty   = false;
				foreach ( array( 'title', 'description', 'focus_keyword', 'robots', 'social_image' ) as $f ) {
					$nv = isset( $fields[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $fields[ $f ] ) : '';
					$ov = isset( $old_row[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $old_row[ $f ] ) : '';
					if ( $nv !== $ov ) {
						$args[ $f ] = $nv;
						$exp[ $f ]  = $ov;
						$dirty      = true;
					}
				}
				if ( $dirty ) {
					$args['expected_old'] = $exp;
					$changed_calls[]      = $args;
				}
			}

			if ( empty( $changed_calls ) ) {
				Brownie_Admin::set_notice( __( 'No SEO fields were modified.', 'brownie' ) );
			} elseif ( $dry_run ) {
				$preview_rows = array();
				foreach ( $changed_calls as $call_args ) {
					$res = Brownie_Core::run_tool( 'seo-update', $call_args, Brownie_Admin::manual_context( true ) );
					if ( ! empty( $res['ok'] ) && ! empty( $res['data']['changes'] ) ) {
						foreach ( $res['data']['changes'] as $c ) {
							$c['target_id'] = $call_args['post_id'];
							$preview_rows[] = $c;
						}
					} else {
						$preview_rows[] = array(
							'target_id' => $call_args['post_id'],
							'field'     => 'error',
							'old'       => '',
							'new'       => $res['error']['message'] ?? '',
							'status'    => 'error',
						);
					}
				}
				$apply_hidden = array();
				foreach ( $changed_calls as $call_args ) {
					foreach ( $call_args as $f => $v ) {
						if ( 'post_id' === $f || 'expected_old' === $f ) {
							continue;
						}
						$apply_hidden['seo'][ $call_args['post_id'] ][ $f ]          = $v;
						$apply_hidden['expected_old'][ $call_args['post_id'] ][ $f ] = $call_args['expected_old'][ $f ] ?? '';
					}
				}
				$save_summary = array(
					'dry_run'      => true,
					'changes'      => $preview_rows,
					'apply_hidden' => $apply_hidden,
					'apply_count'  => count( $changed_calls ),
				);
			} else {
				$job_res = Brownie_Core::run_tool( 'job-start', array( 'label' => 'Manual SEO edit' ), Brownie_Admin::manual_context() );
				if ( empty( $job_res['ok'] ) ) {
					Brownie_Admin::set_notice( $job_res['error']['message'] ?? __( 'Failed to start job.', 'brownie' ) );
				} else {
					$job_id       = (string) $job_res['data']['job_id'];
					$applied_rows = array();
					foreach ( $changed_calls as $call_args ) {
						$res = Brownie_Core::run_tool( 'seo-update', $call_args, Brownie_Admin::manual_context( false, $job_id ) );
						if ( ! empty( $res['ok'] ) && ! empty( $res['data']['changes'] ) ) {
							foreach ( $res['data']['changes'] as $c ) {
								$c['target_id'] = $call_args['post_id'];
								$applied_rows[] = $c;
							}
						} else {
							$applied_rows[] = array(
								'target_id' => $call_args['post_id'],
								'field'     => 'error',
								'old'       => '',
								'new'       => $res['error']['message'] ?? '',
								'status'    => 'error',
							);
						}
					}
					$fin          = Brownie_Core::run_tool( 'job-finish', array( 'job_id' => $job_id ), Brownie_Admin::manual_context() );
					$save_summary = array(
						'dry_run'  => false,
						'job_id'   => $job_id,
						'changes'  => $applied_rows,
						'watchdog' => $fin['data']['watchdog'] ?? null,
					);
				}
			}
		}

		if ( isset( $_POST['brownie_heading_check'] ) ) {
			check_admin_referer( 'brownie_heading_check' );
			$heading_res = Brownie_Core::run_tool(
				'heading-check',
				array(
					'post_type' => $post_type,
					'page'      => $paged,
					'per_page'  => 20,
				),
				Brownie_Admin::manual_context()
			);
		}

		$list_res    = Brownie_Core::run_tool(
			'seo-list',
			array(
				'post_type'   => $post_type,
				'page'        => $paged,
				'per_page'    => 25,
				'only_issues' => $only_issues,
			),
			Brownie_Admin::manual_context()
		);
		$items       = ! empty( $list_res['ok'] ) ? ( $list_res['data']['items'] ?? array() ) : array();
		$total_pages = ! empty( $list_res['ok'] ) ? (int) ( $list_res['data']['total_pages'] ?? 1 ) : 1;
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="brownie-seo" />
				<input type="hidden" name="tab" value="seo" />
				<label><?php esc_html_e( 'Content type:', 'brownie' ); ?>
					<select name="post_type">
						<?php foreach ( $allowed_types as $pt ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>" <?php selected( $post_type, $pt ); ?>><?php echo esc_html( $pt ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<input type="checkbox" name="only_issues" value="1" <?php checked( $only_issues ); ?> />
					<?php esc_html_e( 'Only issues', 'brownie' ); ?>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
			</form>

			<form method="post" style="margin-bottom:10px;">
				<?php wp_nonce_field( 'brownie_heading_check' ); ?>
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />
				<button type="submit" name="brownie_heading_check" value="1" class="button button-secondary"><?php esc_html_e( 'Run Heading Check (H1)', 'brownie' ); ?></button>
			</form>

			<?php if ( null !== $heading_res ) : ?>
				<?php Brownie_Admin::render_result_box( $heading_res, __( 'Heading Check Results', 'brownie' ) ); ?>
			<?php endif; ?>

			<?php if ( is_array( $save_summary ) ) : ?>
				<div class="brownie-box">
					<h3 style="margin-top:0;">
						<?php echo $save_summary['dry_run'] ? esc_html__( 'SEO Preview', 'brownie' ) : esc_html__( 'SEO Changes Saved', 'brownie' ); ?>
					</h3>
					<?php if ( ! empty( $save_summary['job_id'] ) ) : ?>
						<p><strong><?php esc_html_e( 'Job:', 'brownie' ); ?></strong> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $save_summary['job_id'] ) ) ); ?>"><code><?php echo esc_html( $save_summary['job_id'] ); ?></code></a></p>
					<?php endif; ?>
					<?php Brownie_Admin::render_changes_table( $save_summary['changes'] ); ?>
					<?php if ( ! empty( $save_summary['watchdog'] ) ) : ?>
						<?php Brownie_Admin::render_watchdog_box( $save_summary['watchdog'] ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $save_summary['apply_hidden'] ) ) : ?>
						<?php
						$n_pages = (int) $save_summary['apply_count'];
						echo Brownie_Admin::apply_now_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'brownie_seo_save',
							'brownie_seo_submit',
							$save_summary['apply_hidden'],
							sprintf( /* translators: %d: number of pages */ _n( 'Apply these changes on %d page exactly as previewed. Later edits in the table below are not included.', 'Apply these changes on %d pages exactly as previewed. Later edits in the table below are not included.', $n_pages, 'brownie' ), $n_pages ),
							$n_pages > 1 ? sprintf( __( 'Save SEO changes on %d pages?', 'brownie' ), $n_pages ) : ''
						);
						?>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<form method="post" id="brownie-seo-form">
				<?php wp_nonce_field( 'brownie_seo_save' ); ?>
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<input type="hidden" name="only_issues" value="<?php echo $only_issues ? '1' : '0'; ?>" />
				<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />

				<p>
					<button type="submit" name="brownie_seo_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview changes', 'brownie' ); ?></button>
				</p>

				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:18%;"><?php esc_html_e( 'Page', 'brownie' ); ?></th>
							<th style="width:22%;"><?php esc_html_e( 'SEO Title (<=60)', 'brownie' ); ?></th>
							<th style="width:28%;"><?php esc_html_e( 'Meta Description (<=160)', 'brownie' ); ?></th>
							<th style="width:14%;"><?php esc_html_e( 'Focus Keyword', 'brownie' ); ?></th>
							<th style="width:10%;"><?php esc_html_e( 'Robots', 'brownie' ); ?></th>
							<th style="width:8%;"><?php esc_html_e( 'Issues', 'brownie' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No items found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<?php $pid = (int) $item['id']; ?>
							<tr data-brownie-row="<?php echo esc_attr( (string) $pid ); ?>">
								<td>
									<strong><?php echo esc_html( $item['title'] ); ?></strong><br />
									<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'brownie' ); ?></a> |
									<a href="<?php echo esc_url( (string) get_edit_post_link( $pid ) ); ?>"><?php esc_html_e( 'Edit', 'brownie' ); ?></a>
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][title]" value="<?php echo esc_attr( $item['seo_title'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][description]" value="<?php echo esc_attr( $item['description'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][focus_keyword]" value="<?php echo esc_attr( $item['focus_keyword'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][robots]" value="<?php echo esc_attr( $item['robots'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][social_image]" value="<?php echo esc_attr( $item['social_image'] ); ?>" />
									<input type="hidden" name="seo[<?php echo esc_attr( (string) $pid ); ?>][social_image]" value="<?php echo esc_attr( $item['social_image'] ); ?>" />
								</td>
								<td>
									<input type="text" class="widefat brownie-seo-input" data-limit="60" data-orig="<?php echo esc_attr( $item['seo_title'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][title]" value="<?php echo esc_attr( $item['seo_title'] ); ?>" />
									<div class="brownie-counter"></div>
								</td>
								<td>
									<textarea class="widefat brownie-seo-input" rows="2" data-limit="160" data-orig="<?php echo esc_attr( $item['description'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][description]"><?php echo esc_textarea( $item['description'] ); ?></textarea>
									<div class="brownie-counter"></div>
								</td>
								<td>
									<input type="text" class="widefat brownie-seo-input" data-orig="<?php echo esc_attr( $item['focus_keyword'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][focus_keyword]" value="<?php echo esc_attr( $item['focus_keyword'] ); ?>" />
								</td>
								<td>
									<select class="brownie-seo-input" data-orig="<?php echo esc_attr( $item['robots'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][robots]">
										<option value="default" <?php selected( $item['robots'], 'default' ); ?>>default</option>
										<option value="index" <?php selected( $item['robots'], 'index' ); ?>>index</option>
										<option value="noindex" <?php selected( $item['robots'], 'noindex' ); ?>>noindex</option>
									</select>
								</td>
								<td>
									<?php echo ! empty( $item['issues'] ) ? esc_html( implode( ', ', $item['issues'] ) ) : '<span class="brownie-badge brownie-badge-ok">OK</span>'; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</form>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $total_pages ) ) ); ?>
				</div></div>
			<?php endif; ?>

			<script>
			(function(){
				// Refreshes the character counter next to an SEO field and colours it by length.
				function updateCounter(el){
					var limit = parseInt(el.getAttribute('data-limit') || '0', 10);
					if (!limit) return;
					var box = el.parentElement.querySelector('.brownie-counter');
					if (!box) return;
					var len = el.value.length;
					box.textContent = len + ' / ' + limit;
					box.className = 'brownie-counter ' + (len > limit ? 'brownie-cnt-bad' : (len > limit - 10 ? 'brownie-cnt-warn' : 'brownie-cnt-ok'));
				}
				document.querySelectorAll('.brownie-seo-input').forEach(function(el){
					updateCounter(el);
					el.addEventListener('input', function(){ updateCounter(el); });
				});
			})();
			</script>
		</div>
		<?php
	}

	// Render the SEO & Health -> Images tab with multiline EOL normalization.
	public static function render_images_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$missing_alt = ! empty( $_REQUEST['missing_alt'] );
		$search      = isset( $_REQUEST['search'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['search'] ) ) : '';
		$paged       = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;

		$save_summary = null;
		$extra_res    = null;
		$extra_title  = '';

		if ( isset( $_POST['brownie_img_submit'] ) ) {
			check_admin_referer( 'brownie_images_save' );
			$mode    = sanitize_key( wp_unslash( $_POST['brownie_img_submit'] ) );
			$dry_run = ( 'preview' === $mode );
			$rows    = isset( $_POST['img'] ) && is_array( $_POST['img'] ) ? wp_unslash( $_POST['img'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();

			$changed_items = array();
			foreach ( $rows as $att_id => $fields ) {
				$att_id = (int) $att_id;
				if ( $att_id <= 0 || ! is_array( $fields ) ) {
					continue;
				}
				$old_row = isset( $olds[ $att_id ] ) && is_array( $olds[ $att_id ] ) ? $olds[ $att_id ] : array();
				$entry   = array( 'id' => $att_id );
				$exp     = array();
				$dirty   = false;
				foreach ( array( 'alt', 'title', 'caption' ) as $f ) {
					$nv = isset( $fields[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $fields[ $f ] ) : '';
					$ov = isset( $old_row[ $f ] ) ? Brownie_Adapters::normalize_eol( (string) $old_row[ $f ] ) : '';
					if ( $nv !== $ov ) {
						$entry[ $f ] = $nv;
						$exp[ $f ]   = $ov;
						$dirty       = true;
					}
				}
				if ( $dirty ) {
					$entry['expected_old'] = $exp;
					$changed_items[]       = $entry;
				}
			}

			if ( empty( $changed_items ) ) {
				Brownie_Admin::set_notice( __( 'No image fields were modified.', 'brownie' ) );
			} else {
				$chunks = array_chunk( $changed_items, 20 );
				if ( $dry_run ) {
					$flat = array();
					foreach ( $chunks as $chunk ) {
						$res = Brownie_Core::run_tool( 'images-update', array( 'images' => $chunk ), Brownie_Admin::manual_context( true ) );
						if ( ! empty( $res['ok'] ) && ! empty( $res['data']['results'] ) ) {
							foreach ( $res['data']['results'] as $r ) {
								foreach ( (array) ( $r['changes'] ?? array() ) as $c ) {
									$c['target_id'] = $r['id'] ?? '';
									$flat[]         = $c;
								}
							}
						}
					}
					$apply_hidden = array();
					foreach ( $changed_items as $entry ) {
						foreach ( $entry as $f => $v ) {
							if ( 'id' === $f || 'expected_old' === $f ) {
								continue;
							}
							$apply_hidden['img'][ $entry['id'] ][ $f ]          = $v;
							$apply_hidden['expected_old'][ $entry['id'] ][ $f ] = $entry['expected_old'][ $f ] ?? '';
						}
					}
					$save_summary = array(
						'dry_run'      => true,
						'changes'      => $flat,
						'apply_hidden' => $apply_hidden,
						'apply_count'  => count( $changed_items ),
					);
				} else {
					$job_res = Brownie_Core::run_tool( 'job-start', array( 'label' => 'Manual image edit' ), Brownie_Admin::manual_context() );
					if ( ! empty( $job_res['ok'] ) ) {
						$job_id = (string) $job_res['data']['job_id'];
						$flat   = array();
						foreach ( $chunks as $chunk ) {
							$res = Brownie_Core::run_tool( 'images-update', array( 'images' => $chunk ), Brownie_Admin::manual_context( false, $job_id ) );
							if ( ! empty( $res['ok'] ) && ! empty( $res['data']['results'] ) ) {
								foreach ( $res['data']['results'] as $r ) {
									foreach ( (array) ( $r['changes'] ?? array() ) as $c ) {
										$c['target_id'] = $r['id'] ?? '';
										$flat[]         = $c;
									}
								}
							}
						}
						$fin          = Brownie_Core::run_tool( 'job-finish', array( 'job_id' => $job_id ), Brownie_Admin::manual_context() );
						$save_summary = array(
							'dry_run'  => false,
							'job_id'   => $job_id,
							'changes'  => $flat,
							'watchdog' => $fin['data']['watchdog'] ?? null,
						);
					}
				}
			}
		}

		if ( isset( $_POST['brownie_img_check'] ) ) {
			check_admin_referer( 'brownie_images_check' );
			$which = sanitize_key( wp_unslash( $_POST['brownie_img_check'] ) );
			if ( 'oversized' === $which ) {
				$extra_title = __( 'Oversized Images', 'brownie' );
				$extra_res   = Brownie_Core::run_tool( 'oversized-images', array(), Brownie_Admin::manual_context() );
			} elseif ( 'unused' === $which ) {
				$extra_title = __( 'Probably Unused Images', 'brownie' );
				$extra_res   = Brownie_Core::run_tool( 'unused-images', array(), Brownie_Admin::manual_context() );
			}
		}

		$list_res    = Brownie_Core::run_tool(
			'images-list',
			array(
				'missing_alt' => $missing_alt,
				'search'      => $search,
				'page'        => $paged,
				'per_page'    => 25,
			),
			Brownie_Admin::manual_context()
		);
		$items       = ! empty( $list_res['ok'] ) ? ( $list_res['data']['items'] ?? array() ) : array();
		$total_pages = ! empty( $list_res['ok'] ) ? (int) ( $list_res['data']['total_pages'] ?? 1 ) : 1;
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="brownie-seo" />
				<input type="hidden" name="tab" value="images" />
				<input type="text" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search images...', 'brownie' ); ?>" />
				<label>
					<input type="checkbox" name="missing_alt" value="1" <?php checked( $missing_alt ); ?> />
					<?php esc_html_e( 'Missing alt text only', 'brownie' ); ?>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
			</form>

			<form method="post" style="margin-bottom:12px;">
				<?php wp_nonce_field( 'brownie_images_check' ); ?>
				<button type="submit" name="brownie_img_check" value="oversized" class="button button-secondary"><?php esc_html_e( 'Find oversized images', 'brownie' ); ?></button>
				<button type="submit" name="brownie_img_check" value="unused" class="button button-secondary"><?php esc_html_e( 'Find unused images', 'brownie' ); ?></button>
			</form>

			<?php if ( null !== $extra_res ) : ?>
				<?php Brownie_Admin::render_result_box( $extra_res, $extra_title ); ?>
			<?php endif; ?>

			<?php if ( is_array( $save_summary ) ) : ?>
				<div class="brownie-box">
					<h3 style="margin-top:0;"><?php echo $save_summary['dry_run'] ? esc_html__( 'Image Changes Preview', 'brownie' ) : esc_html__( 'Image Changes Saved', 'brownie' ); ?></h3>
					<?php if ( ! empty( $save_summary['job_id'] ) ) : ?>
						<p><strong><?php esc_html_e( 'Job:', 'brownie' ); ?></strong> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $save_summary['job_id'] ) ) ); ?>"><code><?php echo esc_html( $save_summary['job_id'] ); ?></code></a></p>
					<?php endif; ?>
					<?php Brownie_Admin::render_changes_table( $save_summary['changes'] ); ?>
					<?php if ( ! empty( $save_summary['watchdog'] ) ) : ?>
						<?php Brownie_Admin::render_watchdog_box( $save_summary['watchdog'] ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $save_summary['apply_hidden'] ) ) : ?>
						<?php
						$n_imgs = (int) $save_summary['apply_count'];
						echo Brownie_Admin::apply_now_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'brownie_images_save',
							'brownie_img_submit',
							$save_summary['apply_hidden'],
							sprintf( /* translators: %d: number of images */ _n( 'Apply these changes on %d image exactly as previewed. Later edits in the table below are not included.', 'Apply these changes on %d images exactly as previewed. Later edits in the table below are not included.', $n_imgs, 'brownie' ), $n_imgs ),
							$n_imgs > 1 ? sprintf( __( 'Save changes for %d images?', 'brownie' ), $n_imgs ) : ''
						);
						?>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'brownie_images_save' ); ?>
				<p>
					<button type="submit" name="brownie_img_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview changes', 'brownie' ); ?></button>
				</p>

				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:90px;"><?php esc_html_e( 'Image', 'brownie' ); ?></th>
							<th style="width:18%;"><?php esc_html_e( 'File', 'brownie' ); ?></th>
							<th style="width:24%;"><?php esc_html_e( 'Alt Text', 'brownie' ); ?></th>
							<th style="width:22%;"><?php esc_html_e( 'Title', 'brownie' ); ?></th>
							<th><?php esc_html_e( 'Caption', 'brownie' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No images found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $img ) : ?>
							<?php
							$aid   = (int) $img['id'];
							$thumb = wp_get_attachment_image_url( $aid, 'thumbnail' );
							?>
							<tr data-brownie-img-row="<?php echo esc_attr( (string) $aid ); ?>">
								<td>
									<?php if ( $thumb ) : ?>
										<img src="<?php echo esc_url( $thumb ); ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:3px;" />
									<?php endif; ?>
								</td>
								<td>
									<strong>#<?php echo esc_html( (string) $aid ); ?></strong> <?php echo esc_html( $img['file_name'] ); ?><br />
									<?php if ( ! empty( $img['parent_title'] ) ) : ?>
										<span class="description"><?php echo esc_html( $img['parent_title'] ); ?></span>
									<?php endif; ?>
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][alt]" value="<?php echo esc_attr( $img['alt'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][title]" value="<?php echo esc_attr( $img['title'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][caption]" value="<?php echo esc_attr( $img['caption'] ); ?>" />
								</td>
								<td><input type="text" class="widefat brownie-img-input" data-orig="<?php echo esc_attr( $img['alt'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][alt]" value="<?php echo esc_attr( $img['alt'] ); ?>" /></td>
								<td><input type="text" class="widefat brownie-img-input" data-orig="<?php echo esc_attr( $img['title'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][title]" value="<?php echo esc_attr( $img['title'] ); ?>" /></td>
								<td><textarea class="widefat brownie-img-input" rows="2" data-orig="<?php echo esc_attr( $img['caption'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][caption]"><?php echo esc_textarea( $img['caption'] ); ?></textarea></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</form>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $total_pages ) ) ); ?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	// Render the SEO & Health -> Redirects & 404s tab with pagination for both tables.
	public static function render_redirects_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$status_filter      = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : 'all';
		$paged              = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;
		$nf_paged           = isset( $_REQUEST['nf_paged'] ) ? max( 1, (int) $_REQUEST['nf_paged'] ) : 1;
		$action_res         = null;
		$redir_preview_args = array();

		if ( isset( $_POST['brownie_redir_create'] ) ) {
			check_admin_referer( 'brownie_redir_create' );
			$dry_run    = ( 'preview' === sanitize_key( wp_unslash( $_POST['brownie_redir_create'] ) ) );
			$args       = array(
				'source'      => isset( $_POST['source'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_POST['source'] ) ) : '',
				'destination' => isset( $_POST['destination'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_POST['destination'] ) ) : '',
				'type'        => isset( $_POST['type'] ) ? (int) $_POST['type'] : 301,
				'comparison'  => isset( $_POST['comparison'] ) ? sanitize_key( wp_unslash( $_POST['comparison'] ) ) : 'exact',
			);
			$action_res = Brownie_Core::run_tool( 'redirect-create', $args, Brownie_Admin::manual_context( $dry_run ) );
			if ( $dry_run ) {
				$redir_preview_args = $args;
			}
		} elseif ( isset( $_POST['brownie_redir_toggle'] ) && isset( $_POST['redirect_id'] ) && isset( $_POST['new_status'] ) ) {
			$rid = (int) $_POST['redirect_id'];
			check_admin_referer( 'brownie_redir_toggle_' . $rid );
			$ns         = sanitize_key( wp_unslash( $_POST['new_status'] ) );
			$action_res = Brownie_Core::run_tool(
				'redirect-set-status',
				array(
					'id'     => $rid,
					'status' => $ns,
				),
				Brownie_Admin::manual_context()
			);
		}

		$list_res    = Brownie_Core::run_tool(
			'redirects-list',
			array(
				'status'   => in_array( $status_filter, array( 'all', 'active', 'inactive' ), true ) ? $status_filter : 'all',
				'page'     => $paged,
				'per_page' => 25,
			),
			Brownie_Admin::manual_context()
		);
		$nf_res      = Brownie_Core::run_tool( 'not-found-list', array( 'page' => $nf_paged, 'per_page' => 25 ), Brownie_Admin::manual_context() );
		$redir_pages = ! empty( $list_res['ok'] ) ? (int) ( $list_res['data']['total_pages'] ?? 1 ) : 1;
		$nf_pages    = ! empty( $nf_res['ok'] ) ? (int) ( $nf_res['data']['total_pages'] ?? 1 ) : 1;
		?>
		<div class="brownie-tab-body">
			<?php if ( null !== $action_res ) : ?>
				<?php
				$redir_apply = '';
				if ( ! empty( $redir_preview_args ) && ! empty( $action_res['ok'] ) ) {
					$redir_apply = Brownie_Admin::apply_now_form( 'brownie_redir_create', 'brownie_redir_create', $redir_preview_args, __( 'Apply this redirect exactly as previewed.', 'brownie' ) );
				}
				Brownie_Admin::render_result_box( $action_res, __( 'Redirect Action Result', 'brownie' ), $redir_apply );
				?>
			<?php endif; ?>

			<div class="brownie-box" id="brownie-add-redirect-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Add Redirect', 'brownie' ); ?></h3>
				<form method="post">
					<?php wp_nonce_field( 'brownie_redir_create' ); ?>
					<table class="form-table">
						<tr>
							<th><label for="br_source"><?php esc_html_e( 'Source URL / Path', 'brownie' ); ?></label></th>
							<td><input type="text" id="br_source" name="source" class="regular-text" required placeholder="old-page/" /></td>
						</tr>
						<tr>
							<th><label for="br_dest"><?php esc_html_e( 'Destination URL / Path', 'brownie' ); ?></label></th>
							<td><input type="text" id="br_dest" name="destination" class="regular-text" required placeholder="/new-page/" /></td>
						</tr>
						<tr>
							<th><label for="br_type"><?php esc_html_e( 'HTTP Type', 'brownie' ); ?></label></th>
							<td>
								<select id="br_type" name="type">
									<option value="301">301</option>
									<option value="302">302</option>
									<option value="307">307</option>
								</select>
								<select name="comparison">
									<option value="exact">exact</option>
									<option value="contains">contains</option>
									<option value="start">start</option>
									<option value="end">end</option>
								</select>
							</td>
						</tr>
					</table>
					<p>
						<button type="submit" name="brownie_redir_create" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					</p>
				</form>
			</div>

			<h3><?php esc_html_e( 'Configured Redirects', 'brownie' ); ?></h3>
			<?php if ( empty( $list_res['ok'] ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $list_res['error']['message'] ?? '' ); ?></p></div>
			<?php else : ?>
				<form method="get" style="margin-bottom:10px;">
					<input type="hidden" name="page" value="brownie-seo" />
					<input type="hidden" name="tab" value="redirects" />
					<select name="status" onchange="this.form.submit()">
						<option value="all" <?php selected( $status_filter, 'all' ); ?>><?php esc_html_e( 'All', 'brownie' ); ?></option>
						<option value="active" <?php selected( $status_filter, 'active' ); ?>><?php esc_html_e( 'Active', 'brownie' ); ?></option>
						<option value="inactive" <?php selected( $status_filter, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'brownie' ); ?></option>
					</select>
				</form>
				<table class="widefat striped">
					<thead><tr><th>ID</th><th><?php esc_html_e( 'Source(s)', 'brownie' ); ?></th><th><?php esc_html_e( 'Destination', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Hits', 'brownie' ); ?></th><th><?php esc_html_e( 'Status', 'brownie' ); ?></th><th><?php esc_html_e( 'Toggle', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $list_res['data']['items'] ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No redirects found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $list_res['data']['items'] as $r ) : ?>
							<?php
							$rid     = (int) $r['id'];
							$is_act  = ( 'active' === $r['status'] );
							$next_st = $is_act ? 'inactive' : 'active';
							$srcs    = array();
							foreach ( (array) $r['sources'] as $s ) {
								if ( is_array( $s ) && isset( $s['pattern'] ) ) {
									$srcs[] = $s['pattern'] . ' (' . ( $s['comparison'] ?? 'exact' ) . ')';
								}
							}
							?>
							<tr>
								<td><?php echo esc_html( (string) $rid ); ?></td>
								<td><code><?php echo esc_html( implode( ', ', $srcs ) ); ?></code></td>
								<td><code><?php echo esc_html( $r['destination'] ); ?></code></td>
								<td><?php echo esc_html( (string) $r['type'] ); ?></td>
								<td><?php echo esc_html( (string) $r['hits'] ); ?></td>
								<td><span class="brownie-badge <?php echo $is_act ? 'brownie-badge-ok' : 'brownie-badge-paused'; ?>"><?php echo esc_html( $r['status'] ); ?></span></td>
								<td>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'brownie_redir_toggle_' . $rid ); ?>
										<input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $rid ); ?>" />
										<input type="hidden" name="new_status" value="<?php echo esc_attr( $next_st ); ?>" />
										<button type="submit" name="brownie_redir_toggle" value="1" class="button button-small">
											<?php echo $is_act ? esc_html__( 'Switch off', 'brownie' ) : esc_html__( 'Switch on', 'brownie' ); ?>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<?php if ( $redir_pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $redir_pages ) ) ); ?>
					</div></div>
				<?php endif; ?>
			<?php endif; ?>

			<h3 style="margin-top:24px;"><?php esc_html_e( '404 Not Found Log', 'brownie' ); ?>
				<?php if ( ! empty( $nf_res['data']['source'] ) ) : ?>
					<small style="font-weight:normal;">(<?php echo esc_html( $nf_res['data']['source'] ); ?>)</small>
				<?php endif; ?>
			</h3>
			<?php if ( ! empty( $nf_res['data']['hint'] ) ) : ?>
				<p class="description"><?php echo esc_html( $nf_res['data']['hint'] ); ?></p>
			<?php endif; ?>
			<?php $nf_items = ! empty( $nf_res['ok'] ) ? ( $nf_res['data']['items'] ?? array() ) : array(); ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'URI', 'brownie' ); ?></th><th><?php esc_html_e( 'Hits', 'brownie' ); ?></th><th><?php esc_html_e( 'Last Seen', 'brownie' ); ?></th><th><?php esc_html_e( 'Referer', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead>
				<tbody>
				<?php if ( empty( $nf_items ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No 404 entries logged.', 'brownie' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $nf_items as $nf ) : ?>
						<tr>
							<td><code><?php echo esc_html( $nf['uri'] ); ?></code></td>
							<td><?php echo esc_html( (string) $nf['hits'] ); ?></td>
							<td><?php echo brownie_time( (string) $nf['last_seen'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( Brownie_Admin::short( (string) $nf['referer'], 80 ) ); ?></td>
							<td>
								<button type="button" class="button button-small" onclick="browniePrefillRedirect(<?php echo esc_attr( wp_json_encode( (string) $nf['uri'] ) ); ?>)">
									<?php esc_html_e( 'Create redirect', 'brownie' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php if ( $nf_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'nf_paged', '%#%' ), 'format' => '', 'current' => $nf_paged, 'total' => $nf_pages ) ) ); ?>
				</div></div>
			<?php endif; ?>

			<script>
			// Copies a clicked URL into the redirect source field and scrolls to the form.
			function browniePrefillRedirect(uri){
				var inp = document.getElementById('br_source');
				if (inp) {
					inp.value = uri;
					inp.focus();
					document.getElementById('brownie-add-redirect-box').scrollIntoView({behavior:'smooth'});
				}
			}
			</script>
		</div>
		<?php
	}
}

