<?php
/**
 * Métricas del endpoint REST: una sola implementación, sin funciones huérfanas (issue #161).
 *
 * Por qué existe: `convoca-core.php` tenía dos funciones de métricas que nadie llamaba
 * (`assoc_build_metrics()` y `convoca_rest_metrics()` con caché por transient) mientras la ruta
 * registrada construía el mismo array inline. Dos verdades para lo mismo.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/convoca-core.php';

/**
 * `/convoca/v1/admin/metrics` sale de una única función.
 */
class MetricasRestTest extends TestCase {

	/**
	 * La ruta registrada devuelve el array de métricas desde la función única.
	 */
	public function test_la_ruta_de_metricas_usa_la_funcion_unica(): void {
		$GLOBALS['_wp_routes'] = array();

		foreach ( (array) ( $GLOBALS['_wp_hooks']['rest_api_init'] ?? array() ) as $cb ) {
			if ( is_callable( $cb ) ) {
				$cb();
			}
		}

		$ruta = null;
		foreach ( (array) $GLOBALS['_wp_routes'] as $registrada ) {
			if ( 'convoca/v1' === $registrada['namespace'] && '/admin/metrics' === $registrada['route'] ) {
				$ruta = $registrada;
				break;
			}
		}
		$this->assertNotNull( $ruta, 'la ruta de métricas está registrada' );

		$callback = $ruta['args']['callback'];
		$respuesta = $callback();

		$this->assertInstanceOf( \WP_REST_Response::class, $respuesta );
		$datos = $respuesta->get_data();
		$this->assertArrayHasKey( 'timestamp', $datos );
		$this->assertArrayHasKey( 'php_version', $datos );
		$this->assertArrayHasKey( 'wp_version', $datos );
		$this->assertSame( PHP_VERSION, $datos['php_version'] );
	}

	/**
	 * No quedan funciones de métricas sin uso: el nombre antiguo ya no existe y la única función
	 * del endpoint se define una vez y se llama desde la ruta.
	 */
	public function test_no_quedan_funciones_de_metricas_huerfanas(): void {
		$this->assertFalse( function_exists( 'Convoca\\Core\\assoc_build_metrics' ), 'assoc_build_metrics() era código muerto' );
		$this->assertTrue( function_exists( 'Convoca\\Core\\convoca_rest_metrics' ), 'queda una única función de métricas' );

		$arranque = (string) file_get_contents( dirname( __DIR__, 2 ) . '/convoca-core.php' );
		$this->assertStringNotContainsString( 'assoc_build_metrics', $arranque );
		$this->assertStringContainsString( "'callback'            => 'Convoca\\\\Core\\\\convoca_rest_metrics'", $arranque, 'la ruta usa la función, no una closure duplicada' );
	}
}
