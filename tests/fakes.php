<?php
/**
 * Fakes for the Ptv_Sync seam: an API client that serves canned responses
 * and a translator that charges a fixed number of characters per entity.
 */

declare(strict_types=1);

final class Fake_Api_Client extends Ptv_Api_Client {

	/** @var array<string, array|WP_Error|callable> path (without query) => response */
	public array $responses = array();
	/** @var array<int, array{path:string, query:array}> */
	public array $calls = array();
	private int $count  = 0;

	public function __construct( array $responses = array() ) {
		$this->responses = $responses;
	}

	public function request_count(): int {
		return $this->count;
	}

	public function get( string $path, array $query = array() ): array|WP_Error {
		++$this->count;
		$this->calls[] = array(
			'path'  => $path,
			'query' => $query,
		);
		$response      = $this->responses[ $path ] ?? null;
		if ( is_callable( $response ) ) {
			$response = $response( $query, $this );
		}
		if ( $response === null ) {
			// Unknown path: an empty page keeps the state machine moving.
			return array(
				'page'       => 1,
				'pageSize'   => 100,
				'totalItems' => 0,
				'totalPages' => 1,
				'items'      => array(),
			);
		}
		return $response;
	}

	public function search_services( array $query, int $page ): array|WP_Error {
		return $this->get( 'service/search', $query + array( 'page' => $page ) );
	}
	public function search_channels( array $query, int $page ): array|WP_Error {
		return $this->get( 'service-channel/search', $query + array( 'page' => $page ) );
	}
	public function search_connections( array $ids, int $page, array $query = array() ): array|WP_Error {
		return $this->get(
			'connection/search',
			$query + array(
				'serviceContentIds' => $ids,
				'page'              => $page,
			)
		);
	}
	public function search_connections_since( string $since, int $page, array $query = array() ): array|WP_Error {
		return $this->get(
			'connection/search',
			$query + array(
				'publishedAtOrAfter' => $since,
				'page'               => $page,
			)
		);
	}
	public function archived_connections( string $since, int $page ): array|WP_Error {
		return $this->get(
			'connection/archived',
			array(
				'archivedAtOrAfter' => $since,
				'page'              => $page,
			)
		);
	}
	public function get_service( string $id ): array|WP_Error {
		return $this->get( 'service/' . $id );
	}
	public function get_channel( string $id ): array|WP_Error {
		return $this->get( 'service-channel/' . $id );
	}
	public function get_general_description( string $id ): array|WP_Error {
		return $this->get( 'general-description/' . $id );
	}
	public function get_organization( string $id ): array|WP_Error {
		return $this->get( 'organization/' . $id );
	}
	public function ping(): true|WP_Error {
		return true;
	}
}

/** One page of items in the API's paginated shape. */
function page( array $items ): array {
	return array(
		'page'       => 1,
		'pageSize'   => 100,
		'totalItems' => count( $items ),
		'totalPages' => 1,
		'items'      => $items,
	);
}

function service( string $id, string $name = 'Palvelu', array $extra = array() ): array {
	return array(
		'contentId'                   => $id,
		'organizationContentId'       => 'org-1',
		'generalDescriptionContentId' => null,
		'serviceType'                 => 'Service',
		'publishedAt'                 => '2026-01-01T00:00:00Z',
		'languageVersions'            => array( 'fi' => array( 'name' => $name ) ),
	) + $extra;
}

function channel( string $id, string $name = 'Kanava' ): array {
	return array(
		'contentId'             => $id,
		'organizationContentId' => 'org-1',
		'serviceChannelType'    => 'ServiceLocation',
		'publishedAt'           => '2026-01-01T00:00:00Z',
		'languageVersions'      => array( 'fi' => array( 'name' => $name ) ),
	);
}

function connection( string $service_id, string $channel_id ): array {
	return array(
		'serviceContentId'        => $service_id,
		'serviceChannelContentId' => $channel_id,
		'languageVersions'        => array(),
		'serviceHours'            => array(
			'hours'               => array(),
			'holidayServiceHours' => null,
		),
		'contactAddresses'        => array(),
		'chargeType'              => null,
	);
}

/**
 * Translator fake: each entity costs $cost characters and $requests_per_entity
 * API requests. Honours the budget it was constructed with, like the real one.
 */
final class Fake_Translator extends Ptv_Translator {

	public static int $cost                = 400;
	public static int $requests_per_entity = 1;
	public static bool $available          = true;
	/** @var int[] Budgets the sync constructed translators with, in order. */
	public static array $constructed_budgets = array();
	/** @var array<int, array{type:string, post_id:int}> */
	public static array $translated = array();

	private int $used       = 0;
	private int $taken      = 0;
	private int $reqs       = 0;
	private int $reqs_taken = 0;
	private ?int $budget_given;

	public static function reset(): void {
		self::$cost                = 400;
		self::$requests_per_entity = 1;
		self::$available           = true;
		self::$constructed_budgets = array();
		self::$translated          = array();
	}

	public function __construct( ?int $budget = null ) {
		$this->budget_given          = $budget;
		self::$constructed_budgets[] = $budget ?? -1;
	}

	public static function is_available(): bool {
		return self::$available;
	}
	public static function target_languages(): array {
		return array( 'fi', 'uk' );
	}
	public static function services_used_in_blocks(): array {
		return array();
	}
	public function chars_used(): int {
		return $this->used;
	}
	public function take_chars(): int {
		$c           = $this->used - $this->taken;
		$this->taken = $this->used;
		return $c;
	}
	public function requests(): int {
		return $this->reqs;
	}
	public function take_requests(): int {
		$n                = $this->reqs - $this->reqs_taken;
		$this->reqs_taken = $this->reqs;
		return $n;
	}
	public function ensure_labels( string $lang ): true|WP_Error {
		return true;
	}

	public function translate_entity( string $post_type, int $post_id, ?array $languages = null ): array|WP_Error {
		$budget = $this->budget_given ?? (int) Ptv_Settings::get( 'translation_char_budget' );
		if ( $budget > 0 && $this->used + self::$cost > $budget ) {
			return new WP_Error( 'ptv_mt_budget', 'Translation budget exhausted.' );
		}
		$this->used        += self::$cost;
		$this->reqs        += self::$requests_per_entity;
		self::$translated[] = array(
			'type'    => $post_type,
			'post_id' => $post_id,
		);
		return array(
			'translated' => 1,
			'skipped'    => 0,
			'chars'      => self::$cost,
		);
	}
}

/** Configure settings, store and fakes for a sync test. Returns the fake client. */
function sync_setup( array $responses, array $settings = array() ): Fake_Api_Client {
	Ptv_Store::reset();
	Fake_Translator::reset();
	$GLOBALS['ptv_test_options'] = array();
	$GLOBALS['ptv_test_cron']    = array();
	$GLOBALS['ptv_test_mail']    = array();
	$GLOBALS['ptv_test_actions'] = array();
	Ptv_Settings::update(
		array_merge(
			array(
				'api_key'                 => 'test-key',
				'environment'             => 'trn',
				'organization_ids'        => array( 'org-1' ),
				'translation_enabled'     => true,
				'translation_scope'       => 'all',
				'translation_char_budget' => 0,
			),
			$settings
		)
	);
	$client                       = new Fake_Api_Client( $responses );
	Ptv_Sync::$retry_delay        = 0;
	$GLOBALS['ptv_test_now']      = time();
	Ptv_Sync::$clock              = static fn(): int => $GLOBALS['ptv_test_now']; // tests move it forward
	Ptv_Sync::$client_factory     = static fn() => $client;
	Ptv_Sync::$translator_factory = static fn( ?int $budget ) => new Fake_Translator( $budget );
	return $client;
}

/**
 * DeepL stand-in: translates every entry to "<TARGET>:<text>" and records batches.
 */
final class Fake_Deepl_Client {

	/** @var array<int, string[]> Strings per translate() call. */
	public array $batches = array();
	/** Runs inside each translate() call with its 1-based number, as if time passed or another process acted meanwhile. */
	public ?Closure $during = null;

	public function translate( Translations $translations, $target, $source = null ) {
		if ( $this->during ) {
			( $this->during )( count( $this->batches ) + 1 );
		}
		$batch = array();
		foreach ( $translations->entries as $entry ) {
			$batch[]             = $entry->singular;
			$entry->translations = array( strtoupper( $target->slug ) . ':' . $entry->singular );
		}
		$this->batches[] = $batch;
		return $translations;
	}

	public function get_usage() {
		return array(
			'character_count' => 0,
			'character_limit' => 500000,
		);
	}
}

/** Real Ptv_Translator logic with the DeepL client replaced. */
final class Translator_With_Fake_Deepl extends Ptv_Translator {

	public Fake_Deepl_Client $deepl;

	public function __construct( ?int $budget = null ) {
		$this->deepl       = new Fake_Deepl_Client();
		$this->budget      = $budget ?? 0;
		$this->unavailable = null;
		$this->service     = new class($this->deepl) {
			public function __construct( private Fake_Deepl_Client $client ) {
			}
			public function get_client() {
				return $this->client;
			}
		};
	}

	public static function is_available(): bool {
		return true;
	}

	public static function target_languages(): array {
		return array( 'fi', 'uk' );
	}
}

/** An earlier successful full run, so the next run can be incremental. */
function earlier_full_sync( int $seconds_ago = 3 * HOUR_IN_SECONDS ): void {
	update_option(
		Ptv_Sync::LAST_SYNC_OPTION,
		array(
			'started_at'      => time() - $seconds_ago,
			'full_started_at' => time() - $seconds_ago,
		)
	);
}

/** @return array[] Queries of the calls the fake client got for one path. */
function queries_for( Fake_Api_Client $client, string $path ): array {
	return array_values( array_map( static fn( $c ) => $c['query'], array_filter( $client->calls, static fn( $c ) => $c['path'] === $path ) ) );
}
