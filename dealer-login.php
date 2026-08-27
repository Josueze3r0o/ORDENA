<?php
/**
 * ============================================================
 *  ORDENA — Login del Dealer
 * ============================================================
 *  Autentica al Dealer (correo + contraseña) contra la tabla
 *  `dealers` y abre su sesión antes de entrar a dealer-panel.html.
 * ============================================================
 */

require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
ordena_require_installed();
require_once __DIR__ . '/includes/login-layout.php';

$error = null;
$old = ['correo' => ''];

if (!empty($_SESSION['ordena_dealer'])) {
    header('Location: dealer-panel.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['correo'] = trim($_POST['correo'] ?? '');
    $clave = (string) ($_POST['clave'] ?? '');

    if ($old['correo'] === '' || $clave === '') {
        $error = 'Completa correo y contraseña para continuar.';
    } else {
        try {
            // Pausa progresiva si este correo tuvo intentos fallidos recientes.
            ordena_login_throttle_espera('dealer:' . $old['correo']);

            $pdo = ordena_db();
            $prefix = ORDENA_DB_PREFIX;
            $stmt = $pdo->prepare("SELECT * FROM `{$prefix}dealers` WHERE correo = :correo LIMIT 1");
            $stmt->execute([':correo' => $old['correo']]);
            $dealer = $stmt->fetch();

            if (!$dealer || !password_verify($clave, $dealer['clave_hash'])) {
                ordena_login_throttle_registrar_fallo('dealer:' . $old['correo']);
                $error = 'Correo o contraseña incorrecta.';
            } else {
                ordena_login_throttle_limpiar('dealer:' . $old['correo']);
                session_regenerate_id(true);
                $_SESSION['ordena_dealer'] = [
                    'id'     => (int) $dealer['id'],
                    'nombre' => $dealer['nombre'],
                    'correo' => $dealer['correo'],
                ];
                header('Location: dealer-panel.html');
                exit;
            }
        } catch (PDOException $e) {
            $error = 'No se pudo conectar con la base de datos. Inténtalo de nuevo en unos minutos.';
        }
    }
}

ordena_login_header('Acceso Dealer');
?>
<div class="step-label">Acceso Dealer</div>

<?php if ($error): ?>
    <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if (isset($_GET['reset']) && $_GET['reset'] === 'ok'): ?>
    <div class="notice" style="background:#eaf7ee; color:#1a7a3a; border:1px solid #b7e4c4;">✓ Tu contraseña fue actualizada. Ya puedes iniciar sesión con la nueva.</div>
<?php endif; ?>

<form method="post" action="dealer-login.php">
    <label>Correo</label>
    <input type="email" name="correo" value="<?= htmlspecialchars($old['correo']) ?>" placeholder="dealer@tudominio.com" required autofocus>

    <label>Contraseña</label>
    <input type="password" name="clave" placeholder="••••••••" required>
    <div style="text-align:right; margin-top:6px;"><a href="dealer-recuperar-clave.php" style="font-size:11.5px; color:#1261F5; text-decoration:none; font-weight:600;">¿Olvidaste tu contraseña?</a></div>

    <button type="submit" class="btn-primary">Entrar al Panel Dealer →</button>
</form>

<a class="back-link" href="index.php">← Volver al inicio</a>
<?php
ordena_login_footer();
