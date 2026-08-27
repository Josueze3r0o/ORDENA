<?php
/**
 * ============================================================
 *  ORDENA — API de Inventario (repuestos y equipos para venta)
 * ============================================================
 *  Acciones (parámetro "action"):
 *    GET  ?action=list&tipo=repuesto|equipo&q=texto  → listado/búsqueda
 *    POST action=create                              → crea un ítem
 *    POST action=update                               → edita un ítem
 *    POST action=vender                                → venta directa
 *                                                         de un equipo
 *                                                         (descuenta stock
 *                                                         y registra la venta)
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

/** Guarda una imagen de inventario y devuelve su ruta pública relativa. */
function ordena_guardar_imagen_inventario(array $file, int $tallerId): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo recibir la imagen del equipo.');
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('La imagen no puede superar 5 MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    $extensiones = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = $info['mime'] ?? '';
    if (!isset($extensiones[$mime])) {
        throw new RuntimeException('La imagen debe ser JPG, PNG o WebP.');
    }
    $relativeDir = 'uploads/inventario/' . $tallerId;
    $absoluteDir = dirname(__DIR__) . '/' . $relativeDir;
    if (!is_dir($absoluteDir)) @mkdir($absoluteDir, 0755, true);
    // Algunos hostings no permiten crear subcarpetas, aunque /uploads sí sea
    // escribible. En ese caso se guarda directamente allí con un prefijo único.
    if (!is_dir($absoluteDir) || !is_writable($absoluteDir)) {
        $relativeDir = 'uploads';
        $absoluteDir = dirname(__DIR__) . '/uploads';
    }
    if (!is_dir($absoluteDir) || !is_writable($absoluteDir)) {
        throw new RuntimeException('La carpeta uploads no existe o PHP no tiene permiso de escritura.');
    }
    $filename = 'inventario-' . $tallerId . '-' . bin2hex(random_bytes(12)) . '.' . $extensiones[$mime];
    if (!move_uploaded_file($file['tmp_name'], $absoluteDir . '/' . $filename)) {
        throw new RuntimeException('No se pudo guardar la imagen del equipo.');
    }
    return $relativeDir . '/' . $filename;
}

/** Descarga de forma controlada una imagen HTTPS y guarda una copia local. */
function ordena_importar_imagen_inventario(string $url, int $tallerId): string
{
    $url = trim($url);
    if ($url === '') return '';
    if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
        throw new RuntimeException('La dirección de la imagen debe ser una URL HTTPS válida.');
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local') {
        throw new RuntimeException('La dirección de la imagen no está permitida.');
    }
    $ips = gethostbynamel($host) ?: [];
    if (!$ips) throw new RuntimeException('No se pudo localizar el servidor de la imagen.');
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('La dirección de la imagen no está permitida.');
        }
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('El hosting debe habilitar PHP cURL para importar imágenes de internet.');
    }
    $maxBytes = 5 * 1024 * 1024;
    $content = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_USERAGENT => 'ORDENA/1.3 Image Importer',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$content, $maxBytes): int {
            if (strlen($content) + strlen($chunk) > $maxBytes) return 0;
            $content .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($ok === false || $status < 200 || $status >= 300 || $content === '') {
        throw new RuntimeException($curlError ? 'No se pudo descargar la imagen remota.' : 'El servidor remoto rechazó la imagen.');
    }
    $info = @getimagesizefromstring($content);
    $extensiones = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = $info['mime'] ?? '';
    if (!isset($extensiones[$mime])) throw new RuntimeException('El enlace no contiene una imagen JPG, PNG o WebP válida.');

    $relativeDir = 'uploads/inventario/' . $tallerId;
    $absoluteDir = dirname(__DIR__) . '/' . $relativeDir;
    if (!is_dir($absoluteDir)) @mkdir($absoluteDir, 0755, true);
    if (!is_dir($absoluteDir) || !is_writable($absoluteDir)) {
        $relativeDir = 'uploads';
        $absoluteDir = dirname(__DIR__) . '/uploads';
    }
    if (!is_dir($absoluteDir) || !is_writable($absoluteDir)) {
        throw new RuntimeException('La carpeta uploads no existe o PHP no tiene permiso de escritura.');
    }
    $filename = 'inventario-' . $tallerId . '-' . bin2hex(random_bytes(12)) . '.' . $extensiones[$mime];
    if (file_put_contents($absoluteDir . '/' . $filename, $content, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo guardar la imagen importada.');
    }
    return $relativeDir . '/' . $filename;
}

try {
    $pdo = ordena_db();

    // Compatibilidad con instalaciones anteriores que todavía no tienen
    // imagen de producto en el inventario.
    $imagenColumn = $pdo->query("SHOW COLUMNS FROM `{$prefix}inventario` LIKE 'imagen'")->fetch();
    if (!$imagenColumn) {
        $pdo->exec("ALTER TABLE `{$prefix}inventario` ADD COLUMN `imagen` MEDIUMTEXT NULL AFTER `nombre`");
    }

    switch ($action) {

        /* ---------------------------------------------------
         * Listar / buscar repuestos o equipos para venta
         * ------------------------------------------------- */
        case 'list':
            $tipo = $_GET['tipo'] ?? 'repuesto';
            $tipo = $tipo === 'equipo' ? 'equipo' : 'repuesto';
            $q = trim($_GET['q'] ?? '');

            $sql = "SELECT id, nombre, imagen, costo_proveedor, precio_venta, porcentaje_ganancia, stock, stock_minimo
                    FROM `{$prefix}inventario` WHERE taller_id = :t AND tipo = :tipo";
            $params = [':t' => $tallerId, ':tipo' => $tipo];
            if ($q !== '') {
                $sql .= " AND nombre LIKE :q";
                $params[':q'] = '%' . $q . '%';
            }
            $sql .= " ORDER BY nombre ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            echo json_encode(['ok' => true, 'items' => $stmt->fetchAll()]);
            break;

        /* ---------------------------------------------------
         * Crear un ítem nuevo (repuesto o equipo)
         * ------------------------------------------------- */
        case 'create':
            $tipo = ($_POST['tipo'] ?? 'repuesto') === 'equipo' ? 'equipo' : 'repuesto';
            $nombre = trim($_POST['nombre'] ?? '');
            $stock = (int) ($_POST['stock'] ?? 0);
            $stockMin = (int) ($_POST['stock_minimo'] ?? 0);
            $costo = (float) ($_POST['costo_proveedor'] ?? 0);
            $precio = (float) ($_POST['precio_venta'] ?? 0);
            $imagen = ordena_guardar_imagen_inventario($_FILES['imagen_archivo'] ?? [], $tallerId);
            if ($imagen === '') $imagen = ordena_importar_imagen_inventario($_POST['imagen_url'] ?? '', $tallerId);
            if ($imagen === '') {
                $imagen = trim($_POST['imagen'] ?? '');
                if ($imagen !== '' && !preg_match('#^data:image/(jpeg|png|webp);base64,#i', $imagen)) $imagen = '';
            }
            $pct = $costo > 0 ? (($precio - $costo) / $costo) * 100 : 0;

            if ($nombre === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El nombre es obligatorio.']);
                break;
            }

            $stmt = $pdo->prepare(
                "INSERT INTO `{$prefix}inventario`
                    (taller_id, tipo, nombre, imagen, costo_proveedor, precio_venta, porcentaje_ganancia, stock, stock_minimo)
                 VALUES (:t, :tipo, :nombre, :imagen, :costo, :precio, :pct, :stock, :min)"
            );
            $stmt->execute([
                ':t' => $tallerId, ':tipo' => $tipo, ':nombre' => $nombre, ':imagen' => $imagen ?: null,
                ':costo' => $costo, ':precio' => $precio, ':pct' => $pct,
                ':stock' => $stock, ':min' => $stockMin,
            ]);

            echo json_encode(['ok' => true, 'item' => [
                'id' => (int) $pdo->lastInsertId(), 'nombre' => $nombre, 'stock' => $stock,
                'stock_minimo' => $stockMin, 'costo_proveedor' => $costo, 'precio_venta' => $precio,
                'porcentaje_ganancia' => $pct, 'imagen' => $imagen,
            ]]);
            break;

        /* ---------------------------------------------------
         * Editar un ítem existente
         * ------------------------------------------------- */
        case 'update':
            $id = (int) ($_POST['id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $stock = (int) ($_POST['stock'] ?? 0);
            $stockMin = (int) ($_POST['stock_minimo'] ?? 0);
            $costo = (float) ($_POST['costo_proveedor'] ?? 0);
            $precio = (float) ($_POST['precio_venta'] ?? 0);
            $imagenNueva = ordena_guardar_imagen_inventario($_FILES['imagen_archivo'] ?? [], $tallerId);
            if ($imagenNueva === '') $imagenNueva = ordena_importar_imagen_inventario($_POST['imagen_url'] ?? '', $tallerId);
            $pct = $costo > 0 ? (($precio - $costo) / $costo) * 100 : 0;

            $stmt = $pdo->prepare("SELECT id, imagen FROM `{$prefix}inventario` WHERE id = :id AND taller_id = :t LIMIT 1");
            $stmt->execute([':id' => $id, ':t' => $tallerId]);
            $itemActual = $stmt->fetch();
            if (!$itemActual) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Ítem no encontrado.']);
                break;
            }
            $imagen = $imagenNueva !== '' ? $imagenNueva : ($itemActual['imagen'] ?? null);

            $stmt = $pdo->prepare(
                "UPDATE `{$prefix}inventario` SET nombre = :nombre, imagen = :imagen, costo_proveedor = :costo,
                     precio_venta = :precio, porcentaje_ganancia = :pct, stock = :stock, stock_minimo = :min
                 WHERE id = :id"
            );
            $stmt->execute([
                ':nombre' => $nombre, ':imagen' => $imagen ?: null, ':costo' => $costo, ':precio' => $precio, ':pct' => $pct,
                ':stock' => $stock, ':min' => $stockMin, ':id' => $id,
            ]);

            echo json_encode(['ok' => true, 'imagen' => $imagen]);
            break;

        /* ---------------------------------------------------
         * Venta directa de un equipo (descuenta stock)
         * ------------------------------------------------- */
        case 'vender':
            $inventarioId = (int) ($_POST['inventario_id'] ?? 0);
            $cantidad = max(1, (int) ($_POST['cantidad'] ?? 1));
            $precioUnitario = (float) ($_POST['precio_unitario'] ?? 0);
            $clienteNombre = trim($_POST['cliente_nombre'] ?? '') ?: 'Cliente de mostrador';

            $stmt = $pdo->prepare(
                "SELECT * FROM `{$prefix}inventario` WHERE id = :id AND taller_id = :t AND tipo = 'equipo' LIMIT 1"
            );
            $stmt->execute([':id' => $inventarioId, ':t' => $tallerId]);
            $item = $stmt->fetch();

            if (!$item) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.']);
                break;
            }
            if ($item['stock'] < $cantidad) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'No hay stock suficiente (' . $item['stock'] . ' disponible).']);
                break;
            }

            $total = $cantidad * $precioUnitario;

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO `{$prefix}ventas` (taller_id, inventario_id, cliente_nombre, cantidad, precio_unitario, total)
                     VALUES (:t, :inv, :cliente, :cant, :precio, :total)"
                );
                $stmt->execute([
                    ':t' => $tallerId, ':inv' => $inventarioId, ':cliente' => $clienteNombre,
                    ':cant' => $cantidad, ':precio' => $precioUnitario, ':total' => $total,
                ]);
                $ventaId = (int) $pdo->lastInsertId();

                $stmt = $pdo->prepare("UPDATE `{$prefix}inventario` SET stock = stock - :cant WHERE id = :id");
                $stmt->execute([':cant' => $cantidad, ':id' => $inventarioId]);

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                throw $e;
            }

            echo json_encode(['ok' => true, 'venta' => [
                'id' => $ventaId, 'folio' => 'VTA-' . str_pad((string) $ventaId, 5, '0', STR_PAD_LEFT),
                'producto' => $item['nombre'], 'cantidad' => $cantidad,
                'precio_unitario' => $precioUnitario, 'total' => $total, 'cliente' => $clienteNombre,
            ]]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de base de datos: ' . $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
