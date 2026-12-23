<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('A',1),('B',1)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min, modo_reserva) VALUES (1,'Corte',1,30,'directa'),(1,'Tattoo',0,120,'solicitud')");
$pdo->exec("INSERT INTO servicio_profesional (servicio_id, barbero_id) VALUES (1,1),(2,1)");
$ahora = turnos_ts('2027-01-04', '12:10'); // lunes

$base = ['servicio_id' => 1, 'barbero_id' => 1, 'fecha' => '2027-01-04', 'hora' => '12:30',
    'cliente_nombre' => 'Ana', 'cliente_telefono' => '+54 9 11 5555-1234', 'observaciones' => '', 'sena_estado' => 'no_aplica', 'sena_monto' => ''];
$crear = fn(array $d) => turnos_crear_manual($pdo, $d + $base, $ahora);

// dentro de la anticipación mínima del cliente: recepción sí puede
$r = $crear([]);
test_assert($r['ok'] ?? false, 'alta manual a 20 minutos: ' . ($r['error'] ?? ''));
$t = $pdo->query("SELECT * FROM turnos WHERE id = " . (int) ($r['turno_id'] ?? 0))->fetch();
test_assert($t && $t['usuario_id'] === null, 'sin cuenta');
test_assert_eq('recepcion', $t['origen'] ?? null, 'origen recepción');
test_assert_eq('confirmado', $t['estado'] ?? null, 'queda confirmado');
test_assert_eq('+5491155551234', $t['cliente_telefono'] ?? null, 'teléfono normalizado');

test_assert_eq('horario_ocupado', $crear(['hora' => '12:30'])['error'] ?? null, 'no permite solapar');
test_assert_eq('fecha_pasada', $crear(['hora' => '11:00'])['error'] ?? null, 'no permite pasado');
test_assert_eq('profesional_no_hace_servicio', $crear(['barbero_id' => 2])['error'] ?? null, 'profesional sin ese servicio');
test_assert_eq('horario_invalido', $crear(['hora' => '13:10'])['error'] ?? null, 'respeta la grilla');
test_assert_eq('campos_vacios', $crear(['cliente_nombre' => ' ', 'hora' => '14:00'])['error'] ?? null, 'nombre obligatorio');
test_assert_eq('telefono_invalido', $crear(['cliente_telefono' => 'abc', 'hora' => '14:00'])['error'] ?? null, 'teléfono inválido');
test_assert_eq('datos_invalidos', $crear(['sena_estado' => 'xx', 'hora' => '14:00'])['error'] ?? null, 'estado de seña inválido');
test_assert_eq('datos_invalidos', $crear(['sena_estado' => 'pendiente', 'sena_monto' => '-5', 'hora' => '14:00'])['error'] ?? null, 'monto negativo');

// sin anticipación máxima del cliente; y servicio de solicitud con seña
$r = $crear(['servicio_id' => 2, 'fecha' => '2027-05-03', 'hora' => '10:30', 'sena_estado' => 'pendiente', 'sena_monto' => '15000']);
test_assert($r['ok'] ?? false, 'tatuaje a 4 meses: ' . ($r['error'] ?? ''));
test_assert_eq('15000.00', $pdo->query("SELECT sena_monto FROM turnos WHERE id = " . (int) ($r['turno_id'] ?? 0))->fetchColumn(), 'monto de seña guardado');

$slots = agenda_slots_manual($pdo, 1, agenda_servicio($pdo, 1), '2027-01-04', $ahora);
test_assert(!in_array('12:00', $slots, true) && !in_array('12:30', $slots, true) && in_array('13:00', $slots, true), 'grilla manual: sin pasado ni ocupados');

// seña posterior
$id = (int) $t['id'];
test_assert_eq(true, turnos_guardar_sena($pdo, $id, 'recibida', '2000,50'), 'guardar seña');
test_assert_eq('2000.50', $pdo->query("SELECT sena_monto FROM turnos WHERE id = $id")->fetchColumn(), 'coma decimal');
test_assert_eq(false, turnos_guardar_sena($pdo, $id, 'otra', null), 'estado inválido');
test_assert_eq(false, turnos_guardar_sena($pdo, 9999, 'recibida', null), 'turno inexistente');

// convertir solicitud: una sola vez
solicitud_crear($pdo, ['servicio_id' => 2, 'nombre' => 'Leo', 'telefono' => '1155556666'], '1.1.1.1', $ahora);
$r = $crear(['servicio_id' => 2, 'fecha' => '2027-01-05', 'hora' => '10:30', 'solicitud_id' => 1]);
test_assert($r['ok'] ?? false, 'turno desde solicitud: ' . ($r['error'] ?? ''));
test_assert_eq('agendada', $pdo->query("SELECT estado FROM solicitudes WHERE id=1")->fetchColumn(), 'solicitud queda agendada');
test_assert_eq((int) ($r['turno_id'] ?? -1), (int) $pdo->query("SELECT turno_id FROM solicitudes WHERE id=1")->fetchColumn(), 'vinculada al turno');
test_assert_eq('solicitud_ya_agendada', $crear(['servicio_id' => 2, 'fecha' => '2027-01-06', 'hora' => '10:30', 'solicitud_id' => 1])['error'] ?? null, 'no se convierte dos veces');
// si ese turno se cancela, se puede volver a agendar
$pdo->exec("UPDATE turnos SET estado='cancelado' WHERE id = " . (int) ($r['turno_id'] ?? 0));
test_assert($crear(['servicio_id' => 2, 'fecha' => '2027-01-06', 'hora' => '10:30', 'solicitud_id' => 1])['ok'] ?? false, 'reagendar tras cancelar');

// montos escritos a la argentina
foreach (['15.000' => '15000.00', '$15.000' => '15000.00', '1.500,50' => '1500.50', '$ 2000' => '2000.00'] as $escrito => $guardado) {
    test_assert_eq(true, turnos_guardar_sena($pdo, $id, 'recibida', (string) $escrito), "acepta monto $escrito");
    test_assert_eq($guardado, $pdo->query("SELECT sena_monto FROM turnos WHERE id = $id")->fetchColumn(), "guarda $escrito");
}
// sede desactivada
$pdo->exec("UPDATE sedes SET activo = 0");
test_assert_eq('datos_invalidos', $crear(['hora' => '16:00'])['error'] ?? null, 'no carga turnos en una sede inactiva');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
