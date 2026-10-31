<?php
declare(strict_types=1);

test('translator: identical strings are sent once and every caller gets its translation', function () {
	$t = new Translator_With_Fake_Deepl();
	$result = $t->translate_strings(array('Kristalliranta', 'Uimapaikka', 'Kristalliranta'), 'fi', 'uk');
	assert_same(array('UK:Kristalliranta', 'UK:Uimapaikka', 'UK:Kristalliranta'), $result);
	assert_same(array(array('Kristalliranta', 'Uimapaikka')), $t->deepl->batches, 'duplicate sent once');
});

test('translator: a service translation is kept when a later connection exceeds the budget', function () {
	Ptv_Store::reset();
	$GLOBALS['ptv_test_options'] = array();
	$svc = service('svc-1', 'Kirjasto');
	$svc['languageVersions']['fi']['summary'] = 'Lainaa.';
	$pid = Ptv_Store::put(Ptv_Store::CPT_SERVICE, $svc);
	$conn = connection('svc-1', 'ch-1');
	$conn['languageVersions'] = array('fi' => array('description' => str_repeat('Pitkä liitoskuvaus. ', 20)));
	Ptv_Store::set_connections($pid, array($conn));

	$t = new Translator_With_Fake_Deepl(50); // enough for the service name and summary, not for the connection text
	$result = $t->translate_entity(Ptv_Store::CPT_SERVICE, $pid, array('uk'));
	assert_same(true, is_wp_error($result) && $result->get_error_code() === 'ptv_mt_budget', 'budget error reported');

	$mt = Ptv_Store::get_mt($pid);
	assert_same('UK:Kirjasto', $mt['uk']['fields']['name'] ?? null, 'paid service translation stored');
	assert_same('UK:Lainaa.', $mt['uk']['fields']['summary'] ?? null);

	// Next run with a bigger budget sends only the connection text, not the service again.
	$t2 = new Translator_With_Fake_Deepl(0);
	$t2->translate_entity(Ptv_Store::CPT_SERVICE, $pid, array('uk'));
	assert_same(1, count($t2->deepl->batches));
	assert_same(false, in_array('Kirjasto', $t2->deepl->batches[0], true), 'service name not resent');
});

test('translator: the budget counts characters, not bytes', function () {
	Ptv_Store::reset();
	$GLOBALS['ptv_test_options'] = array();
	$pid = Ptv_Store::put(Ptv_Store::CPT_SERVICE, service('svc-1', 'Pääkirjasto')); // 11 characters, 13 bytes
	$t = new Translator_With_Fake_Deepl(11);
	$result = $t->translate_entity(Ptv_Store::CPT_SERVICE, $pid, array('uk'));
	assert_same(false, is_wp_error($result), 'an 11 character name fits an 11 character budget');
	assert_same(11, $t->chars_used());
});

test('translator: clear_translations removes one language or all of them', function () {
	Ptv_Store::reset();
	$pid = Ptv_Store::put(Ptv_Store::CPT_SERVICE, service('svc-1'));
	Ptv_Store::set_mt($pid, array('uk' => array('fields' => array('name' => 'A')), 'en' => array('fields' => array('name' => 'B'))));
	assert_same(true, Ptv_Translator::clear_translations($pid, array('uk')));
	assert_same(array('en'), array_keys(Ptv_Store::get_mt($pid)));
	assert_same(true, Ptv_Translator::clear_translations($pid, null));
	assert_same(array(), Ptv_Store::get_mt($pid));
	assert_same(false, Ptv_Translator::clear_translations($pid, array('uk')), 'nothing left to clear');
});
