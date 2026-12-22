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

const PTV_TEST_INSTALLED_HEADERS = array(
	'RequiresWP'  => '7.2',
	'RequiresPHP' => '8.4',
);

/**
 * A fresh updater for the plugin as it is installed on a site: the main file's
 * path, with the readme.txt of the zip beside it.
 */
function updater_of_installed_plugin( string $readme, array ...$responses ): Ptv_Updater {
	$folder = sys_get_temp_dir() . '/ptv-test-' . getmypid() . '/circleone-ptv';
	if ( ! is_dir( $folder ) ) {
		mkdir( $folder, 0700, true );
		register_shutdown_function(
			static function () use ( $folder ): void {
				unlink( $folder . '/readme.txt' );
				rmdir( $folder );
				rmdir( dirname( $folder ) );
			}
		);
	}
	file_put_contents( $folder . '/readme.txt', $readme );

	$GLOBALS['ptv_test_http']          = $responses;
	$GLOBALS['ptv_test_http_requests'] = array();
	$GLOBALS['ptv_test_wp_version']    = '7.2';
	$updater                           = new Ptv_Updater( $folder . '/circleone-ptv.php', PTV_TEST_REPO );
	$updater->forget();
	return $updater;
}

test(
	'updater: the offer says which WordPress and PHP the plugin needs and which WordPress it is tested with',
	function () {
		$updater = updater_of_installed_plugin( "=== Plugin ===\nRequires at least: 7.2\nTested up to: 7.2\nStable tag: 0.2.0\n", release_response() );

		$update = $updater->check( false, PTV_TEST_INSTALLED_HEADERS, PTV_TEST_PLUGIN_BASE );

		assert_same( '7.2', $update['requires'] );
		assert_same( '8.4', $update['requires_php'] );
		assert_same( '7.2', $update['tested'] );
	}
);

test(
	'updater: "Tested up to 7.2" covers the patch releases of 7.2 and nothing newer',
	function () {
		$tested = static function ( string $running ): string {
			$updater                        = updater_of_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n", release_response() );
			$GLOBALS['ptv_test_wp_version'] = $running;
			$update                         = $updater->check( false, PTV_TEST_INSTALLED_HEADERS, PTV_TEST_PLUGIN_BASE );
			$GLOBALS['ptv_test_wp_version'] = '7.2';
			return $update['tested'];
		};

		// WordPress compares the two numbers as they are, so 7.2 alone would count as untested on 7.2.1.
		assert_same( '7.2.1', $tested( '7.2.1' ) );
		assert_same( '7.2.1', $tested( '7.2.1-RC1' ) );
		assert_same( '7.2', $tested( '7.2' ) );
		assert_same( '7.2', $tested( '7.3' ) );
		assert_same( '7.2', $tested( '7.20' ) );
	}
);

test(
	'updater: an installed plugin without a readme.txt or version headers gets an offer without them',
	function () {
		$updater = updater_setup( release_response() );

		$update = $updater->check( false, array(), PTV_TEST_PLUGIN_BASE );

		assert_same( array( 'slug', 'version', 'url', 'package' ), array_keys( $update ) );
	}
);

test(
	'updater: the "View details" window says which WordPress the plugin is tested with',
	function () {
		$updater = updater_of_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n", release_response() );

		$info = $updater->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-ptv' ) );

		assert_same( '7.2', $info->tested );
		assert_same( '7.2', $info->requires );
		assert_same( '8.4', $info->requires_php );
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
