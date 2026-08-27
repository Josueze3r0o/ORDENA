<?php
/**
 * ============================================================
 *  ORDENA — API de Usuarios del taller
 * ============================================================
 *  Permite al Administrador de un taller crear, editar,
 *  activar/desactivar y eliminar las cuentas individuales de
 *  su equipo (Administrador, Recepcionista, Técnico) — el
 *  Paso 2 del login.
 *
 *  Acciones:
 *    GET  ?action=list           → lista los usuarios del taller
 *    POST action=create          → crea un usuario nuevo
 *    POST action=update          → edita nombre/rol de un usuario
 *    POST action=cambiar_clave   → cambia solo la clave de un usuario
 *    POST action=toggle_activo   → activa/desactiva un usuario
 *    POST action=delete          → elimina un usuario
 *
 *  Solo el rol "admin" puede usar este endpoint — el resto
 *  recibe 403.
 * ============================================================
 */

require_once __DIR__ . '/../includes/auth.php';
ordena_session_start();
header('Content-Type: application/json; charset=utf-8');

$configFile = __DIR__ . '/../config.php';
if (!file_exists($configFile)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'ORDENA no está instalado.']);
    exit;
}
require_once $configFile;

$usuarioSesion = $_SESSION['ordena_usuario'] ?? null;
if (!$usuarioSesion) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada. Vuelve a iniciar sesión.']);
    exit;
}
if ($usuarioSesion['rol'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Solo el Administrador puede gestionar usuarios.']);
    exit;
}

$tallerId = (int) $usuarioSesion['taller_id'];
$prefix = ORDENA_DB_PREFIX;
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

const ROLES_VALIDOS = ['admin', 'recepcion', 'tecnico'];

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'list':
            $stmt = $pdo->prepare(
                "SELECT id, nombre, rol, activo, created_at FROM `{$prefix}usuarios`
                 WHERE taller_id = :t ORDER BY created_at ASC"
            );
            $stmt->execute([':t' => $tallerId]);
            $rows = $stmt->fetchAll();

            $out = array_map(function ($u) {
                return [
                    'id'     => (int) $u['id'],
                    'nombre' => $u['nombre'],
                    'rol'    => $u['rol'],
                    'activo' => (bool) $u['activo'],
                    'creado' => date('d/m/Y', strtotime($u['created_at'])),
                ];
            }, $rows);

            echo json_encode(['ok' => true, 'usuarios' => $out]);
            break;

        case 'create':
            $nombre = trim($_POST['nombre'] ?? '');
            $rol = trim($_POST['rol'] ?? '');
            $clave = (string) ($_POST['clave'] ?? '');

            if ($nombre === '' || !in_array($rol, ROLES_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Completa el nombre y elige un rol válido.']);
                break;
            }
            if (strlen($clave) < 4) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La clave debe tener al menos 4 caracteres.']);
                break;
            }

            // El nombre + rol deben ser únicos dentro del taller (así se identifica en el Paso 2 del login).
            $stmt = $pdo->prepare(
                "SELECT id FROM `{$prefix}usuarios` WHERE taller_id = :t AND nombre = :n AND rol = :r LIMIT 1"
            );
            $stmt->execute([':t' => $tallerId, ':n' => $nombre, ':r' => $rol]);
            if ($stmt->fetch()) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Ya existe un usuario con ese nombre y ese rol.']);
                break;
            }

            $stmt = $pdo->prepare(
                "INSERT INTO `{$prefix}usuarios` (taller_id, nombre, rol, clave_hash, activo)
                 VALUES (:t, :n, :r, :h, 1)"
            );
            $stmt->execute([
                ':t' => $tallerId, ':n' => $nombre, ':r' => $rol,
                ':h' => password_hash($clave, PASSWORD_DEFAULT),
            ]);

            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
            break;

        case 'update':
            $id = (int) ($_POST['id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $rol = trim($_POST['rol'] ?? '');

            if ($nombre === '' || !in_array($rol, ROLES_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Completa el nombre y elige un rol válido.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}usuarios` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado.']);
                break;
            }

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}usuarios` SET nombre = :n, rol = :r WHERE id = :id AND taller_id = :t"
            );
            $stmt->execute([':n' => $nombre, ':r' => $rol, ':id' => $id, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        case 'cambiar_clave':
            $id = (int) ($_POST['id'] ?? 0);
            $clave = (string) ($_POST['clave'] ?? '');

            if (strlen($clave) < 4) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La clave debe tener al menos 4 caracteres.']);
                break;
            }

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}usuarios` SET clave_hash = :h WHERE id = :id AND taller_id = :t"
            );
            $stmt->execute([':h' => password_hash($clave, PASSWORD_DEFAULT), ':id' => $id, ':t' => $tallerId]);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado.']);
                break;
            }

            echo json_encode(['ok' => true]);
            break;

        case 'toggle_activo':
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT activo, rol FROM `{$prefix}usuarios` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $u = $stmt->fetch();
            if (!$u) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado.']);
                break;
            }

            $nuevoEstado = $u['activo'] ? 0 : 1;

            // No se puede desactivar al último Administrador activo del taller.
            if ($u['rol'] === 'admin' && $nuevoEstado === 0) {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM `{$prefix}usuarios` WHERE taller_id = :t AND rol = 'admin' AND activo = 1 AND id != :id"
                );
                $stmt->execute([':t' => $tallerId, ':id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => 'No puedes desactivar al único Administrador activo del taller.']);
                    break;
                }
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}usuarios` SET activo = :a WHERE id = :id AND taller_id = :t");
            $stmt->execute([':a' => $nuevoEstado, ':id' => $id, ':t' => $tallerId]);

            echo json_encode(['ok' => true, 'activo' => (bool) $nuevoEstado]);
            break;

        case 'delete':
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT rol FROM `{$prefix}usuarios` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $u = $stmt->fetch();
            if (!$u) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado.']);
                break;
            }

            if ($u['rol'] === 'admin') {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM `{$prefix}usuarios` WHERE taller_id = :t AND rol = 'admin' AND id != :id"
                );
                $stmt->execute([':t' => $tallerId, ':id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => 'No puedes eliminar al único Administrador del taller.']);
                    break;
                }
            }

            $stmt = $pdo->prepare("DELETE FROM `{$prefix}usuarios` WHERE id = :id AND taller_id = :t");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
}
