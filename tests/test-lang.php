<?php
declare(strict_types=1);

test(
	'lang: resolve from locale, site default fallback',
	function () {
		$GLOBALS['ptv_test_locale'] = 'sv_SE';
		assert_same( 'sv', Ptv_Lang::resolve() );
		$GLOBALS['ptv_test_locale'] = 'uk';
		assert_same( 'uk', Ptv_Lang::resolve(), 'non-PTV languages are kept as page language' );
		assert_same( array( 'uk', 'fi', 'sv', 'en', 'se', 'smn', 'sms' ), Ptv_Lang::fallbacks( 'uk' ) );
		$GLOBALS['ptv_test_locale'] = 'fi';
	}
);

test(
	'lang: pick version prefers human versions, then machine translations, then fallbacks',
	function () {
		$versions = array(
			'fi' => array( 'name' => 'Suomi' ),
			'sv' => array( 'name' => 'Svenska' ),
		);
		$mt       = array(
			'uk' => array( 'fields' => array( 'name' => 'Українська' ) ),
			'sv' => array( 'fields' => array( 'name' => 'MT svenska' ) ),
		);
		assert_same( 'Svenska', Ptv_Lang::pick_version( $versions, 'sv', $mt )['name'], 'human sv beats machine sv' );
		$uk = Ptv_Lang::pick_version( $versions, 'uk', $mt );
		assert_same( 'Українська', $uk['name'] );
		assert_same( true, $uk['_machine'] );
		assert_same( 'uk', $uk['_lang'] );
		$en = Ptv_Lang::pick_version( $versions, 'en', $mt );
		assert_same( 'Suomi', $en['name'], 'no en: falls back to site default fi' );
		assert_same( null, Ptv_Lang::pick_version( array(), 'fi' ) );
	}
);

test(
	'lang: pick text ignores empty strings',
	function () {
		assert_same(
			'Katu',
			Ptv_Lang::pick_text(
				array(
					'fi' => '',
					'sv' => 'Katu',
				),
				'fi'
			)
		);
		assert_same( '', Ptv_Lang::pick_text( null, 'fi' ) );
	}
);

test(
	'lang: labels follow content language, cached sets for others',
	function () {
		assert_same( 'Palveluajat', Ptv_Lang::label( 'service_hours', 'fi' ) );
		assert_same( 'Servicetider', Ptv_Lang::label( 'service_hours', 'sv' ) );
		assert_same( 'Service hours', Ptv_Lang::label( 'service_hours', 'en' ) );
		assert_same( 'Palveluajat', Ptv_Lang::label( 'service_hours', 'uk' ), 'no cached uk labels: site default fi' );
		$GLOBALS['ptv_test_options']['ptv_labels_uk'] = array( 'service_hours' => 'Години роботи' );
		assert_same( 'Години роботи', Ptv_Lang::label( 'service_hours', 'uk' ) );
		unset( $GLOBALS['ptv_test_options']['ptv_labels_uk'] );
		assert_same( count( Ptv_Lang::label_set( 'fi' ) ), count( Ptv_Lang::label_set( 'en' ) ) );
	}
);

test(
	'lang: without a Polylang request language the rendered post decides (editor preview)',
	function () {
		$GLOBALS['ptv_test_locale']        = 'fi';
		$GLOBALS['ptv_test_post_id']       = 42;
		$GLOBALS['ptv_test_pll_post_lang'] = array( 42 => 'en' );
		assert_same( 'en', Ptv_Lang::resolve(), 'block preview of an English page' );
		$GLOBALS['ptv_test_pll_current'] = 'sv';
		assert_same( 'sv', Ptv_Lang::resolve(), 'request language still wins on the public side' );
		unset( $GLOBALS['ptv_test_pll_current'], $GLOBALS['ptv_test_post_id'], $GLOBALS['ptv_test_pll_post_lang'] );
		assert_same( 'fi', Ptv_Lang::resolve(), 'no post: locale' );
	}
);
