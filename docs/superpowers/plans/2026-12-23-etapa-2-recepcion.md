# Etapa 2 (Recepción) — plan

> Ejecutar con superpowers:executing-plans (en la sesión), con revisión final independiente.

**Objetivo:** que una recepcionista maneje la agenda y cargue los turnos que llegan por WhatsApp/Instagram.
**Spec:** docs/superpowers/specs/2026-12-19-motor-generico-turnos-design.md (Etapa 2 y "Permisos de recepción").
**Stack:** PHP 8.2 sin framework, MariaDB, Bootstrap. Tests: `C:\xampp\php\php.exe tests/run.php`.

## Restricciones
- Recepción ve y maneja agenda, turnos manuales, solicitudes y seña. No toca servicios, categorías, profesionales, sedes, usuarios, mensajes ni configuración.
- Turnos manuales: sin cuenta (`usuario_id` NULL), no cuentan para límites del cliente, no mandan mail.
- Nunca dos turnos activos solapados del mismo profesional: bloquear al profesional antes de la primera lectura.
- Seña: solo registro (`no_aplica`, `pendiente`, `recibida` + monto opcional). Seña pendiente bloquea el horario.
- Migración idempotente + `schema.sql`.

## Decisiones (mías)
- El turno manual respeta horario del profesional, francos y solapamientos, pero no la anticipación mínima/máxima del cliente (solo rechaza horarios ya pasados).
- Permite servicios en modo `solicitud` (es como se agenda un tatuaje). La duración es la del servicio.
- El admin asigna el rol desde Usuarios (solo general ↔ recepción; nunca toca admins).

## Review Focus
1. Turno sin cuenta: ninguna pantalla lo oculta (joins con `usuarios`) ni falla.
2. Recepción intentando entrar a una página o controller de admin.
3. Turno manual simultáneo con una reserva web del mismo profesional.
4. Solicitud convertida dos veces.
5. Cambio de rol sobre un admin o sobre uno mismo.

## Tareas
1. **Base:** `database/migrations_007_recepcion.sql`, `schema.sql`: `usuarios.rol` suma `recepcion`; `turnos.usuario_id` NULL; `cliente_nombre`, `cliente_telefono`, `origen ENUM('web','recepcion')`, `sena_estado`, `sena_monto`; `solicitudes.turno_id`. Test `tests/test_migracion_007.php`.
2. **Motor:** `turnos_crear_manual(PDO, array $datos, int $ahora): array` (`servicio_id, barbero_id, fecha, hora, cliente_nombre, cliente_telefono, observaciones, sena_estado, sena_monto, solicitud_id`), `agenda_slots_manual(PDO, int $barberoId, array $servicio, string $fecha, int $ahora): array`, `turnos_guardar_sena(PDO, int $id, string $estado, ?string $monto): bool`. Test `tests/test_recepcion.php`.
3. **Permisos:** `es_recepcion()`, `puede_agenda()`, `requerir_agenda()` en `config/security.php`; login de recepción va a `admin/turnos.php`; `AdminTurnoController`, `AdminSolicitudController`, `turnos.php`, `solicitudes.php` aceptan recepción; menú común `public/partials/admin_sidebar.php` según rol.
4. **Pantallas:** `public/admin/turno_nuevo.php` + acción `crear_manual`; en `turnos.php` LEFT JOIN, cliente manual, seña, "Nuevo turno", Hoy/Mañana; en `solicitudes.php` "Agendar turno".
5. **Rol:** `controllers/AdminUsuarioController.php` y botón en `usuarios.php`.
6. **Cierre:** README, verificación completa, revisión independiente, correcciones.
