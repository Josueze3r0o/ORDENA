<?php
/**
 * ============================================================
 *  ORDENA — API de configuración del taller
 * ============================================================
 *  Acciones (parámetro "action"):
 *    GET  ?action=get                  → datos completos del taller
 *    POST action=set_moneda            → cambia la moneda de operación
 *    POST action=update_datos          → teléfono, correo, dirección, slogan
 *    POST action=update_apariencia     → tema (claro/oscuro), idioma
 *    POST action=update_terminos       → texto de términos y condiciones
 *    POST action=update_hoja           → color del documento + bloques
 *    POST action=upload_logo           → sube el logo del panel o de la hoja
 *    POST action=complete_wizard       → guarda todo el asistente de
 *                                         bienvenida y lo marca como
 *                                         completado (una sola vez;
 *                                         fija el tipo de negocio,
 *                                         que después queda bloqueado)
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

const MONEDAS_VALIDAS = ['USD', 'EUR', 'COP', 'PEN', 'MXN'];
const TIPOS_NEGOCIO_VALIDOS = ['moviles', 'computadoras', 'ambos', 'automotriz', 'electro', 'otro'];
const TEMAS_VALIDOS = ['claro', 'oscuro'];

try {
    $pdo = ordena_db();

    switch ($action) {

        /* ---------------------------------------------------
         * Datos completos del taller (para precargar Configuración)
         * ------------------------------------------------- */
        case 'get':
            $stmt = $pdo->prepare(
                "SELECT nombre, tipo_negocio, telefono, correo, direccion, slogan,
                        logo_panel, logo_hoja, moneda, zona_horaria, tema, idioma,
                        color_documento, bloques_hoja_json, checklist_estado_json,
                        terminos_condiciones, wizard_completado
                 FROM `{$prefix}talleres` WHERE id = :t LIMIT 1"
            );
            $stmt->execute([':t' => $tallerId]);
            $taller = $stmt->fetch();

            if (!$taller) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            // El botón de Donar es una configuración del Dealer (aplica a todos los talleres por igual),
            // no del propio taller — se lee de la cuenta del Dealer sin requerir su sesión.
            $stmtDealer = $pdo->query(
                "SELECT paypal_donar_activo, paypal_donar_correo, paypal_donar_monto, paypal_donar_moneda
                 FROM `{$prefix}dealers` ORDER BY id ASC LIMIT 1"
            );
            $dealerPaypal = $stmtDealer->fetch();

            echo json_encode([
                'ok' => true,
                'taller' => $taller,
                'usuario_nombre' => $usuario['nombre'] ?? '',
                'usuario_rol' => $usuario['rol'] ?? '',
                'paypal_donar_activo' => $dealerPaypal ? (bool) $dealerPaypal['paypal_donar_activo'] : false,
                'paypal_donar_correo' => $dealerPaypal ? $dealerPaypal['paypal_donar_correo'] : null,
                'paypal_donar_monto' => $dealerPaypal ? $dealerPaypal['paypal_donar_monto'] : null,
                'paypal_donar_moneda' => $dealerPaypal ? $dealerPaypal['paypal_donar_moneda'] : 'EUR',
            ]);
            break;

        /* ---------------------------------------------------
         * Moneda de operación
         * ------------------------------------------------- */
        case 'set_moneda':
            $moneda = strtoupper(trim($_POST['moneda'] ?? ''));

            if (!in_array($moneda, MONEDAS_VALIDAS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Moneda no válida.']);
                break;
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET moneda = :m WHERE id = :t");
            $stmt->execute([':m' => $moneda, ':t' => $tallerId]);

            echo json_encode(['ok' => true, 'moneda' => $moneda]);
            break;

        /* ---------------------------------------------------
         * Datos de contacto (teléfono, correo, dirección, slogan)
         * ------------------------------------------------- */
        case 'update_datos':
            $telefono = trim($_POST['telefono'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $slogan = trim($_POST['slogan'] ?? '');

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}talleres`
                 SET telefono = :tel, correo = :correo, direccion = :dir, slogan = :slogan
                 WHERE id = :t"
            );
            $stmt->execute([
                ':tel' => $telefono, ':correo' => $correo, ':dir' => $direccion,
                ':slogan' => $slogan, ':t' => $tallerId,
            ]);

            echo json_encode(['ok' => true]);
            break;

        /* ---------------------------------------------------
         * Apariencia: tema e idioma
         * ------------------------------------------------- */
        case 'update_apariencia':
            $tema = trim($_POST['tema'] ?? 'claro');
            $idioma = trim($_POST['idioma'] ?? 'es');

            if (!in_array($tema, TEMAS_VALIDOS, true)) $tema = 'claro';

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET tema = :tema, idioma = :idioma WHERE id = :t");
            $stmt->execute([':tema' => $tema, ':idioma' => $idioma, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        /* ---------------------------------------------------
         * Términos y condiciones (mismo texto que sale en la orden impresa)
         * ------------------------------------------------- */
        case 'update_terminos':
            $texto = trim($_POST['terminos_condiciones'] ?? '');

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET terminos_condiciones = :tc WHERE id = :t");
            $stmt->execute([':tc' => $texto, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        /* ---------------------------------------------------
         * Hoja de impresión: color del documento + bloques activos/orden
         * ------------------------------------------------- */
        case 'update_hoja':
            $color = trim($_POST['color_documento'] ?? '#1261F5');
            $bloquesJson = $_POST['bloques_hoja_json'] ?? '[]';

            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $color = '#1261F5';
            }
            json_decode($bloquesJson); // valida que sea JSON bien formado
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Formato de bloques no válido.']);
                break;
            }

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}talleres` SET color_documento = :c, bloques_hoja_json = :b WHERE id = :t"
            );
            $stmt->execute([':c' => $color, ':b' => $bloquesJson, ':t' => $tallerId]);

            echo json_encode(['ok' => true]);
            break;

        /* ---------------------------------------------------
         * Subir logo del panel o de la hoja de servicio
         * ------------------------------------------------- */
        case 'upload_logo':
            $tipo = $_POST['tipo'] ?? '';
            if (!in_array($tipo, ['panel', 'hoja'], true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Tipo de logo no válido.']);
                break;
            }
            if (empty($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No se recibió ningún archivo válido.']);
                break;
            }

            $archivo = $_FILES['archivo'];
            $extensionesPermitidas = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
            $extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));

            if (!array_key_exists($extension, $extensionesPermitidas)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Formato no permitido. Usa PNG, JPG, WEBP o SVG.']);
                break;
            }
            if ($archivo['size'] > 2 * 1024 * 1024) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen no puede pesar más de 2MB.']);
                break;
            }

            $dirTaller = __DIR__ . "/../uploads/talleres/{$tallerId}";
            if (!is_dir($dirTaller)) {
                mkdir($dirTaller, 0755, true);
            }

            $nombreArchivo = 'logo_' . $tipo . '_' . time() . '.' . $extension;
            $rutaDestino = $dirTaller . '/' . $nombreArchivo;
            $rutaPublica = "uploads/talleres/{$tallerId}/{$nombreArchivo}";

            if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.']);
                break;
            }

            $columna = $tipo === 'panel' ? 'logo_panel' : 'logo_hoja';
            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET `{$columna}` = :ruta WHERE id = :t");
            $stmt->execute([':ruta' => $rutaPublica, ':t' => $tallerId]);

            echo json_encode(['ok' => true, 'url' => $rutaPublica]);
            break;

        /* ---------------------------------------------------
         * Guardar el asistente de bienvenida (una sola vez)
         * ------------------------------------------------- */
        case 'complete_wizard':
            $stmt = $pdo->prepare("SELECT wizard_completado FROM `{$prefix}talleres` WHERE id = :t LIMIT 1");
            $stmt->execute([':t' => $tallerId]);
            $yaCompletado = (bool) $stmt->fetchColumn();

            $tipoNegocio = trim($_POST['tipo_negocio'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $slogan = trim($_POST['slogan'] ?? '');
            $moneda = strtoupper(trim($_POST['moneda'] ?? 'USD'));
            $zonaHoraria = trim($_POST['zona_horaria'] ?? 'America/Mexico_City');
            $checklistJson = $_POST['checklist_estado_json'] ?? '[]';
            $terminos = trim($_POST['terminos_condiciones'] ?? '');

            if (!in_array($moneda, MONEDAS_VALIDAS, true)) $moneda = 'USD';
            json_decode($checklistJson);
            if (json_last_error() !== JSON_ERROR_NONE) $checklistJson = '[]';

            // El tipo de negocio solo se fija la primera vez; luego queda bloqueado.
            if ($yaCompletado) {
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}talleres`
                     SET telefono = :tel, direccion = :dir, slogan = :slogan,
                         moneda = :moneda, zona_horaria = :zona,
                         checklist_estado_json = :checklist, terminos_condiciones = :terminos
                     WHERE id = :t"
                );
                $stmt->execute([
                    ':tel' => $telefono, ':dir' => $direccion, ':slogan' => $slogan,
                    ':moneda' => $moneda, ':zona' => $zonaHoraria,
                    ':checklist' => $checklistJson, ':terminos' => $terminos, ':t' => $tallerId,
                ]);
            } else {
                if (!in_array($tipoNegocio, TIPOS_NEGOCIO_VALIDOS, true)) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => 'Selecciona un tipo de negocio válido.']);
                    break;
                }
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}talleres`
                     SET tipo_negocio = :tipo, telefono = :tel, direccion = :dir, slogan = :slogan,
                         moneda = :moneda, zona_horaria = :zona,
                         checklist_estado_json = :checklist, terminos_condiciones = :terminos,
                         wizard_completado = 1
                     WHERE id = :t"
                );
                $stmt->execute([
                    ':tipo' => $tipoNegocio, ':tel' => $telefono, ':dir' => $direccion, ':slogan' => $slogan,
                    ':moneda' => $moneda, ':zona' => $zonaHoraria,
                    ':checklist' => $checklistJson, ':terminos' => $terminos, ':t' => $tallerId,
                ]);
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
