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
