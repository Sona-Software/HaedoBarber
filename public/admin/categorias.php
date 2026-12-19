<?php
require_once __DIR__ . '/../../config/security.php';

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["usuario_rol"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once '../../config/database.php';
require_once '../../config/agenda_helper.php';

$nombreAdmin = $_SESSION["usuario_nombre"];
$emailAdmin = $_SESSION["usuario_email"];
$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";

$mensajesOk = [
    "creada" => "Categoría creada correctamente.",
    "editada" => "Categoría editada correctamente.",
    "desactivada" => "Categoría desactivada correctamente.",
    "reactivada" => "Categoría reactivada correctamente.",
];
$mensajesError = [
    "datos_invalidos" => "Datos inválidos: el nombre debe tener entre 1 y 80 caracteres y el orden ser un entero de 0 a 999.",
    "categoria_con_servicios" => "No se puede desactivar: la categoría tiene servicios activos. Movelos o desactivalos primero.",
    "db_error" => "No se pudo guardar por un error de base de datos.",
];

try {
    $categorias = categorias_listar($conn, false);
    $conteo = [];
    foreach ($conn->query("SELECT categoria_id, COUNT(*) AS n FROM servicios WHERE activo = 1 GROUP BY categoria_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $conteo[(int) $r["categoria_id"]] = (int) $r["n"];
    }
} catch (PDOException $e) {
    $categorias = [];
    $conteo = [];
    $errorDB = true;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

  <title>Categorías | Panel Admin</title>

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
           class="admin-menu-link active">
          <i class="bi bi-tags"></i>
          Categorías
        </a>
        <a href="solicitudes.php" class="admin-menu-link">
          <i class="bi bi-chat-dots"></i>
          Solicitudes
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
          Categorías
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
          <h3>Categorías de servicios</h3>
          <p>Agrupá los servicios (por ejemplo Cortes, Barba, Color). El orden define cómo se muestran.</p>
        </div>

        <button type="button" class="btn btn-gold" style="margin-top: 12px;"
                data-bs-toggle="modal" data-bs-target="#crearCategoriaModal">
          Nueva categoría
        </button>
      </div>

      <?php if (isset($mensajesOk[$success])): ?>
        <div class="alert mb-4" style="background:#0d2418;border:1px solid #2a6644;color:#7ecba1;border-radius:2px">
          <i class="bi bi-check2-circle me-2"></i><?= e($mensajesOk[$success]) ?>
        </div>
      <?php endif; ?>

      <?php if (isset($mensajesError[$error])): ?>
        <div class="alert mb-4" style="background:#2a1010;border:1px solid #7a2a2a;color:#e8a0a0;border-radius:2px">
          <i class="bi bi-exclamation-triangle me-2"></i><?= e($mensajesError[$error]) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($errorDB)): ?>
        <div class="admin-empty-state">
          <i class="bi bi-exclamation-triangle"></i>
          <p>Error al cargar categorías.</p>
        </div>
      <?php elseif (empty($categorias)): ?>
        <div class="admin-empty-state">
          <i class="bi bi-tags"></i>
          <p>No hay categorías cargadas.</p>
          <small>Usá el botón «Nueva categoría» para agregar la primera.</small>
        </div>
      <?php else: ?>
        <div class="admin-table-wrap">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Nombre</th>
                <th>Orden</th>
                <th>Servicios activos</th>
                <th>Estado</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($categorias as $cat): $cid = (int) $cat["id"]; ?>
              <tr>
                <td><?= e($cat["nombre"]) ?></td>
                <td><?= (int) $cat["orden"] ?></td>
                <td><?= (int) ($conteo[$cid] ?? 0) ?></td>
                <td>
                  <?php if ($cat["activo"]): ?>
                    <span class="admin-badge-active">Activa</span>
                  <?php else: ?>
                    <span class="admin-badge-inactive">Inactiva</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="admin-actions">
                    <button type="button" class="btn btn-outline-gold btn-sm"
                            data-bs-toggle="modal" data-bs-target="#editarCategoriaModal<?= $cid ?>">
                      Editar
                    </button>

                    <form action="../../controllers/AdminCategoriaController.php" method="POST" style="display:inline"><?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= $cid ?>">
                      <?php if ($cat["activo"]): ?>
                        <input type="hidden" name="accion" value="desactivar">
                        <button type="submit" class="btn admin-btn-danger btn-sm">Desactivar</button>
                      <?php else: ?>
                        <input type="hidden" name="accion" value="reactivar">
                        <button type="submit" class="btn btn-outline-gold btn-sm">Reactivar</button>
                      <?php endif; ?>
                    </form>
                  </div>
                </td>
              </tr>

              <div class="modal fade" id="editarCategoriaModal<?= $cid ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                  <div class="modal-content admin-message-modal">
                    <form action="../../controllers/AdminCategoriaController.php" method="POST"><?= csrf_field() ?>
                      <input type="hidden" name="accion" value="editar">
                      <input type="hidden" name="id" value="<?= $cid ?>">

                      <div class="modal-header">
                        <h5 class="modal-title">Editar categoría</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                      </div>

                      <div class="modal-body">
                        <div class="mb-3">
                          <label class="form-label">Nombre</label>
                          <input type="text" name="nombre" class="form-control" maxlength="80"
                                 value="<?= e($cat["nombre"]) ?>" required>
                        </div>
                        <div class="mb-3">
                          <label class="form-label">Orden (0 a 999)</label>
                          <input type="number" name="orden" class="form-control" min="0" max="999" step="1"
                                 value="<?= (int) $cat["orden"] ?>" required>
                        </div>
                      </div>

                      <div class="modal-footer">
                        <button type="button" class="btn btn-outline-gold" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-gold">Guardar cambios</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </section>

  </section>
</main>

<div class="modal fade" id="crearCategoriaModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-message-modal">
      <form action="../../controllers/AdminCategoriaController.php" method="POST"><?= csrf_field() ?>
        <input type="hidden" name="accion" value="crear">

        <div class="modal-header">
          <h5 class="modal-title">Nueva categoría</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control" maxlength="80" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Orden (0 a 999)</label>
            <input type="number" name="orden" class="form-control" min="0" max="999" step="1" value="0" required>
          </div>
          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="activo" id="crearCategoriaActiva" checked>
            <label class="form-check-label" for="crearCategoriaActiva">Categoría activa</label>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline-gold" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-gold">Crear categoría</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/panel.js"></script>

</body>
</html>
