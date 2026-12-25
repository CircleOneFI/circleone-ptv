<?php
declare(strict_types=1);

const PTV_TEST_PLUGIN_FILE = '/var/www/wp-content/plugins/circleone-ptv/circleone-ptv.php';
const PTV_TEST_PLUGIN_BASE = 'circleone-ptv/circleone-ptv.php';
const PTV_TEST_REPO        = 'CircleOneFI/circleone-ptv';
const PTV_TEST_PACKAGE     = 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/circleone-ptv.zip';

/** A file of tests/fixtures/signature: bytes signed with ssh-keygen -Y sign and a throwaway key. */
function signature_fixture( string $name ): string {
	return (string) file_get_contents( __DIR__ . '/fixtures/signature/' . $name );
}

/**
 * A fresh updater: nothing cached, nothing requested, the given GitHub answers queued.
 */
function updater_setup( array ...$responses ): Ptv_Updater {
	$GLOBALS['ptv_test_http']          = $responses;
	$GLOBALS['ptv_test_http_requests'] = array();
	$updater                           = new Ptv_Updater( PTV_TEST_PLUGIN_FILE, PTV_TEST_REPO, array( signature_fixture( 'release.pub' ) ) );
	$updater->forget();
	return $updater;
}

/**
 * A response like the one GitHub gives for releases/latest.
 */
function release_response( array $release = array(), int $code = 200 ): array {
	$tag      = (string) ( $release['tag_name'] ?? 'v0.2.0' );
	$release += array(
		'tag_name'     => $tag,
		'body'         => 'Korjattu <synkronointi>.',
		'published_at' => '2026-12-18T10:00:00Z',
		'assets'       => array(
			array(
				'name'                 => 'circleone-ptv.zip',
				'browser_download_url' => 'https://github.com/' . PTV_TEST_REPO . '/releases/download/' . $tag . '/circleone-ptv.zip',
			),
			array(
				'name'                 => 'circleone-ptv.zip.sig',
				'browser_download_url' => 'https://github.com/' . PTV_TEST_REPO . '/releases/download/' . $tag . '/circleone-ptv.zip.sig',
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
		assert_same( 'circleone-signed:' . PTV_TEST_PACKAGE, $update['package'], 'only this plugin\'s download filter can fetch it' );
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
	$updater                           = new Ptv_Updater( $folder . '/circleone-ptv.php', PTV_TEST_REPO, array( signature_fixture( 'release.pub' ) ) );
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
		assert_same( 'circleone-signed:' . PTV_TEST_PACKAGE, $info->download_link );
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

test(
	'updater: a release without the maintainer\'s signature, or with one from another release, is not offered',
	function () {
		$zip = array(
			'name'                 => 'circleone-ptv.zip',
			'browser_download_url' => PTV_TEST_PACKAGE,
		);
		foreach ( array(
			array( $zip ),
			array(
				$zip,
				array(
					'name'                 => 'circleone-ptv.zip.sig',
					'browser_download_url' => 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.1.0/circleone-ptv.zip.sig',
				),
			),
			array(
				$zip,
				array(
					'name'                 => 'circleone-ptv.zip.sig',
					'browser_download_url' => 'https://github.com/CircleOneFI/circleone-datahub/releases/download/v0.2.0/circleone-ptv.zip.sig',
				),
			),
		) as $assets ) {
			$updater = updater_setup( release_response( array( 'assets' => $assets ) ) );
			assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ) );
		}
	}
);

test(
	'updater: a zip attached to another release or repository is not offered',
	function () {
		foreach ( array(
			'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.1.0/circleone-ptv.zip',
			'https://github.com/CircleOneFI/circleone-datahub/releases/download/v0.2.0/circleone-ptv.zip',
		) as $url ) {
			$updater = updater_setup(
				release_response(
					array(
						'assets' => array(
							array(
								'name'                 => 'circleone-ptv.zip',
								'browser_download_url' => $url,
							),
							array(
								'name'                 => 'circleone-ptv.zip.sig',
								'browser_download_url' => PTV_TEST_PACKAGE . '.sig',
							),
						),
					)
				)
			);
			assert_same( false, $updater->check( false, array(), PTV_TEST_PLUGIN_BASE ), $url );
		}
	}
);

test(
	'allekirjoitus: a signature ssh-keygen made with the release key over these bytes for this release is valid',
	function () {
		$file = __DIR__ . '/fixtures/signature/package.bin';
		$keys = array( signature_fixture( 'release.pub' ) );
		assert_same( true, Ptv_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v0.2.0' ) );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v0.3.0' ), 'the zip of v0.2.0 attached to another release' );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'other-release.sig' ), $keys, 'v0.2.0' ), 'signed for another release' );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'other-plugin.sig' ), $keys, 'v0.2.0' ), 'signed for another plugin with the same key' );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'other-key.sig' ), $keys, 'v0.2.0' ), 'another key' );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'wrong-namespace.sig' ), $keys, 'v0.2.0' ), 'signed for another purpose' );
		assert_same( false, Ptv_Updater::verify_signature( $file, '', $keys, 'v0.2.0' ), 'no signature' );
		assert_same( false, Ptv_Updater::verify_signature( $file, "-----BEGIN SSH SIGNATURE-----\nU1NIU0lH\n-----END SSH SIGNATURE-----", $keys, 'v0.2.0' ), 'a broken signature' );
		assert_same( false, Ptv_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), array(), 'v0.2.0' ), 'no trusted key' );
		$blob = base64_decode( (string) preg_replace( '/-----[A-Z ]+-----|\s+/', '', signature_fixture( 'release.sig' ) ), true );
		assert_same( false, Ptv_Updater::verify_signature( $file, base64_encode( $blob . "\0\0\0\0" ), $keys, 'v0.2.0' ), 'a valid signature with bytes after it' );
		assert_same( true, Ptv_Updater::verify_signature( $file, base64_encode( $blob ), $keys, 'v0.2.0' ), 'the same signature without armor' );
		$changed = tempnam( sys_get_temp_dir(), 'ptv' );
		file_put_contents( $changed, file_get_contents( $file ) . 'x' );
		assert_same( false, Ptv_Updater::verify_signature( $changed, signature_fixture( 'release.sig' ), $keys, 'v0.2.0' ), 'changed bytes' );
		unlink( $changed );
	}
);

test(
	'allekirjoitus: the plugin trusts at least one Ed25519 release key',
	function () {
		assert_same( true, count( Ptv_Updater::RELEASE_KEYS ) > 0 );
		foreach ( Ptv_Updater::RELEASE_KEYS as $key ) {
			$blob = base64_decode( explode( ' ', $key )[1] ?? '', true );
			assert_same( true, str_starts_with( $key, 'ssh-ed25519 ' ) && is_string( $blob ) && strlen( $blob ) === 51 && str_starts_with( $blob, "\0\0\0\x0bssh-ed25519\0\0\0\x20" ), $key );
		}
	}
);

/** WordPress downloads the package of an update through upgrader_pre_download first. */
function update_download( Ptv_Updater $updater, string $package, ?string $signature = null, array $hook_extra = array() ): mixed {
	$GLOBALS['ptv_test_downloads'] = array( (string) preg_replace( '#^circleone-signed:#', '', $package ) => signature_fixture( 'package.bin' ) );
	$GLOBALS['ptv_test_http']      = null === $signature ? array(
		array(
			'response' => array( 'code' => 404 ),
			'body'     => 'Not Found',
		),
	) : array(
		array(
			'response' => array( 'code' => 200 ),
			'body'     => $signature,
		),
	);
	return $updater->verify_download( false, $package, null, $hook_extra );
}

test(
	'allekirjoitus: an update is installed only when its zip carries the maintainer\'s signature',
	function () {
		$updater = updater_setup();
		$file    = update_download( $updater, 'circleone-signed:' . PTV_TEST_PACKAGE, signature_fixture( 'release.sig' ) );
		assert_same( true, is_string( $file ) && file_get_contents( $file ) === signature_fixture( 'package.bin' ), 'the downloaded zip is installed' );
		assert_same( array( PTV_TEST_PACKAGE . '.sig' ), $GLOBALS['ptv_test_http_requests'] );
		unlink( $file );

		$before = glob( sys_get_temp_dir() . '/ptv-download-*' ) ?: array();
		foreach ( array( 'other-key.sig', 'other-release.sig', 'other-plugin.sig', 'wrong-namespace.sig', null ) as $sig ) {
			$result = update_download( $updater, PTV_TEST_PACKAGE, null === $sig ? null : signature_fixture( $sig ) );
			assert_same( true, is_wp_error( $result ) && $result->get_error_code() === 'ptv_package_signature', (string) $sig );
			assert_same( $before, glob( sys_get_temp_dir() . '/ptv-download-*' ) ?: array(), 'the refused zip is deleted' );
		}

		$release_09 = 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.9.0/circleone-ptv.zip';
		$result     = update_download( $updater, $release_09, signature_fixture( 'release.sig' ) );
		assert_same( true, is_wp_error( $result ), 'the signed zip of v0.2.0 attached to v0.9.0' );
		assert_same( $before, glob( sys_get_temp_dir() . '/ptv-download-*' ) ?: array(), 'is deleted' );

		foreach ( array(
			'https://example.test/circleone-ptv.zip',
			'https://example.test/' . PTV_TEST_PACKAGE,
			'https://github.com/CircleOneFI/circleone-ptv/archive/refs/tags/v0.2.0.zip',
			'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/other.zip',
			'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/sub/circleone-ptv.zip',
		) as $package ) {
			$GLOBALS['ptv_test_http_requests'] = array();
			$result                            = update_download( $updater, $package, signature_fixture( 'release.sig' ), array( 'plugin' => PTV_TEST_PLUGIN_BASE ) );
			assert_same( true, is_wp_error( $result ) && $result->get_error_code() === 'ptv_package_signature', 'a package of this plugin from anywhere but its releases: ' . $package );
			assert_same( array(), $GLOBALS['ptv_test_http_requests'], 'is not even downloaded: ' . $package );
			assert_same( $before, glob( sys_get_temp_dir() . '/ptv-download-*' ) ?: array(), 'nothing is left behind: ' . $package );
		}

		$GLOBALS['ptv_test_http_requests'] = array();
		$result                            = update_download( $updater, 'https://github.com/CircleOneFI/circleone-ptv/releases/download/v0.2.0/notes.zip', signature_fixture( 'release.sig' ) );
		assert_same( true, is_wp_error( $result ), 'any other file of this repository\'s releases' );
		assert_same( array(), $GLOBALS['ptv_test_http_requests'] );
	}
);

test(
	'allekirjoitus: the packages of other plugins are left to WordPress',
	function () {
		$updater = updater_setup();
		assert_same( false, update_download( $updater, 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ) );
		assert_same( false, update_download( $updater, 'https://github.com/CircleOneFI/circleone-datahub/releases/download/v0.2.0/circleone-datahub.zip', null, array( 'plugin' => 'circleone-datahub/circleone-datahub.php' ) ) );
		assert_same( array(), $GLOBALS['ptv_test_http_requests'] );
	}
);

test(
	'allekirjoitus: the updater checks every download WordPress makes before it installs it',
	function () {
		$GLOBALS['ptv_test_added_filters'] = array();
		$updater                           = updater_setup();
		$updater->register();
		assert_same( array( array( $updater, 'verify_download' ) ), $GLOBALS['ptv_test_added_filters']['upgrader_pre_download'] ?? array() );
	}
);

test(
	'allekirjoitus: without this plugin\'s download filter WordPress cannot fetch the offered package',
	function () {
		$updater = updater_setup( release_response() );
		$package = $updater->check( false, array(), PTV_TEST_PLUGIN_BASE )['package'];
		// A deactivated plugin, a site of a network where it is not network active, wp --skip-plugins:
		// WordPress then downloads the package itself, and download_url() takes only web addresses.
		// Both addresses would answer: only the scheme stops the download.
		$GLOBALS['ptv_test_downloads'] = array(
			PTV_TEST_PACKAGE => signature_fixture( 'package.bin' ),
			$package         => signature_fixture( 'package.bin' ),
		);
		assert_same( true, is_wp_error( download_url( $package ) ) );
		assert_same( false, file_exists( $package ), 'nor is it a local file' );
	}
);
