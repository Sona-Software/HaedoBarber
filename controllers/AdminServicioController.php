<?php
require_once __DIR__ . '/../config/security.php';

require_once '../config/database.php';

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../public/login.php");
    exit;
}

if ($_SESSION["usuario_rol"] !== "admin") {
    header("Location: ../public/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../public/admin/servicios.php");
    exit;
}

csrf_verify();

require_once __DIR__ . '/../config/agenda_helper.php';

$accion = $_POST["accion"] ?? "";

/**
 * Valida y normaliza los campos de un servicio (crear/editar).
 * Devuelve [datos, null] o [null, codigoError].
 */
function servicio_validar_post(PDO $conn): array
{
    foreach (["nombre" => 100, "descripcion" => 1000, "precio" => 12, "duracion_min" => 4, "paso_min" => 4,
              "sena_nota" => 255, "categoria_id" => 10, "modo_reserva" => 10, "precio_tipo" => 10] as $campo => $max) {
        if (isset($_POST[$campo]) && (!is_string($_POST[$campo]) || mb_strlen(trim($_POST[$campo]), "UTF-8") > $max)) {
            return [null, "datos_invalidos"];
        }
    }

    $nombre = trim($_POST["nombre"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $precioTipo = trim($_POST["precio_tipo"] ?? "fijo");
    $modo = trim($_POST["modo_reserva"] ?? "directa");
    $precioIn = trim($_POST["precio"] ?? "");
    $duracionIn = trim($_POST["duracion_min"] ?? "");
    $pasoIn = trim($_POST["paso_min"] ?? "");
    $sena = trim($_POST["sena_nota"] ?? "");
    $categoriaIn = trim($_POST["categoria_id"] ?? "");

    if ($nombre === "" || $duracionIn === "" || $categoriaIn === "" || ($precioTipo !== "consultar" && $precioIn === "")) {
        return [null, "campos_vacios"];
    }

    if (!in_array($precioTipo, ["fijo", "desde", "consultar"], true) || !in_array($modo, ["directa", "solicitud"], true)) {
        return [null, "datos_invalidos"];
    }

    // Con precio "consultar" el precio se guarda en 0 y se ignora lo que venga.
    if ($precioTipo === "consultar") {
        $precio = 0;
    } else {
        if (!is_numeric($precioIn) || (float) $precioIn < 0 || (float) $precioIn > 99999999) {
            return [null, "datos_invalidos"];
        }
        $precio = $precioIn;
    }

    if (!ctype_digit($duracionIn) || (int) $duracionIn < 1 || (int) $duracionIn > 600) {
        return [null, "datos_invalidos"];
    }

    $paso = null;
    if ($pasoIn !== "") {
        if (!ctype_digit($pasoIn) || (int) $pasoIn < 5 || (int) $pasoIn > 240 || (int) $pasoIn % 5 !== 0) {
            return [null, "datos_invalidos"];
        }
        $paso = (int) $pasoIn;
    }

    if (!ctype_digit($categoriaIn)) {
        return [null, "categoria_invalida"];
    }
    $categoriaId = (int) $categoriaIn;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM categorias WHERE id = :id AND activo = 1");
    $stmt->execute([":id" => $categoriaId]);
    if ((int) $stmt->fetchColumn() === 0) {
        return [null, "categoria_invalida"];
    }

    return [[
        "nombre" => $nombre,
        "descripcion" => $descripcion,
        "precio" => $precio,
        "duracion_min" => (int) $duracionIn,
        "categoria_id" => $categoriaId,
        "modo_reserva" => $modo,
        "precio_tipo" => $precioTipo,
        "paso_min" => $paso,
        "sena_nota" => $sena === "" ? null : $sena,
    ], null];
}

foreach (["id" => 10] as $campoTexto => $maxLargo) {
    if (isset($_POST[$campoTexto]) && (!is_string($_POST[$campoTexto]) || mb_strlen(trim($_POST[$campoTexto]), "UTF-8") > $maxLargo)) {
        header("Location: ../public/admin/servicios.php?error=datos_invalidos");
        exit;
    }
}

if ($accion === "crear") {

    [$d, $err] = servicio_validar_post($conn);
    if ($err !== null) {
        header("Location: ../public/admin/servicios.php?error=" . $err);
        exit;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO servicios
                (categoria_id, nombre, descripcion, precio, duracion_min, activo, modo_reserva, precio_tipo, paso_min, sena_nota)
                VALUES (:categoria_id, :nombre, :descripcion, :precio, :duracion_min, 1, :modo_reserva, :precio_tipo, :paso_min, :sena_nota)");
        $stmt->execute([
            ":categoria_id" => $d["categoria_id"],
            ":nombre" => $d["nombre"],
            ":descripcion" => $d["descripcion"],
            ":precio" => $d["precio"],
            ":duracion_min" => $d["duracion_min"],
            ":modo_reserva" => $d["modo_reserva"],
            ":precio_tipo" => $d["precio_tipo"],
            ":paso_min" => $d["paso_min"],
            ":sena_nota" => $d["sena_nota"],
        ]);

        header("Location: ../public/admin/servicios.php?success=creado");
        exit;

    } catch (PDOException $e) {
        header("Location: ../public/admin/servicios.php?error=db_error");
        exit;
    }
}

if ($accion === "editar") {

    $id = trim($_POST["id"] ?? "");
    if ($id === "" || !ctype_digit($id)) {
        header("Location: ../public/admin/servicios.php?error=datos_invalidos");
        exit;
    }

    [$d, $err] = servicio_validar_post($conn);
    if ($err !== null) {
        header("Location: ../public/admin/servicios.php?error=" . $err);
        exit;
    }

    try {
        $stmt = $conn->prepare("UPDATE servicios
                SET categoria_id = :categoria_id,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    precio = :precio,
                    duracion_min = :duracion_min,
                    modo_reserva = :modo_reserva,
                    precio_tipo = :precio_tipo,
                    paso_min = :paso_min,
                    sena_nota = :sena_nota
                WHERE id = :id");
        $stmt->execute([
            ":categoria_id" => $d["categoria_id"],
            ":nombre" => $d["nombre"],
            ":descripcion" => $d["descripcion"],
            ":precio" => $d["precio"],
            ":duracion_min" => $d["duracion_min"],
            ":modo_reserva" => $d["modo_reserva"],
            ":precio_tipo" => $d["precio_tipo"],
            ":paso_min" => $d["paso_min"],
            ":sena_nota" => $d["sena_nota"],
            ":id" => (int) $id,
        ]);

        header("Location: ../public/admin/servicios.php?success=editado");
        exit;

    } catch (PDOException $e) {
        header("Location: ../public/admin/servicios.php?error=db_error");
        exit;
    }
}

if ($accion === "desactivar") {

    $id = $_POST["id"] ?? "";

    if (empty($id) || !is_numeric($id)) {
        header("Location: ../public/admin/servicios.php?error=datos_invalidos");
        exit;
    }

    try {
        $sql = "UPDATE servicios
                SET activo = 0
                WHERE id = :id";

        $stmt = $conn->prepare($sql);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();

        header("Location: ../public/admin/servicios.php?success=desactivado");
        exit;

    } catch (PDOException $e) {
        header("Location: ../public/admin/servicios.php?error=db_error");
        exit;
    }
}

if ($accion === "reactivar") {

    $id = $_POST["id"] ?? "";

    if (empty($id) || !is_numeric($id)) {
        header("Location: ../public/admin/servicios.php?error=datos_invalidos");
        exit;
    }

    try {
        $sql = "UPDATE servicios
                SET activo = 1
                WHERE id = :id";

        $stmt = $conn->prepare($sql);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();

        header("Location: ../public/admin/servicios.php?success=reactivado");
        exit;

    } catch (PDOException $e) {
        header("Location: ../public/admin/servicios.php?error=db_error");
        exit;
    }
}

header("Location: ../public/admin/servicios.php");
exit;