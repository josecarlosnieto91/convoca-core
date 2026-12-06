<?php

/**
 * La migración de esquema 1.2.0 se ejecuta de verdad.
 *
 * `Common_Upgrade_Manager` declaraba un paso `2.3.28` mientras `CONVOCA_COMMON_DB_VERSION` era
 * `1.1.0`. `run_upgrades()` exige `$version <= $to`, y `2.3.28 <= 1.1.0` es falso: la limpieza de
 * tablas del prefijo viejo no se ejecutaba **nunca** y se daba por hecha (core#121).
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
 * Gestor mínimo: la versión que guarda y la que tiene.
 */
final class Gestor_De_Esquema extends Upgrade_Manager {

	/**
	 * Versión de esquema actual.
	 *
	 * @var string
	 */
	public string $actual = '1.2.0';

	/**
	 * Callbacks por versión.
	 *
	 * @var array<string, callable>
	 */
	public array $callbacks = array();

	/**
	 * Versión de esquema.
	 *
	 * @return string
	 */
	protected function get_db_version(): string {
		return $this->actual;
	}

	/**
	 * Nombre de la opción.
	 *
	 * @return string
	 */
	protected function get_option_name(): string {
		return 'prueba_db_version';
	}

	/**
	 * Prefijo de los transitorios.
	 *
	 * @return string
	 */
	protected function get_transient_prefix(): string {
		return 'prueba';
	}

	/**
	 * Callbacks.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_upgrade_callbacks(): array {
		return $this->callbacks;
	}
}

/**
 * Los pasos se comparan contra la versión de **esquema**.
 */
final class MigracionDeEsquemaTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', __DIR__ );
		}

		$GLOBALS['_convoca_test_options']     = array();
		$GLOBALS['_convoca_test_transients']  = array();
	}

	/**
	 * Ejecuta las migraciones desde una versión guardada.
	 *
	 * @param string             $desde    Versión guardada.
	 * @param string             $hasta    Versión actual.
	 * @param array<string, callable> $pasos Pasos.
	 * @return array<int, string> Versiones ejecutadas, en orden.
	 */
	private function migrar( string $desde, string $hasta, array $pasos ): array {
		$ejecutadas = array();

		$envueltos = array();

		foreach ( $pasos as $version => $nombre ) {
			$envueltos[ $version ] = static function () use ( $nombre, &$ejecutadas ): void {
				$ejecutadas[] = $nombre;
			};
		}

		$gestor          = new Gestor_De_Esquema();
		$gestor->actual  = $hasta;
		$gestor->callbacks = $envueltos;

		$GLOBALS['_convoca_test_options']['prueba_db_version'] = $desde;

		$metodo = new \ReflectionMethod( $gestor, 'run_upgrades' );
		$metodo->invoke( $gestor, $desde, $hasta );

		return $ejecutadas;
	}

	/**
	 * Con la numeración de esquema, la migración corre.
	 */
	public function test_con_numeracion_de_esquema_la_migracion_corre(): void {
		$ejecutadas = $this->migrar(
			'1.1.0',
			'1.2.0',
			array( '1.2.0' => 'limpieza_prefijo' )
		);

		$this->assertSame( array( 'limpieza_prefijo' ), $ejecutadas, 'la limpieza tiene que ejecutarse' );
	}

	/**
	 * Y la forma anterior **no** corría: es la regresión que se está arreglando.
	 */
	public function test_la_numeracion_de_plugin_no_corria(): void {
		$ejecutadas = $this->migrar(
			'1.1.0',
			'1.1.0',
			array( '2.3.28' => 'limpieza_prefijo' )
		);

		$this->assertSame( array(), $ejecutadas, '2.3.28 <= 1.1.0 es falso, así que nunca se ejecutaba' );
	}

	/**
	 * Una migración futura no se adelanta.
	 */
	public function test_una_version_posterior_no_se_ejecuta(): void {
		$ejecutadas = $this->migrar(
			'1.2.0',
			'1.2.0',
			array( '1.3.0' => 'futura' )
		);

		$this->assertSame( array(), $ejecutadas );
	}

	/**
	 * Los pasos pendientes se ejecutan en orden de versión, no en el del array.
	 */
	public function test_se_ejecutan_en_orden_de_version(): void {
		$ejecutadas = $this->migrar(
			'1.0.0',
			'1.2.0',
			array(
				'1.2.0' => 'segunda',
				'1.1.0' => 'primera',
			)
		);

		$this->assertSame( array( 'primera', 'segunda' ), $ejecutadas );
	}
}
