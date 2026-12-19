<?php
/** Mini banco de pruebas: sin dependencias. Base descartable `turnero_test` (nunca la real). */
$GLOBALS['__t_fallas'] = 0;
$GLOBALS['__t_total'] = 0;

function test_assert(bool $cond, string $msg): void
{
    $GLOBALS['__t_total']++;
    if (!$cond) {
        $GLOBALS['__t_fallas']++;
        echo "  FAIL: $msg\n";
    }
}

function test_assert_eq($esperado, $real, string $msg): void
{
    test_assert($esperado === $real, $msg . ' (esperado ' . var_export($esperado, true) . ', real ' . var_export($real, true) . ')');
}

/** Ejecuta un script SQL con varias sentencias y propaga cualquier error. */
function test_exec_sql(PDO $pdo, string $sql): void
{
    $st = $pdo->prepare($sql);
    $st->execute();
    do {
        // recorrer los resultados fuerza a que salgan los errores de sentencias intermedias
    } while ($st->nextRowset());
}

function test_servidor(): PDO
{
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return $pdo;
}

function test_cargar_esquema(string $archivo): PDO
{
    $srv = test_servidor();
    $srv->exec('DROP DATABASE IF EXISTS turnero_test');
    $sql = file_get_contents($archivo);
    $sql = str_replace('turnero_db', 'turnero_test', $sql);
    $sql = str_replace('haedobarber_db', 'turnero_test', $sql);
    test_exec_sql($srv, $sql);
    $pdo = new PDO('mysql:host=localhost;dbname=turnero_test;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}

/** Base con el esquema actual (schema.sql). */
function test_db(): PDO
{
    return test_cargar_esquema(__DIR__ . '/../database/schema.sql');
}

/** Base con el esquema anterior a la migración 006. */
function test_db_con_migracion_vieja(): PDO
{
    return test_cargar_esquema(__DIR__ . '/fixtures/schema_pre006.sql');
}

/** Conexión nueva a turnero_test SIN recrear la base (para pruebas con varias conexiones). */
function test_conectar(): PDO
{
    $pdo = new PDO('mysql:host=localhost;dbname=turnero_test;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}
