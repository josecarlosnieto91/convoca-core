<?php
/**
 * Integración de `Opciones_Cifradas` con el `update_option()` real de WordPress (H-005).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Cifrado;
use Convoca\Core\Opciones_Cifradas;
use PHPUnit\Framework\TestCase;

/**
 * El IBAN cifrado no se pierde al guardar con `update_option()` si falta o cambia la llave.
 */
final class OpcionesCifradasIntegrationTest extends TestCase {

	/**
	 * Filtro de llave usado en la prueba.
	 *
	 * @var callable|null
	 */
	private $llave = null;

	/**
	 * Prepara el caso; sin WordPress real se salta con motivo.
	 */
	protected function setUp(): void {
		if ( ! function_exists( 'dbDelta' ) ) {
			$this->markTestSkipped( 'WordPress real no cargado · motivo y seguimiento: convoca-health-check#20.' );
		}

		require_once dirname( __DIR__, 2 ) . '/includes/Cifrado.php';
		require_once dirname( __DIR__, 2 ) . '/includes/Opciones_Cifradas.php';

		$this->llave = static fn(): string => base64_encode( str_repeat( 'k', 32 ) );
		add_filter( 'convoca_cifrado_clave', $this->llave );
	}

	/**
	 * Limpia los filtros de la prueba.
	 */
	protected function tearDown(): void {
		if ( $this->llave ) {
			remove_filter( 'convoca_cifrado_clave', $this->llave );
		}
		foreach ( array( 'convoca_gateway_settings', 'convoca_members_settings' ) as $opcion ) {
			remove_filter( 'option_' . $opcion, array( Opciones_Cifradas::class, 'leer' ) );
			remove_filter( 'pre_update_option_' . $opcion, array( Opciones_Cifradas::class, 'escribir' ) );
		}
		delete_option( 'convoca_gateway_settings' );
	}

	/**
	 * Con el `update_option()` de WordPress, guardar otro campo sin llave conserva el IBAN cifrado.
	 */
	public function test_update_option_real_conserva_el_iban_sin_llave(): void {
		$cifrado = Cifrado::cifrar( 'ES91 2100 0418 4502 0005 1332' );
		update_option(
			'convoca_gateway_settings',
			array(
				'iban'          => $cifrado,
				'merchant_code' => '111',
			)
		);

		Opciones_Cifradas::init();
		remove_filter( 'convoca_cifrado_clave', $this->llave );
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

			$guardado = get_option( 'convoca_gateway_settings' );
			$this->assertSame( '222', $guardado['merchant_code'] );
			$crudo = Opciones_Cifradas::crudo( 'convoca_gateway_settings' );
			$this->assertSame( $cifrado, $crudo['iban'], 'el IBAN cifrado sigue en la base' );
		} finally {
			remove_filter( 'convoca_cifrado_clave', $sin_llave );
			add_filter( 'convoca_cifrado_clave', $this->llave );
		}
	}
}
