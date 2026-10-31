<?php

/**
 * Language resolution and UI labels for rendered PTV content.
 *
 * Labels follow the language of the content being shown, not the admin
 * locale, so a Swedish service page gets Swedish labels.
 *
 * @package WpPtvBlocks
 */

if (! defined('ABSPATH')) {
	exit;
}

final class Ptv_Lang
{
	/**
	 * Resolve the content language: explicit attribute, else current locale,
	 * else plugin default. Returns a PTV language key.
	 */
	public static function resolve(string $requested = ''): string
	{
		if ($requested !== '' && in_array($requested, Ptv_Settings::LANGUAGES, true)) {
			return $requested;
		}
		$locale = function_exists('determine_locale') ? determine_locale() : get_locale();
		$short  = strtolower(substr((string) $locale, 0, 2));
		if (in_array($short, array('fi', 'sv', 'en'), true)) {
			return $short;
		}
		if (str_starts_with(strtolower((string) $locale), 'se')) {
			return 'se';
		}
		$default = (string) Ptv_Settings::get('default_language');
		return in_array($default, Ptv_Settings::LANGUAGES, true) ? $default : 'fi';
	}

	/**
	 * Fallback order for picking a language version.
	 *
	 * @return string[]
	 */
	public static function fallbacks(string $lang): array
	{
		$order = array_unique(array_merge(array($lang, 'fi', 'sv', 'en'), Ptv_Settings::LANGUAGES));
		return array_values($order);
	}

	/**
	 * Pick the best language version from a languageVersions map.
	 */
	public static function pick_version(?array $versions, string $lang): ?array
	{
		if (! $versions) {
			return null;
		}
		foreach (self::fallbacks($lang) as $key) {
			if (! empty($versions[$key]) && is_array($versions[$key])) {
				return $versions[$key];
			}
		}
		return null;
	}

	/**
	 * Pick a string from a {fi: "...", sv: "..."} map.
	 */
	public static function pick_text(?array $map, string $lang): string
	{
		if (! $map) {
			return '';
		}
		foreach (self::fallbacks($lang) as $key) {
			if (isset($map[$key]) && is_string($map[$key]) && $map[$key] !== '') {
				return $map[$key];
			}
		}
		return '';
	}

	public static function label(string $key, string $lang): string
	{
		$labels = self::labels();
		$base   = in_array($lang, array('fi', 'sv', 'en'), true) ? $lang : 'fi';
		return $labels[$key][$base] ?? $labels[$key]['fi'] ?? $key;
	}

	/**
	 * @return array<string, array{fi: string, sv: string, en: string}>
	 */
	private static function labels(): array
	{
		static $labels = null;
		if ($labels !== null) {
			return $labels;
		}
		$labels = array(
			'description'         => array('fi' => 'Kuvaus', 'sv' => 'Beskrivning', 'en' => 'Description'),
			'user_instructions'   => array('fi' => 'Toimi näin', 'sv' => 'Gör så här', 'en' => 'Do as follows'),
			'conditions'          => array('fi' => 'Kenelle ja millä ehdoin', 'sv' => 'För vem och på vilka villkor', 'en' => 'For whom and on what terms'),
			'background'          => array('fi' => 'Tausta ja lainsäädäntö', 'sv' => 'Bakgrund och lagstiftning', 'en' => 'Background and legislation'),
			'charge'              => array('fi' => 'Maksullisuus', 'sv' => 'Avgift', 'en' => 'Charges'),
			'charge_free'         => array('fi' => 'Palvelu on maksuton.', 'sv' => 'Tjänsten är avgiftsfri.', 'en' => 'The service is free of charge.'),
			'charge_charged'      => array('fi' => 'Palvelu on maksullinen.', 'sv' => 'Tjänsten är avgiftsbelagd.', 'en' => 'The service is subject to a charge.'),
			'charge_other'        => array('fi' => 'Maksullisuus vaihtelee.', 'sv' => 'Avgiften varierar.', 'en' => 'Charges vary.'),
			'legislation'         => array('fi' => 'Lainsäädäntö', 'sv' => 'Lagstiftning', 'en' => 'Legislation'),
			'channels'            => array('fi' => 'Asiointikanavat', 'sv' => 'Servicekanaler', 'en' => 'Service channels'),
			'responsible_org'     => array('fi' => 'Vastuuorganisaatio', 'sv' => 'Ansvarig organisation', 'en' => 'Responsible organisation'),
			'service_hours'       => array('fi' => 'Palveluajat', 'sv' => 'Servicetider', 'en' => 'Service hours'),
			'exceptional_hours'   => array('fi' => 'Poikkeavat palveluajat', 'sv' => 'Avvikande servicetider', 'en' => 'Exceptional service hours'),
			'holiday_hours'       => array('fi' => 'Juhlapyhät', 'sv' => 'Helgdagar', 'en' => 'Public holidays'),
			'address'             => array('fi' => 'Käyntiosoite', 'sv' => 'Besöksadress', 'en' => 'Visiting address'),
			'postal_address'      => array('fi' => 'Postiosoite', 'sv' => 'Postadress', 'en' => 'Postal address'),
			'delivery_address'    => array('fi' => 'Toimitusosoite', 'sv' => 'Leveransadress', 'en' => 'Delivery address'),
			'po_box'              => array('fi' => 'PL', 'sv' => 'PB', 'en' => 'P.O. Box'),
			'phone'               => array('fi' => 'Puhelin', 'sv' => 'Telefon', 'en' => 'Telephone'),
			'fax'                 => array('fi' => 'Faksi', 'sv' => 'Fax', 'en' => 'Fax'),
			'sms'                 => array('fi' => 'Tekstiviesti', 'sv' => 'Textmeddelande', 'en' => 'SMS'),
			'email'               => array('fi' => 'Sähköposti', 'sv' => 'E-post', 'en' => 'Email'),
			'web'                 => array('fi' => 'Verkkosivu', 'sv' => 'Webbplats', 'en' => 'Website'),
			'go_to_eservice'      => array('fi' => 'Siirry verkkoasiointiin', 'sv' => 'Gå till e-tjänsten', 'en' => 'Go to the e-service'),
			'go_to_webpage'       => array('fi' => 'Siirry verkkosivulle', 'sv' => 'Gå till webbsidan', 'en' => 'Go to the web page'),
			'forms'               => array('fi' => 'Lomakkeet', 'sv' => 'Blanketter', 'en' => 'Forms'),
			'attachments'         => array('fi' => 'Liitteet', 'sv' => 'Bilagor', 'en' => 'Attachments'),
			'form_identifier'     => array('fi' => 'Lomakkeen tunnus', 'sv' => 'Blankettens kod', 'en' => 'Form identifier'),
			'phone_free'          => array('fi' => 'maksuton', 'sv' => 'avgiftsfri', 'en' => 'free of charge'),
			'phone_charged'       => array('fi' => 'pvm/mpm', 'sv' => 'lna/msa', 'en' => 'local network charge / mobile call charge'),
			'phone_extra'         => array('fi' => 'lisämaksullinen', 'sv' => 'extra avgift', 'en' => 'extra charge'),
			'open'                => array('fi' => 'Avoinna', 'sv' => 'Öppet', 'en' => 'Open'),
			'closed'              => array('fi' => 'Suljettu', 'sv' => 'Stängt', 'en' => 'Closed'),
			'open_on_reservation' => array('fi' => 'Avoinna ajanvarauksella', 'sv' => 'Öppet med tidsbokning', 'en' => 'Open by appointment'),
			'always_open'         => array('fi' => 'Avoinna 24 h', 'sv' => 'Öppet 24 h', 'en' => 'Open 24 hours'),
			'odd_weeks'           => array('fi' => 'parittomat viikot', 'sv' => 'ojämna veckor', 'en' => 'odd weeks'),
			'even_weeks'          => array('fi' => 'parilliset viikot', 'sv' => 'jämna veckor', 'en' => 'even weeks'),
			'every_year'          => array('fi' => 'joka vuosi', 'sv' => 'varje år', 'en' => 'every year'),
			'channel_EService'        => array('fi' => 'Verkkoasiointi', 'sv' => 'E-tjänst', 'en' => 'E-service'),
			'channel_WebPage'         => array('fi' => 'Verkkosivu', 'sv' => 'Webbsida', 'en' => 'Web page'),
			'channel_ServiceLocation' => array('fi' => 'Palvelupaikka', 'sv' => 'Serviceställe', 'en' => 'Service location'),
			'channel_TelephoneService' => array('fi' => 'Puhelinasiointi', 'sv' => 'Telefonservice', 'en' => 'Telephone service'),
			'channel_PrintableForm'   => array('fi' => 'Tulostettava lomake', 'sv' => 'Blankett', 'en' => 'Printable form'),
			'day_monday'          => array('fi' => 'maanantai', 'sv' => 'måndag', 'en' => 'Monday'),
			'day_tuesday'         => array('fi' => 'tiistai', 'sv' => 'tisdag', 'en' => 'Tuesday'),
			'day_wednesday'       => array('fi' => 'keskiviikko', 'sv' => 'onsdag', 'en' => 'Wednesday'),
			'day_thursday'        => array('fi' => 'torstai', 'sv' => 'torsdag', 'en' => 'Thursday'),
			'day_friday'          => array('fi' => 'perjantai', 'sv' => 'fredag', 'en' => 'Friday'),
			'day_saturday'        => array('fi' => 'lauantai', 'sv' => 'lördag', 'en' => 'Saturday'),
			'day_sunday'          => array('fi' => 'sunnuntai', 'sv' => 'söndag', 'en' => 'Sunday'),
			'day_short_monday'    => array('fi' => 'ma', 'sv' => 'mån', 'en' => 'Mon'),
			'day_short_tuesday'   => array('fi' => 'ti', 'sv' => 'tis', 'en' => 'Tue'),
			'day_short_wednesday' => array('fi' => 'ke', 'sv' => 'ons', 'en' => 'Wed'),
			'day_short_thursday'  => array('fi' => 'to', 'sv' => 'tors', 'en' => 'Thu'),
			'day_short_friday'    => array('fi' => 'pe', 'sv' => 'fre', 'en' => 'Fri'),
			'day_short_saturday'  => array('fi' => 'la', 'sv' => 'lör', 'en' => 'Sat'),
			'day_short_sunday'    => array('fi' => 'su', 'sv' => 'sön', 'en' => 'Sun'),
			'holiday_NewYearEve'      => array('fi' => 'Uudenvuodenaatto', 'sv' => 'Nyårsafton', 'en' => "New Year's Eve"),
			'holiday_NewYearDay'      => array('fi' => 'Uudenvuodenpäivä', 'sv' => 'Nyårsdagen', 'en' => "New Year's Day"),
			'holiday_Epiphany'        => array('fi' => 'Loppiainen', 'sv' => 'Trettondedagen', 'en' => 'Epiphany'),
			'holiday_MaundyThursday'  => array('fi' => 'Kiirastorstai', 'sv' => 'Skärtorsdagen', 'en' => 'Maundy Thursday'),
			'holiday_GoodFriday'      => array('fi' => 'Pitkäperjantai', 'sv' => 'Långfredagen', 'en' => 'Good Friday'),
			'holiday_EasterSunday'    => array('fi' => 'Pääsiäispäivä', 'sv' => 'Påskdagen', 'en' => 'Easter Sunday'),
			'holiday_EasterMonday'    => array('fi' => '2. pääsiäispäivä', 'sv' => 'Annandag påsk', 'en' => 'Easter Monday'),
			'holiday_MayDayEve'       => array('fi' => 'Vappuaatto', 'sv' => 'Valborgsmässoafton', 'en' => 'May Day Eve'),
			'holiday_MayDay'          => array('fi' => 'Vappu', 'sv' => 'Första maj', 'en' => 'May Day'),
			'holiday_AscensionDay'    => array('fi' => 'Helatorstai', 'sv' => 'Kristi himmelsfärdsdag', 'en' => 'Ascension Day'),
			'holiday_WhitSunday'      => array('fi' => 'Helluntai', 'sv' => 'Pingstdagen', 'en' => 'Whit Sunday'),
			'holiday_MidsummerEve'    => array('fi' => 'Juhannusaatto', 'sv' => 'Midsommarafton', 'en' => 'Midsummer Eve'),
			'holiday_MidsummerDay'    => array('fi' => 'Juhannuspäivä', 'sv' => 'Midsommardagen', 'en' => 'Midsummer Day'),
			'holiday_AllSaintsDay'    => array('fi' => 'Pyhäinpäivä', 'sv' => 'Alla helgons dag', 'en' => "All Saints' Day"),
			'holiday_IndependenceDay' => array('fi' => 'Itsenäisyyspäivä', 'sv' => 'Självständighetsdagen', 'en' => 'Independence Day'),
			'holiday_ChristmasEve'    => array('fi' => 'Jouluaatto', 'sv' => 'Julafton', 'en' => 'Christmas Eve'),
			'holiday_ChristmasDay'    => array('fi' => 'Joulupäivä', 'sv' => 'Juldagen', 'en' => 'Christmas Day'),
			'holiday_SecondDayOfChristmas' => array('fi' => 'Tapaninpäivä', 'sv' => 'Annandag jul', 'en' => "St. Stephen's Day"),
			'no_service_selected' => array('fi' => 'Valitse näytettävä palvelu lohkon asetuksista.', 'sv' => 'Välj tjänst i blockets inställningar.', 'en' => 'Select a service in the block settings.'),
			'service_not_found'   => array('fi' => 'Palvelua ei löydy. Se on ehkä arkistoitu tai sitä ei ole vielä synkronoitu.', 'sv' => 'Tjänsten hittades inte.', 'en' => 'Service not found.'),
		);
		return $labels;
	}
}
