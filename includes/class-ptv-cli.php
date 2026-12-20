<?php

/**
 * WP-CLI commands: wp ptv sync | status | ping | postal-codes | translate
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Cli {

	/**
	 * Run a synchronisation now and wait for it to finish.
	 *
	 * ## OPTIONS
	 *
	 * [--incremental]
	 * : Fetch only content changed since the last successful run (default: full).
	 *
	 * [--force]
	 * : Start even if a run is marked as running.
	 */
	public function sync( array $args, array $assoc_args ): void {
		if ( ! Ptv_Settings::is_configured() ) {
			WP_CLI::error( 'API key or organization is not configured. See PTV > Asetukset.' );
		}
		if ( ! empty( $assoc_args['force'] ) ) {
			// An active worker stops at its next step; a dead one's lock goes stale after Ptv_Sync::LOCK_TIMEOUT.
			for ( $i = 0; ! Ptv_Sync::cancel(); $i++ ) {
				if ( $i === 0 ) {
					WP_CLI::log( 'Waiting for the active sync worker to stop...' );
				}
				sleep( 2 );
			}
		}
		$mode = ! empty( $assoc_args['incremental'] ) ? Ptv_Sync_Mode::Incremental : Ptv_Sync_Mode::Full;
		if ( ! Ptv_Sync::start( $mode, false ) ) {
			WP_CLI::error( 'A sync is already running. Use --force to restart.' );
		}
		$last_step = '';
		$state     = Ptv_Sync::run_to_completion(
			0,
			static function ( array $state ) use ( &$last_step ): void {
				if ( ( $state['step'] ?? '' ) !== $last_step ) {
					$last_step = (string) $state['step'];
					WP_CLI::log( 'Step: ' . $last_step );
				}
			}
		);
		foreach ( array_slice( (array) ( $state['log'] ?? array() ), -12 ) as $line ) {
			WP_CLI::log( $line );
		}
		if ( ( $state['status'] ?? '' ) === 'finished' ) {
			WP_CLI::success( sprintf( '%s sync finished with %d PTV requests, %d DeepL requests, %d characters translated.', ucfirst( $state['mode'] ), (int) $state['requests'], (int) ( $state['mt_requests'] ?? 0 ), (int) $state['mt_chars'] ) );
		} else {
			WP_CLI::error( 'Sync ended with status: ' . ( $state['status'] ?? 'unknown' ) );
		}
	}

	/**
	 * Show sync state, local counts and DeepL usage.
	 */
	public function status(): void {
		$state = Ptv_Sync::state();
		$last  = Ptv_Sync::last_sync();
		WP_CLI::log( 'Environment:  ' . Ptv_Settings::base_url() );
		WP_CLI::log( 'Configured:   ' . ( Ptv_Settings::is_configured() ? 'yes' : 'no' ) );
		WP_CLI::log( 'Status:       ' . ( $state['status'] ?? 'idle' ) . ' ' . ( $state['step'] ?? '' ) . ( Ptv_Sync::is_failing() ? ' (FAILING)' : '' ) );
		WP_CLI::log( 'Last success: ' . ( ! empty( $last['finished_at'] ) ? wp_date( 'Y-m-d H:i', (int) $last['finished_at'] ) . ' (' . ( $last['mode'] ?? '?' ) . ')' : 'never' ) );
		WP_CLI::log( 'Last full:    ' . ( ! empty( $last['full_started_at'] ) ? wp_date( 'Y-m-d H:i', (int) $last['full_started_at'] ) : 'never' ) );
		WP_CLI::log( sprintf( 'Local:        %d services, %d channels, %d general descriptions', Ptv_Store::count( Ptv_Store::CPT_SERVICE ), Ptv_Store::count( Ptv_Store::CPT_CHANNEL ), Ptv_Store::count( Ptv_Store::CPT_GD ) ) );
		$codes = Ptv_Codes::status();
		WP_CLI::log(
			'Code lists:   ' . match ( true ) {
				$codes['loaded']         => 'loaded ' . wp_date( 'Y-m-d H:i', $codes['updated_at'] ),
				$codes['updated_at'] > 0 => 'incomplete, missing: ' . implode( ', ', $codes['missing'] ) . ' (the next sync fetches them)',
				default                  => 'not loaded (the next sync fetches them)',
			}
		);
		WP_CLI::log( 'Next incr.:   ' . self::when( wp_next_scheduled( Ptv_Sync::CRON_SCHEDULED ) ) );
		WP_CLI::log( 'Next full:    ' . self::when( wp_next_scheduled( Ptv_Sync::CRON_FULL ) ) );
		WP_CLI::log( 'Translation:  ' . ( Ptv_Translator::is_available() ? 'Polylang Pro DeepL available' : 'not available' ) . ', scope=' . Ptv_Settings::get( 'translation_scope' ) . ', budget=' . (int) Ptv_Settings::get( 'translation_char_budget' ) );
		$usage = Ptv_Translator::usage();
		if ( ! is_wp_error( $usage ) && is_array( $usage ) ) {
			WP_CLI::log( sprintf( 'DeepL usage:  %s / %s characters', number_format_i18n( (int) ( $usage['character_count'] ?? 0 ) ), number_format_i18n( (int) ( $usage['character_limit'] ?? 0 ) ) ) );
		}
		foreach ( array_slice( (array) ( $state['log'] ?? array() ), -10 ) as $line ) {
			WP_CLI::log( $line );
		}
	}

	private static function when( $ts ): string {
		return $ts ? wp_date( 'Y-m-d H:i', (int) $ts ) : 'not scheduled';
	}

	/**
	 * Check API connectivity and key.
	 */
	public function ping(): void {
		$result = ( new Ptv_Api_Client() )->ping();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'API reachable and key accepted: ' . Ptv_Settings::base_url() );
	}

	/**
	 * Machine translate one service (with its channels and general description) or everything in scope.
	 *
	 * ## OPTIONS
	 *
	 * [<service-content-id>]
	 * : Translate only this service and its related entities.
	 *
	 * [--lang=<slugs>]
	 * : Comma separated target languages (default: all site languages).
	 *
	 * [--budget=<chars>]
	 * : Character budget for this run (default: setting).
	 *
	 * [--dry-run]
	 * : Only list what would be translated.
	 *
	 * [--reset]
	 * : Drop the stored translations of the selected languages first, so every text is sent again.
	 */
	public function translate( array $args, array $assoc_args ): void {
		if ( ! Ptv_Translator::is_available() ) {
			WP_CLI::error( 'Polylang Pro machine translation (DeepL) is not enabled.' );
		}
		$languages = ! empty( $assoc_args['lang'] ) ? array_map( 'trim', explode( ',', (string) $assoc_args['lang'] ) ) : array_values( array_diff( Ptv_Translator::target_languages(), array( 'fi' ) ) );
		$budget    = isset( $assoc_args['budget'] ) ? (int) $assoc_args['budget'] : null;

		$queue = $this->entity_queue( $args );
		WP_CLI::log( sprintf( '%d entities, languages: %s', count( $queue ), implode( ', ', $languages ) ) );
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			foreach ( $queue as [$type, $pid, $title] ) {
				WP_CLI::log( sprintf( '  %-12s #%-5d %s', $type, $pid, $title ) );
			}
			return;
		}

		if ( ! empty( $assoc_args['reset'] ) ) {
			$cleared = 0;
			foreach ( $queue as [$type, $pid] ) {
				$cleared += Ptv_Translator::clear_translations( $pid, $languages ) ? 1 : 0;
			}
			WP_CLI::log( sprintf( 'Cleared translations of %d entities for %s.', $cleared, implode( ', ', $languages ) ) );
		}

		$translator = new Ptv_Translator( $budget );
		foreach ( $languages as $lang ) {
			$r = $translator->ensure_labels( $lang );
			if ( is_wp_error( $r ) ) {
				WP_CLI::warning( 'Labels (' . $lang . '): ' . $r->get_error_message() );
			}
		}
		$done = 0;
		foreach ( $queue as [$type, $pid, $title] ) {
			$r = $translator->translate_entity( $type, $pid, $languages );
			if ( is_wp_error( $r ) ) {
				WP_CLI::warning( sprintf( '%s #%d: %s', $type, $pid, $r->get_error_message() ) );
				if ( in_array( $r->get_error_code(), array( 'ptv_mt_budget', 'pll_deepl_quota_exceeded', 'pll_deepl_authentication_failure' ), true ) ) {
					break;
				}
				continue;
			}
			++$done;
			WP_CLI::log( sprintf( '  %-12s %-40s translated=%d cached=%d chars=%d', $type, mb_substr( $title, 0, 40 ), $r['translated'], $r['skipped'], $r['chars'] ) );
		}
		WP_CLI::success( sprintf( '%d entities processed, %d characters sent to DeepL in %d requests.', $done, $translator->chars_used(), $translator->requests() ) );
	}

	/**
	 * Remove stored machine translations so the next sync or translate sends the texts again.
	 *
	 * ## OPTIONS
	 *
	 * [<service-content-id>]
	 * : Only this service and its related entities (default: everything in scope).
	 *
	 * [--lang=<slugs>]
	 * : Comma separated languages (default: all).
	 *
	 * [--all]
	 * : Clear every synced entity regardless of scope.
	 *
	 * @subcommand clear-translations
	 */
	public function clear_translations( array $args, array $assoc_args ): void {
		$languages = ! empty( $assoc_args['lang'] ) ? array_map( 'trim', explode( ',', (string) $assoc_args['lang'] ) ) : null;
		$queue     = array();
		if ( ! empty( $assoc_args['all'] ) ) {
			foreach ( Ptv_Store::post_types() as $type ) {
				foreach ( Ptv_Store::all_ids( $type ) as $pid ) {
					$queue[] = array( $type, $pid, '' );
				}
			}
		} else {
			$queue = $this->entity_queue( $args );
		}
		$cleared = 0;
		foreach ( $queue as [$type, $pid] ) {
			$cleared += Ptv_Translator::clear_translations( $pid, $languages ) ? 1 : 0;
		}
		WP_CLI::success( sprintf( 'Cleared translations of %d entities (%s).', $cleared, $languages ? implode( ', ', $languages ) : 'all languages' ) );
	}

	/**
	 * Services in scope (or the given one) with their general descriptions and channels.
	 *
	 * @return array<int, array{0:string,1:int,2:string}> [post_type, post_id, title]
	 */
	private function entity_queue( array $args ): array {
		$service_ids = $args ? array( $args[0] ) : ( Ptv_Settings::get( 'translation_scope' ) === 'all' ? array() : Ptv_Translator::services_used_in_blocks() );
		if ( ! $args && Ptv_Settings::get( 'translation_scope' ) === 'all' ) {
			foreach ( Ptv_Store::all_ids( Ptv_Store::CPT_SERVICE ) as $pid ) {
				$service_ids[] = (string) get_post_meta( $pid, Ptv_Store::META_CONTENT_ID, true );
			}
		}
		$queue = array();
		$seen  = array();
		foreach ( $service_ids as $sid ) {
			$pid = Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, $sid );
			if ( ! $pid ) {
				WP_CLI::warning( 'Service not found locally: ' . $sid );
				continue;
			}
			$queue[] = array( Ptv_Store::CPT_SERVICE, $pid, get_the_title( $pid ) );
			$data    = Ptv_Store::get_data( $pid );
			if ( ! empty( $data['generalDescriptionContentId'] ) ) {
				$gd = Ptv_Store::find_post_id( Ptv_Store::CPT_GD, (string) $data['generalDescriptionContentId'] );
				if ( $gd && empty( $seen[ 'g' . $gd ] ) ) {
					$queue[]           = array( Ptv_Store::CPT_GD, $gd, get_the_title( $gd ) );
					$seen[ 'g' . $gd ] = true;
				}
			}
			foreach ( Ptv_Store::get_connections( $pid ) as $c ) {
				$ch = Ptv_Store::find_post_id( Ptv_Store::CPT_CHANNEL, (string) ( $c['serviceChannelContentId'] ?? '' ) );
				if ( $ch && empty( $seen[ 'c' . $ch ] ) ) {
					$queue[]           = array( Ptv_Store::CPT_CHANNEL, $ch, get_the_title( $ch ) );
					$seen[ 'c' . $ch ] = true;
				}
			}
		}
		return $queue;
	}

	/**
	 * Show the last lines of the log file.
	 *
	 * ## OPTIONS
	 *
	 * [--lines=<n>]
	 * : Number of lines (default 50).
	 */
	public function log( array $args, array $assoc_args ): void {
		WP_CLI::log( 'Log destination: ' . Ptv_Logger::destination_label() );
		$lines = Ptv_Logger::tail( (int) ( $assoc_args['lines'] ?? 50 ) );
		if ( ! $lines ) {
			WP_CLI::warning( 'No log file lines available.' );
			return;
		}
		foreach ( $lines as $line ) {
			WP_CLI::log( $line );
		}
	}

	/**
	 * Download the code lists (languages, municipalities, regions, wellbeing
	 * services counties, postal codes) used to show names instead of codes.
	 * A full sync does this too, and an incremental sync fetches the lists
	 * that are missing; this command refreshes them at once.
	 *
	 * @alias postal-codes
	 */
	public function codes(): void {
		$counts = Ptv_Codes::fetch_all( new Ptv_Api_Client() );
		if ( is_wp_error( $counts ) ) {
			WP_CLI::error( $counts->get_error_message() );
		}
		foreach ( $counts as $list => $n ) {
			WP_CLI::log( sprintf( '%-13s %d', $list, $n ) );
		}
		WP_CLI::success( 'Code lists stored.' );
	}
}

WP_CLI::add_command( 'ptv', 'Ptv_Cli' );
