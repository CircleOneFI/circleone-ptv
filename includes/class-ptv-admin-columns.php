<?php

/**
 * Extra columns for the PTV services list in wp-admin.
 *
 * The list shows one post per PTV service with its Finnish name as the
 * title; these columns show which language versions exist in PTV, which
 * languages are machine translated, the responsible organisation and when
 * the version was published in PTV.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Admin_Columns {

	public static function register(): void {
		add_filter( 'manage_' . Ptv_Store::CPT_SERVICE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Ptv_Store::CPT_SERVICE . '_posts_custom_column', array( self::class, 'render' ), 10, 2 );
	}

	/**
	 * Adds the PTV columns right after the title.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$ptv = array(
			'ptv_languages'    => __( 'PTV-kielet', 'circleone-ptv' ),
			'ptv_machine'      => __( 'Konekäännetty', 'circleone-ptv' ),
			'ptv_organization' => __( 'Organisaatio', 'circleone-ptv' ),
			'ptv_published'    => __( 'Julkaistu PTV:ssä', 'circleone-ptv' ),
		);
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( $key === 'title' ) {
				$out += $ptv;
			}
		}
		return $out + $ptv;
	}

	public static function render( string $column, int $post_id ): void {
		echo esc_html( self::value( $column, $post_id ) );
	}

	/**
	 * Plain text value of one column for a stored service.
	 */
	public static function value( string $column, int $post_id ): string {
		$data = Ptv_Store::get_data( $post_id ) ?? array();
		return match ( $column ) {
			'ptv_languages'    => implode( ', ', array_keys( (array) ( $data['languageVersions'] ?? array() ) ) ),
			'ptv_machine'      => self::machine_languages( Ptv_Store::get_mt( $post_id ) ),
			'ptv_organization' => self::organization( (string) ( $data['organizationContentId'] ?? '' ) ),
			'ptv_published'    => self::date( (string) ( $data['publishedAt'] ?? '' ) ),
			default            => '',
		};
	}

	/** PTV timestamp (ISO 8601) as a site date, empty when missing or unparsable. */
	private static function date( string $iso ): string {
		$ts = $iso !== '' ? strtotime( $iso ) : false;
		return $ts ? wp_date( 'j.n.Y', $ts ) : '';
	}

	/** Organisation name in Finnish like the post title; empty until the sync has fetched it. */
	private static function organization( string $org_id ): string {
		if ( $org_id === '' ) {
			return '';
		}
		$name = Ptv_Codes::name( 'organization', $org_id, 'fi' );
		return $name === $org_id ? '' : $name;
	}

	/** "uk (31.10.2026), en (30.10.2026)" from the _ptv_mt map. */
	private static function machine_languages( array $mt ): string {
		$out = array();
		foreach ( $mt as $lang => $entry ) {
			$at    = (int) ( $entry['translated_at'] ?? 0 );
			$out[] = $at ? sprintf( '%s (%s)', $lang, wp_date( 'j.n.Y', $at ) ) : (string) $lang;
		}
		return implode( ', ', $out );
	}
}
