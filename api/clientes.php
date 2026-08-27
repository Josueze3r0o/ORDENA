<?php
/**
 * ============================================================
 *  ORDENA — API de Clientes
 * ============================================================
 *  Endpoint consumido por modulo-ordenes.html (fetch/AJAX).
 *  Todas las consultas quedan siempre acotadas al taller de la
 *  sesión actual (nunca se puede leer/escribir clientes de otro
 *  taller, ni pasando el id a mano).
 *
 *  Acciones (parámetro "action"):
 *    GET  ?action=list&q=texto   → lista/busca clientes
 *    POST action=create          → crea un cliente nuevo
 *                                   (nombre, telefono obligatorios;
 *                                    documento, correo opcionales)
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
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {
    $pdo = ordena_db();

    switch ($action) {

        /* ---------------------------------------------------
         * Listar / buscar clientes del taller actual
         * ------------------------------------------------- */
        case 'list':
            $q = trim($_GET['q'] ?? '');

            $sql = "SELECT c.id, c.codigo_cliente, c.nombre, c.documento, c.telefono, c.correo, c.created_at,
                           COUNT(o.id) AS ordenes,
                           COUNT(DISTINCT CASE WHEN o.id IS NOT NULL THEN CONCAT(COALESCE(o.equipo_tipo,''), '|', COALESCE(o.equipo_modelo,'')) END) AS equipos,
                           SUM(CASE WHEN o.estado <> 'entregado' THEN 1 ELSE 0 END) AS ordenes_activas,
                           COALESCE(SUM(o.total_presupuesto), 0) AS gastado_total,
                           MAX(o.fecha_recepcion) AS ultima_visita
                    FROM `{$prefix}clientes` c
                    LEFT JOIN `{$prefix}ordenes` o ON o.cliente_id = c.id
                    WHERE c.taller_id = :taller_id";
            $params = [':taller_id' => $tallerId];

            if ($q !== '') {
                $sql .= " AND (c.nombre LIKE :q OR c.documento LIKE :q OR c.telefono LIKE :q)";
                $params[':q'] = '%' . $q . '%';
            }
            $sql .= " GROUP BY c.id ORDER BY c.created_at DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            echo json_encode(['ok' => true, 'clientes' => $stmt->fetchAll()]);
            break;

        /* ---------------------------------------------------
         * Crear un cliente nuevo
         * ------------------------------------------------- */
        case 'create':
            $nombre    = trim($_POST['nombre'] ?? '');
            $documento = trim($_POST['documento'] ?? '');
            $telefono  = trim($_POST['telefono'] ?? '');
            $correo    = trim($_POST['correo'] ?? '');

            if ($nombre === '' || $telefono === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Nombre y teléfono son obligatorios.']);
                break;
            }

            // Deduplicación por documento de identidad dentro del mismo taller.
            if ($documento !== '') {
                $stmt = $pdo->prepare(
                    "SELECT id, codigo_cliente, nombre, documento, telefono, correo
                     FROM `{$prefix}clientes` WHERE taller_id = :t AND documento = :doc LIMIT 1"
                );
                $stmt->execute([':t' => $tallerId, ':doc' => $documento]);
                $existing = $stmt->fetch();
                if ($existing) {
                    echo json_encode(['ok' => true, 'duplicado' => true, 'cliente' => $existing]);
                    break;
                }
            }

            // Código de cliente correlativo por taller: CLI-000185, CLI-000186, ...
            $stmt = $pdo->prepare(
                "SELECT codigo_cliente FROM `{$prefix}clientes` WHERE taller_id = :t ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([':t' => $tallerId]);
            $last = $stmt->fetchColumn();
            $nextNum = 1;
            if ($last && preg_match('/(\d+)$/', $last, $m)) {
                $nextNum = ((int) $m[1]) + 1;
            }
            $codigo = 'CLI-' . str_pad((string) $nextNum, 6, '0', STR_PAD_LEFT);

            $stmt = $pdo->prepare(
                "INSERT INTO `{$prefix}clientes` (taller_id, codigo_cliente, nombre, documento, telefono, correo)
                 VALUES (:taller_id, :codigo, :nombre, :documento, :telefono, :correo)"
            );
            $stmt->execute([
                ':taller_id' => $tallerId,
                ':codigo'    => $codigo,
                ':nombre'    => $nombre,
                ':documento' => $documento !== '' ? $documento : null,
                ':telefono'  => $telefono,
                ':correo'    => $correo !== '' ? $correo : null,
            ]);

            echo json_encode(['ok' => true, 'cliente' => [
                'id'             => (int) $pdo->lastInsertId(),
                'codigo_cliente' => $codigo,
                'nombre'         => $nombre,
                'documento'      => $documento,
                'telefono'       => $telefono,
                'correo'         => $correo,
                'ordenes'        => 0,
                'ultima_visita'  => null,
            ]]);
            break;

        /* ---------------------------------------------------
         * Ficha completa de un cliente: datos + resumen + historial
         * ------------------------------------------------- */
        case 'get':
            $id = (int) ($_GET['id'] ?? 0);

            $stmt = $pdo->prepare(
                "SELECT * FROM `{$prefix}clientes` WHERE id = :id AND taller_id = :t LIMIT 1"
            );
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $cliente = $stmt->fetch();

            if (!$cliente) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Cliente no encontrado.']);
                break;
            }

            $stmt = $pdo->prepare(
                "SELECT codigo, equipo_tipo, equipo_modelo, estado, total_presupuesto, moneda, fecha_recepcion
                 FROM `{$prefix}ordenes` WHERE cliente_id = :id AND taller_id = :t
                 ORDER BY fecha_recepcion DESC"
            );
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $ordenes = $stmt->fetchAll();

            $estadoLabels = [
                'diagnostico' => 'En diagnóstico', 'presupuesto' => 'Presupuesto enviado',
                'esperando_repuesto' => 'Esperando repuesto', 'reparacion' => 'En reparación',
                'listo' => 'Listo para retirar', 'entregado' => 'Entregado',
            ];

            $gastadoTotal = 0.0;
            $ultimaVisita = null;
            $historial = array_map(function ($o) use (&$gastadoTotal, &$ultimaVisita, $estadoLabels) {
                $gastadoTotal += (float) $o['total_presupuesto'];
                if ($ultimaVisita === null || $o['fecha_recepcion'] > $ultimaVisita) $ultimaVisita = $o['fecha_recepcion'];
                return [
                    'codigo'       => $o['codigo'],
                    'equipo'       => $o['equipo_modelo'] ?: $o['equipo_tipo'],
                    'estado'       => $o['estado'],
                    'estado_label' => $estadoLabels[$o['estado']] ?? $o['estado'],
                    'total'        => (float) $o['total_presupuesto'],
                    'moneda'       => $o['moneda'],
                    'fecha'        => date('d/m/Y', strtotime($o['fecha_recepcion'])),
                ];
            }, $ordenes);

            echo json_encode(['ok' => true, 'cliente' => [
                'id'             => (int) $cliente['id'],
                'codigo_cliente' => $cliente['codigo_cliente'],
                'nombre'         => $cliente['nombre'],
                'documento'      => $cliente['documento'],
                'telefono'       => $cliente['telefono'],
                'correo'         => $cliente['correo'],
                'creado'         => date('d/m/Y', strtotime($cliente['created_at'])),
                'ordenes_totales'=> count($historial),
                'gastado_total'  => $gastadoTotal,
                'ultima_visita'  => $ultimaVisita ? date('d/m/Y', strtotime($ultimaVisita)) : '—',
            ], 'historial' => $historial]);
            break;

        /* ---------------------------------------------------
         * Editar los datos de contacto de un cliente
         * ------------------------------------------------- */
        case 'update':
            $id = (int) ($_POST['id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $documento = trim($_POST['documento'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $correo = trim($_POST['correo'] ?? '');

            if ($nombre === '' || $telefono === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Nombre y teléfono son obligatorios.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}clientes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Cliente no encontrado.']);
                break;
            }

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}clientes` SET nombre = :n, documento = :d, telefono = :t2, correo = :c
                 WHERE id = :id AND taller_id = :t"
            );
            $stmt->execute([
                ':n' => $nombre, ':d' => $documento !== '' ? $documento : null,
                ':t2' => $telefono, ':c' => $correo !== '' ? $correo : null,
                ':id' => $id, ':t' => $tallerId,
            ]);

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
