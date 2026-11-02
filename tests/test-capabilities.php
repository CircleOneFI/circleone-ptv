<?php
declare(strict_types=1);

test(
	'capabilities: synced PTV posts cannot be edited or deleted in wp-admin',
	function () {
		$GLOBALS['ptv_test_post_type_of'] = array(
			7 => 'ptv_service',
			8 => 'ptv_channel',
			9 => 'page',
		);
		assert_same( array( 'do_not_allow' ), Ptv_Capabilities::map_meta_cap( array( 'edit_published_posts' ), 'edit_post', 1, array( 7 ) ) );
		assert_same( array( 'do_not_allow' ), Ptv_Capabilities::map_meta_cap( array( 'delete_published_posts' ), 'delete_post', 1, array( 8 ) ) );
		assert_same( array( 'edit_pages' ), Ptv_Capabilities::map_meta_cap( array( 'edit_pages' ), 'edit_post', 1, array( 9 ) ), 'other posts untouched' );
		assert_same( array( 'read' ), Ptv_Capabilities::map_meta_cap( array( 'read' ), 'read_post', 1, array( 7 ) ), 'reading is allowed' );
		unset( $GLOBALS['ptv_test_post_type_of'] );
	}
);
