<?php
/**
 * ============================================================
 *  ORDENA — Envío de correo (credenciales de acceso)
 * ============================================================
 *  Usa la función mail() nativa de PHP (funciona en la mayoría
 *  de hostings vía sendmail, sin necesidad de configurar nada
 *  extra). Si tu hosting requiere SMTP externo para que los
 *  correos no caigan en spam o no se envíen, este es el único
 *  archivo que habría que adaptar para usar una librería SMTP.
 * ============================================================
 */

/**
 * Arma el HTML del correo de bienvenida con las credenciales de acceso,
 * con el mismo membrete y colores de ORDENA. Usa texto en vez de una
 * imagen incrustada para el logo, porque muchos clientes de correo
 * (sobre todo Outlook de escritorio) no muestran bien imágenes en
 * base64 — el texto con estilo es lo más confiable para email.
 */
function ordena_email_credenciales_html(string $nombre, string $correo, string $clave, string $secret2fa, string $codigoActual): string
{
    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $correoSeguro = htmlspecialchars($correo, ENT_QUOTES, 'UTF-8');
    $claveSegura = htmlspecialchars($clave, ENT_QUOTES, 'UTF-8');
    $secretSeguro = htmlspecialchars($secret2fa, ENT_QUOTES, 'UTF-8');
    $codigoSeguro = htmlspecialchars($codigoActual, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0; padding:0; background:#F4F7FB; font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F7FB; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 8px 30px rgba(3,26,58,0.12);">

        <tr>
          <td style="background:linear-gradient(135deg,#1261F5,#1746B5,#031A3A); background-color:#1746B5; padding:28px 32px; text-align:center;">
            <div style="color:#ffffff; font-size:24px; font-weight:800; letter-spacing:0.02em;">ORDEN<span style="color:#93b8ff;">A</span></div>
            <div style="color:#c3d1ef; font-size:11.5px; margin-top:4px; text-transform:uppercase; letter-spacing:0.08em;">Organización y registro digital en la nube</div>
          </td>
        </tr>

        <tr>
          <td style="padding:32px;">
            <h1 style="margin:0 0 8px; font-size:19px; color:#031A3A;">¡Bienvenido a ORDENA, {$nombreSeguro}! 👋</h1>
            <p style="margin:0 0 24px; font-size:13.5px; color:#667085; line-height:1.6;">
              Tu cuenta ya está lista. Aquí tienes todos los datos que necesitas para iniciar sesión y empezar a usar tu panel.
            </p>

            <div style="background:#F4F7FB; border-radius:10px; padding:20px 22px; margin-bottom:18px;">
              <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.05em; color:#1746B5; margin-bottom:12px;">
                Paso 1 — Acceso de empresa
              </div>
              <p style="margin:0 0 8px; font-size:13px; color:#334155;">
                <b style="color:#031A3A;">Correo electrónico:</b> {$correoSeguro}
              </p>
              <p style="margin:0 0 14px; font-size:13px; color:#334155;">
                <b style="color:#031A3A;">Clave de empresa:</b> {$claveSegura}
              </p>
              <p style="margin:0 0 4px; font-size:12.5px; font-weight:700; color:#031A3A;">
                Clave secreta 2FA (agrégala a Google Authenticator):
              </p>
              <div style="font-size:20px; font-weight:800; letter-spacing:0.03em; color:#1746B5; word-break:break-all; margin-bottom:4px;">
                {$secretSeguro}
              </div>
              <p style="margin:0; font-size:11px; color:#9AA5B8;">
                Código válido en este momento: <b>{$codigoSeguro}</b> (por si quieres probarlo de inmediato)
              </p>
            </div>

            <div style="background:#F4F7FB; border-radius:10px; padding:20px 22px; margin-bottom:24px;">
              <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.05em; color:#1746B5; margin-bottom:12px;">
                Paso 2 — Acceso individual
              </div>
              <p style="margin:0 0 8px; font-size:13px; color:#334155;"><b style="color:#031A3A;">Rol:</b> Administrador</p>
              <p style="margin:0 0 8px; font-size:13px; color:#334155;"><b style="color:#031A3A;">Nombre:</b> Administrador</p>
              <p style="margin:0; font-size:13px; color:#334155;"><b style="color:#031A3A;">Clave individual:</b> {$claveSegura} (la misma)</p>
            </div>

            <p style="margin:0; font-size:12px; color:#9AA5B8; line-height:1.6;">
              Guarda este correo en un lugar seguro — contiene los datos de acceso completos a tu cuenta.
              Si tienes dudas, contacta a quien te dio de alta en ORDENA.
            </p>
          </td>
        </tr>

        <tr>
          <td style="padding:18px 32px; text-align:center; border-top:1px solid #E4E9F2;">
            <div style="font-size:10.5px; color:#9AA5B8;">Generado automáticamente por <b style="color:#1746B5;">ORDENA</b></div>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Correo cuando el Dealer regenera SOLO la clave de empresa
 * (no toca el 2FA ni los usuarios individuales).
 */
function ordena_email_clave_regenerada_html(string $nombre, string $correo, string $nuevaClave): string
{
    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $correoSeguro = htmlspecialchars($correo, ENT_QUOTES, 'UTF-8');
    $claveSegura = htmlspecialchars($nuevaClave, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0; padding:0; background:#F4F7FB; font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F7FB; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 8px 30px rgba(3,26,58,0.12);">
        <tr>
          <td style="background:linear-gradient(135deg,#1261F5,#1746B5,#031A3A); background-color:#1746B5; padding:28px 32px; text-align:center;">
            <div style="color:#ffffff; font-size:24px; font-weight:800; letter-spacing:0.02em;">ORDEN<span style="color:#93b8ff;">A</span></div>
            <div style="color:#c3d1ef; font-size:11.5px; margin-top:4px; text-transform:uppercase; letter-spacing:0.08em;">Organización y registro digital en la nube</div>
          </td>
        </tr>
        <tr>
          <td style="padding:32px;">
            <h1 style="margin:0 0 8px; font-size:19px; color:#031A3A;">🔑 Tu clave de empresa fue actualizada</h1>
            <p style="margin:0 0 24px; font-size:13.5px; color:#667085; line-height:1.6;">
              El administrador de tu cuenta ORDENA (Dealer), {$nombreSeguro}, generó una nueva clave de empresa.
              Úsala la próxima vez que inicies sesión en el Paso 1 del login.
            </p>
            <div style="background:#F4F7FB; border-radius:10px; padding:20px 22px; margin-bottom:18px;">
              <p style="margin:0 0 8px; font-size:13px; color:#334155;"><b style="color:#031A3A;">Correo electrónico:</b> {$correoSeguro}</p>
              <p style="margin:0; font-size:13px; color:#334155;"><b style="color:#031A3A;">Nueva clave de empresa:</b> {$claveSegura}</p>
            </div>
            <p style="margin:0; font-size:12px; color:#9AA5B8; line-height:1.6;">
              Tu clave anterior ya no funciona. Si no esperabas este cambio, contacta de inmediato a quien administra tu cuenta.
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:18px 32px; text-align:center; border-top:1px solid #E4E9F2;">
            <div style="font-size:10.5px; color:#9AA5B8;">Generado automáticamente por <b style="color:#1746B5;">ORDENA</b></div>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Correo cuando el Dealer resetea el 2FA de un taller
 * (no toca la clave de empresa ni los usuarios individuales).
 */
function ordena_email_2fa_reseteado_html(string $nombre, string $correo, string $secret2fa, string $codigoActual): string
{
    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $correoSeguro = htmlspecialchars($correo, ENT_QUOTES, 'UTF-8');
    $secretSeguro = htmlspecialchars($secret2fa, ENT_QUOTES, 'UTF-8');
    $codigoSeguro = htmlspecialchars($codigoActual, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0; padding:0; background:#F4F7FB; font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F7FB; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 8px 30px rgba(3,26,58,0.12);">
        <tr>
          <td style="background:linear-gradient(135deg,#1261F5,#1746B5,#031A3A); background-color:#1746B5; padding:28px 32px; text-align:center;">
            <div style="color:#ffffff; font-size:24px; font-weight:800; letter-spacing:0.02em;">ORDEN<span style="color:#93b8ff;">A</span></div>
            <div style="color:#c3d1ef; font-size:11.5px; margin-top:4px; text-transform:uppercase; letter-spacing:0.08em;">Organización y registro digital en la nube</div>
          </td>
        </tr>
        <tr>
          <td style="padding:32px;">
            <h1 style="margin:0 0 8px; font-size:19px; color:#031A3A;">📱 Tu verificación en dos pasos fue reseteada</h1>
            <p style="margin:0 0 24px; font-size:13.5px; color:#667085; line-height:1.6;">
              El administrador de tu cuenta ORDENA (Dealer), {$nombreSeguro}, generó un nuevo código secreto de
              verificación en dos pasos. Deberás vincular de nuevo tu app de autenticación (Google Authenticator
              o similar) con este código antes de tu próximo ingreso.
            </p>
            <div style="background:#F4F7FB; border-radius:10px; padding:20px 22px; margin-bottom:18px;">
              <p style="margin:0 0 12px; font-size:13px; color:#334155;"><b style="color:#031A3A;">Correo electrónico:</b> {$correoSeguro}</p>
              <p style="margin:0 0 4px; font-size:12.5px; font-weight:700; color:#031A3A;">
                Nueva clave secreta 2FA (agrégala a Google Authenticator):
              </p>
              <div style="font-size:20px; font-weight:800; letter-spacing:0.03em; color:#1746B5; word-break:break-all; margin-bottom:4px;">
                {$secretSeguro}
              </div>
              <p style="margin:0; font-size:11px; color:#9AA5B8;">
                Código válido en este momento: <b>{$codigoSeguro}</b> (por si quieres probarlo de inmediato)
              </p>
            </div>
            <p style="margin:0; font-size:12px; color:#9AA5B8; line-height:1.6;">
              El código secreto anterior ya no funciona. Si no esperabas este cambio, contacta de inmediato a
              quien administra tu cuenta.
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:18px 32px; text-align:center; border-top:1px solid #E4E9F2;">
            <div style="font-size:10.5px; color:#9AA5B8;">Generado automáticamente por <b style="color:#1746B5;">ORDENA</b></div>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Correo con el enlace para restablecer la clave (taller o Dealer).
 */
function ordena_email_recuperar_clave_html(string $nombre, string $enlace): string
{
    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $enlaceSeguro = htmlspecialchars($enlace, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0; padding:0; background:#F4F7FB; font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F7FB; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 8px 30px rgba(3,26,58,0.12);">
        <tr>
          <td style="background:linear-gradient(135deg,#1261F5,#1746B5,#031A3A); background-color:#1746B5; padding:28px 32px; text-align:center;">
            <div style="color:#ffffff; font-size:24px; font-weight:800; letter-spacing:0.02em;">ORDEN<span style="color:#93b8ff;">A</span></div>
            <div style="color:#c3d1ef; font-size:11.5px; margin-top:4px; text-transform:uppercase; letter-spacing:0.08em;">Organización y registro digital en la nube</div>
          </td>
        </tr>
        <tr>
          <td style="padding:32px;">
            <h1 style="margin:0 0 8px; font-size:19px; color:#031A3A;">🔒 Restablece tu contraseña</h1>
            <p style="margin:0 0 22px; font-size:13.5px; color:#667085; line-height:1.6;">
              Hola {$nombreSeguro}, recibimos una solicitud para restablecer tu contraseña de acceso a ORDENA.
              Haz clic en el siguiente botón para elegir una nueva contraseña.
            </p>
            <div style="text-align:center; margin-bottom:22px;">
              <a href="{$enlaceSeguro}" style="display:inline-block; background:linear-gradient(90deg,#1261F5,#1746B5); color:#ffffff; text-decoration:none; font-weight:700; font-size:13.5px; padding:12px 28px; border-radius:9px;">
                Restablecer mi contraseña
              </a>
            </div>
            <p style="margin:0 0 8px; font-size:11.5px; color:#9AA5B8; line-height:1.6;">
              Si el botón no funciona, copia y pega este enlace en tu navegador:<br>
              <a href="{$enlaceSeguro}" style="color:#1261F5; word-break:break-all;">{$enlaceSeguro}</a>
            </p>
            <p style="margin:0; font-size:12px; color:#9AA5B8; line-height:1.6;">
              Este enlace vence en 1 hora. Si no solicitaste este cambio, puedes ignorar este correo — tu contraseña actual seguirá funcionando.
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:18px 32px; text-align:center; border-top:1px solid #E4E9F2;">
            <div style="font-size:10.5px; color:#9AA5B8;">Generado automáticamente por <b style="color:#1746B5;">ORDENA</b></div>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Envía un correo HTML — usa SMTP real si el Dealer lo configuró
 * (Panel del Dealer → Correo SMTP), o mail() nativo de PHP como
 * respaldo si no hay SMTP configurado.
 *
 * IMPORTANTE: en hostings como InfinityFree, mail() está
 * bloqueado por política del proveedor — en esos casos SMTP es
 * la única forma de que el correo realmente llegue.
 *
 * Devuelve true/false según si el envío se logró.
 */
function ordena_enviar_correo(string $para, string $asunto, string $htmlBody): bool
{
    try {
        $pdo = ordena_db();
        $prefix = ORDENA_DB_PREFIX;
        $stmt = $pdo->query(
            "SELECT smtp_activo, smtp_host, smtp_puerto, smtp_usuario, smtp_clave, smtp_remitente
             FROM `{$prefix}dealers` ORDER BY id ASC LIMIT 1"
        );
        $smtp = $stmt->fetch();
    } catch (\Throwable $e) {
        $smtp = null;
    }

    if ($smtp && !empty($smtp['smtp_activo']) && !empty($smtp['smtp_host']) && !empty($smtp['smtp_usuario'])) {
        [$ok, ] = ordena_smtp_enviar([
            'host'      => $smtp['smtp_host'],
            'puerto'    => (int) $smtp['smtp_puerto'],
            'usuario'   => $smtp['smtp_usuario'],
            'clave'     => ordena_smtp_clave_decrypt($smtp['smtp_clave']),
            'remitente' => $smtp['smtp_remitente'] ?: $smtp['smtp_usuario'],
        ], $para, $asunto, $htmlBody);
        if ($ok) {
            return true;
        }
        // Si falla el SMTP configurado, se intenta con mail() como último recurso
        // en vez de dejar al usuario sin ningún correo.
    }

    $desde = 'no-responder@' . ($_SERVER['HTTP_HOST'] ?? 'ordena.local');
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: ORDENA <{$desde}>\r\n";

    try {
        return @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $htmlBody, $headers);
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Cliente SMTP mínimo y autocontenido (sin librerías externas) —
 * habla el protocolo SMTP directamente por un socket TLS. Soporta
 * el modo más común: STARTTLS en el puerto 587 (Gmail, Outlook,
 * la mayoría de proveedores) y SSL directo en el puerto 465.
 *
 * Devuelve [true, null] si se envió, o [false, 'motivo'] si no.
 */
function ordena_smtp_enviar(array $config, string $para, string $asunto, string $htmlBody): array
{
    $host = $config['host'];
    $puerto = (int) $config['puerto'];
    $usuario = $config['usuario'];
    $clave = (string) $config['clave'];
    $remitente = $config['remitente'] ?: $usuario;
    $timeout = 15;

    $prefijo = ($puerto === 465) ? 'ssl://' : '';
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client("{$prefijo}{$host}:{$puerto}", $errno, $errstr, $timeout);
    if (!$socket) {
        return [false, "No se pudo conectar al servidor SMTP ({$errstr})"];
    }
    stream_set_timeout($socket, $timeout);

    $leer = function () use ($socket) {
        $data = '';
        while (($line = fgets($socket, 515)) !== false) {
            $data .= $line;
            // La última línea de una respuesta (posiblemente multilínea) trae un
            // espacio después del código de 3 dígitos; las intermedias, un guion.
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $codigo = function (string $resp): int {
        return (int) substr($resp, 0, 3);
    };
    $cerrar = function () use ($socket) {
        @fclose($socket);
    };

    $resp = $leer();
    if ($codigo($resp) !== 220) {
        $cerrar();
        return [false, 'El servidor SMTP no respondió correctamente al conectar.'];
    }

    $dominioLocal = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';

    fwrite($socket, "EHLO {$dominioLocal}\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 250) {
        $cerrar();
        return [false, 'El servidor SMTP rechazó el saludo inicial (EHLO).'];
    }

    if ($puerto !== 465) {
        fwrite($socket, "STARTTLS\r\n");
        $resp = $leer();
        if ($codigo($resp) !== 220) {
            $cerrar();
            return [false, 'El servidor SMTP no admite conexión segura (STARTTLS).'];
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $cerrar();
            return [false, 'No se pudo establecer la conexión segura (TLS).'];
        }
        fwrite($socket, "EHLO {$dominioLocal}\r\n");
        $resp = $leer();
        if ($codigo($resp) !== 250) {
            $cerrar();
            return [false, 'El servidor SMTP rechazó el saludo tras activar TLS.'];
        }
    }

    fwrite($socket, "AUTH LOGIN\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 334) {
        $cerrar();
        return [false, 'El servidor SMTP no admite autenticación LOGIN.'];
    }

    fwrite($socket, base64_encode($usuario) . "\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 334) {
        $cerrar();
        return [false, 'El usuario SMTP fue rechazado.'];
    }

    fwrite($socket, base64_encode($clave) . "\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 235) {
        $cerrar();
        return [false, 'Usuario o contraseña de SMTP incorrectos.'];
    }

    fwrite($socket, "MAIL FROM:<{$remitente}>\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 250) {
        $cerrar();
        return [false, 'El servidor SMTP rechazó la dirección de remitente.'];
    }

    fwrite($socket, "RCPT TO:<{$para}>\r\n");
    $resp = $leer();
    if (!in_array($codigo($resp), [250, 251], true)) {
        $cerrar();
        return [false, 'El servidor SMTP rechazó la dirección de destinatario.'];
    }

    fwrite($socket, "DATA\r\n");
    $resp = $leer();
    if ($codigo($resp) !== 354) {
        $cerrar();
        return [false, 'El servidor SMTP no aceptó iniciar el envío del mensaje.'];
    }

    // "Dot-stuffing" según RFC 5321: una línea que empieza con "." se duplica,
    // porque una línea con un único "." marca el final del mensaje.
    $cuerpoEscapado = preg_replace('/^\./m', '..', $htmlBody);
    $asuntoCodificado = '=?UTF-8?B?' . base64_encode($asunto) . '?=';

    $mensaje = "Date: " . date('r') . "\r\n"
        . "From: ORDENA <{$remitente}>\r\n"
        . "To: <{$para}>\r\n"
        . "Subject: {$asuntoCodificado}\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "\r\n"
        . $cuerpoEscapado
        . "\r\n.\r\n";

    fwrite($socket, $mensaje);
    $resp = $leer();
    if ($codigo($resp) !== 250) {
        $cerrar();
        return [false, 'El servidor SMTP rechazó el mensaje.'];
    }

    fwrite($socket, "QUIT\r\n");
    $cerrar();

    return [true, null];
}
