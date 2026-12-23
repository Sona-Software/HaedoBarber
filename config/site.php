<?php

declare(strict_types=1);

/**
 * Datos públicos del negocio. Salen del tema del cliente (temas/<cliente>/config.php); ver config/tema.php.
 */
require_once __DIR__ . '/tema.php';

function sitio_config(string $clave): string
{
    $v = config_valor($clave);
    return is_scalar($v) ? trim((string) $v) : '';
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

/** Etiqueta en minúsculas, para usar dentro de una frase. */
function sitio_etiqueta_min(string $clave): string
{
    return mb_strtolower(sitio_etiqueta($clave), 'UTF-8');
}

/** Etiquetas visibles configurables (texto plano; escapar con e()). Claves: profesional, profesionales, local, locales, servicio. */
function sitio_etiqueta(string $clave): string
{
    $k = 'ETIQUETA_' . strtoupper($clave);
    return sitio_config($k);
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

/** Horario de atención. Si no se escribió uno a mano, se arma con las franjas y días del local. */
function sitio_horario(): string
{
    $texto = sitio_config('HORARIO_TEXTO');
    if ($texto !== '') {
        return $texto;
    }
    require_once __DIR__ . '/turnos_helper.php';
    return turnos_horario_texto();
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
