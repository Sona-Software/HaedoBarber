<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="format-detection" content="telephone=no">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pedí tu turno | <?= e(sitio_nombre()) ?></title>

  <link rel="icon" type="image/png" href="<?= e(tema_asset('img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(tema_asset('img/apple-touch-icon.png')) ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/portada.css?v=3">
  <?= tema_extras_css() ?>
</head>
<body class="tn">

  <header class="tn-header">
    <div class="tn-wrap tn-nav">
      <a class="tn-brand" href="index.php" aria-label="<?= e(sitio_nombre()) ?>, inicio">
        <img src="<?= e(tema_asset('img/logo.svg')) ?>" alt="<?= e(sitio_nombre()) ?>" width="800" height="298">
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

<?php require tema_vista('footer'); ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?= tema_extras_js() ?>
</body>
</html>
