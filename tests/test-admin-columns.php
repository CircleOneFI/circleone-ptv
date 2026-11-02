<?php
declare(strict_types=1);

function admin_columns_service(): int {
	Ptv_Store::reset();
	return Ptv_Store::put(
		Ptv_Store::CPT_SERVICE,
		array(
			'contentId'             => '66666666-6666-6666-6666-666666666666',
			'organizationContentId' => '99999999-9999-9999-9999-999999999999',
			'publishedAt'           => '2026-03-05T10:15:00.000Z',
			'languageVersions'      => array(
				'fi' => array( 'name' => 'Kirjasto' ),
				'sv' => array( 'name' => 'Bibliotek' ),
			),
		)
	);
}

test(
	'admin columns: PTV languages lists the human written language versions',
	function () {
		$post_id = admin_columns_service();
		assert_same( 'fi, sv', Ptv_Admin_Columns::value( 'ptv_languages', $post_id ) );
	}
);

test(
	'admin columns: machine translated languages with translation date',
	function () {
		$post_id = admin_columns_service();
		assert_same( '', Ptv_Admin_Columns::value( 'ptv_machine', $post_id ), 'nothing translated yet' );
		Ptv_Store::put_mt(
			Ptv_Store::CPT_SERVICE,
			'66666666-6666-6666-6666-666666666666',
			array(
				'uk' => array(
					'fields'        => array( 'name' => 'Бібліотека' ),
					'translated_at' => mktime( 12, 0, 0, 10, 31, 2026 ),
				),
				'en' => array(
					'fields'        => array( 'name' => 'Library' ),
					'translated_at' => mktime( 12, 0, 0, 10, 30, 2026 ),
				),
			)
		);
		assert_same( 'uk (31.10.2026), en (30.10.2026)', Ptv_Admin_Columns::value( 'ptv_machine', $post_id ) );
	}
);

test(
	'admin columns: organisation name from synced codes, empty while unknown',
	function () {
		$post_id = admin_columns_service();
		assert_same( '', Ptv_Admin_Columns::value( 'ptv_organization', $post_id ), 'name not fetched yet' );
		$GLOBALS['ptv_test_options']['ptv_codes']['organization'] = array(
			'99999999-9999-9999-9999-999999999999' => array(
				'fi' => 'Porin kaupunki',
				'sv' => 'Björneborgs stad',
			),
		);
		assert_same( 'Porin kaupunki', Ptv_Admin_Columns::value( 'ptv_organization', $post_id ) );
		unset( $GLOBALS['ptv_test_options']['ptv_codes']['organization'] );
	}
);

test(
	'admin columns: publication date of the PTV version',
	function () {
		$post_id = admin_columns_service();
		assert_same( '5.3.2026', Ptv_Admin_Columns::value( 'ptv_published', $post_id ) );
	}
);
