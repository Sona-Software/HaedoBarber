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
