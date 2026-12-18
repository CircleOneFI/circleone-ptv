<?php

/**
 * Remove all plugin data on uninstall.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-ptv-settings.php';
require_once __DIR__ . '/includes/class-ptv-store.php';
require_once __DIR__ . '/includes/enum-ptv-sync-mode.php';
require_once __DIR__ . '/includes/enum-ptv-sync-step.php';
require_once __DIR__ . '/includes/class-ptv-sync.php';

Ptv_Sync::deactivate();
Ptv_Store::register_post_types();
Ptv_Store::delete_all();

delete_option( Ptv_Settings::OPTION );
delete_option( Ptv_Sync::STATE_OPTION );
delete_option( 'ptv_last_sync' );
delete_option( 'ptv_postal_codes' );
delete_option( 'ptv_codes' );
delete_option( 'ptv_sync_lock' );
delete_option( 'ptv_sync_cancel' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ptv_org_%' OR option_name LIKE '_transient_timeout_ptv_org_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
