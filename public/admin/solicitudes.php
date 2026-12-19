<?php
require_once __DIR__ . '/../../config/security.php';

if (!isset($_SESSION["usuario_id"]) || ($_SESSION["usuario_rol"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once '../../config/database.php';
require_once '../../config/site.php';
require_once '../../config/turnos_helper.php';
require_once '../../config/agenda_helper.php';

$nombreAdmin = $_SESSION["usuario_nombre"];
$emailAdmin = $_SESSION["usuario_email"];
$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";
$estados = ["nueva" => "Nueva", "contactada" => "Contactada", "agendada" => "Agendada", "descartada" => "Descartada"];
$filtro = is_string($_GET["estado"] ?? null) && isset($estados[$_GET["estado"]]) ? $_GET["estado"] : "";
$solicitudes = [];
$nuevas = 0;
$errorDB = false;

try {
    $sql = "SELECT s.id, s.nombre, s.telefono, s.mensaje, s.preferencia, s.estado, s.creado_en, sv.nombre AS servicio
            FROM solicitudes s
            LEFT JOIN servicios sv ON sv.id = s.servicio_id"
         . ($filtro !== "" ? " WHERE s.estado = :estado" : "")
         . " ORDER BY s.creado_en DESC, s.id DESC LIMIT 500";
    $stmt = $conn->prepare($sql);
    $stmt->execute($filtro !== "" ? [":estado" => $filtro] : []);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $nuevas = solicitud_conteo_nuevas($conn);
} catch (PDOException $e) {
    $errorDB = true;
}

function solicitudAdminError(string $c): string {
    return ["datos_invalidos" => "Datos inválidos.", "db_error" => "No se pudo actualizar la solicitud."][$c] ?? "";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

  <title>Solicitudes | Panel Admin</title>

  <link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png?v=2">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Montserrat:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

  <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

  <link rel="stylesheet"
        href="../assets/css/style.css">
</head>

<body>

<main class="admin-layout">

  <aside class="admin-sidebar">
    <div>

      <div class="admin-brand">
        <img src="../assets/img/logo-turnero.svg?v=1" alt="<?= e(sitio_nombre()) ?>" class="brand-logo brand-logo-admin" width="800" height="298">
      </div>

      <nav class="admin-menu">

        <a href="panel_admin.php"
           class="admin-menu-link">
          <i class="bi bi-speedometer2"></i>
          Dashboard
        </a>

        <a href="turnos.php"
           class="admin-menu-link">
          <i class="bi bi-calendar-check"></i>
          Turnos
        </a>

        <a href="mensajes.php"
           class="admin-menu-link">
          <i class="bi bi-envelope"></i>
          Mensajes
        </a>

        <a href="servicios.php"
           class="admin-menu-link">
          <i class="bi bi-scissors"></i>
          Servicios
        </a>

        <a href="categorias.php"
           class="admin-menu-link">
          <i class="bi bi-tags"></i>
          Categorías
        </a>

        <a href="solicitudes.php"
           class="admin-menu-link active">
          <i class="bi bi-inbox"></i>
          Solicitudes<?php if ($nuevas > 0): ?> <span class="admin-badge-active"><?= (int) $nuevas ?></span><?php endif; ?>
        </a>

        <a href="barberos.php"
           class="admin-menu-link">
          <i class="bi bi-person-badge"></i>
          Barberos
        </a>

        <a href="sedes.php" class="admin-menu-link">
          <i class="bi bi-geo-alt"></i>
          Sedes
        </a>

        <a href="usuarios.php"
           class="admin-menu-link">
          <i class="bi bi-people"></i>
          Usuarios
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
        <p class="section-eyebrow mb-1">
          Panel administrativo
        </p>

        <h1 class="admin-title">
          Solicitudes
        </h1>
      </div>

      <div class="admin-user-box">

        <div class="admin-user-avatar">
          <i class="bi bi-person-fill"></i>
        </div>

        <div>
          <strong>
            <?php echo htmlspecialchars($nombreAdmin); ?>
          </strong>

          <span>
            <?php echo htmlspecialchars($emailAdmin); ?>
          </span>
        </div>

      </div>

    </header>

    <section class="admin-section-card">

      <div class="admin-section-header">
        <div>
          <h3>Solicitudes de clientes</h3>
          <p><?= (int) $nuevas ?> nueva<?= $nuevas === 1 ? "" : "s" ?> sin contactar.</p>
        </div>

        <form method="GET" class="d-flex gap-2" style="margin-top:12px">
          <select name="estado" class="form-select" onchange="this.form.submit()" aria-label="Filtrar por estado">
            <option value="">Todos los estados</option>
            <?php foreach ($estados as $clave => $texto): ?>
              <option value="<?= e($clave) ?>"<?= $filtro === $clave ? " selected" : "" ?>><?= e($texto) ?></option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="btn btn-outline-gold">Filtrar</button></noscript>
        </form>
      </div>

      <?php if ($success === "estado"): ?>
        <div class="alert mb-4" style="background:#0d2418;border:1px solid #2a6644;color:#7ecba1;border-radius:2px">
          <i class="bi bi-check2-circle me-2"></i>Estado actualizado.
        </div>
      <?php endif; ?>
      <?php if (solicitudAdminError(is_string($error) ? $error : "") !== ""): ?>
        <div class="alert alert-danger mb-4"><?= e(solicitudAdminError($error)) ?></div>
      <?php endif; ?>

      <?php if ($errorDB): ?>
        <div class="admin-empty-state"><i class="bi bi-exclamation-triangle"></i><p>Error al cargar solicitudes.</p></div>
      <?php elseif (empty($solicitudes)): ?>
        <div class="admin-empty-state"><i class="bi bi-inbox"></i><p>No hay solicitudes<?= $filtro !== "" ? " en este estado" : "" ?>.</p></div>
      <?php else: ?>
        <div class="admin-table-wrap">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Fecha</th><th>Servicio</th><th>Nombre</th><th>Teléfono</th>
                <th>Mensaje</th><th>Preferencia</th><th>Estado</th><th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($solicitudes as $sol):
                $tel = preg_replace("/\D+/", "", (string) $sol["telefono"]);
                $texto = "Hola " . $sol["nombre"] . ", te escribimos de " . sitio_nombre() . " por tu solicitud de " . ($sol["servicio"] ?? "turno") . ".";
                $wa = "https://wa.me/" . $tel . "?text=" . rawurlencode($texto);
              ?>
              <tr>
                <td><?= e(date("d/m/Y H:i", strtotime($sol["creado_en"]))) ?></td>
                <td><?= e($sol["servicio"] ?? "—") ?></td>
                <td><?= e($sol["nombre"]) ?></td>
                <td><?= e($sol["telefono"]) ?></td>
                <td style="white-space:pre-wrap;max-width:260px"><?= e($sol["mensaje"] ?? "") ?></td>
                <td><?= e($sol["preferencia"] ?? "") ?></td>
                <td>
                  <span class="<?= $sol["estado"] === "nueva" ? "admin-badge-active" : "admin-badge-inactive" ?>"><?= e($estados[$sol["estado"]] ?? $sol["estado"]) ?></span>
                </td>
                <td>
                  <div class="admin-actions">
                    <?php if ($tel !== ""): ?>
                      <a class="btn btn-outline-gold btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener">
                        <i class="bi bi-whatsapp"></i> Abrir WhatsApp
                      </a>
                    <?php endif; ?>
                    <form action="../../controllers/AdminSolicitudController.php" method="POST" class="d-flex gap-1"><?= csrf_field() ?>
                      <input type="hidden" name="accion" value="estado">
                      <input type="hidden" name="id" value="<?= (int) $sol["id"] ?>">
                      <input type="hidden" name="filtro" value="<?= e($filtro) ?>">
                      <select name="estado" class="form-select form-select-sm" aria-label="Cambiar estado">
                        <?php foreach ($estados as $clave => $textoEstado): ?>
                          <option value="<?= e($clave) ?>"<?= $sol["estado"] === $clave ? " selected" : "" ?>><?= e($textoEstado) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-gold btn-sm">Guardar</button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </section>
  </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/panel.js"></script>

</body>
</html>
