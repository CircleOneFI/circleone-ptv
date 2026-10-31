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

function post_row(int $id, string $status, string $type, string $content): array
{
	return array('ID' => $id, 'post_status' => $status, 'post_type' => $type, 'post_content' => $content);
}

/** A ptv/service block whose service id is the digit repeated. */
function service_block(string $n): string
{
	return '<!-- wp:ptv/service {"serviceId":"' . str_repeat($n, 8) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 12) . '"} /-->';
}

test('translator: scope "used" counts blocks in published, private and scheduled posts only, never drafts or pending', function () {
	global $wpdb;
	$block = static fn(string $n) => '<!-- wp:ptv/service {"serviceId":"' . str_repeat($n, 8) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 4) . '-' . str_repeat($n, 12) . '"} /-->';
	$wpdb->rows = array(
		post_row(1, 'publish', 'page', $block('1')),
		post_row(2, 'draft',   'page', $block('2')), // a contributor can save this
		post_row(3, 'pending', 'page', $block('3')), // and submit this for review
		post_row(4, 'private', 'page', $block('4')),
		post_row(5, 'future',  'page', $block('5')),
		post_row(6, 'publish', 'revision', $block('6')),
		post_row(7, 'trash',   'page', $block('7')),
	);
	$ids = Ptv_Translator::services_used_in_blocks();
	$wpdb->rows = array();
	sort($ids);
	assert_same(array(
		'11111111-1111-1111-1111-111111111111',
		'44444444-4444-4444-4444-444444444444',
		'55555555-5555-5555-5555-555555555555',
	), $ids);
});

test('translator: scope "used" counts only viewable post types, not stored form messages or the plugin\'s own posts', function () {
	global $wpdb;
	$wpdb->rows = array(
		post_row(1, 'publish', 'page', service_block('1')),
		post_row(2, 'publish', 'post', service_block('2')),
		post_row(3, 'publish', 'flamingo_inbound', service_block('3')), // a stored contact form message, anonymous input
		post_row(4, 'publish', 'ptv_service', service_block('4')),
	);
	$ids = Ptv_Translator::services_used_in_blocks();
	$wpdb->rows = array();
	sort($ids);
	assert_same(array('11111111-1111-1111-1111-111111111111', '22222222-2222-2222-2222-222222222222'), $ids);
});

test('translator: scope "used" reads service ids from ptv/service blocks only, including nested ones and synced patterns', function () {
	global $wpdb;
	$wpdb->rows = array(
		// The marker in a paragraph plus a bare id string must not count: one marker must not unlock any number of ids.
		post_row(1, 'publish', 'page', '<!-- wp:paragraph --><p>wp:ptv/service "serviceId":"11111111-1111-1111-1111-111111111111"</p><!-- /wp:paragraph -->'),
		post_row(2, 'publish', 'page', '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">' . service_block('2') . '</div><!-- /wp:group -->'),
		post_row(3, 'publish', 'page', '<!-- wp:block {"ref":42} /-->'),
		post_row(42, 'publish', 'wp_block', service_block('3')), // synced pattern used by page 3
		post_row(43, 'publish', 'wp_block', service_block('4')), // synced pattern nobody uses
		post_row(5, 'publish', 'page', '<!-- wp:ptv/service {"serviceId":"not-a-uuid"} /-->'),
	);
	$ids = Ptv_Translator::services_used_in_blocks();
	$wpdb->rows = array();
	sort($ids);
	assert_same(array('22222222-2222-2222-2222-222222222222', '33333333-3333-3333-3333-333333333333'), $ids);
});
