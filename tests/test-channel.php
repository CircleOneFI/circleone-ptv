<?php
declare(strict_types=1);

/*
 * Ptv_Channel_Renderer::render(channel, connection, lang, options, heading, mt)
 * is the channel-card seam: one PTV channel plus its connection in, one card out.
 */

test(
	'channel: service location contacts are listed as web, email, phone, visiting address, postal address',
	function () {
		ptv_codes_fixture();
		$html = Ptv_Channel_Renderer::render( location_channel(), array(), 'fi' );
		assert_same(
			array(
				'Verkkosivu'   => array( 'Kirjaston sivut' ),
				'Sähköposti'   => array( 'kirjasto@pori.fi' ),
				'Puhelin'      => array( '044 701 5800 (paikallisverkkomaksu tai matkapuhelinmaksu)' ),
				'Käyntiosoite' => array( 'Gallen-Kallelankatu 12, 28100 PORI' ),
				'Postiosoite'  => array( 'PL 121, 28100 PORI' ),
			),
			contact_rows( $html )
		);
	}
);

test(
	'channel: connection contacts and hours replace the channel\'s own',
	function () {
		$connection                            = empty_connection( 'svc', '33333333-3333-3333-3333-333333333333' );
		$connection['serviceHours']['hours'][] = weekly_hours( 'tuesday', '10:00', '12:00' );
		$connection['languageVersions']        = array(
			'fi' => array(
				'description'                     => 'Vain tiistaisin.',
				'contactPhoneNumbers'             => array(
					array(
						'type'                  => 'DomesticPhone',
						'number'                => '02 621 5888',
						'chargeType'            => 'Free',
						'chargeDescription'     => null,
						'additionalInformation' => null,
					),
				),
				'contactEmails'                   => array(),
				'contactWebPages'                 => array(),
				'contactFaxNumbers'               => array(),
				'chargeTypeAdditionalInformation' => null,
			),
		);
		$connection['chargeType']              = 'Charged';
		$html                                  = Ptv_Channel_Renderer::render( location_channel(), $connection, 'fi' );
		assert_same(
			array(
				'Puhelin'      => array( '02 621 5888 (maksuton)' ),
				'Käyntiosoite' => array( 'Gallen-Kallelankatu 12, 28100 PORI' ),
			),
			contact_rows( $html ),
			'connection replaces phones, emails, web pages and postal addresses; the visiting address stays'
		);
		assert_contains( 'ti 10.00–12.00', $html );
		assert_not_contains( 'ma 9.00–20.00', $html, 'channel hours replaced by connection hours' );
		assert_contains( '<div class="ptv-channel__connection-description"><p>Vain tiistaisin.</p></div>', $html );
		assert_contains( '<div class="ptv-channel__charge"><p>Palvelu on maksullinen.</p></div>', $html );
	}
);

test(
	'channel: e-service shows requirements, a button and its languages right before the hours',
	function () {
		ptv_codes_fixture();
		$es                             = eservice_channel();
		$es['electronicIdentification'] = 'Required';
		$es['electronicSignature']      = array(
			'type'                       => 'Required',
			'numberOfRequiredSignatures' => 1,
		);
		$es['languageVersions']['fi']['accessibilityClassificationLevel'] = 'PartiallyCompliant';
		$es['serviceLanguages']        = array( 'fi', 'sv' );
		$es['serviceHours']['hours'][] = weekly_hours( 'friday', '08:00', '16:00' );
		$html                          = Ptv_Channel_Renderer::render( $es, array(), 'fi' );
		assert_contains( '<ul class="ptv-channel__requirements"><li>Vaatii tunnistautumisen</li><li>Vaatii sähköisen allekirjoituksen</li><li>Täyttää saavutettavuusvaatimukset osittain</li></ul>', $html );
		assert_contains( '<p class="ptv-channel__action"><a href="https://satakirjastot.finna.fi" class="ptv-button" target="_blank" rel="noopener noreferrer">Siirry verkkoasiointiin</a></p>', $html );
		assert_contains( '<div class="ptv-meta ptv-meta--service-languages"><span class="ptv-label">Palvelukielet</span> suomi, ruotsi</div><div class="ptv-hours">', $html, 'languages sit right before the hours' );
		assert_same( array(), contact_rows( $html ), 'the main link is not repeated as a contact' );
	}
);

test(
	'channel: service location languages come after the contacts',
	function () {
		ptv_codes_fixture();
		$loc                     = location_channel();
		$loc['serviceLanguages'] = array( 'fi' );
		$html                    = Ptv_Channel_Renderer::render( $loc, array(), 'fi' );
		assert_contains( '</dl><div class="ptv-meta ptv-meta--service-languages">', $html );
		$html = Ptv_Channel_Renderer::render(
			$loc,
			array(),
			'fi',
			array(
				'showServiceLanguages' => false,
				'showServiceHours'     => false,
			)
		);
		assert_not_contains( 'Palvelukielet', $html );
		assert_not_contains( 'ptv-hours', $html );
	}
);

test(
	'channel: without code lists the card shows no language codes and the address has no post office',
	function () {
		$GLOBALS['ptv_test_options']['ptv_codes'] = array();
		$loc                                      = location_channel();
		$loc['serviceLanguages']                  = array( 'fi', 'sv' );
		$html                                     = Ptv_Channel_Renderer::render( $loc, array(), 'fi' );
		assert_not_contains( 'Palvelukielet', $html );
		assert_same( array( 'Gallen-Kallelankatu 12, 28100' ), contact_rows( $html )['Käyntiosoite'] );

		ptv_codes_fixture();
		$loc['serviceLanguages'] = array( 'fi', 'ru' );
		$html                    = Ptv_Channel_Renderer::render( $loc, array(), 'fi' );
		assert_contains( 'Palvelukielet</span> suomi</div>', $html, 'only the language that has a name' );
	}
);

test(
	'channel: repeated contact labels are grouped into one label with several values',
	function () {
		ptv_codes_fixture();
		$loc                                  = location_channel();
		$loc['location']['streetAddresses'][] = array(
			'streetName'            => array( 'fi' => 'Rantatie' ),
			'addressDetail'         => '268',
			'postalCode'            => '28100',
			'additionalInformation' => array( 'fi' => 'Sisäänkäynti pihan puolelta' ),
			'coordinates'           => array(),
		);
		$loc['languageVersions']['fi']['contactEmails'][] = array( 'email' => 'toinen@pori.fi' );
		$html = Ptv_Channel_Renderer::render( $loc, array(), 'fi' );
		$rows = contact_rows( $html );
		assert_same( array( 'Gallen-Kallelankatu 12, 28100 PORI', 'Rantatie 268, 28100 PORI Sisäänkäynti pihan puolelta' ), $rows['Käyntiosoite'] );
		assert_same( array( 'kirjasto@pori.fi', 'toinen@pori.fi' ), $rows['Sähköposti'] );
		assert_contains( '<dd class="ptv-contact ptv-contact--address"><a href="https://www.google.com/maps/search/?api=1&amp;query=Rantatie%20268%2C%2028100%20PORI" target="_blank" rel="noopener noreferrer">Rantatie 268, 28100 PORI</a> <span class="ptv-muted">Sisäänkäynti pihan puolelta</span></dd>', $html, 'street addresses link to a map search' );
	}
);

test(
	'channel: phone numbers get a tel link with the dial code, faxes and sms get their own labels',
	function () {
		$tel  = array(
			'contentId'          => 'tel-1',
			'serviceChannelType' => 'TelephoneService',
			'languageVersions'   => array(
				'fi' => array(
					'name'         => 'Neuvonta',
					'phoneNumbers' => array(
						array(
							'type'                  => 'DomesticPhone',
							'number'                => '0800 123 456',
							'dialCode'              => '358',
							'chargeType'            => 'Free',
							'chargeDescription'     => null,
							'additionalInformation' => 'ma-pe',
						),
						array(
							'type'                  => 'InternationalPhone',
							'number'                => '2 621 5888',
							'dialCode'              => '358',
							'chargeType'            => 'ExtraCharge',
							'chargeDescription'     => '1,99 €/min',
							'additionalInformation' => null,
						),
						array(
							'type'       => 'Sms',
							'number'     => '040 123 4567',
							'dialCode'   => '358',
							'chargeType' => null,
						),
						array(
							'type'     => 'Fax',
							'number'   => '02 621 0000',
							'dialCode' => '358',
						),
					),
					'webAddress'   => array(
						'url'  => 'https://pori.fi/neuvonta',
						'name' => '',
					),
				),
			),
		);
		$html = Ptv_Channel_Renderer::render( $tel, array(), 'fi' );
		assert_same(
			array(
				'Verkkosivu'   => array( 'https://pori.fi/neuvonta' ),
				'Puhelin'      => array( '0800 123 456 (maksuton, ma-pe)', '02 621 5888 (lisämaksullinen, 1,99 €/min)' ),
				'Tekstiviesti' => array( '040 123 4567' ),
				'Faksi'        => array( '02 621 0000' ),
			),
			contact_rows( $html )
		);
		assert_contains( '<a href="tel:+3580800123456">0800 123 456</a>', $html, 'domestic numbers link with the dial code but show without it' );
		assert_contains( '<a href="tel:+35826215888">02 621 5888</a>', $html, 'the link keeps the dial code, the text is in national form' );
		assert_contains( '<dd class="ptv-contact ptv-contact--fax">02 621 0000</dd>', $html, 'faxes are not links and follow the same form' );
		assert_contains( '<a href="tel:+3580401234567">040 123 4567</a>', $html, 'sms numbers too' );
	}
);

/** Telephone channel whose only content is the given phone numbers. */
function phone_channel( array $numbers ): array {
	return array(
		'contentId'          => 'tel-1',
		'serviceChannelType' => 'TelephoneService',
		'languageVersions'   => array(
			'fi' => array(
				'name'         => 'Vaihde',
				'phoneNumbers' => $numbers,
			),
		),
	);
}

function phone_number( string $number, string $dial_code = '358', string $type = 'InternationalPhone' ): array {
	return array(
		'type'                  => $type,
		'number'                => $number,
		'chargeType'            => null,
		'chargeDescription'     => null,
		'additionalInformation' => null,
	) + ( $dial_code !== '' ? array( 'dialCode' => $dial_code ) : array() );
}

test(
	'channel: Finnish phone numbers are grouped, national in Finnish and Swedish, international elsewhere',
	function () {
		$tel = phone_channel( array( phone_number( '283281' ), phone_number( '445171014' ), phone_number( '91234567' ) ) );

		$fi = Ptv_Channel_Renderer::render( $tel, array(), 'fi' );
		assert_same( array( '02 83 281', '044 517 1014', '09 123 4567' ), contact_rows( $fi )['Puhelin'] );
		assert_contains( '<a href="tel:+358283281">02 83 281</a>', $fi, 'the link stays international and without spaces' );
		assert_contains( '<a href="tel:+358445171014">044 517 1014</a>', $fi );

		$sv = Ptv_Channel_Renderer::render( $tel, array(), 'sv' );
		assert_same( array( '02 83 281', '044 517 1014', '09 123 4567' ), contact_rows( $sv )['Telefon'] );

		$en = Ptv_Channel_Renderer::render( $tel, array(), 'en' );
		assert_same( array( '+358 2 83 281', '+358 44 517 1014', '+358 9 123 4567' ), contact_rows( $en )['Telephone'] );
		assert_contains( '<a href="tel:+358283281">+358 2 83 281</a>', $en );
	}
);

test(
	'channel: a domestic number without a dial code is grouped by the same rule',
	function () {
		$tel  = phone_channel( array( phone_number( '0283281', '', 'DomesticPhone' ), phone_number( '0505551234', '', 'DomesticPhone' ), phone_number( '013 123 456', '', 'DomesticPhone' ) ) );
		$html = Ptv_Channel_Renderer::render( $tel, array(), 'fi' );
		assert_same( array( '02 83 281', '050 555 1234', '013 123 456' ), contact_rows( $html )['Puhelin'] );
		assert_contains( '<a href="tel:0283281">02 83 281</a>', $html, 'the link is what it was before' );
		assert_same( array( '+358 2 83 281', '+358 50 555 1234', '+358 13 123 456' ), contact_rows( Ptv_Channel_Renderer::render( $tel, array(), 'en' ) )['Telephone'] );
	}
);

test(
	'channel: a number that is not a plain Finnish landline or mobile number is shown as PTV has it',
	function () {
		$tel  = phone_channel(
			array(
				phone_number( '0800123456', '', 'DomesticPhone' ), // free service number
				phone_number( '116117', '', 'DomesticPhone' ), // short number
				phone_number( '295123456' ), // 029 company number, not area 02
				phone_number( '201234567' ), // 020 company number
				phone_number( '101234567' ), // 010 company number
				phone_number( '600123456' ), // 0600 service number
				phone_number( '812345678', '46' ), // Swedish
				phone_number( '21' ), // too short
				phone_number( '4412345678901' ), // too long
				phone_number( '02-83281 / 123', '', 'DomesticPhone' ), // two numbers in one field
			)
		);
		$html = Ptv_Channel_Renderer::render( $tel, array(), 'fi' );
		assert_same(
			array( '0800123456', '116117', '+358 295123456', '+358 201234567', '+358 101234567', '+358 600123456', '+46 812345678', '+358 21', '+358 4412345678901', '02-83281 / 123' ),
			contact_rows( $html )['Puhelin']
		);
	}
);

test(
	'channel: the call charge is written out in Finnish and Swedish',
	function () {
		$number               = phone_number( '283281' );
		$number['chargeType'] = 'Charged';
		$tel                  = phone_channel( array( $number ) );
		assert_same( array( '02 83 281 (paikallisverkkomaksu tai matkapuhelinmaksu)' ), contact_rows( Ptv_Channel_Renderer::render( $tel, array(), 'fi' ) )['Puhelin'] );
		assert_same( array( '02 83 281 (lokalnätsavgift eller mobilsamtalsavgift)' ), contact_rows( Ptv_Channel_Renderer::render( $tel, array(), 'sv' ) )['Telefon'] );
		assert_same( array( '+358 2 83 281 (local network charge / mobile call charge)' ), contact_rows( Ptv_Channel_Renderer::render( $tel, array(), 'en' ) )['Telephone'] );
	}
);

test(
	'channel: printable form lists its identifier, files, attachments and delivery addresses',
	function () {
		ptv_codes_fixture();
		$form = array(
			'contentId'          => 'form-1',
			'serviceChannelType' => 'PrintableForm',
			'languageVersions'   => array(
				'fi' => array(
					'name'            => 'Hakemuslomake',
					'formIdentifier'  => 'LOM-12',
					'formFiles'       => array(
						array(
							'url'  => 'https://pori.fi/lomake.pdf',
							'name' => 'Hakemus',
							'type' => 'pdf',
						),
					),
					'attachmentLinks' => array(
						array(
							'url'                   => 'https://pori.fi/ohje',
							'name'                  => 'Täyttöohje',
							'additionalInformation' => 'Lue ensin',
						),
					),
				),
			),
			'deliveryAddresses'  => array(
				array(
					'deliveryAddressType' => 'StreetAddress',
					'recipient'           => array( 'fi' => 'Kirjaamo' ),
					'streetName'          => array( 'fi' => 'Hallituskatu' ),
					'addressDetail'       => '12',
					'postalCode'          => '28100',
				),
				array(
					'deliveryAddressType' => 'PostOfficeBox',
					'recipient'           => array(),
					'postOfficeBox'       => array( 'fi' => '5' ),
					'postalCode'          => '28100',
				),
				array(
					'deliveryAddressType' => 'DeliveryInformation',
					'recipient'           => array(),
					'deliveryInformation' => array( 'fi' => 'Palauta palvelupisteeseen' ),
				),
			),
		);
		$html = Ptv_Channel_Renderer::render( $form, array(), 'fi' );
		assert_contains( '<p class="ptv-channel__form-id"><span class="ptv-label">Lomakkeen tunnus</span> LOM-12</p>', $html );
		assert_contains( '<div class="ptv-channel__forms"><span class="ptv-label">Lomakkeet</span><ul><li><a href="https://pori.fi/lomake.pdf" target="_blank" rel="noopener noreferrer">Hakemus</a> <span class="ptv-muted">(PDF)</span></li></ul></div>', $html );
		assert_contains( '<div class="ptv-channel__attachments"><span class="ptv-label">Liitteet</span><ul><li><a href="https://pori.fi/ohje" target="_blank" rel="noopener noreferrer">Täyttöohje</a> <span class="ptv-muted">Lue ensin</span></li></ul></div>', $html );
		assert_same( array( 'Toimitusosoite' => array( 'Kirjaamo, Hallituskatu 12, 28100 PORI', 'PL 5, 28100 PORI', 'Palauta palvelupisteeseen' ) ), contact_rows( $html ) );
	}
);

test(
	'channel: accordion types render as details/summary that share a name per group',
	function () {
		$loc  = location_channel();
		$opts = array( 'serviceId' => 'svc-1' );
		$html = Ptv_Channel_Renderer::render( $loc, array(), 'fi', $opts, 5 );
		assert_contains( '<details class="ptv-channel ptv-channel--servicelocation ptv-channel--collapsible" name="ptv-svc-1-servicelocation" data-ptv-channel="33333333-3333-3333-3333-333333333333"><summary class="ptv-channel__summary-toggle"><h5 class="ptv-channel__name">Pääkirjasto</h5></summary>', $html );
		assert_contains( '</details>', $html );
		assert_contains( '<div class="ptv-channel ptv-channel--eservice" data-ptv-channel="44444444-4444-4444-4444-444444444444"><h4 class="ptv-channel__name">Verkkokirjasto</h4>', Ptv_Channel_Renderer::render( eservice_channel(), array(), 'fi', $opts ), 'e-services stay open by default' );
		assert_contains( '<details class="ptv-channel ptv-channel--eservice ptv-channel--collapsible" name="ptv-svc-1-eservice"', Ptv_Channel_Renderer::render( eservice_channel(), array(), 'fi', $opts + array( 'accordionChannelTypes' => array( 'EService' ) ) ) );
		assert_contains( '<div class="ptv-channel ptv-channel--servicelocation"', Ptv_Channel_Renderer::render( $loc, array(), 'fi', $opts + array( 'accordionChannelTypes' => array() ) ) );
		assert_not_contains( ' name="ptv-', Ptv_Channel_Renderer::render( $loc, array(), 'fi', $opts + array( 'accordionExclusive' => false ) ) );
	}
);

test(
	'channel: alternative name is used when PTV marks it primary, summary or description per option',
	function () {
		$loc = location_channel();
		$loc['languageVersions']['fi']['alternativeName']          = 'Porin pääkirjasto';
		$loc['languageVersions']['fi']['isAlternativeNamePrimary'] = true;
		$loc['languageVersions']['fi']['description']              = 'Kirjasto **keskustassa**.';
		assert_same( 'Porin pääkirjasto', Ptv_Channel_Renderer::name( $loc, 'fi' ) );
		$html = Ptv_Channel_Renderer::render( $loc, array(), 'fi' );
		assert_contains( '<p class="ptv-channel__summary">Keskustassa.</p>', $html );
		assert_not_contains( 'ptv-channel__description', $html );
		$html = Ptv_Channel_Renderer::render( $loc, array(), 'fi', array( 'showChannelDescription' => true ) );
		assert_contains( '<div class="ptv-channel__description"><p>Kirjasto <strong>keskustassa</strong>.</p></div>', $html );
		assert_not_contains( 'ptv-channel__summary">', $html, 'description replaces the summary' );
	}
);

test(
	'channel: a type PTV adds later still renders as a plain card',
	function () {
		$odd                       = eservice_channel();
		$odd['serviceChannelType'] = 'HologramService';
		$html                      = Ptv_Channel_Renderer::render( $odd, array(), 'fi' );
		assert_contains( '<div class="ptv-channel ptv-channel--hologramservice" data-ptv-channel="44444444-4444-4444-4444-444444444444"><h4 class="ptv-channel__name">Verkkokirjasto</h4>', $html );
		assert_not_contains( 'ptv-channel__action', $html, 'no primary action for an unknown type' );
	}
);

test(
	'channel: a connection whose only contact is a foreign address replaces the channel\'s contacts',
	function () {
		ptv_codes_fixture();
		$connection                     = empty_connection( 'svc', '33333333-3333-3333-3333-333333333333' );
		$connection['contactAddresses'] = array(
			'streetAddresses'        => array(),
			'postOfficeBoxAddresses' => array(),
			'foreignAddresses'       => array(
				array(
					'address'     => array( 'fi' => 'Storgatan 1, 111 22 Stockholm' ),
					'countryCode' => 'SE',
				),
			),
		);
		$html                           = Ptv_Channel_Renderer::render( location_channel(), $connection, 'fi' );
		assert_same(
			array(
				'Käyntiosoite' => array( 'Gallen-Kallelankatu 12, 28100 PORI' ),
				'Postiosoite'  => array( 'Storgatan 1, 111 22 Stockholm, SE' ),
			),
			contact_rows( $html ),
			'the channel\'s phone, email, web page and PO box give way to the connection address'
		);
	}
);
