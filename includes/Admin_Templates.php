<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Admin Templates
 *
 * Settings page to manage PDF templates.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Templates {

	/**
	 * Nombre de la opción con las plantillas.
	 *
	 * @var string
	 */
	private static $option_name = 'convoca_pdf_templates';

	/**
	 * Opción con la versión de plugin que migró por última vez las plantillas guardadas.
	 *
	 * @var string
	 */
	private const VERSION_OPTION = 'convoca_pdf_templates_version';

	/**
	 * Huellas normalizadas de plantillas de fábrica anteriores (issue #178).
	 *
	 * `convoca_pdf_templates` guarda copias hechas con la versión del plugin de entonces; al
	 * actualizar, las copias que siguen siendo de fábrica se sustituyen por las actuales (con
	 * `lang="es"` y sin comentarios internos). Solo si la huella coincide con una de estas se
	 * toca: si una persona editó la plantilla, se conserva su contenido.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const LEGACY_FACTORY_HASHES = array(
		'acuerdo_incorporacion' => array( '95ab7a9b38d0ee13175b7304597fbecab55b41a34306953eb41ce9eeee7ccf7e' ),
		'anexo_voluntariado'    => array(
			'55d8b9a88fc8b66bd412f604c34bd659ae3bb38dfeae59956d37dbd3966a9e81',
			'b4888e04f1feac78fdd32407078e3c03ac175ef51795d543cc53d6995f7ba732',
		),
		'certificado'           => array(
			'951d4e0c38edff1ebe502bef9a654e4cdc59ef3847936299b1299edc4a6f3b39',
			'0e1df2a81918abf591f4bacdff0d913f5e4034fc458ee4c43f222fa0fd6911cf',
		),
		'desvinculacion'        => array(
			'39f72219198bdeb6342fc94c3900850504b47ebd87861ba9ee71c8f4c105d9ed',
			'1a7af1643788a36c5ceacafbe5339ac0af03cbfda6541f43999b61ed445ce5c5',
		),
	);

	/**
	 * Arranca el módulo.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( self::class, 'add_menu_page' ) );
		add_action( 'admin_init', array( self::class, 'handle_actions' ) );
		add_action( 'init', array( self::class, 'maybe_upgrade_templates' ) );
	}

	/**
	 * Registra la página del menú.
	 *
	 * @return void
	 */
	public static function add_menu_page() {
		add_options_page(
			__( 'Plantillas PDF (Convoca)', 'convoca-core' ),
			__( 'Plantillas PDF', 'convoca-core' ),
			'manage_convoca_templates',
			'conv-pdf-templates',
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Procesa las acciones del panel.
	 *
	 * @return void
	 */
	public static function handle_actions() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'conv-pdf-templates' ) {
			return;
		}

		if ( ! current_user_can( 'manage_convoca_templates' ) ) {
			return;
		}

		// Restore Defaults.
		if ( isset( $_POST['convoca_restore_templates'] ) && check_admin_referer( 'convoca_restore_templates_nonce' ) ) {
			self::restore_default_templates();
			\Convoca\Core\Utils::set_admin_notice( __( 'Plantillas restauradas a sus valores por defecto.', 'convoca-core' ), 'success' );
		}

		// Save Custom Templates.
		if ( isset( $_POST['convoca_save_templates'] ) && check_admin_referer( 'convoca_save_templates_nonce' ) ) {
			$templates = self::get_templates();
			$changed   = false;

			foreach ( $templates as $key => $data ) {
				if ( isset( $_POST['template'][ $key ] ) ) {
					$content = wp_unslash( $_POST['template'][ $key ] );

					// Sanitize if not unfiltered_html.
					if ( ! current_user_can( 'unfiltered_html' ) ) {
						$content = self::sanitize_pdf_template( $content );
					}

					// Atomic validation.
					if ( ! empty( $content ) && ! self::validate_template( $content ) ) {
						$template_name = $data['name'] ?? $key;
						\Convoca\Core\Utils::set_admin_notice(
						/* translators: %s: template name */
							sprintf( __( 'Error: La plantilla "%s" contiene HTML inválido o peligroso.', 'convoca-core' ), esc_html( $template_name ) ),
							'danger'
						);
						continue;
					}

					if ( $templates[ $key ]['content'] !== $content ) {
						$templates[ $key ]['content'] = $content;
						$changed                      = true;
					}
				}
			}

			if ( $changed ) {
				self::create_versioned_backup();
				update_option( self::$option_name, $templates );
				\Convoca\Core\Utils::set_admin_notice( __( 'Plantillas actualizadas correctamente.', 'convoca-core' ), 'success' );
			} else {
				\Convoca\Core\Utils::set_admin_notice( __( 'No hay cambios que guardar.', 'convoca-core' ), 'info' );
			}
		}
	}

	/**
	 * Maintain a rolling backup of the last 5 template states.
	 */
	private static function create_versioned_backup(): void {
		$current = get_option( self::$option_name );
		if ( ! $current ) {
			return;
		}

		$backups = get_option( self::$option_name . '_versions', array() );

		// Add current to front.
		array_unshift(
			$backups,
			array(
				'date' => wp_date( 'Y-m-d H:i:s' ),
				'user' => get_current_user_id(),
				'data' => $current,
			)
		);

		// Keep only 5.
		$backups = array_slice( $backups, 0, 5 );
		update_option( self::$option_name . '_versions', $backups, false );
	}

	/**
	 * Sanitize PDF template content with granular rules for Dompdf.
	 *
	 * @param mixed $content
	 * @return mixed
	 */
	private static function sanitize_pdf_template( $content ) {
		if ( empty( $content ) ) {
			return '';
		}

		$allowed = wp_kses_allowed_html( 'post' );

		// Specialized tags for Dompdf document structure.
		$pdf_structural = array(
			'html'       => array(
				'xmlns' => true,
				'lang'  => true,
				'style' => true,
			),
			'head'       => array(),
			'title'      => array(),
			'meta'       => array(
				'charset'    => true,
				'name'       => true,
				'content'    => true,
				'http-equiv' => true,
			),
			'style'      => array(
				'type'  => true,
				'media' => true,
			),
			'body'       => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
			'center'     => array(),
			'page_break' => array( 'style' => true ), // Common custom tag/class.
		);

		// Ensure table attributes are allowed.
		$pdf_structural['table'] = array_merge(
			$allowed['table'] ?? array(),
			array(
				'cellspacing' => true,
				'cellpadding' => true,
				'border'      => true,
				'align'       => true,
				'width'       => true,
				'style'       => true,
			)
		);

		$allowed = array_merge( $allowed, $pdf_structural );

		// Los estilos se limpian **antes** y `wp_kses()` pasa después como red final. Al revés, un HTML mal
		// formado se rompía justo en la comilla del `style` y el resto quedaba suelto como **atributos nuevos** de
		// la etiqueta: `style="background:url("javascript:alert(1)")"` acababa en `<p javascript:alert(1)")">`.
		// Con kses al final, lo que no esté en la lista permitida desaparece.
		return wp_kses( self::sanitize_styles( $content ), $allowed );
	}

	/**
	 * Validate that a template can be rendered by Dompdf.
	 * Includes size, depth, and complexity limits to prevent DoS.
	 *
	 * @param string $content HTML content.
	 * @return bool True if valid, false otherwise.
	 */
	private static function validate_template( string $content, bool $render_test = false ): bool {
		// Always validate structural limits regardless of Dompdf availability.
		$max_size = 500000;
		if ( strlen( $content ) > $max_size ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: el contenido supera los ' . $max_size . ' bytes permitidos', 'Plantillas' );
			return false;
		}

		$max_iterations = 10000;
		$open_tags      = substr_count( $content, '<' );
		$close_tags     = substr_count( $content, '>' );
		if ( $open_tags > $max_iterations || $close_tags > $max_iterations ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: Too many HTML tags', 'Plantillas' );
			return false;
		}

		// ... structural checks always run ...

		if ( ! class_exists( 'Dompdf\Dompdf' ) ) {
			// Without Dompdf, we can still save — admin may install it later.
			// Structural checks above still apply.
			return true;
		}

		// Size limit: 500KB (validado arriba — el chequeo inicial ya retorna
		// si strlen > 500000; este bloque duplicado era código muerto).

		// Tag count limit.
		$max_iterations = 10000;
		$open_tags      = substr_count( $content, '<' );
		$close_tags     = substr_count( $content, '>' );
		if ( $open_tags > $max_iterations || $close_tags > $max_iterations ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: Too many HTML tags', 'Plantillas' );
			return false;
		}

		// DOM depth limit (approximate via stack).
		$depth     = 0;
		$max_depth = 0;
		$tags      = array();
		preg_match_all( '/<\/?([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>/', $content, $tag_matches );
		foreach ( $tag_matches[0] as $tag_html ) {
			if ( str_starts_with( $tag_html, '</' ) ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( ! str_contains( $tag_html, '/>' ) ) {
				++$depth;
				$max_depth = max( $max_depth, $depth );
			}
		}
		if ( $max_depth > 30 ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: DOM depth exceeds 30 levels', 'Plantillas' );
			return false;
		}

		// Detect data URIs and large base64.
		if ( preg_match_all( '/data:([^;]{0,40});base64,([a-zA-Z0-9\/+]{100,})/i', $content, $b64_matches ) ) {
			foreach ( $b64_matches[2] as $b64 ) {
				if ( strlen( $b64 ) > 50000 ) {
					\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: Base64 content exceeds 50KB', 'Plantillas' );
					return false;
				}
			}
		}

		// Limit inline SVG embeds.
		$svg_count = substr_count( $content, '<svg' );
		if ( $svg_count > 5 ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: Too many SVG elements', 'Plantillas' );
			return false;
		}

		// Check attribute length (individual).
		if ( preg_match_all( '/\s[a-zA-Z-]+\s*=\s*"[^"]{500,}"/', $content, $long_attrs ) ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: Attribute exceeds 500 chars', 'Plantillas' );
			return false;
		}

		$mock_data = array(
			'nombre'    => 'Usuario de Prueba',
			'dni'       => '12345678A',
			'fecha'     => wp_date( 'd/m/Y' ),
			'actividad' => 'Actividad de Prueba',
			'qr_code'   => 'TEST-000',
		);

		$rendered_content = $content;
		foreach ( $mock_data as $key => $value ) {
			$rendered_content = str_replace( '{{' . $key . '}}', (string) $value, $rendered_content );
		}

		// Detect pathological CSS patterns before rendering.
		$css_patterns = array(
			'/\{[^}]*\{\{/',                    // Nested braces.
			'/@import/i',                       // External imports.
			'/calc\s*\([^)]+\)/i',             // calc() complex.
			'/expression\s*\(/i',               // IE expressions.
			'/url\s*\(/i',                       // url() references.
		);
		foreach ( $css_patterns as $pattern ) {
			if ( preg_match( $pattern, $rendered_content ) ) {
				\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: patrón CSS desmesurado', 'Plantillas' );
				return false;
			}
		}

		// Limit inline style blocks count.
		$style_blocks = substr_count( $rendered_content, '<style' );
		if ( $style_blocks > 10 ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: demasiados bloques de estilo', 'Plantillas' );
			return false;
		}

		// Detect deeply nested tables (performance killer).
		$table_nesting = substr_count( $rendered_content, '<table' );
		$tr_count      = substr_count( $rendered_content, '<tr' );
		if ( $table_nesting > 5 || $tr_count > 500 ) {
			\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: tabla demasiado compleja', 'Plantillas' );
			return false;
		}

		// Optional: full Dompdf render test. Only runs when explicitly requested (manual validation).
		// During save, structural checks above are sufficient.
		if ( $render_test && class_exists( 'Dompdf\Dompdf' ) ) {
			try {
				$dompdf = new \Dompdf\Dompdf(
					array(
						'isRemoteEnabled'         => false,
						'isPhpEnabled'            => false,
						'isFontSubsettingEnabled' => false,
					)
				);
				$dompdf->loadHtml( $rendered_content );
				$dompdf->render();
			} catch ( \Throwable $e ) {
				\Convoca\Core\Logger::warning( 'Plantilla PDF rechazada: ' . $e->getMessage(), 'Plantillas' );
				return false;
			}
		}

		return true;
	}


	/**
	 * Remove dangerous CSS properties from style attributes.
	 *
	 * @param mixed $html
	 */
	private static function sanitize_styles( $html ): string {
		// CSS properties that could be dangerous in PDFs.
		$dangerous = array(
			'url(',
			'expression(',
			'@import',
			'position:fixed',
			'position: fixed',
			'position:absolute',
			'position: absolute',
		);

		return preg_replace_callback(
			'/style=["\']([^"\']*)["\']/i',
			function ( $matches ) use ( $dangerous ) {
				$style = $matches[1];
				// `url(...)` y `expression(...)` se quitan **con su argumento**: borrar sólo la palabra dejaba
				// `background:http://ejemplo.test/x.png)` y `alert(1))` dentro del `style`, que es basura que el
				// renderizador puede reinterpretar. Y `@import` se lleva la regla entera.
				$style = (string) preg_replace( '/url\(\s*[^)]*\)/i', '', $style );
				$style = (string) preg_replace( '/expression\(\s*[^)]*\)/i', '', $style );
				$style = (string) preg_replace( '/@import[^;]*;?/i', '', $style );
				foreach ( $dangerous as $bad ) {
					$style = str_ireplace( $bad, '', $style );
				}
				// Restos de paréntesis (una función anidada deja el cierre suelto) y limpieza de separadores.
				$style = (string) preg_replace( '/[()]+/', '', $style );
				// Declaraciones que se quedaron sin valor (`background:`) fuera.
				$style = (string) preg_replace( '/[a-z-]+\s*:\s*(?=;|$)/i', '', $style );
				$style = (string) preg_replace( '/;+/', ';', $style );
				$style = trim( $style, '; ' );
				// Sin una declaración completa (`propiedad: valor`) no es un estilo: se quita el atributo en vez de
				// dejar `style=")"` o `style="background:"`.
				if ( ! preg_match( '/[a-z-]+\s*:\s*[^;\s]/i', $style ) ) {
					return '';
				}
				return 'style="' . esc_attr( $style ) . '"';
			},
			$html
		);
	}

	/**
	 * Devuelve las plantillas guardadas.
	 *
	 * @return mixed
	 */
	public static function get_templates() {
		self::maybe_upgrade_templates();
		$raw = get_option( self::$option_name, null );

		// Option doesn't exist → first run, create defaults.
		if ( $raw === null ) {
			self::restore_default_templates();
			$raw = get_option( self::$option_name, array() );
		}

		// Validate structure: must be non-empty array.
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			// Back up corrupted data before restoring.
			self::backup_corrupted( $raw );
			self::restore_default_templates();
			$raw = get_option( self::$option_name, array() );
			\Convoca\Core\Logger::warning( 'Plantillas PDF restauradas: datos corruptos (no array).', 'System' );
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Convoca: Las plantillas PDF se han restaurado a sus valores por defecto debido a datos corruptos. Se ha guardado una copia de seguridad.', 'convoca-core' ) . '</p></div>';
				}
			);
		}

		// Validate each template has required 'name' key.
		$corrupted = false;
		foreach ( $raw as $key => $data ) {
			if ( ! is_array( $data ) || ! isset( $data['name'] ) ) {
				$corrupted = true;
				\Convoca\Core\Logger::warning( 'Plantilla PDF corrupta detectada: ' . $key, 'System' );
				break;
			}
		}

		if ( $corrupted ) {
			self::backup_corrupted( $raw );
			self::restore_default_templates();
			$raw = get_option( self::$option_name, array() );
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Convoca: Algunas plantillas PDF estaban corruptas. Se han restaurado a sus valores por defecto. Se ha guardado una copia de seguridad.', 'convoca-core' ) . '</p></div>';
				}
			);
		}

		return $raw;
	}

	/**
	 * Save a backup of corrupted template data before restoring defaults.
	 *
	 * @param mixed $data
	 */
	private static function backup_corrupted( $data ): void {
		// Con retención (issue #9): antes cada restauración dejaba una opción nueva y no se borraba ninguna.
		\Convoca\Core\Backups::anadir( self::$option_name . '_corruptas', $data );
		\Convoca\Core\Logger::info(
			sprintf( 'Copia de plantillas corruptas guardada (%d en total).', count( \Convoca\Core\Backups::de( self::$option_name . '_corruptas' ) ) ),
			'System'
		);
	}

	/**
	 * Devuelve las plantillas de fábrica actuales.
	 *
	 * @return array<string, array{name: string, content: string}>
	 */
	private static function plantillas_de_fabrica(): array {
		$default_keys = array(
			'acuerdo_incorporacion' => __( 'Acuerdo de Incorporación', 'convoca-core' ),
			'anexo_voluntariado'    => __( 'Anexo de Voluntariado', 'convoca-core' ),
			'certificado'           => __( 'Certificado', 'convoca-core' ),
			'desvinculacion'        => __( 'Acuerdo de Desvinculación', 'convoca-core' ),
		);

		$templates = array();

		foreach ( $default_keys as $key => $name ) {
			$file_path = CONVOCA_COMMON_DIR . 'assets/templates/' . $key . '.html';
			$content   = "<h1>$name</h1>";
			if ( file_exists( $file_path ) ) {
				$loaded = file_get_contents( $file_path );
				if ( $loaded !== false ) {
					$content = $loaded;
				} else {
					\Convoca\Core\Logger::warning( 'No se pudo leer el fichero de plantilla: ' . $file_path, 'Plantillas' );
				}
			}

			$templates[ $key ] = array(
				'name'    => $name,
				'content' => $content,
			);
		}

		return $templates;
	}

	/**
	 * Huella del contenido normalizado: saltos de línea, espacios al final y líneas vacías.
	 *
	 * @param string $contenido HTML de la plantilla.
	 * @return string sha256 en hexadecimal.
	 */
	private static function huella_plantilla( string $contenido ): string {
		$normalizado = str_replace( array( "\r\n", "\r" ), "\n", $contenido );
		$lineas      = array_map( 'rtrim', explode( "\n", $normalizado ) );

		return hash( 'sha256', rtrim( implode( "\n", $lineas ), "\n" ) . "\n" );
	}

	/**
	 * Actualiza las plantillas de fábrica guardadas al cambiar de versión (issue #178).
	 *
	 * Las instalaciones existentes guardan en `convoca_pdf_templates` la versión anterior de las
	 * plantillas (sin `lang="es"` y con el comentario de `BDV_Signature`). Solo se sustituye lo que
	 * coincide con una plantilla de fábrica anterior: lo editado por una persona se conserva. La
	 * marca de versión evita repetirlo en cada petición.
	 *
	 * @return void
	 */
	public static function maybe_upgrade_templates(): void {
		if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
			return;
		}

		$version = (string) get_option( self::VERSION_OPTION, '' );
		if ( CONVOCA_COMMON_VERSION === $version ) {
			return;
		}

		$guardadas = get_option( self::$option_name, null );
		if ( is_array( $guardadas ) && array() !== $guardadas ) {
			$cambiado = self::actualizar_plantillas_de_fabrica( $guardadas );
			if ( null !== $cambiado ) {
				update_option( self::$option_name, $cambiado );
			}
		}

		update_option( self::VERSION_OPTION, (string) CONVOCA_COMMON_VERSION );
	}

	/**
	 * Sustituye en la opción las plantillas que siguen siendo las de fábrica por las actuales.
	 *
	 * @param array<string, mixed> $guardadas Plantillas guardadas.
	 * @return array<string, mixed>|null Plantillas nuevas, o null si no hay cambios.
	 */
	private static function actualizar_plantillas_de_fabrica( array $guardadas ): ?array {
		$cambiado = false;

		foreach ( self::plantillas_de_fabrica() as $key => $fabrica ) {
			$guardada = $guardadas[ $key ] ?? null;

			// Falta o corrupta: `get_templates()` ya tiene su propio camino para restaurarla.
			if ( ! is_array( $guardada ) || ! isset( $guardada['name'] ) ) {
				continue;
			}

			$huella = self::huella_plantilla( (string) ( $guardada['content'] ?? '' ) );

			if ( $huella === self::huella_plantilla( $fabrica['content'] ) ) {
				continue;
			}

			if ( in_array( $huella, self::LEGACY_FACTORY_HASHES[ $key ] ?? array(), true ) ) {
				$guardadas[ $key ]['content'] = $fabrica['content'];
				$cambiado                     = true;
			}
		}

		return $cambiado ? $guardadas : null;
	}

	/**
	 * Restaura las plantillas de fábrica.
	 *
	 * @return void
	 */
	public static function restore_default_templates() {
		update_option( self::$option_name, self::plantillas_de_fabrica() );

		if ( defined( 'CONVOCA_COMMON_VERSION' ) ) {
			update_option( self::VERSION_OPTION, (string) CONVOCA_COMMON_VERSION );
		}
	}

	/**
	 * Pestaña activa: se conserva tras guardar (issue #170).
	 *
	 * @param array<string, array{name: string, content: string}> $templates Plantillas.
	 * @return string clave de la plantilla activa.
	 */
	private static function pestana_activa( array $templates ): string {
		$activa = isset( $_POST['convoca_active_tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['convoca_active_tab'] ) ) : '';
		if ( '' === $activa || ! isset( $templates[ $activa ] ) ) {
			$activa = (string) array_key_first( $templates );
		}

		return $activa;
	}

	/**
	 * Pestañas ARIA y paneles de edición de las plantillas.
	 *
	 * @param array<string, array{name: string, content: string}> $templates Plantillas.
	 * @return void
	 */
	private static function render_pestanas( array $templates ): void {
		$convoca_activa = self::pestana_activa( $templates );
		?>
		<input type="hidden" name="convoca_active_tab" id="convoca-active-tab" value="<?php echo esc_attr( $convoca_activa ); ?>">

		<div class="nav-tab-wrapper" role="tablist" aria-label="<?php esc_attr_e( 'Plantillas de documentos', 'convoca-core' ); ?>">
			<?php foreach ( $templates as $key => $data ) : ?>
				<button type="button" role="tab" id="tab-link-<?php echo esc_attr( $key ); ?>" data-tab="<?php echo esc_attr( $key ); ?>"
					aria-selected="<?php echo $key === $convoca_activa ? 'true' : 'false'; ?>"
					aria-controls="tab-<?php echo esc_attr( $key ); ?>"
					tabindex="<?php echo $key === $convoca_activa ? '0' : '-1'; ?>"
					class="nav-tab <?php echo $key === $convoca_activa ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html( $data['name'] ); ?>
				</button>
			<?php endforeach; ?>
		</div>

		<div class="template-tabs">
			<?php foreach ( $templates as $key => $data ) : ?>
				<div id="tab-<?php echo esc_attr( $key ); ?>" role="tabpanel" aria-labelledby="tab-link-<?php echo esc_attr( $key ); ?>" tabindex="0" class="conv-tab-content" style="<?php echo $key === $convoca_activa ? '' : 'display:none;'; ?> margin-top:20px;">
					<label for="template_<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( sprintf( /* translators: %s: template name. */ __( 'Código HTML de %s', 'convoca-core' ), $data['name'] ) ); ?></strong></label><br><br>
					<textarea id="template_<?php echo esc_attr( $key ); ?>" name="template[<?php echo esc_attr( $key ); ?>]" rows="25" class="large-text code" style="font-family: monospace; background: #fcfcfc;"><?php echo esc_textarea( $data['content'] ); ?></textarea>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Pinta la página del panel.
	 *
	 * @return mixed
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_convoca_templates' ) ) {
			return;
		}

		$templates = self::get_templates();
		?>
		<div class="wrap conv-common-settings-wrap">
			<div class="conv-admin-header" style="display: flex; align-items: center; gap: 20px; margin-bottom: 20px;">
				<img src="<?php echo esc_url( CONVOCA_IMAGES_URL . 'logo.png' ); ?>" alt="" style="width: 80px; height: 80px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
				<div>
					<h1 style="margin: 0; padding: 0;"><?php echo esc_html__( 'Plantillas de Documentos (PDF)', 'convoca-core' ); ?></h1>
					<p style="margin: 5px 0 0; color: #666; font-size: 1.1em;"><?php echo esc_html__( 'Edita el diseño HTML de los documentos PDF o restaura los valores por defecto.', 'convoca-core' ); ?></p>
				</div>
			</div>
			<?php \Convoca\Core\Utils::render_stored_notices(); ?>

			<p><?php echo esc_html__( 'Aquí puedes modificar el diseño HTML de los documentos generados por el sistema de firmas (Convoca Core).', 'convoca-core' ); ?></p>
			<p>
			<?php
			/* translators: %s: lista de marcadores disponibles. */
			printf( esc_html__( 'Utiliza etiquetas como %s para que se rellenen automáticamente según el contexto.', 'convoca-core' ), '<code>{{nombre}}</code>, <code>{{dni}}</code>, <code>{{fecha}}</code>, <code>{{fecha_incorporacion}}</code>, <code>{{declaracion}}</code>, <code>{{funciones}}</code>, <code>{{obligaciones}}</code>, <code>{{actividad}}</code>, <code>{{fecha_inicio}}</code>, <code>{{fecha_fin}}</code>, <code>{{site_name}}</code>, <code>{{dynamic_fields}}</code>' );
			?>
			</p>

			<form method="post" action="">
				<?php wp_nonce_field( 'convoca_save_templates_nonce' ); ?>
				<?php self::render_pestanas( $templates ); ?>

				<p class="submit">
					<input type="submit" name="convoca_save_templates" id="submit" class="button button-primary" value="<?php echo esc_attr__( 'Guardar Cambios', 'convoca-core' ); ?>">
				</p>
			</form>

			<hr>

			<form method="post" action="" onsubmit="return confirm('<?php echo esc_js( __( '¿Estás seguro de que deseas restaurar las plantillas por defecto? Perderás cualquier cambio que hayas hecho en el HTML.', 'convoca-core' ) ); ?>');">
				<?php wp_nonce_field( 'convoca_restore_templates_nonce' ); ?>
				<p>
					<input type="submit" name="convoca_restore_templates" class="button button-secondary" value="<?php echo esc_attr__( 'Restaurar Plantillas por Defecto', 'convoca-core' ); ?>">
				</p>
			</form>
		</div>

		<script>
			function convSwitchTab(tabId, enfocar) {
				var contents = document.querySelectorAll('.conv-tab-content');
				contents.forEach(function(content) {
					content.style.display = 'none';
				});

				var tabs = document.querySelectorAll('[role="tab"]');
				tabs.forEach(function(tab) {
					tab.classList.remove('nav-tab-active');
					tab.setAttribute('aria-selected', 'false');
					tab.setAttribute('tabindex', '-1');
				});

				var panel = document.getElementById('tab-' + tabId);
				var tab = document.getElementById('tab-link-' + tabId);
				if (panel) { panel.style.display = 'block'; }
				if (tab) {
					tab.classList.add('nav-tab-active');
					tab.setAttribute('aria-selected', 'true');
					tab.setAttribute('tabindex', '0');
					if (enfocar) { tab.focus(); }
				}
				var oculta = document.getElementById('convoca-active-tab');
				if (oculta) { oculta.value = tabId; }
			}

			(function() {
				var tabs = Array.prototype.slice.call(document.querySelectorAll('[role="tab"]'));
				tabs.forEach(function(tab, indice) {
					tab.addEventListener('click', function() {
						convSwitchTab(tab.getAttribute('data-tab'), false);
					});
					tab.addEventListener('keydown', function(e) {
						var siguiente = null;
						if (e.key === 'ArrowRight') { siguiente = tabs[(indice + 1) % tabs.length]; }
						if (e.key === 'ArrowLeft') { siguiente = tabs[(indice - 1 + tabs.length) % tabs.length]; }
						if (e.key === 'Home') { siguiente = tabs[0]; }
						if (e.key === 'End') { siguiente = tabs[tabs.length - 1]; }
						if (siguiente) {
							e.preventDefault();
							convSwitchTab(siguiente.getAttribute('data-tab'), true);
						}
					});
				});
			})();
		</script>
		<?php
	}
}
