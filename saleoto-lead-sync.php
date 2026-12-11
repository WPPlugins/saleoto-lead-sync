<?php
/**
 * Plugin Name:       SaleOto Lead Sync
 * Plugin URI:        https://saleoto.com/
 * Description:       Đồng bộ khách hàng từ các form phổ biến trên WordPress trực tiếp về app SaleOto CRM kèm thông báo đẩy tức thì và bảo mật HMAC-SHA256.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            VinhXD
 * Author URI:        https://vinhxd.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       saleoto-lead-sync
 */

defined( 'ABSPATH' ) || exit;

define( 'SALEOTO_LEAD_VERSION', '1.0.1' );
define( 'SALEOTO_LEAD_FILE', __FILE__ );
define( 'SALEOTO_LEAD_DIR', plugin_dir_path( __FILE__ ) );
define( 'SALEOTO_LEAD_URL', plugin_dir_url( __FILE__ ) );

require_once SALEOTO_LEAD_DIR . 'inc/core.php';
require_once SALEOTO_LEAD_DIR . 'inc/integrations.php';
if ( is_admin() ) {
	require_once SALEOTO_LEAD_DIR . 'inc/admin.php';
}

SaleOto_Lead_Core::init();
SaleOto_Lead_Integrations::init();

register_deactivation_hook( __FILE__, array( 'SaleOto_Lead_Core', 'deactivate' ) );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=saleoto-lead' ) ) . '">' . esc_html__( 'Cài đặt', 'saleoto-lead-sync' ) . '</a>'
		);
		return $links;
	}
);

/**
 * Send a custom lead to the SaleOto app.
 *
 * Example:
 * saleoto_lead_send( array(
 *     'sdt'     => '0912345678',
 *     'ten'     => 'Nguyễn Văn A',
 *     'xe'      => 'Mazda CX-5',
 *     'form'    => 'Form báo giá trang chủ',
 *     'ghi_chu' => 'Tư vấn trả góp 80%',
 * ) );
 *
 * @param array $data Lead fields.
 * @return bool True if queued for delivery.
 */
function saleoto_lead_send( $data ) {
	return SaleOto_Lead_Core::send_custom( (array) $data );
}
