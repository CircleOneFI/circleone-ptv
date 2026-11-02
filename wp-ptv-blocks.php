<?php

/**
 * Plugin Name:       PTV Blocks
 * Description:       Hakee Suomi.fi-palvelutietovarannon (PTV, rajapintaversio 12) palvelut WordPressiin ja tarjoaa lohkon palvelun tietojen näyttämiseen.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.4
 * Author:            CircleOne
 * Author URI:        https://circleone.fi/
 * License:           CircleOne Source Available License 1.0
 * License URI:       https://github.com/teemujonkkari/wp-ptv-blocks/blob/main/LICENSE
 * Text Domain:       wp-ptv-blocks
 * Update URI:        false
 *
 * @package WpPtvBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PTV_BLOCKS_VERSION', '0.1.0' );
define( 'PTV_BLOCKS_FILE', __FILE__ );
define( 'PTV_BLOCKS_DIR', __DIR__ );
define( 'PTV_BLOCKS_URL', plugin_dir_url( __FILE__ ) );

require_once PTV_BLOCKS_DIR . '/includes/class-ptv-logger.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-settings.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-api-client.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-store.php';
require_once PTV_BLOCKS_DIR . '/includes/enum-ptv-sync-mode.php';
require_once PTV_BLOCKS_DIR . '/includes/enum-ptv-sync-step.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-sync.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-lang.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-codes.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-markdown.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-hours.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-translator.php';
require_once PTV_BLOCKS_DIR . '/includes/enum-ptv-channel-type.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-html.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-channel-renderer.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-renderer.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-admin.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-admin-columns.php';
require_once PTV_BLOCKS_DIR . '/includes/class-ptv-capabilities.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PTV_BLOCKS_DIR . '/includes/class-ptv-cli.php';
}

/**
 * Register the block category used by all PTV blocks.
 */
function ptv_blocks_register_block_category( array $categories ): array {
	return array_merge(
		array(
			array(
				'slug'  => 'ptv',
				'title' => __( 'Palvelutietovaranto', 'wp-ptv-blocks' ),
				'icon'  => 'building',
			),
		),
		$categories
	);
}
add_filter( 'block_categories_all', 'ptv_blocks_register_block_category' );

/**
 * Register blocks from the build manifest.
 */
function ptv_blocks_init(): void {
	$build = PTV_BLOCKS_DIR . '/build';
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
add_action( 'init', 'ptv_blocks_init' );

add_action( 'init', array( 'Ptv_Store', 'register_post_types' ) );
add_action( 'init', array( 'Ptv_Sync', 'register_hooks' ) );
add_action( 'init', array( 'Ptv_Capabilities', 'register' ) );
add_action( 'admin_menu', array( 'Ptv_Admin', 'register_menu' ) );
add_action( 'admin_init', array( 'Ptv_Admin', 'register_settings' ) );
add_action( 'admin_init', array( 'Ptv_Admin_Columns', 'register' ) );
add_action( 'admin_notices', array( 'Ptv_Admin', 'maybe_show_notices' ) );
add_action( 'admin_post_ptv_sync_now', array( 'Ptv_Admin', 'handle_sync_now' ) );
add_action( 'admin_post_ptv_cancel_sync', array( 'Ptv_Admin', 'handle_cancel_sync' ) );

register_activation_hook( __FILE__, array( 'Ptv_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ptv_Sync', 'deactivate' ) );
