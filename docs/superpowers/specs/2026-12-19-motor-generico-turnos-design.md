# Motor genérico de turnos para negocios de servicios — diseño

Fecha: 2026-12-19. Estado: aprobado. Etapa 1 implementada (ver plan en docs/superpowers/plans/); etapas 2 a 4 pendientes.

## Intención y por qué

Haedo Barber cerró. El proyecto (web de turnos en PHP + MySQL) se reutiliza como un producto para otros negocios de servicios con agenda: barberías, estudios de tatuajes, estética, etc.

Modelo de entrega: **una instalación por cliente** (su web, su dominio, su base). Pedro la configura en cada alta y se la entrega. Una plataforma única donde los negocios se registren solos queda como camino futuro si hay escala. Hoy hay 2 o 3 clientes posibles, así que cada uno puede tener un **diseño propio** sobre un motor común.

El cliente en el que más confía Pedro es un local que reúne barbería, tatuajes, piercings, depilación, masajes y estética. Hoy una recepcionista agenda todo a mano por Instagram y WhatsApp. Ese caso es el más exigente y define los requisitos del motor: si lo resuelve, una barbería sola le sobra.

## Objetivos

- Que el motor sirva a un local con varios rubros y varios profesionales, no solo a una barbería.
- Darle a la recepcionista una herramienta que mejore su trabajo actual, sin reemplazarla.
- Separar el motor (común) del tema (identidad y diseño de cada cliente), para que arreglar un bug o agregar una función sea copiar código sin pisar lo del cliente.
- Poder armar una demo con la marca de un prospecto en minutos.

## No-objetivos (primera versión)

- Cobro online (Mercado Pago u otro). La seña se registra a mano.
- Plataforma multi-negocio (una sola instalación con varios clientes).
- Bot o API de WhatsApp, y mail de verificación al registrarse (ya planeados aparte).
- SEO (se hace al final, con el contenido cerrado).
- Panel de configuración completo desde el navegador (opción "B" de la conversación): se evalúa después con la experiencia de 2 o 3 clientes.

## Anti-objetivos (sería un fracaso aunque funcione)

- Que cada cliente nuevo obligue a tocar el código del motor.
- Que una actualización del motor pise el logo, los textos o los colores de un cliente.
- Que la recepcionista tenga que usar la web en vez de WhatsApp en lugar de ser ayudada por ella.
- Que el sistema anti-abuso de reservas (ya hecho) se rompa o se sature con los cambios.

## Restricciones

- Se mantiene PHP sin framework, MySQL/MariaDB, Apache, Bootstrap, y el modelo de seguridad actual (CSRF, sesiones, límites, `.htaccess`).
- Cada cambio de base de datos debe ser una migración idempotente más su reflejo en `schema.sql`, para no romper instalaciones existentes.
- Mobile-first: el uso principal es desde celular.
- Pedro commitea y pushea después de cada cambio (regla del proyecto).

## Estado actual (relevante)

- Tablas: `usuarios` (rol `admin`/`general`), `sedes`, `barberos` (cada uno con `sede_id`), `servicios` (sin categoría; precio fijo y duración), `turnos` (`usuario_id` obligatorio, `barbero_id`, `servicio_id`, estados y marca `requiere_confirmacion`).
- Cualquier barbero puede tomar cualquier servicio. La reserva es sede → barbero → servicio → fecha → hora.
- El horario es global (`config/turnos_helper.php`: Lun a Sáb 10:30–20:30), no por profesional.
- Los datos del negocio (nombre, logo, fotos, colores, textos de portada, contacto) están escritos en el código, parte en `config/site.php` y parte en las páginas y el CSS.
- Reglas anti-abuso ya hechas: 3 turnos por semana por cuenta, canasta de confirmación manual desde el 4.º, límite por IP, ausencias, anticipación.

## Enfoques considerados

**Para el diseño por cliente.**
1. *Una copia completa por cliente.* Simple, pero los bugs hay que corregirlos en cada copia y las copias se separan.
2. *Motor compartido y temas completos.* Libertad total, pero duplica páginas que podrían reutilizarse.
3. *Motor compartido y temas que solo reemplazan lo que cambian* (como los temas hijo de WordPress). **Elegido por Pedro.** Libertad de diseño sin duplicar código; exige una reorganización previa.

**Para la configuración por cliente.** Archivo por cliente (A), panel completo con asistente (B) o mixto (C). **Elegido: A** para empezar, dejando la puerta abierta a B.

**Para la seña de tatuajes.** Cobro online o registro manual. **Elegido: registro manual** en la primera versión.

## Diseño

El trabajo va en etapas. Después de cada una la web queda funcionando.

### Etapa 1 — Motor para un local con varios rubros

- **Categorías** de servicios (tabla `categorias`: nombre, orden, activo). Cada servicio pertenece a una.
- **Servicios**: modo de reserva `directa` o `solicitud`, tipo de precio `fijo`, `desde` o `consultar`, y una nota opcional de seña.
- **Quién hace qué**: tabla `servicio_profesional` (servicio ↔ profesional). Un profesional solo se ofrece para sus servicios.
- **Horarios por profesional**: tabla de franjas por día de la semana (varias por día) y tabla de francos o bloqueos por fecha. El horario global actual pasa a ser el valor por defecto para quien no tenga franjas propias.
- **Flujo de reserva** cambia a: categoría → servicio → profesional (o "cualquiera disponible") → día → hora.
- **Duraciones largas**: la grilla y las validaciones deben soportar servicios de varias horas.
- **Palabras configurables**: etiquetas para "profesional", "servicio" y "local" (por ejemplo "Barbero", "Tatuador"), tomadas de la configuración del cliente. Los nombres internos de las tablas (`barberos`, etc.) **no se renombran** en esta etapa para no arriesgar bases existentes.
- **Reserva directa** (barbería, masajes, depilación, estética): se mantiene el comportamiento actual, incluidas las reglas anti-abuso.
- **Solicitud** (tatuajes, piercings): tabla `solicitudes` separada (servicio, nombre, teléfono, descripción de la idea, preferencia de día/horario opcional, estado `nueva`/`contactada`/`agendada`/`descartada`). No reserva ningún horario. Tiene su propio límite por IP para evitar spam. La referencia visual es solo texto en la primera versión.

### Etapa 2 — Recepción

- **Rol `recepcion`**. Puede ver y manejar la agenda, cargar turnos manuales, resolver solicitudes y marcar la seña. No puede cambiar configuración del negocio, servicios, profesionales ni usuarios (eso sigue siendo `admin`).
- **Turnos manuales**: la recepcionista carga un turno a nombre de un cliente que escribió por WhatsApp o Instagram, sin que tenga cuenta. Para eso `turnos.usuario_id` pasa a admitir nulo y se agregan `cliente_nombre`, `cliente_telefono` y `origen` (`web` o `recepcion`). Los límites anti-abuso aplican solo a la reserva hecha por el propio cliente.
- **Solicitudes**: una pantalla con la lista, botón para abrir WhatsApp con el cliente y botón para convertir la solicitud en un turno manual.
- **Seña manual**: el turno guarda `sena_estado` (`no_aplica`, `pendiente`, `recibida`) y un monto opcional. Es solo un registro; no se cobra desde la web.

### Etapa 3 — Motor y temas

- Estructura: motor común más carpeta `temas/<cliente>/` con portada, estilos, imágenes, textos y configuración. Existe un tema base neutro.
- El motor busca cada vista primero en el tema del cliente y, si no existe, usa la del tema base.
- Se separa la lógica de las páginas públicas de su HTML para poder reemplazar solo el diseño.
- Se elimina del repositorio todo lo de Haedo (nombre, fotos, logo, teléfono, redes, mapa). La marca neutra queda como demo.
- La configuración del cliente (nombre, colores, etiquetas, contacto, horarios globales, reglas) vive en un archivo por cliente fuera del código del motor.

### Etapa 4 — Tema del primer cliente

- Diseño propio, basado en el análisis de su Instagram (publicaciones y estética) y en los datos que el cliente pase. Demo con su marca primero, no pública.

## Compatibilidad y migraciones

Cada etapa trae migraciones idempotentes (`migrations_006`, `007`, …) y actualiza `schema.sql`. La base de Haedo (`haedobarber_db`) no tiene turnos reales; se puede migrar sin riesgo.

## Decisiones que tomé yo (para revisar)

- No renombrar las tablas internas; solo las etiquetas visibles.
- Solicitudes en tabla aparte y no como turnos sin hora.
- Referencia visual de tatuajes solo como texto en la primera versión.
- Horario global como valor por defecto del horario por profesional.
- La recepción no administra usuarios ni configuración.
- Categoría → servicio → profesional como orden de reserva.

## Decisiones tras la revisión (mías; marcadas para que Pedro las revise)

- **Estructura de repos.** El repo del motor queda limpio, con `temas/base` y sin datos de ningún cliente. Cada cliente tiene su propio repo privado con su carpeta de tema, su configuración y sus `uploads/`. Para actualizar un cliente se copia el código nuevo del motor sobre su instalación sin tocar esa carpeta. La configuración del cliente (nombre, colores, etiquetas, contacto, horarios y reglas) pasa a un único archivo dentro de su carpeta, y `.env` queda solo para secretos (base, SMTP).
- **Choque de horarios con duraciones largas.** Se mantiene el bloqueo de fila del profesional dentro de una transacción (ya usado hoy), y se valida el solapamiento dentro de ese bloqueo, también para turnos de varias horas.
- **"Cualquiera disponible".** El profesional se asigna en el momento de reservar (el primero libre, dentro del mismo bloqueo), nunca queda sin asignar.
- **Límites anti-abuso en un local multirubro.** Siguen siendo por cuenta, pero con valores por cliente. Para este local, propongo subir el máximo por día a 2. Los turnos cargados por recepción no cuentan para el cupo del cliente.
- **Clientes sin cuenta.** Se identifican solo por nombre y teléfono (normalizado) guardados en el turno. No hay tabla de clientes en la primera versión; vincular sus turnos a una cuenta futura queda para después.
- **Recordatorios y avisos.** Los turnos manuales no envían mail. Su recordatorio llegará con el bot de WhatsApp. La recepcionista ve las solicitudes y reservas nuevas con un contador dentro del panel, sin mails.
- **Grilla.** El paso de la grilla es global (30 min por defecto) y se puede sobrescribir por servicio con un campo opcional. Los días cerrados y la anticipación mínima y máxima son iguales para todo el local.
- **Permisos de recepción.** Ve y maneja la agenda de todos los profesionales y sedes, y puede confirmar, rechazar y cancelar turnos de la canasta. No gestiona usuarios, configuración, servicios ni profesionales.
- **Etapa 3.** Se mantienen las URLs actuales (`public/...`), sin router nuevo. Las vistas se cargan con una función que busca primero en el tema del cliente. El JS del flujo de reserva es del motor; el tema puede sumar su propio CSS y JS.
- **Seña pendiente.** Por defecto, un turno con seña pendiente **sí bloquea** el horario y no vence solo: la recepcionista lo libera a mano. Esto puede cambiar según cómo trabaje el local.
- **Migración.** Los servicios existentes reciben una categoría "General" creada por defecto.

## Pendiente de definir con el cliente

- Si todos los profesionales comparten sede o hay más de un local.
- Si la depilación y los masajes los hace la misma persona o hay un equipo por rubro.
- Qué texto y qué monto de seña usan.
- Insumos de diseño: logo, fotos, colores y Instagram.
