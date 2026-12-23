<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/tema.php';

$dir = __DIR__ . '/../temas/zz_prueba';
$limpiar = function () use ($dir) {
    foreach (['vistas/inicio.php', 'assets/img/logo.svg', 'assets/tema.css', 'config.php'] as $f) { @unlink("$dir/$f"); }
    foreach (['vistas', 'assets/img', 'assets', ''] as $d) { @rmdir("$dir/$d"); }
};
$limpiar();
register_shutdown_function($limpiar);
mkdir("$dir/vistas", 0777, true);
mkdir("$dir/assets/img", 0777, true);
file_put_contents("$dir/vistas/inicio.php", 'x');
file_put_contents("$dir/assets/img/logo.svg", '<svg/>');
file_put_contents("$dir/assets/tema.css", 'a{}');
file_put_contents("$dir/config.php", "<?php return ['NOMBRE_NEGOCIO'=>'Cliente Uno','TURNOS_DIAS_CERRADOS'=>[],'CONTACT_PHONE'=>''];");

$norm = fn($p) => str_replace('\\', '/', (string) realpath($p));
$_ENV['CONTACT_PHONE'] = '111';
$_ENV['NOMBRE_NEGOCIO'] = 'Desde env';

// sin tema: .env > base
$_ENV['TEMA'] = '';
test_assert_eq('base', tema_actual(), 'sin TEMA usa base');
test_assert_eq('Desde env', config_valor('NOMBRE_NEGOCIO'), '.env sigue valiendo sin tema');
test_assert_eq('assets/img/logo.svg', strtok(tema_asset('img/logo.svg'), '?'), 'asset del motor');
test_assert_eq('', tema_extras_css(), 'base sin CSS extra');

foreach (['../config', 'base/../..', 'no_existe', 'C:\\x', 'a b'] as $malo) {
    $_ENV['TEMA'] = $malo;
    test_assert_eq('base', tema_actual(), "TEMA inválido '$malo' cae en base");
}

$_ENV['TEMA'] = 'BASE';
test_assert_eq('base', tema_actual(), 'BASE en mayúsculas es el tema base');

$_ENV['TEMA'] = 'zz_prueba';
test_assert_eq('zz_prueba', tema_actual(), 'tema del cliente');
test_assert_eq('Cliente Uno', config_valor('NOMBRE_NEGOCIO'), 'config del cliente gana a .env');
test_assert_eq('', config_valor('CONTACT_PHONE'), 'con tema de cliente, los datos viejos de .env no se cuelan');
test_assert_eq([], config_valor('TURNOS_DIAS_CERRADOS'), 'lista vacía es válida (abre todos los días)');
test_assert_eq($norm("$dir/vistas/inicio.php"), $norm(tema_vista('inicio')), 'vista del cliente');
test_assert_eq($norm(__DIR__ . '/../temas/base/vistas/footer.php'), $norm(tema_vista('footer')), 'vista que el cliente no tiene: la base');
test_assert_eq('../temas/zz_prueba/assets/img/logo.svg', strtok(tema_asset('img/logo.svg'), '?'), 'logo del cliente desde public/');
test_assert_eq('../../temas/zz_prueba/assets/img/logo.svg', strtok(tema_asset('img/logo.svg', '../'), '?'), 'logo del cliente desde admin/');
test_assert_eq('../assets/img/favicon.png', strtok(tema_asset('img/favicon.png', '../'), '?'), 'favicon del motor desde admin/');
test_assert(str_contains(tema_extras_css('../'), 'href="../../temas/zz_prueba/assets/tema.css'), 'CSS del cliente');

// reglas: valores mal escritos no rompen ni aflojan
test_assert_eq([['10:30', '20:30']], config_bloques([['20:00', '10:00']]), 'franja invertida: por defecto');
test_assert_eq([['10:30', '20:30']], config_bloques('siempre'), 'tipo erróneo: por defecto');
test_assert_eq([['09:00', '13:00'], ['15:00', '19:00']], config_bloques([['09:00', '13:00'], ['15:00', '19:00']]), 'franjas válidas');
test_assert_eq([7], config_dias_cerrados(['domingo']), 'días erróneos: por defecto');
test_assert_eq([1, 7], config_dias_cerrados([1, '7']), 'días válidos');

// Extremo a extremo: las reglas del motor salen de la config del cliente
file_put_contents("$dir/config.php", "<?php return ['TURNOS_BLOQUES'=>[['09:00','18:00']],'TURNOS_DIAS_CERRADOS'=>[1],'TURNOS_MAX_SEMANA'=>5];");
$code = 'require "config/turnos_helper.php"; echo json_encode([TURNOS_BLOQUES, TURNOS_DIAS_CERRADOS, TURNOS_MAX_SEMANA, sitio_horario()]);';
$p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv() + ['TEMA' => 'zz_prueba']);
$out = stream_get_contents($pipes[1]); proc_close($p);
test_assert_eq('[[["09:00","18:00"]],[1],5,"Mar a Dom \u00b7 09:00 a 18:00"]', $out, 'motor toma reglas y horario del cliente');

// un config.php con error de sintaxis no tira el sitio
file_put_contents("$dir/config.php", "<?php return ['NOMBRE_NEGOCIO' => ;");
clearstatcache();
try { $v = config_valor('NOMBRE_NEGOCIO'); test_assert_eq('Turnero', $v, 'config rota: usa la base'); }
catch (Throwable $e) { test_assert(false, 'config rota no debe romper: ' . get_class($e)); }

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
