<?php

/**
 * Line based log file for sync and translation events.
 *
 * Destination, in order of preference:
 *   1. PTV_LOG_FILE constant (wp-config.php), empty string disables the file
 *   2. /data/log/ptv-sync.log when that directory is writable (Seravo keeps
 *      all site logs there and rotates them)
 *   3. PHP error_log() as a last resort
 *
 * The admin page and `wp ptv status` keep showing the short in-database log;
 * the file is the complete history.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Logger {

	public const SERAVO_LOG_DIR = '/data/log';

	private static ?string $resolved = null;

	/**
	 * Path of the log file, or '' when only error_log() is used.
	 */
	public static function file(): string {
		if ( self::$resolved !== null ) {
			return self::$resolved;
		}
		if ( defined( 'PTV_LOG_FILE' ) ) {
			self::$resolved = (string) PTV_LOG_FILE;
		} elseif ( is_dir( self::SERAVO_LOG_DIR ) && is_writable( self::SERAVO_LOG_DIR ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- WP_Filesystem may need credentials; the log must never prompt
			self::$resolved = self::SERAVO_LOG_DIR . '/ptv-sync.log';
		} else {
			self::$resolved = '';
		}
		/** Change the log file path. Return '' to log through error_log() only. */
		self::$resolved = (string) apply_filters( 'ptv_log_file', self::$resolved );
		return self::$resolved;
	}

	public static function destination_label(): string {
		$file = self::file();
		return $file !== '' ? $file : 'PHP error_log (' . ( ini_get( 'error_log' ) ?: 'server default' ) . ')';
	}

	/**
	 * Append one line. Context values are appended as key=value pairs.
	 */
	public static function log( string $message, array $context = array() ): void {
		$line = gmdate( 'Y-m-d\TH:i:s\Z' ) . ' ' . $message;
		foreach ( $context as $key => $value ) {
			$line .= ' ' . $key . '=' . ( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
		}
		$line = str_replace( array( "\r", "\n" ), ' ', $line );

		$file = self::file();
		if ( $file !== '' ) {
			$dir = dirname( $file );
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			// Silence permission errors; fall through to error_log below if the write fails.
			if ( @file_put_contents( $file, $line . "\n", FILE_APPEND | LOCK_EX ) !== false ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an atomic append (LOCK_EX), which WP_Filesystem lacks; a failed write falls back to error_log()
				return;
			}
		}
		error_log( '[circleone-ptv] ' . $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Last N lines of the log file, oldest first. Empty when there is no file.
	 *
	 * @return string[]
	 */
	public static function tail( int $lines = 100 ): array {
		$file = self::file();
		if ( $file === '' || ! is_readable( $file ) ) {
			return array();
		}
		$size = filesize( $file );
		if ( $size === false || $size === 0 ) {
			return array();
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- reads only the end of a possibly large log, which WP_Filesystem cannot do
		$handle = fopen( $file, 'rb' );
		if ( ! $handle ) {
			return array();
		}
		$chunk = 8192;
		$data  = '';
		$pos   = $size;
		while ( $pos > 0 && substr_count( $data, "\n" ) <= $lines ) {
			$read = min( $chunk, $pos );
			$pos -= $read;
			fseek( $handle, $pos );
			$data = fread( $handle, $read ) . $data;
		}
		fclose( $handle );
		// phpcs:enable
		$all = explode( "\n", rtrim( $data, "\n" ) );
		return array_slice( $all, -$lines );
	}
}
