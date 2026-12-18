<?php

/**
 * Plugin settings: API key, environment, organizations.
 *
 * Constants PTV_API_KEY and PTV_API_BASE_URL override stored options so the
 * key can live in wp-config.php instead of the database.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Settings {

	public const OPTION = 'ptv_settings';

	public const ENVIRONMENTS = array(
		'trn'  => 'https://api-gw.palvelutietovaranto.trn.suomi.fi',
		'prod' => 'https://api-gw.palvelutietovaranto.suomi.fi',
	);

	public const LANGUAGES = array( 'fi', 'sv', 'en', 'se', 'smn', 'sms' );

	public static function defaults(): array {
		return array(
			'api_key'                 => '',
			'environment'             => 'trn',
			'organization_ids'        => array(),
			'service_collection_id'   => '',
			'default_language'        => 'fi',
			'sync_enabled'            => true,
			'notify_email'            => '',
			'translation_enabled'     => true,
			'translation_scope'       => 'used', // used | all
			'translation_char_budget' => 50000,
		);
	}

	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	public static function get( string $key ): mixed {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	public static function api_key(): string {
		if ( defined( 'PTV_API_KEY' ) && PTV_API_KEY ) {
			return (string) PTV_API_KEY;
		}
		return (string) self::get( 'api_key' );
	}

	public static function api_key_from_constant(): bool {
		return defined( 'PTV_API_KEY' ) && PTV_API_KEY;
	}

	public static function base_url(): string {
		if ( defined( 'PTV_API_BASE_URL' ) && PTV_API_BASE_URL ) {
			return rtrim( (string) PTV_API_BASE_URL, '/' );
		}
		$env = (string) self::get( 'environment' );
		return self::ENVIRONMENTS[ $env ] ?? self::ENVIRONMENTS['trn'];
	}

	/** @return string[] */
	public static function organization_ids(): array {
		$ids = self::get( 'organization_ids' );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'trim', $ids ) ) ) : array();
	}

	public static function service_collection_id(): string {
		return trim( (string) self::get( 'service_collection_id' ) );
	}

	public static function is_configured(): bool {
		return self::api_key() !== '' && ( self::organization_ids() !== array() || self::service_collection_id() !== '' );
	}

	public static function is_uuid( string $value ): bool {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}

	public static function notify_email(): string {
		$email = trim( (string) self::get( 'notify_email' ) );
		return $email !== '' ? $email : (string) get_option( 'admin_email' );
	}
}
