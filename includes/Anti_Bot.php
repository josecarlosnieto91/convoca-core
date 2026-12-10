<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 */

/**
 * Barrera anti-bot de los formularios públicos.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Honeypot y trampa de tiempo, sin servicios externos.
 *
 * Un bot rellena todos los campos que encuentra y envía al instante; una persona no ve el campo trampa y
 * tarda más de tres segundos en rellenar un alta. No sustituye al limitador de intentos: lo complementa,
 * porque el limitador solo frena después de muchos envíos y este corta el primero.
 *
 * @package Convoca\Core
 */
final class Anti_Bot {

	/**
	 * Nombre del campo trampa. Nadie lo ve: va oculto y con `tabindex="-1"`.
	 */
	public const TRAMPA = 'convoca_web';

	/**
	 * Campo con la marca de tiempo firmada.
	 */
	public const SELLO = 'convoca_t';

	/**
	 * Segundos mínimos que tarda una persona en rellenar el formulario.
	 */
	public const MINIMO_SEGUNDOS = 3;

	/**
	 * Horas que vale el sello.
	 */
	public const VIGENCIA_HORAS = 24;

	/**
	 * Campos ocultos que hay que pintar en el formulario.
	 *
	 * @return string
	 */
	public static function campos( string $accion = '' ): string {
		$trampa = self::TRAMPA;
		$sello  = self::SELLO;

		return '<div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">'
			. '<label for="' . esc_attr( $trampa ) . '">No rellenar</label>'
			. '<input type="text" id="' . esc_attr( $trampa ) . '" name="' . esc_attr( $trampa ) . '" value="" tabindex="-1" autocomplete="off" />'
			. '</div>'
			. '<input type="hidden" name="' . esc_attr( $sello ) . '" value="' . esc_attr( self::firmar( time(), $accion ) ) . '" />';
	}

	/**
	 * Firma una marca de tiempo.
	 *
	 * @param int $ts Marca de tiempo.
	 * @return string
	 */
	public static function firmar( int $ts, string $accion = '' ): string {
		$jti = bin2hex( random_bytes( 8 ) );

		return $ts . '.' . $jti . '.' . self::mac( $ts, $accion, $jti );
	}

	/**
	 * Firma del sello: ata la marca de tiempo a la acción y a su identificador de un solo uso.
	 *
	 * @param int    $ts     Marca de tiempo.
	 * @param string $accion Acción ('' para el sello genérico).
	 * @param string $jti    Identificador del sello.
	 * @return string
	 */
	private static function mac( int $ts, string $accion, string $jti ): string {
		return substr( hash_hmac( 'sha256', $ts . '|' . $accion . '|' . $jti, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Comprueba la firma y devuelve el momento sellado, o `null` si no vale.
	 *
	 * @param string $token Sello.
	 * @return int|null
	 */
	public static function leer_sello( string $token, string $accion = '' ): ?int {
		$detalle = self::detalle_sello( $token, $accion );

		return null === $detalle ? null : (int) $detalle['ts'];
	}

	/**
	 * Sello desglosado, o `null` si la firma no vale.
	 *
	 * Acepta el formato antiguo (`ts.mac`, sin identificador) para no romper una página que se
	 * sirvió antes de este cambio.
	 *
	 * @param string $token  Sello.
	 * @param string $accion Acción a la que tiene que estar atado.
	 * @return array{ts: int, jti: string}|null
	 */
	public static function detalle_sello( string $token, string $accion = '' ): ?array {
		$partes = explode( '.', trim( $token ) );

		if ( 2 === count( $partes ) && ctype_digit( $partes[0] ) ) {
			// Formato antiguo: sin acción ni identificador.
			$esperado = substr( hash_hmac( 'sha256', $partes[0], wp_salt( 'nonce' ) ), 0, 20 );

			if ( ! hash_equals( $esperado, $partes[1] ) ) {
				return null;
			}

			return array(
				'ts'  => (int) $partes[0],
				'jti' => '',
			);
		}

		if ( 3 !== count( $partes ) || ! ctype_digit( $partes[0] ) ) {
			return null;
		}

		if ( ! hash_equals( self::mac( (int) $partes[0], $accion, $partes[1] ), $partes[2] ) ) {
			return null;
		}

		return array(
			'ts'  => (int) $partes[0],
			'jti' => $partes[1],
		);
	}

	/**
	 * ¿Llegó sin sello? No es motivo de bloqueo, pero conviene saberlo.
	 *
	 * @param array<string, mixed> $datos Datos del envío.
	 * @return bool
	 */
	public static function sin_sello( array $datos ): bool {
		$sello = (string) ( $datos[ self::SELLO ] ?? '' );

		// Solo cuenta como «sin sello» el que no viene. Un sello falsificado es otra cosa.
		return '' === $sello;
	}

	/**
	 * ¿Es un bot? Devuelve el motivo, o `null` si parece una persona.
	 *
	 * Valida, pero **no gasta** el sello: si el formulario rechaza los datos la persona corrige y
	 * reenvía con el mismo sello, y el segundo intento tiene que entrar (#143). Gastarlo es cosa de
	 * `consumir()`, y solo cuando el envío se acepta.
	 *
	 * @param array<string, mixed> $datos Datos del envío ($_POST saneado).
	 * @param int|null             $ahora Momento actual (para las pruebas).
	 * @return string|null honeypot | sello_falso | sello_repetido | rapido | caducado
	 */
	public static function motivo( array $datos, ?int $ahora = null ): ?string {
		if ( '' !== trim( (string) ( $datos[ self::TRAMPA ] ?? '' ) ) ) {
			return 'honeypot';
		}

		$sello = (string) ( $datos[ self::SELLO ] ?? '' );

		// Sin sello no se bloquea: una página cacheada puede servirse sin él y no se puede castigar a una
		// persona por eso. Queda registrado (`sin_sello`) para poder medirlo, y el limitador sigue ahí.
		if ( '' === $sello ) {
			return null;
		}

		$detalle = self::detalle_sello( $sello );

		// Un sello que no valida es un bot: antes se dejaba pasar como si no hubiera sello (#110).
		if ( null === $detalle ) {
			return 'sello_falso';
		}

		// Un solo uso: el mismo sello no vale para dos envíos.
		if ( '' !== $detalle['jti'] && false !== get_transient( self::transient_sello( $detalle['jti'] ) ) ) {
			return 'sello_repetido';
		}

		$ahora        = $ahora ?? time();
		$transcurrido = $ahora - $detalle['ts'];

		if ( $transcurrido < self::MINIMO_SEGUNDOS ) {
			return 'rapido';
		}

		if ( $transcurrido > self::VIGENCIA_HORAS * HOUR_IN_SECONDS ) {
			return 'caducado';
		}

		return null;
	}

	/**
	 * Gasta el sello del envío: a partir de aquí no vale para otro.
	 *
	 * Se llama **solo en el camino de éxito**, cuando el envío ya se ha aceptado. Antes se gastaba en
	 * `motivo()`, y una inscripción rechazada por un correo mal escrito dejaba el formulario muerto
	 * hasta recargar la página, sin decir por qué (#143).
	 *
	 * @param array<string, mixed> $datos Datos del envío que se ha aceptado.
	 * @return void
	 */
	public static function consumir( array $datos ): void {
		$sello = (string) ( $datos[ self::SELLO ] ?? '' );

		if ( '' === $sello ) {
			return;
		}

		$detalle = self::detalle_sello( $sello );

		if ( null === $detalle || '' === $detalle['jti'] ) {
			return;
		}

		set_transient( self::transient_sello( $detalle['jti'] ), 1, self::VIGENCIA_HORAS * HOUR_IN_SECONDS );
	}

	/**
	 * Clave del sello ya usado.
	 *
	 * @param string $jti Identificador.
	 * @return string
	 */
	private static function transient_sello( string $jti ): string {
		return 'convoca_sello_' . md5( $jti );
	}
}
