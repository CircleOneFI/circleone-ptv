<?php

/**
 * Machine translation of PTV content through Polylang Pro's DeepL client.
 *
 * See docs/adr/0003. The plugin has no DeepL key of its own: it asks Polylang
 * Pro for the active machine translation service. Translations are stored per
 * entity in post meta (`_ptv_mt`) keyed by language:
 *
 *   lang => [
 *     'fields'      => translated copy of the source language version (rich fields as HTML),
 *     'maps'        => path => text, for {fi: ..} language maps outside the language version
 *                      (service hour headings, address additional information, ...),
 *     'hashes'      => key/path => md5 of the source text, so unchanged texts are never resent,
 *     'connections' => channel content id => ['fields', 'maps', 'hashes'] for a service's connections,
 *     'source', 'translated_at'
 *   ]
 *
 * Ptv_Lang::pick_version() serves 'fields'; Ptv_Translator::apply() injects
 * 'maps' and connection translations into the data before rendering so
 * Ptv_Lang::pick_text() finds them like any PTV language.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ptv_Translator {

	public const CONNECTION = 'connection';

	/** Error code of a translation paused by the stop check before a DeepL request. */
	public const INTERRUPTED = 'ptv_mt_interrupted';

	/** Transient that caches DeepL usage so the admin page does not call DeepL on every load. */
	public const USAGE_TRANSIENT = 'ptv_deepl_usage';

	/** Plain text fields of a language version, per entity type. */
	private const PLAIN_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array( 'name', 'alternativeName', 'summary' ),
		Ptv_Store::CPT_GD      => array( 'name' ),
		Ptv_Store::CPT_CHANNEL => array( 'name', 'alternativeName', 'summary' ),
		self::CONNECTION       => array(),
	);

	/** Markdown fields of a language version. */
	private const RICH_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array( 'description', 'userInstructions', 'conditions', 'chargeTypeAdditionalInformation', 'processingTimeAdditionalInformation', 'deadlineAdditionalInformation', 'validityTimeAdditionalInformation' ),
		Ptv_Store::CPT_GD      => array( 'description', 'userInstructions', 'conditions', 'chargeTypeAdditionalInformation', 'backgroundDescription' ),
		Ptv_Store::CPT_CHANNEL => array( 'description' ),
		self::CONNECTION       => array( 'description', 'chargeTypeAdditionalInformation' ),
	);

	/** Plain strings nested inside a language version, as dotted paths with * wildcards. */
	private const NESTED_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array( 'legislationLinks.*.name', 'voucher.additionalInformation', 'voucher.urls.*.name' ),
		Ptv_Store::CPT_GD      => array( 'legislationLinks.*.name' ),
		Ptv_Store::CPT_CHANNEL => array(
			'contactPhoneNumbers.*.additionalInformation',
			'contactPhoneNumbers.*.chargeDescription',
			'supportPhoneNumbers.*.additionalInformation',
			'supportPhoneNumbers.*.chargeDescription',
			'phoneNumbers.*.additionalInformation',
			'phoneNumbers.*.chargeDescription',
			'contactFaxNumbers.*.additionalInformation',
			'contactFaxNumbers.*.chargeDescription',
			'attachmentLinks.*.name',
			'attachmentLinks.*.additionalInformation',
			'webAddress.name',
			'contactWebPages.*.name',
			'formFiles.*.name',
		),
		self::CONNECTION       => array(
			'contactPhoneNumbers.*.additionalInformation',
			'contactPhoneNumbers.*.chargeDescription',
			'contactFaxNumbers.*.additionalInformation',
			'contactFaxNumbers.*.chargeDescription',
			'contactWebPages.*.name',
			'contactWebPages.*.additionalInformation',
		),
	);

	/** Language maps ({fi: "..", sv: ".."}) outside the language version, as dotted paths. */
	private const MAP_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array( 'producers.procuredProducers.other.*.name', 'producers.otherProducers.other.*.name' ),
		Ptv_Store::CPT_GD      => array(),
		Ptv_Store::CPT_CHANNEL => array(
			'serviceHours.hours.*.heading',
			'serviceHours.hours.*.additionalInformation',
			'serviceHours.hours.*.weeklyHours.*.hours.*.additionalInformation',
			'serviceHours.holidayServiceHours.holidays.*.hours.*.additionalInformation',
			'location.streetAddresses.*.additionalInformation',
			'location.otherAddresses.*.additionalInformation',
			'contactAddresses.streetAddresses.*.additionalInformation',
			'contactAddresses.postOfficeBoxAddresses.*.additionalInformation',
			'deliveryAddresses.*.additionalInformation',
			'deliveryAddresses.*.recipient',
			'deliveryAddresses.*.deliveryInformation',
		),
		self::CONNECTION       => array(
			'serviceHours.hours.*.heading',
			'serviceHours.hours.*.additionalInformation',
			'serviceHours.hours.*.weeklyHours.*.hours.*.additionalInformation',
			'serviceHours.holidayServiceHours.holidays.*.hours.*.additionalInformation',
			'contactAddresses.streetAddresses.*.additionalInformation',
			'contactAddresses.postOfficeBoxAddresses.*.additionalInformation',
		),
	);

	protected int $chars_used     = 0;
	protected int $chars_taken    = 0;
	protected int $requests       = 0;
	protected int $requests_taken = 0;
	protected readonly int $budget;

	/** @var object|null Polylang Pro machine translation service (anything with get_client()). */
	protected readonly ?object $service;

	protected readonly ?WP_Error $unavailable;

	/** Asked before every DeepL request of an entity; true pauses the entity. */
	private ?Closure $should_stop = null;

	public function __construct( ?int $budget = null ) {
		$this->budget      = $budget ?? (int) Ptv_Settings::get( 'translation_char_budget' );
		$this->service     = self::active_service();
		$this->unavailable = $this->service ? null : new WP_Error( 'ptv_mt_unavailable', 'Polylang Pro machine translation (DeepL) is not enabled.' );
	}

	/* ------------------------------------------------------------ availability */

	public static function is_available(): bool {
		return self::active_service() !== null;
	}

	/**
	 * Check to run before every DeepL request of translate_entity(). When it
	 * returns true the entity stops with an INTERRUPTED error; what was already
	 * translated is stored, so the next call sends only the rest.
	 */
	public function stop_when( ?Closure $check ): void {
		$this->should_stop = $check;
	}

	/** @return object|null Service_Interface instance when Polylang Pro MT is enabled. */
	private static function active_service(): ?object {
		if ( ! function_exists( 'PLL' ) || ! class_exists( 'WP_Syntex\\Polylang_Pro\\Modules\\Machine_Translation\\Factory' ) ) {
			return null;
		}
		try {
			$factory = new \WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Factory( PLL()->model );
			if ( ! $factory->is_enabled() ) {
				return null;
			}
			return $factory->get_active_service() ?: null;
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/** DeepL usage: ['character_count' => int, 'character_limit' => int] or WP_Error. */
	public static function usage(): array|WP_Error {
		$cached = get_transient( self::USAGE_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$service = self::active_service();
		if ( ! $service ) {
			return new WP_Error( 'ptv_mt_unavailable', 'Machine translation is not enabled.' );
		}
		$usage = $service->get_client()->get_usage();
		if ( is_array( $usage ) ) {
			set_transient( self::USAGE_TRANSIENT, $usage, 5 * MINUTE_IN_SECONDS );
		}
		return $usage;
	}

	/** Forget the cached DeepL usage, for example after a translation run. */
	public static function forget_usage(): void {
		delete_transient( self::USAGE_TRANSIENT );
	}

	public function chars_used(): int {
		return $this->chars_used;
	}

	/** Characters sent since the last call; resets the counter but not the budget. */
	public function take_chars(): int {
		$chars             = $this->chars_used - $this->chars_taken;
		$this->chars_taken = $this->chars_used;
		return $chars;
	}

	public function requests(): int {
		return $this->requests;
	}

	/** DeepL requests made since the last call; resets the counter. */
	public function take_requests(): int {
		$n                    = $this->requests - $this->requests_taken;
		$this->requests_taken = $this->requests;
		return $n;
	}

	/* ------------------------------------------------------------ targets */

	/** @return string[] Site languages (Polylang) or the site language. */
	public static function target_languages(): array {
		return Ptv_Lang::site_languages();
	}

	/**
	 * Content ids of services placed in ptv/service blocks in published,
	 * private and scheduled posts of viewable post types, synced patterns
	 * included. Drafts, pending posts and hidden post types (stored form
	 * messages, this plugin's own posts) do not count: low-privilege or
	 * anonymous input lands there, and it must not be able to queue the whole
	 * catalogue for machine translation. Ids are read from block attributes,
	 * never from free text.
	 *
	 * @return string[]
	 */
	public static function services_used_in_blocks(): array {
		global $wpdb;
		$types = array_values( array_filter( get_post_types( array(), 'names' ), 'is_post_type_viewable' ) );
		if ( ! $types ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one scan of post_content per sync run, which WP_Query cannot filter
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future') AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND (post_content LIKE %s OR post_content LIKE %s)',
				...array_merge( $types, array( '%' . $wpdb->esc_like( 'wp:ptv/service' ) . '%', '%' . $wpdb->esc_like( 'wp:block ' ) . '%' ) )
			)
		);
		$ids  = array();
		$refs = array();
		foreach ( (array) $rows as $content ) {
			self::collect_block_services( parse_blocks( (string) $content ), $ids, $refs );
		}
		// Synced patterns are wp_block posts, not viewable themselves: follow the references from the posts above.
		$seen    = array();
		$pending = array_diff_key( $refs, $seen );
		while ( $pending ) {
			$seen += $pending;
			$batch = array_map( 'intval', array_keys( $pending ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- synced patterns referenced by the posts above
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_content FROM {$wpdb->posts} WHERE post_type IN ('wp_block') AND post_status IN ('publish') AND ID IN (" . implode( ',', array_fill( 0, count( $batch ), '%d' ) ) . ')',
					...$batch
				)
			);
			foreach ( (array) $rows as $content ) {
				self::collect_block_services( parse_blocks( (string) $content ), $ids, $refs );
			}
			$pending = array_diff_key( $refs, $seen );
		}
		return array_keys( $ids );
	}

	/**
	 * Service ids of ptv/service blocks and post ids of synced patterns, recursing into inner blocks.
	 *
	 * @param array<string, true> $ids
	 * @param array<int, true>    $refs
	 */
	private static function collect_block_services( array $blocks, array &$ids, array &$refs ): void {
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			if ( $name === 'ptv/service' ) {
				$id = strtolower( (string) ( $block['attrs']['serviceId'] ?? '' ) );
				if ( preg_match( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $id ) ) {
					$ids[ $id ] = true;
				}
			} elseif ( $name === 'core/block' && ! empty( $block['attrs']['ref'] ) ) {
				$refs[ (int) $block['attrs']['ref'] ] = true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect_block_services( $block['innerBlocks'], $ids, $refs );
			}
		}
	}

	/* ------------------------------------------------------------ apply at render time */

	/**
	 * Inject stored map translations into entity data so language maps carry
	 * every machine translated language next to PTV's own.
	 */
	public static function apply( array $data, array $mt ): array {
		foreach ( $mt as $lang => $entry ) {
			foreach ( (array) ( $entry['maps'] ?? array() ) as $path => $text ) {
				$keys = explode( '.', (string) $path );
				$map  = self::get_path( $data, $keys );
				if ( is_array( $map ) && ! isset( $map[ $lang ] ) ) {
					$map[ $lang ] = $text;
					self::set_path( $data, $keys, $map );
				}
			}
		}
		return $data;
	}

	/**
	 * Inject a connection's machine translations (stored on the service).
	 */
	public static function apply_connection( array $connection, array $service_mt ): array {
		$channel_id = (string) ( $connection['serviceChannelContentId'] ?? '' );
		foreach ( $service_mt as $lang => $entry ) {
			$c = $entry['connections'][ $channel_id ] ?? null;
			if ( ! is_array( $c ) ) {
				continue;
			}
			if ( ! empty( $c['fields'] ) && empty( $connection['languageVersions'][ $lang ] ) ) {
				$connection['languageVersions'][ $lang ] = $c['fields'] + array( '_machine' => true );
			}
			foreach ( (array) ( $c['maps'] ?? array() ) as $path => $text ) {
				$keys = explode( '.', (string) $path );
				$map  = self::get_path( $connection, $keys );
				if ( is_array( $map ) && ! isset( $map[ $lang ] ) ) {
					$map[ $lang ] = $text;
					self::set_path( $connection, $keys, $map );
				}
			}
		}
		return $connection;
	}

	/* ------------------------------------------------------------ clearing */

	/**
	 * Remove stored machine translations of an entity, for the given languages
	 * or all of them. Returns true when something was removed.
	 *
	 * @param string[]|null $languages
	 */
	public static function clear_translations( int $post_id, ?array $languages = null ): bool {
		$mt = Ptv_Store::get_mt( $post_id );
		if ( ! $mt ) {
			return false;
		}
		$kept = $languages === null ? array() : array_diff_key( $mt, array_flip( $languages ) );
		if ( count( $kept ) === count( $mt ) ) {
			return false;
		}
		Ptv_Store::set_mt( $post_id, $kept );
		return true;
	}

	/* ------------------------------------------------------------ translation */

	/**
	 * Translate one stored entity (and, for services, its connections) into
	 * every target language it lacks.
	 *
	 * @return array{translated:int, skipped:int, chars:int}|WP_Error
	 */
	public function translate_entity( string $post_type, int $post_id, ?array $languages = null ): array|WP_Error {
		if ( $this->unavailable ) {
			return $this->unavailable;
		}
		$data = Ptv_Store::get_data( $post_id );
		if ( ! $data ) {
			return new WP_Error( 'ptv_mt_no_data', 'Entity has no data.' );
		}
		$versions    = (array) ( $data['languageVersions'] ?? array() );
		$source      = self::source_language( $versions );
		$connections = $post_type === Ptv_Store::CPT_SERVICE ? Ptv_Store::get_connections( $post_id ) : array();
		$mt          = Ptv_Store::get_mt( $post_id );
		$changed     = false;
		$stats       = array(
			'translated' => 0,
			'skipped'    => 0,
			'chars'      => 0,
		);

		foreach ( $languages ?? self::target_languages() as $lang ) {
			if ( $source === null || $lang === $source ) {
				// Nothing to translate from, or this is the source itself. Drop stale MT.
				if ( isset( $mt[ $lang ] ) ) {
					unset( $mt[ $lang ] );
					$changed = true;
				}
				continue;
			}
			$previous = $mt[ $lang ] ?? array();

			// Three needs, decided separately: the language version (only when PTV
			// has none in this language), the language maps around it and every
			// connection without its own version. A human written version of the
			// entity never stops its maps or connections from being translated.
			$own    = ! empty( $versions[ $lang ] );
			$unit   = $own ? self::maps_only( $previous ) : $previous;
			$result = $this->translate_unit( $post_type, $data, $own ? array() : $versions[ $source ], $source, $lang, $unit );
			if ( is_wp_error( $result ) ) {
				return $this->bail( $post_id, $mt, $changed, $result );
			}
			[$entry, $sent] = $result;

			// Store what has been paid for right away, so a failure further down
			// (a connection, the budget) never throws away a finished translation.
			$entry['source'] = $source;
			if ( ! empty( $previous['connections'] ) ) {
				$entry['connections'] = $previous['connections'];
			}
			$entry['translated_at'] = $sent > 0 ? time() : ( $previous['translated_at'] ?? time() );
			$mt[ $lang ]            = $entry;

			$kept_connections = array();
			foreach ( $connections as $connection ) {
				$channel_id = (string) ( $connection['serviceChannelContentId'] ?? '' );
				$cversions  = (array) ( $connection['languageVersions'] ?? array() );
				$csource    = self::source_language( $cversions, false );
				if ( $channel_id === '' || ! empty( $cversions[ $lang ] ) ) {
					continue;
				}
				$existing = $previous['connections'][ $channel_id ] ?? array();
				$cresult  = $this->translate_unit( self::CONNECTION, $connection, $csource ? $cversions[ $csource ] : array(), $csource ?? $source, $lang, $existing );
				if ( is_wp_error( $cresult ) ) {
					return $this->bail( $post_id, $mt, $changed || self::differs( $mt[ $lang ], $previous ), $cresult );
				}
				[$centry, $cn] = $cresult;
				if ( $centry['fields'] || $centry['maps'] ) {
					$kept_connections[ $channel_id ]           = $centry;
					$mt[ $lang ]['connections'][ $channel_id ] = $centry;
				}
				$sent += $cn;
			}
			// Connections that no longer exist, or now have their own version, lose their translations.
			$entry = $mt[ $lang ];
			unset( $entry['connections'] );
			if ( $kept_connections ) {
				$entry['connections'] = $kept_connections;
			}
			if ( $sent > 0 ) {
				$entry['translated_at'] = time();
			}

			if ( ! $entry['fields'] && ! $entry['maps'] && ! $kept_connections ) {
				unset( $mt[ $lang ] );
			} else {
				$mt[ $lang ] = $entry;
			}
			// Compare with what was stored, not with the copy updated above: copied
			// values (a new phone number, email or URL) cost no characters but must be saved.
			if ( self::differs( $mt[ $lang ] ?? null, $previous ?: null ) ) {
				$changed = true;
			}
			$stats['chars'] += $sent;
			if ( $sent > 0 ) {
				++$stats['translated'];
			} elseif ( isset( $mt[ $lang ] ) ) {
				++$stats['skipped'];
			}
		}

		if ( $changed ) {
			Ptv_Store::set_mt( $post_id, $mt );
		}
		return $stats;
	}

	/**
	 * The map part of a stored translation unit: what is still useful when PTV
	 * has its own version of the entity in that language.
	 */
	/**
	 * Whether two stored translation entries differ. Key order does not
	 * matter, values compare strictly: a loose == would also call two
	 * different "0e..." hashes equal.
	 */
	private static function differs( mixed $a, mixed $b ): bool {
		return self::key_sorted( $a ) !== self::key_sorted( $b );
	}

	private static function key_sorted( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( self::class, 'key_sorted' ), $value );
	}

	private static function maps_only( array $unit ): array {
		return array(
			'maps'   => (array) ( $unit['maps'] ?? array() ),
			'hashes' => array_filter( (array) ( $unit['hashes'] ?? array() ), static fn( $key ) => str_starts_with( (string) $key, 'm:' ), ARRAY_FILTER_USE_KEY ),
		);
	}

	private function bail( int $post_id, array $mt, bool $changed, WP_Error $error ): WP_Error {
		if ( $changed ) {
			Ptv_Store::set_mt( $post_id, $mt );
		}
		return $error;
	}

	/**
	 * Translate one unit: a language version (fields, nested strings) plus the
	 * language maps in the surrounding data.
	 *
	 * @return array{0: array{fields: array, maps: array, hashes: array}, 1: int}|WP_Error [entry, chars sent]
	 */
	private function translate_unit( string $type, array $data, array $version, string $source, string $target, array $existing ): array|WP_Error {
		$fields  = (array) ( $existing['fields'] ?? array() );
		$maps    = (array) ( $existing['maps'] ?? array() );
		$nested  = (array) ( $existing['nested'] ?? array() ); // path => translated string inside the version
		$hashes  = (array) ( $existing['hashes'] ?? array() );
		$pending = array(); // key => [kind, source text]

		foreach ( self::PLAIN_FIELDS[ $type ] ?? array() as $key ) {
			$text = $version[ $key ] ?? null;
			if ( ! is_string( $text ) || trim( $text ) === '' ) {
				unset( $fields[ $key ], $hashes[ $key ] );
				continue;
			}
			if ( ( $hashes[ $key ] ?? '' ) !== md5( $text ) || ! isset( $fields[ $key ] ) ) {
				$pending[ $key ] = array( 'field', $text );
				$hashes[ $key ]  = md5( $text );
			}
		}
		foreach ( self::RICH_FIELDS[ $type ] ?? array() as $key ) {
			$text = $version[ $key ] ?? null;
			if ( $key === 'description' && $type === Ptv_Store::CPT_SERVICE ) {
				$text = Ptv_Renderer::strip_leading_summary( $text, $version['summary'] ?? null );
			}
			if ( ! is_string( $text ) || trim( $text ) === '' ) {
				unset( $fields[ $key ], $hashes[ $key ] );
				continue;
			}
			if ( ( $hashes[ $key ] ?? '' ) !== md5( $text ) || ! isset( $fields[ $key ] ) ) {
				$pending[ $key ] = array( 'field', Ptv_Markdown::to_html( $text ) );
				$hashes[ $key ]  = md5( $text );
			}
		}
		// Everything else in the version is copied so the machine version is complete.
		foreach ( $version as $key => $value ) {
			if ( ! in_array( $key, self::PLAIN_FIELDS[ $type ] ?? array(), true ) && ! in_array( $key, self::RICH_FIELDS[ $type ] ?? array(), true ) && $key[0] !== '_' ) {
				$fields[ $key ] = $value;
			}
		}
		foreach ( self::NESTED_FIELDS[ $type ] ?? array() as $pattern ) {
			foreach ( self::collect( $version, explode( '.', $pattern ) ) as [$keys, $text] ) {
				if ( ! is_string( $text ) || trim( $text ) === '' ) {
					continue;
				}
				$path = implode( '.', $keys );
				if ( ( $hashes[ 'n:' . $path ] ?? '' ) === md5( $text ) && isset( $nested[ $path ] ) ) {
					self::set_path( $fields, $keys, $nested[ $path ] ); // re-apply cached translation over the copied source
					continue;
				}
				$pending[ 'n:' . $path ] = array( 'nested', $text );
				$hashes[ 'n:' . $path ]  = md5( $text );
			}
		}
		foreach ( self::MAP_FIELDS[ $type ] ?? array() as $pattern ) {
			foreach ( self::collect( $data, explode( '.', $pattern ) ) as [$keys, $map] ) {
				if ( ! is_array( $map ) ) {
					continue;
				}
				$text = Ptv_Lang::pick_text( $map, $source );
				$path = implode( '.', $keys );
				if ( $text === '' || ! empty( $map[ $target ] ) ) {
					unset( $maps[ $path ], $hashes[ 'm:' . $path ] );
					continue;
				}
				if ( ( $hashes[ 'm:' . $path ] ?? '' ) !== md5( $text ) || ! isset( $maps[ $path ] ) ) {
					$pending[ 'm:' . $path ] = array( 'map', $text );
					$hashes[ 'm:' . $path ]  = md5( $text );
				}
			}
		}

		$sent = 0;
		if ( $pending ) {
			$sent = array_sum( array_map( static fn( $p ) => mb_strlen( $p[1] ), $pending ) );
			if ( $this->budget > 0 && $this->chars_used + $sent > $this->budget ) {
				return new WP_Error( 'ptv_mt_budget', sprintf( 'Translation budget exhausted (%d of %d characters used).', $this->chars_used, $this->budget ) );
			}
			if ( $this->should_stop && ( $this->should_stop )() ) {
				return new WP_Error( self::INTERRUPTED, 'Translation paused before the next DeepL request.' );
			}
			$translated = $this->translate_strings( array_map( static fn( $p ) => $p[1], array_values( $pending ) ), $source, $target );
			if ( is_wp_error( $translated ) ) {
				return $translated;
			}
			$this->chars_used += $sent;
			Ptv_Logger::log(
				'Translated',
				array(
					'type'    => $type,
					'target'  => $target,
					'strings' => count( $pending ),
					'chars'   => $sent,
					'total'   => $this->chars_used,
				)
			);
			$i = 0;
			foreach ( $pending as $key => [$kind, $_] ) {
				$value = (string) ( $translated[ $i++ ] ?? '' );
				if ( $kind === 'field' ) {
					$fields[ $key ] = $value;
				} elseif ( $kind === 'nested' ) {
					$nested[ substr( $key, 2 ) ] = $value;
					self::set_path( $fields, explode( '.', substr( $key, 2 ) ), $value );
				} else {
					$maps[ substr( $key, 2 ) ] = $value;
				}
			}
		}

		return array(
			array(
				'fields' => $fields,
				'maps'   => $maps,
				'nested' => $nested,
				'hashes' => $hashes,
			),
			$sent,
		);
	}

	/**
	 * Translate a list of strings. Public so labels and CLI can use it.
	 *
	 * @param string[] $strings
	 * @return string[]|WP_Error
	 */
	public function translate_strings( array $strings, string $source, string $target ): array|WP_Error {
		if ( $this->unavailable ) {
			return $this->unavailable;
		}
		$strings = array_values( $strings );
		if ( ! $strings ) {
			return array();
		}
		$target_lang = $this->pll_language( $target );
		if ( ! $target_lang ) {
			return new WP_Error( 'ptv_mt_no_language', sprintf( 'Language "%s" is not configured in Polylang.', $target ) );
		}
		$source_lang = $this->pll_language( $source );

		// Translations keys entries by their text, so identical strings collapse into one
		// entry. Send each distinct string once and map the results back by text.
		$unique       = array_values( array_unique( $strings ) );
		$translations = new Translations();
		foreach ( $unique as $text ) {
			$translations->add_entry( new Translation_Entry( array( 'singular' => $text ) ) );
		}
		$this->requests += (int) ceil( count( $unique ) / 50 );
		$result          = $this->service->get_client()->translate( $translations, $target_lang, $source_lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$by_text = array();
		foreach ( $result->entries as $entry ) {
			$by_text[ (string) $entry->singular ] = (string) ( $entry->translations[0] ?? '' );
		}
		$out = array();
		foreach ( $strings as $text ) {
			if ( ! isset( $by_text[ $text ] ) ) {
				return new WP_Error( 'ptv_mt_incomplete', 'Machine translation returned an incomplete result.' );
			}
			$out[] = $by_text[ $text ];
		}
		return $out;
	}

	/**
	 * Translate the UI label set into a language once and cache it.
	 *
	 * @return true|WP_Error
	 */
	public function ensure_labels( string $lang ): true|WP_Error {
		if ( in_array( $lang, Ptv_Lang::BUILTIN_LABEL_LANGUAGES, true ) ) {
			return true;
		}
		$existing = get_option( 'ptv_labels_' . $lang, array() );
		$existing = is_array( $existing ) ? $existing : array();
		$missing  = array_diff_key( Ptv_Lang::label_set( 'en' ), $existing );
		if ( ! $missing ) {
			return true;
		}
		// Check the cost before sending, like translate_unit(): labels share the run's budget.
		$cost = array_sum( array_map( 'mb_strlen', $missing ) );
		if ( $this->budget > 0 && $this->chars_used + $cost > $this->budget ) {
			return new WP_Error( 'ptv_mt_budget', sprintf( 'Translation budget exhausted: %d characters of UI labels do not fit (%d of %d characters used).', $cost, $this->chars_used, $this->budget ) );
		}
		$result = $this->translate_strings( array_values( $missing ), 'en', $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$this->chars_used += $cost;
		update_option( 'ptv_labels_' . $lang, array_combine( array_keys( $missing ), $result ) + $existing, false );
		return true;
	}

	/* ------------------------------------------------------------ helpers */

	/** Prefer Finnish as source, then any PTV language present. */
	public static function source_language( array $versions, bool $require_name = true ): ?string {
		foreach ( array_merge( array( 'fi' ), Ptv_Lang::PTV_LANGUAGES ) as $lang ) {
			if ( ! empty( $versions[ $lang ] ) && is_array( $versions[ $lang ] ) && ( ! $require_name || ! empty( $versions[ $lang ]['name'] ) ) ) {
				return $lang;
			}
		}
		return null;
	}

	/** @return PLL_Language|null */
	protected function pll_language( string $slug ): ?object {
		$language = PLL()->model->get_language( $slug );
		return $language ?: null;
	}

	/**
	 * Collect values matching a dotted pattern with * wildcards.
	 *
	 * @return array<int, array{0: string[], 1: mixed}> [path keys, value] pairs.
	 */
	public static function collect( array $data, array $pattern, array $prefix = array() ): array {
		if ( ! $pattern ) {
			return array( array( $prefix, $data ) );
		}
		$segment = array_shift( $pattern );
		$found   = array();
		if ( $segment === '*' ) {
			foreach ( $data as $key => $value ) {
				if ( ! $pattern ) {
					$found[] = array( array_merge( $prefix, array( (string) $key ) ), $value );
				} elseif ( is_array( $value ) ) {
					$found = array_merge( $found, self::collect( $value, $pattern, array_merge( $prefix, array( (string) $key ) ) ) );
				}
			}
			return $found;
		}
		if ( ! array_key_exists( $segment, $data ) ) {
			return array();
		}
		if ( ! $pattern ) {
			return array( array( array_merge( $prefix, array( $segment ) ), $data[ $segment ] ) );
		}
		return is_array( $data[ $segment ] ) ? self::collect( $data[ $segment ], $pattern, array_merge( $prefix, array( $segment ) ) ) : array();
	}

	/** @return mixed|null */
	public static function get_path( array $data, array $keys ): mixed {
		$cursor = $data;
		foreach ( $keys as $key ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $key, $cursor ) ) {
				return null;
			}
			$cursor = $cursor[ $key ];
		}
		return $cursor;
	}

	public static function set_path( array &$data, array $keys, $value ): void {
		$cursor = &$data;
		foreach ( $keys as $key ) {
			if ( ! isset( $cursor[ $key ] ) || ! is_array( $cursor[ $key ] ) ) {
				$cursor[ $key ] = array();
			}
			$cursor = &$cursor[ $key ];
		}
		$cursor = $value;
	}
}
