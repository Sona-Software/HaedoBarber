<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="format-detection" content="telephone=no">
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Términos y Condiciones | <?= e(sitio_nombre()) ?></title>

  <link rel="icon" type="image/png" href="<?= e(tema_asset('img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(tema_asset('img/apple-touch-icon.png')) ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <?= tema_extras_css() ?>
</head>

<body>

  <!-- NAVBAR -->
  <nav class="navbar navbar-expand-lg navbar-dark fixed-top scrolled"
      >
    <div class="container">

      <a class="navbar-brand" href="index.php">
        <img src="<?= e(tema_asset('img/logo.svg')) ?>" alt="<?= e(sitio_nombre()) ?>" class="brand-logo" width="800" height="298">
      </a>

      <button class="navbar-toggler border-0"
              type="button"
              data-bs-toggle="collapse"
              data-bs-target="#navbarMenu">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="navbarMenu">
        <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
          <li class="nav-item">
            <a class="nav-link" href="index.php">Inicio</a>
          </li>

          <li class="nav-item">
            <a class="nav-link" href="index.php#servicios">Servicios</a>
          </li>

          <li class="nav-item">
            <a class="nav-link" href="contacto.php">Contacto</a>
          </li>

          <li class="nav-item ms-lg-2">
            <a class="btn btn-outline-gold btn-sm" href="login.php">
              Ingresar
            </a>
          </li>

          <li class="nav-item ms-lg-1">
            <a class="btn btn-gold btn-sm" href="registro.php">
              Reservar turno
            </a>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <!-- HERO / HEADER -->
  <section class="page-hero">
    <div class="container text-center">

      <p class="section-eyebrow">
        Información legal
      </p>

      <h1 class="section-title">
        Términos y <span class="text-gold">Condiciones</span>
      </h1>

      <p class="mx-auto" style="max-width:700px">
        Al utilizar <?= e(sitio_nombre()) ?> y su sistema de reservas,
        aceptás las condiciones de uso detalladas a continuación.
      </p>

    </div>
  </section>

  <!-- CONTENIDO -->
  <section class="py-section" style="background:var(--bg)">
    <div class="container">

      <div class="row justify-content-center">
        <div class="col-lg-9">

          <div class="legal-card">

            <p style="color:var(--muted);font-size:13px">
              Última actualización: 2026
            </p>

            <h2 class="mb-3 text-gold">1. Uso del servicio</h2>
            <p class="section-body">
              El sitio web <?= e(sitio_nombre()) ?> permite a los usuarios
              registrarse, reservar turnos y consultar
              información sobre los servicios del local.
            </p>

            <p class="section-body">
              El usuario se compromete a brindar información
              verídica, actualizada y completa.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">2. Registro de cuenta</h2>
            <p class="section-body">
              Algunas funcionalidades podrán requerir una cuenta personal.
            </p>

            <ul style="color:var(--muted)">
              <li>Mantener la confidencialidad de la contraseña.</li>
              <li>No compartir la cuenta con terceros.</li>
              <li>Ingresar datos reales y actualizados.</li>
            </ul>

            <p class="section-body">
              <?= e(sitio_nombre()) ?> podrá suspender cuentas
              con uso indebido o datos falsos.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">3. Reserva de turnos</h2>
            <p class="section-body">
              Los turnos estarán sujetos a disponibilidad horaria.
            </p>

            <p class="section-body">
              La reserva será considerada válida
              únicamente cuando el sistema confirme el turno.
            </p>

            <p class="section-body">
              <?= e(sitio_nombre()) ?> podrá reprogramar o cancelar turnos
              por razones operativas.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">4. Cancelaciones y asistencia</h2>
            <p class="section-body">
              Se recomienda asistir puntualmente al turno reservado.
            </p>

            <p class="section-body">
              Las cancelaciones deberán realizarse con antelación.
            </p>

            <p class="section-body">
              La inasistencia reiterada sin aviso
              podrá limitar futuras reservas.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">5. Precios y servicios</h2>
            <p class="section-body">
              Los precios publicados son informativos
              y podrán modificarse sin previo aviso.
            </p>

            <p class="section-body">
              La disponibilidad de servicios dependerá
              del personal disponible y horarios operativos.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">6. Protección de datos</h2>
            <p class="section-body">
              La información proporcionada será utilizada
              únicamente para:
            </p>

            <ul style="color:var(--muted)">
              <li>Gestión de usuarios.</li>
              <li>Administración de turnos.</li>
              <li>Recordatorios y comunicaciones del servicio.</li>
            </ul>

            <p class="section-body">
              <?= e(sitio_nombre()) ?> no compartirá información personal
              con terceros ajenos al servicio.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">7. Propiedad del contenido</h2>
            <p class="section-body">
              El diseño, logotipo, imágenes y contenido del sitio
              pertenecen a <?= e(sitio_nombre()) ?> y no podrán utilizarse
              sin autorización.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">8. Limitación de responsabilidad</h2>
            <p class="section-body">
              <?= e(sitio_nombre()) ?> no garantiza el funcionamiento
              ininterrumpido del sistema online y no será
              responsable por interrupciones temporales
              o fallos técnicos.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">9. Modificaciones</h2>
            <p class="section-body">
              Estos términos podrán actualizarse en cualquier momento.
              Las modificaciones entrarán en vigencia desde su publicación.
            </p>

            <hr style="border-color:var(--border)">

            <h2 class="mb-3 text-gold">10. Contacto</h2>
            <p class="section-body">
              Para consultas relacionadas con estos términos,
              podés comunicarte mediante nuestros canales oficiales.
            </p>

            <div class="mt-5 text-center">
              <a href="contacto.php" class="btn btn-gold">
                Contactarnos
              </a>
            </div>

          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- FOOTER -->
<?php require tema_vista('footer'); ?>

  <!-- Bootstrap -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

  <!-- JS -->
  <script src="assets/js/main.js"></script>

<?= tema_extras_js() ?>
</body>
</html>
```
