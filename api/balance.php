<?php
/**
 * ============================================================
 *  ORDENA — API de Balance y ganancias
 * ============================================================
 *  Acciones (parámetro "action"):
 *    GET  ?action=summary&period=mes|anterior|trimestre|anio
 *         → resumen financiero del período (ingresos, costos,
 *           gastos extra, ganancia neta, órdenes de mayor valor)
 *    POST action=add_gasto   → registra un gasto extra
 *
 *  El costo de repuestos se calcula solo para líneas de
 *  presupuesto enlazadas a un repuesto real del inventario
 *  (ver api/ordenes.php → create, campo inventario_id). Las
 *  líneas de texto libre (sin enlazar a inventario) no suman
 *  costo, porque no tienen un costo de proveedor conocido.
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
$action = $_GET['action'] ?? $_POST['action'] ?? 'summary';

function ordena_rango_periodo(string $period): array
{
    $hoy = new DateTime('now');
    switch ($period) {
        case 'anterior':
            $inicio = new DateTime('first day of last month');
            $fin = new DateTime('last day of last month');
            $fin->setTime(23, 59, 59);
            break;
        case 'trimestre':
            $inicio = (clone $hoy)->modify('-3 months')->setTime(0, 0, 0);
            $fin = (clone $hoy)->setTime(23, 59, 59);
            break;
        case 'anio':
            $inicio = new DateTime($hoy->format('Y') . '-01-01 00:00:00');
            $fin = (clone $hoy)->setTime(23, 59, 59);
            break;
        case 'mes':
        default:
            $inicio = new DateTime('first day of this month');
            $fin = (clone $hoy)->setTime(23, 59, 59);
    }
    return [$inicio->format('Y-m-d H:i:s'), $fin->format('Y-m-d H:i:s')];
}

function ordena_rango_anterior(string $desde, string $hasta): array
{
    $inicio = new DateTime($desde);
    $fin = new DateTime($hasta);
    $segundos = max(86400, $fin->getTimestamp() - $inicio->getTimestamp() + 1);
    $finAnterior = (clone $inicio)->modify('-1 second');
    $inicioAnterior = (clone $finAnterior)->modify('-' . ($segundos - 1) . ' seconds');
    return [$inicioAnterior->format('Y-m-d H:i:s'), $finAnterior->format('Y-m-d H:i:s')];
}

try {
    $pdo = ordena_db();

    switch ($action) {

        case 'summary':
            $period = $_GET['period'] ?? 'mes';
            [$desde, $hasta] = ordena_rango_periodo($period);

            // Ingresos por servicios: presupuesto de las órdenes recibidas en el período.
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(total_presupuesto), 0) AS total FROM `{$prefix}ordenes`
                 WHERE taller_id = :t AND fecha_recepcion BETWEEN :d AND :h"
            );
            $stmt->execute([':t' => $tallerId, ':d' => $desde, ':h' => $hasta]);
            $ingresosServicios = (float) $stmt->fetchColumn();

            // Ventas de equipos + costo de esos equipos vendidos (costo actual del ítem en inventario).
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(v.total), 0) AS ventas,
                        COALESCE(SUM(v.cantidad * COALESCE(i.costo_proveedor, 0)), 0) AS costo
                 FROM `{$prefix}ventas` v
                 LEFT JOIN `{$prefix}inventario` i ON i.id = v.inventario_id
                 WHERE v.taller_id = :t AND v.created_at BETWEEN :d AND :h"
            );
            $stmt->execute([':t' => $tallerId, ':d' => $desde, ':h' => $hasta]);
            $rowVentas = $stmt->fetch();
            $ingresosVentas = (float) $rowVentas['ventas'];
            $costoEquipos = (float) $rowVentas['costo'];

            // Costo de repuestos usados en órdenes: cantidad usada × costo actual de ese repuesto en inventario.
            // Solo cuenta líneas de presupuesto que estén enlazadas a un repuesto real (no texto libre).
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(oi.cantidad * COALESCE(i.costo_proveedor, 0)), 0) AS total
                 FROM `{$prefix}orden_items` oi
                 JOIN `{$prefix}ordenes` o ON o.id = oi.orden_id
                 LEFT JOIN `{$prefix}inventario` i ON i.id = oi.inventario_id
                 WHERE o.taller_id = :t AND oi.inventario_id IS NOT NULL
                       AND o.fecha_recepcion BETWEEN :d AND :h"
            );
            $stmt->execute([':t' => $tallerId, ':d' => $desde, ':h' => $hasta]);
            $costoRepuestos = (float) $stmt->fetchColumn();

            // Gastos extra del período.
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(monto), 0) AS total FROM `{$prefix}gastos`
                 WHERE taller_id = :t AND fecha BETWEEN :d AND :h"
            );
            $stmt->execute([':t' => $tallerId, ':d' => substr($desde, 0, 10), ':h' => substr($hasta, 0, 10)]);
            $gastosExtra = (float) $stmt->fetchColumn();

            $ingresosTotales = $ingresosServicios + $ingresosVentas;
            $costosTotales = $costoEquipos + $costoRepuestos + $gastosExtra;
            $gananciaNeta = $ingresosTotales - $costosTotales;
            $margen = $ingresosTotales > 0 ? ($gananciaNeta / $ingresosTotales) * 100 : 0;

            // Comparación real con el período inmediatamente anterior de igual duración.
            [$desdeAnterior, $hastaAnterior] = ordena_rango_anterior($desde, $hasta);
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_presupuesto),0) FROM `{$prefix}ordenes` WHERE taller_id=:t AND fecha_recepcion BETWEEN :d AND :h");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeAnterior, ':h'=>$hastaAnterior]);
            $prevServicios = (float)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(v.total),0) ventas, COALESCE(SUM(v.cantidad*COALESCE(i.costo_proveedor,0)),0) costo FROM `{$prefix}ventas` v LEFT JOIN `{$prefix}inventario` i ON i.id=v.inventario_id WHERE v.taller_id=:t AND v.created_at BETWEEN :d AND :h");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeAnterior, ':h'=>$hastaAnterior]);
            $prevVentasRow = $stmt->fetch();
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(oi.cantidad*COALESCE(i.costo_proveedor,0)),0) FROM `{$prefix}orden_items` oi JOIN `{$prefix}ordenes` o ON o.id=oi.orden_id LEFT JOIN `{$prefix}inventario` i ON i.id=oi.inventario_id WHERE o.taller_id=:t AND oi.inventario_id IS NOT NULL AND o.fecha_recepcion BETWEEN :d AND :h");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeAnterior, ':h'=>$hastaAnterior]);
            $prevRepuestos = (float)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(monto),0) FROM `{$prefix}gastos` WHERE taller_id=:t AND fecha BETWEEN :d AND :h");
            $stmt->execute([':t'=>$tallerId, ':d'=>substr($desdeAnterior,0,10), ':h'=>substr($hastaAnterior,0,10)]);
            $prevGastos = (float)$stmt->fetchColumn();
            $prevIngresos = $prevServicios + (float)$prevVentasRow['ventas'];
            $prevCostos = (float)$prevVentasRow['costo'] + $prevRepuestos + $prevGastos;
            $prevGanancia = $prevIngresos - $prevCostos;
            $prevMargen = $prevIngresos > 0 ? ($prevGanancia / $prevIngresos) * 100 : 0;

            // Órdenes de mayor valor en el período (sin costo de repuesto enlazado, se ordena por total cobrado).
            $stmt = $pdo->prepare(
                "SELECT o.codigo, o.equipo_modelo, o.total_presupuesto, o.moneda, c.nombre cliente,
                        COALESCE(SUM(oi.cantidad * COALESCE(i.costo_proveedor,0)),0) costo,
                        o.total_presupuesto - COALESCE(SUM(oi.cantidad * COALESCE(i.costo_proveedor,0)),0) ganancia
                 FROM `{$prefix}ordenes` o
                 JOIN `{$prefix}clientes` c ON c.id=o.cliente_id
                 LEFT JOIN `{$prefix}orden_items` oi ON oi.orden_id=o.id
                 LEFT JOIN `{$prefix}inventario` i ON i.id=oi.inventario_id
                 WHERE o.taller_id=:t AND o.fecha_recepcion BETWEEN :d AND :h AND o.total_presupuesto > 0
                 GROUP BY o.id, o.codigo, o.equipo_modelo, o.total_presupuesto, o.moneda, c.nombre
                 ORDER BY ganancia DESC LIMIT 5"
            );
            $stmt->execute([':t' => $tallerId, ':d' => $desde, ':h' => $hasta]);
            $topOrdenes = $stmt->fetchAll();

            // Lista de gastos del período (para el detalle en pantalla).
            $stmt = $pdo->prepare(
                "SELECT id, concepto, categoria, monto, fecha FROM `{$prefix}gastos`
                 WHERE taller_id = :t AND fecha BETWEEN :d AND :h ORDER BY fecha DESC, id DESC"
            );
            $stmt->execute([':t' => $tallerId, ':d' => substr($desde, 0, 10), ':h' => substr($hasta, 0, 10)]);
            $gastosList = $stmt->fetchAll();

            // Serie real de los últimos seis meses para el gráfico del dashboard.
            $inicioSerie = new DateTime('first day of this month 00:00:00');
            $inicioSerie->modify('-5 months');
            $meses = [];
            $cursor = clone $inicioSerie;
            $nombresMes = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
            for ($m = 0; $m < 6; $m++) {
                $clave = $cursor->format('Y-m');
                $meses[$clave] = ['mes'=>$clave, 'label'=>$nombresMes[(int)$cursor->format('n')], 'ingresos'=>0.0, 'costos'=>0.0];
                $cursor->modify('+1 month');
            }
            $desdeSerie = $inicioSerie->format('Y-m-d H:i:s');
            $hastaSerie = (new DateTime('last day of this month 23:59:59'))->format('Y-m-d H:i:s');

            $stmt = $pdo->prepare("SELECT DATE_FORMAT(fecha_recepcion,'%Y-%m') mes, COALESCE(SUM(total_presupuesto),0) total FROM `{$prefix}ordenes` WHERE taller_id=:t AND fecha_recepcion BETWEEN :d AND :h GROUP BY mes");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeSerie, ':h'=>$hastaSerie]);
            foreach ($stmt->fetchAll() as $r) if (isset($meses[$r['mes']])) $meses[$r['mes']]['ingresos'] += (float)$r['total'];

            $stmt = $pdo->prepare("SELECT DATE_FORMAT(v.created_at,'%Y-%m') mes, COALESCE(SUM(v.total),0) ingresos, COALESCE(SUM(v.cantidad*COALESCE(i.costo_proveedor,0)),0) costos FROM `{$prefix}ventas` v LEFT JOIN `{$prefix}inventario` i ON i.id=v.inventario_id WHERE v.taller_id=:t AND v.created_at BETWEEN :d AND :h GROUP BY mes");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeSerie, ':h'=>$hastaSerie]);
            foreach ($stmt->fetchAll() as $r) if (isset($meses[$r['mes']])) { $meses[$r['mes']]['ingresos'] += (float)$r['ingresos']; $meses[$r['mes']]['costos'] += (float)$r['costos']; }

            $stmt = $pdo->prepare("SELECT DATE_FORMAT(o.fecha_recepcion,'%Y-%m') mes, COALESCE(SUM(oi.cantidad*COALESCE(i.costo_proveedor,0)),0) total FROM `{$prefix}orden_items` oi JOIN `{$prefix}ordenes` o ON o.id=oi.orden_id LEFT JOIN `{$prefix}inventario` i ON i.id=oi.inventario_id WHERE o.taller_id=:t AND oi.inventario_id IS NOT NULL AND o.fecha_recepcion BETWEEN :d AND :h GROUP BY mes");
            $stmt->execute([':t'=>$tallerId, ':d'=>$desdeSerie, ':h'=>$hastaSerie]);
            foreach ($stmt->fetchAll() as $r) if (isset($meses[$r['mes']])) $meses[$r['mes']]['costos'] += (float)$r['total'];

            $stmt = $pdo->prepare("SELECT DATE_FORMAT(fecha,'%Y-%m') mes, COALESCE(SUM(monto),0) total FROM `{$prefix}gastos` WHERE taller_id=:t AND fecha BETWEEN :d AND :h GROUP BY mes");
            $stmt->execute([':t'=>$tallerId, ':d'=>substr($desdeSerie,0,10), ':h'=>substr($hastaSerie,0,10)]);
            foreach ($stmt->fetchAll() as $r) if (isset($meses[$r['mes']])) $meses[$r['mes']]['costos'] += (float)$r['total'];

            echo json_encode(['ok' => true, 'resumen' => [
                'ingresos_servicios' => $ingresosServicios,
                'ingresos_ventas'    => $ingresosVentas,
                'costo_equipos'      => $costoEquipos,
                'costo_repuestos'    => $costoRepuestos,
                'gastos_extra'       => $gastosExtra,
                'ingresos_totales'   => $ingresosTotales,
                'costos_totales'     => $costosTotales,
                'ganancia_neta'      => $gananciaNeta,
                'margen'             => $margen,
                'comparacion'        => [
                    'ingresos' => $prevIngresos,
                    'costos' => $prevCostos,
                    'ganancia' => $prevGanancia,
                    'margen' => $prevMargen,
                ],
                'top_ordenes'        => $topOrdenes,
                'gastos'             => $gastosList,
                'serie_mensual'      => array_values($meses),
            ]]);
            break;

        case 'add_gasto':
            $concepto = trim($_POST['concepto'] ?? '');
            $categoria = trim($_POST['categoria'] ?? 'Otro');
            $monto = (float) ($_POST['monto'] ?? 0);
            $fecha = trim($_POST['fecha'] ?? date('Y-m-d'));

            if ($concepto === '' || $monto <= 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Completa el concepto y un monto válido.']);
                break;
            }

            $stmt = $pdo->prepare(
                "INSERT INTO `{$prefix}gastos` (taller_id, concepto, categoria, monto, fecha)
                 VALUES (:t, :concepto, :categoria, :monto, :fecha)"
            );
            $stmt->execute([
                ':t' => $tallerId, ':concepto' => $concepto, ':categoria' => $categoria,
                ':monto' => $monto, ':fecha' => $fecha,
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
