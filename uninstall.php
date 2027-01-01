<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Convoca-core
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
 * Uninstall handler for Convoca Core.
 *
 * @package Convoca\Core
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// ─── Modo conservar datos ───
// Dos formas de pedirlo, y este fichero solo miraba una:
//   1. La constante CONVOCA_KEEP_DATA_ON_UNINSTALL en wp-config.php (despliegues).
//   2. La opción de la interfaz, convoca_uninstall_keep_data.
// La segunda es la que ofrece includes/Uninstall_Settings.php, que dice de sí misma que «todos los
// plugins leen esta misma opción»: los otros seis la respetan y este no, así que con la casilla
// marcada el núcleo borraba sus tablas igualmente (medido en un WordPress limpio el 13/10/2026).
if (
	( defined( 'CONVOCA_KEEP_DATA_ON_UNINSTALL' ) && CONVOCA_KEEP_DATA_ON_UNINSTALL )
	|| 1 === (int) get_option( 'convoca_uninstall_keep_data', 0 )
) {
	return;
}

// Clean up options.
$options = array(
	'convoca_common_db_version',
	'convoca_db_version',
	'convoca_webhooks',
	'convoca_settings',
	'convoca_persistent_salt',
	'convoca_template_version',
	'convoca_capabilities_hash',
	'convoca_webhook_retry_limit',
	'convoca_auto_cleanup_days',
	// Las encontró la prueba de contrato de opciones (issue #10). La primera es la que más importa:
	// `convoca_log_retention_days` se guardaba y no se borraba nunca.
	'convoca_log_retention_days',
	'convoca_document_theme',
	'convoca_utils_fired',
	'convoca_intentos_db_version',
	'convoca_log_level',
	'convoca_migration_history',
	// Ajustes propios creados por constante o propiedad estática (issue #52).
	'convoca_site_settings',
	'convoca_email_copy',
	'convoca_ntfy_config',
	'convoca_license',
	'convoca_pdf_templates',
	'convoca_pdf_templates_version',
	'convoca_pdf_templates_versions',
	'convoca_pdf_templates_corruptas',
	// Copias de plantillas corruptas: `Admin_Templates::backup_corrupted()` las guarda con
	// `Backups::anadir()`, así que es una opción y no una tabla (H-050).
	'convoca_pdf_templates_corruptas_backups',
	'convoca_core_entrada',
	// Tokens y marcas que también quedaban en la base (H-050).
	'convoca_license_challenge',
	'convoca_migracion_prefijo_verificada',
	'convoca_setup_wizard_completed',
	'convoca_setup_wizard_dismissed',
	'convoca_setup_wizard_progress',
	'convoca_setup_wizard_seen',
	'convoca_uninstall_keep_data',
	// Se quedaban detrás tras desinstalar (medido en un WordPress limpio el 12/12/2026): las pone
	// `Email_Layout` al elegir idioma de plantilla.
	'convoca_email_templates_locale',
	'convoca_email_templates_version',
	// Marca de la versión que volcó las reglas de reescritura (issue #157).
	'convoca_rewrite_version',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// Clean up cron jobs.
wp_clear_scheduled_hook( 'convoca_intentos_purgar' );
wp_clear_scheduled_hook( 'convoca_log_cleanup' );
wp_clear_scheduled_hook( 'convoca_log_purge' );
wp_clear_scheduled_hook( 'convoca_rate_limit_purge' );
wp_clear_scheduled_hook( 'convoca_import_purge' );
wp_clear_scheduled_hook( 'convoca_weekly_event' );
wp_clear_scheduled_hook( 'convoca_webhook_retry' );
wp_clear_scheduled_hook( 'convoca_webhook_dispatch' );
// Faltaba: se programa en convoca-core.php y seguía disparándose tras desinstalar.
wp_clear_scheduled_hook( 'convoca_security_digest' );
// Y estos dos, del módulo de licencias/accesos: los encontró la prueba de contrato (13/10/2026).
wp_clear_scheduled_hook( 'convoca_continue_access_codes' );
wp_clear_scheduled_hook( 'convoca_license_validate' );
// Cola de correo (core#151) y caducidad de plazas: se quedaban programados tras desinstalar.
wp_clear_scheduled_hook( 'convoca_mail_retry' );
wp_clear_scheduled_hook( 'convoca_plazas_caducadas' );

// Clean up transients.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_conv_%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_conv_%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_convoca_%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_convoca_%'" );

// Opciones con identificador detrás que se quedaban: el resumen de seguridad ya enviado y los
// cerrojos por nombre (core#132).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'convoca_lock_%'" );
delete_option( 'convoca_security_digest_sent' );

// Claves que llevan un identificador detrás: límites por persona/IP y registros de cada webhook.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'convoca_rl_%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'convoca_webhook_log_%'" );

// Copias con retención de `Backups::anadir()` (ajustes y plantillas corruptas): guardan el valor
// en bruto de los ajustes, incluidos secretos de pasarela e IBAN cifrado (H-050).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'convoca_%_backups'" );

// Clean up custom tables.
$tables_convoca = array(
	'convoca_logs',
	'convoca_webhook_retries',
	'convoca_locks',
	'convoca_intentos',
	// Aquí estaban las copias de plantillas PDF corruptas: son plantillas del sitio (core#132).
	// La secuencia de socios NO está en esta lista: la escribe `convoca-members` y es donde vive el
	// número de socio; desinstalar core no puede llevársela (core#212).
	// `convoca_pdf_templates_corruptas_backups` es una opción de `Backups`, no una tabla (H-050).
	// Las tres que faltaban (medido en un WordPress limpio el 12/12/2026): la cola de correo de
	// core#151 y las dos de plazas, que escribe `Plazas` y son datos del sitio.
	'convoca_mail_queue',
	'convoca_plazas',
	'convoca_plazas_objetos',
);
foreach ( $tables_convoca as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
}

// Tablas de la etapa anterior al cambio de nombre del producto (prefijo `conv_`).
// El array anterior traía los mismos nombres `convoca_*`, así que este bucle no limpiaba nada
// distinto y el comentario prometía algo que no ocurría. Comprobado el 13/10/2026 en las bases
// de los tres sitios: no hay ninguna tabla `conv_*`, así que hoy no encuentra nada; se deja como
// red por si quedara una instalación antigua.
$tables_legacy = array( 'logs', 'webhook_retries', 'locks' );
foreach ( $tables_legacy as $sufijo ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}conv_{$sufijo}" );
}

/*
 * Directorios propios dentro de uploads: las importaciones de copia de seguridad y las memorias
 * anuales. Contienen datos personales de los socios (nombres, correos, importes), así que dejarlos
 * tras desinstalar es dejar los datos del cliente en el servidor (core#132).
 *
 * Solo se borra lo que crea este plugin, y solo si está donde se espera: no se recorre uploads.
 */
$convoca_uploads = wp_upload_dir( null, false );

if ( empty( $convoca_uploads['error'] ) && ! empty( $convoca_uploads['basedir'] ) ) {
	foreach ( array( 'convoca-imports', 'convoca-memorias' ) as $convoca_directorio ) {
		$convoca_ruta = trailingslashit( (string) $convoca_uploads['basedir'] ) . $convoca_directorio;

		if ( is_dir( $convoca_ruta ) ) {
			// Se borra fichero a fichero y luego el directorio: `rm -rf` por shell no es opción aquí.
			foreach ( (array) glob( $convoca_ruta . '/*' ) as $convoca_fichero ) {
				// `glob` puede devolver `false` por entrada según el tipado de PHPStan; se filtra.
				if ( is_string( $convoca_fichero ) && is_file( $convoca_fichero ) ) {
					wp_delete_file( $convoca_fichero );
				}
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- borrado de la carpeta propia al desinstalar; si queda algo dentro, no hay que romper la desinstalación.
			@rmdir( $convoca_ruta );
		}
	}
}

/*
 * Roles y capacidades propios. Se retiran **solo si no queda ningún otro plugin de Convoca activo**:
 * desinstalar el núcleo con Members todavía en marcha dejaría a los socios sin su rol y sin acceso
 * a su área, que es peor que dejar cuatro filas en `wp_options` (medido en un WordPress limpio el
 * 12/12/2026: sin esto quedaban cuatro roles y treinta capacidades).
 */
$convoca_quedan = array_filter(
	(array) get_option( 'active_plugins', array() ),
	static function ( $convoca_plugin ): bool {
		return 0 === strpos( (string) $convoca_plugin, 'convoca-' ) && 'convoca-core/convoca-core.php' !== $convoca_plugin;
	}
);

if ( empty( $convoca_quedan ) ) {
	foreach ( array( 'socio', 'voluntario', 'voluntario_aprobado', 'monitor_actividad' ) as $convoca_rol_slug ) {
		remove_role( $convoca_rol_slug );
	}

	$convoca_roles_wp = wp_roles();

	// Diez capacidades de `Capabilities::get_all()` no llevan prefijo `convoca_` (issue #156): las
	// tres de siempre y siete que se quedaban en `administrator` tras desinstalar. Las ocho primitivas
	// del blog (`edit_posts`…) son de WordPress y NO se retiran. La lista la vigila
	// `CapacidadesSeRetiranAlDesinstalarTest` contra el vocabulario.
	$convoca_sin_prefijo = array(
		'view_reports',
		'gestionar_miembros',
		'manage_inscripciones',
		'gestionar_mis_turnos',
		'manage_convoca_logs',
		'manage_convoca_templates',
		'manage_convoca_gateway',
		'gestionar_documentos_voluntariado',
		'common_view_logs',
		'common_manage_backup',
	);

	foreach ( array_keys( (array) $convoca_roles_wp->roles ) as $convoca_rol_slug ) {
		$convoca_rol = get_role( (string) $convoca_rol_slug );
		if ( ! $convoca_rol ) {
			continue;
		}

		foreach ( array_keys( (array) $convoca_rol->capabilities ) as $convoca_cap ) {
			if ( 0 === strpos( (string) $convoca_cap, 'convoca_' ) || in_array( (string) $convoca_cap, $convoca_sin_prefijo, true ) ) {
				$convoca_rol->remove_cap( (string) $convoca_cap );
			}
		}
	}
}
