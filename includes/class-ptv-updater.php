<?php
/**
 * Updates the plugin from the releases of its public GitHub repository.
 *
 * WordPress asks the "update_plugins_{hostname}" filter about every plugin
 * whose Update URI header points to that host. This class answers for this
 * plugin with the repository's latest release, and expects that release to
 * carry a zip named after the repository (built by the release workflow), with
 * the plugin in a folder of the same name.
 *
 * The repository is public, so no token is needed or stored.
 *
 * Every site installs the zip as the site, and anyone who may write to the
 * repository could make a release. So the maintainer signs each zip with a
 * key that is not on GitHub (ssh-keygen -Y sign), the release carries the
 * signature as circleone-ptv.zip.sig, only such a release is offered, and the
 * signature is checked over the downloaded bytes before WordPress installs
 * them (verify_download()).
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Updater {

	/** Seconds a release, or a failed request, is remembered. */
	private const CACHE_SECONDS = 3600;

	/**
	 * Public keys whose signature a release zip needs, as OpenSSH writes them.
	 * To change the key, release a version that trusts both keys, signed with
	 * the old one, before signing with the new one only.
	 */
	public const RELEASE_KEYS = array(
		'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIAJdvS8vndm+1nOfeRjEmQUPFGXb5//9VUZcnss4vGji',
	);

	/**
	 * Namespace of a signature (ssh-keygen -n) is this and the release tag,
	 * "circleone-ptv-release-v0.5.0": it signs nothing else, the zip of one
	 * release attached to another (an older version under a newer tag) is
	 * refused, and so is a signature the same key made for another plugin.
	 */
	public const SIGNATURE_NAMESPACE = 'circleone-ptv-release';

	/**
	 * Offered packages are "circleone-signed:<zip address>". Only
	 * verify_download() fetches such a package. Where this plugin is not
	 * loaded when the update is installed (deactivated after the check, a
	 * site of a network where it is not network active, wp --skip-plugins),
	 * WordPress's download_url() refuses the address, so the update fails
	 * instead of being installed unchecked.
	 */
	public const SIGNED_PACKAGE = 'circleone-signed:';

	/**
	 * @param string   $plugin_file Absolute path of the plugin's main file.
	 * @param string   $repo        Repository as "owner/name".
	 * @param string[] $keys        Trusted public keys (RELEASE_KEYS; tests give their own).
	 */
	public function __construct(
		private readonly string $plugin_file,
		private readonly string $repo,
		private readonly array $keys = self::RELEASE_KEYS,
	) {}

	public function register(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'details' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( $this, 'verify_download' ), 10, 4 );
		// "Check again" on the Updates page clears WordPress's own result; follow it.
		add_action( 'delete_site_transient_update_plugins', array( $this, 'forget' ) );
	}

	/**
	 * Answers WordPress's update check. WordPress compares the version with the
	 * installed one itself.
	 *
	 * @param mixed  $update      Answer so far, false when nobody has given one.
	 * @param array  $plugin_data Headers of the plugin being checked.
	 * @param string $plugin_file That plugin's file, relative to the plugins directory.
	 */
	public function check( mixed $update, array $plugin_data, string $plugin_file ): mixed {
		if ( plugin_basename( $this->plugin_file ) !== $plugin_file ) {
			return $update;
		}

		$release = $this->latest_release();
		if ( null === $release ) {
			return $update;
		}

		return array(
			'slug'    => $this->slug(),
			'version' => $release['version'],
			'url'     => $release['url'],
			'package' => $release['package'],
			...$this->compatibility( $plugin_data ),
		);
	}

	/**
	 * Fills the "View details" window, which would otherwise look for the
	 * plugin on wordpress.org.
	 *
	 * @param mixed  $result Answer so far, false when nobody has given one.
	 * @param string $action What is being asked.
	 * @param mixed  $args   Request, an object with the plugin's slug.
	 */
	public function details( mixed $result, string $action, mixed $args ): mixed {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || $this->slug() !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = $this->latest_release();
		if ( null === $release || ! function_exists( 'get_plugin_data' ) ) {
			return $result;
		}

		$plugin = get_plugin_data( $this->plugin_file, false, false );
		$notes  = '' !== trim( $release['notes'] ) ? $release['notes'] : $release['url'];

		return (object) array(
			'name'          => $plugin['Name'],
			'slug'          => $this->slug(),
			'version'       => $release['version'],
			'author'        => $plugin['Author'],
			'homepage'      => $release['url'],
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => wpautop( esc_html( $plugin['Description'] ) ),
				'changelog'   => wpautop( esc_html( $notes ) ),
			),
			...$this->compatibility( $plugin ),
		);
	}

	/**
	 * Which WordPress and PHP the plugin needs and which WordPress it is tested
	 * with, for the Updates page and the "View details" window. A value that
	 * is not known is left out.
	 *
	 * These are the installed version's values: a GitHub release does not carry
	 * them, and the zip is not opened before it is installed.
	 *
	 * @param array $plugin Headers of the installed plugin.
	 */
	private function compatibility( array $plugin ): array {
		return array_filter(
			array(
				'requires'     => (string) ( $plugin['RequiresWP'] ?? '' ),
				'requires_php' => (string) ( $plugin['RequiresPHP'] ?? '' ),
				'tested'       => $this->tested_up_to(),
			),
			'strlen'
		);
	}

	/**
	 * The "Tested up to" line of the readme.txt that ships in the zip.
	 *
	 * The line names a release series ("7.2"), and WordPress compares it with
	 * the running version as it is, so on 7.2.1 the plugin would count as
	 * untested. As on wordpress.org, a patch release of the tested series is
	 * answered with the running version.
	 */
	private function tested_up_to(): string {
		$readme = dirname( $this->plugin_file ) . '/readme.txt';
		if ( ! is_readable( $readme ) ) {
			return '';
		}
		$tested  = get_file_data( $readme, array( 'tested' => 'Tested up to' ) )['tested'];
		$running = (string) preg_replace( '/-.*$/', '', get_bloginfo( 'version' ) );

		return '' !== $tested && str_starts_with( $running, $tested . '.' ) ? $running : $tested;
	}

	public function forget(): void {
		delete_site_transient( $this->cache_key() );
	}

	private function slug(): string {
		return dirname( plugin_basename( $this->plugin_file ) );
	}

	private function cache_key(): string {
		return 'ptv_release_' . md5( $this->repo );
	}

	/**
	 * The latest release, or null when it is not known. A failure is cached as
	 * well, so that an unreachable GitHub is not asked again on every check.
	 */
	private function latest_release(): ?array {
		$cached = get_site_transient( $this->cache_key() );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : $cached;
		}

		$release = $this->fetch_release();
		set_site_transient( $this->cache_key(), $release ?? array(), self::CACHE_SECONDS );

		return $release;
	}

	private function fetch_release(): ?array {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . $this->repo . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'               => 'application/vnd.github+json',
					'X-GitHub-Api-Version' => '2022-11-28',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'v' );
		if ( 1 !== preg_match( '/^\d+(\.\d+){1,3}$/', $version ) ) {
			return null;
		}

		$assets  = is_array( $data['assets'] ?? null ) ? $data['assets'] : array();
		$package = $this->asset_url( (string) $data['tag_name'], $assets, basename( $this->repo ) . '.zip' );
		if ( '' === $package || '' === $this->asset_url( (string) $data['tag_name'], $assets, basename( $this->repo ) . '.zip.sig' ) ) {
			return null;
		}

		return array(
			'version'   => $version,
			'package'   => self::SIGNED_PACKAGE . $package,
			'url'       => 'https://github.com/' . $this->repo,
			'notes'     => (string) ( $data['body'] ?? '' ),
			'published' => (string) ( $data['published_at'] ?? '' ),
		);
	}

	/**
	 * Download address of a file attached to this release of this repository:
	 * the plugin zip the release workflow built, or its signature. Every
	 * installed site installs the zip as the site, so a file from anywhere
	 * else on github.com (another repository, another release, a branch) is
	 * not accepted. GitHub's automatic source archives are not used either:
	 * they have no build output, and their top folder is named after the tag,
	 * which would move the plugin to a new folder and deactivate it.
	 */
	private function asset_url( string $tag, array $assets, string $wanted ): string {
		$url = 'https://github.com/' . $this->repo . '/releases/download/' . rawurlencode( $tag ) . '/' . $wanted;

		foreach ( $assets as $asset ) {
			if ( is_array( $asset ) && ( $asset['name'] ?? '' ) === $wanted && 0 === strcasecmp( (string) ( $asset['browser_download_url'] ?? '' ), $url ) ) {
				return (string) $asset['browser_download_url'];
			}
		}

		return '';
	}

	/**
	 * WordPress downloads an update through this filter first. A package of
	 * this plugin, or one from this repository's releases, is installed only
	 * when it is the zip of a release of this repository and the signature
	 * next to it (<package>.sig) is the maintainer's over the downloaded bytes
	 * for that release; anything else is left to WordPress.
	 *
	 * @param mixed  $reply      False, or what an earlier filter answered.
	 * @param string $package    Address of the zip, SIGNED_PACKAGE in front when this plugin offered it.
	 * @param mixed  $upgrader   The WP_Upgrader instance.
	 * @param array  $hook_extra Which plugin is being updated, when known.
	 */
	public function verify_download( mixed $reply, string $package, mixed $upgrader = null, array $hook_extra = array() ): mixed {
		if ( str_starts_with( $package, self::SIGNED_PACKAGE ) ) {
			$package = substr( $package, strlen( self::SIGNED_PACKAGE ) );
		}
		$ours   = 'https://github.com/' . $this->repo . '/releases/download/';
		$plugin = plugin_basename( $this->plugin_file ) === ( $hook_extra['plugin'] ?? '' );
		if ( false !== $reply || ( ! $plugin && 0 !== strncasecmp( $package, $ours, strlen( $ours ) ) ) ) {
			return $reply;
		}
		$refused = new WP_Error( 'ptv_package_signature', __( 'Päivitystä ei asennettu, koska sen allekirjoitus puuttuu tai ei täsmää.', 'circleone-ptv' ) );
		if ( 1 !== preg_match( '#^' . preg_quote( $ours, '#' ) . '([^/]+)/' . preg_quote( basename( $this->repo ), '#' ) . '\.zip$#i', $package, $match ) ) {
			return $refused;
		}
		$tag = rawurldecode( $match[1] );
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$response  = wp_remote_get( $package . '.sig', array( 'timeout' => 10 ) );
		$signature = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ? (string) wp_remote_retrieve_body( $response ) : '';
		if ( ! self::verify_signature( $file, $signature, $this->keys, $tag ) ) {
			wp_delete_file( $file );
			return $refused;
		}
		return $file;
	}

	/**
	 * Whether $signature, as ssh-keygen -Y sign writes it (OpenSSH
	 * PROTOCOL.sshsig), is a signature of one of $keys over the file, made
	 * for the release $tag (SIGNATURE_NAMESPACE). Only Ed25519 keys are accepted.
	 *
	 * @param string   $file      Path of the signed file.
	 * @param string   $signature The armored signature.
	 * @param string[] $keys      Trusted public keys, "ssh-ed25519 AAAA...".
	 * @param string   $tag       Release tag the file was downloaded from, "v0.5.0".
	 */
	public static function verify_signature( string $file, string $signature, array $keys, string $tag ): bool {
		$blob = base64_decode( (string) preg_replace( '/-----(BEGIN|END) SSH SIGNATURE-----|\s+/', '', $signature ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the armored signature is base64
		if ( false === $blob || 0 !== strncmp( $blob, "SSHSIG\0\0\0\1", 10 ) ) {
			return false;
		}
		$at        = 10;
		$public    = self::ssh_string( $blob, $at );
		$namespace = self::ssh_string( $blob, $at );
		$reserved  = self::ssh_string( $blob, $at );
		$algorithm = self::ssh_string( $blob, $at );
		$sig_blob  = self::ssh_string( $blob, $at );
		if ( null === $sig_blob || strlen( $blob ) !== $at || self::SIGNATURE_NAMESPACE . '-' . $tag !== $namespace || ! in_array( $algorithm, array( 'sha256', 'sha512' ), true ) ) {
			return false;
		}
		$trusted = array_map( static fn( string $key ): string => (string) base64_decode( explode( ' ', trim( $key ) )[1] ?? '', true ), $keys ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- an OpenSSH public key is base64
		if ( ! in_array( $public, $trusted, true ) ) {
			return false;
		}
		$k_at  = 0;
		$s_at  = 0;
		$k_alg = self::ssh_string( $public, $k_at );
		$key   = self::ssh_string( $public, $k_at );
		$s_alg = self::ssh_string( $sig_blob, $s_at );
		$sig   = self::ssh_string( $sig_blob, $s_at );
		$hash  = hash_file( $algorithm, $file, true );
		if ( 'ssh-ed25519' !== $k_alg || 'ssh-ed25519' !== $s_alg || 32 !== strlen( (string) $key ) || 64 !== strlen( (string) $sig ) || false === $hash || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		$signed = 'SSHSIG' . self::to_ssh_string( $namespace ) . self::to_ssh_string( $reserved ) . self::to_ssh_string( $algorithm ) . self::to_ssh_string( $hash );
		try {
			return sodium_crypto_sign_verify_detached( $sig, $signed, $key );
		} catch ( SodiumException ) {
			return false;
		}
	}

	/** The SSH wire "string" at $at (a 32-bit length and the bytes), or null when the blob is too short. */
	private static function ssh_string( string $blob, int &$at ): ?string {
		if ( strlen( $blob ) < $at + 4 ) {
			return null;
		}
		$length = unpack( 'N', $blob, $at )[1];
		if ( strlen( $blob ) < $at + 4 + $length ) {
			return null;
		}
		$value = substr( $blob, $at + 4, $length );
		$at   += 4 + $length;
		return $value;
	}

	private static function to_ssh_string( string $value ): string {
		return pack( 'N', strlen( $value ) ) . $value;
	}
}
