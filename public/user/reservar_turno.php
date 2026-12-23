<?php
require_once __DIR__ . '/../../config/security.php';

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

require_once '../../config/database.php';
require_once '../../config/turnos_helper.php';
require_once '../../config/agenda_helper.php';

$usuarioId = $_SESSION["usuario_id"];
$nombreUsuario = $_SESSION["usuario_nombre"] ?? "Usuario";
$emailUsuario = $_SESSION["usuario_email"] ?? "";

// Los IDs se normalizan a enteros positivos (cualquier otro valor se descarta).
$categoriaSel = turnos_id((string) ($_GET["categoria_id"] ?? ""));
$servicioSel = turnos_id((string) ($_GET["servicio_id"] ?? ""));
$sedeSel = turnos_id((string) ($_GET["sede_id"] ?? ""));
$barberoRaw = (string) ($_GET["barbero_id"] ?? "");
$cualquiera = ($barberoRaw === "0");
$barberoSel = $cualquiera ? 0 : turnos_id($barberoRaw);
$fechaSel = (string) ($_GET["fecha"] ?? "");
if (!turnos_fecha_valida($fechaSel)) {
    $fechaSel = "";
}

$ahora = time();
$errorDB = false;
$restriccionUsuario = null;
$categorias = [];
$servicios = [];
$servicio = null;
$sedes = [];
$sede = null;
$profesionales = [];
$profSel = null;
$horarios = [];
$errorDia = null;

/** Precio legible según precio_tipo. */
function reserva_precio_texto(array $sv): string
{
    $tipo = (string) ($sv["precio_tipo"] ?? "fijo");
    if ($tipo === "consultar") {
        return "Consultar";
    }
    $monto = "$ " . number_format((float) $sv["precio"], 0, ",", ".");
    return $tipo === "desde" ? "Desde " . $monto : $monto;
}

/** URL de la página con la selección dada (solo claves no vacías, en orden de pasos). */
function reserva_url(array $sel): string
{
    $q = [];
    foreach (["categoria_id", "servicio_id", "sede_id", "barbero_id", "fecha"] as $k) {
        if (isset($sel[$k]) && $sel[$k] !== "" && $sel[$k] !== null) {
            $q[$k] = $sel[$k];
        }
    }
    return "reservar_turno.php" . ($q ? "?" . http_build_query($q) : "");
}

try {
    // Categorías activas con al menos un servicio activo atendido por un profesional activo de una sede activa.
    $reservable = "EXISTS (SELECT 1 FROM servicio_profesional sp
                           INNER JOIN barberos b ON b.id = sp.barbero_id AND b.activo = 1
                           INNER JOIN sedes s ON s.id = b.sede_id AND s.activo = 1
                           WHERE sp.servicio_id = sv.id)";
    $conReservables = [];
    $stmtCat = $conn->query("SELECT DISTINCT sv.categoria_id FROM servicios sv WHERE sv.activo = 1 AND " . $reservable);
    foreach ($stmtCat->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $conReservables[(int) $cid] = true;
    }
    foreach (categorias_listar($conn, true) as $cat) {
        if (isset($conReservables[(int) $cat["id"]])) {
            $categorias[] = $cat;
        }
    }

    // Si llega un servicio sin categoría, se deduce.
    if ($servicioSel !== null && $categoriaSel === null) {
        $tmp = agenda_servicio($conn, $servicioSel);
        if ($tmp !== null) {
            $categoriaSel = (int) $tmp["categoria_id"];
        }
    }
    $categoriaOk = false;
    foreach ($categorias as $cat) {
        if ((int) $cat["id"] === $categoriaSel) {
            $categoriaOk = true;
        }
    }
    if (!$categoriaOk) {
        $categoriaSel = null;
    }

    if ($categoriaSel !== null) {
        $stmtSv = $conn->prepare("SELECT sv.id, sv.nombre, sv.precio, sv.precio_tipo, sv.duracion_min, sv.modo_reserva, sv.paso_min
                                  FROM servicios sv
                                  WHERE sv.activo = 1 AND sv.categoria_id = :c AND " . $reservable . "
                                  ORDER BY sv.nombre ASC");
        $stmtSv->execute([":c" => $categoriaSel]);
        $servicios = $stmtSv->fetchAll(PDO::FETCH_ASSOC);
        foreach ($servicios as $sv) {
            if ($servicioSel !== null && (int) $sv["id"] === $servicioSel) {
                $servicio = $sv;
            }
        }
    }
    if ($servicio === null) {
        $servicioSel = null;
    }

    if ($servicio !== null && $servicio["modo_reserva"] === "directa") {
        $stmtSedes = $conn->prepare("SELECT DISTINCT s.id, s.nombre, s.direccion
                                     FROM sedes s
                                     INNER JOIN barberos b ON b.sede_id = s.id AND b.activo = 1
                                     INNER JOIN servicio_profesional sp ON sp.barbero_id = b.id AND sp.servicio_id = :sv
                                     WHERE s.activo = 1
                                     ORDER BY s.nombre ASC");
        $stmtSedes->execute([":sv" => $servicioSel]);
        $sedes = $stmtSedes->fetchAll(PDO::FETCH_ASSOC);
        $sedeAuto = count($sedes) === 1;
        foreach ($sedes as $s) {
            if ($sedeAuto || ($sedeSel !== null && (int) $s["id"] === $sedeSel)) {
                $sede = $s;
            }
        }
        $sedeSel = $sede !== null ? (int) $sede["id"] : null;
    }

    if ($sede !== null) {
        $profesionales = agenda_profesionales_servicio($conn, (int) $servicioSel, (int) $sedeSel);
        if (!$cualquiera) {
            foreach ($profesionales as $p) {
                if ($barberoSel !== null && (int) $p["id"] === $barberoSel) {
                    $profSel = $p;
                }
            }
            if ($profSel === null) {
                $barberoSel = null;
            }
        }
        if ($cualquiera && !$profesionales) {
            $cualquiera = false;
            $barberoSel = null;
        }
    }

    $profesionElegido = $sede !== null && ($cualquiera || $profSel !== null);

    if ($profesionElegido && $fechaSel !== "") {
        // Solo valida pasado / máximo; los cierres dependen de cada profesional (agenda_slots).
        $errorDia = turnos_validar_dia($fechaSel, $ahora, [["00:00", "23:59"]]);
        if ($errorDia === null) {
            if ($cualquiera) {
                $horarios = agenda_slots_cualquiera($conn, array_map(fn($p) => (int) $p["id"], $profesionales), $servicio, $fechaSel, $ahora);
            } else {
                $horarios = agenda_slots($conn, (int) $barberoSel, $servicio, $fechaSel, $ahora);
            }
        }
    }

    $restriccionUsuario = turnos_restriccion_usuario($conn, (int) $usuarioId);

} catch (PDOException $e) {
    error_log("Turnero: error en reservar_turno: " . $e->getMessage());
    $errorDB = true;
}

$lblProf = sitio_etiqueta("profesional");
$lblLocal = sitio_etiqueta("local");
$lblServ = sitio_etiqueta("servicio");
$waUrl = sitio_whatsapp_url();
$contactoHref = $waUrl !== "" ? $waUrl : "../contacto.php";
$contactoTxt = $waUrl !== "" ? "Escribinos por WhatsApp" : "Ir a contacto";
$selBase = [
    "categoria_id" => $categoriaSel,
    "servicio_id" => $servicioSel,
    "sede_id" => $sedeSel,
    "barbero_id" => $cualquiera ? "0" : $barberoSel,
    "fecha" => $fechaSel,
];
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reservar turno | <?= e(sitio_nombre()) ?></title>

    <link rel="icon" type="image/png" href="<?= e(tema_asset('img/favicon.png', '../')) ?>">
  <link rel="apple-touch-icon" href="<?= e(tema_asset('img/apple-touch-icon.png', '../')) ?>">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

    <link rel="stylesheet"
          href="../assets/css/style.css">
  <?= tema_extras_css('../') ?>
</head>

<body>

<main class="admin-layout">

    <aside class="admin-sidebar">
        <div>
            <div class="admin-brand">
                <img src="<?= e(tema_asset('img/logo.svg', '../')) ?>" alt="<?= e(sitio_nombre()) ?>" class="brand-logo brand-logo-admin" width="800" height="298">
            </div>

            <nav class="admin-menu">
                <a href="../index.php" class="admin-menu-link">
                    <i class="bi bi-house"></i>
                    Inicio
                </a>

                <a href="panel_usuario.php" class="admin-menu-link">
                    <i class="bi bi-person-circle"></i>
                    Mi cuenta
                </a>

                <a href="reservar_turno.php" class="admin-menu-link active">
                    <i class="bi bi-calendar-plus"></i>
                    Reservar turno
                </a>

                <a href="../contacto.php" class="admin-menu-link">
                    <i class="bi bi-envelope"></i>
                    Contacto
                </a>
            </nav>
        </div>

        <form action="../../controllers/AuthController.php" method="POST" style="display:contents"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button type="submit" class="admin-logout">
            <i class="bi bi-box-arrow-left"></i>
            Cerrar sesión
        </button></form>
    </aside>

    <section class="admin-main">

        <header class="admin-topbar">
            <div>
                <p class="section-eyebrow mb-1">Área de cliente</p>
                <h1 class="admin-title">Reservar turno</h1>
            </div>

            <div class="admin-user-box">
                <div class="admin-user-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

                <div>
                    <strong><?php echo htmlspecialchars($nombreUsuario); ?></strong>
                    <span><?php echo htmlspecialchars($emailUsuario); ?></span>
                </div>
            </div>
        </header>

        <section class="admin-section-card mb-4">

            <div class="admin-section-header">
                <div>
                    <h3>Elegí tu turno</h3>
                    <p>Seguí los pasos: categoría, <?= e(strtolower($lblServ)) ?>, <?= e(strtolower($lblProf)) ?>, día y horario.</p>
                </div>
            </div>

            <?php if ($errorDB): ?>

                <div class="admin-empty-state">
                    <i class="bi bi-exclamation-triangle"></i>
                    <p>Error al cargar la reserva.</p>
                </div>

            <?php else: ?>

                <?php
                // Solo se muestran mensajes de una lista conocida (nunca texto arbitrario de la URL).
                $mensajeError = turnos_mensaje_error((string) ($_GET["error"] ?? ""));
                ?>

                <?php if ($mensajeError !== null): ?>
                    <div class="alert mb-4"
                        style="background:#2a1111;border:1px solid #8b1a1a;color:#f0ede8;border-radius:2px">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <?= e($mensajeError) ?>
                    </div>
                <?php endif; ?>

                <?php if ($restriccionUsuario !== null && $mensajeError === null): ?>
                    <div class="alert mb-4"
                        style="background:#2a1f0d;border:1px solid #8b6a1a;color:#f0ede8;border-radius:2px">
                        <i class="bi bi-info-circle-fill me-2"></i>
                        <?= e(turnos_mensaje_error($restriccionUsuario) ?? "") ?>
                    </div>
                <?php endif; ?>

                <p class="mb-4" style="color:var(--muted);font-size:13px">
                    <i class="bi bi-info-circle me-1"></i>
                    Podés reservar <?= (int) TURNOS_MAX_SEMANA ?> turnos por semana (de lunes a domingo) y quedan confirmados al instante.
                    Si reservás más, el turno queda pendiente de confirmación manual.
                </p>

                <?php if (empty($categorias)): ?>

                    <div class="admin-empty-state">
                        <i class="bi bi-calendar-x"></i>
                        <p>Por el momento no hay turnos para reservar online. Consultanos directamente.</p>
                        <a href="<?= e($contactoHref) ?>" class="btn btn-gold hb-reserva-btn"><?= e($contactoTxt) ?></a>
                    </div>

                <?php else: ?>

                    <!-- Paso 1: categoría -->
                    <div class="hb-reserva-paso">
                        <h4 class="hb-reserva-titulo"><span class="hb-reserva-num">1</span> Categoría</h4>
                        <div class="hb-reserva-opciones">
                            <?php foreach ($categorias as $cat): ?>
                                <a class="hb-reserva-opcion<?= (int) $cat["id"] === $categoriaSel ? " activa" : "" ?>"
                                   href="<?= e(reserva_url(["categoria_id" => (int) $cat["id"]])) ?>">
                                    <strong><?= e($cat["nombre"]) ?></strong>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Paso 2: servicio -->
                    <?php if ($categoriaSel !== null): ?>
                        <div class="hb-reserva-paso">
                            <h4 class="hb-reserva-titulo"><span class="hb-reserva-num">2</span> <?= e($lblServ) ?></h4>
                            <div class="hb-reserva-opciones">
                                <?php foreach ($servicios as $sv): ?>
                                    <a class="hb-reserva-opcion<?= (int) $sv["id"] === $servicioSel ? " activa" : "" ?>"
                                       href="<?= e(reserva_url(["categoria_id" => $categoriaSel, "servicio_id" => (int) $sv["id"]])) ?>">
                                        <strong><?= e($sv["nombre"]) ?></strong>
                                        <span><?= e(reserva_precio_texto($sv)) ?> &middot; <?= (int) $sv["duracion_min"] ?> min</span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($servicio !== null && $servicio["modo_reserva"] === "solicitud"): ?>

                        <div class="hb-reserva-paso">
                            <div class="admin-empty-state">
                                <i class="bi bi-chat-dots"></i>
                                <p>Este <?= e(strtolower($lblServ)) ?> se coordina con una solicitud: nos dejás tus datos y te contactamos para acordar día y horario.</p>
                                <a href="../solicitud.php?servicio_id=<?= (int) $servicio["id"] ?>" class="btn btn-gold hb-reserva-btn">
                                    Solicitar <?= e($servicio["nombre"]) ?>
                                </a>
                            </div>
                        </div>

                    <?php elseif ($servicio !== null): ?>

                        <!-- Paso 3: sede (solo si hay más de una) -->
                        <?php if (count($sedes) > 1): ?>
                            <div class="hb-reserva-paso">
                                <h4 class="hb-reserva-titulo"><span class="hb-reserva-num">3</span> <?= e($lblLocal) ?></h4>
                                <div class="hb-reserva-opciones">
                                    <?php foreach ($sedes as $s): ?>
                                        <a class="hb-reserva-opcion<?= (int) $s["id"] === $sedeSel ? " activa" : "" ?>"
                                           href="<?= e(reserva_url(["categoria_id" => $categoriaSel, "servicio_id" => $servicioSel, "sede_id" => (int) $s["id"]])) ?>">
                                            <strong><?= e($s["nombre"]) ?></strong>
                                            <?php if (!empty($s["direccion"])): ?><span><?= e($s["direccion"]) ?></span><?php endif; ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php elseif (empty($sedes)): ?>
                            <div class="admin-empty-state">
                                <i class="bi bi-calendar-x"></i>
                                <p>Este <?= e(strtolower($lblServ)) ?> no está disponible por ahora.</p>
                                <a href="<?= e($contactoHref) ?>" class="btn btn-gold hb-reserva-btn"><?= e($contactoTxt) ?></a>
                            </div>
                        <?php endif; ?>

                        <!-- Paso 4: profesional -->
                        <?php if ($sede !== null): ?>
                            <div class="hb-reserva-paso">
                                <h4 class="hb-reserva-titulo"><span class="hb-reserva-num"><?= count($sedes) > 1 ? 4 : 3 ?></span> <?= e($lblProf) ?></h4>
                                <div class="hb-reserva-opciones">
                                    <a class="hb-reserva-opcion<?= $cualquiera ? " activa" : "" ?>"
                                       href="<?= e(reserva_url(["categoria_id" => $categoriaSel, "servicio_id" => $servicioSel, "sede_id" => $sedeSel, "barbero_id" => "0", "fecha" => $fechaSel])) ?>">
                                        <strong>Cualquiera disponible</strong>
                                        <span>Te asignamos quien esté libre</span>
                                    </a>
                                    <?php foreach ($profesionales as $p): ?>
                                        <a class="hb-reserva-opcion<?= (!$cualquiera && (int) $p["id"] === $barberoSel) ? " activa" : "" ?>"
                                           href="<?= e(reserva_url(["categoria_id" => $categoriaSel, "servicio_id" => $servicioSel, "sede_id" => $sedeSel, "barbero_id" => (int) $p["id"], "fecha" => $fechaSel])) ?>">
                                            <strong><?= e($p["nombre"]) ?></strong>
                                            <?php if (!empty($p["especialidad"])): ?><span><?= e($p["especialidad"]) ?></span><?php endif; ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Paso 5: día -->
                        <?php if ($profesionElegido): ?>
                            <div class="hb-reserva-paso">
                                <h4 class="hb-reserva-titulo"><span class="hb-reserva-num"><?= count($sedes) > 1 ? 5 : 4 ?></span> Día</h4>
                                <form method="GET" class="hb-reserva-fecha">
                                    <input type="hidden" name="categoria_id" value="<?= (int) $categoriaSel ?>">
                                    <input type="hidden" name="servicio_id" value="<?= (int) $servicioSel ?>">
                                    <input type="hidden" name="sede_id" value="<?= (int) $sedeSel ?>">
                                    <input type="hidden" name="barbero_id" value="<?= $cualquiera ? "0" : (int) $barberoSel ?>">
                                    <input type="date"
                                           name="fecha"
                                           class="form-control"
                                           aria-label="Día del turno"
                                           min="<?= e(date("Y-m-d", $ahora)) ?>"
                                           max="<?= e(date("Y-m-d", $ahora + TURNOS_ANTICIPACION_MAX_DIAS * 86400)) ?>"
                                           value="<?= e($fechaSel) ?>"
                                           required>
                                    <button type="submit" class="btn btn-gold hb-reserva-btn">Ver horarios</button>
                                </form>
                            </div>
                        <?php endif; ?>

                        <!-- Paso 6: hora -->
                        <?php if ($profesionElegido && $fechaSel !== ""): ?>
                            <div class="hb-reserva-paso">
                                <h4 class="hb-reserva-titulo"><span class="hb-reserva-num"><?= count($sedes) > 1 ? 6 : 5 ?></span> Horario</h4>

                                <?php if ($restriccionUsuario !== null): ?>

                                    <div class="admin-empty-state">
                                        <i class="bi bi-hourglass-split"></i>
                                        <p><?= e(turnos_mensaje_error($restriccionUsuario) ?? "") ?></p>
                                    </div>

                                <?php elseif ($errorDia !== null): ?>

                                    <div class="admin-empty-state">
                                        <i class="bi bi-calendar-x"></i>
                                        <p><?= e(turnos_mensaje_error($errorDia) ?? "La fecha elegida no es válida.") ?></p>
                                    </div>

                                <?php elseif (empty($horarios)): ?>

                                    <div class="admin-empty-state">
                                        <i class="bi bi-calendar-x"></i>
                                        <p>No hay horarios disponibles para esa fecha. Probá con otro día<?= $cualquiera ? "" : " u otro/a " . e(strtolower($lblProf)) ?>.</p>
                                    </div>

                                <?php else: ?>

                                    <form action="../../controllers/TurnoController.php" method="POST"><?= csrf_field() ?>

                                        <input type="hidden" name="accion" value="crear">
                                        <input type="hidden" name="categoria_id" value="<?= (int) $categoriaSel ?>">
                                        <input type="hidden" name="servicio_id" value="<?= (int) $servicioSel ?>">
                                        <input type="hidden" name="sede_id" value="<?= (int) $sedeSel ?>">
                                        <input type="hidden" name="barbero_id" value="<?= $cualquiera ? "0" : (int) $barberoSel ?>">
                                        <input type="hidden" name="fecha" value="<?= e($fechaSel) ?>">

                                        <div class="hb-reserva-horas mb-4">
                                            <?php foreach ($horarios as $hora): ?>
                                                <div>
                                                    <input type="radio"
                                                           class="btn-check"
                                                           name="hora"
                                                           id="hora<?= e(str_replace(":", "", $hora)) ?>"
                                                           value="<?= e($hora) ?>"
                                                           required>
                                                    <label class="btn btn-outline-gold w-100 hb-reserva-btn"
                                                           for="hora<?= e(str_replace(":", "", $hora)) ?>">
                                                        <?= e($hora) ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="mb-4">
                                            <label class="form-label" for="observaciones">Observaciones</label>
                                            <textarea name="observaciones"
                                                      id="observaciones"
                                                      class="form-control"
                                                      maxlength="<?= (int) TURNOS_OBS_MAX ?>"
                                                      rows="3"
                                                      placeholder="Ej: prefiero tal estilo, llegaré 5 minutos antes, etc."></textarea>
                                        </div>

                                        <button type="submit" class="btn btn-gold hb-reserva-btn">
                                            Reservar turno
                                        </button>

                                    </form>

                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                    <?php endif; ?>

                    <?php if ($categoriaSel !== null || $servicioSel !== null): ?>
                        <a href="reservar_turno.php" class="btn btn-outline-gold hb-reserva-btn mt-2">Empezar de nuevo</a>
                    <?php endif; ?>

                <?php endif; ?>

            <?php endif; ?>

        </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/panel.js"></script>

<?= tema_extras_js('../') ?>
</body>
</html>
