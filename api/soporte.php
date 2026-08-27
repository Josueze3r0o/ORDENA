<?php
/**
 * ============================================================
 *  ORDENA — API de Soporte (tickets)
 * ============================================================
 *  Usado por dos lados:
 *    - El TALLER (sesión de usuario real): crea tickets, ve y
 *      responde SOLO los suyos.
 *    - El DEALER (sin sesión propia todavía, ver nota de
 *      seguridad abajo): ve y responde TODOS los tickets.
 *
 *  Acciones:
 *    GET  ?action=list                → lista tickets (propios si
 *                                        hay sesión de taller, todos si no)
 *    GET  ?action=get&id=X            → detalle + mensajes
 *    POST action=crear                → el taller abre un ticket nuevo
 *    POST action=responder            → agrega un mensaje al hilo
 *    POST action=cambiar_estado       → cambia abierto/proceso/resuelto
 *
 *  Requiere: sesión de taller para el lado taller, o sesión de
 *  Dealer (ver dealer-login.php) cuando no hay sesión de taller.
 *  Si no hay ninguna de las dos, responde 401.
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

$prefix = ORDENA_DB_PREFIX;
$usuarioTaller = $_SESSION['ordena_usuario'] ?? null;
$tallerId = $usuarioTaller ? (int) $usuarioTaller['taller_id'] : null;

// Si no hay sesión de taller, esto se está usando desde el Panel del
// Dealer — en ese caso sí exigimos su propia sesión.
if (!$tallerId && empty($_SESSION['ordena_dealer'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

const PRIORIDADES_VALIDAS = ['alta', 'media', 'baja'];
const ESTADOS_TICKET_VALIDOS = ['abierto', 'proceso', 'resuelto'];

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'list':
            $sql = "SELECT t.id, t.taller_id, t.asunto, t.categoria, t.prioridad, t.estado, t.created_at, t.updated_at,
                           tl.nombre AS taller_nombre,
                           (SELECT tm.mensaje FROM `{$prefix}ticket_mensajes` tm WHERE tm.ticket_id=t.id ORDER BY tm.created_at DESC, tm.id DESC LIMIT 1) AS ultimo_mensaje,
                           (SELECT tm.de FROM `{$prefix}ticket_mensajes` tm WHERE tm.ticket_id=t.id ORDER BY tm.created_at DESC, tm.id DESC LIMIT 1) AS ultimo_de
                    FROM `{$prefix}tickets_soporte` t
                    JOIN `{$prefix}talleres` tl ON tl.id = t.taller_id";
            $params = [];
            if ($tallerId) {
                $sql .= " WHERE t.taller_id = :taller_id";
                $params[':taller_id'] = $tallerId;
            }
            $sql .= " ORDER BY t.updated_at DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $out = array_map(function ($t) {
                return [
                    'id'        => (int) $t['id'],
                    'tallerId'  => (int) $t['taller_id'],
                    'taller'    => $t['taller_nombre'],
                    'asunto'    => $t['asunto'],
                    'categoria' => $t['categoria'],
                    'prioridad' => $t['prioridad'],
                    'estado'    => $t['estado'],
                    'fecha'     => date('d/m/Y', strtotime($t['created_at'])),
                    'actualizado' => date('d/m/Y H:i', strtotime($t['updated_at'])),
                    'ultimoMensaje' => $t['ultimo_mensaje'] ?? '',
                    'ultimoDe' => $t['ultimo_de'] ?? '',
                ];
            }, $rows);

            echo json_encode(['ok' => true, 'tickets' => $out]);
            break;

        case 'get':
            $id = (int) ($_GET['id'] ?? 0);
            $sql = "SELECT t.*, tl.nombre AS taller_nombre
                    FROM `{$prefix}tickets_soporte` t
                    JOIN `{$prefix}talleres` tl ON tl.id = t.taller_id
                    WHERE t.id = :id";
            $params = [':id' => $id];
            if ($tallerId) {
                $sql .= " AND t.taller_id = :taller_id";
                $params[':taller_id'] = $tallerId;
            }
            $stmt = $pdo->prepare($sql . " LIMIT 1");
            $stmt->execute($params);
            $ticket = $stmt->fetch();

            if (!$ticket) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Ticket no encontrado.']);
                break;
            }

            $stmt = $pdo->prepare(
                "SELECT de, mensaje, created_at FROM `{$prefix}ticket_mensajes`
                 WHERE ticket_id = :id ORDER BY created_at ASC"
            );
            $stmt->execute([':id' => $id]);
            $mensajes = $stmt->fetchAll();

            echo json_encode(['ok' => true, 'ticket' => [
                'id'        => (int) $ticket['id'],
                'tallerId'  => (int) $ticket['taller_id'],
                'taller'    => $ticket['taller_nombre'],
                'asunto'    => $ticket['asunto'],
                'categoria' => $ticket['categoria'],
                'prioridad' => $ticket['prioridad'],
                'estado'    => $ticket['estado'],
                'fecha'     => date('d/m/Y', strtotime($ticket['created_at'])),
            ], 'mensajes' => array_map(function ($m) {
                return [
                    'de'     => $m['de'],
                    'texto'  => $m['mensaje'],
                    'fecha'  => date('d/m/Y H:i', strtotime($m['created_at'])),
                ];
            }, $mensajes)]);
            break;

        case 'crear':
            if (!$tallerId) {
                http_response_code(401);
                echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.']);
                break;
            }
            $asunto = trim($_POST['asunto'] ?? '');
            $categoria = trim($_POST['categoria'] ?? '');
            $prioridad = trim($_POST['prioridad'] ?? 'media');
            $mensaje = trim($_POST['mensaje'] ?? '');

            if ($asunto === '' || $mensaje === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El asunto y el mensaje son obligatorios.']);
                break;
            }
            if (!in_array($prioridad, PRIORIDADES_VALIDAS, true)) $prioridad = 'media';

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}tickets_soporte` (taller_id, asunto, categoria, prioridad, estado)
                     VALUES (:taller_id, :asunto, :categoria, :prioridad, 'abierto')"
                );
                $stmt->execute([
                    ':taller_id' => $tallerId, ':asunto' => $asunto,
                    ':categoria' => $categoria !== '' ? $categoria : 'General', ':prioridad' => $prioridad,
                ]);
                $ticketId = (int) $pdo->lastInsertId();

                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}ticket_mensajes` (ticket_id, de, mensaje) VALUES (:id, 'taller', :msg)"
                );
                $stmt->execute([':id' => $ticketId, ':msg' => $mensaje]);

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            echo json_encode(['ok' => true, 'ticketId' => $ticketId]);
            break;

        case 'responder':
            $id = (int) ($_POST['id'] ?? 0);
            $mensaje = trim($_POST['mensaje'] ?? '');
            if ($mensaje === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Escribe un mensaje antes de enviarlo.']);
                break;
            }

            // Verifica que el ticket exista (y, si es el taller quien responde, que sea suyo).
            $sql = "SELECT id, estado, taller_id FROM `{$prefix}tickets_soporte` WHERE id = :id";
            $params = [':id' => $id];
            if ($tallerId) {
                $sql .= " AND taller_id = :taller_id";
                $params[':taller_id'] = $tallerId;
            }
            $stmt = $pdo->prepare($sql . " LIMIT 1");
            $stmt->execute($params);
            $ticket = $stmt->fetch();
            if (!$ticket) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Ticket no encontrado.']);
                break;
            }

            $de = $tallerId ? 'taller' : 'dealer';

            $stmt = $pdo->prepare(
                "INSERT INTO `{$prefix}ticket_mensajes` (ticket_id, de, mensaje) VALUES (:id, :de, :msg)"
            );
            $stmt->execute([':id' => $id, ':de' => $de, ':msg' => $mensaje]);

            // Si responde el Dealer y el ticket seguía "abierto", pasa automáticamente a "en proceso".
            if ($de === 'dealer' && $ticket['estado'] === 'abierto') {
                $pdo->prepare("UPDATE `{$prefix}tickets_soporte` SET estado = 'proceso' WHERE id = :id")
                    ->execute([':id' => $id]);
            } else {
                $pdo->prepare("UPDATE `{$prefix}tickets_soporte` SET updated_at = NOW() WHERE id = :id")
                    ->execute([':id' => $id]);
            }

            echo json_encode(['ok' => true]);
            break;

        case 'cambiar_estado':
            $id = (int) ($_POST['id'] ?? 0);
            $estado = trim($_POST['estado'] ?? '');
            if (!in_array($estado, ESTADOS_TICKET_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Estado no válido.']);
                break;
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}tickets_soporte` SET estado = :e WHERE id = :id");
            $stmt->execute([':e' => $estado, ':id' => $id]);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Ticket no encontrado.']);
                break;
            }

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
