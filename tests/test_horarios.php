<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/turnos_helper.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('A',1),('B',1)");

$ahora = turnos_ts('2027-01-01', '09:00'); // viernes
// 2027-01-04 lunes, 05 martes, 06 miércoles, 10 domingo

// (a) sin franjas: horario global
test_assert_eq([['10:30', '20:30']], agenda_bloques_profesional($pdo, 1, '2027-01-04'), 'lunes usa horario global');
test_assert_eq([], agenda_bloques_profesional($pdo, 1, '2027-01-10'), 'domingo cerrado en global');

// (b) con franjas propias: solo esos días
$pdo->exec("INSERT INTO horarios_profesional (barbero_id, dia_semana, inicio, fin) VALUES (2, 2, '10:00', '14:00')");
test_assert_eq([['10:00', '14:00']], agenda_bloques_profesional($pdo, 2, '2027-01-05'), 'martes franja propia');
test_assert_eq([], agenda_bloques_profesional($pdo, 2, '2027-01-04'), 'lunes sin franja propia = no trabaja');
test_assert_eq([['10:30', '20:30']], agenda_bloques_profesional($pdo, 1, '2027-01-05'), 'otro profesional sigue con el global');

// (c) bloqueos
$pdo->exec("INSERT INTO bloqueos_profesional (barbero_id, fecha_desde, fecha_hasta) VALUES (1, '2027-01-05', '2027-01-07')");
test_assert_eq([], agenda_bloques_profesional($pdo, 1, '2027-01-06'), 'dentro del franco');
test_assert_eq([], agenda_bloques_profesional($pdo, 1, '2027-01-05'), 'extremo inicial del franco');
test_assert_eq([], agenda_bloques_profesional($pdo, 1, '2027-01-07'), 'extremo final del franco');
test_assert_eq([['10:30', '20:30']], agenda_bloques_profesional($pdo, 1, '2027-01-04'), 'día anterior al franco');
test_assert_eq([['10:30', '20:30']], agenda_bloques_profesional($pdo, 1, '2027-01-08'), 'día posterior al franco');

// (d)-(f) slots con duraciones largas y paso
$b = [['10:00', '14:00']];
test_assert_eq(['10:00', '10:30', '11:00'], turnos_slots_disponibles('2027-01-05', 180, [], $ahora, $b), '180 min en bloque de 4 h');
test_assert_eq(['10:00', '11:00'], turnos_slots_disponibles('2027-01-05', 180, [], $ahora, $b, 60), 'paso de 60 min');
test_assert_eq([], turnos_slots_disponibles('2027-01-05', 300, [], $ahora, $b), '300 min no entra');
test_assert_eq('dia_cerrado', turnos_validar_dia('2027-01-05', $ahora, []), 'bloques vacíos = día cerrado');
test_assert_eq(null, turnos_validar_dia('2027-01-10', $ahora, [['10:00', '14:00']]), 'con bloques propios no aplica el cierre global del domingo');
test_assert_eq('horario_invalido', turnos_validar_horario('2027-01-05', '13:00', 120, $ahora, $b), 'termina después del bloque');

// duración máxima unificada con el admin (600 min)
test_assert_eq(null, turnos_validar_horario('2027-01-04', '10:30', 540, $ahora), 'servicio de 540 min cabe en el día y es reservable');
test_assert_eq('datos_invalidos', turnos_validar_horario('2027-01-04', '10:30', 601, $ahora), '601 min se rechaza');

// (g) compatibilidad: sin parámetros nuevos, igual que antes
$s = turnos_slots_disponibles('2027-01-04', 60, [], $ahora);
test_assert_eq('10:30', $s[0] ?? null, 'primer slot global');
test_assert_eq('dia_cerrado', turnos_validar_dia('2027-01-10', $ahora), 'domingo cerrado sin parámetros');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
