<?php

/**
 * Keeps synced PTV posts read-only in wp-admin.
 *
 * The sync owns these posts: a manual edit would be overwritten by the next
 * run and a deleted post would only come back in the weekly full sync. The
 * sync itself uses wp_insert_post() and wp_delete_post(), which do not check
 * capabilities, so denying edit_post and delete_post only affects people.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Capabilities {

	private const DENIED = array( 'edit_post', 'delete_post' );

	public static function register(): void {
		add_filter( 'map_meta_cap', array( self::class, 'map_meta_cap' ), 10, 4 );
	}

	/**
	 * @param string[] $caps
	 * @param array    $args Post id first.
	 * @return string[]
	 */
	public static function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		if ( ! in_array( $cap, self::DENIED, true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$type = get_post_type( (int) $args[0] );
		return in_array( $type, array( Ptv_Store::CPT_SERVICE, Ptv_Store::CPT_CHANNEL, Ptv_Store::CPT_GD ), true ) ? array( 'do_not_allow' ) : $caps;
	}
}
