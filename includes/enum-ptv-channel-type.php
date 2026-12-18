<?php

/**
 * The five PTV service channel types (asiointikanava), declared in the default
 * display order: short channels first, service locations (often dozens) last.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Ptv_Channel_Type: string {

	case EService         = 'EService';
	case WebPage          = 'WebPage';
	case TelephoneService = 'TelephoneService';
	case PrintableForm    = 'PrintableForm';
	case ServiceLocation  = 'ServiceLocation';

	/** Label key for Ptv_Lang::label(). */
	public function label_key(): string {
		return 'channel_' . $this->value;
	}

	/** Lower case value for CSS class and accordion group names. */
	public function css(): string {
		return strtolower( $this->value );
	}

	/** @return string[] PTV values in default display order, for block attribute defaults. */
	public static function values(): array {
		return array_column( self::cases(), 'value' );
	}

	/**
	 * Display order: the configured types first, then every type the
	 * configuration left out, in default order. Unknown strings are ignored.
	 *
	 * @param string[] $preferred
	 * @return self[]
	 */
	public static function ordered( array $preferred ): array {
		$order = array();
		foreach ( array_merge( array_map( self::tryFrom( ... ), $preferred ), self::cases() ) as $type ) {
			if ( $type instanceof self && ! in_array( $type, $order, true ) ) {
				$order[] = $type;
			}
		}
		return $order;
	}
}
