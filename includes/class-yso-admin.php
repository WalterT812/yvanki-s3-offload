<?php
/**
 * Admin class
 *
 * @package Yvanki_S3_Offload
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yvanki_S3_Admin class
 */
class Yvanki_S3_Admin {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_notices', array( $this, 'display_notices' ) );
		add_action( 'admin_post_yvanki_s3_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_yvanki_s3_migrate', array( $this, 'handle_migrate' ) );
		add_action( 'admin_post_yvanki_s3_resync_from_s3', array( $this, 'handle_resync_from_s3' ) );
		add_action( 'admin_post_yvanki_s3_debug_keys', array( $this, 'handle_debug_keys' ) );
		add_action( 'admin_post_yvanki_s3_fix_post_content', array( $this, 'handle_fix_post_content' ) );
		add_action( 'admin_post_yvanki_s3_debug_post_content', array( $this, 'handle_debug_post_content' ) );
	}

	/**
	 * Add admin menu
	 */
	public function add_admin_menu() {
		add_menu_page(
			esc_html__( 'Yvanki S3 Offload', 'yvanki-s3-offload' ),
			esc_html__( 'Yvanki S3', 'yvanki-s3-offload' ),
			'manage_options',
			'yvanki-s3-offload',
			array( $this, 'render_page' ),
			'dashicons-cloud',
			80
		);
	}

	/**
	 * Enqueue admin scripts and styles
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'toplevel_page_yvanki-s3-offload' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'yvanki-s3-admin',
			YVANKI_S3_PLUGIN_URL . 'assets/admin.css',
			array(),
			YVANKI_S3_VERSION
		);
	}

	/**
	 * Display admin notices
	 */
	public function display_notices() {
		if ( ! isset( $_GET['page'] ) || 'yvanki-s3-offload' !== $_GET['page'] ) {
			return;
		}

		if ( isset( $_GET['debug'] ) && '1' === $_GET['debug'] ) {
			$debug_data = get_transient( 'yso_debug_keys' );
			if ( $debug_data && is_array( $debug_data ) ) {
				?>
				<div class="notice notice-info">
					<h3><?php esc_html_e( '调试：构造的 S3 Key 和 URL（前 10 个附件）', 'yvanki-s3-offload' ); ?></h3>
					<table class="widefat">
						<thead>
							<tr>
								<th><?php esc_html_e( '附件 ID', 'yvanki-s3-offload' ); ?></th>
								<th><?php esc_html_e( '本地路径', 'yvanki-s3-offload' ); ?></th>
								<th><?php esc_html_e( '计算的 Key', 'yvanki-s3-offload' ); ?></th>
								<th><?php esc_html_e( '计算的 URL', 'yvanki-s3-offload' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $debug_data as $row ) : ?>
								<tr>
									<td><?php echo esc_html( $row['id'] ); ?></td>
									<td><code><?php echo esc_html( $row['path'] ); ?></code></td>
									<td><code><?php echo esc_html( $row['key'] ); ?></code></td>
									<td><code><?php echo esc_html( $row['url'] ); ?></code></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php
			}
		}

		if ( isset( $_GET['debug_content'] ) && '1' === $_GET['debug_content'] ) {
			$debug_content = get_transient( 'yso_debug_post_content' );
			if ( $debug_content && is_array( $debug_content ) ) {
				?>
				<div class="notice notice-info">
					<h3><?php esc_html_e( '调试：文章内容和图片 URL 匹配', 'yvanki-s3-offload' ); ?></h3>
					<div style="max-height: 600px; overflow-y: auto; padding: 10px; background: #f5f5f5; border: 1px solid #ddd;">
						<h4><?php esc_html_e( '文章信息', 'yvanki-s3-offload' ); ?></h4>
						<p><strong><?php esc_html_e( '文章 ID:', 'yvanki-s3-offload' ); ?></strong> <?php echo esc_html( $debug_content['post_id'] ); ?></p>
						<p><strong><?php esc_html_e( '文章标题:', 'yvanki-s3-offload' ); ?></strong> <?php echo esc_html( $debug_content['post_title'] ); ?></p>
						
						<h4><?php esc_html_e( '文章内容（前 2000 字符）', 'yvanki-s3-offload' ); ?></h4>
						<pre style="background: white; padding: 10px; border: 1px solid #ccc; overflow-x: auto; white-space: pre-wrap; word-wrap: break-word;"><?php echo esc_html( mb_substr( $debug_content['post_content'], 0, 2000 ) ); ?><?php echo mb_strlen( $debug_content['post_content'] ) > 2000 ? '...' : ''; ?></pre>
						
						<h4><?php esc_html_e( '匹配到的 URL', 'yvanki-s3-offload' ); ?></h4>
						<?php if ( ! empty( $debug_content['matched_urls'] ) ) : ?>
							<table class="widefat">
								<thead>
									<tr>
										<th><?php esc_html_e( '序号', 'yvanki-s3-offload' ); ?></th>
										<th><?php esc_html_e( '匹配到的 URL', 'yvanki-s3-offload' ); ?></th>
										<th><?php esc_html_e( 'Attachment ID', 'yvanki-s3-offload' ); ?></th>
										<th><?php esc_html_e( 'S3 URL', 'yvanki-s3-offload' ); ?></th>
										<th><?php esc_html_e( '状态', 'yvanki-s3-offload' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $debug_content['matched_urls'] as $index => $url_info ) : ?>
										<tr>
											<td><?php echo esc_html( $index + 1 ); ?></td>
											<td><code style="word-break: break-all;"><?php echo esc_html( $url_info['original_url'] ); ?></code></td>
											<td><?php echo esc_html( $url_info['attachment_id'] ? $url_info['attachment_id'] : '未找到' ); ?></td>
											<td><code style="word-break: break-all;"><?php echo esc_html( $url_info['s3_url'] ? $url_info['s3_url'] : '无' ); ?></code></td>
											<td>
												<?php if ( $url_info['attachment_id'] && $url_info['s3_url'] ) : ?>
													<span style="color: green;"><?php esc_html_e( '可替换', 'yvanki-s3-offload' ); ?></span>
												<?php elseif ( $url_info['attachment_id'] ) : ?>
													<span style="color: orange;"><?php esc_html_e( '找到附件但无 S3 URL', 'yvanki-s3-offload' ); ?></span>
												<?php else : ?>
													<span style="color: red;"><?php esc_html_e( '未找到附件', 'yvanki-s3-offload' ); ?></span>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php else : ?>
							<p style="color: red;"><?php esc_html_e( '未匹配到任何 wp-content/uploads/ 的 URL', 'yvanki-s3-offload' ); ?></p>
						<?php endif; ?>
						
						<h4><?php esc_html_e( '调试信息', 'yvanki-s3-offload' ); ?></h4>
						<pre style="background: white; padding: 10px; border: 1px solid #ccc; overflow-x: auto;"><?php echo esc_html( print_r( $debug_content['debug_info'], true ) ); ?></pre>
					</div>
				</div>
				<?php
			}
		}

		// Show fix content debug info
		if ( isset( $_GET['show_debug'] ) && '1' === $_GET['show_debug'] ) {
			$debug_results = get_transient( 'yso_fix_content_debug' );
			if ( $debug_results && is_array( $debug_results ) ) {
				$total_posts = count( $debug_results );
				$posts_with_urls = 0;
				$posts_updated = 0;
				$posts_skipped = 0;
				
				foreach ( $debug_results as $debug_info ) {
					if ( isset( $debug_info['matched_urls_count'] ) && $debug_info['matched_urls_count'] > 0 ) {
						$posts_with_urls++;
					}
					if ( isset( $debug_info['replaced_urls'] ) && $debug_info['replaced_urls'] > 0 ) {
						$posts_updated++;
					} else {
						$posts_skipped++;
					}
				}
				?>
				<div class="notice notice-info" style="max-height: 800px; overflow-y: auto;">
					<h3><?php esc_html_e( '批量修复详细调试信息', 'yvanki-s3-offload' ); ?></h3>
					<p>
						<strong><?php esc_html_e( '总计', 'yvanki-s3-offload' ); ?>:</strong> 
						<?php echo esc_html( $total_posts ); ?> <?php esc_html_e( '篇文章', 'yvanki-s3-offload' ); ?>, 
						<?php echo esc_html( $posts_with_urls ); ?> <?php esc_html_e( '篇包含图片 URL', 'yvanki-s3-offload' ); ?>, 
						<?php echo esc_html( $posts_updated ); ?> <?php esc_html_e( '篇已更新', 'yvanki-s3-offload' ); ?>, 
						<?php echo esc_html( $posts_skipped ); ?> <?php esc_html_e( '篇跳过', 'yvanki-s3-offload' ); ?>
					</p>
					<?php foreach ( $debug_results as $index => $debug_info ) : ?>
						<div style="margin-bottom: 20px; padding: 10px; background: #f5f5f5; border: 1px solid #ddd;">
							<h4>
								<?php esc_html_e( '文章', 'yvanki-s3-offload' ); ?> #<?php echo esc_html( $index + 1 ); ?>: 
								<?php echo esc_html( isset( $debug_info['post_title'] ) ? $debug_info['post_title'] : 'ID ' . $debug_info['post_id'] ); ?>
								<?php if ( isset( $debug_info['replaced_urls'] ) && $debug_info['replaced_urls'] > 0 ) : ?>
									<span style="color: green; margin-left: 10px;">✅ <?php esc_html_e( '已更新', 'yvanki-s3-offload' ); ?></span>
								<?php else : ?>
									<span style="color: orange; margin-left: 10px;">⚠️ <?php esc_html_e( '跳过', 'yvanki-s3-offload' ); ?></span>
								<?php endif; ?>
							</h4>
							<div style="background: white; padding: 10px; margin-top: 10px;">
								<h5><?php esc_html_e( '处理步骤', 'yvanki-s3-offload' ); ?>:</h5>
								<ul style="list-style: none; padding-left: 0;">
									<?php if ( isset( $debug_info['steps'] ) ) : ?>
										<?php foreach ( $debug_info['steps'] as $step ) : ?>
											<li style="padding: 5px 0; border-bottom: 1px solid #eee;"><?php echo esc_html( $step ); ?></li>
										<?php endforeach; ?>
									<?php endif; ?>
								</ul>
								
								<?php if ( isset( $debug_info['urls'] ) && ! empty( $debug_info['urls'] ) ) : ?>
									<h5 style="margin-top: 20px;"><?php esc_html_e( 'URL 处理详情', 'yvanki-s3-offload' ); ?> (<?php echo esc_html( count( $debug_info['urls'] ) ); ?> <?php esc_html_e( '个 URL', 'yvanki-s3-offload' ); ?>):</h5>
									<?php foreach ( $debug_info['urls'] as $url_index => $url_debug ) : ?>
										<div style="margin: 10px 0; padding: 10px; background: #fff; border-left: 3px solid #0073aa;">
											<p><strong><?php esc_html_e( 'URL', 'yvanki-s3-offload' ); ?> #<?php echo esc_html( $url_index + 1 ); ?>:</strong> 
												<code style="word-break: break-all;"><?php echo esc_html( $url_debug['url'] ); ?></code>
											</p>
											<?php if ( isset( $url_debug['relative_path'] ) ) : ?>
												<p><strong><?php esc_html_e( '相对路径', 'yvanki-s3-offload' ); ?>:</strong> 
													<code><?php echo esc_html( $url_debug['relative_path'] ); ?></code>
												</p>
											<?php endif; ?>
											<?php if ( isset( $url_debug['attachment_id'] ) ) : ?>
												<p><strong><?php esc_html_e( 'Attachment ID', 'yvanki-s3-offload' ); ?>:</strong> 
													<?php echo $url_debug['attachment_id'] ? '<span style="color: green;">✅ ' . esc_html( $url_debug['attachment_id'] ) . '</span>' : '<span style="color: red;">❌ 未找到</span>'; ?>
												</p>
											<?php endif; ?>
											<?php if ( isset( $url_debug['s3_url'] ) ) : ?>
												<p><strong><?php esc_html_e( 'S3 URL', 'yvanki-s3-offload' ); ?>:</strong> 
													<?php echo $url_debug['s3_url'] ? '<span style="color: green;">✅ <code style="word-break: break-all;">' . esc_html( $url_debug['s3_url'] ) . '</code></span>' : '<span style="color: red;">❌ 未找到</span>'; ?>
												</p>
											<?php endif; ?>
											<?php if ( isset( $url_debug['steps'] ) && ! empty( $url_debug['steps'] ) ) : ?>
												<details style="margin-top: 10px;">
													<summary style="cursor: pointer; color: #0073aa;"><?php esc_html_e( '查看详细步骤', 'yvanki-s3-offload' ); ?></summary>
													<ul style="list-style: none; padding-left: 20px; margin-top: 5px;">
														<?php foreach ( $url_debug['steps'] as $step ) : ?>
															<li style="padding: 3px 0; font-size: 12px;"><?php echo esc_html( $step ); ?></li>
														<?php endforeach; ?>
													</ul>
												</details>
											<?php endif; ?>
										</div>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<?php
			}
		}

		if ( ! isset( $_GET['yso_notice'] ) ) {
			return;
		}

		$notice_type = sanitize_text_field( $_GET['yso_notice'] );
		$message     = '';
		$class       = '';

		switch ( $notice_type ) {
			case 'settings_saved':
				$message = esc_html__( '设置已保存。', 'yvanki-s3-offload' );
				$class   = 'notice-success';
				break;
			case 'migrate_success':
				$count  = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
				$message = sprintf(
					/* translators: %d: Number of attachments */
					esc_html( _n( '成功迁移 %d 个附件到 S3。', '成功迁移 %d 个附件到 S3。', $count, 'yvanki-s3-offload' ) ),
					$count
				);
				$class   = 'notice-success';
				break;
			case 'migrate_failed':
				$count  = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
				$message = sprintf(
					/* translators: %d: Number of attachments */
					esc_html( _n( '迁移 %d 个附件失败。', '迁移 %d 个附件失败。', $count, 'yvanki-s3-offload' ) ),
					$count
				);
				$class   = 'notice-error';
				break;
			case 'fix_content_success':
				$updated = isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0;
				$skipped = isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
				$message = sprintf(
					/* translators: %1$d: Updated count, %2$d: Skipped count */
					esc_html__( '修复完成：更新了 %1$d 篇文章，跳过了 %2$d 篇文章。', 'yvanki-s3-offload' ),
					$updated,
					$skipped
				);
				$class   = 'notice-success';
				break;
			case 'fix_content_no_posts':
				$message = esc_html__( '没有找到需要修复的文章。', 'yvanki-s3-offload' );
				$class   = 'notice-info';
				break;
			case 'resync_done':
				$success = isset( $_GET['success'] ) ? absint( $_GET['success'] ) : 0;
				$failed  = isset( $_GET['failed'] ) ? absint( $_GET['failed'] ) : 0;
				$message = sprintf(
					/* translators: %1$d: Success count, %2$d: Failed count */
					esc_html__( '扫描完成：在 S3 上找到 %1$d 个文件，未找到 %2$d 个文件。', 'yvanki-s3-offload' ),
					$success,
					$failed
				);
				$class   = ( $success > 0 ) ? 'notice-success' : 'notice-warning';
				break;
			default:
				return;
		}

		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr( $class ),
			$message
		);
	}

	/**
	 * Get current tab
	 *
	 * @return string
	 */
	private function get_current_tab() {
		return isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'overview';
	}

	/**
	 * Render admin page
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限访问此页面。', 'yvanki-s3-offload' ) );
		}

		$current_tab = $this->get_current_tab();
		$tabs         = array(
			'overview'  => esc_html__( '概览', 'yvanki-s3-offload' ),
			'migration' => esc_html__( '迁移', 'yvanki-s3-offload' ),
			'settings'  => esc_html__( '设置', 'yvanki-s3-offload' ),
		);

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<nav class="nav-tab-wrapper">
				<?php
				foreach ( $tabs as $tab_key => $tab_label ) {
					$active = ( $current_tab === $tab_key ) ? ' nav-tab-active' : '';
					printf(
						'<a href="%s" class="nav-tab%s">%s</a>',
						esc_url( add_query_arg( 'tab', $tab_key, admin_url( 'admin.php?page=yvanki-s3-offload' ) ) ),
						esc_attr( $active ),
						esc_html( $tab_label )
					);
				}
				?>
			</nav>
			<div class="yvanki-s3-content">
				<?php
				switch ( $current_tab ) {
					case 'overview':
						$this->render_overview_tab();
						break;
					case 'migration':
						$this->render_migration_tab();
						break;
					case 'settings':
						$this->render_settings_tab();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render overview tab
	 */
	private function render_overview_tab() {
		$total_attachments = wp_count_posts( 'attachment' )->inherit ?? 0;

		$offloaded_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_yvanki_s3_url',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$offloaded_count = $offloaded_query->found_posts;

		$local_removed_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_yvanki_local_removed',
						'value' => '1',
					),
				),
			)
		);
		$local_removed_count = $local_removed_query->found_posts;
		$not_offloaded_count = $total_attachments - $offloaded_count;

		?>
		<div class="card">
			<div class="card-body">
				<div class="yvanki-s3-stats">
					<div class="yvanki-s3-stat-card">
						<h3><?php esc_html_e( '总媒体文件', 'yvanki-s3-offload' ); ?></h3>
						<p class="yvanki-s3-stat-number"><?php echo esc_html( number_format_i18n( $total_attachments ) ); ?></p>
					</div>
					<div class="yvanki-s3-stat-card">
						<h3><?php esc_html_e( '已上传至 S3', 'yvanki-s3-offload' ); ?></h3>
						<p class="yvanki-s3-stat-number"><?php echo esc_html( number_format_i18n( $offloaded_count ) ); ?></p>
					</div>
					<div class="yvanki-s3-stat-card">
						<h3><?php esc_html_e( '未上传', 'yvanki-s3-offload' ); ?></h3>
						<p class="yvanki-s3-stat-number"><?php echo esc_html( number_format_i18n( $not_offloaded_count ) ); ?></p>
					</div>
					<?php if ( $local_removed_count > 0 ) : ?>
						<div class="yvanki-s3-stat-card">
							<h3><?php esc_html_e( '本地文件已删除（如适用）', 'yvanki-s3-offload' ); ?></h3>
							<p class="yvanki-s3-stat-number"><?php echo esc_html( number_format_i18n( $local_removed_count ) ); ?></p>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render migration tab
	 */
	private function render_migration_tab() {
		$offloaded_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_yvanki_s3_url',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$offloaded_count = $offloaded_query->found_posts;

		$not_offloaded_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_yvanki_s3_url',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$not_offloaded_count = $not_offloaded_query->found_posts;

		?>
		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '扫描 S3', 'yvanki-s3-offload' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'yvanki_s3_resync_from_s3', 'yvanki_s3_resync_from_s3_nonce' ); ?>
					<input type="hidden" name="action" value="yvanki_s3_resync_from_s3">
					<p>
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( '扫描 S3 → 自动识别已存在文件', 'yvanki-s3-offload' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( '扫描所有媒体文件，检查 S3 上是否已存在对应文件，如果存在则自动补齐 S3 URL meta。', 'yvanki-s3-offload' ); ?>
					</p>
				</form>
			</div>
		</div>

		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '迁移', 'yvanki-s3-offload' ); ?></h2>
				<?php if ( $not_offloaded_count > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'yvanki_s3_migrate', 'yvanki_s3_migrate_nonce' ); ?>
						<input type="hidden" name="action" value="yvanki_s3_migrate">
						<p>
							<button type="submit" class="button button-primary">
								<?php esc_html_e( '迁移下一批（20 个）', 'yvanki-s3-offload' ); ?>
							</button>
						</p>
						<p class="description">
							<?php esc_html_e( '迁移未上传至 S3 的媒体文件。', 'yvanki-s3-offload' ); ?>
						</p>
					</form>
					<p>
						<strong><?php esc_html_e( '已上传：', 'yvanki-s3-offload' ); ?></strong>
						<?php echo esc_html( number_format_i18n( $offloaded_count ) ); ?>
						&nbsp;&nbsp;
						<strong><?php esc_html_e( '未上传：', 'yvanki-s3-offload' ); ?></strong>
						<?php echo esc_html( number_format_i18n( $not_offloaded_count ) ); ?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( '所有附件已上传至 S3。', 'yvanki-s3-offload' ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '修复文章内容', 'yvanki-s3-offload' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'yvanki_s3_fix_post_content', 'yvanki_s3_fix_post_content_nonce' ); ?>
					<input type="hidden" name="action" value="yvanki_s3_fix_post_content">
					<p>
						<button type="submit" class="button button-primary">
							<?php esc_html_e( '批量修复文章中的图片链接', 'yvanki-s3-offload' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( '扫描所有已发布的文章，将文章内容中的本地 uploads URL 替换为对应的 S3 URL。每次处理 20 篇文章。', 'yvanki-s3-offload' ); ?>
					</p>
				</form>
			</div>
		</div>

		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '调试文章内容', 'yvanki-s3-offload' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'yvanki_s3_debug_post_content', 'yvanki_s3_debug_post_content_nonce' ); ?>
					<input type="hidden" name="action" value="yvanki_s3_debug_post_content">
					<p>
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( '调试：显示文章内容和匹配到的图片 URL', 'yvanki-s3-offload' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( '显示第一篇文章的内容，以及匹配到的所有图片 URL 和 attachment ID。', 'yvanki-s3-offload' ); ?>
					</p>
				</form>
			</div>
		</div>

		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '调试', 'yvanki-s3-offload' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'yvanki_s3_debug_keys', 'yvanki_s3_debug_keys_nonce' ); ?>
					<input type="hidden" name="action" value="yvanki_s3_debug_keys">
					<p>
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( '调试：显示构造的 S3 URL（前 10 个附件）', 'yvanki-s3-offload' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( '用于调试路径解析。', 'yvanki-s3-offload' ); ?>
					</p>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render settings tab
	 */
	private function render_settings_tab() {
		$settings           = get_option( 'yvanki_s3_settings', array() );
		$region             = isset( $settings['region'] ) ? $settings['region'] : '';
		$bucket             = isset( $settings['bucket'] ) ? $settings['bucket'] : '';
		$base_prefix        = isset( $settings['base_prefix'] ) ? $settings['base_prefix'] : '';
		$keep_local         = isset( $settings['keep_local'] ) ? (bool) $settings['keep_local'] : true;
		$access_key_id      = isset( $settings['credentials']['access_key_id'] ) ? $settings['credentials']['access_key_id'] : '';
		$secret_access_key  = isset( $settings['credentials']['secret_access_key'] ) ? $settings['credentials']['secret_access_key'] : '';

		?>
		<div class="card">
			<div class="card-body">
				<h2><?php esc_html_e( '基础设置', 'yvanki-s3-offload' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'yvanki_s3_save_settings', 'yvanki_s3_settings_nonce' ); ?>
					<input type="hidden" name="action" value="yvanki_s3_save_settings">
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="yvanki_s3_region"><?php esc_html_e( 'AWS 区域', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<input type="text" id="yvanki_s3_region" name="region" value="<?php echo esc_attr( $region ); ?>" class="regular-text" placeholder="eu-west-2">
								<p class="description"><?php esc_html_e( '例如：eu-west-2', 'yvanki-s3-offload' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="yvanki_s3_bucket"><?php esc_html_e( 'Bucket 名称', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<input type="text" id="yvanki_s3_bucket" name="bucket" value="<?php echo esc_attr( $bucket ); ?>" class="regular-text">
								<p class="description"><?php esc_html_e( 'S3 存储桶名称（例如：my-bucket）', 'yvanki-s3-offload' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="yvanki_s3_base_prefix"><?php esc_html_e( '存储前缀', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<input type="text" id="yvanki_s3_base_prefix" name="base_prefix" value="<?php echo esc_attr( $base_prefix ); ?>" class="regular-text" placeholder="yvanki-s3-offload">
								<p class="description"><?php esc_html_e( 'S3 路径前缀（例如：yvanki-s3-offload）', 'yvanki-s3-offload' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="yvanki_s3_access_key_id"><?php esc_html_e( '访问密钥', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<input type="text" id="yvanki_s3_access_key_id" name="access_key_id" value="<?php echo esc_attr( $access_key_id ); ?>" class="regular-text">
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="yvanki_s3_secret_access_key"><?php esc_html_e( '私密密钥', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<input type="password" id="yvanki_s3_secret_access_key" name="secret_access_key" value="<?php echo esc_attr( $secret_access_key ); ?>" class="regular-text">
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="yvanki_s3_keep_local"><?php esc_html_e( '上传后保留本地文件', 'yvanki-s3-offload' ); ?></label>
							</th>
							<td>
								<label>
									<input type="checkbox" id="yvanki_s3_keep_local" name="keep_local" value="1" <?php checked( $keep_local, true ); ?>>
									<?php esc_html_e( '上传到 S3 后保留本地文件', 'yvanki-s3-offload' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( esc_html__( '保存设置', 'yvanki-s3-offload' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle save settings
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_settings_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_settings_nonce'], 'yvanki_s3_save_settings' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$settings = array(
			'region'      => isset( $_POST['region'] ) ? sanitize_text_field( $_POST['region'] ) : '',
			'bucket'      => isset( $_POST['bucket'] ) ? sanitize_text_field( $_POST['bucket'] ) : '',
			'base_prefix' => isset( $_POST['base_prefix'] ) ? sanitize_text_field( $_POST['base_prefix'] ) : '',
			'keep_local'  => isset( $_POST['keep_local'] ) && '1' === $_POST['keep_local'],
			'credentials' => array(
				'access_key_id'     => isset( $_POST['access_key_id'] ) ? sanitize_text_field( $_POST['access_key_id'] ) : '',
				'secret_access_key' => isset( $_POST['secret_access_key'] ) ? sanitize_text_field( $_POST['secret_access_key'] ) : '',
			),
		);

		update_option( 'yvanki_s3_settings', $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'yvanki-s3-offload',
					'tab'        => 'settings',
					'yso_notice' => 'settings_saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle migrate
	 */
	public function handle_migrate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_migrate_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_migrate_nonce'], 'yvanki_s3_migrate' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$plugin  = Yvanki_S3_Offload_Plugin::get_instance();
		$offload = $plugin->get_offload();

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_yvanki_s3_url',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		$success_count = 0;
		$fail_count    = 0;

		foreach ( $query->posts as $attachment_id ) {
			if ( $offload->migrate_attachment( $attachment_id ) ) {
				$success_count++;
			} else {
				$fail_count++;
			}
		}

		$notice = ( $success_count > 0 ) ? 'migrate_success' : 'migrate_failed';
		$count  = $success_count;

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'yvanki-s3-offload',
					'tab'        => 'migration',
					'yso_notice' => $notice,
					'count'      => $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle resync from S3
	 */
	public function handle_resync_from_s3() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_resync_from_s3_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_resync_from_s3_nonce'], 'yvanki_s3_resync_from_s3' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$settings = get_option( 'yvanki_s3_settings', array() );
		if ( empty( $settings['bucket'] ) || empty( $settings['region'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'yvanki-s3-offload',
						'tab'        => 'migration',
						'yso_notice' => 'resync_done',
						'success'    => 0,
						'failed'     => 0,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$s3_client = new Yvanki_S3_Client( $settings );
		if ( ! $s3_client->is_ready() ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'yvanki-s3-offload',
						'tab'        => 'migration',
						'yso_notice' => 'resync_done',
						'success'    => 0,
						'failed'     => 0,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$base_prefix   = trim( $settings['base_prefix'], '/' );
		$success_count = 0;
		$failed_count  = 0;
		$offset        = 0;
		$batch_size    = 200;

		while ( true ) {
			$query = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => $batch_size,
					'offset'         => $offset,
					'fields'         => 'ids',
				)
			);

			if ( empty( $query->posts ) ) {
				break;
			}

			foreach ( $query->posts as $attachment_id ) {
				$existing_s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
				if ( ! empty( $existing_s3_url ) ) {
					continue;
				}

				$file_path = wp_get_original_image_path( $attachment_id );
				if ( ! $file_path || ! file_exists( $file_path ) ) {
					$file_path = get_attached_file( $attachment_id );
				}

				if ( ! $file_path ) {
					$failed_count++;
					continue;
				}

				$upload_dir   = wp_upload_dir();
				$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $file_path );
				$path_parts   = explode( '/', $relative_path );
				$filename     = basename( $file_path );
				$year         = '';
				$month        = '';

				foreach ( $path_parts as $i => $part ) {
					if ( preg_match( '/^\d{4}$/', $part ) && isset( $path_parts[ $i + 1 ] ) && preg_match( '/^\d{2}$/', $path_parts[ $i + 1 ] ) ) {
						$year  = $part;
						$month = $path_parts[ $i + 1 ];
						break;
					}
				}

				if ( ! empty( $year ) && ! empty( $month ) ) {
					$s3_key = $year . '/' . $month . '/' . $filename;
				} else {
					$s3_key = $relative_path;
				}

				if ( ! empty( $base_prefix ) ) {
					$s3_key = $base_prefix . '/' . $s3_key;
				}

				if ( $s3_client->file_exists( $s3_key ) ) {
					$s3_url = $s3_client->get_url( $s3_key );
					if ( $s3_url ) {
						update_post_meta( $attachment_id, '_yvanki_s3_url', $s3_url );
						$success_count++;
					} else {
						$failed_count++;
					}
				} else {
					$failed_count++;
				}
			}

			$offset += $batch_size;

			if ( $query->found_posts <= $offset ) {
				break;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'yvanki-s3-offload',
					'tab'        => 'migration',
					'yso_notice' => 'resync_done',
					'success'    => $success_count,
					'failed'     => $failed_count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle debug keys
	 */
	public function handle_debug_keys() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_debug_keys_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_debug_keys_nonce'], 'yvanki_s3_debug_keys' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$settings   = get_option( 'yvanki_s3_settings', array() );
		$bucket      = isset( $settings['bucket'] ) ? $settings['bucket'] : '';
		$region      = isset( $settings['region'] ) ? $settings['region'] : '';
		$base_prefix = isset( $settings['base_prefix'] ) ? trim( $settings['base_prefix'], '/' ) : '';

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 10,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		$debug_data  = array();
		$upload_dir  = wp_upload_dir();

		foreach ( $query->posts as $attachment_id ) {
			$local_path = get_attached_file( $attachment_id );
			if ( ! $local_path ) {
				continue;
			}

			$year      = '';
			$month     = '';
			$file_name = basename( $local_path );
			$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $local_path );
			$path_parts   = explode( '/', $relative_path );

			foreach ( $path_parts as $i => $part ) {
				if ( preg_match( '/^\d{4}$/', $part ) && isset( $path_parts[ $i + 1 ] ) && preg_match( '/^\d{2}$/', $path_parts[ $i + 1 ] ) ) {
					$year  = $part;
					$month = $path_parts[ $i + 1 ];
					break;
				}
			}

			if ( empty( $year ) || empty( $month ) ) {
				if ( preg_match( '/(\d{4})\/(\d{2})\//', $local_path, $matches ) ) {
					$year  = $matches[1];
					$month = $matches[2];
				}
			}

			if ( ! empty( $year ) && ! empty( $month ) ) {
				$s3_key = $year . '/' . $month . '/' . $file_name;
			} else {
				$s3_key = $relative_path;
			}

			if ( ! empty( $base_prefix ) ) {
				$s3_key = $base_prefix . '/' . $s3_key;
			}

			$computed_url = '';
			if ( ! empty( $bucket ) && ! empty( $region ) && ! empty( $s3_key ) ) {
				$computed_url = sprintf(
					'https://%s.s3.%s.amazonaws.com/%s',
					$bucket,
					$region,
					$s3_key
				);
			}

			$debug_data[] = array(
				'id'   => $attachment_id,
				'path' => $local_path,
				'key'  => $s3_key,
				'url'  => $computed_url,
			);
		}

		set_transient( 'yso_debug_keys', $debug_data, 60 );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'yvanki-s3-offload',
					'tab'   => 'migration',
					'debug' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle fix post content
	 */
	public function handle_fix_post_content() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_fix_post_content_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_fix_post_content_nonce'], 'yvanki_s3_fix_post_content' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$plugin  = Yvanki_S3_Offload_Plugin::get_instance();
		$offload = $plugin->get_offload();

		// Get all published posts with content
		$query = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => -1, // Get all posts
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		if ( empty( $query->posts ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'yvanki-s3-offload',
						'tab'        => 'migration',
						'yso_notice' => 'fix_content_no_posts',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$updated_count = 0;
		$skipped_count = 0;
		$debug_results = array();

		// Process all posts
		foreach ( $query->posts as $post_id ) {
			$result = $offload->fix_post_content( $post_id );
			$updated_count += $result['updated'];
			$skipped_count += $result['skipped'];
			
			// Store debug info for all posts
			if ( isset( $result['debug_info'] ) ) {
				$debug_results[] = $result['debug_info'];
			}
		}

		// Store debug results in transient (increase expiration time for large datasets)
		if ( ! empty( $debug_results ) ) {
			set_transient( 'yso_fix_content_debug', $debug_results, 600 ); // 10 minutes
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'yvanki-s3-offload',
					'tab'        => 'migration',
					'yso_notice' => 'fix_content_success',
					'updated'    => $updated_count,
					'skipped'    => $skipped_count,
					'show_debug' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle debug post content
	 */
	public function handle_debug_post_content() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '您没有足够的权限。', 'yvanki-s3-offload' ) );
		}

		if ( ! isset( $_POST['yvanki_s3_debug_post_content_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['yvanki_s3_debug_post_content_nonce'], 'yvanki_s3_debug_post_content' ) ) {
			wp_die( esc_html__( '安全检查失败。', 'yvanki-s3-offload' ) );
		}

		$plugin  = Yvanki_S3_Offload_Plugin::get_instance();
		$offload = $plugin->get_offload();

		// Get published posts with content that contains uploads URLs
		// Try to find posts with wp-content/uploads/ in content
		global $wpdb;
		
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} 
				WHERE post_type = 'post' 
				AND post_status = 'publish' 
				AND post_content LIKE %s 
				ORDER BY ID ASC 
				LIMIT 10",
				'%wp-content/uploads/%'
			)
		);

		if ( empty( $post_ids ) ) {
			// Fallback: get any published post
			$query = new WP_Query(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 10,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
			$post_ids = $query->posts;
		}

		if ( empty( $post_ids ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'yvanki-s3-offload',
						'tab'        => 'migration',
						'yso_notice' => 'fix_content_no_posts',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// Find first post that actually has uploads URLs
		$post_id = null;
		foreach ( $post_ids as $id ) {
			$post = get_post( $id );
			if ( $post && strpos( $post->post_content, 'wp-content/uploads/' ) !== false ) {
				$post_id = $id;
				break;
			}
		}

		// If still no post found, use first one
		if ( ! $post_id && ! empty( $post_ids ) ) {
			$post_id = $post_ids[0];
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			wp_die( esc_html__( '文章不存在。', 'yvanki-s3-offload' ) );
		}

		$content = $post->post_content;
		$upload_dir = wp_upload_dir();
		$base_url   = $upload_dir['baseurl'];

		// Debug: Match URLs
		$pattern = '/(["\']?)(https?:\/\/[^"\'\s>]*\/wp-content\/uploads\/[^"\'\s>]+|\/wp-content\/uploads\/[^"\'\s>]+)(["\']?)/i';
		$matched_urls = array();
		$debug_info = array();

		if ( preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			$debug_info['pattern_matches'] = count( $matches[0] );
			$debug_info['base_url'] = $base_url;
			$debug_info['home_url'] = home_url();

			foreach ( $matches[2] as $index => $match ) {
				$url_match = $match[0];
				$original_url = $url_match;

				// Convert relative URL to absolute if needed
				if ( strpos( $original_url, 'http' ) !== 0 ) {
					$original_url = home_url( $original_url );
				}

				$url_info = array(
					'original_url'  => $url_match,
					'absolute_url' => $original_url,
					'attachment_id' => null,
					's3_url'        => null,
					'debug_steps'   => array(),
				);

				// Try to find attachment ID
				$attachment_id = attachment_url_to_postid( $original_url );
				$url_info['debug_steps'][] = 'attachment_url_to_postid(' . $original_url . ') = ' . ( $attachment_id ? $attachment_id : 'false' );

				// If not found, try URL decoded version
				if ( ! $attachment_id ) {
					$decoded_url = urldecode( $original_url );
					if ( $decoded_url !== $original_url ) {
						$attachment_id = attachment_url_to_postid( $decoded_url );
						$url_info['debug_steps'][] = 'attachment_url_to_postid(' . $decoded_url . ') = ' . ( $attachment_id ? $attachment_id : 'false' );
					}
				}

				// If still not found, try path method
				if ( ! $attachment_id ) {
					$relative_path = '';
					if ( strpos( $original_url, $base_url ) !== false ) {
						$relative_path = str_replace( $base_url . '/', '', $original_url );
					} elseif ( strpos( $original_url, '/wp-content/uploads/' ) !== false ) {
						$relative_path = preg_replace( '/.*\/wp-content\/uploads\//', '', $original_url );
					}

					$url_info['debug_steps'][] = 'Extracted relative_path: ' . $relative_path;

					if ( ! empty( $relative_path ) ) {
						$relative_path = strtok( $relative_path, '?' );
						$decoded_path = urldecode( $relative_path );
						$file_path = $upload_dir['basedir'] . '/' . $decoded_path;

						$url_info['debug_steps'][] = 'Trying file_path: ' . $file_path;
						$url_info['debug_steps'][] = 'File exists: ' . ( file_exists( $file_path ) ? 'yes' : 'no' );

						if ( file_exists( $file_path ) ) {
							$attachment_id = $offload->get_attachment_id_by_path( $file_path );
							$url_info['debug_steps'][] = 'get_attachment_id_by_path() = ' . ( $attachment_id ? $attachment_id : 'false' );
						}
					}
				}

				$url_info['attachment_id'] = $attachment_id;

				// Get S3 URL if attachment found
				if ( $attachment_id ) {
					$s3_url = $offload->get_s3_url_for_content( $attachment_id, $original_url );
					$url_info['s3_url'] = $s3_url;
					$url_info['debug_steps'][] = 'get_s3_url_for_content() = ' . ( $s3_url ? $s3_url : 'null' );
				}

				$matched_urls[] = $url_info;
			}
		} else {
			$debug_info['pattern_matches'] = 0;
			$debug_info['message'] = '正则表达式未匹配到任何 URL';
		}

		$debug_data = array(
			'post_id'       => $post_id,
			'post_title'    => $post->post_title,
			'post_content'  => $content,
			'matched_urls'  => $matched_urls,
			'debug_info'    => $debug_info,
		);

		set_transient( 'yso_debug_post_content', $debug_data, 300 );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'yvanki-s3-offload',
					'tab'          => 'migration',
					'debug_content' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
