<?php
/**
 * Servicios, horarios semanales y francos de un profesional.
 * La lógica vive en agenda_admin_procesar() (testeable); el bloque final solo hace de puerta HTTP.
 */
require_once __DIR__ . '/../config/agenda_helper.php';

/**
 * Procesa una acción. Devuelve ['id' => profesional|0, 'qs' => 'success=...' | 'error=...' | 'aviso_turnos=N'].
 * Los códigos de salida son una lista cerrada: nunca se refleja texto del usuario.
 */
function agenda_admin_procesar(PDO $conn, array $post): array
{
    $accion = is_string($post['accion'] ?? null) ? $post['accion'] : '';
    $id = turnos_id($post['barbero_id'] ?? '');
    if ($id === null) {
        return ['id' => 0, 'qs' => 'error=datos_invalidos'];
    }
    $st = $conn->prepare('SELECT COUNT(*) FROM barberos WHERE id = :id');
    $st->execute([':id' => $id]);
    if ((int) $st->fetchColumn() === 0) {
        return ['id' => 0, 'qs' => 'error=datos_invalidos'];
    }
    $r = fn(string $qs) => ['id' => $id, 'qs' => $qs];

    try {
        if ($accion === 'guardar_servicios') {
            $ids = $post['servicios'] ?? [];
            if (!is_array($ids) || count($ids) > 500) {
                return $r('error=datos_invalidos');
            }
            $validos = [];
            foreach ($ids as $v) {
                $n = is_string($v) ? turnos_id($v) : null;
                if ($n === null) {
                    return $r('error=datos_invalidos');
                }
                $validos[] = $n;
            }
            agenda_guardar_servicios($conn, $id, $validos);
            return $r('success=servicios');
        }

        if ($accion === 'guardar_horarios') {
            $h = $post['h'] ?? [];
            if (!is_array($h)) {
                return $r('error=franja_invalida');
            }
            $franjas = [];
            for ($dia = 1; $dia <= 7; $dia++) {
                $slots = $h[$dia] ?? [];
                if (!is_array($slots)) {
                    return $r('error=franja_invalida');
                }
                for ($k = 0; $k < 3; $k++) {
                    $ini = $slots[$k]['i'] ?? '';
                    $fin = $slots[$k]['f'] ?? '';
                    if (!is_string($ini) || !is_string($fin)) {
                        return $r('error=franja_invalida');
                    }
                    $ini = trim($ini);
                    $fin = trim($fin);
                    if ($ini === '' && $fin === '') {
                        continue;
                    }
                    if ($ini === '' || $fin === '') {
                        return $r('error=franja_incompleta');
                    }
                    $franjas[] = ['dia' => $dia, 'inicio' => $ini, 'fin' => $fin];
                }
            }
            if ($franjas === []) {
                // Sin ninguna franja cargada seria equivalente a "usar el horario del local": se pide hacerlo explicito.
                return $r('error=sin_franjas');
            }
            agenda_guardar_horarios($conn, $id, $franjas);
            return $r('success=horarios');
        }

        if ($accion === 'horario_local') {
            agenda_guardar_horarios($conn, $id, []);
            return $r('success=horario_local');
        }

        if ($accion === 'agregar_franco') {
            $desde = $post['desde'] ?? '';
            $hasta = $post['hasta'] ?? '';
            $motivo = $post['motivo'] ?? '';
            if (!is_string($desde) || !is_string($hasta) || !is_string($motivo)) {
                return $r('error=fechas_invalidas');
            }
            if (mb_strlen($motivo, 'UTF-8') > 120) {
                return $r('error=motivo_largo');
            }
            $motivo = preg_replace('/\p{C}+/u', '', $motivo) ?? '';
            $n = agenda_agregar_bloqueo($conn, $id, trim($desde), trim($hasta), $motivo);
            return $r($n > 0 ? 'success=franco&aviso_turnos=' . $n : 'success=franco');
        }

        if ($accion === 'eliminar_franco') {
            $bid = turnos_id($post['bloqueo_id'] ?? '');
            if ($bid === null) {
                return $r('error=datos_invalidos');
            }
            // Solo se borra un franco que pertenezca a este profesional.
            $conn->prepare('DELETE FROM bloqueos_profesional WHERE id = :id AND barbero_id = :b')
                 ->execute([':id' => $bid, ':b' => $id]);
            return $r('success=franco_eliminado');
        }
    } catch (InvalidArgumentException $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, 'superpuestas')) {
            return $r('error=franjas_superpuestas');
        }
        if (str_contains($msg, 'Fechas')) {
            return $r('error=fechas_invalidas');
        }
        return $r('error=franja_invalida');
    } catch (PDOException $e) {
        error_log('Turnero: error en agenda del profesional: ' . $e->getMessage());
        return $r('error=db_error');
    }

    return $r('error=datos_invalidos');
}

if (!defined('AGENDA_CONTROLLER_SOLO_LIB')) {
    require_once __DIR__ . '/../config/security.php';
    require_once __DIR__ . '/../config/database.php';

    if (!isset($_SESSION["usuario_id"]) || ($_SESSION["usuario_rol"] ?? '') !== "admin") {
        header("Location: ../public/login.php");
        exit;
    }
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Location: ../public/admin/barberos.php");
        exit;
    }
    csrf_verify();

    $res = agenda_admin_procesar($conn, $_POST);
    if ($res['id'] === 0) {
        header("Location: ../public/admin/barberos.php?error=datos_invalidos");
    } else {
        header("Location: ../public/admin/agenda_profesional.php?id=" . $res['id'] . "&" . $res['qs']);
    }
    exit;
}
