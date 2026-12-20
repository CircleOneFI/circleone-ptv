<?php
declare(strict_types=1);

/*
 * Ptv_Admin::sanitize() is the settings seam. WordPress runs it twice on the
 * first save: update_option() sanitizes, then hands the result to add_option(),
 * which sanitizes it again. It must accept its own output.
 */

function settings_form( array $fields = array() ): array {
	return $fields + array(
		'api_key'          => '',
		'environment'      => 'trn',
		'organization_ids' => "AAAAAAAA-1111-2222-3333-444444444444, bbbbbbbb-1111-2222-3333-444444444444\nnot-a-uuid",
		'default_language' => 'fi',
	);
}

test(
	'admin: organisation ids survive the second sanitize of the first settings save',
	function () {
		$GLOBALS['ptv_test_options'] = array(); // no stored settings yet
		$once                        = Ptv_Admin::sanitize( settings_form() );
		$twice                       = Ptv_Admin::sanitize( $once );
		$ids                         = array( 'aaaaaaaa-1111-2222-3333-444444444444', 'bbbbbbbb-1111-2222-3333-444444444444' );
		assert_same( $ids, $once['organization_ids'] );
		assert_same( $ids, $twice['organization_ids'], 'already normalised ids are kept' );
	}
);

test(
	'admin: sanitize is idempotent for every setting',
	function () {
		$GLOBALS['ptv_test_options'] = array();
		$once                        = Ptv_Admin::sanitize(
			settings_form(
				array(
					'service_collection_id'   => 'CCCCCCCC-1111-2222-3333-444444444444',
					'sync_enabled'            => '1',
					'notify_email'            => 'ptv@example.test',
					'translation_enabled'     => '1',
					'translation_scope'       => 'all',
					'translation_char_budget' => '1200',
				)
			)
		);
		assert_same( $once, Ptv_Admin::sanitize( $once ) );
	}
);

test(
	'admin: the status table tells whether the code lists are loaded and when',
	function () {
		$GLOBALS['ptv_test_options'] = array();
		assert_same( 'Ei ladattu. Seuraava synkronointi hakee ne.', Ptv_Admin::codes_status_text() );

		foreach ( array( 'language', 'municipality', 'region' ) as $list ) {
			Ptv_Codes::store_names( $list, array( 'x' => array( 'fi' => 'nimi' ) ) );
		}
		assert_same( 'Osa puuttuu: hyvinvointialueet, postinumerot. Seuraava synkronointi hakee ne.', Ptv_Admin::codes_status_text() );

		Ptv_Codes::store_names( 'wellbeing', array( 'x' => array( 'fi' => 'nimi' ) ) );
		Ptv_Codes::store_names( 'postal', array( 'x' => array( 'fi' => 'nimi' ) ) );
		assert_same( 'Ladattu ' . wp_date( 'j.n.Y H:i', Ptv_Codes::updated_at() ) . '.', Ptv_Admin::codes_status_text() );
		$GLOBALS['ptv_test_options'] = array();
	}
);
