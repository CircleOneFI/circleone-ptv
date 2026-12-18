<?php
/**
 * Paged searches of one run read PTV as it was at one moment
 * (snapshotAtTimestamp), so content published or archived during the run
 * cannot duplicate or drop items between pages.
 */

declare(strict_types=1);

const PTV_TEST_TIME_FORMAT = 'Y-m-d\TH:i:s\Z';

test(
	'sync: every paged search of a run sends the same snapshot time, two minutes before the run started',
	function () {
		$client = sync_setup(
			array(
				'service/search'         => page( array( service( 'svc-1' ) ) ),
				'connection/search'      => page( array( connection( 'svc-1', 'ch-1' ), connection( 'svc-1', 'ch-2' ) ) ),
				'service-channel/search' => page( array( channel( 'ch-1' ) ) ),
				'service-channel/ch-2'   => channel( 'ch-2' ),
			)
		);
		earlier_full_sync();

		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();

		$state = Ptv_Sync::state();
		assert_same( 'finished', $state['status'] );
		$snapshot = gmdate( PTV_TEST_TIME_FORMAT, (int) $state['started_at'] - 2 * MINUTE_IN_SECONDS );
		foreach ( $client->calls as $call ) {
			if ( str_ends_with( $call['path'], '/search' ) ) {
				assert_same( $snapshot, $call['query']['snapshotAtTimestamp'] ?? null, $call['path'] );
			} else {
				assert_same( false, isset( $call['query']['snapshotAtTimestamp'] ), $call['path'] . ' takes no snapshot time' );
			}
		}
		assert_same( array( 'connection/search', 'general-description/search', 'service-channel/search', 'service/search' ), paths_called( $client, '/search' ) );
		assert_same( array( 'connection/archived', 'general-description/archived', 'service-channel/archived', 'service/archived' ), paths_called( $client, '/archived' ) );
	}
);

/** @return string[] Distinct called paths with the given ending, sorted. */
function paths_called( Fake_Api_Client $client, string $ending ): array {
	$paths = array();
	foreach ( $client->calls as $call ) {
		if ( str_ends_with( $call['path'], $ending ) ) {
			$paths[ $call['path'] ] = true;
		}
	}
	ksort( $paths );
	return array_keys( $paths );
}

test(
	'sync: the next incremental run reaches back past the snapshot of the previous run',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();
		$first_snapshot = queries_for( $client, 'service/search' )[0]['snapshotAtTimestamp'];

		$client->calls = array();
		Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
		Ptv_Sync::run_to_completion();

		$since = queries_for( $client, 'service/search' )[0]['publishedAtOrAfter'];
		assert_same( true, strtotime( $since ) < strtotime( $first_snapshot ), "since $since is before the earlier snapshot $first_snapshot" );
	}
);

test(
	'sync: the log tells which moment of PTV the run reads',
	function () {
		$client = sync_setup( array( 'service/search' => page( array( service( 'svc-1' ) ) ) ) );
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		$snapshot = queries_for( $client, 'service/search' )[0]['snapshotAtTimestamp'];
		assert_contains( 'snapshot ' . $snapshot, Ptv_Sync::state()['log'][0] );
	}
);

test(
	'sync: a run that started before the plugin knew snapshots goes on without one',
	function () {
		$client = sync_setup(
			array(
				'service/search'    => page( array( service( 'svc-1' ) ) ),
				'connection/search' => page( array() ),
			)
		);
		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		$state = get_option( Ptv_Sync::STATE_OPTION );
		unset( $state['snapshot'] );
		update_option( Ptv_Sync::STATE_OPTION, $state );

		Ptv_Sync::run_to_completion();

		assert_same( 'finished', Ptv_Sync::state()['status'] );
		assert_same( false, isset( queries_for( $client, 'service/search' )[0]['snapshotAtTimestamp'] ) );
		assert_same( false, isset( queries_for( $client, 'connection/search' )[0]['snapshotAtTimestamp'] ) );
	}
);
