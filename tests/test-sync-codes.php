<?php
declare(strict_types=1);

/*
 * The codes step of a sync run: the code lists (languages, municipalities,
 * regions, wellbeing services counties, postal codes) the renderer turns
 * codes into names with.
 */

/** One page of a code list in the API's shape. */
function code_page( array $names, int $page = 1, int $pages = 1 ): array {
	$items = array();
	foreach ( $names as $code => $name ) {
		$items[] = array(
			'code' => (string) $code,
			'name' => array( 'fi' => $name ),
		);
	}
	return array(
		'page'       => $page,
		'pageSize'   => 100,
		'totalItems' => count( $items ) * $pages,
		'totalPages' => $pages,
		'items'      => $items,
	);
}

/** Every code list with one name, so a run finds nothing missing. */
function code_list_responses(): array {
	return array(
		'language-codes'                  => code_page( array( 'fi' => 'suomi' ) ),
		'municipality-codes'              => code_page( array( '783' => 'Säkylä' ) ),
		'region-codes'                    => code_page( array( '04' => 'Satakunta' ) ),
		'wellbeing-services-county-codes' => code_page( array( '06' => 'Satakunnan hyvinvointialue' ) ),
		'postal-codes'                    => code_page( array( '27800' => 'SÄKYLÄ' ) ),
	);
}

/** @return string[] Code list paths the fake client was asked for, in order. */
function code_calls( Fake_Api_Client $client ): array {
	$paths = array_map( static fn( $c ) => $c['path'], $client->calls );
	return array_values( array_filter( $paths, static fn( $p ) => in_array( $p, Ptv_Codes::LISTS, true ) ) );
}

test(
	'sync codes: the first full run fetches every code list, page by page',
	function () {
		$responses                 = code_list_responses();
		$responses['postal-codes'] = static fn( array $query ) => (int) $query['page'] === 1
			? code_page( array( '27800' => 'SÄKYLÄ' ), 1, 2 )
			: code_page( array( '27820' => 'ISO-VIMMA' ), 2, 2 );
		$client                    = sync_setup( $responses + array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );

		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( 'suomi', Ptv_Codes::name( 'language', 'fi', 'fi' ) );
		assert_same( 'Säkylä', Ptv_Codes::name( 'municipality', '783', 'fi' ) );
		assert_same( 'Satakunta', Ptv_Codes::name( 'region', '04', 'fi' ) );
		assert_same( 'Satakunnan hyvinvointialue', Ptv_Codes::name( 'wellbeing', '06', 'fi' ) );
		assert_same( 'SÄKYLÄ', Ptv_Codes::name( 'postal', '27800', 'fi' ) );
		assert_same( 'ISO-VIMMA', Ptv_Codes::name( 'postal', '27820', 'fi' ), 'the second page is part of the list' );
		assert_same( 6, count( code_calls( $client ) ), 'one request per page' );
	}
);

test(
	'sync codes: an incremental run fetches only the lists that have no names yet',
	function () {
		$client = sync_setup( code_list_responses() );
		earlier_full_sync();
		Ptv_Codes::store_names( 'language', array( 'fi' => array( 'fi' => 'suomi' ) ) );
		Ptv_Codes::store_names( 'municipality', array( '783' => array( 'fi' => 'Säkylä' ) ) );
		Ptv_Codes::put( 'organization', 'org-1', array( 'fi' => 'Säkylän kunta' ) );

		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();

		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( array( 'region-codes', 'wellbeing-services-county-codes', 'postal-codes' ), code_calls( $client ) );
		assert_same( 'SÄKYLÄ', Ptv_Codes::name( 'postal', '27800', 'fi' ) );

		// Nothing is missing any more: the next incremental run asks for no code list.
		$client->calls = array();
		earlier_full_sync();
		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();
		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( array(), code_calls( $client ) );
	}
);

test(
	'sync codes: a full run refreshes lists that are already stored',
	function () {
		$client = sync_setup( code_list_responses() );
		Ptv_Codes::store_names( 'municipality', array( '783' => array( 'fi' => 'Vanha nimi' ) ) );

		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( 'Säkylä', Ptv_Codes::name( 'municipality', '783', 'fi' ) );
	}
);

test(
	'sync codes: a failed or empty code list keeps the old names, is logged and does not fail the run',
	function () {
		$responses                       = code_list_responses();
		$responses['municipality-codes'] = new WP_Error( 'ptv_http_503', 'PTV API 503 for municipality-codes', array( 'status' => 503 ) );
		$responses['region-codes']       = page( array() );
		$client                          = sync_setup( $responses );
		Ptv_Codes::store_names( 'municipality', array( '783' => array( 'fi' => 'Säkylä' ) ) );
		Ptv_Codes::store_names( 'region', array( '04' => array( 'fi' => 'Satakunta' ) ) );

		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		assert_same( 0, $state['errors'], 'a missing code list is not an error of the run' );
		assert_same( 'Säkylä', Ptv_Codes::name( 'municipality', '783', 'fi' ), 'old names kept after a failed fetch' );
		assert_same( 'Satakunta', Ptv_Codes::name( 'region', '04', 'fi' ), 'an empty answer does not wipe the list' );
		assert_same( 'SÄKYLÄ', Ptv_Codes::name( 'postal', '27800', 'fi' ), 'the lists after the failed one are still fetched' );
		$log = implode( "\n", $state['log'] );
		assert_contains( 'Code list municipality not fetched (PTV API 503 for municipality-codes), old names kept.', $log );
		assert_contains( 'Code list region came back empty, old names kept.', $log );
	}
);

test(
	'sync codes: a list that spans cron ticks is stored whole',
	function () {
		// Every postal code page takes 25 seconds, so a tick's time limit ends inside the list.
		$pages                     = 8;
		$responses                 = code_list_responses();
		$responses['postal-codes'] = static function ( array $query ) use ( $pages ): array {
			$GLOBALS['ptv_test_now'] += 25;
			return code_page( array( 27000 + (int) $query['page'] => 'PAIKKA ' . $query['page'] ), (int) $query['page'], $pages );
		};
		sync_setup( $responses );

		Ptv_Sync::start( Ptv_Sync_Mode::Full );
		Ptv_Sync::tick();
		$state = Ptv_Sync::state();
		assert_same( 'codes', $state['step'], 'the first tick ends inside the postal code list' );
		assert_same( '', Ptv_Codes::name( 'postal', '27001', 'fi' ), 'a list is not stored before its last page' );
		for ( $tick = 0; $tick < 10 && Ptv_Sync::is_running(); $tick++ ) {
			Ptv_Sync::tick();
		}

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		assert_same( 'PAIKKA 1', Ptv_Codes::name( 'postal', '27001', 'fi' ) );
		assert_same( 'PAIKKA 8', Ptv_Codes::name( 'postal', '27008', 'fi' ) );
		assert_same( array(), $state['code_names'], 'nothing left waiting in the state' );
	}
);

test(
	'sync codes: the archive step after the codes step starts from its first page',
	function () {
		$responses                 = code_list_responses();
		$responses['postal-codes'] = static fn( array $query ) => code_page( array( '2780' . $query['page'] => 'P' ), (int) $query['page'], 3 );
		$client                    = sync_setup( $responses );
		earlier_full_sync();

		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();

		assert_same( 1, queries_for( $client, 'service/archived' )[0]['page'] );
	}
);
