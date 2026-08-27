<?php
/**
 * ============================================================
 *  ORDENA — Helpers de sesión y autenticación
 * ============================================================
 *  Se incluye en cualquier página que necesite saber quién
 *  inició sesión (taller + usuario) o proteger el acceso.
 * ============================================================
 */

/**
 * Arranca la sesión con cookies endurecidas (HttpOnly, SameSite=Lax y
 * Secure cuando el sitio corre por HTTPS). Debe llamarse en vez de
 * session_start() directo, y antes de leer o escribir $_SESSION.
 */
function ordena_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Limitador de intentos fallidos de login (contraseña/2FA), sin tablas
 * nuevas: reutiliza la tabla `opciones` (clave/valor) que ya existe.
 * No bloquea la cuenta (para que nadie pueda bloquear a un taller ajeno
 * a propósito) — en vez de eso, añade una pausa progresiva que hace
 * poco práctico probar contraseñas o códigos 2FA por fuerza bruta.
 */
function ordena_login_throttle_clave(string $identificador): string
{
    return 'login_fallos_' . md5(strtolower(trim($identificador)));
}

function ordena_login_throttle_estado(string $identificador): array
{
    $pdo = ordena_db();
    $prefix = ORDENA_DB_PREFIX;
    $clave = ordena_login_throttle_clave($identificador);
    $stmt = $pdo->prepare("SELECT valor FROM `{$prefix}opciones` WHERE clave = :c LIMIT 1");
    $stmt->execute([':c' => $clave]);
    $raw = $stmt->fetchColumn();
    $data = $raw ? json_decode((string) $raw, true) : null;
    $intentos = is_array($data) ? (int) ($data['intentos'] ?? 0) : 0;
    $ultimo = is_array($data) ? (int) ($data['ultimo'] ?? 0) : 0;
    // Los intentos "caducan" tras 15 minutos sin fallos nuevos.
    if ($ultimo > 0 && (time() - $ultimo) > 900) {
        $intentos = 0;
    }
    return ['intentos' => $intentos, 'clave' => $clave];
}

/** Aplica la pausa progresiva ANTES de validar la clave/2FA. */
function ordena_login_throttle_espera(string $identificador): void
{
    $estado = ordena_login_throttle_estado($identificador);
    if ($estado['intentos'] > 0) {
        // 0.5s por intento fallido reciente, tope de 8s.
        usleep(min(8_000_000, $estado['intentos'] * 500_000));
    }
}

/** Registra un intento fallido (llamar solo cuando el login fue incorrecto). */
function ordena_login_throttle_registrar_fallo(string $identificador): void
{
    $estado = ordena_login_throttle_estado($identificador);
    $pdo = ordena_db();
    $prefix = ORDENA_DB_PREFIX;
    $valor = json_encode(['intentos' => $estado['intentos'] + 1, 'ultimo' => time()]);
    $pdo->prepare(
        "INSERT INTO `{$prefix}opciones` (clave, valor) VALUES (:c, :v)
         ON DUPLICATE KEY UPDATE valor = :v2"
    )->execute([':c' => $estado['clave'], ':v' => $valor, ':v2' => $valor]);
}

/** Limpia el contador (llamar tras un login correcto). */
function ordena_login_throttle_limpiar(string $identificador): void
{
    $pdo = ordena_db();
    $prefix = ORDENA_DB_PREFIX;
    $pdo->prepare("DELETE FROM `{$prefix}opciones` WHERE clave = :c")
        ->execute([':c' => ordena_login_throttle_clave($identificador)]);
}

/** Corta la ejecución con un mensaje claro si ORDENA aún no fue instalado. */
function ordena_require_installed(): void
{
    $configFile = __DIR__ . '/../config.php';
    if (!file_exists($configFile)) {
        http_response_code(503);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
           . '<title>ORDENA no está instalado</title>'
           . '<style>body{font-family:Arial,sans-serif;background:#031A3A;color:#fff;'
           . 'display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}'
           . '.box{background:#0F2038;padding:32px 36px;border-radius:14px;max-width:420px;text-align:center;}'
           . 'a{color:#93b8ff;font-weight:700;}</style></head><body>'
           . '<div class="box"><h2>ORDENA aún no está instalado</h2>'
           . '<p>No se encontró el archivo de configuración.</p>'
           . '<p><a href="install/">Ir al instalador →</a></p></div></body></html>';
        exit;
    }
    require_once $configFile;
}

/** Devuelve el usuario actualmente autenticado (taller + rol), o null. */
function ordena_current_usuario(): ?array
{
    return $_SESSION['ordena_usuario'] ?? null;
}

/** Corta la ejecución y redirige a login.php si no hay sesión activa. */
function ordena_require_login(): array
{
    $usuario = ordena_current_usuario();
    if (!$usuario) {
        header('Location: login.php');
        exit;
    }
    return $usuario;
}

/** Cierra la sesión actual por completo. */
function ordena_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
