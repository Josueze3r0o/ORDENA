<?php
/**
 * ============================================================
 *  ORDENA — API de Fotos de órdenes
 * ============================================================
 *  Sube la foto real (archivo, no base64) al recibir o al
 *  terminar el equipo, y la asocia a la orden correspondiente.
 *  A diferencia de los logos (guardados como base64 en la BD),
 *  las fotos se guardan como ARCHIVOS en disco — pueden pesar
 *  varios MB y una orden puede tener muchas a lo largo del
 *  tiempo, así que la base de datos solo guarda la ruta.
 *
 *  Acciones:
 *    POST action=subir → sube una foto (multipart/form-data)
 *                         campos: orden_id, tipo (inicial|final), foto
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

$usuario = $_SESSION['ordena_usuario'] ?? null;
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada. Vuelve a iniciar sesión.']);
    exit;
}

$tallerId = (int) $usuario['taller_id'];
$prefix = ORDENA_DB_PREFIX;
$action = $_POST['action'] ?? 'subir';

const TIPOS_FOTO_VALIDOS = ['inicial', 'final'];
const MAX_FOTO_BYTES = 5 * 1024 * 1024; // 5 MB
const MIME_A_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'subir':
            $ordenId = (int) ($_POST['orden_id'] ?? 0);
            $tipo = trim($_POST['tipo'] ?? '');

            if (!in_array($tipo, TIPOS_FOTO_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Tipo de foto no válido.']);
                break;
            }

            // La orden debe existir y pertenecer al taller de la sesión.
            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}ordenes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $ordenId, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            if (empty($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No se recibió ninguna imagen válida.']);
                break;
            }
            $archivo = $_FILES['foto'];

            if ($archivo['size'] > MAX_FOTO_BYTES) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen supera los 5 MB. Usa una foto más liviana.']);
                break;
            }

            // Verifica que sea realmente una imagen (no confiar solo en la extensión).
            $info = @getimagesize($archivo['tmp_name']);
            if ($info === false || !isset(MIME_A_EXT[$info['mime']])) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El archivo no es una imagen válida (solo JPG, PNG o WEBP).']);
                break;
            }
            $ext = MIME_A_EXT[$info['mime']];

            $dirRelativo = "uploads/ordenes/{$tallerId}";
            $dirAbsoluto = __DIR__ . '/../' . $dirRelativo;
            if (!is_dir($dirAbsoluto)) {
                mkdir($dirAbsoluto, 0755, true);
            }

            $nombreArchivo = "o{$ordenId}_{$tipo}_" . time() . ".{$ext}";
            $rutaRelativa = "{$dirRelativo}/{$nombreArchivo}";
            $rutaAbsoluta = __DIR__ . '/../' . $rutaRelativa;

            if (!move_uploaded_file($archivo['tmp_name'], $rutaAbsoluta)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la imagen en el servidor.']);
                break;
            }

            // Si ya había una foto anterior de ese mismo tipo, se borra para no acumular archivos huérfanos.
            $columna = $tipo === 'inicial' ? 'foto_inicial' : 'foto_final';
            $stmt = $pdo->prepare("SELECT `{$columna}` FROM `{$prefix}ordenes` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $ordenId]);
            $anterior = $stmt->fetchColumn();
            if ($anterior && file_exists(__DIR__ . '/../' . $anterior)) {
                @unlink(__DIR__ . '/../' . $anterior);
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}ordenes` SET `{$columna}` = :ruta WHERE id = :id");
            $stmt->execute([':ruta' => $rutaRelativa, ':id' => $ordenId]);

            echo json_encode(['ok' => true, 'ruta' => $rutaRelativa]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
}
