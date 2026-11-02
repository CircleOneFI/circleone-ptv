<?php
declare(strict_types=1);

test(
	'translator: collect, get_path and set_path with wildcards',
	function () {
		$data  = array(
			'serviceHours' => array(
				'hours' => array(
					array(
						'heading'     => array( 'fi' => 'Kesä' ),
						'weeklyHours' => array( 'monday' => array( 'hours' => array( array( 'additionalInformation' => array( 'fi' => 'Vain ajanvarauksella' ) ) ) ) ),
					),
					array( 'heading' => array() ),
				),
			),
		);
		$found = Ptv_Translator::collect( $data, explode( '.', 'serviceHours.hours.*.heading' ) );
		assert_same( 2, count( $found ) );
		assert_same( array( 'serviceHours', 'hours', '0', 'heading' ), $found[0][0] );
		assert_same( array( 'fi' => 'Kesä' ), $found[0][1] );
		$deep = Ptv_Translator::collect( $data, explode( '.', 'serviceHours.hours.*.weeklyHours.*.hours.*.additionalInformation' ) );
		assert_same( 1, count( $deep ) );
		assert_same( 'Vain ajanvarauksella', $deep[0][1]['fi'] );
		assert_same( array(), Ptv_Translator::collect( $data, explode( '.', 'location.streetAddresses.*.additionalInformation' ) ) );
		Ptv_Translator::set_path(
			$data,
			array( 'serviceHours', 'hours', '0', 'heading' ),
			array(
				'fi' => 'Kesä',
				'uk' => 'Літо',
			)
		);
		assert_same( 'Літо', Ptv_Translator::get_path( $data, array( 'serviceHours', 'hours', '0', 'heading', 'uk' ) ) );
	}
);

test(
	'translator: apply injects map translations without overriding PTV languages',
	function () {
		$data = array(
			'serviceHours' => array(
				'hours' => array(
					array(
						'heading' => array(
							'fi' => 'Kesä',
							'uk' => 'Ihmisen',
						),
					),
				),
			),
			'location'     => array( 'streetAddresses' => array( array( 'additionalInformation' => array( 'fi' => 'Sisäpiha' ) ) ) ),
		);
		$mt   = array(
			'uk' => array(
				'maps' => array(
					'serviceHours.hours.0.heading' => 'Кінь',
					'location.streetAddresses.0.additionalInformation' => 'Внутрішній двір',
					'missing.path'                 => 'x',
				),
			),
		);
		$out  = Ptv_Translator::apply( $data, $mt );
		assert_same( 'Ihmisen', $out['serviceHours']['hours'][0]['heading']['uk'], 'existing uk kept' );
		assert_same( 'Внутрішній двір', $out['location']['streetAddresses'][0]['additionalInformation']['uk'] );
		assert_same( false, isset( $out['missing'] ) );
	}
);

test(
	'translator: apply_connection injects fields as machine version and maps',
	function () {
		$connection = array(
			'serviceChannelContentId' => 'ch-1',
			'languageVersions'        => array( 'fi' => array( 'description' => 'Vain tiistaisin.' ) ),
			'serviceHours'            => array( 'hours' => array( array( 'heading' => array( 'fi' => 'Tiistaiaukiolo' ) ) ) ),
		);
		$mt         = array(
			'uk' => array(
				'connections' => array(
					'ch-1' => array(
						'fields' => array( 'description' => '<p>Тільки по вівторках.</p>' ),
						'maps'   => array( 'serviceHours.hours.0.heading' => 'Вівторок' ),
					),
				),
			),
		);
		$out        = Ptv_Translator::apply_connection( $connection, $mt );
		assert_same( '<p>Тільки по вівторках.</p>', $out['languageVersions']['uk']['description'] );
		assert_same( true, $out['languageVersions']['uk']['_machine'] );
		assert_same( 'Вівторок', $out['serviceHours']['hours'][0]['heading']['uk'] );
		assert_same( 'Vain tiistaisin.', $out['languageVersions']['fi']['description'] );
	}
);

test(
	'translator: source_language prefers fi and respects name requirement',
	function () {
		assert_same(
			'sv',
			Ptv_Translator::source_language(
				array(
					'sv' => array( 'name' => 'X' ),
					'en' => array( 'name' => 'Y' ),
				)
			)
		);
		assert_same( null, Ptv_Translator::source_language( array( 'fi' => array( 'summary' => 'no name' ) ) ) );
		assert_same( 'fi', Ptv_Translator::source_language( array( 'fi' => array( 'summary' => 'no name' ) ), false ) );
	}
);
