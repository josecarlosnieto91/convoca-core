=== Convoca Core ===
Contributors: josecarlosnietoramos
Tags: common, utilities, logging, webhooks, licenses
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.6.8
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Base plugin for the Convoca ecosystem. Provides logging, rate limiting, webhooks, license management, and a dashboard for associations and NGOs.

== Description ==

Base plugin for the Convoca ecosystem. Provides shared functionality for all other Convoca plugins:

* Logging system — Centralized logging with levels, context, and automatic purge
* Rate limiting — Abuse protection with atomic UPSERT
* Webhooks — Inbound and outbound webhook management with retries
* Atomic locks — Race condition prevention
* License manager — Local and remote validation (optional external service), PRO features
* Setup Wizard — 6-step configuration assistant
* Centralized Dashboard — System metrics from a single panel
* Log viewer — WP_List_Table with filters
* System Health page — Dependency and configuration diagnostics
* Backup/Restore — ZIP export with import preview
* Shared capabilities — Constants for all Convoca capabilities
* PDF generation — Dompdf integration for certificates and reports

= External services =

This plugin may connect to an external license validation service at `getconvoca.app/api/license.php` to verify PRO license keys. This connection is entirely optional and only occurs when the administrator enters a license key in the admin panel. The plugin works without this connection with all free features.

It also checks for its own updates (and those of the other Convoca plugins and themes that support it) against `getconvoca.app/api/update.php`: once per product and hour at most, without any request while loading the plugin, and cancelled automatically if the service answers with a rate limit or fails. PRO products send the license key and site URL in the POST body over HTTPS to check updates; free products never send a license. Update packages are served by `getconvoca.app/api/download.php` with a short-lived signed URL. No personal data is sent for update checks beyond the site URL.

= Privacy =

This plugin is the technical core of the Convoca ecosystem and provides infrastructure functionality. It does not directly collect personal data, but its centralized logging system may record user and administrator actions that indirectly include personal data (IP addresses, timestamps, performed actions, request content). The rate limiting system temporarily stores IP addresses to prevent abuse.

Logs are stored in the local WordPress database (`wp_convoca_logs` table) and are automatically purged according to the plugin's retention settings (default 30 days). Rate limiting data is automatically cleared when time windows expire.

Webhooks managed by this plugin may send data to externally configured URLs; it is the site administrator's responsibility to review what data is included in webhooks and ensure regulatory compliance.

No personal data is shared with third parties by this plugin.

Users have the right to:
* Request access to logs concerning them
* Request deletion of personal logs (subject to security retentions)
To exercise these rights, contact the site administrator.

== Installation ==

1. Upload the convoca-core folder to /wp-content/plugins/
2. Run composer install inside the plugin directory (required for Dompdf)
3. Activate the plugin from the Plugins menu

== Frequently Asked Questions ==

= Is this plugin required? =

Yes, all other Convoca plugins require Convoca Core to be active.

= Does it require Composer? =

Yes, for PDF generation with Dompdf.

= Does the plugin send data to external servers? =

The plugin includes an optional license validation system that contacts getconvoca.app only when the administrator manually enters a license key. Without this action, no external connection is made.

== Screenshots ==

1. Convoca Dashboard with system metrics
2. Log viewer with filters
3. Setup Wizard step
4. License settings page
5. Backup/Restore panel

== Changelog ==

= 2.3.24 =
* Higiene: se quita de la documentación el nombre y el dominio de una instalación concreta. Se
  colaron en la nota de la 2.3.23 al explicar lo que se había medido; los datos del hallazgo siguen
  ahí (92 KB de nombres y slugs expuestos), sin identificar a nadie.

= 2.3.23 =
* Seguridad: sin sesión ya no se pueden enumerar los usuarios por la API REST. Bloquear la ruta
  `/wp-json/wp/v2/users` en el servidor web no bastaba: la misma consulta llega como
  `/?rest_route=/wp/v2/users` y esa forma no pasa por una regla de ruta. Medido el 13/10/2026 en las
  tres webs: las tres devolvían 200 con la lista (92 KB con nombres y slugs de acceso en una de ellas).
  A quien ha iniciado sesión no se le retira nada.
* Limpieza: el segundo bucle de la desinstalación limpiaba otra vez las mismas tablas `convoca_*`
  aunque su comentario decía `conv_`; ahora limpia el prefijo que promete (hoy no encuentra nada en
  ninguna de las tres instalaciones, comprobado).

= 2.3.22 =
* Accesibilidad: el botón común usa el naranja oscuro como respaldo, no el brillante. El respaldo
  anterior solo se veía cuando la página no usaba ese color de paleta, y ahí quedaba en 2.4:1.

= 2.3.21 =
* Arreglo: `Features::is_convoca_theme_active()` comparaba con `convoca-theme` (el nombre del
  repositorio) y el tema se instala en la carpeta `convoca`, así que devolvía siempre falso. No la
  llamaba nadie, de modo que el efecto era una trampa para el futuro más que un fallo vivo. Ahora
  acepta los dos nombres, y también mira el estilo para los temas hijos.
* Prueba nueva del nombre del tema, en positivo y en negativo.

= 2.3.20 =
* Desinstalación: el modo «conservar datos» de la interfaz también se respeta aquí. Antes solo
  miraba la constante de wp-config.php, así que con la casilla marcada el núcleo borraba sus tres
  tablas igualmente (medido en un WordPress limpio).
* Prueba nueva del modo conservar datos, por sus dos vías y comprobando que la guarda va antes.

= 2.3.19 =
* Desinstalación: se limpian todas las tareas programadas del plugin. Antes se
  quedaban puestas y seguían disparándose tras borrarlo (medido en un WordPress limpio).
* Prueba nueva: todo gancho que el plugin programa tiene que aparecer en su desinstalación.

= 2.3.13 =
* La página de Salud del núcleo deja de registrar un aviso de deprecación en PHP 8.5: `ReflectionMethod::setAccessible()` está obsoleto desde esa versión y ya no hacía falta (todas las propiedades y métodos son accesibles por reflexión desde PHP 8.1).

= 2.3.12 =
* Los oyentes internos del núcleo escuchaban nombres de hook retirados en la 1.1.0 (`convoca_payment_failed`, `convoca_hours_submitted`): cada pago fallido dejaba un aviso de deprecación en el registro de PHP. Ahora usan los nombres vigentes.

= 2.3.10 =
* Un botón cuyo enlace se quedó en placeholder (el dato no llegó) ya no se imprime: antes se convertía en «http://link_pago».

= 2.3.9 =
* Los enlaces de los correos se resuelven contra las páginas reales del sitio (el CTA del área privada y el pie ya no apuntan a rutas escritas a mano que dan 404) y son configurables por filtro.

= 2.3.8 =
* Botones de los correos: `esc_url()` destruía el placeholder de un enlace («{link_pago}» → «http://link_pago»), así que el botón llegaba roto en 10 de las 15 plantillas de fábrica. Ahora el placeholder sobrevive hasta la sustitución y el enlace se escapa al montar el correo.

= 2.3.7 =
* Un punto suelto en todos los correos: el layout imprimía un `.` literal pegado a la marca del sitio y al final del cuerpo. Corregido y cubierto por un test.

= 2.3.6 =
* Los correos dejan de imprimir datos ausentes: una fila sin valor («Nueva fecha renovación: —») ya no se imprime y un botón cuyo enlace no lleva a ninguna parte desaparece. Un `0` sigue siendo un dato y se conserva.

= 2.3.3 =
* El formulario de evento incluye un campo de **precio** (`_convoca_event_price`), así que una actividad de pago ya no sale como gratuita en los datos estructurados: antes había que escribir el dato a mano por WP-CLI, entrada por entrada.
* El precio se normaliza al guardar (acepta coma decimal, descarta lo que no sea un número válido y guarda dos decimales). Vacío = evento gratuito, como hasta ahora.

= 2.3.2 =
* Saneamiento: las redirecciones de la pantalla de licencia usan `wp_safe_redirect` (el referer es entrada del visitante).
* Los avisos de validación de plantillas PDF van al log del propio plugin, no a `error_log`, y sin nombres de proyectos concretos.
* Robustez: un valor no válido en el orden del listado de logs ya no deja la consulta sin orden.
* Deuda de avisos de PHPCS clasificada y documentada en `docs/phpcs-warnings.md`.

= 2.3.1 =
* Seguridad: la vista previa de las plantillas de correo se pinta en un iframe aislado (sin scripts) en lugar de inyectar HTML en el panel de administración.
* El asistente de configuración escapa las notas de diagnóstico al imprimirlas.
* Los workflows declaran permisos mínimos para el token de GitHub.

= 2.3.0 =
* Los shortcodes de interfaz y contenido (`[convoca_menu]`, `[convoca_socials]`, `[convoca_relacionadas]`, `[convoca_stats]`, `[convoca_cuando]`, `[convoca_donde]`) pasan a Core: vivían en un mu-plugin privado de un sitio, así que un sitio con los plugins y el theme no podía pintar su cabecera ni su pie.
* Los datos de evento de una entrada (marcar un contenido como evento, fecha de inicio y fin, lugar) se gestionan desde Core, con su propio formulario en la ficha de edición.
* Redes del sitio: filtro `convoca_social_links` (una sola fuente para el shortcode y para los tokens del theme).
* Cifras del sitio: `convoca_site_stats()` y su filtro (antes `convoca_theme_stats`, del theme).
* Claves heredadas de evento: el sitio las declara con el filtro `convoca_event_meta_legacy_keys` (Core no cablea el nombre de ninguna asociación).

= 2.2.9 =
* Corrección: el asistente de configuración escribía `[mi_panel]` en la página «Mi Panel de Socio». Nadie registra ese shortcode, así que la página se publicaba con el texto literal a la vista del visitante. Ahora escribe `[convoca_mi_area]`.
* El paso 2 comprueba el contenido real de cada página, no solo que exista: avisa cuando la página existe pero le falta su shortcode, y el botón «Crear o reparar páginas» la arregla sin pisar el texto del autor.
* El asistente deja constancia en el registro cuando un shortcode que va a escribir no lo registra ningún plugin activo.

= 2.2.8 =
* Monitor de pagos: deja de registrar como «fallo de firma» una notificación rechazada por IP.

= 2.2.7 =
* La revalidación semanal de la licencia se programa de verdad. El evento existía, pero nadie lo programaba: la licencia no se revalidaba nunca.
* Sin licencia no se programa nada: un sitio recién instalado no intenta ninguna conexión. Al activar la licencia empieza la revalidación; al desactivarla, se retira.
* Las pruebas de licencia dejan de definir su propio get_option dentro del espacio de nombres del plugin, que interceptaba las lecturas de opciones de todo el ecosistema durante la suite.


= 2.2.6 =
* Nuevo ajuste «Conservar datos al desinstalar» (menú Convoca → Desinstalación): los uninstall.php de todos los plugins leen esa opción; la constante CONVOCA_KEEP_DATA_ON_UNINSTALL sigue mandando como override.

= 2.2.5 =
* Fix: contención de locks reportada también cuando el UPDATE condicional afecta 0 filas (MySQL devuelve 0, no error) — antes solo se reportaba en la verificación posterior, dejando muda la contención más común (mismo segundo).

= 2.2.4 =
* Fix: la contención de locks ahora se reporta al Security Monitor (Utils::acquire_lock) — la alerta de bloqueos recurrentes del digest diario funcionaba sobre un hook que nadie invocaba.
* Fix: el Security Monitor usa rest_post_dispatch, no rest_request_after_callbacks — los 403 por permission_callback (el caso principal de acceso no autorizado) jamás llegaban al monitor con el hook anterior.

= 2.2.3 =
* New: Security Monitor — observabilidad de eventos críticos: registra accesos no autorizados a rutas REST de Convoca (401/403), cuenta en ventanas de 24h los fallos de firma Redsys (Ds_Signature), la contención de locks en convoca_locks y los rate limits excedidos, y envía un digest diario por email con umbrales configurables y cooldown anti-spam.
* CI: PHPUnit/PHPStan/PHPCS bloqueantes en GitHub Actions (antes con || true no detectaban regresiones).

= 2.2.2 =
* Security: fix crítico en acquire_lock — la comparación de expiración usaba $expires (futuro) en vez de time(), permitiendo que dos procesos obtuvieran el mismo lock (exclusión mutua rota; dedup de pagos/cron ineficaz).
* Security: handle_save/handle_complete del wizard ahora exigen manage_options (antes solo nonce).
* Security: ajax_dismiss de notificaciones exige is_user_logged_in().

= 2.2.1 =
* Feat: paso 3 del wizard permite editar el ID corto (slug) de cada plan. Al renombrarlo se migran automáticamente los miembros que lo referencian (_convoca_plan / _convoca_sub_plan). Slugs reservados: familiar, juvenil.

= 2.2.0 =
* Feat: paso 3 del wizard permite editar nombre del plan y modalidad (además de activo y precio).

= 2.1.9 =
* Fix: navegación libre del asistente — los pasos ya recorridos del stepper son clicables (volver a cualquier paso) y el paso 7 Finalización incluye botón Anterior.

= 2.1.8 =
* Fix: paso 3 del wizard permite activar/desactivar planes y editar su precio (se guarda en convoca_members_plans; los selectores Familiar/Juvenil del alta quedan intactos).
* Fix: resumen (paso 7) muestra solo planes activos reales con su precio, sin los selectores de modalidad.

= 2.1.7 =
* Fix: paso 7 Finalización muestra resumen de los 6 pasos configurados (estado ✓/⚠ + detalle) y título "7. Finalización".

= 2.1.6 =
* Fix: wizard Ecosistema detecta módulos con is_plugin_active (antes class_exists con nombres incorrectos → solo veía Members).
* Fix: campos y botones del wizard con clases CSS de WordPress (form-table, regular-text, button).

= 2.1.5 =
* Fix: contador de socios activos en el Panel de Control (comilla SQL faltante en Admin_Analytics).
* Fix: alias SQL en consulta last_7_days de pagos (Notice).
* Fix: shortcode correcto [convoca_alta_socio] en el asistente de configuración.

= 2.1.4 =
* Added: MANUAL_USUARIO.md with complete guide
* Improvement: Unit tests — bootstrap fixed for standalone execution
* Improvement: Test coverage increased to 65 tests, 235 assertions
* Dev: Added phpstan.neon for static analysis

= 2.1.3 =
* Fix: Logo in get_branding_html() now applies inline style

= 2.1.2 =
* Fix: Log viewer protected against null screen in WP-CLI

= 2.1.1 =
* Fix: Webhook retries no longer accumulate indefinitely

= 2.1.0 =
* New: Centralized Dashboard with metrics, log viewer, Setup Wizard, Backup/Restore
* New: Atomic lock system, rate limiting, and webhook dedup

= 2.0.0 =
* First release of the Convoca Core plugin

== Upgrade Notice ==

= 2.1.4 =
* Improved tests and documentation. Compatible with WordPress 7.0.
