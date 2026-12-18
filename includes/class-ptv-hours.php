<?php

/**
 * Formats PTV v12 service hours into readable rows.
 *
 * Supports the six normal hour types plus holiday hours. Output is a list of
 * rows: ['heading' => string, 'lines' => string[], 'info' => string, 'type' => 'normal'|'exceptional'|'holiday'].
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Hours {

	private const DAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	/**
	 * @param array|null $service_hours ServiceHoursResponse.
	 * @return array[] Rows ready for rendering.
	 */
	public static function format( ?array $service_hours, string $lang ): array {
		if ( ! $service_hours ) {
			return array();
		}
		$rows = array();
		foreach ( (array) ( $service_hours['hours'] ?? array() ) as $hour ) {
			if ( ! is_array( $hour ) ) {
				continue;
			}
			$row = self::format_one( $hour, $lang );
			if ( $row ) {
				$rows[] = $row;
			}
		}
		$holiday = $service_hours['holidayServiceHours'] ?? null;
		if ( is_array( $holiday ) && ! empty( $holiday['holidays'] ) ) {
			$rows[] = self::format_holidays( $holiday, $lang );
		}
		return $rows;
	}

	private static function format_one( array $hour, string $lang ): ?array {
		$type    = (string) ( $hour['type'] ?? '' );
		$heading = Ptv_Lang::pick_text( $hour['heading'] ?? null, $lang );
		$info    = Ptv_Lang::pick_text( $hour['additionalInformation'] ?? null, $lang );
		$lines   = array();
		$kind    = 'normal';

		switch ( $type ) {
			case 'WeeklyUntilFurtherNoticeServiceHour':
				$lines = self::weekly_lines( $hour['weeklyHours'] ?? array(), $lang, false );
				break;

			case 'WeeklyDateRangeServiceHour':
				$heading = self::with_date_range( $heading, $hour, $lang );
				$lines   = self::weekly_lines( $hour['weeklyHours'] ?? array(), $lang, false );
				break;

			case 'ContinuousAlwaysValidServiceHour':
				$lines[] = self::opening_status( (string) ( $hour['openingStatus'] ?? 'Open' ), $lang, true );
				break;

			case 'ContinuousWeekdaysUntilFurtherNoticeServiceHour':
				$lines[] = self::continuous_line( $hour, $lang );
				break;

			case 'ContinuousDateRangeServiceHour':
				$heading = self::with_date_range( $heading, $hour, $lang );
				$lines[] = self::continuous_line( $hour, $lang );
				break;

			case 'ExceptionalDateRangeServiceHour':
				$kind    = 'exceptional';
				$heading = self::with_date_range( $heading !== '' ? $heading : Ptv_Lang::label( 'exceptional_hours', $lang ), $hour, $lang );
				$lines   = self::weekly_lines( $hour['weeklyHours'] ?? array(), $lang, true );
				break;

			default:
				return null;
		}

		return array(
			'type'    => $kind,
			'heading' => $heading,
			'lines'   => $lines,
			'info'    => $info,
		);
	}

	private static function format_holidays( array $holiday, string $lang ): array {
		$lines      = array();
		$repetition = $holiday['repetition'] ?? array();
		$suffix     = '';
		if ( is_array( $repetition ) ) {
			if ( ( $repetition['type'] ?? '' ) === 'RepetitionInSelectedYears' && ! empty( $repetition['years'] ) ) {
				$suffix = ' (' . implode( ', ', array_map( 'intval', (array) $repetition['years'] ) ) . ')';
			} elseif ( ( $repetition['type'] ?? '' ) === 'RepetitionEveryYear' ) {
				$suffix = ' (' . Ptv_Lang::label( 'every_year', $lang ) . ')';
			}
		}
		foreach ( (array) ( $holiday['holidays'] ?? array() ) as $day ) {
			if ( ! is_array( $day ) ) {
				continue;
			}
			$name  = Ptv_Lang::label( 'holiday_' . (string) ( $day['holidayName'] ?? '' ), $lang );
			$parts = array();
			foreach ( (array) ( $day['hours'] ?? array() ) as $slot ) {
				if ( is_array( $slot ) ) {
					$parts[] = self::slot_text( $slot, $lang, true );
				}
			}
			$lines[] = $name . ': ' . ( $parts ? implode( ', ', $parts ) : Ptv_Lang::label( 'closed', $lang ) );
		}
		return array(
			'type'    => 'holiday',
			'heading' => Ptv_Lang::label( 'holiday_hours', $lang ) . $suffix,
			'lines'   => $lines,
			'info'    => '',
		);
	}

	/**
	 * @return string[] One line per weekday that has hours.
	 */
	private static function weekly_lines( array $week, string $lang, bool $exceptional ): array {
		$lines = array();
		foreach ( self::DAYS as $day ) {
			$slots = $week[ $day ]['hours'] ?? null;
			if ( ! is_array( $slots ) || ! $slots ) {
				continue;
			}
			$parts = array();
			foreach ( $slots as $slot ) {
				if ( is_array( $slot ) ) {
					$parts[] = self::slot_text( $slot, $lang, $exceptional );
				}
			}
			$lines[] = Ptv_Lang::label( 'day_short_' . $day, $lang ) . ' ' . implode( ', ', $parts );
		}
		return $lines;
	}

	private static function slot_text( array $slot, string $lang, bool $allow_closed ): string {
		$status = (string) ( $slot['openingStatus'] ?? 'Open' );
		if ( $allow_closed && $status === 'Closed' ) {
			return Ptv_Lang::label( 'closed', $lang );
		}
		$text = self::time( (string) ( $slot['start'] ?? '' ) ) . '–' . self::time( (string) ( $slot['end'] ?? '' ) );
		if ( $status === 'OpenOnReservation' ) {
			$text .= ' (' . mb_strtolower( Ptv_Lang::label( 'open_on_reservation', $lang ) ) . ')';
		}
		$rep = (string) ( $slot['repetition'] ?? 'Weekly' );
		if ( $rep === 'OddWeeks' ) {
			$text .= ' (' . Ptv_Lang::label( 'odd_weeks', $lang ) . ')';
		} elseif ( $rep === 'EvenWeeks' ) {
			$text .= ' (' . Ptv_Lang::label( 'even_weeks', $lang ) . ')';
		}
		$info = Ptv_Lang::pick_text( $slot['additionalInformation'] ?? null, $lang );
		if ( $info !== '' ) {
			$text .= ' ' . $info;
		}
		return $text;
	}

	private static function continuous_line( array $hour, string $lang ): string {
		$from_day = strtolower( (string) ( $hour['fromDay'] ?? '' ) );
		$to_day   = strtolower( (string) ( $hour['toDay'] ?? '' ) );
		$text     = Ptv_Lang::label( 'day_short_' . $from_day, $lang ) . ' ' . self::time( (string) ( $hour['fromTime'] ?? '' ) )
			. ' – ' . Ptv_Lang::label( 'day_short_' . $to_day, $lang ) . ' ' . self::time( (string) ( $hour['toTime'] ?? '' ) );
		if ( ( $hour['openingStatus'] ?? '' ) === 'OpenOnReservation' ) {
			$text .= ' (' . mb_strtolower( Ptv_Lang::label( 'open_on_reservation', $lang ) ) . ')';
		}
		return $text;
	}

	private static function opening_status( string $status, string $lang, bool $always ): string {
		if ( $status === 'OpenOnReservation' ) {
			return Ptv_Lang::label( 'open_on_reservation', $lang );
		}
		return $always ? Ptv_Lang::label( 'always_open', $lang ) : Ptv_Lang::label( 'open', $lang );
	}

	private static function with_date_range( string $heading, array $hour, string $lang ): string {
		$from  = self::date( (string) ( $hour['fromDate'] ?? '' ), $lang );
		$to    = self::date( (string) ( $hour['toDate'] ?? '' ), $lang );
		$range = $from;
		if ( $to !== '' && $to !== $from ) {
			$range = $from !== '' ? $from . '–' . $to : $to;
		}
		if ( $range === '' ) {
			return $heading;
		}
		return $heading !== '' ? $heading . ' ' . $range : $range;
	}

	/** "17:59" -> "17.59" for fi/sv, unchanged for en. */
	public static function time( string $time, string $lang = 'fi' ): string {
		$time = trim( $time );
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $time, $m ) ) {
			return $time;
		}
		return $lang === 'en' ? sprintf( '%02d:%s', (int) $m[1], $m[2] ) : sprintf( '%d.%s', (int) $m[1], $m[2] );
	}

	/** "2026-03-05" -> "5.3.2026". */
	public static function date( string $date, string $lang = 'fi' ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', trim( $date ), $m ) ) {
			return '';
		}
		return sprintf( '%d.%d.%d', (int) $m[3], (int) $m[2], (int) $m[1] );
	}
}
