<?php

/**
 * Las migraciones no las dispara cualquiera.
 *
 * `admin_init` se dispara también en `admin-ajax.php`, y ahí hay peticiones sin sesión: un visitante
 * anónimo podía hacer que el sitio ejecutara DDL y tomara el cerrojo de una hora (core#133).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Upgrade_Manager;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Utils.php';
require_once dirname( __DIR__, 2 ) . '/includes/Logger.php';
require_once dirname( __DIR__, 2 ) . '/includes/Upgrade_Manager.php';
require_once dirname( __DIR__, 2 ) . '/includes/Migration_History.php';

/**
 * Gestor que anota si llegó a ejecutar.
 */
final class Gestor_Vigilado extends Upgrade_Manager {

	/**
	 * Si se ejecutaron las migraciones.
	 *
	 * @var bool
	 */
	public bool $ejecuto = false;

	/**
	 * Versión del código.
	 *
	 * @return string
	 */
	protected function get_db_version(): string {
		return '9.9.9';
	}

	/**
	 * Opción de versión.
	 *
	 * @return string
	 */
	protected function get_option_name(): string {
		return 'vigilado_db_version';
	}

	/**
	 * Prefijo.
	 *
	 * @return string
	 */
	protected function get_transient_prefix(): string {
		return 'vigilado';
	}

	/**
	 * Sin migraciones: basta con saber si el método siguió adelante.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_upgrade_callbacks(): array {
		return array();
	}

	/**
	 * Se ejecuta al final de `maybe_upgrade()` si llegó hasta ahí.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return void
	 */
	protected function run_upgrades( string $from, string $to ): void {
		$this->ejecuto = true;
	}
}

/**
 * La puerta de entrada.
 */
final class MigracionesNoAnonimasTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_stores'] = array();
		$GLOBALS['_test_caps'] = array();
	}

	/**
	 * Limpieza.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores'] = array();

		parent::tearDown();
	}

	/**
	 * En AJAX sin permisos, no se ejecuta nada.
	 */
	public function test_en_ajax_sin_permisos_no_ejecuta(): void {
		$GLOBALS['_wp_stores']['doing_ajax']     = true;
		$GLOBALS['_test_caps']['manage_options'] = false;

		$gestor = new Gestor_Vigilado();
		$gestor->maybe_upgrade();

		$this->assertFalse( $gestor->ejecuto, 'un anónimo no puede disparar DDL' );
	}

	/**
	 * En AJAX con permisos (un administrador autenticado), sí.
	 */
	public function test_en_ajax_con_permisos_si_ejecuta(): void {
		$GLOBALS['_wp_stores']['doing_ajax']     = true;
		$GLOBALS['_test_caps']['manage_options'] = true;

		$gestor = new Gestor_Vigilado();
		$gestor->maybe_upgrade();

		$this->assertTrue( $gestor->ejecuto );
	}

	/**
	 * Fuera de AJAX (una carga normal del panel) se ejecuta como siempre.
	 */
	public function test_fuera_de_ajax_ejecuta(): void {
		$GLOBALS['_wp_stores']['doing_ajax'] = false;

		$gestor = new Gestor_Vigilado();
		$gestor->maybe_upgrade();

		$this->assertTrue( $gestor->ejecuto );
	}

	/**
	 * Y hay un comando para lanzarlas sin entrar al panel.
	 */
	public function test_existe_el_comando_de_migraciones(): void {
		$fichero = dirname( __DIR__, 2 ) . '/includes/CLI_Migraciones.php';
		$this->assertFileExists( $fichero );

		$texto = (string) file_get_contents( $fichero );
		$this->assertStringContainsString( 'convoca_common_db_version', $texto );
		$this->assertStringContainsString( 'force_version_check', $texto, 'en consola se fuerza, no se espera a la caché' );

		$arranque = (string) file_get_contents( dirname( __DIR__, 2 ) . '/convoca-core.php' );
		$this->assertStringContainsString( "'convoca-core migrar'", $arranque, 'y está registrado' );
	}
}
