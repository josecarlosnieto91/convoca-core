<?php
/**
 * Plugin Name:       Convoca Core
 * Plugin URI:        https://getconvoca.app
 * Description:       Common functions, validation, logging, and shared infrastructure.
 * Version:           2.6.8
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Tested up to:      7.2
 * Author:            Jose Carlos Nieto Ramos
 * Author URI:        https://getconvoca.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       convoca-core
 * Domain Path:       /languages
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load translations.
add_action(
	'init',
	function () {
		wp_set_script_translations( 'convoca-core-scripts', 'convoca-core', plugin_dir_path( __FILE__ ) . 'languages/' );
		load_plugin_textdomain( 'convoca-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
	// Cache-buster de los assets comunes. Debe seguir la versión del plugin: si se
	// queda fija, la caché del servidor y la del navegador sirven JS/CSS viejos
	// indefinidamente para esa misma URL (?ver=...).
	$convoca_core_header  = get_file_data( __FILE__, array( 'Version' => 'Version' ), 'plugin' );
	$convoca_core_version = ! empty( $convoca_core_header['Version'] ) ? $convoca_core_header['Version'] : '2.2.5';
	define( 'CONVOCA_COMMON_VERSION', $convoca_core_version );
}
if ( ! defined( 'CONVOCA_COMMON_DB_VERSION' ) ) {
	// Versión de **esquema**, independiente de la del plugin: las migraciones de
	// `Common_Upgrade_Manager` se comparan contra este número, no contra `Version:` (core#121).
	define( 'CONVOCA_COMMON_DB_VERSION', '1.5.0' );
}
if ( ! defined( 'CONVOCA_COMMON_DIR' ) ) {
	define( 'CONVOCA_COMMON_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_COMMON_URL' ) ) {
	define( 'CONVOCA_COMMON_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_IMAGES_URL' ) ) {
	define( 'CONVOCA_IMAGES_URL', CONVOCA_COMMON_URL . 'assets/images/' );
}

/* ── Composer autoload (Dompdf, etc.) ──────────── */
$composer_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
	require_once $composer_autoload;
}

/*
 * Endurecimiento de la API REST: se carga explícitamente, y antes de cualquier uso.
 *
 * El cargador de clases que hay instalado en los sitios es un mapa autoritativo y no conoce las
 * clases nuevas; sin este require, la clase no se encuentra y la web entera responde 500
 * (ocurrió el 13/10/2026 al desplegar este cambio). Va aquí arriba, no junto al enganche, para que
 * valga aunque más adelante alguien llame a la clase al cargar el fichero en vez de en un enganche.
 */

/**
 * Carga un módulo del núcleo sin tumbar el sitio si falta el fichero.
 *
 * Un `rsync` a medias dejó un sitio del ecosistema con 8 fatales entre las 00:18 y las 00:26 del
 * 14/10/2026: el código llamaba a `Rest_Hardening` y el fichero aún no había llegado. Un sitio de una
 * asociación no puede caerse entero porque un despliegue vaya por la mitad (core#32).
 *
 * @param string $relativo Ruta dentro de `includes/`.
 * @return bool
 */
function convoca_core_require( string $relativo ): bool {
	$ruta = __DIR__ . '/includes/' . ltrim( $relativo, '/' );

	if ( file_exists( $ruta ) ) {
		require_once $ruta;
		return true;
	}

	// Se registra con la versión que se está ejecutando: distingue «despliegue a medias» de «fichero
	// borrado» en un minuto. Y se usa error_log porque el propio Log puede ser lo que falte.
	$mensaje = sprintf(
		'[convoca-core %s] Falta includes/%s: el sitio sigue sirviendo sin ese módulo. Parece un despliegue a medias.',
		defined( 'CONVOCA_COMMON_VERSION' ) ? CONVOCA_COMMON_VERSION : '?',
		$relativo
	);

	try {
		Logger::warning( $mensaje, 'Core/Boot' );
	} catch ( \Throwable $e ) {
		// Si el propio Logger es lo que falta, el aviso queda al menos en el registro de PHP.
		error_log( $mensaje ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- el registro propio puede ser lo que falte.
	}

	return false;
}

/**
 * Arranca un módulo solo si su clase está cargada.
 *
 * @param string $clase Nombre completo de la clase.
 * @return bool
 */
function convoca_core_init( string $clase ): bool {
	$clase = ltrim( $clase, '\\' );

	if ( class_exists( $clase ) && method_exists( $clase, 'init' ) ) {
		$clase::init();
		return true;
	}

	$mensaje = sprintf(
		'[convoca-core %s] Módulo ausente en el arranque: %s',
		defined( 'CONVOCA_COMMON_VERSION' ) ? CONVOCA_COMMON_VERSION : '?',
		$clase
	);

	try {
		Logger::warning( $mensaje, 'Core/Boot' );
	} catch ( \Throwable $e ) {
		// Si el propio Logger es lo que falta, el aviso queda al menos en el registro de PHP.
		error_log( $mensaje ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- el registro propio puede ser lo que falte.
	}

	return false;
}

convoca_core_require( 'Rest_Hardening.php' );

// Actualizador propio (plugins y temas) desde getconvoca.app. Se carga siempre —también en cron,
// donde corre `wp_maybe_auto_update()`— y no hace ninguna petición al cargar: todo va en ganchos.
convoca_core_require( 'Update_Client.php' );

/**
 * Basic Autoloader fallback.
 * Supports Convoca\Core\ClassName mapped to includes/ClassName.php
 * (PSR-4 naming). Composer autoloader handles primary resolution.
 */
// PSR-4 autoloading handled by Composer (vendor/autoload.php)

/** ── Activation / Deactivation ────────────────────────────── */

register_activation_hook(
	__FILE__,
	function (): void {
		Installer::db_init();
		Upload_Protection::reparar_directorios();
		add_option( 'convoca_common_db_version', CONVOCA_COMMON_DB_VERSION, '', false );

		// Ensure new granular capabilities are assigned to admin role.
		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			if ( ! $admin_role->has_cap( 'manage_convoca_templates' ) ) {
				$admin_role->add_cap( 'manage_convoca_templates' );
			}
			if ( ! $admin_role->has_cap( 'manage_convoca_logs' ) ) {
				$admin_role->add_cap( 'manage_convoca_logs' );
			}
		}

		// Regla de `/.well-known/convoca-license.txt`: en la activación `init` ya pasó con el plugin
		// inactivo, así que se añade aquí y se vuelca (issue #157).
		if ( convoca_core_require( 'Well_Known.php' ) ) {
			\Convoca\Core\well_known_volcar_reglas();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function (): void {
		// Misma lista que `uninstall.php` (issue #158): al desactivar no debe quedar ningún evento
		// `convoca_*` programado. Faltaban `convoca_mail_retry`, `convoca_plazas_caducadas`,
		// `convoca_webhook_retry`, `convoca_webhook_dispatch`, `convoca_intentos_purgar` y
		// `convoca_license_validate`; lo vigila `GanchosProgramadosSeLimpianTest`.
		wp_clear_scheduled_hook( 'convoca_log_cleanup' );
		wp_clear_scheduled_hook( 'convoca_log_purge' );
		wp_clear_scheduled_hook( 'convoca_rate_limit_purge' );
		wp_clear_scheduled_hook( 'convoca_import_purge' );
		wp_clear_scheduled_hook( 'convoca_weekly_event' );
		wp_clear_scheduled_hook( 'convoca_continue_access_codes' );
		wp_clear_scheduled_hook( 'convoca_security_digest' );
		wp_clear_scheduled_hook( 'convoca_intentos_purgar' );
		wp_clear_scheduled_hook( 'convoca_webhook_retry' );
		wp_clear_scheduled_hook( 'convoca_webhook_dispatch' );
		wp_clear_scheduled_hook( 'convoca_license_validate' );
		wp_clear_scheduled_hook( 'convoca_mail_retry' );
		wp_clear_scheduled_hook( 'convoca_plazas_caducadas' );
	}
);

// Cron: log cleanup (90-day retention).
add_action( 'convoca_log_cleanup', array( '\Convoca\Core\Installer', 'run_cleanup' ) );

// Cron: log purge (60-day retention).
add_action( 'convoca_log_purge', array( '\Convoca\Core\Installer', 'run_purge' ) );

// Cron: purga de los contadores del limitador de intentos (core#111).
add_action( 'convoca_rate_limit_purge', array( '\Convoca\Core\Rate_Limit_Red', 'purgar' ) );

// Plazas: barrido de reservas vencidas (core#140). El cron se programa en `Installer`.
add_action( 'convoca_plazas_caducadas', array( '\Convoca\Core\Plazas', 'caducar_vencidas' ) );

// Cron: continue access code generation if interrupted during activation.
add_action(
	'convoca_continue_access_codes',
	function () {
		\Convoca\Core\Installer::continue_access_codes();
	}
);

// Security Monitor: observabilidad de eventos críticos (digest diario).
add_action(
	'plugins_loaded',
	function (): void {
		convoca_core_init( Security_Monitor::class );
	},
	20
);

// Repara los .htaccess antiguos de los directorios de subidas en cada actualización y al entrar
// al panel (H-212): nginx ignora .htaccess, así que la regla de servidor va en deploy/nginx/.
add_action( 'admin_init', array( '\Convoca\Core\Upload_Protection', 'reparar_directorios' ) );
add_action( 'upgrader_process_complete', array( '\Convoca\Core\Upload_Protection', 'reparar_directorios' ), 10, 0 );

// Endurecimiento de la API REST: sin sesión no se enumeran usuarios (ni por ruta ni por ?rest_route=).
add_action(
	'plugins_loaded',
	function (): void {
		convoca_core_init( Rest_Hardening::class );
		convoca_core_init( Postura_HTTP::class );
		convoca_core_init( Opciones_Cifradas::class );
		\Convoca\Core\Utils::ensure_not_autoloaded();
	},
	21
);

// Initialize basic hooks if needed.
add_action(
	'plugins_loaded',
	function () {
		// Initialize Webhook Manager (registers hooks for event dispatching).
		new Webhook_Manager();

		// Cola de correo con reintentos (core#151): cron, aviso del panel y tabla.
		Mail_Queue::init();

		// El manejador de «Reintentar / Descartar» tiene que estar puesto también en `admin-post.php`,
		// donde no se pasa por `admin_menu`.
		if ( is_admin() ) {
			\Convoca\Core\Admin\Cola_De_Correo::init();
		}

		// Initialize Upgrade Manager (checks for DB version upgrades).
		new Common_Upgrade_Manager();

		// Ensure granular capabilities exist on admin roles (handles upgrades without re-activation).
		Capabilities::ensure();

		// Un monitor edita actividades y turnos, no las entradas del blog (core#55).
		add_filter( 'map_meta_cap', array( Capabilities::class, 'limitar_monitor' ), 10, 4 );
		// Por REST las primitivas (`edit_posts`, `publish_posts`) no pasan por `map_meta_cap`:
		// el alta de una entrada se corta aquí (core#104).
		add_filter( 'rest_pre_insert_post', array( Capabilities::class, 'bloquear_alta_de_entrada' ), 10, 2 );
		// Y las pantallas del blog no se le ofrecen ni se le abren por URL (core#148).
		add_action( 'admin_menu', array( Capabilities::class, 'ocultar_pantallas_de_blog' ), 999 );
		add_action( 'admin_init', array( Capabilities::class, 'bloquear_pantallas_de_blog' ) );

		if ( is_admin() ) {
			$admin_role = get_role( 'administrator' );
			if ( $admin_role ) {
				if ( ! $admin_role->has_cap( 'manage_convoca_templates' ) ) {
					$admin_role->add_cap( 'manage_convoca_templates' );
				}
				if ( ! $admin_role->has_cap( 'manage_convoca_logs' ) ) {
					$admin_role->add_cap( 'manage_convoca_logs' );
				}
			}
			convoca_core_init( Admin_Templates::class );
			new Admin_Setup_Wizard();
			convoca_core_init( Admin_Entrada::class );
			new Admin_Backup();
			add_filter( 'screen_options_show_screen', 'Convoca\Core\convoca_hide_screen_options', 10, 2 );
			add_filter( 'admin_footer_text', 'Convoca\Core\convoca_admin_footer', 999 );
			add_filter( 'update_footer', 'Convoca\Core\convoca_admin_footer_version', 999 );
			add_action( 'admin_head', 'Convoca\Core\convoca_remove_help_tab' );
			add_action( 'admin_bar_menu', 'Convoca\Core\convoca_add_wizard_link', 999 );
		}

		// Initialize common blocks.
		convoca_core_init( Blocks_Common::class );

		// Initialize notifications.
		convoca_core_init( Notifications::class );

		// Initialize memory report generator.
		convoca_core_init( Memory_Report::class );

		// Initialize license manager.
		convoca_core_init( License_Manager::class );

		// Actualizador propio: solo registra ganchos (cero HTTP al cargar).
		convoca_core_init( Update_Client::class );

		// Servir `/.well-known/convoca-license.txt` (license-api#48). Es un fichero de funciones, no
		// una clase: el autoload PSR-4 no lo trae, hay que requerirlo aquí.
		if ( convoca_core_require( 'Well_Known.php' ) ) {
			\Convoca\Core\well_known_registrar();
		}

		// Initialize module registry (marketplace).
		convoca_core_init( Module_Registry::class );

		// Initialize performance probe (?convoca_probe=1).
		convoca_core_init( Performance_Probe::class );
		convoca_core_init( Intentos::class );
	}
);

/* ── Global Convoca menu → extracted to includes/admin-global-menu.php ── */
convoca_core_require( 'admin-global-menu.php' );

/* ── Module Registry (marketplace) ── */
convoca_core_require( 'class-module-registry.php' );

/* ── Admin Appearance → extracted to includes/admin-appearance.php ── */
convoca_core_require( 'admin-appearance.php' );
convoca_core_require( 'Admin_Entrada.php' );

/* ── Ajuste de desinstalación: qué hacer con los datos (compartido por los uninstall.php) ── */
convoca_core_require( 'Uninstall_Settings.php' );

/* ── Datos de evento de una entrada (metabox, guardado y acceso) ── */
convoca_core_require( 'event-meta.php' );

/* ── Shortcodes de front comunes a cualquier instalación (menú, redes, relacionadas, cifras) ── */
convoca_core_require( 'front-shortcodes.php' );

/* ── Valores del sitio (redes, etiquetas, CTA) y claves heredadas de los datos de evento ── */
convoca_core_require( 'Site_Settings.php' );
if ( class_exists( 'Convoca\\Core\\Site_Settings' ) ) {
	\Convoca\Core\Site_Settings::register();
}

/* ── Comandos de consola de los valores del sitio ── */
convoca_core_require( 'CLI_Site.php' );
if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'Convoca\\Core\\CLI_Site' ) ) {
	\WP_CLI::add_command( 'convoca-core sitio', \Convoca\Core\CLI_Site::class );
}

/* ── Migraciones de esquema por consola ── */
convoca_core_require( 'CLI_Migraciones.php' );
if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'Convoca\\Core\\CLI_Migraciones' ) ) {
	\WP_CLI::add_command( 'convoca-core migrar', \Convoca\Core\CLI_Migraciones::class );
}


/* ── REST endpoint: /convoca/v1/admin/metrics ── */
add_action( 'rest_api_init', 'Convoca\\Core\\convoca_rest_metrics_registrar' );

/**
 * Registra la ruta `/convoca/v1/admin/metrics`.
 *
 * @return void
 */
function convoca_rest_metrics_registrar(): void {
	register_rest_route(
		'convoca/v1',
		'/admin/metrics',
		array(
			'methods'             => 'GET',
			'callback'            => 'Convoca\\Core\\convoca_rest_metrics',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		)
	);
}

/**
 * Métricas del endpoint `/convoca/v1/admin/metrics` (issue #161: una sola implementación).
 *
 * Sin caché: `timestamp` es «ahora» y un transient de 30 s servía una hora vieja; el resto
 * (`PHP_VERSION`, versión de WordPress) son dos lecturas ya en memoria.
 *
 * @return \WP_REST_Response
 */
function convoca_rest_metrics(): \WP_REST_Response {
	return new \WP_REST_Response(
		array(
			'timestamp'   => current_time( 'mysql' ),
			'php_version' => PHP_VERSION,
			'wp_version'  => get_bloginfo( 'version' ),
		),
		200
	);
}
