<?php
require_once '../config/session_check.php';
require_once '../config/site.php';
require_once '../config/turnos_helper.php';

// Contacto por WhatsApp: helpers locales (sin formulario ni email).
function contacto_wa(string $texto): string
{
    $base = sitio_whatsapp_url();
    if ($base === '') {
        return '';
    }
    $base = preg_replace('/[?#].*$/', '', $base);
    return $base . '?text=' . rawurlencode($texto);
}

$direccion = trim((string) preg_replace('/,?\s*Provincia de Buenos Aires\s*$/iu', '', sitio_direccion()));
$direccionUrl = $direccion === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($direccion);
$waPrincipal = contacto_wa('Hola ' . sitio_nombre() . ', quería consultar por un turno');
$waChips = [
    ['Consultar por un turno', 'bi-calendar-check', 'Hola ' . sitio_nombre() . ', quería consultar por un turno'],
    ['Consultar por un servicio', 'bi-scissors', 'Hola ' . sitio_nombre() . ', quería consultar por un servicio'],
    ['Consultar precios', 'bi-tag', 'Hola ' . sitio_nombre() . ', quería consultar los precios'],
];
$sedes = [];
try {
    $sqlSedes = "SELECT *
                 FROM sedes
                 WHERE activo = 1
                 ORDER BY id ASC";

    $stmtSedes = $conn->prepare($sqlSedes);
    $stmtSedes->execute();
    $sedes = $stmtSedes->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $sedes = [];
}

// El HTML está en temas/base/vistas/contacto.php; el tema del cliente puede reemplazarlo.
require tema_vista('contacto');
