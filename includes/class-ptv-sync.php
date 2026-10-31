<?php

/**
 * Full synchronisation of configured PTV content into local storage.
 *
 * The sync is a resumable state machine so it survives PHP time limits on
 * shared hosting. Each tick processes a bounded number of API requests and
 * reschedules itself until finished. Steps:
 *
 *   services    -> paginate service/search for the configured organizations / collection
 *   connections -> connection/search in chunks of service ids
 *   channels    -> service-channel/search per organization, then GET the rest one by one
 *   gds         -> GET each referenced general description
 *   cleanup     -> delete local posts not seen in this run
 *
 * @package WpPtvBlocks
 */

if (! defined('ABSPATH')) {
	exit;
}

final class Ptv_Sync
{
	public const STATE_OPTION   = 'ptv_sync_state';
	public const CRON_SCHEDULED = 'ptv_sync_scheduled';
	public const CRON_TICK      = 'ptv_sync_tick';

	/** Max API requests per tick when running from cron. */
	public const REQUESTS_PER_TICK = 25;

	/** Seconds between ticks. WP-Cron granularity makes this a lower bound. */
	public const TICK_DELAY = 5;

	public static function register_hooks(): void
	{
		add_action(self::CRON_SCHEDULED, array(self::class, 'start_from_cron'));
		add_action(self::CRON_TICK, array(self::class, 'tick'));
	}

	public static function activate(): void
	{
		if (! wp_next_scheduled(self::CRON_SCHEDULED)) {
			wp_schedule_event(time() + 300, 'twicedaily', self::CRON_SCHEDULED);
		}
	}

	public static function deactivate(): void
	{
		wp_clear_scheduled_hook(self::CRON_SCHEDULED);
		wp_clear_scheduled_hook(self::CRON_TICK);
	}

	/* ---------------------------------------------------------------- state */

	public static function state(): array
	{
		$state = get_option(self::STATE_OPTION, array());
		return is_array($state) ? $state : array();
	}

	private static function save_state(array $state): void
	{
		update_option(self::STATE_OPTION, $state, false);
	}

	public static function is_running(): bool
	{
		$state = self::state();
		return ($state['status'] ?? '') === 'running';
	}

	public static function cancel(): void
	{
		$state           = self::state();
		$state['status'] = 'cancelled';
		$state['log'][]  = self::log_line('Sync cancelled by user.');
		self::save_state($state);
		wp_clear_scheduled_hook(self::CRON_TICK);
	}

	private static function log_line(string $message): string
	{
		return wp_date('Y-m-d H:i:s') . ' ' . $message;
	}

	private static function log(array &$state, string $message): void
	{
		$state['log'][] = self::log_line($message);
		if (count($state['log']) > 200) {
			$state['log'] = array_slice($state['log'], -200);
		}
	}

	/* ---------------------------------------------------------------- entry */

	public static function start_from_cron(): void
	{
		if (! Ptv_Settings::get('sync_enabled')) {
			return;
		}
		self::start();
	}

	/**
	 * Begin a new sync run. Returns false when one is already running.
	 */
	public static function start(): bool
	{
		if (self::is_running()) {
			$state = self::state();
			// Consider a run stuck after two hours without progress.
			if ((time() - (int) ($state['updated_at'] ?? 0)) < 2 * HOUR_IN_SECONDS) {
				return false;
			}
		}
		if (! Ptv_Settings::is_configured()) {
			$state = self::state();
			$state['status'] = 'error';
			self::log($state, 'Sync not started: API key or organization is missing.');
			self::save_state($state);
			return false;
		}

		$state = array(
			'status'       => 'running',
			'run'          => wp_date('YmdHis') . '-' . wp_generate_password(6, false),
			'step'         => 'services',
			'started_at'   => time(),
			'updated_at'   => time(),
			'finished_at'  => 0,
			'page'         => 1,
			'query_index'  => 0,
			'service_ids'  => array(),
			'gd_ids'       => array(),
			'channel_ids'  => array(),
			'connections'  => array(), // service id => connections[]
			'chunk_index'  => 0,
			'org_index'    => 0,
			'fetched_channels' => array(),
			'requests'     => 0,
			'counts'       => array('services' => 0, 'connections' => 0, 'channels' => 0, 'gds' => 0, 'deleted' => 0),
			'errors'       => 0,
			'log'          => array(),
		);
		self::log($state, sprintf('Sync started (run %s, %s).', $state['run'], Ptv_Settings::base_url()));
		self::save_state($state);
		self::schedule_tick();
		return true;
	}

	private static function schedule_tick(): void
	{
		if (! wp_next_scheduled(self::CRON_TICK)) {
			wp_schedule_single_event(time() + self::TICK_DELAY, self::CRON_TICK);
		}
	}

	/**
	 * Cron tick: do a bounded amount of work, then reschedule.
	 */
	public static function tick(): void
	{
		if (! self::is_running()) {
			return;
		}
		self::work(self::REQUESTS_PER_TICK);
		if (self::is_running()) {
			self::schedule_tick();
		}
	}

	/**
	 * Run the whole sync synchronously (WP-CLI, admin button with time budget).
	 *
	 * @param int           $time_budget Seconds to spend before yielding to cron. 0 = unlimited.
	 * @param callable|null $progress    Called with the state after every batch.
	 */
	public static function run_to_completion(int $time_budget = 0, ?callable $progress = null): array
	{
		$deadline = $time_budget > 0 ? time() + $time_budget : PHP_INT_MAX;
		while (self::is_running() && time() < $deadline) {
			self::work(50);
			if ($progress) {
				$progress(self::state());
			}
		}
		if (self::is_running()) {
			self::schedule_tick();
		}
		return self::state();
	}

	/* ---------------------------------------------------------------- work */

	private static function work(int $max_requests): void
	{
		$state  = self::state();
		$client = new Ptv_Api_Client();

		try {
			while ($client->request_count() < $max_requests && ($state['status'] ?? '') === 'running') {
				$step = $state['step'];
				$done = match ($step) {
					'services'    => self::step_services($state, $client),
					'connections' => self::step_connections($state, $client),
					'channels'    => self::step_channels($state, $client),
					'gds'         => self::step_gds($state, $client),
					'cleanup'     => self::step_cleanup($state),
					default       => true,
				};
				if ($done) {
					$state['step'] = self::next_step($step);
					if ($state['step'] === 'done') {
						self::finish($state);
					}
				}
			}
		} catch (Throwable $e) {
			$state['status'] = 'error';
			$state['errors']++;
			self::log($state, 'Fatal: ' . $e->getMessage());
			wp_clear_scheduled_hook(self::CRON_TICK);
		}

		$state['requests']  += $client->request_count();
		$state['updated_at'] = time();
		self::save_state($state);
	}

	private static function next_step(string $step): string
	{
		$order = array('services', 'connections', 'channels', 'gds', 'cleanup', 'done');
		$index = array_search($step, $order, true);
		return $order[$index === false ? count($order) - 1 : $index + 1];
	}

	private static function finish(array &$state): void
	{
		$state['status']      = 'finished';
		$state['finished_at'] = time();
		$c                    = $state['counts'];
		self::log($state, sprintf(
			'Sync finished: %d services, %d connections, %d channels, %d general descriptions, %d deleted, %d errors.',
			$c['services'],
			$c['connections'],
			$c['channels'],
			$c['gds'],
			$c['deleted'],
			$state['errors']
		));
		// Drop bulky working data so the option stays small.
		$state['connections']      = array();
		$state['fetched_channels'] = array();
		update_option('ptv_last_sync', array('run' => $state['run'], 'finished_at' => $state['finished_at'], 'counts' => $c), false);
		do_action('ptv_sync_finished', $state);
	}

	/**
	 * Queries that enumerate services: one per organization, plus the collection.
	 *
	 * @return array[] Query arg arrays for service/search.
	 */
	private static function service_queries(): array
	{
		$queries = array();
		$orgs    = Ptv_Settings::organization_ids();
		if ($orgs) {
			$queries[] = array('organizationContentIds' => $orgs);
		}
		$collection = Ptv_Settings::service_collection_id();
		if ($collection !== '') {
			$queries[] = array('serviceCollectionContentId' => $collection);
		}
		return $queries;
	}

	private static function step_services(array &$state, Ptv_Api_Client $client): bool
	{
		$queries = self::service_queries();
		if (! isset($queries[$state['query_index']])) {
			self::log($state, sprintf('Services: %d found.', count($state['service_ids'])));
			$state['page']        = 1;
			$state['chunk_index'] = 0;
			return true;
		}

		$result = $client->search_services($queries[$state['query_index']], (int) $state['page']);
		if (is_wp_error($result)) {
			return self::fail($state, 'service/search', $result);
		}

		foreach ((array) ($result['items'] ?? array()) as $service) {
			if (! is_array($service) || empty($service['contentId'])) {
				continue;
			}
			$id = (string) $service['contentId'];
			if (isset($state['service_ids'][$id])) {
				continue;
			}
			$post_id = Ptv_Store::upsert(Ptv_Store::CPT_SERVICE, $service, $state['run']);
			if ($post_id) {
				$state['service_ids'][$id] = $post_id;
				$state['counts']['services']++;
				if (! empty($service['generalDescriptionContentId'])) {
					$state['gd_ids'][(string) $service['generalDescriptionContentId']] = true;
				}
			}
		}

		$total_pages = (int) ($result['totalPages'] ?? 1);
		if ((int) $state['page'] >= $total_pages || empty($result['items'])) {
			$state['query_index']++;
			$state['page'] = 1;
		} else {
			$state['page']++;
		}
		return false;
	}

	private static function step_connections(array &$state, Ptv_Api_Client $client): bool
	{
		$ids    = array_keys($state['service_ids']);
		$chunks = array_chunk($ids, Ptv_Api_Client::ID_CHUNK);
		if (! isset($chunks[$state['chunk_index']])) {
			// Persist connections per service.
			foreach ($state['service_ids'] as $service_id => $post_id) {
				Ptv_Store::set_connections((int) $post_id, $state['connections'][$service_id] ?? array());
			}
			self::log($state, sprintf('Connections: %d found, %d distinct channels.', $state['counts']['connections'], count($state['channel_ids'])));
			$state['page']      = 1;
			$state['org_index'] = 0;
			return true;
		}

		$result = $client->search_connections($chunks[$state['chunk_index']], (int) $state['page']);
		if (is_wp_error($result)) {
			return self::fail($state, 'connection/search', $result);
		}

		foreach ((array) ($result['items'] ?? array()) as $connection) {
			if (! is_array($connection) || empty($connection['serviceContentId']) || empty($connection['serviceChannelContentId'])) {
				continue;
			}
			$service_id = (string) $connection['serviceContentId'];
			$channel_id = (string) $connection['serviceChannelContentId'];
			$state['connections'][$service_id][$channel_id] = $connection;
			$state['channel_ids'][$channel_id]              = true;
			$state['counts']['connections']++;
		}

		$total_pages = (int) ($result['totalPages'] ?? 1);
		if ((int) $state['page'] >= $total_pages || empty($result['items'])) {
			$state['chunk_index']++;
			$state['page'] = 1;
		} else {
			$state['page']++;
		}
		return false;
	}

	private static function step_channels(array &$state, Ptv_Api_Client $client): bool
	{
		$orgs = Ptv_Settings::organization_ids();

		// Phase 1: bulk fetch own organizations' channels via search.
		if ($orgs && $state['org_index'] < 1) {
			$result = $client->search_channels(array('organizationContentIds' => $orgs), (int) $state['page']);
			if (is_wp_error($result)) {
				return self::fail($state, 'service-channel/search', $result);
			}
			foreach ((array) ($result['items'] ?? array()) as $channel) {
				if (is_array($channel) && ! empty($channel['contentId']) && isset($state['channel_ids'][$channel['contentId']])) {
					self::store_channel($state, $channel);
				}
			}
			$total_pages = (int) ($result['totalPages'] ?? 1);
			if ((int) $state['page'] >= $total_pages || empty($result['items'])) {
				$state['org_index'] = 1;
				$state['page']      = 1;
			} else {
				$state['page']++;
			}
			return false;
		}

		// Phase 2: fetch the remaining referenced channels individually.
		$missing = array_diff_key($state['channel_ids'], $state['fetched_channels']);
		if (! $missing) {
			self::log($state, sprintf('Channels: %d stored.', $state['counts']['channels']));
			return true;
		}
		$channel_id = (string) array_key_first($missing);
		$result     = $client->get_channel($channel_id);
		if (is_wp_error($result)) {
			$state['fetched_channels'][$channel_id] = false;
			if ($result->get_error_code() === 'ptv_not_found') {
				self::log($state, 'Channel not found (skipped): ' . $channel_id);
				return false;
			}
			return self::fail($state, 'service-channel/' . $channel_id, $result);
		}
		self::store_channel($state, $result);
		return false;
	}

	private static function store_channel(array &$state, array $channel): void
	{
		$id = (string) $channel['contentId'];
		if (! empty($state['fetched_channels'][$id])) {
			return;
		}
		if (Ptv_Store::upsert(Ptv_Store::CPT_CHANNEL, $channel, $state['run'])) {
			$state['fetched_channels'][$id] = true;
			$state['counts']['channels']++;
		}
	}

	private static function step_gds(array &$state, Ptv_Api_Client $client): bool
	{
		$pending = array_filter($state['gd_ids'], static fn($v) => $v === true);
		if (! $pending) {
			self::log($state, sprintf('General descriptions: %d stored.', $state['counts']['gds']));
			return true;
		}
		$gd_id  = (string) array_key_first($pending);
		$result = $client->get_general_description($gd_id);
		if (is_wp_error($result)) {
			$state['gd_ids'][$gd_id] = 'failed';
			if ($result->get_error_code() === 'ptv_not_found') {
				self::log($state, 'General description not found (skipped): ' . $gd_id);
				return false;
			}
			return self::fail($state, 'general-description/' . $gd_id, $result);
		}
		if (Ptv_Store::upsert(Ptv_Store::CPT_GD, $result, $state['run'])) {
			$state['counts']['gds']++;
		}
		$state['gd_ids'][$gd_id] = 'done';
		return false;
	}

	private static function step_cleanup(array &$state): bool
	{
		$deleted  = Ptv_Store::delete_stale(Ptv_Store::CPT_SERVICE, $state['run']);
		$deleted += Ptv_Store::delete_stale(Ptv_Store::CPT_CHANNEL, $state['run']);
		$deleted += Ptv_Store::delete_stale(Ptv_Store::CPT_GD, $state['run']);
		$state['counts']['deleted'] = $deleted;
		self::log($state, sprintf('Cleanup: %d stale posts deleted.', $deleted));
		return true;
	}

	/**
	 * Record an API error. Transient errors are retried a few times, then the
	 * run is aborted so stale data is never deleted on a partial sync.
	 */
	private static function fail(array &$state, string $what, WP_Error $error): bool
	{
		$state['errors']++;
		self::log($state, sprintf('Error (%s): %s', $what, $error->get_error_message()));
		$status = (int) ($error->get_error_data()['status'] ?? 0);
		if ($state['errors'] >= 5 || in_array($status, array(401, 403), true)) {
			$state['status'] = 'error';
			self::log($state, 'Sync aborted. Existing local data was kept.');
			wp_clear_scheduled_hook(self::CRON_TICK);
			return true;
		}
		sleep(2);
		return false;
	}
}
