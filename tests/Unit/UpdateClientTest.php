<?php
/**
 * Pruebas del cliente del actualizador propio de Convoca (`Update_Client`).
 *
 * Respuestas reales del módulo con respuestas HTTP simuladas en la cola del arnés
 * (`_wp_stores['http_response_queue']`): oferta, al día, licencia inválida, gratuito, temas,
 * caché, cortacircuitos, canal, renovación de firma caducada y convivencia con wp.org.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Update_Client;
use PHPUnit\Framework\TestCase;

/**
 * Actualizador propio: plugins y temas.
 */
class UpdateClientTest extends TestCase {

	/** URLs de descarga firmadas simuladas. */
	private const PAQUETE_CORE = 'https://getconvoca.app/api/download.php?file=convoca-core-2.6.8.zip&site_url=https%3A%2F%2Fexample.com&expires=9999999999&sig=firma-gratuita';

	private const PAQUETE_ENROLL = 'https://getconvoca.app/api/download.php?file=convoca-enroll-2.18.48.zip&site_url=https%3A%2F%2Fexample.com&expires=9999999999&license_id=7&sig=firma-pro';

	private const PAQUETE_THEME = 'https://getconvoca.app/api/download.php?file=convoca-theme-2.9.66.zip&site_url=https%3A%2F%2Fexample.com&expires=9999999999&license_id=9&sig=firma-theme';

	private const PAQUETE_BRAND = 'https://getconvoca.app/api/download.php?file=convoca-brand-1.5.0.zip&site_url=https%3A%2F%2Fexample.com&expires=9999999999&sig=firma-brand';

	public static function setUpBeforeClass(): void {
		Update_Client::init();
	}

	protected function tearDown(): void {
		remove_filter( 'convoca_update_channel', '__return_false' );
		remove_filter( 'convoca_update_api_url', '__return_false' );
	}

	/* ── Utilidades ──────────────────────────────────────────────────────── */

	private function encolar( ...$respuestas ): void {
		$GLOBALS['_wp_stores']['http_response_queue'] = $respuestas;
	}

	/**
	 * @param int          $codigo    HTTP.
	 * @param mixed        $cuerpo    Array (se codifica) o texto crudo.
	 * @param array<mixed> $cabeceras Cabeceras.
	 * @return array<string, mixed>
	 */
	private function http( int $codigo, $cuerpo, array $cabeceras = array() ): array {
		return array(
			'response' => array( 'code' => $codigo ),
			'headers'  => $cabeceras,
			'body'     => is_string( $cuerpo ) ? $cuerpo : (string) wp_json_encode( $cuerpo ),
		);
	}

	private function poner_licencia( string $key, string $status = 'active' ): void {
		$GLOBALS['_wp_stores']['options']['convoca_license'] = array(
			'key'      => $key,
			'status'   => $status,
			'type'     => 'unlimited',
			'features' => array(),
			'expires'  => '',
			'email'    => '',
		);
	}

	private function poner_plugin( string $slug, string $version ): void {
		$GLOBALS['_wp_stores']['plugins'] = array(
			$slug . '/' . $slug . '.php' => array(
				'Name'    => $slug,
				'Version' => $version,
			),
		);
	}

	private function respuesta_core( string $package = self::PAQUETE_CORE ): array {
		return array(
			'slug'           => 'convoca-core',
			'plugin'         => 'convoca-core/convoca-core.php',
			'new_version'    => '2.6.8',
			'url'            => 'https://getconvoca.app/',
			'package'        => $package,
			'tested'         => '6.9',
			'requires'       => '6.0',
			'requires_php'   => '8.0',
			'icons'          => array(
				'1x' => 'https://getconvoca.app/i1.png',
				'2x' => 'https://getconvoca.app/i2.png',
			),
			'banners'        => array(
				'low'  => 'https://getconvoca.app/b1.png',
				'high' => 'https://getconvoca.app/b2.png',
			),
			'sections'       => array(
				'description' => 'convoca-core — Plugin del ecosistema Convoca.',
				'changelog'   => 'v2.6.8',
			),
			'upgrade_notice' => 'Nueva versión 2.6.8 disponible.',
		);
	}

	private function respuesta_enroll( string $package = self::PAQUETE_ENROLL ): array {
		return array(
			'slug'           => 'convoca-enroll',
			'plugin'         => 'convoca-enroll/convoca-enroll.php',
			'new_version'    => '2.18.48',
			'url'            => 'https://getconvoca.app/',
			'package'        => $package,
			'tested'         => '6.9',
			'requires'       => '6.0',
			'requires_php'   => '8.0',
			'sections'       => array(
				'description' => 'convoca-enroll — Plugin del ecosistema Convoca.',
				'changelog'   => 'v2.18.48',
			),
			'upgrade_notice' => 'Nueva versión 2.18.48 disponible.',
		);
	}

	private function respuesta_tema( string $slug, string $stylesheet, string $version, string $package ): array {
		return array(
			'slug'           => $slug,
			'type'           => 'theme',
			'theme'          => $stylesheet,
			'new_version'    => $version,
			'url'            => 'https://getconvoca.app/',
			'package'        => $package,
			'tested'         => '6.9',
			'requires'       => '6.0',
			'requires_php'   => '8.0',
			'sections'       => array(
				'description' => $slug . ' — Tema del ecosistema Convoca.',
				'changelog'   => 'v' . $version,
			),
			'upgrade_notice' => 'Nueva versión ' . $version . ' disponible.',
		);
	}

	/**
	 * @param array<string, mixed> $extra Campos extra de `data`.
	 * @return array<string, mixed>
	 */
	private function info_core( array $extra = array() ): array {
		return array(
			'success' => true,
			'message' => 'OK',
			'data'    => array_merge(
				array(
					'name'             => 'convoca-core',
					'slug'             => 'convoca-core',
					'version'          => '2.6.8',
					'author'           => 'Convoca',
					'sections'         => array(
						'description' => 'Descripción de getconvoca.app',
						'changelog'   => 'v2.6.8 — cambios',
					),
					'download_link'    => self::PAQUETE_CORE,
					'requires_license' => false,
					'requires'         => '6.0',
					'tested'           => '6.9',
					'requires_php'     => '8.0',
				),
				$extra
			),
		);
	}

	/**
	 * @param string $slug Slug a buscar en las claves del almacén de transients.
	 * @return string|null Valor serializado de la caché de `check` del slug.
	 */
	private function cache_check( string $slug ): ?string {
		$mapa = get_transient( 'convoca_upd_mapa' );

		if ( ! is_array( $mapa ) || ! isset( $mapa[ $slug ] ) || ! is_array( $mapa[ $slug ] ) ) {
			return null;
		}

		foreach ( $mapa[ $slug ] as $clave ) {
			if ( is_string( $clave ) && 0 === strpos( $clave, 'convoca_upd_' ) && 0 !== strpos( $clave, 'convoca_upd_info_' ) ) {
				$valor = get_transient( $clave );
				if ( false !== $valor ) {
					return (string) wp_json_encode( $valor );
				}
			}
		}

		return null;
	}

	/* ── Carga y ganchos ─────────────────────────────────────────────────── */

	public function test_init_registra_ganchos_y_no_hace_http(): void {
		$GLOBALS['_wp_http_posts'] = array();

		Update_Client::init();

		$this->assertNotFalse( has_filter( 'pre_set_site_transient_update_plugins', array( Update_Client::class, 'pre_set_update_plugins' ) ) );
		$this->assertNotFalse( has_filter( 'pre_set_site_transient_update_themes', array( Update_Client::class, 'pre_set_update_themes' ) ) );
		$this->assertNotFalse( has_filter( 'plugins_api', array( Update_Client::class, 'plugins_api' ) ) );
		$this->assertNotFalse( has_filter( 'themes_api', array( Update_Client::class, 'themes_api' ) ) );
		$this->assertNotFalse( has_filter( 'upgrader_package_options', array( Update_Client::class, 'refresh_package' ) ) );
		$this->assertNotFalse( has_action( 'upgrader_process_complete', array( Update_Client::class, 'after_upgrade' ) ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( Update_Client::class, 'render_notices' ) ) );

		// D4: no se fuerza la auto-actualización.
		$this->assertFalse( has_filter( 'auto_update_plugin', array( Update_Client::class, 'auto_update_plugin' ) ) );
		$this->assertFalse( has_filter( 'auto_update_theme', array( Update_Client::class, 'auto_update_theme' ) ) );
		$this->assertSame( array(), $GLOBALS['_wp_http_posts'] ?? array(), 'init() no puede hacer ninguna petición HTTP' );
	}

	/* ── Plugins: gratuito con oferta ────────────────────────────────────── */

	public function test_gratuito_ofrece_actualizacion_con_todos_los_campos(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		$transient = new \stdClass();
		$salida    = Update_Client::pre_set_update_plugins( $transient );
		$clave     = 'convoca-core/convoca-core.php';

		$this->assertArrayHasKey( $clave, $salida->response );
		$item = $salida->response[ $clave ];
		$this->assertIsObject( $item );
		$this->assertSame( 'convoca-core', $item->slug );
		$this->assertSame( $clave, $item->plugin );
		$this->assertSame( '2.6.8', $item->new_version );
		$this->assertSame( 'https://getconvoca.app/', $item->url );
		$this->assertSame( self::PAQUETE_CORE, $item->package );
		$this->assertSame( '6.9', $item->tested );
		$this->assertSame( '6.0', $item->requires );
		$this->assertSame( '8.0', $item->requires_php );
		$this->assertSame( array( '1x' => 'https://getconvoca.app/i1.png', '2x' => 'https://getconvoca.app/i2.png' ), $item->icons );
		$this->assertSame( array( 'low' => 'https://getconvoca.app/b1.png', 'high' => 'https://getconvoca.app/b2.png' ), $item->banners );
		$this->assertSame( 'convoca-core — Plugin del ecosistema Convoca.', $item->sections['description'] );
		$this->assertSame( 'v2.6.8', $item->sections['changelog'] );
		$this->assertSame( 'Nueva versión 2.6.8 disponible.', $item->upgrade_notice );

		// Campos que NO se añaden (D4 y contrato): ni autoupdate ni translations ni id.
		$this->assertObjectNotHasProperty( 'autoupdate', $item );
		$this->assertObjectNotHasProperty( 'disable_autoupdate', $item );
		$this->assertObjectNotHasProperty( 'translations', $item );
		$this->assertObjectNotHasProperty( 'id', $item );

		// Petición: POST JSON a update.php, wp_format booleano, sin licencia para un gratuito.
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );
		$peticion = $GLOBALS['_wp_http_posts'][0];
		$this->assertSame( 'https://getconvoca.app/api/update.php', $peticion['url'] );
		$this->assertStringContainsString( 'Convoca-Core/', (string) $peticion['args']['headers']['User-Agent'] );
		$this->assertSame( 'application/json', $peticion['args']['headers']['Content-Type'] );
		$cuerpo = json_decode( (string) $peticion['args']['body'], true );
		$this->assertSame( 'check', $cuerpo['action'] );
		$this->assertSame( 'convoca-core', $cuerpo['plugin_slug'] );
		$this->assertSame( '2.6.7', $cuerpo['current_version'] );
		$this->assertSame( 'stable', $cuerpo['channel'] );
		$this->assertTrue( $cuerpo['wp_format'], 'wp_format tiene que ser booleano JSON true' );
		$this->assertArrayNotHasKey( 'license_key', $cuerpo );
		$this->assertArrayNotHasKey( 'site_url', $cuerpo );
	}

	public function test_segunda_pasada_dentro_de_la_hora_usa_la_cache_sin_http(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );

		$segunda = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertCount( 1, $GLOBALS['_wp_http_posts'], 'la caché de 1 h evita una segunda petición' );
		$this->assertArrayHasKey( 'convoca-core/convoca-core.php', $segunda->response );
		$this->assertSame( '2.6.8', $segunda->response['convoca-core/convoca-core.php']->new_version );
	}

	public function test_sin_oferta_marca_no_update_y_no_toca_response(): void {
		$this->poner_plugin( 'convoca-core', '2.6.8' );
		$this->encolar( $this->http( 200, 'false' ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertSame( array(), $salida->response );
		$this->assertArrayHasKey( 'convoca-core/convoca-core.php', $salida->no_update );
		$this->assertSame( '2.6.8', $salida->no_update['convoca-core/convoca-core.php']->new_version );
		$this->assertFalse( get_transient( 'convoca_upd_avisos' ), 'al día no genera avisos' );
	}

	public function test_envoltura_de_al_dia_tambien_es_uptodate(): void {
		$this->poner_plugin( 'convoca-core', '2.6.8' );
		$this->encolar( $this->http( 200, array( 'success' => true, 'message' => 'Al día', 'data' => null ) ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertSame( array(), $salida->response );
		$this->assertArrayHasKey( 'convoca-core/convoca-core.php', $salida->no_update );
	}

	public function test_version_igual_o_menor_no_se_ofrece(): void {
		$this->poner_plugin( 'convoca-core', '2.6.8' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertSame( array(), $salida->response );
	}

	public function test_con_producto_gratuito_se_ofrece_aunque_haya_licencia_guardada(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertArrayHasKey( 'convoca-core/convoca-core.php', $salida->response );
		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertArrayNotHasKey( 'license_key', $cuerpo, 'a los gratuitos no se les manda la licencia' );
		$this->assertArrayNotHasKey( 'site_url', $cuerpo );
	}

	/* ── Plugins PRO: licencia ───────────────────────────────────────────── */

	public function test_pro_con_licencia_manda_clave_y_sitio_en_el_cuerpo_y_ofrece(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$this->poner_plugin( 'convoca-enroll', '2.18.47' );
		$this->encolar( $this->http( 200, $this->respuesta_enroll() ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );
		$clave  = 'convoca-enroll/convoca-enroll.php';

		$this->assertArrayHasKey( $clave, $salida->response );
		$this->assertSame( '2.18.48', $salida->response[ $clave ]->new_version );

		$peticion = $GLOBALS['_wp_http_posts'][0];
		$this->assertStringNotContainsString( 'CLAVE-PRO-1234', $peticion['url'], 'la clave nunca va en la URL' );
		$cuerpo = json_decode( (string) $peticion['args']['body'], true );
		$this->assertSame( 'CLAVE-PRO-1234', $cuerpo['license_key'] );
		$this->assertSame( 'https://example.com', $cuerpo['site_url'] );

		// La clave no aparece en ningún transient (ni en el nombre ni en el valor).
		foreach ( $GLOBALS['_wp_stores']['transients'] ?? array() as $nombre => $valor ) {
			$this->assertStringNotContainsString( 'CLAVE-PRO-1234', (string) $nombre );
			$this->assertStringNotContainsString( 'CLAVE-PRO-1234', (string) wp_json_encode( $valor ) );
		}
	}

	public function test_pro_sin_licencia_no_se_ofrece_y_avisa(): void {
		$this->poner_plugin( 'convoca-enroll', '2.18.47' );
		$this->encolar(
			$this->http(
				403,
				array(
					'success' => false,
					'code'    => 'license_required',
					'message' => 'Se necesita licencia para este producto.',
				)
			)
		);

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertSame( array(), $salida->response );
		$this->assertArrayNotHasKey( 'convoca-enroll/convoca-enroll.php', $salida->no_update );
		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertArrayNotHasKey( 'license_key', $cuerpo );

		$avisos = get_transient( 'convoca_upd_avisos' );
		$this->assertIsArray( $avisos );
		$this->assertArrayHasKey( 'convoca-enroll|license_required', $avisos );
		$this->assertSame( 'license_required', $avisos['convoca-enroll|license_required']['code'] );

		// Entrada de error cacheada 30 min.
		$cache = json_decode( (string) $this->cache_check( 'convoca-enroll' ), true );
		$this->assertSame( 'error', $cache['status'] );
		$this->assertSame( 'license_required', $cache['code'] );

		// Aviso visible para el administrador, con enlace a la pantalla de licencia.
		$GLOBALS['_test_user_id'] = 1;
		$GLOBALS['_wp_stores']['users'][1]['roles'] = array( 'administrator' );
		ob_start();
		Update_Client::render_notices();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Activa tu licencia para recibir actualizaciones de Convoca Enroll.', $html );
		$this->assertStringContainsString( 'admin.php?page=convoca-license', $html );
		$this->assertStringContainsString( 'notice-warning', $html );

		// No se repite el mismo día.
		ob_start();
		Update_Client::render_notices();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_pro_licencia_revocada_y_caducada_no_ofrecen_y_avisan(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$this->poner_plugin( 'convoca-members', '3.0.0' );
		$this->encolar(
			$this->http( 403, array( 'success' => false, 'code' => 'license_revoked', 'message' => 'Revocada.' ) ),
			$this->http( 410, array( 'success' => false, 'code' => 'license_expired', 'message' => 'Caducada.' ) )
		);

		// Primera pasada: revocada.
		$primera = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $primera->response );
		$avisos = get_transient( 'convoca_upd_avisos' );
		$this->assertArrayHasKey( 'convoca-members|license_revoked', $avisos );

		// Segunda pasada (nueva versión instalada cambia la clave): caducada.
		$this->poner_plugin( 'convoca-members', '3.0.1' );
		$segunda = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $segunda->response );
		$avisos = get_transient( 'convoca_upd_avisos' );
		$this->assertArrayHasKey( 'convoca-members|license_expired', $avisos );
		$this->assertArrayNotHasKey( 'convoca-members|license_revoked', $avisos, 'el código nuevo sustituye al anterior del producto' );
	}

	public function test_respuesta_con_producto_o_paquete_que_no_cuadra_se_descarta(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$malo_host = $this->respuesta_core( 'https://malo.example/api/download.php?file=convoca-core-2.6.8.zip' );
		$otro      = $this->respuesta_core();
		$otro['plugin'] = 'convoca-members/convoca-members.php';
		$this->encolar( $this->http( 200, $malo_host ), $this->http( 200, $otro ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $salida->response );

		// Segunda versión instalada (clave de caché nueva) con el `plugin` que no es.
		$this->poner_plugin( 'convoca-core', '2.6.6' );
		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $salida->response );
	}

	public function test_package_a_releases_o_http_se_descarta(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core( 'https://getconvoca.app/releases/convoca-core-2.6.8.zip' ) ) );

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $salida->response );
	}

	/* ── Canal ───────────────────────────────────────────────────────────── */

	public function test_canal_por_defecto_beta_e_invalido(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->assertSame( 'stable', Update_Client::channel() );

		$GLOBALS['_wp_stores']['options']['convoca_update_channel'] = 'beta';
		$this->assertSame( 'beta', Update_Client::channel() );

		$this->encolar( $this->http( 200, 'false' ) );
		Update_Client::pre_set_update_plugins( new \stdClass() );
		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertSame( 'beta', $cuerpo['channel'] );

		$GLOBALS['_wp_stores']['options']['convoca_update_channel'] = 'canario';
		$this->assertSame( 'stable', Update_Client::channel() );

		$filtro = static function () {
			return 'nightly';
		};
		add_filter( 'convoca_update_channel', $filtro );
		$this->assertSame( 'nightly', Update_Client::channel() );
		remove_filter( 'convoca_update_channel', $filtro );
	}

	public function test_cambiar_canal_cambia_la_clave_de_cache_y_vuelve_a_consultar(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, 'false' ), $this->http( 200, 'false' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );

		$GLOBALS['_wp_stores']['options']['convoca_update_channel'] = 'beta';
		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 2, $GLOBALS['_wp_http_posts'] );
	}

	public function test_url_de_api_derivada_y_filtro_solo_acepta_https(): void {
		$this->assertSame( 'https://getconvoca.app/api/update.php', Update_Client::api_url() );

		$http = static function () {
			return 'http://staging.example/api/update.php';
		};
		add_filter( 'convoca_update_api_url', $http );
		$this->assertSame( 'https://getconvoca.app/api/update.php', Update_Client::api_url(), 'http se rechaza fuera de local' );

		$GLOBALS['_wp_stores']['environment_type'] = 'local';
		$this->assertSame( 'http://staging.example/api/update.php', Update_Client::api_url() );
		unset( $GLOBALS['_wp_stores']['environment_type'] );
		remove_filter( 'convoca_update_api_url', $http );

		$licencia = static function () {
			return 'https://staging.getconvoca.app/api/license.php';
		};
		add_filter( 'convoca_license_api_url', $licencia );
		$this->assertSame( 'https://staging.getconvoca.app/api/update.php', Update_Client::api_url() );
		remove_filter( 'convoca_license_api_url', $licencia );
	}

	/* ── Caché, cortacircuitos y purga ───────────────────────────────────── */

	public function test_cambiar_version_instalada_o_licencia_reconsulta(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, 'false' ), $this->http( 200, 'false' ), $this->http( 200, 'false' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );

		$this->poner_plugin( 'convoca-core', '2.6.8' );
		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 2, $GLOBALS['_wp_http_posts'] );

		// Cambio de licencia: purge_cache (enganchado a update_option_convoca_license) vacía todo.
		$this->poner_licencia( 'OTRA-CLAVE' );
		do_action( 'update_option_convoca_license' );
		$this->assertNull( $this->cache_check( 'convoca-core' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 3, $GLOBALS['_wp_http_posts'] );
	}

	public function test_429_abre_circuito_con_retry_after_y_aborta_el_lote(): void {
		$GLOBALS['_wp_stores']['plugins'] = array(
			'convoca-core/convoca-core.php'   => array( 'Name' => 'convoca-core', 'Version' => '2.6.7' ),
			'convoca-enroll/convoca-enroll.php' => array( 'Name' => 'convoca-enroll', 'Version' => '2.18.47' ),
		);
		$antes = time();
		$this->encolar(
			$this->http(
				429,
				array( 'success' => false, 'code' => 'rate_limited', 'message' => 'Demasiadas peticiones.' ),
				array( 'Retry-After' => '120' )
			)
		);

		$salida = Update_Client::pre_set_update_plugins( new \stdClass() );

		$this->assertSame( array(), $salida->response );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'], 'el primer 429 corta el bucle: no se pide el segundo producto' );
		$circuito = get_transient( 'convoca_upd_circuit' );
		$this->assertIsArray( $circuito );
		$this->assertSame( 'rate_limited', $circuito['code'] );
		$this->assertGreaterThanOrEqual( $antes + 119, $circuito['until'] );
		$this->assertLessThanOrEqual( $antes + 121, $circuito['until'] );

		// Con el cortacircuitos vigente no se hace ninguna petición más (ni check ni info).
		Update_Client::pre_set_update_plugins( new \stdClass() );
		$info = Update_Client::get_info( 'convoca-core' );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );
		$this->assertTrue( is_wp_error( $info ) );
		$this->assertSame( 'convoca_update_info_unavailable', $info->get_error_code() );
	}

	public function test_retry_after_se_acota_entre_60_y_3600(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$antes = time();
		$this->encolar(
			$this->http(
				429,
				array( 'success' => false, 'code' => 'rate_limited' ),
				array( 'Retry-After' => '99999' )
			)
		);

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$circuito = get_transient( 'convoca_upd_circuit' );
		$this->assertLessThanOrEqual( $antes + 3601, $circuito['until'] );
	}

	public function test_fallo_de_red_o_500_abren_circuito_900_y_no_rompen(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$antes = time();

		if ( ! class_exists( '\WP_Error' ) ) {
			$this->markTestSkipped( 'El arnés no tiene WP_Error.' );
		}
		$this->encolar( new \WP_Error( 'http_request_failed', 'timeout' ) );

		$entrada = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $entrada->response );
		$circuito = get_transient( 'convoca_upd_circuit' );
		$this->assertSame( 'network_error', $circuito['code'] );
		$this->assertGreaterThanOrEqual( $antes + 899, $circuito['until'] );

		// 5xx: otro producto, nueva ventana.
		delete_transient( 'convoca_upd_circuit' );
		$this->poner_plugin( 'convoca-core', '2.6.6' );
		$this->encolar( $this->http( 500, array( 'success' => false, 'code' => 'server_error' ) ) );

		$entrada = Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertSame( array(), $entrada->response );
		$circuito = get_transient( 'convoca_upd_circuit' );
		$this->assertSame( 'server_error', $circuito['code'] );
	}

	public function test_upgrader_process_complete_purga_la_cache_del_producto(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ), $this->http( 200, 'false' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertNotNull( $this->cache_check( 'convoca-core' ) );

		Update_Client::after_upgrade( null, array( 'type' => 'plugin', 'plugin' => 'convoca-core/convoca-core.php' ) );
		$this->assertNull( $this->cache_check( 'convoca-core' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 2, $GLOBALS['_wp_http_posts'], 'tras actualizar se vuelve a preguntar' );
	}

	public function test_force_ignora_la_cache(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, 'false' ), $this->http( 200, 'false' ) );

		Update_Client::pre_set_update_plugins( new \stdClass() );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );

		$forzar = static function () {
			return true;
		};
		add_filter( 'convoca_update_force', $forzar );
		Update_Client::pre_set_update_plugins( new \stdClass() );
		remove_filter( 'convoca_update_force', $forzar );

		$this->assertCount( 2, $GLOBALS['_wp_http_posts'] );
	}

	/* ── Ficha de plugin (plugins_api) ───────────────────────────────────── */

	public function test_plugins_api_devuelve_la_ficha_desempaquetada_y_la_cachea(): void {
		$this->encolar( $this->http( 200, $this->info_core() ) );

		$ficha = Update_Client::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'convoca-core' ) );

		$this->assertIsObject( $ficha );
		$this->assertSame( 'convoca-core', $ficha->slug );
		$this->assertSame( '2.6.8', $ficha->version );
		$this->assertSame( 'Descripción de getconvoca.app', $ficha->sections['description'] );
		$this->assertSame( 'v2.6.8 — cambios', $ficha->sections['changelog'] );
		$this->assertSame( self::PAQUETE_CORE, $ficha->download_link );
		$this->assertFalse( $ficha->requires_license );

		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertSame( 'info', $cuerpo['action'] );
		$this->assertSame( 'convoca-core', $cuerpo['plugin_slug'] );
		$this->assertArrayNotHasKey( 'license_key', $cuerpo );

		// Segunda lectura: de caché, sin HTTP.
		$otra = Update_Client::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'convoca-core' ) );
		$this->assertCount( 1, $GLOBALS['_wp_http_posts'] );
		$this->assertSame( '2.6.8', $otra->version );
	}

	public function test_plugins_api_pro_manda_la_licencia_en_el_post(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$this->encolar(
			$this->http(
				200,
				array(
					'success' => true,
					'message' => 'OK',
					'data'    => array(
						'name'             => 'convoca-enroll',
						'slug'             => 'convoca-enroll',
						'version'          => '2.18.48',
						'sections'         => array( 'description' => 'Enroll', 'changelog' => 'v2.18.48' ),
						'download_link'    => self::PAQUETE_ENROLL,
						'requires_license' => true,
					),
				)
			)
		);

		$ficha = Update_Client::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'convoca-enroll' ) );

		$this->assertIsObject( $ficha );
		$this->assertTrue( $ficha->requires_license );
		$peticion = $GLOBALS['_wp_http_posts'][0];
		$this->assertStringNotContainsString( 'CLAVE-PRO-1234', $peticion['url'] );
		$cuerpo = json_decode( (string) $peticion['args']['body'], true );
		$this->assertSame( 'CLAVE-PRO-1234', $cuerpo['license_key'] );
		$this->assertSame( 'https://example.com', $cuerpo['site_url'] );
	}

	public function test_plugins_api_no_intercepta_slugs_ajenos_ni_resultados_previos(): void {
		$ya = (object) array( 'slug' => 'convoca-core', 'version' => '9.9.9' );
		$this->assertSame( $ya, Update_Client::plugins_api( $ya, 'plugin_information', (object) array( 'slug' => 'convoca-core' ) ) );

		$this->assertFalse( Update_Client::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertFalse( Update_Client::plugins_api( false, 'query_plugins', (object) array( 'slug' => 'convoca-core' ) ) );
		$this->assertSame( array(), $GLOBALS['_wp_http_posts'] ?? array() );
	}

	public function test_plugins_api_si_la_api_falla_devuelve_wp_error(): void {
		$this->encolar( $this->http( 404, array( 'success' => false, 'code' => 'unknown_product', 'message' => 'No existe.' ) ) );

		$res = Update_Client::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'convoca-core' ) );

		$this->assertTrue( is_wp_error( $res ) );
		$this->assertSame( 'convoca_update_info_unavailable', $res->get_error_code() );
	}

	/* ── Temas ───────────────────────────────────────────────────────────── */

	public function test_tema_pro_se_ofrece_como_array_en_update_themes(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$GLOBALS['_wp_stores']['themes'] = array(
			'convoca' => array( 'Version' => '2.9.65' ),
		);
		$this->encolar(
			$this->http( 200, $this->respuesta_tema( 'convoca-theme', 'convoca', '2.9.66', self::PAQUETE_THEME ) )
		);

		$salida = Update_Client::pre_set_update_themes( new \stdClass() );

		$this->assertArrayHasKey( 'convoca', $salida->response );
		$this->assertArrayNotHasKey( 'convoca-theme', $salida->response );
		$item = $salida->response['convoca'];
		$this->assertIsArray( $item, 'los ítems de update_themes son arrays, no objetos' );
		$this->assertSame( 'convoca', $item['theme'] );
		$this->assertSame( '2.9.66', $item['new_version'] );
		$this->assertSame( self::PAQUETE_THEME, $item['package'] );
		$this->assertSame( '6.0', $item['requires'] );
		$this->assertSame( '8.0', $item['requires_php'] );
		$this->assertSame( 'v2.9.66', $item['sections']['changelog'] );
		$this->assertArrayNotHasKey( 'slug', $item );
		$this->assertArrayNotHasKey( 'autoupdate', $item );

		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertSame( 'convoca-theme', $cuerpo['plugin_slug'], 'se pide el slug de producto, no el stylesheet' );
		$this->assertSame( '2.9.65', $cuerpo['current_version'] );
		$this->assertSame( 'CLAVE-PRO-1234', $cuerpo['license_key'] );
		$this->assertSame( 'https://example.com', $cuerpo['site_url'] );
	}

	public function test_tema_gratuito_convoca_brand_se_ofrece_sin_licencia(): void {
		$GLOBALS['_wp_stores']['themes'] = array(
			'convoca-brand' => array( 'Version' => '1.4.9' ),
		);
		$this->encolar(
			$this->http( 200, $this->respuesta_tema( 'convoca-brand', 'convoca-brand', '1.5.0', self::PAQUETE_BRAND ) )
		);

		$salida = Update_Client::pre_set_update_themes( new \stdClass() );

		$this->assertArrayHasKey( 'convoca-brand', $salida->response );
		$this->assertSame( '1.5.0', $salida->response['convoca-brand']['new_version'] );
		$this->assertSame( 'convoca-brand', $salida->response['convoca-brand']['theme'] );

		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertSame( 'convoca-brand', $cuerpo['plugin_slug'] );
		$this->assertArrayNotHasKey( 'license_key', $cuerpo );
	}

	public function test_tema_no_instalado_no_se_consulta_ni_se_inyecta(): void {
		$GLOBALS['_wp_stores']['themes'] = array();
		$this->encolar( $this->http( 200, 'false' ) );

		$salida = Update_Client::pre_set_update_themes( new \stdClass() );

		$this->assertSame( array(), $salida->response );
		$this->assertSame( array(), $salida->no_update );
		$this->assertSame( array(), $GLOBALS['_wp_http_posts'] ?? array() );
	}

	public function test_tema_con_respuesta_sin_type_o_theme_que_no_cuadra_se_descarta(): void {
		$GLOBALS['_wp_stores']['themes'] = array(
			'convoca' => array( 'Version' => '2.9.65' ),
		);
		$sin_tipo                = $this->respuesta_tema( 'convoca-theme', 'convoca', '2.9.66', self::PAQUETE_THEME );
		unset( $sin_tipo['type'] );
		$otro_tema                = $this->respuesta_tema( 'convoca-theme', 'otro', '2.9.66', self::PAQUETE_THEME );
		$this->encolar( $this->http( 200, $sin_tipo ), $this->http( 200, $otro_tema ) );

		$salida = Update_Client::pre_set_update_themes( new \stdClass() );
		$this->assertSame( array(), $salida->response );

		$GLOBALS['_wp_stores']['themes']['convoca']['Version'] = '2.9.64';
		$salida = Update_Client::pre_set_update_themes( new \stdClass() );
		$this->assertSame( array(), $salida->response );
	}

	public function test_tema_gratuito_no_aparece_como_plugin(): void {
		$this->assertNotContains( 'convoca-brand', Update_Client::plugin_slugs() );
		$this->assertArrayHasKey( 'convoca-brand', Update_Client::theme_map() );
		$this->assertArrayHasKey( 'convoca-theme', Update_Client::theme_map() );
		$this->assertSame( 'convoca', Update_Client::theme_map()['convoca-theme'] );
	}

	public function test_themes_api_sirve_la_ficha_con_slug_de_stylesheet(): void {
		$this->poner_licencia( 'CLAVE-PRO-1234' );
		$this->encolar(
			$this->http(
				200,
				array(
					'success' => true,
					'message' => 'OK',
					'data'    => array(
						'name'             => 'Convoca Theme',
						'slug'             => 'convoca-theme',
						'type'             => 'theme',
						'theme'            => 'convoca',
						'version'          => '2.9.66',
						'sections'         => array( 'description' => 'Tema Convoca', 'changelog' => 'v2.9.66' ),
						'download_link'    => self::PAQUETE_THEME,
						'requires_license' => true,
					),
				)
			)
		);

		$ficha = Update_Client::themes_api( false, 'theme_information', (object) array( 'slug' => 'convoca' ) );

		$this->assertIsObject( $ficha );
		$this->assertSame( 'convoca', $ficha->slug );
		$this->assertSame( 'theme', $ficha->type );
		$this->assertSame( self::PAQUETE_THEME, $ficha->download_link );

		$cuerpo = json_decode( (string) $GLOBALS['_wp_http_posts'][0]['args']['body'], true );
		$this->assertSame( 'convoca-theme', $cuerpo['plugin_slug'] );
		$this->assertSame( 'CLAVE-PRO-1234', $cuerpo['license_key'] );

		// Slug desconocido o resultado previo: no se toca.
		$previo = (object) array( 'slug' => 'convoca' );
		$this->assertSame( $previo, Update_Client::themes_api( $previo, 'theme_information', (object) array( 'slug' => 'convoca' ) ) );
		$this->assertFalse( Update_Client::themes_api( false, 'theme_information', (object) array( 'slug' => 'twentytwentyfive' ) ) );
	}

	public function test_auto_update_del_tema_lo_decide_el_admin(): void {
		$this->assertFalse( has_filter( 'auto_update_theme', array( Update_Client::class, 'auto_update_theme' ) ) );
		$this->assertFalse( has_filter( 'auto_update_plugin', array( Update_Client::class, 'auto_update_plugin' ) ) );
	}

	/* ── Renovación de firma caducada (upgrader_package_options) ─────────── */

	public function test_renueva_firma_caducada_de_plugin_y_de_tema(): void {
		$fresca_core  = 'https://getconvoca.app/api/download.php?file=convoca-core-2.6.8.zip&site_url=https%3A%2F%2Fexample.com&expires=' . ( time() + 600 ) . '&sig=nueva-gratuita';
		$fresca_brand = 'https://getconvoca.app/api/download.php?file=convoca-brand-1.5.0.zip&site_url=https%3A%2F%2Fexample.com&expires=' . ( time() + 600 ) . '&sig=nueva-brand';
		$caducada     = 'https://getconvoca.app/api/download.php?file=convoca-core-2.6.8.zip&site_url=https%3A%2F%2Fexample.com&expires=' . ( time() - 10 ) . '&sig=vieja';

		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$GLOBALS['_wp_stores']['themes'] = array(
			'convoca-brand' => array( 'Version' => '1.4.9' ),
		);
		$this->encolar(
			$this->http( 200, $this->respuesta_core() ),
			$this->http( 200, $this->respuesta_tema( 'convoca-brand', 'convoca-brand', '1.5.0', self::PAQUETE_BRAND ) ),
			// Renovaciones (fuerzan check, saltándose la caché).
			$this->http( 200, $this->respuesta_core( $fresca_core ) ),
			$this->http( 200, $this->respuesta_tema( 'convoca-brand', 'convoca-brand', '1.5.0', $fresca_brand ) )
		);

		Update_Client::pre_set_update_plugins( new \stdClass() );
		Update_Client::pre_set_update_themes( new \stdClass() );
		$this->assertCount( 2, $GLOBALS['_wp_http_posts'] );

		$opciones = Update_Client::refresh_package( array( 'package' => $caducada ) );
		$this->assertSame( $fresca_core, $opciones['package'] );

		$caducada_tema = 'https://getconvoca.app/api/download.php?file=convoca-brand-1.5.0.zip&site_url=https%3A%2F%2Fexample.com&expires=' . ( time() - 10 ) . '&sig=vieja';
		$opciones      = Update_Client::refresh_package( array( 'package' => $caducada_tema, 'destination' => '/tmp/x' ) );
		$this->assertSame( $fresca_brand, $opciones['package'] );
		$this->assertSame( '/tmp/x', $opciones['destination'] );
		$this->assertCount( 4, $GLOBALS['_wp_http_posts'] );

		// Un paquete nuestro con firma vigente no se toca.
		$vigente = Update_Client::refresh_package( array( 'package' => $fresca_core ) );
		$this->assertSame( $fresca_core, $vigente['package'] );
		$this->assertCount( 4, $GLOBALS['_wp_http_posts'] );

		// Un paquete ajeno no se toca.
		$ajeno = Update_Client::refresh_package( array( 'package' => 'https://downloads.wordpress.org/plugin/akismet.5.0.zip' ) ); // convoca-hygiene-ignore: URL de ejemplo de WordPress.org en una prueba de convivencia.
		$this->assertSame( 'https://downloads.wordpress.org/plugin/akismet.5.0.zip', $ajeno['package'] ); // convoca-hygiene-ignore: URL de ejemplo de WordPress.org en una prueba de convivencia.
	}

	public function test_renovacion_con_error_de_licencia_deja_package_original_y_purga(): void {
		$caducada = 'https://getconvoca.app/api/download.php?file=convoca-enroll-2.18.48.zip&site_url=https%3A%2F%2Fexample.com&expires=' . ( time() - 10 ) . '&license_id=7&sig=vieja';
		$this->poner_licencia( 'CLAVE-PRO-1234', 'revoked' );
		$this->poner_plugin( 'convoca-enroll', '2.18.47' );
		$this->encolar(
			$this->http( 403, array( 'success' => false, 'code' => 'license_revoked', 'message' => 'Revocada.' ) )
		);

		$opciones = Update_Client::refresh_package( array( 'package' => $caducada ) );

		$this->assertSame( $caducada, $opciones['package'] );
		$this->assertNull( $this->cache_check( 'convoca-enroll' ), 'la caché del producto se invalida' );
		$avisos = get_transient( 'convoca_upd_avisos' );
		$this->assertArrayHasKey( 'convoca-enroll|license_revoked', $avisos );
	}

	/* ── Convivencia con wp.org ──────────────────────────────────────────── */

	public function test_convivencia_con_wp_org_respeta_version_mayor_o_igual(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		$transient                       = new \stdClass();
		$transient->response             = array(
			'convoca-core/convoca-core.php' => (object) array(
				'slug'        => 'convoca-core',
				'plugin'      => 'convoca-core/convoca-core.php',
				'new_version' => '3.0.0',
				'package'     => 'https://downloads.wordpress.org/plugin/convoca-core.3.0.0.zip', // convoca-hygiene-ignore: URL ficticia de WordPress.org para probar la convivencia.
			),
		);

		$salida = Update_Client::pre_set_update_plugins( $transient );
		$this->assertSame( '3.0.0', $salida->response['convoca-core/convoca-core.php']->new_version, 'se respeta wp.org si es mayor o igual' );

		// Si wp.org está en no_update y la nuestra es mayor, pasa a response y sale de no_update.
		$this->poner_plugin( 'convoca-core', '2.6.6' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );
		$transient                  = new \stdClass();
		$transient->response        = array();
		$transient->no_update       = array(
			'convoca-core/convoca-core.php' => (object) array(
				'slug'        => 'convoca-core',
				'plugin'      => 'convoca-core/convoca-core.php',
				'new_version' => '2.6.0',
			),
		);
		$salida = Update_Client::pre_set_update_plugins( $transient );
		$this->assertSame( '2.6.8', $salida->response['convoca-core/convoca-core.php']->new_version );
		$this->assertArrayNotHasKey( 'convoca-core/convoca-core.php', $salida->no_update );
	}

	public function test_el_hook_real_de_set_site_transient_ejecuta_el_modulo(): void {
		$this->poner_plugin( 'convoca-core', '2.6.7' );
		$this->encolar( $this->http( 200, $this->respuesta_core() ) );

		$transient           = new \stdClass();
		$transient->response = array();

		set_site_transient( 'update_plugins', $transient );

		$guardado = get_site_transient( 'update_plugins' );
		$this->assertArrayHasKey( 'convoca-core/convoca-core.php', $guardado->response );
		$this->assertSame( '2.6.8', $guardado->response['convoca-core/convoca-core.php']->new_version );
	}

	public function test_tema_instalado_purga_su_cache_tras_upgrade_complete(): void {
		$GLOBALS['_wp_stores']['themes'] = array(
			'convoca-brand' => array( 'Version' => '1.4.9' ),
			'convoca'       => array( 'Version' => '2.9.65' ),
		);
		$this->encolar(
			$this->http( 200, $this->respuesta_tema( 'convoca-brand', 'convoca-brand', '1.5.0', self::PAQUETE_BRAND ) )
		);

		Update_Client::pre_set_update_themes( new \stdClass() );
		$this->assertNotNull( $this->cache_check( 'convoca-brand' ) );

		Update_Client::after_upgrade( null, array( 'type' => 'theme', 'theme' => 'convoca-brand' ) );
		$this->assertNull( $this->cache_check( 'convoca-brand' ) );

		// Por lote (`themes[]`).
		$this->encolar(
			$this->http( 200, $this->respuesta_tema( 'convoca-brand', 'convoca-brand', '1.5.0', self::PAQUETE_BRAND ) )
		);
		Update_Client::pre_set_update_themes( new \stdClass() );
		$this->assertNotNull( $this->cache_check( 'convoca-brand' ) );
		Update_Client::after_upgrade( null, array( 'type' => 'theme', 'themes' => array( 'convoca-brand' ) ) );
		$this->assertNull( $this->cache_check( 'convoca-brand' ) );
	}
}
