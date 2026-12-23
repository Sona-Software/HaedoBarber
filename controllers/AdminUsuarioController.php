<?php
// Asigna o quita el rol de recepción. Solo admin; nunca toca cuentas admin.
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/turnos_helper.php';

requerir_admin('../public/login.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../public/admin/usuarios.php');
    exit;
}

csrf_verify();

$id = turnos_id((string) ($_POST['id'] ?? ''));
$rol = $_POST['rol'] ?? '';

if ($id !== null && in_array($rol, ['general', 'recepcion'], true)) {
    try {
        $s = $conn->prepare("UPDATE usuarios SET rol = :rol WHERE id = :id AND rol IN ('general','recepcion')");
        $s->execute([':rol' => $rol, ':id' => $id]);
    } catch (PDOException $e) {
        error_log('AdminUsuarioController: ' . $e->getMessage());
    }
}

header('Location: ../public/admin/usuarios.php');
exit;
