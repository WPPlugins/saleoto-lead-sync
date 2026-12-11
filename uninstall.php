<?php
/**
 * Uninstall cleanup for SaleOto Lead Sync.
 *
 * @package SaleOto_Lead
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'saleoto_lead_opt' );
delete_option( 'saleoto_lead_q' );
delete_option( 'saleoto_lead_log' );
delete_transient( 'saleoto_lead_lock' );
wp_clear_scheduled_hook( 'saleoto_lead_cron' );
