<?php
/**
 * Configuración de conexión a base de datos — ORDENA
 * Este archivo lo genera automáticamente el instalador (install.php).
 * No debe subirse manualmente ni compartirse: contiene credenciales.
 */

define('ORDENA_DB_HOST', '{{DB_HOST}}');
define('ORDENA_DB_PORT', '{{DB_PORT}}');
define('ORDENA_DB_NAME', '{{DB_NAME}}');
define('ORDENA_DB_USER', '{{DB_USER}}');
define('ORDENA_DB_PASS', '{{DB_PASS}}');
define('ORDENA_DB_PREFIX', '{{DB_PREFIX}}');
define('ORDENA_DB_CHARSET', 'utf8mb4');

// Clave secreta única generada en la instalación (para sesiones/hashes).
define('ORDENA_SECRET_KEY', '{{SECRET_KEY}}');

// Marca de instalación completa. No borrar.
define('ORDENA_INSTALLED', true);

/**
 * Devuelve una conexión PDO reutilizable a la base de datos.
 */
function ordena_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . ORDENA_DB_HOST . ';port=' . ORDENA_DB_PORT
             . ';dbname=' . ORDENA_DB_NAME . ';charset=' . ORDENA_DB_CHARSET;
        $pdo = new PDO($dsn, ORDENA_DB_USER, ORDENA_DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/**
 * Cifra la clave SMTP antes de guardarla en la base de datos, usando la
 * clave secreta única de esta instalación (ORDENA_SECRET_KEY) — así, si
 * alguien llegara a leer la base de datos, no encuentra la contraseña
 * de correo en texto plano.
 */
function ordena_smtp_clave_encrypt(string $clave): string
{
    if ($clave === '') {
        return '';
    }
    $iv = random_bytes(16);
    $cifrado = openssl_encrypt($clave, 'aes-256-cbc', hash('sha256', ORDENA_SECRET_KEY, true), OPENSSL_RAW_DATA, $iv);
    if ($cifrado === false) {
        return '';
    }
    return base64_encode($iv . $cifrado);
}

/** Descifra la clave SMTP guardada (o devuelve '' si está vacía / no se pudo descifrar). */
function ordena_smtp_clave_decrypt(?string $valor): string
{
    if (!$valor) {
        return '';
    }
    $raw = base64_decode($valor, true);
    if ($raw === false || strlen($raw) <= 16) {
        return '';
    }
    $iv = substr($raw, 0, 16);
    $cifrado = substr($raw, 16);
    $clave = openssl_decrypt($cifrado, 'aes-256-cbc', hash('sha256', ORDENA_SECRET_KEY, true), OPENSSL_RAW_DATA, $iv);
    return $clave !== false ? $clave : '';
}
