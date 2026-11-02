<?php
/**
 * Channel fixtures shared by the renderer tests, shaped like PTV v12 responses.
 */

declare(strict_types=1);

/** Service location in Pori with one address, a PO box, phone, email, web page and Monday hours. */
function location_channel(): array {
	return array(
		'contentId'          => '33333333-3333-3333-3333-333333333333',
		'serviceChannelType' => 'ServiceLocation',
		'languageVersions'   => array(
			'fi' => array(
				'name'                     => 'Pääkirjasto',
				'summary'                  => 'Keskustassa.',
				'description'              => null,
				'alternativeName'          => null,
				'isAlternativeNamePrimary' => false,
				'contactEmails'            => array( array( 'email' => 'kirjasto@pori.fi' ) ),
				'contactPhoneNumbers'      => array(
					array(
						'type'                  => 'DomesticPhone',
						'number'                => '044 701 5800',
						'chargeType'            => 'Charged',
						'chargeDescription'     => null,
						'additionalInformation' => null,
					),
				),
				'contactFaxNumbers'        => array(),
				'contactWebPages'          => array(
					array(
						'name' => 'Kirjaston sivut',
						'url'  => 'https://pori.fi/kirjasto',
					),
				),
			),
		),
		'location'           => array(
			'streetAddresses'  => array(
				array(
					'streetName'            => array( 'fi' => 'Gallen-Kallelankatu' ),
					'addressDetail'         => '12',
					'postalCode'            => '28100',
					'additionalInformation' => array(),
					'coordinates'           => array(),
				),
			),
			'otherAddresses'   => array(),
			'foreignAddresses' => array(),
		),
		'contactAddresses'   => array(
			'streetAddresses'        => array(),
			'postOfficeBoxAddresses' => array(
				array(
					'postOfficeBox'         => array( 'fi' => '121' ),
					'postalCode'            => '28100',
					'additionalInformation' => array(),
				),
			),
			'foreignAddresses'       => array(),
		),
		'serviceHours'       => array(
			'hours'               => array( weekly_hours( 'monday', '09:00', '20:00' ) ),
			'holidayServiceHours' => null,
		),
	);
}

/** E-service with a web address and nothing else. */
function eservice_channel(): array {
	return array(
		'contentId'          => '44444444-4444-4444-4444-444444444444',
		'serviceChannelType' => 'EService',
		'languageVersions'   => array(
			'fi' => array(
				'name'                => 'Verkkokirjasto',
				'summary'             => null,
				'description'         => null,
				'webAddress'          => array(
					'url'  => 'https://satakirjastot.finna.fi',
					'name' => null,
				),
				'attachmentLinks'     => array(),
				'supportEmails'       => array(),
				'supportPhoneNumbers' => array(),
			),
		),
		'serviceHours'       => array(
			'hours'               => array(),
			'holidayServiceHours' => null,
		),
	);
}

/** One weekly-until-further-notice service hour for a single weekday. */
function weekly_hours( string $day, string $start, string $end ): array {
	return array(
		'type'                  => 'WeeklyUntilFurtherNoticeServiceHour',
		'heading'               => array(),
		'additionalInformation' => array(),
		'weeklyHours'           => array(
			$day => array(
				'hours' => array(
					array(
						'start'                 => $start,
						'end'                   => $end,
						'openingStatus'         => 'Open',
						'repetition'            => 'Weekly',
						'additionalInformation' => array(),
					),
				),
			),
		),
	);
}

/** Connection with no extra information of its own. */
function empty_connection( string $service_id, string $channel_id ): array {
	return array(
		'serviceContentId'        => $service_id,
		'serviceChannelContentId' => $channel_id,
		'chargeType'              => null,
		'serviceHours'            => array(
			'hours'               => array(),
			'holidayServiceHours' => null,
		),
		'languageVersions'        => array(),
		'contactAddresses'        => array(),
	);
}

/** Postal code and language names the renderer looks up through Ptv_Codes. */
function ptv_codes_fixture(): void {
	$GLOBALS['ptv_test_options']['ptv_codes'] = array(
		'municipality' => array(
			'783' => array( 'fi' => 'Säkylä' ),
			'050' => array( 'fi' => 'Eura' ),
		),
		'language'     => array(
			'fi' => array(
				'fi' => 'suomi',
				'en' => 'Finnish',
			),
			'sv' => array(
				'fi' => 'ruotsi',
				'en' => 'Swedish',
			),
		),
		'postal'       => array(
			'28100' => array(
				'fi' => 'PORI',
				'sv' => 'BJÖRNEBORG',
			),
		),
	);
}

/**
 * Contact rows of a channel card as label => values, in document order,
 * with tags stripped so tests read like the rendered list.
 *
 * @return array<string, string[]>
 */
function contact_rows( string $html ): array {
	$rows = array();
	if ( ! preg_match_all( '#<(dt|dd)[^>]*>(.*?)</\1>#s', $html, $m, PREG_SET_ORDER ) ) {
		return $rows;
	}
	$label = '';
	foreach ( $m as [, $tag, $inner] ) {
		$text = html_entity_decode( trim( strip_tags( $inner ) ), ENT_QUOTES, 'UTF-8' );
		if ( $tag === 'dt' ) {
			$label          = $text;
			$rows[ $label ] = array();
		} else {
			$rows[ $label ][] = $text;
		}
	}
	return $rows;
}
