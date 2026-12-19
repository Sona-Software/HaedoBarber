<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('L','x')");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('A',1),('B',1),('Z',1)");
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min) VALUES (1,'Corte',1000,60),(1,'Largo',3000,180),(1,'Tattoo',9000,120),(1,'Off',1,30)");
$pdo->exec("UPDATE servicios SET modo_reserva='solicitud' WHERE id=3");
$pdo->exec("UPDATE servicios SET activo=0 WHERE id=4");
$pdo->exec("INSERT INTO servicio_profesional (servicio_id, barbero_id) VALUES (1,1),(1,2),(2,1),(2,2),(3,1),(4,1)");
$pdo->exec("INSERT INTO horarios_profesional (barbero_id, dia_semana, inicio, fin) VALUES (1,1,'10:00','14:00')"); // A solo lunes 10-14
$ahora = turnos_ts('2027-01-01', '09:00');
$lun = '2027-01-04'; $mar = '2027-01-05';
$n = 0;
function usuario(PDO $pdo): int { static $i = 0; $i++; $pdo->exec("INSERT INTO usuarios (nombre, apellido, email, password) VALUES ('U','V','u$i@x.com','x')"); return (int) $pdo->lastInsertId(); }
function reservar(PDO $pdo, array $d, int $ahora, ?int $u = null): array { static $k = 0; $k++; return turnos_crear_reserva($pdo, $u ?? usuario($pdo), $d + ['sede_id' => 1, 'observaciones' => ''], "10.0.0.$k", $ahora); }

$r = reservar($pdo, ['barbero_id' => 1, 'servicio_id' => 1, 'fecha' => $lun, 'hora' => '10:30'], $ahora);
test_assert($r['ok'] ?? false, 'reserva directa ok'); test_assert_eq('confirmado', $r['estado'] ?? null, 'confirmado');

$r = reservar($pdo, ['barbero_id' => 0, 'servicio_id' => 1, 'fecha' => $lun, 'hora' => '10:30'], $ahora);
test_assert_eq(2, $r['barbero_id'] ?? null, 'cualquiera: A ocupado => B');
$r = reservar($pdo, ['barbero_id' => 0, 'servicio_id' => 1, 'fecha' => $lun, 'hora' => '10:30'], $ahora);
test_assert_eq('horario_ocupado', $r['error'] ?? null, 'cualquiera: sin profesionales libres');

$r = reservar($pdo, ['barbero_id' => 1, 'servicio_id' => 2, 'fecha' => $lun, 'hora' => '12:00'], $ahora);
test_assert_eq('horario_invalido', $r['error'] ?? null, '180 min desde 12:00 termina 15:00 > 14:00');
$r = reservar($pdo, ['barbero_id' => 1, 'servicio_id' => 1, 'fecha' => $mar, 'hora' => '10:00'], $ahora);
test_assert_eq('dia_cerrado', $r['error'] ?? null, 'A no trabaja martes');
$pdo->exec("INSERT INTO bloqueos_profesional (barbero_id, fecha_desde, fecha_hasta) VALUES (2,'2027-01-12','2027-01-12')");
$r = reservar($pdo, ['barbero_id' => 2, 'servicio_id' => 1, 'fecha' => '2027-01-12', 'hora' => '11:00'], $ahora);
test_assert_eq('dia_cerrado', $r['error'] ?? null, 'franco de B');
$r = reservar($pdo, ['barbero_id' => 3, 'servicio_id' => 1, 'fecha' => $lun, 'hora' => '11:00'], $ahora);
test_assert_eq('profesional_no_hace_servicio', $r['error'] ?? null, 'Z no hace Corte');
$r = reservar($pdo, ['barbero_id' => 1, 'servicio_id' => 3, 'fecha' => $lun, 'hora' => '11:00'], $ahora);
test_assert_eq('servicio_solo_solicitud', $r['error'] ?? null, 'servicio por solicitud');
$r = reservar($pdo, ['barbero_id' => 1, 'servicio_id' => 4, 'fecha' => $lun, 'hora' => '11:00'], $ahora);
test_assert_eq('servicio_no_disponible', $r['error'] ?? null, 'servicio inactivo');

// 4.ª reserva de la semana => canasta; límite por día
$u = usuario($pdo);
$h = ['11:00', '12:00', '13:00'];
foreach ([['2027-01-04','15:00'], ['2027-01-11','10:30'], ['2027-01-18','10:30']] as [$f, $hh]) {
    $r = reservar($pdo, ['barbero_id' => 2, 'servicio_id' => 1, 'fecha' => $f, 'hora' => $hh], $ahora, $u);
    test_assert($r['ok'] ?? false, "reserva $f $hh");
}
// $ahora es ficticio: se ubica la creación de esos turnos en la semana simulada
$pdo->exec("UPDATE turnos SET creado_en = '2027-01-01 08:00:00' WHERE usuario_id = $u");
$r = reservar($pdo, ['barbero_id' => 2, 'servicio_id' => 1, 'fecha' => '2027-01-19', 'hora' => '11:00'], $ahora, $u);
test_assert(($r['ok'] ?? false) && $r['requiere'] === 1 && $r['estado'] === 'pendiente', '4.ª va a la canasta');
$r = reservar($pdo, ['barbero_id' => 2, 'servicio_id' => 1, 'fecha' => '2027-01-19', 'hora' => '16:00'], $ahora, $u);
test_assert_eq('usuario_turno_mismo_dia', $r['error'] ?? null, 'un turno por día');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
