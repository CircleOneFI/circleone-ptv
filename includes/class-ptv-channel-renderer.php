<?php

/**
 * Renders one PTV service channel as a card, as seen through its connection
 * to a service.
 *
 * Rules from the PTV v12 documentation implemented here:
 *  - Connection (liitos) service hours and contacts replace the channel's own
 *    when the connection provides any.
 *  - Contact rows are grouped by label and ordered: web, email, phone, sms,
 *    fax, visiting address, postal address, delivery address.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Channel_Renderer {

	/** Options this renderer reads from the block attributes, with their defaults. */
	public const DEFAULTS = array(
		'showServiceHours'       => true,
		'showChannelDescription' => false,
		'showServiceLanguages'   => true,
		'accordionChannelTypes'  => array( 'ServiceLocation' ),
		'accordionExclusive'     => true,
	);

	public static function name( array $channel, string $lang, array $mt = array() ): string {
		$v = Ptv_Lang::pick_version( $channel['languageVersions'] ?? null, $lang, $mt ) ?? array();
		if ( ! empty( $v['isAlternativeNamePrimary'] ) && ! empty( $v['alternativeName'] ) ) {
			return (string) $v['alternativeName'];
		}
		return (string) ( $v['name'] ?? '' );
	}

	/**
	 * Render one channel card: contacts, addresses, hours, forms and charge of the
	 * channel as seen through its connection to the service.
	 *
	 * @param array $options Block attributes; missing keys take self::DEFAULTS.
	 * @param int   $h       Heading level of the channel name.
	 * @param array $mt      Machine translations of the channel (lang => entry).
	 */
	public static function render( array $channel, array $connection, string $lang, array $options = array(), int $h = 4, array $mt = array() ): string {
		$atts = $options + self::DEFAULTS;
		$raw  = (string) ( $channel['serviceChannelType'] ?? '' );
		$type = Ptv_Channel_Type::tryFrom( $raw );
		$cv   = Ptv_Lang::pick_version( $channel['languageVersions'] ?? null, $lang, $mt ) ?? array();
		$xv   = Ptv_Lang::pick_version( $connection['languageVersions'] ?? null, $lang ) ?? array();
		$name = self::name( $channel, $lang, $mt );

		$body = '';

		// Requirements and accessibility of electronic channels, languages of every channel.
		$chmeta = '';
		if ( $type === Ptv_Channel_Type::EService ) {
			if ( ( $channel['electronicIdentification'] ?? '' ) === 'Required' ) {
				$chmeta .= '<li>' . esc_html( Ptv_Lang::label( 'identification_required', $lang ) ) . '</li>';
			}
			if ( ( $channel['electronicSignature']['type'] ?? '' ) === 'Required' ) {
				$chmeta .= '<li>' . esc_html( Ptv_Lang::label( 'signature_required', $lang ) ) . '</li>';
			}
		}
		$level = (string) ( $cv['accessibilityClassificationLevel'] ?? '' );
		if ( in_array( $level, array( 'FullyCompliant', 'PartiallyCompliant', 'NonCompliant' ), true ) ) {
			$chmeta .= '<li>' . esc_html( Ptv_Lang::label( 'accessibility_' . $level, $lang ) ) . '</li>';
		}
		if ( $chmeta !== '' ) {
			$body .= '<ul class="ptv-channel__requirements">' . $chmeta . '</ul>';
		}

		// Connection description supplements the channel.
		if ( ! empty( $xv['description'] ) ) {
			$body .= '<div class="ptv-channel__connection-description">' . Ptv_Html::rich( (string) $xv['description'], $xv ) . '</div>';
		}
		if ( $atts['showChannelDescription'] ) {
			$text = $cv['description'] ?? $cv['summary'] ?? '';
			if ( is_string( $text ) && $text !== '' ) {
				$body .= '<div class="ptv-channel__description">' . Ptv_Html::rich( $text, $cv ) . '</div>';
			}
		} elseif ( ! empty( $cv['summary'] ) ) {
			$body .= '<p class="ptv-channel__summary">' . esc_html( (string) $cv['summary'] ) . '</p>';
		}

		// Primary action per channel type.
		if ( $type === Ptv_Channel_Type::EService || $type === Ptv_Channel_Type::WebPage ) {
			$url = $cv['webAddress']['url'] ?? '';
			if ( $url ) {
				$label = $type === Ptv_Channel_Type::EService ? 'go_to_eservice' : 'go_to_webpage';
				$body .= '<p class="ptv-channel__action">' . Ptv_Html::link( (string) $url, Ptv_Lang::label( $label, $lang ), 'ptv-button' ) . '</p>';
			}
		}

		$rows = array();
		if ( $type === Ptv_Channel_Type::ServiceLocation ) {
			$rows = array_merge(
				$rows,
				self::addresses_list( $channel['location']['streetAddresses'] ?? array(), 'address', $lang ),
				self::other_addresses_list( $channel['location']['otherAddresses'] ?? array(), $lang ),
				self::foreign_addresses_list( $channel['location']['foreignAddresses'] ?? array(), 'address', $lang )
			);
		}

		if ( $type === Ptv_Channel_Type::PrintableForm ) {
			$body .= self::form_files( $cv, $lang );
			$rows  = array_merge( $rows, self::delivery_addresses( $channel['deliveryAddresses'] ?? array(), $lang ) );
		}

		// Contacts: connection overrides channel when connection provides any.
		$rows  = array_merge( $rows, self::contacts( $channel, $cv, $connection, $xv, $type, $lang ) );
		$body .= self::contact_list( $rows, $lang );

		// Attachments (e-service and printable form).
		if ( ! empty( $cv['attachmentLinks'] ) && is_array( $cv['attachmentLinks'] ) ) {
			$items = '';
			foreach ( $cv['attachmentLinks'] as $att ) {
				if ( is_array( $att ) && ! empty( $att['url'] ) ) {
					$items .= '<li>' . Ptv_Html::link( (string) $att['url'], (string) ( $att['name'] ?? $att['url'] ) )
						. ( ! empty( $att['additionalInformation'] ) ? ' <span class="ptv-muted">' . esc_html( (string) $att['additionalInformation'] ) . '</span>' : '' )
						. '</li>';
				}
			}
			if ( $items !== '' ) {
				$body .= '<div class="ptv-channel__attachments"><span class="ptv-label">' . esc_html( Ptv_Lang::label( 'attachments', $lang ) ) . '</span><ul>' . $items . '</ul></div>';
			}
		}

		// Languages and service hours sit together after the contacts.
		if ( $atts['showServiceLanguages'] && ! empty( $channel['serviceLanguages'] ) ) {
			$body .= Ptv_Html::meta_line( 'service_languages', Ptv_Codes::names( 'language', (array) $channel['serviceLanguages'], $lang ), $lang );
		}

		// Service hours: connection hours replace channel hours when given.
		if ( $atts['showServiceHours'] ) {
			$hours = ! empty( $connection['serviceHours']['hours'] ) || ! empty( $connection['serviceHours']['holidayServiceHours'] )
				? $connection['serviceHours']
				: ( $channel['serviceHours'] ?? null );
			$body .= self::hours_block( is_array( $hours ) ? $hours : null, $lang );
		}

		// Charge information specific to this connection.
		$charge      = $connection['chargeType'] ?? null;
		$charge_info = $xv['chargeTypeAdditionalInformation'] ?? '';
		if ( $charge || $charge_info ) {
			$line = match ( $charge ) {
				'Free'    => Ptv_Lang::label( 'charge_free', $lang ),
				'Charged' => Ptv_Lang::label( 'charge_charged', $lang ),
				'Other'   => Ptv_Lang::label( 'charge_other', $lang ),
				default   => '',
			};
			$body .= '<div class="ptv-channel__charge">'
				. ( $line !== '' ? '<p>' . esc_html( $line ) . '</p>' : '' )
				. ( is_string( $charge_info ) ? Ptv_Html::rich( $charge_info, $xv ) : '' )
				. '</div>';
		}

		$heading = sprintf( '<h%1$d class="ptv-channel__name">%2$s</h%1$d>', $h, esc_html( $name ) );
		$id_attr = ' data-ptv-channel="' . esc_attr( (string) ( $channel['contentId'] ?? '' ) ) . '"';
		$slug    = $type ? $type->css() : strtolower( $raw );
		$class   = 'ptv-channel ptv-channel--' . esc_attr( $slug );

		// Native accordion: details/summary needs no JavaScript and stays accessible.
		if ( $type && in_array( $type->value, (array) $atts['accordionChannelTypes'], true ) ) {
			// Same name within a group: the browser keeps only one open (details name attribute, no JS).
			$name_attr = ! empty( $atts['accordionExclusive'] )
				? ' name="' . esc_attr( 'ptv-' . (string) ( $atts['serviceId'] ?? '' ) . '-' . $slug ) . '"'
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
	private static function row( string $label_key, string $kind, string $value_html ): array {
		return array( $label_key, $kind, $value_html );
	}

	/**
	 * Render rows as a definition list where each label appears once and
	 * its values follow as separate entries, in first-seen order.
	 *
	 * @param array<int, array{0:string,1:string,2:string}> $rows
	 */
	private static function contact_list( array $rows, string $lang ): string {
		$groups = array();
		foreach ( $rows as [$label_key, $kind, $value] ) {
			if ( $value === '' ) {
				continue;
			}
			$groups[ $label_key ][] = array( $kind, $value );
		}
		if ( ! $groups ) {
			return '';
		}
		// Quick contact methods first, then visiting addresses, then postal ones.
		$order  = array( 'web', 'email', 'phone', 'sms', 'fax', 'address', 'postal_address', 'delivery_address' );
		$sorted = array();
		foreach ( $order as $key ) {
			if ( isset( $groups[ $key ] ) ) {
				$sorted[ $key ] = $groups[ $key ];
			}
		}
		$groups = $sorted + $groups;
		$out    = '<dl class="ptv-contacts">';
		foreach ( $groups as $label_key => $values ) {
			$out .= '<dt class="ptv-label">' . esc_html( Ptv_Lang::label( $label_key, $lang ) ) . '</dt>';
			foreach ( $values as [$kind, $value] ) {
				$out .= '<dd class="ptv-contact ptv-contact--' . esc_attr( $kind ) . '">' . $value . '</dd>';
			}
		}
		return $out . '</dl>';
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function contacts( array $channel, array $cv, array $connection, array $xv, ?Ptv_Channel_Type $type, string $lang ): array {
		$conn_has_contacts = ! empty( $xv['contactPhoneNumbers'] ) || ! empty( $xv['contactEmails'] ) || ! empty( $xv['contactWebPages'] ) || ! empty( $xv['contactFaxNumbers'] )
			|| ! empty( $connection['contactAddresses']['streetAddresses'] ) || ! empty( $connection['contactAddresses']['postOfficeBoxAddresses'] )
			|| ! empty( $connection['contactAddresses']['foreignAddresses'] );

		if ( $conn_has_contacts ) {
			$phones = (array) ( $xv['contactPhoneNumbers'] ?? array() );
			$faxes  = (array) ( $xv['contactFaxNumbers'] ?? array() );
			$emails = (array) ( $xv['contactEmails'] ?? array() );
			$webs   = (array) ( $xv['contactWebPages'] ?? array() );
			$postal = $connection['contactAddresses'] ?? array();
		} else {
			$phones = (array) ( $cv['contactPhoneNumbers'] ?? $cv['supportPhoneNumbers'] ?? $cv['phoneNumbers'] ?? array() );
			$faxes  = (array) ( $cv['contactFaxNumbers'] ?? array() );
			$emails = (array) ( $cv['contactEmails'] ?? $cv['supportEmails'] ?? array() );
			$webs   = (array) ( $cv['contactWebPages'] ?? array() );
			$postal = $channel['contactAddresses'] ?? array();
		}

		$rows = array();
		foreach ( array_merge( $phones, $faxes ) as $phone ) {
			if ( is_array( $phone ) ) {
				$row = self::phone_row( $phone, $lang );
				if ( $row ) {
					$rows[] = $row;
				}
			}
		}
		foreach ( $emails as $email ) {
			$address = is_array( $email ) ? (string) ( $email['email'] ?? '' ) : (string) $email;
			if ( $address !== '' && is_email( $address ) ) {
				$rows[] = self::row( 'email', 'email', '<a href="mailto:' . esc_attr( $address ) . '">' . esc_html( $address ) . '</a>' );
			}
		}
		// Service locations show their web pages here; e-services and web pages already show their main link.
		if ( $type === Ptv_Channel_Type::ServiceLocation || $type === Ptv_Channel_Type::TelephoneService || $conn_has_contacts ) {
			foreach ( $webs as $web ) {
				if ( is_array( $web ) && ! empty( $web['url'] ) ) {
					$rows[] = self::row( 'web', 'web', Ptv_Html::link( (string) $web['url'], (string) ( $web['name'] ?? $web['url'] ) ) );
				}
			}
			if ( $type === Ptv_Channel_Type::TelephoneService && ! $conn_has_contacts && ! empty( $cv['webAddress']['url'] ) ) {
				$rows[] = self::row( 'web', 'web', Ptv_Html::link( (string) $cv['webAddress']['url'], (string) ( $cv['webAddress']['name'] ?: $cv['webAddress']['url'] ) ) );
			}
		}
		if ( is_array( $postal ) ) {
			$rows = array_merge(
				$rows,
				self::addresses_list( $postal['streetAddresses'] ?? array(), 'postal_address', $lang ),
				self::po_box_list( $postal['postOfficeBoxAddresses'] ?? array(), $lang ),
				self::foreign_addresses_list( $postal['foreignAddresses'] ?? array(), 'postal_address', $lang )
			);
		}
		return $rows;
	}

	/** @return array{0:string,1:string,2:string}|null */
	private static function phone_row( array $phone, string $lang ): ?array {
		$number = trim( (string) ( $phone['number'] ?? '' ) );
		if ( $number === '' ) {
			return null;
		}
		$type = (string) ( $phone['type'] ?? 'DomesticPhone' );
		$dial = trim( (string) ( $phone['dialCode'] ?? '' ) );
		if ( $dial !== '' && $dial[0] !== '+' ) {
			$dial = '+' . ltrim( $dial, '0' );
		}
		// Finnish landline and mobile numbers in groups; anything else as PTV has it.
		$full = Ptv_Phone::format( $type === 'DomesticPhone' ? '' : $dial, $number, $lang );
		if ( $full === '' ) {
			$full = $dial !== '' && $type !== 'DomesticPhone' ? $dial . ' ' . $number : $number;
		}
		$label = match ( $type ) {
			'Fax'   => 'fax',
			'Sms'   => 'sms',
			default => 'phone',
		};
		$charge = match ( (string) ( $phone['chargeType'] ?? '' ) ) {
			'Free'        => Ptv_Lang::label( 'phone_free', $lang ),
			'Charged'     => Ptv_Lang::label( 'phone_charged', $lang ),
			'ExtraCharge' => Ptv_Lang::label( 'phone_extra', $lang ),
			default       => '',
		};
		$extra = array_filter(
			array(
				$charge,
				is_string( $phone['chargeDescription'] ?? null ) ? trim( $phone['chargeDescription'] ) : '',
				is_string( $phone['additionalInformation'] ?? null ) ? trim( $phone['additionalInformation'] ) : '',
			)
		);
		$tel   = preg_replace( '/[^0-9+]/', '', ( $dial !== '' ? $dial : '' ) . $number );
		$link  = $type === 'Fax' ? esc_html( $full ) : '<a href="tel:' . esc_attr( $tel ) . '">' . esc_html( $full ) . '</a>';

		return self::row( $label, $label, $link . ( $extra ? ' <span class="ptv-muted">(' . esc_html( implode( ', ', $extra ) ) . ')</span>' : '' ) );
	}

	/* ------------------------------------------------------------ addresses */

	private static function format_street_address( array $address, string $lang ): string {
		$street = Ptv_Lang::pick_text( $address['streetName'] ?? null, $lang );
		$detail = trim( (string) ( $address['addressDetail'] ?? '' ) );
		$postal = trim( (string) ( $address['postalCode'] ?? '' ) );
		$office = self::post_office( $postal, $lang );
		$line1  = trim( $street . ' ' . $detail );
		$line2  = trim( $postal . ' ' . $office );
		return trim( $line1 . ( $line2 !== '' ? ', ' . $line2 : '' ) );
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function addresses_list( array $addresses, string $label_key, string $lang ): array {
		$rows = array();
		foreach ( $addresses as $address ) {
			if ( ! is_array( $address ) ) {
				continue;
			}
			$text = self::format_street_address( $address, $lang );
			if ( $text === '' ) {
				continue;
			}
			$info   = Ptv_Lang::pick_text( $address['additionalInformation'] ?? null, $lang );
			$rows[] = self::row(
				$label_key,
				'address',
				Ptv_Html::link( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $text ), $text )
				. ( $info !== '' ? ' <span class="ptv-muted">' . esc_html( $info ) . '</span>' : '' )
			);
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function other_addresses_list( array $addresses, string $lang ): array {
		$rows = array();
		foreach ( $addresses as $address ) {
			if ( ! is_array( $address ) ) {
				continue;
			}
			$info   = Ptv_Lang::pick_text( $address['additionalInformation'] ?? null, $lang );
			$postal = trim( (string) ( $address['postalCode'] ?? '' ) );
			$text   = trim( $info . ( $postal !== '' ? ', ' . $postal . ' ' . self::post_office( $postal, $lang ) : '' ) );
			if ( $text !== '' ) {
				$rows[] = self::row( 'address', 'address', esc_html( $text ) );
			}
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function foreign_addresses_list( array $addresses, string $label_key, string $lang ): array {
		$rows = array();
		foreach ( $addresses as $address ) {
			if ( ! is_array( $address ) ) {
				continue;
			}
			$text = Ptv_Lang::pick_text( $address['address'] ?? null, $lang );
			if ( $text !== '' ) {
				$rows[] = self::row( $label_key, 'address', esc_html( $text . ( ! empty( $address['countryCode'] ) ? ', ' . $address['countryCode'] : '' ) ) );
			}
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function po_box_list( array $addresses, string $lang ): array {
		$rows = array();
		foreach ( $addresses as $address ) {
			if ( ! is_array( $address ) ) {
				continue;
			}
			$box    = Ptv_Lang::pick_text( $address['postOfficeBox'] ?? null, $lang );
			$postal = trim( (string) ( $address['postalCode'] ?? '' ) );
			$text   = trim( Ptv_Lang::label( 'po_box', $lang ) . ' ' . $box . ( $postal !== '' ? ', ' . $postal . ' ' . self::post_office( $postal, $lang ) : '' ) );
			$info   = Ptv_Lang::pick_text( $address['additionalInformation'] ?? null, $lang );
			$rows[] = self::row( 'postal_address', 'address', esc_html( $text ) . ( $info !== '' ? ' <span class="ptv-muted">' . esc_html( $info ) . '</span>' : '' ) );
		}
		return $rows;
	}

	/** @return array<int, array{0:string,1:string,2:string}> */
	private static function delivery_addresses( array $addresses, string $lang ): array {
		$rows = array();
		foreach ( $addresses as $address ) {
			if ( ! is_array( $address ) ) {
				continue;
			}
			$recipient = Ptv_Lang::pick_text( $address['recipient'] ?? null, $lang );
			$text      = match ( (string) ( $address['deliveryAddressType'] ?? '' ) ) {
				'StreetAddress'       => self::format_street_address( $address, $lang ),
				'PostOfficeBox'       => trim( Ptv_Lang::label( 'po_box', $lang ) . ' ' . Ptv_Lang::pick_text( $address['postOfficeBox'] ?? null, $lang ) . ', ' . (string) ( $address['postalCode'] ?? '' ) . ' ' . self::post_office( (string) ( $address['postalCode'] ?? '' ), $lang ) ),
				'DeliveryInformation' => Ptv_Lang::pick_text( $address['deliveryInformation'] ?? null, $lang ),
				default               => '',
			};
			if ( $text === '' ) {
				continue;
			}
			$rows[] = self::row( 'delivery_address', 'address', esc_html( ( $recipient !== '' ? $recipient . ', ' : '' ) . $text ) );
		}
		return $rows;
	}

	private static function form_files( array $cv, string $lang ): string {
		$items = '';
		foreach ( (array) ( $cv['formFiles'] ?? array() ) as $file ) {
			if ( is_array( $file ) && ! empty( $file['url'] ) ) {
				$items .= '<li>' . Ptv_Html::link( (string) $file['url'], (string) ( $file['name'] ?? $file['url'] ) ) . ( ! empty( $file['type'] ) ? ' <span class="ptv-muted">(' . esc_html( strtoupper( (string) $file['type'] ) ) . ')</span>' : '' ) . '</li>';
			}
		}
		$out = '';
		if ( ! empty( $cv['formIdentifier'] ) ) {
			$out .= '<p class="ptv-channel__form-id"><span class="ptv-label">' . esc_html( Ptv_Lang::label( 'form_identifier', $lang ) ) . '</span> ' . esc_html( (string) $cv['formIdentifier'] ) . '</p>';
		}
		if ( $items !== '' ) {
			$out .= '<div class="ptv-channel__forms"><span class="ptv-label">' . esc_html( Ptv_Lang::label( 'forms', $lang ) ) . '</span><ul>' . $items . '</ul></div>';
		}
		return $out;
	}

	private static function hours_block( ?array $hours, string $lang ): string {
		$rows = Ptv_Hours::format( $hours, $lang );
		if ( ! $rows ) {
			return '';
		}
		$out = '<div class="ptv-hours"><span class="ptv-label">' . esc_html( Ptv_Lang::label( 'service_hours', $lang ) ) . '</span>';
		foreach ( $rows as $row ) {
			$out .= '<div class="ptv-hours__row ptv-hours__row--' . esc_attr( $row['type'] ) . '">';
			if ( $row['heading'] !== '' ) {
				$out .= '<div class="ptv-hours__heading">' . esc_html( $row['heading'] ) . '</div>';
			}
			if ( $row['lines'] ) {
				$out .= '<ul class="ptv-hours__lines"><li>' . implode( '</li><li>', array_map( 'esc_html', $row['lines'] ) ) . '</li></ul>';
			}
			if ( $row['info'] !== '' ) {
				$out .= '<div class="ptv-hours__info ptv-muted">' . esc_html( $row['info'] ) . '</div>';
			}
			$out .= '</div>';
		}
		return $out . '</div>';
	}

	/**
	 * Post office name for a postal code from the code lists the sync fills.
	 * Empty when the code has no name, so the address still renders.
	 */
	private static function post_office( string $postal_code, string $lang ): string {
		return $postal_code === '' ? '' : Ptv_Codes::name( 'postal', $postal_code, $lang );
	}
}
