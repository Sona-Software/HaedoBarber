<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('A',1)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (1,'S1',1,30),(1,'S2',1,30)");
$pdo->exec("INSERT INTO usuarios (nombre, apellido, email, password) VALUES ('U','V','u@x.com','x')");

// categorías
test_assert_eq(1, count(categorias_listar($pdo)), 'categoría General listada');
test_assert_eq(false, categorias_puede_desactivar($pdo, 1), 'con servicio activo no se desactiva');
$pdo->exec("UPDATE servicios SET activo = 0");
test_assert_eq(true, categorias_puede_desactivar($pdo, 1), 'sin servicios activos sí');

// servicios del profesional
agenda_guardar_servicios($pdo, 1, [1, 2, 999]);
test_assert_eq([1, 2], agenda_servicios_de($pdo, 1), 'ignora ids inexistentes');
agenda_guardar_servicios($pdo, 1, [2]);
test_assert_eq([2], agenda_servicios_de($pdo, 1), 'reemplaza vínculos');

// horarios
$lanza = function (array $f) use ($pdo) { try { agenda_guardar_horarios($pdo, 1, $f); return false; } catch (InvalidArgumentException $e) { return true; } };
test_assert($lanza([['dia' => 1, 'inicio' => '14:00', 'fin' => '10:00']]), 'franja invertida rechazada');
test_assert($lanza([['dia' => 1, 'inicio' => '10:00', 'fin' => '14:00'], ['dia' => 1, 'inicio' => '13:00', 'fin' => '16:00']]), 'solape rechazado');
test_assert($lanza([['dia' => 9, 'inicio' => '10:00', 'fin' => '14:00']]), 'día inválido');
agenda_guardar_horarios($pdo, 1, [['dia' => 1, 'inicio' => '10:00', 'fin' => '13:00'], ['dia' => 1, 'inicio' => '15:00', 'fin' => '19:00']]);
test_assert_eq([['10:00', '13:00'], ['15:00', '19:00']], agenda_bloques_profesional($pdo, 1, '2027-01-04'), 'dos franjas el mismo día');
agenda_guardar_horarios($pdo, 1, []);
test_assert_eq([['10:30', '20:30']], agenda_bloques_profesional($pdo, 1, '2027-01-04'), 'vacío vuelve al horario del local');

// francos
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (1,'S3',1,30)");
$pdo->exec("INSERT INTO turnos (usuario_id, sede_id, barbero_id, servicio_id, fecha, hora, estado) VALUES (1,1,1,3,'2027-02-02','11:00','confirmado'),(1,1,1,3,'2027-02-03','11:00','pendiente'),(1,1,1,3,'2027-02-04','11:00','cancelado')");
$n = agenda_agregar_bloqueo($pdo, 1, '2027-02-02', '2027-02-04', 'Viaje');
test_assert_eq(2, $n, 'avisa 2 turnos activos afectados');
test_assert_eq('confirmado', $pdo->query("SELECT estado FROM turnos WHERE fecha='2027-02-02'")->fetchColumn(), 'no se cancelan solos');
try { agenda_agregar_bloqueo($pdo, 1, '2027-03-05', '2027-03-01', null); test_assert(false, 'desde > hasta debe lanzar'); } catch (InvalidArgumentException $e) { test_assert(true, 'desde > hasta rechazado'); }
$id = (int) agenda_bloqueos_de($pdo, 1)[0]['id'];
agenda_eliminar_bloqueo($pdo, $id);
test_assert_eq(0, count(agenda_bloqueos_de($pdo, 1)), 'franco eliminado');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
