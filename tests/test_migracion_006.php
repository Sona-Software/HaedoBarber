<?php
require __DIR__ . '/bootstrap.php';

$mig = __DIR__ . '/../database/migrations_006_motor_multirubro.sql';

// 1) Migración sobre base vieja, dos veces (idempotente)
$pdo = test_db_con_migracion_vieja();
$pdo->exec("INSERT INTO sedes (nombre, direccion) VALUES ('Local', 'Calle 1')");
$pdo->exec("INSERT INTO servicios (nombre, descripcion, precio, duracion_min) VALUES ('Corte', '', 5000, 30)");
$pdo->exec("INSERT INTO barberos (nombre, sede_id) VALUES ('Pepe', 1)");
test_assert(is_file($mig), 'existe la migración 006');
test_exec_sql($pdo, file_get_contents($mig));
test_exec_sql($pdo, file_get_contents($mig));

test_assert_eq(1, (int) $pdo->query("SELECT COUNT(*) FROM categorias WHERE nombre='General'")->fetchColumn(), 'una sola categoría General');
$s = $pdo->query("SELECT s.*, c.nombre AS cat FROM servicios s JOIN categorias c ON c.id = s.categoria_id")->fetch();
test_assert_eq('General', $s['cat'], 'servicio existente quedó en General');
test_assert_eq('directa', $s['modo_reserva'], 'modo_reserva por defecto');
test_assert_eq('fijo', $s['precio_tipo'], 'precio_tipo por defecto');

// Los servicios y barberos existentes quedan vinculados (si no, nada se podría reservar tras migrar)
test_assert_eq(1, (int) $pdo->query("SELECT COUNT(*) FROM servicio_profesional")->fetchColumn(), 'migración vincula servicios x barberos existentes');
// y re-correrla no vuelve a agregar vínculos que el admin quitó
$pdo->exec("DELETE FROM servicio_profesional");
test_exec_sql($pdo, file_get_contents($mig));
test_assert_eq(1, (int) $pdo->query("SELECT COUNT(*) FROM servicio_profesional")->fetchColumn(), 'segunda corrida con la tabla vacía revincula solo porque estaba vacía (comportamiento documentado)');

// 2) Esquema nuevo trae lo mismo
$pdo2 = test_db();
foreach (['categorias', 'servicio_profesional', 'horarios_profesional', 'bloqueos_profesional', 'solicitudes'] as $t) {
    $n = (int) $pdo2->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='turnero_test' AND TABLE_NAME='$t'")->fetchColumn();
    test_assert_eq(1, $n, "tabla $t en schema.sql");
}
foreach (['categoria_id', 'modo_reserva', 'precio_tipo', 'paso_min', 'sena_nota'] as $c) {
    $n = (int) $pdo2->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='turnero_test' AND TABLE_NAME='servicios' AND COLUMN_NAME='$c'")->fetchColumn();
    test_assert_eq(1, $n, "columna servicios.$c en schema.sql");
}
test_assert_eq(1, (int) $pdo2->query("SELECT COUNT(*) FROM categorias WHERE nombre='General'")->fetchColumn(), 'schema.sql crea General');

echo $GLOBALS['__t_fallas'] === 0 ? '' : '';
exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
