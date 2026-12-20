<?php

/**
 * PTV code lists (languages, municipalities, regions, wellbeing services
 * counties, postal codes) cached in one option for name lookups at render time.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Codes {

	public const OPTION = 'ptv_codes';

	/** list key => API path */
	public const LISTS = array(
		'language'     => 'language-codes',
		'municipality' => 'municipality-codes',
		'region'       => 'region-codes',
		'wellbeing'    => 'wellbeing-services-county-codes',
		'postal'       => 'postal-codes',
	);

	/**
	 * Name of a code in a language, falling back through PTV languages. A code
	 * without a stored name gives an empty string: a raw code such as "783"
	 * means nothing to a reader, so callers leave the value out.
	 */
	public static function name( string $list_name, string $code, string $lang ): string {
		$all  = get_option( self::OPTION, array() );
		$name = is_array( $all ) ? ( $all[ $list_name ][ $code ] ?? null ) : null;
		if ( is_array( $name ) ) {
			return Ptv_Lang::pick_text( $name, $lang );
		}
		return is_string( $name ) ? $name : '';
	}

	/**
	 * Names of several codes of one list, joined with commas and deduplicated.
	 * Codes without a name are left out.
	 *
	 * @param string[] $codes
	 */
	public static function names( string $list_name, array $codes, string $lang ): string {
		$names = array();
		foreach ( $codes as $code ) {
			$names[] = self::name( $list_name, (string) $code, $lang );
		}
		return implode( ', ', array_unique( array_filter( $names, static fn( string $name ): bool => $name !== '' ) ) );
	}

	/** Whether a code has a stored name. */
	public static function known( string $list_name, string $code ): bool {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && ! empty( $all[ $list_name ][ $code ] );
	}

	/**
	 * Store or replace the name of one code without touching the rest of the list.
	 *
	 * @param array<string, string>|string $name Language map or plain string.
	 */
	public static function put( string $list_name, string $code, $name ): void {
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $list_name ][ $code ] = $name;
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Replace one list with API items ({code, name: {fi: ..}}).
	 */
	public static function store_list( string $list_name, array $items ): int {
		return self::store_names( $list_name, self::names_of( $items ) );
	}

	/**
	 * Names of API items ({code, name: {fi: ..}}) by code.
	 *
	 * @return array<string, array<string, string>|string>
	 */
	public static function names_of( array $items ): array {
		$map = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['code'] ) && ! empty( $item['name'] ) ) {
				$map[ (string) $item['code'] ] = $item['name'];
			}
		}
		return $map;
	}

	/**
	 * Replace one list with names by code. PTV's lists are never empty, so an
	 * empty answer is not stored: the names already here are better than none.
	 *
	 * @param array<string, array<string, string>|string> $names
	 */
	public static function store_names( string $list_name, array $names ): int {
		if ( ! $names ) {
			return 0;
		}
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $list_name ] = $names;
		$all['_updated']   = time();
		update_option( self::OPTION, $all, false );
		return count( $names );
	}

	public static function updated_at(): int {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? (int) ( $all['_updated'] ?? 0 ) : 0;
	}

	/**
	 * Whether the code lists are here, for the status views.
	 *
	 * @return array{loaded: bool, updated_at: int, missing: string[]}
	 */
	public static function status(): array {
		$missing = self::missing_lists();
		return array(
			'loaded'     => ! $missing,
			'updated_at' => self::updated_at(),
			'missing'    => $missing,
		);
	}

	/** @return string[] Lists that have no names stored. */
	public static function missing_lists(): array {
		$all = get_option( self::OPTION, array() );
		return array_values( array_filter( array_keys( self::LISTS ), static fn( string $list_name ): bool => ! is_array( $all ) || empty( $all[ $list_name ] ) ) );
	}

	/** One page of a list from the API. */
	public static function fetch_page( Ptv_Api_Client $client, string $list_name, int $page ): array|WP_Error {
		return $client->get(
			self::LISTS[ $list_name ],
			array(
				'page'     => $page,
				'pageSize' => Ptv_Api_Client::PAGE_SIZE,
			)
		);
	}

	/**
	 * Fetch every list from the API. Returns counts per list or WP_Error on the first failure.
	 *
	 * @return array<string, int>|WP_Error
	 */
	public static function fetch_all( Ptv_Api_Client $client ): array|WP_Error {
		$counts = array();
		foreach ( array_keys( self::LISTS ) as $list ) {
			$names = array();
			$page  = 1;
			do {
				$result = self::fetch_page( $client, $list, $page );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$names += self::names_of( (array) ( $result['items'] ?? array() ) );
				$total  = (int) ( $result['totalPages'] ?? 1 );
				++$page;
			} while ( $page <= $total );
			$counts[ $list ] = self::store_names( $list, $names );
		}
		return $counts;
	}
}
