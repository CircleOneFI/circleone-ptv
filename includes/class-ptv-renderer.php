<?php

/**
 * Renders a PTV service (with its general description and channels) as HTML.
 *
 * Processing rules implemented here, from the PTV v12 documentation:
 *  - General description fields are shown as part of the service; the
 *    service's own text supplements them (service text after GD text).
 *  - Connection (liitos) extra information overrides the channel's own
 *    service hours and contact details when present.
 *  - Only connected channels are shown, never GD channel suggestions.
 *
 * @package WpPtvBlocks
 */

if (! defined('ABSPATH')) {
	exit;
}

final class Ptv_Renderer
{
	/** Default group order: short channels first, service locations (often dozens) last. */
	public const CHANNEL_ORDER = array('EService', 'WebPage', 'TelephoneService', 'PrintableForm', 'ServiceLocation');

	public static function default_attributes(): array
	{
		return array(
			'serviceId'            => '',
			'showTitle'            => true,
			'headingLevel'         => 2,
			'showSummary'          => true,
			'showDescription'      => true,
			'showUserInstructions' => true,
			'showConditions'       => true,
			'showCharge'           => true,
			'showLegislation'      => false,
			'showChannels'         => true,
			'channelTypes'         => self::CHANNEL_ORDER,
			'channelTypeOrder'     => self::CHANNEL_ORDER,
			'showOrganization'     => false,
			'showArea'             => true,
			'showUpdatedAt'        => true,
		) + Ptv_Channel_Renderer::DEFAULTS;
	}

	/**
	 * Render a service block.
	 */
	public static function render(array $attributes, string $wrapper_attributes = ''): string
	{
		$atts = array_merge(self::default_attributes(), $attributes);
		$lang = Ptv_Lang::resolve();

		if (empty($atts['serviceId'])) {
			return self::notice(Ptv_Lang::label('no_service_selected', $lang), $wrapper_attributes);
		}

		$entity = Ptv_Store::get_entity(Ptv_Store::CPT_SERVICE, (string) $atts['serviceId']);
		if (! $entity) {
			return self::notice(Ptv_Lang::label('service_not_found', $lang), $wrapper_attributes);
		}
		$service = Ptv_Translator::apply($entity['data'], $entity['mt']);

		$gd = null;
		if (! empty($service['generalDescriptionContentId'])) {
			$gd = Ptv_Store::get_entity(Ptv_Store::CPT_GD, (string) $service['generalDescriptionContentId']);
		}
		$connections = array();
		foreach (Ptv_Store::get_connections($entity['post_id']) as $connection) {
			$connections[] = Ptv_Translator::apply_connection($connection, $entity['mt']);
		}

		$html = self::render_service($service, $gd ? $gd['data'] : null, $connections, $atts, $lang, $entity['mt'], $gd ? $gd['mt'] : array());
		return '<div ' . $wrapper_attributes . '>' . $html . '</div>';
	}

	/**
	 * @param array $service_mt Machine translations of the service (lang => entry).
	 * @param array $gd_mt      Machine translations of the general description.
	 */
	private static function render_service(array $service, ?array $gd, array $connections, array $atts, string $lang, array $service_mt = array(), array $gd_mt = array()): string
	{
		$sv   = Ptv_Lang::pick_version($service['languageVersions'] ?? null, $lang, $service_mt) ?? array();
		$gv   = $gd ? (Ptv_Lang::pick_version($gd['languageVersions'] ?? null, $lang, $gd_mt) ?? array()) : array();
		$h    = max(1, min(6, (int) $atts['headingLevel']));
		$sub  = min(6, $h + 1);
		$out  = '';

		if (! empty($sv['_machine']) || ! empty($gv['_machine'])) {
			/** Hide the machine translation notice with add_filter('ptv_show_machine_translation_notice', '__return_false'). */
			if (apply_filters('ptv_show_machine_translation_notice', true, $service, $lang)) {
				$out .= '<p class="ptv-service__machine-notice ptv-muted">' . esc_html(Ptv_Lang::label('machine_translated', $lang)) . '</p>';
			}
		}

		$name = (string) ($sv['name'] ?? $gv['name'] ?? '');
		if ($atts['showTitle'] && $name !== '') {
			$alt  = (string) ($sv['alternativeName'] ?? '');
			$out .= sprintf(
				'<h%1$d class="ptv-service__title">%2$s%3$s</h%1$d>',
				$h,
				esc_html($name),
				$alt !== '' && $alt !== $name ? ' <span class="ptv-service__alternative-name">(' . esc_html($alt) . ')</span>' : ''
			);
		}

		if ($atts['showSummary'] && ! empty($sv['summary'])) {
			$out .= '<p class="ptv-service__summary">' . esc_html((string) $sv['summary']) . '</p>';
		}

		if ($atts['showDescription']) {
			$description = self::strip_leading_summary($sv['description'] ?? null, $atts['showSummary'] ? ($sv['summary'] ?? null) : null);
			$out .= self::text_section('description', array(array($gv['description'] ?? null, $gv), array($description, $sv)), $lang, $sub, false);
		}
		if ($atts['showUserInstructions']) {
			$out .= self::text_section('user_instructions', array(array($gv['userInstructions'] ?? null, $gv), array($sv['userInstructions'] ?? null, $sv)), $lang, $sub, true);
		}
		if ($atts['showConditions']) {
			$out .= self::text_section('conditions', array(array($gv['conditions'] ?? null, $gv), array($sv['conditions'] ?? null, $sv)), $lang, $sub, true);
		}
		// Permit and professional qualification services carry three extra text fields.
		foreach (array('processing_time' => 'processingTimeAdditionalInformation', 'deadline' => 'deadlineAdditionalInformation', 'validity_time' => 'validityTimeAdditionalInformation') as $label_key => $field) {
			if ($atts['showConditions']) {
				$out .= self::text_section($label_key, array(array($sv[$field] ?? null, $sv)), $lang, $sub, true);
			}
		}
		if ($atts['showCharge']) {
			$out .= self::charge_section($service, $gd, $sv, $gv, $lang, $sub);
		}
		if ($atts['showLegislation']) {
			$out .= self::legislation_section(array_merge((array) ($gv['legislationLinks'] ?? array()), (array) ($sv['legislationLinks'] ?? array())), $lang, $sub);
		}
		if ($atts['showDescription'] && ! empty($gv['backgroundDescription'])) {
			$out .= self::text_section('background', array(array($gv['backgroundDescription'], $gv)), $lang, $sub, true);
		}

		$meta = '';
		if ($atts['showServiceLanguages']) {
			$meta .= Ptv_Html::meta_line('service_languages', Ptv_Codes::names('language', (array) ($service['serviceLanguages'] ?? array()), $lang), $lang);
		}
		if ($atts['showArea']) {
			$meta .= Ptv_Html::meta_line('area', self::area_text($service['area'] ?? null, $lang), $lang);
		}
		if ($meta !== '') {
			$out .= '<div class="ptv-service__meta">' . $meta . '</div>';
		}

		if ($atts['showChannels'] && $connections) {
			$out .= self::channels_section($connections, $atts, $lang, $sub);
		}

		if ($atts['showOrganization']) {
			$out .= self::organizations_section($service, $lang);
		}
		if ($atts['showUpdatedAt'] && ! empty($service['publishedAt'])) {
			$date = Ptv_Hours::date((string) $service['publishedAt'], $lang);
			if ($date !== '') {
				$out .= '<p class="ptv-service__updated ptv-muted">' . esc_html(Ptv_Lang::label('updated_at', $lang) . ' ' . $date) . '</p>';
			}
		}

		return '<article class="ptv-service" lang="' . esc_attr($lang) . '" data-ptv-service="' . esc_attr((string) ($service['contentId'] ?? '')) . '">' . $out . '</article>';
	}

	/* ------------------------------------------------------------ sections */

	/**
	 * PTV authors often paste the summary as the first paragraph of the
	 * description. When the summary is shown separately, drop that duplicate.
	 */
	public static function strip_leading_summary(?string $description, ?string $summary): ?string
	{
		if (! is_string($description) || ! is_string($summary) || trim($summary) === '') {
			return $description;
		}
		$text = ltrim($description);
		$lead = trim($summary);
		if (str_starts_with($text, $lead)) {
			$rest = substr($text, strlen($lead));
			if ($rest === '' || preg_match('/^\s*\n/', $rest)) {
				return ltrim($rest);
			}
		}
		return $description;
	}

	/**
	 * @param array<int, array{0: string|null, 1: array}> $texts [text, version] pairs, GD first, service second.
	 */
	private static function text_section(string $label_key, array $texts, string $lang, int $h, bool $with_heading): string
	{
		$html = '';
		foreach ($texts as [$text, $version]) {
			$html .= Ptv_Html::rich($text, $version);
		}
		if ($html === '') {
			return '';
		}
		$heading = $with_heading ? sprintf('<h%1$d class="ptv-service__heading">%2$s</h%1$d>', $h, esc_html(Ptv_Lang::label($label_key, $lang))) : '';
		return '<section class="ptv-service__section ptv-service__section--' . esc_attr(str_replace('_', '-', $label_key)) . '">' . $heading . $html . '</section>';
	}

	private static function charge_section(array $service, ?array $gd, array $sv, array $gv, string $lang, int $h): string
	{
		$type    = $service['chargeType'] ?? ($gd['chargeType'] ?? null);
		$info    = Ptv_Html::rich($gv['chargeTypeAdditionalInformation'] ?? null, $gv) . Ptv_Html::rich($sv['chargeTypeAdditionalInformation'] ?? null, $sv);
		$voucher = self::voucher_line($sv['voucher'] ?? null, $lang);
		if (! $type && $info === '' && $voucher === '') {
			return '';
		}
		$line = '';
		if ($type === 'Free') {
			$line = Ptv_Lang::label('charge_free', $lang);
		} elseif ($type === 'Charged') {
			$line = Ptv_Lang::label('charge_charged', $lang);
		}
		return '<section class="ptv-service__section ptv-service__section--charge">'
			. sprintf('<h%1$d class="ptv-service__heading">%2$s</h%1$d>', $h, esc_html(Ptv_Lang::label('charge', $lang)))
			. ($line !== '' ? '<p>' . esc_html($line) . '</p>' : '')
			. $info
			. $voucher
			. '</section>';
	}

	private static function voucher_line($voucher, string $lang): string
	{
		if (! is_array($voucher)) {
			return '';
		}
		$type = (string) ($voucher['voucherType'] ?? ($voucher['type'] ?? ''));
		if ($type === 'WithUrl' && ! empty($voucher['urls'])) {
			$links = array();
			foreach ((array) $voucher['urls'] as $link) {
				if (is_array($link) && ! empty($link['url'])) {
					$links[] = Ptv_Html::link((string) $link['url'], (string) ($link['name'] ?: $link['url']))
						. (! empty($link['additionalInformation']) ? ' <span class="ptv-muted">' . esc_html((string) $link['additionalInformation']) . '</span>' : '');
				}
			}
			return $links ? '<p class="ptv-service__voucher"><span class="ptv-label">' . esc_html(Ptv_Lang::label('voucher', $lang)) . '</span> ' . implode(', ', $links) . '</p>' : '';
		}
		if ($type === 'WithAdditionalInformation' && ! empty($voucher['additionalInformation'])) {
			return '<p class="ptv-service__voucher"><span class="ptv-label">' . esc_html(Ptv_Lang::label('voucher', $lang)) . '</span> ' . esc_html((string) $voucher['additionalInformation']) . '</p>';
		}
		return '';
	}

	private static function area_text($area, string $lang): string
	{
		if (! is_array($area) || empty($area['areaType'])) {
			return '';
		}
		$type = (string) $area['areaType'];
		if ($type !== 'LimitedArea') {
			return Ptv_Lang::label('area_' . $type, $lang);
		}
		$names = array();
		foreach (array('municipality' => 'municipalities', 'region' => 'regions', 'wellbeing' => 'wellbeingServicesCounties') as $list => $key) {
			foreach ((array) ($area[$key] ?? array()) as $code) {
				$names[] = Ptv_Codes::name($list, (string) $code, $lang);
			}
		}
		return implode(', ', array_unique($names));
	}

	private static function organizations_section(array $service, string $lang): string
	{
		$main  = (string) ($service['organizationContentId'] ?? '');
		$lines = '';
		if ($main !== '') {
			$lines .= Ptv_Html::meta_line('responsible_org', self::organization_name($main, $lang), $lang);
		}
		$others = array();
		foreach ((array) ($service['otherResponsibleOrganizations'] ?? array()) as $id) {
			$others[] = self::organization_name((string) $id, $lang);
		}
		$lines .= Ptv_Html::meta_line('other_responsible_orgs', implode(', ', array_filter(array_unique($others))), $lang);

		$producers = array();
		$p         = (array) ($service['producers'] ?? array());
		foreach (array('selfProducedProducers', 'procuredProducers', 'otherProducers') as $group) {
			foreach ((array) ($p[$group]['organizations'] ?? array()) as $id) {
				if ((string) $id !== $main) {
					$producers[] = self::organization_name((string) $id, $lang);
				}
			}
			foreach ((array) ($p[$group]['other'] ?? array()) as $other) {
				if (is_array($other)) {
					$producers[] = Ptv_Lang::pick_text($other['name'] ?? null, $lang);
				}
			}
		}
		$lines .= Ptv_Html::meta_line('producers', implode(', ', array_filter(array_unique($producers))), $lang);

		return $lines !== '' ? '<div class="ptv-service__organizations">' . $lines . '</div>' : '';
	}

	private static function legislation_section(array $links, string $lang, int $h): string
	{
		$items = '';
		foreach ($links as $link) {
			if (! is_array($link) || empty($link['url'])) {
				continue;
			}
			$items .= '<li>' . Ptv_Html::link((string) $link['url'], (string) ($link['name'] ?? $link['url'])) . '</li>';
		}
		if ($items === '') {
			return '';
		}
		return '<section class="ptv-service__section ptv-service__section--legislation">'
			. sprintf('<h%1$d class="ptv-service__heading">%2$s</h%1$d>', $h, esc_html(Ptv_Lang::label('legislation', $lang)))
			. '<ul>' . $items . '</ul></section>';
	}

	private static function channels_section(array $connections, array $atts, string $lang, int $h): string
	{
		$allowed = (array) $atts['channelTypes'];
		// Configured order first, then any type the configuration left out, in default order.
		$order   = array_values(array_unique(array_merge(
			array_intersect((array) $atts['channelTypeOrder'], self::CHANNEL_ORDER),
			self::CHANNEL_ORDER
		)));
		$groups  = array_fill_keys($order, array());

		foreach ($connections as $connection) {
			if (! is_array($connection) || empty($connection['serviceChannelContentId'])) {
				continue;
			}
			$entity = Ptv_Store::get_entity(Ptv_Store::CPT_CHANNEL, (string) $connection['serviceChannelContentId']);
			if (! $entity) {
				continue;
			}
			$channel = Ptv_Translator::apply($entity['data'], $entity['mt']);
			$type    = (string) ($channel['serviceChannelType'] ?? '');
			if (! isset($groups[$type]) || ! in_array($type, $allowed, true)) {
				continue;
			}
			$groups[$type][] = array('channel' => $channel, 'connection' => $connection, 'mt' => $entity['mt']);
		}

		$out = '';
		foreach ($groups as $type => $entries) {
			if (! $entries) {
				continue;
			}
			usort($entries, static fn($a, $b) => strcasecmp(Ptv_Channel_Renderer::name($a['channel'], $lang, $a['mt']), Ptv_Channel_Renderer::name($b['channel'], $lang, $b['mt'])));
			$out .= '<div class="ptv-channels__group ptv-channels__group--' . esc_attr(strtolower($type)) . '">';
			$out .= sprintf('<h%1$d class="ptv-channels__type">%2$s</h%1$d>', min(6, $h + 1), esc_html(Ptv_Lang::label('channel_' . $type, $lang)));
			foreach ($entries as $entry) {
				$out .= Ptv_Channel_Renderer::render($entry['channel'], $entry['connection'], $lang, $atts, min(6, $h + 2), $entry['mt']);
			}
			$out .= '</div>';
		}
		if ($out === '') {
			return '';
		}
		return '<section class="ptv-service__section ptv-service__section--channels ptv-channels">'
			. sprintf('<h%1$d class="ptv-service__heading">%2$s</h%1$d>', $h, esc_html(Ptv_Lang::label('channels', $lang)))
			. $out . '</section>';
	}

	/* ------------------------------------------------------------ helpers */

	/** @var callable|null Returns the API client used for organisation names; tests inject a fake here. */
	public static $client_factory = null;

	/** Organisation name by content id, fetched once a day per language. */
	private static function organization_name(string $org_id, string $lang): string
	{
		$cache_key = 'ptv_org_' . md5($org_id . $lang);
		$cached    = get_transient($cache_key);
		if (is_string($cached)) {
			return $cached;
		}
		$client = self::$client_factory ? (self::$client_factory)() : new Ptv_Api_Client();
		$org    = $client->get_organization($org_id);
		$name   = '';
		if (! is_wp_error($org)) {
			$v    = Ptv_Lang::pick_version($org['languageVersions'] ?? null, $lang) ?? array();
			$name = (string) ($v['name'] ?? '');
		}
		set_transient($cache_key, $name, DAY_IN_SECONDS);
		return $name;
	}

	private static function notice(string $message, string $wrapper_attributes): string
	{
		return '<div ' . $wrapper_attributes . '><p class="ptv-service__notice">' . esc_html($message) . '</p></div>';
	}
}
