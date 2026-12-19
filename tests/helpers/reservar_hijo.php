<?php
// Proceso hijo de test_concurrencia.php: hace una reserva y imprime el resultado en JSON.
require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../config/agenda_helper.php';
$a = json_decode($argv[1], true);
$pdo = test_conectar();
echo json_encode(turnos_crear_reserva($pdo, (int) $a['usuario'], $a['datos'], $a['ip'], (int) $a['ahora']));
