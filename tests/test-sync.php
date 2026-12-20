<?php
declare(strict_types=1);

test(
	'sync: translation budget is shared by every tick of one run',
	function () {
		// Five services, each costing 400 characters to translate; the run may spend 1000 in total.
		$services = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$services[] = service( "svc-$i", "Palvelu $i" );
		}
		sync_setup( array( 'service/search' => page( $services ) ), array( 'translation_char_budget' => 1000 ) );
		Fake_Translator::$cost                = 400;
		Fake_Translator::$requests_per_entity = Ptv_Sync::REQUESTS_PER_TICK; // one entity per cron tick

		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		for ( $tick = 0; $tick < 20 && Ptv_Sync::is_running(); $tick++ ) {
			Ptv_Sync::tick();
		}

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		assert_same( 2, count( Fake_Translator::$translated ), 'only two entities fit in a 1000 character budget' );
		assert_same( 800, $state['mt_chars'] );
	}
);

test(
	'sync: a synchronous runner does not also schedule a cron tick',
	function () {
		sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		assert_same( false, wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'no tick while the caller runs the sync itself' );
		Ptv_Sync::run_to_completion();
		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( false, wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'nothing left to schedule' );
	}
);

test(
	'sync: a tick does not work while another worker holds the lock',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		update_option( Ptv_Sync::LOCK_OPTION, time() ); // another worker is inside work()
		Ptv_Sync::tick();
		assert_same( 'services', Ptv_Sync::state()['step'], 'state untouched' );
		assert_same( 0, $client->request_count(), 'no API calls made' );
		assert_same( true, (bool) wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'tick is retried later' );
	}
);

test(
	'sync: a stale lock is taken over',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		update_option( Ptv_Sync::LOCK_OPTION, time() - 2 * Ptv_Sync::LOCK_TIMEOUT );
		Ptv_Sync::run_to_completion();
		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( false, get_option( Ptv_Sync::LOCK_OPTION, false ), 'lock released after work' );
	}
);

test(
	'sync: of two workers that see the same stale lock, only one takes it over',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		$stale = time() - 2 * Ptv_Sync::LOCK_TIMEOUT;
		update_option( Ptv_Sync::LOCK_OPTION, $stale );
		$other = (string) ( time() + 1 );
		$GLOBALS['ptv_test_after_read'][ Ptv_Sync::LOCK_OPTION ] = static function ( $value ) use ( $stale, $other ): bool {
			if ( (int) $value !== $stale ) {
				return false;
			}
			$GLOBALS['ptv_test_options'][ Ptv_Sync::LOCK_OPTION ] = $other; // the other worker takes it over first
			return true;
		};
		Ptv_Sync::tick();
		assert_same( 0, $client->request_count(), 'this worker does not work' );
		assert_same( $other, (string) get_option( Ptv_Sync::LOCK_OPTION ), 'the other worker keeps its lock' );
	}
);

test(
	'sync: a cancelled run is not resumed by a late tick',
	function () {
		sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		Ptv_Sync::cancel();
		Ptv_Sync::tick();
		assert_same( 'cancelled', Ptv_Sync::state()['status'] );
	}
);

test(
	'sync: a transient channel fetch error does not delete the local channel in cleanup',
	function () {
		$client = sync_setup(
			array(
				'service/search'       => page( array( service( 'svc-1' ) ) ),
				'connection/search'    => page( array( connection( 'svc-1', 'ch-1' ), connection( 'svc-1', 'ch-2' ) ) ),
				'service-channel/ch-1' => new WP_Error( 'ptv_http_500', 'PTV API 500 for service-channel/ch-1', array( 'status' => 500 ) ),
				'service-channel/ch-2' => channel( 'ch-2', 'Toimiva' ),
			)
		);
		// ch-1 exists locally from an earlier run.
		Ptv_Store::put( Ptv_Store::CPT_CHANNEL, channel( 'ch-1', 'Vanha kopio' ), 'earlier-run' );

		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		assert_same( array( 'ch-1', 'ch-2' ), Ptv_Store::content_ids( Ptv_Store::CPT_CHANNEL ), 'ch-1 kept despite the fetch error' );
		assert_same( 'Vanha kopio', Ptv_Store::get_by_content_id( Ptv_Store::CPT_CHANNEL, 'ch-1' )['languageVersions']['fi']['name'] );
	}
);

test(
	'sync: a channel the API reports as not found is deleted in cleanup',
	function () {
		sync_setup(
			array(
				'service/search'       => page( array( service( 'svc-1' ) ) ),
				'connection/search'    => page( array( connection( 'svc-1', 'ch-1' ) ) ),
				'service-channel/ch-1' => new WP_Error( 'ptv_not_found', 'Not found', array( 'status' => 404 ) ),
			)
		);
		Ptv_Store::put( Ptv_Store::CPT_CHANNEL, channel( 'ch-1' ), 'earlier-run' );
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();
		assert_same( array(), Ptv_Store::content_ids( Ptv_Store::CPT_CHANNEL ) );
	}
);

test(
	'sync: a transient general description error keeps the local copy',
	function () {
		sync_setup(
			array(
				'service/search'           => page( array( array( 'generalDescriptionContentId' => 'gd-1' ) + service( 'svc-1', 'P' ) ) ),
				'general-description/gd-1' => new WP_Error( 'ptv_http_503', 'PTV API 503', array( 'status' => 503 ) ),
			)
		);
		Ptv_Store::put(
			Ptv_Store::CPT_GD,
			array(
				'contentId'        => 'gd-1',
				'languageVersions' => array( 'fi' => array( 'name' => 'Pohja' ) ),
			),
			'earlier-run'
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();
		assert_same( array( 'gd-1' ), Ptv_Store::content_ids( Ptv_Store::CPT_GD ) );
	}
);

function organization_response( string $id, array $names ): array {
	$versions = array();
	foreach ( $names as $lang => $name ) {
		$versions[ $lang ] = array( 'name' => $name );
	}
	return array(
		'contentId'        => $id,
		'languageVersions' => $versions,
	);
}

test(
	'sync: organisation names of every local service are stored in the code lists',
	function () {
		$svc_1  = service(
			'svc-1',
			'A',
			array(
				'otherResponsibleOrganizations' => array( 'org-2' ),
				'producers'                     => array(
					'procuredProducers' => array(
						'organizations' => array( 'org-3' ),
						'other'         => array(),
					),
				),
			)
		);
		$svc_2  = service( 'svc-2', 'B' ); // same main organisation as svc-1
		$client = sync_setup(
			array(
				'service/search'     => page( array( $svc_1, $svc_2 ) ),
				'organization/org-1' => organization_response(
					'org-1',
					array(
						'fi' => 'Säkylän kunta',
						'sv' => 'Säkylä kommun',
					)
				),
				'organization/org-2' => organization_response( 'org-2', array( 'fi' => 'Euran kunta' ) ),
				'organization/org-3' => organization_response( 'org-3', array( 'fi' => 'Satakunnan hyvinvointialue' ) ),
			)
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( 'Säkylän kunta', Ptv_Codes::name( 'organization', 'org-1', 'fi' ) );
		assert_same( 'Säkylä kommun', Ptv_Codes::name( 'organization', 'org-1', 'sv' ) );
		assert_same( 'Euran kunta', Ptv_Codes::name( 'organization', 'org-2', 'fi' ) );
		assert_same( 'Satakunnan hyvinvointialue', Ptv_Codes::name( 'organization', 'org-3', 'fi' ) );
		$org_calls = array_filter( $client->calls, static fn( $c ) => str_starts_with( $c['path'], 'organization/' ) );
		assert_same( 3, count( $org_calls ), 'each organisation is fetched once per run' );
	}
);

test(
	'sync: incremental runs fetch only unknown organisations and a failed fetch keeps the old name',
	function () {
		$client = sync_setup(
			array(
				'service/search'     => page( array( service( 'svc-1', 'A', array( 'otherResponsibleOrganizations' => array( 'org-2' ) ) ) ) ),
				'organization/org-1' => new WP_Error( 'ptv_http_503', 'PTV API 503', array( 'status' => 503 ) ),
				'organization/org-2' => organization_response( 'org-2', array( 'fi' => 'Euran kunta' ) ),
			)
		);
		Ptv_Codes::put( 'organization', 'org-1', array( 'fi' => 'Säkylän kunta' ) );
		update_option(
			Ptv_Sync::LAST_SYNC_OPTION,
			array(
				'started_at'      => time() - 3600,
				'full_started_at' => time() - 3600,
			)
		);

		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		assert_same( 0, $state['errors'], 'a missing organisation name is not an error' );
		$org_calls = array_values( array_map( static fn( $c ) => $c['path'], array_filter( $client->calls, static fn( $c ) => str_starts_with( $c['path'], 'organization/' ) ) ) );
		assert_same( array( 'organization/org-2' ), $org_calls, 'the known organisation is not refetched in an incremental run' );
		assert_same( 'Säkylän kunta', Ptv_Codes::name( 'organization', 'org-1', 'fi' ) );
		assert_same( 'Euran kunta', Ptv_Codes::name( 'organization', 'org-2', 'fi' ) );

		// A full run refreshes every name; the failed one keeps its old value.
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();
		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( 'Säkylän kunta', Ptv_Codes::name( 'organization', 'org-1', 'fi' ), 'old name kept after a failed fetch' );
	}
);

test(
	'sync: steps follow the run order, full runs skip the archive step and incremental runs skip cleanup',
	function () {
		$full = Ptv_Sync_Mode::Full;
		$inc  = Ptv_Sync_Mode::Incremental;
		assert_same( Ptv_Sync_Step::Connections, Ptv_Sync_Step::Services->next( $full ) );
		assert_same( Ptv_Sync_Step::Channels, Ptv_Sync_Step::Connections->next( $inc ) );
		assert_same( Ptv_Sync_Step::Gds, Ptv_Sync_Step::Channels->next( $full ) );
		assert_same( Ptv_Sync_Step::Organizations, Ptv_Sync_Step::Gds->next( $full ) );
		assert_same( Ptv_Sync_Step::Codes, Ptv_Sync_Step::Organizations->next( $full ) );
		assert_same( Ptv_Sync_Step::Translate, Ptv_Sync_Step::Codes->next( $full ), 'full runs have nothing to archive' );
		assert_same( Ptv_Sync_Step::Archived, Ptv_Sync_Step::Codes->next( $inc ) );
		assert_same( Ptv_Sync_Step::Translate, Ptv_Sync_Step::Archived->next( $inc ) );
		assert_same( Ptv_Sync_Step::Cleanup, Ptv_Sync_Step::Translate->next( $full ) );
		assert_same( Ptv_Sync_Step::Done, Ptv_Sync_Step::Translate->next( $inc ), 'incremental runs never delete unseen posts' );
		assert_same( Ptv_Sync_Step::Done, Ptv_Sync_Step::Cleanup->next( $full ) );
		assert_same( Ptv_Sync_Step::Done, Ptv_Sync_Step::Done->next( $full ) );
		assert_same( 'services', Ptv_Sync_Step::Services->value, 'the state option keeps the step as its string value' );
	}
);

/**
 * service/search with $pages pages of one service each. Every request takes
 * $seconds on the test clock; $during(page) runs inside the request, as if
 * another process acted while this worker waits for the API.
 */
function slow_service_pages( int $pages, int $seconds, ?callable $during = null ): callable {
	return static function ( array $query ) use ( $pages, $seconds, $during ): array {
		$GLOBALS['ptv_test_now'] += $seconds;
		$page                     = (int) ( $query['page'] ?? 1 );
		if ( $during ) {
			$during( $page );
		}
		return array(
			'page'       => $page,
			'pageSize'   => 100,
			'totalItems' => $pages,
			'totalPages' => $pages,
			'items'      => array( service( "svc-$page" ) ),
		);
	};
}

test(
	'sync: a cron tick stops starting requests when its time budget is spent',
	function () {
		$client = sync_setup( array( 'service/search' => slow_service_pages( 100, 25 ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		Ptv_Sync::tick();

		$expected = intdiv( Ptv_Sync::BATCH_TIME_LIMIT, 25 ) + 1; // the request that crosses the limit is the last one started
		assert_same( true, $expected < Ptv_Sync::REQUESTS_PER_TICK, 'the time limit, not the request limit, ends this tick' );
		assert_same( $expected, $client->request_count() );
		$state = Ptv_Sync::state();
		assert_same( 'running', $state['status'] );
		assert_same( $expected + 1, $state['page'], 'progress saved' );
		assert_same( true, (bool) wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'continuation scheduled' );
		assert_same( false, get_option( Ptv_Sync::LOCK_OPTION, false ), 'lock released' );
	}
);

test(
	'sync: the admin time budget is checked between requests, not only between batches',
	function () {
		$client = sync_setup( array( 'service/search' => slow_service_pages( 100, 15 ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion( 20 );

		assert_same( 2, $client->request_count(), 'the second request crossed the 20 second budget' );
		assert_same( 3, Ptv_Sync::state()['page'], 'progress saved' );
		assert_same( true, (bool) wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'cron continues the run' );
	}
);

test(
	'sync: a cancel during active work stops the worker and is not overwritten',
	function () {
		$cancelled_at_once = null;
		$client            = sync_setup(
			array(
				'service/search' => slow_service_pages(
					100,
					1,
					static function ( int $page ) use ( &$cancelled_at_once ): void {
						if ( $page === 2 ) {
							$cancelled_at_once = Ptv_Sync::cancel(); // the admin button, while this worker holds the lock
						}
					}
				),
			)
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( false, $cancelled_at_once, 'cancel() reports that the active worker will stop the run' );
		$state = Ptv_Sync::state();
		assert_same( 'cancelled', $state['status'] );
		assert_same( 2, $client->request_count(), 'no request started after the cancel' );
		assert_contains( 'Sync cancelled by user.', implode( "\n", $state['log'] ) );
		assert_same( false, wp_next_scheduled( Ptv_Sync::CRON_TICK ), 'nothing left to schedule' );
		assert_same( false, get_option( Ptv_Sync::CANCEL_OPTION, false ), 'cancel request consumed' );
		assert_same( false, get_option( Ptv_Sync::LOCK_OPTION, false ), 'lock released' );
	}
);

test(
	'sync: a cancel requested while a worker is busy is honoured by the next worker',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		update_option( Ptv_Sync::LOCK_OPTION, time() ); // a worker is inside work()
		assert_same( false, Ptv_Sync::cancel() );
		assert_same( 'running', Ptv_Sync::state()['status'], 'the busy worker owns the state' );
		delete_option( Ptv_Sync::LOCK_OPTION ); // it finished its batch without seeing the request
		Ptv_Sync::tick();
		assert_same( 'cancelled', Ptv_Sync::state()['status'] );
		assert_same( 0, $client->request_count() );
	}
);

test(
	'sync: a forced restart is not overwritten by the old worker',
	function () {
		$new_run = null;
		$client  = sync_setup(
			array(
				'service/search' => slow_service_pages(
					100,
					1,
					static function ( int $page ) use ( &$new_run ): void {
						if ( $page === 2 ) {
							// wp ptv sync --force in another process, after this worker's lock went stale.
							update_option( Ptv_Sync::LOCK_OPTION, time() - 2 * Ptv_Sync::LOCK_TIMEOUT );
							assert_same( true, Ptv_Sync::cancel() );
							assert_same( true, Ptv_Sync::start( Ptv_Sync_Mode::Full, false ) );
							$new_run = Ptv_Sync::state()['run'];
						}
					}
				),
			)
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		$old_run = Ptv_Sync::state()['run'];
		Ptv_Sync::run_to_completion();

		$state = Ptv_Sync::state();
		assert_same( true, $new_run !== null && $new_run !== $old_run );
		assert_same( $new_run, $state['run'], 'the new run is kept' );
		assert_same( 'running', $state['status'] );
		assert_same( 1, $state['page'], 'the old worker\'s progress is not saved over the new run' );
		assert_same( 2, $client->request_count(), 'the old worker stops and does not work on the new run' );
	}
);

/**
 * Sync setup for one service with $count connections that each need their
 * own DeepL call, translated by the real translator logic. Every DeepL call
 * takes $seconds on the test clock; $during(call) runs inside it, numbered
 * across the whole run. Returns the DeepL stand-ins, one per translator.
 *
 * @return ArrayObject<int, Fake_Deepl_Client>
 */
function slow_connection_translations( int $count, int $seconds, ?callable $during = null ): ArrayObject {
	$connections = array();
	$channels    = array();
	for ( $i = 1; $i <= $count; $i++ ) {
		$connection                        = connection( 'svc-1', "ch-$i" );
		$connection['languageVersions']    = array( 'fi' => array( 'description' => "Liitos $i." ) );
		$connections[]                     = $connection;
		$channel                           = channel( "ch-$i" );
		$channel['languageVersions']['uk'] = array( 'name' => 'Канал' ); // PTV's own version: the channel needs no DeepL
		$channels[]                        = $channel;
	}
	sync_setup(
		array(
			'service/search'         => page( array( service( 'svc-1', 'Kirjasto' ) ) ),
			'connection/search'      => page( $connections ),
			'service-channel/search' => page( $channels ),
		)
	);
	update_option( 'ptv_labels_uk', Ptv_Lang::label_set( 'en' ) ); // labels cached, only entity text goes to DeepL
	$deepls                       = new ArrayObject();
	$calls                        = 0;
	Ptv_Sync::$translator_factory = static function ( ?int $budget ) use ( $deepls, $seconds, $during, &$calls ): Ptv_Translator {
		$translator                = new Translator_With_Fake_Deepl( $budget );
		$translator->deepl->during = static function () use ( $seconds, $during, &$calls ): void {
			$GLOBALS['ptv_test_now'] += $seconds;
			++$calls;
			if ( $during ) {
				$during( $calls );
			}
		};
		$deepls[]                  = $translator->deepl;
		return $translator;
	};
	return $deepls;
}

/** @return string[] Every string sent to DeepL, in order. */
function deepl_sent( ArrayObject $deepls ): array {
	$sent = array();
	foreach ( $deepls as $deepl ) {
		foreach ( $deepl->batches as $batch ) {
			array_push( $sent, ...$batch );
		}
	}
	return $sent;
}

test(
	'sync: the time limit is checked between the DeepL calls of one entity, and the entity resumes',
	function () {
		$deepls = slow_connection_translations( 10, 25 );
		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		Ptv_Sync::tick();

		$expected = intdiv( Ptv_Sync::BATCH_TIME_LIMIT, 25 ) + 1; // the call that crosses the limit is the last one started
		assert_same( $expected, count( deepl_sent( $deepls ) ), 'no DeepL call started after the time limit' );
		$state = Ptv_Sync::state();
		assert_same( 'running', $state['status'] );
		assert_same( 'translate', $state['step'] );
		assert_same( 0, $state['translate_index'], 'the unfinished service is resumed, not skipped' );
		assert_same( 0, $state['errors'], 'a pause is not an error' );
		$pid = Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, 'svc-1' );
		assert_same( $expected - 1, count( Ptv_Store::get_mt( $pid )['uk']['connections'] ?? array() ), 'finished connection translations stored' );

		for ( $i = 0; $i < 20 && Ptv_Sync::is_running(); $i++ ) {
			Ptv_Sync::tick();
		}
		assert_same( 'finished', Ptv_Sync::state()['status'] );
		$sent = deepl_sent( $deepls );
		assert_same( 11, count( $sent ), 'the service name and ten connections, each sent once' );
		assert_same( $sent, array_values( array_unique( $sent ) ), 'nothing paid for twice' );
		assert_same( 10, count( Ptv_Store::get_mt( $pid )['uk']['connections'] ) );
		assert_same( 1, Ptv_Sync::state()['counts']['translated'] );
	}
);

test(
	'sync: a cancel during a DeepL call stops the remaining calls of the entity',
	function () {
		$deepls = slow_connection_translations(
			10,
			1,
			static function ( int $call ): void {
				if ( $call === 2 ) {
					Ptv_Sync::cancel(); // the admin button, while this worker holds the lock
				}
			}
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( 2, count( deepl_sent( $deepls ) ), 'no DeepL call started after the cancel' );
		$state = Ptv_Sync::state();
		assert_same( 'cancelled', $state['status'] );
		assert_contains( 'Sync cancelled by user.', implode( "\n", $state['log'] ) );
		$pid = Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, 'svc-1' );
		assert_same( 'UK:Kirjasto', Ptv_Store::get_mt( $pid )['uk']['fields']['name'] ?? null, 'paid translations kept' );
		assert_same( false, get_option( Ptv_Sync::CANCEL_OPTION, false ), 'cancel request consumed' );
	}
);
