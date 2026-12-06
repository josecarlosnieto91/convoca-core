<?php

/**
 * Webhooks y orden del listado.
 *
 * - La firma del webhook no llevaba marca de tiempo: un `payment.completed` capturado se podía reenviar
 *   con una firma **válida** (core#123).
 * - Y la entrega usaba `wp_remote_post`, que acepta destinos internos.
 * - El `orderby` del listado de registros se validaba por su forma, no contra las columnas reales
 *   (core#128).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Webhook_Manager;
use PHPUnit\Framework\TestCase;

/**
 * Entrega y orden.
 */
final class WebhooksYOrdenTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_http_posts']  = array();
		$GLOBALS['_wp_stores']      = array();
	}

	/**
	 * Envía un webhook de prueba.
	 *
	 * @param string $url    Destino.
	 * @param string $secreto Secreto.
	 * @return void
	 */
	private function enviar( string $url, string $secreto ): void {
		$webhook = array(
			'id'     => 'wh-1',
			'url'    => $url,
			'events' => array( 'payment.completed' ),
			'secret' => $secreto,
			'active' => true,
		);

		$gestor = new Webhook_Manager();
		$metodo = new \ReflectionMethod( Webhook_Manager::class, 'deliver' );

		$metodo->invoke(
			$gestor,
			$webhook,
			array(
				'event' => 'payment.completed',
				'data'  => array( 'id' => 7 ),
			)
		);
	}

	// ── #123 ───────────────────────────────────────────────────────────────────────────

	/**
	 * La entrega va por la variante segura, no por `wp_remote_post`.
	 */
	public function test_la_entrega_usa_la_variante_segura(): void {
		$this->enviar( 'https://destino.example.test/hook', 'secreto-de-prueba' );

		$this->assertNotEmpty( $GLOBALS['_wp_http_posts'], 'tiene que haber intentado entregar' );
		$this->assertArrayHasKey( 'safe', $GLOBALS['_wp_http_posts'][0], 'y por wp_safe_remote_post' );
		$this->assertTrue( $GLOBALS['_wp_http_posts'][0]['safe'] );
	}

	/**
	 * La firma lleva marca y una versión que la incluye.
	 */
	public function test_la_firma_lleva_marca_de_tiempo(): void {
		$this->enviar( 'https://destino.example.test/hook', 'secreto-de-prueba' );

		$cabeceras = $GLOBALS['_wp_http_posts'][0]['args']['headers'];

		$this->assertArrayHasKey( 'X-Convoca-Timestamp', $cabeceras, 'sin marca, un evento viejo vale igual que uno nuevo' );
		$this->assertArrayHasKey( 'X-Convoca-Signature-V1', $cabeceras );
		$this->assertArrayHasKey( 'X-Convoca-Signature', $cabeceras, 'y la de antes se mantiene para quien ya integra' );

		// La V1 firma `marca.cuerpo`: se recalcula y se compara.
		$cuerpo    = (string) $GLOBALS['_wp_http_posts'][0]['args']['body'];
		$marca     = (string) $cabeceras['X-Convoca-Timestamp'];
		$esperada  = hash_hmac( 'sha256', $marca . '.' . $cuerpo, 'secreto-de-prueba' );

		$this->assertSame( $esperada, $cabeceras['X-Convoca-Signature-V1'] );
	}

	/**
	 * Sin secreto no hay firma, y no se inventa una vacía.
	 */
	public function test_sin_secreto_no_hay_firma(): void {
		$this->enviar( 'https://destino.example.test/hook', '' );

		$cabeceras = $GLOBALS['_wp_http_posts'][0]['args']['headers'];

		$this->assertArrayNotHasKey( 'X-Convoca-Signature', $cabeceras );
		$this->assertArrayNotHasKey( 'X-Convoca-Signature-V1', $cabeceras );
	}

	// ── #128 ───────────────────────────────────────────────────────────────────────────

	/**
	 * El orden se valida contra las columnas ordenables, no contra la forma del texto.
	 */
	public function test_el_orden_se_valida_contra_las_columnas(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Admin_Logs_List.php' );

		$this->assertStringContainsString( 'get_sortable_columns()', $fuente, 'la lista sale de la propia tabla' );
		$this->assertStringContainsString( "array( 'ASC', 'DESC' )", $fuente, 'y la dirección es una de dos' );
		$this->assertStringNotContainsString(
			"sanitize_sql_orderby( (string) \$_GET['orderby'] )",
			$fuente,
			'ya no se acepta cualquier nombre con forma de columna'
		);
	}
}
