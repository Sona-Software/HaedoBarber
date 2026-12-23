<?php
/** Menú del panel según el rol. Espera $menuActivo ('turnos', 'nuevo', 'solicitudes'). */
require_once __DIR__ . '/../../config/site.php';
$menuItems = [
    'panel'       => ['panel_admin.php', 'bi-speedometer2', 'Dashboard', true],
    'turnos'      => ['turnos.php', 'bi-calendar-check', 'Turnos', false],
    'nuevo'       => ['turno_nuevo.php', 'bi-calendar-plus', 'Nuevo turno', false],
    'solicitudes' => ['solicitudes.php', 'bi-chat-dots', 'Solicitudes', false],
    'mensajes'    => ['mensajes.php', 'bi-envelope', 'Mensajes', true],
    'servicios'   => ['servicios.php', 'bi-scissors', sitio_etiqueta('servicio') . 's', true],
    'categorias'  => ['categorias.php', 'bi-tags', 'Categorías', true],
    'barberos'    => ['barberos.php', 'bi-person-badge', sitio_etiqueta('profesionales'), true],
    'sedes'       => ['sedes.php', 'bi-geo-alt', sitio_etiqueta('locales'), true],
    'usuarios'    => ['usuarios.php', 'bi-people', 'Usuarios', true],
];

// Aviso de solicitudes sin contactar (sin mails: se ve acá).
$menuNuevas = 0;
if (isset($conn)) {
    try {
        $menuNuevas = (int) $conn->query("SELECT COUNT(*) FROM solicitudes WHERE estado = 'nueva'")->fetchColumn();
    } catch (PDOException $e) {
        error_log('menu: ' . $e->getMessage());
    }
}
?>
  <aside class="admin-sidebar">
    <div>
      <div class="admin-brand">
        <img src="<?= e(tema_asset('img/logo.svg', '../')) ?>" alt="<?= e(sitio_nombre()) ?>" class="brand-logo brand-logo-admin" width="800" height="298">
      </div>
      <nav class="admin-menu">
        <?php foreach ($menuItems as $clave => [$href, $icono, $texto, $soloAdmin]): ?>
          <?php if ($soloAdmin && !es_admin()) { continue; } ?>
          <a href="<?= e($href) ?>" class="admin-menu-link<?= ($menuActivo ?? '') === $clave ? ' active' : '' ?>">
            <i class="bi <?= e($icono) ?>"></i> <?= e($texto) ?><?php if ($clave === 'solicitudes' && $menuNuevas > 0): ?> <span class="admin-badge-active"><?= $menuNuevas ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>
    <form action="../../controllers/AuthController.php" method="POST" style="display:contents"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button type="submit" class="admin-logout">
      <i class="bi bi-box-arrow-left"></i>
      Cerrar sesión
    </button></form>
  </aside>
