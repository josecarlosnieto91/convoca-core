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

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ── Admin Dashboard ─────────────────────────────────── */
add_action( 'admin_menu', 'Convoca\Core\convoca_register_global_menu' );

// La cola de correo se da de alta como submenú y `convoca_menu_sistema()` la mueve a «Sistema».
add_action(
	'admin_menu',
	static function (): void {
		\Convoca\Core\Admin\Cola_De_Correo::menu();
	}
);
function convoca_register_global_menu(): void {
	add_menu_page(
		'Convoca',
		'Convoca',
		'view_reports',
		'convoca-core',
		'Convoca\Core\convoca_health_page',
		'dashicons-admin-site-alt3',
		3
	);

	add_submenu_page(
		'convoca-core',
		__( 'Salud del Sistema', 'convoca-core' ),
		__( 'Salud del Sistema', 'convoca-core' ),
		'manage_options',
		'convoca-core',
		'Convoca\Core\convoca_health_page'
	);

	// El submenu 'conv-setup-wizard' se registra desde Admin_Setup_Wizard.
	add_submenu_page(
		'convoca-core',
		__( 'Panel de Control', 'convoca-core' ),
		__( 'Panel de Control', 'convoca-core' ),
		'view_reports',
		'conv-dashboard',
		'Convoca\Core\convoca_dashboard_page'
	);

	add_submenu_page(
		'convoca-core',
		__( 'Registros del Sistema', 'convoca-core' ),
		__( 'Registros', 'convoca-core' ),
		'common_view_logs',
		'conv-logs-central',
		'Convoca\Core\convoca_logs_page'
	);
}

/* ── Sistema: las pantallas que se abren cuatro veces al año ──────────────────── */
add_action( 'admin_menu', 'Convoca\Core\convoca_menu_sistema', 999 );
/**
 * Agrupa las pantallas de mantenimiento en un solo submenú (core#149).
 *
 * El primer nivel de «Convoca» mezclaba el día a día con siete pantallas de sistema
 * (Salud, Notificaciones, Asistente, Copia, Desinstalación, Sitio y Licencia). Se quedan
 * Panel de Control y Registros; el resto vive detrás de «Sistema».
 *
 * **Cómo se ocultan las pantallas** (core#162): cada pantalla de mantenimiento se registra
 * con padre `''` (página oculta de WordPress), así que nunca entra en el submenú de
 * «Convoca». Antes se registraban bajo `convoca-core` y se quitaban con
 * `remove_submenu_page()`; en WordPress 7.2 eso rompía la URL: `get_admin_page_parent()`
 * busca el slug en `$submenu`, no lo encontraba y `wp_admin_page_exists()` pedía el gancho
 * `admin_page_<slug>` cuando la página estaba registrada en `convoca_page_<slug>` → 404.
 * Aquí solo sale del submenú «Salud» (`convoca-core`), que es el propio menú de primer
 * nivel y se resuelve por `$menu` aunque no esté en `$submenu`.
 *
 * Va a prioridad 999 porque las pantallas las registran varios ficheros y plugins, pero
 * solo añade el índice «Sistema».
 */
function convoca_menu_sistema(): void {
	// Las pantallas de mantenimiento se registran ocultas (padre `''`), así que no están en
	// `$submenu['convoca-core']`. Solo sale del submenú «Salud», que es el propio slug del
	// menú de primer nivel y se resuelve por `$menu` aunque no esté en `$submenu`.
	remove_submenu_page( 'convoca-core', 'convoca-core' );

	add_submenu_page(
		'convoca-core',
		__( 'Sistema', 'convoca-core' ),
		__( 'Sistema', 'convoca-core' ),
		'manage_options',
		'conv-sistema',
		'Convoca\Core\convoca_sistema_page'
	);
}

/**
 * Página índice del submenú «Sistema».
 */
function convoca_sistema_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
	}

	$pantallas = array(
		'conv-dashboard'                  => array( __( 'Panel de Control', 'convoca-core' ), __( 'Socios, altas, inscripciones e ingresos de un vistazo.', 'convoca-core' ) ),
		'conv-logs-central'               => array( __( 'Registros', 'convoca-core' ), __( 'Lo que ha hecho el sistema, con su contexto.', 'convoca-core' ) ),
		'convoca-core'                    => array( __( 'Salud del Sistema', 'convoca-core' ), __( 'Diagnóstico de los plugins y las tablas.', 'convoca-core' ) ),
		'conv-notificaciones'             => array( __( 'Notificaciones', 'convoca-core' ), __( 'Avisos enviados a los administradores.', 'convoca-core' ) ),
		'conv-setup-wizard'               => array( __( 'Asistente de configuración', 'convoca-core' ), __( 'Primeros pasos del sitio.', 'convoca-core' ) ),
		'conv-backup'                     => array( __( 'Copia de Seguridad', 'convoca-core' ), __( 'Exportar, importar y mantener los datos.', 'convoca-core' ) ),
		\Convoca\Core\Site_Settings::PAGE => array( __( 'Sitio', 'convoca-core' ), __( 'Identidad del sitio y claves heredadas.', 'convoca-core' ) ),
		'convoca-uninstall'               => array( __( 'Desinstalación', 'convoca-core' ), __( 'Qué se borra al desinstalar Convoca.', 'convoca-core' ) ),
		'conv-mail-queue'                 => array( __( 'Cola de correo', 'convoca-core' ), __( 'Correos que fallaron y esperan reintento.', 'convoca-core' ) ),
	);

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Sistema', 'convoca-core' ) . '</h1>';
	echo '<p>' . esc_html__( 'Pantallas de mantenimiento. Se tocan poco: por eso no ocupan el menú del día a día.', 'convoca-core' ) . '</p>';
	echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:20px;">';

	foreach ( $pantallas as $slug => $datos ) {
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;">';
		echo '<h2 style="margin:0 0 6px;font-size:15px;"><a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $datos[0] ) . '</a></h2>';
		echo '<p style="margin:0;color:#50575e;">' . esc_html( $datos[1] ) . '</p>';
		echo '</div>';
	}

	echo '</div>';
	echo '</div>';
}


/**
 * Consolidated System Health page.
 */
function convoca_health_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
	}

	$force = isset( $_GET['force'] ) && $_GET['force'] === '1';

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Salud del Sistema Convoca', 'convoca-core' ) . '</h1>';
	echo '<p>' . esc_html__( 'Diagnóstico consolidado de todos los plugins del ecosistema.', 'convoca-core' ) . '</p>';
	echo '<p><a href="' . esc_url( add_query_arg( 'force', '1' ) ) . '" class="convoca-btn convoca-btn-outline">🔄 ' . esc_html__( 'Forzar comprobación', 'convoca-core' ) . '</a></p>';
	echo '<hr>';

	// El diagnóstico lo aportan los módulos por el filtro `convoca_system_checks` (System_Checks).
	// Aquí ya no se nombra ni una clase de otro plugin: si un módulo no aporta, System_Checks avisa.
	$all_checks = \Convoca\Core\System_Checks::recoger( $force );

	// ── Common self-check ──
	$all_checks[] = array(
		'title'   => __( 'Convoca Core — Versión', 'convoca-core' ),
		'status'  => 'ok',
		'message' => 'v' . CONVOCA_COMMON_VERSION,
	);
	$all_checks[] = array(
		'title'   => __( 'Convoca Core — Nivel de log', 'convoca-core' ),
		'status'  => 'ok',
		'message' => sprintf(
			/* translators: %s: configured log level */
			__( 'Nivel: %s (opción convoca_log_level, solo lectura).', 'convoca-core' ),
			strtoupper( \Convoca\Core\Logger::get_log_level() )
		),
	);
	global $wpdb;
	$tables = array( 'convoca_logs', 'convoca_locks', 'convoca_webhook_retries' );
	foreach ( $tables as $t ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- SHOW TABLES LIKE requires a literal string, prepare() percent-escapes break it
		$exists       = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $t ) ) === $wpdb->prefix . $t;
		$all_checks[] = array(
			/* translators: %s: database table name */
			'title'   => sprintf( __( 'Tabla %s', 'convoca-core' ), $t ),
			'status'  => $exists ? 'ok' : 'error',
			'message' => $exists ? __( 'OK', 'convoca-core' ) : __( 'No encontrada. Desactiva y reactiva Convoca Core.', 'convoca-core' ),
		);
	}

	\Convoca\Core\Utils::render_diagnostic_panel( $all_checks, __( 'Diagnóstico completo del ecosistema', 'convoca-core' ) );

	echo '</div>';
}

// Notifications list page.
add_action( 'admin_menu', 'Convoca\Core\convoca_notifications_menu' );
function convoca_notifications_menu(): void {
	// Oculta (padre ''): se llega desde el índice «Sistema»; así la URL resuelve en WP 7.2
	// (core#162). Registrarla bajo `convoca-core` y quitarla del submenú daba 404.
	add_submenu_page(
		'',
		__( 'Notificaciones', 'convoca-core' ),
		__( 'Notificaciones', 'convoca-core' ),
		'manage_options',
		'conv-notificaciones',
		'Convoca\Core\convoca_notifications_page'
	);
}

function convoca_notifications_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
	}
	$all      = get_user_meta( get_current_user_id(), Notifications::META_KEY, true ) ?: array();
	$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	$per_page = 20;
	$total    = count( $all );
	$items    = array_slice( $all, ( $paged - 1 ) * $per_page, $per_page );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Notificaciones', 'convoca-core' ); ?></h1>
		<p><?php printf( /* translators: %d: total number of notifications. */ esc_html__( 'Total: %d notificaciones', 'convoca-core' ), (int) $total ); ?></p>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'Tipo', 'convoca-core' ); ?></th><th scope="col"><?php esc_html_e( 'Mensaje', 'convoca-core' ); ?></th><th scope="col"><?php esc_html_e( 'Fecha', 'convoca-core' ); ?></th><th scope="col"><?php esc_html_e( 'Estado', 'convoca-core' ); ?></th></tr></thead>
			<tbody>
				<?php if ( empty( $items ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No hay notificaciones.', 'convoca-core' ); ?></td></tr>
					<?php
				else :
					foreach ( $items as $n ) :
						$tipo = match ( $n['type'] ?? 'info' ) {
							'success' => array( '✅', __( 'Éxito', 'convoca-core' ) ),
							'warning' => array( '⚠️', __( 'Aviso', 'convoca-core' ) ),
							'error'   => array( '❌', __( 'Error', 'convoca-core' ) ),
							default   => array( 'ℹ️', __( 'Información', 'convoca-core' ) ),
						};
						?>
				<tr>
					<td><span aria-hidden="true"><?php echo esc_html( $tipo[0] ); ?></span> <?php echo esc_html( $tipo[1] ); ?></td>
					<td><a href="<?php echo esc_url( (string) ( $n['url'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $n['title'] ?? '' ) ); ?></a></td>
					<td><?php echo esc_html( (string) ( $n['time'] ?? '' ) ); ?></td>
					<td><?php echo empty( $n['read'] ) ? '<span style="color:#b32d2e;font-weight:bold;">' . esc_html__( 'No leída', 'convoca-core' ) . '</span>' : '<span style="color:#0a7c3f;">' . esc_html__( 'Leída', 'convoca-core' ) . '</span>'; ?></td>
				</tr>
									<?php
				endforeach;
endif;
				?>
			</tbody>
		</table>
		<?php if ( $total > $per_page ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'total'   => ceil( $total / $per_page ),
						'current' => $paged,
					)
				)
			);
			?>
		</div></div>
		<?php endif; ?>
	</div>
	<?php
}

// Enqueue common assets (Public).
// Solo se ENCOLAN en el frontend si la página contiene un shortcode/block de
// Convoca o si un plugin hijo lo pide explícitamente (filtro convoca_need_common_assets).
// Pero el handle se REGISTRA siempre (E2E-8): los plugins encolan sus propios
// scripts con dependencia 'convoca-common-js' DURANTE el render (p. ej. un
// shortcode dentro de una template FSE, que corre tras wp_enqueue_scripts);
// si el handle no está registrado, WordPress descarta el script dependiente en
// silencio. Registrarlo sin encolarlo no añade peso a páginas no-Convoca.
function convoca_common_enqueue_assets(): void {
	// Registro incondicional (no imprime nada por sí mismo).
	wp_register_style(
		'convoca-core',
		CONVOCA_COMMON_URL . 'assets/css/convoca-common.css',
		array(),
		CONVOCA_COMMON_VERSION
	);
	wp_register_script(
		'convoca-common-js',
		CONVOCA_COMMON_URL . 'assets/js/convoca-common.js',
		array(),
		CONVOCA_COMMON_VERSION,
		true
	);
	wp_localize_script( 'convoca-common-js', 'convocaI18n', convoca_common_js_strings() );

	$needed = (bool) apply_filters( 'convoca_need_common_assets', false );

	if ( ! $needed ) {
		$post = get_post();
		if ( $post && ! empty( $post->post_content ) ) {
			// Shortcode `[convoca_x]` o bloque `<!-- wp:convoca-x/... -->`.
			$needed = \Convoca\Core\Utils::content_needs_common_assets( (string) $post->post_content );
		}
	}

	if ( ! $needed ) {
		return;
	}

	wp_enqueue_style( 'convoca-core' );
	wp_enqueue_script( 'convoca-common-js' );
}
add_action( 'wp_enqueue_scripts', 'Convoca\\Core\\convoca_common_enqueue_assets' );

// Enqueue common assets (Admin).
function convoca_common_enqueue_admin_assets(): void {
	// En el admin el CSS común SIEMPRE se encola: las páginas propias de Convoca
	// (Salud, Panel, Registros, notificaciones…) usan las clases convoca-diagnostic,
	// conv-badge, convoca-alert, convoca-btn; depender del shortcode del post ($needed)
	// dejaba la página de Salud sin estilos (lista plana sin formato).
	// El registro vive en convoca_common_enqueue_assets() (hook wp_enqueue_scripts),
	// que en páginas admin NO dispara -> registrar aquí también antes de encolar.
	wp_register_style(
		'convoca-core',
		CONVOCA_COMMON_URL . 'assets/css/convoca-common.css',
		array(),
		CONVOCA_COMMON_VERSION
	);
	wp_enqueue_style( 'convoca-core' );

	wp_enqueue_script(
		'convoca-common-admin-js',
		CONVOCA_COMMON_URL . 'assets/js/convoca-common-admin.js',
		array(),
		CONVOCA_COMMON_VERSION,
		true
	);
	wp_localize_script( 'convoca-common-admin-js', 'convocaAdminI18n', convoca_common_js_strings() );
}
add_action( 'admin_enqueue_scripts', 'Convoca\\Core\\convoca_common_enqueue_admin_assets' );

/**
 * Textos de la capa JS del ecosistema: cada fallo dice QUÉ HACER.
 *
 * Fuente ÚNICA: se inyectan por `wp_localize_script` en `convoca-common-js`
 * (`window.convocaI18n`) y en `convoca-common-admin-js` (`window.convocaAdminI18n`).
 * El JS trae los mismos textos como respaldo, porque un fichero cacheado puede
 * quedarse sin la localización; lo que no puede quedar es un mensaje técnico o en inglés.
 * Se retiraron los que había (`Authentication required. Please log in.`,
 * `Service temporarily unavailable.`, `Redirect detected. Please log in.`,
 * `Error HTTP Fetch al portal wp-admin /admin-ajax.php`) y el «Error desconocido.» de los
 * llamadores: no dicen qué hacer y el usuario no puede seguirlos.
 *
 * @return array<string, string> Clave => texto traducible.
 */
function convoca_common_js_strings(): array {
	return array(
		'sinConexion'          => __( 'No se ha podido conectar con el servidor. Comprueba tu conexión y vuelve a intentarlo.', 'convoca-core' ),
		'sesionCaducada'       => __( 'Tu sesión ha caducado. Recarga la página (F5) y vuelve a iniciar sesión.', 'convoca-core' ),
		'accionNoDisponible'   => __( 'No se ha podido completar la operación en este sitio. Recarga la página y vuelve a intentarlo; si el problema continúa, avisa a la asociación.', 'convoca-core' ),
		'servidorNoDisponible' => __( 'El servicio no está disponible en este momento. Vuelve a intentarlo en unos minutos.', 'convoca-core' ),
		'respuestaInesperada'  => __( 'El servidor ha devuelto una respuesta inesperada. Recarga la página y vuelve a intentarlo.', 'convoca-core' ),
		'reintentar'           => __( 'No se ha podido completar la operación. Vuelve a intentarlo; si el problema continúa, avisa a la asociación.', 'convoca-core' ),
	);
}
