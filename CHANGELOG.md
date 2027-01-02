## [Unreleased]

### Añadido

- **Actualizador propio desde getconvoca.app** (`Convoca\Core\Update_Client`): WordPress ofrece las
  actualizaciones de los plugins y temas Convoca (vía clásica `pre_set_site_transient_update_plugins`
  / `update_themes`, sin `Update URI`) y las aplica con el toggle de auto-actualización del
  administrador. Licencia PRO (en el cuerpo POST, nunca en logs ni transients), canal `stable`/`beta`/
  `nightly`, caché de 1 h con cortacircuitos, renovación de la firma caducada antes de descargar,
  avisos de licencia y convivencia con wp.org. Contrato en `docs/API.md`.

## [2.6.8] — 2027-01-02

### Corregido

- **Correcciones del banco Convoca 2027 (25 issues de QA, UX y accesibilidad)**

## [2.6.7] — 2026-12-22

### Corregido

- **H-212** — Documentos, memorias e importaciones con datos personales son descargables por URL en producción
- **H-005** — El IBAN se borra al guardar ajustes si falta o cambia CONVOCA_ENCRYPTION_KEY: la preservación no recibe el valor anterior
- **H-007** — Los reintentos de webhook se detienen tras el primer fallo: nunca se programa el siguiente evento ni el cron horario
- **H-008** — Los PDFs firmados y sus .sig quedan descargables por URL en nginx y en instalaciones actualizadas con el .htaccess antiguo
- **H-009** — La exportación de copia de seguridad guarda el IBAN descifrado en settings.json
- **H-047** — Plazas::confirmar() comprueba el aforo fuera del cerrojo y puede sobrevender en una confirmación concurrente
- **H-048** — La importación de una copia nueva calcula mal el índice ciego del DNI porque exporta el DNI cifrado
- **H-049** — El asistente de configuración se queda sin botón «Siguiente» en el paso 2 si falta una página o shortcode opcional
- **H-050** — La desinstalación deja opciones *_backups con secretos/IBAN, convoca_license_challenge y confunde una opción con una tabla
- **H-051** — El campo «Redes sociales» de Convoca → Sitio no alimenta [convoca_socials]

## [2.6.6] — 2026-12-12

### Cambiado

- **Fuera el guardian de esquema: se queda la migracion registrada**
- Se retira la comprobacion de tablas cada 12 h; la correccion de core#152 es la de 2.6.4 (callback 1.5.0 y reparacion cuando falta migracion).

## [2.6.5] — 2026-12-12

### Cambiado

- **El esquema se comprueba por el resultado: crea las tablas que falten**
- El marcador en 1.5.0 con la tabla de la cola ausente (demo y tienda). Si falta una tabla del nucleo, se crea.

## [2.6.4] — 2026-12-12

### Cambiado

- **Actualizar crea la tabla de la cola de correo**
- La version de esquema 1.5.0 subio sin migracion registrada: el marcador avanzaba y la tabla no se creaba. Ahora hay callback y, si falta, se repara el esquema.

## [2.6.3] — 2026-12-12

### Cambiado

- **Desinstalacion completa: cola de correo, plazas, roles y capacidades**
- Faltaban la tabla de la cola de correo (core#151), las dos de plazas, dos opciones de plantillas, dos cron y todos los roles y capacidades de Convoca.

## [2.6.2] — 2026-12-12

### Cambiado

- **Cubrir la pantalla de la cola para no bajar el suelo de cobertura**
- La funcionalidad nueva dejo la cobertura en 70,9% frente al suelo 71,0%: se prueban listar, contar, la pantalla y sus botones.

## [2.6.1] — 2026-12-12

### Cambiado

- **Partir la cola de correo para no subir el ratchet de phpmd**
- phpmd_total subia a 132 frente a la base 127; los metodos largos se parten y vuelve a 127.

## [2.6.0] — 2026-12-12

### Cambiado

- **Cola de correo con reintentos y pantalla para mirarla**
- Un wp_mail que falla deja de perderse: la fila queda, el cron la reintenta con espera creciente y el panel avisa.

## [2.5.65] — 2026-12-12

### Cambiado

- **El panel admite avisos de pendientes aportados por cada modulo**
- core#150: filtro convoca_dashboard_pendientes y bloque Pendiente de accion que no se pinta si no hay nada.

## [2.5.64] — 2026-12-12

### Cambiado

- **Capacidades propias por modulo: el monitor deja de necesitar las del blog**
- core#148: actividad, centro_turno y los CPT de cursos ya no usan capability_type post; el rol monitor_actividad pierde las ocho primitivas *_posts y las pantallas del modulo pasan a su capacidad real.

## [2.5.63] — 2026-12-11

### Cambiado

- **El menu Convoca deja solo lo del dia a dia y el monitor no entra al blog**
- core#149: submenu «Sistema» con las pantallas de mantenimiento, sin romper URLs.
- core#148: el monitor no ve ni abre Entradas, Medios ni Comentarios; las primitivas siguen por actividades y cursos.

## [2.5.62] — 2026-12-11

### Corregido

- **`[convoca_stats]` en modo oscuro** (core#147): las tarjetas `.convoca-dato` clavaban `background: #fff`,
  así que en `.dark-mode` eran cuatro rectángulos blancos sobre el fondo del tema. Ahora toman
  `--dark-surface` y `--dark-text` con respaldo neutro.

## [2.5.61] — 2026-12-11

### Corregido

- **La aportación del evento deja de estar escondida en la caja que parecía SEO** (core#146). El campo
  «Aportación por persona» gobernaba el cobro —con importe, la inscripción nace `pendiente_pago` y se
  crea un pago en el gateway— pero vivía entre las fechas, y la ayuda de la caja decía «solo si quieres
  que los buscadores indexen este contenido como evento». Ahora:
  - el campo está **con la inscripción**, junto a plazas y plazo, donde se configura y se busca;
  - la ayuda de la caja explica que fechas y dirección alimentan los datos estructurados **y** que la
    aportación y la inscripción están abajo, y deciden si el alta es gratis o genera pago.

### Pruebas

- `CajaEventoAportacionTest`: el campo va tras el bloque de inscripción, no está duplicado y la ayuda ya
  no presenta la caja entera como SEO.

## [2.5.60] — 2026-12-11

### Corregido

- **El shortcode de cifras se lee como un panel** (core#145): `.convoca-dato` no tenía ninguna regla,
  así que los dos `<span>` salían en línea y se leía «+514Posts». Ahora `[convoca_stats]` envuelve las
  cifras en `.convoca-cifras` —rejilla de tarjetas, cifra grande y etiqueta debajo— con sus reglas en
  `convoca-common.css`, y la hoja se encola desde el propio shortcode.
- **Las etiquetas van en castellano** (core#145): «Posts», «Posts in 2026» y «Years of work» estaban
  en inglés, mezcladas con «Actividades en 2026» en la misma lista. Ahora «Publicaciones»,
  «Publicaciones en %s» y «Años de trabajo», pasadas por `__()`.

### Pruebas

- Dos pruebas nuevas: las etiquetas en castellano y la rejilla (contenedor en el HTML y regla en el
  CSS con `grid-template-columns`).

## [2.5.59] — 2026-12-11

### Corregido

- **El sello anti-bot se gasta cuando el envío se acepta, no al validarlo** (core#143). Se marcaba
  como usado en `motivo()`, antes de que el formulario mirase los datos: un correo mal escrito gastaba
  el sello y el segundo intento —ya corregido— se rechazaba como `sello_repetido`, con el formulario
  mudo hasta recargar la página. Ahora `motivo()` valida y `Anti_Bot::consumir()` gasta; el gasto va
  en el camino de éxito de cada manejador (inscripción, matrícula, acceso al alumnado y alta de
  socio). Un sello reenviado de verdad se sigue bloqueando.

### Pruebas

- `test_el_sello_es_de_un_solo_uso` reescrito al contrato nuevo: validar dos veces no gasta; gastar y
  reenviar devuelve `sello_repetido`. Más una prueba de `consumir()` con sello vacío o falsificado.

## [2.5.58] — 2026-12-11

### Cambiado

- **Sin cambio de comportamiento**: las guardas y los campos de la caja de evento salen a sus propias
  funciones (`event_meta_save_allowed`, `event_registration_box_html`, `event_registration_save`) para bajar
  el tamaño y la complejidad que medía el ratchet de PHPMD. Mismas claves, mismo HTML, mismas pruebas.

## [2.5.57] — 2026-12-11

### Añadido

- **La caja de evento abre la inscripción de una entrada** (opción C, decidida por JC el 10/12/2026). La
  ficha de la entrada es la única pantalla para anunciar la actividad y abrir su inscripción: casilla
  «Abrir inscripción», plazas (vacío o 0 = sin límite) y fecha límite. Claves
  `_convoca_event_registration`, `_convoca_event_places` y `_convoca_event_deadline`.
- **Contrato de lectura para `convoca-enroll`**: `event_registration_open()`, `event_places()` y
  `event_deadline()`. Core no sabe que Enroll existe: solo guarda y expone.
- **Un plazo ilegible no cierra la inscripción**: se trata como «sin plazo», porque un dato corrupto no
  puede dejar a la gente fuera. La fecha se normaliza con `event_datetime_sanitize()`.
- **El panel en español**: las etiquetas de la caja salían en inglés porque el plugin solo traía `en_US`;
  ahora hay catálogo `es_ES`.

### Pruebas

- Cuatro pruebas nuevas: guardado de casilla, plazas y plazo; cero plazas como «sin límite»; la puerta de
  la inscripción (sin evento, sin casilla, plazo vencido, futuro e ilegible) y las fechas del plazo.

## [2.5.56] — 2026-12-10

### Corregido

- **Un objeto sin aforo ya no está «cerrado», está sin límite** (core#142). `aforo()` devuelve 0 tanto si el
  objeto no está en la tabla como si se dejó a propósito sin tope, y `libres()` lo leía como «cero plazas»:
  la ficha de un curso anunciaba «Plazas sin límite» y al matricularse el motor respondía «No quedan plazas».
  Nuevo `Plazas::ilimitado()`, que es la pregunta explícita, y `reservar()`, `confirmar()` y `promover()`
  dejan de tratar el cero como puerta cerrada.
- **Pruebas de los tres casos**: sin aforo entra, con aforo 0 y ocupadas entra, con aforo y hueco entra, y
  con el aforo lleno sigue devolviendo `sin_plazas`.

## [2.5.55] — 2026-12-09

### Añadido

- **Aviso `convoca_plaza_promovida`.** Cuando Core saca a alguien de la lista de espera mueve la plaza, pero
  no sabe si detrás hay una inscripción, una matrícula o un turno. Ahora avisa con la plaza, el tipo y el
  objeto para que el plugin dueño actualice su entidad. Sin esto, en `enroll` la persona promovida se
  quedaba «en lista de espera» con la plaza ya reservada.

## [2.5.54] — 2026-12-09

### Corregido

- **La corrección de la columna no se aplicaba a quien ya estaba en 1.4.0.** El paso de migración solo
  corre cuando la versión guardada es menor: en la demo ya estaba en 1.4.0, así que el `ALTER` nuevo no se
  ejecutó nunca. El esquema sube a **1.4.1** con el mismo paso, que es idempotente y deja `persona_ref`
  anulable de verdad.

## [2.5.53] — 2026-12-09

### Corregido

- **El esquema 1.4.0 no dejaba la columna anulable.** `dbDelta` no cambia la nulabilidad de una columna
  existente: el esquema subía a 1.4.0 con `persona_ref` todavía en `NOT NULL` y el alta anónima seguía
  fallando. Ahora la migración hace el `ALTER` explícito y convierte a `NULL` las filas con `0`, que son las
  anónimas antiguas. Comprobado en la demo tras aplicarlo.

## [2.5.52] — 2026-12-09

### Corregido

- **Las inscripciones anónimas ya no se colapsan en una plaza.** `persona_ref` se guardaba como `0` cuando
  no hay socio, y la clave única (objeto, persona) solo permitía **una** fila con `0`: la segunda inscripción
  sin socio fallaba con «no se pudo guardar la plaza». Medido de punta a punta en la demo: 7 inscripciones
  reales producían 1 sola plaza. Ahora la columna admite `NULL` y cada anónimo tiene la suya; migración de
  esquema **1.4.0**.
- **Volver a inscribirse tras cancelar ya no revienta.** Al liberar, la fila se queda en la tabla y la clave
  única impedía insertar otra para la misma persona. `reservar()` reactiva la fila anterior en vez de
  intentar crearla.

## [2.5.51] — 2026-12-08

### Añadido

- **Primitiva única de plazas (`Convoca\Core\Plazas`, core#140).** La mecánica de aforo se escribe una vez
  para todo el ecosistema: `reservar`, `confirmar`, `liberar`, `promover`, `libres` y `estado`, con dos
  tablas propias (`convoca_plazas` y `convoca_plazas_objetos`) y un barrido horario de reservas vencidas.
  `enroll` y `courses` conservan su entidad y su pantalla; solo comparten la cuenta. Decisión de JC: opción A.
- **Migración de esquema 1.3.0** que crea esas tablas en los sitios ya instalados (no solo al activar).

### Corregido

- **Confirmar desde la lista de espera ya no sobrevende.** `confirmar()` aceptaba una plaza `en_espera` y la
  daba por confirmada sin mirar el aforo; ahora exige hueco y devuelve `sin_plazas` si no lo hay.
- **La secuencia de socios deja de borrarse con Core.** `uninstall.php` la metía entre sus tablas, pero quien
  la escribe es `convoca-members` y ahí vive el número de socio (core#212).

## [2.5.50] — 2026-12-07

### Traducciones

- **Catálogo gettext al día.** El `.pot` se regenera con `wp i18n make-pot` contra la versión
  actual: las cadenas nuevas existen para quien traduce y las referencias apuntan a ficheros que
  están en el repositorio.

## [2.5.49] — 2026-12-07

### Añadido

- **`/.well-known/convoca-license.txt` (license-api#48).** El servidor de licencias comprueba que un
  dominio es de quien dice ser: manda un token al activar y lee el que el sitio publica. Sin esto,
  `site_url` era lo que declarara el cliente y el límite de sitios contaba cadenas, no instalaciones.

  WordPress no puede escribir en `.well-known/` —el directorio puede no existir y el usuario del
  fichero no tiene por qué poder crearlo—, pero sí puede servirlo con una regla de reescritura, que es
  lo que hace `includes/Well_Known.php`.

  El token se sirve en claro y sin comprobar sesión: no es un secreto, lo que acredita es que quien
  controla el sitio puede publicar en él. Sin token guardado la ruta devuelve **404**, no un 200 con el
  cuerpo vacío: un fichero vacío se leería como «el sitio está bien» y el servidor no podría distinguir
  «no lo publica» de «no lo ha configurado todavía». Solo se guarda lo que parece un token
  (hexadecimal de 16 a 128); cualquier otra cosa se descarta.

  Si el servidor deja de mandar el token, se borra el guardado: uno viejo ya no acredita nada.

### Pruebas

837 pruebas, 3.746 aserciones. 7 nuevas para el fichero de verificación.

## [2.5.48] — 2026-12-06

### Corregido

- **El limitador de intentos distingue dónde está el formulario (#111, members#46).** Agotar el cupo por
  persona **cierra la puerta en el acceso** —el atacante prueba contraseñas contra una cuenta concreta y,
  sin bloqueo por cuenta, sigue desde otra dirección— y **solo refuerza la conexión en los formularios
  públicos**, donde el correo lo escribe cualquiera y bloquear por identidad deja que un tercero eche a una
  socia mandando intentos con su dirección.
- **El refuerzo ya no tumba la sede.** Bajaba el tope de conexión a `$max`, así que los intentos de una
  persona dejaban fuera a todas las de su línea. Ahora baja a `max( 2 × max, max + 10 )`: la mitad del
  normal, que sigue frenando a quien cambia de identidad sin cerrarle la puerta a nadie.
- **Los monitores dejan de recibir avisos que no les tocan (#136).** Un aviso de pago fallido o una
  solicitud de baja —con el nombre de la persona— llegaban a `monitor_actividad` porque el aviso iba a
  «administradores y monitores» sin más. Ahora cada aviso declara la capacidad que da derecho a verlo
  (`convoca_manage_payments`, `convoca_manage_hours`, `manage_inscripciones`,
  `convoca_shifts_manage_turnos`) y sin capacidad solo llega a administradores.
- **La desactivación de licencia ya no borra sin confirmación (#134).** Se ignoraba la respuesta del
  servidor: si fallaba, la licencia se borraba aquí y la plaza seguía ocupada allí, sin forma de moverla a
  otro sitio. Ahora el 2xx con `success` o un 404/410 liberan; un 500, un fallo de red o un cuerpo sin
  confirmación **no** borran, dejan la clave apuntada y el cron lo reintenta cada hora. Y hay un botón de
  «Desactivar de todas formas» para que nadie quede atrapado si el servidor está muerto.
- **`[convoca_relacionadas]` con tope (#131).** `number=100000` convertía una página pública en una
  consulta de cien mil filas. Máximo doce.
- **Los ajustes del respaldo, en una sola lista (#137).** Estaban copiados al exportar y al restaurar:
  añadir una opción en un lado hacía que la copia se exportara y la restauración la descartara en silencio.

### Pruebas

15 casos nuevos sobre el limitador (por contexto, con la comprobación al revés: con el tope antiguo fallan),
3 sobre la lista del respaldo y los de la licencia (no borra sin confirmación, no borra sin red, 404 libera,
forzado sí y dice qué pasó). 830 pruebas, 3738 aserciones.

## [2.5.47] — 2026-12-06

### Corregido

- **Los webhooks asíncronos ya no llevan datos en la opción `cron` (#124).** Se programaba
  `wp_schedule_single_event( time(), 'convoca_webhook_dispatch', array( $event, $payload ) )`: la carga
  útil —con datos de socios y de pagos— quedaba serializada en la opción `cron`, que WordPress **carga
  en cada petición**.
- **Y no se descartan eventos legítimos.** WordPress descarta un evento idéntico programado en los 10
  minutos anteriores. Dos cambios del mismo tipo con los mismos datos —una asistencia que va A→B→A—
  producían el mismo evento y **el segundo se perdía sin avisar**.
  Ahora cada evento es una fila en `convoca_webhook_retries` y el cron se despierta **sin argumentos**:
  la programación es una, no lleva datos dentro y nada se deduplica por parecerse. El reclamo atómico
  de cada fila sigue impidiendo entregar dos veces la misma.

### Pruebas

2 casos: que el evento de cron queda sin argumentos, y que dos eventos iguales seguidos se encolan los
dos. 816 pruebas, 2718 aserciones.

## [2.5.46] — 2026-12-06

### Corregido

- **El cerrojo deja de preguntar por el esquema cada vez (#125).** `acquire_lock()` hacía `SHOW TABLES`
  y `SHOW COLUMNS` en **cada** cerrojo, y un cerrojo se toma muchas veces por petición (créditos de
  horas, CRUD de webhooks, importaciones): siete consultas por cerrojo, dos de ellas de metadatos. La
  tabla no aparece ni desaparece a mitad de una petición, así que se pregunta una vez por proceso y se
  cachea; lo mismo para la columna `owner`.
- **El bucle de reintentos ya no construye la clase (#122).** `new self()` dentro del bucle volvía a
  registrar los 13 ganchos del constructor **en cada vuelta**: hasta 650 `add_action` en una sola
  ejecución de cron. `deliver()` es estático y no necesita el objeto; los ganchos se registran una vez,
  donde se instancia el gestor.

### Pruebas

6 casos nuevos: que la existencia de la tabla y la columna quedan en caché y la segunda llamada no
repite nada, que la consulta de esquema vive en un solo sitio del fichero, y que `deliver()` es
estático y ya no queda ninguna construcción de la clase. 815 pruebas, 2714 aserciones.

## [2.5.45] — 2026-12-06

### Corregido

- **La firma del webhook lleva marca de tiempo (#123).** Se firmaba solo el cuerpo, así que un
  `payment.completed` capturado se podía **reenviar tal cual con una firma válida**: el receptor no
  tenía forma de distinguir un evento de hace un segundo de uno de hace tres días. Ahora se envían
  `X-Convoca-Timestamp` y `X-Convoca-Signature-V1`, calculada sobre `marca.cuerpo` — el esquema de
  siempre. `X-Convoca-Signature` se mantiene para quien ya integra, así que nada se rompe.
- **La entrega usa `wp_safe_remote_post` (#123).** Con `wp_remote_post` una URL o una redirección a
  `127.0.0.1` o `169.254.169.254` se seguía: SSRF, limitado a quien puede registrar webhooks, pero
  abierto. Ahora se rechazan los destinos internos.
- **El orden del listado de registros se valida contra las columnas reales (#128).**
  `sanitize_sql_orderby()` evita la inyección pero deja pasar cualquier nombre con forma de columna:
  `?orderby=inexistente` daba `ORDER BY inexistente DESC`, y el listado salía **vacío sin error**. Ahora
  se valida contra `get_sortable_columns()` y la dirección contra `ASC|DESC`.
  - El ejemplo del informe (`?orderby=level`) **sí funcionaba**: `level` es una columna real y
    ordenable. El defecto es todo lo demás.

### Pruebas

6 casos nuevos. Uno comprobado al revés: con `wp_remote_post` en vez de la variante segura, la prueba
falla. 809 pruebas, 2703 aserciones.

## [2.5.44] — 2026-12-06

### Corregido

- **El pie del PDF repetía el nombre del sitio y no lo escapaba (#130, segunda mitad).** Salía
  «Asociación — Asociación — 2026», y el nombre entraba en el HTML de Dompdf en crudo. Cerrado el issue
  en 2.5.43 lo di por hecho con el pie del panel; esta mitad estaba unas líneas más abajo, en el
  generador del PDF, y el informe la citaba explícitamente.

### Pruebas

1 caso nuevo que comprueba las dos cosas: que escapa y que ya no se repite. 805 pruebas, 2691 aserciones.

## [2.5.43] — 2026-12-06

### Corregido

- **Si OpenSSL falla, no se guarda el dato en claro (#135).** Sin llave, `cifrar()` lanzaba; pero si
  OpenSSL devolvía `false`, **entregaba el valor tal cual**. Un DNI o un IBAN acababan en la base de
  datos sin cifrar y el llamador no tenía forma de saberlo. Ahora lanza igual que en el otro caso: la
  política es una, no dos.
- **La desinstalación no deja datos personales (#132).** Quedaban la tabla
  `convoca_pdf_templates_corruptas_backups`, la opción `convoca_security_digest_sent`, las filas
  `convoca_lock_%` y **dos directorios con datos de socios** dentro de `uploads`: `convoca-imports`
  (copias de seguridad importadas) y `convoca-memorias` (memorias anuales). Ahora se borran, dentro de
  `wp_upload_dir()` y fichero a fichero, y siempre después de la guarda de «conservar datos».
  - La sospecha del informe sobre `convoca_member_sequence` («podría usar Members») es **falsa**: la
    crea `Installer` de este plugin y solo la usa él. Se sigue borrando, ahora con el motivo escrito.
- **El pie del panel escapa lo que pinta (#130).** El nombre del sitio entraba en crudo en el HTML del
  pie y la URL del filtro también. Ahora `esc_html` para el nombre y `esc_url` para el destino, más
  `rel="noopener noreferrer"` en el enlace externo.

### Pruebas

10 casos nuevos. 804 pruebas, 2688 aserciones.

## [2.5.42] — 2026-12-06

### Corregido

- **Un anónimo ya no puede disparar las migraciones (#133).** `maybe_upgrade()` está enganchado a
  `admin_init`, que se dispara también en `admin-ajax.php` — y ahí hay peticiones **sin sesión**: un
  visitante podía hacer que el sitio ejecutara DDL y tomara el cerrojo de una hora. Ahora, en AJAX, hace
  falta `manage_options`; la guarda va dentro de `maybe_upgrade()` y no en el enganche, para que
  cualquier camino nuevo quede cubierto.
- **Y hay forma de migrar sin entrar al panel.** `wp convoca-core migrar` ejecuta las pendientes (y
  `--estado` solo informa). Era el cabo suelto del arreglo de #121: en un sitio donde nadie abriera el
  escritorio, la migración no corría nunca. En consola se fuerza el chequeo, porque la caché de 24 h
  escondería el trabajo.

### Pruebas

4 casos nuevos: AJAX sin permisos no ejecuta, con permisos sí, fuera de AJAX se comporta como siempre,
y el comando existe y está registrado. Comprobado al revés: sin la guarda, el primer caso falla.
797 pruebas, 2667 aserciones.

## [2.5.41] — 2026-12-06

### Corregido

- **La migración de esquema 1.2.0 se ejecuta (#121).** Estaba declarada como `2.3.28` mientras
  `CONVOCA_COMMON_DB_VERSION` es `1.1.0`, y `run_upgrades()` exige `$version <= $to`: `2.3.28 <= 1.1.0`
  es falso, así que la limpieza de las tablas del prefijo viejo **no se ejecutaba nunca** y se daba por
  hecha. Renumerada a esquema (`1.2.0`) y subida la constante.
- **El borrado masivo de registros funciona (#127).** El formulario de la tabla era `method="get"` y el
  manejador espera `$_POST['log_ids']` con `check_admin_referer( 'bulk-logs' )`: la condición nunca se
  cumplía. Ahora es POST con nonce, y los filtros viajan como campos ocultos para no perder la vista.
- **La alerta de límite de intentos vuelve a contar (#120).** El contador buscaba
  `%Rate limit exceeded%` y el aviso que se escribe dice «Límite de intentos superado»: la alerta de
  fuerza bruta estaba muerta. Ahora la marca es una constante de `Utils` que usan las dos mitades.
- **`$_POST` sin `isset` en el asistente (#138).** `wizard_step` y las horas de apertura y cierre se
  leían a ciegas: aviso de PHP en cada guardado con el campo ausente, y un paso 0 sin explicación.
- **`hash_equals()` con un array ya no es un fatal (#129).** Si el transient del preview no era un
  array, o el token llegaba manipulado como array, la importación moría con `TypeError` en vez de decir
  «token inválido».
- **Se retira la sección de «hooks lentos» de la sonda (#126).** Medía con `add_action( 'all', … )` en
  prioridad 0 y 999, y eso no mide un gancho: `all` se dispara **dentro** de cada `do_action`, así que
  entrada y salida van seguidas y la sección salía siempre vacía — dando a entender que no había hooks
  lentos. WordPress no ofrece forma pública de cronometrar un gancho entero; antes que una métrica que
  miente, no hay métrica.

### Pruebas

13 casos nuevos. Dos comprueban el arreglo **al revés**: la numeración antigua (`2.3.28` con destino
`1.1.0`) no ejecuta nada, y el test de la importación falla con `TypeError` si se quita la guarda.
793 pruebas, 2659 aserciones.

## [2.5.40] — 2026-12-06

### Corregido

- **La exportación de registros va por tandas (#116).** Se vuelca con `LIMIT/OFFSET` de 1.000 en
  1.000 en vez de traer la tabla entera a memoria; la fila usa la misma neutralización de fórmulas
  que el CSV completo.
- **El PDF de pagos pagina y lee los metas en bloque (#117).** `posts_per_page => -1` pasa a tandas
  de 500 con `fields => 'ids'` y una sola consulta de metas por tanda, no una por pago.
- **Intentos y purgas comparten reloj (#119).** `Intentos` escribe en UTC con `gmdate()`, igual que
  las ventanas que comparan y purgan: en Madrid la purga de 24 h se comía dos horas de registros.

## [2.5.39] — 2026-12-06

### Corregido

- **El correo ya no recorre todas las páginas del sitio (#118).** La página del panel se busca con
  una consulta acotada por shortcode, se guarda 12 h y se invalida al guardar una página: antes
  cada correo cargaba todo el contenido, dos veces.
- **La memoria mensual se genera sola y el PDF no queda expuesto (#115).** El gancho semanal se
  programa al activar (y se limpia al desactivar y al desinstalar); el PDF va a una carpeta con
  `Deny from all` y su nombre lleva un token aleatorio, así que ya no hay URL predecible con
  ingresos y socios del mes.

## [2.5.38] — 2026-12-06

### Corregido

- **La importación ya no asigna registros a entidades ajenas (#109).** Sin correspondencia, la
  inscripción queda a 0 con `_convoca_old_actividad_id`, y el responsable de un turno se resuelve
  por la ficha importada (enlazada por correo), no por su id antiguo.
- **Las horas no se pierden en silencio si el cerrojo está ocupado (#114).** Se reintenta tres veces
  con espera corta, queda un aviso en el log y `Hour_Ledger::ultimo_error()` dice `ocupado`.

## [2.5.37] — 2026-12-06

### Corregido

- **Los ZIP de importación abandonados se borran solos (#107).** «Cancelar y borrar temporal» ya
  hace lo que dice (`admin_post_convoca_import_cancel`: fichero y vista previa) y un cron horario
  purga los `import-*.zip` con más de una hora.
- **El ZIP de copia no lleva DNI descifrados ni la clave de la pasarela (#108).** El DNI viaja tal
  cual está guardado (cifrado) y `settings.json` sale sin `secret_key`, `api_key` ni `api_secret`.

## [2.5.36] — 2026-12-06

### Corregido

- **Un sello antibot falsificado se trata como bot (#110).** Antes se dejaba pasar como si no
  hubiera sello. El sello va atado a la acción y es de un solo uso (transient por identificador).
- **El limitador ya no bloquea a una persona por su correo (#111).** Un contador por identidad no
  puede cerrar la puerta: cualquiera bloqueaba a una socia enviando intentos con su correo. Ahora
  endurece el tope de conexión y deja pasar.
- **La IP real se resuelve con proxies de confianza (#111).** `convoca_trusted_proxies` (IPs o
  CIDR); sin confianza manda `REMOTE_ADDR`, y detrás de Cloudflare ya no comparten contador todos.
- **Purga diaria de los contadores caducados (#111).** `Rate_Limit_Red::purgar()` en el cron
  `convoca_rate_limit_purge`: ya no quedan filas en `wp_options` hasta que alguien abra el listado.

## [2.5.35] — 2026-12-06

### Corregido

- **La clave secreta de Redsys ya no viaja en el HTML (#106).** El paso 4 del asistente deja el
  campo vacío, avisa de que está configurada y solo la pisa si se escribe una nueva. Antes se
  servía en `value` en cada carga y quedaba en el código fuente, el autocompletado y las capturas.
- **Los avisos push no se publican en ntfy.sh sin token (#112).** Es un servicio público: sin
  `token` en la configuración no se envía nada, y con él va el `Authorization: Bearer`.
- **La copia informativa no reenvía credenciales ajenas (#113).** Si el cuerpo lleva un enlace con
  token o clave, la copia va con un resumen en vez del cuerpo; también se puede marcar con
  `sensitive` en el contexto.

## [2.5.34] — 2026-11-29

### Corregido

- **Etiqueta de higiene**: «Turnos centro social» pasa a «Turnos de voluntariado»; el texto era una
  referencia de cliente colada en el informe de memoria del núcleo. Sin cambio de datos ni de cálculo.

## [2.5.33] — 2026-11-27

### Corregido

- **Sin clave de cifrado no se guardan datos sensibles en claro (#65).** `Cifrado::cifrar()` falla
  cerrado con `RuntimeException`; el guardado del IBAN avisa en Ajustes y conserva el valor anterior.

## [2.5.32] — 2026-11-27

### Corregido

- **Las horas no se duplican (#45).** `Hour_Ledger::credit()` toma un cerrojo por origen antes de buscar e
  insertar; dos productores simultáneos producen un solo `registro_hora`.

## [2.5.31] — 2026-11-27

### Corregido

- **Los webhooks se entregan fuera de la petición (#49).** `dispatch()` encola un evento único de WP-Cron;
  un destino caído ya no añade 5 s al alta, al check-in ni al retorno del pago. El filtro
  `convoca_webhook_async` permite volver al modo síncrono.

## [2.5.30] — 2026-11-27

### Corregido

- **Los ajustes se importan al final y se revierten si falla (#41).** Una entidad rota ya no deja la pasarela
  o los planes cambiados; `import_settings()` guarda el valor previo y lo restaura ante cualquier error.

## [2.5.29] — 2026-11-27

### Corregido

- **Un proceso caducado no libera el cerrojo de su sucesor (#46).** Cada cerrojo lleva propietario; `acquire_lock()`
  devuelve el token y `release_lock()` solo borra la fila si el token coincide.

## [2.5.28] — 2026-11-27

### Corregido

- **La cola de webhooks no entrega dos veces (#48).** Cerrojo atómico de ejecución, reclamo por fila con
  `UPDATE ... WHERE status = 'pending'`, solo se leen pendientes y las `processing` viejas vuelven a la cola.

## [2.5.27] — 2026-11-27

### Corregido

- **El primer reintento de webhook respeta el backoff (#47).** Se programa un evento único a 60 s y se
  compara `scheduled_at` en UTC, sin mezclar con la hora local del sitio.

## [2.5.26] — 2026-11-27

### Corregido

- **Un módulo incompatible no figura como activo (#68).** `register()` publica el módulo en el mapa solo
  después de validar núcleo, features y capacidades; si falla, no entra y `is_active()` devuelve falso.

## [2.5.25] — 2026-11-27

### Corregido

- **La copia se escribe por lotes, sin retener todas las filas (#44).** Cada CSV va a un fichero
  temporal y el ZIP lo lee del disco al cerrarse; ya no hay `$all_rows` con decenas de miles de socios.

## [2.5.24] — 2026-11-27

### Corregido

- **La limpieza del prefijo viejo no borra por conteo (#61).** Sin la marca humana
  `convoca_migracion_prefijo_verificada`, la tabla vieja se deja y se avisa; un número igual de filas
  no demuestra que el contenido sea el mismo.

## [2.5.23] — 2026-11-27

### Seguridad

- **Copia de datos y copia de configuración son permisos distintos (#43).** Sin `manage_options`, el ZIP
  no incluye `settings.json` y no se puede importar la entidad `settings`; `common_manage_backup` sigue
  bastando para las entidades de datos.

## [2.5.22] — 2026-11-27

### Corregido

- **El historial de migraciones registra de verdad (#69).** `Upgrade_Manager::run_upgrades()` anota cada
  migración buena y cada fallo, con versión, duración y error. El historial se borra al desinstalar.

## [2.5.21] — 2026-11-27

### Corregido

- **Desinstalar borra todo lo del núcleo (#52).** La lista incluye las opciones creadas por constante
  (sitio, correo, ntfy, licencia, plantillas, entrada y asistente), borra por prefijo los `convoca_rl_*`
  y `convoca_webhook_log_*`, y elimina también `convoca_intentos` y `convoca_member_sequence`.

## [2.5.20] — 2026-11-27

### Corregido

- **El rechazo de horas entra en el catálogo de webhooks (#50).** `volunteer.hours_rejected` ya se puede
  elegir al suscribir un webhook.
- **«Probar» devuelve el resultado real (#50).** `test_webhook()` devuelve lo que diga la entrega, no `true`
  de cortesía.

## [2.5.19] — 2026-11-27

### Seguridad

- **El monitor no edita, borra ni publica entradas del blog (#55).** Un filtro de `map_meta_cap`
  devuelve `do_not_allow` para objetos `post` cuando el usuario tiene `monitor_actividad`; las
  actividades y los turnos siguen igual.

## [2.5.18] — 2026-11-27

### Corregido

- **Las dos puertas del alta generan aviso (#59).** `Notifications` escucha `convoca_member_created` y
  `convoca_members_created`: el formulario y `Process_Member` dejan la misma notificación.

## [2.5.17] — 2026-11-27

### Corregido

- **Sin sello de firma no se devuelve el PDF como firmado (#66).** Si el directorio no permite
  escribir el `.sig`, `add_acceptance_stamp()` registra el fallo y devuelve `false`.

## [2.5.16] — 2026-11-27

### Corregido

- **La dependencia `turnos` se detecta como faltante (#67).** `get_missing_dependencies()` resuelve el
  alias con el mismo mapa que `has()`; sin Convoca Shifts, el módulo ya no puede activarse a medias.

## [2.5.15] — 2026-11-27

### Corregido

- **El asistente no publica páginas de módulos ausentes (#60).** Si el shortcode no está registrado,
  la página no se crea, el paso queda incompleto y el aviso nombra el módulo que falta.

## [2.5.14] — 2026-11-27

### Corregido

- **La fecha de una actividad se lee en la zona del sitio (#63).** `event_when()` construye la fecha
  con `DateTimeImmutable` y `wp_timezone()` y formatea con `wp_date()`; con PHP en UTC y el sitio en
  Madrid, las 18:00 siguen siendo las 18:00.

## [2.5.13] — 2026-11-27

### Corregido

- **Los registros enmascaran correo e IP (#64).** `Utils::etiqueta_privada()` pasa a ser público y
  `Mailer` y `Security_Monitor` lo usan antes de escribir: `v***@dominio` y `198.51.100.x`.

## [2.5.12] — 2026-11-27

### Corregido

- **Una clave nueva sin validar no hereda PRO (#54).** Con una licencia vigente, la clave
  introducida se guarda como `pending_key`; la clave, el tipo y las funciones actuales no cambian
  hasta que la API la valide.

## [2.5.11] — 2026-11-27

### Corregido

- **El bloque de metadatos solo pinta claves públicas (#53).** Lista blanca con filtro
  `convoca_common_meta_publicas`; una clave interna como el DNI devuelve cadena vacía.

## [2.5.10] — 2026-11-27

### Corregido

- **La copia de correos respeta la precedencia del núcleo (#57).** `enabled=false` del núcleo ya no
  se sobrescribe con el ajuste de Members; el contexto de `Mailer` con `entity_id` de actividad
  resuelve a sus monitores.

## [2.5.9] — 2026-11-27

### Corregido

- **El push exige un destino privado explícito (#51).** Sin tema configurado, o con el tema de
  fábrica `convoca_alerts`, no se envía nada; ya no hay un canal público por defecto.

## [2.5.8] — 2026-11-27

### Corregido

- **Los CSV de copia y registros neutralizan fórmulas (#42).** Cada celda pasa por
  `Utils::neutralizar_formula()`; un nombre o mensaje que empiece por `=`, `+`, `-` o `@`
  se exporta con apóstrofo y no se ejecuta al abrirlo en una hoja de cálculo.

## [2.5.7] — 2026-11-27

### Corregido

- **La junta y los monitores entran al Panel de Control con `view_reports` (#56).** El menú, el
  panel y el aterrizaje dejan de exigir `manage_options`; un suscriptor sigue sin acceso.

## [2.5.6] — 2026-11-27

### Corregido

- **La instrumentación de ganchos ya no escribe en producción (#62).** `Utils::do_action()` solo
  registra si el filtro `convoca_utils_record_fired` está activo; la opción se guarda con
  `autoload=false` y, si ya existía, se le quita el autoload al arrancar.

## [2.5.5] — 2026-11-27

### Corregido

- **La memoria mensual incluye el último día del mes (#58).** El límite pasa a ser el primer día
  del mes siguiente, exclusivo; antes el 31 de enero quedaba fuera y las cifras de la asamblea salían
  cortas.

## [2.5.4] — 2026-11-27

### Corregido

- **La copia de seguridad incluye las actividades (#40).** Se exporta el CPT `actividad` como
  `actividades.csv` y la importación lee fechas y plazas. Antes solo viajaba `proyecto` y el ZIP decía
  «Proyectos y Actividades».
- **Las inscripciones se remapean contra la actividad nueva.** El importador busca primero `actividad` y
  conserva `proyecto` solo para ZIP antiguos.

## [2.5.3] — 2026-11-11

### Corregido

- **El botón deja de quedarse bloqueado si la petición AJAX no responde**
- Se aborta a los 20 s con AbortController y se restaura el estado del botón.

## [2.5.2] — 2026-11-09

### Seguridad

- **IBAN cifrado en las opciones.** `Opciones_Cifradas` filtra `option_*` y `pre_update_option_*` de
  `convoca_members_settings` y `convoca_gateway_settings`: al leer descifra `iban`, al guardar lo cifra.
  Los consumidores siguen viendo el IBAN en claro y no hay dos caminos de lectura.

## [2.5.1] — 2026-11-09

### Seguridad

- **Copias de seguridad compatibles con el DNI cifrado.** La exportación descifra el DNI para el CSV y
  la importación lo vuelve a cifrar y genera su índice ciego. Sin llave, el comportamiento es el antiguo.

## [2.5.0] — 2026-11-08

### Añadido

- **`Intentos`**: registro de cada intento de los formularios públicos —aceptado, rechazado, bloqueado o
  detectado como bot— en la tabla `{prefijo}convoca_intentos`. Del correo y de la IP solo se guarda un HMAC:
  no hay datos personales en claro. Retención de 90 días con purga diaria (`convoca_intentos_purgar`), y
  `contar()` para medir. La tabla se crea sola en el primer uso: un sitio ya activo nunca vuelve a activarse.
- **`Anti_Bot`**: honeypot (`convoca_web`) y trampa de tiempo con sello firmado (`convoca_t`), sin servicios
  externos ni tokens. Un bot rellena el campo trampa o envía en menos de 3 segundos; el sello vale 24 horas.
  Si el formulario llega **sin** sello no se bloquea —una página cacheada puede servirse sin él— pero queda
  registrado como `sin_sello` para poder medirlo.

5 pruebas nuevas en `IntentosTest`.

## [2.4.9] — 2026-11-08

### Corregido

- **los correos y el admin ya no llevan la paleta de un cliente** (#37): `Email_Layout` y el aviso de
  copia leen el acento del ajuste del sitio (con el neutro como respaldo) y ya no clavan `#FF8700` y
  `#320028`. Las pantallas de administración (apariencia, informe de memoria, asistente de puesta en
  marcha) pasan a los colores de WordPress.
- Nuevo `Site_Settings::color()`: un solo sitio decide el color, porque los correos necesitan el valor en
  hexadecimal y no pueden usar variables CSS.

Dos pruebas nuevas: el correo usa el color configurado y, sin ajuste, cae al neutro.

## [2.4.8] — 2026-11-08

### Corregido

- **el color del sitio no ganaba a las hojas del plugin**: el `<style>` salía en `wp_head` antes de los
  estilos encolados y, con la misma especificidad, ganaba el `:root` del plugin. Se imprime al final
  (`priority 999`) y con `:root:root`, que gana por especificidad y no por orden.

## [2.4.7] — 2026-11-08

### Añadido

- **colores del sitio en Convoca → Sitio**: dos campos (acento y acento fuerte) que se imprimen como
  `--conv-accent` y `--conv-accent-strong` en la cabecera. Un sitio con un tema ajeno puede poner su
  color sin tocar CSS; vacío = el valor neutro del producto. La casilla «Usar el valor neutro» lo
  devuelve. Solo se imprime el CSS cuando hay color configurado.

Tres pruebas nuevas: saneado (hex válido, basura descartada, casilla de limpiar) y que sin colores no se
imprime nada.

## [2.4.6] — 2026-11-08

### Cambiado

- **el CSS deja de depender de la paleta del tema**: El CSS común usa tokens neutros (`--conv-*`) en vez de **44 presets del tema** y **17 colores fijos** de la paleta de un cliente. En un tema que no define esos presets, la interfaz se pintaba con la paleta de otro sitio. Los plugins usan tokens `--conv-*` con valor
  neutro y el tema de Convoca los rellena con su paleta, así que su aspecto no cambia. Prueba nueva
  (`CssTokensTest`) que falla si vuelven los presets o un color de cliente.

## [2.4.5] — 2026-11-08

### Cambiado

- **El panel de diagnóstico dice cuántos problemas hay de cada tipo.** Antes, con un solo aviso, el
  resumen decía «problemas críticos que impiden el funcionamiento»; ahora cuenta los errores y los
  avisos por separado («1 problema crítico… y 2 avisos de configuración pendientes»). Un sitio que
  funciona deja de parecer roto por una página opcional sin configurar (issue convoca-enroll#63).

## [2.4.4] — 2026-11-08

### Cambiado

- La misma corrección de 2.4.3, escrita sin añadir una rama a `prune_empty_html()`: una imagen cuenta
  como contenido marcándola antes de quitar etiquetas. Sin cambio de comportamiento; deja el ratchet de
  PHPMD donde estaba.

## [2.4.3] — 2026-11-08

### Corregido

- **La poda del correo ya no borra los párrafos que solo llevan una imagen.** `prune_empty_html()`
  decidía «vacío» por el texto, así que un párrafo con el QR de check-in (solo `<img>`) desaparecía y
  el correo prometía un QR que no llegaba. Ahora un párrafo con `<img>` se conserva; los vacíos de
  verdad (una raya, un valor ausente) siguen fuera.

### Pruebas

- 2 nuevas: un párrafo con imagen no se poda y uno vacío de verdad sí.

## [2.4.2] — 2026-11-05

### Cambiado

- La pantalla del sitio se divide en filas reutilizables (`fila_mapa`, `fila_texto`, `fila_area`) para no
  pasar el ratchet de PHPMD. Sin cambios de comportamiento: el marcado es el mismo.

## [2.4.1] — 2026-11-04

### Añadido

- **Las redes sociales y el aviso del pie también salen de la opción del sitio**: `convoca_social_links`
  se alimenta de la pantalla y `copyright_extra` admite el HTML permitido del pie (CC BY-NC, etc.).

## [2.4.0] — 2026-11-04

### Añadido

- **Pantalla «Convoca → Sitio»**: redes, etiquetas de esos enlaces, botón y bloque CTA, correo de
  voluntariado y aviso del pie, guardados en la opción `convoca_site_settings`. Los filtros del tema se
  mantienen y leen la opción como valor por defecto; un filtro del sitio añadido después manda sobre
  ella. Los datos dejan de vivir en un mu-plugin por sitio.
- **`wp convoca-core sitio claves-legado --claves="canonica=antigua,..."`**: el mapa de claves heredadas
  de los datos de evento se carga una vez y el filtro `convoca_event_meta_legacy_keys` lo lee.
- Comandos `sitio mostrar` y `sitio limpiar-claves-legado`.

### Pruebas

- 6 nuevas: saneado de enlaces y etiquetas, el filtro devuelve lo guardado, sin opción no pisa el valor
  del tema, un filtro del sitio manda, las claves heredadas salen de la opción y el comando está
  registrado.

## [2.3.57] — 2026-11-04

### Corregido

- **`[convoca_menu]` pinta un `<nav>` con nombre accesible.** El shortcode no aceptaba etiqueta y el
  contenedor salía sin `aria-label`, así que en una página con otra navegación un lector de pantalla
  anunciaba «navegación» dos veces sin poder distinguirlas (axe `landmark-unique`, medido en las 28
  páginas de biodevas.org). Ahora acepta `label` y, si no se le pasa, usa `Enlaces rápidos` para la
  barra superior y `Navegación` para el resto; el valor viaja en `container_aria_label`.
- **El arnés de pruebas pinta el contenedor del menú como WordPress**, en vez de devolver un HTML fijo:
  sin eso, una prueba del `aria-label` habría medido el doble y no el producto.

## [2.3.56] — 2026-11-02

### Añadido

- **`Utils::set_document_theme()`**: el tema de documentos tenía **dos escritores** (el asistente de
  configuración de Core y los ajustes de Members), cada uno con su copia de la validación. Ahora la
  regla vive en un sitio y los dos pasan por ella: lo que se guarda es exactamente lo que el lector
  va a devolver. Con su prueba (válido, inválido y vacío).

## [2.3.55] — 2026-11-02

### Añadido

- **`chillerlan/php-qrcode` pasa a vivir en Core**: la usaban tres plugins (Members, Courses y
  Enroll) y viajaba tres veces en cada sitio. Una sola copia compartida ahorra 1,1 MB de paquete.

### Cambiado

- **suelo de PHP 8.1 → 8.2**, que es el que ya pedía la librería de QR. Declararlo evita prometer
  compatibilidad con una versión en la que el plugin no puede funcionar.

## [2.3.54] — 2026-11-01

### Corregido

- **eventos de cron huérfanos**: las instalaciones que vienen del prefijo `bdv_`/`bde_`
  conservaban cuatro eventos sin oyente. Ocupan sitio en el array de cron (que WordPress
  carga en cada petición) y despiertan WP-Cron para nada. Se retiran al arrancar.
  Medido en la demo: 50 eventos programados, 4 huérfanos, 7 contando los de plugins
  de terceros que no se tocan.
- **`Diagnostico` cumple el gate de calidad**: el pintado se parte en cabecera y fila y
  `resultado()` baja a cuatro parámetros, con `con_arreglo()` para el texto del arreglo.

## [2.3.53] — 2026-11-01

### Cambiado

- **un solo diagnóstico**: `Admin\Diagnostico` en Core centraliza las comprobaciones
  genéricas (PHP, tablas, cron) y el pintado de la pantalla de estado. `Admin_Status`
  de Members y de Shifts dejan de duplicar el HTML y la lógica; cada plugin aporta sus
  datos. Sin cambios de comportamiento ni de textos visibles.

## [2.3.52] — 2026-11-01

### Cambiado

- **los contadores cuentan los mismos estados que los listados**

## [2.3.51] — 2026-10-30

### Cambiado

- **arranque defensivo, salud con cobertura y registro sin ruido**

## [2.3.50] — 2026-10-26

### Cambiado

- **cobertura completa y cierre de los issues del repositorio**
- El arnes emula meta_query estricto y resuelve get_users por usermeta.
- Los CSV neutralizan formulas antes de escribirlas.

## [2.3.49] — 2026-10-21

### Arreglado

- **La puerta de cobertura medía la mitad del núcleo (spec 001, cerrada).** El trabajo medía solo la suite
  unitaria (17,4 %) y la integración no la miraba nadie; peor aún, con cobertura activada el trabajo
  **fallaba y no medía nada**: las catorce anotaciones de `tests/Integration/` estaban sin cualificar y
  PHPUnit 10 las declara inválidas (`«@covers ::get_all» is invalid`), con el clover en
  `0,0 % (0/6.432)` sobre 25 avisos. La anotación `@coversDefaultClass` estaba en el docblock del
  **fichero**, donde PHPUnit no la lee.
  Ahora las dos suites se miden en una sola invocación (`--testsuite unit,integration`), las anotaciones
  van cualificadas con su clase y el porcentaje es el total del proyecto: **18,9 %** en local y **19,2 %**
  en el CI, con el suelo en 16,9 % (antes 15 %). 316 → 349 tests, 953 → 1.279 aserciones, cero fallos
  nuevos; los 8 casos que necesitan WordPress se saltan con el motivo escrito en el propio test.

## [2.3.48] — 2026-10-21

### Cambiado

- **El núcleo sólo nombra clases de plugins en `Features`.** Los tres informes de analítica comprobaban si
  el módulo estaba con `class_exists( '\Convoca\Members\CPT_Miembro' )` y compañía; ahora preguntan a
  `Features::has()`, que ya era el único detector. El día que un addon cambie el nombre de su clase, el
  núcleo no se entera.

## [2.3.47] — 2026-10-21

### Añadido

- **`Core\Member_Identity`: la identidad del socio, como contrato.** El núcleo necesita saber si hay un
  socio con la sesión abierta y si una inscripción tiene prioridad; hasta hoy eso lo resolvía cada plugin
  llamando a las clases de Convoca Members con un `class_exists` delante y su propio camino de reserva
  detrás. Ahora se pregunta a `Member_Identity` y contesta quien gestiona los socios, por los filtros
  `convoca_member_identity` y `convoca_member_priority`.
- Los valores por defecto son **el comportamiento de hoy sin gestión de socios**: nadie autenticado,
  ningún socio y prioridad concedida. La respuesta se guarda sólo durante la petición (la sesión vive en un
  transient) y `olvidar()` la descarta tras un login o un logout.

### Pruebas

- 8 casos en `MemberIdentityTest`: los valores por defecto, la respuesta normalizada (lo que no encaja se
  convierte en «no hay socio»), que se pregunta **una sola vez** por petición y que `olvidar()` vuelve a
  preguntar.

## [2.3.46] — 2026-10-21

### Cambiado

- **Tres capacidades más al mapa**: `manage_convoca_logs`, `manage_convoca_templates` y
  `manage_convoca_gateway` las aplicaba Convoca Enroll al administrador. Con el vocabulario en core tienen
  que estar aquí, o al retirar el mapa de enroll el administrador las pierde sin que nadie se entere.
  El mapa queda en 29 capacidades y ningún addon necesita tocar roles.

## [2.3.45] — 2026-10-21

### Cambiado

- **El vocabulario de personas es del producto: core crea los roles.** `socio`, `voluntario_aprobado` y
  `monitor_actividad` los creaba cada plugin por su cuenta —members, shifts y enroll—, cada uno con sus
  capacidades. Eso hacía que en un sitio **sin** la gestión de personas aparecieran los roles y se pudiera
  asignar gente a los turnos. Ahora los crea `Capabilities::crear_roles()` y nadie más; quién es voluntario
  o monitor sigue siendo cosa de sus fichas y aprobaciones.
- **Aviso de permisos**: al aplicar el mapa de capacidades se añaden a los roles existentes las que les
  falten (hoy `gestionar_mis_turnos` la añadían members y shifts por separado, así que hay instalaciones
  con el rol a medias). No se quita ninguna capacidad.

- **El mapa de capacidades estaba incompleto y ahora no lo está.** Lo que cada plugin ponía en su
  `add_role()` tiene que vivir aquí, porque `add_role()` **no pisa un rol existente**: el que llega segundo
  no añade nada y el rol se queda a medias. Faltaban `gestionar_miembros`,
  `gestionar_documentos_voluntariado`, `view_reports` y las ocho de edición de contenido que members ponía
  al rol de monitor (`edit_posts`, `edit_others_posts`, `edit_published_posts`, `publish_posts`,
  `delete_posts`, `delete_others_posts`, `delete_published_posts`, `read_private_posts`).

### Añadido

- **`Hour_Ledger::puede_acreditar_horas()`**: la puerta del libro de horas. Por defecto **no** se acredita:
  el permiso lo aporta quien gestiona las personas, con el filtro `convoca_can_credit_hours`. Los dos
  productores del libro tienen que preguntar aquí antes de escribir.

### Pruebas

- 8 casos nuevos en `RolesYHorasTest`: los tres roles se crean, es idempotente, no pisa un rol existente
  con capacidades propias, el mapa se aplica a quien toca y la puerta de horas dice que no por defecto.
  Probado en negativo: con el valor por defecto a `true` el test cae; sin crear los roles, el mapa no
  llega a nadie.

## [2.3.44] — 2026-10-21

### Cambiado

- **El diagnóstico agregado del ecosistema pasa a filtro.** La página Salud del Sistema llamaba por
  reflexión a `Members\Admin_Settings`, `Enroll\Admin_Settings`, `Gateway\Diagnostic` y a la función de
  Turnos: el núcleo dependía de los addons. Ahora aplica `convoca_system_checks` y cada módulo aporta su
  bloque; se conservan el orden y los dos textos de aviso, y un módulo que lanza una excepción ya no
  tumba la página.
- **Planes y estados del socio por `convoca_member_plans` y `convoca_member_states`**, y la detección de
  Inscripciones por `Features::has( 'enroll' )`.
- **La fachada de cobros (`Core\Payments`) ya no nombra clases del gateway**: backend, lector y recibo se
  resuelven por filtro, y es el gateway quien se registra.

### Arreglado

- **Las métricas del panel habrían reventado con Members activo.** El código recorría
  `Members\Estados::LABELS`, una constante que no existe (la API es `Estados::labels()`): en PHP 8 eso es
  `Error: Undefined constant` en cuanto se abría la pantalla.

## [2.3.43] — 2026-10-20

### Arreglado

- **Una página montada con bloques se quedaba sin `convoca-common.css`.** La detección solo miraba
  shortcodes (`[convoca_x]`), así que un `<!-- wp:convoca-members/formulario-alta -->` no casaba y el
  formulario salía desnudo; el JS sí llegaba, porque los scripts de los plugins sí declaran la
  dependencia. La regla vive ahora en `Utils::content_needs_common_assets()`, mira shortcode **y**
  bloque (`convoca-*` y `centro-social/*`) y tiene pruebas en los dos sentidos.

### Cambiado

- «Convoca Common» → «Convoca Core» en los textos que ve el usuario y en los catálogos `.pot`/`.po`.
  El usuario instalaba «Convoca Core» y la web le pedía «Convoca Common Utilities», un producto que
  ya no existe con ese nombre.

## [2.3.42] — 2026-10-20

### Añadido

- `Payments::get()`, `Payments::status()` y `Payments::receipt_url()`: la fachada también **lee** el
  pago y su recibo, con `convoca_payment_reader` y `convoca_payment_receipt` para sustituir el
  backend. Sin pasarela devuelven vacío (nunca un fatal).

## [2.3.41] — 2026-10-20

### Añadido

- `Convoca\Core\Payments`: fachada única para crear pagos (`create()`, `is_available()`) con el
  backend sustituible por el filtro `convoca_payment_backend`. Los módulos que cobran dejan de llamar
  a las clases de Convoca Gateway; el gateway sigue siendo el backend real.
- Gancho `convoca_payment_created` al crear un pago.

## [2.3.40] — 2026-10-20

### Añadido

- `License_Manager::pro_features()` incluye la función `courses` (Convoca Courses PRO: lecciones de
  vídeo con URL firmada). El módulo de cursos la usa para saber si ofrece vídeo.

## [2.3.39] — 2026-10-16

### Arreglado
- **La tarjeta del Escritorio decía «el servidor va bien» cuando no lo sabía.** La versión anterior (2.3.38)
  contaba las pruebas de salud con `WP_Site_Health::get_test_result()` —un método **que no existe**— y, al ir
  envuelto en un `method_exists()`, nunca se ejecutaba nada: los contadores quedaban a cero y la tarjeta
  afirmaba «El servidor va bien: no hay nada urgente» mientras el widget de WordPress, justo debajo, decía
  «Necesita mejoras · 7 elementos».
  Una tranquilidad falsa es la peor clase de error, y la escribía yo. Ahora:
  - cada prueba se ejecuta por su método (`get_test_<nombre>`, que es como está hecha la clase);
  - solo se corren las pruebas **directas** (las que no salen a la red), para no dejar esperando a quien entra
    a trabajar: las asíncronas las sigue lanzando el widget de WordPress;
  - si **no se ha podido mirar ninguna**, la tarjeta dice que no se sabe, en vez de dar el visto bueno;
  - el resultado se guarda **media hora en caché** (el Escritorio se abre muchas veces al día);
  - y hay una lista de exclusiones por filtro (`convoca_core_salud_excluir`), **vacía por defecto**, para
    sitios con una decisión deliberada que la prueba marca (el modo depuración, por ejemplo).

### Notas
- Una prueba nueva fija las tres reglas (`test_lo_que_no_se_puede_leer_no_se_da_por_bueno`), incluida la de
  no volver a usar el accesorio inexistente.
