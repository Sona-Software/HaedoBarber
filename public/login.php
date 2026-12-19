<?php require_once __DIR__ . '/../config/security.php'; require_once __DIR__ . '/../config/site.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="format-detection" content="telephone=no">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ingresar | <?= e(sitio_nombre()) ?></title>
  <link rel="icon" type="image/png" href="assets/img/favicon.png?v=2">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png?v=2">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">

  <!-- Navbar mínima -->
  <nav class="navbar navbar-dark fixed-top py-3">
    <div class="container">
      <a class="navbar-brand" href="index.php">
        <img src="assets/img/logo-turnero.svg?v=1" alt="<?= e(sitio_nombre()) ?>" class="brand-logo" width="800" height="298">
      </a>
      <a href="index.php" class="btn btn-outline-gold btn-sm">← Volver al inicio</a>
    </div>
  </nav>

  <div class="container">
    <div class="auth-card">

      <!-- Encabezado -->
      <div class="mb-4">
        <p class="section-eyebrow mb-1">Bienvenido de vuelta</p>
        <h1 class="auth-title">INGRESAR</h1>
      </div>

      <!-- Mensajes -->
      <?php
          $error = $_GET['error'] ?? '';
          $mensajesError = [
            'credenciales_invalidas' => 'Email o contraseña incorrectos',
            'campos_vacios' => 'Completá tu email y contraseña.',
            'accion_invalida' => 'Ocurrió un error. Intentá nuevamente.',
            'bloqueado' => 'Demasiados intentos fallidos. Esperá unos minutos y volvé a probar.',
          ];
        ?>
        <?php if (isset($mensajesError[$error])): ?>
          <div class="alert alert-danger alert-dismissible fade show alert-hb alert-hb-error"
              role="alert"
              >
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <?php echo htmlspecialchars($mensajesError[$error]); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
          </div>
        <?php elseif (($_GET['logout'] ?? '') === 'exitoso'): ?>
          <div class="alert alert-dismissible fade show alert-hb alert-hb-success"
              role="alert"
              >
            <i class="bi bi-check2-circle me-2"></i>
            Cerraste sesión correctamente.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
          </div>
        <?php endif; ?>

      <!-- Formulario -->
        <form action="../controllers/AuthController.php" method="POST" id="loginForm" novalidate><?= csrf_field() ?>
          <input type="hidden" name="action" value="login">

          <div class="mb-4">
            <label for="email" class="form-label">Email</label>
            <div class="input-group">
              <span class="input-group-text">
                <i class="bi bi-envelope"></i>
              </span>
              <input
                type="email"
                class="form-control"
                id="email"
                name="email"
                placeholder="tu@email.com"
                required
                maxlength="120"
                autocomplete="email"
                style="border-left:none!important"
              >
            </div>
          </div>

          <div class="mb-4">
            <label for="password" class="form-label">Contraseña</label>
            <div class="input-group">
              <span class="input-group-text">
                <i class="bi bi-lock"></i>
              </span>
              <input
                type="password"
                class="form-control"
                id="password"
                name="password"
                placeholder="••••••••"
                required
                autocomplete="current-password"
                style="border-left:none!important;border-right:none!important"
              >
              <button class="btn btn-toggle-pass" type="button" id="togglePass"
                onclick="togglePassword('password', this)">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="recordar" id="recordar"
                >
              <label class="form-check-label" for="recordar" style="font-size:12px;color:var(--muted)">Recordarme</label>
            </div>
            <?php $waOlvido = sitio_whatsapp_url() !== '' ? sitio_whatsapp_url() . '?text=' . rawurlencode('Hola ' . sitio_nombre() . ', olvidé mi contraseña') : 'contacto.php'; ?>
            <a href="<?php echo sitio_h($waOlvido); ?>" target="_blank" rel="noopener noreferrer" class="text-gold text-decoration-none" style="font-size:12px" title="Escribinos por WhatsApp y te ayudamos">¿Olvidaste tu contraseña?</a>
          </div>

          <button type="submit" class="btn btn-gold w-100 py-3">
            Ingresar <i class="bi bi-arrow-right ms-2"></i>
          </button>
        </form>

      <div class="mt-4 pt-4" style="border-top:1px solid var(--border);text-align:center">
        <p style="font-size:12px;color:var(--muted)">
          ¿primera vez en <?= e(sitio_nombre()) ?>?
          <a href="registro.php" class="text-gold text-decoration-none fw-semibold ms-1">Creá tu cuenta</a>
        </p>
      </div>

    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function togglePassword(id, btn) {
      const input = document.getElementById(id);
      const icon = btn.querySelector('i');
      if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
      } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
      }
    }
  </script>
  <script src="assets/js/main.js"></script>
</body>
</html>
