<?php
/**
 * ============================================================
 *  ORDENA — API de Talleres (creación desde el Panel del Dealer)
 * ============================================================
 *  Acciones:
 *    POST action=create → crea un taller + su usuario
 *                          Administrador inicial, listos para
 *                          entrar por login.php
 *
 *  Requiere sesión de Dealer (ver dealer-login.php). Si no hay
 *  sesión activa, responde 401 y no realiza ningún cambio.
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
require_once __DIR__ . '/../includes/totp.php';
require_once __DIR__ . '/../includes/mailer.php';

if (empty($_SESSION['ordena_dealer'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión de Dealer no iniciada.']);
    exit;
}

$prefix = ORDENA_DB_PREFIX;
$action = $_GET['action'] ?? $_POST['action'] ?? 'create';

const TIPOS_NEGOCIO_VALIDOS = ['moviles', 'computadoras', 'ambos', 'automotriz', 'electro', 'otro'];

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'create':
            $nombre = trim($_POST['nombre'] ?? '');
            $tipoNegocio = trim($_POST['tipo_negocio'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $clave = (string) ($_POST['clave'] ?? '');
            $claveConfirm = (string) ($_POST['clave_confirm'] ?? '');

            if ($nombre === '' || $correo === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El nombre del taller y el correo son obligatorios.']);
                break;
            }
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $nombre)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El nombre del taller solo puede tener letras sin acentos, números, guion (-) o guion bajo (_), sin espacios.']);
                break;
            }
            if (!in_array($tipoNegocio, TIPOS_NEGOCIO_VALIDOS, true)) {
                $tipoNegocio = 'otro';
            }
            if (strlen($clave) < 6) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.']);
                break;
            }
            if ($clave !== $claveConfirm) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Las contraseñas no coinciden.']);
                break;
            }

            // Evitar dos talleres con el mismo nombre o correo (login.php busca por ambos).
            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}talleres` WHERE nombre = :n LIMIT 1");
            $stmt->execute([':n' => $nombre]);
            if ($stmt->fetch()) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Ya existe un taller con ese nombre.']);
                break;
            }
            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}talleres` WHERE correo = :c LIMIT 1");
            $stmt->execute([':c' => $correo]);
            if ($stmt->fetch()) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Ya existe un taller con ese correo.']);
                break;
            }

            $secret2fa = ordena_totp_generate_secret();

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}talleres`
                        (nombre, tipo_negocio, correo, plan, ordenes_limite, estado,
                         clave_empresa_hash, secret_2fa, wizard_completado, demo_expira_en)
                     VALUES
                        (:nombre, :tipo, :correo, 'demo', 10, 'activo',
                         :clave_hash, :secret_2fa, 0, DATE_ADD(NOW(), INTERVAL 7 DAY))"
                );
                $stmt->execute([
                    ':nombre'     => $nombre,
                    ':tipo'       => $tipoNegocio,
                    ':correo'     => $correo,
                    ':clave_hash' => password_hash($clave, PASSWORD_DEFAULT),
                    ':secret_2fa' => $secret2fa,
                ]);
                $tallerId = (int) $pdo->lastInsertId();

                // Usuario Administrador inicial, con la misma contraseña que la
                // empresa: así el Dealer solo tiene que comunicar una clave.
                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}usuarios` (taller_id, nombre, rol, clave_hash, activo)
                     VALUES (:taller_id, 'Administrador', 'admin', :clave_hash, 1)"
                );
                $stmt->execute([
                    ':taller_id'  => $tallerId,
                    ':clave_hash' => password_hash($clave, PASSWORD_DEFAULT),
                ]);

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            $codigoActual = ordena_totp_code($secret2fa);

            // Envía el correo de bienvenida con las credenciales de acceso.
            // Si el envío falla (hosting sin sendmail configurado, etc.), no
            // se revierte la creación del taller — solo se avisa en la
            // respuesta para que el Dealer pueda compartir los datos manualmente.
            $correoHtml = ordena_email_credenciales_html($nombre, $correo, $clave, $secret2fa, $codigoActual);
            $correoEnviado = ordena_enviar_correo($correo, 'Bienvenido a ORDENA — tus datos de acceso', $correoHtml);

            echo json_encode([
                'ok' => true,
                'taller' => [
                    'id'          => $tallerId,
                    'nombre'      => $nombre,
                    'tipo'        => $tipoNegocio,
                    'plan'        => 'demo',
                    'estado'      => 'activo',
                    'ordenesUsadas' => 0,
                    'ordenesLimite' => 10,
                ],
                'credenciales' => [
                    'secret_2fa'     => $secret2fa,
                    'codigo_actual'  => $codigoActual,
                    'usuario_nombre' => 'Administrador',
                    'usuario_rol'    => 'admin',
                    'qr_uri'         => ordena_totp_provisioning_uri($secret2fa, $correo),
                ],
                'correo_enviado' => $correoEnviado,
            ]);
            break;

        /* ---------------------------------------------------
         * Listar todos los talleres reales (Panel del Dealer)
         * ------------------------------------------------- */
        case 'list':
            $stmt = $pdo->query(
                "SELECT id, nombre, tipo_negocio, plan, estado, ordenes_limite,
                        ordenes_usadas_mes, demo_expira_en, created_at
                 FROM `{$prefix}talleres` ORDER BY created_at DESC"
            );
            $rows = $stmt->fetchAll();

            $tipoLabels = [
                'moviles' => 'Reparación de teléfonos móviles', 'computadoras' => 'Reparación de computadoras',
                'ambos' => 'Ambos (computadoras y móviles)', 'automotriz' => 'Taller automotriz',
                'electro' => 'Reparación de TV y electrodomésticos', 'otro' => 'Otro',
            ];

            $out = array_map(function ($t) use ($tipoLabels) {
                $estadoComputado = ($t['plan'] === 'demo') ? 'demo' : (($t['estado'] === 'activo') ? 'activo' : 'inactivo');
                $vence = ($t['plan'] === 'demo' && $t['demo_expira_en'])
                    ? date('d/m/Y', strtotime($t['demo_expira_en']))
                    : '—';
                return [
                    'id'            => (int) $t['id'],
                    'nombre'        => $t['nombre'],
                    'tipo'          => $tipoLabels[$t['tipo_negocio']] ?? $t['tipo_negocio'],
                    'plan'          => $t['plan'],
                    'estado'        => $estadoComputado,
                    'ordenesUsadas' => (int) $t['ordenes_usadas_mes'],
                    'ordenesLimite' => ($t['plan'] === 'ilimitado') ? 'Ilimitado' : (int) $t['ordenes_limite'],
                    'fecha'         => date('d/m/Y', strtotime($t['created_at'])),
                    'vence'         => $vence,
                ];
            }, $rows);

            echo json_encode(['ok' => true, 'talleres' => $out]);
            break;

        /* ---------------------------------------------------
         * Eliminar uno o varios talleres (borra en cascada
         * clientes, órdenes, inventario, etc. de ese taller)
         * ------------------------------------------------- */
        case 'delete':
            $idsRaw = $_POST['ids'] ?? $_POST['id'] ?? '';
            $ids = array_filter(array_map('intval', explode(',', (string) $idsRaw)));

            if (empty($ids)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No se especificó ningún taller para eliminar.']);
                break;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM `{$prefix}talleres` WHERE id IN ({$placeholders})");
            $stmt->execute(array_values($ids));

            echo json_encode(['ok' => true, 'eliminados' => $stmt->rowCount()]);
            break;

        /* ---------------------------------------------------
         * Activar / desactivar un taller
         * ------------------------------------------------- */
        case 'update_estado':
            $id = (int) ($_POST['id'] ?? 0);
            $estado = trim($_POST['estado'] ?? '');

            if (!in_array($estado, ['activo', 'inactivo'], true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Estado no válido.']);
                break;
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET estado = :e WHERE id = :id");
            $stmt->execute([':e' => $estado, ':id' => $id]);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            echo json_encode(['ok' => true, 'estado' => $estado]);
            break;

        /* ---------------------------------------------------
         * Cambiar el plan de un taller (conserva sus datos)
         * ------------------------------------------------- */
        case 'update_plan':
            $id = (int) ($_POST['id'] ?? 0);
            $plan = trim($_POST['plan'] ?? '');

            $limitesPorPlan = [
                'demo' => 10, 'starter' => 30, 'basico' => 100, 'pro' => 300, 'ilimitado' => 999999999,
            ];
            $stmt = $pdo->query(
                "SELECT precio_starter, precio_basico, precio_pro, precio_ilimitado
                 FROM `{$prefix}dealers` ORDER BY id ASC LIMIT 1"
            );
            $preciosDealer = $stmt->fetch();
            $preciosPorPlan = [
                'starter'   => (float) ($preciosDealer['precio_starter'] ?? 15),
                'basico'    => (float) ($preciosDealer['precio_basico'] ?? 30),
                'pro'       => (float) ($preciosDealer['precio_pro'] ?? 60),
                'ilimitado' => (float) ($preciosDealer['precio_ilimitado'] ?? 120),
            ];
            if (!array_key_exists($plan, $limitesPorPlan)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Plan no válido.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT plan FROM `{$prefix}talleres` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $planAnterior = $stmt->fetchColumn();

            // Al cambiar de plan, el límite vuelve al de ese plan (los paquetes extra
            // comprados sobre el plan anterior no se arrastran al nuevo). Si el nuevo
            // plan es demo, se le dan 7 días desde hoy; si sale de demo, se limpia la fecha.
            if ($plan === 'demo') {
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}talleres` SET plan = :p, ordenes_limite = :lim,
                            demo_expira_en = DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE id = :id"
                );
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE `{$prefix}talleres` SET plan = :p, ordenes_limite = :lim,
                            demo_expira_en = NULL WHERE id = :id"
                );
            }
            $stmt->execute([':p' => $plan, ':lim' => $limitesPorPlan[$plan], ':id' => $id]);

            // Si el taller sale de DEMO hacia un plan pagado, se genera su primera
            // factura (pendiente, vence a 30 días) — el Dealer la marca pagada cuando corresponda.
            if ($planAnterior === 'demo' && $plan !== 'demo') {
                $stmtFactura = $pdo->prepare(
                    "INSERT INTO `{$prefix}facturas` (taller_id, plan, monto, moneda, estado, fecha_vencimiento)
                     VALUES (:id, :plan, :monto, 'USD', 'pendiente', DATE_ADD(NOW(), INTERVAL 30 DAY))"
                );
                $stmtFactura->execute([':id' => $id, ':plan' => $plan, ':monto' => $preciosPorPlan[$plan]]);
            }

            if ($stmt->rowCount() === 0 && !$pdo->query("SELECT id FROM `{$prefix}talleres` WHERE id = " . (int) $id)->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            echo json_encode(['ok' => true, 'plan' => $plan, 'ordenesLimite' => ($plan === 'ilimitado') ? 'Ilimitado' : $limitesPorPlan[$plan]]);
            break;

        /* ---------------------------------------------------
         * Sumar o restar cupo de órdenes (paquetes extra)
         * ------------------------------------------------- */
        case 'update_limite':
            $id = (int) ($_POST['id'] ?? 0);
            $delta = (int) ($_POST['delta'] ?? 0);

            $stmt = $pdo->prepare("SELECT plan, ordenes_limite FROM `{$prefix}talleres` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $t = $stmt->fetch();
            if (!$t) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }
            if ($t['plan'] === 'ilimitado') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Este plan no tiene límite numérico que ajustar.']);
                break;
            }

            $limitesPorPlan = ['demo' => 10, 'starter' => 30, 'basico' => 100, 'pro' => 300];
            $cupoBase = $limitesPorPlan[$t['plan']] ?? 0;
            $nuevoLimite = (int) $t['ordenes_limite'] + $delta;

            if ($nuevoLimite < $cupoBase) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No se puede bajar del cupo base de su plan (' . $cupoBase . ' órdenes).']);
                break;
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET ordenes_limite = :l WHERE id = :id");
            $stmt->execute([':l' => $nuevoLimite, ':id' => $id]);

            echo json_encode(['ok' => true, 'ordenesLimite' => $nuevoLimite]);
            break;

        /* ---------------------------------------------------
         * Regenerar la clave de empresa de un taller
         * ------------------------------------------------- */
        case 'regenerar_clave':
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT nombre, correo FROM `{$prefix}talleres` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $t = $stmt->fetch();
            if (!$t) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            // Clave nueva, legible y fácil de compartir (evita caracteres confusos como 0/O, 1/l).
            $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
            $nuevaClave = '';
            for ($i = 0; $i < 10; $i++) {
                $nuevaClave .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }

            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET clave_empresa_hash = :h WHERE id = :id");
            $stmt->execute([':h' => password_hash($nuevaClave, PASSWORD_DEFAULT), ':id' => $id]);

            $correoHtml = ordena_email_clave_regenerada_html($t['nombre'], $t['correo'], $nuevaClave);
            $correoEnviado = ordena_enviar_correo($t['correo'], 'ORDENA — tu clave de empresa fue actualizada', $correoHtml);

            echo json_encode([
                'ok' => true,
                'nombre' => $t['nombre'],
                'correo' => $t['correo'],
                'nueva_clave' => $nuevaClave,
                'correo_enviado' => $correoEnviado,
            ]);
            break;

        /* ---------------------------------------------------
         * Resetear el secreto 2FA de un taller
         * ------------------------------------------------- */
        case 'resetear_2fa':
            $id = (int) ($_POST['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT nombre, correo FROM `{$prefix}talleres` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $t = $stmt->fetch();
            if (!$t) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Taller no encontrado.']);
                break;
            }

            $nuevoSecret = ordena_totp_generate_secret();
            $stmt = $pdo->prepare("UPDATE `{$prefix}talleres` SET secret_2fa = :s WHERE id = :id");
            $stmt->execute([':s' => $nuevoSecret, ':id' => $id]);

            $codigoActual = ordena_totp_code($nuevoSecret);
            $correoHtml = ordena_email_2fa_reseteado_html($t['nombre'], $t['correo'], $nuevoSecret, $codigoActual);
            $correoEnviado = ordena_enviar_correo($t['correo'], 'ORDENA — tu verificación en dos pasos fue reseteada', $correoHtml);

            echo json_encode([
                'ok' => true,
                'nombre' => $t['nombre'],
                'correo' => $t['correo'],
                'secret_2fa' => $nuevoSecret,
                'codigo_actual' => $codigoActual,
                'correo_enviado' => $correoEnviado,
                'qr_uri' => ordena_totp_provisioning_uri($nuevoSecret, $t['correo']),
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
}
