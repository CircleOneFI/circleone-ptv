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
	 * Name of a code in a language, falling back through PTV languages. Unknown codes return the code.
	 */
	public static function name( string $list_name, string $code, string $lang ): string {
		$all  = get_option( self::OPTION, array() );
		$name = is_array( $all ) ? ( $all[ $list_name ][ $code ] ?? null ) : null;
		if ( is_array( $name ) ) {
			$text = Ptv_Lang::pick_text( $name, $lang );
			if ( $text !== '' ) {
				return $text;
			}
		} elseif ( is_string( $name ) && $name !== '' ) {
			return $name;
		}
		return $code;
	}


	/**
	 * Names of several codes of one list, joined with commas and deduplicated.
	 *
	 * @param string[] $codes
	 */
	public static function names( string $list_name, array $codes, string $lang ): string {
		$names = array();
		foreach ( $codes as $code ) {
			$names[] = self::name( $list_name, (string) $code, $lang );
		}
		return implode( ', ', array_unique( $names ) );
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
		$map = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['code'] ) && ! empty( $item['name'] ) ) {
				$map[ (string) $item['code'] ] = $item['name'];
			}
		}
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $list_name ] = $map;
		$all['_updated']   = time();
		update_option( self::OPTION, $all, false );
		return count( $map );
	}

	public static function updated_at(): int {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? (int) ( $all['_updated'] ?? 0 ) : 0;
	}

	/**
	 * Fetch every list from the API. Returns counts per list or WP_Error on the first failure.
	 *
	 * @return array<string, int>|WP_Error
	 */
	public static function fetch_all( Ptv_Api_Client $client ): array|WP_Error {
		$counts = array();
		foreach ( self::LISTS as $list => $path ) {
			$items = array();
			$page  = 1;
			do {
				$result = $client->get(
					$path,
					array(
						'page'     => $page,
						'pageSize' => 100,
					)
				);
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$items = array_merge( $items, (array) ( $result['items'] ?? array() ) );
				$total = (int) ( $result['totalPages'] ?? 1 );
				++$page;
			} while ( $page <= $total );
			$counts[ $list ] = self::store_list( $list, $items );
		}
		return $counts;
	}
}
