# ORDENA — Organización y Registro Digital para Empresas y Negocios de Asistencia

ORDENA es un SaaS auto-hospedado (estilo WordPress: lo subes a tu propio hosting) para que un **Dealer** administre y venda el sistema a **talleres de reparación** (celulares, computadoras, electrodomésticos, autos, etc.), que a su vez gestionan sus órdenes de trabajo, clientes, inventario y balance desde su propio panel.

No es un servicio centralizado: cada Dealer lo instala en su propio hosting con su propia base de datos, y desde ahí crea y administra los talleres que usan el sistema bajo su marca.

## Capturas de pantalla

<table>
<tr>
<td align="center"><img src="docs/screenshots/inicio.png" width="270"><br><sub>Inicio</sub></td>
<td align="center"><img src="docs/screenshots/ordenes.png" width="270"><br><sub>Órdenes de trabajo</sub></td>
<td align="center"><img src="docs/screenshots/galeria-danos.jpg" width="270"><br><sub>Galería de daños</sub></td>
</tr>
<tr>
<td align="center"><img src="docs/screenshots/clientes.jpg" width="270"><br><sub>Clientes</sub></td>
<td align="center"><img src="docs/screenshots/balance.jpg" width="270"><br><sub>Balance y ganancias</sub></td>
<td align="center"><img src="docs/screenshots/configuracion.jpg" width="270"><br><sub>Configuración</sub></td>
</tr>
<tr>
<td align="center"><img src="docs/screenshots/soporte.jpg" width="270"><br><sub>Soporte</sub></td>
<td></td>
<td></td>
</tr>
</table>

## Licencia

Este repositorio es público con fines de referencia y portafolio. El código **no tiene una licencia de código abierto** — no está autorizado su uso, copia, modificación o redistribución sin permiso explícito del autor. Todos los derechos reservados.

Este paquete instala ORDENA en tu hosting siguiendo el mismo
flujo que el famoso instalador de 5 minutos de WordPress:
tú solo pones los datos de tu base de datos y el instalador
crea automáticamente todas las tablas necesarias.

## 1. QUÉ NECESITAS ANTES DE EMPEZAR
- Hosting con PHP 7.4 o superior.
- Una base de datos MySQL creada en tu panel de hosting
  (cPanel, Plesk, etc.), o los permisos para que el propio
  instalador la cree por ti (algunos hostings lo permiten).
- Los datos de conexión a esa base de datos:
    · Servidor (host)      → normalmente "localhost"
    · Nombre de la base de datos
    · Usuario de MySQL
    · Contraseña de MySQL

Si no tienes estos datos, tu proveedor de hosting te los
puede dar — en cPanel se encuentran en la sección
"Bases de datos MySQL".

## 2. CÓMO SUBIR EL PAQUETE
Sube TODO el contenido de esta carpeta (tal cual está,
respetando la estructura) a la raíz de tu hosting o a la
carpeta/subdominio donde quieras que viva ORDENA. Por FTP o
por el Administrador de archivos de tu panel de hosting.

Estructura del paquete:

    /                       ← raíz de tu sitio
    ├── install/            ← el instalador (se usa una sola vez)
    │   ├── index.php
    │   └── includes/
    │       ├── schema.sql
    │       └── config-sample.php
    ├── includes/            ← lógica compartida del login real
    │   ├── auth.php
    │   ├── totp.php
    │   └── login-layout.php
    ├── api/                 ← endpoints reales conectados a la BD
    │   ├── clientes.php      ← listar, buscar, crear y editar clientes
    │   ├── ordenes.php       ← crear/listar/detalle, presupuesto, fotos,
    │   │                        estado, técnico, historial
    │   ├── inventario.php    ← repuestos, equipos y venta directa
    │   ├── balance.php       ← resumen financiero real por período
    │   ├── fotos.php         ← subida real de fotos de las órdenes
    │   ├── taller.php        ← configuración general + Asistente de
    │   │                        bienvenida (complete_wizard)
    │   ├── config.php        ← las 7 pestañas de Configuración de empresa
    │   ├── soporte.php       ← tickets (compartido: taller y Dealer)
    │   ├── talleres.php      ← Panel del Dealer: crear/listar/eliminar/
    │   │                        activar/cambiar plan de talleres
    │   ├── facturacion.php   ← Panel del Dealer: facturas reales
    │   └── dealer-config.php ← Panel del Dealer: marca, precios,
    │                            notificaciones, distribución
    ├── uploads/             ← archivos subidos por los talleres
    │   ├── ordenes/{taller_id}/   ← fotos de las órdenes
    │   └── talleres/{taller_id}/  ← logos de cada taller
    ├── index.php            ← Landing page pública
    ├── login.php             ← Login real del taller, Paso 1
    ├── login-rol.php         ← Login real del taller, Paso 2 (y
    │                            redirige al Wizard si aún falta)
    ├── logout.php
    ├── dealer-login.php      ← Login real del Dealer
    ├── dealer-logout.php
    ├── setup-taller-prueba.php  ← crea un taller de prueba rápido
    ├── dealer-panel.html     ← Panel del Dealer
    ├── modulo-ordenes.html   ← Panel del taller
    ├── onboarding-wizard.html ← Asistente de bienvenida (real y bloqueante)
    ├── login-ordena.html     ← prototipo visual del login (ya no se usa)
    └── README.txt            ← este archivo

## 3. EJECUTAR EL INSTALADOR
Abre en tu navegador:

    https://tu-dominio.com/install/

El asistente te guiará por 4 pasos, igual que WordPress:

    Paso 1 — Verifica que tu servidor cumple los requisitos
             (PHP, extensiones PDO/PDO MySQL, permisos de
             escritura).

    Paso 2 — Pides los datos de tu base de datos (host,
             nombre, usuario, contraseña, prefijo de tablas).

    Paso 3 — El instalador prueba la conexión, CREA la base
             de datos si hace falta, y CREA TODAS LAS TABLAS
             automáticamente a partir de includes/schema.sql.
             No necesitas tocar phpMyAdmin ni escribir SQL
             a mano.

    Paso 4 — Creas tu cuenta de Dealer (nombre, correo y
             contraseña) — la cuenta principal desde la que
             administrarás todos los talleres.

Al terminar, el instalador:
  - Genera automáticamente el archivo config.php en la raíz
    del sitio (junto a dealer-panel.html), con tus datos de
    conexión y una clave secreta única generada al azar.
  - Crea un archivo install.lock para evitar que el
    instalador se vuelva a ejecutar por accidente y borre
    o duplique tu configuración.

## 4. DESPUÉS DE INSTALAR
Por seguridad, elimina o renombra la carpeta /install/ de tu
servidor una vez termines — ya no la necesitas, y dejarla
activa es un riesgo de seguridad (cualquiera podría intentar
volver a ejecutarla).

El archivo config.php contiene las credenciales de tu base
de datos: no lo compartas ni lo subas a repositorios públicos.

## 5. SI NECESITAS REINSTALAR DESDE CERO
Elimina manualmente los archivos config.php e install.lock
de la raíz del sitio (esto NO borra los datos ya guardados
en tu base de datos, solo la configuración de conexión) y
vuelve a visitar /install/.

## 6. PROBAR EL LOGIN REAL (recién conectado a la base de datos)
Después de instalar, visita:

    https://tu-dominio.com/setup-taller-prueba.php

Esto crea un taller de prueba y un usuario Administrador
reales en tu base de datos, y te muestra en pantalla:
  - Nombre de la empresa y clave de empresa (Paso 1 del login)
  - Una clave secreta 2FA nueva (agrégala a Google Authenticator
    como "entrada manual") + el código de 6 dígitos válido en
    ese momento, para que puedas probar sin esperar
  - Rol, nombre y clave individual (Paso 2 del login)

Luego visita:

    https://tu-dominio.com/login.php

y usa esos datos. Si todo es correcto, entrarás de verdad
autenticado contra la base de datos y llegarás a
modulo-ordenes.html con tu sesión abierta.

Por seguridad, este script se bloquea después de ejecutarse
una vez (crea setup-taller-prueba.lock). Elimínalo de tu
servidor una vez termines de probar.

IMPORTANTE: login.php y login-rol.php son el LOGIN REAL, ya
conectado a la base de datos. El archivo login-ordena.html
que también viene en este paquete es el prototipo visual
original (datos simulados en JavaScript) — ya no es el que
debes usar para entrar; se conserva solo como referencia de
diseño.

## 7. MÓDULO DE CLIENTES — YA CONECTADO A LA BASE DE DATOS
Dentro de modulo-ordenes.html, la sección "Clientes" ya lee y
escribe directamente en tu base de datos real (tabla
`clientes`), a través de api/clientes.php:

  - El listado y el buscador consultan la base de datos en
    vivo (con la cantidad de órdenes y la última visita de
    cada cliente).
  - "+ Nuevo cliente" crea el registro de verdad, generando
    el código de cliente correlativo (CLI-000185, ...) y
    evitando duplicados por documento de identidad.

Para probarlo: inicia sesión con login.php (ver punto 6),
entra a Clientes, y crea uno nuevo — al recargar seguirá ahí,
porque ya vive en tu base de datos.

La ficha individual del cliente (historial de órdenes) aún
muestra datos de ejemplo — se conectará cuando conectemos el
módulo de Órdenes.

## 8. MÓDULO DE ÓRDENES — YA CONECTADO A LA BASE DE DATOS
Dentro de modulo-ordenes.html, "Órdenes de trabajo" ya lee y
escribe directamente en la base de datos real, a través de
api/ordenes.php:

  - El listado, el buscador y los filtros por estado consultan
    la base de datos en vivo (cliente, equipo, técnico, total
    y fecha reales).
  - "+ Nueva orden" crea la orden de verdad: busca o crea el
    cliente (usando la misma API de Clientes), genera el
    código correlativo por año (OS-2026-000001, ...), guarda
    el checklist de estado físico, las notas del técnico y las
    líneas de presupuesto.
  - Al abrir una orden (👁️ / ✎ desde el listado, o desde la
    Galería de daños), se cargan sus datos reales: cliente,
    equipo, checklist, presupuesto, técnico asignado e
    historial.
  - Cambiar el estado, reasignar el técnico y añadir apuntes
    al historial ya se guardan en la base de datos — no solo
    en la pantalla.
  - Cuando una orden pasa a "Entregado", se suma 1 al contador
    de órdenes usadas del mes de ese taller (tal como se
    definió: el cupo del plan se cuenta al cerrar la orden, no
    al crearla).
  - Imprimir y Notificar al cliente (WhatsApp/correo) ahora
    usan los datos reales de la orden abierta.

Para probarlo: inicia sesión, crea una orden nueva de punta a
punta, ábrela desde el listado, cambia su estado y agrega un
apunte — todo persiste al recargar la página.

Lo que aún NO está conectado en esta pasada: la carga de fotos
(sigue siendo solo un botón visual) y la edición del checklist
de estado físico según el tipo de negocio del taller (hoy usa
una lista fija de ejemplo, no la configurada en el Wizard).

## 9. MONEDA DEL TALLER — YA SE PROPAGA A TODO EL PANEL
En Configuración → Moneda y zona horaria, al elegir una moneda
(USD/EUR/COP/PEN) y darle "Guardar cambios", el valor se
guarda de verdad en tu base de datos (api/taller.php) y se
aplica de inmediato en todo el panel: los totales de
presupuesto de Nueva orden y de cada orden abierta cambian de
símbolo y código al instante, y las tarjetas del dashboard
(Inicio) y de Balance/Inventario también actualizan su símbolo.

Nota honesta: los montos de Balance e Inventario en el
dashboard siguen siendo datos de ejemplo (esos módulos aún no
están conectados a la base de datos) — lo que cambia ahí es
el símbolo/formato de moneda, no el valor real, hasta que
conectemos esos módulos. Las órdenes de trabajo sí manejan su
monto real en la moneda del taller de principio a fin.

## 10. CORRECCIÓN VISUAL: columnas "Total" y "Fecha" pegadas
En el listado de Órdenes de trabajo, las columnas TOTAL y
FECHA aparecían una junto a la otra sin espacio (por la
alineación a la derecha de TOTAL). Se corrigió agregando
separación entre todas las columnas de esa tabla.

## 11. INVENTARIO Y BALANCE — YA CONECTADOS
"Inventario" (repuestos y equipos para venta) y "Balance y
ganancias" ya leen y escriben en tu base de datos real, a
través de api/inventario.php y api/balance.php:

  - Inventario: listar/buscar por pestaña (Repuestos / Equipos
    para venta), crear y editar ítems (con el % de ganancia
    vinculado bidireccionalmente al precio, como se definió),
    y "Venta directa" desde el botón VENTA del dashboard —
    descuenta stock de verdad y emite un comprobante de venta
    imprimible (no fiscal).
  - Balance: los 4 períodos (Este mes / Mes anterior / Últimos
    3 meses / Este año) calculan ingresos, costos, gastos
    extra y ganancia neta reales a partir de las órdenes y
    ventas guardadas. "+ Añadir gasto" guarda de verdad. Las
    "Órdenes que más ganancia dejaron" también son reales.
    "Exportar PDF" genera un reporte imprimible real del
    período que estés viendo.

ACTUALIZACIÓN: el costo de repuestos usados en cada orden ya
está enlazado al inventario real (ver punto 14 más abajo) —
esta nota quedó obsoleta, se conserva solo como historial de
lo que se corrigió.

## 12. PÁGINA DE INICIO Y ACCESO DEL DEALER — NUEVO
index.php es ahora la puerta de entrada pública del sitio:
una landing page explicando qué es ORDENA, con dos botones
arriba:

  - "Área de Clientes" → login.php (talleres ya con cuenta)
  - "Dealer"           → dealer-login.php (login real del
                          Dealer, nuevo — antes no existía
                          ningún control de acceso para entrar
                          a dealer-panel.html)

dealer-login.php valida correo + contraseña contra la cuenta
que creaste en el instalador (tabla `dealers`) y abre una
sesión antes de dejarte entrar al panel.

Además, "Crear cuenta" en el Panel del Dealer ya crea talleres
REALES en la base de datos (api/talleres.php): pide contraseña
y confirmación de contraseña, genera el secreto 2FA
automáticamente, crea el taller y su usuario Administrador
inicial, y te muestra en pantalla todas las credenciales para
que se las envíes al taller (empresa, clave, secreto 2FA,
usuario, clave individual) — listas para usar en login.php.

El logo del login ahora tiene un recuadro blanco detrás para
que resalte sobre cualquier fondo de color que elijas.

ACTUALIZACIÓN: api/dealer-config.php y api/talleres.php ya SÍ
exigen la sesión de dealer-login.php para aceptar cambios —
esta nota quedó obsoleta, se conserva solo como historial.

## 13. EL ASISTENTE DE BIENVENIDA (WIZARD) YA ESTÁ CONECTADO
onboarding-wizard.html ya no es un prototipo visual — es real
y bloqueante:

  - Si un taller inicia sesión y todavía no completó el
    Wizard, login-rol.php lo manda ahí ANTES que a su panel,
    sin importar el rol con el que entre.
  - El nombre de la empresa aparece bloqueado (ya lo fijó el
    Dealer). El tipo de negocio, teléfono, checklist de
    recepción, logos, dirección, slogan, moneda y zona horaria
    se guardan de verdad al terminar.
  - Los logos se suben de verdad (con la misma compresión que
    el resto del sitio). El tipo de negocio solo se puede fijar
    una vez — después queda bloqueado, tal como se definió.

Nota: setup-taller-prueba.php sigue creando talleres con el
Wizard ya marcado como completado (para no interrumpir pruebas
rápidas). Para probar el Wizard real de punta a punta, crea un
taller desde el Panel del Dealer — ese sí pasa por ahí.

## 14. COSTO DE REPUESTOS ENLAZADO AL INVENTARIO REAL
Cuando armas el presupuesto de una orden (al crearla o después,
ver punto 16), ya puedes elegir "+ Repuesto del inventario" en
vez de solo texto libre. Al hacerlo:

  - Se valida que haya stock suficiente antes de guardar nada.
  - Se descuenta el stock real del inventario.
  - El Balance calcula el costo real de esos repuestos (antes
    siempre mostraba $0.00 en esa línea).

Las líneas de texto libre (sin enlazar a inventario) siguen sin
sumar costo, porque no tienen un costo de proveedor conocido —
eso es correcto, no un error.

## 15. SOPORTE — YA FUNCIONA EN AMBOS LADOS
El taller tiene una sección "Soporte" en su menú (antes existía
el enlace pero la pantalla nunca se construyó): puede ver todos
sus tickets (abiertos/en proceso/resueltos, con prioridad),
abrir el hilo completo de la conversación, y seguir respondiendo
ahí mismo. El Dealer ve todos los tickets de todos los talleres,
responde, y cambia el estado — todo persiste de verdad.

## 16. PRESUPUESTO DE UNA ORDEN YA CREADA — AHORA EDITABLE
Antes, el presupuesto solo se podía definir al crear la orden
— no había forma de modificarlo después. Ahora, en el Detalle
de cualquier orden, el botón "💾 Guardar presupuesto" guarda
los cambios de verdad: si quitas o cambias un repuesto,
el stock del inventario se ajusta correctamente (se devuelve
lo anterior y se descuenta lo nuevo), validando que siempre
haya stock suficiente antes de confirmar nada.

## 17. CORREO AUTOMÁTICO AL CREAR UNA CUENTA — NUEVO
Cuando el Dealer crea un taller nuevo desde su panel, además de
mostrar la ventana con las credenciales (y el botón de WhatsApp),
ORDENA envía automáticamente un correo al taller con el mismo
membrete y colores de la marca, incluyendo:

  - Correo y clave de empresa (Paso 1 del login)
  - Clave secreta 2FA y el código válido en ese momento
  - Rol, nombre y clave individual (Paso 2 del login)

El correo se envía con la función mail() nativa de PHP —
funciona en la mayoría de hostings sin configurar nada extra,
usando sendmail. Si tu hosting requiere un servidor SMTP
externo para que el correo no caiga en spam (o no se envíe en
absoluto), el único archivo que habría que adaptar es
includes/mailer.php.

Si el envío falla, la creación del taller NO se cancela — solo
verás un aviso en la ventana de credenciales indicando que
debes compartir los datos manualmente (con el botón de
WhatsApp, por ejemplo).

## 18. "OLVIDÉ MI CONTRASEÑA" — NUEVO
Tanto el login del taller (login.php) como el del Dealer
(dealer-login.php) tienen ahora un enlace "¿Olvidaste tu
contraseña?" que lleva a un flujo de recuperación por correo:

  1. Escribes tu correo → si existe una cuenta con ese correo,
     recibes un enlace de un solo uso, válido por 1 hora.
  2. Al abrir el enlace, eliges una contraseña nueva.
  3. Te devuelve al login con un aviso de éxito.

Por seguridad, el mensaje del paso 1 es siempre el mismo, exista
o no una cuenta con ese correo — así nadie puede usar ese
formulario para averiguar qué correos están registrados.

Esto aplica a la CLAVE DE EMPRESA (taller) y a la clave del
DEALER — ambas tienen correo propio registrado. Los usuarios
individuales (Paso 2 del login del taller: Administrador,
Recepcionista, Técnico) no tienen correo propio en el sistema,
así que no pueden recuperar su clave por sí mismos — el
Administrador del taller se la cambia desde Configuración →
Usuarios y roles → ícono 🔑.

IMPORTANTE: esta función agrega columnas nuevas a las tablas
`talleres` y `dealers` (reset_token, reset_token_expira). Si ya
instalaste ORDENA antes de este cambio, necesitas la
instalación en limpio que se explica en el punto 5 más arriba —
reemplazar solo los archivos no le agrega esas columnas a tu
base de datos ya existente.

## 19. BOTÓN DE DONAR (PAYPAL) — NUEVO
El Dealer puede activar, desde su Panel → Configuración del
panel, un botón "💛 Donar" que aparece en la barra superior de
TODOS los talleres, junto al botón de Soporte.

  - Se activa/desactiva con una sola casilla — sin reinstalar
    nada ni tocar código.
  - Aunque el botón diga "Donar", es un COBRO FIJO real (tipo
    "Comprar ahora" de PayPal, no una donación de monto libre)
    — el taller no puede cambiar el monto al pagar.
  - El correo de PayPal, el monto y la moneda se configuran ahí
    mismo, y se pueden cambiar cuando quieras. El botón muestra
    el monto exacto en su propio texto (ej. "💛 Donar €5.00").
  - Si está desactivado, el botón simplemente no aparece en
    ningún panel de taller — no hace falta que cada taller haga
    nada de su lado.

Es una configuración GLOBAL del Dealer (aplica igual a todos
los talleres), pensada para casos como ofrecer una prueba
gratuita mientras se recauda apoyo por un monto fijo.

## 20. CORREO POR SMTP REAL — NUEVO (recomendado para InfinityFree)
Muchos hostings gratuitos (InfinityFree entre ellos) BLOQUEAN
por política la función mail() nativa de PHP. Si tu hosting es
de esos, los correos automáticos de ORDENA (bienvenida, claves,
2FA, recuperar contraseña) no van a llegar aunque todo lo demás
funcione perfecto — no es un error de ORDENA, es una restricción
del hosting gratuito.

La solución: Panel del Dealer → Configuración del panel →
"✉️ Correo SMTP" — ahí conectas ORDENA a un correo real (por
ejemplo Gmail) para que el envío pase por ahí en vez de por la
función bloqueada del hosting.

Para usar Gmail:
  1. Entra a tu cuenta de Google → Seguridad → activa la
     Verificación en 2 pasos (si no la tienes activada).
  2. Busca "Contraseñas de aplicaciones" en esa misma sección
     y genera una nueva — te va a dar un código de 16 letras.
  3. En ORDENA, activa la casilla, y llena:
       Servidor:    smtp.gmail.com
       Puerto:      587
       Usuario:     tu correo completo de Gmail
       Contraseña:  el código de 16 letras (NO tu clave normal)
  4. Guarda, y usa el botón "📧 Enviar correo de prueba" para
     confirmar que de verdad está llegando antes de confiar en
     ello.

Si no activas esto, ORDENA sigue intentando con mail() nativo
como respaldo — pero si tu hosting lo bloquea, simplemente no
llegará nada, silenciosamente.

## 21. ESTADO FINAL DEL PROYECTO
TODO lo siguiente está conectado a la base de datos real, de
punta a punta — nada de lo que ves en pantalla es un dato de
ejemplo salvo donde se indica lo contrario:

MÓDULO DEL TALLER (modulo-ordenes.html):
  ✓ Login real con 2FA (nombre de empresa o correo)
  ✓ Clientes (listar, buscar, crear, ficha completa, editar)
  ✓ Órdenes de trabajo (crear, listar, detalle, cambiar
    estado, reasignar técnico, historial, notas)
  ✓ Presupuesto con repuestos reales de inventario, editable
    después de creada la orden
  ✓ Fotos reales (subida como archivo, no de ejemplo)
  ✓ Checklist de estado físico configurable por el taller
  ✓ Inventario (repuestos y equipos, venta directa)
  ✓ Balance con costo de repuestos real
  ✓ Configuración de empresa completa (7 pestañas)
  ✓ Soporte (crear tickets, ver el hilo, responder)
  ✓ Moneda del taller aplicada a todo el panel
  ✓ Asistente de bienvenida (Wizard) bloqueante y real

PANEL DEL DEALER (dealer-panel.html):
  ✓ Login propio real (dealer-login.php)
  ✓ Talleres (listar, crear, eliminar, activar/desactivar,
    cambiar plan, paquetes extra)
  ✓ Facturación real (se genera sola al salir de DEMO)
  ✓ Soporte (ver todos los tickets, responder, cerrar)
  ✓ Configuración completa (marca, precios, notificaciones,
    distribución de tarjetas)
  ✓ Los 4 endpoints del Dealer exigen su sesión real

FUERA DE LOS DOS PANELES:
  ✓ index.php — landing pública con accesos a ambos paneles
  ✓ Logo real de ORDENA en todo el sitio (no texto)

PENDIENTE HONESTO (nada crítico, ideas para seguir mejorando):
  - Un taller que abre directo dealer-panel.html sin pasar por
    dealer-login.php verá la pantalla de Talleres vacía por un
    instante antes de ser redirigido — es el comportamiento
    esperado de la seguridad, no un error, pero puede sentirse
    confuso; siempre entra por dealer-login.php o por el botón
    "Dealer" de index.php.
  - uploads/ordenes/ y uploads/talleres/ necesitan permisos de
    escritura (755 o 775) en tu hosting para que las fotos y
    los logos se puedan guardar.

Este ZIP reemplaza cualquier versión anterior que hayas subido.
Sube TODO su contenido de una sola vez, sobrescribiendo lo que
ya tengas en el hosting — no mezcles archivos sueltos de
descargas anteriores con este paquete, para evitar
inconsistencias entre versiones.

## Historial de versiones

### ORDENA v4.2 — Endurecimiento de seguridad
- Se corrigieron 3 puntos de XSS almacenado (notas del historial de una orden y mensajes de tickets de soporte, en el panel del taller y en el del Dealer) que insertaban texto sin escapar en la página — ahora se escapan igual que el resto del sitio.
- Los tres logins (taller, individual y Dealer) ahora aplican una pausa progresiva tras intentos fallidos, para dificultar la fuerza bruta sobre contraseña/2FA, sin necesidad de tablas nuevas.
- Las cookies de sesión se configuran explícitamente con HttpOnly, SameSite=Lax y Secure (cuando el sitio corre por HTTPS), en vez de depender de la configuración por defecto del hosting.
- La contraseña SMTP guardada por el Dealer ahora se cifra en la base de datos (AES-256, con la clave secreta única de la instalación) en vez de guardarse en texto plano. **Si ya tenías una configuración SMTP guardada de una versión anterior, vuelve a escribir la contraseña una vez en Configuración del panel → Correo SMTP** — con el cambio de formato, la que estaba guardada ya no es legible.

### ORDENA v4.1 — Peso mexicano
- Se añade MXN ($), Peso Mexicano, a la configuración del taller y del Dealer.
- MXN está disponible desde el asistente de instalación y en las opciones de PayPal.
- Presupuestos, órdenes, inventario, ventas, balances, reportes e impresión usan el símbolo configurado.

### ORDENA v4.0 — Curvas KPI restauradas
- El panel del taller vuelve a utilizar exactamente sus minigráficas originales, con sus colores y resplandores propios.
- El Dealer sustituye el símbolo angular por una curva SVG amplia y suave.
- Cada curva del Dealer conserva el color correspondiente a su categoría y un resplandor desvanecido.

### ORDENA v3.9 — Tema del Dealer persistente
- El tema claro u oscuro se guarda inmediatamente al seleccionarlo.
- La lectura del tema usa una consulta exclusiva, ligera y sin caché.
- Se conserva una copia local para evitar volver al tema claro si hay una interrupción temporal.
- El botón Guardar preferencias también verifica y reaplica el tema confirmado por el servidor.
- Las minigráficas de todas las tarjetas recuperan su curva amplia, suave y coloreada.
- El tamaño y el trazo de estas curvas permanecen iguales en los temas claro y oscuro.

### ORDENA v3.8 — Recarga independiente de logos
- Los logos del Dealer, login y landing se cargan desde una consulta exclusiva y ligera.
- Se desactiva la caché de la API de marca para reflejar inmediatamente el último logo guardado.
- El preview del logo del landing ya no comienza con una imagen vacía o rota.
- La marca sigue cargando aunque falle una preferencia opcional de una instalación anterior.

### ORDENA v3.7 — Logos persistentes y marca del landing
- El Dealer verifica que los logos del panel y del login queden realmente guardados antes de confirmarlo.
- Al terminar de guardar, la interfaz vuelve a cargar la marca persistida desde el servidor.
- Se añadió un logo independiente para el sitio web público desde Dealer > Configuración > Marca y perfil.
- El instalador limpio crea el campo logo_landing y las instalaciones anteriores se actualizan automáticamente.
- El landing usa el logo público configurado y conserva su imagen predeterminada si la base de datos no está disponible.
