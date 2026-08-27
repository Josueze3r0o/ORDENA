<?php
/**
 * ============================================================
 *  ORDENA — API de Órdenes de trabajo
 * ============================================================
 *  Todas las consultas quedan acotadas al taller de la sesión
 *  actual. Acciones (parámetro "action"):
 *
 *    GET  ?action=list&estado=&q=       → listado / filtro / búsqueda
 *    GET  ?action=get&id=X              → detalle completo de una orden
 *    GET  ?action=tecnicos              → usuarios asignables (admin/técnico)
 *    POST action=create                 → crea una orden nueva
 *    POST action=update_estado          → cambia el estado de una orden
 *    POST action=update_tecnico         → reasigna el técnico
 *    POST action=add_nota               → agrega un apunte al historial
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
$usuarioId = (int) $usuario['id'];
$prefix = ORDENA_DB_PREFIX;
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

const ESTADOS_VALIDOS = ['diagnostico', 'presupuesto', 'esperando_repuesto', 'reparacion', 'listo', 'entregado'];
const ESTADO_LABELS = [
    'diagnostico'         => 'En diagnóstico',
    'presupuesto'         => 'Presupuesto enviado',
    'esperando_repuesto'  => 'Esperando repuesto',
    'reparacion'          => 'En reparación',
    'listo'               => 'Listo para retirar',
    'entregado'           => 'Entregado',
];

function orden_historial_add(PDO $pdo, string $prefix, int $ordenId, int $usuarioId, string $nota): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO `{$prefix}orden_historial` (orden_id, usuario_id, nota) VALUES (:o, :u, :n)"
    );
    $stmt->execute([':o' => $ordenId, ':u' => $usuarioId, ':n' => $nota]);
}

try {
    $pdo = ordena_db();

    switch ($action) {

        /* ---------------------------------------------------
         * Listar / filtrar / buscar órdenes del taller actual
         * ------------------------------------------------- */
        case 'list':
            $estado = trim($_GET['estado'] ?? '');
            $q = trim($_GET['q'] ?? '');

            $sql = "SELECT o.id, o.codigo, o.equipo_tipo, o.equipo_modelo, o.estado,
                           o.total_presupuesto, o.moneda, o.fecha_recepcion,
                           o.foto_inicial, o.foto_final,
                           c.nombre AS cliente_nombre, c.telefono AS cliente_telefono,
                           u.nombre AS tecnico_nombre
                    FROM `{$prefix}ordenes` o
                    JOIN `{$prefix}clientes` c ON c.id = o.cliente_id
                    LEFT JOIN `{$prefix}usuarios` u ON u.id = o.tecnico_id
                    WHERE o.taller_id = :taller_id";
            $params = [':taller_id' => $tallerId];

            if ($estado !== '' && $estado !== 'todas') {
                $sql .= " AND o.estado = :estado";
                $params[':estado'] = $estado;
            }
            if ($q !== '') {
                $sql .= " AND (c.nombre LIKE :q OR o.codigo LIKE :q OR o.equipo_modelo LIKE :q)";
                $params[':q'] = '%' . $q . '%';
            }
            $sql .= " ORDER BY o.created_at DESC LIMIT 300";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $out = array_map(function ($o) {
                return [
                    'id'       => (int) $o['id'],
                    'code'     => $o['codigo'],
                    'cliente'  => $o['cliente_nombre'],
                    'telefono' => $o['cliente_telefono'],
                    'equipo'   => $o['equipo_modelo'],
                    'tecnico'  => $o['tecnico_nombre'] ?: 'Sin asignar',
                    'estado'   => $o['estado'],
                    'estado_label' => ESTADO_LABELS[$o['estado']] ?? $o['estado'],
                    'total'    => $o['total_presupuesto'] > 0 ? number_format((float) $o['total_presupuesto'], 2) . ' ' . $o['moneda'] : '—',
                    'fecha'    => date('d/m/Y', strtotime($o['fecha_recepcion'])),
                    'fotos'    => ['antes' => !empty($o['foto_inicial']), 'despues' => !empty($o['foto_final'])],
                    'fotos_urls' => ['antes' => $o['foto_inicial'] ?: '', 'despues' => $o['foto_final'] ?: ''],
                ];
            }, $rows);

            echo json_encode(['ok' => true, 'ordenes' => $out]);
            break;

        /* ---------------------------------------------------
         * Detalle completo de una orden
         * ------------------------------------------------- */
        case 'get':
            $id = (int) ($_GET['id'] ?? 0);

            $stmt = $pdo->prepare(
                "SELECT o.*, c.nombre AS cliente_nombre, c.documento AS cliente_documento,
                        c.telefono AS cliente_telefono, c.codigo_cliente,
                        u.nombre AS tecnico_nombre
                 FROM `{$prefix}ordenes` o
                 JOIN `{$prefix}clientes` c ON c.id = o.cliente_id
                 LEFT JOIN `{$prefix}usuarios` u ON u.id = o.tecnico_id
                 WHERE o.id = :id AND o.taller_id = :taller_id LIMIT 1"
            );
            $stmt->execute([':id' => $id, ':taller_id' => $tallerId]);
            $orden = $stmt->fetch();

            if (!$orden) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT * FROM `{$prefix}orden_items` WHERE orden_id = :id ORDER BY id ASC");
            $stmt->execute([':id' => $id]);
            $items = $stmt->fetchAll();

            $stmt = $pdo->prepare(
                "SELECT h.nota, h.created_at, u.nombre AS usuario_nombre
                 FROM `{$prefix}orden_historial` h
                 LEFT JOIN `{$prefix}usuarios` u ON u.id = h.usuario_id
                 WHERE h.orden_id = :id ORDER BY h.created_at ASC"
            );
            $stmt->execute([':id' => $id]);
            $historial = $stmt->fetchAll();

            $orden['estado_label'] = ESTADO_LABELS[$orden['estado']] ?? $orden['estado'];
            $orden['checklist'] = $orden['checklist_recepcion_json'] ? json_decode($orden['checklist_recepcion_json'], true) : [];

            echo json_encode(['ok' => true, 'orden' => $orden, 'items' => $items, 'historial' => $historial]);
            break;

        /* ---------------------------------------------------
         * Usuarios asignables como técnico (admin o técnico)
         * ------------------------------------------------- */
        case 'tecnicos':
            $stmt = $pdo->prepare(
                "SELECT id, nombre, rol FROM `{$prefix}usuarios`
                 WHERE taller_id = :t AND rol IN ('admin','tecnico') AND activo = 1
                 ORDER BY nombre ASC"
            );
            $stmt->execute([':t' => $tallerId]);
            echo json_encode(['ok' => true, 'tecnicos' => $stmt->fetchAll()]);
            break;

        /* ---------------------------------------------------
         * Crear una orden nueva
         * ------------------------------------------------- */
        case 'create':
            $clienteId = (int) ($_POST['cliente_id'] ?? 0);
            $equipoTipo = trim($_POST['equipo_tipo'] ?? '');
            $equipoModelo = trim($_POST['equipo_modelo'] ?? '');
            $falla = trim($_POST['falla'] ?? '');
            $notasTecnico = trim($_POST['notas_tecnico'] ?? '');
            $checklistJson = $_POST['checklist'] ?? '[]';
            $itemsJson = $_POST['items'] ?? '[]';

            if ($clienteId <= 0 || $equipoModelo === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Selecciona un cliente e ingresa al menos el modelo del equipo.']);
                break;
            }

            // El cliente debe pertenecer a este taller.
            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}clientes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $clienteId, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El cliente seleccionado no es válido.']);
                break;
            }

            $items = json_decode($itemsJson, true);
            if (!is_array($items)) $items = [];
            $total = 0.0;
            $itemsLimpios = [];
            foreach ($items as $it) {
                $concepto = trim($it['concepto'] ?? '');
                $cantidad = max(1, (int) ($it['cantidad'] ?? 1));
                $precio = (float) ($it['precio_unitario'] ?? 0);
                $inventarioId = !empty($it['inventario_id']) ? (int) $it['inventario_id'] : null;
                if ($concepto === '') continue;
                $subtotal = $cantidad * $precio;
                $total += $subtotal;
                $itemsLimpios[] = [$concepto, $cantidad, $precio, $subtotal, $inventarioId];
            }

            // Si alguna línea viene de un repuesto real del inventario, valida que haya stock suficiente
            // ANTES de crear nada (para no dejar una orden a medias por falta de stock).
            foreach ($itemsLimpios as [$concepto, $cantidad, , , $inventarioId]) {
                if ($inventarioId === null) continue;
                $stmt = $pdo->prepare(
                    "SELECT nombre, stock FROM `{$prefix}inventario` WHERE id = :id AND taller_id = :t AND tipo = 'repuesto' LIMIT 1"
                );
                $stmt->execute([':id' => $inventarioId, ':t' => $tallerId]);
                $rep = $stmt->fetch();
                if (!$rep) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => "El repuesto \"{$concepto}\" ya no existe en el inventario."]);
                    exit;
                }
                if ((int) $rep['stock'] < $cantidad) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => "No hay stock suficiente de \"{$rep['nombre']}\" ({$rep['stock']} disponible)."]);
                    exit;
                }
            }

            // Moneda de operación del taller.
            $stmt = $pdo->prepare("SELECT moneda FROM `{$prefix}talleres` WHERE id = :t LIMIT 1");
            $stmt->execute([':t' => $tallerId]);
            $moneda = $stmt->fetchColumn() ?: 'USD';

            // Código correlativo por taller y año: OS-2026-000001, OS-2026-000002, ...
            $anio = date('Y');
            $stmt = $pdo->prepare(
                "SELECT codigo FROM `{$prefix}ordenes`
                 WHERE taller_id = :t AND codigo LIKE :pat ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([':t' => $tallerId, ':pat' => "OS-{$anio}-%"]);
            $last = $stmt->fetchColumn();
            $nextNum = 1;
            if ($last && preg_match('/(\d+)$/', $last, $m)) {
                $nextNum = ((int) $m[1]) + 1;
            }
            $codigo = "OS-{$anio}-" . str_pad((string) $nextNum, 6, '0', STR_PAD_LEFT);

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}ordenes`
                        (taller_id, codigo, cliente_id, equipo_tipo, equipo_modelo, falla,
                         checklist_recepcion_json, notas_tecnico, estado, total_presupuesto,
                         moneda, fecha_recepcion)
                     VALUES
                        (:taller_id, :codigo, :cliente_id, :equipo_tipo, :equipo_modelo, :falla,
                         :checklist, :notas, 'diagnostico', :total, :moneda, NOW())"
                );
                $stmt->execute([
                    ':taller_id'     => $tallerId,
                    ':codigo'        => $codigo,
                    ':cliente_id'    => $clienteId,
                    ':equipo_tipo'   => $equipoTipo,
                    ':equipo_modelo' => $equipoModelo,
                    ':falla'         => $falla,
                    ':checklist'     => $checklistJson,
                    ':notas'         => $notasTecnico,
                    ':total'         => $total,
                    ':moneda'        => $moneda,
                ]);
                $ordenId = (int) $pdo->lastInsertId();

                if ($itemsLimpios) {
                    $stmtItem = $pdo->prepare(
                        "INSERT INTO `{$prefix}orden_items` (orden_id, inventario_id, concepto, cantidad, precio_unitario, subtotal)
                         VALUES (:o, :inv, :c, :cant, :precio, :sub)"
                    );
                    $stmtStock = $pdo->prepare(
                        "UPDATE `{$prefix}inventario` SET stock = stock - :cant WHERE id = :id AND taller_id = :t"
                    );
                    foreach ($itemsLimpios as [$concepto, $cantidad, $precio, $subtotal, $inventarioId]) {
                        $stmtItem->execute([
                            ':o' => $ordenId, ':inv' => $inventarioId, ':c' => $concepto, ':cant' => $cantidad,
                            ':precio' => $precio, ':sub' => $subtotal,
                        ]);
                        if ($inventarioId !== null) {
                            $stmtStock->execute([':cant' => $cantidad, ':id' => $inventarioId, ':t' => $tallerId]);
                        }
                    }
                }

                orden_historial_add($pdo, $prefix, $ordenId, $usuarioId, 'Equipo recibido y orden creada');

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            echo json_encode(['ok' => true, 'orden' => ['id' => $ordenId, 'codigo' => $codigo]]);
            break;

        /* ---------------------------------------------------
         * Cambiar el estado de una orden
         * ------------------------------------------------- */
        case 'update_estado':
            $id = (int) ($_POST['id'] ?? 0);
            $estado = trim($_POST['estado'] ?? '');

            if (!in_array($estado, ESTADOS_VALIDOS, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Estado no válido.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT estado FROM `{$prefix}ordenes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $actual = $stmt->fetchColumn();
            if ($actual === false) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            $pdo->beginTransaction();
            try {
                if ($estado === 'entregado' && $actual !== 'entregado') {
                    $stmt = $pdo->prepare(
                        "UPDATE `{$prefix}ordenes` SET estado = :e, fecha_cierre = NOW() WHERE id = :id"
                    );
                    $stmt->execute([':e' => $estado, ':id' => $id]);
                    // El cupo del plan se cuenta cuando la orden se cierra (se entrega), no al crearla.
                    $pdo->prepare(
                        "UPDATE `{$prefix}talleres` SET ordenes_usadas_mes = ordenes_usadas_mes + 1 WHERE id = :t"
                    )->execute([':t' => $tallerId]);
                } else {
                    $stmt = $pdo->prepare("UPDATE `{$prefix}ordenes` SET estado = :e WHERE id = :id");
                    $stmt->execute([':e' => $estado, ':id' => $id]);
                }

                orden_historial_add($pdo, $prefix, $id, $usuarioId, 'Estado cambiado a "' . (ESTADO_LABELS[$estado] ?? $estado) . '"');
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            echo json_encode(['ok' => true, 'estado' => $estado, 'estado_label' => ESTADO_LABELS[$estado]]);
            break;

        /* ---------------------------------------------------
         * Reasignar el técnico de una orden
         * ------------------------------------------------- */
        case 'update_tecnico':
            $id = (int) ($_POST['id'] ?? 0);
            $tecnicoId = trim($_POST['tecnico_id'] ?? '');

            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}ordenes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            $nombreTecnico = 'Sin asignar';
            if ($tecnicoId !== '' && $tecnicoId !== '0') {
                $stmt = $pdo->prepare("SELECT nombre FROM `{$prefix}usuarios` WHERE id = :id AND taller_id = :t LIMIT 1");
                $stmt->execute([':id' => (int) $tecnicoId, ':t' => $tallerId]);
                $nombreTecnico = $stmt->fetchColumn();
                if ($nombreTecnico === false) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => 'Técnico no válido.']);
                    break;
                }
                $stmt = $pdo->prepare("UPDATE `{$prefix}ordenes` SET tecnico_id = :tec WHERE id = :id");
                $stmt->execute([':tec' => (int) $tecnicoId, ':id' => $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE `{$prefix}ordenes` SET tecnico_id = NULL WHERE id = :id");
                $stmt->execute([':id' => $id]);
            }

            orden_historial_add($pdo, $prefix, $id, $usuarioId, 'Orden reasignada a ' . $nombreTecnico);
            echo json_encode(['ok' => true, 'tecnico' => $nombreTecnico]);
            break;

        /* ---------------------------------------------------
         * Añadir un apunte al historial de la orden
         * ------------------------------------------------- */
        case 'add_nota':
            $id = (int) ($_POST['id'] ?? 0);
            $nota = trim($_POST['nota'] ?? '');

            if ($nota === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La nota no puede estar vacía.']);
                break;
            }

            $stmt = $pdo->prepare("SELECT id FROM `{$prefix}ordenes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            orden_historial_add($pdo, $prefix, $id, $usuarioId, $nota);
            echo json_encode(['ok' => true]);
            break;

        /* ---------------------------------------------------
         * Editar el presupuesto de una orden ya creada
         * (líneas de texto libre y/o repuestos reales de inventario)
         * ------------------------------------------------- */
        case 'update_items':
            $id = (int) ($_POST['id'] ?? 0);
            $itemsJson = $_POST['items'] ?? '[]';

            $stmt = $pdo->prepare("SELECT id, moneda FROM `{$prefix}ordenes` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $orden = $stmt->fetch();
            if (!$orden) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Orden no encontrada.']);
                break;
            }

            $items = json_decode($itemsJson, true);
            if (!is_array($items)) $items = [];
            $total = 0.0;
            $itemsLimpios = [];
            foreach ($items as $it) {
                $concepto = trim($it['concepto'] ?? '');
                $cantidad = max(1, (int) ($it['cantidad'] ?? 1));
                $precio = (float) ($it['precio_unitario'] ?? 0);
                $inventarioId = !empty($it['inventario_id']) ? (int) $it['inventario_id'] : null;
                if ($concepto === '') continue;
                $subtotal = $cantidad * $precio;
                $total += $subtotal;
                $itemsLimpios[] = [$concepto, $cantidad, $precio, $subtotal, $inventarioId];
            }

            $pdo->beginTransaction();
            try {
                // Primero se devuelve al inventario el stock de las líneas ANTERIORES
                // que estaban enlazadas a un repuesto real, para partir de cero.
                $stmt = $pdo->prepare(
                    "SELECT inventario_id, cantidad FROM `{$prefix}orden_items` WHERE orden_id = :id AND inventario_id IS NOT NULL"
                );
                $stmt->execute([':id' => $id]);
                $itemsAnteriores = $stmt->fetchAll();

                $stmtDevolver = $pdo->prepare(
                    "UPDATE `{$prefix}inventario` SET stock = stock + :cant WHERE id = :id AND taller_id = :t"
                );
                foreach ($itemsAnteriores as $ant) {
                    $stmtDevolver->execute([':cant' => (int) $ant['cantidad'], ':id' => (int) $ant['inventario_id'], ':t' => $tallerId]);
                }

                // Ahora sí, valida stock suficiente para el nuevo conjunto de líneas.
                foreach ($itemsLimpios as [$concepto, $cantidad, , , $inventarioId]) {
                    if ($inventarioId === null) continue;
                    $stmt = $pdo->prepare(
                        "SELECT nombre, stock FROM `{$prefix}inventario` WHERE id = :id AND taller_id = :t AND tipo = 'repuesto' LIMIT 1"
                    );
                    $stmt->execute([':id' => $inventarioId, ':t' => $tallerId]);
                    $rep = $stmt->fetch();
                    if (!$rep) {
                        throw new RuntimeException("El repuesto \"{$concepto}\" ya no existe en el inventario.");
                    }
                    if ((int) $rep['stock'] < $cantidad) {
                        throw new RuntimeException("No hay stock suficiente de \"{$rep['nombre']}\" ({$rep['stock']} disponible).");
                    }
                }

                // Reemplaza las líneas: borra las anteriores e inserta las nuevas.
                $pdo->prepare("DELETE FROM `{$prefix}orden_items` WHERE orden_id = :id")->execute([':id' => $id]);

                if ($itemsLimpios) {
                    $stmtItem = $pdo->prepare(
                        "INSERT INTO `{$prefix}orden_items` (orden_id, inventario_id, concepto, cantidad, precio_unitario, subtotal)
                         VALUES (:o, :inv, :c, :cant, :precio, :sub)"
                    );
                    $stmtDescontar = $pdo->prepare(
                        "UPDATE `{$prefix}inventario` SET stock = stock - :cant WHERE id = :id AND taller_id = :t"
                    );
                    foreach ($itemsLimpios as [$concepto, $cantidad, $precio, $subtotal, $inventarioId]) {
                        $stmtItem->execute([
                            ':o' => $id, ':inv' => $inventarioId, ':c' => $concepto, ':cant' => $cantidad,
                            ':precio' => $precio, ':sub' => $subtotal,
                        ]);
                        if ($inventarioId !== null) {
                            $stmtDescontar->execute([':cant' => $cantidad, ':id' => $inventarioId, ':t' => $tallerId]);
                        }
                    }
                }

                $pdo->prepare("UPDATE `{$prefix}ordenes` SET total_presupuesto = :total WHERE id = :id")
                    ->execute([':total' => $total, ':id' => $id]);

                orden_historial_add($pdo, $prefix, $id, $usuarioId, 'Presupuesto actualizado');

                $pdo->commit();
            } catch (RuntimeException $e) {
                $pdo->rollBack();
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
                break;
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            echo json_encode(['ok' => true, 'total' => $total, 'moneda' => $orden['moneda']]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
}
