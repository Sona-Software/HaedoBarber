<?php

declare(strict_types=1);

/**
 * Datos públicos del negocio, centralizados.
 * Cada getter lee $_ENV / getenv() (.env) y, si no hay valor, usa el default de abajo.
 * Para ocultar un dato, definir la clave en .env con valor "-" no es necesario: dejarla vacía
 * hace caer al default; para quitarlo del todo, borrar el default aquí.
 */
function sitio_defaults(): array
{
    return [
        'NOMBRE_NEGOCIO' => 'Turnero',
        'ETIQUETA_PROFESIONAL' => 'Barbero',
        'ETIQUETA_PROFESIONALES' => 'Barberos',
        'ETIQUETA_LOCAL' => 'Sede',
        'ETIQUETA_LOCALES' => 'Sedes',
        'ETIQUETA_SERVICIO' => 'Servicio',
        'CONTACT_EMAIL' => '',
        'CONTACT_PHONE' => '',
        'CONTACT_ADDRESS' => '',
        'HORARIO_TEXTO' => 'Lun a Sáb · 10:30 a 20:30',
        'INSTAGRAM_HANDLE' => '',
        'INSTAGRAM_URL' => '',
        'TIKTOK_URL' => '',
        'WHATSAPP_URL' => '',
        'GOOGLE_MAPS_EMBED_URL' => '',
    ];
}

function sitio_config(string $clave): string
{
    $valor = $_ENV[$clave] ?? getenv($clave);
    $valor = is_string($valor) ? trim($valor) : '';
    if ($valor === '') {
        $valor = sitio_defaults()[$clave] ?? '';
    }
    return $valor;
}

/** URL externa permitida sólo si es http(s); si no, cadena vacía. */
function sitio_url(string $clave): string
{
    $url = sitio_config($clave);
    return preg_match('#^https?://#i', $url) === 1 ? $url : '';
}

/** Nombre del negocio (texto plano; escapar con e() al imprimir). Configurable con NOMBRE_NEGOCIO en .env. */
function sitio_nombre(): string
{
    return sitio_config('NOMBRE_NEGOCIO');
}

/** Etiquetas visibles configurables (texto plano; escapar con e()). Claves: profesional, profesionales, local, locales, servicio. */
function sitio_etiqueta(string $clave): string
{
    $k = 'ETIQUETA_' . strtoupper($clave);
    return array_key_exists($k, sitio_defaults()) ? sitio_config($k) : '';
}

function sitio_email(): string
{
    $v = sitio_config('CONTACT_EMAIL');
    return filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : '';
}

function sitio_telefono(): string
{
    return sitio_config('CONTACT_PHONE');
}

/** Teléfono para href="tel:" (sólo + y dígitos). */
function sitio_telefono_tel(): string
{
    return preg_replace('/[^\d+]/', '', sitio_telefono()) ?? '';
}

function sitio_direccion(): string
{
    return sitio_config('CONTACT_ADDRESS');
}

/** Horario de atención (texto público, sin días de cierre). */
function sitio_horario(): string
{
    return sitio_config('HORARIO_TEXTO');
}

function sitio_direccion_url(): string
{
    $d = sitio_direccion();
    return $d === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($d);
}

function sitio_instagram_url(): string { return sitio_url('INSTAGRAM_URL'); }
function sitio_instagram_handle(): string { return sitio_config('INSTAGRAM_HANDLE'); }
function sitio_tiktok_url(): string { return sitio_url('TIKTOK_URL'); }
function sitio_whatsapp_url(): string { return sitio_url('WHATSAPP_URL'); }

/** URL del mapa validada con mapa_embed_url() (config/security.php) o ''. */
function sitio_mapa_url(): string
{
    require_once __DIR__ . '/security.php';
    return mapa_embed_url(sitio_config('GOOGLE_MAPS_EMBED_URL')) ?? '';
}

function sitio_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
