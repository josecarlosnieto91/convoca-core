<?php
/**
 * Contrato de desinstalación: toda capacidad propia del vocabulario tiene que retirarse de los roles.
 *
 * Por qué existe: `Capabilities::get_all()` tiene diez capacidades sin prefijo `convoca_` (cinco de
 * ellas de otros módulos, con nombres antiguos). `uninstall.php` solo retiraba tres a mano y el resto
 * se quedaba en `administrator` tras desinstalar (issue #156). La lista se contrasta con el
 * vocabulario para que no vuelva a quedarse vieja.
 *
 * Las ocho primitivas del blog (`edit_posts`, `publish_posts`…) están en el vocabulario pero son de
 * WordPress: no se retiran de ningún rol.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Capabilities.php';

/**
 * Capacidades sin prefijo que la desinstalación retira.
 */
class CapacidadesSeRetiranAlDesinstalarTest extends TestCase {

	/** Primitivas de entradas del blog: de WordPress, no se retiran. */
	private const PRIMITIVAS_DEL_BLOG = array(
		'edit_posts',
		'edit_others_posts',
		'edit_published_posts',
		'publish_posts',
		'delete_posts',
		'delete_others_posts',
		'delete_published_posts',
		'read_private_posts',
	);

	private function desinstalador(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
	}

	/**
	 * Lista `$convoca_sin_prefijo` del desinstalador, leída del código.
	 *
	 * @return array<int,string>
	 */
	private function sin_prefijo_en_desinstalador(): array {
		$desinstalador = $this->desinstalador();
		$this->assertSame(
			1,
			preg_match( '/\$convoca_sin_prefijo\s*=\s*array\s*\((.*?)\)\s*;/s', $desinstalador, $bloque ),
			'el desinstalador declara $convoca_sin_prefijo'
		);
		preg_match_all( "/'([a-z0-9_]+)'/i", $bloque[1], $m );

		return $m[1];
	}

	/**
	 * Las capacidades del vocabulario que no empiezan por `convoca_` y no son primitivas del blog.
	 *
	 * @return array<int,string>
	 */
	private function sin_prefijo_del_vocabulario(): array {
		$esperadas = array();
		foreach ( array_keys( \Convoca\Core\Capabilities::get_all() ) as $cap ) {
			if ( 0 === strpos( $cap, 'convoca_' ) || in_array( $cap, self::PRIMITIVAS_DEL_BLOG, true ) ) {
				continue;
			}
			$esperadas[] = $cap;
		}
		sort( $esperadas );

		return $esperadas;
	}

	/**
	 * Toda capacidad del vocabulario sin prefijo se retira al desinstalar (issue #156).
	 */
	public function test_retira_todas_las_capacidades_sin_prefijo_del_vocabulario(): void {
		$en_desinstalador = $this->sin_prefijo_en_desinstalador();
		sort( $en_desinstalador );

		$this->assertSame(
			$this->sin_prefijo_del_vocabulario(),
			$en_desinstalador,
			'Estas capacidades del vocabulario no llevan prefijo `convoca_` y el desinstalador no las retira'
		);
	}

	/**
	 * Y las primitivas del blog se quedan: quitarlas dejaría al administrador sin editar entradas.
	 */
	public function test_no_retira_las_primitivas_del_blog(): void {
		$en_desinstalador = $this->sin_prefijo_en_desinstalador();

		foreach ( self::PRIMITIVAS_DEL_BLOG as $cap ) {
			$this->assertNotContains( $cap, $en_desinstalador, "no se retira la primitiva de WordPress «{$cap}»" );
		}
	}
}
