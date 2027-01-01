<?php
/**
 * `/.well-known/convoca-license.txt` (license-api#48).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Well_Known.php';

/**
 * Doble de usuario para `class_alias()`: PHP 8.2 no deja aliasar clases internas como `stdClass`.
 */
class Convoca_Wp_Rewrite_Stub {}

/**
 * El fichero que acredita el dominio.
 */
class WellKnownTest extends TestCase {

	/**
	 * Deja el estado limpio entre casos.
	 */
	protected function setUp(): void {
		parent::setUp();
		delete_option( \Convoca\Core\CONVOCA_WELL_KNOWN_OPTION );
	}

	/**
	 * Una activación guarda el token y el fichero lo publica.
	 */
	public function test_el_token_del_servidor_se_publica(): void {
		\Convoca\Core\well_known_publicar( '0123456789abcdef0123456789abcdef' );

		$this->assertSame( '0123456789abcdef0123456789abcdef', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Sin token guardado no hay nada que publicar: la ruta devuelve 404, no un 200 vacío.
	 */
	public function test_sin_token_no_hay_nada_que_publicar(): void {
		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Un token que no es hexadecimal no se guarda: no publicamos lo que nos manden.
	 */
	public function test_lo_que_no_parece_un_token_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( '<script>alert(1)</script>' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Un token demasiado corto no sirve para acreditar nada.
	 */
	public function test_un_token_corto_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( 'abc123' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Si el servidor deja de mandarlo, se borra: un token viejo no acredita nada.
	 */
	public function test_un_token_vacio_borra_el_anterior(): void {
		\Convoca\Core\well_known_publicar( '0123456789abcdef0123456789abcdef' );
		\Convoca\Core\well_known_publicar( '' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Lo que no es una cadena tampoco se guarda (un array de la respuesta no es un token).
	 */
	public function test_lo_que_no_es_cadena_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( array( '0123456789abcdef' ) );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * La ruta registrada es la del contrato, con el punto inicial: `/.well-known/`, no `/.well-known.`
	 */
	public function test_la_ruta_es_la_del_contrato(): void {
		$this->assertSame( '.well-known/convoca-license.txt', \Convoca\Core\CONVOCA_WELL_KNOWN_RUTA );
	}

	/**
	 * Activar el plugin (o actualizarlo) tiene que volcar las reglas de reescritura: sin el volcado,
	 * `/.well-known/convoca-license.txt` da 404 hasta que alguien guarda los enlaces permanentes
	 * (core#157). Se añade la regla y se vuelca en blando (`false`), sin reescribir el `.htaccess`.
	 */
	public function test_el_volcado_anade_la_regla_y_refresca_las_reglas(): void {
		if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
			define( 'CONVOCA_COMMON_VERSION', '2.6.7' );
		}
		if ( ! class_exists( 'WP_Rewrite' ) ) {
			class_alias( Convoca_Wp_Rewrite_Stub::class, 'WP_Rewrite' );
		}
		$GLOBALS['wp_rewrite'] = new \WP_Rewrite();

		\Convoca\Core\well_known_volcar_reglas();

		$this->assertSame( array( false ), $GLOBALS['_wp_stores']['flush_rewrite_rules'], 'se vuelca en blando' );
		$this->assertNotEmpty( $GLOBALS['_wp_stores']['rewrite_rules_anadidas'], 'con la regla de la ruta' );
		$regla = end( $GLOBALS['_wp_stores']['rewrite_rules_anadidas'] );
		$this->assertSame( '^' . preg_quote( \Convoca\Core\CONVOCA_WELL_KNOWN_RUTA, '/' ) . '$', $regla['regex'] );
		$this->assertSame( 'index.php?convoca_well_known=1', $regla['query'] );
		$this->assertSame( (string) \CONVOCA_COMMON_VERSION, get_option( 'convoca_rewrite_version' ), 'queda marcada la versión volcada' );
	}

	/**
	 * El volcado automático de `init` solo corre cuando cambia la versión: una vez por actualización,
	 * no en cada petición.
	 */
	public function test_el_volcado_de_init_solo_corre_una_vez_por_version(): void {
		if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
			define( 'CONVOCA_COMMON_VERSION', '2.6.7' );
		}
		if ( ! class_exists( 'WP_Rewrite' ) ) {
			class_alias( Convoca_Wp_Rewrite_Stub::class, 'WP_Rewrite' );
		}
		$GLOBALS['wp_rewrite'] = new \WP_Rewrite();

		\Convoca\Core\well_known_volcar_si_hace_falta();
		\Convoca\Core\well_known_volcar_si_hace_falta();

		$this->assertCount( 1, $GLOBALS['_wp_stores']['flush_rewrite_rules'], 'la segunda vez ya no vuelca' );

		// Y si el sitio venía de una versión anterior (sin la marca o con otra), vuelve a volcar.
		update_option( 'convoca_rewrite_version', '2.6.6' );
		\Convoca\Core\well_known_volcar_si_hace_falta();
		$this->assertCount( 2, $GLOBALS['_wp_stores']['flush_rewrite_rules'], 'una actualización vuelve a volcar' );
	}

	/**
	 * La activación del plugin llama al volcado, y `well_known_registrar()` deja puesto el de `init`.
	 */
	public function test_la_activacion_y_el_init_llaman_al_volcado(): void {
		$arranque = (string) file_get_contents( dirname( __DIR__, 2 ) . '/convoca-core.php' );
		$this->assertStringContainsString( 'well_known_volcar_reglas()', $arranque, 'la activación vuelca las reglas' );

		$GLOBALS['_wp_hooks'] = array();
		\Convoca\Core\well_known_registrar();
		$init = (array) ( $GLOBALS['_wp_hooks']['init'] ?? array() );
		$nombres = array_map( static fn( $cb ) => is_string( $cb ) ? $cb : 'closure', $init );
		$this->assertContains( 'Convoca\\Core\\well_known_volcar_si_hace_falta', $nombres, 'init vuelca si la versión cambió' );
	}
}
