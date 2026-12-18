<?php

/**
 * Thin HTTP client for the PTV OUT API v12.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ptv_Api_Client {

	public const PAGE_SIZE = 100;

	/** Max number of ids per list filter; the gateway returns 400 above 20. */
	public const ID_CHUNK = 20;

	private readonly string $base_url;
	private readonly string $api_key;
	private readonly int $timeout;
	private int $request_count = 0;

	public function __construct( ?string $base_url = null, ?string $api_key = null, int $timeout = 30 ) {
		$this->base_url = rtrim( $base_url ?? Ptv_Settings::base_url(), '/' );
		$this->api_key  = $api_key ?? Ptv_Settings::api_key();
		$this->timeout  = $timeout;
	}

	public function request_count(): int {
		return $this->request_count;
	}

	/**
	 * GET a v12 endpoint. Array query values are joined with commas.
	 *
	 * @return array|WP_Error Decoded JSON body.
	 */
	public function get( string $path, array $query = array() ): array|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'ptv_no_api_key', 'PTV API key is not configured.' );
		}

		// Array values are sent as repeated parameters (key=a&key=b). The docs
		// describe a comma separated list, but the gateway rejects that with 400.
		$pairs = array();
		foreach ( $query as $key => $value ) {
			if ( $value === null || $value === '' || $value === array() ) {
				continue;
			}
			foreach ( (array) $value as $item ) {
				$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $item );
			}
		}

		$url = $this->base_url . '/api/v12/' . ltrim( $path, '/' );
		if ( $pairs ) {
			$url .= '?' . implode( '&', $pairs );
		}

		++$this->request_count;
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => $this->timeout,
				'headers' => array(
					'x-api-key' => $this->api_key,
					'Accept'    => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code === 404 ) {
			return new WP_Error( 'ptv_not_found', 'Not found: ' . $path, array( 'status' => 404 ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'ptv_http_' . $code,
				sprintf( 'PTV API %d for %s: %s', $code, $path, self::error_detail( $data ) ?: substr( $body, 0, 200 ) ),
				array( 'status' => $code )
			);
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'ptv_bad_json', 'PTV API returned invalid JSON for ' . $path );
		}
		return $data;
	}

	/**
	 * What PTV says went wrong. A validation error names its reasons in an
	 * "errors" list and puts only "See errors list" in the detail.
	 */
	private static function error_detail( mixed $data ): string {
		if ( ! is_array( $data ) ) {
			return '';
		}
		$reasons = array();
		foreach ( (array) ( $data['errors'] ?? array() ) as $error ) {
			if ( is_array( $error ) && is_string( $error['message'] ?? null ) && $error['message'] !== '' ) {
				$reasons[] = $error['message'];
			}
		}
		if ( $reasons ) {
			return substr( implode( '; ', $reasons ), 0, 400 );
		}
		$detail = $data['detail'] ?? $data['title'] ?? '';
		return is_string( $detail ) ? $detail : '';
	}

	/** @return array|WP_Error */
	public function search_services( array $query, int $page ): array|WP_Error {
		return $this->get(
			'service/search',
			array_merge(
				$query,
				array(
					'page'     => $page,
					'pageSize' => self::PAGE_SIZE,
				)
			)
		);
	}

	/** @return array|WP_Error */
	public function search_channels( array $query, int $page ): array|WP_Error {
		return $this->get(
			'service-channel/search',
			array_merge(
				$query,
				array(
					'page'     => $page,
					'pageSize' => self::PAGE_SIZE,
				)
			)
		);
	}

	/** @return array|WP_Error */
	public function search_connections( array $service_ids, int $page, array $query = array() ): array|WP_Error {
		return $this->get(
			'connection/search',
			array_merge(
				$query,
				array(
					'serviceContentIds' => $service_ids,
					'page'              => $page,
					'pageSize'          => self::PAGE_SIZE,
				)
			)
		);
	}

	/**
	 * Connections of any service published at or after a moment. No service
	 * filter: the caller keeps the ones it has a use for.
	 *
	 * @return array|WP_Error
	 */
	public function search_connections_since( string $since, int $page, array $query = array() ): array|WP_Error {
		return $this->get(
			'connection/search',
			array_merge(
				$query,
				array(
					'publishedAtOrAfter' => $since,
					'page'               => $page,
					'pageSize'           => self::PAGE_SIZE,
				)
			)
		);
	}

	/**
	 * Service and channel id pairs of connections archived at or after a moment.
	 *
	 * @return array|WP_Error
	 */
	public function archived_connections( string $since, int $page ): array|WP_Error {
		return $this->get(
			'connection/archived',
			array(
				'archivedAtOrAfter' => $since,
				'page'              => $page,
				'pageSize'          => self::PAGE_SIZE,
			)
		);
	}

	/** @return array|WP_Error */
	public function get_service( string $id ): array|WP_Error {
		return $this->get( 'service/' . $id );
	}

	/** @return array|WP_Error */
	public function get_channel( string $id ): array|WP_Error {
		return $this->get( 'service-channel/' . $id );
	}

	/** @return array|WP_Error */
	public function get_general_description( string $id ): array|WP_Error {
		return $this->get( 'general-description/' . $id );
	}

	/** @return array|WP_Error */
	public function get_organization( string $id ): array|WP_Error {
		return $this->get( 'organization/' . $id );
	}

	/** Quick connectivity and key check. @return true|WP_Error */
	public function ping(): true|WP_Error {
		$result = $this->get(
			'municipality-codes',
			array(
				'page'     => 1,
				'pageSize' => 1,
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}
}
