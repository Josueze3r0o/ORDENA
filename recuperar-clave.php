<?php
/**
 * ============================================================
 *  ORDENA — Recuperar contraseña (taller, clave de empresa)
 * ============================================================
 *  Dos pasos en un solo archivo:
 *    1) Sin token: pide el correo, genera un enlace de un solo
 *       uso válido por 1 hora y lo envía por correo.
 *    2) Con token válido (?token=...): permite elegir una
 *       contraseña nueva.
 *
 *  Por seguridad, el paso 1 siempre muestra el mismo mensaje
 *  exista o no una cuenta con ese correo (no revela qué
 *  correos están registrados).
 * ============================================================
 */

require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
ordena_require_installed();
require_once __DIR__ . '/includes/login-layout.php';
require_once __DIR__ . '/includes/mailer.php';

$prefix = ORDENA_DB_PREFIX;
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$modo = $token !== '' ? 'restablecer' : 'solicitar';
$error = null;
$exito = null;

function ordena_url_base(): string
{
    $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $ruta = rtrim(str_replace(basename($_SERVER['SCRIPT_NAME']), '', $_SERVER['SCRIPT_NAME']), '/');
    return $esquema . $host . $ruta . '/';
}

try {
    $pdo = ordena_db();

    // Si llega un token (por GET o tras un intento fallido), valida que siga vivo.
    if ($modo === 'restablecer') {
        $stmt = $pdo->prepare(
            "SELECT id FROM `{$prefix}talleres` WHERE reset_token = :t AND reset_token_expira > NOW() LIMIT 1"
        );
        $stmt->execute([':t' => $token]);
        if (!$stmt->fetch()) {
            $modo = 'solicitar';
            $error = 'Ese enlace no es válido o ya venció. Solicita uno nuevo.';
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($modo === 'solicitar') {
            $correo = trim($_POST['correo'] ?? '');
            if ($correo !== '') {
                $stmt = $pdo->prepare("SELECT id, nombre FROM `{$prefix}talleres` WHERE correo = :c LIMIT 1");
                $stmt->execute([':c' => $correo]);
                $taller = $stmt->fetch();
                if ($taller) {
                    $tok = bin2hex(random_bytes(32));
                    $expira = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    $pdo->prepare(
                        "UPDATE `{$prefix}talleres` SET reset_token = :t, reset_token_expira = :e WHERE id = :id"
                    )->execute([':t' => $tok, ':e' => $expira, ':id' => $taller['id']]);

                    $enlace = ordena_url_base() . 'recuperar-clave.php?token=' . $tok;
                    $html = ordena_email_recuperar_clave_html($taller['nombre'], $enlace);
                    ordena_enviar_correo($correo, 'ORDENA — Restablece tu contraseña', $html);
                }
            }
            // Mensaje genérico siempre, exista o no la cuenta.
            $exito = 'Si ese correo está registrado, te enviamos un enlace para restablecer tu contraseña. Revisa tu bandeja de entrada (y la carpeta de spam).';
        } elseif ($modo === 'restablecer') {
            $clave = (string) ($_POST['clave'] ?? '');
            $claveConfirm = (string) ($_POST['clave_confirm'] ?? '');

            if (strlen($clave) < 6) {
                $error = 'La contraseña debe tener al menos 6 caracteres.';
            } elseif ($clave !== $claveConfirm) {
                $error = 'Las contraseñas no coinciden.';
            } else {
                $stmt = $pdo->prepare(
                    "SELECT id FROM `{$prefix}talleres` WHERE reset_token = :t AND reset_token_expira > NOW() LIMIT 1"
                );
                $stmt->execute([':t' => $token]);
                $taller = $stmt->fetch();
                if (!$taller) {
                    $modo = 'solicitar';
                    $error = 'Ese enlace no es válido o ya venció. Solicita uno nuevo.';
                } else {
                    $pdo->prepare(
                        "UPDATE `{$prefix}talleres` SET clave_empresa_hash = :h, reset_token = NULL, reset_token_expira = NULL WHERE id = :id"
                    )->execute([':h' => password_hash($clave, PASSWORD_DEFAULT), ':id' => $taller['id']]);

                    header('Location: login.php?reset=ok');
                    exit;
                }
            }
        }
    }
} catch (PDOException $e) {
    $error = 'No se pudo conectar con la base de datos. Inténtalo de nuevo en unos minutos.';
}

ordena_login_header('Recuperar contraseña');
?>
<div class="step-label"><?= $modo === 'restablecer' ? 'Elige tu nueva contraseña' : 'Recuperar contraseña' ?></div>

<?php if ($error): ?>
    <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if ($exito): ?>
    <div class="notice" style="background:#eaf7ee; color:#1a7a3a; border:1px solid #b7e4c4;"><?= htmlspecialchars($exito) ?></div>
<?php endif; ?>

<?php if ($modo === 'restablecer' && !$exito): ?>
    <form method="post" action="recuperar-clave.php">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <label>Nueva contraseña</label>
        <input type="password" name="clave" placeholder="••••••••" required autofocus>
        <label>Repetir contraseña</label>
        <input type="password" name="clave_confirm" placeholder="••••••••" required>
        <button type="submit" class="btn-primary">Guardar nueva contraseña →</button>
    </form>
<?php elseif (!$exito): ?>
    <p class="hint" style="margin-bottom:14px; font-size:12.5px;">Escribe el correo con el que registraste tu taller y te enviaremos un enlace para elegir una contraseña nueva.</p>
    <form method="post" action="recuperar-clave.php">
        <label>Correo electrónico</label>
        <input type="email" name="correo" placeholder="taller@correo.com" required autofocus>
        <button type="submit" class="btn-primary">Enviar enlace de recuperación →</button>
    </form>
<?php endif; ?>

<a class="back-link" href="login.php">← Volver al login</a>
<?php
ordena_login_footer();
