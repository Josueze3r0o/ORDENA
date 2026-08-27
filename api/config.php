<?php
/**
 * ============================================================
 *  ORDENA — API de Configuración de empresa
 * ============================================================
 *  Acciones (parámetro "action"):
 *    GET  ?action=get                → toda la configuración del taller
 *    POST action=save_datos          → teléfono, correo, dirección, slogan
 *    POST action=save_logos          → logo_panel / logo_hoja (base64)
 *    POST action=save_terminos       → términos y condiciones
 *    POST action=save_apariencia     → tema (claro/oscuro), idioma
 *    POST action=save_hoja           → color_documento, bloques_hoja_json
 *    POST action=save_checklist      → checklist_estado_json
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
$action = $_GET['action'] ?? $_POST['action'] ?? 'get';

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'get':
            $stmt = $pdo->prepare(
                "SELECT nombre, tipo_negocio, telefono, correo, direccion, slogan,
                        logo_panel, logo_hoja, moneda, zona_horaria,
                        terminos_condiciones, color_documento, bloques_hoja_json,
                        checklist_estado_json, tema, idioma
                 FROM `{$prefix}talleres` WHERE id = :t LIMIT 1"
            );
            $stmt->execute([':t' => $tallerId]);
            $taller = $stmt->fetch();

            if (!$taller) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            $taller['bloques_hoja'] = $taller['bloques_hoja_json'] ? json_decode($taller['bloques_hoja_json'], true) : null;
            $taller['checklist_estado'] = $taller['checklist_estado_json'] ? json_decode($taller['checklist_estado_json'], true) : null;

            echo json_encode(['ok' => true, 'taller' => $taller]);
            break;

        case 'save_datos':
            $telefono = trim($_POST['telefono'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $slogan = trim($_POST['slogan'] ?? '');

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}talleres` SET telefono = :tel, correo = :correo, direccion = :dir, slogan = :slogan WHERE id = :t"
            );
            $stmt->execute([':tel' => $telefono, ':correo' => $correo, ':dir' => $direccion, ':slogan' => $slogan, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        case 'save_logos':
            $logoPanel = $_POST['logo_panel'] ?? null;
            $logoHoja = $_POST['logo_hoja'] ?? null;

            $sets = [];
            $params = [':t' => $tallerId];
            if ($logoPanel !== null && $logoPanel !== '') { $sets[] = 'logo_panel = :lp'; $params[':lp'] = $logoPanel; }
            if ($logoHoja !== null && $logoHoja !== '') { $sets[] = 'logo_hoja = :lh'; $params[':lh'] = $logoHoja; }

            if ($sets) {
                $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET " . implode(', ', $sets) . " WHERE id = :t");
                $stmt->execute($params);
            }

            echo json_encode(['ok' => true]);
            break;

        case 'save_terminos':
            $texto = $_POST['terminos_condiciones'] ?? '';
            if (mb_strlen($texto) > 2000) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El texto no puede superar los 2000 caracteres.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET terminos_condiciones = :tc WHERE id = :t");
            $stmt->execute([':tc' => $texto, ':t' => $tallerId]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_apariencia':
            $tema = ($_POST['tema'] ?? 'claro') === 'oscuro' ? 'oscuro' : 'claro';
            $idioma = trim($_POST['idioma'] ?? 'es');
            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET tema = :tema, idioma = :idioma WHERE id = :t");
            $stmt->execute([':tema' => $tema, ':idioma' => $idioma, ':t' => $tallerId]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_hoja':
            $color = trim($_POST['color_documento'] ?? '#1261F5');
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) $color = '#1261F5';
            $bloques = $_POST['bloques_hoja_json'] ?? '[]';
            json_decode($bloques); // valida que sea JSON válido
            if (json_last_error() !== JSON_ERROR_NONE) $bloques = '[]';

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET color_documento = :c, bloques_hoja_json = :b WHERE id = :t");
            $stmt->execute([':c' => $color, ':b' => $bloques, ':t' => $tallerId]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_checklist':
            $checklist = $_POST['checklist_json'] ?? '[]';
            json_decode($checklist);
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Checklist inválido.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET checklist_estado_json = :c WHERE id = :t");
            $stmt->execute([':c' => $checklist, ':t' => $tallerId]);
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
