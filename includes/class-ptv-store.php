<?php

/**
 * Local storage of PTV entities as hidden custom post types.
 *
 * One post per PTV content id. The raw API payload is stored in post meta so
 * rendering never calls the API. Post title is the Finnish (fallback: any)
 * name so the editor can search services with core REST.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Store {

	public const CPT_SERVICE = 'ptv_service';
	public const CPT_CHANNEL = 'ptv_channel';
	public const CPT_GD      = 'ptv_gd';

	public const META_CONTENT_ID  = '_ptv_content_id';
	public const META_DATA        = '_ptv_data';
	public const META_CONNECTIONS = '_ptv_connections';
	public const META_SYNC_RUN    = '_ptv_sync_run';
	public const META_MT          = '_ptv_mt';
	public const META_PUBLISHED   = '_ptv_published_at';
	public const META_TYPE        = '_ptv_type';
	public const META_ORG         = '_ptv_organization_id';

	public static function register_post_types(): void {
		$common = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'circleone-ptv',
			'show_in_rest'        => true,
			'supports'            => array( 'title', 'custom-fields' ), // custom-fields: expose registered meta in REST for the editor.
			'capability_type'     => 'post',
			'capabilities'        => array(
				'create_posts' => 'do_not_allow',
			),
			'map_meta_cap'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
		);

		register_post_type(
			self::CPT_SERVICE,
			array_merge(
				$common,
				array(
					'labels'    => array(
						'name'          => __( 'PTV-palvelut', 'circleone-ptv' ),
						'singular_name' => __( 'PTV-palvelu', 'circleone-ptv' ),
						'search_items'  => __( 'Hae palveluja', 'circleone-ptv' ),
						'not_found'     => __( 'Palveluja ei ole synkronoitu.', 'circleone-ptv' ),
					),
					'rest_base' => 'ptv-services',
				)
			)
		);

		register_post_type(
			self::CPT_CHANNEL,
			array_merge(
				$common,
				array(
					'labels'    => array(
						'name'          => __( 'PTV-asiointikanavat', 'circleone-ptv' ),
						'singular_name' => __( 'PTV-asiointikanava', 'circleone-ptv' ),
					),
					'rest_base' => 'ptv-channels',
				)
			)
		);

		register_post_type(
			self::CPT_GD,
			array_merge(
				$common,
				array(
					'labels'       => array(
						'name'          => __( 'PTV-pohjakuvaukset', 'circleone-ptv' ),
						'singular_name' => __( 'PTV-pohjakuvaus', 'circleone-ptv' ),
					),
					'show_in_rest' => false,
				)
			)
		);

		register_post_meta(
			self::CPT_SERVICE,
			self::META_CONTENT_ID,
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
		register_post_meta(
			self::CPT_SERVICE,
			self::META_TYPE,
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
	}

	/** @return string[] All post types managed by this plugin. */
	public static function post_types(): array {
		return array( self::CPT_SERVICE, self::CPT_CHANNEL, self::CPT_GD );
	}

	/**
	 * Post id by PTV content id. upsert() stores the content id as post_name,
	 * which is indexed; the meta lookup is a fallback in case WordPress ever
	 * gave the post a suffixed slug, so a sync never creates duplicates.
	 */
	public static function find_post_id( string $post_type, string $content_id ): int {
		if ( $content_id === '' ) {
			return 0;
		}
		$query = array(
			'post_type'      => $post_type,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);
		$ids   = get_posts( $query + array( 'name' => sanitize_title( $content_id ) ) );
		if ( ! $ids ) {
			$ids = get_posts(
				$query + array(
					'meta_key'   => self::META_CONTENT_ID,
					'meta_value' => $content_id,
				)
			);
		}
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Insert or update an entity. Returns the post id.
	 */
	public static function upsert( string $post_type, array $data, string $sync_run ): int {
		$content_id = (string) ( $data['contentId'] ?? '' );
		if ( $content_id === '' ) {
			return 0;
		}

		$title   = self::title_from( $data );
		$post_id = self::find_post_id( $post_type, $content_id );
		$postarr = array(
			'post_type'   => $post_type,
			'post_title'  => $title !== '' ? $title : $content_id,
			'post_status' => 'publish',
			'post_name'   => sanitize_title( $content_id ),
		);

		if ( $post_id ) {
			$postarr['ID'] = $post_id;
			wp_update_post( wp_slash( $postarr ) );
		} else {
			$post_id = (int) wp_insert_post( wp_slash( $postarr ) );
		}
		if ( ! $post_id ) {
			return 0;
		}

		update_post_meta( $post_id, self::META_CONTENT_ID, $content_id );
		update_post_meta( $post_id, self::META_DATA, wp_slash( wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
		update_post_meta( $post_id, self::META_SYNC_RUN, $sync_run );
		update_post_meta( $post_id, self::META_TYPE, (string) ( $data['serviceType'] ?? $data['serviceChannelType'] ?? $data['organizationType'] ?? '' ) );
		if ( ! empty( $data['organizationContentId'] ) ) {
			update_post_meta( $post_id, self::META_ORG, (string) $data['organizationContentId'] );
		}
		if ( ! empty( $data['publishedAt'] ) ) {
			update_post_meta( $post_id, self::META_PUBLISHED, (string) $data['publishedAt'] );
		}
		return $post_id;
	}

	/** Mark a post as seen by a sync run without changing its data. */
	public static function touch( int $post_id, string $sync_run ): void {
		update_post_meta( $post_id, self::META_SYNC_RUN, $sync_run );
	}

	/**
	 * Machine translations of an entity: lang => ['fields' => [...], 'hashes' => [...], 'translated_at' => ts].
	 */
	public static function get_mt( int $post_id ): array {
		$raw = get_post_meta( $post_id, self::META_MT, true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	public static function set_mt( int $post_id, array $mt ): void {
		if ( ! $mt ) {
			delete_post_meta( $post_id, self::META_MT );
			return;
		}
		update_post_meta( $post_id, self::META_MT, wp_slash( wp_json_encode( $mt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
	}

	/**
	 * Entity data plus machine translations by content id.
	 *
	 * @return array{post_id:int, data:array, mt:array}|null
	 */
	public static function get_entity( string $post_type, string $content_id ): ?array {
		$post_id = self::find_post_id( $post_type, $content_id );
		if ( ! $post_id ) {
			return null;
		}
		$data = self::get_data( $post_id );
		if ( ! $data ) {
			return null;
		}
		return array(
			'post_id' => $post_id,
			'data'    => $data,
			'mt'      => self::get_mt( $post_id ),
		);
	}

	/** @return int[] Post ids of a type. */
	public static function all_ids( string $post_type ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/** Delete a post by content id if it exists. Returns true when something was deleted. */
	public static function delete_by_content_id( string $post_type, string $content_id ): bool {
		$post_id = self::find_post_id( $post_type, $content_id );
		if ( ! $post_id ) {
			return false;
		}
		wp_delete_post( $post_id, true );
		return true;
	}

	public static function set_connections( int $service_post_id, array $connections ): void {
		update_post_meta( $service_post_id, self::META_CONNECTIONS, wp_slash( wp_json_encode( array_values( $connections ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
	}

	/** @return array|null Decoded entity payload. */
	public static function get_data( int $post_id ): ?array {
		$raw = get_post_meta( $post_id, self::META_DATA, true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return null;
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : null;
	}

	/** @return array[] */
	public static function get_connections( int $service_post_id ): array {
		$raw = get_post_meta( $service_post_id, self::META_CONNECTIONS, true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	public static function get_by_content_id( string $post_type, string $content_id ): ?array {
		$post_id = self::find_post_id( $post_type, $content_id );
		return $post_id ? self::get_data( $post_id ) : null;
	}

	/**
	 * Delete posts of a type that were not touched by the given sync run.
	 *
	 * @return int Number of deleted posts.
	 */
	public static function delete_stale( string $post_type, string $sync_run ): int {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => self::META_SYNC_RUN,
						'value'   => $sync_run,
						'compare' => '!=',
					),
					array(
						'key'     => self::META_SYNC_RUN,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		return count( $ids );
	}

	public static function count( string $post_type ): int {
		$counts = wp_count_posts( $post_type );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	public static function delete_all(): void {
		foreach ( self::post_types() as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		}
	}

	private static function title_from( array $data ): string {
		$versions = $data['languageVersions'] ?? array();
		if ( ! is_array( $versions ) ) {
			return '';
		}
		foreach ( array_merge( array( 'fi' ), Ptv_Settings::LANGUAGES ) as $lang ) {
			if ( ! empty( $versions[ $lang ]['name'] ) ) {
				return (string) $versions[ $lang ]['name'];
			}
		}
		return '';
	}
}
