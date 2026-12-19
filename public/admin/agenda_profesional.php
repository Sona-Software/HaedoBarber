<?php
require_once __DIR__ . '/../../config/security.php';

if (!isset($_SESSION["usuario_id"]) || ($_SESSION["usuario_rol"] ?? '') !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once '../../config/database.php';
require_once '../../config/agenda_helper.php';

$nombreAdmin = $_SESSION["usuario_nombre"];
$emailAdmin = $_SESSION["usuario_email"];

$idProf = turnos_id($_GET["id"] ?? "");
if ($idProf === null) {
    header("Location: barberos.php");
    exit;
}

$success = is_string($_GET["success"] ?? null) ? $_GET["success"] : "";
$error = is_string($_GET["error"] ?? null) ? $_GET["error"] : "";
$avisoTurnos = isset($_GET["aviso_turnos"]) && is_string($_GET["aviso_turnos"]) && ctype_digit($_GET["aviso_turnos"]) && strlen($_GET["aviso_turnos"]) <= 5
    ? (int) $_GET["aviso_turnos"] : 0;

$mensajesOk = [
    "servicios" => "Servicios guardados.",
    "horarios" => "Horarios guardados.",
    "horario_local" => "Ahora usa el horario del local.",
    "franco" => "Franco agregado.",
    "franco_eliminado" => "Franco eliminado.",
];
$mensajesError = [
    "datos_invalidos" => "Los datos enviados no son válidos.",
    "franja_invalida" => "Hay una franja con horas no válidas. El inicio tiene que ser anterior al fin.",
    "franja_incompleta" => "Completá inicio y fin en cada franja, o dejá las dos horas vacías.",
    "franjas_superpuestas" => "Hay franjas que se superponen en un mismo día.",
    "sin_franjas" => "No cargaste ninguna franja. Si querés usar el horario del local, usá el botón correspondiente.",
    "fechas_invalidas" => "Las fechas no son válidas. «Desde» no puede ser posterior a «hasta».",
    "motivo_largo" => "El motivo es demasiado largo (máximo 120 caracteres).",
    "db_error" => "No se pudo guardar. Probá de nuevo en unos minutos.",
];

$prof = null;
$errorDB = false;
try {
    $st = $conn->prepare("SELECT b.id, b.nombre, b.especialidad, s.nombre AS sede_nombre
                          FROM barberos b LEFT JOIN sedes s ON s.id = b.sede_id WHERE b.id = :id");
    $st->execute([':id' => $idProf]);
    $prof = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($prof) {
        $sv = $conn->query("SELECT sv.id, sv.nombre, c.nombre AS categoria
                            FROM servicios sv
                            LEFT JOIN categorias c ON c.id = sv.categoria_id
                            WHERE sv.activo = 1
                            ORDER BY c.orden ASC, c.nombre ASC, sv.nombre ASC");
        $serviciosActivos = $sv->fetchAll(PDO::FETCH_ASSOC);
        $serviciosDelProf = agenda_servicios_de($conn, $idProf);
        $franjasGuardadas = agenda_horarios_de($conn, $idProf);
        $francos = agenda_bloqueos_de($conn, $idProf);
    }
} catch (PDOException $e) {
    error_log('Turnero: error cargando agenda del profesional: ' . $e->getMessage());
    $errorDB = true;
}

if (!$prof && !$errorDB) {
    header("Location: barberos.php");
    exit;
}

$dias = [1 => "Lunes", 2 => "Martes", 3 => "Miércoles", 4 => "Jueves", 5 => "Viernes", 6 => "Sábado", 7 => "Domingo"];
$porDia = [];
foreach ($franjasGuardadas ?? [] as $f) {
    $porDia[$f["dia"]][] = $f;
}
$etProf = sitio_etiqueta('profesional');
$etLocal = sitio_etiqueta('local');
$etServ = sitio_etiqueta('servicio');
$urlAgenda = "../../controllers/AdminAgendaController.php";
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Servicios y horarios | Panel Admin</title>

  <link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png?v=2">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="../assets/css/style.css?v=4">
  <style>
    .agenda-bloque { margin-bottom: 2.5rem; }
    .agenda-dia { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,.08); }
    .agenda-dia-nombre { width: 110px; font-weight: 600; }
    .agenda-franja { display: flex; align-items: center; gap: 6px; }
    .agenda-franja input[type=time] { width: 130px; }
    .agenda-servicios { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px 20px; }
    .agenda-ayuda { color: var(--muted); font-size: 13px; }
  </style>
</head>

<body>

<main class="admin-layout">

  <aside class="admin-sidebar">
    <div>
      <div class="admin-brand">
        <img src="../assets/img/logo-turnero.svg?v=1" alt="<?= e(sitio_nombre()) ?>" class="brand-logo brand-logo-admin" width="800" height="298">
      </div>

      <nav class="admin-menu">
        <a href="panel_admin.php" class="admin-menu-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="turnos.php" class="admin-menu-link"><i class="bi bi-calendar-check"></i> Turnos</a>
        <a href="mensajes.php" class="admin-menu-link"><i class="bi bi-envelope"></i> Mensajes</a>
        <a href="servicios.php" class="admin-menu-link"><i class="bi bi-scissors"></i> <?= e($etServ) ?>s</a>
        <a href="categorias.php" class="admin-menu-link">
          <i class="bi bi-tags"></i>
          Categorías
        </a>

        <a href="solicitudes.php" class="admin-menu-link">
          <i class="bi bi-chat-dots"></i>
          Solicitudes
        </a>

        <a href="barberos.php" class="admin-menu-link active"><i class="bi bi-person-badge"></i> <?= e(sitio_etiqueta('profesionales')) ?></a>
        <a href="sedes.php" class="admin-menu-link"><i class="bi bi-geo-alt"></i> <?= e(sitio_etiqueta('locales')) ?></a>
        <a href="usuarios.php" class="admin-menu-link"><i class="bi bi-people"></i> Usuarios</a>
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
        <p class="section-eyebrow mb-1">Panel administrativo</p>
        <h1 class="admin-title">Servicios y horarios</h1>
      </div>

      <div class="admin-user-box">
        <div class="admin-user-avatar"><i class="bi bi-person-fill"></i></div>
        <div>
          <strong><?= e($nombreAdmin) ?></strong>
          <span><?= e($emailAdmin) ?></span>
        </div>
      </div>
    </header>

    <section class="admin-section-card">

      <?php if ($errorDB): ?>
        <div class="admin-empty-state">
          <i class="bi bi-exclamation-triangle"></i>
          <p>Error al cargar los datos.</p>
        </div>
      <?php else: ?>

      <div class="admin-section-header">
        <div>
          <h3><?= e($prof["nombre"]) ?></h3>
          <p>
            <?= e($etProf) ?><?= !empty($prof["sede_nombre"]) ? " · " . e($etLocal) . ": " . e($prof["sede_nombre"]) : "" ?>
          </p>
        </div>
        <a href="barberos.php" class="btn btn-outline-gold" style="margin-top:12px">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>

      <?php if (isset($mensajesOk[$success])): ?>
        <div class="alert mb-4" style="background:#0d2418;border:1px solid #2a6644;color:#7ecba1;border-radius:2px">
          <i class="bi bi-check2-circle me-2"></i><?= e($mensajesOk[$success]) ?>
        </div>
      <?php endif; ?>

      <?php if ($success === "franco" && $avisoTurnos > 0): ?>
        <div class="alert mb-4" style="background:#2a2208;border:1px solid #8a6d1a;color:#f0cf7a;border-radius:2px">
          <i class="bi bi-exclamation-triangle me-2"></i>
          Quedaron <?= (int) $avisoTurnos ?> turnos activos en esas fechas: revisalos en
          <a href="turnos.php" style="color:inherit;text-decoration:underline">Turnos</a>.
        </div>
      <?php endif; ?>

      <?php if (isset($mensajesError[$error])): ?>
        <div class="alert mb-4" style="background:#2a1111;border:1px solid #8b1a1a;color:#ff8b8b;border-radius:2px">
          <i class="bi bi-exclamation-triangle me-2"></i><?= e($mensajesError[$error]) ?>
        </div>
      <?php endif; ?>

      <!-- 1. Servicios -->
      <div class="agenda-bloque">
        <h4>Servicios que hace</h4>
        <p class="agenda-ayuda">Marcá los servicios que realiza este <?= e(mb_strtolower($etProf, 'UTF-8')) ?>. Solo se ofrecen para reservar los marcados.</p>

        <?php if (empty($serviciosActivos)): ?>
          <p class="agenda-ayuda">No hay servicios activos cargados.</p>
        <?php else: ?>
          <form action="<?= e($urlAgenda) ?>" method="POST"><?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_servicios">
            <input type="hidden" name="barbero_id" value="<?= (int) $idProf ?>">

            <div class="agenda-servicios mb-3">
              <?php foreach ($serviciosActivos as $s): ?>
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="servicios[]"
                         value="<?= (int) $s["id"] ?>" id="sv<?= (int) $s["id"] ?>"
                         <?= in_array((int) $s["id"], $serviciosDelProf, true) ? "checked" : "" ?>>
                  <label class="form-check-label" for="sv<?= (int) $s["id"] ?>">
                    <?= e($s["nombre"]) ?>
                    <?php if (!empty($s["categoria"])): ?><small class="agenda-ayuda">(<?= e($s["categoria"]) ?>)</small><?php endif; ?>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>

            <button type="submit" class="btn btn-gold">Guardar servicios</button>
          </form>
        <?php endif; ?>
      </div>

      <!-- 2. Horarios -->
      <div class="agenda-bloque">
        <h4>Horario semanal</h4>
        <p class="agenda-ayuda">
          <?php if (empty($franjasGuardadas)): ?>
            <strong>Hoy usa el horario del <?= e(mb_strtolower($etLocal, 'UTF-8')) ?>.</strong>
          <?php else: ?>
            <strong>Hoy tiene horario propio.</strong>
          <?php endif; ?>
          Sin franjas propias se usa el horario del <?= e(mb_strtolower($etLocal, 'UTF-8')) ?>. Si cargás franjas propias,
          los días en que no cargues ninguna franja no trabaja. Podés cargar hasta 3 franjas por día.
        </p>

        <form action="<?= e($urlAgenda) ?>" method="POST" class="mb-3"><?= csrf_field() ?>
          <input type="hidden" name="accion" value="guardar_horarios">
          <input type="hidden" name="barbero_id" value="<?= (int) $idProf ?>">

          <?php foreach ($dias as $n => $nombreDia): ?>
            <div class="agenda-dia">
              <span class="agenda-dia-nombre"><?= e($nombreDia) ?></span>
              <?php for ($k = 0; $k < 3; $k++):
                  $fr = $porDia[$n][$k] ?? null; ?>
                <span class="agenda-franja">
                  <input type="time" class="form-control form-control-sm" name="h[<?= $n ?>][<?= $k ?>][i]"
                         value="<?= e($fr["inicio"] ?? "") ?>" aria-label="<?= e($nombreDia) ?>, franja <?= $k + 1 ?>, inicio">
                  <span>a</span>
                  <input type="time" class="form-control form-control-sm" name="h[<?= $n ?>][<?= $k ?>][f]"
                         value="<?= e($fr["fin"] ?? "") ?>" aria-label="<?= e($nombreDia) ?>, franja <?= $k + 1 ?>, fin">
                </span>
              <?php endfor; ?>
            </div>
          <?php endforeach; ?>

          <button type="submit" class="btn btn-gold mt-3">Guardar horarios</button>
        </form>

        <?php if (!empty($franjasGuardadas)): ?>
          <form action="<?= e($urlAgenda) ?>" method="POST"
                onsubmit="return confirm('Se borran todas las franjas propias y pasa a usar el horario del local. ¿Seguir?');"><?= csrf_field() ?>
            <input type="hidden" name="accion" value="horario_local">
            <input type="hidden" name="barbero_id" value="<?= (int) $idProf ?>">
            <button type="submit" class="btn btn-outline-gold">Usar el horario del <?= e(mb_strtolower($etLocal, 'UTF-8')) ?></button>
          </form>
        <?php endif; ?>
      </div>

      <!-- 3. Francos -->
      <div class="agenda-bloque">
        <h4>Francos y ausencias</h4>
        <p class="agenda-ayuda">En las fechas indicadas (inclusive) no se pueden tomar turnos con este <?= e(mb_strtolower($etProf, 'UTF-8')) ?>. Los turnos ya reservados no se cancelan solos.</p>

        <form action="<?= e($urlAgenda) ?>" method="POST" class="row g-2 align-items-end mb-4"><?= csrf_field() ?>
          <input type="hidden" name="accion" value="agregar_franco">
          <input type="hidden" name="barbero_id" value="<?= (int) $idProf ?>">

          <div class="col-6 col-md-3">
            <label class="form-label" for="fr_desde">Desde</label>
            <input type="date" class="form-control" id="fr_desde" name="desde" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="fr_hasta">Hasta</label>
            <input type="date" class="form-control" id="fr_hasta" name="hasta" required>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="fr_motivo">Motivo (opcional)</label>
            <input type="text" class="form-control" id="fr_motivo" name="motivo" maxlength="120">
          </div>
          <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-gold w-100">Agregar</button>
          </div>
        </form>

        <?php if (empty($francos)): ?>
          <p class="agenda-ayuda">No hay francos cargados.</p>
        <?php else: ?>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr><th>Desde</th><th>Hasta</th><th>Motivo</th><th>Acciones</th></tr>
              </thead>
              <tbody>
                <?php foreach ($francos as $fc): ?>
                  <tr>
                    <td><?= e(date("d/m/Y", strtotime($fc["fecha_desde"]))) ?></td>
                    <td><?= e(date("d/m/Y", strtotime($fc["fecha_hasta"]))) ?></td>
                    <td><?= e($fc["motivo"] ?? "") ?></td>
                    <td>
                      <form action="<?= e($urlAgenda) ?>" method="POST"
                            onsubmit="return confirm('¿Eliminar este franco?');"><?= csrf_field() ?>
                        <input type="hidden" name="accion" value="eliminar_franco">
                        <input type="hidden" name="barbero_id" value="<?= (int) $idProf ?>">
                        <input type="hidden" name="bloqueo_id" value="<?= (int) $fc["id"] ?>">
                        <button type="submit" class="btn admin-btn-danger btn-sm">Eliminar</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <?php endif; ?>

    </section>
  </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/panel.js"></script>

</body>
</html>
