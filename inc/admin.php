<?php
/**
 * WordPress admin settings screen: Settings -> SaleOto.
 *
 * @package SaleOto_Lead
 */

defined( 'ABSPATH' ) || exit;

final class SaleOto_Lead_Admin {

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_saleoto_lead_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_saleoto_lead_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_post_saleoto_lead_flush', array( __CLASS__, 'handle_flush' ) );
		add_action( 'admin_post_saleoto_lead_clear_log', array( __CLASS__, 'handle_clear_log' ) );
	}

	/**
	 * Add Settings submenu page.
	 */
	public static function menu() {
		add_options_page(
			__( 'SaleOto Lead Sync', 'saleoto-lead-sync' ),
			__( 'SaleOto', 'saleoto-lead-sync' ),
			'manage_options',
			'saleoto-lead',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Enqueue admin CSS and JS only on the plugin settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'settings_page_saleoto-lead' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'saleoto-lead-admin',
			SALEOTO_LEAD_URL . 'assets/admin.css',
			array(),
			SALEOTO_LEAD_VERSION
		);
		wp_enqueue_script(
			'saleoto-lead-admin',
			SALEOTO_LEAD_URL . 'assets/admin.js',
			array(),
			SALEOTO_LEAD_VERSION,
			true
		);
	}

	private static function page_url() {
		return admin_url( 'options-general.php?page=saleoto-lead' );
	}

	private static function set_notice( $type, $msg ) {
		set_transient(
			'saleoto_lead_notice_' . get_current_user_id(),
			array(
				'type' => sanitize_key( $type ),
				'msg'  => (string) $msg,
			),
			60
		);
	}

	/**
	 * Save plugin settings and automatically verify newly entered keys.
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'saleoto-lead-sync' ) );
		}
		check_admin_referer( 'saleoto_lead_save' );

		$raw_in = isset( $_POST['saleoto_lead'] ) && is_array( $_POST['saleoto_lead'] )
			? map_deep( wp_unslash( $_POST['saleoto_lead'] ), 'sanitize_text_field' )
			: array();

		$opt         = SaleOto_Lead_Core::opt();
		$key_input   = isset( $raw_in['key'] ) ? sanitize_text_field( (string) $raw_in['key'] ) : '';
		$err         = '';
		$key_changed = false;

		if ( '-' === $key_input ) {
			$opt['key']  = '';
			$opt['last'] = array();
		} elseif ( '' !== $key_input && false === strpos( $key_input, '••' ) ) {
			if ( SaleOto_Lead_Core::parse_key( $key_input ) ) {
				$opt['key']  = $key_input;
				$opt['last'] = array();
				$key_changed = true;
			} else {
				$err = __( 'Định dạng khóa không hợp lệ. Vui lòng sao chép đầy đủ khóa xdhl_... từ ứng dụng SaleOto.', 'saleoto-lead-sync' );
			}
		}

		$enabled = array();
		$map     = array();
		if ( isset( $raw_in['forms'] ) && is_array( $raw_in['forms'] ) ) {
			foreach ( $raw_in['forms'] as $provider => $rows ) {
				$provider = sanitize_key( (string) $provider );
				if ( '' === $provider || ! is_array( $rows ) ) {
					continue;
				}
				$enabled[ $provider ] = array();
				foreach ( $rows as $fid => $row ) {
					$fid = sanitize_text_field( (string) $fid );
					if ( '' === $fid || ! is_array( $row ) ) {
						continue;
					}
					if ( ! empty( $row['on'] ) ) {
						$enabled[ $provider ][] = $fid;
					}
					$col_map = array();
					foreach ( array( 'phone', 'name', 'car' ) as $col ) {
						$val = isset( $row[ $col ] ) ? sanitize_text_field( (string) $row[ $col ] ) : '';
						if ( '' !== $val ) {
							$col_map[ $col ] = $val;
						}
					}
					if ( $col_map ) {
						$map[ $provider ][ $fid ] = $col_map;
					}
				}
			}
		}

		$opt['enabled']  = $enabled;
		$opt['map']      = $map;
		$opt['auto_all'] = array(
			'elementor' => ! empty( $raw_in['auto_all']['elementor'] ) ? '1' : '0',
		);
		$opt['el_skip']  = isset( $raw_in['el_skip'] ) ? sanitize_text_field( (string) $raw_in['el_skip'] ) : $opt['el_skip'];

		SaleOto_Lead_Core::save_opt( $opt );

		if ( '' !== $err ) {
			self::set_notice( 'error', $err );
		} elseif ( $key_changed ) {
			SaleOto_Lead_Core::check();
			self::set_notice( 'success', __( 'Đã lưu cài đặt và kiểm tra kết nối.', 'saleoto-lead-sync' ) );
		} else {
			self::set_notice( 'success', __( 'Đã lưu cài đặt đồng bộ khách hàng SaleOto.', 'saleoto-lead-sync' ) );
		}

		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle manual connection check button.
	 */
	public static function handle_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'saleoto-lead-sync' ) );
		}
		check_admin_referer( 'saleoto_lead_check' );
		SaleOto_Lead_Core::check();
		self::set_notice( 'info', __( 'Đã cập nhật trạng thái kết nối.', 'saleoto-lead-sync' ) );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle manual retry queue flush button.
	 */
	public static function handle_flush() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'saleoto-lead-sync' ) );
		}
		check_admin_referer( 'saleoto_lead_flush' );
		SaleOto_Lead_Core::flush( true );
		self::set_notice( 'info', __( 'Đã xử lý hàng đợi gửi lại.', 'saleoto-lead-sync' ) );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle clear recent log button.
	 */
	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'saleoto-lead-sync' ) );
		}
		check_admin_referer( 'saleoto_lead_clear_log' );
		delete_option( SaleOto_Lead_Core::LOG );
		self::set_notice( 'info', __( 'Đã xóa lịch sử gửi gần đây.', 'saleoto-lead-sync' ) );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Render a single field mapping dropdown with full late escaping.
	 *
	 * @param string $provider Provider slug.
	 * @param string $fid      Form ID.
	 * @param string $col      Column key ('phone', 'name', 'car').
	 * @param array  $fields   Available form fields.
	 * @param array  $map      Saved column mapping.
	 */
	private static function render_field_select( $provider, $fid, $col, $fields, $map ) {
		if ( ! $fields ) {
			echo '<span class="saleoto-lead-muted">' . esc_html__( 'Tự động nhận diện', 'saleoto-lead-sync' ) . '</span>';
			return;
		}
		$current = (string) ( $map[ $col ] ?? '' );
		$name    = 'saleoto_lead[forms][' . $provider . '][' . $fid . '][' . $col . ']';
		?>
		<select class="saleoto-lead-select" name="<?php echo esc_attr( $name ); ?>">
			<option value=""><?php esc_html_e( 'Tự động nhận diện', 'saleoto-lead-sync' ); ?></option>
			<?php
			foreach ( $fields as $fname => $meta ) :
				$lbl = (string) ( $meta[0] ?? $fname );
				$txt = $lbl !== (string) $fname ? $lbl . ' (' . $fname . ')' : $lbl;
				?>
				<option value="<?php echo esc_attr( (string) $fname ); ?>"<?php selected( $current, (string) $fname ); ?>><?php echo esc_html( $txt ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render the admin settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opt       = SaleOto_Lead_Core::opt();
		$last      = (array) $opt['last'];
		$send      = (array) $opt['send'];
		$queue     = (array) get_option( SaleOto_Lead_Core::QUEUE, array() );
		$logs      = SaleOto_Lead_Core::get_logs();
		$providers = SaleOto_Lead_Integrations::providers();
		$active_p  = array_filter(
			$providers,
			function ( $p ) {
				return ! empty( $p['active'] );
			}
		);
		$domain    = SaleOto_Lead_Core::domain();
		$notice    = get_transient( 'saleoto_lead_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'saleoto_lead_notice_' . get_current_user_id() );
		}
		?>
		<div class="wrap saleoto-lead-wrap">
			<h1>
				<?php esc_html_e( 'SaleOto Lead Sync', 'saleoto-lead-sync' ); ?>
				<span class="saleoto-lead-ver">v<?php echo esc_html( SALEOTO_LEAD_VERSION ); ?></span>
			</h1>

			<?php if ( is_array( $notice ) && ! empty( $notice['msg'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ?: 'info' ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['msg'] ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( class_exists( 'VinhXD_SaleOto_Lead' ) && VinhXD_SaleOto_Lead::ready() ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'Lưu ý: Plugin VinhXD AI Chatbot cũng đang bật và kết nối SaleOto cho Fluent Forms trên website này. SaleOto tự động chống trùng các lượt gửi Fluent Forms giống nhau, nhưng bạn nên chỉ bật Fluent Forms ở một plugin.', 'saleoto-lead-sync' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="saleoto-lead-card">
				<h2><?php esc_html_e( 'Thiết lập nhanh 3 bước', 'saleoto-lead-sync' ); ?></h2>
				<div class="saleoto-lead-steps">
					<div class="saleoto-lead-step">
						<b><?php esc_html_e( 'Bước 1: Lấy khóa trong SaleOto', 'saleoto-lead-sync' ); ?></b>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: SaleOto app link, 2: current website domain */
								__( 'Mở %1$s → Thiết lập → Nhận khách từ website → thêm tên miền <code>%2$s</code> → sau khi được duyệt, sao chép khóa.', 'saleoto-lead-sync' ),
								'<a href="https://saleoto.com/app" target="_blank" rel="noopener noreferrer">' . esc_html__( 'ứng dụng SaleOto', 'saleoto-lead-sync' ) . '</a>',
								esc_html( $domain )
							),
							array(
								'a'    => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
								'code' => array(),
							)
						);
						?>
					</div>
					<div class="saleoto-lead-step">
						<b><?php esc_html_e( 'Bước 2: Dán khóa & kiểm tra', 'saleoto-lead-sync' ); ?></b>
						<?php esc_html_e( 'Dán khóa xdhl_... vào ô bên dưới và bấm Lưu cài đặt. Trạng thái màu xanh "Đã kết nối" xác nhận website đã sẵn sàng.', 'saleoto-lead-sync' ); ?>
					</div>
					<div class="saleoto-lead-step">
						<b><?php esc_html_e( 'Bước 3: Chọn form cần đồng bộ', 'saleoto-lead-sync' ); ?></b>
						<?php esc_html_e( 'Tích chọn các form nhận khách bên dưới. Khách mới gửi sẽ vào thẳng Sổ khách SaleOto kèm thông báo đẩy tức thì.', 'saleoto-lead-sync' ); ?>
					</div>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'saleoto_lead_save' ); ?>
				<input type="hidden" name="action" value="saleoto_lead_save">

				<div class="saleoto-lead-card">
					<h2><?php esc_html_e( '1. Kết nối tài khoản SaleOto', 'saleoto-lead-sync' ); ?></h2>

					<?php
					if ( SaleOto_Lead_Core::ready() ) :
						$ok  = ! empty( $last['ok'] );
						$cho = in_array( (string) ( $last['code'] ?? '' ), array( 'cho', 'xdh_wl_cho' ), true );
						if ( empty( $last['luc'] ) ) {
							$status_text = __( 'Chưa kiểm tra — hãy bấm "Kiểm tra kết nối".', 'saleoto-lead-sync' );
						} else {
							$base_msg = $ok
								/* translators: %s: salesperson name in SaleOto */
								? sprintf( __( 'Đã kết nối. Khách mới vào thẳng sổ khách của %s trong SaleOto.', 'saleoto-lead-sync' ), $last['sale'] ?: __( 'tài khoản của bạn', 'saleoto-lead-sync' ) )
								: ( $last['msg'] ?: __( 'Lỗi kết nối.', 'saleoto-lead-sync' ) );
							/* translators: 1: status message, 2: formatted date/time */
							$status_text = sprintf( __( '%1$s (kiểm tra lúc %2$s)', 'saleoto-lead-sync' ), $base_msg, wp_date( 'd/m H:i', (int) $last['luc'] ) );
						}
						if ( ! empty( $send['luc'] ) ) {
							$status_text .= ' · ' . sprintf(
								/* translators: 1: formatted date/time, 2: delivery outcome */
								__( 'Lần gửi gần nhất %1$s: %2$s.', 'saleoto-lead-sync' ),
								wp_date( 'd/m H:i', (int) $send['luc'] ),
								! empty( $send['ok'] ) ? __( 'thành công', 'saleoto-lead-sync' ) : (string) $send['msg']
							);
						}
						?>
						<div class="notice notice-<?php echo esc_attr( $ok ? 'success' : ( $cho ? 'warning' : 'error' ) ); ?> inline saleoto-lead-status">
							<p><b><?php esc_html_e( 'Trạng thái:', 'saleoto-lead-sync' ); ?></b> <?php echo esc_html( $status_text ); ?></p>
						</div>
					<?php endif; ?>

					<?php
					if ( $queue ) :
						$last_item = end( $queue );
						$last_err  = is_array( $last_item ) ? (string) ( $last_item['err'] ?? '' ) : '';
						?>
						<p>
							<b>
								<?php
								/* translators: %d: number of queued leads */
								echo esc_html( sprintf( __( '%d khách đang chờ gửi lại', 'saleoto-lead-sync' ), count( $queue ) ) );
								?>
							</b>
							<?php if ( '' !== $last_err ) : ?>
								<?php echo esc_html( ' – ' . $last_err ); ?>
							<?php endif; ?>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=saleoto_lead_flush' ), 'saleoto_lead_flush' ) ); ?>">
								<?php esc_html_e( 'Gửi lại ngay', 'saleoto-lead-sync' ); ?>
							</a>
						</p>
					<?php endif; ?>

					<table class="form-table saleoto-lead-table" role="presentation">
						<tr>
							<th scope="row"><label for="saleoto-lead-key"><?php esc_html_e( 'Khóa nhận khách', 'saleoto-lead-sync' ); ?></label></th>
							<td>
								<input id="saleoto-lead-key" type="text" class="regular-text code saleoto-lead-key" name="saleoto_lead[key]" value="<?php echo esc_attr( SaleOto_Lead_Core::mask_key( (string) $opt['key'] ) ); ?>" placeholder="xdhl_…" autocomplete="off" spellcheck="false">
								<?php if ( SaleOto_Lead_Core::ready() ) : ?>
									<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=saleoto_lead_check' ), 'saleoto_lead_check' ) ); ?>">
										<?php esc_html_e( 'Kiểm tra kết nối', 'saleoto-lead-sync' ); ?>
									</a>
								<?php endif; ?>
								<p class="description">
									<?php
									echo wp_kses(
										sprintf(
											/* translators: %s: current website domain */
											__( 'Khóa này gắn riêng với tên miền <b>%s</b>. Nhập dấu <code>-</code> rồi lưu để gỡ khóa. Email thông báo form hiện có của website không bị ảnh hưởng.', 'saleoto-lead-sync' ),
											esc_html( $domain )
										),
										array(
											'b'    => array(),
											'code' => array(),
										)
									);
									?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<div class="saleoto-lead-card">
					<h2><?php esc_html_e( '2. Form cần đồng bộ', 'saleoto-lead-sync' ); ?></h2>
					<p class="saleoto-lead-muted">
						<?php esc_html_e( 'Số điện thoại, tên khách và dòng xe được tự động nhận diện. Các trường còn lại sẽ gửi kèm trong ghi chú. Bạn có thể chọn cột thủ công nếu form có nhiều ô nhập số.', 'saleoto-lead-sync' ); ?>
					</p>

					<?php if ( ! $active_p ) : ?>
						<p>
							<?php esc_html_e( 'Chưa có plugin form nào được hỗ trợ đang kích hoạt. Hỗ trợ: Contact Form 7, WPForms, Fluent Forms, Elementor Pro Forms, Gravity Forms, Forminator, Ninja Forms, JetFormBuilder, Formidable Forms và MetForm.', 'saleoto-lead-sync' ); ?>
						</p>
					<?php else : ?>
						<?php foreach ( $active_p as $pkey => $pinfo ) : ?>
							<?php if ( 'auto' === $pinfo['mode'] && 'elementor' === $pkey ) : ?>
								<div class="saleoto-lead-provider-hd">
									<h3><?php echo esc_html( $pinfo['name'] ); ?></h3>
								</div>
								<table class="form-table saleoto-lead-table" role="presentation">
									<tr>
										<th scope="row"><?php esc_html_e( 'Tự động đồng bộ form', 'saleoto-lead-sync' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="saleoto_lead[auto_all][elementor]" value="1" <?php checked( $opt['auto_all']['elementor'] ?? '1', '1' ); ?>>
												<?php esc_html_e( 'Tự động đồng bộ mọi Elementor Pro Form có chứa số điện thoại', 'saleoto-lead-sync' ); ?>
											</label>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="saleoto-lead-el-skip"><?php esc_html_e( 'Bỏ qua form có tên chứa', 'saleoto-lead-sync' ); ?></label></th>
										<td>
											<input id="saleoto-lead-el-skip" type="text" class="regular-text saleoto-lead-wide-input" name="saleoto_lead[el_skip]" value="<?php echo esc_attr( (string) $opt['el_skip'] ); ?>">
											<p class="description"><?php esc_html_e( 'Các từ khóa cách nhau bởi dấu phẩy (VD: tuyển dụng, nội bộ). Các form Elementor khớp từ khóa sẽ được bỏ qua.', 'saleoto-lead-sync' ); ?></p>
										</td>
									</tr>
								</table>
							<?php
							else :
								$forms   = SaleOto_Lead_Integrations::get_forms( $pkey );
								$enabled = array_map( 'strval', (array) ( $opt['enabled'][ $pkey ] ?? array() ) );
								?>
								<div class="saleoto-lead-provider-hd">
									<h3>
										<?php echo esc_html( $pinfo['name'] ); ?>
										<span class="saleoto-lead-muted">
											<?php
											/* translators: %d: number of forms */
											echo esc_html( sprintf( __( '(%d form)', 'saleoto-lead-sync' ), count( $forms ) ) );
											?>
										</span>
									</h3>
									<?php if ( $forms ) : ?>
										<button type="button" class="button button-small saleoto-lead-toggle-all" data-group="<?php echo esc_attr( $pkey ); ?>">
											<?php esc_html_e( 'Chọn / Bỏ chọn tất cả', 'saleoto-lead-sync' ); ?>
										</button>
									<?php endif; ?>
								</div>
								<?php if ( ! $forms ) : ?>
									<p class="saleoto-lead-muted"><?php esc_html_e( 'Chưa tìm thấy form nào đang xuất bản.', 'saleoto-lead-sync' ); ?></p>
								<?php else : ?>
									<table class="widefat striped saleoto-lead-forms-table">
										<thead>
											<tr>
												<th class="saleoto-lead-col-cb"><?php esc_html_e( 'Đồng bộ', 'saleoto-lead-sync' ); ?></th>
												<th class="saleoto-lead-col-name"><?php esc_html_e( 'Biểu mẫu (Form)', 'saleoto-lead-sync' ); ?></th>
												<th><?php esc_html_e( 'Trường SĐT', 'saleoto-lead-sync' ); ?></th>
												<th><?php esc_html_e( 'Trường Họ tên', 'saleoto-lead-sync' ); ?></th>
												<th><?php esc_html_e( 'Trường Dòng xe', 'saleoto-lead-sync' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php
											foreach ( $forms as $fid => $form ) :
												$fid_s  = (string) $fid;
												$map    = (array) ( $opt['map'][ $pkey ][ $fid_s ] ?? array() );
												$fields = (array) ( $form['fields'] ?? array() );
												?>
												<tr>
													<td>
														<input type="checkbox" class="saleoto-lead-cb-<?php echo esc_attr( $pkey ); ?>" name="saleoto_lead[forms][<?php echo esc_attr( $pkey ); ?>][<?php echo esc_attr( $fid_s ); ?>][on]" value="1" <?php checked( in_array( $fid_s, $enabled, true ), true ); ?>>
													</td>
													<td>
														<b><?php echo esc_html( $form['title'] ); ?></b>
														<small class="saleoto-lead-muted">#<?php echo esc_html( $fid_s ); ?></small>
													</td>
													<td><?php self::render_field_select( $pkey, $fid_s, 'phone', $fields, $map ); ?></td>
													<td><?php self::render_field_select( $pkey, $fid_s, 'name', $fields, $map ); ?></td>
													<td><?php self::render_field_select( $pkey, $fid_s, 'car', $fields, $map ); ?></td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								<?php endif; ?>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>

					<p class="saleoto-lead-submit">
						<?php submit_button( __( 'Lưu cài đặt', 'saleoto-lead-sync' ), 'primary', 'submit', false ); ?>
					</p>
				</div>
			</form>

			<div class="saleoto-lead-card">
				<div class="saleoto-lead-provider-hd saleoto-lead-provider-hd--top">
					<h2><?php esc_html_e( '3. Lịch sử gửi gần đây (20 lượt cuối)', 'saleoto-lead-sync' ); ?></h2>
					<?php if ( $logs ) : ?>
						<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=saleoto_lead_clear_log' ), 'saleoto_lead_clear_log' ) ); ?>">
							<?php esc_html_e( 'Xóa nhật ký', 'saleoto-lead-sync' ); ?>
						</a>
					<?php endif; ?>
				</div>
				<?php if ( ! $logs ) : ?>
					<p class="saleoto-lead-muted"><?php esc_html_e( 'Chưa có lượt gửi khách nào.', 'saleoto-lead-sync' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th class="saleoto-lead-col-time"><?php esc_html_e( 'Thời gian', 'saleoto-lead-sync' ); ?></th>
								<th><?php esc_html_e( 'Biểu mẫu', 'saleoto-lead-sync' ); ?></th>
								<th class="saleoto-lead-col-phone"><?php esc_html_e( 'SĐT (đã che)', 'saleoto-lead-sync' ); ?></th>
								<th class="saleoto-lead-col-status"><?php esc_html_e( 'Trạng thái', 'saleoto-lead-sync' ); ?></th>
								<th><?php esc_html_e( 'Chi tiết', 'saleoto-lead-sync' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $logs as $entry ) : ?>
								<tr>
									<td><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) ( $entry['luc'] ?? 0 ) ) ); ?></td>
									<td><?php echo esc_html( (string) ( $entry['form'] ?? '' ) ); ?></td>
									<td><code><?php echo esc_html( (string) ( $entry['sdt'] ?? '***' ) ); ?></code></td>
									<td>
										<span class="saleoto-lead-badge <?php echo ! empty( $entry['ok'] ) ? 'saleoto-lead-ok' : 'saleoto-lead-err'; ?>">
											<?php echo ! empty( $entry['ok'] ) ? esc_html__( 'Đã gửi', 'saleoto-lead-sync' ) : esc_html__( 'Thất bại', 'saleoto-lead-sync' ); ?>
										</span>
									</td>
									<td><?php echo esc_html( (string) ( $entry['msg'] ?? '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="saleoto-lead-card">
				<details>
					<summary class="saleoto-lead-summary"><?php esc_html_e( 'Dành cho lập trình viên & Form tùy chỉnh', 'saleoto-lead-sync' ); ?></summary>
					<p class="saleoto-lead-muted"><?php esc_html_e( 'Với form HTML tự viết hoặc plugin chưa nằm trong danh sách hỗ trợ, hãy gọi hàm sau khi khách gửi form hợp lệ:', 'saleoto-lead-sync' ); ?></p>
					<pre class="saleoto-lead-pre">if ( function_exists( 'saleoto_lead_send' ) ) {
    saleoto_lead_send( array(
        'sdt'     => '0912345678',
        'ten'     => 'Nguyễn Văn A',
        'xe'      => 'Mazda CX-5',
        'form'    => 'Form báo giá trang chủ',
        'y_dinh'  => 'Báo giá',
        'ghi_chu' => 'Trả góp 80%',
    ) );
}</pre>
				</details>
			</div>
		</div>
		<?php
	}
}

SaleOto_Lead_Admin::init();
