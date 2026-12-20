<?php

/**
 * Plugin Name:       CircleOne PTV-palvelut
 * Description:       Hakee Suomi.fi-palvelutietovarannon (PTV, rajapintaversio 12) palvelut WordPressiin ja tarjoaa lohkon palvelun tietojen näyttämiseen.
 * Version:           0.3.0
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            CircleOne
 * Author URI:        https://circleone.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       circleone-ptv
 * Update URI:        https://github.com/CircleOneFI/circleone-ptv
 *
 * Copyright (C) 2026 CircleOne / Teemu Jönkkäri
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIRCLEONE_PTV_VERSION', '0.3.0' );
define( 'CIRCLEONE_PTV_FILE', __FILE__ );
define( 'CIRCLEONE_PTV_DIR', __DIR__ );
define( 'CIRCLEONE_PTV_URL', plugin_dir_url( __FILE__ ) );

require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-logger.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-settings.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-api-client.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-store.php';
require_once CIRCLEONE_PTV_DIR . '/includes/enum-ptv-sync-mode.php';
require_once CIRCLEONE_PTV_DIR . '/includes/enum-ptv-sync-step.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-sync.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-lang.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-codes.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-markdown.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-hours.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-translator.php';
require_once CIRCLEONE_PTV_DIR . '/includes/enum-ptv-channel-type.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-html.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-phone.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-channel-renderer.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-renderer.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-admin.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-admin-columns.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-capabilities.php';
require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-updater.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once CIRCLEONE_PTV_DIR . '/includes/class-ptv-cli.php';
}

/**
 * Register the block category used by all PTV blocks.
 */
function circleone_ptv_register_block_category( array $categories ): array {
	return array_merge(
		array(
			array(
				'slug'  => 'ptv',
				'title' => __( 'Palvelutietovaranto', 'circleone-ptv' ),
				'icon'  => 'building',
			),
		),
		$categories
	);
}
add_filter( 'block_categories_all', 'circleone_ptv_register_block_category' );

/**
 * Register blocks from the build manifest.
 */
function circleone_ptv_init(): void {
	$build = CIRCLEONE_PTV_DIR . '/build';
	if ( ! file_exists( $build . '/blocks-manifest.php' ) ) {
		return;
	}
	if ( function_exists( 'wp_register_block_types_from_metadata_collection' ) ) {
		wp_register_block_types_from_metadata_collection( $build, $build . '/blocks-manifest.php' );
		return;
	}
	if ( function_exists( 'wp_register_block_metadata_collection' ) ) {
		wp_register_block_metadata_collection( $build, $build . '/blocks-manifest.php' );
	}
	$manifest = require $build . '/blocks-manifest.php';
	foreach ( array_keys( $manifest ) as $block_type ) {
		register_block_type( $build . '/' . $block_type );
	}
}
add_action( 'init', 'circleone_ptv_init' );

add_action( 'init', array( 'Ptv_Store', 'register_post_types' ) );
add_action( 'init', array( 'Ptv_Sync', 'register_hooks' ) );
add_action( 'init', array( 'Ptv_Capabilities', 'register' ) );
add_action( 'admin_menu', array( 'Ptv_Admin', 'register_menu' ) );
add_action( 'admin_init', array( 'Ptv_Admin', 'register_settings' ) );
add_action( 'admin_init', array( 'Ptv_Admin_Columns', 'register' ) );
add_action( 'admin_notices', array( 'Ptv_Admin', 'maybe_show_notices' ) );
add_action( 'admin_post_ptv_sync_now', array( 'Ptv_Admin', 'handle_sync_now' ) );
add_action( 'admin_post_ptv_cancel_sync', array( 'Ptv_Admin', 'handle_cancel_sync' ) );

// Updates come from the releases of the public GitHub repository named in the Update URI header.
( new Ptv_Updater( __FILE__, 'CircleOneFI/circleone-ptv' ) )->register();

register_activation_hook( __FILE__, array( 'Ptv_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ptv_Sync', 'deactivate' ) );
