<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/turnos_helper.php';
require_once __DIR__ . '/../config/agenda_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../public/index.php');
    exit;
}

csrf_verify();

$servicioId = turnos_id((string) ($_POST['servicio_id'] ?? ''));
if ($servicioId === null) {
    header('Location: ../public/index.php');
    exit;
}
$volver = '../public/solicitud.php?servicio_id=' . $servicioId;

// Todos los campos deben ser texto (nunca arreglos).
foreach (['nombre', 'telefono', 'mensaje', 'preferencia', 'web'] as $campo) {
    if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
        header('Location: ' . $volver . '&error=datos_invalidos');
        exit;
    }
}

// Honeypot: un bot lo completa; se descarta en silencio con el mismo éxito.
if (trim((string) ($_POST['web'] ?? '')) !== '') {
    header('Location: ' . $volver . '&ok=1');
    exit;
}

try {
    $res = solicitud_crear($conn, [
        'servicio_id' => $servicioId,
        'nombre'      => $_POST['nombre'] ?? '',
        'telefono'    => $_POST['telefono'] ?? '',
        'mensaje'     => $_POST['mensaje'] ?? '',
        'preferencia' => $_POST['preferencia'] ?? '',
    ], turnos_ip_cliente(), time());
} catch (Throwable $e) {
    error_log('SolicitudController: ' . $e->getMessage());
    $res = ['ok' => false, 'error' => 'db_error'];
}

if ($res['ok']) {
    header('Location: ' . $volver . '&ok=1');
} else {
    $permitidos = ['campos_vacios', 'datos_invalidos', 'telefono_invalido', 'mensaje_largo', 'demasiados_intentos', 'db_error'];
    $codigo = in_array($res['error'], $permitidos, true) ? $res['error'] : 'db_error';
    header('Location: ' . $volver . '&error=' . $codigo);
}
exit;
