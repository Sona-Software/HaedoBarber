<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, especialidad, sede_id, activo) VALUES ('A','x',1,1),('B','y',1,1),('C','z',1,0),('D','w',1,1)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (1,'Corte',1000,60),(1,'Largo',2000,120)");
$pdo->exec("INSERT INTO servicio_profesional (servicio_id, barbero_id) VALUES (1,1),(1,2),(1,3)"); // D no está vinculado; C inactivo
$ahora = turnos_ts('2027-01-01', '09:00');
$f = '2027-01-04'; // lunes

// agenda_servicio
$sv = agenda_servicio($pdo, 1);
test_assert($sv !== null && $sv['duracion_min'] == 60, 'servicio activo');
$pdo->exec("UPDATE servicios SET activo = 0 WHERE id = 2");
test_assert_eq(null, agenda_servicio($pdo, 2), 'servicio inactivo => null');
$pdo->exec("INSERT INTO categorias (nombre, activo) VALUES ('Off', 0)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (2,'EnOff',1,30)");
test_assert_eq(null, agenda_servicio($pdo, 3), 'categoría inactiva => null');
test_assert_eq(null, agenda_servicio($pdo, 999), 'inexistente => null');

// profesionales del servicio
$pros = agenda_profesionales_servicio($pdo, 1, 1);
test_assert_eq([1, 2], array_map(fn($p) => (int) $p['id'], $pros), 'excluye inactivo y no vinculado');

// turno de A a las 10:30 (60 min)
$pdo->exec("INSERT INTO usuarios (nombre, apellido, email, password, rol) VALUES ('U','V','u@x.com','x','general')");
$pdo->exec("INSERT INTO turnos (usuario_id, sede_id, barbero_id, servicio_id, fecha, hora, estado) VALUES (1,1,1,1,'$f','10:30','confirmado')");
$sA = agenda_slots($pdo, 1, $sv, $f, $ahora);
test_assert(!in_array('10:30', $sA, true) && !in_array('11:00', $sA, true), 'A ocupado 10:30 y 11:00 (solapa)');
test_assert(in_array('11:30', $sA, true), 'A libre 11:30');
$cual = agenda_slots_cualquiera($pdo, [1, 2], $sv, $f, $ahora);
test_assert(in_array('10:30', $cual, true), 'cualquiera incluye 10:30 porque B está libre');
test_assert_eq($cual, array_values(array_unique($cual)), 'sin repetidos');
$ord = $cual; sort($ord);
test_assert_eq($ord, $cual, 'ordenados');

// asignación (dentro de transacción)
$pdo->beginTransaction();
test_assert_eq(2, agenda_asignar_profesional($pdo, [1, 2], $sv, $f, '10:30', $ahora), 'A ocupado => B');
test_assert_eq(1, agenda_asignar_profesional($pdo, [1, 2], $sv, $f, '12:00', $ahora), 'ambos libres => A (menor id)');
$pdo->rollBack();
$pdo->exec("INSERT INTO turnos (usuario_id, sede_id, barbero_id, servicio_id, fecha, hora, estado) VALUES (1,1,2,1,'$f','10:30','confirmado')");
$pdo->beginTransaction();
test_assert_eq(null, agenda_asignar_profesional($pdo, [1, 2], $sv, $f, '10:30', $ahora), 'ambos ocupados => null');
$pdo->rollBack();

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
