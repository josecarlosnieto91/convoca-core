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
	 * Quita los filtros de opciones que registra `init()`.
	 */
	private function quitar_filtros_de_opciones(): void {
		foreach ( array( 'convoca_members_settings', 'convoca_gateway_settings' ) as $opcion ) {
			remove_filter( 'option_' . $opcion, array( Opciones_Cifradas::class, 'leer' ) );
			remove_filter( 'pre_update_option_' . $opcion, array( Opciones_Cifradas::class, 'escribir' ) );
		}
	}

	/**
	 * `update_option()` real sin llave: el IBAN cifrado no se borra (H-005).
	 *
	 * WordPress lee el valor anterior con `get_option()`, que ya pasó por `option_{$option}` y
	 * devuelve vacío si no hay llave. El filtro de escritura tiene que mirar el valor en bruto
	 * de la base, no ese segundo argumento.
	 */
	public function test_update_option_real_sin_llave_conserva_el_iban(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );
		$GLOBALS['_wp_stores']['options']['convoca_gateway_settings'] = array(
			'iban'          => $cifrado,
			'merchant_code' => '111',
		);

		Opciones_Cifradas::init();
		remove_filter( 'convoca_cifrado_clave', $this->filtro );
		$sin_llave = static fn(): string => '';
		add_filter( 'convoca_cifrado_clave', $sin_llave );

		try {
			update_option(
				'convoca_gateway_settings',
				array(
					'iban'          => '',
					'merchant_code' => '222',
				)
			);

			$guardado = $GLOBALS['_wp_stores']['options']['convoca_gateway_settings'];
			$this->assertSame( $cifrado, $guardado['iban'], 'el IBAN cifrado sigue en la base' );
			$this->assertSame( '222', $guardado['merchant_code'], 'el resto del ajuste sí se guarda' );
		} finally {
			$this->quitar_filtros_de_opciones();
			remove_filter( 'convoca_cifrado_clave', $sin_llave );
			add_filter( 'convoca_cifrado_clave', $this->filtro );
		}
	}

	/**
	 * Con clave equivocada pasa lo mismo: `disponible()` es true pero el descifrado falla (H-005).
	 */
	public function test_update_option_real_con_llave_equivocada_conserva_el_iban(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );
		$GLOBALS['_wp_stores']['options']['convoca_members_settings'] = array( 'iban' => $cifrado );

		Opciones_Cifradas::init();
		remove_filter( 'convoca_cifrado_clave', $this->filtro );
		$otra_llave = static fn(): string => base64_encode( str_repeat( 'm', 32 ) );
		add_filter( 'convoca_cifrado_clave', $otra_llave );

		try {
			update_option( 'convoca_members_settings', array( 'iban' => '' ) );

			$guardado = $GLOBALS['_wp_stores']['options']['convoca_members_settings'];
			$this->assertSame( $cifrado, $guardado['iban'], 'no se pierde lo que no se puede descifrar' );
		} finally {
			$this->quitar_filtros_de_opciones();
			remove_filter( 'convoca_cifrado_clave', $otra_llave );
			add_filter( 'convoca_cifrado_clave', $this->filtro );
		}
	}

	/**
	 * El filtro de escritura se registra con los argumentos que le dan el nombre de la opción (H-005).
	 */
	public function test_el_filtro_de_escritura_recibe_la_opcion(): void {
		$GLOBALS['_wp_filters']      = array();
		$GLOBALS['_wp_filter_args'] = array();

		Opciones_Cifradas::init();

		try {
			$args = $GLOBALS['_wp_filter_args']['pre_update_option_convoca_gateway_settings'][10][0] ?? 1;
			$this->assertGreaterThanOrEqual( 3, $args, 'valor, anterior y nombre de la opción' );
		} finally {
			$this->quitar_filtros_de_opciones();
		}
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
