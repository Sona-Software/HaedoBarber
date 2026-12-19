<?php
require_once __DIR__ . '/../config/security.php';

require_once '../config/database.php';
require_once __DIR__ . '/../config/agenda_helper.php';

if (!isset($_SESSION["usuario_id"]) || ($_SESSION["usuario_rol"] ?? "") !== "admin") {
    header("Location: ../public/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../public/admin/categorias.php");
    exit;
}

csrf_verify();

$volver = "../public/admin/categorias.php";
$accion = $_POST["accion"] ?? "";

foreach (["id", "nombre", "orden"] as $campo) {
    if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
        header("Location: $volver?error=datos_invalidos");
        exit;
    }
}

$id = trim($_POST["id"] ?? "");

/** Valida nombre (1-80) y orden (entero 0-999). Devuelve [nombre, orden] o null. */
function categoria_validar_post(): ?array
{
    $nombre = trim($_POST["nombre"] ?? "");
    $orden = trim($_POST["orden"] ?? "0");
    if ($orden === "") {
        $orden = "0";
    }
    $largo = mb_strlen($nombre, "UTF-8");
    if ($largo < 1 || $largo > 80 || !ctype_digit($orden) || strlen($orden) > 3 || (int) $orden > 999) {
        return null;
    }
    return [$nombre, (int) $orden];
}

try {
    if ($accion === "crear") {
        $v = categoria_validar_post();
        if ($v === null) {
            header("Location: $volver?error=datos_invalidos");
            exit;
        }
        $activo = isset($_POST["activo"]) ? 1 : 0;
        $stmt = $conn->prepare("INSERT INTO categorias (nombre, orden, activo) VALUES (:n, :o, :a)");
        $stmt->execute([":n" => $v[0], ":o" => $v[1], ":a" => $activo]);
        header("Location: $volver?success=creada");
        exit;
    }

    if ($accion === "editar") {
        $v = categoria_validar_post();
        if ($id === "" || !ctype_digit($id) || $v === null) {
            header("Location: $volver?error=datos_invalidos");
            exit;
        }
        // El estado activo se cambia solo con desactivar/reactivar (que validan servicios activos).
        $stmt = $conn->prepare("UPDATE categorias SET nombre = :n, orden = :o WHERE id = :id");
        $stmt->execute([":n" => $v[0], ":o" => $v[1], ":id" => (int) $id]);
        header("Location: $volver?success=editada");
        exit;
    }

    if ($accion === "desactivar") {
        if ($id === "" || !ctype_digit($id)) {
            header("Location: $volver?error=datos_invalidos");
            exit;
        }
        if (!categorias_puede_desactivar($conn, (int) $id)) {
            header("Location: $volver?error=categoria_con_servicios");
            exit;
        }
        $stmt = $conn->prepare("UPDATE categorias SET activo = 0 WHERE id = :id");
        $stmt->execute([":id" => (int) $id]);
        header("Location: $volver?success=desactivada");
        exit;
    }

    if ($accion === "reactivar") {
        if ($id === "" || !ctype_digit($id)) {
            header("Location: $volver?error=datos_invalidos");
            exit;
        }
        $stmt = $conn->prepare("UPDATE categorias SET activo = 1 WHERE id = :id");
        $stmt->execute([":id" => (int) $id]);
        header("Location: $volver?success=reactivada");
        exit;
    }
} catch (PDOException $e) {
    header("Location: $volver?error=db_error");
    exit;
}

header("Location: $volver");
exit;
