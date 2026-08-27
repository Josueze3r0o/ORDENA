<?php
/**
 * ============================================================
 *  ORDENA — TOTP (RFC 6238), compatible con Google Authenticator
 * ============================================================
 *  Implementación mínima sin dependencias externas (no requiere
 *  Composer ni extensiones adicionales), pensada para hosting
 *  compartido donde no siempre se pueden instalar paquetes.
 * ============================================================
 */

/** Genera un secreto aleatorio en Base32 (formato estándar de Authenticator). */
function ordena_totp_generate_secret(int $length = 20): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < $length; $i++) {
        $secret .= $alphabet[random_int(0, 31)];
    }
    return $secret;
}

/** Decodifica una cadena Base32 a bytes crudos. */
function ordena_base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(trim($b32));
    $b32 = preg_replace('/[^A-Z2-7]/', '', $b32);

    $bits = '';
    foreach (str_split($b32) as $char) {
        $val = strpos($alphabet, $char);
        if ($val === false) continue;
        $bits .= str_pad(decbin($val), 5, '0', STR_PAD_LEFT);
    }

    $bytes = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) < 8) continue;
        $bytes .= chr(bindec($byte));
    }
    return $bytes;
}

/** Calcula el código TOTP de 6 dígitos para un instante dado. */
function ordena_totp_code(string $secretBase32, ?int $timestamp = null, int $period = 30, int $digits = 6): string
{
    $timestamp = $timestamp ?? time();
    $counter = intdiv($timestamp, $period);

    $binCounter = pack('N*', 0) . pack('N*', $counter); // entero de 64 bits, big-endian
    $key = ordena_base32_decode($secretBase32);
    $hash = hash_hmac('sha1', $binCounter, $key, true);

    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
    $truncated = ((ord($hash[$offset]) & 0x7F) << 24)
               | ((ord($hash[$offset + 1]) & 0xFF) << 16)
               | ((ord($hash[$offset + 2]) & 0xFF) << 8)
               | (ord($hash[$offset + 3]) & 0xFF);

    $code = $truncated % (10 ** $digits);
    return str_pad((string) $code, $digits, '0', STR_PAD_LEFT);
}

/**
 * Verifica un código TOTP ingresado por el usuario, con una ventana de
 * tolerancia de ±1 período (30s) por diferencias de reloj entre el
 * teléfono y el servidor.
 */
function ordena_totp_verify(string $secretBase32, string $code, int $window = 1, int $period = 30): bool
{
    $code = preg_replace('/\s+/', '', (string) $code);
    if ($code === '' || $secretBase32 === '') return false;

    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        $expected = ordena_totp_code($secretBase32, $now + ($i * $period), $period);
        if (hash_equals($expected, $code)) {
            return true;
        }
    }
    return false;
}

/** Construye la URL "otpauth://" para generar un código QR en apps externas. */
function ordena_totp_provisioning_uri(string $secretBase32, string $cuenta, string $emisor = 'ORDENA'): string
{
    $label = rawurlencode($emisor . ':' . $cuenta);
    $params = http_build_query([
        'secret' => $secretBase32,
        'issuer' => $emisor,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ]);
    return "otpauth://totp/{$label}?{$params}";
}
