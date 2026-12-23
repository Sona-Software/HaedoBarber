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
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="format-detection" content="telephone=no">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(sitio_nombre()) ?> | Reservá tu turno online</title>

  <link rel="icon" type="image/png" href="assets/img/favicon.png?v=2">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png?v=2">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/portada.css?v=2">
</head>
<body class="tn">

  <!-- ======================== CABECERA ======================== -->
  <header class="tn-header">
    <div class="tn-wrap tn-nav">
      <a class="tn-brand" href="index.php" aria-label="<?= e(sitio_nombre()) ?>, inicio">
        <img src="assets/img/logo-turnero.svg?v=1" alt="<?= e(sitio_nombre()) ?>" width="800" height="298">
      </a>
      <nav class="tn-menu" aria-label="Principal">
        <a href="#servicios">Servicios</a>
        <?php if (!empty($equipo)): ?><a href="#equipo">Equipo</a><?php endif; ?>
        <a href="#ubicacion">Dónde estamos</a>
        <a href="contacto.php">Contacto</a>
        <?php if ($logueado): ?>
          <a href="<?= $esAdmin ? 'admin/panel_admin.php' : (es_recepcion() ? 'admin/turnos.php' : 'user/panel_usuario.php') ?>"><?= $esAdmin ? 'Panel admin' : (es_recepcion() ? 'Agenda' : 'Mi cuenta') ?></a>
          <form action="../controllers/AuthController.php" method="POST"><?= csrf_field() ?>
            <input type="hidden" name="action" value="logout">
            <button type="submit" class="tn-linkbtn">Cerrar sesión</button>
          </form>
        <?php else: ?>
          <a href="login.php">Ingresar</a>
        <?php endif; ?>
        <a class="tn-btn" href="<?= $urlReservar ?>">Reservar turno</a>
      </nav>
    </div>
  </header>

  <main>

  <!-- ======================== PORTADA ======================== -->
  <section class="tn-hero" id="inicio">
    <div class="tn-wrap tn-hero-grid">
      <div>
        <p class="tn-eyebrow">Reservá online</p>
        <h1>Tu turno, <em>sin vueltas.</em></h1>
        <p class="tn-lead">Elegí el servicio, la persona y el horario. Te confirmamos al instante, sin escribir mil mensajes.</p>
        <div class="tn-cta">
          <a class="tn-btn" href="<?= $urlReservar ?>">Reservar turno</a>
          <a class="tn-btn ghost" href="#servicios">Ver servicios y precios</a>
        </div>
        <?php if ($horario !== '' || $direccion !== ''): ?>
        <div class="tn-meta">
          <?php if ($horario !== ''): ?><span><i class="bi bi-clock-fill" aria-hidden="true"></i> <?= e($horario) ?></span><?php endif; ?>
          <?php if ($direccion !== ''): ?><span><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> <?= e($direccion) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <div class="tn-hero-photo">
        <img src="assets/img/hero-principal.webp"
             alt="Foto principal de <?= e(sitio_nombre()) ?>"
             width="1179" height="1475" fetchpriority="high" decoding="async">
      </div>
    </div>
  </section>

  <!-- ======================== SERVICIOS ======================== -->
  <section class="tn-section" id="servicios">
    <div class="tn-wrap">
      <div class="tn-head">
        <p class="tn-eyebrow">Servicios y precios</p>
        <h2>Sabé cuánto cuesta y cuánto dura</h2>
      </div>

      <div class="tn-lista">
        <?php if (empty($servicios)): ?>
          <div class="tn-vacio">
            <p>Próximamente vamos a publicar nuestros servicios.</p>
            <a href="contacto.php" class="tn-btn line sm">Consultanos</a>
          </div>
        <?php else: ?>
          <?php foreach ($servicios as $servicio): ?>
            <div class="tn-srv">
              <div class="tn-srv-info">
                <h3><?= e($servicio["nombre"]) ?></h3>
                <?php if (!empty($servicio["descripcion"])): ?><small><?= e($servicio["descripcion"]) ?></small><?php endif; ?>
              </div>
              <div class="tn-precio">
                <?php if ((float) $servicio["precio"] == 0): ?>Consultar<?php else: ?>$ <?= number_format((float) $servicio["precio"], 0, ",", ".") ?><?php endif; ?>
                <small><?= (int) $servicio["duracion_min"] ?> min</small>
              </div>
              <a class="tn-btn line sm" href="<?= $urlReservar ?>">Reservar</a>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- ======================== CÓMO RESERVAR ======================== -->
  <section class="tn-section tn-oscura" id="reservar">
    <div class="tn-wrap">
      <div class="tn-head">
        <p class="tn-eyebrow">Cómo reservar</p>
        <h2>Tres pasos, menos de un minuto</h2>
      </div>
      <div class="tn-pasos">
        <div class="tn-paso"><h3>Elegí el servicio</h3><p>Con precio y duración a la vista.</p></div>
        <div class="tn-paso"><h3>Elegí con quién</h3><p>Elegí a la persona que te atiende y el local.</p></div>
        <div class="tn-paso"><h3>Elegí día y hora</h3><p>Solo ves los horarios que realmente están libres.</p></div>
      </div>
      <p style="margin:28px 0 0"><a class="tn-btn" href="<?= $urlReservar ?>">Empezar mi reserva</a></p>
    </div>
  </section>

  <!-- ======================== EQUIPO ======================== -->
  <?php if (!empty($equipo)): ?>
  <section class="tn-section" id="equipo">
    <div class="tn-wrap">
      <div class="tn-head">
        <p class="tn-eyebrow">El equipo</p>
        <h2>Quién te atiende</h2>
      </div>
      <div class="tn-equipo">
        <?php foreach ($equipo as $pro): ?>
          <div class="tn-pro">
            <div class="tn-pro-foto">
              <?php if (!empty($pro["foto"])): ?>
                <img src="<?= e(rutaPublicaFoto($pro["foto"])) ?>" alt="<?= e($pro["nombre"]) ?>" loading="lazy" decoding="async">
              <?php else: ?>
                <i class="bi bi-person" aria-hidden="true"></i>
              <?php endif; ?>
            </div>
            <h3><?= e($pro["nombre"]) ?></h3>
            <?php if (!empty($pro["especialidad"])): ?><small><?= e($pro["especialidad"]) ?></small><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- ======================== UBICACIÓN ======================== -->
  <section class="tn-section tn-cream" id="ubicacion">
    <div class="tn-wrap tn-ubi">
      <div>
        <p class="tn-eyebrow">Dónde estamos</p>
        <h2>Vení a visitarnos</h2>
        <ul>
          <?php if ($direccion !== ''): ?>
            <li><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><div><b>Dirección</b><a href="<?= e(sitio_direccion_url()) ?>" target="_blank" rel="noopener noreferrer"><?= e($direccion) ?></a></div></li>
          <?php endif; ?>
          <?php if ($horario !== ''): ?>
            <li><i class="bi bi-clock-fill" aria-hidden="true"></i><div><b>Horarios</b><span><?= e($horario) ?></span></div></li>
          <?php endif; ?>
          <?php if ($whatsapp !== ''): ?>
            <li><i class="bi bi-whatsapp" aria-hidden="true"></i><div><b>WhatsApp</b><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(sitio_telefono() ?: 'Escribinos') ?></a></div></li>
          <?php endif; ?>
          <?php if ($direccion === '' && $horario === '' && $whatsapp === ''): ?>
            <li><i class="bi bi-envelope" aria-hidden="true"></i><div><b>Contacto</b><a href="contacto.php">Escribinos</a></div></li>
          <?php endif; ?>
        </ul>
        <?php if (!empty($sedes)): ?>
          <div class="tn-sedes">
            <?php foreach ($sedes as $i => $sede): ?>
              <a class="tn-btn <?= $i === 0 ? '' : 'line' ?> sm" href="sede.php?id=<?= (int) $sede["id"] ?>"><?= e($sede["nombre"]) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="tn-mapa">
        <?php if ($mapa !== ''): ?>
          <iframe src="<?= e($mapa) ?>" title="Mapa de <?= e(sitio_nombre()) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
        <?php else: ?>
          <div class="tn-vacio" style="padding-top:110px"><i class="bi bi-geo-alt" style="font-size:34px"></i><p>El mapa se mostrará acá.</p></div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  </main>

  <!-- ======================== FOOTER ======================== -->
<?php require __DIR__ . '/partials/footer.php'; ?>

  <div class="tn-fijo"><a class="tn-btn" href="<?= $urlReservar ?>">Reservar turno</a></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js"></script>
</body>
</html>
