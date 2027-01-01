<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * License Manager — validation, caching, and feature gating.
 *
 * Handles license key verification for Convoca PRO features.
 * Supports both local validation (cached) and remote (API) validation.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class License_Manager {

	const OPTION_KEY = 'convoca_license';
	const CACHE_TTL  = DAY_IN_SECONDS;

	/**
	 * Available PRO features.
	 *
	 * @return array<string, mixed>
	 */
	public static function pro_features(): array {
		return array(
			'members'      => __( 'Convoca Members PRO', 'convoca-core' ),
			'enroll'       => __( 'Convoca Enroll PRO', 'convoca-core' ),
			'gateway'      => __( 'Convoca Gateway PRO', 'convoca-core' ),
			'shifts'       => __( 'Convoca Shifts PRO', 'convoca-core' ),
			'gamification' => __( 'Gamificación Voluntariado', 'convoca-core' ),
			'pdf_memories' => __( 'Memorias PDF automáticas', 'convoca-core' ),
			'pwa_checkin'  => __( 'PWA Check-in QR', 'convoca-core' ),
			'analytics'    => __( 'Analytics avanzados', 'convoca-core' ),
			'webhooks'     => __( 'Webhooks salientes', 'convoca-core' ),
			'publisher'    => __( 'Convoca Publisher PRO', 'convoca-core' ),
			'theme'        => __( 'Convoca Theme PRO', 'convoca-core' ),
			'courses'      => __( 'Convoca Courses PRO', 'convoca-core' ),
		);
	}

	/**
	 * API endpoint for license validation.
	 * Override via filter 'convoca_license_api_url'
	 *
	 * @return string
	 */
	public static function get_api_url(): string {
		return apply_filters( 'convoca_license_api_url', 'https://getconvoca.app/api/license.php' );
	}

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_admin_page' ), 20 );
		add_action( 'admin_post_convoca_activate_license', array( __CLASS__, 'handle_activate' ) );
		add_action( 'admin_post_convoca_deactivate_license', array( __CLASS__, 'handle_deactivate' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );

		// Weekly cron validation.
		add_action( 'convoca_license_validate', array( __CLASS__, 'validate_remote' ) );
		// La desactivación que quedó a medias (el servidor no contestó) se reintenta en la misma
		// pasada del cron (core#134).
		add_action( 'convoca_license_validate', array( __CLASS__, 'reintentar_desactivacion_pendiente' ), 5 );
		self::ensure_cron();
	}

	/**
	 * Programa o quita la revalidación semanal según haya licencia.
	 *
	 * Sin clave de licencia no se llama a ninguna parte: ni evento programado ni
	 * petición pendiente. Es lo que un sitio recién instalado debe hacer, y lo que
	 * se espera de un plugin que habla con un servicio externo: nada hasta que la
	 * persona que lo usa pide una licencia.
	 *
	 * @param int|null $now Base de tiempo (para pruebas).
	 */
	public static function ensure_cron( ?int $now = null ): void {
		$license = self::get_license();
		$tiene   = '' !== trim( (string) ( $license['key'] ?? '' ) )
			|| '' !== (string) get_transient( 'convoca_license_deactivate_pendiente' );

		if ( $tiene ) {
			if ( ! wp_next_scheduled( 'convoca_license_validate' ) ) {
				wp_schedule_event( ( $now ?? time() ) + HOUR_IN_SECONDS, 'weekly', 'convoca_license_validate' );
			}

			return;
		}

		wp_clear_scheduled_hook( 'convoca_license_validate' );
	}

	/**
	 * Check if a PRO feature is available.
	 *
	 * @param string $feature Feature key (e.g. 'members', 'enroll', 'gateway').
	 * @return bool
	 */
	public static function has_pro( string $feature ): bool {
		$license = self::get_license();

		// No license key = FREE mode.
		if ( empty( $license['key'] ) ) {
			return false;
		}

		// Una licencia revocada o reembolsada no da acceso aunque no haya caducado (core#103).
		if ( ! self::estado_valido() ) {
			return false;
		}

		// Expired license.
		if ( ! empty( $license['expires'] ) && strtotime( $license['expires'] ) < time() ) {
			return false;
		}

		// Unlimited or specific feature.
		if ( $license['type'] === 'unlimited' ) {
			return true;
		}

		return in_array( $feature, $license['features'] ?? array(), true );
	}

	/**
	 * Get stored license data.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_license(): array {
		return get_option(
			self::OPTION_KEY,
			array(
				'key'      => '',
				'status'   => 'inactive',
				'type'     => 'free',
				'features' => array(),
				'expires'  => '',
				'email'    => '',
			)
		);
	}

	/**
	 * Get the status label.
	 */
	public static function get_status_label(): string {
		$license = self::get_license();
		$status  = $license['status'] ?? 'inactive';

		return match ( $status ) {
			'active'    => __( 'Activa', 'convoca-core' ),
			'expired'   => __( 'Expirada', 'convoca-core' ),
			'invalid'   => __( 'Invalida', 'convoca-core' ),
			default     => __( 'Inactiva', 'convoca-core' ),
		};
	}

	/**
	 * Etiqueta legible del tipo de licencia (issue #168): «unlimited» se leía tal cual en la pantalla.
	 *
	 * @param string $type Tipo guardado (`unlimited`, `free`…).
	 */
	public static function type_label( string $type ): string {
		return match ( $type ) {
			'unlimited' => __( 'Ilimitada', 'convoca-core' ),
			'free'      => __( 'Gratuita', 'convoca-core' ),
			'limited'   => __( 'Limitada', 'convoca-core' ),
			default     => ucfirst( $type ),
		};
	}

	/**
	 * Validate license key against remote API.
	 *
	 * @param string $key License key.
	 * @return array<string, mixed> bool, message: string, data?: array}
	 */
	public static function validate_key( string $key ): array {
		$site_url = home_url();
		$api_url  = self::get_api_url();

		// V-6 anti-replay: HMAC-signed request (nonce + timestamp).
		// The license key itself is the HMAC secret (matches the server).
		$timestamp = time();
		$action    = 'activate';
		$nonce     = hash_hmac( 'sha256', $key . '|' . $site_url . '|' . $action . '|' . $timestamp, $key );

		$response = wp_remote_post(
			$api_url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'license_key' => $key,
						'site_url'    => $site_url,
						'action'      => $action,
						'nonce'       => $nonce,
						'timestamp'   => $timestamp,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// Fallback: validate locally (cached).
			$cached = get_transient( 'convoca_license_check_' . md5( $key ) );
			if ( $cached ) {
				return $cached;
			}
			// Si ya hay una licencia vigente, la clave nueva queda **pendiente**: no hereda
			// tipo, funciones ni vencimiento hasta que la API la valide (core#54).
			$current = self::get_license();
			if ( ! empty( $current['key'] ) && in_array( $current['status'] ?? '', array( 'active', 'valid' ), true ) ) {
				$current['pending_key'] = $key;
			} else {
				$current['key']    = $key;
				$current['status'] = 'pending';
			}
			update_option( self::OPTION_KEY, $current );
			return array(
				'success' => true,
				'message' => __( 'Licencia guardada. La validación remota se realizará cuando el servidor esté disponible.', 'convoca-core' ),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! $body || empty( $body['success'] ) ) {
			// Si el servidor habló y dijo que no (4xx con cuerpo), la licencia ha dejado de valer:
			// se marca para que `has_pro()` deje de dar acceso. Un fallo de red no degrada nada,
			// para no revocar una licencia buena por un timeout.
			self::degradar_si_el_servidor_lo_dijo( $response, $body );

			return array(
				'success' => false,
				'message' => $body['message'] ?? __( 'Error de validación con el servidor.', 'convoca-core' ),
			);
		}

		// Cache locally.
		set_transient( 'convoca_license_check_' . md5( $key ), $body, self::CACHE_TTL );

		// License-api#48: el servidor manda un token y comprueba que el dominio lo publica. Se guarda
		// aquí para que `/\.well-known/convoca-license.txt` lo sirva; sin esto el servidor no puede
		// acreditar que el sitio es de quien dice ser.
		if ( function_exists( __NAMESPACE__ . '\well_known_publicar' ) ) {
			well_known_publicar( $body['data']['challenge'] ?? '' );
		}

		// Save to options.
		update_option(
			self::OPTION_KEY,
			array(
				'key'      => $key,
				'status'   => $body['data']['status'] ?? 'active',
				'type'     => $body['data']['type'] ?? 'single',
				'features' => $body['data']['features'] ?? array(),
				'expires'  => $body['data']['expires'] ?? '',
				'email'    => $body['data']['email'] ?? '',
			)
		);

		return $body;
	}

	/**
	 * ¿El estado guardado permite dar PRO?
	 *
	 * Se exige `active` o `valid` cuando hay estado; los registros anteriores a este campo (sin
	 * estado) siguen valiendo.
	 *
	 * @return bool
	 */
	private static function estado_valido(): bool {
		$crudo  = get_option( self::OPTION_KEY, array() );
		$status = is_array( $crudo ) ? (string) ( $crudo['status'] ?? '' ) : '';

		return '' === $status || in_array( $status, array( 'active', 'valid' ), true );
	}

	/**
	 * Marca la licencia como inválida cuando el servidor lo dice.
	 *
	 * Solo con un 4xx y un cuerpo: un fallo de red no puede tumbar una licencia buena.
	 *
	 * @param array<string, mixed> $response Respuesta de `wp_remote_post`.
	 * @param mixed                $body     Cuerpo decodificado.
	 * @return void
	 */
	private static function degradar_si_el_servidor_lo_dijo( array $response, $body ): void {
		$codigo = (int) wp_remote_retrieve_response_code( $response );

		if ( ! is_array( $body ) || array() === $body || $codigo < 400 || $codigo >= 500 ) {
			return;
		}

		$actual = self::get_license();

		if ( empty( $actual['key'] ) ) {
			return;
		}

		$actual['status'] = 'invalid';
		update_option( self::OPTION_KEY, $actual );
	}

	/**
	 * Remote validation (cron).
	 */
	public static function validate_remote(): void {
		$license = self::get_license();
		$key     = (string) ( $license['pending_key'] ?? '' );
		if ( '' === $key ) {
			$key = (string) ( $license['key'] ?? '' );
		}
		if ( '' === $key ) {
			return;
		}
		self::validate_key( $key );
	}

	/**
	 * Deactivate license remotely.
	 *
	 * @return array<string, mixed>
	 */
	public static function deactivate( bool $forzar = false ): array {
		$license = self::get_license();
		if ( empty( $license['key'] ) ) {
			return array(
				'success' => true,
				'message' => __( 'Sin licencia activa.', 'convoca-core' ),
			);
		}

		$api_url  = self::get_api_url();
		$response = wp_safe_remote_post(
			$api_url,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'license_key' => $license['key'],
						'site_url'    => home_url(),
						'action'      => 'deactivate',
					)
				),
			)
		);

		// Un fallo de red llega como `WP_Error` y no tiene código: preguntárselo es un aviso en PHP.
		if ( is_wp_error( $response ) ) {
			$codigo = 0;
			$cuerpo = null;
		} else {
			$codigo = (int) wp_remote_retrieve_response_code( $response );
			$cuerpo = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		}

		// Se da por desactivada en remoto cuando el servidor lo confirma, o cuando dice que esa
		// licencia ya no está (404/410): en los dos casos la plaza está libre.
		$remoto_ok = ( $codigo >= 200 && $codigo < 300 && is_array( $cuerpo ) && ! empty( $cuerpo['success'] ) )
			|| in_array( $codigo, array( 404, 410 ), true );

		if ( ! $remoto_ok && ! $forzar ) {
			// Borrar la licencia aquí sin que el servidor se entere deja la plaza ocupada en remoto y a
			// la persona sin poder moverla a otro sitio (core#134). Se deja la clave apuntada para que
			// el cron lo reintente y se dice qué ha pasado.
			set_transient( 'convoca_license_deactivate_pendiente', (string) $license['key'], WEEK_IN_SECONDS );

			return array(
				'success' => false,
				'message' => __( 'El servidor de licencias no ha confirmado la desactivación. Se reintentará solo; si quieres desactivarla aquí igualmente, vuelve a intentarlo con «Desactivar de todas formas».', 'convoca-core' ),
				'codigo'  => $codigo,
			);
		}

		delete_transient( 'convoca_license_deactivate_pendiente' );
		delete_option( self::OPTION_KEY );
		delete_transient( 'convoca_license_check_' . md5( $license['key'] ) );

		return array(
			'success' => true,
			'message' => $forzar && ! $remoto_ok
				/* translators: %d: HTTP status code of the license server. */
				? sprintf( __( 'Licencia desactivada en este sitio. El servidor no respondió (HTTP %d), así que la plaza puede seguir ocupada allí: se reintentará al reactivarla.', 'convoca-core' ), $codigo )
				: __( 'Licencia desactivada.', 'convoca-core' ),
		);
	}

	/**
	 * Reintenta la desactivación que quedó pendiente porque el servidor no contestó.
	 *
	 * Sin esto, el aviso de «se reintentará solo» sería una promesa vacía.
	 *
	 * @return void
	 */
	public static function reintentar_desactivacion_pendiente(): void {
		$clave = (string) get_transient( 'convoca_license_deactivate_pendiente' );

		if ( '' === $clave ) {
			return;
		}

		$license = self::get_license();

		// Si ya no hay licencia guardada, o es otra, no hay nada que reintentar.
		if ( empty( $license['key'] ) || (string) $license['key'] !== $clave ) {
			delete_transient( 'convoca_license_deactivate_pendiente' );
			return;
		}

		self::deactivate();
	}

	/* ── Admin ──────────────────────────────────── */

	/**
	 * Add license admin page.
	 */
	public static function add_admin_page(): void {
		add_submenu_page(
			'convoca-core',
			__( 'Licencia Convoca', 'convoca-core' ),
			__( 'Licencia', 'convoca-core' ),
			'manage_options',
			'convoca-license',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render license page.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$license  = self::get_license();
		$features = self::pro_features();
		$has_pro  = $license['status'] === 'active';
		?>
		<div class="wrap">
			<h1>🔑 <?php esc_html_e( 'Licencia Convoca', 'convoca-core' ); ?></h1>

			<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px;">
				<!-- License status card -->
				<div style="background:#fff;border-radius:12px;padding:25px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid #e2e8f0;">
					<h2 style="margin-top:0;font-size:18px;">📋 <?php esc_html_e( 'Estado de la licencia', 'convoca-core' ); ?></h2>
					<table style="width:100%;border-collapse:collapse;">
						<tr>
							<td style="padding:8px 0;font-weight:600;"><?php esc_html_e( 'Estado', 'convoca-core' ); ?></td>
							<td style="padding:8px 0;">
								<span style="display:inline-block;padding:3px 12px;border-radius:20px;font-weight:600;font-size:13px;
									<?php echo $has_pro ? 'background:#d1fae5;color:#065f46;' : 'background:#f1f5f9;color:#475569;'; ?>">
									<?php echo esc_html( self::get_status_label() ); ?>
								</span>
							</td>
						</tr>
						<?php if ( $license['key'] ) : ?>
						<tr>
							<td style="padding:8px 0;font-weight:600;"><?php esc_html_e( 'Clave', 'convoca-core' ); ?></td>
							<td style="padding:8px 0;font-family:monospace;"><?php echo esc_html( substr( $license['key'], 0, 12 ) . '...' ); ?></td>
						</tr>
						<?php endif; ?>
						<?php if ( $license['expires'] ) : ?>
						<tr>
							<td style="padding:8px 0;font-weight:600;"><?php esc_html_e( 'Válida hasta', 'convoca-core' ); ?></td>
							<td style="padding:8px 0;"><?php echo esc_html( $license['expires'] ); ?></td>
						</tr>
						<?php endif; ?>
						<?php if ( $license['type'] !== 'free' ) : ?>
						<tr>
							<td style="padding:8px 0;font-weight:600;"><?php esc_html_e( 'Tipo', 'convoca-core' ); ?></td>
							<td style="padding:8px 0;"><?php echo esc_html( self::type_label( (string) $license['type'] ) ); ?></td>
						</tr>
						<?php endif; ?>
					</table>
				</div>

				<!-- Activation card -->
				<div style="background:#fff;border-radius:12px;padding:25px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid #e2e8f0;">
					<?php if ( $has_pro ) : ?>
						<h2 style="margin-top:0;font-size:18px;">🔓 <?php esc_html_e( 'Licencia activa', 'convoca-core' ); ?></h2>
						<p><?php esc_html_e( 'Tu licencia está activa. Puedes desactivarla para moverla a otro sitio.', 'convoca-core' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="convoca_deactivate_license">
							<?php wp_nonce_field( 'convoca_deactivate' ); ?>
							<button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( '¿Desactivar la licencia de este sitio?', 'convoca-core' ) ); ?>')">
								<?php esc_html_e( 'Desactivar licencia', 'convoca-core' ); ?>
							</button>
							<p style="margin:14px 0 0;font-size:12px;color:#646970;">
								<?php esc_html_e( 'Si el servidor de licencias no responde, la desactivación NO se hace: la plaza sigue ocupada allí y se reintenta sola cada hora. Para desactivarla aquí de todas formas, usa este otro botón.', 'convoca-core' ); ?>
							</p>
							<button type="submit" name="forzar" value="1" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( '¿Desactivar la licencia SOLO en este sitio? La plaza puede seguir ocupada en el servidor y no se liberará sola.', 'convoca-core' ) ); ?>')">
								<?php esc_html_e( 'Desactivar de todas formas', 'convoca-core' ); ?>
							</button>
						</form>
					<?php else : ?>
						<h2 style="margin-top:0;font-size:18px;">🔑 <?php esc_html_e( 'Activar licencia', 'convoca-core' ); ?></h2>
						<p><?php esc_html_e( 'Introduce tu clave de licencia para activar las funcionalidades PRO.', 'convoca-core' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="convoca_activate_license">
							<?php wp_nonce_field( 'convoca_activate' ); ?>
							<p>
								<label for="convoca-license-key" style="display:block;font-weight:600;margin-bottom:6px;"><?php esc_html_e( 'Clave de licencia', 'convoca-core' ); ?></label>
								<input type="text" id="convoca-license-key" name="license_key" value="" placeholder="XXXX-XXXX-XXXX-XXXX"
									style="width:100%;padding:10px;font-size:16px;font-family:monospace;text-align:center;"
									maxlength="30" required>
							</p>
							<button type="submit" class="button button-primary">
								<?php esc_html_e( 'Activar licencia', 'convoca-core' ); ?>
							</button>
						</form>
						<p style="margin-top:20px;font-size:13px;color:#64748b;">
							<?php esc_html_e( '¿Sin licencia?', 'convoca-core' ); ?>
							<a href="https://getconvoca.app/tienda/" target="_blank"><?php esc_html_e( 'Adquiere una aquí', 'convoca-core' ); ?></a>.
						</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Features grid -->
			<div style="margin-top:30px;">
				<h2>✨ <?php esc_html_e( 'Funcionalidades', 'convoca-core' ); ?></h2>
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px;margin-top:15px;">
					<?php
					foreach ( $features as $key => $label ) :
						$available = $has_pro && self::has_pro( $key );
						?>
					<div style="background:<?php echo $available ? '#f0fdf4' : '#f8fafc'; ?>;border-radius:8px;padding:15px;border:1px <?php echo $available ? 'solid #bbf7d0' : 'dashed #94a3b8'; ?>;">
						<span style="font-size:1.2rem;"><?php echo $available ? '✅' : '🔒'; ?></span>
						<span style="font-weight:600;margin-left:8px;"><?php echo esc_html( $label ); ?></span>
						<?php if ( ! $available ) : ?>
							<span style="display:block;font-size:11px;color:#475569;margin-top:4px;">PRO</span>
						<?php endif; ?>
					</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle license activation.
	 */
	public static function handle_activate(): void {
		if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'convoca_activate' ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-core' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$key = sanitize_text_field( $_POST['license_key'] ?? '' );
		if ( empty( $key ) ) {
			wp_safe_redirect( add_query_arg( 'message', 'empty_key', wp_get_referer() ) );
			exit;
		}

		$result = self::validate_key( $key );
		self::ensure_cron();
		set_transient( 'convoca_license_message', $result['message'], 30 );

		wp_safe_redirect( add_query_arg( 'message', $result['success'] ? 'activated' : 'error', wp_get_referer() ) );
		exit;
	}

	/**
	 * Handle license deactivation.
	 */
	public static function handle_deactivate(): void {
		if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'convoca_deactivate' ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-core' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$resultado = self::deactivate( ! empty( $_POST['forzar'] ) );

		self::ensure_cron();
		set_transient( 'convoca_license_message', (string) $resultado['message'], 30 );

		$volver = wp_get_referer();
		wp_safe_redirect( false === $volver ? admin_url() : $volver );
		exit;
	}

	/**
	 * Admin notices for license messages.
	 */
	public static function admin_notice(): void {
		$message = get_transient( 'convoca_license_message' );
		if ( ! $message ) {
			return;
		}
		delete_transient( 'convoca_license_message' );
		$type = strpos( $message, 'Error' ) !== false ? 'error' : 'success';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
}
