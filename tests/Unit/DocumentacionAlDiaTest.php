<?php
/**
 * Documentación al día frente al código: requisitos, despacho de webhooks, docblock y changelog.
 *
 * Por qué existe: el README prometía PHP 8.1 (la cabecera exige 8.2) y describía los webhooks como
 * bloqueantes con 15 s cuando el despacho es asíncrono y con 5 s; el docblock de `Cifrado::cifrar()`
 * decía que devolvía el valor sin llave cuando lanza excepción; y `CHANGELOG.md` tenía la sección
 * 2.6.3 duplicada (issue #160).
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * README, docblocks y CHANGELOG describen lo que hace el plugin.
 */
class DocumentacionAlDiaTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	private function leer( string $relativo ): string {
		return (string) file_get_contents( $this->raiz() . '/' . $relativo );
	}

	/**
	 * El README declara el mismo PHP mínimo que la cabecera.
	 */
	public function test_el_readme_declara_el_php_minimo_de_la_cabecera(): void {
		$arranque = $this->leer( 'convoca-core.php' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Requires PHP:\s*([0-9]+\.[0-9]+)/m', $arranque, $m ) );
		$minimo = $m[1];

		$readme = $this->leer( 'README.md' );
		$this->assertStringNotContainsString( 'PHP 8.1', $readme, 'el README no puede pedir menos de lo que exige la cabecera' );
		$this->assertStringContainsString( 'PHP ' . $minimo . '+', $readme );
	}

	/**
	 * La sección de webhooks describe el despacho real: asíncrono, `wp_safe_remote_post` con 5 s de
	 * timeout, y la cola de correo / pantalla de desinstalación existen.
	 */
	public function test_el_readme_describe_el_despacho_real_de_webhooks(): void {
		$readme = $this->leer( 'README.md' );

		$this->assertStringNotContainsString( 'Blocking mode, 15s timeout', $readme, 'el modo bloqueante de 15 s ya no existe' );
		$this->assertStringContainsString( 'wp_safe_remote_post', $readme );
		$this->assertStringContainsString( '5s timeout', $readme );
		$this->assertStringContainsStringIgnoringCase( 'asynchronous', $readme );
	}

	/**
	 * El docblock de `Cifrado::cifrar()` no promete lo que el código no hace: sin llave lanza excepción.
	 */
	public function test_el_docblock_de_cifrar_dice_que_lanza_sin_llave(): void {
		$cifrado = $this->leer( 'includes/Cifrado.php' );
		$this->assertSame( 1, preg_match( '/\/\*\*(.*?)\*\/\s*public static function cifrar\b/s', $cifrado, $m ) );
		$docblock = $m[1];

		$this->assertStringNotContainsString( 'devuelve el valor original', $docblock );
		$this->assertStringContainsString( 'RuntimeException', $docblock, 'el docblock avisa de la excepción' );
	}

	/**
	 * La sección 2.6.3 del changelog está una sola vez y el README no se queda en el histórico de 2.1.1.
	 */
	public function test_el_changelog_no_tiene_secciones_duplicadas_y_el_readme_no_se_queda_viejo(): void {
		$changelog = $this->leer( 'CHANGELOG.md' );
		$this->assertSame( 1, substr_count( $changelog, '## [2.6.3]' ), '2.6.3 aparece dos veces en CHANGELOG.md' );

		$readme = $this->leer( 'README.md' );
		$this->assertStringNotContainsString( '### 2.1.1', $readme, 'el changelog del README no puede quedarse en 2.1.1' );
		$this->assertStringContainsString( 'CHANGELOG.md', $readme, 'el histórico completo vive en CHANGELOG.md' );
	}
}
