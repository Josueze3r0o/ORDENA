<?php
/**
 * ============================================================
 *  ORDENA — Instalador
 *  Organización y Registro Digital para Empresas y Negocios
 *  de Asistencia
 * ============================================================
 *  Flujo (igual que el instalador de WordPress):
 *    Paso 0 → Bienvenida + verificación de requisitos del servidor
 *    Paso 1 → Datos de conexión a la base de datos
 *    Paso 2 → Creación automática de tablas + generación de config.php
 *    Paso 3 → Creación de la cuenta del Dealer (administrador de ORDENA)
 *    Paso 4 → Instalación completa
 * ============================================================
 */

session_start();
error_reporting(E_ALL & ~E_DEPRECATED);

define('ORDENA_ROOT', __DIR__);
define('ORDENA_SITE_ROOT', dirname(__DIR__));
define('ORDENA_CONFIG_FILE', ORDENA_SITE_ROOT . '/config.php');
define('ORDENA_LOCK_FILE', ORDENA_SITE_ROOT . '/install.lock');
define('ORDENA_SCHEMA_FILE', ORDENA_ROOT . '/includes/schema.sql');
define('ORDENA_CONFIG_SAMPLE', ORDENA_ROOT . '/includes/config-sample.php');

// Si ya existe una instalación completa, no permitir reinstalar por accidente.
if (file_exists(ORDENA_LOCK_FILE) && file_exists(ORDENA_CONFIG_FILE)) {
    show_already_installed();
    exit;
}

$step = isset($_GET['step']) ? (int) $_GET['step'] : 0;

switch ($step) {
    case 0:
        render_step0_welcome();
        break;
    case 1:
        render_step1_requirements();
        break;
    case 2:
        render_step2_database_form();
        break;
    case 3:
        handle_step3_create_tables();
        break;
    case 4:
        render_step4_dealer_form();
        break;
    case 5:
        handle_step5_create_dealer();
        break;
    default:
        render_step0_welcome();
}

/* ============================================================
 *  PASO 0 — Bienvenida
 * ============================================================ */
function render_step0_welcome() {
    layout_header('Bienvenido', 0);
    ?>
    <p>Este asistente te guiará para instalar <b>ORDENA</b> en tu hosting. Necesitarás
       a la mano los datos de conexión a tu base de datos MySQL (host, nombre de la
       base de datos, usuario y contraseña) — los mismos que usarías para crear
       cualquier base de datos en tu panel de hosting o en phpMyAdmin.</p>
    <p>El instalador creará automáticamente todas las tablas que ORDENA necesita.
       No hace falta que crees ninguna tabla manualmente.</p>
    <div class="actions">
        <a class="btn-primary" href="?step=1">Comenzar →</a>
    </div>
    <?php
    layout_footer();
}

/* ============================================================
 *  PASO 1 — Verificación de requisitos del servidor
 * ============================================================ */
function render_step1_requirements() {
    layout_header('Verificando tu servidor', 1);

    $checks = [
        [
            'label' => 'Versión de PHP 7.4 o superior',
            'ok'    => version_compare(PHP_VERSION, '7.4.0', '>='),
            'detail'=> 'Detectado: PHP ' . PHP_VERSION,
        ],
        [
            'label' => 'Extensión PDO habilitada',
            'ok'    => extension_loaded('pdo'),
        ],
        [
            'label' => 'Extensión PDO MySQL habilitada',
            'ok'    => extension_loaded('pdo_mysql'),
        ],
        [
            'label' => 'Extensión mbstring habilitada',
            'ok'    => extension_loaded('mbstring'),
        ],
        [
            'label' => 'La carpeta raíz del sitio tiene permisos de escritura',
            'ok'    => is_writable(ORDENA_SITE_ROOT),
            'detail'=> 'Necesario para crear config.php automáticamente en ' . ORDENA_SITE_ROOT,
        ],
    ];

    $allOk = true;
    foreach ($checks as $c) {
        if (!$c['ok']) $allOk = false;
    }
    ?>
    <ul class="check-list">
        <?php foreach ($checks as $c): ?>
        <li class="<?= $c['ok'] ? 'ok' : 'fail' ?>">
            <span class="icon"><?= $c['ok'] ? '✓' : '✕' ?></span>
            <div>
                <div class="clabel"><?= htmlspecialchars($c['label']) ?></div>
                <?php if (!empty($c['detail'])): ?>
                    <div class="cdetail"><?= htmlspecialchars($c['detail']) ?></div>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!$allOk): ?>
        <div class="notice notice-error">
            Tu servidor no cumple todos los requisitos. Corrige lo señalado con ✕
            y recarga esta página antes de continuar.
        </div>
        <div class="actions">
            <a class="btn-secondary" href="?step=1">Volver a verificar</a>
        </div>
    <?php else: ?>
        <div class="notice notice-ok">Tu servidor cumple todos los requisitos. Puedes continuar.</div>
        <div class="actions">
            <a class="btn-secondary" href="?step=0">← Atrás</a>
            <a class="btn-primary" href="?step=2">Continuar →</a>
        </div>
    <?php endif; ?>
    <?php
    layout_footer();
}

/* ============================================================
 *  PASO 2 — Formulario de datos de conexión a la base de datos
 * ============================================================ */
function render_step2_database_form($error = null, $old = []) {
    layout_header('Datos de la base de datos', 2);
    ?>
    <p>Introduce los datos de conexión de tu base de datos MySQL. Si no los tienes,
       tu proveedor de hosting puede dártelos (suele llamarse "Bases de datos MySQL"
       en cPanel/Plesk).</p>

    <?php if ($error): ?>
        <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="?step=3">
        <label>Servidor de la base de datos (host)</label>
        <input type="text" name="db_host" value="<?= htmlspecialchars($old['db_host'] ?? 'localhost') ?>" required>

        <label>Puerto</label>
        <input type="text" name="db_port" value="<?= htmlspecialchars($old['db_port'] ?? '3306') ?>" required>

        <label>Nombre de la base de datos</label>
        <input type="text" name="db_name" value="<?= htmlspecialchars($old['db_name'] ?? 'ordena') ?>" required>

        <label>Usuario de MySQL</label>
        <input type="text" name="db_user" value="<?= htmlspecialchars($old['db_user'] ?? '') ?>" required>

        <label>Contraseña de MySQL</label>
        <input type="password" name="db_pass" value="<?= htmlspecialchars($old['db_pass'] ?? '') ?>">

        <label>Prefijo de tablas</label>
        <input type="text" name="db_prefix" value="<?= htmlspecialchars($old['db_prefix'] ?? 'ord_') ?>" required>
        <div class="hint">Útil si compartes una misma base de datos con otro programa. Si no sabes qué es, deja el valor por defecto.</div>

        <div class="actions">
            <a class="btn-secondary" href="?step=1">← Atrás</a>
            <button type="submit" class="btn-primary">Enviar →</button>
        </div>
    </form>
    <?php
    layout_footer();
}

/* ============================================================
 *  PASO 3 — Probar conexión + crear tablas + generar config.php
 * ============================================================ */
function handle_step3_create_tables() {
    $data = [
        'db_host'   => trim($_POST['db_host'] ?? ''),
        'db_port'   => trim($_POST['db_port'] ?? '3306'),
        'db_name'   => trim($_POST['db_name'] ?? ''),
        'db_user'   => trim($_POST['db_user'] ?? ''),
        'db_pass'   => $_POST['db_pass'] ?? '',
        'db_prefix' => preg_replace('/[^a-zA-Z0-9_]/', '', trim($_POST['db_prefix'] ?? 'ord_')),
    ];

    if ($data['db_host'] === '' || $data['db_name'] === '' || $data['db_user'] === '' || $data['db_prefix'] === '') {
        render_step2_database_form('Completa todos los campos obligatorios.', $data);
        return;
    }

    // 1) Probar conexión
    try {
        $dsn = 'mysql:host=' . $data['db_host'] . ';port=' . $data['db_port'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $data['db_user'], $data['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } catch (PDOException $e) {
        render_step2_database_form('No se pudo conectar al servidor de base de datos: ' . $e->getMessage(), $data);
        return;
    }

    // 2) Crear la base de datos si no existe
    try {
        $dbNameEscaped = str_replace('`', '', $data['db_name']);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameEscaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbNameEscaped}`");
    } catch (PDOException $e) {
        render_step2_database_form('No se pudo crear/seleccionar la base de datos: ' . $e->getMessage(), $data);
        return;
    }

    // 3) Ejecutar el esquema (creación de todas las tablas)
    if (!file_exists(ORDENA_SCHEMA_FILE)) {
        render_step2_database_form('No se encontró el archivo de esquema (includes/schema.sql). Revisa que el paquete esté completo.', $data);
        return;
    }
    $schema = file_get_contents(ORDENA_SCHEMA_FILE);
    $schema = str_replace('{prefix}', $data['db_prefix'], $schema);

    try {
        // Ejecutar sentencia por sentencia (separadas por ";" al final de línea)
        $statements = array_filter(array_map('trim', explode(";\n", preg_replace('/--.*$/m', '', $schema))));
        foreach ($statements as $stmt) {
            if ($stmt === '') continue;
            $pdo->exec($stmt);
        }
    } catch (PDOException $e) {
        render_step2_database_form('Error creando las tablas: ' . $e->getMessage(), $data);
        return;
    }

    // 4) Generar config.php a partir de la plantilla
    $secretKey = bin2hex(random_bytes(32));
    $configTemplate = file_get_contents(ORDENA_CONFIG_SAMPLE);
    $configContent = strtr($configTemplate, [
        '{{DB_HOST}}'   => $data['db_host'],
        '{{DB_PORT}}'   => $data['db_port'],
        '{{DB_NAME}}'   => $data['db_name'],
        '{{DB_USER}}'   => $data['db_user'],
        '{{DB_PASS}}'   => $data['db_pass'],
        '{{DB_PREFIX}}' => $data['db_prefix'],
        '{{SECRET_KEY}}'=> $secretKey,
    ]);

    if (file_put_contents(ORDENA_CONFIG_FILE, $configContent) === false) {
        render_step2_database_form('Se creó la base de datos correctamente, pero no se pudo escribir el archivo config.php. Verifica los permisos de escritura de esta carpeta.', $data);
        return;
    }

    // Éxito → mostrar pantalla intermedia y continuar al paso 4 (cuenta Dealer)
    layout_header('Base de datos creada', 3);
    ?>
    <div class="notice notice-ok">
        ¡Listo! Se crearon todas las tablas y se generó el archivo de configuración correctamente.
    </div>
    <p>Ahora vamos a crear tu cuenta de <b>Dealer</b> — la cuenta principal desde la que administrarás
       todos los talleres que se registren en tu instalación de ORDENA.</p>
    <div class="actions">
        <a class="btn-primary" href="?step=4">Continuar →</a>
    </div>
    <?php
    layout_footer();
}

/* ============================================================
 *  PASO 4 — Formulario de la cuenta Dealer
 * ============================================================ */
function render_step4_dealer_form($error = null, $old = []) {
    if (!file_exists(ORDENA_CONFIG_FILE)) {
        header('Location: ?step=2');
        exit;
    }
    layout_header('Crea tu cuenta de Dealer', 4);
    ?>
    <?php if ($error): ?>
        <div class="notice notice-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="?step=5">
        <label>Tu nombre o razón social</label>
        <input type="text" name="dealer_nombre" value="<?= htmlspecialchars($old['dealer_nombre'] ?? '') ?>" required>

        <label>Correo electrónico</label>
        <input type="email" name="dealer_correo" value="<?= htmlspecialchars($old['dealer_correo'] ?? '') ?>" required>

        <label>Contraseña</label>
        <input type="password" name="dealer_clave" required>

        <label>Confirmar contraseña</label>
        <input type="password" name="dealer_clave2" required>

        <div class="actions">
            <button type="submit" class="btn-primary">Finalizar instalación →</button>
        </div>
    </form>
    <?php
    layout_footer();
}

/* ============================================================
 *  PASO 5 — Crear el registro del Dealer + bloquear el instalador
 * ============================================================ */
function handle_step5_create_dealer() {
    require ORDENA_CONFIG_FILE;

    $data = [
        'dealer_nombre' => trim($_POST['dealer_nombre'] ?? ''),
        'dealer_correo' => trim($_POST['dealer_correo'] ?? ''),
        'dealer_clave'  => $_POST['dealer_clave'] ?? '',
        'dealer_clave2' => $_POST['dealer_clave2'] ?? '',
    ];

    if ($data['dealer_nombre'] === '' || $data['dealer_correo'] === '' || $data['dealer_clave'] === '') {
        render_step4_dealer_form('Completa todos los campos.', $data);
        return;
    }
    if (!filter_var($data['dealer_correo'], FILTER_VALIDATE_EMAIL)) {
        render_step4_dealer_form('El correo electrónico no es válido.', $data);
        return;
    }
    if (strlen($data['dealer_clave']) < 8) {
        render_step4_dealer_form('La contraseña debe tener al menos 8 caracteres.', $data);
        return;
    }
    if ($data['dealer_clave'] !== $data['dealer_clave2']) {
        render_step4_dealer_form('Las contraseñas no coinciden.', $data);
        return;
    }

    try {
        $pdo = ordena_db();
        $table = ORDENA_DB_PREFIX . 'dealers';
        $stmt = $pdo->prepare("INSERT INTO `{$table}` (nombre, correo, clave_hash) VALUES (:nombre, :correo, :clave)");
        $stmt->execute([
            ':nombre' => $data['dealer_nombre'],
            ':correo' => $data['dealer_correo'],
            ':clave'  => password_hash($data['dealer_clave'], PASSWORD_DEFAULT),
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            render_step4_dealer_form('Ya existe una cuenta con ese correo electrónico.', $data);
        } else {
            render_step4_dealer_form('No se pudo crear la cuenta: ' . $e->getMessage(), $data);
        }
        return;
    }

    // Bloquear el instalador para que no se pueda volver a ejecutar por accidente.
    file_put_contents(ORDENA_LOCK_FILE, date('Y-m-d H:i:s'));

    layout_header('¡Instalación completa!', 5);
    ?>
    <div class="notice notice-ok">
        ORDENA se instaló correctamente. Tu cuenta de Dealer ya está activa.
    </div>
    <p>Por seguridad, elimina o renombra la carpeta <code>/install</code> (o este archivo
       <code>install.php</code>) de tu servidor — ya no la necesitas y dejarla activa
       es un riesgo de seguridad.</p>
    <div class="actions">
        <a class="btn-primary" href="../dealer-login.php">Ir a mi Panel de Dealer →</a>
    </div>
    <?php
    layout_footer();
}

/* ============================================================
 *  Pantalla: ya instalado
 * ============================================================ */
function show_already_installed() {
    layout_header('ORDENA ya está instalado', -1);
    ?>
    <div class="notice notice-ok">
        Esta instalación de ORDENA ya fue configurada anteriormente.
    </div>
    <p>Si necesitas reinstalar desde cero (esto borrará el acceso a la configuración actual,
       no los datos de tu base de datos), elimina manualmente los archivos
       <code>config.php</code> e <code>install.lock</code> de esta carpeta y recarga esta página.</p>
    <div class="actions">
        <a class="btn-primary" href="../dealer-login.php">Ir a mi Panel de Dealer →</a>
    </div>
    <?php
    layout_footer();
}

/* ============================================================
 *  Layout compartido (estética ORDENA)
 * ============================================================ */
function layout_header($title, $stepIndex) {
    $steps = ['Bienvenida', 'Requisitos', 'Base de datos', 'Tablas creadas', 'Cuenta Dealer', 'Completo'];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ORDENA — Instalador · <?= htmlspecialchars($title) ?></title>
<style>
  :root{--bg:#030b18;--surface:#091a32;--border:#1b365b;--text:#f4f8ff;--text-2:#c9d6e8;--text-3:#8ea2bf;--blue:#2587ff;--cyan:#22d3ee;--green:#2bd576;--red:#ff5968}
  *{box-sizing:border-box;margin:0;padding:0}html{min-height:100%;background:var(--bg)}
  body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:34px 16px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:var(--text);background:radial-gradient(780px 480px at 15% 0%,rgba(22,114,255,.18),transparent 66%),radial-gradient(650px 430px at 100% 90%,rgba(34,211,238,.08),transparent 70%),linear-gradient(145deg,#030b18,#06152a)}
  body::before{content:'';position:fixed;inset:0;pointer-events:none;opacity:.28;background-image:linear-gradient(rgba(91,143,211,.055) 1px,transparent 1px),linear-gradient(90deg,rgba(91,143,211,.055) 1px,transparent 1px);background-size:42px 42px;mask-image:linear-gradient(to bottom,black,transparent 85%)}
  .wrap{position:relative;z-index:1;width:100%;max-width:660px}.brand{text-align:center;margin-bottom:17px}.brand img{display:block;max-width:178px;width:52%;height:auto;margin:0 auto 7px;filter:drop-shadow(0 8px 22px rgba(22,114,255,.20))}.brand .binstaller{display:inline-flex;align-items:center;gap:7px;color:#87baff;font-weight:800;font-size:10px;letter-spacing:.16em;text-transform:uppercase}.brand .binstaller::before{content:'';width:6px;height:6px;border-radius:50%;background:var(--cyan);box-shadow:0 0 10px var(--cyan)}
  .card{position:relative;padding:28px 31px 30px;border:1px solid var(--border);border-radius:18px;background:linear-gradient(145deg,rgba(13,33,62,.97),rgba(7,21,42,.98));box-shadow:0 28px 80px rgba(0,0,0,.42),inset 0 1px rgba(255,255,255,.025);overflow:hidden;backdrop-filter:blur(12px)}.card::before{content:'';position:absolute;left:0;right:0;top:0;height:2px;background:linear-gradient(90deg,transparent,var(--blue),var(--cyan),transparent)}
  .progress{display:grid;grid-template-columns:repeat(6,1fr);gap:6px;margin:0 0 27px;padding-bottom:16px}.progress span{position:relative;display:block;height:6px;border-radius:10px;background:#142945;transition:.2s}.progress span.done{background:linear-gradient(90deg,#1676ff,#22d3ee);box-shadow:0 0 10px rgba(37,135,255,.24)}.progress span i{position:absolute;top:12px;left:50%;transform:translateX(-50%);width:max-content;max-width:88px;color:#59708f;font-size:8px;font-style:normal;font-weight:700;white-space:nowrap}.progress span.done i{color:#8bbcff}
  h1{margin:0 0 14px;color:var(--text);font-size:22px;line-height:1.2;letter-spacing:-.02em}p{margin-bottom:12px;color:var(--text-2);font-size:12.5px;line-height:1.65}strong{color:var(--text)}code{padding:3px 7px;border:1px solid rgba(86,129,184,.20);border-radius:5px;background:rgba(255,255,255,.035);color:#9ec8ff;font-size:11px}
  label{display:block;margin:14px 0 6px;color:var(--text-2);font-size:11px;font-weight:700}input{width:100%;height:42px;padding:0 12px;border:1px solid var(--border);border-radius:9px;outline:none;background:rgba(3,12,26,.62);color:var(--text);font-size:12px;font-family:inherit;transition:.16s}input:hover{border-color:#31527c}input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(37,135,255,.13),0 0 18px rgba(37,135,255,.08)}input::placeholder{color:#5f7390}.hint{margin-top:5px;color:#6f84a2;font-size:9.5px;line-height:1.45}
  .actions{display:flex;justify-content:flex-end;align-items:center;gap:9px;margin-top:23px;padding-top:17px;border-top:1px solid rgba(85,126,179,.15)}.btn-primary,.btn-secondary{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:9px 18px;border-radius:8px;border:1px solid transparent;text-decoration:none;cursor:pointer;font-size:11.5px;font-weight:800;font-family:inherit;transition:.16s}.btn-primary{color:#fff;background:linear-gradient(135deg,#1880ff,#1252c2);box-shadow:0 9px 24px rgba(18,97,245,.27)}.btn-primary:hover{transform:translateY(-1px);filter:brightness(1.08)}.btn-secondary{color:var(--text-2);border-color:var(--border);background:rgba(255,255,255,.025)}.btn-secondary:hover{color:#fff;border-color:#315986;background:rgba(255,255,255,.045)}
  .notice{margin:15px 0;padding:12px 14px;border:1px solid;border-radius:9px;font-size:11px;line-height:1.55}.notice-ok{color:#75e6a3;border-color:rgba(43,213,118,.28);background:rgba(43,213,118,.09)}.notice-error{color:#ff8792;border-color:rgba(255,89,104,.30);background:rgba(255,89,104,.09)}.check-list{list-style:none;margin:11px 0}.check-list li{display:flex;gap:11px;align-items:flex-start;padding:10px 2px;border-bottom:1px solid rgba(86,127,180,.14)}.check-list li:last-child{border-bottom:0}.check-list li .icon{display:grid;place-items:center;flex:0 0 22px;width:22px;height:22px;border-radius:7px;font-size:11px;font-weight:900}.check-list li.ok .icon{color:var(--green);background:rgba(43,213,118,.10)}.check-list li.fail .icon{color:var(--red);background:rgba(255,89,104,.10)}.clabel{color:var(--text-2);font-size:11.5px;font-weight:700}.cdetail{margin-top:2px;color:#7186a4;font-size:9.5px;line-height:1.45}
  @media(max-width:620px){body{align-items:flex-start;padding:20px 11px}.brand img{max-width:150px}.card{padding:23px 18px 22px;border-radius:14px}.progress span i{display:none}.progress{padding-bottom:0;margin-bottom:22px}.actions{flex-direction:column-reverse}.btn-primary,.btn-secondary{width:100%}h1{font-size:20px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="brand"><img src="data:image/png;base64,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t76lWESwadPwlLFjq05dtWrjLdOmTVhaud8eL0i7MELlYnAvm58NjBdxsyQjTnnksSd+Mn9+2+e10kil07jjzv9846477/x/Rxx55IdSqZT9739v/+G//vWv2bNn74+urk2oa2jIiciZRHSdiMz+618v/ceSJY/PGj++CY8+9ggeWbwoEpGZANaJiFrQ3n7xrbd1HtHa2jpj8sSmrwKglpaWzD/+8c9f3HfvfWNE5BtE9J3m5nmf6entPfuMt5/+bwD2iquu/LMIngBw7cBQ7hP33Hnnh5evXIFUKsTlf7sUhxx6KM79zCdvBzAAABMmTH7zl7765d/tO2u/QRHZE0CvqwIkU6+88sq/33PvfYfNnDEDg4OD2NDV/f3uvr43Arjx2muvuTI28ZJMJnPNt7/9bV62bOXP5s//1mframuhtLLf/d635p/V0vI6EXkLgNytN93889v/859pcWznhKH+3w996CMnd3b+96LDDj/i0wB+1dHRoefNmydunxon/uXPf/ktkVoahuHeURS98fd/uOSKGXvueftee+15eWtrK7W1tXF7e7sCYMeNG7f/+d//yR/6ujdg6tSp+OMf/4h5J5zwmIicSEQbFi6851uXXXr5sfvP3g/GGEybticOOUh/tomafiEip/zs57+4fGBgoG7c2LG45tp/4bFFjxkR2QdA9LdLr/mjDlLXAugcGB5++68vvPBv69dvSE9qmogVq57BYYcf9ZnDDzv4/kdv6/z9woX34ee/eAgTJkzAnNlzMHXPGZeefOLx3/npz372h/Xr1mPWXjPx9OWXY+oe03tF5DQAd4rIpKuu/ufVix595KiqqiweevgBTJo8udRWri0JUQc6FAB+/PEln1xw+WXva5owAcViEWwZDz302IUHHzznXCIyDy9+7Gsbuzac8f6z33cHES0VkTdf+NuL/ti9qWdsbW0Nrv3XP7Fo0WMQkYO1Vo9cecVVvyoWCjP+58MfvLS/f+CDDz744LlLljyORY8twv6zZ2PmrH1w7DGv+TGAh0Xk0B/94Ed/zRfymD//m8va2qQDAKpq08de+Jvf/XavmXt/CcCPOzo6tqsS8wvSskADLS9Pv9EO3gnl4L0gvcyGhaD9ZU7T/iI8FSXrRURee+WVV3w+ncmu+NpXv/w/AAba2xd854orrz57+tQ9/xUbc8Xq1auGZ8yYUfzkJz/5rmIxfttnzj337JtuuvW9Wutrb7jhxh/dc++9sz79iY9dsPe++/5h5ZqVxzy99JljAfQlI9rDlixZckhvb4+98YbrzhCRbxPRMABbLBZXd3Z2NM7/1ne/LSIP/O2yy9asXr26VF6c1q5dOzR+/Pj1SimoUP/yzaedesfYsWO7Hnn0sW+v33DJIae9+Y2/BbC0tbU1+O53v2v++tc/n50OQ9mwcX3t8uUrz5oxY/pvwjDE/Qsf/Nm111532Ec/9tErjzryyFYAYx967LGPrVq+fNmYgw9Ob9zUNahVMFgoFCAibzrvvG9+Np0ON33+C5/7IID1V1191U8uu/yyE2bMmPnhadOmXPCb3/x2YOOmLpk/f/5XReShJ598cs2Sp54yhx95RKHCjWQXLFigiejf99xz768uuujiT0VR9IPf/e7/3rR23ZrcRz78ofcn50e1tbWhpaWl1EEU169fZ8444/Tbm1977Jc7brvt++3tC0444/TTXwegfe26dUMTJ02MP//5z58BYA2AMUuXLl0iIjV/uOSSi55e+lTdr371q28AuHL12rXHLV/2zEnr16/fOHHixAlPL1tqpk6ZlgOAG6+/8ZNPPbU0/fOf/fS7AG5+8MEHz+ju7noUwCPHvvbYU084vrnmnHM++udjXnPM4paWM760fn3fUgBj165dY0499bT/HD+v+et9/YOf/PSnz33vMQ8c8665cw+54z//ueP7d9xx+1Ef/MDZvz7ggAN+ZYFjvvyFL/7yoot/f5GI7EdEwyJC85N5ndVr1w6NGTvOfOELn//8ypUrB2/8942fv+KqKz4xZdqUxwH8qn+gX5Y9s9wAiEWkvv2KKy554vHFYy/4xS++CuCPy5Yte/PqtWvfsqKrqyuTyWLduvX9m7q6YwB11ppfn3VWy40A9j/vG9/4/oc+9MHfTps27doVK1Y8CUD+e8cd71u3cYMIi1x73XUf1Vp3WGuhlI4eXbTITJk6bXjnisKZvsSDF6QdZBmB5MBPPzxlfbHpNYx0QcNqC0Asq1LV7yAlDGhYAQMaiC1BQDqEWGhoRURiWCRNRiIdiGYoEBQEbAQAtCYlAgq0sHU1uRmiCbCI0+mgXueeXPKziY+W9mlbjqIjCWC4/4FHmhURf+2rX/46Ed2UiNUXHnjg0Qdv6rj1ZK30FakwHfb29KTuuf/+tzyzdOk+1dVVaGoav9QYQ+d94xtvOOrII5ccfOih5375y1+umT9//qZpe0y75Z577tEA8N//3vGhqBCFv73wwkU//NEP5wA4DcBlAGRwcIDP/exn7fLly9W3Wr/9pw9+5INP/On//bk0qUxBoFOZTMYSEfadOfNhAA9v2LDhk7//3e8OOeud77p35syZX+no6NBtbW1WRPb71re+8/oPvv8DK//2t7+Ouemmf58rIhcBUG3f+s5R++y7X/6oI488h4h6klPwn+RYG4WZlCYNAIseX3Jyb28v/+DHP/weEV2TfOZzd/z3rntvuO76E+rq6i4YHBxMf+Qj5ww89dQS9aUvfel3P/rRjy6JioWATZwZNQhuaWEAdOSRR5x33/0L3/LVr37tyxMnTMT/fOScrxPRstKgYLNLo1NhoBc/9tiMUNMHFy58YN9Jk/dAyQpkKzo2HAA4aPnylXtFw4N37nvAAatE5LAlTzw57fS3nn4DEX1n9uzZqUWLFvVOmTz52osvvjg655xzbBiEQSqVYQA4cM7sex575JETzjvvm18fM27MG9//vvf/36GHHnp7ElBynYjUBWE6taGru0hENyfnoUksgiWPL5kuxn5g9do1B9XVVmPixAlLMpks7rjjv6fOmjlz/QEHHHBuclxP3HXXPYdec+31nwIwC8BDAFQpXiNQiqBUAOC+6dOn3y0i9375K//78N+vvvpdQRD8KooihDoIAOQB7HXPPfeNP+qoozuI6Af//Oc/x5122mnXzZw589r29vaeIAigiCgMdQggPWvWrKcAPDWQGxiuqakNu7p6lk2fPv3G5Dhqfvrzn5/1ltPespFF+LZbbn2bMWYGET3DcRTWVlcHdfV1gYgEy5cvD8T57XaYgBz9uTuz6+J95w1HgVJMAWBcFAVDYCwQBAosgiBQlrVoGwFaMSwrG2qBARSsBgALi0BpNsZSQFqgLInrSYRFsyYjVoHEEJESViEFARU71128x6bt6Tdeaez+azaSy8ehooySqowqNKSp2JCmYkMm4Lp0iuvTITdoJWMC4oZQ3CMdcH0YUl2gqCEbmLEBbD0palDa1KdDNOggakyRbdRAYxigLhOiloDagGwdEWoDBHWauEEpHgPNjWnk61JBIazcp+2hpqaGh3NDlC/GkypeHlOICqirq4uZLQgwmzZ1Yc3KVe+89G+XHX3aW9/62MEHH/gDANXWcmFgaKAml8tlzzrr7MkrVqz89XXX3rhk8uRph4hI5sEHH3j3jJkzCo2NDd1hEOCqK676cBCEAGDS6UzV008/veaLX/zClwaHB8ZdccUVx6VTYVyy/UQAa6wopUpW3bsvueT/fjX38MOfOvaYo08iooF5HR0MQO65b+EHYmMy++y7d98RRx3R99ijj+4LVynPKqWor6+XADRUWoglY0YppZUiV7wdHBtrFUTqKs5HQzqbopqG2p4oipDOpNMLFz6w9GMf+9jHhoaHa//y5z9/YsKEJuTz+VE2KxHJbbfdpomo/5Of+Nj/Pv30Uzx1jz3umTx5wg9aWlpK5cw3x7C16OvvG3/jjTd+fN369Xucd955FwC4RWsNHSiTzWYIwFOZTOrOPfbcc2WyXTQwOIje/r6xtbW1OPfcc4O1a9Zf8p//3LHi7W8/8zgAw0EYQAduF/fdb9/z5re1vuPQQw/9ZX9vX+353//eLx97bPHPRYSSc1MPAgKtRUR0Emwg+UIBmzZtnLqxa+NH//mPfxx0xhln3DF58sTf5vO5QGud37RpkwZQlxw/1m9YN7ZQzANAXDEcKp0g0Tpw/WpiHdbX11MYBgIAqTAkV10dAYCcCMMaU1dXV4ejjzt69rr1G2+45trrVx8698izBwYGEGitkm25tbVViYjOhtlqiCAMg+pSFF4U2besXrV6Uq5QGJPJZiesWbsms3bt+rMAkLVWgwjCUiQiM2PGjMKOFCMAwBQgBZOtDop1GWVq0wEalEZ9CNSrQNcrSK1Suk6RqcmExbpQS21AcaPSUhvC1IeBqdewtaFCXTZQNUpsXUqpOqWkTgG1KkCdEtQF2jYoovoQqA2DuD7UtjbUUU0qiIIX2294C2mX8dS5EcWinx64CsCfdqV92ha6uroEAPbbZ+YN9fX1321t/eb5PT29YxvrGpb99Kc//UpDXa067dQ3/UNEMJwfjvfcc8/47W8//ahNPT3tnbfdNuH41712ktb6qTtvv+va31/yh3f+e8a/r533+tf/4fbOTnNbxy30plNP7lmzZv1bnl62rPHjH//YtQDu2HvffScsfOjB4+I4mhVovfSSP/4x1lpPAvDr/z3vG3t+6IMf+vTkSRNK/nqy1sAYExpjICJHfvu75/+6Kps17z/7fbfcu3Dhm1etWFW9sGvDv2T+/L6vf+Ob72tqmjgEi/YTT3zDHh23dnx8wWULzjnrXWfd9tBDD938iwsueP+//33TpSLynYceeWTu1f+45h1r1nS9A8CyQj5fNLFlpRRm779/+4Smps9/4xvf/Houl8tns9k1F1908XlVmSr1zjPPvOI973oX8rkCC6hBKfW3tWvX7nf+937wjQ3r1/MZbz/jWR3XvHnzJAlyeHz//efIcFRYTES2paVFP8dkecTCst++s395+umnPfz1877+t/vuv7/uyCOOMEopGGtlcLCfY2v3XLt2ra1rqDto5dq1DwN4+Ljjjn38hhtuOOKue+7985z997v2L3/5a3rhAw8Er3vdsQpANDw4xBAoIoU777z7eytWrTjkXWed9cczzjh906c/c+78BxYuPPLwww+TYrFoRUSbKGIittXV1TaXy2H+/Pnc0NjAhx5++GWnvvGUrzHw8DXX/GvGCSfMm0FETz7++BN/v+BXF37q7//85w3FYvHX69evP/D8753/rtce97rHATyVnAfBPABtgImLiKMCR8actnzlyiMvu+yyDw4PD+uTTjl5gTEGUITBwUEGkAaw7LWve+1d1/zz2tfccsutl9bXjbn2ygXt3Tf/+yb9qwt/kwOAQlREPl8QAGhra+O2tjbEsSCODVtrNRHZdDqNP/35j+dkUimurq7+f03jxgUTJox////7618+EATB9/NRHl1dGzjUdPzKNWtsYThfG6Qza2dM26N9RwU33P2FY/IArnol9htekHxQw3Mze76gYg3ItnDmmWfaZJL5geFC9NmLf3PhD84//3tframtBSA4++z3nR+E4Y1hGGLy5Mlq/LjxKQBrz/nIhz95wa8uvOnOO+/8f9baZgBf7h8e2Pu2W249/s677j1ea+DQQw7ZAGDTgw8u/MzBhxyC/fbd91NEtHzthrVrTMx/euLJpR+2zP/bNH5CXSZTlQGQHdNQ97mPfOQjx23cuO7Q0hzSlD2mphoa62tFBMueeebcocGBhqH+fsxvbfuYDtTH5h42F2846Q0PRlF0wkEHHjR59gGzf0ABfVdE1GFzDz2taOIzRGQ8gM+/733vm3H99Te87oGFD/yzUCxgvzkHROPGjasCQDNmzKwlpVOpVApEdM/wcP4TF1180Q9/+MMffz+byQBgtJz5jh8FQXBdNpvFXrP2SllrmZk1gLZ3tJxxRMetHafUVlU9V1iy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" alt="ORDENA"><span class="binstaller">Instalador</span></div>
  <div class="card">
    <?php if ($stepIndex >= 0): ?>
    <div class="progress">
        <?php for ($i = 0; $i < count($steps); $i++): ?>
            <span class="<?= $i <= $stepIndex ? 'done' : '' ?>"><i><?= htmlspecialchars($steps[$i]) ?></i></span>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <h1><?= htmlspecialchars($title) ?></h1>
    <?php
}

function layout_footer() {
    ?>
  </div>
</div>
</body>
</html>
    <?php
}
