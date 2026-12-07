<?php
/**
 * Servir `/.well-known/convoca-license.txt` (license-api#48).
 *
 * El servidor de licencias comprueba que un dominio es de quien dice ser leyendo un token en esa
 * ruta. WordPress no puede escribir en `.well-known/` —el directorio puede no existir y el usuario
 * del fichero no tiene por qué poder crearlo—, pero sí puede **servir** esa ruta con una regla de
 * reescritura, que es lo que hace esto.
 *
 * El token no es un secreto: lo que acredita es que quien controla el sitio puede publicar en él. Por
 * eso se sirve en claro y sin comprobar sesión.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Ruta del fichero de verificación.
 */
const CONVOCA_WELL_KNOWN_RUTA = '.well-known/convoca-license.txt';

/**
 * Opción donde se guarda el token que hay que publicar.
 */
const CONVOCA_WELL_KNOWN_OPTION = 'convoca_license_challenge';

/**
 * Engancha la ruta y el servido del fichero.
 *
 * @return void
 */
function well_known_registrar(): void {
	// La regla va en `init`: `add_rewrite_rule()` toca `$GLOBALS['wp_rewrite']`, que no existe cuando
	// corre `plugins_loaded` —el CI lo cazó con «Call to a member function add_rule() on null»—.
	// El filtro y el `template_redirect` sí pueden engancharse ya.
	add_action(
		'init',
		static function (): void {
			global $wp_rewrite;

			if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
				return;
			}

			add_rewrite_rule( '^' . preg_quote( CONVOCA_WELL_KNOWN_RUTA, '/' ) . '$', 'index.php?convoca_well_known=1', 'top' );
		},
		1
	);

	add_filter(
		'query_vars',
		static function ( array $vars ): array {
			$vars[] = 'convoca_well_known';

			return $vars;
		}
	);

	add_action( 'template_redirect', __NAMESPACE__ . '\\well_known_servir', 0 );
}

/**
 * Sirve el fichero si la petición es esa ruta.
 *
 * @return void
 */
function well_known_servir(): void {
	if ( '1' !== (string) get_query_var( 'convoca_well_known' ) ) {
		return;
	}

	$token = well_known_challenge();

	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );

	// Sin token se devuelve 404, no un fichero vacío: un 200 con el cuerpo vacío se lee como «el
	// sitio está bien» y el servidor de licencias no podría distinguir «no lo publica» de «no lo ha
	// configurado todavía».
	if ( '' === $token ) {
		status_header( 404 );
		echo 'sin token de licencia' . "\n";
		exit;
	}

	echo 'convoca-licencia: ' . $token . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- texto plano, sin HTML.
	exit;
}

/**
 * El token guardado, o cadena vacía.
 *
 * @return string
 */
function well_known_challenge(): string {
	$token = get_option( CONVOCA_WELL_KNOWN_OPTION, '' );

	return is_string( $token ) ? trim( $token ) : '';
}

/**
 * Guarda el token que manda el servidor de licencias.
 *
 * Un token vacío **borra** el guardado: si el servidor deja de mandarlo, el sitio no debe seguir
 * publicando uno viejo que ya no acredita nada.
 *
 * @param mixed $token Token recibido.
 * @return void
 */
function well_known_publicar( $token ): void {
	$token = is_string( $token ) ? trim( $token ) : '';

	if ( '' === $token ) {
		delete_option( CONVOCA_WELL_KNOWN_OPTION );

		return;
	}

	// Solo hexadecimal: es lo que genera el servidor (`bin2hex`). Cualquier otra cosa no se publica.
	if ( 1 !== preg_match( '/^[a-f0-9]{16,128}$/i', $token ) ) {
		return;
	}

	update_option( CONVOCA_WELL_KNOWN_OPTION, $token, false );
}
