<?php

/**
 * WP-CLI commands: wp ptv sync | status | ping | postal-codes
 *
 * @package WpPtvBlocks
 */

if (! defined('ABSPATH')) {
	exit;
}

final class Ptv_Cli
{
	/**
	 * Run a full synchronisation now and wait for it to finish.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Start even if a run is marked as running.
	 */
	public function sync(array $args, array $assoc_args): void
	{
		if (! Ptv_Settings::is_configured()) {
			WP_CLI::error('API key or organization is not configured. See PTV > Asetukset.');
		}
		if (! empty($assoc_args['force'])) {
			Ptv_Sync::cancel();
		}
		if (! Ptv_Sync::start()) {
			WP_CLI::error('A sync is already running. Use --force to restart.');
		}
		$last_step = '';
		$state     = Ptv_Sync::run_to_completion(0, static function (array $state) use (&$last_step): void {
			if (($state['step'] ?? '') !== $last_step) {
				$last_step = (string) $state['step'];
				WP_CLI::log('Step: ' . $last_step);
			}
		});
		foreach (array_slice((array) ($state['log'] ?? array()), -8) as $line) {
			WP_CLI::log($line);
		}
		if (($state['status'] ?? '') === 'finished') {
			WP_CLI::success(sprintf('Sync finished with %d requests.', (int) $state['requests']));
		} else {
			WP_CLI::error('Sync ended with status: ' . ($state['status'] ?? 'unknown'));
		}
	}

	/**
	 * Show sync state and local counts.
	 */
	public function status(): void
	{
		$state = Ptv_Sync::state();
		WP_CLI::log('Environment: ' . Ptv_Settings::base_url());
		WP_CLI::log('Configured:  ' . (Ptv_Settings::is_configured() ? 'yes' : 'no'));
		WP_CLI::log('Status:      ' . ($state['status'] ?? 'idle') . ' ' . ($state['step'] ?? ''));
		WP_CLI::log(sprintf('Local:       %d services, %d channels, %d general descriptions', Ptv_Store::count(Ptv_Store::CPT_SERVICE), Ptv_Store::count(Ptv_Store::CPT_CHANNEL), Ptv_Store::count(Ptv_Store::CPT_GD)));
		$next = wp_next_scheduled(Ptv_Sync::CRON_SCHEDULED);
		WP_CLI::log('Next cron:   ' . ($next ? wp_date('Y-m-d H:i', (int) $next) : 'not scheduled'));
		foreach (array_slice((array) ($state['log'] ?? array()), -10) as $line) {
			WP_CLI::log($line);
		}
	}

	/**
	 * Check API connectivity and key.
	 */
	public function ping(): void
	{
		$result = (new Ptv_Api_Client())->ping();
		if (is_wp_error($result)) {
			WP_CLI::error($result->get_error_message());
		}
		WP_CLI::success('API reachable and key accepted: ' . Ptv_Settings::base_url());
	}

	/**
	 * Download the postal code list so addresses show the post office name.
	 *
	 * @subcommand postal-codes
	 */
	public function postal_codes(): void
	{
		$client = new Ptv_Api_Client();
		$page   = 1;
		$map    = array();
		do {
			$result = $client->get('postal-codes', array('page' => $page, 'pageSize' => 100));
			if (is_wp_error($result)) {
				WP_CLI::error($result->get_error_message());
			}
			foreach ((array) ($result['items'] ?? array()) as $item) {
				if (! is_array($item)) {
					continue;
				}
				$code = (string) ($item['code'] ?? $item['postalCode'] ?? '');
				$name = $item['names'] ?? $item['name'] ?? $item['postOffice'] ?? null;
				if ($code !== '' && $name) {
					$map[$code] = $name;
				}
			}
			$total = (int) ($result['totalPages'] ?? 1);
			WP_CLI::log(sprintf('Page %d/%d', $page, $total));
			$page++;
		} while ($page <= $total);
		update_option('ptv_postal_codes', $map, false);
		WP_CLI::success(sprintf('%d postal codes stored.', count($map)));
	}
}

WP_CLI::add_command('ptv', 'Ptv_Cli');
