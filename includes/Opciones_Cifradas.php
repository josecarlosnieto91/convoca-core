<?php
/**
 * Cifrado transparente de opciones con datos sensibles.
 *
 * El IBAN de la entidad vive en arrays serializados (`convoca_members_settings` y
 * `convoca_gateway_settings`) que leen varios plugins. En vez de tocar cada lector, se filtra la
 * opción: al leer se descifra `iban`; al guardar se cifra. Así el resto del código sigue viendo el
 * IBAN en claro y no hay dos caminos que puedan divergir.
 *
 * @package    Convoca\Core
 * @subpackage Includes
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filtros de lectura y escritura de opciones.
 */
final class Opciones_Cifradas {

	/**
	 * Opciones cuyo campo `iban` se cifra.
	 *
	 * @var string[]
	 */
	private const OPCIONES = array( 'convoca_members_settings', 'convoca_gateway_settings' );

	/**
	 * Engancha los filtros.
	 *
	 * @return void
	 */
	public static function init(): void {
		foreach ( self::OPCIONES as $opcion ) {
			add_filter( 'option_' . $opcion, array( self::class, 'leer' ) );
			add_filter( 'pre_update_option_' . $opcion, array( self::class, 'escribir' ), 10, 3 );
		}
	}

	/**
	 * Descifra el IBAN al leer la opción.
	 *
	 * @param mixed $valor Valor de la opción.
	 * @return mixed
	 */
	public static function leer( $valor ) {
		if ( ! is_array( $valor ) || ! isset( $valor['iban'] ) || ! is_string( $valor['iban'] ) ) {
			return $valor;
		}

		$crudo = $valor['iban'];
		$claro = Cifrado::descifrar( $crudo );

		if ( '' === $claro && '' !== $crudo ) {
			// El dato está guardado pero no se puede leer: falta la clave o es otra. Se avisa en
			// el registro para que no parezca que la entidad no tiene IBAN (core#101).
			Logger::warning( 'No se pudo descifrar el IBAN guardado: revisa CONVOCA_ENCRYPTION_KEY.', 'Core/Cifrado' );
		}

		$valor['iban'] = $claro;

		return $valor;
	}

	/**
	 * Valor de la opción tal y como está en la base, sin pasar por los filtros.
	 *
	 * Para copias de seguridad y volcados: leer con `get_option()` devuelve el IBAN en claro y
	 * guardarlo en otro sitio lo saca del cifrado (auditoría 2026-12, core#102).
	 *
	 * @param string $opcion Nombre de la opción.
	 * @return mixed Valor en bruto o false si no existe.
	 */
	public static function crudo( string $opcion ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- el valor crudo es el objetivo.
		$valor = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$opcion
			)
		);

		if ( null === $valor ) {
			return false;
		}

		// WordPress guarda serializado; `maybe_unserialize` puede no existir fuera de él.
		return function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $valor ) : $valor;
	}

	/**
	 * ¿Lo guardado está cifrado y no hay clave para leerlo?
	 *
	 * @param string $crudo Valor en bruto de la opción.
	 * @return bool
	 */
	private static function no_se_puede_leer( string $crudo ): bool {
		if ( '' === $crudo || ! Cifrado::es_cifrado( $crudo ) ) {
			return false;
		}

		// Sin llave o con una llave distinta, `disponible()` puede ser true y el descifrado
		// devolver vacío: eso también es «no se puede leer» (H-005).
		return ! Cifrado::disponible() || '' === Cifrado::descifrar( $crudo );
	}

	/**
	 * Cifra el IBAN al guardar la opción.
	 *
	 * @param mixed  $valor     Valor nuevo.
	 * @param mixed  $old_value Valor anterior (ya filtrado por `get_option()`).
	 * @param string $opcion    Nombre de la opción, para leer el valor en bruto de la base.
	 * @return mixed
	 */
	public static function escribir( $valor, $old_value = null, $opcion = '' ) {
		if ( ! is_array( $valor ) || ! isset( $valor['iban'] ) || ! is_string( $valor['iban'] ) ) {
			return $valor;
		}

		$crudo_guardado = '';

		if ( '' !== $opcion ) {
			$actual = self::crudo( $opcion );
			if ( is_array( $actual ) && isset( $actual['iban'] ) && is_string( $actual['iban'] ) ) {
				$crudo_guardado = $actual['iban'];
			}
		}

		if ( '' === $crudo_guardado && is_array( $old_value ) && isset( $old_value['iban'] ) && is_string( $old_value['iban'] ) ) {
			$crudo_guardado = $old_value['iban'];
		}

		if ( '' === $valor['iban'] ) {
			// Sin IBAN en el formulario puede significar dos cosas: que se ha borrado a mano o
			// que la lectura no pudo descifrarlo (falta la clave, o es otra). Se mira el valor
			// en bruto de la base: `$old_value` llega de `get_option()`, que ya pasó por `leer()`
			// y viene vacío justo cuando no se puede leer (H-005).
			if ( self::no_se_puede_leer( $crudo_guardado ) ) {
				$valor['iban'] = $crudo_guardado;
			}

			return $valor;
		}

		try {
			$valor['iban'] = Cifrado::cifrar( $valor['iban'] );
		} catch ( \RuntimeException $e ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( 'convoca_cifrado', 'sin_clave', $e->getMessage(), 'error' );
			}
			Logger::error( $e->getMessage(), 'Core/Cifrado' );

			if ( self::no_se_puede_leer( $crudo_guardado ) ) {
				$valor['iban'] = $crudo_guardado;
				return $valor;
			}

			// No se guarda en claro: la opción se queda como estaba.
			return $old_value;
		}

		return $valor;
	}
}
