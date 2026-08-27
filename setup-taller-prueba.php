<?php
/**
 * ============================================================
 *  ORDENA — Crear un taller y usuario de PRUEBA
 * ============================================================
 *  Utilidad de un solo uso para poder probar el login real
 *  de punta a punta justo después de instalar, sin tener que
 *  construir primero todo el panel del Dealer para crear
 *  talleres manualmente.
 *
 *  Crea:
 *   - Un taller "Taller de Prueba ORDENA" con clave de empresa
 *     y un secreto 2FA nuevo (se muestra en pantalla para que
 *     lo agregues a Google Authenticator).
 *   - Un usuario Administrador dentro de ese taller.
 *
 *  Por seguridad, este script se bloquea después de ejecutarse
 *  una vez (igual que el instalador). Si necesitas volver a
 *  correrlo, borra el archivo setup-taller-prueba.lock.
 * ============================================================
 */

require_once __DIR__ . '/includes/auth.php';
ordena_require_installed();
require_once __DIR__ . '/includes/totp.php';

$lockFile = __DIR__ . '/setup-taller-prueba.lock';

function render_page(string $title, string $bodyHtml): void
{
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ORDENA — <?= htmlspecialchars($title) ?></title>
<style>
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; background:linear-gradient(155deg,#1261F5 0%,#1746B5 45%,#031A3A 100%); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:40px 16px; }
  .card { background:rgba(255,255,255,0.98); border-radius:16px; padding:2rem 2.2rem; max-width:520px; width:100%; box-shadow:0 24px 60px rgba(3,26,58,0.35); }
  h1 { font-size:19px; color:#031A3A; margin-bottom:14px; }
  p { font-size:13.5px; color:#334155; line-height:1.6; margin-bottom:12px; }
  .kv { display:flex; justify-content:space-between; padding:9px 0; border-bottom:1px solid #eef1f6; font-size:13px; }
  .kv b { color:#0B1A33; }
  .kv span.v { font-family:monospace; font-weight:700; color:#1746B5; }
  .notice { padding:12px 14px; border-radius:9px; font-size:12.5px; margin:14px 0; }
  .notice-ok { background:#e8f7ee; color:#15803d; border:1px solid #bbedce; }
  .notice-warn { background:#fff7e6; color:#92620a; border:1px solid #f3dca6; }
  .btn { display:inline-block; margin-top:18px; padding:11px 20px; border-radius:9px; font-weight:700; font-size:13.5px; text-decoration:none; background:linear-gradient(90deg,#1261F5,#1746B5); color:#fff; }
  code { background:#eef2f8; padding:2px 6px; border-radius:4px; font-size:12px; }
</style>
</head>
<body>
  <div class="card">
    <h1><?= htmlspecialchars($title) ?></h1>
    <?= $bodyHtml ?>
  </div>
</body>
</html>
    <?php
}

// Si ya se ejecutó antes, no permitir duplicar el taller de prueba.
if (file_exists($lockFile)) {
    render_page('Ya existe un taller de prueba', '
        <div class="notice notice-warn">Este script ya se ejecutó anteriormente.</div>
        <p>Si necesitas generar otro taller de prueba (por ejemplo, con un nuevo código 2FA),
        borra el archivo <code>setup-taller-prueba.lock</code> de tu servidor y vuelve a
        visitar esta página.</p>
        <a class="btn" href="login.php">Ir al login →</a>
    ');
    exit;
}

$pdo = ordena_db();
$prefix = ORDENA_DB_PREFIX;

$nombreTaller = 'Taller de Prueba ORDENA';
$claveEmpresa = 'Demo1234';
$secret2fa = ordena_totp_generate_secret();
$nombreAdmin = 'Administrador Prueba';
$claveAdmin = 'Admin1234';

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "INSERT INTO `{$prefix}talleres`
            (nombre, tipo_negocio, telefono, correo, direccion, slogan, plan, ordenes_limite,
             estado, clave_empresa_hash, secret_2fa, terminos_condiciones, wizard_completado)
         VALUES
            (:nombre, 'moviles', '+52 55 0000 0000', 'prueba@ordena.local', 'Dirección de prueba',
             'Entorno de pruebas', 'demo', 10,
             'activo', :clave_hash, :secret_2fa, 'Términos y condiciones de prueba.', 1)"
    );
    $stmt->execute([
        ':nombre'     => $nombreTaller,
        ':clave_hash' => password_hash($claveEmpresa, PASSWORD_DEFAULT),
        ':secret_2fa' => $secret2fa,
    ]);
    $tallerId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        "INSERT INTO `{$prefix}usuarios` (taller_id, nombre, rol, clave_hash, activo)
         VALUES (:taller_id, :nombre, 'admin', :clave_hash, 1)"
    );
    $stmt->execute([
        ':taller_id'  => $tallerId,
        ':nombre'     => $nombreAdmin,
        ':clave_hash' => password_hash($claveAdmin, PASSWORD_DEFAULT),
    ]);

    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    render_page('Error creando el taller de prueba', '
        <div class="notice notice-warn">' . htmlspecialchars($e->getMessage()) . '</div>
        <p>Verifica que el instalador haya terminado correctamente y que las tablas existan.</p>
    ');
    exit;
}

file_put_contents($lockFile, date('Y-m-d H:i:s'));

$codigoActual = ordena_totp_code($secret2fa);

render_page('Taller de prueba creado ✅', '
    <div class="notice notice-ok">Se creó el taller de prueba y tu usuario Administrador correctamente.</div>
    <p><b>Paso 1 — Acceso de empresa:</b></p>
    <div class="kv"><b>Nombre de la empresa</b><span class="v">' . htmlspecialchars($nombreTaller) . '</span></div>
    <div class="kv"><b>Clave de empresa</b><span class="v">' . htmlspecialchars($claveEmpresa) . '</span></div>
    <div class="kv"><b>Clave secreta 2FA (Base32)</b><span class="v">' . htmlspecialchars($secret2fa) . '</span></div>
    <p style="margin-top:14px;">Agrega esa clave secreta a Google Authenticator (o cualquier app TOTP)
    como "entrada manual" — no hace falta escanear un QR. El código de 6 dígitos válido
    <b>en este momento</b> es:</p>
    <div class="kv"><b>Código 2FA actual</b><span class="v" style="font-size:16px;">' . htmlspecialchars($codigoActual) . '</span></div>
    <p style="margin-top:14px;"><b>Paso 2 — Acceso individual:</b></p>
    <div class="kv"><b>Rol</b><span class="v">Administrador</span></div>
    <div class="kv"><b>Nombre</b><span class="v">' . htmlspecialchars($nombreAdmin) . '</span></div>
    <div class="kv"><b>Clave individual</b><span class="v">' . htmlspecialchars($claveAdmin) . '</span></div>
    <p style="margin-top:14px; font-size:11.5px; color:#9AA5B8;">
    Por seguridad, elimina este archivo (<code>setup-taller-prueba.php</code>) de tu
    servidor una vez termines tus pruebas.</p>
    <a class="btn" href="login.php">Ir al login →</a>
');
