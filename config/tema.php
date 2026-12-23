<?php
/**
 * Motor y temas. El tema del cliente (TEMA en .env) solo reemplaza lo que trae:
 *   temas/<cliente>/config.php       datos y reglas del negocio
 *   temas/<cliente>/vistas/x.php     reemplaza a temas/base/vistas/x.php
 *   temas/<cliente>/assets/...       reemplaza a public/assets/...
 *   temas/<cliente>/assets/tema.css  y tema.js: se suman
 */
require_once __DIR__ . '/env.php';

function tema_raiz(): string
{
    return dirname(__DIR__) . '/temas';
}

/** Carpeta del tema activo; 'base' si TEMA falta, es inválido o no existe. */
function tema_actual(): string
{
    $t = $_ENV['TEMA'] ?? getenv('TEMA');
    $t = is_string($t) ? trim($t) : '';
    if (strcasecmp($t, 'base') === 0) {
        return 'base';
    }
    return (preg_match('/^[a-z0-9_-]+$/i', $t) === 1 && is_dir(tema_raiz() . "/$t")) ? $t : 'base';
}

function tema_config_de(string $tema): array
{
    static $cache = [];
    $archivo = tema_raiz() . "/$tema/config.php";
    if (!is_file($archivo)) {
        return [];
    }
    $clave = $archivo . '|' . filemtime($archivo) . '|' . filesize($archivo);
    if (!isset($cache[$clave])) {
        try {
            $c = require $archivo;
        } catch (Throwable $e) {
            error_log("Turnero: config.php del tema '$tema' con errores: " . $e->getMessage());
            $c = [];
        }
        $cache[$clave] = is_array($c) ? $c : [];
    }
    return $cache[$clave];
}

/**
 * Valor configurado. Con tema de cliente: cliente > base. Con el tema base: .env (instalaciones
 * anteriores) > base. Así los datos viejos de .env nunca se cuelan en la marca de un cliente.
 */
function config_valor(string $clave)
{
    $tema = tema_actual();
    if ($tema !== 'base') {
        $v = tema_config_de($tema)[$clave] ?? null;
        if ($v !== null && $v !== '') {
            return $v;
        }
    } else {
        $env = $_ENV[$clave] ?? getenv($clave);
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
    }
    return tema_config_de('base')[$clave] ?? null;
}

/** Franjas [['HH:MM','HH:MM'], ...] válidas; si algo está mal escrito, el horario por defecto. */
function config_bloques($v): array
{
    $defecto = [['10:30', '20:30']];
    if (!is_array($v) || $v === []) {
        return $defecto;
    }
    $hora = '/^([01]\d|2[0-3]):[0-5]\d$/';
    foreach ($v as $b) {
        if (!is_array($b) || !isset($b[0], $b[1]) || !is_string($b[0]) || !is_string($b[1])
            || !preg_match($hora, $b[0]) || !preg_match($hora, $b[1]) || $b[0] >= $b[1]) {
            return $defecto;
        }
    }
    return array_values($v);
}

/** Días cerrados ISO 1..7 ([] = abre todos los días); si algo está mal escrito, domingo. */
function config_dias_cerrados($v): array
{
    if (!is_array($v)) {
        return [7];
    }
    foreach ($v as $d) {
        if (!is_numeric($d) || (int) $d < 1 || (int) $d > 7) {
            return [7];
        }
    }
    $dias = array_values(array_unique(array_map('intval', $v)));
    return count($dias) === 7 ? [7] : $dias;
}

function tema_vista(string $vista): string
{
    if (preg_match('/^[a-z_]+$/', $vista) !== 1) {
        throw new InvalidArgumentException('Vista inválida');
    }
    $propia = tema_raiz() . '/' . tema_actual() . "/vistas/$vista.php";
    return is_file($propia) ? $propia : tema_raiz() . "/base/vistas/$vista.php";
}

/**
 * URL relativa de una imagen/estilo. $subir = '' desde public/, '../' desde public/admin y public/user.
 */
function tema_asset(string $rel, string $subir = ''): string
{
    $tema = tema_actual();
    $propio = tema_raiz() . "/$tema/assets/$rel";
    if ($tema !== 'base' && is_file($propio)) {
        return "$subir../temas/$tema/assets/$rel?v=" . filemtime($propio);
    }
    $motor = dirname(__DIR__) . "/public/assets/$rel";
    return "{$subir}assets/$rel" . (is_file($motor) ? '?v=' . filemtime($motor) : '');
}

function tema_tiene_asset(string $rel): bool
{
    return tema_actual() !== 'base' && is_file(tema_raiz() . '/' . tema_actual() . "/assets/$rel");
}

/** <link> del CSS del cliente (vacío si no tiene). Va después de los estilos del motor. */
function tema_extras_css(string $subir = ''): string
{
    return tema_tiene_asset('tema.css')
        ? '<link rel="stylesheet" href="' . htmlspecialchars(tema_asset('tema.css', $subir), ENT_QUOTES) . '">' : '';
}

function tema_extras_js(string $subir = ''): string
{
    return tema_tiene_asset('tema.js')
        ? '<script src="' . htmlspecialchars(tema_asset('tema.js', $subir), ENT_QUOTES) . '"></script>' : '';
}
