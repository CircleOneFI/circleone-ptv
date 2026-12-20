<?php

/**
 * Language resolution and UI labels for rendered PTV content.
 *
 * The content language follows the page: Polylang's current language when
 * Polylang is active, otherwise the site locale. PTV has human written
 * language versions for fi, sv, en, se, smn and sms; other site languages
 * (for example uk) are served from machine translations stored by
 * Ptv_Translator. Fallback order: page language, site default language,
 * Finnish, then any PTV language.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Lang {

	/** Languages that PTV itself can contain. */
	public const PTV_LANGUAGES = array( 'fi', 'sv', 'en', 'se', 'smn', 'sms' );

	/** Languages with built-in UI labels. Others are machine translated once and cached. */
	public const BUILTIN_LABEL_LANGUAGES = array( 'fi', 'sv', 'en' );

	/**
	 * Language of the page being rendered, as a short slug (fi, sv, en, uk, ...).
	 */
	public static function resolve(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			$slug = (string) pll_current_language( 'slug' );
			if ( $slug !== '' ) {
				return self::normalize( $slug );
			}
		}
		// REST requests such as the editor's block preview have no request
		// language; the post being rendered (post_id) knows its own.
		if ( function_exists( 'pll_get_post_language' ) && get_the_ID() ) {
			$slug = (string) pll_get_post_language( (int) get_the_ID(), 'slug' );
			if ( $slug !== '' ) {
				return self::normalize( $slug );
			}
		}
		return self::from_locale( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
	}

	/**
	 * The site's default language slug.
	 */
	public static function site_default(): string {
		if ( function_exists( 'pll_default_language' ) ) {
			$slug = (string) pll_default_language( 'slug' );
			if ( $slug !== '' ) {
				return self::normalize( $slug );
			}
		}
		return self::from_locale( get_locale() );
	}

	/**
	 * All languages the site publishes in (Polylang) or just the site language.
	 *
	 * @return string[]
	 */
	public static function site_languages(): array {
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $slugs ) && $slugs ) {
				return array_values( array_unique( array_map( array( self::class, 'normalize' ), $slugs ) ) );
			}
		}
		return array( self::site_default() );
	}

	public static function from_locale( string $locale ): string {
		$locale = strtolower( $locale );
		foreach ( array( 'smn', 'sms', 'se' ) as $sami ) {
			if ( $locale === $sami || str_starts_with( $locale, $sami . '_' ) ) {
				return $sami;
			}
		}
		return self::normalize( substr( $locale, 0, 2 ) );
	}

	private static function normalize( string $slug ): string {
		$slug = strtolower( trim( $slug ) );
		$slug = explode( '_', str_replace( '-', '_', $slug ) )[0];
		return $slug !== '' ? $slug : 'fi';
	}

	public static function is_ptv_language( string $lang ): bool {
		return in_array( $lang, self::PTV_LANGUAGES, true );
	}

	/**
	 * Fallback order for a page language.
	 *
	 * @return string[]
	 */
	public static function fallbacks( string $lang ): array {
		return array_values( array_unique( array_merge( array( $lang, self::site_default(), 'fi' ), self::PTV_LANGUAGES ) ) );
	}

	/**
	 * Pick the best language version for an entity.
	 *
	 * Human written PTV versions win over machine translations of the same
	 * language. The returned array carries `_lang` and, for machine
	 * translations, `_machine => true` (text fields are then HTML, not Markdown).
	 *
	 * @param array|null $versions languageVersions map from PTV.
	 * @param string     $lang     Page language.
	 * @param array|null $mt       Machine translations map: lang => ['fields' => [...]].
	 */
	public static function pick_version( ?array $versions, string $lang, ?array $mt = null ): ?array {
		foreach ( self::fallbacks( $lang ) as $candidate ) {
			if ( ! empty( $versions[ $candidate ] ) && is_array( $versions[ $candidate ] ) ) {
				return $versions[ $candidate ] + array( '_lang' => $candidate );
			}
			if ( ! empty( $mt[ $candidate ]['fields'] ) && is_array( $mt[ $candidate ]['fields'] ) ) {
				return $mt[ $candidate ]['fields'] + array(
					'_lang'    => $candidate,
					'_machine' => true,
				);
			}
		}
		return null;
	}

	/**
	 * Pick a string from a {fi: "...", sv: "..."} map.
	 */
	public static function pick_text( ?array $map, string $lang ): string {
		if ( ! $map ) {
			return '';
		}
		foreach ( self::fallbacks( $lang ) as $key ) {
			if ( isset( $map[ $key ] ) && is_string( $map[ $key ] ) && $map[ $key ] !== '' ) {
				return $map[ $key ];
			}
		}
		return '';
	}

	/**
	 * UI label in the content language. Built in for fi/sv/en; other
	 * languages use a machine translated label set cached in an option.
	 */
	public static function label( string $key, string $lang ): string {
		$labels = self::labels();
		if ( in_array( $lang, self::BUILTIN_LABEL_LANGUAGES, true ) ) {
			return $labels[ $key ][ $lang ] ?? $labels[ $key ]['fi'] ?? $key;
		}
		$translated = get_option( 'ptv_labels_' . $lang, array() );
		if ( is_array( $translated ) && ! empty( $translated[ $key ] ) ) {
			return (string) $translated[ $key ];
		}
		$default = self::site_default();
		if ( in_array( $default, self::BUILTIN_LABEL_LANGUAGES, true ) ) {
			return $labels[ $key ][ $default ] ?? $labels[ $key ]['fi'] ?? $key;
		}
		return $labels[ $key ]['fi'] ?? $key;
	}

	/**
	 * All built-in labels for one language, used as the source for label translation.
	 *
	 * @return array<string, string>
	 */
	public static function label_set( string $lang ): array {
		$lang = in_array( $lang, self::BUILTIN_LABEL_LANGUAGES, true ) ? $lang : 'fi';
		$set  = array();
		foreach ( self::labels() as $key => $values ) {
			$set[ $key ] = $values[ $lang ] ?? $values['fi'];
		}
		return $set;
	}

	/**
	 * @return array<string, array{fi: string, sv: string, en: string}>
	 */
	private static function labels(): array {
		static $labels = null;
		if ( $labels !== null ) {
			return $labels;
		}
		$labels = array(
			'description'                      => array(
				'fi' => 'Kuvaus',
				'sv' => 'Beskrivning',
				'en' => 'Description',
			),
			'user_instructions'                => array(
				'fi' => 'Toimi näin',
				'sv' => 'Gör så här',
				'en' => 'Do as follows',
			),
			'conditions'                       => array(
				'fi' => 'Kenelle ja millä ehdoin',
				'sv' => 'För vem och på vilka villkor',
				'en' => 'For whom and on what terms',
			),
			'background'                       => array(
				'fi' => 'Tausta ja lainsäädäntö',
				'sv' => 'Bakgrund och lagstiftning',
				'en' => 'Background and legislation',
			),
			'processing_time'                  => array(
				'fi' => 'Käsittelyaika',
				'sv' => 'Handläggningstid',
				'en' => 'Processing time',
			),
			'deadline'                         => array(
				'fi' => 'Määräaika',
				'sv' => 'Tidsfrist',
				'en' => 'Deadline',
			),
			'validity_time'                    => array(
				'fi' => 'Voimassaoloaika',
				'sv' => 'Giltighetstid',
				'en' => 'Period of validity',
			),
			'charge'                           => array(
				'fi' => 'Maksullisuus',
				'sv' => 'Avgift',
				'en' => 'Charges',
			),
			'charge_free'                      => array(
				'fi' => 'Palvelu on maksuton.',
				'sv' => 'Tjänsten är avgiftsfri.',
				'en' => 'The service is free of charge.',
			),
			'charge_charged'                   => array(
				'fi' => 'Palvelu on maksullinen.',
				'sv' => 'Tjänsten är avgiftsbelagd.',
				'en' => 'The service is subject to a charge.',
			),
			'charge_other'                     => array(
				'fi' => 'Maksullisuus vaihtelee.',
				'sv' => 'Avgiften varierar.',
				'en' => 'Charges vary.',
			),
			'legislation'                      => array(
				'fi' => 'Lainsäädäntö',
				'sv' => 'Lagstiftning',
				'en' => 'Legislation',
			),
			'channels'                         => array(
				'fi' => 'Asiointikanavat',
				'sv' => 'Servicekanaler',
				'en' => 'Service channels',
			),
			'responsible_org'                  => array(
				'fi' => 'Vastuuorganisaatio',
				'sv' => 'Ansvarig organisation',
				'en' => 'Responsible organisation',
			),
			'service_hours'                    => array(
				'fi' => 'Palveluajat',
				'sv' => 'Servicetider',
				'en' => 'Service hours',
			),
			'exceptional_hours'                => array(
				'fi' => 'Poikkeavat palveluajat',
				'sv' => 'Avvikande servicetider',
				'en' => 'Exceptional service hours',
			),
			'holiday_hours'                    => array(
				'fi' => 'Juhlapyhät',
				'sv' => 'Helgdagar',
				'en' => 'Public holidays',
			),
			'address'                          => array(
				'fi' => 'Käyntiosoite',
				'sv' => 'Besöksadress',
				'en' => 'Visiting address',
			),
			'postal_address'                   => array(
				'fi' => 'Postiosoite',
				'sv' => 'Postadress',
				'en' => 'Postal address',
			),
			'delivery_address'                 => array(
				'fi' => 'Toimitusosoite',
				'sv' => 'Leveransadress',
				'en' => 'Delivery address',
			),
			'po_box'                           => array(
				'fi' => 'PL',
				'sv' => 'PB',
				'en' => 'P.O. Box',
			),
			'phone'                            => array(
				'fi' => 'Puhelin',
				'sv' => 'Telefon',
				'en' => 'Telephone',
			),
			'fax'                              => array(
				'fi' => 'Faksi',
				'sv' => 'Fax',
				'en' => 'Fax',
			),
			'sms'                              => array(
				'fi' => 'Tekstiviesti',
				'sv' => 'Textmeddelande',
				'en' => 'SMS',
			),
			'email'                            => array(
				'fi' => 'Sähköposti',
				'sv' => 'E-post',
				'en' => 'Email',
			),
			'web'                              => array(
				'fi' => 'Verkkosivu',
				'sv' => 'Webbplats',
				'en' => 'Website',
			),
			'go_to_eservice'                   => array(
				'fi' => 'Siirry verkkoasiointiin',
				'sv' => 'Gå till e-tjänsten',
				'en' => 'Go to the e-service',
			),
			'go_to_webpage'                    => array(
				'fi' => 'Siirry verkkosivulle',
				'sv' => 'Gå till webbsidan',
				'en' => 'Go to the web page',
			),
			'forms'                            => array(
				'fi' => 'Lomakkeet',
				'sv' => 'Blanketter',
				'en' => 'Forms',
			),
			'attachments'                      => array(
				'fi' => 'Liitteet',
				'sv' => 'Bilagor',
				'en' => 'Attachments',
			),
			'form_identifier'                  => array(
				'fi' => 'Lomakkeen tunnus',
				'sv' => 'Blankettens kod',
				'en' => 'Form identifier',
			),
			'phone_free'                       => array(
				'fi' => 'maksuton',
				'sv' => 'avgiftsfri',
				'en' => 'free of charge',
			),
			'phone_charged'                    => array(
				'fi' => 'paikallisverkkomaksu tai matkapuhelinmaksu',
				'sv' => 'lokalnätsavgift eller mobilsamtalsavgift',
				'en' => 'local network charge / mobile call charge',
			),
			'phone_extra'                      => array(
				'fi' => 'lisämaksullinen',
				'sv' => 'extra avgift',
				'en' => 'extra charge',
			),
			'open'                             => array(
				'fi' => 'Avoinna',
				'sv' => 'Öppet',
				'en' => 'Open',
			),
			'closed'                           => array(
				'fi' => 'Suljettu',
				'sv' => 'Stängt',
				'en' => 'Closed',
			),
			'open_on_reservation'              => array(
				'fi' => 'Avoinna ajanvarauksella',
				'sv' => 'Öppet med tidsbokning',
				'en' => 'Open by appointment',
			),
			'always_open'                      => array(
				'fi' => 'Avoinna 24 h',
				'sv' => 'Öppet 24 h',
				'en' => 'Open 24 hours',
			),
			'odd_weeks'                        => array(
				'fi' => 'parittomat viikot',
				'sv' => 'ojämna veckor',
				'en' => 'odd weeks',
			),
			'even_weeks'                       => array(
				'fi' => 'parilliset viikot',
				'sv' => 'jämna veckor',
				'en' => 'even weeks',
			),
			'every_year'                       => array(
				'fi' => 'joka vuosi',
				'sv' => 'varje år',
				'en' => 'every year',
			),
			'service_languages'                => array(
				'fi' => 'Palvelukielet',
				'sv' => 'Servicespråk',
				'en' => 'Service languages',
			),
			'area'                             => array(
				'fi' => 'Saatavilla alueella',
				'sv' => 'Tillgänglig i',
				'en' => 'Available in',
			),
			'area_WholeCountry'                => array(
				'fi' => 'Koko maa',
				'sv' => 'Hela landet',
				'en' => 'Whole country',
			),
			'area_WholeCountryExceptAland'     => array(
				'fi' => 'Koko maa paitsi Ahvenanmaa',
				'sv' => 'Hela landet utom Åland',
				'en' => 'Whole country except Åland',
			),
			'updated_at'                       => array(
				'fi' => 'Tiedot päivitetty PTV:ssä',
				'sv' => 'Uppgifterna uppdaterade i PTV',
				'en' => 'Information updated in PTV',
			),
			'identification_required'          => array(
				'fi' => 'Vaatii tunnistautumisen',
				'sv' => 'Kräver identifiering',
				'en' => 'Requires identification',
			),
			'signature_required'               => array(
				'fi' => 'Vaatii sähköisen allekirjoituksen',
				'sv' => 'Kräver elektronisk underskrift',
				'en' => 'Requires an electronic signature',
			),
			'accessibility_FullyCompliant'     => array(
				'fi' => 'Täyttää saavutettavuusvaatimukset',
				'sv' => 'Uppfyller tillgänglighetskraven',
				'en' => 'Meets the accessibility requirements',
			),
			'accessibility_PartiallyCompliant' => array(
				'fi' => 'Täyttää saavutettavuusvaatimukset osittain',
				'sv' => 'Uppfyller tillgänglighetskraven delvis',
				'en' => 'Partially meets the accessibility requirements',
			),
			'accessibility_NonCompliant'       => array(
				'fi' => 'Ei täytä saavutettavuusvaatimuksia',
				'sv' => 'Uppfyller inte tillgänglighetskraven',
				'en' => 'Does not meet the accessibility requirements',
			),
			'voucher'                          => array(
				'fi' => 'Palveluseteli',
				'sv' => 'Servicesedel',
				'en' => 'Service voucher',
			),
			'other_responsible_orgs'           => array(
				'fi' => 'Muut vastuuorganisaatiot',
				'sv' => 'Övriga ansvariga organisationer',
				'en' => 'Other responsible organisations',
			),
			'producers'                        => array(
				'fi' => 'Palvelun tuottajat',
				'sv' => 'Tjänsteproducenter',
				'en' => 'Service producers',
			),
			'machine_translated'               => array(
				'fi' => 'Tämä sisältö on käännetty automaattisesti.',
				'sv' => 'Detta innehåll har översatts automatiskt.',
				'en' => 'This content has been translated automatically.',
			),
			'channel_EService'                 => array(
				'fi' => 'Verkkoasiointi',
				'sv' => 'E-tjänst',
				'en' => 'E-service',
			),
			'channel_WebPage'                  => array(
				'fi' => 'Verkkosivu',
				'sv' => 'Webbsida',
				'en' => 'Web page',
			),
			'channel_ServiceLocation'          => array(
				'fi' => 'Palvelupaikka',
				'sv' => 'Serviceställe',
				'en' => 'Service location',
			),
			'channel_TelephoneService'         => array(
				'fi' => 'Puhelinasiointi',
				'sv' => 'Telefonservice',
				'en' => 'Telephone service',
			),
			'channel_PrintableForm'            => array(
				'fi' => 'Tulostettava lomake',
				'sv' => 'Blankett',
				'en' => 'Printable form',
			),
			'day_monday'                       => array(
				'fi' => 'maanantai',
				'sv' => 'måndag',
				'en' => 'Monday',
			),
			'day_tuesday'                      => array(
				'fi' => 'tiistai',
				'sv' => 'tisdag',
				'en' => 'Tuesday',
			),
			'day_wednesday'                    => array(
				'fi' => 'keskiviikko',
				'sv' => 'onsdag',
				'en' => 'Wednesday',
			),
			'day_thursday'                     => array(
				'fi' => 'torstai',
				'sv' => 'torsdag',
				'en' => 'Thursday',
			),
			'day_friday'                       => array(
				'fi' => 'perjantai',
				'sv' => 'fredag',
				'en' => 'Friday',
			),
			'day_saturday'                     => array(
				'fi' => 'lauantai',
				'sv' => 'lördag',
				'en' => 'Saturday',
			),
			'day_sunday'                       => array(
				'fi' => 'sunnuntai',
				'sv' => 'söndag',
				'en' => 'Sunday',
			),
			'day_short_monday'                 => array(
				'fi' => 'ma',
				'sv' => 'mån',
				'en' => 'Mon',
			),
			'day_short_tuesday'                => array(
				'fi' => 'ti',
				'sv' => 'tis',
				'en' => 'Tue',
			),
			'day_short_wednesday'              => array(
				'fi' => 'ke',
				'sv' => 'ons',
				'en' => 'Wed',
			),
			'day_short_thursday'               => array(
				'fi' => 'to',
				'sv' => 'tors',
				'en' => 'Thu',
			),
			'day_short_friday'                 => array(
				'fi' => 'pe',
				'sv' => 'fre',
				'en' => 'Fri',
			),
			'day_short_saturday'               => array(
				'fi' => 'la',
				'sv' => 'lör',
				'en' => 'Sat',
			),
			'day_short_sunday'                 => array(
				'fi' => 'su',
				'sv' => 'sön',
				'en' => 'Sun',
			),
			'holiday_NewYearEve'               => array(
				'fi' => 'Uudenvuodenaatto',
				'sv' => 'Nyårsafton',
				'en' => "New Year's Eve",
			),
			'holiday_NewYearDay'               => array(
				'fi' => 'Uudenvuodenpäivä',
				'sv' => 'Nyårsdagen',
				'en' => "New Year's Day",
			),
			'holiday_Epiphany'                 => array(
				'fi' => 'Loppiainen',
				'sv' => 'Trettondedagen',
				'en' => 'Epiphany',
			),
			'holiday_MaundyThursday'           => array(
				'fi' => 'Kiirastorstai',
				'sv' => 'Skärtorsdagen',
				'en' => 'Maundy Thursday',
			),
			'holiday_GoodFriday'               => array(
				'fi' => 'Pitkäperjantai',
				'sv' => 'Långfredagen',
				'en' => 'Good Friday',
			),
			'holiday_EasterSunday'             => array(
				'fi' => 'Pääsiäispäivä',
				'sv' => 'Påskdagen',
				'en' => 'Easter Sunday',
			),
			'holiday_EasterMonday'             => array(
				'fi' => '2. pääsiäispäivä',
				'sv' => 'Annandag påsk',
				'en' => 'Easter Monday',
			),
			'holiday_MayDayEve'                => array(
				'fi' => 'Vappuaatto',
				'sv' => 'Valborgsmässoafton',
				'en' => 'May Day Eve',
			),
			'holiday_MayDay'                   => array(
				'fi' => 'Vappu',
				'sv' => 'Första maj',
				'en' => 'May Day',
			),
			'holiday_AscensionDay'             => array(
				'fi' => 'Helatorstai',
				'sv' => 'Kristi himmelsfärdsdag',
				'en' => 'Ascension Day',
			),
			'holiday_WhitSunday'               => array(
				'fi' => 'Helluntai',
				'sv' => 'Pingstdagen',
				'en' => 'Whit Sunday',
			),
			'holiday_MidsummerEve'             => array(
				'fi' => 'Juhannusaatto',
				'sv' => 'Midsommarafton',
				'en' => 'Midsummer Eve',
			),
			'holiday_MidsummerDay'             => array(
				'fi' => 'Juhannuspäivä',
				'sv' => 'Midsommardagen',
				'en' => 'Midsummer Day',
			),
			'holiday_AllSaintsDay'             => array(
				'fi' => 'Pyhäinpäivä',
				'sv' => 'Alla helgons dag',
				'en' => "All Saints' Day",
			),
			'holiday_IndependenceDay'          => array(
				'fi' => 'Itsenäisyyspäivä',
				'sv' => 'Självständighetsdagen',
				'en' => 'Independence Day',
			),
			'holiday_ChristmasEve'             => array(
				'fi' => 'Jouluaatto',
				'sv' => 'Julafton',
				'en' => 'Christmas Eve',
			),
			'holiday_ChristmasDay'             => array(
				'fi' => 'Joulupäivä',
				'sv' => 'Juldagen',
				'en' => 'Christmas Day',
			),
			'holiday_SecondDayOfChristmas'     => array(
				'fi' => 'Tapaninpäivä',
				'sv' => 'Annandag jul',
				'en' => "St. Stephen's Day",
			),
			'no_service_selected'              => array(
				'fi' => 'Valitse näytettävä palvelu lohkon asetuksista.',
				'sv' => 'Välj tjänst i blockets inställningar.',
				'en' => 'Select a service in the block settings.',
			),
			'service_not_found'                => array(
				'fi' => 'Palvelua ei löydy. Se on ehkä arkistoitu tai sitä ei ole vielä synkronoitu.',
				'sv' => 'Tjänsten hittades inte.',
				'en' => 'Service not found.',
			),
		);
		return $labels;
	}
}
