<?php
declare(strict_types=1);

test(
	'hours: weekly until further notice',
	function () {
		$rows = Ptv_Hours::format(
			array(
				'hours'               => array(
					array(
						'type'                  => 'WeeklyUntilFurtherNoticeServiceHour',
						'heading'               => array( 'fi' => 'Aukioloajat' ),
						'additionalInformation' => array(),
						'weeklyHours'           => array(
							'monday' => array(
								'hours' => array(
									array(
										'start'         => '08:00',
										'end'           => '16:00',
										'openingStatus' => 'Open',
										'repetition'    => 'Weekly',
										'additionalInformation' => array(),
									),
								),
							),
							'friday' => array(
								'hours' => array(
									array(
										'start'         => '08:00',
										'end'           => '12:00',
										'openingStatus' => 'Open',
										'repetition'    => 'Weekly',
										'additionalInformation' => array(),
									),
									array(
										'start'         => '13:00',
										'end'           => '15:00',
										'openingStatus' => 'OpenOnReservation',
										'repetition'    => 'OddWeeks',
										'additionalInformation' => array(),
									),
								),
							),
						),
					),
				),
				'holidayServiceHours' => null,
			),
			'fi'
		);
		assert_same( 1, count( $rows ) );
		assert_same( 'normal', $rows[0]['type'] );
		assert_same( 'Aukioloajat', $rows[0]['heading'] );
		assert_same( 'ma 8.00–16.00', $rows[0]['lines'][0] );
		assert_same( 'pe 8.00–12.00, 13.00–15.00 (avoinna ajanvarauksella) (parittomat viikot)', $rows[0]['lines'][1] );
	}
);

test(
	'hours: date range, continuous and always open',
	function () {
		$rows = Ptv_Hours::format(
			array(
				'hours' => array(
					array(
						'type'                  => 'WeeklyDateRangeServiceHour',
						'fromDate'              => '2026-06-01',
						'toDate'                => '2026-08-31',
						'heading'               => array( 'fi' => 'Kesä' ),
						'additionalInformation' => array(),
						'weeklyHours'           => array(
							'tuesday' => array(
								'hours' => array(
									array(
										'start'         => '09:00',
										'end'           => '15:00',
										'openingStatus' => 'Open',
										'repetition'    => 'Weekly',
										'additionalInformation' => array(),
									),
								),
							),
						),
					),
					array(
						'type'                  => 'ContinuousAlwaysValidServiceHour',
						'openingStatus'         => 'Open',
						'heading'               => array(),
						'additionalInformation' => array(),
					),
					array(
						'type'                  => 'ContinuousWeekdaysUntilFurtherNoticeServiceHour',
						'openingStatus'         => 'Open',
						'heading'               => array(),
						'additionalInformation' => array(),
						'fromDay'               => 'Friday',
						'toDay'                 => 'Monday',
						'fromTime'              => '18:00',
						'toTime'                => '06:00',
					),
				),
			),
			'sv'
		);
		assert_same( 'Kesä 1.6.2026–31.8.2026', $rows[0]['heading'] );
		assert_same( 'tis 9.00–15.00', $rows[0]['lines'][0] );
		assert_same( 'Öppet 24 h', $rows[1]['lines'][0] );
		assert_same( 'fre 18.00 – mån 6.00', $rows[2]['lines'][0] );
	}
);

test(
	'hours: exceptional closed day and holidays',
	function () {
		$rows = Ptv_Hours::format(
			array(
				'hours'               => array(
					array(
						'type'                  => 'ExceptionalDateRangeServiceHour',
						'fromDate'              => '2026-12-23',
						'toDate'                => '2026-12-23',
						'heading'               => array(),
						'additionalInformation' => array( 'fi' => 'Inventaario' ),
						'weeklyHours'           => array(
							'wednesday' => array(
								'hours' => array(
									array(
										'start'         => '00:00',
										'end'           => '00:00',
										'openingStatus' => 'Closed',
										'repetition'    => 'Weekly',
										'additionalInformation' => array(),
									),
								),
							),
						),
					),
				),
				'holidayServiceHours' => array(
					'repetition' => array( 'type' => 'RepetitionEveryYear' ),
					'holidays'   => array(
						array(
							'holidayName' => 'ChristmasEve',
							'hours'       => array(),
						),
						array(
							'holidayName' => 'NewYearDay',
							'hours'       => array(
								array(
									'start'         => '10:00',
									'end'           => '14:00',
									'openingStatus' => 'Open',
									'additionalInformation' => array(),
								),
							),
						),
					),
				),
			),
			'fi'
		);
		assert_same( 'exceptional', $rows[0]['type'] );
		assert_same( 'Poikkeavat palveluajat 23.12.2026', $rows[0]['heading'] );
		assert_same( 'ke Suljettu', $rows[0]['lines'][0] );
		assert_same( 'Inventaario', $rows[0]['info'] );
		assert_same( 'holiday', $rows[1]['type'] );
		assert_same( 'Juhlapyhät (joka vuosi)', $rows[1]['heading'] );
		assert_same( 'Jouluaatto: Suljettu', $rows[1]['lines'][0] );
		assert_same( 'Uudenvuodenpäivä: 10.00–14.00', $rows[1]['lines'][1] );
	}
);

// PTV changelog 17.12.2026: a holiday is either ClosedHoliday (type and name only) or OpenHoliday with hours.
test(
	'hours: closed holiday without an hours list and open holiday',
	function () {
		$rows = Ptv_Hours::format(
			array(
				'hours'               => array(),
				'holidayServiceHours' => array(
					'repetition' => array( 'type' => 'RepetitionEveryYear' ),
					'holidays'   => array(
						array(
							'type'        => 'ClosedHoliday',
							'holidayName' => 'NewYearDay',
						),
						array(
							'type'        => 'OpenHoliday',
							'holidayName' => 'NewYearEve',
							'hours'       => array(
								array(
									'openingStatus' => 'Open',
									'start'         => '12:00',
									'end'           => '15:00',
									'additionalInformation' => array( 'fi' => 'Vain neuvonta' ),
								),
							),
						),
					),
				),
			),
			'fi'
		);
		assert_same( 1, count( $rows ) );
		assert_same( 'holiday', $rows[0]['type'] );
		assert_same( 'Uudenvuodenpäivä: Suljettu', $rows[0]['lines'][0] );
		assert_same( 'Uudenvuodenaatto: 12.00–15.00 Vain neuvonta', $rows[0]['lines'][1] );
	}
);

test(
	'hours: empty input',
	function () {
		assert_same( array(), Ptv_Hours::format( null, 'fi' ) );
		assert_same(
			array(),
			Ptv_Hours::format(
				array(
					'hours'               => array(),
					'holidayServiceHours' => null,
				),
				'fi'
			)
		);
	}
);
