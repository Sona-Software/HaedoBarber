<?php
require_once '../config/session_check.php';
require_once '../config/site.php';
require_once '../config/turnos_helper.php';

$sedeId = $_GET["id"] ?? "";

if (!is_string($sedeId) || !ctype_digit($sedeId) || strlen($sedeId) > 10) {
    header("Location: index.php");
    exit;
}

$sede = null;
$sedes = [];
$barberos = [];
$galeriaSede = [];
$galeriasJS = [];

function rutaPublicaFoto(string $foto): string {
    if (str_starts_with($foto, 'img/')) return 'assets/' . substr($foto, 4);
    if (str_starts_with($foto, 'assets/')) return $foto;
    return '../' . ltrim($foto, '/');
}

$linkReserva = isset($_SESSION["usuario_id"]) ? "user/reservar_turno.php" : "login.php";

try {
    $sqlSedes = "SELECT *
                 FROM sedes
                 WHERE activo = 1
                 ORDER BY id ASC";

    $stmtSedes = $conn->prepare($sqlSedes);
    $stmtSedes->execute();
    $sedes = $stmtSedes->fetchAll(PDO::FETCH_ASSOC);

    $sqlSede = "SELECT *
                FROM sedes
                WHERE id = :id
                AND activo = 1
                LIMIT 1";

    $stmtSede = $conn->prepare($sqlSede);
    $stmtSede->bindParam(":id", $sedeId);
    $stmtSede->execute();
    $sede = $stmtSede->fetch(PDO::FETCH_ASSOC);

    if (!$sede) {
        header("Location: index.php");
        exit;
    }

    $sqlGaleriaSede = "SELECT *
                       FROM sede_galeria
                       WHERE sede_id = :sede_id
                       AND activo = 1
                       ORDER BY id ASC";

    $stmtGaleriaSede = $conn->prepare($sqlGaleriaSede);
    $stmtGaleriaSede->bindParam(":sede_id", $sedeId);
    $stmtGaleriaSede->execute();
    $galeriaSede = $stmtGaleriaSede->fetchAll(PDO::FETCH_ASSOC);

    $galeriasJS["sede_" . $sedeId] = [];

    foreach ($galeriaSede as $foto) {
        $galeriasJS["sede_" . $sedeId][] = rutaPublicaFoto($foto["foto"]);
    }

    $sqlBarberos = "SELECT *
                    FROM barberos
                    WHERE sede_id = :sede_id
                    AND activo = 1
                    ORDER BY nombre ASC";

    $stmtBarberos = $conn->prepare($sqlBarberos);
    $stmtBarberos->bindParam(":sede_id", $sedeId);
    $stmtBarberos->execute();
    $barberos = $stmtBarberos->fetchAll(PDO::FETCH_ASSOC);

    foreach ($barberos as $index => $barbero) {
        $sqlFotos = "SELECT *
                     FROM barbero_fotos
                     WHERE barbero_id = :barbero_id
                     AND activo = 1
                     ORDER BY id ASC";

        $stmtFotos = $conn->prepare($sqlFotos);
        $stmtFotos->bindParam(":barbero_id", $barbero["id"]);
        $stmtFotos->execute();

        $fotos = $stmtFotos->fetchAll(PDO::FETCH_ASSOC);
        $barberos[$index]["fotos"] = $fotos;

        $galeriaBarbero = "barbero_" . $barbero["id"];
        $galeriasJS[$galeriaBarbero] = [];

        foreach ($fotos as $foto) {
            $galeriasJS[$galeriaBarbero][] = rutaPublicaFoto($foto["foto"]);
        }
    }

} catch (PDOException $e) {
    header("Location: index.php");
    exit;
}

// El HTML está en temas/base/vistas/sede.php; el tema del cliente puede reemplazarlo.
require tema_vista('sede');
