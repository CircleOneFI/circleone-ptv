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
			'showServiceHours'     => true,
			'showChannelDescription' => false,
			'showOrganization'     => false,
			'showServiceLanguages' => true,
			'showArea'             => true,
			'showUpdatedAt'        => true,
			'accordionChannelTypes' => array('ServiceLocation'),
			'accordionExclusive'   => true,
		);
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
	public static function render_service(array $service, ?array $gd, array $connections, array $atts, string $lang, array $service_mt = array(), array $gd_mt = array()): string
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
			$meta .= self::meta_line('service_languages', self::language_names((array) ($service['serviceLanguages'] ?? array()), $lang), $lang);
		}
		if ($atts['showArea']) {
			$meta .= self::meta_line('area', self::area_text($service['area'] ?? null, $lang), $lang);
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

	/** HTML allowed in machine translated rich text (output of Ptv_Markdown, translated). */
	public const ALLOWED_HTML = array(
		'p' => array(), 'br' => array(), 'strong' => array(), 'em' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(),
		'h3' => array(), 'h4' => array(), 'h5' => array(), 'h6' => array(),
	);

	/**
	 * Rich text to HTML: Markdown for PTV versions, sanitised HTML for machine translations.
	 */
	public static function rich(?string $text, array $version): string
	{
		if (! is_string($text) || trim($text) === '') {
			return '';
		}
		if (! empty($version['_machine'])) {
			return wp_kses($text, self::ALLOWED_HTML);
		}
		return Ptv_Markdown::to_html($text);
	}

	/**
	 * @param array<int, array{0: string|null, 1: array}> $texts [text, version] pairs, GD first, service second.
	 */
	private static function text_section(string $label_key, array $texts, string $lang, int $h, bool $with_heading): string
	{
		$html = '';
		foreach ($texts as [$text, $version]) {
			$html .= self::rich($text, $version);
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
		$info    = self::rich($gv['chargeTypeAdditionalInformation'] ?? null, $gv) . self::rich($sv['chargeTypeAdditionalInformation'] ?? null, $sv);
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
					$links[] = self::link((string) $link['url'], (string) ($link['name'] ?: $link['url']))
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

	private static function meta_line(string $label_key, string $value, string $lang): string
	{
		if ($value === '') {
			return '';
		}
		return '<div class="ptv-meta ptv-meta--' . esc_attr(str_replace('_', '-', $label_key)) . '"><span class="ptv-label">' . esc_html(Ptv_Lang::label($label_key, $lang)) . '</span> ' . esc_html($value) . '</div>';
	}

	/** @param string[] $codes */
	public static function language_names(array $codes, string $lang): string
	{
		$names = array();
		foreach ($codes as $code) {
			$names[] = Ptv_Codes::name('language', (string) $code, $lang);
		}
		return implode(', ', array_unique($names));
	}

	public static function area_text($area, string $lang): string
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
			$lines .= self::meta_line('responsible_org', self::organization_name($main, $lang), $lang);
		}
		$others = array();
		foreach ((array) ($service['otherResponsibleOrganizations'] ?? array()) as $id) {
			$others[] = self::organization_name((string) $id, $lang);
		}
		$lines .= self::meta_line('other_responsible_orgs', implode(', ', array_filter(array_unique($others))), $lang);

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
		$lines .= self::meta_line('producers', implode(', ', array_filter(array_unique($producers))), $lang);

		return $lines !== '' ? '<div class="ptv-service__organizations">' . $lines . '</div>' : '';
	}

	private static function legislation_section(array $links, string $lang, int $h): string
	{
		$items = '';
		foreach ($links as $link) {
			if (! is_array($link) || empty($link['url'])) {
				continue;
			}
			$items .= '<li>' . self::link((string) $link['url'], (string) ($link['name'] ?? $link['url'])) . '</li>';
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
			usort($entries, static fn($a, $b) => strcasecmp(self::channel_name($a['channel'], $lang, $a['mt']), self::channel_name($b['channel'], $lang, $b['mt'])));
			$out .= '<div class="ptv-channels__group ptv-channels__group--' . esc_attr(strtolower($type)) . '">';
			$out .= sprintf('<h%1$d class="ptv-channels__type">%2$s</h%1$d>', min(6, $h + 1), esc_html(Ptv_Lang::label('channel_' . $type, $lang)));
			foreach ($entries as $entry) {
				$out .= self::render_channel($entry['channel'], $entry['connection'], $atts, $lang, min(6, $h + 2), $entry['mt']);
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

	/* ------------------------------------------------------------ channels */

	public static function channel_name(array $channel, string $lang, array $mt = array()): string
	{
		$v = Ptv_Lang::pick_version($channel['languageVersions'] ?? null, $lang, $mt) ?? array();
		if (! empty($v['isAlternativeNamePrimary']) && ! empty($v['alternativeName'])) {
			return (string) $v['alternativeName'];
		}
		return (string) ($v['name'] ?? '');
	}

	public static function render_channel(array $channel, array $connection, array $atts, string $lang, int $h, array $mt = array()): string
	{
		$type = (string) ($channel['serviceChannelType'] ?? '');
		$cv   = Ptv_Lang::pick_version($channel['languageVersions'] ?? null, $lang, $mt) ?? array();
		$xv   = Ptv_Lang::pick_version($connection['languageVersions'] ?? null, $lang) ?? array();
		$name = self::channel_name($channel, $lang, $mt);

		$body = '';

		// Requirements and accessibility of electronic channels, languages of every channel.
		$chmeta = '';
		if ($type === 'EService') {
			if (($channel['electronicIdentification'] ?? '') === 'Required') {
				$chmeta .= '<li>' . esc_html(Ptv_Lang::label('identification_required', $lang)) . '</li>';
			}
			if (($channel['electronicSignature']['type'] ?? '') === 'Required') {
				$chmeta .= '<li>' . esc_html(Ptv_Lang::label('signature_required', $lang)) . '</li>';
			}
		}
		$level = (string) ($cv['accessibilityClassificationLevel'] ?? '');
		if (in_array($level, array('FullyCompliant', 'PartiallyCompliant', 'NonCompliant'), true)) {
			$chmeta .= '<li>' . esc_html(Ptv_Lang::label('accessibility_' . $level, $lang)) . '</li>';
		}
		if ($chmeta !== '') {
			$body .= '<ul class="ptv-channel__requirements">' . $chmeta . '</ul>';
		}

		// Connection description supplements the channel.
		if (! empty($xv['description'])) {
			$body .= '<div class="ptv-channel__connection-description">' . self::rich((string) $xv['description'], $xv) . '</div>';
		}
		if ($atts['showChannelDescription']) {
			$text = $cv['description'] ?? $cv['summary'] ?? '';
			if (is_string($text) && $text !== '') {
				$body .= '<div class="ptv-channel__description">' . self::rich($text, $cv) . '</div>';
			}
		} elseif (! empty($cv['summary'])) {
			$body .= '<p class="ptv-channel__summary">' . esc_html((string) $cv['summary']) . '</p>';
		}

		// Primary action per channel type.
		if ($type === 'EService' || $type === 'WebPage') {
			$url = $cv['webAddress']['url'] ?? '';
			if ($url) {
				$label = $type === 'EService' ? 'go_to_eservice' : 'go_to_webpage';
				$body .= '<p class="ptv-channel__action">' . self::link((string) $url, Ptv_Lang::label($label, $lang), 'ptv-button') . '</p>';
			}
		}

		$rows = array();
		if ($type === 'ServiceLocation') {
			$rows = array_merge(
				$rows,
				self::addresses_list($channel['location']['streetAddresses'] ?? array(), 'address', $lang),
				self::other_addresses_list($channel['location']['otherAddresses'] ?? array(), $lang),
				self::foreign_addresses_list($channel['location']['foreignAddresses'] ?? array(), 'address', $lang)
			);
		}

		if ($type === 'PrintableForm') {
			$body .= self::form_files($cv, $lang);
			$rows  = array_merge($rows, self::delivery_addresses($channel['deliveryAddresses'] ?? array(), $lang));
		}

		// Contacts: connection overrides channel when connection provides any.
		$rows  = array_merge($rows, self::contacts($channel, $cv, $connection, $xv, $type, $lang));
		$body .= self::contact_list($rows, $lang);

		// Attachments (e-service and printable form).
		if (! empty($cv['attachmentLinks']) && is_array($cv['attachmentLinks'])) {
			$items = '';
			foreach ($cv['attachmentLinks'] as $att) {
				if (is_array($att) && ! empty($att['url'])) {
					$items .= '<li>' . self::link((string) $att['url'], (string) ($att['name'] ?? $att['url']))
						. (! empty($att['additionalInformation']) ? ' <span class="ptv-muted">' . esc_html((string) $att['additionalInformation']) . '</span>' : '')
						. '</li>';
				}
			}
			if ($items !== '') {
				$body .= '<div class="ptv-channel__attachments"><span class="ptv-label">' . esc_html(Ptv_Lang::label('attachments', $lang)) . '</span><ul>' . $items . '</ul></div>';
			}
		}

		// Languages and service hours sit together after the contacts.
		if ($atts['showServiceLanguages'] && ! empty($channel['serviceLanguages'])) {
			$body .= self::meta_line('service_languages', self::language_names((array) $channel['serviceLanguages'], $lang), $lang);
		}

		// Service hours: connection hours replace channel hours when given.
		if ($atts['showServiceHours']) {
			$hours = ! empty($connection['serviceHours']['hours']) || ! empty($connection['serviceHours']['holidayServiceHours'])
				? $connection['serviceHours']
				: ($channel['serviceHours'] ?? null);
			$body .= self::hours_block(is_array($hours) ? $hours : null, $lang);
		}

		// Charge information specific to this connection.
		$charge = $connection['chargeType'] ?? null;
		$charge_info = $xv['chargeTypeAdditionalInformation'] ?? '';
		if ($charge || $charge_info) {
			$line = match ($charge) {
				'Free'    => Ptv_Lang::label('charge_free', $lang),
				'Charged' => Ptv_Lang::label('charge_charged', $lang),
				'Other'   => Ptv_Lang::label('charge_other', $lang),
				default   => '',
			};
			$body .= '<div class="ptv-channel__charge">'
				. ($line !== '' ? '<p>' . esc_html($line) . '</p>' : '')
				. (is_string($charge_info) ? self::rich($charge_info, $xv) : '')
				. '</div>';
		}

		$heading = sprintf('<h%1$d class="ptv-channel__name">%2$s</h%1$d>', $h, esc_html($name));
		$id_attr = ' data-ptv-channel="' . esc_attr((string) ($channel['contentId'] ?? '')) . '"';
		$class   = 'ptv-channel ptv-channel--' . esc_attr(strtolower($type));

		// Native accordion: details/summary needs no JavaScript and stays accessible.
		if (in_array($type, (array) $atts['accordionChannelTypes'], true)) {
			// Same name within a group: the browser keeps only one open (details name attribute, no JS).
			$name_attr = ! empty($atts['accordionExclusive'])
				? ' name="' . esc_attr('ptv-' . (string) ($atts['serviceId'] ?? '') . '-' . strtolower($type)) . '"'
				: '';
			return '<details class="' . $class . ' ptv-channel--collapsible"' . $name_attr . $id_attr . '>'
				. '<summary class="ptv-channel__summary-toggle">' . $heading . '</summary>'
				. $body
				. '</details>';
		}
		return '<div class="' . $class . '"' . $id_attr . '>' . $heading . $body . '</div>';
	}

	/**
	 * One contact row: label key, css kind and the value HTML.
	 *
	 * @return array{0:string,1:string,2:string}
	 */
	private static function row(string $label_key, string $kind, string $value_html): array
	{
		return array($label_key, $kind, $value_html);
	}

	/**
	 * Render rows as a definition list where each label appears once and
	 * its values follow as separate entries, in first-seen order.
	 *
	 * @param array<int, array{0:string,1:string,2:string}> $rows
	 */
	private static function contact_list(array $rows, string $lang): string
	{
		$groups = array();
		foreach ($rows as [$label_key, $kind, $value]) {
			if ($value === '') {
				continue;
			}
			$groups[$label_key][] = array($kind, $value);
		}
		if (! $groups) {
			return '';
		}
		// Quick contact methods first, then visiting addresses, then postal ones.
		$order  = array('web', 'email', 'phone', 'sms', 'fax', 'address', 'postal_address', 'delivery_address');
		$sorted = array();
		foreach ($order as $key) {
			if (isset($groups[$key])) {
				$sorted[$key] = $groups[$key];
			}
		}
		$groups = $sorted + $groups;
		$out    = '<dl class="ptv-contacts">';
		foreach ($groups as $label_key => $values) {
			$out .= '<dt class="ptv-label">' . esc_html(Ptv_Lang::label($label_key, $lang)) . '</dt>';
			foreach ($values as [$kind, $value]) {
				$out .= '<dd class="ptv-contact ptv-contact--' . esc_attr($kind) . '">' . $value . '</dd>';
			}
		}
		return $out . '</dl>';
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function contacts(array $channel, array $cv, array $connection, array $xv, string $type, string $lang): array
	{
		$conn_has_contacts = ! empty($xv['contactPhoneNumbers']) || ! empty($xv['contactEmails']) || ! empty($xv['contactWebPages']) || ! empty($xv['contactFaxNumbers'])
			|| ! empty($connection['contactAddresses']['streetAddresses']) || ! empty($connection['contactAddresses']['postOfficeBoxAddresses']);

		if ($conn_has_contacts) {
			$phones = (array) ($xv['contactPhoneNumbers'] ?? array());
			$faxes  = (array) ($xv['contactFaxNumbers'] ?? array());
			$emails = (array) ($xv['contactEmails'] ?? array());
			$webs   = (array) ($xv['contactWebPages'] ?? array());
			$postal = $connection['contactAddresses'] ?? array();
		} else {
			$phones = (array) ($cv['contactPhoneNumbers'] ?? $cv['supportPhoneNumbers'] ?? $cv['phoneNumbers'] ?? array());
			$faxes  = (array) ($cv['contactFaxNumbers'] ?? array());
			$emails = (array) ($cv['contactEmails'] ?? $cv['supportEmails'] ?? array());
			$webs   = (array) ($cv['contactWebPages'] ?? array());
			$postal = $channel['contactAddresses'] ?? array();
		}

		$rows = array();
		foreach (array_merge($phones, $faxes) as $phone) {
			if (is_array($phone)) {
				$row = self::phone_row($phone, $lang);
				if ($row) {
					$rows[] = $row;
				}
			}
		}
		foreach ($emails as $email) {
			$address = is_array($email) ? (string) ($email['email'] ?? '') : (string) $email;
			if ($address !== '' && is_email($address)) {
				$rows[] = self::row('email', 'email', '<a href="mailto:' . esc_attr($address) . '">' . esc_html($address) . '</a>');
			}
		}
		// Service locations show their web pages here; e-services and web pages already show their main link.
		if ($type === 'ServiceLocation' || $type === 'TelephoneService' || $conn_has_contacts) {
			foreach ($webs as $web) {
				if (is_array($web) && ! empty($web['url'])) {
					$rows[] = self::row('web', 'web', self::link((string) $web['url'], (string) ($web['name'] ?? $web['url'])));
				}
			}
			if ($type === 'TelephoneService' && ! $conn_has_contacts && ! empty($cv['webAddress']['url'])) {
				$rows[] = self::row('web', 'web', self::link((string) $cv['webAddress']['url'], (string) ($cv['webAddress']['name'] ?: $cv['webAddress']['url'])));
			}
		}
		if (is_array($postal)) {
			$rows = array_merge(
				$rows,
				self::addresses_list($postal['streetAddresses'] ?? array(), 'postal_address', $lang),
				self::po_box_list($postal['postOfficeBoxAddresses'] ?? array(), $lang),
				self::foreign_addresses_list($postal['foreignAddresses'] ?? array(), 'postal_address', $lang)
			);
		}
		return $rows;
	}

	/** @return array{0:string,1:string,2:string}|null */
	private static function phone_row(array $phone, string $lang): ?array
	{
		$number = trim((string) ($phone['number'] ?? ''));
		if ($number === '') {
			return null;
		}
		$type  = (string) ($phone['type'] ?? 'DomesticPhone');
		$dial  = trim((string) ($phone['dialCode'] ?? ''));
		if ($dial !== '' && $dial[0] !== '+') {
			$dial = '+' . ltrim($dial, '0');
		}
		$full  = $dial !== '' && $type !== 'DomesticPhone' ? $dial . ' ' . $number : $number;
		$label = match ($type) {
			'Fax'   => 'fax',
			'Sms'   => 'sms',
			default => 'phone',
		};
		$charge = match ((string) ($phone['chargeType'] ?? '')) {
			'Free'        => Ptv_Lang::label('phone_free', $lang),
			'Charged'     => Ptv_Lang::label('phone_charged', $lang),
			'ExtraCharge' => Ptv_Lang::label('phone_extra', $lang),
			default       => '',
		};
		$extra = array_filter(array(
			$charge,
			is_string($phone['chargeDescription'] ?? null) ? trim($phone['chargeDescription']) : '',
			is_string($phone['additionalInformation'] ?? null) ? trim($phone['additionalInformation']) : '',
		));
		$tel  = preg_replace('/[^0-9+]/', '', ($dial !== '' ? $dial : '') . $number);
		$link = $type === 'Fax' ? esc_html($full) : '<a href="tel:' . esc_attr($tel) . '">' . esc_html($full) . '</a>';

		return self::row($label, $label, $link . ($extra ? ' <span class="ptv-muted">(' . esc_html(implode(', ', $extra)) . ')</span>' : ''));
	}

	/* ------------------------------------------------------------ addresses */

	public static function format_street_address(array $address, string $lang): string
	{
		$street = Ptv_Lang::pick_text($address['streetName'] ?? null, $lang);
		$detail = trim((string) ($address['addressDetail'] ?? ''));
		$postal = trim((string) ($address['postalCode'] ?? ''));
		$office = self::post_office($postal, $lang);
		$line1  = trim($street . ' ' . $detail);
		$line2  = trim($postal . ' ' . $office);
		return trim($line1 . ($line2 !== '' ? ', ' . $line2 : ''));
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function addresses_list(array $addresses, string $label_key, string $lang): array
	{
		$rows = array();
		foreach ($addresses as $address) {
			if (! is_array($address)) {
				continue;
			}
			$text = self::format_street_address($address, $lang);
			if ($text === '') {
				continue;
			}
			$info = Ptv_Lang::pick_text($address['additionalInformation'] ?? null, $lang);
			$rows[] = self::row($label_key, 'address', self::link('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($text), $text)
				. ($info !== '' ? ' <span class="ptv-muted">' . esc_html($info) . '</span>' : ''));
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function other_addresses_list(array $addresses, string $lang): array
	{
		$rows = array();
		foreach ($addresses as $address) {
			if (! is_array($address)) {
				continue;
			}
			$info   = Ptv_Lang::pick_text($address['additionalInformation'] ?? null, $lang);
			$postal = trim((string) ($address['postalCode'] ?? ''));
			$text   = trim($info . ($postal !== '' ? ', ' . $postal . ' ' . self::post_office($postal, $lang) : ''));
			if ($text !== '') {
				$rows[] = self::row('address', 'address', esc_html($text));
			}
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function foreign_addresses_list(array $addresses, string $label_key, string $lang): array
	{
		$rows = array();
		foreach ($addresses as $address) {
			if (! is_array($address)) {
				continue;
			}
			$text = Ptv_Lang::pick_text($address['address'] ?? null, $lang);
			if ($text !== '') {
				$rows[] = self::row($label_key, 'address', esc_html($text . (! empty($address['countryCode']) ? ', ' . $address['countryCode'] : '')));
			}
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function po_box_list(array $addresses, string $lang): array
	{
		$rows = array();
		foreach ($addresses as $address) {
			if (! is_array($address)) {
				continue;
			}
			$box    = Ptv_Lang::pick_text($address['postOfficeBox'] ?? null, $lang);
			$postal = trim((string) ($address['postalCode'] ?? ''));
			$text   = trim(Ptv_Lang::label('po_box', $lang) . ' ' . $box . ($postal !== '' ? ', ' . $postal . ' ' . self::post_office($postal, $lang) : ''));
			$info   = Ptv_Lang::pick_text($address['additionalInformation'] ?? null, $lang);
			$rows[] = self::row('postal_address', 'address', esc_html($text) . ($info !== '' ? ' <span class="ptv-muted">' . esc_html($info) . '</span>' : ''));
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function delivery_addresses(array $addresses, string $lang): array
	{
		$rows = array();
		foreach ($addresses as $address) {
			if (! is_array($address)) {
				continue;
			}
			$recipient = Ptv_Lang::pick_text($address['recipient'] ?? null, $lang);
			$text      = match ((string) ($address['deliveryAddressType'] ?? '')) {
				'StreetAddress'       => self::format_street_address($address, $lang),
				'PostOfficeBox'       => trim(Ptv_Lang::label('po_box', $lang) . ' ' . Ptv_Lang::pick_text($address['postOfficeBox'] ?? null, $lang) . ', ' . (string) ($address['postalCode'] ?? '') . ' ' . self::post_office((string) ($address['postalCode'] ?? ''), $lang)),
				'DeliveryInformation' => Ptv_Lang::pick_text($address['deliveryInformation'] ?? null, $lang),
				default               => '',
			};
			if ($text === '') {
				continue;
			}
			$rows[] = self::row('delivery_address', 'address', esc_html(($recipient !== '' ? $recipient . ', ' : '') . $text));
		}
		return $rows;
	}

	private static function form_files(array $cv, string $lang): string
	{
		$items = '';
		foreach ((array) ($cv['formFiles'] ?? array()) as $file) {
			if (is_array($file) && ! empty($file['url'])) {
				$items .= '<li>' . self::link((string) $file['url'], (string) ($file['name'] ?? $file['url'])) . (! empty($file['type']) ? ' <span class="ptv-muted">(' . esc_html(strtoupper((string) $file['type'])) . ')</span>' : '') . '</li>';
			}
		}
		$out = '';
		if (! empty($cv['formIdentifier'])) {
			$out .= '<p class="ptv-channel__form-id"><span class="ptv-label">' . esc_html(Ptv_Lang::label('form_identifier', $lang)) . '</span> ' . esc_html((string) $cv['formIdentifier']) . '</p>';
		}
		if ($items !== '') {
			$out .= '<div class="ptv-channel__forms"><span class="ptv-label">' . esc_html(Ptv_Lang::label('forms', $lang)) . '</span><ul>' . $items . '</ul></div>';
		}
		return $out;
	}

	private static function hours_block(?array $hours, string $lang): string
	{
		$rows = Ptv_Hours::format($hours, $lang);
		if (! $rows) {
			return '';
		}
		$out = '<div class="ptv-hours"><span class="ptv-label">' . esc_html(Ptv_Lang::label('service_hours', $lang)) . '</span>';
		foreach ($rows as $row) {
			$out .= '<div class="ptv-hours__row ptv-hours__row--' . esc_attr($row['type']) . '">';
			if ($row['heading'] !== '') {
				$out .= '<div class="ptv-hours__heading">' . esc_html($row['heading']) . '</div>';
			}
			if ($row['lines']) {
				$out .= '<ul class="ptv-hours__lines"><li>' . implode('</li><li>', array_map('esc_html', $row['lines'])) . '</li></ul>';
			}
			if ($row['info'] !== '') {
				$out .= '<div class="ptv-hours__info ptv-muted">' . esc_html($row['info']) . '</div>';
			}
			$out .= '</div>';
		}
		return $out . '</div>';
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * Post office name for a postal code. Populated by the optional postal
	 * code sync; falls back to empty so the address still renders.
	 */
	public static function post_office(string $postal_code, string $lang): string
	{
		if ($postal_code === '') {
			return '';
		}
		$name = Ptv_Codes::name('postal', $postal_code, $lang);
		return $name === $postal_code ? '' : $name;
	}

	/** @var array<string, string> Organisation names by content id; tests fill this instead of calling the API. */
	public static array $organization_names = array();

	private static function organization_name(string $org_id, string $lang): string
	{
		if (isset(self::$organization_names[$org_id])) {
			return self::$organization_names[$org_id];
		}
		$cache_key = 'ptv_org_' . md5($org_id . $lang);
		$cached    = get_transient($cache_key);
		if (is_string($cached)) {
			return $cached;
		}
		$client = new Ptv_Api_Client();
		$org    = $client->get_organization($org_id);
		$name   = '';
		if (! is_wp_error($org)) {
			$v    = Ptv_Lang::pick_version($org['languageVersions'] ?? null, $lang) ?? array();
			$name = (string) ($v['name'] ?? '');
		}
		set_transient($cache_key, $name, DAY_IN_SECONDS);
		return $name;
	}

	private static function link(string $url, string $text, string $class = ''): string
	{
		$safe_url = esc_url($url);
		if ($safe_url === '') {
			return esc_html($text);
		}
		// Web links leave the site, so they open in a new tab with a safe rel. mailto: and tel: stay put.
		$external = (bool) preg_match('#^https?://#i', $safe_url);
		return '<a href="' . $safe_url . '"'
			. ($class !== '' ? ' class="' . esc_attr($class) . '"' : '')
			. ($external ? ' target="_blank" rel="noopener noreferrer"' : '')
			. '>' . esc_html($text !== '' ? $text : $url) . '</a>';
	}

	private static function notice(string $message, string $wrapper_attributes): string
	{
		return '<div ' . $wrapper_attributes . '><p class="ptv-service__notice">' . esc_html($message) . '</p></div>';
	}
}
