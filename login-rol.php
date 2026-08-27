<?php
/**
 * ============================================================
 *  ORDENA — Login real, Paso 2: Acceso individual
 * ============================================================
 *  Requiere que login.php ya haya dejado un taller "pendiente"
 *  en sesión. Verifica rol + nombre + clave individual contra
 *  la tabla `usuarios` (filtrada por ese taller).
 *  Si es correcto, abre la sesión completa del usuario y
 *  redirige al panel del taller.
 * ============================================================
 */

require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
ordena_require_installed();
require_once __DIR__ . '/includes/login-layout.php';

// Sin taller pendiente en sesión, no se puede pasar al Paso 2.
$pendingTaller = $_SESSION['ordena_pending_taller'] ?? null;
if (!$pendingTaller) {
    header('Location: login.php');
    exit;
}

$error = null;
$old = ['rol' => 'admin', 'nombre' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['rol'] = $_POST['rol'] ?? 'admin';
    $old['nombre'] = trim($_POST['nombre'] ?? '');
    $clave = (string) ($_POST['clave'] ?? '');

    $rolesValidos = ['admin', 'recepcion', 'tecnico'];
    if (!in_array($old['rol'], $rolesValidos, true)) {
        $old['rol'] = 'admin';
    }

    if ($old['nombre'] === '' || $clave === '') {
        $error = 'Selecciona tu rol e ingresa tu nombre y clave.';
    } else {
        // Identificador único para la pausa progresiva: este taller + rol + nombre.
        $throttleId = 'usuario:' . $pendingTaller['id'] . ':' . $old['rol'] . ':' . $old['nombre'];
        try {
            ordena_login_throttle_espera($throttleId);

            $pdo = ordena_db();
            $table = ORDENA_DB_PREFIX . 'usuarios';
            $stmt = $pdo->prepare(
                "SELECT * FROM `{$table}`
                 WHERE taller_id = :taller_id AND rol = :rol AND nombre = :nombre AND activo = 1
                 LIMIT 1"
            );
            $stmt->execute([
                ':taller_id' => $pendingTaller['id'],
                ':rol'       => $old['rol'],
                ':nombre'    => $old['nombre'],
            ]);
            $usuario = $stmt->fetch();

            if (!$usuario || !password_verify($clave, $usuario['clave_hash'])) {
                ordena_login_throttle_registrar_fallo($throttleId);
                $error = 'Nombre, rol o clave incorrectos.';
            } else {
                ordena_login_throttle_limpiar($throttleId);
                session_regenerate_id(true);
                $_SESSION['ordena_usuario'] = [
                    'id'         => (int) $usuario['id'],
                    'nombre'     => $usuario['nombre'],
                    'rol'        => $usuario['rol'],
                    'taller_id'  => (int) $pendingTaller['id'],
                    'taller_nombre' => $pendingTaller['nombre'],
                ];
                unset($_SESSION['ordena_pending_taller']);

                // El asistente de bienvenida es bloqueante: si el taller todavía
                // no lo completó, cualquier ingreso pasa primero por ahí.
                $stmtWizard = $pdo->prepare(
                    "SELECT wizard_completado FROM `" . ORDENA_DB_PREFIX . "talleres` WHERE id = :t LIMIT 1"
                );
                $stmtWizard->execute([':t' => $pendingTaller['id']]);
                $wizardCompletado = (bool) $stmtWizard->fetchColumn();

                header('Location: ' . ($wizardCompletado ? 'modulo-ordenes.html' : 'onboarding-wizard.html'));
                exit;
            }
        } catch (PDOException $e) {
            error_log('ORDENA login-rol.php DB error: ' . $e->getMessage());
            $error = 'No se pudo conectar con la base de datos. Inténtalo de nuevo en unos minutos. (Código: ' . $e->getCode() . ')';
        }
    }
}

ordena_login_header('Acceso individual');
?>
<div class="step-label">Acceso individual · Paso 2 de 2 — <?= htmlspecialchars($pendingTaller['nombre']) ?></div>

<?php if ($error): ?>
    <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post" action="login-rol.php">
    <label>¿Quién eres?</label>
    <div class="role-grid">
        <label class="role-opt <?= $old['rol'] === 'admin' ? 'selected' : '' ?>">
            <input type="radio" name="rol" value="admin" style="display:none;" onclick="selectRole(this)" <?= $old['rol'] === 'admin' ? 'checked' : '' ?>>
            <span class="ri">👔</span>Administrador
        </label>
        <label class="role-opt <?= $old['rol'] === 'recepcion' ? 'selected' : '' ?>">
            <input type="radio" name="rol" value="recepcion" style="display:none;" onclick="selectRole(this)" <?= $old['rol'] === 'recepcion' ? 'checked' : '' ?>>
            <span class="ri">🖥️</span>Recepcionista
        </label>
        <label class="role-opt <?= $old['rol'] === 'tecnico' ? 'selected' : '' ?>">
            <input type="radio" name="rol" value="tecnico" style="display:none;" onclick="selectRole(this)" <?= $old['rol'] === 'tecnico' ? 'checked' : '' ?>>
            <span class="ri">👨‍🔧</span>Técnico
        </label>
    </div>

    <label>Tu nombre</label>
    <input type="text" name="nombre" value="<?= htmlspecialchars($old['nombre']) ?>" placeholder="Tu nombre" required autofocus>

    <label>Tu clave individual</label>
    <input type="password" name="clave" placeholder="••••••••" required>

    <button type="submit" class="btn-primary">Entrar a mi panel →</button>
</form>

<a class="back-link" href="login.php">← Volver al paso 1</a>

<script>
function selectRole(el) {
    document.querySelectorAll('.role-opt').forEach(function (r) { r.classList.remove('selected'); });
    el.closest('.role-opt').classList.add('selected');
}
</script>
<?php
ordena_login_footer();
