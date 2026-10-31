<?php
declare(strict_types=1);

test('sync: translation budget is shared by every tick of one run', function () {
	// Five services, each costing 400 characters to translate; the run may spend 1000 in total.
	$services = array();
	for ($i = 1; $i <= 5; $i++) {
		$services[] = service("svc-$i", "Palvelu $i");
	}
	sync_setup(array('service/search' => page($services)), array('translation_char_budget' => 1000));
	Fake_Translator::$cost                = 400;
	Fake_Translator::$requests_per_entity = Ptv_Sync::REQUESTS_PER_TICK; // one entity per cron tick

	Ptv_Sync::start('full');
	for ($tick = 0; $tick < 20 && Ptv_Sync::is_running(); $tick++) {
		Ptv_Sync::tick();
	}

	$state = Ptv_Sync::state();
	assert_same('finished', $state['status']);
	assert_same(2, count(Fake_Translator::$translated), 'only two entities fit in a 1000 character budget');
	assert_same(800, $state['mt_chars']);
});

test('sync: a synchronous runner does not also schedule a cron tick', function () {
	sync_setup(array('service/search' => page(array(service('svc-1')))));
	Ptv_Sync::start('full', false);
	assert_same(false, wp_next_scheduled(Ptv_Sync::CRON_TICK), 'no tick while the caller runs the sync itself');
	Ptv_Sync::run_to_completion();
	assert_same('finished', Ptv_Sync::state()['status']);
	assert_same(false, wp_next_scheduled(Ptv_Sync::CRON_TICK), 'nothing left to schedule');
});

test('sync: a tick does not work while another worker holds the lock', function () {
	$client = sync_setup(array('service/search' => page(array(service('svc-1')))));
	Ptv_Sync::start('full');
	update_option(Ptv_Sync::LOCK_OPTION, time()); // another worker is inside work()
	Ptv_Sync::tick();
	assert_same('services', Ptv_Sync::state()['step'], 'state untouched');
	assert_same(0, $client->request_count(), 'no API calls made');
	assert_same(true, (bool) wp_next_scheduled(Ptv_Sync::CRON_TICK), 'tick is retried later');
});

test('sync: a stale lock is taken over', function () {
	$client = sync_setup(array('service/search' => page(array(service('svc-1')))));
	Ptv_Sync::start('full');
	update_option(Ptv_Sync::LOCK_OPTION, time() - 2 * Ptv_Sync::LOCK_TIMEOUT);
	Ptv_Sync::run_to_completion();
	assert_same('finished', Ptv_Sync::state()['status']);
	assert_same(false, get_option(Ptv_Sync::LOCK_OPTION, false), 'lock released after work');
});

test('sync: a cancelled run is not resumed by a late tick', function () {
	sync_setup(array('service/search' => page(array(service('svc-1')))));
	Ptv_Sync::start('full');
	Ptv_Sync::cancel();
	Ptv_Sync::tick();
	assert_same('cancelled', Ptv_Sync::state()['status']);
});

test('sync: a transient channel fetch error does not delete the local channel in cleanup', function () {
	$client = sync_setup(array(
		'service/search'        => page(array(service('svc-1'))),
		'connection/search'     => page(array(connection('svc-1', 'ch-1'), connection('svc-1', 'ch-2'))),
		'service-channel/ch-1'  => new WP_Error('ptv_http_500', 'PTV API 500 for service-channel/ch-1', array('status' => 500)),
		'service-channel/ch-2'  => channel('ch-2', 'Toimiva'),
	));
	// ch-1 exists locally from an earlier run.
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, channel('ch-1', 'Vanha kopio'), 'earlier-run');

	Ptv_Sync::start('full', false);
	Ptv_Sync::run_to_completion();

	$state = Ptv_Sync::state();
	assert_same('finished', $state['status']);
	assert_same(array('ch-1', 'ch-2'), Ptv_Store::content_ids(Ptv_Store::CPT_CHANNEL), 'ch-1 kept despite the fetch error');
	assert_same('Vanha kopio', Ptv_Store::get_by_content_id(Ptv_Store::CPT_CHANNEL, 'ch-1')['languageVersions']['fi']['name']);
});

test('sync: a channel the API reports as not found is deleted in cleanup', function () {
	sync_setup(array(
		'service/search'        => page(array(service('svc-1'))),
		'connection/search'     => page(array(connection('svc-1', 'ch-1'))),
		'service-channel/ch-1'  => new WP_Error('ptv_not_found', 'Not found', array('status' => 404)),
	));
	Ptv_Store::put(Ptv_Store::CPT_CHANNEL, channel('ch-1'), 'earlier-run');
	Ptv_Sync::start('full', false);
	Ptv_Sync::run_to_completion();
	assert_same(array(), Ptv_Store::content_ids(Ptv_Store::CPT_CHANNEL));
});

test('sync: a transient general description error keeps the local copy', function () {
	sync_setup(array(
		'service/search'            => page(array(array('generalDescriptionContentId' => 'gd-1') + service('svc-1', 'P'))),
		'general-description/gd-1'  => new WP_Error('ptv_http_503', 'PTV API 503', array('status' => 503)),
	));
	Ptv_Store::put(Ptv_Store::CPT_GD, array('contentId' => 'gd-1', 'languageVersions' => array('fi' => array('name' => 'Pohja'))), 'earlier-run');
	Ptv_Sync::start('full', false);
	Ptv_Sync::run_to_completion();
	assert_same(array('gd-1'), Ptv_Store::content_ids(Ptv_Store::CPT_GD));
});
