<?php
require_once __DIR__ . '/../config/security.php';

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/turnos_helper.php';

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../public/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../public/user/panel_usuario.php");
    exit;
}

csrf_verify();

$accion = $_POST["accion"] ?? "";
$usuarioId = turnos_id((string) $_SESSION["usuario_id"]);

if ($usuarioId === null) {
    header("Location: ../public/login.php");
    exit;
}

$ip = turnos_ip_cliente();

/* ------------------------------ Cancelar (usuario) ------------------------------ */
if ($accion === "cancelar_usuario") {

    $panel = "../public/user/panel_usuario.php";
    $id = turnos_id($_POST["id"] ?? "");

    if ($id === null) {
        header("Location: $panel?error=datos_invalidos");
        exit;
    }

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT id, fecha, hora, estado
                                FROM turnos
                                WHERE id = :id AND usuario_id = :usuario_id
                                FOR UPDATE");
        $stmt->execute([":id" => $id, ":usuario_id" => $usuarioId]);
        $turno = $stmt->fetch(PDO::FETCH_ASSOC);

        $error = null;

        if (!$turno) {
            $error = "turno_inexistente";
        } elseif (!in_array($turno["estado"], ["pendiente", "confirmado"], true)) {
            $error = "turno_no_cancelable";
        } else {
            $inicio = turnos_ts($turno["fecha"], substr($turno["hora"], 0, 5));
            if ($inicio - time() < TURNOS_CANCEL_MIN_HORAS * 3600) {
                $error = "cancelacion_tardia";
            } elseif (turnos_cancelaciones_recientes($conn, $usuarioId) >= TURNOS_CANCEL_MAX) {
                $error = "limite_cancelaciones";
            }
        }

        if ($error !== null) {
            $conn->rollBack();
            header("Location: $panel?error=$error");
            exit;
        }

        $upd = $conn->prepare("UPDATE turnos SET estado = 'cancelado'
                               WHERE id = :id AND usuario_id = :usuario_id
                               AND estado IN ('pendiente', 'confirmado')");
        $upd->execute([":id" => $id, ":usuario_id" => $usuarioId]);
        $conn->commit();

        turnos_log_intento($conn, $ip, $usuarioId, "cancelar", true);

        header("Location: $panel?success=turno_cancelado");
        exit;

    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Turnero: error cancelando turno: " . $e->getMessage());
        header("Location: $panel?error=db_error");
        exit;
    }
}

/* ------------------------------ Crear ------------------------------ */
if ($accion === "crear") {

    require_once __DIR__ . '/../config/agenda_helper.php';

    $sel = [
        "categoria_id" => (string) ($_POST["categoria_id"] ?? ""),
        "servicio_id" => (string) ($_POST["servicio_id"] ?? ""),
        "sede_id" => (string) ($_POST["sede_id"] ?? ""),
        "barbero_id" => (string) ($_POST["barbero_id"] ?? ""),
        "fecha" => (string) ($_POST["fecha"] ?? ""),
    ];

    $resultado = turnos_crear_reserva($conn, $usuarioId, [
        "sede_id" => $sel["sede_id"],
        "barbero_id" => $sel["barbero_id"],
        "servicio_id" => $sel["servicio_id"],
        "fecha" => $sel["fecha"],
        "hora" => (string) ($_POST["hora"] ?? ""),
        "observaciones" => (string) ($_POST["observaciones"] ?? ""),
    ], $ip, time());

    if (!$resultado["ok"]) {
        header("Location: " . turnos_url_reserva("../public/user/", $resultado["error"], $sel));
        exit;
    }

    $sedeId = $resultado["sede_id"];
    $servicioId = $resultado["servicio_id"];
    $requiereConfirmacion = $resultado["requiere"];
    $fecha = $sel["fecha"];
    $hora = trim((string) ($_POST["hora"] ?? ""));

    // Correo de confirmación: el turno ya está creado, un fallo de mail no debe afectar el resultado.
    try {
        require_once __DIR__ . '/../services/EmailService.php';

        $stmtUser = $conn->prepare("SELECT nombre, email FROM usuarios WHERE id = :id");
        $stmtUser->execute([":id" => $usuarioId]);
        $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

        $stmtSede = $conn->prepare("SELECT nombre FROM sedes WHERE id = :id");
        $stmtSede->execute([":id" => $sedeId]);
        $nombreSede = $stmtSede->fetchColumn();

        $stmtServ = $conn->prepare("SELECT nombre FROM servicios WHERE id = :id");
        $stmtServ->execute([":id" => $servicioId]);
        $nombreServicio = $stmtServ->fetchColumn();

        if ($userData && $userData["email"]) {
            if ($requiereConfirmacion === 1) {
                EmailService::enviarPendiente($userData["email"], $userData["nombre"], $fecha, $hora, $nombreSede, $nombreServicio);
            } else {
                EmailService::enviarConfirmacion($userData["email"], $userData["nombre"], $fecha, $hora, $nombreSede, $nombreServicio);
            }
        }
    } catch (\Throwable $e) {
        error_log("Turnero: error enviando confirmación: " . $e->getMessage());
    }

    header("Location: ../public/user/panel_usuario.php?success=" . ($requiereConfirmacion === 1 ? "turno_pendiente" : "turno_confirmado"));
    exit;
}

header("Location: ../public/user/panel_usuario.php");
exit;
