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
 * Convoca Setup Wizard — First-run configuration assistant.
 *
 * Guides the admin through required setup steps for the whole ecosystem.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Setup_Wizard extends Admin\Pantalla_Admin {
	/**
	 * Módulo que aporta cada shortcode del asistente.
	 *
	 * @var array<string,string>
	 */
	private const MODULOS_SHORTCODE = array(
		'convoca_alta_socio'            => 'Convoca Members',
		'convoca_mi_area'               => 'Convoca Members',
		'convoca_verificar_socio'       => 'Convoca Members',
		'convoca_pago'                  => 'Convoca Gateway',
		'convoca_verificar_certificado' => 'Convoca Courses',
	);


	/**
	 * Ganchos de la pantalla, en una lista en vez del constructor copiado.
	 *
	 * Los ganchos, el orden y las prioridades son los de antes; lo que cambia es dónde está escrito el
	 * constructor, que era el mismo (copiado) en las seis pantallas del ecosistema.
	 *
	 * @return array<string, string> Gancho => método de esta clase.
	 */
	protected function ganchos(): array {
		return array(
			'admin_menu'                             => 'register_page',
			'admin_init'                             => 'maybe_redirect',
			'admin_post_convoca_wizard_save'         => 'handle_save',
			'admin_post_convoca_wizard_skip'         => 'handle_skip',
			'admin_post_convoca_wizard_create_pages' => 'handle_create_pages',
			'admin_post_convoca_wizard_complete'     => 'handle_complete',
		);
	}

	const COMPLETED_OPTION = 'convoca_setup_wizard_completed';
	const DISMISS_OPTION   = 'convoca_setup_wizard_dismissed';
	const PROGRESS_OPTION  = 'convoca_setup_wizard_progress';
	const SEEN_OPTION      = 'convoca_setup_wizard_seen';

	public function register_page(): void {
		// Oculta (padre ''): se llega desde el índice «Sistema» (core#162).
		$this->registrar_subpagina(
			'',
			__( 'Asistente de Configuración Convoca', 'convoca-core' ),
			__( 'Asistente', 'convoca-core' ),
			'manage_options',
			'conv-setup-wizard',
			array( $this, 'render' )
		);
	}

	/**
	 * Redirect to the wizard on first activation.
	 */
	public function maybe_redirect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( self::COMPLETED_OPTION ) || get_option( self::DISMISS_OPTION ) ) {
			return;
		}

		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		global $pagenow;
		if ( $pagenow === 'admin-ajax.php' ) {
			return;
		}
		if ( isset( $_GET['page'] ) && $_GET['page'] === 'conv-setup-wizard' ) {
			return;
		}

		// Session-level guard to avoid infinite annoyance.
		$user_id = get_current_user_id();
		if ( get_transient( self::SEEN_OPTION . '_' . $user_id ) ) {
			return;
		}

		// If configuration is already verified complete, auto-mark and stop.
		if ( $this->is_config_complete() ) {
			update_option( self::COMPLETED_OPTION, 1 );
			return;
		}

		// Only redirect from dashboard or plugins page to be less intrusive.
		if ( ! in_array( $pagenow, array( 'index.php', 'plugins.php' ), true ) ) {
			return;
		}

		set_transient( self::SEEN_OPTION . '_' . $user_id, 1, 6 * HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=conv-setup-wizard' ) );
		exit;
	}

	private function is_config_complete(): bool {
		global $wpdb;

		// 1. Tables
		foreach ( array( 'convoca_logs', 'convoca_locks' ) as $t ) {
			if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}{$t}'" ) !== $wpdb->prefix . $t ) {
				return false;
			}
		}

		// 2. Plugins
		if ( ! class_exists( '\\Convoca\\Core\\Utils' ) ) {
			return false;
		}

		// 3. Mandatory Pages: deben existir Y contener su shortcode. Una página con
		// el shortcode mal escrito se publicaba con el texto literal a la vista del
		// visitante y el asistente la daba por buena (solo miraba si existía).
		foreach ( self::system_pages() as $slug => $info ) {
			if ( empty( $info['req'] ) ) {
				continue;
			}
			if ( 'ok' !== self::page_state( self::buscar_pagina_del_sistema( $slug, $info['sc'] ), $info['sc'] ) ) {
				return false;
			}
		}

		return true;
	}

	public function handle_skip(): void {
		check_admin_referer( 'convoca_wizard_skip' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'convoca-core' ) );
		}
		update_option( self::DISMISS_OPTION, 1 );
		wp_safe_redirect( admin_url() );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$saved_progress = (int) get_option( self::PROGRESS_OPTION, 1 );
		$step           = isset( $_GET['step'] ) ? min( 7, max( 1, (int) $_GET['step'] ) ) : $saved_progress;

		?>
		<div class="wrap conv-wizard-wrap" style="max-width:850px;margin:40px auto;">
			<div style="text-align:center;margin-bottom:30px;">
				<img src="<?php echo esc_url( CONVOCA_IMAGES_URL . 'logo.png' ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" style="width:80px;height:80px;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,0.1);">
				<h1 style="margin:15px 0 5px;"><?php esc_html_e( 'Configuración del Ecosistema', 'convoca-core' ); ?></h1>
				<p style="color:#666;font-size:1.1em;"><?php esc_html_e( 'Sigue los pasos para asegurar que tu plataforma Convoca esté lista.', 'convoca-core' ); ?></p>
			</div>

			<?php $this->render_steps( $step ); ?>

			<div class="conv-wizard-card" style="background:#fff;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.08);padding:45px;margin-top:20px;border:1px solid #e2e8f0;">
				<?php
				match ( $step ) {
					1 => $this->step_database(),
					2 => $this->step_pages(),
					3 => $this->step_plans(),
					4 => $this->step_redsys(),
					5 => $this->step_turnos(),
					6 => $this->step_ecosystem(),
					7 => $this->step_summary(),
					default => $this->step_database(),
				};
		?>
			</div>

			<div style="text-align:center;margin-top:30px;">
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_wizard_skip' ), 'convoca_wizard_skip' ) ); ?>" style="color:#475569;text-decoration:underline;font-size:13px;font-weight:500;">
					<?php esc_html_e( 'Omitir asistente y configurar manualmente', 'convoca-core' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	private function render_steps( int $current ): void {
		$labels   = array(
			1 => __( 'Infraestructura', 'convoca-core' ),
			2 => __( 'Páginas', 'convoca-core' ),
			3 => __( 'Membresía', 'convoca-core' ),
			4 => __( 'Pagos', 'convoca-core' ),
			5 => __( 'Turnos', 'convoca-core' ),
			6 => __( 'Ecosistema', 'convoca-core' ),
			7 => __( 'Finalización', 'convoca-core' ),
		);
		$base_url = admin_url( 'admin.php?page=conv-setup-wizard' );
		echo '<div class="conv-wizard-steps" style="display:flex;justify-content:center;gap:0;margin-bottom:20px;background:#f8fafc;padding:20px;border-radius:12px;">';
		for ( $i = 1; $i <= 7; $i++ ) {
			$done      = $i < $current;
			$active    = $i === $current;
			$reachable = $i <= $current; // Se puede volver a cualquier paso ya recorrido.
			// Colores con contraste AA sobre blanco y sin opacidad (issue #179): antes el paso
			// pendiente era #94a3b8 al 50% (1,94:1 sobre #f8fafc).
			$color  = $done ? '#047857' : ( $active ? '#1d4ed8' : '#475569' );
			$cursor = $reachable && ! $active ? 'cursor:pointer;' : 'cursor:default;';
			// Estado textual para lector de pantalla, además del color y el número (issue #179).
			$estado_texto = $done
				? __( 'completado', 'convoca-core' )
				: ( $active ? __( 'paso actual', 'convoca-core' ) : __( 'pendiente', 'convoca-core' ) );
			$aria_actual  = $active ? ' aria-current="step"' : '';
			$tag_open     = $reachable && ! $active ? '<a href="' . esc_url( $base_url . '&step=' . $i ) . '" style="text-decoration:none;display:block;" title="' . esc_attr__( 'Volver a este paso', 'convoca-core' ) . '">' : '<div style="display:block;"' . $aria_actual . '>';
			$tag_close    = $reachable && ! $active ? '</a>' : '</div>';
			echo '<div style="text-align:center;flex:1;min-width:0;position:relative;">';
			if ( $i < 7 ) {
				echo '<div style="position:absolute;top:16px;left:50%;width:100%;height:2px;background:' . ( $done ? '#047857' : '#e2e8f0' ) . ';z-index:0;"></div>';
			}
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido con esc_url()/esc_attr(); cierre literal seguro.
			echo $tag_open;
			echo '<div aria-hidden="true" style="background:' . esc_attr( $color ) . ';color:#fff;width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:bold;margin-bottom:8px;position:relative;z-index:1;box-shadow:0 0 0 4px #fff;' . esc_attr( $cursor ) . '">' . esc_html( $done ? '✓' : (string) $i ) . '</div>';
			echo '<div class="conv-wizard-step-label" aria-hidden="true" style="font-size:12px;color:' . ( $active ? '#1e293b' : '#475569' ) . ';font-weight:' . ( $active ? '700' : '500' ) . ';overflow-wrap:anywhere;line-height:1.2;">' . esc_html( $labels[ $i ] ) . '</div>';
			/* translators: 1: step name, 2: step state (completado, paso actual, pendiente). */
			echo '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Paso %1$s: %2$s', 'convoca-core' ), $labels[ $i ], $estado_texto ) ) . '</span>';
			echo $tag_close;
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
		}
		echo '</div>';
	}

	/* ── Step 1: Database & Dependencies ── */

	private function step_database(): void {
		global $wpdb;
		$checks = array();

		$checks[] = $this->check_item( __( 'Convoca Core', 'convoca-core' ), class_exists( '\\Convoca\\Core\\Utils' ), __( 'Plugin activo.', 'convoca-core' ), __( 'Activa Convoca Core.', 'convoca-core' ) );

		foreach ( array( 'convoca_logs', 'convoca_locks' ) as $t ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- SHOW TABLES LIKE requires a literal string
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $t ) ) === $wpdb->prefix . $t;
			/* translators: %s: database table name */
			$checks[] = $this->check_item( sprintf( __( 'Tabla %s', 'convoca-core' ), $t ), $exists, __( 'Correcto.', 'convoca-core' ), __( 'No encontrada.', 'convoca-core' ) );
		}

		$all_ok = true;
		echo '<h2>' . esc_html__( '1. Infraestructura y Base de Datos', 'convoca-core' ) . '</h2>';
		echo '<div style="margin:30px 0;border:1px solid #f1f5f9;border-radius:8px;overflow:hidden;">';
		foreach ( $checks as $c ) {
			if ( ! $c['ok'] ) {
				$all_ok = false;
			}
			echo '<div style="display:flex;align-items:center;gap:15px;padding:15px;background:' . ( $c['ok'] ? '#fff' : '#fef2f2' ) . ';border-bottom:1px solid #f1f5f9;">';
			echo '<span style="font-size:20px;' . ( $c['ok'] ? 'color:#10b981;' : 'color:#ef4444;' ) . '">' . ( $c['ok'] ? '✓' : '⚠' ) . '</span>';
			echo '<div style="flex:1;"><strong style="color:#334155;">' . esc_html( $c['label'] ) . '</strong><br><small style="color:#64748b;">' . esc_html( $c['msg'] ) . '</small></div>';
			echo '</div>';
		}
		echo '</div>';

		$this->step_nav( 1, $all_ok );
	}

	/**
	 * Construye una fila de comprobación.
	 *
	 * @return array{label: string, ok: bool, msg: string}
	 */
	private function check_item( string $label, bool $ok, string $ok_msg, string $err_msg ): array {
		return array(
			'label' => $label,
			'ok'    => $ok,
			'msg'   => $ok ? $ok_msg : $err_msg,
		);
	}

	/* ── Step 2: Pages ── */


	/**
	 * Páginas del sistema y shortcode que debe contener cada una.
	 *
	 * Única fuente de verdad: la usan el diagnóstico (step_pages), la creación y
	 * reparación (handle_create_pages), el resumen (summary_rows) y el estado de
	 * configuración (is_config_complete). Antes eran cuatro listas copiadas que
	 * podían divergir — y divergieron: el asistente escribía `[mi_panel]`, un
	 * shortcode que ningún plugin registra, así que la página se publicaba con el
	 * texto literal a la vista del visitante.
	 *
	 * @return array<string, array{title: string, sc: string, req: bool}>
	 */
	public static function system_pages(): array {
		return apply_filters(
			'convoca_wizard_system_pages',
			array(
				'alta-socios'           => array(
					'title' => 'Alta de Socios',
					'sc'    => '[convoca_alta_socio]',
					'req'   => true,
				),
				'panel-socio'           => array(
					'title' => 'Mi Panel de Socio',
					'sc'    => '[convoca_mi_area]',
					'req'   => true,
				),
				'pago'                  => array(
					'title' => 'Página de Pago',
					'sc'    => '[convoca_pago]',
					'req'   => true,
				),
				// Las dos páginas a las que apuntan los códigos QR. Faltaban de la lista: la del
				// certificado existía en los sitios porque alguien la creó a mano, y la del carnet del
				// socio no existía en ninguna parte, así que el QR del carnet llevaba a un 404. El
				// asistente ya avisa si el shortcode no está registrado, así que no rompe instalaciones
				// sin el plugin de socios.
				'verificar-socio'       => array(
					'title' => 'Verificar Socio/a',
					'sc'    => '[convoca_verificar_socio]',
					'req'   => false,
				),
				'verificar-certificado' => array(
					'title' => 'Verificar Certificado',
					'sc'    => '[convoca_verificar_certificado]',
					'req'   => false,
				),
			)
		);
	}

	/**
	 * Shortcodes retirados o fallidos que versiones anteriores del asistente (u
	 * otros diagnósticos) escribieron en las páginas del sistema. Al reparar se
	 * sustituyen por los actuales sin tocar el resto del texto.
	 *
	 * @return array<string, string>
	 */
	private static function legacy_shortcodes(): array {
		return apply_filters(
			'convoca_wizard_legacy_shortcodes',
			array(
				'[mi_panel]' => '[convoca_mi_area]',
			)
		);
	}

	/**
	 * Estado de una página del sistema según su contenido real.
	 *
	 * @param \WP_Post|null $page      Página encontrada por slug.
	 * @param string        $shortcode Shortcode esperado, con corchetes.
	 * @return string 'ok' | 'missing' | 'no_shortcode'
	 */
	private static function page_state( $page, string $shortcode ): string {
		if ( ! $page instanceof \WP_Post ) {
			return 'missing';
		}
		return has_shortcode( (string) $page->post_content, trim( $shortcode, '[]' ) ) ? 'ok' : 'no_shortcode';
	}

	/**
	 * Busca la página de un área del sistema: primero por su slug, si no por su shortcode.
	 *
	 * El asistente solo miraba el slug, así que una instalación cuya página de socio se llame de otra forma
	 * recibía un aviso permanente de que no existía, y al pulsar «Crear páginas» creaba una SEGUNDA página
	 * con el mismo shortcode: dos áreas de socio en el mismo sitio (issue #14). Buscando también por el
	 * shortcode, el asistente reconoce la página esté como esté titulada y deja de duplicarla.
	 *
	 * Solo cuenta lo que ve un visitante: si la única página con ese shortcode está en borrador o en la
	 * papelera, se considera que no está y el asistente la crea publicada.
	 *
	 * @param string $slug      Slug esperado.
	 * @param string $shortcode Shortcode del área, con corchetes.
	 * @return \WP_Post|null
	 */
	private static function buscar_pagina_del_sistema( string $slug, string $shortcode ) {
		$por_slug = get_page_by_path( $slug );
		if ( $por_slug instanceof \WP_Post ) {
			return $por_slug;
		}

		$tag = trim( $shortcode, '[]' );
		if ( '' === $tag ) {
			return null;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'page' AND post_status = 'publish'
				   AND post_content LIKE %s
				 ORDER BY ID ASC
				 LIMIT 1",
				'%[' . $wpdb->esc_like( $tag ) . '%'
			)
		);

		return $id ? get_post( (int) $id ) : null;
	}

	private function step_pages(): void {
		echo '<h2>' . esc_html__( '2. Páginas del Sistema', 'convoca-core' ) . '</h2>';
		$pages = self::system_pages();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'convoca_wizard_create_pages' );
		echo '<input type="hidden" name="action" value="convoca_wizard_create_pages">';
		echo '<table style="width:100%;margin-bottom:20px;">';
		$all_mand       = true;
		$hay_pendientes = false;
		foreach ( $pages as $slug => $info ) {
			$state                     = self::page_state( self::buscar_pagina_del_sistema( $slug, $info['sc'] ), $info['sc'] );
			$tag                       = trim( $info['sc'], '[]' );
			$req                       = ! empty( $info['req'] );
			list( $notes, $pendiente ) = $this->notas_pagina( $tag, $info, $state );
			if ( 'ok' !== $state || $pendiente ) {
				$hay_pendientes = true;
				if ( $req ) {
					$all_mand = false;
				}
			}
			echo '<tr style="border-bottom:1px solid #f1f5f9;"><td style="padding:15px 0;"><strong>' . esc_html( $info['title'] ) . '</strong>';
			if ( $notes ) {
				echo '<br><span style="color:#b32d2e;">' . esc_html( implode( ' ', $notes ) ) . '</span>';
			}
			echo '</td>';
			echo '<td style="text-align:right;">' . ( 'ok' === $state ? '✅' : '⚠' ) . '</td></tr>';
		}
		echo '</table>';
		if ( $hay_pendientes ) {
			submit_button( __( 'Crear o reparar páginas', 'convoca-core' ), 'primary', '', false );
		}
		echo '</form>';

		$this->step_nav( 2, $all_mand );
	}

	/**
	 * Notas de una página del sistema y si sigue pendiente.
	 *
	 * @param string $tag   Shortcode sin corchetes.
	 * @param array<string, mixed> $info  Datos de la página del sistema.
	 * @param string               $state Estado devuelto por `page_state()`.
	 * @return array{0:array<int,string>,1:bool}
	 */
	private function notas_pagina( string $tag, array $info, string $state ): array {
		$notes     = array();
		$pendiente = false;
		if ( 'missing' === $state ) {
			$notes[] = __( 'No existe la página.', 'convoca-core' );
		} elseif ( 'no_shortcode' === $state ) {
			$notes[] = sprintf(
				/* translators: %s: shortcode esperado en la página */
				__( 'Existe, pero su contenido no incluye %s.', 'convoca-core' ),
				$info['sc']
			);
		}
		if ( ! shortcode_exists( $tag ) ) {
			$pendiente = true;
			$notes[]   = sprintf(
				/* translators: 1: module name, 2: shortcode */
				__( 'Falta %1$s: ningún plugin activo registra %2$s.', 'convoca-core' ),
				( self::MODULOS_SHORTCODE[ $tag ] ?? 'el módulo correspondiente' ),
				$info['sc']
			);
		}
		return array( $notes, $pendiente );
	}

	/**
	 * Crea o repara las páginas del sistema y devuelve qué se hizo.
	 *
	 * Separado de `handle_create_pages()` —que exige nonce, permiso y bloqueo, y termina en redirección con
	 * `exit`— para poder probar la lógica de verdad: crear lo que falta, reparar lo que existe sin el shortcode y
	 * **no duplicar** lo que ya está bien (issue #14).
	 *
	 * @return array{creadas:int,reparadas:int,ok:int,faltan:array<string,string>}
	 */
	public function crear_paginas_del_sistema(): array {
		$resumen = array(
			'creadas'   => 0,
			'reparadas' => 0,
			'ok'        => 0,
			'faltan'    => array(),
		);

		foreach ( self::system_pages() as $slug => $info ) {
			$tag = trim( $info['sc'], '[]' );

			// Sin el plugin que registra el shortcode no se publica una página rota:
			// se anota qué módulo falta y se sigue (core#60).
			if ( ! shortcode_exists( $tag ) ) {
				$modulo = ( self::MODULOS_SHORTCODE[ $tag ] ?? 'el módulo correspondiente' );
				\Convoca\Core\Logger::warning(
					sprintf( 'La página %s no se crea: falta %s (shortcode [%s]).', $slug, $modulo, $tag ),
					'Common/SetupWizard'
				);
				$resumen['faltan'][ $slug ] = $modulo;
				continue;
			}

			$page  = self::buscar_pagina_del_sistema( $slug, $info['sc'] );
			$state = self::page_state( $page, $info['sc'] );

			if ( 'ok' === $state ) {
				++$resumen['ok'];
				continue;
			}

			if ( 'missing' === $state ) {
				$page_id = wp_insert_post(
					array(
						'post_title'   => $info['title'],
						'post_name'    => $slug,
						'post_content' => $info['sc'],
						'post_status'  => 'publish',
						'post_type'    => 'page',
					)
				);
				if ( $page_id ) {
					++$resumen['creadas'];
					continue;
				}

				\Convoca\Core\Logger::error(
					sprintf( 'Error creando página %s (wp_insert_post devolvió 0).', $slug ),
					'Common/SetupWizard'
				);
				continue;
			}

			/**
			 * La página existe: `page_state()` solo devuelve 'no_shortcode' cuando
			 * recibió un WP_Post (null da 'missing' y ya salió antes).
			 *
			 * @var \WP_Post $page
			 */

			// La página existe pero le falta el shortcode correcto: se repara sin
			// pisar el texto del autor — primero sustituye shortcodes retirados y,
			// si aún falta, añade el correcto al final.
			$content = (string) $page->post_content;
			$legacy  = self::legacy_shortcodes();
			if ( $legacy ) {
				$content = str_ireplace( array_keys( $legacy ), array_values( $legacy ), $content );
			}
			if ( ! has_shortcode( $content, $tag ) ) {
				$content = trim( $content );
				$content = ( '' === $content ) ? $info['sc'] : $content . "\n\n" . $info['sc'];
			}

			$updated = wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => $content,
				),
				true
			);

			if ( is_wp_error( $updated ) ) {
				\Convoca\Core\Logger::error(
					sprintf( 'Error reparando la página %s: %s', $slug, $updated->get_error_message() ),
					'Common/SetupWizard'
				);
			} else {
				++$resumen['reparadas'];
				\Convoca\Core\Logger::info(
					sprintf( 'Página %s reparada: su contenido ya incluye %s.', $slug, $info['sc'] ),
					'Common/SetupWizard'
				);
			}
		}
		return $resumen;
	}

	public function handle_create_pages(): void {
		check_admin_referer( 'convoca_wizard_create_pages' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'convoca-core' ) );
		}

		if ( ! \Convoca\Core\Utils::acquire_lock( 'convoca_wizard_create_pages', 30 ) ) {
			wp_die( esc_html__( 'Otra operación de creación de páginas está en curso.', 'convoca-core' ) );
		}

		try {
			$this->crear_paginas_del_sistema();
		} finally {
			\Convoca\Core\Utils::release_lock( 'convoca_wizard_create_pages' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=conv-setup-wizard&step=2' ) );
		exit;
	}

	/* ── Step 3: Membership ── */

	private function step_plans(): void {
		// Los planes los aporta el módulo de socios por el filtro `convoca_member_plans`.
		$plans = apply_filters( 'convoca_member_plans', array() );
		// Solo modalidades reales de pago (Numerario/Familiar/Juvenil) — excluye artefactos 'Virtual'.
		$real_mods = array( 'Numerario', 'Familiar', 'Juvenil' );
		$editable  = array();
		foreach ( $plans as $key => $p ) {
			$mod = $p['modalidad'] ?? 'Numerario';
			if ( in_array( $mod, $real_mods, true ) ) {
				$editable[ $key ] = $p;
			}
		}
		?>
		<h2><?php esc_html_e( '3. Planes de Membresía', 'convoca-core' ); ?></h2>
		<?php if ( empty( $editable ) ) : ?>
			<p>⚠ <?php esc_html_e( 'No se han detectado planes. Activa Convoca Members para configurarlos.', 'convoca-core' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Marca los planes disponibles, edita su nombre, modalidad y precio anual:', 'convoca-core' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'convoca_wizard_save' ); ?>
				<input type="hidden" name="action" value="convoca_wizard_save">
				<input type="hidden" name="wizard_step" value="3">
				<table class="widefat striped" style="max-width:1000px;">
					<thead>
						<tr>
							<th style="width:45px;"><?php esc_html_e( 'Activo', 'convoca-core' ); ?></th>
							<th><?php esc_html_e( 'Nombre visible', 'convoca-core' ); ?></th>
							<th style="width:140px;"><?php esc_html_e( 'ID corto', 'convoca-core' ); ?></th>
							<th style="width:125px;"><?php esc_html_e( 'Modalidad', 'convoca-core' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Precio (€)', 'convoca-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $editable as $key => $p ) : ?>
						<?php
						$checked = ( isset( $p['active'] ) && false === $p['active'] ) ? false : true;
						$mod     = $p['modalidad'] ?? 'Numerario';
						$p_label = $p['label'] ?? $key;
						// Los defaults incluyen el emoji al inicio del label ("🥉 Bronce").
						// Si además existe el campo emoji separado, lo anteponemos.
						$p_emoji_sep = $p['emoji'] ?? '';
						if ( '' !== $p_emoji_sep && ! str_starts_with( $p_label, $p_emoji_sep ) ) {
							$p_label = $p_emoji_sep . ' ' . $p_label;
						}
						?>
						<tr>
							<td><input type="checkbox" name="convoca_plans[<?php echo esc_attr( $key ); ?>][active]" value="1" <?php checked( $checked ); ?>></td>
							<td>
								<input type="text" name="convoca_plans[<?php echo esc_attr( $key ); ?>][label]" value="<?php echo esc_attr( $p_label ); ?>" class="regular-text" style="width:100%;">
							</td>
							<td>
								<input type="text" name="convoca_plans[<?php echo esc_attr( $key ); ?>][slug]" value="<?php echo esc_attr( $key ); ?>" style="width:100%;" pattern="[a-z0-9-]+" title="<?php esc_attr_e( 'Solo minúsculas, números y guiones', 'convoca-core' ); ?>">
							</td>
							<td>
								<select name="convoca_plans[<?php echo esc_attr( $key ); ?>][modalidad]" style="width:100%;">
									<?php foreach ( $real_mods as $rm ) : ?>
										<option value="<?php echo esc_attr( $rm ); ?>" <?php selected( $mod, $rm ); ?>><?php echo esc_html( $rm ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><input type="number" step="0.01" min="0" name="convoca_plans[<?php echo esc_attr( $key ); ?>][price]" value="<?php echo esc_attr( $p['price'] ?? 0 ); ?>" style="width:100%;"></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p style="margin-top:15px;">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar planes', 'convoca-core' ); ?></button>
				</p>
			</form>
			<p style="color:#64748b;font-size:13px;"><?php esc_html_e( 'Los planes se guardan en Convoca Members (Ajustes → Miembros → Planes) y se aplican al formulario de alta.', 'convoca-core' ); ?></p>
		<?php endif; ?>
		<?php $this->step_nav( 3, ! empty( $editable ) ); ?>
		<?php
	}

	/* ── Step 4: Redsys ── */

	private function step_redsys(): void {
		$settings = get_option( 'convoca_gateway_settings', array() );
		?>
		<h2><?php esc_html_e( '4. Configuración de Redsys', 'convoca-core' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'convoca_wizard_save' ); ?>
			<input type="hidden" name="action" value="convoca_wizard_save">
			<input type="hidden" name="wizard_step" value="4">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="merchant_code"><?php esc_html_e( 'Merchant Code', 'convoca-core' ); ?></label></th>
					<td><input type="text" id="merchant_code" name="merchant_code" class="regular-text" value="<?php echo esc_attr( $settings['merchant_code'] ?? '' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="secret_key"><?php esc_html_e( 'Secret Key', 'convoca-core' ); ?></label></th>
					<td>
						<input type="password" id="secret_key" name="secret_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( ! empty( $settings['secret_key'] ) ? __( 'Configurada — déjalo vacío para conservarla', 'convoca-core' ) : __( 'Sin configurar', 'convoca-core' ) ); ?>">
						<?php if ( ! empty( $settings['secret_key'] ) ) : ?>
							<p class="description"><?php esc_html_e( 'La clave está guardada. No se muestra en la página.', 'convoca-core' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Guardar', 'convoca-core' ) ); ?>
		</form>
		<?php
		$this->step_nav( 4, true );
	}

	/* ── Step 5: Turnos ── */

	private function step_turnos(): void {
		?>
		<h2><?php esc_html_e( '5. Convoca Shifts', 'convoca-core' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'convoca_wizard_save' ); ?>
			<input type="hidden" name="action" value="convoca_wizard_save">
			<input type="hidden" name="wizard_step" value="5">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="convoca_apertura"><?php esc_html_e( 'Hora de apertura', 'convoca-core' ); ?></label></th>
					<td><input type="time" id="convoca_apertura" name="convoca_apertura" value="<?php echo esc_attr( get_option( 'convoca_shifts_hora_apertura', '09:00' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="convoca_cierre"><?php esc_html_e( 'Hora de cierre', 'convoca-core' ); ?></label></th>
					<td><input type="time" id="convoca_cierre" name="convoca_cierre" value="<?php echo esc_attr( get_option( 'convoca_shifts_hora_cierre', '22:00' ) ); ?>"></td>
				</tr>
			</table>
			<?php submit_button( __( 'Guardar', 'convoca-core' ) ); ?>
		</form>
		<?php
		$this->step_nav( 5, true );
	}

	/* ── Step 6: Ecosystem ── */

	private function step_ecosystem(): void {
		// Detección robusta de módulos: usa is_plugin_active() con las rutas reales
		// (las clases PHP varían entre versiones; la ruta del plugin es estable).
		$hc_module_active = static function ( string $slug ): bool {
			return is_plugin_active( "convoca-{$slug}/convoca-{$slug}.php" );
		};
		$modules          = array(
			'members'   => array(
				'label' => __( 'Convoca Members', 'convoca-core' ),
				'desc'  => __( 'Fichas de socios, cuotas, carnets digitales y área personal.', 'convoca-core' ),
				'check' => $hc_module_active( 'members' ),
			),
			'enroll'    => array(
				'label' => __( 'Convoca Enroll', 'convoca-core' ),
				'desc'  => __( 'Inscripciones a actividades, listas de espera y asistencia.', 'convoca-core' ),
				'check' => $hc_module_active( 'enroll' ),
			),
			'gateway'   => array(
				'label' => __( 'Convoca Gateway', 'convoca-core' ),
				'desc'  => __( 'Cobro de cuotas con tarjeta o Bizum vía Redsys.', 'convoca-core' ),
				'check' => $hc_module_active( 'gateway' ),
			),
			'shifts'    => array(
				'label' => __( 'Convoca Shifts', 'convoca-core' ),
				'desc'  => __( 'Turnos de voluntariado con calendario y check-in.', 'convoca-core' ),
				'check' => $hc_module_active( 'shifts' ),
			),
			'publisher' => array(
				'label' => __( 'Convoca Publisher', 'convoca-core' ),
				'desc'  => __( 'Publica en 7 redes sociales desde una sola entrada.', 'convoca-core' ),
				'check' => $hc_module_active( 'publisher' ),
			),
			'assistant' => array(
				'label' => __( 'Convoca Assistant', 'convoca-core' ),
				'desc'  => __( 'Asistente conversacional local, sin IA, sin enviar datos.', 'convoca-core' ),
				'check' => $hc_module_active( 'assistant' ),
			),
		);
		?>
		<h2><?php esc_html_e( '6. El Ecosistema Convoca', 'convoca-core' ); ?></h2>
		<?php if ( isset( $_GET['theme_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo feedback visual ?>
		<div style="margin:14px 0;padding:12px 16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;color:#065f46;font-weight:600;">
			✓ <?php esc_html_e( 'Tema de los documentos guardado.', 'convoca-core' ); ?>
		</div>
		<?php endif; ?>
		<p style="color:#64748b;">
			<?php esc_html_e( 'Cada módulo es un plugin independiente: funciona solo o en conjunto con el resto. Todo es open source y los datos viven en tu propia web.', 'convoca-core' ); ?>
		</p>
		<div style="margin:24px 0;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
			<?php foreach ( $modules as $slug => $m ) : ?>
				<div style="display:flex;align-items:center;gap:14px;padding:14px 18px;border-bottom:1px solid #f1f5f9;">
					<span style="font-size:18px;width:24px;text-align:center;"><?php echo $m['check'] ? '✅' : '⬜'; ?></span>
					<div style="flex:1;">
						<strong style="color:#1e293b;"><?php echo esc_html( $m['label'] ); ?></strong>
						<div style="font-size:13px;color:#64748b;"><?php echo esc_html( $m['desc'] ); ?></div>
					</div>
					<span style="font-size:12px;font-weight:600;padding:4px 10px;border-radius:20px;background:<?php echo $m['check'] ? '#ecfdf5' : '#f8fafc'; ?>;color:<?php echo $m['check'] ? '#059669' : '#94a3b8'; ?>;">
						<?php echo $m['check'] ? esc_html__( 'Activo', 'convoca-core' ) : esc_html__( 'No instalado', 'convoca-core' ); ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
		<p style="color:#64748b;">
			<?php esc_html_e( '💡 Importar tus socios actuales: ve a Miembros → Importar CSV y arrastra tu hoja de Excel. En segundos tendrás todas las fichas digitales.', 'convoca-core' ); ?>
		</p>
		<p style="color:#64748b;">
			<?php esc_html_e( '¿Necesitas instalar algún módulo? Encuéntralos en WordPress.org o en getconvoca.app — los módulos base son gratuitos para siempre.', 'convoca-core' ); ?>
		</p>
		<hr style="border:none;border-top:1px solid #e2e8f0;margin:28px 0;">
		<h3 style="color:#1d2327;margin:0 0 6px;"><?php esc_html_e( 'Tema de los documentos', 'convoca-core' ); ?></h3>
		<p style="color:#64748b;margin:0 0 16px;">
			<?php esc_html_e( 'Elige el estilo por defecto de carnets, certificados y emails transaccionales. Podrás cambiarlo después en Ajustes → Documentos.', 'convoca-core' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 8px;">
			<?php wp_nonce_field( 'convoca_wizard_save' ); ?>
			<input type="hidden" name="action" value="convoca_wizard_save">
			<input type="hidden" name="wizard_step" value="6">
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Tema de los documentos', 'convoca-core' ); ?></legend>
				<label style="display:inline-flex;align-items:center;gap:8px;margin-right:22px;cursor:pointer;">
					<input type="radio" name="document_theme" value="light" <?php checked( \Convoca\Core\Utils::get_document_theme(), 'light' ); ?>>
					<span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#fff;border:2px solid #1d2327;"></span>
					<?php esc_html_e( 'Claro (por defecto)', 'convoca-core' ); ?>
				</label>
				<label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
					<input type="radio" name="document_theme" value="dark" <?php checked( \Convoca\Core\Utils::get_document_theme(), 'dark' ); ?>>
					<span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#1d2327;border:2px solid #1d2327;"></span>
					<?php esc_html_e( 'Oscuro', 'convoca-core' ); ?>
				</label>
			</fieldset>
			<p style="margin-top:14px;">
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Guardar tema', 'convoca-core' ); ?></button>
			</p>
		</form>
		<?php
		$this->step_nav( 6, true );
	}

	/* ── Step 7: Summary ── */

	private function step_summary(): void {
		$status = $this->get_completion_status();
		?>
		<h2><?php esc_html_e( '7. Finalización', 'convoca-core' ); ?></h2>

		<div style="margin:30px 0;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">

			<?php
			$rows = $this->summary_rows();
			foreach ( $rows as $r ) :
				$ok  = $r['ok'];
				$ico = $ok ? '✓' : '⚠';
				$col = $ok ? '#10b981' : '#f59e0b';
				?>
				<div style="display:flex;align-items:flex-start;gap:15px;padding:16px 18px;background:<?php echo $ok ? '#ffffff' : '#fffbeb'; ?>;border-bottom:1px solid #f1f5f9;">
					<span style="font-size:18px;line-height:1.4;color:<?php echo esc_attr( $col ); ?>;"><?php echo esc_html( $ico ); ?></span>
					<div style="flex:1;">
						<strong style="color:#1e293b;"><?php echo esc_html( $r['title'] ); ?></strong>
						<div style="margin-top:4px;color:#475569;font-size:13px;line-height:1.6;">
							<?php
							foreach ( $r['detail'] as $line ) {
								echo '<div>' . esc_html( $line ) . '</div>';
							}
							if ( ! $ok && ! empty( $r['missing'] ) ) {
								echo '<div style="color:#b45309;margin-top:2px;">⚠ ' . esc_html( $r['missing'] ) . '</div>';
							}
							?>
						</div>
					</div>
				</div>
			<?php endforeach; ?>

		</div>

		<?php if ( $status['is_ready'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:15px;">
				<?php wp_nonce_field( 'convoca_wizard_complete' ); ?>
				<input type="hidden" name="action" value="convoca_wizard_complete">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Finalizar configuración', 'convoca-core' ); ?></button>
			</form>
		<?php else : ?>
			<p>⚠ <?php esc_html_e( 'Faltan requisitos obligatorios. Revisa los pasos marcados en ámbar.', 'convoca-core' ); ?></p>
		<?php endif; ?>
		<?php $this->step_nav( 7, true ); ?>
		<?php
	}

	/**
	 * Construye las filas del resumen: un bloque por paso del asistente.
	 *
	 * @return array<int, array<string, mixed>> Cada fila: title, ok, detail[], missing.
	 */
	private function summary_rows(): array {
		global $wpdb;
		$rows = array();

		// ── 1. Infraestructura ──
		$tables_ok = true;
		foreach ( array( 'convoca_logs', 'convoca_locks' ) as $t ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}{$t}'" ) !== $wpdb->prefix . $t ) {
				$tables_ok = false;
			}
		}
		$rows['1'] = array(
			'title'   => __( '1. Infraestructura', 'convoca-core' ),
			'ok'      => $tables_ok && class_exists( '\Convoca\Core\Utils' ),
			'detail'  => array(
				class_exists( '\Convoca\Core\Utils' ) ? __( 'Convoca Core activo.', 'convoca-core' ) : __( 'Convoca Core NO activo.', 'convoca-core' ),
				$tables_ok ? __( 'Tablas de base de datos creadas.', 'convoca-core' ) : __( 'Faltan tablas de base de datos.', 'convoca-core' ),
			),
			'missing' => $tables_ok ? '' : __( 'Ejecuta el paso 1 para crear la infraestructura.', 'convoca-core' ),
		);

		// ── 2. Páginas ──
		$pages_ok   = true;
		$pages_line = array();
		foreach ( self::system_pages() as $slug => $info ) {
			$state = self::page_state( self::buscar_pagina_del_sistema( $slug, $info['sc'] ), $info['sc'] );
			if ( 'ok' !== $state ) {
				$pages_ok = false;
			}
			$mark         = ( 'ok' === $state ) ? '✅' : '⚠';
			$pages_line[] = $mark . ' ' . $info['title'];
		}
		$rows['2'] = array(
			'title'   => __( '2. Páginas del Sistema', 'convoca-core' ),
			'ok'      => $pages_ok,
			'detail'  => $pages_line,
			'missing' => $pages_ok ? '' : __( 'Crea las páginas pendientes en el paso 2.', 'convoca-core' ),
		);

		// ── 3. Planes de membresía ──
		$plans        = apply_filters( 'convoca_member_plans', array() );
		$real_mods    = array( 'Numerario', 'Familiar', 'Juvenil' );
		$active_plans = array();
		foreach ( $plans as $key => $p ) {
			$mod = $p['modalidad'] ?? 'Numerario';
			if ( ! in_array( $mod, $real_mods, true ) ) {
				continue; // Selectores de modalidad, no planes de cobro.
			}
			$is_active = ! isset( $p['active'] ) || false !== $p['active'];
			if ( $is_active ) {
				$price          = isset( $p['price'] ) ? (float) $p['price'] : 0;
				$active_plans[] = ( $p['label'] ?? $key ) . ' · ' . number_format_i18n( $price, 2 ) . ' €';
			}
		}
		$rows['3'] = array(
			'title'   => __( '3. Planes de Membresía', 'convoca-core' ),
			'ok'      => ! empty( $active_plans ),
			'detail'  => empty( $active_plans )
				? array( __( 'Sin planes activos.', 'convoca-core' ) )
				: array_merge(
					array( /* translators: %d: número de planes activos */ sprintf( __( '%d planes activos:', 'convoca-core' ), count( $active_plans ) ) ),
					$active_plans
				),
			'missing' => empty( $active_plans ) ? __( 'Activa al menos un plan en el paso 3.', 'convoca-core' ) : '',
		);

		// ── 4. Redsys / Pagos ──
		$gw        = get_option( 'convoca_gateway_settings', array() );
		$mc        = $gw['merchant_code'] ?? '';
		$gw_ok     = ! empty( $mc );
		$rows['4'] = array(
			'title'   => __( '4. Pagos (Redsys)', 'convoca-core' ),
			'ok'      => $gw_ok,
			'detail'  => array( $gw_ok ? __( 'Merchant Code configurado.', 'convoca-core' ) : __( 'Merchant Code vacío.', 'convoca-core' ) ),
			'missing' => $gw_ok ? '' : __( 'Completa la configuración de Redsys en el paso 4.', 'convoca-core' ),
		);

		// ── 5. Turnos ──
		$ap        = get_option( 'convoca_shifts_hora_apertura', '' );
		$ci        = get_option( 'convoca_shifts_hora_cierre', '' );
		$rows['5'] = array(
			'title'   => __( '5. Turnos de Voluntariado', 'convoca-core' ),
			'ok'      => ! empty( $ap ) && ! empty( $ci ),
			'detail'  => array( sprintf( /* translators: 1: opening time, 2: closing time. */ __( 'Horario del centro: %1$s – %2$s', 'convoca-core' ), $ap ?: '--:--', $ci ?: '--:--' ) ),
			'missing' => ( empty( $ap ) || empty( $ci ) ) ? __( 'Define el horario en el paso 5.', 'convoca-core' ) : '',
		);

		// ── 6. Ecosistema de módulos ──
		$hc_module_active = static function ( string $slug ): bool {
			return is_plugin_active( "convoca-{$slug}/convoca-{$slug}.php" );
		};
		$mod_defs         = array(
			'members'   => __( 'Convoca Members', 'convoca-core' ),
			'enroll'    => __( 'Convoca Enroll', 'convoca-core' ),
			'gateway'   => __( 'Convoca Gateway', 'convoca-core' ),
			'shifts'    => __( 'Convoca Shifts', 'convoca-core' ),
			'publisher' => __( 'Convoca Publisher', 'convoca-core' ),
			'assistant' => __( 'Convoca Assistant', 'convoca-core' ),
		);
		$active_mods      = array();
		foreach ( $mod_defs as $slug => $label ) {
			if ( $hc_module_active( $slug ) ) {
				$active_mods[] = $label;
			}
		}
		$all_active = count( $active_mods ) === count( $mod_defs );
		$rows['6']  = array(
			'title'   => __( '6. Ecosistema Convoca', 'convoca-core' ),
			'ok'      => $all_active,
			'detail'  => array(
				$all_active
					? __( 'Los 6 módulos están instalados y activos.', 'convoca-core' )
					/* translators: %d: número de módulos activos de 6 */
					: sprintf( __( '%d de 6 módulos activos.', 'convoca-core' ), count( $active_mods ) ),
				$all_active ? '' : __( 'Faltan: ', 'convoca-core' ) . implode( ', ', array_diff( array_values( $mod_defs ), $active_mods ) ),
			),
			'missing' => $all_active ? '' : __( 'Activa los módulos restantes en el paso 6.', 'convoca-core' ),
		);

		return $rows;
	}

	/**
	 * Estado de finalización del asistente.
	 *
	 * @return array<string, mixed>
	 */
	private function get_completion_status(): array {
		return array( 'is_ready' => $this->is_config_complete() );
	}

	public function handle_save(): void {
		check_admin_referer( 'convoca_wizard_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'convoca-core' ) );
		}
		// Sin `isset` era un aviso de PHP en cada guardado con el campo ausente, y `(int) null` deja
		// el paso en 0 sin decir nada (core#138).
		$step = isset( $_POST['wizard_step'] ) ? absint( wp_unslash( $_POST['wizard_step'] ) ) : 0;
		if ( $step === 3 ) {
			$procesado = $this->procesar_planes( isset( $_POST['convoca_plans'] ) ? (array) wp_unslash( $_POST['convoca_plans'] ) : array() );

			if ( '' !== $procesado['colision'] ) {
				add_settings_error( 'convoca_wizard', 'slug_collision', sprintf( /* translators: %s: slug en conflicto */ __( 'El ID corto «%s» ya está en uso. Elige otro.', 'convoca-core' ), $procesado['colision'] ), 'error' );
				set_transient( 'convoca_wizard_plans_notice', __( 'No se guardó: el ID corto introducido ya existe.', 'convoca-core' ), 30 );
				wp_safe_redirect( admin_url( 'admin.php?page=conv-setup-wizard&step=3&plans_error=1' ) );
				exit;
			}

			if ( null !== $procesado['planes'] ) {
				if ( ! empty( $procesado['movimientos'] ) && function_exists( 'update_post_meta' ) ) {
					global $wpdb;
					foreach ( $procesado['movimientos'] as $old => $new ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migración puntual de metas.
						$wpdb->query(
							$wpdb->prepare(
								"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key IN ('_convoca_plan','_convoca_sub_plan') AND meta_value = %s",
								$new,
								$old
							)
						);
					}
				}

				update_option( 'convoca_members_plans', $procesado['planes'] );
			}
		}
		if ( $step === 4 ) {
			\Convoca\Core\convoca_wizard_guardar_redsys( (array) wp_unslash( $_POST ) );
		}
		if ( $step === 5 ) {
			if ( isset( $_POST['convoca_apertura'], $_POST['convoca_cierre'] ) ) {
				update_option( 'convoca_shifts_hora_apertura', sanitize_text_field( wp_unslash( $_POST['convoca_apertura'] ) ) );
				update_option( 'convoca_shifts_hora_cierre', sanitize_text_field( wp_unslash( $_POST['convoca_cierre'] ) ) );
			}
		}
		if ( $step === 6 && isset( $_POST['document_theme'] ) ) {
			// Tema de documentos (claro/oscuro) guardado desde el paso 6 (Ecosistema).
			$theme = sanitize_key( wp_unslash( $_POST['document_theme'] ) );
			\Convoca\Core\Utils::set_document_theme( $theme );
			set_transient( 'convoca_wizard_theme_saved', 1, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=conv-setup-wizard&step=6&theme_saved=1' ) );
			exit;
		}
		update_option( self::PROGRESS_OPTION, $step + 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=conv-setup-wizard&step=' . ( $step + 1 ) ) );
		exit;
	}

	/**
	 * Los planes del paso 3, procesados sin escribir: qué queda activo, qué slugs se mueven y si hay colisión.
	 *
	 * Se separa de `handle_save()` (nonce, permiso, redirección y `exit`) porque aquí están las reglas que importan:
	 * un checkbox desmarcado desactiva (no borra), un slug repetido **no** se guarda, y un selector de modalidad no
	 * se toca.
	 *
	 * @param array<string, mixed> $post Datos del formulario para los planes.
	 * @return array<string, mixed>
	 */
	private function procesar_planes( array $post ): array {
		$plans = apply_filters( 'convoca_member_plans', array() );
		if ( array() === $plans ) {
			return array(
				'planes'      => null,
				'movimientos' => array(),
				'colision'    => '',
			);
		}

		$real_mods  = array( 'Numerario', 'Familiar', 'Juvenil' );
		$new_plans  = array();
		$slug_moves = array();
		// Selectores internos: reservados para que un plan no los pise.
		$used_slugs = array( 'familiar', 'juvenil' );
		$collision  = '';

		foreach ( $plans as $key => $plan ) {
			$mod = $plan['modalidad'] ?? 'Numerario';
			if ( ! in_array( $mod, $real_mods, true ) ) {
				// Selectores de modalidad: intactos.
				$new_plans[ $key ] = $plan;
				continue;
			}
			if ( ! isset( $post[ $key ] ) ) {
				// Checkbox desmarcado: el campo no viaja → se desactiva, no se borra.
				$plan['active']    = false;
				$new_plans[ $key ] = $plan;
				continue;
			}

			$data     = $post[ $key ];
			$new_slug = isset( $data['slug'] ) ? sanitize_key( $data['slug'] ) : $key;
			if ( '' === $new_slug ) {
				$new_slug = $key;
			}
			if ( $new_slug !== $key ) {
				if ( in_array( $new_slug, $used_slugs, true ) || isset( $new_plans[ $new_slug ] ) || isset( $plans[ $new_slug ] ) ) {
					$collision = $new_slug;
					break;
				}
				$slug_moves[ $key ] = $new_slug;
			}
			$used_slugs[] = $new_slug;

			$plan['active'] = ! empty( $data['active'] );
			if ( isset( $data['label'] ) ) {
				$plan['label'] = sanitize_text_field( $data['label'] );
			}
			if ( isset( $data['modalidad'] ) && in_array( $data['modalidad'], $real_mods, true ) ) {
				$plan['modalidad'] = $data['modalidad'];
			}
			if ( isset( $data['price'] ) && is_numeric( $data['price'] ) ) {
				$plan['price'] = (float) $data['price'];
			}
			$new_plans[ $new_slug ] = $plan;
		}

		return array(
			'planes'      => $new_plans,
			'movimientos' => $slug_moves,
			'colision'    => $collision,
		);
	}

	public function handle_complete(): void {
		check_admin_referer( 'convoca_wizard_complete' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'convoca-core' ) );
		}
		update_option( self::COMPLETED_OPTION, 1 );
		delete_option( self::PROGRESS_OPTION );
		wp_safe_redirect( admin_url() );
		exit;
	}

	private function step_nav( int $current, bool $can_continue ): void {
		echo '<div style="margin-top:35px;display:flex;justify-content:space-between;">';
		if ( $current > 1 ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=conv-setup-wizard&step=' . ( $current - 1 ) ) ) . '" class="button button-secondary">' . esc_html__( 'Anterior', 'convoca-core' ) . '</a>';
		} else {
			echo '<div></div>';
		}
		if ( $can_continue && $current < 7 ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=conv-setup-wizard&step=' . ( $current + 1 ) ) ) . '" class="button button-primary">' . esc_html__( 'Siguiente', 'convoca-core' ) . '</a>';
		}
		echo '</div>';
	}
}

/**
 * Guarda el paso 4 (Redsys) sin pisar la clave si el campo llega vacío.
 *
 * El campo va vacío a propósito: así la clave no viaja en el HTML en cada carga ni queda en el
 * autocompletado (core#106). Vive fuera de la clase para no engordar su lista de métodos.
 *
 * @param array<string, mixed> $datos Datos del formulario.
 * @return void
 */
function convoca_wizard_guardar_redsys( array $datos ): void {
	$settings                  = get_option( 'convoca_gateway_settings', array() );
	$settings['merchant_code'] = sanitize_text_field( (string) ( $datos['merchant_code'] ?? '' ) );

	$nueva_clave = sanitize_text_field( (string) ( $datos['secret_key'] ?? '' ) );

	if ( '' !== $nueva_clave ) {
		$settings['secret_key'] = $nueva_clave;
	}

	update_option( 'convoca_gateway_settings', $settings );
}
