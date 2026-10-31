<?php

/**
 * Machine translation of PTV content through Polylang Pro's DeepL client.
 *
 * See docs/adr/0003. The plugin has no DeepL key of its own: it asks Polylang
 * Pro for the active machine translation service. Translations are stored per
 * entity in post meta (`_ptv_mt`) keyed by language, with a hash of each source
 * text so unchanged texts are never sent again. Formatted (Markdown) fields are
 * converted to HTML before translation because the client uses DeepL's HTML
 * tag handling; the stored translation is therefore HTML.
 *
 * @package WpPtvBlocks
 */

if (! defined('ABSPATH')) {
	exit;
}

final class Ptv_Translator
{
	/** Plain text fields per entity type, in display order. */
	private const PLAIN_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array('name', 'alternativeName', 'summary'),
		Ptv_Store::CPT_GD      => array('name'),
		Ptv_Store::CPT_CHANNEL => array('name', 'alternativeName', 'summary'),
	);

	/** Markdown fields per entity type. */
	private const RICH_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array('description', 'userInstructions', 'conditions', 'chargeTypeAdditionalInformation', 'processingTimeAdditionalInformation', 'deadlineAdditionalInformation', 'validityTimeAdditionalInformation'),
		Ptv_Store::CPT_GD      => array('description', 'userInstructions', 'conditions', 'chargeTypeAdditionalInformation', 'backgroundDescription'),
		Ptv_Store::CPT_CHANNEL => array('description'),
	);

	/** Fields copied without translation so the machine version is complete. */
	private const COPY_FIELDS = array(
		Ptv_Store::CPT_SERVICE => array('legislationLinks', 'freelyAssignedKeywords', 'voucher'),
		Ptv_Store::CPT_GD      => array('legislationLinks', 'freelyAssignedKeywords'),
		Ptv_Store::CPT_CHANNEL => array('isAlternativeNamePrimary', 'accessibilityClassificationLevel', 'webAddress', 'attachmentLinks', 'supportEmails', 'supportPhoneNumbers', 'contactEmails', 'contactFaxNumbers', 'contactWebPages', 'contactPhoneNumbers', 'phoneNumbers', 'formIdentifier', 'formFiles'),
	);

	private int $chars_used  = 0;
	private int $chars_taken = 0;
	private int $requests    = 0;
	private int $budget;

	/** @var object|null Polylang Pro machine translation service. */
	private $service = null;

	private ?WP_Error $unavailable = null;

	public function __construct(?int $budget = null)
	{
		$this->budget = $budget ?? (int) Ptv_Settings::get('translation_char_budget');
		$this->service = self::active_service();
		if (! $this->service) {
			$this->unavailable = new WP_Error('ptv_mt_unavailable', 'Polylang Pro machine translation (DeepL) is not enabled.');
		}
	}

	/* ------------------------------------------------------------ availability */

	public static function is_available(): bool
	{
		return self::active_service() !== null;
	}

	/** @return object|null Service_Interface instance when Polylang Pro MT is enabled. */
	private static function active_service()
	{
		if (! function_exists('PLL') || ! class_exists('WP_Syntex\\Polylang_Pro\\Modules\\Machine_Translation\\Factory')) {
			return null;
		}
		try {
			$factory = new \WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Factory(PLL()->model);
			if (! $factory->is_enabled()) {
				return null;
			}
			$service = $factory->get_active_service();
			return $service ?: null;
		} catch (Throwable $e) {
			return null;
		}
	}

	/** DeepL usage as reported by the service: ['character_count' => int, 'character_limit' => int] or WP_Error. */
	public static function usage()
	{
		$service = self::active_service();
		if (! $service) {
			return new WP_Error('ptv_mt_unavailable', 'Machine translation is not enabled.');
		}
		return $service->get_client()->get_usage();
	}

	public function chars_used(): int
	{
		return $this->chars_used;
	}

	/** Characters sent since the last call; resets the counter but not the budget. */
	public function take_chars(): int
	{
		$chars = $this->chars_used - $this->chars_taken;
		$this->chars_taken = $this->chars_used;
		return $chars;
	}

	public function requests(): int
	{
		return $this->requests;
	}

	public function budget_left(): int
	{
		return $this->budget > 0 ? max(0, $this->budget - $this->chars_used) : PHP_INT_MAX;
	}

	/* ------------------------------------------------------------ targets */

	/**
	 * Site languages that need machine translation: every Polylang language
	 * except PTV languages for which... no, except nothing: a PTV language the
	 * entity lacks still needs translation. The per-entity check happens in
	 * translate_entity().
	 *
	 * @return string[]
	 */
	public static function target_languages(): array
	{
		return Ptv_Lang::site_languages();
	}

	/**
	 * Content ids of services referenced by ptv/service blocks in published content.
	 *
	 * @return string[]
	 */
	public static function services_used_in_blocks(): array
	{
		global $wpdb;
		$like = '%' . $wpdb->esc_like('wp:ptv/service') . '%';
		$rows = $wpdb->get_col($wpdb->prepare(
			"SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','draft','future','pending') AND post_type NOT IN ('revision') AND post_content LIKE %s",
			$like
		));
		$ids = array();
		foreach ((array) $rows as $content) {
			if (preg_match_all('/"serviceId"\s*:\s*"([0-9a-f-]{36})"/i', (string) $content, $m)) {
				foreach ($m[1] as $id) {
					$ids[strtolower($id)] = true;
				}
			}
		}
		return array_keys($ids);
	}

	/* ------------------------------------------------------------ translation */

	/**
	 * Translate one stored entity into every target language it lacks.
	 *
	 * @return array{translated:int, skipped:int, chars:int}|WP_Error
	 */
	public function translate_entity(string $post_type, int $post_id, ?array $languages = null)
	{
		if ($this->unavailable) {
			return $this->unavailable;
		}
		$data = Ptv_Store::get_data($post_id);
		if (! $data) {
			return new WP_Error('ptv_mt_no_data', 'Entity has no data.');
		}
		$versions = $data['languageVersions'] ?? array();
		$source   = $this->source_language($versions);
		if ($source === null) {
			return array('translated' => 0, 'skipped' => 0, 'chars' => 0);
		}
		$mt      = Ptv_Store::get_mt($post_id);
		$changed = false;
		$stats   = array('translated' => 0, 'skipped' => 0, 'chars' => 0);

		foreach ($languages ?? self::target_languages() as $lang) {
			if ($lang === $source || ! empty($versions[$lang])) {
				// Human written version exists (or it is the source language). Drop stale MT.
				if (isset($mt[$lang])) {
					unset($mt[$lang]);
					$changed = true;
				}
				continue;
			}
			$result = $this->translate_version($post_type, $versions[$source], $source, $lang, $mt[$lang] ?? array());
			if (is_wp_error($result)) {
				if ($changed) {
					Ptv_Store::set_mt($post_id, $mt);
				}
				return $result;
			}
			[$entry, $sent] = $result;
			if ($sent > 0 || ! isset($mt[$lang])) {
				$mt[$lang] = $entry;
				$changed   = true;
			}
			$stats['chars'] += $sent;
			$sent > 0 ? $stats['translated']++ : $stats['skipped']++;
		}

		if ($changed) {
			Ptv_Store::set_mt($post_id, $mt);
		}
		return $stats;
	}

	/**
	 * Build (or refresh) the machine translated version of one language.
	 *
	 * @param array $existing Previous MT entry for this language (fields + hashes).
	 * @return array{0: array, 1: int}|WP_Error [entry, chars sent]
	 */
	private function translate_version(string $post_type, array $version, string $source, string $target, array $existing)
	{
		$fields  = $existing['fields'] ?? array();
		$hashes  = $existing['hashes'] ?? array();
		$pending = array(); // key => source text (HTML for rich fields)

		foreach (self::PLAIN_FIELDS[$post_type] ?? array() as $key) {
			$text = $version[$key] ?? null;
			if (! is_string($text) || trim($text) === '') {
				unset($fields[$key], $hashes[$key]);
				continue;
			}
			$hash = md5($text);
			if (($hashes[$key] ?? '') !== $hash || ! isset($fields[$key])) {
				$pending[$key] = $text;
				$hashes[$key]  = $hash;
			}
		}
		foreach (self::RICH_FIELDS[$post_type] ?? array() as $key) {
			$text = $version[$key] ?? null;
			if ($key === 'description' && $post_type === Ptv_Store::CPT_SERVICE) {
				// The renderer drops a summary repeated at the start of the description; do the same before translating.
				$text = Ptv_Renderer::strip_leading_summary($text, $version['summary'] ?? null);
			}
			if (! is_string($text) || trim($text) === '') {
				unset($fields[$key], $hashes[$key]);
				continue;
			}
			$hash = md5($text);
			if (($hashes[$key] ?? '') !== $hash || ! isset($fields[$key])) {
				$pending[$key] = Ptv_Markdown::to_html($text);
				$hashes[$key]  = $hash;
			}
		}
		foreach (self::COPY_FIELDS[$post_type] ?? array() as $key) {
			if (array_key_exists($key, $version)) {
				$fields[$key] = $version[$key];
			}
		}
		// Link names are short and worth translating.
		foreach (array('legislationLinks', 'attachmentLinks') as $key) {
			if (! empty($version[$key]) && is_array($version[$key])) {
				foreach ($version[$key] as $i => $link) {
					if (is_array($link) && ! empty($link['name'])) {
						$pkey = $key . '.' . $i . '.name';
						$hash = md5((string) $link['name']);
						if (($hashes[$pkey] ?? '') !== $hash) {
							$pending[$pkey] = (string) $link['name'];
							$hashes[$pkey]  = $hash;
						}
					}
				}
			}
		}

		$sent = 0;
		if ($pending) {
			$sent = array_sum(array_map('strlen', $pending));
			if ($this->budget > 0 && $this->chars_used + $sent > $this->budget) {
				return new WP_Error('ptv_mt_budget', sprintf('Translation budget exhausted (%d of %d characters used).', $this->chars_used, $this->budget));
			}
			$translated = $this->translate_strings(array_values($pending), $source, $target);
			if (is_wp_error($translated)) {
				return $translated;
			}
			$this->chars_used += $sent;
			foreach (array_keys($pending) as $i => $key) {
				$value = (string) ($translated[$i] ?? '');
				if (str_contains($key, '.')) {
					[$list, $index, $prop] = explode('.', $key, 3);
					if (isset($fields[$list][(int) $index])) {
						$fields[$list][(int) $index][$prop] = $value;
					}
				} else {
					$fields[$key] = $value;
				}
			}
		}

		return array(
			array(
				'fields'        => $fields,
				'hashes'        => $hashes,
				'source'        => $source,
				'translated_at' => $sent > 0 ? time() : ($existing['translated_at'] ?? time()),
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
	public function translate_strings(array $strings, string $source, string $target)
	{
		if ($this->unavailable) {
			return $this->unavailable;
		}
		$strings = array_values($strings);
		if (! $strings) {
			return array();
		}
		$target_lang = $this->pll_language($target);
		if (! $target_lang) {
			return new WP_Error('ptv_mt_no_language', sprintf('Language "%s" is not configured in Polylang.', $target));
		}
		$source_lang = $this->pll_language($source);

		$translations = new Translations();
		foreach ($strings as $text) {
			$translations->add_entry(new Translation_Entry(array('singular' => $text)));
		}
		$this->requests += (int) ceil(count($strings) / 50);
		$result = $this->service->get_client()->translate($translations, $target_lang, $source_lang);
		if (is_wp_error($result)) {
			return $result;
		}
		$out = array();
		foreach ($result->entries as $entry) {
			$out[] = (string) ($entry->translations[0] ?? '');
		}
		if (count($out) !== count($strings)) {
			return new WP_Error('ptv_mt_incomplete', 'Machine translation returned an incomplete result.');
		}
		return $out;
	}

	/**
	 * Translate the UI label set into a language once and cache it.
	 *
	 * @return true|WP_Error
	 */
	public function ensure_labels(string $lang)
	{
		if (in_array($lang, Ptv_Lang::BUILTIN_LABEL_LANGUAGES, true)) {
			return true;
		}
		$existing = get_option('ptv_labels_' . $lang, array());
		$source   = Ptv_Lang::label_set('en');
		if (is_array($existing) && ! array_diff_key($source, $existing)) {
			return true;
		}
		$keys   = array_keys($source);
		$result = $this->translate_strings(array_values($source), 'en', $lang);
		if (is_wp_error($result)) {
			return $result;
		}
		$this->chars_used += array_sum(array_map('strlen', $source));
		update_option('ptv_labels_' . $lang, array_combine($keys, $result), false);
		return true;
	}

	/* ------------------------------------------------------------ helpers */

	/** Prefer Finnish as source, then any PTV language present. */
	private function source_language(array $versions): ?string
	{
		foreach (array_merge(array('fi'), Ptv_Lang::PTV_LANGUAGES) as $lang) {
			if (! empty($versions[$lang]['name'])) {
				return $lang;
			}
		}
		return null;
	}

	/** @return PLL_Language|null */
	private function pll_language(string $slug)
	{
		$language = PLL()->model->get_language($slug);
		return $language ?: null;
	}
}
