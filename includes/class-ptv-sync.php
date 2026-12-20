<?php

/**
 * Synchronisation of configured PTV content into local storage.
 *
 * Two modes (see docs/adr/0002):
 *
 *   full         everything is fetched, local posts not seen are deleted
 *   incremental  only content published or archived since the last successful
 *                run (minus one hour of slack). That includes connections:
 *                the published ones are merged into the stored ones and the
 *                archived pairs are removed. A service that changed in the
 *                run gets its connections in full.
 *
 * The run is a resumable state machine so it survives PHP time limits: each
 * tick does a bounded number of API requests and reschedules itself. Steps:
 *
 *   services -> connections -> channels -> gds -> organizations -> codes
 *            -> archived -> translate -> cleanup
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Sync {

	public const STATE_OPTION     = 'ptv_sync_state';
	public const LAST_SYNC_OPTION = 'ptv_last_sync';
	public const FAILING_OPTION   = 'ptv_sync_failing';
	public const CRON_SCHEDULED   = 'ptv_sync_scheduled';
	public const CRON_FULL        = 'ptv_sync_full_scheduled';
	public const CRON_TICK        = 'ptv_sync_tick';

	/**
	 * Option that marks a worker inside work(), and start() or cancel() while
	 * they change the run. Only the lock holder writes the state option.
	 */
	public const LOCK_OPTION  = 'ptv_sync_lock';
	public const LOCK_TIMEOUT = 10 * MINUTE_IN_SECONDS;

	/** Run id whose cancellation was requested while a worker held the lock. The worker acts on it. */
	public const CANCEL_OPTION = 'ptv_sync_cancel';

	public const REQUESTS_PER_TICK = 25;
	public const TICK_DELAY        = 5;

	/**
	 * Seconds one work() batch may keep starting steps: a cron tick, or one
	 * round of a synchronous run. The request in flight at the limit still
	 * finishes (API timeout 30 s), so a batch ends well inside LOCK_TIMEOUT
	 * and the state is saved and the next tick scheduled before PHP or the
	 * web server gives up on the request.
	 */
	public const BATCH_TIME_LIMIT = 60;

	/** Slack subtracted from the last successful run start for incremental fetches. */
	public const SINCE_SLACK = HOUR_IN_SECONDS;

	/**
	 * Paged searches read PTV as it was this long before the run started. PTV
	 * rejects a snapshot time less than 60 seconds old; the rest is room for a
	 * server clock that runs ahead. Must stay below SINCE_SLACK, so the next
	 * incremental run also fetches what was published after the snapshot.
	 */
	public const SNAPSHOT_MARGIN = 2 * MINUTE_IN_SECONDS;

	/**
	 * How far back an incremental run looks for changed connections by time.
	 * That search covers the whole country (about 340 published and 200
	 * archived connections a day in December 2026), so past a day it costs
	 * more requests than asking by service, and the run asks by service.
	 */
	public const CONNECTION_WINDOW = DAY_IN_SECONDS;

	/** Seconds to wait before retrying a failed API call. Tests set this to 0. */
	public static int $retry_delay = 2;

	/** Returns a Ptv_Api_Client. Tests inject a fake. */
	public static ?Closure $client_factory = null;

	/** Returns a Ptv_Translator for a budget. Tests inject a fake. */
	public static ?Closure $translator_factory = null;

	/** Returns the current Unix time for deadlines. Tests inject a clock they can move. */
	public static ?Closure $clock = null;

	private static function now(): int {
		return self::$clock ? (int) ( self::$clock )() : time();
	}

	private static function make_client(): Ptv_Api_Client {
		return self::$client_factory ? ( self::$client_factory )() : new Ptv_Api_Client();
	}

	private static function make_translator( ?int $budget ): Ptv_Translator {
		return self::$translator_factory ? ( self::$translator_factory )( $budget ) : new Ptv_Translator( $budget );
	}

	public static function register_hooks(): void {
		add_action( self::CRON_SCHEDULED, array( self::class, 'start_from_cron' ) );
		add_action( self::CRON_FULL, array( self::class, 'start_full_from_cron' ) );
		add_action( self::CRON_TICK, array( self::class, 'tick' ) );
		if ( ! wp_next_scheduled( self::CRON_FULL ) || ! wp_next_scheduled( self::CRON_SCHEDULED ) ) {
			self::activate();
		}
	}

	public static function activate(): void {
		if ( ! wp_next_scheduled( self::CRON_SCHEDULED ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::CRON_SCHEDULED );
		}
		if ( ! wp_next_scheduled( self::CRON_FULL ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'weekly', self::CRON_FULL );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_SCHEDULED );
		wp_clear_scheduled_hook( self::CRON_FULL );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/* ---------------------------------------------------------------- state */

	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	private static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/** The state as stored now, past this request's option cache: another process may have changed it. */
	private static function fresh_state(): array {
		$state = self::fresh_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	private static function fresh_option( string $name, mixed $default_value = false ): mixed {
		self::forget_option( $name );
		return get_option( $name, $default_value );
	}

	/** Drop this request's cached view of an option, so the next read goes to the database. */
	private static function forget_option( string $name ): void {
		wp_cache_delete( $name, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
			unset( $notoptions[ $name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	public static function is_running(): bool {
		return ( self::state()['status'] ?? '' ) === 'running';
	}

	public static function last_sync(): array {
		$last = get_option( self::LAST_SYNC_OPTION, array() );
		return is_array( $last ) ? $last : array();
	}

	public static function is_failing(): bool {
		return (bool) get_option( self::FAILING_OPTION, false );
	}

	/**
	 * Cancel the running run. When a worker is inside work() the state is
	 * its to write, so the cancellation is left as a request it acts on
	 * before its next step and before saving.
	 *
	 * @return bool True when no worker is active and the run is no longer
	 *              running; false when the active worker will stop it.
	 */
	public static function cancel(): bool {
		wp_clear_scheduled_hook( self::CRON_TICK );
		$lock = self::acquire_lock();
		if ( $lock === null ) {
			$state = self::fresh_state();
			if ( ( $state['status'] ?? '' ) === 'running' ) {
				update_option( self::CANCEL_OPTION, (string) ( $state['run'] ?? '' ), false );
			}
			return false;
		}
		try {
			$state = self::fresh_state();
			if ( ( $state['status'] ?? '' ) === 'running' ) {
				self::mark_cancelled( $state );
				self::save_state( $state );
			}
			delete_option( self::CANCEL_OPTION );
		} finally {
			self::release_lock( $lock );
		}
		return true;
	}

	private static function mark_cancelled( array &$state ): void {
		$state['status']     = 'cancelled';
		$state['updated_at'] = time();
		self::log( $state, 'Sync cancelled by user.' );
		delete_option( self::CANCEL_OPTION );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	private static function log( array &$state, string $message ): void {
		$state['log'][] = wp_date( 'Y-m-d H:i:s' ) . ' ' . $message;
		if ( count( $state['log'] ) > 200 ) {
			$state['log'] = array_slice( $state['log'], -200 );
		}
		Ptv_Logger::log(
			$message,
			array(
				'run'  => $state['run'] ?? '-',
				'mode' => $state['mode'] ?? '-',
			)
		);
	}

	/* ---------------------------------------------------------------- entry */

	public static function start_from_cron(): void {
		if ( Ptv_Settings::get( 'sync_enabled' ) ) {
			self::start( Ptv_Sync_Mode::Incremental );
		}
	}

	public static function start_full_from_cron(): void {
		if ( Ptv_Settings::get( 'sync_enabled' ) ) {
			self::start( Ptv_Sync_Mode::Full );
		}
	}

	/**
	 * Begin a run. Incremental falls back to full when no full run has
	 * succeeded yet. Returns false when a run is already in progress.
	 */
	/**
	 * @param bool $schedule Schedule a cron tick to do the work. Callers that run
	 *                       the sync themselves (CLI, admin button) pass false so
	 *                       cron does not become a second worker on the same run.
	 */
	public static function start( Ptv_Sync_Mode $mode = Ptv_Sync_Mode::Full, bool $schedule = true ): bool {
		// A worker inside work() owns the current run: no new run replaces it under its feet.
		$lock = self::acquire_lock();
		if ( $lock === null ) {
			return false;
		}
		try {
			$started = self::start_locked( $mode );
		} finally {
			self::release_lock( $lock );
		}
		if ( $started && $schedule ) {
			self::schedule_tick();
		}
		return $started;
	}

	private static function start_locked( Ptv_Sync_Mode $mode ): bool {
		$current = self::fresh_state();
		if ( ( $current['status'] ?? '' ) === 'running' && ( time() - (int) ( $current['updated_at'] ?? 0 ) ) < 2 * HOUR_IN_SECONDS ) {
			return false;
		}
		if ( ! Ptv_Settings::is_configured() ) {
			$state           = $current;
			$state['status'] = 'error';
			self::log( $state, 'Sync not started: API key or organization is missing.' );
			self::save_state( $state );
			return false;
		}

		$last = self::last_sync();
		if ( $mode === Ptv_Sync_Mode::Incremental && empty( $last['full_started_at'] ) ) {
			$mode = Ptv_Sync_Mode::Full;
		}
		$since = '';
		if ( $mode === Ptv_Sync_Mode::Incremental ) {
			$since = gmdate( 'Y-m-d\TH:i:s\Z', (int) $last['started_at'] - self::SINCE_SLACK );
		}

		$started_at = time();
		$snapshot   = gmdate( 'Y-m-d\TH:i:s\Z', $started_at - self::SNAPSHOT_MARGIN );

		$state = array(
			'status'           => 'running',
			'mode'             => $mode->value,
			'since'            => $since,
			'snapshot'         => $snapshot,
			'run'              => wp_date( 'YmdHis' ) . '-' . wp_generate_password( 6, false ),
			'step'             => Ptv_Sync_Step::Services->value,
			'started_at'       => $started_at,
			'updated_at'       => $started_at,
			'finished_at'      => 0,
			'page'             => 1,
			'query_index'      => 0,
			'chunk_index'      => 0,
			'org_index'        => 0,
			'gd_phase'         => 0,
			'org_phase'        => 0,
			'org_ids'          => array(), // content id => true|'done'|'failed'
			'code_lists'       => null, // code lists still to fetch in this run, null until the codes step decides
			'code_names'       => array(), // code => name of the list being fetched, from the pages read so far
			'archive_index'    => 0,
			'service_ids'      => array(), // content id => post id (all local services after the services step)
			'changed_services' => array(),
			'gd_ids'           => array(), // content id => true|'done'|'failed'
			'channel_ids'      => array(),
			'conn_phase'       => 0, // 0 by service, 1 archived, 2 published since the last run, 3 store
			'connections'      => array(), // service id => channel id => connection, the whole truth for that service
			'conn_changed'     => array(), // the same shape, published since the last run
			'conn_removed'     => array(), // service id => channel id => true, archived since the last run
			'fetched_channels' => array(),
			'translate_queue'  => array(), // [post_type, post_id] pairs
			'translate_index'  => 0,
			'requests'         => 0,
			'mt_requests'      => 0,
			'mt_chars'         => 0,
			'counts'           => array(
				'services'      => 0,
				'connections'   => 0,
				'channels'      => 0,
				'gds'           => 0,
				'organizations' => 0,
				'codes'         => 0,
				'deleted'       => 0,
				'translated'    => 0,
			),
			'errors'           => 0,
			'log'              => array(),
		);
		self::log( $state, sprintf( '%s sync started (run %s, %s%s, snapshot %s).', ucfirst( $mode->value ), $state['run'], Ptv_Settings::base_url(), $since ? ', since ' . $since : '', $snapshot ) );
		delete_option( self::CANCEL_OPTION );
		self::save_state( $state );
		return true;
	}

	private static function schedule_tick(): void {
		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + self::TICK_DELAY, self::CRON_TICK );
		}
	}

	public static function tick(): void {
		if ( ! self::is_running() ) {
			return;
		}
		self::work( self::REQUESTS_PER_TICK, PHP_INT_MAX ); // false when another worker holds the lock: retry later
		if ( self::is_running() ) {
			self::schedule_tick();
		}
	}

	/**
	 * Run synchronously until done or until the time budget is spent. The
	 * budget is checked before every step, so the request in flight is the
	 * only one that can run past it.
	 */
	public static function run_to_completion( int $time_budget = 0, ?callable $progress = null ): array {
		$deadline = $time_budget > 0 ? self::now() + $time_budget : PHP_INT_MAX;
		$run      = (string) ( self::fresh_state()['run'] ?? '' );
		while ( self::is_running() && (string) ( self::state()['run'] ?? '' ) === $run && self::now() < $deadline ) {
			if ( ! self::work( 50, $deadline ) ) {
				break; // another worker owns the run; let cron continue it
			}
			if ( $progress ) {
				$progress( self::state() );
			}
		}
		if ( self::is_running() ) {
			self::schedule_tick();
		}
		return self::state();
	}

	/* ---------------------------------------------------------------- work */

	/**
	 * Do a bounded amount of work under the run lock.
	 *
	 * @return bool False when another worker holds the lock and nothing was done.
	 */
	private static function work( int $max_requests, int $deadline ): bool {
		$lock = self::acquire_lock();
		if ( $lock === null ) {
			return false;
		}
		try {
			self::work_locked( $max_requests, min( $deadline, self::now() + self::BATCH_TIME_LIMIT ) );
		} finally {
			self::release_lock( $lock );
		}
		return true;
	}

	/**
	 * INSERT IGNORE creates the lock row in one statement, so only one process
	 * can get it. add_option() is not enough: it trusts this request's option
	 * cache and then runs INSERT ... ON DUPLICATE KEY UPDATE, which overwrites
	 * a lock another process created. A lock older than LOCK_TIMEOUT belongs
	 * to a worker that died and is taken over with a compare-and-swap UPDATE,
	 * so of several processes that saw the same stale lock only one gets it.
	 *
	 * @return int|null The lock value (its creation time), needed to release it; null when held.
	 */
	private static function acquire_lock(): ?int {
		$now = time();
		if ( self::insert_lock( $now ) ) {
			return $now;
		}
		$held = (string) self::fresh_option( self::LOCK_OPTION, '' );
		if ( $held === '' || ( $now - (int) $held ) < self::LOCK_TIMEOUT ) {
			return null; // held, or released just now: try again later
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-swap on the lock row, the option cache would hide other processes
		$taken = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				(string) $now,
				self::LOCK_OPTION,
				$held
			)
		);
		self::forget_option( self::LOCK_OPTION );
		return $taken === 1 ? $now : null;
	}

	private static function insert_lock( int $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only INSERT IGNORE creates the lock atomically
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
				self::LOCK_OPTION,
				(string) $value
			)
		);
		self::forget_option( self::LOCK_OPTION );
		return $inserted === 1;
	}

	/** Release only our own lock: a stale one may have been taken over by another process meanwhile. */
	private static function release_lock( int $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, (string) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic release of our own lock
		self::forget_option( self::LOCK_OPTION );
	}

	/**
	 * Whether the worker must stop before its next step. A cancel request for
	 * this run marks the state cancelled (the worker still saves it). A run
	 * that is no longer the stored running run (replaced after this worker's
	 * lock was taken over as stale) sets $lost: nothing may be saved over it.
	 */
	private static function interrupted( array &$state, bool &$lost ): bool {
		$run = (string) ( $state['run'] ?? '' );
		if ( self::run_lost( $run ) ) {
			$lost = true;
			Ptv_Logger::log( 'Worker stopped: the run was cancelled or replaced by another process.', array( 'run' => $run ?: '-' ) );
			return true;
		}
		if ( self::cancel_requested( $run ) ) {
			self::mark_cancelled( $state );
			return true;
		}
		return false;
	}

	/** Whether the stored state is no longer this run, running. */
	private static function run_lost( string $run ): bool {
		$stored = self::fresh_state();
		return ( $stored['run'] ?? '' ) !== $run || ( $stored['status'] ?? '' ) !== 'running';
	}

	private static function cancel_requested( string $run ): bool {
		return (string) self::fresh_option( self::CANCEL_OPTION, '' ) === $run;
	}

	/**
	 * The translator's check before each DeepL request: one entity can make a
	 * request per connection and language, so the batch limits and a cancel
	 * or takeover are checked inside it too. Sets $stop for the worker loop.
	 */
	private static function translation_stop_check( bool &$stop, Ptv_Api_Client $client, Ptv_Translator $translator, int $max_requests, int $deadline, string $run ): Closure {
		return static function () use ( &$stop, $client, $translator, $max_requests, $deadline, $run ): bool {
			$stop = $stop
				|| $client->request_count() + $translator->requests() >= $max_requests
				|| self::now() >= $deadline
				|| self::run_lost( $run )
				|| self::cancel_requested( $run );
			return $stop;
		};
	}

	private static function work_locked( int $max_requests, int $deadline ): void {
		$state = self::fresh_state();
		if ( ( $state['status'] ?? '' ) !== 'running' ) {
			return;
		}
		$lost = false;
		if ( self::interrupted( $state, $lost ) ) {
			if ( ! $lost ) {
				self::save_state( $state );
			}
			return;
		}
		$client     = self::make_client();
		$translator = null;
		$mode       = self::mode( $state );

		$checked = 0; // requests made when the run was last checked for a cancel or a takeover
		$stop    = false; // set by the translator's stop check inside a step
		try {
			while ( ( $state['status'] ?? '' ) === 'running' ) {
				$used = $client->request_count() + ( $translator ? $translator->requests() : 0 );
				if ( $used >= $max_requests || self::now() >= $deadline ) {
					break;
				}
				if ( $used > $checked ) {
					$checked = $used;
					if ( self::interrupted( $state, $lost ) ) {
						break;
					}
				}
				$step = Ptv_Sync_Step::from( (string) $state['step'] );
				if ( $step === Ptv_Sync_Step::Translate && ! $translator ) {
					// The character budget is per run, not per translator instance: each
					// tick gets what is left after the characters already spent this run.
					$remaining  = self::remaining_budget( $state );
					$translator = $remaining === 0 ? null : self::make_translator( $remaining );
					if ( $translator === null ) {
						self::log( $state, 'Translate: budget exhausted for this run.' );
						self::advance( $state, $step->next( $mode ) );
						continue;
					}
					$translator->stop_when( self::translation_stop_check( $stop, $client, $translator, $max_requests, $deadline, (string) $state['run'] ) );
				}
				$done = match ( $step ) {
					Ptv_Sync_Step::Services      => self::step_services( $state, $client ),
					Ptv_Sync_Step::Connections   => self::step_connections( $state, $client ),
					Ptv_Sync_Step::Channels      => self::step_channels( $state, $client ),
					Ptv_Sync_Step::Gds           => self::step_gds( $state, $client ),
					Ptv_Sync_Step::Organizations => self::step_organizations( $state, $client ),
					Ptv_Sync_Step::Codes         => self::step_codes( $state, $client ),
					Ptv_Sync_Step::Archived      => self::step_archived( $state, $client ),
					Ptv_Sync_Step::Translate     => self::step_translate( $state, $translator ),
					Ptv_Sync_Step::Cleanup       => self::step_cleanup( $state ),
					Ptv_Sync_Step::Done          => true,
				};
				if ( $done ) {
					if ( $translator ) {
						$state['mt_chars'] += $translator->take_chars();
					}
					self::advance( $state, $step->next( $mode ) );
				}
				if ( $stop ) {
					break; // a cancel or takeover is acted on below
				}
			}
		} catch ( Throwable $e ) {
			++$state['errors'];
			self::log( $state, 'Fatal: ' . $e->getMessage() );
			self::abort( $state );
		}

		$state['requests']    += $client->request_count();
		$state['mt_chars']    += $translator ? $translator->take_chars() : 0;
		$state['mt_requests'] += $translator ? $translator->take_requests() : 0;
		$state['updated_at']   = time();
		// A cancel may have arrived during the last step; the run may also have been replaced.
		if ( ! $lost && ( $state['status'] ?? '' ) === 'running' ) {
			self::interrupted( $state, $lost );
		} elseif ( ! $lost ) {
			$lost = self::run_lost( (string) ( $state['run'] ?? '' ) );
		}
		if ( ! $lost ) {
			self::save_state( $state );
		}
	}

	/**
	 * Characters this run may still send: null = unlimited, 0 = nothing left.
	 */
	private static function remaining_budget( array $state ): ?int {
		$budget = (int) Ptv_Settings::get( 'translation_char_budget' );
		if ( $budget <= 0 ) {
			return null;
		}
		return max( 0, $budget - (int) ( $state['mt_chars'] ?? 0 ) );
	}

	private static function mode( array $state ): Ptv_Sync_Mode {
		return Ptv_Sync_Mode::from( (string) ( $state['mode'] ?? Ptv_Sync_Mode::Full->value ) );
	}

	/** Move the run to its next step, finishing it when nothing is left. */
	private static function advance( array &$state, Ptv_Sync_Step $next ): void {
		$state['step'] = $next->value;
		if ( $next === Ptv_Sync_Step::Done ) {
			self::finish( $state );
		}
	}

	private static function finish( array &$state ): void {
		$state['status']      = 'finished';
		$state['finished_at'] = time();
		$c                    = $state['counts'];
		self::log(
			$state,
			sprintf(
				'%s sync finished: %d services, %d connections, %d channels, %d general descriptions, %d organisations, %d deleted, %d translated (%d chars, %d DeepL requests), %d errors.',
				ucfirst( $state['mode'] ),
				$c['services'],
				$c['connections'],
				$c['channels'],
				$c['gds'],
				$c['organizations'] ?? 0,
				$c['deleted'],
				$c['translated'],
				$state['mt_chars'],
				$state['mt_requests'],
				$state['errors']
			)
		);
		if ( $state['mt_chars'] > 0 ) {
			Ptv_Translator::forget_usage();
		}
		$state['connections']      = array();
		$state['fetched_channels'] = array();
		$state['translate_queue']  = array();

		$last                = self::last_sync();
		$last['run']         = $state['run'];
		$last['mode']        = $state['mode'];
		$last['started_at']  = $state['started_at'];
		$last['finished_at'] = $state['finished_at'];
		$last['counts']      = $c;
		if ( self::mode( $state ) === Ptv_Sync_Mode::Full ) {
			$last['full_started_at'] = $state['started_at'];
		}
		update_option( self::LAST_SYNC_OPTION, $last, false );

		if ( self::is_failing() ) {
			delete_option( self::FAILING_OPTION );
			self::notify( 'recovered', $state );
		}
		do_action( 'ptv_sync_finished', $state );
	}

	private static function abort( array &$state ): void {
		$state['status'] = 'error';
		self::log( $state, 'Sync aborted. Existing local data was kept.' );
		wp_clear_scheduled_hook( self::CRON_TICK );
		update_option( self::FAILING_OPTION, time(), false );
		self::notify( 'failed', $state );
	}

	/**
	 * Record an API error. A few transient errors are retried, then the run
	 * is aborted so stale data is never deleted on a partial sync.
	 */
	private static function fail( array &$state, string $what, WP_Error $error ): bool {
		++$state['errors'];
		self::log( $state, sprintf( 'Error (%s): %s', $what, $error->get_error_message() ) );
		$status = (int) ( $error->get_error_data()['status'] ?? 0 );
		if ( $state['errors'] >= 5 || in_array( $status, array( 401, 403 ), true ) ) {
			self::abort( $state );
			return true;
		}
		if ( self::$retry_delay > 0 ) {
			sleep( self::$retry_delay );
		}
		return false;
	}

	/* ---------------------------------------------------------------- notifications */

	private static function notify( string $kind, array $state ): void {
		$to = Ptv_Settings::notify_email();
		if ( ! is_email( $to ) ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url  = admin_url( 'admin.php?page=circleone-ptv' );
		$last = self::last_sync();
		$log  = implode( "\n", array_slice( (array) ( $state['log'] ?? array() ), -15 ) );
		if ( $kind === 'failed' ) {
			$subject = sprintf( '[%s] PTV-synkronointi epäonnistui', $site );
			$body    = sprintf(
				"PTV-synkronointi epäonnistui sivustolla %s.\n\nYmpäristö: %s\nViimeisin onnistunut synkronointi: %s\n\nSivusto näyttää edelleen viimeksi onnistuneesti haettua sisältöä.\n\nLoki:\n%s\n\nAsetukset: %s\n",
				$site,
				Ptv_Settings::base_url(),
				! empty( $last['finished_at'] ) ? wp_date( 'j.n.Y H:i', (int) $last['finished_at'] ) : 'ei koskaan',
				$log,
				$url
			);
		} else {
			$subject = sprintf( '[%s] PTV-synkronointi toimii taas', $site );
			$body    = sprintf( "PTV-synkronointi onnistui jälleen sivustolla %s.\n\nLoki:\n%s\n\nAsetukset: %s\n", $site, $log, $url );
		}
		$sent = wp_mail( $to, $subject, $body );
		Ptv_Logger::log(
			'Notification ' . $kind . ' ' . ( $sent ? 'sent' : 'FAILED' ),
			array(
				'to'  => $to,
				'run' => $state['run'] ?? '-',
			)
		);
	}

	/* ---------------------------------------------------------------- steps */

	/**
	 * The snapshot time of the run as a query arg for a paged search. Archive
	 * searches and single fetches do not take it. Empty for a run that started
	 * before the plugin knew about snapshots.
	 */
	private static function snapshot_query( array $state ): array {
		$snapshot = (string) ( $state['snapshot'] ?? '' );
		return $snapshot !== '' ? array( 'snapshotAtTimestamp' => $snapshot ) : array();
	}

	/** @return array[] Query arg arrays for service/search. */
	private static function service_queries( string $since ): array {
		$queries = array();
		$orgs    = Ptv_Settings::organization_ids();
		if ( $orgs ) {
			$queries[] = array( 'organizationContentIds' => $orgs );
		}
		$collection = Ptv_Settings::service_collection_id();
		if ( $collection !== '' ) {
			$queries[] = array( 'serviceCollectionContentId' => $collection );
		}
		if ( $since !== '' ) {
			foreach ( $queries as &$q ) {
				$q['publishedAtOrAfter'] = $since;
			}
		}
		return $queries;
	}

	private static function step_services( array &$state, Ptv_Api_Client $client ): bool {
		$queries = self::service_queries( $state['since'] );
		if ( ! isset( $queries[ $state['query_index'] ] ) ) {
			if ( self::mode( $state ) === Ptv_Sync_Mode::Incremental ) {
				// Connections and translations cover every local service, not only changed ones.
				foreach ( Ptv_Store::all_ids( Ptv_Store::CPT_SERVICE ) as $post_id ) {
					$cid = (string) get_post_meta( $post_id, Ptv_Store::META_CONTENT_ID, true );
					if ( $cid !== '' ) {
						$state['service_ids'][ $cid ] = $post_id;
					}
				}
			}
			self::log( $state, sprintf( 'Services: %d %s.', count( $state['changed_services'] ), self::mode( $state ) === Ptv_Sync_Mode::Incremental ? 'changed' : 'found' ) );
			$state['page']        = 1;
			$state['chunk_index'] = 0;
			return true;
		}

		$result = $client->search_services( $queries[ $state['query_index'] ] + self::snapshot_query( $state ), (int) $state['page'] );
		if ( is_wp_error( $result ) ) {
			return self::fail( $state, 'service/search', $result );
		}

		foreach ( (array) ( $result['items'] ?? array() ) as $service ) {
			if ( ! is_array( $service ) || empty( $service['contentId'] ) ) {
				continue;
			}
			$id = (string) $service['contentId'];
			if ( isset( $state['changed_services'][ $id ] ) ) {
				continue;
			}
			$post_id = Ptv_Store::upsert( Ptv_Store::CPT_SERVICE, $service, $state['run'] );
			if ( $post_id ) {
				$state['service_ids'][ $id ]      = $post_id;
				$state['changed_services'][ $id ] = $post_id;
				++$state['counts']['services'];
				if ( ! empty( $service['generalDescriptionContentId'] ) ) {
					$state['gd_ids'][ (string) $service['generalDescriptionContentId'] ] = true;
				}
			}
		}

		if ( (int) $state['page'] >= (int) ( $result['totalPages'] ?? 1 ) || empty( $result['items'] ) ) {
			++$state['query_index'];
			$state['page'] = 1;
		} else {
			++$state['page'];
		}
		return false;
	}

	/**
	 * Full runs fetch the connections of every service. Incremental runs fetch
	 * them in full only for the services that changed in this run, whose
	 * connections may be older than the last run, and bring the rest of the
	 * local copy up to date from what was archived and published since then.
	 * An incremental run that looks back further than CONNECTION_WINDOW asks
	 * by service like a full run.
	 */
	private static function step_connections( array &$state, Ptv_Api_Client $client ): bool {
		$incremental = self::connections_by_time( $state );
		$phase       = (int) ( $state['conn_phase'] ?? 0 );

		if ( $phase < 1 ) {
			$ids = array_keys( $incremental ? $state['changed_services'] : $state['service_ids'] );
			if ( ! self::fetch_connections_of( $state, $client, $ids ) ) {
				return false;
			}
			$state['conn_phase'] = $incremental ? 1 : 3;
			$state['page']       = 1;
			return false;
		}
		if ( $phase === 1 ) {
			if ( self::fetch_archived_connections( $state, $client ) ) {
				$state['conn_phase'] = 2;
				$state['page']       = 1;
			}
			return false;
		}
		if ( $phase === 2 ) {
			if ( self::fetch_changed_connections( $state, $client ) ) {
				$state['conn_phase'] = 3;
				$state['page']       = 1;
			}
			return false;
		}

		$removed = $incremental ? self::store_incremental_connections( $state ) : self::store_full_connections( $state );
		self::log(
			$state,
			$incremental
				? sprintf( 'Connections: %d changed, %d removed, %d distinct channels.', $state['counts']['connections'], $removed, count( $state['channel_ids'] ) )
				: sprintf( 'Connections: %d found, %d distinct channels.', $state['counts']['connections'], count( $state['channel_ids'] ) )
		);
		$state['page']      = 1;
		$state['org_index'] = 0;
		return true;
	}

	private static function connections_by_time( array $state ): bool {
		if ( self::mode( $state ) !== Ptv_Sync_Mode::Incremental ) {
			return false;
		}
		$since = strtotime( (string) ( $state['since'] ?? '' ) );
		return $since !== false && (int) $state['started_at'] - $since <= self::CONNECTION_WINDOW;
	}

	/**
	 * One request of the search by service ids. Results go to the state as the
	 * whole truth about those services.
	 *
	 * @param string[] $ids Service content ids.
	 * @return bool True when there is nothing left to ask.
	 */
	private static function fetch_connections_of( array &$state, Ptv_Api_Client $client, array $ids ): bool {
		$chunks = array_chunk( $ids, Ptv_Api_Client::ID_CHUNK );
		if ( ! isset( $chunks[ $state['chunk_index'] ] ) ) {
			return true;
		}

		$result = $client->search_connections( $chunks[ $state['chunk_index'] ], (int) $state['page'], self::snapshot_query( $state ) );
		if ( is_wp_error( $result ) ) {
			self::fail( $state, 'connection/search', $result );
			return false;
		}

		foreach ( (array) ( $result['items'] ?? array() ) as $connection ) {
			$pair = self::connection_pair( $connection );
			if ( $pair ) {
				$state['connections'][ $pair[0] ][ $pair[1] ] = $connection;
				++$state['counts']['connections'];
			}
		}

		if ( self::last_page( $result, $state ) ) {
			++$state['chunk_index'];
			$state['page'] = 1;
		} else {
			++$state['page'];
		}
		return false;
	}

	/** One page of the connections archived since the last run, kept when their service is local and not fetched in full. */
	private static function fetch_archived_connections( array &$state, Ptv_Api_Client $client ): bool {
		$result = $client->archived_connections( (string) $state['since'], (int) $state['page'] );
		if ( is_wp_error( $result ) ) {
			self::fail( $state, 'connection/archived', $result );
			return false;
		}
		foreach ( (array) ( $result['items'] ?? array() ) as $item ) {
			$pair = self::connection_pair( $item );
			if ( $pair && self::merges_connections( $state, $pair[0] ) ) {
				$state['conn_removed'][ $pair[0] ][ $pair[1] ] = true;
			}
		}
		if ( self::last_page( $result, $state ) ) {
			return true;
		}
		++$state['page'];
		return false;
	}

	/** One page of the connections published since the last run, kept when their service is local and not fetched in full. */
	private static function fetch_changed_connections( array &$state, Ptv_Api_Client $client ): bool {
		$result = $client->search_connections_since( (string) $state['since'], (int) $state['page'], self::snapshot_query( $state ) );
		if ( is_wp_error( $result ) ) {
			self::fail( $state, 'connection/search', $result );
			return false;
		}
		foreach ( (array) ( $result['items'] ?? array() ) as $connection ) {
			$pair = self::connection_pair( $connection );
			if ( $pair && self::merges_connections( $state, $pair[0] ) ) {
				if ( ! isset( $state['conn_changed'][ $pair[0] ][ $pair[1] ] ) ) {
					++$state['counts']['connections'];
				}
				$state['conn_changed'][ $pair[0] ][ $pair[1] ] = $connection;
			}
		}
		if ( self::last_page( $result, $state ) ) {
			return true;
		}
		++$state['page'];
		return false;
	}

	/** @return array{0: string, 1: string}|null Service and channel content id of a connection or an archived pair. */
	private static function connection_pair( mixed $connection ): ?array {
		if ( ! is_array( $connection ) || empty( $connection['serviceContentId'] ) || empty( $connection['serviceChannelContentId'] ) ) {
			return null;
		}
		return array( (string) $connection['serviceContentId'], (string) $connection['serviceChannelContentId'] );
	}

	/** Whether a service's stored connections are updated piece by piece in this run: it is local and was not fetched in full. */
	private static function merges_connections( array $state, string $service_id ): bool {
		return isset( $state['service_ids'][ $service_id ] ) && ! isset( $state['changed_services'][ $service_id ] );
	}

	private static function last_page( array $result, array $state ): bool {
		return (int) $state['page'] >= (int) ( $result['totalPages'] ?? 1 ) || empty( $result['items'] );
	}

	/** Full run: what the API returned replaces the connections of every service. */
	private static function store_full_connections( array &$state ): int {
		foreach ( $state['service_ids'] as $service_id => $post_id ) {
			$connections = $state['connections'][ $service_id ] ?? array();
			Ptv_Store::set_connections( (int) $post_id, $connections );
			foreach ( array_keys( $connections ) as $channel_id ) {
				$state['channel_ids'][ (string) $channel_id ] = true;
			}
		}
		return 0;
	}

	/**
	 * Incremental run: a service that changed gets the full answer, any other
	 * service keeps its stored connections minus the archived ones plus the
	 * published ones. Published wins over archived: the search returns only
	 * connections that exist, so a pair in both lists was published again.
	 *
	 * @return int Connections removed from the local copy.
	 */
	private static function store_incremental_connections( array &$state ): int {
		$removed = 0;
		foreach ( $state['service_ids'] as $service_id => $post_id ) {
			if ( isset( $state['changed_services'][ $service_id ] ) ) {
				$connections = $state['connections'][ $service_id ] ?? array();
				Ptv_Store::set_connections( (int) $post_id, $connections );
			} else {
				$connections = array();
				foreach ( Ptv_Store::get_connections( (int) $post_id ) as $connection ) {
					$pair = self::connection_pair( $connection );
					if ( $pair ) {
						$connections[ $pair[1] ] = $connection;
					}
				}
				$changed = $state['conn_changed'][ $service_id ] ?? array();
				$gone    = array_diff_key( array_intersect_key( $state['conn_removed'][ $service_id ] ?? array(), $connections ), $changed );
				if ( $gone || $changed ) {
					$connections = array_replace( array_diff_key( $connections, $gone ), $changed );
					Ptv_Store::set_connections( (int) $post_id, $connections );
					$removed += count( $gone );
				}
			}
			// Every connected channel, also of services nothing happened to: the channels step updates the changed ones.
			foreach ( array_keys( $connections ) as $channel_id ) {
				$state['channel_ids'][ (string) $channel_id ] = true;
			}
		}
		$state['conn_changed'] = array();
		$state['conn_removed'] = array();
		return $removed;
	}

	private static function step_channels( array &$state, Ptv_Api_Client $client ): bool {
		$orgs = Ptv_Settings::organization_ids();

		// Phase 1: own organizations' channels in bulk (changed ones only in incremental mode).
		if ( $orgs && $state['org_index'] < 1 ) {
			$query = array( 'organizationContentIds' => $orgs ) + self::snapshot_query( $state );
			if ( $state['since'] !== '' ) {
				$query['publishedAtOrAfter'] = $state['since'];
			}
			$result = $client->search_channels( $query, (int) $state['page'] );
			if ( is_wp_error( $result ) ) {
				return self::fail( $state, 'service-channel/search', $result );
			}
			foreach ( (array) ( $result['items'] ?? array() ) as $channel ) {
				if ( is_array( $channel ) && ! empty( $channel['contentId'] ) && isset( $state['channel_ids'][ $channel['contentId'] ] ) ) {
					self::store_channel( $state, $channel );
				}
			}
			if ( (int) $state['page'] >= (int) ( $result['totalPages'] ?? 1 ) || empty( $result['items'] ) ) {
				$state['org_index'] = 1;
				$state['page']      = 1;
			} else {
				++$state['page'];
			}
			return false;
		}

		// Phase 2: remaining referenced channels one by one. In incremental mode
		// a channel that already exists locally is only touched, not refetched.
		$missing = array_diff_key( $state['channel_ids'], $state['fetched_channels'] );
		if ( ! $missing ) {
			self::log( $state, sprintf( 'Channels: %d stored.', $state['counts']['channels'] ) );
			return true;
		}
		$channel_id = (string) array_key_first( $missing );
		if ( self::mode( $state ) === Ptv_Sync_Mode::Incremental ) {
			$post_id = Ptv_Store::find_post_id( Ptv_Store::CPT_CHANNEL, $channel_id );
			if ( $post_id ) {
				Ptv_Store::touch( $post_id, $state['run'] );
				$state['fetched_channels'][ $channel_id ] = true;
				return false;
			}
		}
		$result = $client->get_channel( $channel_id );
		if ( is_wp_error( $result ) ) {
			$state['fetched_channels'][ $channel_id ] = false;
			if ( $result->get_error_code() === 'ptv_not_found' ) {
				self::log( $state, 'Channel not found (skipped): ' . $channel_id );
				return false;
			}
			// Transient error: keep the local copy, so cleanup does not treat it as stale.
			self::keep_existing( Ptv_Store::CPT_CHANNEL, $channel_id, $state['run'] );
			return self::fail( $state, 'service-channel/' . $channel_id, $result );
		}
		self::store_channel( $state, $result );
		return false;
	}

	/** Mark an existing local post as seen by this run so a full sync's cleanup keeps it. */
	private static function keep_existing( string $post_type, string $content_id, string $run ): void {
		$post_id = Ptv_Store::find_post_id( $post_type, $content_id );
		if ( $post_id ) {
			Ptv_Store::touch( $post_id, $run );
		}
	}

	private static function store_channel( array &$state, array $channel ): void {
		$id = (string) $channel['contentId'];
		if ( ! empty( $state['fetched_channels'][ $id ] ) ) {
			return;
		}
		$post_id = Ptv_Store::upsert( Ptv_Store::CPT_CHANNEL, $channel, $state['run'] );
		if ( $post_id ) {
			$state['fetched_channels'][ $id ] = true;
			++$state['counts']['channels'];
		}
	}

	private static function step_gds( array &$state, Ptv_Api_Client $client ): bool {
		if ( self::mode( $state ) === Ptv_Sync_Mode::Incremental && $state['gd_phase'] < 1 ) {
			// Changed general descriptions that we hold locally.
			$result = $client->get(
				'general-description/search',
				self::snapshot_query( $state ) + array(
					'publishedAtOrAfter' => $state['since'],
					'page'               => $state['page'],
					'pageSize'           => Ptv_Api_Client::PAGE_SIZE,
				)
			);
			if ( is_wp_error( $result ) ) {
				return self::fail( $state, 'general-description/search', $result );
			}
			foreach ( (array) ( $result['items'] ?? array() ) as $gd ) {
				if ( is_array( $gd ) && ! empty( $gd['contentId'] ) && Ptv_Store::find_post_id( Ptv_Store::CPT_GD, (string) $gd['contentId'] ) ) {
					Ptv_Store::upsert( Ptv_Store::CPT_GD, $gd, $state['run'] );
					$state['gd_ids'][ (string) $gd['contentId'] ] = 'done';
					++$state['counts']['gds'];
				}
			}
			if ( (int) $state['page'] >= (int) ( $result['totalPages'] ?? 1 ) || empty( $result['items'] ) ) {
				$state['gd_phase'] = 1;
				$state['page']     = 1;
			} else {
				++$state['page'];
			}
			return false;
		}

		$pending = array_filter( $state['gd_ids'], static fn( $v ) => $v === true );
		if ( ! $pending ) {
			self::log( $state, sprintf( 'General descriptions: %d stored.', $state['counts']['gds'] ) );
			return true;
		}
		$gd_id = (string) array_key_first( $pending );
		if ( self::mode( $state ) === Ptv_Sync_Mode::Incremental ) {
			$post_id = Ptv_Store::find_post_id( Ptv_Store::CPT_GD, $gd_id );
			if ( $post_id ) {
				Ptv_Store::touch( $post_id, $state['run'] );
				$state['gd_ids'][ $gd_id ] = 'done';
				return false;
			}
		}
		$result = $client->get_general_description( $gd_id );
		if ( is_wp_error( $result ) ) {
			$state['gd_ids'][ $gd_id ] = 'failed';
			if ( $result->get_error_code() === 'ptv_not_found' ) {
				self::log( $state, 'General description not found (skipped): ' . $gd_id );
				return false;
			}
			self::keep_existing( Ptv_Store::CPT_GD, $gd_id, $state['run'] );
			return self::fail( $state, 'general-description/' . $gd_id, $result );
		}
		if ( Ptv_Store::upsert( Ptv_Store::CPT_GD, $result, $state['run'] ) ) {
			++$state['counts']['gds'];
		}
		$state['gd_ids'][ $gd_id ] = 'done';
		return false;
	}

	/**
	 * Organisation names for the renderer: the responsible organisation, other
	 * responsible organisations and producer organisations of every local
	 * service, stored in the code lists. Full runs refresh every name,
	 * incremental runs fetch only unknown ones. A failed fetch keeps the old
	 * name and never aborts the run: names are decoration, not content.
	 */
	private static function step_organizations( array &$state, Ptv_Api_Client $client ): bool {
		if ( $state['org_phase'] < 1 ) {
			foreach ( $state['service_ids'] as $post_id ) {
				$service = Ptv_Store::get_data( (int) $post_id );
				foreach ( $service ? self::organization_ids_of( $service ) : array() as $org_id ) {
					if ( self::mode( $state ) === Ptv_Sync_Mode::Full || ! Ptv_Codes::known( 'organization', $org_id ) ) {
						$state['org_ids'][ $org_id ] = true;
					}
				}
			}
			$state['org_phase'] = 1;
			return false;
		}

		$pending = array_filter( $state['org_ids'], static fn( $v ) => $v === true );
		if ( ! $pending ) {
			self::log( $state, sprintf( 'Organizations: %d names stored.', $state['counts']['organizations'] ) );
			return true;
		}
		$org_id = (string) array_key_first( $pending );
		$result = $client->get_organization( $org_id );
		if ( is_wp_error( $result ) ) {
			$state['org_ids'][ $org_id ] = 'failed';
			self::log( $state, sprintf( 'Organization %s not fetched (%s), old name kept.', $org_id, $result->get_error_message() ) );
			return false;
		}
		$names = array();
		foreach ( (array) ( $result['languageVersions'] ?? array() ) as $lang => $version ) {
			if ( is_array( $version ) && is_string( $version['name'] ?? null ) && $version['name'] !== '' ) {
				$names[ (string) $lang ] = $version['name'];
			}
		}
		if ( $names ) {
			Ptv_Codes::put( 'organization', $org_id, $names );
			++$state['counts']['organizations'];
		}
		$state['org_ids'][ $org_id ] = 'done';
		return false;
	}

	/** @return string[] Content ids of every organisation the renderer may name for a service. */
	private static function organization_ids_of( array $service ): array {
		$ids = array( (string) ( $service['organizationContentId'] ?? '' ) );
		foreach ( (array) ( $service['otherResponsibleOrganizations'] ?? array() ) as $id ) {
			$ids[] = (string) $id;
		}
		foreach ( array( 'selfProducedProducers', 'procuredProducers', 'otherProducers' ) as $group ) {
			foreach ( (array) ( $service['producers'][ $group ]['organizations'] ?? array() ) as $id ) {
				$ids[] = (string) $id;
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Code lists for the renderer: names of languages, municipalities, regions,
	 * wellbeing services counties and post offices. Full runs refresh every
	 * list, incremental runs fetch only the lists that have no names yet, so
	 * the first run of a site is enough. One request per call; the names of
	 * the list being read wait in the state until its last page. A failed
	 * fetch keeps the old list and never aborts the run: like organisation
	 * names, these are decoration, and the renderer leaves out what it cannot
	 * name.
	 */
	private static function step_codes( array &$state, Ptv_Api_Client $client ): bool {
		if ( ! is_array( $state['code_lists'] ?? null ) ) {
			$state['code_lists'] = self::mode( $state ) === Ptv_Sync_Mode::Full ? array_keys( Ptv_Codes::LISTS ) : Ptv_Codes::missing_lists();
			$state['code_names'] = array();
			$state['page']       = 1;
			if ( ! $state['code_lists'] ) {
				return true;
			}
		}
		$list = $state['code_lists'][0] ?? null;
		if ( $list === null ) {
			self::log( $state, sprintf( 'Codes: %d names stored.', $state['counts']['codes'] ?? 0 ) );
			$state['page'] = 1;
			return true;
		}

		$result = Ptv_Codes::fetch_page( $client, (string) $list, (int) $state['page'] );
		if ( is_wp_error( $result ) ) {
			self::log( $state, sprintf( 'Code list %s not fetched (%s), old names kept.', $list, $result->get_error_message() ) );
		} else {
			$state['code_names'] += Ptv_Codes::names_of( (array) ( $result['items'] ?? array() ) );
			if ( ! self::last_page( $result, $state ) ) {
				++$state['page'];
				return false;
			}
			$stored = Ptv_Codes::store_names( (string) $list, $state['code_names'] );
			if ( $stored === 0 ) {
				self::log( $state, sprintf( 'Code list %s came back empty, old names kept.', $list ) );
			}
			$state['counts']['codes'] = (int) ( $state['counts']['codes'] ?? 0 ) + $stored;
		}
		array_shift( $state['code_lists'] );
		$state['code_names'] = array();
		$state['page']       = 1;
		return false;
	}

	/**
	 * Incremental only: delete local copies of content archived since the last run.
	 */
	private static function step_archived( array &$state, Ptv_Api_Client $client ): bool {
		$targets = array(
			array( 'service/archived', Ptv_Store::CPT_SERVICE, array( 'organizationContentIds' => Ptv_Settings::organization_ids() ) ),
			array( 'service-channel/archived', Ptv_Store::CPT_CHANNEL, array() ),
			array( 'general-description/archived', Ptv_Store::CPT_GD, array() ),
		);
		if ( ! isset( $targets[ $state['archive_index'] ] ) ) {
			self::log( $state, sprintf( 'Archived: %d local posts deleted.', $state['counts']['deleted'] ) );
			return true;
		}
		[$path, $post_type, $extra] = $targets[ $state['archive_index'] ];
		$result                     = $client->get(
			$path,
			array_merge(
				$extra,
				array(
					'archivedAtOrAfter' => $state['since'],
					'page'              => $state['page'],
					'pageSize'          => Ptv_Api_Client::PAGE_SIZE,
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			return self::fail( $state, $path, $result );
		}
		foreach ( (array) ( $result['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && ! empty( $item['contentId'] ) && Ptv_Store::delete_by_content_id( $post_type, (string) $item['contentId'] ) ) {
				++$state['counts']['deleted'];
				unset( $state['service_ids'][ (string) $item['contentId'] ] );
			}
		}
		if ( (int) $state['page'] >= (int) ( $result['totalPages'] ?? 1 ) || empty( $result['items'] ) ) {
			++$state['archive_index'];
			$state['page'] = 1;
		} else {
			++$state['page'];
		}
		return false;
	}

	/**
	 * Machine translate entities that lack site languages. Scope "used"
	 * limits this to services placed in blocks, plus their channels and
	 * general descriptions.
	 */
	private static function step_translate( array &$state, ?Ptv_Translator $translator ): bool {
		if ( ! Ptv_Settings::get( 'translation_enabled' ) || ! $translator || ! $translator::is_available() ) {
			if ( Ptv_Settings::get( 'translation_enabled' ) && $translator && ! $translator::is_available() ) {
				self::log( $state, 'Translate: skipped, Polylang Pro machine translation is not enabled.' );
			}
			return true;
		}
		$languages = array_values( array_diff( $translator::target_languages(), array( 'fi' ) ) );
		if ( ! $languages ) {
			return true;
		}

		if ( $state['translate_index'] === 0 && ! $state['translate_queue'] ) {
			foreach ( $languages as $lang ) {
				$label_result = $translator->ensure_labels( $lang );
				if ( is_wp_error( $label_result ) ) {
					self::log( $state, 'Translate labels (' . $lang . '): ' . $label_result->get_error_message() );
				}
			}
			$state['translate_queue'] = self::translate_queue( $state, $translator );
			self::log( $state, sprintf( 'Translate: %d entities queued for %s.', count( $state['translate_queue'] ), implode( ', ', $languages ) ) );
			if ( ! $state['translate_queue'] ) {
				return true;
			}
		}

		$item = $state['translate_queue'][ $state['translate_index'] ] ?? null;
		if ( $item === null ) {
			self::log( $state, sprintf( 'Translate: %d entities translated, %d characters sent.', $state['counts']['translated'], $state['mt_chars'] + $translator->chars_used() ) );
			// chars_used() is cumulative for this translator; take_chars() in work() keeps the state total exact.
			return true;
		}
		[$post_type, $post_id] = $item;
		$result                = $translator->translate_entity( $post_type, (int) $post_id, $languages );
		if ( is_wp_error( $result ) && $result->get_error_code() === Ptv_Translator::INTERRUPTED ) {
			return false; // the worker stops here; the same entity resumes next batch with its finished parts stored
		}
		if ( is_wp_error( $result ) ) {
			self::log( $state, sprintf( 'Translate (%s #%d): %s', $post_type, $post_id, $result->get_error_message() ) );
			if ( in_array( $result->get_error_code(), array( 'ptv_mt_budget', 'ptv_mt_unavailable', 'pll_deepl_quota_exceeded', 'pll_deepl_authentication_failure' ), true ) ) {
				self::log( $state, 'Translate: stopped for this run.' );
				return true;
			}
			++$state['errors'];
			if ( $state['errors'] >= 5 ) {
				self::log( $state, 'Translate: too many errors, stopped for this run.' );
				return true;
			}
		} elseif ( $result['translated'] > 0 ) {
			++$state['counts']['translated'];
		}
		++$state['translate_index'];
		return false;
	}

	/**
	 * @return array[] [post_type, post_id] pairs: services first, then their channels and GDs.
	 */
	private static function translate_queue( array $state, Ptv_Translator $translator ): array {
		$scope       = (string) Ptv_Settings::get( 'translation_scope' );
		$service_ids = $scope === 'all' ? array_keys( $state['service_ids'] ) : $translator::services_used_in_blocks();
		$queue       = array();
		$seen        = array();
		foreach ( $service_ids as $service_id ) {
			$post_id = (int) ( $state['service_ids'][ $service_id ] ?? Ptv_Store::find_post_id( Ptv_Store::CPT_SERVICE, $service_id ) );
			if ( ! $post_id ) {
				continue;
			}
			$queue[] = array( Ptv_Store::CPT_SERVICE, $post_id );
			$data    = Ptv_Store::get_data( $post_id );
			if ( ! empty( $data['generalDescriptionContentId'] ) ) {
				$gd = Ptv_Store::find_post_id( Ptv_Store::CPT_GD, (string) $data['generalDescriptionContentId'] );
				if ( $gd && empty( $seen[ 'gd' . $gd ] ) ) {
					$queue[]            = array( Ptv_Store::CPT_GD, $gd );
					$seen[ 'gd' . $gd ] = true;
				}
			}
			foreach ( Ptv_Store::get_connections( $post_id ) as $connection ) {
				$ch = Ptv_Store::find_post_id( Ptv_Store::CPT_CHANNEL, (string) ( $connection['serviceChannelContentId'] ?? '' ) );
				if ( $ch && empty( $seen[ 'ch' . $ch ] ) ) {
					$queue[]            = array( Ptv_Store::CPT_CHANNEL, $ch );
					$seen[ 'ch' . $ch ] = true;
				}
			}
		}
		return $queue;
	}

	private static function step_cleanup( array &$state ): bool {
		$deleted                    = Ptv_Store::delete_stale( Ptv_Store::CPT_SERVICE, $state['run'] );
		$deleted                   += Ptv_Store::delete_stale( Ptv_Store::CPT_CHANNEL, $state['run'] );
		$deleted                   += Ptv_Store::delete_stale( Ptv_Store::CPT_GD, $state['run'] );
		$state['counts']['deleted'] = $deleted;
		self::log( $state, sprintf( 'Cleanup: %d stale posts deleted.', $deleted ) );
		return true;
	}
}
