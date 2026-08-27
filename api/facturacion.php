<?php
/**
 * ============================================================
 *  ORDENA — API de Facturación (Panel del Dealer)
 * ============================================================
 *  Acciones:
 *    GET  ?action=list             → listado real de facturas
 *    POST action=marcar_pagado     → marca una factura como pagada
 *
 *  Las facturas se generan automáticamente (ver api/talleres.php,
 *  acción update_plan) cuando un taller pasa de DEMO a un plan
 *  pagado — no hay generación manual en esta primera versión.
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

if (empty($_SESSION['ordena_dealer'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión de Dealer no iniciada.']);
    exit;
}

$prefix = ORDENA_DB_PREFIX;
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'list':
            $stmt = $pdo->query(
                "SELECT f.id, f.taller_id, f.plan, f.monto, f.moneda, f.estado,
                        f.fecha_vencimiento, f.fecha_pago, t.nombre AS taller_nombre
                 FROM `{$prefix}facturas` f
                 JOIN `{$prefix}talleres` t ON t.id = f.taller_id
                 ORDER BY f.fecha_vencimiento DESC"
            );
            $rows = $stmt->fetchAll();

            $out = array_map(function ($f) {
                return [
                    'id'                => (int) $f['id'],
                    'tallerId'          => (int) $f['taller_id'],
                    'nombre'            => $f['taller_nombre'],
                    'plan'              => $f['plan'],
                    'montoUSD'          => (float) $f['monto'],
                    'vence'             => date('d/m/Y', strtotime($f['fecha_vencimiento'])),
                    'estado'            => $f['estado'],
                ];
            }, $rows);

            echo json_encode(['ok' => true, 'facturas' => $out]);
            break;

        case 'marcar_pagado':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}facturas` SET estado = 'pagado', fecha_pago = NOW() WHERE id = :id"
            );
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Factura no encontrada.']);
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
