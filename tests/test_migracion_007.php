<?php
require __DIR__ . '/bootstrap.php';

$pdo = test_db_con_migracion_vieja();
test_exec_sql($pdo, file_get_contents(__DIR__ . '/../database/migrations_006_motor_multirubro.sql'));
$pdo->exec("INSERT INTO usuarios (nombre, apellido, email, password) VALUES ('U','V','u@x.com','x')");
$mig = file_get_contents(__DIR__ . '/../database/migrations_007_recepcion.sql');
test_exec_sql($pdo, $mig);
test_exec_sql($pdo, $mig); // idempotente

$cols = fn(PDO $p, string $t) => $p->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_ASSOC);
$porNombre = fn(array $c) => array_column($c, null, 'Field');
foreach ([$pdo, test_db()] as $i => $db) {
    $et = $i === 0 ? 'migrada' : 'schema.sql';
    $t = $porNombre($cols($db, 'turnos'));
    test_assert_eq('YES', $t['usuario_id']['Null'] ?? null, "$et: turnos.usuario_id admite nulo");
    foreach (['cliente_nombre', 'cliente_telefono', 'origen', 'sena_estado', 'sena_monto'] as $c) {
        test_assert(isset($t[$c]), "$et: existe turnos.$c");
    }
    test_assert(str_contains($porNombre($cols($db, 'usuarios'))['rol']['Type'], 'recepcion'), "$et: rol recepcion");
    test_assert(isset($porNombre($cols($db, 'solicitudes'))['turno_id']), "$et: existe solicitudes.turno_id");
}
exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
