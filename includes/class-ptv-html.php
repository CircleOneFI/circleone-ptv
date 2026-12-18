<?php

/**
 * Small HTML building blocks shared by the renderers: safe links, rich text
 * and label/value lines. Not a seam, just the common escaping in one place.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Html {

	/** HTML allowed in machine translated rich text (output of Ptv_Markdown, translated). */
	public const ALLOWED_HTML = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'em'     => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
		'h3'     => array(),
		'h4'     => array(),
		'h5'     => array(),
		'h6'     => array(),
	);

	/**
	 * Rich text to HTML: Markdown for PTV versions, sanitised HTML for machine translations.
	 */
	public static function rich( ?string $text, array $version ): string {
		if ( ! is_string( $text ) || trim( $text ) === '' ) {
			return '';
		}
		if ( ! empty( $version['_machine'] ) ) {
			return wp_kses( $text, self::ALLOWED_HTML );
		}
		return Ptv_Markdown::to_html( $text );
	}

	public static function meta_line( string $label_key, string $value, string $lang ): string {
		if ( $value === '' ) {
			return '';
		}
		return '<div class="ptv-meta ptv-meta--' . esc_attr( str_replace( '_', '-', $label_key ) ) . '"><span class="ptv-label">' . esc_html( Ptv_Lang::label( $label_key, $lang ) ) . '</span> ' . esc_html( $value ) . '</div>';
	}

	public static function link( string $url, string $text, string $css_class = '' ): string {
		$safe_url = esc_url( $url );
		if ( $safe_url === '' ) {
			return esc_html( $text );
		}
		// Web links leave the site, so they open in a new tab with a safe rel. mailto: and tel: stay put.
		$external = (bool) preg_match( '#^https?://#i', $safe_url );
		return '<a href="' . $safe_url . '"'
			. ( $css_class !== '' ? ' class="' . esc_attr( $css_class ) . '"' : '' )
			. ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' )
			. '>' . esc_html( $text !== '' ? $text : $url ) . '</a>';
	}
}
