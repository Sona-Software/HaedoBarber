<?php
require_once '../config/session_check.php';
require_once '../config/site.php';
require_once '../config/turnos_helper.php';
require_once '../config/agenda_helper.php';

function solicitudMensajeError(string $codigo): string {
    $mensajes = [
        'campos_vacios'       => 'Completá tu nombre y tu teléfono para que podamos contactarte.',
        'datos_invalidos'     => 'Revisá los datos: el nombre debe tener entre 2 y 80 caracteres.',
        'telefono_invalido'   => 'El teléfono no parece válido. Usá solo números, por ejemplo 11 1234 5678.',
        'mensaje_largo'       => 'Tu mensaje es muy largo. Resumilo a 1000 caracteres o menos.',
        'demasiados_intentos' => 'Enviaste varias solicitudes seguidas. Probá de nuevo en un rato.',
        'db_error'            => 'No pudimos guardar tu solicitud. Probá de nuevo en unos minutos.',
    ];
    return $mensajes[$codigo] ?? '';
}

$servicioId = turnos_id((string) ($_GET['servicio_id'] ?? ''));
$servicio = null;
try {
    if ($servicioId !== null) {
        $servicio = agenda_servicio($conn, $servicioId);
    }
} catch (PDOException $e) {
    $servicio = null;
}

// Un servicio que se reserva con turno directo no usa este formulario.
if ($servicio !== null && $servicio['modo_reserva'] !== 'solicitud') {
    header('Location: user/reservar_turno.php');
    exit;
}

$ok = ($_GET['ok'] ?? '') === '1';
$errorTexto = solicitudMensajeError(is_string($_GET['error'] ?? null) ? $_GET['error'] : '');

$logueado = isset($_SESSION['usuario_id']);
$urlReservar = $logueado ? 'user/reservar_turno.php' : 'login.php';

// El HTML está en temas/base/vistas/solicitud.php; el tema del cliente puede reemplazarlo.
require tema_vista('solicitud');
