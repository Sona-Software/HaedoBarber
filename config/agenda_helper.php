<?php
/**
 * Agenda multirubro: franjas por profesional, disponibilidad y asignación.
 * Se apoya en las funciones de config/turnos_helper.php (única fuente de verdad de las reglas de horario).
 */

require_once __DIR__ . '/turnos_helper.php';

/**
 * Franjas [['HH:MM','HH:MM'], ...] en las que el profesional trabaja ese día.
 * - Con franjas propias (horarios_profesional): solo cuentan las de ese día de la semana; sin franjas ese día = no trabaja.
 * - Sin franjas propias: horario global (TURNOS_BLOQUES), salvo los días de TURNOS_DIAS_CERRADOS.
 * - Dentro de un franco (bloqueos_profesional, extremos incluidos) = [].
 */
function agenda_bloques_profesional(PDO $conn, int $barberoId, string $fecha): array
{
    $b = $conn->prepare("SELECT COUNT(*) FROM bloqueos_profesional WHERE barbero_id = :b AND :f BETWEEN fecha_desde AND fecha_hasta");
    $b->execute([':b' => $barberoId, ':f' => $fecha]);
    if ((int) $b->fetchColumn() > 0) {
        return [];
    }

    $dow = (int) date('N', turnos_ts($fecha, '12:00'));

    $c = $conn->prepare("SELECT COUNT(*) FROM horarios_profesional WHERE barbero_id = :b");
    $c->execute([':b' => $barberoId]);
    if ((int) $c->fetchColumn() === 0) {
        return in_array($dow, TURNOS_DIAS_CERRADOS, true) ? [] : TURNOS_BLOQUES;
    }

    $h = $conn->prepare("SELECT inicio, fin FROM horarios_profesional WHERE barbero_id = :b AND dia_semana = :d ORDER BY inicio");
    $h->execute([':b' => $barberoId, ':d' => $dow]);
    $bloques = [];
    foreach ($h->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $bloques[] = [substr((string) $fila['inicio'], 0, 5), substr((string) $fila['fin'], 0, 5)];
    }
    return $bloques;
}

/** Servicio activo con categoría activa, o null. */
function agenda_servicio(PDO $conn, int $servicioId): ?array
{
    $s = $conn->prepare("SELECT sv.id, sv.nombre, sv.precio, sv.precio_tipo, sv.duracion_min, sv.paso_min, sv.modo_reserva, sv.categoria_id
                         FROM servicios sv
                         INNER JOIN categorias c ON c.id = sv.categoria_id AND c.activo = 1
                         WHERE sv.id = :id AND sv.activo = 1");
    $s->execute([':id' => $servicioId]);
    $fila = $s->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

/** Profesionales activos de la sede que hacen el servicio. */
function agenda_profesionales_servicio(PDO $conn, int $servicioId, int $sedeId): array
{
    $s = $conn->prepare("SELECT b.id, b.nombre, b.especialidad
                         FROM barberos b
                         INNER JOIN servicio_profesional sp ON sp.barbero_id = b.id AND sp.servicio_id = :sv
                         WHERE b.activo = 1 AND b.sede_id = :sede
                         ORDER BY b.nombre ASC");
    $s->execute([':sv' => $servicioId, ':sede' => $sedeId]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

/** Horarios H:i libres de un profesional para el servicio en esa fecha. */
function agenda_slots(PDO $conn, int $barberoId, array $servicio, string $fecha, int $ahora): array
{
    $bloques = agenda_bloques_profesional($conn, $barberoId, $fecha);
    return turnos_slots_disponibles(
        $fecha,
        (int) $servicio['duracion_min'],
        turnos_ocupados_barbero($conn, $barberoId, $fecha),
        $ahora,
        $bloques,
        isset($servicio['paso_min']) ? (int) $servicio['paso_min'] : null
    );
}

/** Unión ordenada y sin repetidos de los horarios libres de varios profesionales. */
function agenda_slots_cualquiera(PDO $conn, array $barberoIds, array $servicio, string $fecha, int $ahora): array
{
    $todos = [];
    foreach ($barberoIds as $id) {
        foreach (agenda_slots($conn, (int) $id, $servicio, $fecha, $ahora) as $h) {
            $todos[$h] = true;
        }
    }
    $horas = array_keys($todos);
    sort($horas);
    return $horas;
}

/**
 * Elige el primer profesional libre para ese horario. DEBE llamarse dentro de una transacción abierta:
 * bloquea las filas de los candidatos (en orden de id) para serializar reservas concurrentes.
 */
function agenda_asignar_profesional(PDO $conn, array $barberoIds, array $servicio, string $fecha, string $hora, int $ahora): ?int
{
    $ids = array_values(array_unique(array_map('intval', $barberoIds)));
    sort($ids);
    $lock = $conn->prepare("SELECT id FROM barberos WHERE id = :id FOR UPDATE");
    $inicio = turnos_ts($fecha, $hora);
    $fin = $inicio + ((int) $servicio['duracion_min']) * 60;
    foreach ($ids as $id) {
        $lock->execute([':id' => $id]);
        if (!$lock->fetchColumn()) {
            continue;
        }
        $bloques = agenda_bloques_profesional($conn, $id, $fecha);
        $paso = isset($servicio['paso_min']) ? (int) $servicio['paso_min'] : null;
        if (turnos_validar_horario($fecha, $hora, (int) $servicio['duracion_min'], $ahora, $bloques, $paso) !== null) {
            continue;
        }
        $libre = true;
        foreach (turnos_ocupados_barbero($conn, $id, $fecha) as $o) {
            $iniO = turnos_ts($fecha, substr((string) $o['hora'], 0, 5));
            $finO = $iniO + ((int) $o['duracion_min']) * 60;
            if (turnos_solapan($inicio, $fin, $iniO, $finO)) {
                $libre = false;
                break;
            }
        }
        if ($libre) {
            return $id;
        }
    }
    return null;
}

/**
 * Crea una reserva directa. $datos: sede_id, barbero_id (0 = cualquiera disponible), servicio_id, fecha, hora, observaciones.
 * Devuelve ['ok'=>true,'turno_id','estado','requiere','barbero_id','sede_id','servicio_id'] o ['ok'=>false,'error'=>código].
 */
function turnos_crear_reserva(PDO $conn, int $usuarioId, array $datos, string $ip, int $ahora): array
{
    $err = fn(string $c) => ['ok' => false, 'error' => $c];

    try {
        $limite = turnos_rate_limit($conn, $ip, $usuarioId, 'crear');
        if ($limite !== null) {
            return $err($limite);
        }
        $intentoId = turnos_log_intento($conn, $ip, $usuarioId, 'crear', false);

        $sedeRaw = trim((string) ($datos['sede_id'] ?? ''));
        $barberoRaw = trim((string) ($datos['barbero_id'] ?? ''));
        $servicioRaw = trim((string) ($datos['servicio_id'] ?? ''));
        $fecha = (string) ($datos['fecha'] ?? '');
        $hora = trim((string) ($datos['hora'] ?? ''));
        $observaciones = trim((string) ($datos['observaciones'] ?? ''));

        if ($sedeRaw === '' || $barberoRaw === '' || $servicioRaw === '' || $fecha === '' || $hora === '') {
            return $err('campos_vacios');
        }
        $sedeId = turnos_id($sedeRaw);
        $servicioId = turnos_id($servicioRaw);
        $cualquiera = ($barberoRaw === '0');
        $barberoId = $cualquiera ? 0 : turnos_id($barberoRaw);
        if ($sedeId === null || $servicioId === null || $barberoId === null) {
            return $err('datos_invalidos');
        }
        if (mb_strlen($observaciones, 'UTF-8') > TURNOS_OBS_MAX) {
            return $err('observaciones_largas');
        }
        $observaciones = preg_replace('/[^\P{C}\n]/u', '', $observaciones) ?? '';

        $restriccion = turnos_restriccion_usuario($conn, $usuarioId);
        if ($restriccion !== null) {
            return $err($restriccion);
        }

        $servicio = agenda_servicio($conn, $servicioId);
        if ($servicio === null) {
            return $err('servicio_no_disponible');
        }
        if ($servicio['modo_reserva'] !== 'directa') {
            return $err('servicio_solo_solicitud');
        }

        $stSede = $conn->prepare("SELECT COUNT(*) FROM sedes WHERE id = :id AND activo = 1");
        $stSede->execute([':id' => $sedeId]);
        if ((int) $stSede->fetchColumn() === 0) {
            return $err('datos_invalidos');
        }

        $candidatos = array_map(fn($p) => (int) $p['id'], agenda_profesionales_servicio($conn, $servicioId, $sedeId));
        if ($cualquiera) {
            if ($candidatos === []) {
                return $err('servicio_no_disponible');
            }
        } elseif (!in_array($barberoId, $candidatos, true)) {
            $stB = $conn->prepare("SELECT COUNT(*) FROM barberos WHERE id = :b AND sede_id = :s AND activo = 1");
            $stB->execute([':b' => $barberoId, ':s' => $sedeId]);
            return $err((int) $stB->fetchColumn() === 1 ? 'profesional_no_hace_servicio' : 'datos_invalidos');
        }
        $duracion = (int) $servicio['duracion_min'];
        $paso = isset($servicio['paso_min']) ? (int) $servicio['paso_min'] : null;
        $listaProfesionales = $cualquiera ? $candidatos : [$barberoId];

        // Validación previa (sin bloqueo): si ningún candidato admite el horario, se informa el motivo.
        $primerError = null;
        $algunoValido = false;
        foreach ($listaProfesionales as $pid) {
            $e = turnos_validar_horario($fecha, $hora, $duracion, $ahora, agenda_bloques_profesional($conn, $pid, $fecha), $paso);
            if ($e === null) {
                $algunoValido = true;
                break;
            }
            $primerError ??= $e;
        }
        if (!$algunoValido) {
            return $err($primerError ?? 'datos_invalidos');
        }

        $inicioNuevo = turnos_ts($fecha, $hora);
        $finNuevo = $inicioNuevo + $duracion * 60;

        $conn->beginTransaction();

        $lockU = $conn->prepare("SELECT id FROM usuarios WHERE id = :id FOR UPDATE");
        $lockU->execute([':id' => $usuarioId]);
        if (!$lockU->fetchColumn()) {
            $conn->rollBack();
            return $err('datos_invalidos');
        }

        // Bloquear a los candidatos ANTES de la primera lectura común: en REPEATABLE READ esa lectura fija la
        // "foto" de la transacción, y los turnos que otro confirme mientras esperamos el bloqueo no se verían.
        $ids = array_map('intval', $listaProfesionales);
        sort($ids);
        $lockB = $conn->prepare("SELECT id FROM barberos WHERE id = :id FOR UPDATE");
        foreach ($ids as $bid) {
            $lockB->execute([':id' => $bid]);
            $lockB->fetchAll();
        }

        $errUsuario = turnos_validar_limites_usuario($conn, $usuarioId, $fecha, $inicioNuevo, $finNuevo);
        if ($errUsuario !== null) {
            $conn->rollBack();
            return $err($errUsuario);
        }
        [$creadasSemana, $enCanasta] = turnos_conteos_usuario($conn, $usuarioId, $ahora);
        $decision = turnos_decidir_estado($creadasSemana, $enCanasta);
        if ($decision['error'] !== null) {
            $conn->rollBack();
            return $err($decision['error']);
        }

        // Dentro del bloqueo: se (re)valida horario y solapamiento y, si es "cualquiera", se asigna.
        $elegido = agenda_asignar_profesional($conn, $listaProfesionales, $servicio, $fecha, $hora, $ahora);
        if ($elegido === null) {
            $conn->rollBack();
            return $err('horario_ocupado');
        }

        $ins = $conn->prepare("INSERT INTO turnos
                (usuario_id, sede_id, barbero_id, servicio_id, fecha, hora, estado, requiere_confirmacion, observaciones)
             VALUES (:u, :sede, :b, :sv, :f, :h, :estado, :req, :obs)");
        $ins->execute([
            ':u' => $usuarioId, ':sede' => $sedeId, ':b' => $elegido, ':sv' => $servicioId,
            ':f' => $fecha, ':h' => $hora, ':estado' => $decision['estado'],
            ':req' => $decision['requiere_confirmacion'], ':obs' => $observaciones,
        ]);
        $turnoId = (int) $conn->lastInsertId();
        $conn->commit();

        turnos_marcar_exito($conn, $intentoId);

        return [
            'ok' => true, 'turno_id' => $turnoId, 'estado' => $decision['estado'],
            'requiere' => (int) $decision['requiere_confirmacion'], 'barbero_id' => $elegido,
            'sede_id' => $sedeId, 'servicio_id' => $servicioId,
        ];
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
            return $err('horario_ocupado'); // otro usuario tomó el horario justo antes
        }
        error_log('Turnero: error creando turno: ' . $e->getMessage());
        return $err('db_error');
    }
}

/* =============================== Categorías =============================== */

/** Categorías ordenadas (por orden y nombre). */
function categorias_listar(PDO $conn, bool $soloActivas = true): array
{
    $sql = "SELECT id, nombre, orden, activo FROM categorias" . ($soloActivas ? " WHERE activo = 1" : "") . " ORDER BY orden ASC, nombre ASC";
    return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/** Una categoría solo se puede desactivar si no tiene servicios activos. */
function categorias_puede_desactivar(PDO $conn, int $id): bool
{
    $s = $conn->prepare("SELECT COUNT(*) FROM servicios WHERE categoria_id = :id AND activo = 1");
    $s->execute([':id' => $id]);
    return (int) $s->fetchColumn() === 0;
}

/* ===================== Profesionales: servicios, horarios, francos ===================== */

/** Reemplaza los servicios que hace un profesional (ignora ids de servicios inexistentes). */
function agenda_guardar_servicios(PDO $conn, int $barberoId, array $servicioIds): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $servicioIds), fn($i) => $i > 0)));
    $conn->beginTransaction();
    try {
        $conn->prepare("DELETE FROM servicio_profesional WHERE barbero_id = :b")->execute([':b' => $barberoId]);
        $ins = $conn->prepare("INSERT INTO servicio_profesional (servicio_id, barbero_id)
                               SELECT id, :b FROM servicios WHERE id = :s");
        foreach ($ids as $sid) {
            $ins->execute([':b' => $barberoId, ':s' => $sid]);
        }
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/** IDs de servicios que hace un profesional. */
function agenda_servicios_de(PDO $conn, int $barberoId): array
{
    $s = $conn->prepare("SELECT servicio_id FROM servicio_profesional WHERE barbero_id = :b");
    $s->execute([':b' => $barberoId]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Reemplaza las franjas semanales del profesional. $franjas = [['dia'=>1..7,'inicio'=>'HH:MM','fin'=>'HH:MM'], ...].
 * Lista vacía = vuelve al horario del local. Lanza InvalidArgumentException si hay una franja inválida o solapada.
 */
function agenda_guardar_horarios(PDO $conn, int $barberoId, array $franjas): void
{
    $porDia = [];
    foreach ($franjas as $f) {
        $dia = (int) ($f['dia'] ?? 0);
        $ini = (string) ($f['inicio'] ?? '');
        $fin = (string) ($f['fin'] ?? '');
        if ($dia < 1 || $dia > 7 || !turnos_hora_valida($ini) || !turnos_hora_valida($fin) || $ini >= $fin) {
            throw new InvalidArgumentException('Franja horaria inválida');
        }
        foreach ($porDia[$dia] ?? [] as [$i2, $f2]) {
            if ($ini < $f2 && $fin > $i2) {
                throw new InvalidArgumentException('Franjas superpuestas');
            }
        }
        $porDia[$dia][] = [$ini, $fin];
    }
    $conn->beginTransaction();
    try {
        $conn->prepare("DELETE FROM horarios_profesional WHERE barbero_id = :b")->execute([':b' => $barberoId]);
        $ins = $conn->prepare("INSERT INTO horarios_profesional (barbero_id, dia_semana, inicio, fin) VALUES (:b, :d, :i, :f)");
        foreach ($porDia as $dia => $lista) {
            foreach ($lista as [$ini, $fin]) {
                $ins->execute([':b' => $barberoId, ':d' => $dia, ':i' => $ini, ':f' => $fin]);
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/** Franjas guardadas del profesional: [['dia','inicio','fin'], ...] ordenadas. */
function agenda_horarios_de(PDO $conn, int $barberoId): array
{
    $s = $conn->prepare("SELECT dia_semana, inicio, fin FROM horarios_profesional WHERE barbero_id = :b ORDER BY dia_semana, inicio");
    $s->execute([':b' => $barberoId]);
    $r = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $r[] = ['dia' => (int) $f['dia_semana'], 'inicio' => substr((string) $f['inicio'], 0, 5), 'fin' => substr((string) $f['fin'], 0, 5)];
    }
    return $r;
}

/**
 * Agrega un franco (fechas inclusivas). Devuelve la cantidad de turnos activos que caen en esas fechas:
 * NO los cancela, es solo un aviso para que una persona los resuelva.
 */
function agenda_agregar_bloqueo(PDO $conn, int $barberoId, string $desde, string $hasta, ?string $motivo): int
{
    if (!turnos_fecha_valida($desde) || !turnos_fecha_valida($hasta) || $desde > $hasta) {
        throw new InvalidArgumentException('Fechas inválidas');
    }
    $motivo = $motivo === null ? null : mb_substr(trim($motivo), 0, 120, 'UTF-8');
    $conn->prepare("INSERT INTO bloqueos_profesional (barbero_id, fecha_desde, fecha_hasta, motivo) VALUES (:b, :d, :h, :m)")
         ->execute([':b' => $barberoId, ':d' => $desde, ':h' => $hasta, ':m' => $motivo === '' ? null : $motivo]);
    $c = $conn->prepare("SELECT COUNT(*) FROM turnos WHERE barbero_id = :b AND fecha BETWEEN :d AND :h AND estado IN ('pendiente','confirmado')");
    $c->execute([':b' => $barberoId, ':d' => $desde, ':h' => $hasta]);
    return (int) $c->fetchColumn();
}

function agenda_eliminar_bloqueo(PDO $conn, int $id): void
{
    $conn->prepare("DELETE FROM bloqueos_profesional WHERE id = :id")->execute([':id' => $id]);
}

function agenda_bloqueos_de(PDO $conn, int $barberoId): array
{
    $s = $conn->prepare("SELECT id, fecha_desde, fecha_hasta, motivo FROM bloqueos_profesional WHERE barbero_id = :b ORDER BY fecha_desde DESC");
    $s->execute([':b' => $barberoId]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

/* =============================== Solicitudes =============================== */

define('SOLICITUD_MAX_IP_HORA', 5);

/** Normaliza un teléfono: solo dígitos y un + inicial opcional. */
function solicitud_telefono_normalizado(string $t): string
{
    $t = trim($t);
    $mas = str_starts_with($t, '+') ? '+' : '';
    return $mas . preg_replace('/\D+/', '', $t);
}

/**
 * Crea una solicitud para un servicio en modo "solicitud".
 * $datos: servicio_id, nombre, telefono, mensaje, preferencia.
 */
function solicitud_crear(PDO $conn, array $datos, string $ip, int $ahora): array
{
    $err = fn(string $c) => ['ok' => false, 'error' => $c];

    $nombre = trim((string) ($datos['nombre'] ?? ''));
    $telRaw = trim((string) ($datos['telefono'] ?? ''));
    $mensaje = trim((string) ($datos['mensaje'] ?? ''));
    $pref = trim((string) ($datos['preferencia'] ?? ''));
    $servicioId = turnos_id((string) ($datos['servicio_id'] ?? ''));

    if ($nombre === '' || $telRaw === '' || $servicioId === null) {
        return $err('campos_vacios');
    }
    $lenNombre = mb_strlen($nombre, 'UTF-8');
    if ($lenNombre < 2 || $lenNombre > 80) {
        return $err('datos_invalidos');
    }
    if (preg_match('/^[\d\s+\-()]+$/', $telRaw) !== 1) {
        return $err('telefono_invalido');
    }
    $tel = solicitud_telefono_normalizado($telRaw);
    $digitos = strlen(ltrim($tel, '+'));
    if ($digitos < 8 || $digitos > 20) {
        return $err('telefono_invalido');
    }
    if (mb_strlen($mensaje, 'UTF-8') > 1000) {
        return $err('mensaje_largo');
    }
    if (mb_strlen($pref, 'UTF-8') > 120) {
        return $err('datos_invalidos');
    }
    $mensaje = preg_replace('/[^\P{C}\n]/u', '', $mensaje) ?? '';
    $nombre = preg_replace('/\p{C}+/u', '', $nombre) ?? '';
    $pref = preg_replace('/\p{C}+/u', '', $pref) ?? '';

    $servicio = agenda_servicio($conn, $servicioId);
    if ($servicio === null || $servicio['modo_reserva'] !== 'solicitud') {
        return $err('datos_invalidos');
    }

    $c = $conn->prepare("SELECT COUNT(*) FROM solicitudes WHERE ip = :ip AND creado_en >= :desde");
    $c->execute([':ip' => $ip, ':desde' => date('Y-m-d H:i:s', $ahora - 3600)]);
    if ((int) $c->fetchColumn() >= SOLICITUD_MAX_IP_HORA) {
        return $err('demasiados_intentos');
    }

    $conn->prepare("INSERT INTO solicitudes (servicio_id, nombre, telefono, mensaje, preferencia, ip, creado_en)
                    VALUES (:s, :n, :t, :m, :p, :ip, :ahora)")
         ->execute([':s' => $servicioId, ':n' => $nombre, ':t' => $tel, ':m' => $mensaje === '' ? null : $mensaje,
                    ':p' => $pref === '' ? null : $pref, ':ip' => $ip, ':ahora' => date('Y-m-d H:i:s', $ahora)]);
    return ['ok' => true, 'id' => (int) $conn->lastInsertId()];
}

function solicitud_cambiar_estado(PDO $conn, int $id, string $estado): bool
{
    if (!in_array($estado, ['nueva', 'contactada', 'agendada', 'descartada'], true)) {
        return false;
    }
    $s = $conn->prepare("UPDATE solicitudes SET estado = :e WHERE id = :id");
    $s->execute([':e' => $estado, ':id' => $id]);
    return $s->rowCount() > 0 || (int) $conn->query("SELECT COUNT(*) FROM solicitudes WHERE id = " . (int) $id)->fetchColumn() > 0;
}

function solicitud_conteo_nuevas(PDO $conn): int
{
    return (int) $conn->query("SELECT COUNT(*) FROM solicitudes WHERE estado = 'nueva'")->fetchColumn();
}

/* =============================== Recepción =============================== */

define('SENA_ESTADOS', ['no_aplica', 'pendiente', 'recibida']);
define('RECEPCION_MAX_DIAS', 366);

/** "Ahora" ficticio para validar el horario sin la anticipación mínima/máxima que rige para el cliente. */
function agenda_ahora_sin_anticipacion(string $fecha): int
{
    return turnos_ts($fecha, '00:00') - TURNOS_ANTICIPACION_MIN_MIN * 60;
}

/** Horarios libres para cargar a mano: horario y francos del profesional, sin horarios ya pasados. */
function agenda_slots_manual(PDO $conn, int $barberoId, array $servicio, string $fecha, int $ahora): array
{
    if (!turnos_fecha_valida($fecha) || $fecha < date('Y-m-d', $ahora) || $fecha > date('Y-m-d', $ahora + RECEPCION_MAX_DIAS * 86400)) {
        return [];
    }
    $slots = agenda_slots($conn, $barberoId, $servicio, $fecha, agenda_ahora_sin_anticipacion($fecha));
    return array_values(array_filter($slots, fn($h) => turnos_ts($fecha, $h) >= $ahora));
}

/** Normaliza la seña. Devuelve [estado, monto|null] o null si es inválida. */
function agenda_sena_normalizar(string $estado, ?string $monto): ?array
{
    if (!in_array($estado, SENA_ESTADOS, true)) {
        return null;
    }
    $monto = str_replace(['$', ' '], '', trim((string) $monto));
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $monto) === 1) {
        $monto = str_replace('.', '', $monto); // 15.000 = quince mil
    }
    $monto = str_replace(',', '.', $monto);
    if ($estado === 'no_aplica' || $monto === '') {
        return [$estado, null];
    }
    if (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $monto) !== 1) {
        return null;
    }
    return [$estado, $monto];
}

/**
 * Turno cargado por recepción: cliente sin cuenta, queda confirmado y no cuenta para límites ni manda mail.
 * $datos: servicio_id, barbero_id, fecha, hora, cliente_nombre, cliente_telefono, observaciones,
 * sena_estado, sena_monto y opcionalmente solicitud_id.
 */
function turnos_crear_manual(PDO $conn, array $datos, int $ahora): array
{
    $err = fn(string $c) => ['ok' => false, 'error' => $c];
    $texto = fn(string $k) => trim((string) ($datos[$k] ?? ''));

    $servicioId = turnos_id($texto('servicio_id'));
    $barberoId = turnos_id($texto('barbero_id'));
    $fecha = $texto('fecha');
    $hora = $texto('hora');
    $nombre = preg_replace('/\p{C}+/u', '', $texto('cliente_nombre')) ?? '';
    $telRaw = $texto('cliente_telefono');
    $obs = preg_replace('/[^\P{C}\n]/u', '', $texto('observaciones')) ?? '';
    $solicitudRaw = $texto('solicitud_id');
    $solicitudId = $solicitudRaw === '' ? null : turnos_id($solicitudRaw);

    if ($servicioId === null || $barberoId === null || $fecha === '' || $hora === '' || $nombre === '' || $telRaw === '') {
        return $err('campos_vacios');
    }
    if (($solicitudRaw !== '' && $solicitudId === null) || !turnos_fecha_valida($fecha) || !turnos_hora_valida($hora)) {
        return $err('datos_invalidos');
    }
    $largo = mb_strlen($nombre, 'UTF-8');
    if ($largo < 2 || $largo > 80) {
        return $err('datos_invalidos');
    }
    $tel = solicitud_telefono_normalizado($telRaw);
    $digitos = strlen(ltrim($tel, '+'));
    if (preg_match('/^[\d\s+\-()]+$/', $telRaw) !== 1 || $digitos < 8 || $digitos > 20) {
        return $err('telefono_invalido');
    }
    if (mb_strlen($obs, 'UTF-8') > TURNOS_OBS_MAX) {
        return $err('observaciones_largas');
    }
    $sena = agenda_sena_normalizar($texto('sena_estado') ?: 'no_aplica', $texto('sena_monto'));
    if ($sena === null) {
        return $err('datos_invalidos');
    }
    if (turnos_ts($fecha, $hora) < $ahora) {
        return $err('fecha_pasada');
    }
    if ($fecha > date('Y-m-d', $ahora + RECEPCION_MAX_DIAS * 86400)) {
        return $err('anticipacion_maxima');
    }

    try {
        $servicio = agenda_servicio($conn, $servicioId);
        if ($servicio === null) {
            return $err('servicio_no_disponible');
        }
        $st = $conn->prepare("SELECT b.sede_id FROM barberos b
                              INNER JOIN sedes s ON s.id = b.sede_id AND s.activo = 1
                              WHERE b.id = :b AND b.activo = 1");
        $st->execute([':b' => $barberoId]);
        $sedeId = (int) $st->fetchColumn();
        if ($sedeId === 0) {
            return $err('datos_invalidos');
        }
        $candidatos = array_map(fn($p) => (int) $p['id'], agenda_profesionales_servicio($conn, $servicioId, $sedeId));
        if (!in_array($barberoId, $candidatos, true)) {
            return $err('profesional_no_hace_servicio');
        }
        $falso = agenda_ahora_sin_anticipacion($fecha);
        $paso = isset($servicio['paso_min']) ? (int) $servicio['paso_min'] : null;
        $e = turnos_validar_horario($fecha, $hora, (int) $servicio['duracion_min'], $falso, agenda_bloques_profesional($conn, $barberoId, $fecha), $paso);
        if ($e !== null) {
            return $err($e);
        }

        $conn->beginTransaction();
        // Primero el bloqueo del profesional (antes de cualquier lectura común): ver turnos_crear_reserva.
        $lock = $conn->prepare("SELECT id FROM barberos WHERE id = :b FOR UPDATE");
        $lock->execute([':b' => $barberoId]);
        $lock->fetchAll();

        if ($solicitudId !== null) {
            $s = $conn->prepare("SELECT turno_id FROM solicitudes WHERE id = :id FOR UPDATE");
            $s->execute([':id' => $solicitudId]);
            $sol = $s->fetch(PDO::FETCH_ASSOC);
            if (!$sol) {
                $conn->rollBack();
                return $err('datos_invalidos');
            }
            if ($sol['turno_id'] !== null) {
                $p = $conn->prepare("SELECT estado FROM turnos WHERE id = :id FOR UPDATE");
                $p->execute([':id' => (int) $sol['turno_id']]);
                $previo = $p->fetchColumn();
                if ($previo !== false && $previo !== 'cancelado') {
                    $conn->rollBack();
                    return $err('solicitud_ya_agendada');
                }
            }
        }

        if (agenda_asignar_profesional($conn, [$barberoId], $servicio, $fecha, $hora, $falso) === null) {
            $conn->rollBack();
            return $err('horario_ocupado');
        }

        $conn->prepare("INSERT INTO turnos
                (usuario_id, cliente_nombre, cliente_telefono, sede_id, barbero_id, servicio_id, fecha, hora, estado, observaciones, origen, sena_estado, sena_monto)
             VALUES (NULL, :n, :t, :sede, :b, :sv, :f, :h, 'confirmado', :obs, 'recepcion', :se, :sm)")
             ->execute([':n' => $nombre, ':t' => $tel, ':sede' => $sedeId, ':b' => $barberoId, ':sv' => $servicioId,
                        ':f' => $fecha, ':h' => $hora, ':obs' => $obs, ':se' => $sena[0], ':sm' => $sena[1]]);
        $turnoId = (int) $conn->lastInsertId();
        if ($solicitudId !== null) {
            $conn->prepare("UPDATE solicitudes SET estado = 'agendada', turno_id = :t WHERE id = :id")
                 ->execute([':t' => $turnoId, ':id' => $solicitudId]);
        }
        $conn->commit();
        return ['ok' => true, 'turno_id' => $turnoId];
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
            return $err('horario_ocupado');
        }
        error_log('Turnero: error creando turno manual: ' . $e->getMessage());
        return $err('db_error');
    }
}

/** Registra la seña de un turno. Devuelve false si los datos son inválidos o el turno no existe. */
function turnos_guardar_sena(PDO $conn, int $turnoId, string $estado, ?string $monto): bool
{
    $sena = agenda_sena_normalizar($estado, $monto);
    if ($sena === null) {
        return false;
    }
    $c = $conn->prepare("SELECT COUNT(*) FROM turnos WHERE id = :id");
    $c->execute([':id' => $turnoId]);
    if ((int) $c->fetchColumn() === 0) {
        return false;
    }
    $conn->prepare("UPDATE turnos SET sena_estado = :e, sena_monto = :m WHERE id = :id")
         ->execute([':e' => $sena[0], ':m' => $sena[1], ':id' => $turnoId]);
    return true;
}
