<?php
/**
 * ============================================================
 *  ORDENA — Login real, Paso 1: Acceso de empresa
 * ============================================================
 *  Verifica correo electrónico + clave de empresa + código 2FA
 *  (Google Authenticator) contra la tabla `talleres`.
 *  Si todo es correcto, deja al taller "pendiente" en sesión
 *  y continúa al Paso 2 (login-rol.php) para el acceso
 *  individual del empleado.
 * ============================================================
 */

require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
ordena_require_installed(); // carga config.php y corta si no está instalado
require_once __DIR__ . '/includes/totp.php';
require_once __DIR__ . '/includes/login-layout.php';

$error = null;
$old = ['empresa' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['empresa'] = trim($_POST['empresa'] ?? '');
    $clave = (string) ($_POST['clave'] ?? '');
    $codigo2fa = trim($_POST['codigo_2fa'] ?? '');

    if ($old['empresa'] === '' || $clave === '' || $codigo2fa === '') {
        $error = 'Completa todos los campos para continuar.';
    } else {
        try {
            // Pausa progresiva si este correo tuvo intentos fallidos recientes.
            ordena_login_throttle_espera($old['empresa']);

            $pdo = ordena_db();
            $table = ORDENA_DB_PREFIX . 'talleres';
            $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE correo = :correo LIMIT 1");
            $stmt->execute([':correo' => $old['empresa']]);
            $taller = $stmt->fetch();

            if (!$taller || !password_verify($clave, $taller['clave_empresa_hash'])) {
                ordena_login_throttle_registrar_fallo($old['empresa']);
                $error = 'Correo o clave incorrecta.';
            } elseif ($taller['estado'] !== 'activo') {
                $error = 'Esta cuenta no está activa. Contacta a soporte.';
            } elseif (empty($taller['secret_2fa'])) {
                $error = 'Esta cuenta no tiene el segundo factor configurado. Contacta a soporte.';
            } elseif (!ordena_totp_verify($taller['secret_2fa'], $codigo2fa)) {
                ordena_login_throttle_registrar_fallo($old['empresa']);
                $error = 'Código de verificación incorrecto o expirado.';
            } else {
                // Éxito: dejamos el taller "pendiente" y pasamos al login individual.
                ordena_login_throttle_limpiar($old['empresa']);
                session_regenerate_id(true);
                $_SESSION['ordena_pending_taller'] = [
                    'id'     => (int) $taller['id'],
                    'nombre' => $taller['nombre'],
                ];
                header('Location: login-rol.php');
                exit;
            }
        } catch (PDOException $e) {
            error_log('ORDENA login.php DB error: ' . $e->getMessage());
            $error = 'No se pudo conectar con la base de datos. Inténtalo de nuevo en unos minutos. (Código: ' . $e->getCode() . ')';
        }
    }
}

// Si ya hay un usuario con sesión completa, mándalo directo a su panel.
if (ordena_current_usuario()) {
    header('Location: modulo-ordenes.html');
    exit;
}

// Si aún no existe ningún taller en la base de datos, avisarlo claramente
// en vez de mostrar solo un formulario vacío que puede parecer "no hace nada".
$sinTalleres = false;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        $pdo = ordena_db();
        $table = ORDENA_DB_PREFIX . 'talleres';
        $totalTalleres = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        $sinTalleres = ($totalTalleres === 0);
    } catch (PDOException $e) {
        // si falla el conteo, simplemente no mostramos el aviso extra
    }
}

ordena_login_header('Acceso de empresa');
?>
<div class="step-label">Acceso de empresa · Paso 1 de 2</div>

<?php if ($sinTalleres): ?>
    <div class="notice" style="background:#eef4ff; color:#1746B5; border:1px solid #c7dcff;">
        Todavía no hay ningún taller creado en esta instalación.
        <a href="setup-taller-prueba.php" style="color:#1746B5; font-weight:800;">Crea un taller de prueba en un clic →</a>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if (isset($_GET['reset']) && $_GET['reset'] === 'ok'): ?>
    <div class="notice" style="background:#eaf7ee; color:#1a7a3a; border:1px solid #b7e4c4;">✓ Tu contraseña fue actualizada. Ya puedes iniciar sesión con la nueva.</div>
<?php endif; ?>

<form method="post" action="login.php">
    <label>Correo electrónico</label>
    <input type="email" name="empresa" value="<?= htmlspecialchars($old['empresa']) ?>" placeholder="taller@correo.com" required autofocus>

    <label>Clave de empresa</label>
    <input type="password" name="clave" placeholder="••••••••" required>
    <div style="text-align:right; margin-top:6px;"><a href="recuperar-clave.php" style="font-size:11.5px; color:#1261F5; text-decoration:none; font-weight:600;">¿Olvidaste tu contraseña?</a></div>

    <label>Código de Google Authenticator</label>
    <input type="text" name="codigo_2fa" placeholder="6 dígitos" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" required>

    <button type="submit" class="btn-primary">Continuar →</button>
</form>
<a class="back-link" href="index.php">← Volver al inicio</a>
<?php
ordena_login_footer();
