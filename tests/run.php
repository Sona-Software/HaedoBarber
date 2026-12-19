<?php
/** Corre todos los tests/test_*.php. Uso: C:\xampp\php\php.exe tests/run.php [filtro] */
$filtro = $argv[1] ?? '';
$archivos = glob(__DIR__ . '/test_*.php');
sort($archivos);
$fallo = false;
foreach ($archivos as $a) {
    $nombre = basename($a);
    if ($filtro !== '' && strpos($nombre, $filtro) === false) {
        continue;
    }
    $cmd = '"' . PHP_BINARY . '" ' . escapeshellarg($a) . ' 2>&1';
    exec($cmd, $salida, $codigo);
    echo ($codigo === 0 ? 'OK   ' : 'FAIL ') . $nombre . "\n";
    if ($codigo !== 0) {
        $fallo = true;
        echo implode("\n", array_map(fn($l) => '  ' . $l, $salida)) . "\n";
    }
    $salida = [];
}
exit($fallo ? 1 : 0);
