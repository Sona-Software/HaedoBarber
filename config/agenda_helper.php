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
