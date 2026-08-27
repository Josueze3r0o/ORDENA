-- =========================================================
-- ORDENA — Esquema de base de datos
-- Se ejecuta automáticamente desde install.php
-- El marcador {prefix} se reemplaza por el prefijo de tablas
-- elegido por el usuario en el instalador (por defecto: ord_)
-- =========================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------
-- Dealers (dueños/administradores de la plataforma ORDENA)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}dealers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(150) NOT NULL,
  `correo` VARCHAR(150) NOT NULL,
  `reset_token` VARCHAR(64) DEFAULT NULL,
  `reset_token_expira` DATETIME DEFAULT NULL,
  `clave_hash` VARCHAR(255) NOT NULL,
  `logo_panel` LONGTEXT DEFAULT NULL,
  `logo_login` LONGTEXT DEFAULT NULL,
  `logo_landing` LONGTEXT DEFAULT NULL,
  `fondo_login` VARCHAR(30) DEFAULT 'azul',
  `moneda_referencia` VARCHAR(3) DEFAULT 'USD',
  `idioma` VARCHAR(10) DEFAULT 'es',
  `tema` ENUM('claro','oscuro') DEFAULT 'claro',
  `precio_starter` DECIMAL(10,2) DEFAULT 15.00,
  `precio_basico` DECIMAL(10,2) DEFAULT 30.00,
  `precio_pro` DECIMAL(10,2) DEFAULT 60.00,
  `precio_ilimitado` DECIMAL(10,2) DEFAULT 120.00,
  `notif_cupo` TINYINT(1) DEFAULT 1,
  `notif_demo` TINYINT(1) DEFAULT 1,
  `notif_resumen` TINYINT(1) DEFAULT 0,
  `orden_tarjetas_json` TEXT DEFAULT NULL,
  `paypal_donar_activo` TINYINT(1) DEFAULT 0,
  `paypal_donar_correo` VARCHAR(150) DEFAULT NULL,
  `paypal_donar_monto` DECIMAL(10,2) DEFAULT 5.00,
  `paypal_donar_moneda` VARCHAR(3) DEFAULT 'EUR',
  `smtp_activo` TINYINT(1) DEFAULT 0,
  `smtp_host` VARCHAR(150) DEFAULT NULL,
  `smtp_puerto` INT DEFAULT 587,
  `smtp_usuario` VARCHAR(150) DEFAULT NULL,
  `smtp_clave` VARCHAR(255) DEFAULT NULL,
  `smtp_remitente` VARCHAR(150) DEFAULT NULL,
  `fondo_login_personalizado_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Fondos de login personalizados (subidos por el Dealer)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}fondos_login` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  `archivo` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Talleres (cuentas / tenants)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}talleres` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(150) NOT NULL,
  `tipo_negocio` ENUM('moviles','computadoras','ambos','automotriz','electro','otro') NOT NULL,
  `telefono` VARCHAR(30) DEFAULT NULL,
  `correo` VARCHAR(150) DEFAULT NULL,
  `reset_token` VARCHAR(64) DEFAULT NULL,
  `reset_token_expira` DATETIME DEFAULT NULL,
  `direccion` VARCHAR(255) DEFAULT NULL,
  `slogan` VARCHAR(150) DEFAULT NULL,
  `logo_panel` LONGTEXT DEFAULT NULL,
  `logo_hoja` LONGTEXT DEFAULT NULL,
  `moneda` VARCHAR(3) DEFAULT 'USD',
  `zona_horaria` VARCHAR(50) DEFAULT 'America/Mexico_City',
  `plan` ENUM('demo','starter','basico','pro','ilimitado') DEFAULT 'demo',
  `ordenes_limite` INT UNSIGNED DEFAULT 10,
  `ordenes_usadas_mes` INT UNSIGNED DEFAULT 0,
  `paquetes_extra` INT UNSIGNED DEFAULT 0,
  `demo_expira_en` DATETIME DEFAULT NULL,
  `estado` ENUM('activo','inactivo','vencido') DEFAULT 'activo',
  `clave_empresa_hash` VARCHAR(255) NOT NULL,
  `secret_2fa` VARCHAR(64) DEFAULT NULL,
  `terminos_condiciones` TEXT DEFAULT NULL,
  `color_documento` VARCHAR(7) DEFAULT '#1261F5',
  `bloques_hoja_json` TEXT DEFAULT NULL,
  `checklist_estado_json` TEXT DEFAULT NULL,
  `tema` ENUM('claro','oscuro') DEFAULT 'claro',
  `idioma` VARCHAR(5) DEFAULT 'es',
  `wizard_completado` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Usuarios del taller (Administrador / Recepcionista / Técnico)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}usuarios` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `nombre` VARCHAR(150) NOT NULL,
  `rol` ENUM('admin','recepcion','tecnico') NOT NULL,
  `clave_hash` VARCHAR(255) NOT NULL,
  `activo` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_usuarios_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Clientes del taller (reutilizables entre órdenes)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}clientes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `codigo_cliente` VARCHAR(20) NOT NULL,
  `nombre` VARCHAR(150) NOT NULL,
  `documento` VARCHAR(50) DEFAULT NULL,
  `telefono` VARCHAR(30) DEFAULT NULL,
  `correo` VARCHAR(150) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  UNIQUE KEY `codigo_por_taller` (`taller_id`,`codigo_cliente`),
  KEY `documento_por_taller` (`taller_id`,`documento`),
  CONSTRAINT `fk_clientes_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Órdenes de servicio
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}ordenes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `codigo` VARCHAR(20) NOT NULL,
  `cliente_id` INT UNSIGNED NOT NULL,
  `tecnico_id` INT UNSIGNED DEFAULT NULL,
  `equipo_tipo` VARCHAR(80) DEFAULT NULL,
  `equipo_modelo` VARCHAR(150) DEFAULT NULL,
  `falla` VARCHAR(255) DEFAULT NULL,
  `diagnostico` TEXT DEFAULT NULL,
  `repuestos_necesarios` TEXT DEFAULT NULL,
  `estado` ENUM('diagnostico','presupuesto','esperando_repuesto','reparacion','listo','entregado') DEFAULT 'diagnostico',
  `checklist_recepcion_json` TEXT DEFAULT NULL,
  `notas_tecnico` TEXT DEFAULT NULL,
  `foto_inicial` VARCHAR(255) DEFAULT NULL,
  `foto_final` VARCHAR(255) DEFAULT NULL,
  `total_presupuesto` DECIMAL(10,2) DEFAULT 0.00,
  `moneda` VARCHAR(3) DEFAULT 'USD',
  `fecha_recepcion` DATETIME NOT NULL,
  `fecha_cierre` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  UNIQUE KEY `codigo_por_taller` (`taller_id`,`codigo`),
  KEY `cliente_id` (`cliente_id`),
  KEY `tecnico_id` (`tecnico_id`),
  CONSTRAINT `fk_ordenes_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ordenes_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `{prefix}clientes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ordenes_tecnico` FOREIGN KEY (`tecnico_id`) REFERENCES `{prefix}usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Ítems del presupuesto de cada orden
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}orden_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `orden_id` INT UNSIGNED NOT NULL,
  `inventario_id` INT UNSIGNED DEFAULT NULL,
  `concepto` VARCHAR(150) NOT NULL,
  `cantidad` INT UNSIGNED DEFAULT 1,
  `precio_unitario` DECIMAL(10,2) DEFAULT 0.00,
  `subtotal` DECIMAL(10,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `orden_id` (`orden_id`),
  KEY `inventario_id` (`inventario_id`),
  CONSTRAINT `fk_items_orden` FOREIGN KEY (`orden_id`) REFERENCES `{prefix}ordenes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_items_inventario` FOREIGN KEY (`inventario_id`) REFERENCES `{prefix}inventario` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Historial / timeline de cada orden
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}orden_historial` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `orden_id` INT UNSIGNED NOT NULL,
  `usuario_id` INT UNSIGNED DEFAULT NULL,
  `nota` VARCHAR(500) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `orden_id` (`orden_id`),
  CONSTRAINT `fk_historial_orden` FOREIGN KEY (`orden_id`) REFERENCES `{prefix}ordenes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Inventario (equipos para venta y repuestos)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}inventario` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `tipo` ENUM('equipo','repuesto') NOT NULL,
  `nombre` VARCHAR(150) NOT NULL,
  `imagen` MEDIUMTEXT DEFAULT NULL,
  `costo_proveedor` DECIMAL(10,2) DEFAULT 0.00,
  `precio_venta` DECIMAL(10,2) DEFAULT 0.00,
  `porcentaje_ganancia` DECIMAL(5,2) DEFAULT 0.00,
  `stock` INT DEFAULT 0,
  `stock_minimo` INT DEFAULT 3,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_inventario_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Ventas directas (mostrador)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}ventas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `inventario_id` INT UNSIGNED DEFAULT NULL,
  `cliente_nombre` VARCHAR(150) DEFAULT NULL,
  `cantidad` INT UNSIGNED DEFAULT 1,
  `precio_unitario` DECIMAL(10,2) DEFAULT 0.00,
  `total` DECIMAL(10,2) DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_ventas_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Gastos extra (no ligados a orden ni a compra de inventario)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}gastos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `concepto` VARCHAR(150) NOT NULL,
  `categoria` VARCHAR(80) DEFAULT NULL,
  `monto` DECIMAL(10,2) DEFAULT 0.00,
  `fecha` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_gastos_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Tickets de soporte (taller <-> Dealer)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}tickets_soporte` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `asunto` VARCHAR(200) NOT NULL,
  `categoria` VARCHAR(80) DEFAULT NULL,
  `prioridad` ENUM('alta','media','baja') DEFAULT 'media',
  `estado` ENUM('abierto','proceso','resuelto') DEFAULT 'abierto',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_tickets_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}ticket_mensajes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id` INT UNSIGNED NOT NULL,
  `de` ENUM('taller','dealer') NOT NULL,
  `mensaje` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  CONSTRAINT `fk_mensajes_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `{prefix}tickets_soporte` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Facturación (cobros de suscripción por taller)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}facturas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `plan` VARCHAR(20) NOT NULL,
  `monto` DECIMAL(10,2) NOT NULL,
  `moneda` VARCHAR(3) DEFAULT 'USD',
  `estado` ENUM('pagado','pendiente','vencido') DEFAULT 'pendiente',
  `fecha_vencimiento` DATE NOT NULL,
  `fecha_pago` DATE DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_facturas_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Notificaciones internas del taller
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}notificaciones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `taller_id` INT UNSIGNED NOT NULL,
  `tipo` VARCHAR(30) NOT NULL,
  `titulo` VARCHAR(150) NOT NULL,
  `detalle` VARCHAR(300) DEFAULT NULL,
  `leida` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taller_id` (`taller_id`),
  CONSTRAINT `fk_notif_taller` FOREIGN KEY (`taller_id`) REFERENCES `{prefix}talleres` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Opciones generales de la instalación (equivalente a wp_options)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS `{prefix}opciones` (
  `clave` VARCHAR(100) NOT NULL,
  `valor` LONGTEXT DEFAULT NULL,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
