<?php
/**
 * Ptv_Api_Client against queued HTTP responses.
 */

declare(strict_types=1);

test(
	'api client: a rejected request is reported with the reasons PTV lists',
	function () {
		$GLOBALS['ptv_test_http_requests'] = array();
		$GLOBALS['ptv_test_http']          = array(
			array(
				'response' => array( 'code' => 400 ),
				'body'     => wp_json_encode(
					array(
						'title'  => 'Validation failed for snapshot search parameters',
						'detail' => 'See errors list for more information',
						'status' => 400,
						'errors' => array(
							array(
								'message' => 'snapshotAtTimestamp must not be later than 2026-12-18T11:04:19.104Z, which is the current time minus the safety margin of 60 seconds',
								'path'    => 'snapshotAtTimestamp',
							),
						),
					)
				),
			),
		);
		$client                            = new Ptv_Api_Client( 'https://api.example.test', 'test-key' );

		$result = $client->get( 'service/search', array( 'snapshotAtTimestamp' => '2026-12-18T11:05:00Z' ) );

		assert_same( true, is_wp_error( $result ) );
		assert_same( 'ptv_http_400', $result->get_error_code() );
		assert_contains( 'PTV API 400 for service/search', $result->get_error_message() );
		assert_contains( 'snapshotAtTimestamp must not be later than 2026-12-18T11:04:19.104Z', $result->get_error_message() );
	}
);

test(
	'api client: an error without a reasons list keeps the plain detail',
	function () {
		$GLOBALS['ptv_test_http'] = array(
			array(
				'response' => array( 'code' => 403 ),
				'body'     => wp_json_encode( array( 'detail' => 'Ensure api key is in the request' ) ),
			),
		);
		$client                   = new Ptv_Api_Client( 'https://api.example.test', 'test-key' );

		$result = $client->get( 'municipality-codes' );

		assert_same( 'PTV API 403 for municipality-codes: Ensure api key is in the request', $result->get_error_message() );
	}
);
