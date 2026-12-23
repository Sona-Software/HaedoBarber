# Turnero

Aplicación web de turnos para barbería, desarrollada en PHP y MySQL. Este repositorio contiene el sitio público, panel de administración, gestión de usuarios, sedes, barberos, servicios, turnos y mensajes.

## Estructura

- `public/`: páginas servidas por Apache y recursos públicos (`assets/css`, `assets/js`, `assets/img`).
- `config/`: carga de entorno, conexión a la base de datos y validación de sesión.
- `controllers/`: acciones POST y controladores de autenticación/turnos.
- `services/`: correo y otros servicios de aplicación.
- `database/`: esquema inicial de MySQL. `schema.sql` borra y recrea tablas; usar sólo en una base vacía o con una copia de seguridad, nunca como migración sobre datos que se quieran conservar.
- `scripts/`: tareas manuales o programadas; no son páginas web.
- `libs/`: dependencias PHP locales (PHPMailer).
- `uploads/`: imágenes cargadas para sedes y barberos. No borrar ni reemplazar al reordenar el código.

## Desarrollo local con XAMPP

1. Ubicá el proyecto en `C:\xampp\htdocs\Turnero`.
2. Creá una base MySQL vacía llamada `turnero_db` y, sólo para una instalación nueva, importá `database/schema.sql`.
3. Copiá `.env.example` como `.env` y configurá `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` y los datos SMTP reales. La base por defecto es `turnero_db`.
4. Encendé Apache y MySQL; abrí `http://localhost/Turnero/`.

El `.htaccess` desactiva índices de directorio y bloquea archivos ocultos y carpetas internas si Apache tiene `AllowOverride` habilitado. Los datos reales de contacto, redes sociales y ubicación deben configurarse antes de publicar; no se deben reutilizar automáticamente los enlaces del negocio anterior.

## Primer uso (instalación vacía)

`database/schema.sql` crea todas las tablas vacías: no incluye usuarios, sedes, barberos ni servicios.

1. Creá el administrador desde la consola (no hay usuarios ni claves de prueba): `php scripts/crear_admin.php tu@correo.com "UnaClaveLarga123" [Nombre] [Apellido]`. La clave debe tener 10 a 72 caracteres, con letras y números. Si el email ya existe, agregá `--forzar` para cambiarle la clave y hacerlo admin.
2. Ingresá en `public/login.php` y abrí el panel de administración.
3. Cargá, en este orden: **Sedes** (con su galería), **Barberos** (asignados a una sede, con fotos) y **Servicios** (precio y duración).
4. Completá en `.env` los datos públicos (correo de contacto, Instagram, TikTok, WhatsApp, mapa).

Hasta que haya sedes, barberos y servicios cargados, el sitio muestra estados vacíos y no permite reservar turnos.

## Seguridad

- **Capa común**: `config/security.php` (se incluye al inicio de toda página/controlador). Provee sesión endurecida (`HttpOnly`, `SameSite=Lax`, `Secure` bajo HTTPS, `use_strict_mode`, regeneración de id al iniciar sesión, expiración por inactividad de 2 h y máximo de 12 h), CSRF (`csrf_field()` en cada formulario POST y `csrf_verify()` en cada controlador), escape de salida (`e()`), rate limiting y subida segura de imágenes.
- **Fuerza bruta / spam**: tabla `intentos_acceso`. Login: 5 fallos por IP+email, 20 por IP o 30 por email en 15 min bloquean temporalmente. Registro y contacto: 5 por hora por IP.
- **Recordarme**: cookie `remember` = `selector:validator`; en la base sólo se guarda el hash SHA-256 del validator y se compara con `hash_equals`. Se revoca al cerrar sesión o ante un validator incorrecto.
- **Contraseñas**: 10 a 72 caracteres, con letras y números.
- **Uploads**: sólo JPG/PNG/WebP validados por contenido (`finfo` + `getimagesize`), máx. 5 MB, nombre aleatorio; `uploads/.htaccess` impide ejecutar código.
- **Mapas**: `sedes.mapa_embed` acepta únicamente una URL `https://www.google.com/maps/embed...` (o un `<iframe>` viejo del que se extrae el `src`); se renderiza siempre como `<iframe>` propio.
- **Apache**: el `.htaccess` raíz agrega cabeceras de seguridad (CSP, X-Frame-Options, etc.), bloquea `.env`, `.sql`, `.md`, `.git` y las carpetas internas. HSTS y la redirección a HTTPS están comentados: activarlos cuando haya certificado. Requiere `AllowOverride All`. Lo ideal en producción es apuntar el DocumentRoot a una carpeta que no exponga el código interno.
- **"Recordar inicio de sesión"**: cookie `remember` (selector:validator, HttpOnly, SameSite=Lax, 30 días fijos, `Secure` sólo bajo HTTPS) con un token por dispositivo en la tabla `remember_tokens` (máx. 10 por usuario). Cerrar sesión revoca sólo el dispositivo actual. En una base existente correr `database/migrations_004_remember_tokens.sql` (si no, la app crea la tabla sola).
- **Migraciones**: en una base existente correr `database/migrations_002_security.sql` (crea `intentos_acceso`, agrega `usuarios.remember_selector`, invalida tokens viejos y borra las cuentas de prueba `*.test` sin turnos).
- Si el sitio está detrás de un proxy/balanceador que termina HTTPS, definir `TRUST_PROXY=1` en `.env` para respetar `X-Forwarded-Proto` / `X-Forwarded-For`.

## Motor multirubro (etapa 1)

El motor sirve a locales con varios rubros y profesionales (peluquería, barbería, tatuajes, estética, etc.).

- **Categorías** (`Admin > Categorías`): agrupan los servicios. Una categoría con servicios activos no se puede desactivar.
- **Servicios** (`Admin > Servicios`): cada uno tiene categoría, modo de reserva (`directa` o `solicitud`), tipo de precio (`fijo`, `desde`, `consultar`), duración (hasta 600 min), paso de grilla opcional y nota de seña.
- **Quién hace qué** (`Admin > Barberos > Servicios y horarios`): un servicio solo se ofrece con los profesionales que lo hacen. Un servicio sin profesionales no aparece al reservar.
- **Horarios por profesional**: sin franjas propias usa el horario del local; con franjas propias, los días sin franja no trabaja. Los **francos** bloquean fechas; si ya había turnos esos días, se avisa pero no se cancelan solos.
- **Reserva**: categoría, servicio, sede (si hay más de una), profesional o "Cualquiera disponible", día y hora. Las reglas anti-abuso se mantienen.
- **Solicitudes** (`Admin > Solicitudes`): los servicios en modo `solicitud` (tatuajes, piercing) no reservan horario: el cliente deja nombre, WhatsApp y su idea en `public/solicitud.php` y el local lo contacta.
- **Etiquetas**: `ETIQUETA_PROFESIONAL`, `ETIQUETA_PROFESIONALES`, `ETIQUETA_LOCAL`, `ETIQUETA_LOCALES` y `ETIQUETA_SERVICIO` en la configuración del tema cambian "Profesional", "Sede", etc.
- **Base existente**: aplicar la migración, que es idempotente (hacé un respaldo antes):

```powershell
C:\xampp\mysql\bin\mysql.exe -u root TU_BASE < database\migrations_006_motor_multirubro.sql
```

### Pruebas automáticas

Usan una base descartable `turnero_test` (se recrea sola; nunca toca la real). Requiere MySQL encendido:

```powershell
C:\xampp\php\php.exe tests\run.php
```

## Recepción (etapa 2)

- El admin da el rol en **Usuarios > Hacer recepción**. Al ingresar, recepción va directo a la agenda y no puede tocar servicios, profesionales, sedes, usuarios ni configuración.
- **Nuevo turno**: carga turnos de gente que escribió por WhatsApp o Instagram, sin cuenta. Respeta horarios, francos y turnos ocupados, pero no la anticipación que rige para el cliente. No cuenta para los límites ni manda mail.
- **Solicitudes > Agendar turno**: convierte una solicitud (por ejemplo, un tatuaje) en turno.
- **Seña**: se anota como pendiente o recibida, con monto opcional. No se cobra desde la web y el turno bloquea el horario igual.
- **Base existente**: aplicar la 006 y después la 007 (idempotentes):

```powershell
Get-Content database\migrations_007_recepcion.sql | C:\xampp\mysql\bin\mysql.exe -u root TU_BASE
```

## Motor y temas (etapa 3)

El motor es igual para todos los clientes; lo propio de cada uno (nombre, contacto, horarios, reglas, logo, colores y, si hace falta, páginas enteras) va en `temas/<cliente>/`. Se elige con `TEMA=<cliente>` en `.env`. Cómo armar una demo: [temas/README.md](temas/README.md).

Las palabras por defecto pasaron a ser neutras ("Profesional"): para una barbería, poner `ETIQUETA_PROFESIONAL=Barbero` y `ETIQUETA_PROFESIONALES=Barberos` en la configuración. Los datos del negocio que antes iban en `.env` se siguen leyendo mientras no haya un tema de cliente activo, así que una instalación anterior no se rompe.

## Mantenimiento de seguridad

- **Actualizar PHP**: en octubre de 2026 se publicaron parches críticos (CVE-2026-109618 y CVE-2026-109619, RCE en PHP < 8.2.35 / 8.3.36 / 8.4.27 / 8.5.12; ver php.net/ChangeLog-8.php). XAMPP no trae aún un instalador con esas versiones: hay que reemplazar la carpeta `C:\xampp\php` por el zip Thread Safe x64 de windows.php.net/download (conservando `php.ini` y verificando el SHA256), siempre con copia previa de `htdocs`, `php.ini`, `apache\conf` y un dump de la base (`mysqldump -u root turnero_db > backup.sql`).
- **Revisar versiones**: `C:\xampp\php\php.exe -v`, `C:\xampp\apache\bin\httpd.exe -v`, `C:\xampp\mysql\bin\mysql.exe --version`, `C:\xampp\phpMyAdmin\README` (versión) y `const VERSION` en `libs/PHPMailer/PHPMailer.php`.
- **Actualizar PHPMailer**: bajar la release oficial desde github.com/PHPMailer/PHPMailer/releases y reemplazar sólo `Exception.php`, `PHPMailer.php` y `SMTP.php` en `libs/PHPMailer/`.
- **Apache / phpMyAdmin**: seguir httpd.apache.org/security y phpmyadmin.net/security; phpMyAdmin debe quedar accesible sólo desde `localhost` (`Require local`, como viene en XAMPP).
- **php.ini recomendado**: `expose_php=Off`, `display_errors=Off`, `session.use_strict_mode=1`, `session.cookie_httponly=1`, `session.upload_progress.enabled=0`, `post_max_size` y `upload_max_filesize` acotados (la app acepta imágenes de hasta 5 MB). No exponer `/php-cgi/` (CVE-2024-4577): PHP debe correr como `mod_php`.
- No exponer el servidor a internet con una versión de PHP sin parchear; reiniciar Apache tras cada cambio de configuración.
