<?php
declare(strict_types=1);

const PTV_TEST_PLUGIN_FILE = '/var/www/wp-content/plugins/circleone-ptv/circleone-ptv.php';
const PTV_TEST_PLUGIN_BASE = 'circleone-ptv/circleone-ptv.php';
const PTV_TEST_REPO        = 'CircleOneFI/circleone-ptv';
const PTV_TEST_PACKAGE     = 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/circleone-ptv.zip';

/**
 * A fresh updater: nothing cached, nothing requested, the given GitHub answers queued.
 */
function updater_setup( array ...$responses ): Ptv_Updater {
	$GLOBALS['ptv_test_http']          = $responses;
	$GLOBALS['ptv_test_http_requests'] = array();
	$updater                           = new Ptv_Updater( PTV_TEST_PLUGIN_FILE, PTV_TEST_REPO );
	$updater->forget();
	return $updater;
}

/**
 * A response like the one GitHub gives for releases/latest.
 */
function release_response( array $release = array(), int $code = 200 ): array {
	$release += array(
		'tag_name'     => 'v0.2.0',
		'body'         => 'Korjattu <synkronointi>.',
		'published_at' => '2026-12-18T10:00:00Z',
		'assets'       => array(
			array(
				'name'                 => 'circleone-ptv.zip',
				'browser_download_url' => PTV_TEST_PACKAGE,
			),
		),
	);
	return array(
		'response' => array( 'code' => $code ),
		'body'     => json_encode( $release ),
	);
}

test(
	'updater: offers the latest GitHub release with the zip the release workflow built',
	function () {
		$updater = updater_setup( release_response() );

		$update = $updater->check( false, array(), PTV_TEST_PLUGIN_BASE );

		assert_same( '0.2.0', $update['version'] );
		assert_same( PTV_TEST_PACKAGE, $update['package'] );
		assert_same( 'circleone-ptv', $update['slug'] );
		assert_same( 'https://github.com/CircleOneFI/circleone-ptv', $update['url'] );
		assert_same( array( 'https://api.github.com/repos/CircleOneFI/circleone-ptv/releases/latest' ), $GLOBALS['ptv_test_http_requests'] );
	}
);

test(
	'updater: leaves other plugins hosted on GitHub alone',
	function () {
		$updater = updater_setup( release_response() );

		assert_same( false, $updater->check( false, array(), 'other-plugin/other-plugin.php' ) );
		assert_same( array(), $GLOBALS['ptv_test_http_requests'] );
	}
);

test(
	'updater: asks GitHub once and then answers from the cache',
	function () {
		$updater = updater_setup( release_response() );

		$updater->check( false, array(), PTV_TEST_PLUGIN_BASE );
		$second = $updater->check( false, array(), PTV_TEST_PLUGIN_BASE );

		assert_same( '0.2.0', $second['version'] );
		assert_same( 1, count( $GLOBALS['ptv_test_http_requests'] ) );
	}
);

test(
	'updater: a failed request gives no update and is not repeated on the next check',
	function () {
		$updater = updater_setup( release_response( array(), 403 ), release_response() );

		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
		assert_same( 1, count( $GLOBALS['ptv_test_http_requests'] ) );
	}
);

test(
	'updater: "Check again" asks GitHub again',
	function () {
		$updater = updater_setup( release_response(), release_response( array( 'tag_name' => 'v0.3.0' ) ) );

		$updater->check( false, array(), PTV_TEST_PLUGIN_BASE );
		$updater->forget();
		$update = $updater->check( false, array(), PTV_TEST_PLUGIN_BASE );

		assert_same( '0.3.0', $update['version'] );
	}
);

test(
	'updater: a connection error gives no update',
	function () {
		$updater = updater_setup();

		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a release without the plugin zip is ignored',
	function () {
		$updater = updater_setup(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'notes.txt',
							'browser_download_url' => 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/notes.txt',
						),
					),
				)
			)
		);

		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a zip that is not served from github.com is ignored',
	function () {
		$updater = updater_setup(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'circleone-ptv.zip',
							'browser_download_url' => 'https://example.test/circleone-ptv.zip',
						),
					),
				)
			)
		);

		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a tag that is not a version number, or a body that is not JSON, is ignored',
	function () {
		$updater = updater_setup( release_response( array( 'tag_name' => 'nightly' ) ) );
		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );

		$updater = updater_setup(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html>',
			)
		);
		assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: the "View details" window gets the release and its notes as escaped text',
	function () {
		$updater = updater_setup( release_response() );

		$info = $updater->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-ptv' ) );

		assert_same( 'CircleOne PTV-palvelut', $info->name );
		assert_same( '0.2.0', $info->version );
		assert_same( PTV_TEST_PACKAGE, $info->download_link );
		assert_same( '8.4', $info->requires_php );
		assert_same( '<p>Korjattu &lt;synkronointi&gt;.</p>', $info->sections['changelog'] );
		assert_same( '<p>Hakee &lt;PTV:n&gt; palvelut.</p>', $info->sections['description'] );
	}
);

test(
	'updater: details for other plugins and other questions are passed through',
	function () {
		$updater = updater_setup( release_response() );

		assert_same( false, $updater->details( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		assert_same( false, $updater->details( false, 'query_plugins', (object) array( 'slug' => 'circleone-ptv' ) ) );
		assert_same( array(), $GLOBALS['ptv_test_http_requests'] );
	}
);
