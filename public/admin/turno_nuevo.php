<?php
require_once __DIR__ . '/../../config/security.php';
requerir_agenda('../login.php');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/site.php';
require_once __DIR__ . '/../../config/agenda_helper.php';

$get = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$solicitudId = turnos_id($get('solicitud_id'));
$servicioId = turnos_id($get('servicio_id'));
$barberoId = turnos_id($get('barbero_id'));
$fecha = turnos_fecha_valida($get('fecha')) ? $get('fecha') : '';
$error = $get('error');

// Lo escrito antes de un error; si no, lo que trae la solicitud.
$corregir = $error !== '' || $get('corregir') === '1';
$previo = ($corregir && is_array($_SESSION['turno_manual'] ?? null)) ? $_SESSION['turno_manual'] : [];
$solicitud = null;
$servicios = $profesionales = $slots = [];
$servicio = null;
$errorDB = false;

try {
    if ($solicitudId !== null) {
        $s = $conn->prepare("SELECT servicio_id, nombre, telefono, mensaje, preferencia FROM solicitudes WHERE id = :id");
        $s->execute([':id' => $solicitudId]);
        $solicitud = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $servicioId ??= $solicitud ? (int) $solicitud['servicio_id'] : null;
    }
    $servicios = $conn->query("SELECT sv.id, sv.nombre, sv.duracion_min, c.nombre AS categoria
                               FROM servicios sv INNER JOIN categorias c ON c.id = sv.categoria_id AND c.activo = 1
                               WHERE sv.activo = 1 ORDER BY c.orden, c.nombre, sv.nombre")->fetchAll(PDO::FETCH_ASSOC);
    $servicio = $servicioId !== null ? agenda_servicio($conn, $servicioId) : null;
    if ($servicio !== null) {
        $p = $conn->prepare("SELECT b.id, b.nombre, s.nombre AS sede
                             FROM barberos b
                             INNER JOIN servicio_profesional sp ON sp.barbero_id = b.id AND sp.servicio_id = :sv
                             INNER JOIN sedes s ON s.id = b.sede_id AND s.activo = 1
                             WHERE b.activo = 1 ORDER BY b.nombre");
        $p->execute([':sv' => $servicioId]);
        $profesionales = $p->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map(fn($x) => (int) $x['id'], $profesionales);
        if (count($ids) === 1) {
            $barberoId = $ids[0];
        } elseif (!in_array($barberoId, $ids, true)) {
            $barberoId = null;
        }
        if ($barberoId !== null && $fecha !== '') {
            $slots = agenda_slots_manual($conn, $barberoId, $servicio, $fecha, time());
        }
    }
} catch (PDOException $e) {
    error_log('turno_nuevo: ' . $e->getMessage());
    $errorDB = true;
}

$mensajes = [
    'campos_vacios' => 'Completá nombre, teléfono y horario.',
    'datos_invalidos' => 'Revisá los datos: hay alguno que no es válido.',
    'telefono_invalido' => 'El teléfono tiene que tener entre 8 y 20 números.',
    'observaciones_largas' => 'Las observaciones son demasiado largas.',
    'fecha_pasada' => 'Ese horario ya pasó.',
    'anticipacion_maxima' => 'La fecha está demasiado lejos.',
    'dia_cerrado' => 'Ese día no trabaja.',
    'fuera_de_horario' => 'El turno no entra en el horario de trabajo.',
    'horario_invalido' => 'Ese horario no está en la grilla.',
    'horario_ocupado' => 'Ese horario ya está ocupado.',
    'servicio_no_disponible' => 'Ese servicio no está disponible.',
    'profesional_no_hace_servicio' => 'Ese profesional no hace ese servicio.',
    'solicitud_ya_agendada' => 'Esa solicitud ya tiene un turno.',
    'db_error' => 'No se pudo guardar. Probá de nuevo.',
];
$val = fn(string $k, $def = '') => $previo[$k] ?? $def;
$obsSolicitud = $solicitud ? mb_substr(trim(($solicitud['mensaje'] ?? '') . ($solicitud['preferencia'] ? "\nPreferencia: " . $solicitud['preferencia'] : '')), 0, TURNOS_OBS_MAX, 'UTF-8') : '';
$menuActivo = 'nuevo';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nuevo turno | <?= e(sitio_nombre()) ?></title>
  <link rel="icon" type="image/png" href="<?= e(tema_asset('img/favicon.png', '../')) ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="../assets/css/style.css?v=7">
  <style>
    .tn-horas{display:grid;grid-template-columns:repeat(auto-fill,minmax(84px,1fr));gap:8px}
    .tn-horas label{display:flex;align-items:center;justify-content:center;min-height:44px}
  </style>
  <?= tema_extras_css('../') ?>
</head>
<body>
<main class="admin-layout">
  <?php require __DIR__ . '/../partials/admin_sidebar.php'; ?>
  <section class="admin-main">
    <header class="admin-topbar">
      <div>
        <p class="section-eyebrow mb-1">Agenda</p>
        <h1 class="admin-title">Nuevo turno</h1>
      </div>
    </header>

    <section class="admin-section-card">
      <div class="admin-section-header">
        <div>
          <h3>Cargar un turno a mano</h3>
          <p>Para quien escribió por WhatsApp o Instagram. No necesita cuenta.</p>
        </div>
      </div>

      <?php if (isset($mensajes[$error])): ?>
        <div class="alert alert-danger mb-4"><?= e($mensajes[$error]) ?></div>
      <?php endif; ?>
      <?php if ($errorDB): ?>
        <div class="alert alert-danger mb-4">No se pudieron cargar los datos.</div>
      <?php endif; ?>

      <form method="GET" class="row g-3 mb-4">
        <?php if ($previo !== []): ?><input type="hidden" name="corregir" value="1"><?php endif; ?>
        <?php if ($solicitudId !== null): ?><input type="hidden" name="solicitud_id" value="<?= (int) $solicitudId ?>"><?php endif; ?>
        <div class="col-md-5">
          <label class="form-label" for="sv"><?= e(sitio_etiqueta('servicio')) ?></label>
          <select id="sv" name="servicio_id" class="form-select" required onchange="this.form.submit()">
            <option value="">Elegir…</option>
            <?php foreach ($servicios as $sv): ?>
              <option value="<?= (int) $sv['id'] ?>"<?= (int) $sv['id'] === $servicioId ? ' selected' : '' ?>><?= e($sv['categoria'] . ' — ' . $sv['nombre'] . ' (' . $sv['duracion_min'] . ' min)') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label" for="pr"><?= e(sitio_etiqueta('profesional')) ?></label>
          <select id="pr" name="barbero_id" class="form-select">
            <option value="">Elegir…</option>
            <?php foreach ($profesionales as $pr): ?>
              <option value="<?= (int) $pr['id'] ?>"<?= (int) $pr['id'] === $barberoId ? ' selected' : '' ?>><?= e($pr['nombre'] . ' — ' . $pr['sede']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label" for="fe">Fecha</label>
          <input id="fe" type="date" name="fecha" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= e($fecha) ?>">
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <button type="submit" class="btn btn-outline-gold w-100">Ver horarios</button>
        </div>
      </form>

      <?php if ($servicio !== null && $profesionales === []): ?>
        <div class="admin-empty-state"><i class="bi bi-person-x"></i><p>Nadie tiene asignado este servicio todavía.</p></div>
      <?php elseif ($servicio !== null && $barberoId !== null && $fecha !== ''): ?>
        <?php if ($slots === []): ?>
          <div class="admin-empty-state"><i class="bi bi-calendar-x"></i><p>No hay horarios libres ese día.</p></div>
        <?php else: ?>
          <form action="../../controllers/AdminTurnoController.php" method="POST" class="row g-3"><?= csrf_field() ?>
            <input type="hidden" name="accion" value="crear_manual">
            <input type="hidden" name="servicio_id" value="<?= (int) $servicioId ?>">
            <input type="hidden" name="barbero_id" value="<?= (int) $barberoId ?>">
            <input type="hidden" name="fecha" value="<?= e($fecha) ?>">
            <input type="hidden" name="solicitud_id" value="<?= $solicitudId !== null ? (int) $solicitudId : '' ?>">

            <div class="col-12">
              <span class="form-label d-block">Horario</span>
              <div class="tn-horas">
                <?php foreach ($slots as $h): ?>
                  <input type="radio" class="btn-check" name="hora" id="h<?= e(str_replace(':', '', $h)) ?>" value="<?= e($h) ?>" required<?= $val('hora') === $h ? ' checked' : '' ?>>
                  <label class="btn btn-outline-gold" for="h<?= e(str_replace(':', '', $h)) ?>"><?= e($h) ?></label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="cn">Nombre del cliente</label>
              <input id="cn" type="text" name="cliente_nombre" class="form-control" required minlength="2" maxlength="80" value="<?= e($val('cliente_nombre', $solicitud['nombre'] ?? '')) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="ct">Teléfono (WhatsApp)</label>
              <input id="ct" type="tel" name="cliente_telefono" class="form-control" required maxlength="30" value="<?= e($val('cliente_telefono', $solicitud['telefono'] ?? '')) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="se">Seña</label>
              <select id="se" name="sena_estado" class="form-select">
                <?php foreach (['no_aplica' => 'No aplica', 'pendiente' => 'Pendiente', 'recibida' => 'Recibida'] as $clave => $txt): ?>
                  <option value="<?= $clave ?>"<?= $val('sena_estado', 'no_aplica') === $clave ? ' selected' : '' ?>><?= $txt ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="sm">Monto de la seña (opcional)</label>
              <input id="sm" type="text" inputmode="decimal" name="sena_monto" class="form-control" value="<?= e($val('sena_monto')) ?>">
            </div>
            <div class="col-12">
              <label class="form-label" for="ob">Observaciones</label>
              <textarea id="ob" name="observaciones" class="form-control" rows="3" maxlength="<?= (int) TURNOS_OBS_MAX ?>"><?= e($val('observaciones', $obsSolicitud)) ?></textarea>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-gold">Guardar turno</button>
            </div>
          </form>
        <?php endif; ?>
      <?php else: ?>
        <p>Elegí el <?= e(mb_strtolower(sitio_etiqueta('servicio'), 'UTF-8')) ?>, quién lo hace y la fecha para ver los horarios libres.</p>
      <?php endif; ?>
    </section>
  </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/panel.js"></script>
<?= tema_extras_js('../') ?>
</body>
</html>
