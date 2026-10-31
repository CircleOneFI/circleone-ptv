<?php
declare(strict_types=1);

function ptv_fixture(): array
{
	Ptv_Store::reset();
	$GLOBALS['ptv_test_locale'] = 'fi';
	$GLOBALS['ptv_test_options']['ptv_codes'] = array('postal' => array('28100' => array('fi' => 'PORI', 'sv' => 'BJÖRNEBORG')));

	$service = array(
		'contentId' => '11111111-1111-1111-1111-111111111111',
		'organizationContentId' => '99999999-9999-9999-9999-999999999999',
		'generalDescriptionContentId' => '22222222-2222-2222-2222-222222222222',
		'serviceType' => 'Service',
		'chargeType' => null,
		'languageVersions' => array(
			'fi' => array('name' => 'Kirjaston asiakaspalvelu', 'summary' => 'Lainaa ja palauta.', 'description' => "Palvelun **oma** kuvaus.", 'userInstructions' => null, 'conditions' => null, 'legislationLinks' => array(), 'chargeTypeAdditionalInformation' => null),
			'sv' => array('name' => 'Bibliotekets kundtjänst', 'summary' => 'Låna.', 'description' => 'Egen beskrivning.', 'userInstructions' => null, 'conditions' => null, 'legislationLinks' => array(), 'chargeTypeAdditionalInformation' => null),
		),
	);
	$gd = array(
		'contentId' => '22222222-2222-2222-2222-222222222222',
		'chargeType' => 'Free',
		'languageVersions' => array(
			'fi' => array('name' => 'Kirjastopalvelut', 'description' => 'Pohjakuvauksen kuvaus.', 'userInstructions' => '- Tule kirjastoon', 'conditions' => null, 'backgroundDescription' => 'Kirjastolaki.', 'legislationLinks' => array(array('url' => 'https://finlex.fi/laki', 'name' => 'Kirjastolaki')), 'chargeTypeAdditionalInformation' => null),
		),
	);
	$location = array(
		'contentId' => '33333333-3333-3333-3333-333333333333',
		'serviceChannelType' => 'ServiceLocation',
		'languageVersions' => array('fi' => array(
			'name' => 'Pääkirjasto', 'summary' => 'Keskustassa.', 'description' => null, 'alternativeName' => null, 'isAlternativeNamePrimary' => false,
			'contactEmails' => array(array('email' => 'kirjasto@pori.fi')),
			'contactPhoneNumbers' => array(array('type' => 'DomesticPhone', 'number' => '044 701 5800', 'chargeType' => 'Charged', 'chargeDescription' => null, 'additionalInformation' => null)),
			'contactFaxNumbers' => array(), 'contactWebPages' => array(array('name' => 'Kirjaston sivut', 'url' => 'https://pori.fi/kirjasto')),
		)),
		'location' => array('streetAddresses' => array(array('streetName' => array('fi' => 'Gallen-Kallelankatu'), 'addressDetail' => '12', 'postalCode' => '28100', 'additionalInformation' => array(), 'coordinates' => array())), 'otherAddresses' => array(), 'foreignAddresses' => array()),
		'contactAddresses' => array('streetAddresses' => array(), 'postOfficeBoxAddresses' => array(array('postOfficeBox' => array('fi' => '121'), 'postalCode' => '28100', 'additionalInformation' => array())), 'foreignAddresses' => array()),
		'serviceHours' => array('hours' => array(array('type' => 'WeeklyUntilFurtherNoticeServiceHour', 'heading' => array(), 'additionalInformation' => array(), 'weeklyHours' => array('monday' => array('hours' => array(array('start' => '09:00', 'end' => '20:00', 'openingStatus' => 'Open', 'repetition' => 'Weekly', 'additionalInformation' => array())))))), 'holidayServiceHours' => null),
	);
	$eservice = array(
		'contentId' => '44444444-4444-4444-4444-444444444444',
		'serviceChannelType' => 'EService',
		'languageVersions' => array('fi' => array('name' => 'Verkkokirjasto', 'summary' => null, 'description' => null, 'webAddress' => array('url' => 'https://satakirjastot.finna.fi', 'name' => null), 'attachmentLinks' => array(), 'supportEmails' => array(), 'supportPhoneNumbers' => array())),
		'serviceHours' => array('hours' => array(), 'holidayServiceHours' => null),
	);
	$unconnected = array('contentId' => '55555555-5555-5555-5555-555555555555', 'serviceChannelType' => 'WebPage', 'languageVersions' => array('fi' => array('name' => 'Ehdotettu kanava', 'webAddress' => array('url' => 'https://example.org'))));

	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $service);
	Ptv_Store::put(Ptv_Store::CPT_GD, $gd);
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $location);
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $eservice);
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $unconnected);

	$connections = array(
		array('serviceContentId' => $service['contentId'], 'serviceChannelContentId' => $location['contentId'], 'chargeType' => null, 'serviceHours' => array('hours' => array(), 'holidayServiceHours' => null), 'languageVersions' => array(), 'contactAddresses' => array()),
		array('serviceContentId' => $service['contentId'], 'serviceChannelContentId' => $eservice['contentId'], 'chargeType' => null, 'serviceHours' => array('hours' => array(), 'holidayServiceHours' => null), 'languageVersions' => array(), 'contactAddresses' => array()),
	);
	Ptv_Store::set_connections_for($service['contentId'], $connections);
	return compact('service', 'gd', 'location', 'eservice', 'connections');
}

test('renderer: empty and unknown service id', function () {
	ptv_fixture();
	assert_contains('Valitse näytettävä palvelu', Ptv_Renderer::render(array(), 'class="x"'));
	assert_contains('Palvelua ei löydy', Ptv_Renderer::render(array('serviceId' => '00000000-0000-0000-0000-000000000000'), ''));
});

test('renderer: general description first, service text supplements, GD charge used', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'showLegislation' => true), 'class="wp-block-ptv-service"');
	assert_contains('<h2 class="ptv-service__title">Kirjaston asiakaspalvelu</h2>', $html);
	assert_contains('Lainaa ja palauta.', $html);
	$gd_pos = strpos($html, 'Pohjakuvauksen kuvaus.');
	$sv_pos = strpos($html, '<strong>oma</strong>');
	if ($gd_pos === false || $sv_pos === false || $gd_pos > $sv_pos) {
		throw new RuntimeException('GD description must come before service description');
	}
	assert_contains('<h3 class="ptv-service__heading">Toimi näin</h3><ul><li>Tule kirjastoon</li></ul>', $html);
	assert_contains('Palvelu on maksuton.', $html, 'charge type inherited from GD');
	assert_contains('href="https://finlex.fi/laki"', $html);
	assert_contains('Tausta ja lainsäädäntö', $html);
});

test('renderer: only connected channels, grouped and ordered', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	assert_contains('Pääkirjasto', $html);
	assert_contains('Verkkokirjasto', $html);
	assert_not_contains('Ehdotettu kanava', $html, 'unconnected channel must not render');
	if (strpos($html, 'ptv-channels__group--eservice') > strpos($html, 'ptv-channels__group--servicelocation')) {
		throw new RuntimeException('short channel groups must come before service locations');
	}
	assert_contains('Gallen-Kallelankatu 12, 28100 PORI', $html);
	assert_contains('PL 121, 28100 PORI', $html);
	assert_contains('href="tel:0447015800"', $html);
	assert_contains('(pvm/mpm)', $html);
	assert_contains('mailto:kirjasto@pori.fi', $html);
	assert_contains('ma 9.00–20.00', $html);
	assert_contains('class="ptv-button" target="_blank" rel="noopener noreferrer">Siirry verkkoasiointiin</a>', $html);
});

test('renderer: connection hours and contacts override channel', function () {
	$f = ptv_fixture();
	$conns = $f['connections'];
	$conns[0]['serviceHours'] = array('hours' => array(array('type' => 'WeeklyUntilFurtherNoticeServiceHour', 'heading' => array(), 'additionalInformation' => array(), 'weeklyHours' => array('tuesday' => array('hours' => array(array('start' => '10:00', 'end' => '12:00', 'openingStatus' => 'Open', 'repetition' => 'Weekly', 'additionalInformation' => array())))))), 'holidayServiceHours' => null);
	$conns[0]['languageVersions'] = array('fi' => array('description' => 'Vain tiistaisin.', 'contactPhoneNumbers' => array(array('type' => 'DomesticPhone', 'number' => '02 621 5888', 'chargeType' => 'Free', 'chargeDescription' => null, 'additionalInformation' => null)), 'contactEmails' => array(), 'contactWebPages' => array(), 'contactFaxNumbers' => array(), 'chargeTypeAdditionalInformation' => null));
	$conns[0]['chargeType'] = 'Charged';
	Ptv_Store::set_connections_for($f['service']['contentId'], $conns);

	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	assert_contains('ti 10.00–12.00', $html);
	assert_not_contains('ma 9.00–20.00', $html, 'channel hours replaced by connection hours');
	assert_contains('02 621 5888', $html);
	assert_not_contains('044 701 5800', $html, 'channel phone replaced by connection phone');
	assert_contains('Vain tiistaisin.', $html);
	assert_contains('Palvelu on maksullinen.', $html);
});

test('renderer: channel type filter and toggles', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'channelTypes' => array('EService'), 'showTitle' => false, 'showServiceHours' => false), '');
	assert_not_contains('Pääkirjasto', $html);
	assert_contains('Verkkokirjasto', $html);
	assert_not_contains('ptv-service__title', $html);
	assert_not_contains('ptv-hours', $html);
});

test('renderer: language switch with fallback', function () {
	$f = ptv_fixture();
	$GLOBALS['ptv_test_locale'] = 'sv_SE';
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$GLOBALS['ptv_test_locale'] = 'fi';
	assert_contains('Bibliotekets kundtjänst', $html);
	assert_contains('Servicekanaler', $html);
	assert_contains('Pääkirjasto', $html, 'channel without sv falls back to fi name');
	assert_contains('lang="sv"', $html);
});

test('renderer: output is escaped', function () {
	$f = ptv_fixture();
	$svc = $f['service'];
	$svc['languageVersions']['fi']['name'] = '<img src=x onerror=alert(1)>';
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_not_contains('<img', $html);
	assert_contains('&lt;img', $html);
});

test('renderer: summary duplicated at start of description is dropped', function () {
	assert_same("Toinen kappale.", Ptv_Renderer::strip_leading_summary("Tiivistelmä.\n\n\nToinen kappale.", 'Tiivistelmä.'));
	assert_same('', Ptv_Renderer::strip_leading_summary('Tiivistelmä.', 'Tiivistelmä.'));
	assert_same('Tiivistelmä. Jatkuu samalla rivillä.', Ptv_Renderer::strip_leading_summary('Tiivistelmä. Jatkuu samalla rivillä.', 'Tiivistelmä.'), 'same paragraph is kept');
	assert_same('Muu teksti.', Ptv_Renderer::strip_leading_summary('Muu teksti.', 'Tiivistelmä.'));
	assert_same(null, Ptv_Renderer::strip_leading_summary(null, 'x'));
});

test('renderer: machine translated version is used for uk with notice and sanitised HTML', function () {
	$f = ptv_fixture();
	Ptv_Store::put_mt(Ptv_Store::CPT_SERVICE, $f['service']['contentId'], array('uk' => array('fields' => array(
		'name' => 'Обслуговування бібліотеки',
		'summary' => 'Позичайте.',
		'description' => '<p>Власний <strong>опис</strong>.</p><script>alert(1)</script>',
		'legislationLinks' => array(),
	))));
	$GLOBALS['ptv_test_locale'] = 'uk';
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$GLOBALS['ptv_test_locale'] = 'fi';
	assert_contains('Обслуговування бібліотеки', $html);
	assert_contains('<strong>опис</strong>', $html);
	assert_not_contains('<script>', $html);
	assert_contains('ptv-service__machine-notice', $html);
	assert_contains('Pohjakuvauksen kuvaus.', $html, 'GD without uk MT falls back to Finnish markdown');
	assert_contains('lang="uk"', $html);
});

test('renderer: machine translation notice can be filtered off', function () {
	$f = ptv_fixture();
	Ptv_Store::put_mt(Ptv_Store::CPT_SERVICE, $f['service']['contentId'], array('uk' => array('fields' => array('name' => 'X'))));
	$GLOBALS['ptv_test_filters']['ptv_show_machine_translation_notice'] = false;
	$GLOBALS['ptv_test_locale'] = 'uk';
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$GLOBALS['ptv_test_locale'] = 'fi';
	unset($GLOBALS['ptv_test_filters']['ptv_show_machine_translation_notice']);
	assert_not_contains('ptv-service__machine-notice', $html);
});

test('renderer: permit extra fields are shown', function () {
	$f = ptv_fixture();
	$svc = $f['service'];
	$svc['serviceType'] = 'PermitOrOtherObligation';
	$svc['languageVersions']['fi']['processingTimeAdditionalInformation'] = 'Noin kaksi viikkoa.';
	$svc['languageVersions']['fi']['deadlineAdditionalInformation'] = 'Hae 30 päivää ennen.';
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_contains('<h3 class="ptv-service__heading">Käsittelyaika</h3><p>Noin kaksi viikkoa.</p>', $html);
	assert_contains('Määräaika', $html);
	assert_not_contains('Voimassaoloaika', $html, 'empty field renders nothing');
});

test('renderer: machine translated hour headings and connection texts appear on uk page', function () {
	$f = ptv_fixture();
	$conns = $f['connections'];
	$conns[0]['languageVersions'] = array('fi' => array('description' => 'Vain tiistaisin.', 'contactPhoneNumbers' => array(), 'contactEmails' => array(), 'contactWebPages' => array(), 'contactFaxNumbers' => array(), 'chargeTypeAdditionalInformation' => null));
	Ptv_Store::set_connections_for($f['service']['contentId'], $conns);
	Ptv_Store::put_mt(Ptv_Store::CPT_SERVICE, $f['service']['contentId'], array('uk' => array(
		'fields' => array('name' => 'Бібліотека'),
		'connections' => array($f['location']['contentId'] => array('fields' => array('description' => '<p>Тільки по вівторках.</p>'), 'maps' => array())),
	)));
	$loc = $f['location'];
	$loc['serviceHours']['hours'][0]['heading'] = array('fi' => 'Talviaika');
	$loc['languageVersions']['fi']['contactPhoneNumbers'][0]['additionalInformation'] = 'Neuvonta';
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $loc);
	Ptv_Store::put_mt(Ptv_Store::CPT_CHANNEL, $loc['contentId'], array('uk' => array(
		'fields' => array('name' => 'Головна бібліотека', 'contactPhoneNumbers' => array(array('type' => 'DomesticPhone', 'number' => '044 701 5800', 'chargeType' => 'Charged', 'chargeDescription' => null, 'additionalInformation' => 'Довідка')), 'contactEmails' => array(), 'contactWebPages' => array(), 'contactFaxNumbers' => array()),
		'maps' => array('serviceHours.hours.0.heading' => 'Зимовий час'),
	)));
	$GLOBALS['ptv_test_locale'] = 'uk';
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$GLOBALS['ptv_test_locale'] = 'fi';
	assert_contains('Головна бібліотека', $html);
	assert_contains('Зимовий час', $html, 'hour heading from maps');
	assert_contains('Довідка', $html, 'nested phone info from fields');
	assert_contains('Тільки по вівторках.', $html, 'connection description from service mt');
	assert_not_contains('Talviaika', $html);
});

test('renderer: every external link opens in a new tab with a safe rel', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'showLegislation' => true), '');
	preg_match_all('/<a\s[^>]*>/', $html, $m);
	$links = $m[0];
	if (count($links) < 4) {
		throw new RuntimeException('fixture should render several links, got ' . count($links));
	}
	foreach ($links as $tag) {
		$is_web = (bool) preg_match('/href="https?:/', $tag);
		if ($is_web) {
			assert_contains('target="_blank"', $tag, 'web link opens in a new tab');
			assert_contains('rel="noopener noreferrer"', $tag, 'web link has a safe rel');
		} else {
			assert_not_contains('target=', $tag, 'mailto/tel links stay in the same tab');
		}
	}
});

function ptv_codes_fixture(): void
{
	$GLOBALS['ptv_test_options']['ptv_codes'] = array(
		'municipality' => array('783' => array('fi' => 'Säkylä'), '050' => array('fi' => 'Eura')),
		'language'     => array('fi' => array('fi' => 'suomi', 'en' => 'Finnish'), 'sv' => array('fi' => 'ruotsi', 'en' => 'Swedish')),
		'postal'       => array('28100' => array('fi' => 'PORI')),
	);
}

test('renderer: service languages, area, alternative name and update date are shown', function () {
	$f = ptv_fixture();
	ptv_codes_fixture();
	$svc = $f['service'];
	$svc['serviceLanguages'] = array('fi', 'sv');
	$svc['area'] = array('areaType' => 'LimitedArea', 'municipalities' => array('783', '050'), 'regions' => array(), 'wellbeingServicesCounties' => array());
	$svc['publishedAt'] = '2026-03-05T10:15:00.000Z';
	$svc['languageVersions']['fi']['alternativeName'] = 'Kirjasto';
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_contains('Palvelukielet</span> suomi, ruotsi', $html);
	assert_contains('Saatavilla alueella</span> Säkylä, Eura', $html);
	assert_contains('<span class="ptv-service__alternative-name">(Kirjasto)</span>', $html);
	assert_contains('Tiedot päivitetty PTV:ssä 5.3.2026', $html);
});

test('renderer: whole country area and toggles off', function () {
	$f = ptv_fixture();
	ptv_codes_fixture();
	$svc = $f['service'];
	$svc['area'] = array('areaType' => 'WholeCountryExceptAland');
	$svc['serviceLanguages'] = array('fi');
	$svc['publishedAt'] = '2026-03-05T10:15:00.000Z';
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_contains('Saatavilla alueella</span> Koko maa paitsi Ahvenanmaa', $html);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId'], 'showServiceLanguages' => false, 'showArea' => false, 'showUpdatedAt' => false), '');
	assert_not_contains('Palvelukielet', $html);
	assert_not_contains('Saatavilla alueella', $html);
	assert_not_contains('Tiedot päivitetty', $html);
});

test('renderer: voucher is shown in the charge section', function () {
	$f = ptv_fixture();
	$svc = $f['service'];
	$svc['languageVersions']['fi']['voucher'] = array('voucherType' => 'WithUrl', 'urls' => array(array('name' => 'Palvelusetelit', 'url' => 'https://example.org/setelit', 'additionalInformation' => null)));
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_contains('Palveluseteli</span> <a href="https://example.org/setelit"', $html);
	$svc['languageVersions']['fi']['voucher'] = array('voucherType' => 'WithAdditionalInformation', 'additionalInformation' => 'Seteli käy yksityisillä.');
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId']), '');
	assert_contains('Palveluseteli</span> Seteli käy yksityisillä.', $html);
});

test('renderer: e-service requirements and accessibility level are shown', function () {
	$f = ptv_fixture();
	$es = $f['eservice'];
	$es['electronicIdentification'] = 'Required';
	$es['electronicSignature'] = array('type' => 'Required', 'numberOfRequiredSignatures' => 1);
	$es['languageVersions']['fi']['accessibilityClassificationLevel'] = 'PartiallyCompliant';
	$es['serviceLanguages'] = array('fi');
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $es);
	ptv_codes_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	assert_contains('Vaatii tunnistautumisen', $html);
	assert_contains('Vaatii sähköisen allekirjoituksen', $html);
	assert_contains('Täyttää saavutettavuusvaatimukset osittain', $html);
	assert_contains('<div class="ptv-meta ptv-meta--service-languages"><span class="ptv-label">Palvelukielet</span> suomi</div>', $html, 'channel languages sit next to the service hours');
});

test('renderer: contact groups are ordered web, email, phone, visiting address, postal address', function () {
	$f = ptv_fixture();
	ptv_codes_fixture();
	$loc = $f['location'];
	$loc['serviceLanguages'] = array('fi');
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $loc);
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$order = array();
	foreach (array('Verkkosivu', 'Sähköposti', 'Puhelin', 'Käyntiosoite', 'Postiosoite') as $label) {
		$pos = strpos($html, '<dt class="ptv-label">' . $label . '</dt>');
		if ($pos === false) {
			throw new RuntimeException($label . ' missing');
		}
		$order[] = $pos;
	}
	$sorted = $order;
	sort($sorted);
	assert_same($sorted, $order, 'labels appear in the required order');
	$languages = strpos($html, 'ptv-meta--service-languages');
	$hours     = strpos($html, '<div class="ptv-hours">');
	if ($languages === false || $hours === false || $languages > $hours || $languages < max($order)) {
		throw new RuntimeException('languages must come after contacts and right before hours');
	}
});

test('renderer: other responsible organisations and producers are listed', function () {
	$f = ptv_fixture();
	$svc = $f['service'];
	$svc['otherResponsibleOrganizations'] = array('org-b');
	$svc['producers'] = array(
		'selfProducedProducers' => array('organizations' => array('org-a')),
		'procuredProducers'     => array('organizations' => array(), 'other' => array(array('name' => array('fi' => 'Satakunnan Siivous Oy')))),
		'otherProducers'        => array('organizations' => array('org-c'), 'other' => array()),
	);
	Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	Ptv_Renderer::$organization_names = array('99999999-9999-9999-9999-999999999999' => 'Säkylän kunta', 'org-b' => 'Euran kunta', 'org-c' => 'Satakunnan hyvinvointialue');
	$html = Ptv_Renderer::render(array('serviceId' => $svc['contentId'], 'showOrganization' => true), '');
	Ptv_Renderer::$organization_names = array();
	assert_contains('Vastuuorganisaatio</span> Säkylän kunta', $html);
	assert_contains('Muut vastuuorganisaatiot</span> Euran kunta', $html);
	// PTV order: self produced, procured (organisations, then named others), other producers.
	assert_contains('Palvelun tuottajat</span> Satakunnan Siivous Oy, Satakunnan hyvinvointialue', $html);
});

test('renderer: service locations are native details/summary accordions by default', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	assert_contains('<details class="ptv-channel ptv-channel--servicelocation ptv-channel--collapsible" name="ptv-' . $f['service']['contentId'] . '-servicelocation" data-ptv-channel="' . $f['location']['contentId'] . '"><summary class="ptv-channel__summary-toggle"><h5 class="ptv-channel__name">Pääkirjasto</h5></summary>', $html);
	assert_contains('<div class="ptv-channel ptv-channel--eservice" data-ptv-channel="' . $f['eservice']['contentId'] . '">', $html, 'e-services stay open');
	assert_contains('</details>', $html);
});

test('renderer: accordion channel types are configurable', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'accordionChannelTypes' => array('EService')), '');
	assert_contains('<div class="ptv-channel ptv-channel--servicelocation"', $html);
	assert_contains('<details class="ptv-channel ptv-channel--eservice ptv-channel--collapsible"', $html);
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'accordionChannelTypes' => array()), '');
	assert_not_contains('<details', $html);
});

test('renderer: channel groups default to short channels first, service locations last', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	$eservice = strpos($html, 'ptv-channels__group--eservice');
	$location = strpos($html, 'ptv-channels__group--servicelocation');
	if ($eservice === false || $location === false || $eservice > $location) {
		throw new RuntimeException('e-services must come before service locations by default');
	}
});

test('renderer: channel group order is configurable', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'channelTypeOrder' => array('ServiceLocation', 'EService')), '');
	if (strpos($html, 'ptv-channels__group--servicelocation') > strpos($html, 'ptv-channels__group--eservice')) {
		throw new RuntimeException('custom order must put service locations first');
	}
	// Types missing from the order still render, after the ordered ones.
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'channelTypeOrder' => array('ServiceLocation')), '');
	assert_contains('ptv-channels__group--eservice', $html);
});

test('renderer: accordion channels in a group share a name so only one stays open', function () {
	$f = ptv_fixture();
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'accordionChannelTypes' => array('ServiceLocation', 'EService')), '');
	assert_contains('<details class="ptv-channel ptv-channel--servicelocation ptv-channel--collapsible" name="ptv-' . $f['service']['contentId'] . '-servicelocation"', $html);
	assert_contains('<details class="ptv-channel ptv-channel--eservice ptv-channel--collapsible" name="ptv-' . $f['service']['contentId'] . '-eservice"', $html, 'each group is its own accordion');
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId'], 'accordionExclusive' => false), '');
	assert_not_contains(' name="ptv-', $html);
});

test('renderer: repeated contact labels are grouped into one label with several values', function () {
	$f = ptv_fixture();
	$loc = $f['location'];
	$loc['location']['streetAddresses'][] = array('streetName' => array('fi' => 'Rantatie'), 'addressDetail' => '268', 'postalCode' => '28100', 'additionalInformation' => array(), 'coordinates' => array());
	$loc['languageVersions']['fi']['contactEmails'][] = array('email' => 'toinen@pori.fi');
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, $loc);
	$html = Ptv_Renderer::render(array('serviceId' => $f['service']['contentId']), '');
	assert_same(1, substr_count($html, '>Käyntiosoite</dt>'), 'one visiting address label');
	assert_same(1, substr_count($html, '>Sähköposti</dt>'), 'one email label');
	assert_contains('<dt class="ptv-label">Käyntiosoite</dt><dd class="ptv-contact ptv-contact--address"><a href="https://www.google.com/maps/search/?api=1&amp;query=Gallen-Kallelankatu%2012%2C%2028100%20PORI"', $html);
	assert_contains('</dd><dd class="ptv-contact ptv-contact--address"><a href="https://www.google.com/maps/search/?api=1&amp;query=Rantatie%20268%2C%2028100%20PORI"', $html);
	assert_contains('<dt class="ptv-label">Sähköposti</dt><dd class="ptv-contact ptv-contact--email"><a href="mailto:kirjasto@pori.fi">kirjasto@pori.fi</a></dd><dd class="ptv-contact ptv-contact--email"><a href="mailto:toinen@pori.fi">toinen@pori.fi</a></dd>', $html);
	assert_not_contains('<div class="ptv-contact', $html);
});
