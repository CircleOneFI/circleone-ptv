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
		assert_same( '', Ptv_Codes::name( 'municipality', '999', 'fi' ), 'a code without a name gives nothing: readers never see raw codes' );
		assert_same( 'suomi', Ptv_Codes::names( 'language', array( 'fi', 'xx', 'fi' ), 'fi' ), 'unnamed codes and repeats are left out of a list of names' );
		assert_same( '', Ptv_Codes::names( 'language', array( 'xx' ), 'fi' ) );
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

test(
	'codes: an empty list is not stored over the names already here',
	function () {
		$GLOBALS['ptv_test_options']['ptv_codes'] = array( 'region' => array( '04' => array( 'fi' => 'Satakunta' ) ) );
		assert_same( 0, Ptv_Codes::store_list( 'region', array() ) );
		assert_same( 'Satakunta', Ptv_Codes::name( 'region', '04', 'fi' ) );
		unset( $GLOBALS['ptv_test_options']['ptv_codes'] );
	}
);

test(
	'codes: status tells whether every list is loaded and when',
	function () {
		$GLOBALS['ptv_test_options']['ptv_codes'] = array( 'organization' => array( 'org-1' => array( 'fi' => 'Säkylän kunta' ) ) );
		$status                                   = Ptv_Codes::status();
		assert_same( false, $status['loaded'], 'organisation names alone are not the code lists' );
		assert_same( 0, $status['updated_at'] );
		assert_same( array( 'language', 'municipality', 'region', 'wellbeing', 'postal' ), $status['missing'] );

		foreach ( array( 'language', 'municipality', 'region', 'wellbeing' ) as $list ) {
			Ptv_Codes::store_names( $list, array( 'x' => array( 'fi' => 'nimi' ) ) );
		}
		$status = Ptv_Codes::status();
		assert_same( false, $status['loaded'] );
		assert_same( array( 'postal' ), $status['missing'] );

		$before = time();
		Ptv_Codes::store_names( 'postal', array( '27800' => array( 'fi' => 'SÄKYLÄ' ) ) );
		$status = Ptv_Codes::status();
		assert_same( true, $status['loaded'] );
		assert_same( array(), $status['missing'] );
		assert_same( true, $status['updated_at'] >= $before );
		unset( $GLOBALS['ptv_test_options']['ptv_codes'] );
	}
);
