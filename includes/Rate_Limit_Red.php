<?php
/**
 * Red y limpieza del limitador de intentos.
 *
 * Vive aparte de `Utils` para no engordar una clase que ya pasa del umbral: aquí solo está cómo se
 * resuelve la IP del cliente detrás de un proxy de confianza y cómo se purgan los contadores
 * caducados (core#111).
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IP del cliente y purga de contadores.
 */
class Rate_Limit_Red {

	/**
	 * IP del cliente, resolviendo la cabecera del proxy SOLO si el proxy es de confianza.
	 *
	 * Sin esto, detrás de Cloudflare todas las peticiones comparten `REMOTE_ADDR` y el limitador
	 * bloquea a todo el sitio de golpe (core#111).
	 *
	 * @return string
	 */
	public static function ip(): string {
		$remota = trim( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );

		if ( '' === $remota ) {
			return 'unknown';
		}

		/**
		 * Proxies de confianza: IPs o rangos CIDR.
		 *
		 * @param array<int, string> $lista Lista.
		 */
		$confianza = (array) apply_filters( 'convoca_trusted_proxies', array() );

		if ( ! self::en_lista( $remota, $confianza ) ) {
			return $remota;
		}

		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $cabecera ) {
			$valor = (string) ( $_SERVER[ $cabecera ] ?? '' );

			if ( '' === $valor ) {
				continue;
			}

			$candidata = trim( explode( ',', $valor )[0] );

			if ( false !== filter_var( $candidata, FILTER_VALIDATE_IP ) ) {
				return $candidata;
			}
		}

		return $remota;
	}

	/**
	 * ¿La IP está en la lista (exacta o dentro de un CIDR)?
	 *
	 * @param string             $ip    IP.
	 * @param array<int, string> $lista Lista de IPs y CIDR.
	 * @return bool
	 */
	public static function en_lista( string $ip, array $lista ): bool {
		$bin = inet_pton( $ip );

		if ( false === $bin ) {
			return false;
		}

		foreach ( $lista as $rango ) {
			if ( self::coincide( $bin, trim( (string) $rango ), $ip ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * ¿Este rango contiene la IP?
	 *
	 * @param string $bin   IP en binario.
	 * @param string $rango Rango: IP exacta o CIDR.
	 * @param string $ip    IP original.
	 * @return bool
	 */
	private static function coincide( string $bin, string $rango, string $ip ): bool {
		if ( '' === $rango ) {
			return false;
		}

		if ( $rango === $ip ) {
			return true;
		}

		if ( ! str_contains( $rango, '/' ) ) {
			return false;
		}

		list( $red, $bits ) = array_pad( explode( '/', $rango, 2 ), 2, '32' );
		$bin_red            = inet_pton( $red );

		if ( false === $bin_red || strlen( $bin_red ) !== strlen( $bin ) ) {
			return false;
		}

		$bits  = max( 0, min( strlen( $bin ) * 8, (int) $bits ) );
		$bytes = intdiv( $bits, 8 );

		if ( substr( $bin, 0, $bytes ) !== substr( $bin_red, 0, $bytes ) ) {
			return false;
		}

		$resto = $bits % 8;

		if ( 0 === $resto ) {
			return true;
		}

		$mascara = chr( ( 0xFF << ( 8 - $resto ) ) & 0xFF );

		return ( $bin[ $bytes ] & $mascara ) === ( $bin_red[ $bytes ] & $mascara );
	}

	/**
	 * Borra los contadores caducados: sin esto, cada IP y cada correo dejan filas en `wp_options`
	 * que solo se limpian si alguien abre el listado de bloqueos (core#111).
	 *
	 * @return int Filas borradas.
	 */
	public static function purgar(): int {
		global $wpdb;

		$now = time();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$filas = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'convoca_rl_' ) . '%'
			)
		);
		// phpcs:enable

		$borradas = 0;

		foreach ( (array) $filas as $fila ) {
			if ( (int) $fila->option_value >> 20 <= $now ) {
				Utils::rate_limit_clear( (string) $fila->option_name );
				++$borradas;
			}
		}

		return $borradas;
	}
}
