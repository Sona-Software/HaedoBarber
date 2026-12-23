<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../config/site.php';

unset($_ENV['ETIQUETA_PROFESIONAL']);
test_assert_eq('Profesional', sitio_etiqueta('profesional'), 'defecto profesional');
test_assert_eq('Profesionales', sitio_etiqueta('profesionales'), 'defecto profesionales');
test_assert_eq('Sede', sitio_etiqueta('local'), 'defecto local');
test_assert_eq('Sedes', sitio_etiqueta('locales'), 'defecto locales');
test_assert_eq('Servicio', sitio_etiqueta('servicio'), 'defecto servicio');
$_ENV['ETIQUETA_PROFESIONAL'] = 'Tatuador';
test_assert_eq('Tatuador', sitio_etiqueta('profesional'), 'valor de .env');
$_ENV['ETIQUETA_PROFESIONAL'] = '   ';
test_assert_eq('Profesional', sitio_etiqueta('profesional'), 'vacío cae al defecto');
test_assert_eq('', sitio_etiqueta('inexistente'), 'clave desconocida');

exit($GLOBALS['__t_fallas'] === 0 ? 0 : 1);
