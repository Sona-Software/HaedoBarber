<?php
require_once __DIR__ . '/../config/security.php';
$error = $_GET['error'] ?? '';

// El HTML está en temas/base/vistas/registro.php; el tema del cliente puede reemplazarlo.
require tema_vista('registro');
