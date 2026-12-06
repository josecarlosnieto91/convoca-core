<?php
/**
 * Pruebas del cifrado transparente de opciones.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Cifrado;
use Convoca\Core\Opciones_Cifradas;
use PHPUnit\Framework\TestCase;

/**
 * Cubre lectura, escritura y valores que no se tocan.
 */
final class OpcionesCifradasTest extends TestCase {

	/**
	 * Filtro de llave de la prueba.
	 *
	 * @var callable|null
	 */
	private $filtro = null;

	/**
	 * Prepara la llave sin dejar la constante global.
	 */
	protected function setUp(): void {
		$this->filtro = static fn(): string => base64_encode( str_repeat( 'k', 32 ) );
		add_filter( 'convoca_cifrado_clave', $this->filtro );
	}

	/**
	 * Quita la llave.
	 */
	protected function tearDown(): void {
		if ( $this->filtro ) {
			remove_filter( 'convoca_cifrado_clave', $this->filtro );
		}
	}

	/**
	 * Al guardar, el IBAN se cifra.
	 */
	public function test_escribir_cifra_el_iban(): void {
		$salida = Opciones_Cifradas::escribir(
			array(
				'iban' => 'ES91 2100 0418 4502 0005 1332',
				'otro' => 'se queda',
			)
		);

		$this->assertStringStartsWith( 'enc:v1:', (string) $salida['iban'] );
		$this->assertSame( 'se queda', $salida['otro'] );
	}

	/**
	 * Sin llave no se guarda en claro: se conserva el valor anterior (core#65).
	 */
	public function test_sin_llave_conserva_el_valor_anterior(): void {
		remove_filter( 'convoca_cifrado_clave', $this->filtro );
		add_filter( 'convoca_cifrado_clave', static fn(): string => '' );
		$anterior = array( 'iban' => 'ES00 0000' );

		$salida = Opciones_Cifradas::escribir( array( 'iban' => 'ES91 2100 0418 4502 0005 1332' ), $anterior );

		$this->assertSame( $anterior, $salida, 'no se escribe en claro' );
	}

	/**
	 * `crudo()` devuelve el valor de la base sin descifrar.
	 *
	 * Es lo que usan las copias de seguridad: con `get_option()` el IBAN salía en claro y las
	 * copias lo dejaban fuera del cifrado (core#102).
	 */
	public function test_crudo_no_pasa_por_los_filtros(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );

		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT option_value FROM' => serialize( array( 'iban' => $cifrado ) ),
		);

		$crudo = Opciones_Cifradas::crudo( 'convoca_members_settings' );

		$this->assertStringStartsWith( 'enc:v1:', (string) $crudo['iban'], 'tal cual está en la base' );

		unset( $GLOBALS['_wp_stores']['get_var_mapa'] );
	}

	/**
	 * Guardar sin IBAN no borra el que hay si no hay clave para descifrarlo.
	 *
	 * Antes, cualquier guardado de ajustes escribía `''` encima del texto cifrado y el IBAN se
	 * perdía para siempre (core#101).
	 */
	public function test_sin_llave_un_guardado_vacio_no_borra_el_iban(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );

		remove_filter( 'convoca_cifrado_clave', $this->filtro );
		add_filter( 'convoca_cifrado_clave', static fn(): string => '' );

		$salida = Opciones_Cifradas::escribir( array( 'iban' => '' ), array( 'iban' => $cifrado ) );

		$this->assertSame( $cifrado, $salida['iban'], 'se conserva lo guardado, no se borra' );
	}

	/**
	 * Con clave, borrar el IBAN a mano sigue funcionando.
	 */
	public function test_con_llave_se_puede_borrar_el_iban(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );

		$salida = Opciones_Cifradas::escribir( array( 'iban' => '' ), array( 'iban' => $cifrado ) );

		$this->assertSame( '', $salida['iban'], 'vaciar a propósito se respeta' );
	}

	/**
	 * Al leer, el IBAN vuelve en claro.
	 */
	public function test_leer_descifra_el_iban(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );
		$salida  = Opciones_Cifradas::leer( array( 'iban' => $cifrado ) );

		$this->assertSame( 'ES91 2100 0418 4502 0005 1332', $salida['iban'] );
	}

	/**
	 * Un texto antiguo se devuelve tal cual.
	 */
	public function test_leer_tolera_texto_antiguo(): void {
		$salida = Opciones_Cifradas::leer( array( 'iban' => 'ES00 0000' ) );

		$this->assertSame( 'ES00 0000', $salida['iban'] );
	}

	/**
	 * Lo que no es un array o no tiene IBAN no se toca.
	 */
	public function test_valores_ajenos_no_se_tocan(): void {
		$this->assertSame( 'texto', Opciones_Cifradas::leer( 'texto' ) );
		$this->assertSame( 'texto', Opciones_Cifradas::escribir( 'texto' ) );
		$this->assertSame( array( 'otro' => 'x' ), Opciones_Cifradas::leer( array( 'otro' => 'x' ) ) );
		$this->assertSame( array( 'iban' => '' ), Opciones_Cifradas::escribir( array( 'iban' => '' ) ) );
	}
}
