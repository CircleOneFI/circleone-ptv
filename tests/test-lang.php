<?php
declare(strict_types=1);

test('lang: resolve from locale and explicit attribute', function () {
	$GLOBALS['ptv_test_locale'] = 'sv_SE';
	assert_same('sv', Ptv_Lang::resolve());
	assert_same('en', Ptv_Lang::resolve('en'));
	$GLOBALS['ptv_test_locale'] = 'de_DE';
	assert_same('fi', Ptv_Lang::resolve(), 'falls back to default language');
	$GLOBALS['ptv_test_locale'] = 'fi';
});

test('lang: pick version with fallback chain', function () {
	$versions = array('en' => array('name' => 'English'), 'sv' => array('name' => 'Svenska'));
	assert_same('Svenska', Ptv_Lang::pick_version($versions, 'sv')['name']);
	assert_same('Svenska', Ptv_Lang::pick_version($versions, 'fi')['name'], 'fi missing: sv before en');
	assert_same(null, Ptv_Lang::pick_version(array(), 'fi'));
});

test('lang: pick text ignores empty strings', function () {
	assert_same('Katu', Ptv_Lang::pick_text(array('fi' => '', 'sv' => 'Katu'), 'fi'));
	assert_same('', Ptv_Lang::pick_text(null, 'fi'));
});

test('lang: labels follow content language', function () {
	assert_same('Palveluajat', Ptv_Lang::label('service_hours', 'fi'));
	assert_same('Servicetider', Ptv_Lang::label('service_hours', 'sv'));
	assert_same('Service hours', Ptv_Lang::label('service_hours', 'en'));
	assert_same('Palveluajat', Ptv_Lang::label('service_hours', 'se'), 'sami falls back to fi labels');
});
