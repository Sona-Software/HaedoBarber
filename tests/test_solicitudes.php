<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/agenda_helper.php';

$pdo = test_db();
$pdo->exec("INSERT INTO servicios (categoria_id, nombre, precio, duracion_min, modo_reserva) VALUES (1,'Tattoo',0,120,'solicitud'),(1,'Corte',1,30,'directa')");
$ahora = turnos_ts('2027-01-04', '12:00');
$ok = ['servicio_id' => 1, 'nombre' => 'Ana', 'telefono' => '+54 9 11 5555-1234', 'mensaje' => 'Quiero un diseño', 'preferencia' => 'sábados'];

$r = solicitud_crear($pdo, $ok, '1.1.1.1', $ahora);
test_assert($r['ok'] ?? false, 'alta válida');
test_assert_eq('+5491155551234', $pdo->query("SELECT telefono FROM solicitudes")->fetchColumn(), 'teléfono normalizado');
test_assert_eq('datos_invalidos', solicitud_crear($pdo, ['servicio_id' => 2] + $ok, '1.1.1.2', $ahora)['error'] ?? null, 'servicio directo no acepta solicitudes');
test_assert_eq('telefono_invalido', solicitud_crear($pdo, ['telefono' => 'abc'] + $ok, '1.1.1.3', $ahora)['error'] ?? null, 'teléfono con letras');
test_assert_eq('telefono_invalido', solicitud_crear($pdo, ['telefono' => '123'] + $ok, '1.1.1.3', $ahora)['error'] ?? null, 'teléfono corto');
test_assert_eq('mensaje_largo', solicitud_crear($pdo, ['mensaje' => str_repeat('a', 1001)] + $ok, '1.1.1.4', $ahora)['error'] ?? null, 'mensaje largo');
test_assert_eq('campos_vacios', solicitud_crear($pdo, ['nombre' => ''] + $ok, '1.1.1.5', $ahora)['error'] ?? null, 'sin nombre');
for ($i = 0; $i < 5; $i++) { solicitud_crear($pdo, $ok, '9.9.9.9', $ahora); }
test_assert_eq('demasiados_intentos', solicitud_crear($pdo, $ok, '9.9.9.9', $ahora)['error'] ?? null, '6.ª desde la misma IP');
test_assert($pdo->query("SELECT COUNT(*) FROM solicitudes WHERE ip='9.9.9.9'")->fetchColumn() == 5, 'solo 5 guardadas por IP');

test_assert_eq(false, solicitud_cambiar_estado($pdo, 1, 'otro'), 'estado inválido');
test_assert_eq(true, solicitud_cambiar_estado($pdo, 1, 'contactada'), 'cambia a contactada');
test_assert_eq(5, solicitud_conteo_nuevas($pdo), 'conteo de nuevas refleja el cambio');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
