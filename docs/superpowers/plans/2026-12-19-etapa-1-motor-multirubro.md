# Etapa 1 — Motor multirubro: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que el motor de turnos sirva a un local con varios rubros y profesionales: categorías, quién hace qué, horarios por profesional, duraciones largas, reserva "cualquiera disponible", solicitudes para tatuajes/piercings y etiquetas configurables.

**Architecture:** Se extiende el esquema con migraciones idempotentes (006) y se agrega `config/agenda_helper.php`, que calcula franjas y disponibilidad por profesional y reutiliza las funciones de validación existentes en `config/turnos_helper.php` (ahora con parámetros opcionales, compatibles hacia atrás). `TurnoController` y `reservar_turno.php` pasan a usar ese motor. Las tablas internas conservan su nombre (`barberos`); solo cambian las etiquetas visibles.

**Tech Stack:** PHP 8.2 sin framework, MariaDB, PDO, Bootstrap 5. Tests: scripts PHP de línea de comandos (`tests/`), sin dependencias nuevas.

**Spec:** `docs/superpowers/specs/2026-12-19-motor-generico-turnos-design.md` (sección "Etapa 1" y "Decisiones tras la revisión").

## Global Constraints

- PHP se ejecuta con `C:\xampp\php\php.exe`; MySQL en `C:\xampp\mysql\bin\mysql.exe` (usuario `root`, sin contraseña). Los tests usan una base descartable `haedo_test`, nunca `haedobarber_db`.
- Cada cambio de base = migración idempotente `database/migrations_00N_*.sql` **y** reflejo en `database/schema.sql`.
- No renombrar tablas internas (`barberos`, `servicios`, `turnos`).
- Se mantienen las reglas anti-abuso existentes (3 por semana, canasta, IP 12/h, cuenta 8/h, ausencias, anticipación 60 min–30 días, cancelaciones) y el bloqueo transaccional `FOR UPDATE`.
- Horario global actual (Lun–Sáb 10:30–20:30, grilla 30 min) queda como valor por defecto para quien no tenga franjas propias.
- "Cualquiera disponible": el profesional se asigna al reservar, dentro del mismo bloqueo, nunca queda sin asignar.
- Mobile-first; textos en español rioplatense; URLs actuales (`public/...`) sin router nuevo.
- Commit y push después de cada tarea: `git add -- <rutas>` (nunca `.env` ni dumps), `git commit`, `git push haedobarber main`, sin `--force`. Mensaje termina con `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Servicio de varias horas que cruza el cierre del día, o cae sobre un franco → no se ofrece ese horario ni se puede forzar por POST. (Task 3, 5)
2. Profesional **sin** franjas propias usa el horario global; profesional **con** franjas y un día sin franja → ese día no trabaja (no cae al global). (Task 3)
3. Dos reservas simultáneas con "cualquiera disponible" para el mismo horario y un solo profesional libre: una gana, la otra recibe `horario_ocupado`; nunca dos turnos con el mismo profesional solapados. (Task 4, 5)
4. Servicio activo **sin** profesional asignado, o categoría desactivada → no aparece en la reserva (sin página rota ni lista vacía confusa). (Task 4, 8)
5. Francos cargados sobre un día que ya tiene turnos: se avisa cuántos turnos quedan afectados y no se cancelan solos. (Task 7)
6. Solicitudes: texto largo, teléfono inválido y spam por IP se rechazan; un servicio en modo `directa` no acepta solicitudes y uno en `solicitud` no acepta reserva directa. (Task 5, 9)

---

### Task 1: Banco de pruebas y migración 006

**Files:**
- Create: `tests/bootstrap.php`, `tests/run.php`, `tests/test_migracion_006.php`
- Create: `database/migrations_006_motor_multirubro.sql`
- Modify: `database/schema.sql`

**Interfaces:**
- Produces: `tests/bootstrap.php` define `test_assert(bool $cond, string $msg): void`, `test_assert_eq($esperado, $real, string $msg): void`, `test_db(): PDO` (conecta a `haedo_test`, la recrea desde `schema.sql` la primera vez que se pide en el proceso, reemplazando `haedobarber_db` por `haedo_test`) y `test_db_con_migracion_vieja(): PDO` (recrea `haedo_test` con el esquema **anterior** a la 006 usando `git show HEAD:database/schema.sql` al momento de escribir el test, guardado como `tests/fixtures/schema_pre006.sql`). `tests/run.php` corre todos los `tests/test_*.php` e imprime `OK`/`FAIL` por archivo; sale con código 1 si alguno falla.
- Produces tablas: `categorias(id, nombre, orden, activo)`; columnas nuevas en `servicios`: `categoria_id INT NOT NULL`, `modo_reserva ENUM('directa','solicitud') DEFAULT 'directa'`, `precio_tipo ENUM('fijo','desde','consultar') DEFAULT 'fijo'`, `paso_min INT NULL`, `sena_nota VARCHAR(255) NULL`; `servicio_profesional(servicio_id, barbero_id)` PK compuesta con FK; `horarios_profesional(id, barbero_id, dia_semana TINYINT, inicio TIME, fin TIME)`; `bloqueos_profesional(id, barbero_id, fecha_desde DATE, fecha_hasta DATE, motivo VARCHAR(120) NULL)`; `solicitudes(id, servicio_id, nombre, telefono, mensaje, preferencia, estado ENUM('nueva','contactada','agendada','descartada') DEFAULT 'nueva', ip, creado_en)`.

- [ ] **Step 1: Guardar `tests/fixtures/schema_pre006.sql`** con el contenido actual de `database/schema.sql` (copia literal) y escribir `tests/bootstrap.php` y `tests/run.php` según Interfaces.
- [ ] **Step 2: Write the failing test** `tests/test_migracion_006.php`: con `test_db_con_migracion_vieja()` inserta un servicio ("Corte", precio 5000) y un barbero antes de migrar; ejecuta el archivo de migración **dos veces**; assert: existe 1 fila en `categorias` llamada "General"; el servicio quedó con `categoria_id` = esa categoría, `modo_reserva='directa'`, `precio_tipo='fijo'`; existen las 4 tablas nuevas; el segundo run no duplica "General". Además con `test_db()` (schema nuevo) assert que las mismas tablas y columnas existen.
- [ ] **Step 3: Run** `C:\xampp\php\php.exe tests/run.php` → FAIL (migración inexistente).
- [ ] **Step 4: Implement** `database/migrations_006_motor_multirubro.sql` con el patrón `information_schema` + `PREPARE` de la migración 005: crea tablas con `CREATE TABLE IF NOT EXISTS`, agrega columnas solo si faltan, crea la categoría "General" si no existe, backfill `categoria_id` y luego la hace `NOT NULL` + FK. Reflejar todo en `database/schema.sql` (tablas nuevas con `DROP TABLE IF EXISTS` en el bloque inicial y en el orden de FK correcto).
- [ ] **Step 5: Run** `C:\xampp\php\php.exe tests/run.php` → todo OK.
- [ ] **Step 6: Commit** (`tests/`, migración, `schema.sql`) y push.

### Task 2: Etiquetas configurables

**Files:**
- Modify: `config/site.php`, `.env.example`, `config/turnos_helper.php` (mensajes)
- Test: `tests/test_etiquetas.php`

**Interfaces:**
- Produces: `sitio_etiqueta(string $clave): string` con claves `profesional` (defecto "Barbero"), `profesionales` ("Barberos"), `local` ("Sede"), `locales` ("Sedes"), `servicio` ("Servicio"); lee `ETIQUETA_<CLAVE EN MAYÚSCULA>` de `$_ENV`; clave desconocida devuelve `''`. Las etiquetas se escapan al imprimir con `e()` (el getter devuelve texto plano).

- [ ] **Step 1: Write the failing test:** sin `$_ENV` devuelve los defectos; con `$_ENV['ETIQUETA_PROFESIONAL']='Tatuador'` devuelve "Tatuador"; valor vacío cae al defecto; clave inexistente devuelve `''`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** `sitio_etiqueta` en `config/site.php` junto a `sitio_config` (agregar las cinco claves a `sitio_defaults()` con prefijo `ETIQUETA_`); documentar las claves en `.env.example`.
- [ ] **Step 4:** Reemplazar "barbero/sede/barbería" por `strtolower(sitio_etiqueta(...))` solo en los mensajes de `turnos_mensajes_error()` que hoy dicen "barbero" o "sede" (el de `datos_invalidos`). `config/turnos_helper.php` debe `require_once` `site.php`.
- [ ] **Step 5: Run** tests → OK. Commit y push.

### Task 3: Horarios por profesional (franjas y francos)

**Files:**
- Create: `config/agenda_helper.php`
- Modify: `config/turnos_helper.php` (`turnos_validar_dia`, `turnos_validar_horario`, `turnos_slots_disponibles`)
- Test: `tests/test_horarios.php`

**Interfaces:**
- Consumes: constantes y funciones existentes de `turnos_helper.php`.
- Produces (en `turnos_helper.php`, parámetros nuevos opcionales al final, comportamiento sin ellos idéntico al actual):
  - `turnos_validar_dia(string $fecha, int $ahora, ?array $bloques = null): ?string` — si `$bloques` no es null: no mira `TURNOS_DIAS_CERRADOS` y devuelve `'dia_cerrado'` cuando `$bloques === []`.
  - `turnos_validar_horario(string $fecha, string $hora, int $duracionMin, int $ahora, ?array $bloques = null, ?int $pasoMin = null): ?string` — usa `$bloques` en vez de `TURNOS_BLOQUES` y `$pasoMin ?? TURNOS_SLOT_MIN`.
  - `turnos_slots_disponibles(string $fecha, int $duracionMin, array $ocupados, int $ahora, ?array $bloques = null, ?int $pasoMin = null): array`.
- Produces (en `agenda_helper.php`, requiere `turnos_helper.php`):
  - `agenda_bloques_profesional(PDO $conn, int $barberoId, string $fecha): array` — lista de `['HH:MM','HH:MM']` del día. Regla: si el profesional tiene **alguna** fila en `horarios_profesional`, solo cuentan las de ese `dia_semana` (ISO 1–7; sin filas ese día ⇒ `[]`); si no tiene ninguna fila, usa `TURNOS_BLOQUES` salvo que el día esté en `TURNOS_DIAS_CERRADOS` (⇒ `[]`). Si la fecha cae dentro de un `bloqueos_profesional` (inclusive ambos extremos) ⇒ `[]`.

- [ ] **Step 1: Write the failing tests** en `tests/test_horarios.php`: (a) sin franjas ni bloqueos, lunes → `[['10:30','20:30']]`, domingo → `[]`; (b) profesional con franja solo martes 10:00–14:00 → martes `[['10:00','14:00']]`, lunes `[]`; (c) bloqueo 2027-01-05..2027-01-07 vuelve `[]` el 06 y no el 04 ni el 08; (d) `turnos_slots_disponibles` con un servicio de 180 min y bloques `[['10:00','14:00']]` devuelve exactamente `['10:00','10:30','11:00']`; (e) con `$pasoMin = 60` devuelve `['10:00','11:00']`; (f) un servicio de 300 min en ese bloque devuelve `[]`; (g) las llamadas sin los parámetros nuevos dan el mismo resultado que antes (lunes 2027-01-04 futuro, 60 min, sin ocupados: primer slot `10:30`). Usar fechas fijas futuras y `$ahora` fijo.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** los parámetros opcionales en las tres funciones existentes y `agenda_bloques_profesional` (una consulta a `horarios_profesional` y una a `bloqueos_profesional`).
- [ ] **Step 4: Run** todos los tests → OK. Commit y push.

### Task 4: Disponibilidad y asignación de profesional

**Files:**
- Modify: `config/agenda_helper.php`
- Test: `tests/test_agenda.php`

**Interfaces:**
- Consumes: `agenda_bloques_profesional`, `turnos_slots_disponibles`, `turnos_validar_horario`, `turnos_ocupados_barbero`, `turnos_solapan`, `turnos_ts`.
- Produces:
  - `agenda_servicio(PDO $conn, int $servicioId): ?array` — fila de `servicios` + `categoria_activa` solo si servicio y categoría están activos; si no, `null`. Campos usados: `id, nombre, precio, precio_tipo, duracion_min, paso_min, modo_reserva, categoria_id`.
  - `agenda_profesionales_servicio(PDO $conn, int $servicioId, int $sedeId): array` — `[['id','nombre','especialidad'], ...]` de barberos activos de la sede vinculados en `servicio_profesional`, ordenados por nombre.
  - `agenda_slots(PDO $conn, int $barberoId, array $servicio, string $fecha, int $ahora): array` — horarios `H:i` libres de ese profesional.
  - `agenda_slots_cualquiera(PDO $conn, array $barberoIds, array $servicio, string $fecha, int $ahora): array` — unión ordenada y sin repetidos.
  - `agenda_asignar_profesional(PDO $conn, array $barberoIds, array $servicio, string $fecha, string $hora, int $ahora): ?int` — **debe llamarse dentro de una transacción abierta**: toma `SELECT id FROM barberos WHERE id = ? FOR UPDATE` de cada candidato en orden ascendente de id, y devuelve el primero que valide `turnos_validar_horario` con sus bloques y no solape con sus ocupados; `null` si ninguno.
  - Cambio en `turnos_ocupados_barbero`: sin cambios de firma.

- [ ] **Step 1: Write the failing tests** (`test_db()` con datos sembrados: 1 sede, categoría General, servicio de 60 min vinculado a los profesionales A y B, servicio de 120 min sin vínculo): `agenda_servicio` devuelve `null` si el servicio está inactivo o su categoría inactiva; `agenda_profesionales_servicio` excluye al profesional inactivo y a quien no está vinculado; `agenda_slots` para A omite el tramo donde A ya tiene un turno de 60 min; `agenda_slots_cualquiera` incluye ese tramo si B está libre; `agenda_asignar_profesional` devuelve A si ambos libres, B si A ocupado, `null` si ambos ocupados (ocupados creados con INSERT directo en `turnos`).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** las cinco funciones.
- [ ] **Step 4: Run** → OK. Commit y push.

### Task 5: TurnoController usa el motor

**Files:**
- Modify: `controllers/TurnoController.php` (acción `crear`), `config/turnos_helper.php` (mensajes y `turnos_url_reserva`)
- Test: `tests/test_reserva.php`

**Interfaces:**
- Consumes: todo `agenda_helper.php`.
- Produces: `crear` acepta `barbero_id` = `0` como "cualquiera disponible". Códigos de error nuevos en `turnos_mensajes_error()`: `servicio_no_disponible` ("Ese servicio no está disponible para reservar."), `servicio_solo_solicitud` ("Este servicio se pide por solicitud; completá el formulario y te contactamos."), `profesional_no_hace_servicio` ("Esa persona no realiza ese servicio. Elegí otra."). `turnos_url_reserva` conserva también `categoria_id`.
- Extraer la lógica de creación a `turnos_crear_reserva(PDO $conn, int $usuarioId, array $datos, string $ip, int $ahora): array` en `config/agenda_helper.php` que devuelve `['ok'=>true,'turno_id'=>int,'estado'=>string,'requiere'=>int,'barbero_id'=>int]` o `['ok'=>false,'error'=>string]`, para poder testearla sin HTTP. El controller solo valida sesión/CSRF, llama a la función y redirige/envía el mail.

- [ ] **Step 1: Write the failing tests** (`tests/test_reserva.php`, `test_db()`, usuario sembrado, `$ahora` fijo): reserva directa con A → ok y estado `confirmado`; con `barbero_id=0` asigna A; segunda reserva `barbero_id=0` mismo horario (otro usuario) asigna B; tercera → `horario_ocupado`; servicio de 180 min que no entra en el bloque del profesional → `horario_invalido`; hora dentro de un franco → `dia_cerrado`; profesional sin vínculo con el servicio → `profesional_no_hace_servicio`; servicio `modo_reserva='solicitud'` → `servicio_solo_solicitud`; servicio inactivo → `servicio_no_disponible`; la 4.ª reserva de la semana sigue yendo a canasta (`requiere`=1) y el límite por día se respeta.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** `turnos_crear_reserva` moviendo la lógica actual (pasos 3–6 del controller): validaciones del servicio/profesional por `agenda_servicio` y `servicio_profesional`; bloques por `agenda_bloques_profesional`; transacción con `FOR UPDATE` de la cuenta y, si `barbero_id=0`, `agenda_asignar_profesional`; si es un id concreto, revalidar horario y solapamiento dentro del bloqueo. Mantener el manejo del error 1062 como `horario_ocupado`. Actualizar el controller y los mensajes.
- [ ] **Step 4: Run** → OK. Verificar a mano con `php -l controllers/TurnoController.php`. Commit y push.

### Task 6: Admin — categorías y campos del servicio

**Files:**
- Create: `controllers/AdminCategoriaController.php`, `public/admin/categorias.php`
- Modify: `controllers/AdminServicioController.php`, `public/admin/servicios.php`, menú lateral en `public/admin/*.php` (enlace "Categorías" en cada página admin)
- Test: `tests/test_categorias.php`

**Interfaces:**
- Produces en `config/agenda_helper.php`: `categorias_listar(PDO $conn, bool $soloActivas = true): array` y `categorias_puede_desactivar(PDO $conn, int $id): bool` (falso si tiene servicios activos).
- Controller de categorías: acciones `crear`, `editar`, `desactivar` (rechazada con `?error=categoria_con_servicios` si tiene servicios activos), `reactivar`; solo rol `admin`, CSRF obligatorio, mismo estilo que `AdminServicioController`.
- `AdminServicioController` agrega a crear/editar: `categoria_id` (debe existir y estar activa), `modo_reserva` (`directa|solicitud`), `precio_tipo` (`fijo|desde|consultar`; con `consultar` el precio se guarda en 0 y no es obligatorio), `paso_min` (opcional, 5–240, múltiplo de 5), `sena_nota` (opcional, máx. 255). Duración máxima sigue siendo 600 min.

- [ ] **Step 1: Write the failing test** para `categorias_listar` y `categorias_puede_desactivar` (con servicio activo → `false`; tras inactivar el servicio → `true`).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** helpers, controller, página `categorias.php` (lista + alta/edición + activar/desactivar, copiando la estructura visual de `servicios.php`) y los campos nuevos en el formulario y la tabla de `servicios.php` (columna categoría, badge de modo y de tipo de precio).
- [ ] **Step 4: Run** tests y `php -l` de los archivos tocados; abrir `http://localhost/public/admin/categorias.php` y `servicios.php` como admin y confirmar que cargan (HTTP 200 y sin errores PHP en el log). Commit y push.

### Task 7: Admin — qué hace cada profesional, horarios y francos

**Files:**
- Modify: `controllers/AdminBarberoController.php`, `public/admin/barberos.php`
- Create: `controllers/AdminAgendaController.php`, `public/admin/agenda_profesional.php`
- Test: `tests/test_admin_agenda.php`

**Interfaces:**
- Produces en `agenda_helper.php`:
  - `agenda_guardar_servicios(PDO $conn, int $barberoId, array $servicioIds): void` — reemplaza vínculos en transacción (ignora ids inexistentes).
  - `agenda_guardar_horarios(PDO $conn, int $barberoId, array $franjas): void` — `$franjas` = `[['dia'=>1..7,'inicio'=>'HH:MM','fin'=>'HH:MM'], ...]`; valida `inicio < fin` y sin solapes del mismo día (lanza `InvalidArgumentException`); lista vacía borra todo ⇒ vuelve al horario global.
  - `agenda_agregar_bloqueo(PDO $conn, int $barberoId, string $desde, string $hasta, ?string $motivo): int` — devuelve **la cantidad de turnos activos afectados** (no los cancela); valida `desde <= hasta`.
  - `agenda_eliminar_bloqueo(PDO $conn, int $id): void`.
- `agenda_profesional.php?id=N` (solo admin): checkboxes de servicios, editor de franjas por día (varias por día, con botón "usar horario del local" que borra las propias) y lista de francos con alta/baja. El aviso de turnos afectados se muestra tras agregar un franco. En `barberos.php`, cada profesional gana un enlace "Servicios y horarios". Las etiquetas visibles usan `sitio_etiqueta`.

- [ ] **Step 1: Write the failing tests:** `agenda_guardar_servicios` reemplaza y no deja huérfanos; `agenda_guardar_horarios` rechaza franja invertida y solape, acepta dos franjas el mismo día, y con `[]` el profesional vuelve al horario global (verificar con `agenda_bloques_profesional`); `agenda_agregar_bloqueo` sobre un día con 2 turnos activos devuelve 2 y esos turnos siguen en estado original.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** helpers, controller (CSRF + rol admin) y página.
- [ ] **Step 4: Run** tests y `php -l`; abrir la página de un profesional de prueba y guardar servicios/franjas/franco. Commit y push.

### Task 8: Flujo de reserva reordenado

**Files:**
- Modify: `public/user/reservar_turno.php`, `public/assets/js/main.js` (solo si la página usa JS para el auto-envío de selects; reutilizar el patrón existente), `public/assets/css/style.css` (estilos mínimos para las tarjetas de categoría/servicio dentro de los bloques `[HB-*]` existentes)

**Interfaces:**
- Consumes: `agenda_servicio`, `agenda_profesionales_servicio`, `agenda_slots`, `agenda_slots_cualquiera`, `categorias_listar`.
- Produces: el flujo por GET conserva la selección en la URL: `categoria_id` → `servicio_id` → `sede_id` (solo si hay más de una sede activa; con una sola se elige sola) → `barbero_id` (`0` = "Cualquiera disponible") → `fecha` → `hora` (POST a `TurnoController`). Solo se listan categorías con al menos un servicio activo con profesionales; los servicios muestran precio según `precio_tipo` ("$ 5.000", "Desde $ 5.000", "Consultar") y duración. Si el servicio es `solicitud`, en vez de profesional/fecha se muestra un botón a `solicitud.php?servicio_id=N`. Si no hay nada reservable, mensaje claro con el WhatsApp del local (`sitio_url('WHATSAPP_URL')`). Todos los textos usan `sitio_etiqueta`.

- [ ] **Step 1:** Reescribir la consulta inicial de la página usando los helpers (reemplaza `$servicios`/`$barberos` actuales y el cálculo de `$horariosDisponibles` por `agenda_slots` / `agenda_slots_cualquiera`).
- [ ] **Step 2:** Reorganizar el formulario por pasos (cada paso aparece cuando el anterior está elegido), conservando el estilo y las clases de la página actual.
- [ ] **Step 3: Verificar** con datos de prueba sembrados en `haedobarber_db` (o en una copia): recorrer en el navegador integrado el flujo completo con un servicio directo, uno "desde", uno "consultar" y uno `solicitud`; comprobar en viewport móvil (375×812) y escritorio. `php -l` del archivo.
- [ ] **Step 4:** Commit y push (incluir capturas no; solo código).

### Task 9: Solicitudes (tatuajes y piercings)

**Files:**
- Create: `public/solicitud.php`, `controllers/SolicitudController.php`, `public/admin/solicitudes.php`, `controllers/AdminSolicitudController.php`
- Modify: menú admin (enlace "Solicitudes" con contador de nuevas)
- Test: `tests/test_solicitudes.php`

**Interfaces:**
- Produces en `config/agenda_helper.php`:
  - `solicitud_crear(PDO $conn, array $datos, string $ip, int $ahora): array` — `$datos` = `servicio_id, nombre, telefono, mensaje, preferencia`; devuelve `['ok'=>true,'id'=>int]` o `['ok'=>false,'error'=>string]` con errores `campos_vacios`, `datos_invalidos` (servicio inexistente/inactivo o que **no** es `modo_reserva='solicitud'`), `telefono_invalido`, `mensaje_largo`, `demasiados_intentos`. Reglas: nombre 2–80 caracteres; teléfono 8–20 caracteres de dígitos, espacios, `+`, `-`, paréntesis (se guarda normalizado); mensaje hasta 1000; preferencia hasta 120; máximo 5 solicitudes por IP por hora.
  - `solicitud_cambiar_estado(PDO $conn, int $id, string $estado): bool` — estados válidos `nueva|contactada|agendada|descartada`.
  - `solicitud_conteo_nuevas(PDO $conn): int`.
- `solicitud.php` es **pública** (no exige cuenta, consistente con "reservar sin fricción" para tatuajes), con CSRF, honeypot oculto y mensaje de éxito que indica que el local contactará por WhatsApp. El admin lista las solicitudes (más nuevas primero), con botón "Abrir WhatsApp" (`https://wa.me/<telefono normalizado sin signos>`) y cambio de estado.

- [ ] **Step 1: Write the failing tests:** alta válida; servicio en modo `directa` → `datos_invalidos`; teléfono "abc" → `telefono_invalido`; mensaje de 1001 caracteres → `mensaje_largo`; la 6.ª desde la misma IP en una hora → `demasiados_intentos`; `solicitud_cambiar_estado` con estado inválido → `false`; `solicitud_conteo_nuevas` refleja los cambios.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** helpers, controllers y páginas; el honeypot descarta en silencio (responde éxito sin guardar).
- [ ] **Step 4: Run** tests, `php -l`, y probar el envío real en el navegador (formulario → fila en `solicitudes` → aparece en el admin). Commit y push.

### Task 10: Documentación y verificación final

**Files:**
- Modify: `README.md`, `.env.example`, `docs/superpowers/specs/2026-12-19-motor-generico-turnos-design.md` (marcar Etapa 1 como implementada)

- [ ] **Step 1:** README: sección "Motor multirubro" (categorías, quién hace qué, horarios por profesional, francos, solicitudes, etiquetas) y cómo correr `C:\xampp\php\php.exe tests/run.php`; instrucciones para aplicar la migración 006 a una base existente con `mysql.exe`.
- [ ] **Step 2: Verificación completa:** `php -l` sobre todo PHP del proyecto (excepto `libs/`), `node --check` de `main.js` y `panel.js`, `tests/run.php` en verde, aplicar la migración 006 dos veces sobre una copia de `haedobarber_db` sin errores, y recorrer en el navegador: reserva directa, "cualquiera disponible", solicitud, admin de categorías, servicios, agenda del profesional y solicitudes.
- [ ] **Step 3:** Commit y push.
