<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/turnos_helper.php';
require_once __DIR__ . '/../config/agenda_helper.php';

if (!isset($_SESSION['usuario_id']) || ($_SESSION['usuario_rol'] ?? '') !== 'admin') {
    header('Location: ../public/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../public/admin/solicitudes.php');
    exit;
}

csrf_verify();

$estadosValidos = ['nueva', 'contactada', 'agendada', 'descartada'];
$id = turnos_id((string) ($_POST['id'] ?? ''));
$estado = is_string($_POST['estado'] ?? null) ? $_POST['estado'] : '';
$filtro = is_string($_POST['filtro'] ?? null) && in_array($_POST['filtro'], $estadosValidos, true) ? $_POST['filtro'] : '';
$base = '../public/admin/solicitudes.php' . ($filtro !== '' ? '?estado=' . $filtro . '&' : '?');

if (($_POST['accion'] ?? '') !== 'estado' || $id === null || !in_array($estado, $estadosValidos, true)) {
    header('Location: ' . $base . 'error=datos_invalidos');
    exit;
}

try {
    $ok = solicitud_cambiar_estado($conn, $id, $estado);
} catch (Throwable $e) {
    error_log('AdminSolicitudController: ' . $e->getMessage());
    $ok = false;
}

header('Location: ' . $base . ($ok ? 'success=estado' : 'error=db_error'));
exit;
