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
 * Cliente del actualizador propio de Convoca (plugins y temas).
 *
 * WordPress ofrece las actualizaciones que publica getconvoca.app y, si el administrador activa la
 * auto-actualización del plugin o del tema, se aplican solas en el cron. Es la vía clásica
 * (decisión D1): `pre_set_site_transient_update_plugins` / `_update_themes`, `plugins_api` /
 * `themes_api`, `upgrader_package_options` y `upgrader_process_complete`. Sin `Update URI`.
 *
 * - Un solo camino de código para productos gratuitos y PRO; la licencia viaja solo en el cuerpo
 *   POST JSON de los PRO y nunca en logs, nombres de transient ni URLs de descarga.
 * - Caché de 1 h por producto/versión/canal/licencia y cortacircuitos ante 429, 5xx o caídas.
 * - Los gratuitos y los PRO sin licencia válida no se ofrecen (el servidor decide con su `code`).
 * - No se fuerza la auto-actualización: la decide el administrador (decisión D4).
 *
 * Contrato completo en `docs/API.md` y en el diseño de la tanda (`diseno.md`).
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Update_Client {

	/** TTL de una comprobación con resultado (`update`/`uptodate`): 1 hora. */
	public const CHECK_TTL = 3600;

	/** TTL de una comprobación con error (red, licencia, 4xx): 30 minutos. */
	public const ERROR_TTL = 1800;

	/** TTL de la ficha (`info`): 1 hora. */
	public const INFO_TTL = 3600;

	/** TTL del índice de claves de caché: 12 horas. */
	public const INDEX_TTL = 43200;

	/** TTL de los avisos de administración: 12 horas. */
	public const NOTICE_TTL = 43200;

	/** Transient del cortacircuitos: `array( 'until' => int, 'code' => string )`. */
	private const CIRCUIT_KEY = 'convoca_upd_circuit';

	/** Índice con todas las claves de caché vivas. */
	private const INDEX_KEY = 'convoca_upd_keys';

	/** Mapa slug de producto -> claves de caché (para purgar por producto). */
	private const MAP_KEY = 'convoca_upd_mapa';

	/** Avisos de licencia por slug + código. */
	private const NOTICES_KEY = 'convoca_upd_avisos';

	/** Prefijo de las claves de comprobación (`check`). */
	private const CHECK_PREFIX = 'convoca_upd_';

	/** Prefijo de las claves de ficha (`info`). */
	private const INFO_PREFIX = 'convoca_upd_info_';

	/** Códigos que identifican un fallo de licencia (llevan aviso de admin). */
	private const CODIGOS_LICENCIA = array(
		'license_required',
		'license_revoked',
		'license_suspended',
		'license_not_active',
		'license_expired',
		'product_not_covered',
		'site_not_activated',
	);

	/** Códigos que cortan el bucle de productos de la pasada en curso. */
	private const CODIGOS_QUE_ABORTAN = array(
		'network_error',
		'rate_limited',
		'server_error',
		'invalid_response',
		'circuit_open',
	);

	/** Guarda de reentrancia: evita que un `set_site_transient` propio vuelva a entrar. */
	private static bool $en_curso = false;

	/**
	 * Registra los ganchos del actualizador. Se llama al cargar el plugin, también en cron.
	 */
	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'pre_set_update_plugins' ), 10, 1 );
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'pre_set_update_themes' ), 10, 1 );
		add_filter( 'plugins_api', array( __CLASS__, 'plugins_api' ), 10, 3 );
		add_filter( 'themes_api', array( __CLASS__, 'themes_api' ), 10, 3 );
		add_filter( 'upgrader_package_options', array( __CLASS__, 'refresh_package' ), 10, 1 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 10, 2 );
		add_action( 'update_option_convoca_license', array( __CLASS__, 'purge_cache' ) );
		add_action( 'add_option_convoca_license', array( __CLASS__, 'purge_cache' ) );
		add_action( 'delete_option_convoca_license', array( __CLASS__, 'purge_cache' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notices' ) );
	}

	/* ── Configuración (URL, canal, productos) ─────────────────────────────── */

	/**
	 * URL del endpoint `update.php`. Se deriva de la de licencias para que un override de staging
	 * mueva las dos APIs a la vez.
	 *
	 * @return string
	 */
	public static function api_url(): string {
		$por_defecto = self::api_url_por_defecto();
		$filtrada    = apply_filters( 'convoca_update_api_url', $por_defecto );
		$url         = is_string( $filtrada ) ? trim( $filtrada ) : '';

		return self::es_url_base_valida( $url ) ? $url : $por_defecto;
	}

	/**
	 * URL por defecto: la de `License_Manager` con `/license.php` → `/update.php`.
	 *
	 * @return string
	 */
	private static function api_url_por_defecto(): string {
		$licencias = License_Manager::get_api_url();
		$derivada  = str_replace( '/license.php', '/update.php', $licencias );

		if ( $derivada !== $licencias && self::es_url_base_valida( $derivada ) ) {
			return $derivada;
		}

		return 'https://getconvoca.app/api/update.php';
	}

	/**
	 * Solo `https://`; `http://` únicamente en entorno `local` de WordPress.
	 *
	 * @param string $url URL a validar.
	 * @return bool
	 */
	private static function es_url_base_valida( string $url ): bool {
		$esquema = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host    = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( '' === $host ) {
			return false;
		}

		if ( 'https' === $esquema ) {
			return true;
		}

		$es_local = function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type();

		return 'http' === $esquema && $es_local;
	}

	/**
	 * Canal de actualizaciones: `stable` (por defecto), `beta` o `nightly`.
	 *
	 * Opción `convoca_update_channel` o filtro `convoca_update_channel`. Un valor desconocido cae a
	 * `stable`.
	 *
	 * @return string
	 */
	public static function channel(): string {
		$guardado = get_option( 'convoca_update_channel', 'stable' );
		$filtrado = apply_filters( 'convoca_update_channel', $guardado );
		$canal    = is_scalar( $filtrado ) ? strtolower( trim( (string) $filtrado ) ) : '';

		return in_array( $canal, array( 'stable', 'beta', 'nightly' ), true ) ? $canal : 'stable';
	}

	/**
	 * Slugs de producto gestionados como plugins (filtro `convoca_update_slugs`).
	 *
	 * `convoca-brand` es un tema, no un plugin, y no está aquí.
	 *
	 * @return array<int, string>
	 */
	public static function plugin_slugs(): array {
		$por_defecto = array(
			'convoca-core',
			'convoca-license-generator',
			'convoca-enroll',
			'convoca-members',
			'convoca-gateway',
			'convoca-shifts',
			'convoca-publisher',
			'convoca-courses',
			'convoca-assistant',
		);
		$filtrados   = apply_filters( 'convoca_update_slugs', $por_defecto );

		return self::lista_de_slugs( $filtrados );
	}

	/**
	 * Slugs de producto que exigen licencia PRO (los mismos que exige el servidor).
	 *
	 * @return array<int, string>
	 */
	public static function pro_slugs(): array {
		$por_defecto = array(
			'convoca-enroll',
			'convoca-members',
			'convoca-gateway',
			'convoca-shifts',
			'convoca-publisher',
			'convoca-theme',
			'convoca-courses',
			'convoca-assistant',
		);
		$filtrados   = apply_filters( 'convoca_update_pro_slugs', $por_defecto );

		return self::lista_de_slugs( $filtrados );
	}

	/**
	 * Mapa producto -> stylesheet instalado de los temas gestionados (filtro `convoca_update_themes`).
	 *
	 * @return array<string, string>
	 */
	public static function theme_map(): array {
		$por_defecto = array(
			'convoca-theme' => 'convoca',
			'convoca-brand' => 'convoca-brand',
		);
		$filtrado    = apply_filters( 'convoca_update_themes', $por_defecto );
		$mapa        = array();

		if ( ! is_array( $filtrado ) ) {
			return $mapa;
		}

		foreach ( $filtrado as $producto => $stylesheet ) {
			if ( is_string( $producto ) && is_string( $stylesheet ) && '' !== $producto && '' !== $stylesheet ) {
				$mapa[ $producto ] = $stylesheet;
			}
		}

		return $mapa;
	}

	/**
	 * ¿El slug de producto es PRO?
	 *
	 * @param string $slug Slug de producto.
	 * @return bool
	 */
	public static function is_pro_slug( string $slug ): bool {
		return in_array( $slug, self::pro_slugs(), true );
	}

	/**
	 * Normaliza una lista filtrada de slugs.
	 *
	 * @param mixed $lista Valor devuelto por el filtro.
	 * @return array<int, string>
	 */
	private static function lista_de_slugs( $lista ): array {
		if ( ! is_array( $lista ) ) {
			return array();
		}

		$limpias = array();

		foreach ( $lista as $slug ) {
			if ( is_string( $slug ) && '' !== $slug ) {
				$limpias[] = $slug;
			}
		}

		return array_values( array_unique( $limpias ) );
	}

	/* ── Comprobación de actualización (`POST action=check`) ───────────────── */

	/**
	 * Comprueba si hay versión nueva de un producto (con caché y cortacircuitos).
	 *
	 * @param string $slug            Slug de producto (`convoca-core`, `convoca-theme`…).
	 * @param string $current_version Versión instalada.
	 * @param string $tipo            `plugin` o `theme`.
	 * @param string $instalado       Plugin file (`convoca-core/convoca-core.php`) o stylesheet (`convoca`).
	 * @param bool   $forzar          Ignora la caché de lectura (para renovar firmas caducadas).
	 * @return array{status: string, response: array<string, mixed>|null, code: string}
	 */
	public static function check_product( string $slug, string $current_version, string $tipo, string $instalado = '', bool $forzar = false ): array {
		$forzar = $forzar || (bool) apply_filters( 'convoca_update_force', false );
		$clave  = self::check_key( $slug, $current_version );

		if ( ! $forzar ) {
			$cache = get_transient( $clave );
			if ( is_array( $cache ) && isset( $cache['status'] ) && is_string( $cache['status'] ) ) {
				return array(
					'status'   => $cache['status'],
					'response' => isset( $cache['response'] ) && is_array( $cache['response'] ) ? $cache['response'] : null,
					'code'     => isset( $cache['code'] ) && is_scalar( $cache['code'] ) ? (string) $cache['code'] : '',
				);
			}
		}

		if ( self::circuito_abierto() ) {
			return array(
				'status'   => 'error',
				'response' => null,
				'code'     => 'circuit_open',
			);
		}

		$carga = array(
			'action'          => 'check',
			'plugin_slug'     => $slug,
			'current_version' => $current_version,
			'channel'         => self::channel(),
			'wp_format'       => true,
		);

		if ( self::is_pro_slug( $slug ) ) {
			$clave_licencia = self::licencia_key();
			if ( '' !== $clave_licencia ) {
				$carga['license_key'] = $clave_licencia;
				$carga['site_url']    = home_url();
			}
		}

		$respuesta = self::peticion( $carga );
		$entrada   = self::interpretar_check( $respuesta, $slug, $current_version, $tipo, $instalado );

		if ( 'circuit_open' !== $entrada['code'] ) {
			$ttl = 'error' === $entrada['status'] ? self::ERROR_TTL : self::CHECK_TTL;
			self::guardar_cache( $clave, $slug, $entrada, $ttl );
		}

		if ( 'error' === $entrada['status'] && self::es_codigo_licencia( $entrada['code'] ) ) {
			self::anotar_aviso( $slug, $entrada['code'] );
		}

		return $entrada;
	}

	/**
	 * Traduce la respuesta HTTP del `check` al valor de caché del producto.
	 *
	 * @param array{ok: bool, http: int, code: string, body: mixed, raw: string, retry_after: int|null} $respuesta Respuesta.
	 * @param string                                                                                    $slug      Slug.
	 * @param string                                                                                    $version   Versión instalada.
	 * @param string                                                                                    $tipo      `plugin` o `theme`.
	 * @param string                                                                                    $instalado Archivo o stylesheet.
	 * @return array{status: string, response: array<string, mixed>|null, code: string}
	 */
	private static function interpretar_check( array $respuesta, string $slug, string $version, string $tipo, string $instalado ): array {
		if ( 'network_error' === $respuesta['code'] || 0 === $respuesta['http'] ) {
			self::abrir_circuito( 900, 'network_error' );
			self::log( sprintf( 'Actualizaciones: sin respuesta de la API para %s.', $slug ) );

			return self::entrada_error( 'network_error' );
		}

		$http = $respuesta['http'];

		if ( 429 === $http ) {
			$espera = null === $respuesta['retry_after'] ? 60 : $respuesta['retry_after'];
			self::abrir_circuito( $espera, 'rate_limited' );

			return self::entrada_error( self::codigo_error( $respuesta, 'rate_limited' ) );
		}

		if ( $http >= 500 ) {
			self::abrir_circuito( 900, 'server_error' );
			self::log( sprintf( 'Actualizaciones: la API respondió %d para %s.', $http, $slug ) );

			return self::entrada_error( self::codigo_error( $respuesta, 'server_error' ) );
		}

		if ( $http >= 400 ) {
			return self::entrada_error( self::codigo_error( $respuesta, 'http_' . $http ) );
		}

		if ( $http < 200 || $http >= 300 ) {
			self::abrir_circuito( 900, 'invalid_response' );

			return self::entrada_error( 'invalid_response' );
		}

		$cuerpo = $respuesta['body'];
		$crudo  = trim( $respuesta['raw'] );

		// `wp_format=true`: al día = literal `false`.
		if ( false === $cuerpo || null === $cuerpo ) {
			if ( '' === $crudo || 'false' === $crudo || 'null' === $crudo ) {
				return self::entrada_al_dia();
			}

			self::abrir_circuito( 900, 'invalid_response' );

			return self::entrada_error( 'invalid_response' );
		}

		if ( ! is_array( $cuerpo ) ) {
			self::abrir_circuito( 900, 'invalid_response' );

			return self::entrada_error( 'invalid_response' );
		}

		if ( array_key_exists( 'success', $cuerpo ) && false === $cuerpo['success'] ) {
			$code = isset( $cuerpo['code'] ) && is_string( $cuerpo['code'] ) ? $cuerpo['code'] : 'api_error';

			return self::entrada_error( $code );
		}

		$candidato = $cuerpo;

		if ( array_key_exists( 'data', $cuerpo ) ) {
			if ( null === $cuerpo['data'] ) {
				return self::entrada_al_dia();
			}
			$candidato = $cuerpo['data'];
		}

		if ( ! is_array( $candidato ) ) {
			self::abrir_circuito( 900, 'invalid_response' );

			return self::entrada_error( 'invalid_response' );
		}

		$normalizado = self::normalizar_respuesta( $candidato, $slug, $version, $tipo, $instalado );

		if ( null === $normalizado ) {
			return self::entrada_error( 'invalid_product' );
		}

		return $normalizado;
	}

	/**
	 * Valida la respuesta de actualización y se queda solo con los campos permitidos.
	 *
	 * @param array<string, mixed> $candidato Respuesta cruda de la API.
	 * @param string               $slug      Slug pedido.
	 * @param string               $version   Versión instalada.
	 * @param string               $tipo      `plugin` o `theme`.
	 * @param string               $instalado Plugin file o stylesheet.
	 * @return array{status: string, response: array<string, mixed>|null, code: string}|null
	 */
	private static function normalizar_respuesta( array $candidato, string $slug, string $version, string $tipo, string $instalado ): ?array {
		$slug_api = isset( $candidato['slug'] ) && is_string( $candidato['slug'] ) ? $candidato['slug'] : '';

		if ( $slug_api !== $slug ) {
			return null;
		}

		$nueva = isset( $candidato['new_version'] ) && is_scalar( $candidato['new_version'] ) ? (string) $candidato['new_version'] : '';

		if ( '' === $nueva ) {
			return null;
		}

		$package = isset( $candidato['package'] ) && is_string( $candidato['package'] ) ? $candidato['package'] : '';

		if ( 'theme' === $tipo ) {
			$tipo_api   = isset( $candidato['type'] ) && is_string( $candidato['type'] ) ? $candidato['type'] : '';
			$stylesheet = isset( $candidato['theme'] ) && is_string( $candidato['theme'] ) ? $candidato['theme'] : '';

			if ( 'theme' !== $tipo_api || '' === $stylesheet || $stylesheet !== $instalado ) {
				return null;
			}

			if ( ! version_compare( $nueva, $version, '>' ) ) {
				return self::entrada_al_dia();
			}

			if ( ! self::es_paquete_valido( $package ) ) {
				return null;
			}

			$campos   = self::campos_respuesta( $candidato, $slug, $nueva, $package );
			$response = array( 'theme' => $stylesheet ) + $campos;
			unset( $response['slug'] );

			return array(
				'status'   => 'update',
				'response' => $response,
				'code'     => '',
			);
		}

		$tipo_api = isset( $candidato['type'] ) && is_string( $candidato['type'] ) ? $candidato['type'] : 'plugin';
		$archivo  = isset( $candidato['plugin'] ) && is_string( $candidato['plugin'] ) ? $candidato['plugin'] : '';

		if ( 'plugin' !== $tipo_api || '' === $archivo ) {
			return null;
		}

		if ( '' !== $instalado && $archivo !== $instalado ) {
			return null;
		}

		if ( $archivo !== $slug . '/' . $slug . '.php' ) {
			return null;
		}

		if ( ! version_compare( $nueva, $version, '>' ) ) {
			return self::entrada_al_dia();
		}

		if ( ! self::es_paquete_valido( $package ) ) {
			return null;
		}

		$campos   = self::campos_respuesta( $candidato, $slug, $nueva, $package );
		$response = array(
			'slug'   => $slug,
			'plugin' => $archivo,
		) + $campos;

		return array(
			'status'   => 'update',
			'response' => $response,
			'code'     => '',
		);
	}

	/**
	 * Construye la respuesta con los campos que WordPress entiende (nada de `autoupdate`, `id`,
	 * `translations` ni `compatibility`).
	 *
	 * @param array<string, mixed> $candidato Respuesta validada.
	 * @param string               $slug      Slug de producto.
	 * @param string               $nueva     Versión nueva.
	 * @param string               $package   URL de descarga firmada.
	 * @return array<string, mixed>
	 */
	private static function campos_respuesta( array $candidato, string $slug, string $nueva, string $package ): array {
		$url      = isset( $candidato['url'] ) && is_string( $candidato['url'] ) && '' !== $candidato['url'] ? $candidato['url'] : 'https://getconvoca.app/';
		$response = array(
			'slug'        => $slug,
			'new_version' => $nueva,
			'url'         => $url,
			'package'     => $package,
		);

		foreach ( array( 'tested', 'requires', 'requires_php', 'upgrade_notice' ) as $campo ) {
			if ( isset( $candidato[ $campo ] ) && is_scalar( $candidato[ $campo ] ) && '' !== (string) $candidato[ $campo ] ) {
				$response[ $campo ] = (string) $candidato[ $campo ];
			}
		}

		foreach ( array( 'icons', 'banners' ) as $campo ) {
			if ( ! isset( $candidato[ $campo ] ) || ! is_array( $candidato[ $campo ] ) ) {
				continue;
			}
			$limpio = array();
			foreach ( $candidato[ $campo ] as $clave => $valor ) {
				if ( is_string( $clave ) && is_string( $valor ) && '' !== $valor ) {
					$limpio[ $clave ] = $valor;
				}
			}
			if ( array() !== $limpio ) {
				$response[ $campo ] = $limpio;
			}
		}

		if ( isset( $candidato['sections'] ) && is_array( $candidato['sections'] ) ) {
			$secciones = array();
			foreach ( array( 'description', 'changelog' ) as $seccion ) {
				if ( isset( $candidato['sections'][ $seccion ] ) && is_scalar( $candidato['sections'][ $seccion ] ) ) {
					$secciones[ $seccion ] = (string) $candidato['sections'][ $seccion ];
				}
			}
			if ( array() !== $secciones ) {
				$response['sections'] = $secciones;
			}
		}

		return $response;
	}

	/**
	 * Entrada de caché «al día».
	 *
	 * @return array{status: string, response: null, code: string}
	 */
	private static function entrada_al_dia(): array {
		return array(
			'status'   => 'uptodate',
			'response' => null,
			'code'     => '',
		);
	}

	/**
	 * Entrada de caché con error.
	 *
	 * @param string $code Código estable del error.
	 * @return array{status: string, response: null, code: string}
	 */
	private static function entrada_error( string $code ): array {
		return array(
			'status'   => 'error',
			'response' => null,
			'code'     => $code,
		);
	}

	/**
	 * Valida la URL del paquete: `https` (o `http` en local), host de la API o `getconvoca.app`, y
	 * ruta `/api/download.php`.
	 *
	 * @param string $package URL recibida.
	 * @return bool
	 */
	private static function es_paquete_valido( string $package ): bool {
		if ( '' === $package || ! self::es_url_base_valida( $package ) ) {
			return false;
		}

		if ( '/api/download.php' !== (string) wp_parse_url( $package, PHP_URL_PATH ) ) {
			return false;
		}

		$host   = strtolower( (string) wp_parse_url( $package, PHP_URL_HOST ) );
		$hostes = array(
			'getconvoca.app',
			strtolower( (string) wp_parse_url( self::api_url(), PHP_URL_HOST ) ),
		);

		return in_array( $host, $hostes, true );
	}

	/**
	 * ¿La URL es de nuestro `download.php`?
	 *
	 * @param string $url URL a mirar.
	 * @return bool
	 */
	private static function es_url_descarga( string $url ): bool {
		if ( '' === $url || ! self::es_url_base_valida( $url ) ) {
			return false;
		}

		if ( '/api/download.php' !== (string) wp_parse_url( $url, PHP_URL_PATH ) ) {
			return false;
		}

		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$hostes = array(
			'getconvoca.app',
			strtolower( (string) wp_parse_url( self::api_url(), PHP_URL_HOST ) ),
		);

		return in_array( $host, $hostes, true );
	}

	/**
	 * Código estable de error de una respuesta (cuerpo JSON o valor por defecto).
	 *
	 * @param array{ok: bool, http: int, code: string, body: mixed, raw: string, retry_after: int|null} $respuesta Respuesta.
	 * @param string                                                                                    $defecto   Código por defecto.
	 * @return string
	 */
	private static function codigo_error( array $respuesta, string $defecto ): string {
		$cuerpo = $respuesta['body'];

		if ( is_array( $cuerpo ) && isset( $cuerpo['code'] ) && is_string( $cuerpo['code'] ) && '' !== $cuerpo['code'] ) {
			return $cuerpo['code'];
		}

		return $defecto;
	}

	/**
	 * Una petición JSON a la API de actualizaciones.
	 *
	 * @param array<string, mixed> $carga Cuerpo JSON.
	 * @return array{ok: bool, http: int, code: string, body: mixed, raw: string, retry_after: int|null}
	 */
	private static function peticion( array $carga ): array {
		$version   = defined( 'CONVOCA_COMMON_VERSION' ) ? (string) CONVOCA_COMMON_VERSION : '?';
		$respuesta = wp_remote_post(
			self::api_url(),
			array(
				'timeout'     => 5,
				'redirection' => 2,
				'sslverify'   => true,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => 'Convoca-Core/' . $version . '; ' . home_url(),
				),
				'body'        => (string) wp_json_encode( $carga ),
			)
		);

		if ( is_wp_error( $respuesta ) ) {
			return array(
				'ok'          => false,
				'http'        => 0,
				'code'        => 'network_error',
				'body'        => null,
				'raw'         => '',
				'retry_after' => null,
			);
		}

		$http   = (int) wp_remote_retrieve_response_code( $respuesta );
		$crudo  = (string) wp_remote_retrieve_body( $respuesta );
		$cuerpo = json_decode( $crudo, true );
		$espera = null;

		if ( 429 === $http ) {
			$cabecera = wp_remote_retrieve_header( $respuesta, 'retry-after' );
			if ( is_array( $cabecera ) ) {
				$cabecera = reset( $cabecera );
			}
			if ( is_numeric( $cabecera ) ) {
				$espera = (int) $cabecera;
			}
		}

		return array(
			'ok'          => $http >= 200 && $http < 300,
			'http'        => $http,
			'code'        => '',
			'body'        => $cuerpo,
			'raw'         => $crudo,
			'retry_after' => $espera,
		);
	}

	/* ── Caché, cortacircuitos y avisos ───────────────────────────────────── */

	/**
	 * Huella de la licencia + sitio que va en las claves de caché (nunca la clave en claro).
	 *
	 * @return string
	 */
	private static function lic_fp(): string {
		return substr( hash( 'sha256', self::licencia_key() . '|' . home_url() ), 0, 12 );
	}

	/**
	 * Clave de licencia guardada (vacía si no hay).
	 *
	 * @return string
	 */
	private static function licencia_key(): string {
		$licencia = License_Manager::get_license();
		$clave    = isset( $licencia['key'] ) && is_scalar( $licencia['key'] ) ? (string) $licencia['key'] : '';

		return trim( $clave );
	}

	/**
	 * Clave de caché del `check`.
	 *
	 * @param string $slug    Slug de producto.
	 * @param string $version Versión instalada.
	 * @return string
	 */
	private static function check_key( string $slug, string $version ): string {
		return self::CHECK_PREFIX . substr( md5( $slug . '|' . $version . '|' . self::channel() . '|' . self::lic_fp() ), 0, 32 );
	}

	/**
	 * Clave de caché de la ficha (`info`).
	 *
	 * @param string $slug Slug de producto.
	 * @return string
	 */
	private static function info_key( string $slug ): string {
		return self::INFO_PREFIX . substr( md5( $slug . '|' . self::channel() . '|' . self::lic_fp() ), 0, 32 );
	}

	/**
	 * Guarda un valor en caché y lo apunta en el índice.
	 *
	 * @param string               $clave Clave del transient.
	 * @param string               $slug  Slug de producto.
	 * @param array<string, mixed> $valor Valor.
	 * @param int                  $ttl   Segundos.
	 */
	private static function guardar_cache( string $clave, string $slug, array $valor, int $ttl ): void {
		set_transient( $clave, $valor, $ttl );

		$indice = get_transient( self::INDEX_KEY );
		$indice = is_array( $indice ) ? $indice : array();

		if ( ! in_array( $clave, $indice, true ) ) {
			$indice[] = $clave;
		}

		if ( count( $indice ) > 300 ) {
			$indice = array_slice( $indice, -300 );
		}

		set_transient( self::INDEX_KEY, $indice, self::INDEX_TTL );

		$mapa = get_transient( self::MAP_KEY );
		$mapa = is_array( $mapa ) ? $mapa : array();
		$mias = isset( $mapa[ $slug ] ) && is_array( $mapa[ $slug ] ) ? $mapa[ $slug ] : array();

		if ( ! in_array( $clave, $mias, true ) ) {
			$mias[] = $clave;
		}

		$mapa[ $slug ] = $mias;

		set_transient( self::MAP_KEY, $mapa, self::INDEX_TTL );
	}

	/**
	 * Purga todas las claves del producto (check e info) y los avisos de licencia.
	 *
	 * @param string $slug Slug de producto.
	 */
	public static function purge_product( string $slug ): void {
		$mapa = get_transient( self::MAP_KEY );

		if ( ! is_array( $mapa ) || ! isset( $mapa[ $slug ] ) || ! is_array( $mapa[ $slug ] ) ) {
			return;
		}

		$claves = array();

		foreach ( $mapa[ $slug ] as $clave ) {
			if ( is_string( $clave ) ) {
				delete_transient( $clave );
				$claves[] = $clave;
			}
		}

		unset( $mapa[ $slug ] );
		set_transient( self::MAP_KEY, $mapa, self::INDEX_TTL );

		$indice = get_transient( self::INDEX_KEY );

		if ( is_array( $indice ) ) {
			$indice = array_values( array_diff( $indice, $claves ) );
			set_transient( self::INDEX_KEY, $indice, self::INDEX_TTL );
		}
	}

	/**
	 * Purga toda la caché del actualizador (cambio de licencia, soporte).
	 */
	public static function purge_cache(): void {
		$indice = get_transient( self::INDEX_KEY );

		if ( is_array( $indice ) ) {
			foreach ( $indice as $clave ) {
				if ( is_string( $clave ) ) {
					delete_transient( $clave );
				}
			}
		}

		delete_transient( self::INDEX_KEY );
		delete_transient( self::MAP_KEY );
		delete_transient( self::NOTICES_KEY );
	}

	/**
	 * ¿El cortacircuitos está vigente?
	 *
	 * @return bool
	 */
	private static function circuito_abierto(): bool {
		$circuito = get_transient( self::CIRCUIT_KEY );

		return is_array( $circuito ) && isset( $circuito['until'] ) && (int) $circuito['until'] > time();
	}

	/**
	 * Abre el cortacircuitos entre 60 y 3600 s.
	 *
	 * @param int    $segundos Duración propuesta.
	 * @param string $code     Motivo.
	 */
	private static function abrir_circuito( int $segundos, string $code ): void {
		$segundos = max( 60, min( 3600, $segundos ) );

		set_transient(
			self::CIRCUIT_KEY,
			array(
				'until' => time() + $segundos,
				'code'  => $code,
			),
			$segundos
		);
	}

	/**
	 * ¿El código es un fallo de licencia?
	 *
	 * @param string $code Código estable.
	 * @return bool
	 */
	private static function es_codigo_licencia( string $code ): bool {
		return in_array( $code, self::CODIGOS_LICENCIA, true );
	}

	/**
	 * ¿El código obliga a cortar el bucle de la pasada?
	 *
	 * @param string $code Código estable.
	 * @return bool
	 */
	private static function aborta_lote( string $code ): bool {
		return in_array( $code, self::CODIGOS_QUE_ABORTAN, true );
	}

	/**
	 * Anota un aviso de licencia para el administrador (una vez al día por producto).
	 *
	 * @param string $slug Slug de producto.
	 * @param string $code Código estable del error.
	 */
	private static function anotar_aviso( string $slug, string $code ): void {
		if ( ! self::es_codigo_licencia( $code ) ) {
			return;
		}

		$avisos = get_transient( self::NOTICES_KEY );
		$avisos = is_array( $avisos ) ? $avisos : array();
		$clave  = $slug . '|' . $code;

		// Un solo aviso por producto: si cambia el código, el anterior ya no aplica.
		foreach ( array_keys( $avisos ) as $otra_clave ) {
			if ( is_string( $otra_clave ) && 0 === strpos( $otra_clave, $slug . '|' ) && $otra_clave !== $clave ) {
				unset( $avisos[ $otra_clave ] );
			}
		}

		$previo           = isset( $avisos[ $clave ] ) && is_array( $avisos[ $clave ] ) ? $avisos[ $clave ] : array();
		$avisos[ $clave ] = array(
			'slug'     => $slug,
			'code'     => $code,
			'mostrado' => isset( $previo['mostrado'] ) && is_string( $previo['mostrado'] ) ? $previo['mostrado'] : '',
		);

		set_transient( self::NOTICES_KEY, $avisos, self::NOTICE_TTL );
	}

	/**
	 * Avisos de administración de licencia, descartables y como mucho una vez al día por producto.
	 */
	public static function render_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$avisos = get_transient( self::NOTICES_KEY );

		if ( ! is_array( $avisos ) || array() === $avisos ) {
			return;
		}

		$hoy      = gmdate( 'Y-m-d' );
		$enlace   = admin_url( 'admin.php?page=convoca-license' );
		$cambiado = false;

		foreach ( $avisos as $clave => $aviso ) {
			if ( ! is_array( $aviso ) || ! isset( $aviso['slug'], $aviso['code'] ) || ! is_string( $aviso['slug'] ) || ! is_string( $aviso['code'] ) ) {
				continue;
			}

			if ( isset( $aviso['mostrado'] ) && is_string( $aviso['mostrado'] ) && $aviso['mostrado'] === $hoy ) {
				continue;
			}

			$mensaje = self::mensaje_aviso( $aviso['slug'], $aviso['code'] );

			if ( '' === $mensaje ) {
				continue;
			}

			printf(
				'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html( $mensaje ),
				esc_url( $enlace ),
				esc_html__( 'Revisar la licencia', 'convoca-core' )
			);

			if ( is_string( $clave ) ) {
				$avisos[ $clave ]['mostrado'] = $hoy;
				$cambiado                     = true;
			}
		}

		if ( $cambiado ) {
			set_transient( self::NOTICES_KEY, $avisos, self::NOTICE_TTL );
		}
	}

	/**
	 * Texto del aviso según el `code` estable del servidor.
	 *
	 * @param string $slug Slug de producto.
	 * @param string $code Código estable.
	 * @return string
	 */
	private static function mensaje_aviso( string $slug, string $code ): string {
		$nombre = self::nombre_producto( $slug );

		switch ( $code ) {
			case 'license_required':
				/* translators: %s: product name. */
				return sprintf( __( 'Activa tu licencia para recibir actualizaciones de %s.', 'convoca-core' ), $nombre );
			case 'license_revoked':
				/* translators: %s: product name. */
				return sprintf( __( 'La licencia está revocada: no se ofrecen actualizaciones de %s.', 'convoca-core' ), $nombre );
			case 'license_suspended':
				/* translators: %s: product name. */
				return sprintf( __( 'La licencia está suspendida: no se ofrecen actualizaciones de %s.', 'convoca-core' ), $nombre );
			case 'license_not_active':
				/* translators: %s: product name. */
				return sprintf( __( 'La licencia no está activa en este sitio: no se ofrecen actualizaciones de %s.', 'convoca-core' ), $nombre );
			case 'license_expired':
				/* translators: %s: product name. */
				return sprintf( __( 'La licencia ha caducado: no se ofrecen actualizaciones de %s.', 'convoca-core' ), $nombre );
			case 'product_not_covered':
				/* translators: %s: product name. */
				return sprintf( __( 'Tu licencia no cubre %s.', 'convoca-core' ), $nombre );
			case 'site_not_activated':
				/* translators: %s: product name. */
				return sprintf( __( 'Este sitio no está activado en la licencia: no se ofrecen actualizaciones de %s.', 'convoca-core' ), $nombre );
			default:
				return '';
		}
	}

	/**
	 * Nombre legible de un producto a partir de su slug.
	 *
	 * @param string $slug Slug de producto.
	 * @return string
	 */
	private static function nombre_producto( string $slug ): string {
		return ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Anota en el registro propio (solo con `WP_DEBUG`). Nunca incluye la clave de licencia.
	 *
	 * @param string $mensaje Texto.
	 */
	private static function log( string $mensaje ): void {
		if ( ! self::depuracion_activa() ) {
			return;
		}

		try {
			Logger::warning( $mensaje, 'Core/Update' );
		} catch ( \Throwable $e ) {
			error_log( $mensaje ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- el registro propio puede ser lo que falte.
		}
	}

	/**
	 * ¿Hay que registrar avisos de depuración (`WP_DEBUG`)?
	 *
	 * @return bool
	 */
	private static function depuracion_activa(): bool {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/* ── Transient de plugins ─────────────────────────────────────────────── */

	/**
	 * Inyecta la oferta de actualización de los plugins Convoca gestionados en `update_plugins`.
	 *
	 * @param mixed $transient Valor del transient `update_plugins`.
	 * @return mixed
	 */
	public static function pre_set_update_plugins( $transient ) {
		if ( ! $transient instanceof \stdClass || self::$en_curso ) {
			return $transient;
		}

		self::$en_curso = true;

		try {
			$transient->response  = isset( $transient->response ) && is_array( $transient->response ) ? $transient->response : array();
			$transient->no_update = isset( $transient->no_update ) && is_array( $transient->no_update ) ? $transient->no_update : array();

			$instalados = self::plugins_instalados( self::plugin_slugs() );

			foreach ( $instalados as $slug => $datos ) {
				$archivo = $datos['file'];
				$entrada = self::check_product( $slug, $datos['version'], 'plugin', $archivo );

				if ( 'update' === $entrada['status'] && is_array( $entrada['response'] ) ) {
					$nueva     = isset( $entrada['response']['new_version'] ) && is_scalar( $entrada['response']['new_version'] ) ? (string) $entrada['response']['new_version'] : '';
					$existente = $transient->response[ $archivo ] ?? null;

					if ( self::wp_org_es_mayor_o_igual( $existente, $nueva ) ) {
						continue;
					}

					$objeto                          = (object) $entrada['response'];
					$objeto->plugin                  = $archivo;
					$transient->response[ $archivo ] = $objeto;
					unset( $transient->no_update[ $archivo ] );
					continue;
				}

				if ( 'uptodate' === $entrada['status'] ) {
					if ( isset( $transient->response[ $archivo ] ) && self::es_nuestro_item( $transient->response[ $archivo ] ) ) {
						unset( $transient->response[ $archivo ] );
					}
					if ( ! isset( $transient->response[ $archivo ] ) ) {
						$transient->no_update[ $archivo ] = (object) array(
							'slug'        => $slug,
							'plugin'      => $archivo,
							'new_version' => $datos['version'],
							'url'         => 'https://getconvoca.app/',
						);
					}
					continue;
				}

				self::quitar_oferta_propia( $transient, $archivo );

				if ( self::aborta_lote( $entrada['code'] ) ) {
					break;
				}
			}
		} finally {
			self::$en_curso = false;
		}

		return $transient;
	}

	/**
	 * Quita de `response` y `no_update` la entrada del paquete si es nuestra.
	 *
	 * @param \stdClass $transient Transient.
	 * @param string    $clave     Plugin file o stylesheet.
	 */
	private static function quitar_oferta_propia( \stdClass $transient, string $clave ): void {
		if ( isset( $transient->response[ $clave ] ) && self::es_nuestro_item( $transient->response[ $clave ] ) ) {
			unset( $transient->response[ $clave ] );
		}

		if ( isset( $transient->no_update[ $clave ] ) && self::es_nuestro_item( $transient->no_update[ $clave ] ) ) {
			unset( $transient->no_update[ $clave ] );
		}
	}

	/**
	 * ¿Ya hay una oferta de wp.org con versión mayor o igual que la nuestra?
	 *
	 * @param mixed  $existente Entrada actual del transient.
	 * @param string $nueva     Versión que ofrecemos.
	 * @return bool
	 */
	private static function wp_org_es_mayor_o_igual( $existente, string $nueva ): bool {
		if ( null === $existente || '' === $nueva ) {
			return false;
		}

		$version = '';

		if ( is_object( $existente ) && isset( $existente->new_version ) && is_scalar( $existente->new_version ) ) {
			$version = (string) $existente->new_version;
		} elseif ( is_array( $existente ) && isset( $existente['new_version'] ) && is_scalar( $existente['new_version'] ) ) {
			$version = (string) $existente['new_version'];
		}

		if ( '' === $version ) {
			return false;
		}

		return version_compare( $version, $nueva, '>=' );
	}

	/**
	 * ¿La entrada del transient es una oferta nuestra (`package` a nuestro `download.php`)?
	 *
	 * @param mixed $item Entrada (objeto o array).
	 * @return bool
	 */
	private static function es_nuestro_item( $item ): bool {
		$package = '';

		if ( is_object( $item ) && isset( $item->package ) && is_string( $item->package ) ) {
			$package = $item->package;
		} elseif ( is_array( $item ) && isset( $item['package'] ) && is_string( $item['package'] ) ) {
			$package = $item['package'];
		}

		return '' !== $package && self::es_url_descarga( $package );
	}

	/**
	 * Plugins gestionados que están instalados, con su archivo y versión.
	 *
	 * @param array<int, string> $slugs Slugs gestionados.
	 * @return array<string, array{file: string, version: string}>
	 */
	private static function plugins_instalados( array $slugs ): array {
		if ( ! function_exists( 'get_plugins' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			return array();
		}

		$todos = get_plugins();
		$out   = array();

		foreach ( $todos as $file => $datos ) {
			if ( ! is_string( $file ) ) {
				continue;
			}

			$directorio = dirname( $file );

			if ( ! in_array( $directorio, $slugs, true ) || isset( $out[ $directorio ] ) ) {
				continue;
			}

			$version = isset( $datos['Version'] ) && is_scalar( $datos['Version'] ) ? (string) $datos['Version'] : '';

			if ( '' === $version ) {
				continue;
			}

			$out[ $directorio ] = array(
				'file'    => $file,
				'version' => $version,
			);
		}

		return $out;
	}

	/* ── Transient de temas ───────────────────────────────────────────────── */

	/**
	 * Inyecta la oferta de actualización de los temas Convoca gestionados en `update_themes`.
	 *
	 * La clave y `theme` son el stylesheet instalado (`convoca`, `convoca-brand`) y el ítem es un
	 * array, como los guarda el núcleo de WordPress.
	 *
	 * @param mixed $transient Valor del transient `update_themes`.
	 * @return mixed
	 */
	public static function pre_set_update_themes( $transient ) {
		if ( ! $transient instanceof \stdClass || self::$en_curso ) {
			return $transient;
		}

		self::$en_curso = true;

		try {
			$transient->response  = isset( $transient->response ) && is_array( $transient->response ) ? $transient->response : array();
			$transient->no_update = isset( $transient->no_update ) && is_array( $transient->no_update ) ? $transient->no_update : array();

			if ( ! function_exists( 'wp_get_theme' ) ) {
				return $transient;
			}

			foreach ( self::theme_map() as $slug => $stylesheet ) {
				$tema = wp_get_theme( $stylesheet );

				if ( ! $tema->exists() ) {
					continue;
				}

				$version = (string) $tema->get( 'Version' );

				if ( '' === $version ) {
					continue;
				}

				$entrada = self::check_product( $slug, $version, 'theme', $stylesheet );

				if ( 'update' === $entrada['status'] && is_array( $entrada['response'] ) ) {
					$nueva     = isset( $entrada['response']['new_version'] ) && is_scalar( $entrada['response']['new_version'] ) ? (string) $entrada['response']['new_version'] : '';
					$existente = $transient->response[ $stylesheet ] ?? null;

					if ( self::wp_org_es_mayor_o_igual( $existente, $nueva ) ) {
						continue;
					}

					$transient->response[ $stylesheet ] = $entrada['response'];
					unset( $transient->no_update[ $stylesheet ] );
					continue;
				}

				if ( 'uptodate' === $entrada['status'] ) {
					if ( isset( $transient->response[ $stylesheet ] ) && self::es_nuestro_item( $transient->response[ $stylesheet ] ) ) {
						unset( $transient->response[ $stylesheet ] );
					}
					if ( ! isset( $transient->response[ $stylesheet ] ) ) {
						$transient->no_update[ $stylesheet ] = array(
							'theme'       => $stylesheet,
							'new_version' => $version,
							'url'         => 'https://getconvoca.app/',
						);
					}
					continue;
				}

				self::quitar_oferta_propia( $transient, $stylesheet );

				if ( self::aborta_lote( $entrada['code'] ) ) {
					break;
				}
			}
		} finally {
			self::$en_curso = false;
		}

		return $transient;
	}

	/* ── Fichas (`plugins_api` / `themes_api`) ────────────────────────────── */

	/**
	 * Ficha del plugin para `plugins_api( 'plugin_information' )`.
	 *
	 * @param mixed $res    Resultado previo (false si aún no hay).
	 * @param mixed $action Acción (`plugin_information`, `query_plugins`…).
	 * @param mixed $args   Argumentos (`slug`).
	 * @return mixed
	 */
	public static function plugins_api( $res, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $res;
		}

		if ( is_object( $res ) && ! $res instanceof \WP_Error ) {
			return $res;
		}

		$slug = self::slug_de_args( $args );

		if ( '' === $slug || ! in_array( $slug, self::plugin_slugs(), true ) ) {
			return $res;
		}

		$datos = self::get_info( $slug );

		if ( is_wp_error( $datos ) ) {
			return $datos;
		}

		return self::objeto_info( $datos, $slug, 'plugin' );
	}

	/**
	 * Ficha del tema para `themes_api( 'theme_information' )`.
	 *
	 * @param mixed $res    Resultado previo (false si aún no hay).
	 * @param mixed $action Acción (`theme_information`…).
	 * @param mixed $args   Argumentos (`slug` = stylesheet).
	 * @return mixed
	 */
	public static function themes_api( $res, $action, $args ) {
		if ( 'theme_information' !== $action ) {
			return $res;
		}

		if ( is_object( $res ) && ! $res instanceof \WP_Error ) {
			return $res;
		}

		$stylesheet = self::slug_de_args( $args );

		if ( '' === $stylesheet ) {
			return $res;
		}

		$inverso = array_flip( self::theme_map() );

		if ( ! isset( $inverso[ $stylesheet ] ) ) {
			return $res;
		}

		$slug  = (string) $inverso[ $stylesheet ];
		$datos = self::get_info( $slug );

		if ( is_wp_error( $datos ) ) {
			return $datos;
		}

		return self::objeto_info( $datos, $slug, 'theme', $stylesheet );
	}

	/**
	 * `slug` de los argumentos de `plugins_api`/`themes_api` (objeto o array).
	 *
	 * @param mixed $args Argumentos.
	 * @return string
	 */
	private static function slug_de_args( $args ): string {
		if ( is_object( $args ) && isset( $args->slug ) && is_scalar( $args->slug ) ) {
			return (string) $args->slug;
		}

		if ( is_array( $args ) && isset( $args['slug'] ) && is_scalar( $args['slug'] ) ) {
			return (string) $args['slug'];
		}

		return '';
	}

	/**
	 * Pide (o lee de caché) la ficha de un producto al `POST action=info`.
	 *
	 * La clave de licencia de los PRO viaja en el cuerpo JSON, nunca en la URL.
	 *
	 * @param string $slug Slug de producto.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_info( string $slug ) {
		$clave = self::info_key( $slug );
		$cache = get_transient( $clave );

		if ( is_array( $cache ) ) {
			return $cache;
		}

		if ( self::circuito_abierto() ) {
			return new \WP_Error(
				'convoca_update_info_unavailable',
				__( 'La ficha del producto no está disponible en este momento.', 'convoca-core' )
			);
		}

		$carga = array(
			'action'      => 'info',
			'plugin_slug' => $slug,
			'channel'     => self::channel(),
		);

		if ( self::is_pro_slug( $slug ) ) {
			$clave_licencia = self::licencia_key();
			if ( '' !== $clave_licencia ) {
				$carga['license_key'] = $clave_licencia;
				$carga['site_url']    = home_url();
			}
		}

		$respuesta = self::peticion( $carga );

		if ( 'network_error' === $respuesta['code'] || 0 === $respuesta['http'] ) {
			self::abrir_circuito( 900, 'network_error' );

			return new \WP_Error(
				'convoca_update_info_unavailable',
				__( 'La ficha del producto no está disponible en este momento.', 'convoca-core' )
			);
		}

		if ( 429 === $respuesta['http'] ) {
			$espera = null === $respuesta['retry_after'] ? 60 : $respuesta['retry_after'];
			self::abrir_circuito( $espera, 'rate_limited' );

			return new \WP_Error(
				'convoca_update_info_unavailable',
				__( 'La ficha del producto no está disponible en este momento.', 'convoca-core' )
			);
		}

		if ( $respuesta['http'] >= 500 ) {
			self::abrir_circuito( 900, 'server_error' );
		}

		if ( $respuesta['http'] < 200 || $respuesta['http'] >= 300 ) {
			$code = self::codigo_error( $respuesta, 'convoca_update_info_unavailable' );

			return new \WP_Error(
				'convoca_update_info_unavailable',
				/* translators: 1: product slug, 2: error code. */
				sprintf( __( 'No se ha podido obtener la ficha de %1$s (%2$s).', 'convoca-core' ), $slug, $code )
			);
		}

		$cuerpo = $respuesta['body'];

		if ( ! is_array( $cuerpo ) ) {
			self::abrir_circuito( 900, 'invalid_response' );

			return new \WP_Error(
				'convoca_update_info_unavailable',
				__( 'La ficha del producto no está disponible en este momento.', 'convoca-core' )
			);
		}

		if ( array_key_exists( 'success', $cuerpo ) && false === $cuerpo['success'] ) {
			$code = isset( $cuerpo['code'] ) && is_string( $cuerpo['code'] ) ? $cuerpo['code'] : 'api_error';

			return new \WP_Error(
				'convoca_update_info_unavailable',
				/* translators: 1: product slug, 2: error code. */
				sprintf( __( 'No se ha podido obtener la ficha de %1$s (%2$s).', 'convoca-core' ), $slug, $code )
			);
		}

		$datos = array_key_exists( 'data', $cuerpo ) ? $cuerpo['data'] : $cuerpo;

		if ( ! is_array( $datos ) ) {
			return new \WP_Error(
				'convoca_update_info_unavailable',
				__( 'La ficha del producto no está disponible en este momento.', 'convoca-core' )
			);
		}

		self::guardar_cache( $clave, $slug, $datos, self::INFO_TTL );

		return $datos;
	}

	/**
	 * Convierte los datos de `info` en el objeto que WordPress espera en la ficha.
	 *
	 * @param array<string, mixed> $datos      Datos de `data`.
	 * @param string               $slug       Slug de producto.
	 * @param string               $tipo       `plugin` o `theme`.
	 * @param string               $stylesheet Stylesheet del tema (solo temas).
	 * @return \stdClass
	 */
	private static function objeto_info( array $datos, string $slug, string $tipo, string $stylesheet = '' ): \stdClass {
		$objeto           = (object) $datos;
		$objeto->slug     = 'theme' === $tipo ? $stylesheet : $slug;
		$objeto->external = false;

		if ( 'theme' === $tipo ) {
			$objeto->type  = 'theme';
			$objeto->theme = $stylesheet;
		} elseif ( ! isset( $datos['type'] ) || ! is_string( $datos['type'] ) ) {
			$objeto->type = 'plugin';
		}

		if ( ! isset( $datos['sections'] ) || ! is_array( $datos['sections'] ) ) {
			$objeto->sections = array(
				'description' => '',
				'changelog'   => '',
			);
		}

		if ( ! isset( $datos['download_link'] ) || ! is_string( $datos['download_link'] ) ) {
			$objeto->download_link = '';
		}

		if ( ! isset( $datos['requires_license'] ) ) {
			$objeto->requires_license = self::is_pro_slug( $slug );
		}

		return $objeto;
	}

	/* ── Renovación de firma caducada y purga tras actualizar ─────────────── */

	/**
	 * Antes de descargar, renueva el `package` si la firma del transient está caducada.
	 *
	 * El transient vive 12 h y las URLs firmadas 300 s (PRO) o 600 s (gratuitos): sin esto, la
	 * actualización manual o la del cron falla con `signature_expired`.
	 *
	 * @param mixed $options Opciones del upgrader (`package`, `destination`…).
	 * @return mixed
	 */
	public static function refresh_package( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}

		$paquete = isset( $options['package'] ) && is_string( $options['package'] ) ? $options['package'] : '';

		if ( '' === $paquete || ! self::es_url_descarga( $paquete ) ) {
			return $options;
		}

		$params = array();
		parse_str( (string) wp_parse_url( $paquete, PHP_URL_QUERY ), $params );

		$expira = isset( $params['expires'] ) && is_scalar( $params['expires'] ) ? (int) $params['expires'] : 0;

		if ( $expira >= time() + 60 ) {
			return $options;
		}

		$archivo = isset( $params['file'] ) && is_string( $params['file'] ) ? basename( $params['file'] ) : '';

		if ( ! preg_match( '/^(convoca-[a-z-]+)-\d+\.\d+\.\d+\.zip$/', $archivo, $coincide ) ) {
			return $options;
		}

		$slug     = $coincide[1];
		$contexto = self::contexto_instalado( $slug );

		if ( null === $contexto ) {
			return $options;
		}

		$entrada = self::check_product( $slug, $contexto['version'], $contexto['type'], $contexto['instalado'], true );

		if ( 'update' === $entrada['status'] && is_array( $entrada['response'] ) ) {
			$nuevo = isset( $entrada['response']['package'] ) && is_string( $entrada['response']['package'] ) ? $entrada['response']['package'] : '';

			if ( '' !== $nuevo && self::es_url_descarga( $nuevo ) ) {
				$options['package'] = $nuevo;
			}

			return $options;
		}

		if ( 'error' === $entrada['status'] && self::es_codigo_licencia( $entrada['code'] ) ) {
			self::purge_product( $slug );
		}

		return $options;
	}

	/**
	 * Contexto instalado de un producto (versión, tipo y archivo o stylesheet).
	 *
	 * @param string $slug Slug de producto.
	 * @return array{type: string, version: string, instalado: string}|null
	 */
	private static function contexto_instalado( string $slug ): ?array {
		if ( in_array( $slug, self::plugin_slugs(), true ) ) {
			$instalados = self::plugins_instalados( array( $slug ) );

			if ( isset( $instalados[ $slug ] ) ) {
				return array(
					'type'      => 'plugin',
					'version'   => $instalados[ $slug ]['version'],
					'instalado' => $instalados[ $slug ]['file'],
				);
			}

			return null;
		}

		$mapa = self::theme_map();

		if ( isset( $mapa[ $slug ] ) && function_exists( 'wp_get_theme' ) ) {
			$stylesheet = $mapa[ $slug ];
			$tema       = wp_get_theme( $stylesheet );
			$version    = (string) $tema->get( 'Version' );

			if ( $tema->exists() && '' !== $version ) {
				return array(
					'type'      => 'theme',
					'version'   => $version,
					'instalado' => $stylesheet,
				);
			}
		}

		return null;
	}

	/**
	 * Purga la caché del producto que se acaba de actualizar.
	 *
	 * @param mixed $upgrader Instancia del upgrader (no se usa).
	 * @param mixed $extra    Datos del proceso (`type`, `plugin`/`plugins`, `theme`/`themes`).
	 */
	public static function after_upgrade( $upgrader, $extra ): void {
		if ( ! is_array( $extra ) ) {
			return;
		}

		$tipo = isset( $extra['type'] ) && is_string( $extra['type'] ) ? $extra['type'] : '';

		if ( 'plugin' === $tipo ) {
			$archivos = array();

			if ( isset( $extra['plugin'] ) && is_string( $extra['plugin'] ) ) {
				$archivos[] = $extra['plugin'];
			}

			if ( isset( $extra['plugins'] ) && is_array( $extra['plugins'] ) ) {
				foreach ( $extra['plugins'] as $archivo ) {
					if ( is_string( $archivo ) ) {
						$archivos[] = $archivo;
					}
				}
			}

			foreach ( $archivos as $archivo ) {
				$directorio = dirname( $archivo );

				if ( in_array( $directorio, self::plugin_slugs(), true ) ) {
					self::purge_product( $directorio );
				}
			}

			return;
		}

		if ( 'theme' === $tipo ) {
			$estilos = array();

			if ( isset( $extra['theme'] ) && is_string( $extra['theme'] ) ) {
				$estilos[] = $extra['theme'];
			}

			if ( isset( $extra['themes'] ) && is_array( $extra['themes'] ) ) {
				foreach ( $extra['themes'] as $stylesheet ) {
					if ( is_string( $stylesheet ) ) {
						$estilos[] = $stylesheet;
					}
				}
			}

			$inverso = array_flip( self::theme_map() );

			foreach ( $estilos as $stylesheet ) {
				if ( isset( $inverso[ $stylesheet ] ) ) {
					self::purge_product( (string) $inverso[ $stylesheet ] );
				}
			}
		}
	}
}
