<?php
/**
 * Connections in an incremental run: only those published or archived since
 * the last successful run are fetched, the rest of the local copy stays.
 */

declare(strict_types=1);

/**
 * Seed the local copy as an earlier full run left it.
 *
 * @param array<string, string[]> $channels_by_service service id => connected channel ids.
 */
function local_copy( array $channels_by_service ): void {
	foreach ( $channels_by_service as $service_id => $channel_ids ) {
		Ptv_Store::put( Ptv_Store::CPT_SERVICE, service( $service_id ) );
		Ptv_Store::set_connections_for( $service_id, array_map( static fn( $id ) => connection( $service_id, $id ), $channel_ids ) );
		foreach ( $channel_ids as $channel_id ) {
			Ptv_Store::put( Ptv_Store::CPT_CHANNEL, channel( $channel_id ) );
		}
	}
	earlier_full_sync();
}

/** @return string[] Channel ids the local copy connects to a service, sorted. */
function connected_channels( string $service_id ): array {
	$ids = array_column( Ptv_Store::get_connections( Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, $service_id ) ), 'serviceChannelContentId' );
	sort( $ids );
	return $ids;
}

/** connection/search that answers a search by service ids with $full and a search by time with $changed. */
function connection_search( array $changed, array $full = array() ): callable {
	return static fn( array $query ): array => page( isset( $query['serviceContentIds'] ) ? $full : $changed );
}

function archived_pair( string $service_id, string $channel_id ): array {
	return array(
		'serviceContentId'        => $service_id,
		'serviceChannelContentId' => $channel_id,
	);
}

function run_incremental(): array {
	Ptv_Sync::start( Ptv_Sync_Mode::Incremental, false );
	Ptv_Sync::run_to_completion();
	return Ptv_Sync::state();
}

test(
	'sync: an incremental run asks only for connections published or archived since the last run',
	function () {
		$client = sync_setup( array() );
		local_copy(
			array(
				'svc-1' => array( 'ch-1', 'ch-2' ),
				'svc-2' => array( 'ch-3' ),
			)
		);

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		$searches = queries_for( $client, 'connection/search' );
		assert_same( 1, count( $searches ), 'one search by time, none by service' );
		assert_same( $state['since'], $searches[0]['publishedAtOrAfter'] ?? null );
		assert_same( $state['snapshot'], $searches[0]['snapshotAtTimestamp'] ?? null );
		assert_same( false, isset( $searches[0]['serviceContentIds'] ) );
		$archived = queries_for( $client, 'connection/archived' );
		assert_same( 1, count( $archived ) );
		assert_same( $state['since'], $archived[0]['archivedAtOrAfter'] ?? null );
		assert_same( array( 'ch-1', 'ch-2' ), connected_channels( 'svc-1' ), 'the local copy stays' );
		assert_same( array( 'ch-3' ), connected_channels( 'svc-2' ) );
	}
);

test(
	'sync: a new connection is added to its service and its channel is fetched',
	function () {
		$client = sync_setup(
			array(
				'connection/search'      => connection_search( array( connection( 'svc-1', 'ch-new' ) ) ),
				'service-channel/ch-new' => channel( 'ch-new', 'Uusi kanava' ),
			)
		);
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( array( 'ch-1', 'ch-new' ), connected_channels( 'svc-1' ) );
		assert_same( 'Uusi kanava', Ptv_Store::get_by_content_id( Ptv_Store::CPT_CHANNEL, 'ch-new' )['languageVersions']['fi']['name'] );
		assert_same( 1, $state['counts']['connections'], 'the count tells how many connections changed' );
	}
);

test(
	'sync: a changed connection replaces the old one to the same channel',
	function () {
		$changed               = connection( 'svc-1', 'ch-1' );
		$changed['chargeType'] = 'Chargeable';
		sync_setup( array( 'connection/search' => connection_search( array( $changed ) ) ) );
		local_copy( array( 'svc-1' => array( 'ch-1', 'ch-2' ) ) );

		run_incremental();

		$connections = Ptv_Store::get_connections( Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, 'svc-1' ) );
		assert_same( 2, count( $connections ) );
		$by_channel = array_column( $connections, 'chargeType', 'serviceChannelContentId' );
		assert_same( 'Chargeable', $by_channel['ch-1'] );
		assert_same( null, $by_channel['ch-2'] );
	}
);

test(
	'sync: an archived connection is removed from its service and the others stay',
	function () {
		sync_setup( array( 'connection/archived' => page( array( archived_pair( 'svc-1', 'ch-1' ), archived_pair( 'svc-9', 'ch-3' ) ) ) ) );
		local_copy(
			array(
				'svc-1' => array( 'ch-1', 'ch-2' ),
				'svc-2' => array( 'ch-1', 'ch-3' ),
			)
		);

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( array( 'ch-2' ), connected_channels( 'svc-1' ) );
		assert_same( array( 'ch-1', 'ch-3' ), connected_channels( 'svc-2' ), 'the same channel stays on another service' );
		assert_contains( '1 removed', implode( "\n", $state['log'] ) );
	}
);

test(
	'sync: a connection archived and published again since the last run stays',
	function () {
		$republished               = connection( 'svc-1', 'ch-1' );
		$republished['chargeType'] = 'Free';
		sync_setup(
			array(
				'connection/archived' => page( array( archived_pair( 'svc-1', 'ch-1' ) ) ),
				'connection/search'   => connection_search( array( $republished ) ),
			)
		);
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		run_incremental();

		$connections = Ptv_Store::get_connections( Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, 'svc-1' ) );
		assert_same( array( 'ch-1' ), connected_channels( 'svc-1' ) );
		assert_same( 'Free', $connections[0]['chargeType'] );
	}
);

test(
	'sync: a service that changed in this run gets its connections in full',
	function () {
		$client = sync_setup(
			array(
				'service/search'         => page( array( service( 'svc-new', 'Uusi palvelu' ), service( 'svc-1', 'Muuttunut' ) ) ),
				// Connections older than the last run: only a search by service finds them.
				'connection/search'      => connection_search( array(), array( connection( 'svc-new', 'ch-old' ), connection( 'svc-1', 'ch-2' ) ) ),
				'connection/archived'    => page( array( archived_pair( 'svc-1', 'ch-2' ) ) ),
				'service-channel/ch-old' => channel( 'ch-old' ),
			)
		);
		local_copy(
			array(
				'svc-1' => array( 'ch-1', 'ch-2' ),
				'svc-2' => array( 'ch-3' ),
			)
		);

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( array( 'ch-old' ), connected_channels( 'svc-new' ), 'a service new to the local copy gets its old connections' );
		assert_same( array( 'ch-2' ), connected_channels( 'svc-1' ), 'the full answer is the truth for a changed service' );
		assert_same( array( 'ch-3' ), connected_channels( 'svc-2' ) );
		$by_service = array_values( array_filter( queries_for( $client, 'connection/search' ), static fn( $q ) => isset( $q['serviceContentIds'] ) ) );
		assert_same( 1, count( $by_service ) );
		$ids = $by_service[0]['serviceContentIds'];
		sort( $ids );
		assert_same( array( 'svc-1', 'svc-new' ), $ids, 'only the changed services are asked in full' );
		assert_same( false, isset( $by_service[0]['publishedAtOrAfter'] ) );
	}
);

test(
	'sync: a changed channel of the own organisation is updated though no connection changed',
	function () {
		sync_setup( array( 'service-channel/search' => page( array( channel( 'ch-1', 'Uusi nimi' ), channel( 'ch-unused', 'Ei liitosta' ) ) ) ) );
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( 'Uusi nimi', Ptv_Store::get_by_content_id( Ptv_Store::CPT_CHANNEL, 'ch-1' )['languageVersions']['fi']['name'] );
		assert_same( array( 'ch-1' ), Ptv_Store::content_ids( Ptv_Store::CPT_CHANNEL ), 'a channel no local service connects to is not stored' );
	}
);

test(
	'sync: a changed connection of a service that is not in the local copy is skipped',
	function () {
		$client = sync_setup( array( 'connection/search' => connection_search( array( connection( 'svc-elsewhere', 'ch-9' ) ) ) ) );
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( 0, $state['errors'] );
		assert_same( array(), queries_for( $client, 'service-channel/ch-9' ) );
		assert_same( array( 'ch-1' ), Ptv_Store::content_ids( Ptv_Store::CPT_CHANNEL ) );
		assert_same( 0, $state['counts']['connections'] );
	}
);

test(
	'sync: changed and archived connections are read page by page',
	function () {
		$paged  = static function ( array $pages ): callable {
			return static function ( array $query ) use ( $pages ): array {
				$page = (int) ( $query['page'] ?? 1 );
				return array(
					'page'       => $page,
					'pageSize'   => 100,
					'totalItems' => count( $pages ),
					'totalPages' => count( $pages ),
					'items'      => array( $pages[ $page - 1 ] ),
				);
			};
		};
		$client = sync_setup(
			array(
				'connection/archived'  => $paged( array( archived_pair( 'svc-1', 'ch-1' ), archived_pair( 'svc-1', 'ch-2' ) ) ),
				'connection/search'    => $paged( array( connection( 'svc-1', 'ch-4' ), connection( 'svc-1', 'ch-5' ) ) ),
				'service-channel/ch-4' => channel( 'ch-4' ),
				'service-channel/ch-5' => channel( 'ch-5' ),
			)
		);
		local_copy( array( 'svc-1' => array( 'ch-1', 'ch-2', 'ch-3' ) ) );

		run_incremental();

		assert_same( array( 'ch-3', 'ch-4', 'ch-5' ), connected_channels( 'svc-1' ) );
		assert_same( array( 1, 2 ), array_column( queries_for( $client, 'connection/archived' ), 'page' ) );
		assert_same( array( 1, 2 ), array_column( queries_for( $client, 'connection/search' ), 'page' ) );
	}
);

test(
	'sync: a full run still fetches every connection by service and asks for no archive',
	function () {
		$client = sync_setup(
			array(
				'service/search'       => page( array( service( 'svc-1' ) ) ),
				'connection/search'    => page( array( connection( 'svc-1', 'ch-2' ) ) ),
				'service-channel/ch-2' => channel( 'ch-2' ),
			)
		);
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		Ptv_Sync::start( Ptv_Sync_Mode::Full, false );
		Ptv_Sync::run_to_completion();

		assert_same( array( 'ch-2' ), connected_channels( 'svc-1' ) );
		$searches = queries_for( $client, 'connection/search' );
		assert_same( array( 'svc-1' ), $searches[0]['serviceContentIds'] );
		assert_same( false, isset( $searches[0]['publishedAtOrAfter'] ) );
		assert_same( array(), queries_for( $client, 'connection/archived' ) );
	}
);

test(
	'sync: a failing archive search of connections aborts the run and the local connections stay',
	function () {
		$client = sync_setup(
			array(
				'connection/archived' => new WP_Error( 'ptv_http_504', 'PTV API 504 for connection/archived: Endpoint request timed out', array( 'status' => 504 ) ),
				'connection/search'   => connection_search( array( connection( 'svc-1', 'ch-new' ) ) ),
			)
		);
		local_copy( array( 'svc-1' => array( 'ch-1' ) ) );

		$state = run_incremental();

		assert_same( 'error', $state['status'] );
		assert_same( 5, count( queries_for( $client, 'connection/archived' ) ), 'retried before giving up' );
		assert_same( array( 'ch-1' ), connected_channels( 'svc-1' ), 'nothing is stored from a run that did not finish' );
	}
);

test(
	'sync: an incremental run after more than a day fetches connections by service, as a search by time would be long',
	function () {
		$client = sync_setup(
			array(
				'connection/search'        => connection_search( array( connection( 'svc-1', 'ch-wrong' ) ), array( connection( 'svc-1', 'ch-2' ), connection( 'svc-2', 'ch-3' ) ) ),
				'connection/archived'      => page( array( archived_pair( 'svc-2', 'ch-3' ) ) ),
				'service-channel/ch-wrong' => channel( 'ch-wrong' ),
			)
		);
		local_copy(
			array(
				'svc-1' => array( 'ch-1', 'ch-2' ),
				'svc-2' => array( 'ch-3' ),
			)
		);
		earlier_full_sync( DAY_IN_SECONDS + 2 * HOUR_IN_SECONDS );

		$state = run_incremental();

		assert_same( 'finished', $state['status'] );
		assert_same( array( 'ch-2' ), connected_channels( 'svc-1' ), 'the answer by service replaces the stored connections' );
		assert_same( array( 'ch-3' ), connected_channels( 'svc-2' ) );
		$searches = queries_for( $client, 'connection/search' );
		assert_same( 1, count( $searches ) );
		$ids = $searches[0]['serviceContentIds'] ?? array();
		sort( $ids );
		assert_same( array( 'svc-1', 'svc-2' ), $ids );
		assert_same( false, isset( $searches[0]['publishedAtOrAfter'] ) );
		assert_same( array(), queries_for( $client, 'connection/archived' ) );
	}
);
