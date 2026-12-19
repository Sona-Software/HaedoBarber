<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

// Escenario: otra transacción confirma un turno largo del mismo profesional mientras esta reserva espera el bloqueo.
// La reserva debe ver ese turno (no puede leer una foto vieja de la base) y devolver horario_ocupado.
$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('A',1)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (1,'Corto',1,30),(1,'Largo',1,120)");
$pdo->exec("INSERT INTO servicio_profesional (servicio_id, barbero_id) VALUES (1,1),(2,1)");
$pdo->exec("INSERT INTO usuarios (nombre, apellido, email, password) VALUES ('U','1','u1@x.com','x'),('U','2','u2@x.com','x')");
$ahora = turnos_ts('2027-01-01', '09:00');
$f = '2027-01-04'; // lunes

$a = test_conectar();
$a->beginTransaction();
$a->query("SELECT id FROM barberos WHERE id = 1 FOR UPDATE")->fetchAll(); // A tiene el bloqueo del profesional

$arg = json_encode(['usuario' => 2, 'ip' => '10.1.1.2', 'ahora' => $ahora,
    'datos' => ['sede_id' => 1, 'barbero_id' => 1, 'servicio_id' => 1, 'fecha' => $f, 'hora' => '11:30', 'observaciones' => '']]);
$proc = proc_open([PHP_BINARY, __DIR__ . '/helpers/reservar_hijo.php', $arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
usleep(1500000); // el hijo ya está esperando el bloqueo

$a->exec("INSERT INTO turnos (usuario_id, sede_id, barbero_id, servicio_id, fecha, hora, estado) VALUES (1,1,1,2,'$f','11:00','confirmado')"); // 11:00-13:00
$a->commit();

$salida = stream_get_contents($pipes[1]);
$errores = stream_get_contents($pipes[2]);
proc_close($proc);
$r = json_decode($salida, true);
test_assert($r !== null, 'el hijo devolvió JSON ' . $errores . $salida);
test_assert_eq('horario_ocupado', $r['error'] ?? null, 'la reserva espera el bloqueo y ve el turno largo recién confirmado');
test_assert_eq(1, (int) $pdo->query("SELECT COUNT(*) FROM turnos WHERE barbero_id = 1 AND estado = 'confirmado'")->fetchColumn(), 'no quedó un turno solapado');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
