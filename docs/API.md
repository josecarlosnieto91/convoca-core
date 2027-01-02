# API del actualizador de Convoca (`Update_Client`)

Referencia del cliente de actualizaciones propio de Convoca: cómo `convoca-core` hace que
WordPress ofrezca y aplique las actualizaciones de los plugins y temas Convoca que se publican en
`getconvoca.app` (no en wp.org), respetando licencia, canal y la decisión del administrador sobre
la auto-actualización.

- Clase: `Convoca\Core\Update_Client` (`includes/Update_Client.php`), cargada siempre (admin y
  cron) y enganchada en `plugins_loaded`. **Cero peticiones HTTP al cargar el plugin.**
- Vía clásica de WordPress (decisión D1): `pre_set_site_transient_update_plugins` /
  `pre_set_site_transient_update_themes` + `plugins_api` / `themes_api`. **No se usa `Update URI`
  ni `update_plugins_{$hostname}`** para no desactivar wp.org en los gratuitos.
- Endpoints del servidor: `POST https://getconvoca.app/api/update.php` (`action=check` e
  `action=info`) y `GET https://getconvoca.app/api/download.php` (ZIP con URL firmada y caducidad
  corta: 300 s PRO, 600 s gratuitos).

## 1. Cómo se resuelve la URL de la API

1. Por defecto se deriva de `License_Manager::get_api_url()` sustituyendo `/license.php` por
   `/update.php` (así un override de `convoca_license_api_url` para staging mueve las dos APIs).
2. Si no hay coincidencia, `https://getconvoca.app/api/update.php`.
3. Filtro `convoca_update_api_url` para cambiarla. Solo se acepta `https://`; `http://` únicamente
   si `wp_get_environment_type() === 'local'`.

Los `package` que devuelve la API se validan antes de inyectarlos: host de la API o
`getconvoca.app`, ruta exacta `/api/download.php` y esquema permitido.

## 2. `POST /api/update.php` — comprobar actualización (`action=check`)

Cuerpo JSON (`Content-Type: application/json`):

| Campo | Tipo | Cuándo | Valor |
|---|---|---|---|
| `action` | string | siempre | `check` |
| `plugin_slug` | string | siempre | slug de producto: `convoca-core`, `convoca-enroll`, `convoca-theme`, `convoca-brand`… (en temas es el slug de producto, no el stylesheet) |
| `current_version` | string | siempre | versión instalada: `Version:` del plugin o `Version` de `style.css` del tema |
| `channel` | string | siempre | `stable` \| `beta` \| `nightly` (por defecto `stable`) |
| `wp_format` | bool | siempre | `true` (booleano JSON; el servidor responde `false` literal si está al día) |
| `license_key` | string | solo productos PRO con clave guardada | `License_Manager::get_license()['key']` |
| `site_url` | string | solo productos PRO con clave guardada | `home_url()` (el mismo valor que envía `License_Manager::validate_key()`) |

A los productos **gratuitos** (`convoca-core`, `convoca-license-generator`, `convoca-brand`) no se
les envía la licencia aunque el sitio tenga una: el servidor la ignora en ellos.

Productos PRO (se envía licencia): `convoca-enroll`, `convoca-members`, `convoca-gateway`,
`convoca-shifts`, `convoca-publisher`, `convoca-theme`, `convoca-courses`, `convoca-assistant`.

La petición sale con `timeout => 5`, `redirection => 2`, `sslverify => true` y cabecera
`User-Agent: Convoca-Core/<versión>; <home_url>`.

### Respuesta

- **Hay versión nueva** (HTTP 200, objeto JSON crudo): se validan antes de inyectar:
  - `slug` = slug pedido;
  - plugin: `type` ausente o `plugin`, `plugin` = `<slug>/<slug>.php` = archivo instalado;
  - tema: `type` = `theme`, `theme` = stylesheet esperado (`convoca-theme` → `convoca`,
    `convoca-brand` → `convoca-brand`);
  - `version_compare( new_version, installed_version, '>' )`;
  - `package` con host y ruta permitidos (ver § 1).

  Se guardan solo los campos que WordPress entiende: `slug`, `plugin` o `theme`,
  `new_version`, `url`, `package`, `tested`, `requires`, `requires_php`, `icons`, `banners`,
  `sections` (`description`, `changelog`) y `upgrade_notice`. **No** se añaden `id`,
  `autoupdate`, `disable_autoupdate`, `translations` ni `compatibility`.

  En `update_plugins` el ítem se inyecta como **objeto** en `response[<plugin file>]`.
  En `update_themes` se inyecta como **array** en `response[<stylesheet>]` con
  `theme => <stylesheet>` (el núcleo de WordPress guarda los ítems de tema como arrays).
- **Al día** (HTTP 200, literal `false`, o sobre `{"success":true,"data":null}`): se quita una
  oferta obsoleta nuestra de `response` y se rellena `no_update` (sin tocar una oferta de wp.org).
- **Error** (4xx/5xx, sobre `{"success":false,"code":…,"message":…}`): no se ofrece nada; si había
  una oferta nuestra obsoleta se retira. Códigos que generan aviso de administración:
  `license_required`, `license_revoked`, `license_suspended`, `license_not_active`,
  `license_expired`, `product_not_covered`, `site_not_activated`.

## 3. Ficha (`plugins_api` / `themes_api`)

`POST /api/update.php` con `{"action":"info","plugin_slug":"<slug>","channel":"<canal>"}` y, en
PRO con clave, `license_key` + `site_url` **en el cuerpo JSON** (nunca en la query). La respuesta
es un sobre `{"success":true,"data":{…}}`; el cliente desempaqueta `data` y lo devuelve como
`stdClass`:

- `plugins_api` solo intercepta `plugin_information` para slugs de plugins gestionados;
- `themes_api` solo `theme_information` cuando `$args->slug` es un stylesheet gestionado
  (`convoca`, `convoca-brand`); pide el `info` con el slug de producto y devuelve `slug` =
  stylesheet, `type = theme`, `theme = stylesheet`;
- si `$res` ya es un objeto (respondió wp.org) se devuelve intacto; si la API falla sin caché se
  devuelve `WP_Error( 'convoca_update_info_unavailable', … )` (no se consulta wp.org);
- la ficha se cachea 1 h.

## 4. Canales

- Por defecto `stable`.
- Opción de WordPress `convoca_update_channel` o filtro `convoca_update_channel`. Valores
  admitidos: `stable`, `beta`, `nightly`; cualquier otro valor cae a `stable`.
- `wp option update convoca_update_channel beta` (WP-CLI) cambia el canal. El canal forma parte
  de la clave de caché: cambiarlo fuerza consulta nueva en la siguiente comprobación.
- El canal se envía tanto en `check` como en `info`, para plugins y temas.

## 5. Caché y cortacircuitos

- Transients de sitio (`set_transient`/`get_transient`), con índice para purgarlos de golpe.
  - Clave de `check`: `convoca_upd_` + `substr( md5( "$slug|$current_version|$channel|$lic_fp" ), 0, 32 )`.
  - Clave de `info`: `convoca_upd_info_` + `substr( md5( "$slug|$channel|$lic_fp" ), 0, 32 )`.
  - `$lic_fp` = `substr( hash( 'sha256', $key . '|' . home_url() ), 0, 12 )`: la clave de licencia
    en claro **nunca** aparece en el nombre ni en el valor de un transient ni en un log.
- Valor de `check`: `array( 'status' => 'update'|'uptodate'|'error', 'response' => array|null, 'code' => '' )`.
- TTL: `update`/`uptodate` 3600 s; `error` 1800 s; `info` 3600 s; índice `convoca_upd_keys` 12 h.
- Invalidación:
  - `current_version` o canal distintos → otra clave → consulta nueva;
  - `upgrader_process_complete` (plugin o tema, individual o por lote) purga la caché del producto;
  - `update_option_convoca_license`, `add_option_convoca_license` y `delete_option_convoca_license`
    purgan todas las claves `convoca_upd_*`/`convoca_upd_info_*` y los avisos;
  - filtro `convoca_update_force` (o `convoca-core` purga manual) fuerza consulta aunque la caché
    esté caliente.
- **Cortacircuitos** (`convoca_upd_circuit = ['until'=>int,'code'=>string]`): 429 → `Retry-After`
  acotado a 60–3600 s (60 s si falta); fallo de red, 5xx o respuesta inválida → 900 s. Mientras
  está vigente no se hace ninguna petición (ni `check` ni `info`). En una pasada, el primer fallo
  de red/5xx/429/inválido corta el bucle de productos restantes.
- Respuesta a un 429: el límite del servidor es 60 peticiones/min/IP; con la caché de 1 h cada
  sitio hace como mucho una petición por producto y hora (11 productos gestionados como peor caso)
  y el cortacircuitos absorbe las coincidencias de varios sitios tras la misma IP.

## 6. Licencia y estados

La licencia se lee con `License_Manager::get_license()` y viaja solo en el cuerpo POST JSON de los
productos PRO. El servidor decide; el cliente traduce el `code` estable:

| Estado | `check` del servidor | Cliente |
|---|---|---|
| Gratuito | objeto con `package` firmado `free` (600 s) | ofrece y descarga normal |
| PRO sin clave guardada | 403 `license_required` | no ofrece; aviso «Activa tu licencia para recibir actualizaciones de X.» |
| PRO revocada | 403 `license_revoked` | no ofrece; aviso «La licencia está revocada…» |
| PRO suspendida / no activa | 403 `license_suspended` / `license_not_active` | no ofrece; aviso |
| PRO caducada | 410 `license_expired` | no ofrece; aviso «La licencia ha caducado…» |
| PRO no cubre el producto | 403 `product_not_covered` | no ofrece; aviso |
| Sitio no activado | 409 `site_not_activated` | no ofrece; aviso «Este sitio no está activado en la licencia…» |
| PRO válida y activada | objeto con `package` firmado (300 s, `license_id`) | ofrece; `download.php` revalida al descargar |

Los avisos de administración se guardan en el transient `convoca_upd_avisos` (12 h), por slug +
código, son descartables (`notice-warning is-dismissible`), enlazan a
`admin.php?page=convoca-license` y se muestran como mucho una vez al día por producto. Al cambiar la
opción de licencia se purgan y la siguiente comprobación vuelve a consultar.

## 7. Renovación de la firma caducada antes de descargar

El transient `update_plugins`/`update_themes` vive 12 h y las URLs firmadas caducan en 300 s (PRO)
o 600 s (gratuitos). `upgrader_package_options` (mismo hook para `Plugin_Upgrader` y
`Theme_Upgrader`) revisa el `package` antes de descargar:

1. Si no es de nuestro `download.php`, lo deja igual.
2. Lee `expires` de la query y el slug de producto de `file=` (`convoca-<nombre>-<x.y.z>.zip`).
   Si `expires >= time() + 60`, lo deja igual.
3. Si está caducado (o falta `expires`), pide un `check` fresco **sin caché** para ese slug con la
   versión instalada del plugin o del tema y sustituye `package` por el nuevo si es válido.
4. Si el refresco falla (403 de licencia, red, 429) deja el `package` original: WordPress mostrará
   su error de descarga. Si fue 403 de licencia, invalida la caché del producto y anota el aviso.

## 8. Auto-actualización (decisión D4: la decide el administrador)

- El módulo **no** engancha `auto_update_plugin` ni `auto_update_theme`, y **no** añade
  `autoupdate` ni `disable_autoupdate` a la oferta.
- Plugins: si el administrador activa «Habilitar actualizaciones automáticas», WordPress añade
  `convoca-<slug>/convoca-<slug>.php` a la site option `auto_update_plugins`; el cron
  (`wp_maybe_auto_update()` → `wp_update_plugins()`) pasa por nuestro filtro, descarga con la firma
  renovada y aplica. Si lo desactiva, no se aplica.
- Temas: el toggle de «Apariencia → Temas» añade el stylesheet (`convoca`, `convoca-brand`) a
  `auto_update_themes`; el cron llama a `wp_update_themes()` → nuestro filtro → `Theme_Upgrader`.
- `requires_php` de la oferta lo respeta el auto-actualizador de WordPress (plugins y temas).
- Los ganchos se registran siempre, también en cron. No se añade la cabecera `Auto Update: true`
  ni `Update URI` a ningún plugin ni a `style.css`.

## 9. Productos gestionados

- **Plugins** (filtro `convoca_update_slugs`): `convoca-core`, `convoca-license-generator`,
  `convoca-enroll`, `convoca-members`, `convoca-gateway`, `convoca-shifts`, `convoca-publisher`,
  `convoca-courses`, `convoca-assistant`. Solo se consultan los instalados (`get_plugins()` cuyo
  directorio es el slug). `convoca-brand` **no** es un plugin y no está en esta lista.
- **Temas** (filtro `convoca_update_themes`, mapa producto → stylesheet):
  `convoca-theme` → `convoca` (PRO) y `convoca-brand` → `convoca-brand` (gratuito). Solo se
  consultan/inyectan si `wp_get_theme( $stylesheet )->exists()`.
- **Fuera**: mu-plugins y `convoca-ext-gateway`.
- Lista de productos PRO (filtro `convoca_update_pro_slugs`): `convoca-enroll`,
  `convoca-members`, `convoca-gateway`, `convoca-shifts`, `convoca-publisher`, `convoca-theme`,
  `convoca-courses`, `convoca-assistant`.

## 10. Convivencia con wp.org

- Si `response[<clave>]` ya tiene una oferta de wp.org con `new_version` mayor o igual que la
  nuestra, se respeta wp.org. Si la nuestra es mayor, se sustituye y se quita de `no_update`.
- `plugins_api` / `themes_api`: si `$res` ya es objeto, se devuelve tal cual.
- Al publicar algún gratuito en wp.org basta quitarlo de `convoca_update_slugs` (o del mapa de
  temas) por filtro.

## 11. Filtros y opciones (resumen)

| Nombre | Tipo | Efecto |
|---|---|---|
| `convoca_update_api_url` | filtro | URL de `update.php` (solo `https://`, o `http://` en `local`) |
| `convoca_update_channel` | filtro | canal: `stable` \| `beta` \| `nightly` |
| `convoca_update_channel` | opción | igual, persistente (p. ej. `wp option update`) |
| `convoca_update_slugs` | filtro | lista de plugins gestionados |
| `convoca_update_themes` | filtro | mapa producto → stylesheet de temas gestionados |
| `convoca_update_pro_slugs` | filtro | lista de productos que exigen licencia |
| `convoca_update_force` | filtro | fuerza consulta sin leer la caché de 1 h |
| `convoca_license_api_url` | filtro (de `License_Manager`) | mover `license.php` y, por derivación, `update.php` |

Transients propios: `convoca_upd_<hash>`, `convoca_upd_info_<hash>`, `convoca_upd_keys`,
`convoca_upd_mapa`, `convoca_upd_circuit`, `convoca_upd_avisos`.

## 12. Comprobarlo en local

```bash
# Ver la oferta que ve WordPress
wp transient get update_plugins --format=json
wp transient get update_themes --format=json

# Cambiar de canal
wp option update convoca_update_channel beta

# Forzar recompilación de la oferta
wp transient delete update_plugins
wp transient delete update_themes

# Ver las claves de caché del actualizador
wp transient list --search='convoca_upd_*'
```

Tests unitarios del módulo (`tests/Unit/UpdateClientTest.php`) con respuestas HTTP simuladas en el
arnés:

```bash
vendor/bin/phpunit --filter UpdateClientTest
```
