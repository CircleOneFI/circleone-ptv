<?php
declare(strict_types=1);

function ptv_fixture(): array {
	Ptv_Store::reset();
	$GLOBALS['ptv_test_locale']               = 'fi';
	$GLOBALS['ptv_test_options']['ptv_codes'] = array(
		'postal' => array(
			'28100' => array(
				'fi' => 'PORI',
				'sv' => 'BJÖRNEBORG',
			),
		),
	);

	$service     = array(
		'contentId'                   => '11111111-1111-1111-1111-111111111111',
		'organizationContentId'       => '99999999-9999-9999-9999-999999999999',
		'generalDescriptionContentId' => '22222222-2222-2222-2222-222222222222',
		'serviceType'                 => 'Service',
		'chargeType'                  => null,
		'languageVersions'            => array(
			'fi' => array(
				'name'                            => 'Kirjaston asiakaspalvelu',
				'summary'                         => 'Lainaa ja palauta.',
				'description'                     => 'Palvelun **oma** kuvaus.',
				'userInstructions'                => null,
				'conditions'                      => null,
				'legislationLinks'                => array(),
				'chargeTypeAdditionalInformation' => null,
			),
			'sv' => array(
				'name'                            => 'Bibliotekets kundtjänst',
				'summary'                         => 'Låna.',
				'description'                     => 'Egen beskrivning.',
				'userInstructions'                => null,
				'conditions'                      => null,
				'legislationLinks'                => array(),
				'chargeTypeAdditionalInformation' => null,
			),
		),
	);
	$gd          = array(
		'contentId'        => '22222222-2222-2222-2222-222222222222',
		'chargeType'       => 'Free',
		'languageVersions' => array(
			'fi' => array(
				'name'                            => 'Kirjastopalvelut',
				'description'                     => 'Pohjakuvauksen kuvaus.',
				'userInstructions'                => '- Tule kirjastoon',
				'conditions'                      => null,
				'backgroundDescription'           => 'Kirjastolaki.',
				'legislationLinks'                => array(
					array(
						'url'  => 'https://finlex.fi/laki',
						'name' => 'Kirjastolaki',
					),
				),
				'chargeTypeAdditionalInformation' => null,
			),
		),
	);
	$location    = location_channel();
	$eservice    = eservice_channel();
	$unconnected = array(
		'contentId'          => '55555555-5555-5555-5555-555555555555',
		'serviceChannelType' => 'WebPage',
		'languageVersions'   => array(
			'fi' => array(
				'name'       => 'Ehdotettu kanava',
				'webAddress' => array( 'url' => 'https://example.org' ),
			),
		),
	);

	Ptv_Store::put( Ptv_Store::CPT_SERVICE, $service );
	Ptv_Store::put( Ptv_Store::CPT_GD, $gd );
	Ptv_Store::put( Ptv_Store::CPT_CHANNEL, $location );
	Ptv_Store::put( Ptv_Store::CPT_CHANNEL, $eservice );
	Ptv_Store::put( Ptv_Store::CPT_CHANNEL, $unconnected );

	$connections = array(
		empty_connection( $service['contentId'], $location['contentId'] ),
		empty_connection( $service['contentId'], $eservice['contentId'] ),
	);
	Ptv_Store::set_connections_for( $service['contentId'], $connections );
	return compact( 'service', 'gd', 'location', 'eservice', 'connections' );
}

test(
	'renderer: empty and unknown service id',
	function () {
		ptv_fixture();
		assert_contains( 'Valitse näytettävä palvelu', Ptv_Renderer::render( array(), 'class="x"' ) );
		assert_contains( 'Palvelua ei löydy', Ptv_Renderer::render( array( 'serviceId' => '00000000-0000-0000-0000-000000000000' ), '' ) );
	}
);

test(
	'renderer: general description first, service text supplements, GD charge used',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render(
			array(
				'serviceId'       => $f['service']['contentId'],
				'showLegislation' => true,
			),
			'class="wp-block-ptv-service"'
		);
		assert_contains( '<h2 class="ptv-service__title">Kirjaston asiakaspalvelu</h2>', $html );
		assert_contains( 'Lainaa ja palauta.', $html );
		$gd_pos = strpos( $html, 'Pohjakuvauksen kuvaus.' );
		$sv_pos = strpos( $html, '<strong>oma</strong>' );
		if ( $gd_pos === false || $sv_pos === false || $gd_pos > $sv_pos ) {
			throw new RuntimeException( 'GD description must come before service description' );
		}
		assert_contains( '<h3 class="ptv-service__heading">Toimi näin</h3><ul><li>Tule kirjastoon</li></ul>', $html );
		assert_contains( 'Palvelu on maksuton.', $html, 'charge type inherited from GD' );
		assert_contains( 'href="https://finlex.fi/laki"', $html );
		assert_contains( 'Tausta ja lainsäädäntö', $html );
	}
);

test(
	'renderer: only connected channels, grouped and ordered',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		assert_contains( 'Pääkirjasto', $html );
		assert_contains( 'Verkkokirjasto', $html );
		assert_not_contains( 'Ehdotettu kanava', $html, 'unconnected channel must not render' );
		if ( strpos( $html, 'ptv-channels__group--eservice' ) > strpos( $html, 'ptv-channels__group--servicelocation' ) ) {
			throw new RuntimeException( 'short channel groups must come before service locations' );
		}
		assert_contains( 'Gallen-Kallelankatu 12, 28100 PORI', $html );
		assert_contains( 'PL 121, 28100 PORI', $html );
		assert_contains( 'href="tel:0447015800"', $html );
		assert_contains( '(paikallisverkkomaksu tai matkapuhelinmaksu)', $html );
		assert_contains( 'mailto:kirjasto@pori.fi', $html );
		assert_contains( 'ma 9.00–20.00', $html );
		assert_contains( 'class="ptv-button" target="_blank" rel="noopener noreferrer">Siirry verkkoasiointiin</a>', $html );
	}
);

test(
	'renderer: connections from the store reach the channel card',
	function () {
		$f                                   = ptv_fixture();
		$conns                               = $f['connections'];
		$conns[0]['serviceHours']['hours'][] = weekly_hours( 'tuesday', '10:00', '12:00' );
		Ptv_Store::set_connections_for( $f['service']['contentId'], $conns );
		$html = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		assert_contains( 'ti 10.00–12.00', $html );
		assert_not_contains( 'ma 9.00–20.00', $html, 'connection hours replace channel hours' );
	}
);

test(
	'renderer: channel type filter and toggles',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render(
			array(
				'serviceId'        => $f['service']['contentId'],
				'channelTypes'     => array( 'EService' ),
				'showTitle'        => false,
				'showServiceHours' => false,
			),
			''
		);
		assert_not_contains( 'Pääkirjasto', $html );
		assert_contains( 'Verkkokirjasto', $html );
		assert_not_contains( 'ptv-service__title', $html );
		assert_not_contains( 'ptv-hours', $html );
	}
);

test(
	'renderer: language switch with fallback',
	function () {
		$f                          = ptv_fixture();
		$GLOBALS['ptv_test_locale'] = 'sv_SE';
		$html                       = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		$GLOBALS['ptv_test_locale'] = 'fi';
		assert_contains( 'Bibliotekets kundtjänst', $html );
		assert_contains( 'Servicekanaler', $html );
		assert_contains( 'Pääkirjasto', $html, 'channel without sv falls back to fi name' );
		assert_contains( 'lang="sv"', $html );
	}
);

test(
	'renderer: output is escaped',
	function () {
		$f                                     = ptv_fixture();
		$svc                                   = $f['service'];
		$svc['languageVersions']['fi']['name'] = '<img src=x onerror=alert(1)>';
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_not_contains( '<img', $html );
		assert_contains( '&lt;img', $html );
	}
);

test(
	'renderer: summary duplicated at start of description is dropped',
	function () {
		assert_same( 'Toinen kappale.', Ptv_Renderer::strip_leading_summary( "Tiivistelmä.\n\n\nToinen kappale.", 'Tiivistelmä.' ) );
		assert_same( '', Ptv_Renderer::strip_leading_summary( 'Tiivistelmä.', 'Tiivistelmä.' ) );
		assert_same( 'Tiivistelmä. Jatkuu samalla rivillä.', Ptv_Renderer::strip_leading_summary( 'Tiivistelmä. Jatkuu samalla rivillä.', 'Tiivistelmä.' ), 'same paragraph is kept' );
		assert_same( 'Muu teksti.', Ptv_Renderer::strip_leading_summary( 'Muu teksti.', 'Tiivistelmä.' ) );
		assert_same( null, Ptv_Renderer::strip_leading_summary( null, 'x' ) );
	}
);

test(
	'renderer: machine translated version is used for uk with notice and sanitised HTML',
	function () {
		$f = ptv_fixture();
		Ptv_Store::put_mt(
			Ptv_Store::CPT_SERVICE,
			$f['service']['contentId'],
			array(
				'uk' => array(
					'fields' => array(
						'name'             => 'Обслуговування бібліотеки',
						'summary'          => 'Позичайте.',
						'description'      => '<p>Власний <strong>опис</strong>.</p><script>alert(1)</script>',
						'legislationLinks' => array(),
					),
				),
			)
		);
		$GLOBALS['ptv_test_locale'] = 'uk';
		$html                       = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		$GLOBALS['ptv_test_locale'] = 'fi';
		assert_contains( 'Обслуговування бібліотеки', $html );
		assert_contains( '<strong>опис</strong>', $html );
		assert_not_contains( '<script>', $html );
		assert_contains( 'ptv-service__machine-notice', $html );
		assert_contains( 'Pohjakuvauksen kuvaus.', $html, 'GD without uk MT falls back to Finnish markdown' );
		assert_contains( 'lang="uk"', $html );
	}
);

test(
	'renderer: machine translation notice can be filtered off',
	function () {
		$f = ptv_fixture();
		Ptv_Store::put_mt( Ptv_Store::CPT_SERVICE, $f['service']['contentId'], array( 'uk' => array( 'fields' => array( 'name' => 'X' ) ) ) );
		$GLOBALS['ptv_test_filters']['ptv_show_machine_translation_notice'] = false;
		$GLOBALS['ptv_test_locale'] = 'uk';
		$html                       = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		$GLOBALS['ptv_test_locale'] = 'fi';
		unset( $GLOBALS['ptv_test_filters']['ptv_show_machine_translation_notice'] );
		assert_not_contains( 'ptv-service__machine-notice', $html );
	}
);

test(
	'renderer: permit extra fields are shown',
	function () {
		$f                  = ptv_fixture();
		$svc                = $f['service'];
		$svc['serviceType'] = 'PermitOrOtherObligation';
		$svc['languageVersions']['fi']['processingTimeAdditionalInformation'] = 'Noin kaksi viikkoa.';
		$svc['languageVersions']['fi']['deadlineAdditionalInformation']       = 'Hae 30 päivää ennen.';
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( '<h3 class="ptv-service__heading">Käsittelyaika</h3><p>Noin kaksi viikkoa.</p>', $html );
		assert_contains( 'Määräaika', $html );
		assert_not_contains( 'Voimassaoloaika', $html, 'empty field renders nothing' );
	}
);

test(
	'renderer: machine translated hour headings and connection texts appear on uk page',
	function () {
		$f                            = ptv_fixture();
		$conns                        = $f['connections'];
		$conns[0]['languageVersions'] = array(
			'fi' => array(
				'description'                     => 'Vain tiistaisin.',
				'contactPhoneNumbers'             => array(),
				'contactEmails'                   => array(),
				'contactWebPages'                 => array(),
				'contactFaxNumbers'               => array(),
				'chargeTypeAdditionalInformation' => null,
			),
		);
		Ptv_Store::set_connections_for( $f['service']['contentId'], $conns );
		Ptv_Store::put_mt(
			Ptv_Store::CPT_SERVICE,
			$f['service']['contentId'],
			array(
				'uk' => array(
					'fields'      => array( 'name' => 'Бібліотека' ),
					'connections' => array(
						$f['location']['contentId'] => array(
							'fields' => array( 'description' => '<p>Тільки по вівторках.</p>' ),
							'maps'   => array(),
						),
					),
				),
			)
		);
		$loc                                        = $f['location'];
		$loc['serviceHours']['hours'][0]['heading'] = array( 'fi' => 'Talviaika' );
		$loc['languageVersions']['fi']['contactPhoneNumbers'][0]['additionalInformation'] = 'Neuvonta';
		Ptv_Store::put( Ptv_Store::CPT_CHANNEL, $loc );
		Ptv_Store::put_mt(
			Ptv_Store::CPT_CHANNEL,
			$loc['contentId'],
			array(
				'uk' => array(
					'fields' => array(
						'name'                => 'Головна бібліотека',
						'contactPhoneNumbers' => array(
							array(
								'type'                  => 'DomesticPhone',
								'number'                => '044 701 5800',
								'chargeType'            => 'Charged',
								'chargeDescription'     => null,
								'additionalInformation' => 'Довідка',
							),
						),
						'contactEmails'       => array(),
						'contactWebPages'     => array(),
						'contactFaxNumbers'   => array(),
					),
					'maps'   => array( 'serviceHours.hours.0.heading' => 'Зимовий час' ),
				),
			)
		);
		$GLOBALS['ptv_test_locale'] = 'uk';
		$html                       = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		$GLOBALS['ptv_test_locale'] = 'fi';
		assert_contains( 'Головна бібліотека', $html );
		assert_contains( 'Зимовий час', $html, 'hour heading from maps' );
		assert_contains( 'Довідка', $html, 'nested phone info from fields' );
		assert_contains( 'Тільки по вівторках.', $html, 'connection description from service mt' );
		assert_not_contains( 'Talviaika', $html );
	}
);

test(
	'renderer: every external link opens in a new tab with a safe rel',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render(
			array(
				'serviceId'       => $f['service']['contentId'],
				'showLegislation' => true,
			),
			''
		);
		preg_match_all( '/<a\s[^>]*>/', $html, $m );
		$links = $m[0];
		if ( count( $links ) < 4 ) {
			throw new RuntimeException( 'fixture should render several links, got ' . count( $links ) );
		}
		foreach ( $links as $tag ) {
			$is_web = (bool) preg_match( '/href="https?:/', $tag );
			if ( $is_web ) {
				assert_contains( 'target="_blank"', $tag, 'web link opens in a new tab' );
				assert_contains( 'rel="noopener noreferrer"', $tag, 'web link has a safe rel' );
			} else {
				assert_not_contains( 'target=', $tag, 'mailto/tel links stay in the same tab' );
			}
		}
	}
);

test(
	'renderer: service languages, area, alternative name and update date are shown',
	function () {
		$f = ptv_fixture();
		ptv_codes_fixture();
		$svc                     = $f['service'];
		$svc['serviceLanguages'] = array( 'fi', 'sv' );
		$svc['area']             = array(
			'areaType'                  => 'LimitedArea',
			'municipalities'            => array( '783', '050' ),
			'regions'                   => array(),
			'wellbeingServicesCounties' => array(),
		);
		$svc['publishedAt']      = '2026-03-05T10:15:00.000Z';
		$svc['languageVersions']['fi']['alternativeName'] = 'Kirjasto';
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( 'Palvelukielet</span> suomi, ruotsi', $html );
		assert_contains( 'Saatavilla alueella</span> Säkylä, Eura', $html );
		assert_contains( '<span class="ptv-service__alternative-name">(Kirjasto)</span>', $html );
		assert_contains( 'Tiedot päivitetty PTV:ssä 5.3.2026', $html );
	}
);

test(
	'renderer: a code without a name is never shown, and a row with no names is left out',
	function () {
		$f = ptv_fixture();
		ptv_codes_fixture();
		$svc                     = $f['service'];
		$svc['serviceLanguages'] = array( 'fi', 'ru' );
		$svc['area']             = array(
			'areaType'                  => 'LimitedArea',
			'municipalities'            => array( '783', '999' ),
			'regions'                   => array( '04' ),
			'wellbeingServicesCounties' => array(),
		);
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( 'Palvelukielet</span> suomi</div>', $html, 'the language without a name is dropped' );
		assert_contains( 'Saatavilla alueella</span> Säkylä</div>', $html, 'the municipality and region without names are dropped' );

		// A site whose code lists were never loaded: no row rather than "fi" and "783".
		$GLOBALS['ptv_test_options']['ptv_codes'] = array();
		$html                                     = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_not_contains( 'Palvelukielet', $html );
		assert_not_contains( 'Saatavilla alueella', $html );
		assert_not_contains( '783', $html );
	}
);

test(
	'renderer: whole country area and toggles off',
	function () {
		$f = ptv_fixture();
		ptv_codes_fixture();
		$svc                     = $f['service'];
		$svc['area']             = array( 'areaType' => 'WholeCountryExceptAland' );
		$svc['serviceLanguages'] = array( 'fi' );
		$svc['publishedAt']      = '2026-03-05T10:15:00.000Z';
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( 'Saatavilla alueella</span> Koko maa paitsi Ahvenanmaa', $html );
		$html = Ptv_Renderer::render(
			array(
				'serviceId'            => $svc['contentId'],
				'showServiceLanguages' => false,
				'showArea'             => false,
				'showUpdatedAt'        => false,
			),
			''
		);
		assert_not_contains( 'Palvelukielet', $html );
		assert_not_contains( 'Saatavilla alueella', $html );
		assert_not_contains( 'Tiedot päivitetty', $html );
	}
);

test(
	'renderer: voucher is shown in the charge section',
	function () {
		$f                                        = ptv_fixture();
		$svc                                      = $f['service'];
		$svc['languageVersions']['fi']['voucher'] = array(
			'voucherType' => 'WithUrl',
			'urls'        => array(
				array(
					'name'                  => 'Palvelusetelit',
					'url'                   => 'https://example.org/setelit',
					'additionalInformation' => null,
				),
			),
		);
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( 'Palveluseteli</span> <a href="https://example.org/setelit"', $html );
		$svc['languageVersions']['fi']['voucher'] = array(
			'voucherType'           => 'WithAdditionalInformation',
			'additionalInformation' => 'Seteli käy yksityisillä.',
		);
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$html = Ptv_Renderer::render( array( 'serviceId' => $svc['contentId'] ), '' );
		assert_contains( 'Palveluseteli</span> Seteli käy yksityisillä.', $html );
	}
);

test(
	'renderer: organisation names come from the code lists, unknown ones are left out',
	function () {
		$f                                    = ptv_fixture();
		$svc                                  = $f['service'];
		$svc['otherResponsibleOrganizations'] = array( 'org-b', 'org-unknown' );
		$svc['producers']                     = array(
			'selfProducedProducers' => array( 'organizations' => array( '99999999-9999-9999-9999-999999999999', 'org-a' ) ),
			'procuredProducers'     => array(
				'organizations' => array(),
				'other'         => array( array( 'name' => array( 'fi' => 'Satakunnan Siivous Oy' ) ) ),
			),
			'otherProducers'        => array(
				'organizations' => array( 'org-c' ),
				'other'         => array(),
			),
		);
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, $svc );
		$GLOBALS['ptv_test_options']['ptv_codes']['organization'] = array(
			'99999999-9999-9999-9999-999999999999' => array(
				'fi' => 'Säkylän kunta',
				'sv' => 'Säkylä kommun',
			),
			'org-b'                                => array( 'fi' => 'Euran kunta' ),
			'org-a'                                => array( 'fi' => 'Porin kaupunki' ),
			'org-c'                                => array( 'fi' => 'Satakunnan hyvinvointialue' ),
		);
		$html = Ptv_Renderer::render(
			array(
				'serviceId'        => $svc['contentId'],
				'showOrganization' => true,
			),
			''
		);
		assert_contains( 'Vastuuorganisaatio</span> Säkylän kunta', $html );
		assert_contains( 'Muut vastuuorganisaatiot</span> Euran kunta</div>', $html, 'an organisation without a stored name is left out, not shown as an id' );
		// PTV order: self produced, procured (organisations, then named others), other producers. The responsible organisation is not repeated.
		assert_contains( 'Palvelun tuottajat</span> Porin kaupunki, Satakunnan Siivous Oy, Satakunnan hyvinvointialue', $html );
		$GLOBALS['ptv_test_locale'] = 'sv_SE';
		$html                       = Ptv_Renderer::render(
			array(
				'serviceId'        => $svc['contentId'],
				'showOrganization' => true,
			),
			''
		);
		$GLOBALS['ptv_test_locale'] = 'fi';
		assert_contains( 'Ansvarig organisation</span> Säkylä kommun', $html );
	}
);

test(
	'renderer: service id and heading level reach the channel accordion',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		assert_contains( '<details class="ptv-channel ptv-channel--servicelocation ptv-channel--collapsible" name="ptv-' . $f['service']['contentId'] . '-servicelocation" data-ptv-channel="' . $f['location']['contentId'] . '"><summary class="ptv-channel__summary-toggle"><h5 class="ptv-channel__name">Pääkirjasto</h5></summary>', $html );
		assert_contains( '<div class="ptv-channel ptv-channel--eservice" data-ptv-channel="' . $f['eservice']['contentId'] . '">', $html, 'e-services stay open' );
		assert_contains( '</details>', $html );
	}
);

test(
	'renderer: channel groups default to short channels first, service locations last',
	function () {
		$f        = ptv_fixture();
		$html     = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		$eservice = strpos( $html, 'ptv-channels__group--eservice' );
		$location = strpos( $html, 'ptv-channels__group--servicelocation' );
		if ( $eservice === false || $location === false || $eservice > $location ) {
			throw new RuntimeException( 'e-services must come before service locations by default' );
		}
	}
);

test(
	'renderer: channel group order is configurable',
	function () {
		$f    = ptv_fixture();
		$html = Ptv_Renderer::render(
			array(
				'serviceId'        => $f['service']['contentId'],
				'channelTypeOrder' => array( 'ServiceLocation', 'EService' ),
			),
			''
		);
		if ( strpos( $html, 'ptv-channels__group--servicelocation' ) > strpos( $html, 'ptv-channels__group--eservice' ) ) {
			throw new RuntimeException( 'custom order must put service locations first' );
		}
		// Types missing from the order still render, after the ordered ones.
		$html = Ptv_Renderer::render(
			array(
				'serviceId'        => $f['service']['contentId'],
				'channelTypeOrder' => array( 'ServiceLocation' ),
			),
			''
		);
		assert_contains( 'ptv-channels__group--eservice', $html );
	}
);


test(
	'renderer: a channel of a type PTV adds later is left out of the groups',
	function () {
		$f                         = ptv_fixture();
		$odd                       = $f['eservice'];
		$odd['serviceChannelType'] = 'HologramService';
		Ptv_Store::put( Ptv_Store::CPT_CHANNEL, $odd );
		$html = Ptv_Renderer::render( array( 'serviceId' => $f['service']['contentId'] ), '' );
		assert_not_contains( 'Verkkokirjasto', $html );
		assert_contains( 'Pääkirjasto', $html );
		assert_not_contains( 'hologram', strtolower( $html ) );
	}
);
