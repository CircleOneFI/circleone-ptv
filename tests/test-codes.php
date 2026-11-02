<?php
declare(strict_types=1);

test(
	'codes: names resolve by list, code and language with fallbacks',
	function () {
		$GLOBALS['ptv_test_options']['ptv_codes'] = array(
			'municipality' => array(
				'783' => array(
					'fi' => 'Säkylä',
					'sv' => 'Säkylä',
				),
			),
			'language'     => array(
				'fi' => array(
					'fi' => 'suomi',
					'sv' => 'finska',
					'en' => 'Finnish',
				),
				'ru' => array( 'fi' => 'venäjä' ),
			),
		);
		assert_same( 'Säkylä', Ptv_Codes::name( 'municipality', '783', 'fi' ) );
		assert_same( 'Finnish', Ptv_Codes::name( 'language', 'fi', 'en' ) );
		assert_same( 'venäjä', Ptv_Codes::name( 'language', 'ru', 'en' ), 'missing en falls back to fi' );
		assert_same( '999', Ptv_Codes::name( 'municipality', '999', 'fi' ), 'unknown code returns the code itself' );
		unset( $GLOBALS['ptv_test_options']['ptv_codes'] );
	}
);

test(
	'codes: store_list replaces one list and keeps the others',
	function () {
		$GLOBALS['ptv_test_options']['ptv_codes'] = array( 'language' => array( 'fi' => array( 'fi' => 'suomi' ) ) );
		Ptv_Codes::store_list(
			'region',
			array(
				array(
					'code' => '04',
					'name' => array( 'fi' => 'Satakunta' ),
				),
			)
		);
		assert_same( 'Satakunta', Ptv_Codes::name( 'region', '04', 'fi' ) );
		assert_same( 'suomi', Ptv_Codes::name( 'language', 'fi', 'fi' ) );
		unset( $GLOBALS['ptv_test_options']['ptv_codes'] );
	}
);
