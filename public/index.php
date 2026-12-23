<?php
require_once '../config/session_check.php';
require_once '../config/site.php';
try {
    $sqlServicios = "SELECT *
                     FROM servicios
                     WHERE activo = 1
                     ORDER BY id ASC";

    $stmtServicios = $conn->prepare($sqlServicios);
    $stmtServicios->execute();

    $servicios = $stmtServicios->fetchAll(PDO::FETCH_ASSOC);

    $sqlSedes = "SELECT *
                 FROM sedes
                 WHERE activo = 1
                 ORDER BY id ASC";

    $stmtSedes = $conn->prepare($sqlSedes);
    $stmtSedes->execute();

    $sedes = $stmtSedes->fetchAll(PDO::FETCH_ASSOC);

    $stmtEquipo = $conn->prepare("SELECT b.id, b.nombre, b.especialidad, b.foto
                                  FROM barberos b
                                  INNER JOIN sedes s ON s.id = b.sede_id AND s.activo = 1
                                  WHERE b.activo = 1
                                  ORDER BY b.nombre ASC
                                  LIMIT 8");
    $stmtEquipo->execute();
    $equipo = $stmtEquipo->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $servicios = [];
    $sedes = [];
    $equipo = [];
}

function rutaPublicaFoto(string $foto): string {
    if (str_starts_with($foto, 'img/')) return 'assets/' . substr($foto, 4);
    if (str_starts_with($foto, 'assets/')) return $foto;
    return '../' . ltrim($foto, '/');
}

$logueado = isset($_SESSION["usuario_id"]);
$esAdmin = $logueado && ($_SESSION["usuario_rol"] ?? "") === "admin";
$urlReservar = $logueado ? 'user/reservar_turno.php' : 'login.php';
$direccion = sitio_direccion();
$horario = sitio_horario();
$whatsapp = sitio_whatsapp_url();
$mapa = sitio_mapa_url();

// El HTML está en temas/base/vistas/inicio.php; el tema del cliente puede reemplazarlo.
require tema_vista('inicio');
