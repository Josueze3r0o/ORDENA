<?php
/**
 * ============================================================
 *  ORDENA — API de configuración de marca del Dealer
 * ============================================================
 *  Conecta lo que el Dealer configura en su panel (fondo del
 *  login, logo del login, logo del panel) con lo que
 *  realmente se muestra en login.php.
 *
 *  Acciones:
 *    GET  ?action=get                 → configuración actual
 *    POST action=update_fondo         → cambia el fondo del login
 *    POST action=update_logo_login    → cambia el logo del login (base64)
 *    POST action=update_logo_panel    → cambia el logo del panel Dealer (base64)
 *    POST action=update_logo_landing  → cambia el logo del sitio público (base64)
 *    POST action=save_preferencias    → tema, idioma, moneda de referencia
 *    POST action=save_precios         → precios de referencia por plan
 *    POST action=save_notificaciones  → preferencias de notificación
 *    POST action=save_orden_tarjetas  → orden de las tarjetas arrastrables
 *    POST action=save_paypal          → activar/desactivar y configurar
 *                                        el botón de Donar por PayPal
 *    POST action=save_smtp            → configurar el envío de correo
 *                                        real por SMTP (Gmail, etc.)
 *    POST action=test_smtp            → enviar un correo de prueba con
 *                                        la configuración SMTP guardada
 *    GET  ?action=fondos_list         → lista los fondos personalizados
 *                                        subidos para el login
 *    POST action=fondos_upload        → sube un fondo personalizado nuevo
 *    POST action=fondos_delete        → elimina un fondo personalizado
 *
 *  Requiere sesión de Dealer (ver dealer-login.php). Si no hay
 *  sesión activa, responde 401 y no realiza ningún cambio.
 * ============================================================
 */

require_once __DIR__ . '/../includes/auth.php';
ordena_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$configFile = __DIR__ . '/../config.php';
if (!file_exists($configFile)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'ORDENA no está instalado.']);
    exit;
}
require_once $configFile;
require_once __DIR__ . '/../includes/mailer.php';

$dealerSesion = $_SESSION['ordena_dealer'] ?? null;
if (!$dealerSesion) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión de Dealer no iniciada.']);
    exit;
}
$dealerId = (int) $dealerSesion['id'];

$prefix = ORDENA_DB_PREFIX;
$action = $_GET['action'] ?? $_POST['action'] ?? 'get';

const FONDOS_VALIDOS = [
    'azul', 'noche', 'aurora', 'atardecer',
    'oceano', 'nebulosa', 'esmeralda', 'magma',
    'medianoche', 'ciber', 'boreal', 'grafito'
];
const MAX_FONDO_BYTES = 6 * 1024 * 1024; // 6 MB — los fondos pesan más que un logo

try {
    $pdo = ordena_db();

    /*
     * Compatibilidad con instalaciones actualizadas desde versiones anteriores.
     * El instalador nuevo ya incluye estas estructuras, pero una instalación
     * existente puede no haber ejecutado nuevamente el schema.sql.
     */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$prefix}fondos_login` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `nombre` VARCHAR(100) NOT NULL,
            `archivo` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $columnaFondo = $pdo->query(
        "SHOW COLUMNS FROM `{$prefix}dealers` LIKE 'fondo_login_personalizado_id'"
    )->fetch();
    if (!$columnaFondo) {
        $pdo->exec(
            "ALTER TABLE `{$prefix}dealers`
             ADD COLUMN `fondo_login_personalizado_id` INT UNSIGNED DEFAULT NULL"
        );
    }

    $columnaLogoLanding = $pdo->query(
        "SHOW COLUMNS FROM `{$prefix}dealers` LIKE 'logo_landing'"
    )->fetch();
    if (!$columnaLogoLanding) {
        $pdo->exec(
            "ALTER TABLE `{$prefix}dealers` ADD COLUMN `logo_landing` LONGTEXT DEFAULT NULL AFTER `logo_login`"
        );
    }

    switch ($action) {

        case 'get_logos':
            $stmt = $pdo->prepare(
                "SELECT logo_panel, logo_login, logo_landing
                 FROM `{$prefix}dealers` WHERE id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $dealerId]);
            $logos = $stmt->fetch();
            if (!$logos) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'No se encontró la cuenta del Dealer.']);
                break;
            }
            echo json_encode(['ok' => true, 'logos' => $logos], JSON_UNESCAPED_SLASHES);
            break;

        case 'get_theme':
            $stmt = $pdo->prepare("SELECT tema FROM `{$prefix}dealers` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $dealerId]);
            $temaGuardado = $stmt->fetchColumn();
            if ($temaGuardado === false) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'No se encontró la cuenta del Dealer.']);
                break;
            }
            echo json_encode(['ok' => true, 'tema' => $temaGuardado === 'oscuro' ? 'oscuro' : 'claro']);
            break;

        case 'update_theme':
            $tema = ($_POST['tema'] ?? '') === 'oscuro' ? 'oscuro' : 'claro';
            $stmt = $pdo->prepare("UPDATE `{$prefix}dealers` SET tema = :tema WHERE id = :id");
            $stmt->execute([':tema' => $tema, ':id' => $dealerId]);
            $check = $pdo->prepare("SELECT tema FROM `{$prefix}dealers` WHERE id = :id LIMIT 1");
            $check->execute([':id' => $dealerId]);
            if ($check->fetchColumn() !== $tema) {
                throw new RuntimeException('El tema no pudo verificarse después de guardarlo.');
            }
            echo json_encode(['ok' => true, 'tema' => $tema]);
            break;

        case 'get':
            $stmt = $pdo->prepare(
                "SELECT fondo_login, moneda_referencia, idioma, tema,
                        precio_starter, precio_basico, precio_pro, precio_ilimitado,
                        notif_cupo, notif_demo, notif_resumen, orden_tarjetas_json,
                        paypal_donar_activo, paypal_donar_correo, paypal_donar_monto, paypal_donar_moneda,
                        smtp_activo, smtp_host, smtp_puerto, smtp_usuario, smtp_remitente,
                        (smtp_clave IS NOT NULL AND smtp_clave != '') AS smtp_clave_configurada,
                        fondo_login_personalizado_id
                 FROM `{$prefix}dealers` WHERE id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $dealerId]);
            echo json_encode(['ok' => true, 'dealer' => $stmt->fetch()]);
            break;

        case 'update_fondo':
            $personalizadoId = (int) ($_POST['fondo_personalizado_id'] ?? 0);

            if ($personalizadoId > 0) {
                // Confirma que el fondo personalizado exista antes de activarlo.
                $stmt = $pdo->prepare("SELECT id FROM `{$prefix}fondos_login` WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $personalizadoId]);
                if (!$stmt->fetch()) {
                    http_response_code(404);
                    echo json_encode(['ok' => false, 'error' => 'Ese fondo personalizado ya no existe.']);
                    break;
                }
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}dealers` SET fondo_login_personalizado_id = :p WHERE id = :id"
                );
                $stmt->execute([':p' => $personalizadoId, ':id' => $dealerId]);
                echo json_encode(['ok' => true, 'fondo_personalizado_id' => $personalizadoId]);
                break;
            }

            $fondo = trim($_POST['fondo_login'] ?? '');
            if (!in_array($fondo, FONDOS_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Fondo no válido.']);
                break;
            }
            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET fondo_login = :f, fondo_login_personalizado_id = NULL WHERE id = :id"
            );
            $stmt->execute([':f' => $fondo, ':id' => $dealerId]);
            echo json_encode(['ok' => true, 'fondo_login' => $fondo]);
            break;

        case 'fondos_list':
            $stmt = $pdo->query("SELECT id, nombre, archivo FROM `{$prefix}fondos_login` ORDER BY created_at DESC");
            echo json_encode(['ok' => true, 'fondos' => $stmt->fetchAll()]);
            break;

        case 'fondos_upload':
            if (empty($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No se recibió ninguna imagen válida.']);
                break;
            }
            $archivo = $_FILES['archivo'];
            $nombre = trim($_POST['nombre'] ?? '') ?: 'Fondo personalizado';

            if ($archivo['size'] > MAX_FONDO_BYTES) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen supera los 6 MB. Usa una versión más liviana.']);
                break;
            }

            $info = @getimagesize($archivo['tmp_name']);
            $mimeAExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            if ($info === false || !isset($mimeAExt[$info['mime']])) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El archivo no es una imagen válida (usa JPG, PNG, GIF o WEBP).']);
                break;
            }
            $ext = $mimeAExt[$info['mime']];

            $dirRelativo = 'uploads/fondos';
            $dirAbsoluto = __DIR__ . '/../' . $dirRelativo;
            if (!is_dir($dirAbsoluto)) {
                if (!@mkdir($dirAbsoluto, 0755, true) && !is_dir($dirAbsoluto)) {
                    http_response_code(500);
                    echo json_encode(['ok' => false, 'error' => 'No se pudo crear la carpeta uploads/fondos. Revisa los permisos de escritura del hosting.']);
                    break;
                }
            }
            if (!is_writable($dirAbsoluto)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'La carpeta uploads/fondos no tiene permisos de escritura en el hosting.']);
                break;
            }
            $nombreArchivo = 'fondo_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
            $rutaRelativa = "{$dirRelativo}/{$nombreArchivo}";

            if (!move_uploaded_file($archivo['tmp_name'], __DIR__ . '/../' . $rutaRelativa)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la imagen en el servidor.']);
                break;
            }

            $stmt = $pdo->prepare("INSERT INTO `{$prefix}fondos_login` (nombre, archivo) VALUES (:n, :a)");
            $stmt->execute([':n' => $nombre, ':a' => $rutaRelativa]);

            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'archivo' => $rutaRelativa]);
            break;

        case 'fondos_delete':
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT archivo FROM `{$prefix}fondos_login` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $fondo = $stmt->fetch();
            if (!$fondo) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Fondo no encontrado.']);
                break;
            }

            // Si era el fondo activo, se vuelve al degradado "azul" por defecto para no dejar el login roto.
            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET fondo_login = 'azul', fondo_login_personalizado_id = NULL
                 WHERE fondo_login_personalizado_id = :id"
            );
            $stmt->execute([':id' => $id]);

            $stmt = $pdo->prepare("DELETE FROM `{$prefix}fondos_login` WHERE id = :id");
            $stmt->execute([':id' => $id]);

            $rutaAbsoluta = __DIR__ . '/../' . $fondo['archivo'];
            if (file_exists($rutaAbsoluta)) {
                @unlink($rutaAbsoluta);
            }

            echo json_encode(['ok' => true]);
            break;

        case 'update_logo_login':
            $logo = $_POST['logo'] ?? '';
            if ($logo === '' || strpos($logo, 'data:image/') !== 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Imagen no válida.']);
                break;
            }
            if (strlen($logo) > 900000) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen es demasiado pesada. Usa un logo más simple o de menor resolución.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}dealers` SET logo_login = :l WHERE id = :id");
            $stmt->execute([':l' => $logo, ':id' => $dealerId]);
            $check = $pdo->prepare("SELECT logo_login FROM `{$prefix}dealers` WHERE id = :id LIMIT 1");
            $check->execute([':id' => $dealerId]);
            $guardado = $check->fetchColumn();
            if (!is_string($guardado) || !hash_equals(hash('sha256', $logo), hash('sha256', $guardado))) {
                throw new RuntimeException('El logo del login no pudo verificarse después de guardarlo.');
            }
            echo json_encode(['ok' => true, 'logo' => $guardado]);
            break;

        case 'update_logo_panel':
            $logo = $_POST['logo'] ?? '';
            if ($logo === '' || strpos($logo, 'data:image/') !== 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Imagen no válida.']);
                break;
            }
            if (strlen($logo) > 900000) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen es demasiado pesada. Usa un logo más simple o de menor resolución.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}dealers` SET logo_panel = :l WHERE id = :id");
            $stmt->execute([':l' => $logo, ':id' => $dealerId]);
            $check = $pdo->prepare("SELECT logo_panel FROM `{$prefix}dealers` WHERE id = :id LIMIT 1");
            $check->execute([':id' => $dealerId]);
            $guardado = $check->fetchColumn();
            if (!is_string($guardado) || !hash_equals(hash('sha256', $logo), hash('sha256', $guardado))) {
                throw new RuntimeException('El logo del panel no pudo verificarse después de guardarlo.');
            }
            echo json_encode(['ok' => true, 'logo' => $guardado]);
            break;

        case 'update_logo_landing':
            $logo = $_POST['logo'] ?? '';
            if ($logo === '' || strpos($logo, 'data:image/') !== 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Imagen no válida.']);
                break;
            }
            if (strlen($logo) > 900000) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La imagen es demasiado pesada. Usa un logo más simple o de menor resolución.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}dealers` SET logo_landing = :l WHERE id = :id");
            $stmt->execute([':l' => $logo, ':id' => $dealerId]);
            $check = $pdo->prepare("SELECT logo_landing FROM `{$prefix}dealers` WHERE id = :id LIMIT 1");
            $check->execute([':id' => $dealerId]);
            $guardado = $check->fetchColumn();
            if (!is_string($guardado) || !hash_equals(hash('sha256', $logo), hash('sha256', $guardado))) {
                throw new RuntimeException('El logo del sitio web no pudo verificarse después de guardarlo.');
            }
            echo json_encode(['ok' => true, 'logo' => $guardado]);
            break;

        case 'save_preferencias':
            $tema = ($_POST['tema'] ?? 'claro') === 'oscuro' ? 'oscuro' : 'claro';
            $idioma = trim($_POST['idioma'] ?? 'es');
            $moneda = trim($_POST['moneda_referencia'] ?? 'USD');
            if (!in_array($moneda, ['USD', 'EUR', 'COP', 'PEN', 'MXN'], true)) $moneda = 'USD';

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET tema = :tema, idioma = :idioma, moneda_referencia = :moneda WHERE id = :id"
            );
            $stmt->execute([':tema' => $tema, ':idioma' => $idioma, ':moneda' => $moneda, ':id' => $dealerId]);
            echo json_encode(['ok' => true, 'tema' => $tema, 'idioma' => $idioma, 'moneda_referencia' => $moneda]);
            break;

        case 'save_precios':
            $precios = [];
            foreach (['starter', 'basico', 'pro', 'ilimitado'] as $plan) {
                $val = (float) ($_POST['precio_' . $plan] ?? 0);
                if ($val < 0) $val = 0;
                $precios[$plan] = $val;
            }
            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET precio_starter = :s, precio_basico = :b,
                        precio_pro = :p, precio_ilimitado = :i WHERE id = :id"
            );
            $stmt->execute([
                ':s' => $precios['starter'], ':b' => $precios['basico'],
                ':p' => $precios['pro'], ':i' => $precios['ilimitado'], ':id' => $dealerId,
            ]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_notificaciones':
            $cupo = !empty($_POST['notif_cupo']) ? 1 : 0;
            $demo = !empty($_POST['notif_demo']) ? 1 : 0;
            $resumen = !empty($_POST['notif_resumen']) ? 1 : 0;

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET notif_cupo = :c, notif_demo = :d, notif_resumen = :r WHERE id = :id"
            );
            $stmt->execute([':c' => $cupo, ':d' => $demo, ':r' => $resumen, ':id' => $dealerId]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_orden_tarjetas':
            $orden = $_POST['orden'] ?? '[]';
            json_decode($orden); // valida que sea JSON válido
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Formato de orden no válido.']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE `{$prefix}dealers` SET orden_tarjetas_json = :o WHERE id = :id");
            $stmt->execute([':o' => $orden, ':id' => $dealerId]);
            echo json_encode(['ok' => true]);
            break;

        case 'save_paypal':
            $activo = !empty($_POST['activo']) ? 1 : 0;
            $correo = trim($_POST['correo'] ?? '');
            $monto = (float) ($_POST['monto'] ?? 0);
            $moneda = trim($_POST['moneda'] ?? 'EUR');
            if (!in_array($moneda, ['EUR', 'USD', 'COP', 'PEN', 'MXN'], true)) $moneda = 'EUR';

            if ($activo && ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL))) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Escribe un correo de PayPal válido para poder activar el botón.']);
                break;
            }
            if ($activo && $monto <= 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El monto del cobro debe ser mayor a cero.']);
                break;
            }

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}dealers` SET paypal_donar_activo = :a, paypal_donar_correo = :c,
                        paypal_donar_monto = :m, paypal_donar_moneda = :mo WHERE id = :id"
            );
            $stmt->execute([
                ':a' => $activo, ':c' => $correo !== '' ? $correo : null,
                ':m' => $monto > 0 ? $monto : 5.00, ':mo' => $moneda, ':id' => $dealerId,
            ]);
            echo json_encode(['ok' => true, 'activo' => (bool) $activo, 'correo' => $correo, 'monto' => $monto, 'moneda' => $moneda]);
            break;

        case 'save_smtp':
            $activo = !empty($_POST['activo']) ? 1 : 0;
            $host = trim($_POST['host'] ?? '');
            $puerto = (int) ($_POST['puerto'] ?? 587);
            $usuarioSmtp = trim($_POST['usuario'] ?? '');
            $claveSmtp = (string) ($_POST['clave'] ?? '');
            $remitente = trim($_POST['remitente'] ?? '') ?: $usuarioSmtp;

            if ($activo && ($host === '' || $usuarioSmtp === '')) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Completa al menos el servidor y el usuario para activar el envío por SMTP.']);
                break;
            }

            // Si dejan la clave en blanco, se conserva la que ya estaba guardada
            // (para no obligar a re-escribirla cada vez que se cambia otro campo).
            if ($claveSmtp !== '') {
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}dealers` SET smtp_activo = :a, smtp_host = :h, smtp_puerto = :p,
                            smtp_usuario = :u, smtp_clave = :c, smtp_remitente = :r WHERE id = :id"
                );
                $stmt->execute([
                    ':a' => $activo, ':h' => $host, ':p' => $puerto, ':u' => $usuarioSmtp,
                    ':c' => ordena_smtp_clave_encrypt($claveSmtp), ':r' => $remitente, ':id' => $dealerId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}dealers` SET smtp_activo = :a, smtp_host = :h, smtp_puerto = :p,
                            smtp_usuario = :u, smtp_remitente = :r WHERE id = :id"
                );
                $stmt->execute([
                    ':a' => $activo, ':h' => $host, ':p' => $puerto, ':u' => $usuarioSmtp,
                    ':r' => $remitente, ':id' => $dealerId,
                ]);
            }

            echo json_encode(['ok' => true]);
            break;

        case 'test_smtp':
            $correoPrueba = trim($_POST['correo'] ?? '');
            if ($correoPrueba === '' || !filter_var($correoPrueba, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Escribe un correo válido para la prueba.']);
                break;
            }

            $stmt = $pdo->prepare(
                "SELECT smtp_host, smtp_puerto, smtp_usuario, smtp_clave, smtp_remitente
                 FROM `{$prefix}dealers` WHERE id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $dealerId]);
            $smtp = $stmt->fetch();

            if (!$smtp || empty($smtp['smtp_host']) || empty($smtp['smtp_usuario']) || empty($smtp['smtp_clave'])) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Primero guarda tu configuración SMTP completa (servidor, usuario y clave).']);
                break;
            }

            [$enviado, $motivo] = ordena_smtp_enviar([
                'host'      => $smtp['smtp_host'],
                'puerto'    => (int) $smtp['smtp_puerto'],
                'usuario'   => $smtp['smtp_usuario'],
                'clave'     => ordena_smtp_clave_decrypt($smtp['smtp_clave']),
                'remitente' => $smtp['smtp_remitente'] ?: $smtp['smtp_usuario'],
            ], $correoPrueba, 'ORDENA — correo de prueba', '<p style="font-family:sans-serif;">✅ Si estás leyendo esto, tu configuración SMTP de ORDENA funciona correctamente.</p>');

            if ($enviado) {
                echo json_encode(['ok' => true]);
            } else {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $motivo ?: 'No se pudo enviar el correo de prueba.']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
}
