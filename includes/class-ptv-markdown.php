<?php

/**
 * Minimal Markdown renderer for PTV formatted text fields.
 *
 * PTV allows headings, paragraphs, emphasis and lists. Images and links are
 * not allowed in PTV content, so they are intentionally not supported and
 * raw HTML is always escaped.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Markdown {

	public static function to_html( ?string $markdown ): string {
		if ( $markdown === null ) {
			return '';
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", trim( $markdown ) );
		if ( $text === '' ) {
			return '';
		}

		$lines = explode( "\n", $text );
		$html  = '';
		$para  = array();
		$list  = null; // 'ul' | 'ol'
		$items = array();

		$flush_para = static function () use ( &$para, &$html ): void {
			if ( $para ) {
				$html .= '<p>' . implode( '<br>', $para ) . '</p>';
				$para  = array();
			}
		};
		$flush_list = static function () use ( &$list, &$items, &$html ): void {
			if ( $list !== null ) {
				$html .= '<' . $list . '><li>' . implode( '</li><li>', $items ) . '</li></' . $list . '>';
				$list  = null;
				$items = array();
			}
		};

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );

			if ( $trimmed === '' ) {
				// A blank line ends a paragraph but not a list: PTV authors often
				// separate list items with blank lines ("loose" lists).
				$flush_para();
				continue;
			}

			if ( preg_match( '/^#{1,6}\s*$/', $trimmed ) ) {
				// Heading marker without text: nothing to show.
				$flush_para();
				$flush_list();
				continue;
			}

			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*$/', $trimmed, $m ) ) {
				$flush_para();
				$flush_list();
				// PTV headings sit inside a page that already has h1/h2; shift down by two levels.
				$level = min( 6, strlen( $m[1] ) + 2 );
				$html .= '<h' . $level . '>' . self::inline( $m[2] ) . '</h' . $level . '>';
				continue;
			}

			if ( preg_match( '/^[-*+]\s+(.+)$/', $trimmed, $m ) ) {
				$flush_para();
				if ( $list !== 'ul' ) {
					$flush_list();
					$list = 'ul';
				}
				$items[] = self::inline( $m[1] );
				continue;
			}

			if ( preg_match( '/^\d+[.)]\s+(.+)$/', $trimmed, $m ) ) {
				$flush_para();
				if ( $list !== 'ol' ) {
					$flush_list();
					$list = 'ol';
				}
				$items[] = self::inline( $m[1] );
				continue;
			}

			if ( $list !== null && preg_match( '/^\s{2,}/', $line ) && $items ) {
				// Continuation line of a list item.
				$items[ count( $items ) - 1 ] .= ' ' . self::inline( $trimmed );
				continue;
			}

			// Any other text ends an open list.
			$flush_list();
			$para[] = self::inline( $trimmed );
		}
		$flush_para();
		$flush_list();

		return $html;
	}

	/**
	 * Escape text and apply bold/italic. Everything else stays literal.
	 */
	public static function inline( string $text ): string {
		$safe = esc_html( $text );
		$safe = preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $safe );
		$safe = preg_replace( '/__(?=\S)(.+?)(?<=\S)__/u', '<strong>$1</strong>', $safe );
		$safe = preg_replace( '/(?<![*\w])\*(?=\S)(.+?)(?<=\S)\*(?![*\w])/u', '<em>$1</em>', $safe );
		$safe = preg_replace( '/(?<![_\w])_(?=\S)(.+?)(?<=\S)_(?![_\w])/u', '<em>$1</em>', $safe );
		return $safe;
	}
}
