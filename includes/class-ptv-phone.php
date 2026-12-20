<?php

/**
 * Display form of Finnish phone numbers.
 *
 * PTV stores a number as digits without grouping, which reads as one long
 * figure. Landline and mobile numbers are grouped here the way a municipality
 * writes them: "02 83 281", "044 517 1014". Anything else (foreign numbers,
 * service and company numbers such as 0800, 0600, 010, 020 and 029, short
 * numbers, unusual lengths) is left to the caller to show as it is: a wrongly
 * grouped number is worse than an ungrouped one.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Phone {

	/** Languages whose readers dial inside Finland: national form with the leading zero. */
	private const NATIONAL_LANGUAGES = array( 'fi', 'sv' );

	/**
	 * A Finnish landline or mobile number in groups, or an empty string when
	 * the number is not recognised as one.
	 *
	 * @param string $dial_code "+358", or empty for a number written in national form.
	 * @param string $number    The number as PTV has it.
	 */
	public static function format( string $dial_code, string $number, string $lang ): string {
		$parts = self::parts( $dial_code, $number );
		if ( $parts === null ) {
			return '';
		}
		[$prefix, $subscriber] = $parts;
		$grouped               = self::group( $subscriber );
		return in_array( $lang, self::NATIONAL_LANGUAGES, true )
			? '0' . $prefix . ' ' . $grouped
			: '+358 ' . $prefix . ' ' . $grouped;
	}

	/**
	 * Area or operator prefix (without the leading zero) and subscriber number.
	 *
	 * @return array{0: string, 1: string}|null Null when the number is not a Finnish landline or mobile number.
	 */
	private static function parts( string $dial_code, string $number ): ?array {
		$digits = preg_replace( '/[\s\-()]/', '', $number );
		if ( ! is_string( $digits ) || ! ctype_digit( $digits ) ) {
			return null;
		}
		if ( $dial_code === '+358' ) {
			$national = str_starts_with( $digits, '0' ) ? substr( $digits, 1 ) : $digits;
		} elseif ( $dial_code === '' && str_starts_with( $digits, '0' ) ) {
			$national = substr( $digits, 1 );
		} else {
			return null;
		}

		// Mobile: 04x and 050.
		if ( preg_match( '/^(4\d|50)(\d{6,8})$/', $national, $m ) ) {
			return array( $m[1], $m[2] );
		}
		// Landline: area codes 013 to 019, then 02, 03, 05, 06, 08 and 09. A
		// subscriber number never starts with 0, which leaves out 0600 and
		// 0800, nor with 9 in areas 02 and 03, which leaves out 029 and 039.
		if ( preg_match( '/^(1[3-9]|[235689])([1-9]\d{3,7})$/', $national, $m ) ) {
			if ( in_array( $m[1], array( '2', '3' ), true ) && $m[2][0] === '9' ) {
				return null;
			}
			return array( $m[1], $m[2] );
		}
		return null;
	}

	/** Subscriber number of four to eight digits in groups: 83 281, 123 456, 517 1014, 1234 5678. */
	private static function group( string $subscriber ): string {
		$first = match ( strlen( $subscriber ) ) {
			5       => 2,
			6, 7    => 3,
			8       => 4,
			default => 0,
		};
		return $first > 0 ? substr( $subscriber, 0, $first ) . ' ' . substr( $subscriber, $first ) : $subscriber;
	}
}
