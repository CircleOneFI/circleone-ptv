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
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Updater {

	/** Seconds a release, or a failed request, is remembered. */
	private const CACHE_SECONDS = 3600;

	/**
	 * @param string $plugin_file Absolute path of the plugin's main file.
	 * @param string $repo        Repository as "owner/name".
	 */
	public function __construct(
		private readonly string $plugin_file,
		private readonly string $repo,
	) {}

	public function register(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'details' ), 10, 3 );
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

		$package = $this->package_url( is_array( $data['assets'] ?? null ) ? $data['assets'] : array() );
		if ( '' === $package ) {
			return null;
		}

		return array(
			'version'   => $version,
			'package'   => $package,
			'url'       => 'https://github.com/' . $this->repo,
			'notes'     => (string) ( $data['body'] ?? '' ),
			'published' => (string) ( $data['published_at'] ?? '' ),
		);
	}

	/**
	 * Download address of the release's plugin zip. GitHub's automatic source
	 * archives are not used: they have no build output, and their top folder is
	 * named after the tag, which would move the plugin to a new folder and
	 * deactivate it.
	 */
	private function package_url( array $assets ): string {
		$wanted = basename( $this->repo ) . '.zip';

		foreach ( $assets as $asset ) {
			if ( ! is_array( $asset ) || ( $asset['name'] ?? '' ) !== $wanted ) {
				continue;
			}
			$url = (string) ( $asset['browser_download_url'] ?? '' );
			if ( str_starts_with( $url, 'https://github.com/' ) ) {
				return $url;
			}
		}

		return '';
	}
}
