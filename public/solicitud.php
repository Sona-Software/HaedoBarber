<?php
require_once '../config/session_check.php';
require_once '../config/site.php';
require_once '../config/turnos_helper.php';
require_once '../config/agenda_helper.php';

function solicitudMensajeError(string $codigo): string {
    $mensajes = [
        'campos_vacios'       => 'Completá tu nombre y tu teléfono para que podamos contactarte.',
        'datos_invalidos'     => 'Revisá los datos: el nombre debe tener entre 2 y 80 caracteres.',
        'telefono_invalido'   => 'El teléfono no parece válido. Usá solo números, por ejemplo 11 1234 5678.',
        'mensaje_largo'       => 'Tu mensaje es muy largo. Resumilo a 1000 caracteres o menos.',
        'demasiados_intentos' => 'Enviaste varias solicitudes seguidas. Probá de nuevo en un rato.',
        'db_error'            => 'No pudimos guardar tu solicitud. Probá de nuevo en unos minutos.',
    ];
    return $mensajes[$codigo] ?? '';
}

$servicioId = turnos_id((string) ($_GET['servicio_id'] ?? ''));
$servicio = null;
try {
    if ($servicioId !== null) {
        $servicio = agenda_servicio($conn, $servicioId);
    }
} catch (PDOException $e) {
    $servicio = null;
}

// Un servicio que se reserva con turno directo no usa este formulario.
if ($servicio !== null && $servicio['modo_reserva'] !== 'solicitud') {
    header('Location: user/reservar_turno.php');
    exit;
}

$ok = ($_GET['ok'] ?? '') === '1';
$errorTexto = solicitudMensajeError(is_string($_GET['error'] ?? null) ? $_GET['error'] : '');

$logueado = isset($_SESSION['usuario_id']);
$urlReservar = $logueado ? 'user/reservar_turno.php' : 'login.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="format-detection" content="telephone=no">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pedí tu turno | <?= e(sitio_nombre()) ?></title>

  <link rel="icon" type="image/png" href="assets/img/favicon.png?v=2">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png?v=2">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/portada.css?v=3">
</head>
<body class="tn">

  <header class="tn-header">
    <div class="tn-wrap tn-nav">
      <a class="tn-brand" href="index.php" aria-label="<?= e(sitio_nombre()) ?>, inicio">
        <img src="assets/img/logo-turnero.svg?v=1" alt="<?= e(sitio_nombre()) ?>" width="800" height="298">
      </a>
      <nav class="tn-menu" aria-label="Principal">
        <a href="index.php#servicios">Servicios</a>
        <a href="contacto.php">Contacto</a>
      </nav>
    </div>
  </header>

  <main>
    <section class="tn-section">
      <div class="tn-wrap tn-sol">

        <?php if ($ok): ?>
          <div class="tn-sol-ok" role="status">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <h1>¡Listo!</h1>
            <p>Recibimos tu solicitud; te contactamos por WhatsApp.</p>
            <a class="tn-btn line" href="index.php">Volver al inicio</a>
          </div>

        <?php elseif ($servicio === null): ?>
          <div class="tn-sol-ok">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <h1>No encontramos ese servicio</h1>
            <p>Puede que ya no esté disponible. Mirá los servicios actuales.</p>
            <a class="tn-btn" href="index.php#servicios">Ver servicios</a>
          </div>

        <?php else: ?>
          <div class="tn-head">
            <p class="tn-eyebrow">Solicitud</p>
            <h1 class="tn-sol-titulo"><?= e($servicio['nombre']) ?></h1>
            <p>Contanos qué tenés en mente y te escribimos por WhatsApp para coordinar el día y la hora.</p>
          </div>

          <?php if ($errorTexto !== ''): ?>
            <div class="tn-sol-error" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?= e($errorTexto) ?></div>
          <?php endif; ?>

          <form class="tn-form" action="../controllers/SolicitudController.php" method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="servicio_id" value="<?= (int) $servicio['id'] ?>">

            <div class="tn-hp" aria-hidden="true">
              <label>No completar este campo <input type="text" name="web" tabindex="-1" autocomplete="off"></label>
            </div>

            <div class="tn-campo">
              <label for="sol-nombre">Nombre</label>
              <input id="sol-nombre" type="text" name="nombre" maxlength="80" required autocomplete="name">
            </div>
            <div class="tn-campo">
              <label for="sol-tel">Teléfono (WhatsApp)</label>
              <input id="sol-tel" type="tel" name="telefono" maxlength="25" required autocomplete="tel" inputmode="tel" placeholder="11 1234 5678">
            </div>
            <div class="tn-campo">
              <label for="sol-msg">Tu idea o descripción <small>(opcional)</small></label>
              <textarea id="sol-msg" name="mensaje" rows="5" maxlength="1000"></textarea>
            </div>
            <div class="tn-campo">
              <label for="sol-pref">Día u horario preferido <small>(opcional)</small></label>
              <input id="sol-pref" type="text" name="preferencia" maxlength="120" placeholder="Ej: sábados por la tarde">
            </div>

            <button type="submit" class="tn-btn">Enviar solicitud</button>
          </form>
        <?php endif; ?>

      </div>
    </section>
  </main>

<?php require __DIR__ . '/partials/footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
