<?php

/**
 * Admin settings page and sync controls.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ptv_Admin {

	public const MENU_SLUG = 'circleone-ptv';
	public const PAGE_SLUG = 'circleone-ptv-settings';

	public static function register_menu(): void {
		add_menu_page(
			__( 'Palvelutietovaranto', 'circleone-ptv' ),
			__( 'PTV', 'circleone-ptv' ),
			'manage_options',
			self::MENU_SLUG,
			array( self::class, 'render_page' ),
			'dashicons-building',
			58
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'PTV-asetukset', 'circleone-ptv' ),
			__( 'Asetukset ja synkronointi', 'circleone-ptv' ),
			'manage_options',
			self::MENU_SLUG,
			array( self::class, 'render_page' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			'ptv_settings_group',
			Ptv_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => Ptv_Settings::defaults(),
			)
		);
	}

	public static function sanitize( $input ): array {
		$current = Ptv_Settings::all();
		$input   = is_array( $input ) ? $input : array();

		$api_key = isset( $input['api_key'] ) ? trim( (string) $input['api_key'] ) : '';
		// Empty submission keeps the stored key so it is never shown in the form.
		$current['api_key'] = $api_key !== '' ? $api_key : $current['api_key'];
		if ( ! empty( $input['clear_api_key'] ) ) {
			$current['api_key'] = '';
		}

		$env                    = (string) ( $input['environment'] ?? 'trn' );
		$current['environment'] = isset( Ptv_Settings::ENVIRONMENTS[ $env ] ) ? $env : 'trn';

		// The form sends a string. On the first save WordPress sanitizes twice
		// (update_option() and then add_option()), so the second pass gets the
		// already normalised array back and must keep it.
		$ids                         = $input['organization_ids'] ?? '';
		$ids                         = is_array( $ids )
			? array_filter( $ids, 'is_string' )
			: ( preg_split( '/[\s,;]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
		$ids                         = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'trim', $ids ) ), array( 'Ptv_Settings', 'is_uuid' ) ) ) );
		$current['organization_ids'] = $ids;

		$collection                       = strtolower( trim( (string) ( $input['service_collection_id'] ?? '' ) ) );
		$current['service_collection_id'] = Ptv_Settings::is_uuid( $collection ) ? $collection : '';

		$lang                        = (string) ( $input['default_language'] ?? 'fi' );
		$current['default_language'] = in_array( $lang, Ptv_Settings::LANGUAGES, true ) ? $lang : 'fi';

		$current['sync_enabled'] = ! empty( $input['sync_enabled'] );

		$email                   = sanitize_email( (string) ( $input['notify_email'] ?? '' ) );
		$current['notify_email'] = is_email( $email ) ? $email : '';

		$current['translation_enabled']     = ! empty( $input['translation_enabled'] );
		$scope                              = (string) ( $input['translation_scope'] ?? 'used' );
		$current['translation_scope']       = in_array( $scope, array( 'used', 'all' ), true ) ? $scope : 'used';
		$current['translation_char_budget'] = max( 0, (int) ( $input['translation_char_budget'] ?? Ptv_Settings::defaults()['translation_char_budget'] ) );

		// Verify the key against the selected environment so a wrong key is caught at save time.
		$key = Ptv_Settings::api_key_from_constant() ? Ptv_Settings::api_key() : (string) $current['api_key'];
		if ( $key !== '' ) {
			$base   = defined( 'PTV_API_BASE_URL' ) && PTV_API_BASE_URL ? (string) PTV_API_BASE_URL : Ptv_Settings::ENVIRONMENTS[ $current['environment'] ];
			$result = ( new Ptv_Api_Client( $base, $key, 15 ) )->ping();
			set_transient( 'ptv_key_check', is_wp_error( $result ) ? $result->get_error_message() : 'ok', 5 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( 'ptv_key_check' );
		}

		return $current;
	}

	public static function maybe_show_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen      = get_current_screen();
		$on_own_page = $screen && str_contains( (string) $screen->id, self::MENU_SLUG );
		if ( ! Ptv_Settings::is_configured() && ! $on_own_page ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'CircleOne PTV-palvelut: rajapinnan API-avain tai organisaatio puuttuu.', 'circleone-ptv' ),
				esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
				esc_html__( 'Avaa asetukset', 'circleone-ptv' )
			);
		}
		$last = Ptv_Sync::last_sync();
		if ( Ptv_Sync::is_failing() ) {
			printf(
				'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'PTV-synkronointi epäonnistuu. Sivusto näyttää viimeksi onnistuneesti haettua sisältöä.', 'circleone-ptv' ),
				esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
				esc_html__( 'Näytä loki', 'circleone-ptv' )
			);
		} elseif ( ! empty( $last['finished_at'] ) && ( time() - (int) $last['finished_at'] ) > 2 * DAY_IN_SECONDS && Ptv_Settings::get( 'sync_enabled' ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				/* translators: %s: date and time of the last sync */
				esc_html( sprintf( __( 'PTV-sisältöä ei ole synkronoitu sitten %s. Tarkista WP-Cron.', 'circleone-ptv' ), wp_date( 'j.n.Y H:i', (int) $last['finished_at'] ) ) )
			);
		}
		if ( $on_own_page && isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which notice to show
			$check = get_transient( 'ptv_key_check' );
			if ( $check === 'ok' ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'API-avain hyväksyttiin valitussa ympäristössä.', 'circleone-ptv' ) );
			} elseif ( is_string( $check ) && $check !== '' ) {
				printf( '<div class="notice notice-error"><p>%s %s</p></div>', esc_html__( 'API-avain hylättiin:', 'circleone-ptv' ), esc_html( $check ) );
			}
		}
		if ( $on_own_page && isset( $_GET['ptv_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which notice to show
			$messages = array(
				'started'    => array( 'success', __( 'Synkronointi käynnistetty. Se jatkuu taustalla, jos se ei ehtinyt valmistua.', 'circleone-ptv' ) ),
				'running'    => array( 'warning', __( 'Synkronointi on jo käynnissä.', 'circleone-ptv' ) ),
				'cancelled'  => array( 'info', __( 'Synkronointi peruttu.', 'circleone-ptv' ) ),
				'cancelling' => array( 'info', __( 'Peruutus pyydetty. Käynnissä oleva synkronointi pysähtyy ennen seuraavaa rajapintapyyntöä.', 'circleone-ptv' ) ),
				'notconf'    => array( 'error', __( 'Täytä ensin API-avain ja vähintään yksi organisaatio tai palvelukokonaisuus.', 'circleone-ptv' ) ),
			);
			$key      = sanitize_key( wp_unslash( (string) $_GET['ptv_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which notice to show
			if ( isset( $messages[ $key ] ) ) {
				printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
			}
		}
	}

	public static function handle_sync_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Ei oikeuksia.', 'circleone-ptv' ) );
		}
		check_admin_referer( 'ptv_sync_now' );

		$redirect = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		if ( ! Ptv_Settings::is_configured() ) {
			wp_safe_redirect( add_query_arg( 'ptv_msg', 'notconf', $redirect ) );
			exit;
		}
		if ( Ptv_Sync::is_running() ) {
			wp_safe_redirect( add_query_arg( 'ptv_msg', 'running', $redirect ) );
			exit;
		}
		$mode = Ptv_Sync_Mode::tryFrom( sanitize_key( (string) ( $_GET['mode'] ?? '' ) ) ) ?? Ptv_Sync_Mode::Full;
		if ( ! Ptv_Sync::start( $mode, false ) ) {
			wp_safe_redirect( add_query_arg( 'ptv_msg', 'running', $redirect ) );
			exit;
		}
		// Do as much as possible inside this request, then hand over to cron.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		Ptv_Sync::run_to_completion( 20 );
		wp_safe_redirect( add_query_arg( 'ptv_msg', 'started', $redirect ) );
		exit;
	}

	public static function handle_cancel_sync(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Ei oikeuksia.', 'circleone-ptv' ) );
		}
		check_admin_referer( 'ptv_cancel_sync' );
		$msg = Ptv_Sync::cancel() ? 'cancelled' : 'cancelling';
		wp_safe_redirect( add_query_arg( 'ptv_msg', $msg, admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
	}

	/** First four characters, then dots, then the length. Never the full key. */
	public static function mask_key( string $key ): string {
		return substr( $key, 0, 4 ) . str_repeat( '•', 6 ) . ' (' . strlen( $key ) . ' merkkiä)';
	}

	/** Whether the code lists are loaded and when, for the status table. */
	public static function codes_status_text(): string {
		$status = Ptv_Codes::status();
		if ( $status['loaded'] ) {
			/* translators: %s: date and time the code lists were last loaded */
			return sprintf( __( 'Ladattu %s.', 'circleone-ptv' ), wp_date( 'j.n.Y H:i', $status['updated_at'] ) );
		}
		if ( $status['updated_at'] === 0 ) {
			return __( 'Ei ladattu. Seuraava synkronointi hakee ne.', 'circleone-ptv' );
		}
		$labels = array(
			'language'     => __( 'kielet', 'circleone-ptv' ),
			'municipality' => __( 'kunnat', 'circleone-ptv' ),
			'region'       => __( 'maakunnat', 'circleone-ptv' ),
			'wellbeing'    => __( 'hyvinvointialueet', 'circleone-ptv' ),
			'postal'       => __( 'postinumerot', 'circleone-ptv' ),
		);
		$names  = array_map( static fn( string $list_name ): string => $labels[ $list_name ] ?? $list_name, $status['missing'] );
		/* translators: %s: comma separated names of the missing code lists */
		return sprintf( __( 'Osa puuttuu: %s. Seuraava synkronointi hakee ne.', 'circleone-ptv' ), implode( ', ', $names ) );
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = Ptv_Settings::all();
		$state     = Ptv_Sync::state();
		$last      = Ptv_Sync::last_sync();
		$next      = wp_next_scheduled( Ptv_Sync::CRON_SCHEDULED );
		$next_full = wp_next_scheduled( Ptv_Sync::CRON_FULL );
		$usage     = Ptv_Translator::is_available() ? Ptv_Translator::usage() : null;
		$key_set   = Ptv_Settings::api_key() !== '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Palvelutietovaranto (PTV v12)', 'circleone-ptv' ); ?></h1>

			<h2 class="title"><?php esc_html_e( 'Synkronointi', 'circleone-ptv' ); ?></h2>
			<table class="widefat striped" style="max-width:900px">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tila', 'circleone-ptv' ); ?></th>
						<td>
							<?php
							$status = (string) ( $state['status'] ?? 'idle' );
							echo esc_html( $status );
							if ( $status === 'running' ) {
								/* translators: %d: number of API requests */
								printf( ' (%s, %s)', esc_html( (string) ( $state['step'] ?? '' ) ), esc_html( sprintf( __( '%d pyyntöä', 'circleone-ptv' ), (int) ( $state['requests'] ?? 0 ) ) ) );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Viimeisin onnistunut synkronointi', 'circleone-ptv' ); ?></th>
						<td>
							<?php
							if ( ! empty( $last['finished_at'] ) ) {
								echo esc_html( wp_date( 'j.n.Y H:i', (int) $last['finished_at'] ) . ' (' . ( $last['mode'] ?? '' ) . ')' );
								$c = $last['counts'] ?? array();
								printf(
									' &middot; %s',
									esc_html(
										sprintf(
										/* translators: 1: services, 2: connections, 3: channels, 4: general descriptions, 5: machine translated */
											__( '%1$d palvelua, %2$d liitosta, %3$d kanavaa, %4$d pohjakuvausta, %5$d käännettyä', 'circleone-ptv' ),
											(int) ( $c['services'] ?? 0 ),
											(int) ( $c['connections'] ?? 0 ),
											(int) ( $c['channels'] ?? 0 ),
											(int) ( $c['gds'] ?? 0 ),
											(int) ( $c['translated'] ?? 0 )
										)
									)
								);
								if ( ! empty( $last['full_started_at'] ) ) {
									/* translators: %s: date and time of the last full sync */
									printf( ' &middot; %s', esc_html( sprintf( __( 'viimeisin täysi %s', 'circleone-ptv' ), wp_date( 'j.n.Y H:i', (int) $last['full_started_at'] ) ) ) );
								}
							} else {
								esc_html_e( 'Ei vielä', 'circleone-ptv' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Paikallinen sisältö', 'circleone-ptv' ); ?></th>
						<td>
							<?php
							printf(
								/* translators: 1: services, 2: service channels, 3: general descriptions */
								esc_html__( '%1$d palvelua, %2$d asiointikanavaa, %3$d pohjakuvausta', 'circleone-ptv' ),
								(int) Ptv_Store::count( Ptv_Store::CPT_SERVICE ),
								(int) Ptv_Store::count( Ptv_Store::CPT_CHANNEL ),
								(int) Ptv_Store::count( Ptv_Store::CPT_GD )
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Koodistot', 'circleone-ptv' ); ?></th>
						<td><?php echo esc_html( self::codes_status_text() ); ?> <span class="description"><?php esc_html_e( 'Kielten, kuntien, alueiden ja postitoimipaikkojen nimet. Koodia, jolle ei ole nimeä, ei näytetä sivulla.', 'circleone-ptv' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Seuraava ajastettu synkronointi', 'circleone-ptv' ); ?></th>
						<td>
							<?php echo $next ? esc_html( wp_date( 'j.n.Y H:i', (int) $next ) ) : esc_html__( 'Ei ajastettu', 'circleone-ptv' ); ?> (<?php esc_html_e( 'inkrementaalinen, kaksi kertaa vuorokaudessa', 'circleone-ptv' ); ?>)
							&middot; <?php echo $next_full ? esc_html( wp_date( 'j.n.Y H:i', (int) $next_full ) ) : esc_html__( 'Ei ajastettu', 'circleone-ptv' ); ?> (<?php esc_html_e( 'täysi, kerran viikossa', 'circleone-ptv' ); ?>)
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Lokitiedosto', 'circleone-ptv' ); ?></th>
						<td><code><?php echo esc_html( Ptv_Logger::destination_label() ); ?></code> <span class="description"><?php esc_html_e( 'Polun voi vaihtaa vakiolla PTV_LOG_FILE. WP-CLI: wp ptv log', 'circleone-ptv' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Konekäännös (DeepL)', 'circleone-ptv' ); ?></th>
						<td>
							<?php
							if ( ! Ptv_Translator::is_available() ) {
								esc_html_e( 'Ei käytettävissä: Polylang Pron konekäännös ei ole päällä.', 'circleone-ptv' );
							} elseif ( is_wp_error( $usage ) ) {
								echo esc_html( $usage->get_error_message() );
							} else {
								printf(
									/* translators: 1: characters used, 2: character limit, 3: site languages */
									esc_html__( 'Käytössä. DeepL-kiintiö: %1$s / %2$s merkkiä. Sivuston kielet: %3$s.', 'circleone-ptv' ),
									esc_html( number_format_i18n( (int) ( $usage['character_count'] ?? 0 ) ) ),
									esc_html( number_format_i18n( (int) ( $usage['character_limit'] ?? 0 ) ) ),
									esc_html( implode( ', ', Ptv_Lang::site_languages() ) )
								);
							}
							?>
						</td>
					</tr>
				</tbody>
			</table>
			<p>
				<?php if ( Ptv_Sync::is_running() ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ptv_cancel_sync' ), 'ptv_cancel_sync' ) ); ?>"><?php esc_html_e( 'Peru synkronointi', 'circleone-ptv' ); ?></a>
				<?php else : ?>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ptv_sync_now' ), 'ptv_sync_now' ) ); ?>"><?php esc_html_e( 'Synkronoi nyt (täysi)', 'circleone-ptv' ); ?></a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ptv_sync_now&mode=incremental' ), 'ptv_sync_now' ) ); ?>"><?php esc_html_e( 'Hae vain muutokset', 'circleone-ptv' ); ?></a>
				<?php endif; ?>
				<span class="description"><?php esc_html_e( 'WP-CLI: wp ptv sync', 'circleone-ptv' ); ?></span>
			</p>
			<?php if ( ! empty( $state['log'] ) ) : ?>
				<details <?php echo in_array( $state['status'] ?? '', array( 'running', 'error' ), true ) ? 'open' : ''; ?>>
					<summary><?php esc_html_e( 'Synkronointiloki', 'circleone-ptv' ); ?></summary>
					<pre style="max-height:300px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:8px;font-size:12px"><?php echo esc_html( implode( "\n", array_slice( (array) $state['log'], -60 ) ) ); ?></pre>
				</details>
			<?php endif; ?>

			<hr>
			<h2 class="title"><?php esc_html_e( 'Asetukset', 'circleone-ptv' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'ptv_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ptv_environment"><?php esc_html_e( 'Ympäristö', 'circleone-ptv' ); ?></label></th>
						<td>
							<select id="ptv_environment" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[environment]" <?php disabled( defined( 'PTV_API_BASE_URL' ) ); ?>>
								<option value="trn" <?php selected( $settings['environment'], 'trn' ); ?>><?php esc_html_e( 'Asiakastestiympäristö (trn)', 'circleone-ptv' ); ?></option>
								<option value="prod" <?php selected( $settings['environment'], 'prod' ); ?>><?php esc_html_e( 'Tuotanto', 'circleone-ptv' ); ?></option>
							</select>
							<p class="description"><?php echo esc_html( Ptv_Settings::base_url() ); ?><?php echo defined( 'PTV_API_BASE_URL' ) ? ' (PTV_API_BASE_URL)' : ''; ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptv_api_key"><?php esc_html_e( 'API-avain', 'circleone-ptv' ); ?></label></th>
						<td>
							<?php if ( Ptv_Settings::api_key_from_constant() ) : ?>
								<p class="description"><?php esc_html_e( 'Avain on määritelty wp-config.php:ssä vakiolla PTV_API_KEY.', 'circleone-ptv' ); ?></p>
							<?php else : ?>
								<input type="text" id="ptv_api_key" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[api_key]" value="" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="<?php echo $key_set ? esc_attr__( '(tallennettu, jätä tyhjäksi säilyttääksesi)', 'circleone-ptv' ) : ''; ?>">
								<?php if ( $key_set ) : ?>
									<code><?php echo esc_html( self::mask_key( Ptv_Settings::api_key() ) ); ?></code>
								<?php endif; ?>
								<?php if ( $key_set ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[clear_api_key]" value="1"> <?php esc_html_e( 'Poista tallennettu avain', 'circleone-ptv' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Avain tilataan PTV:n itsepalvelusta (palvelutietovaranto.suomi.fi/self-service tai .trn.). Avain on ympäristökohtainen ja voimassa vuoden. Voit myös määritellä sen wp-config.php:ssä: define(\'PTV_API_KEY\', \'...\');', 'circleone-ptv' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptv_organization_ids"><?php esc_html_e( 'Organisaatioiden content id:t', 'circleone-ptv' ); ?></label></th>
						<td>
							<textarea id="ptv_organization_ids" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[organization_ids]" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['organization_ids'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Yksi UUID per rivi. Kaikki näiden organisaatioiden julkaistut palvelut ja niihin liitetyt asiointikanavat synkronoidaan.', 'circleone-ptv' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptv_service_collection_id"><?php esc_html_e( 'Palvelukokonaisuuden content id', 'circleone-ptv' ); ?></label></th>
						<td>
							<input type="text" id="ptv_service_collection_id" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[service_collection_id]" value="<?php echo esc_attr( $settings['service_collection_id'] ); ?>" class="regular-text code">
							<p class="description"><?php esc_html_e( 'Valinnainen. Synkronoi lisäksi tämän palvelukokonaisuuden palvelut (voivat olla eri organisaatioiden).', 'circleone-ptv' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptv_default_language"><?php esc_html_e( 'Oletuskieli', 'circleone-ptv' ); ?></label></th>
						<td>
							<select id="ptv_default_language" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[default_language]">
								<?php foreach ( Ptv_Settings::LANGUAGES as $lang ) : ?>
									<option value="<?php echo esc_attr( $lang ); ?>" <?php selected( $settings['default_language'], $lang ); ?>><?php echo esc_html( $lang ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Käytetään, kun sivuston kieli ei ole fi, sv tai en. Lohko valitsee kielen sivun lokaalin mukaan (Polylang/WPML-yhteensopiva).', 'circleone-ptv' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ajastettu synkronointi', 'circleone-ptv' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[sync_enabled]" value="1" <?php checked( ! empty( $settings['sync_enabled'] ) ); ?>> <?php esc_html_e( 'Synkronoi automaattisesti kaksi kertaa vuorokaudessa (WP-Cron)', 'circleone-ptv' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptv_notify_email"><?php esc_html_e( 'Vikailmoitukset', 'circleone-ptv' ); ?></label></th>
						<td>
							<input type="email" id="ptv_notify_email" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[notify_email]" value="<?php echo esc_attr( (string) $settings['notify_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Sähköposti jokaisesta epäonnistuneesta synkronoinnista ja kun synkronointi onnistuu taas. Tyhjä = sivuston ylläpitäjän osoite.', 'circleone-ptv' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Konekäännös', 'circleone-ptv' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[translation_enabled]" value="1" <?php checked( ! empty( $settings['translation_enabled'] ) ); ?>> <?php esc_html_e( 'Käännä puuttuvat kieliversiot Polylang Pron DeepL-palvelulla synkronoinnin yhteydessä', 'circleone-ptv' ); ?></label>
							<p style="margin-top:8px">
								<label><input type="radio" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[translation_scope]" value="used" <?php checked( $settings['translation_scope'], 'used' ); ?>> <?php esc_html_e( 'Vain julkaistuissa, yksityisissä tai ajastetuissa sisällöissä olevien lohkojen palvelut (suositus)', 'circleone-ptv' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[translation_scope]" value="all" <?php checked( $settings['translation_scope'], 'all' ); ?>> <?php esc_html_e( 'Kaikki synkronoidut palvelut', 'circleone-ptv' ); ?></label>
							</p>
							<label for="ptv_translation_char_budget"><?php esc_html_e( 'Merkkibudjetti per synkronointi', 'circleone-ptv' ); ?></label>
							<input type="number" id="ptv_translation_char_budget" name="<?php echo esc_attr( Ptv_Settings::OPTION ); ?>[translation_char_budget]" value="<?php echo esc_attr( (string) (int) $settings['translation_char_budget'] ); ?>" min="0" step="1000" class="small-text" style="width:8em">
							<p class="description"><?php esc_html_e( '0 = ei rajaa. Vain muuttuneet tekstit lähetetään DeepL:lle; PTV:n oma kieliversio voittaa aina konekäännöksen.', 'circleone-ptv' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Tallenna asetukset', 'circleone-ptv' ) ); ?>
			</form>
		</div>
		<?php
	}
}
