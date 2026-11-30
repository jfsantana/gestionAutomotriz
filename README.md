# AutoBitacora — Gestión de Mantenimiento Automotriz

Aplicación web multiempresa para gestionar clientes, vehículos, servicios, órdenes de mantenimiento y próximos vencimientos de talleres y concesionarios. Incluye administración de suscripciones SaaS y un portal independiente para propietarios de vehículos.

**Estado:** aplicación funcional en pruebas. Este documento describe las funcionalidades implementadas; no constituye una certificación de producción.

> **¿Vas a utilizar el sistema?** Consulta el [Manual de usuario](Documentacion/Manual-de-Usuario.md). Este README está dirigido principalmente a quienes instalan, mantienen o colaboran en el repositorio.

## Contenido

- [Funcionalidades](#funcionalidades)
- [Perfiles y alcance](#perfiles-y-alcance)
- [Tecnologías y requisitos](#tecnologías-y-requisitos)
- [Instalación local](#instalación-local)
- [Correo y tareas programadas](#correo-y-tareas-programadas)
- [Verificación de WhatsApp](#verificación-de-whatsapp)
- [Notificaciones multicanal](#notificaciones-multicanal)
- [Integridad y operaciones sensibles](#integridad-y-operaciones-sensibles)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Pruebas y mantenimiento](#pruebas-y-mantenimiento)
- [Colaboración en GitHub](#colaboración-en-github)

## Funcionalidades

Las seis tarjetas de funcionalidades incluyen escenas ilustrativas distintas de las imágenes de portada y de públicos: documentación de vehículos, servicio en taller, consulta del historial, próximo control, portal del propietario y coordinación del equipo. Se conservan los íconos; las imágenes JPEG locales se cargan de forma diferida.

La portada prioriza talleres, concesionarios y empresas con flotas: muestra una flota en la imagen principal y presenta primero las soluciones para flotas y talleres, conservando el acceso de propietarios particulares. Las escenas son imágenes JPEG locales generadas con IA en `public/web/images`, no fotografías de clientes. En móvil, la escena principal aparece antes del texto. **Ver cómo se organiza el historial** abre un diálogo modal sin expandir la portada: muestra cinco vistas recreadas del sistema (cliente/vehículos, historial, órdenes, recordatorios y email de bienvenida), con datos ficticios y sin enlaces de activación reales. Los pasos numerados tienen colores diferenciados y una indicación visible para hacer clic. Admite navegación por teclado, cierre con Escape y retorno del foco al botón; las tablas se desplazan dentro del diálogo. La demo no modifica registros ni envía correos.

La página informativa pública se encuentra en `public/web/index.html` y se visita en `/web/`, relativo a la raíz pública de la aplicación. Usa estilos y JavaScript locales, sin dependencias ni compilación; sus accesos apuntan al login y al registro de propietarios existentes. El enlace **Conoce AutoBitácora**, disponible en el login y en la navegación del sistema y del portal de clientes, abre esta página en una nueva pestaña sin reemplazar el dashboard. Presenta por separado las soluciones para particulares, talleres/concesionarios y flotas. Incluye la sección Aliados con Venecode y un enlace a su sitio comercial. La vista de control vehicular muestra placas, kilometraje y servicios ficticios, no información real de clientes.

**Contáctenos** abre el formulario Laravel `/contact`, disponible también para particulares sin empresa: el nombre de empresa o flota es opcional. Envía una consulta únicamente al correo comercial configurado en `COMMERCIAL_CONTACT_EMAIL` (por defecto, el correo comercial de Venecode), usando el correo existente y sin depender de workers. El remitente técnico es el configurado en el servidor; el correo del visitante se utiliza únicamente como `Reply-To`, sin confirmaciones automáticas ni creación de cuentas. El formulario no publica la dirección de destino.

El contacto exige CSRF y la validación **en servidor** de Cloudflare Turnstile con las claves privadas existentes; no acepta claves de prueba ni omite el captcha cuando la configuración o el proveedor fallan. Tiene un campo señuelo, límites de longitud y formato, contenido HTML escapado y un máximo de **3 intentos cada 10 minutos** por visitante con un contador separado de los demás formularios. No admite adjuntos. Si SMTP falla, informa el error en lugar de mostrar un envío exitoso. Estas medidas reducen el abuso automatizado; no certifican la identidad del visitante ni garantizan que todo mensaje sea legítimo.

| Área | Funciones disponibles |
|---|---|
| Empresas y usuarios | Empresas/talleres, administradores de empresa, personal operativo y activación/desactivación de accesos. |
| Clientes | Particulares y propietarios de flota, datos de contacto, documentos, ficha e invitación al portal. |
| Vehículos | Inventario, relación con el propietario, fotografía, kilometraje e historial de mantenimiento. |
| Servicios | Catálogo preventivo/correctivo, intervalos sugeridos y estado activo/inactivo. |
| Mantenimientos | Órdenes, responsable, estados, costos, observaciones, evidencias fotográficas y próximos controles. |
| Recordatorios | Evaluación por fecha y kilometraje, filtros, resumen operativo y avisos por correo. |
| Suscripciones | Planes, asignación a empresas, vigencia, suspensión, reactivación, renovación manual y auditoría. |
| Portal del cliente | Activación por invitación, consulta de vehículos e historial, servicios propios y gestión de cuenta. |
| Identidad y navegación | Logo y paleta del taller, iconos compartidos entre menú y encabezados, barra superior persistente. |
| Uso móvil | Tarjetas compactas en los listados administrativos adaptados y en los historiales de las fichas del taller; tablas en escritorio. |

### Alcance actual

- Los precios y costos registrados **no representan un cobro electrónico**. No se documenta una pasarela de pagos, facturación fiscal ni conciliación bancaria.
- Los límites de mecánicos y órdenes de los planes se presentan como **límites sugeridos**; no hay un bloqueo automático por cuota implementado en los flujos actuales.
- La renovación desde la interfaz es manual. No debe interpretarse un atributo de renovación como una integración de cobro recurrente.
- Los mantenimientos propios del cliente se distinguen de los realizados en el taller y se muestran como **no verificados por el taller**.
- Un registro aceptado por el transporte de correo no acredita recepción en la bandeja de entrada.

## Perfiles y alcance

| Perfil | Identificador | Alcance principal |
|---|---|---|
| Superadministrador | `super_admin` | Administración global de empresas, usuarios, planes y suscripciones; acceso operativo multiempresa. |
| Administrador de empresa | `company_admin` | Clientes, vehículos, catálogo, personal, órdenes, recordatorios e identidad de su propia empresa. |
| Mecánico | `mechanic` | Órdenes y consulta de recordatorios de su empresa; sin administración de clientes, vehículos, catálogo o personal. |
| Cliente | `customer` | Portal privado con sus vehículos, historial, registros personales y cuenta. |

El acceso depende también del estado del usuario, de la empresa/suscripción y de la aceptación de políticas.

En el login, **¿Olvidaste tu contraseña?** permite solicitar un enlace de recuperación por correo para cualquier rol. El enlace vence a los 60 minutos y solo puede usarse una vez; al restablecer la contraseña debes iniciar sesión nuevamente. La recuperación no reactiva cuentas suspendidas ni modifica su verificación de correo. Se usa el correo existente, independientemente de WhatsApp, y se limita la frecuencia de solicitudes sin revelar si una dirección está registrada.

Las invitaciones al portal solo activan cuentas pendientes (`INVITED`, inactivas y nunca activadas). El correo del cliente debe coincidir con el de su cuenta; cambiar el contacto desde el taller no cambia la identidad de acceso ni permite recuperar su contraseña. Reenviar una invitación pendiente invalida el enlace anterior. Al abrir y usar el enlace se comprueban nuevamente la cuenta, el propietario y la empresa; las cuentas activas, bloqueadas o dadas de baja deben utilizar el flujo de recuperación correspondiente, no una nueva activación.

La relación operativa es **Empresa → Cliente → Vehículos → Mantenimientos**. Las consultas operativas comprueban la coherencia de estas asociaciones. Un cliente no accede al panel del taller y el personal sin una empresa válida no obtiene acceso global.

**Excepción importante:** el envío manual de recordatorios por correo corresponde únicamente al administrador activo de la empresa propietaria. No está habilitado para superadministradores, mecánicos ni clientes.

## Verificación de WhatsApp

Todos los clientes del portal, nuevos o existentes y con o sin taller, pueden verificar su número desde **Verificar WhatsApp** o con el botón junto al teléfono en **Mi Cuenta y Clave**. En pantallas estrechas, el botón se acomoda debajo del teléfono. El portal sigue disponible sin esta verificación. El teléfono es opcional en el registro; cuando se informa, debe ser un móvil venezolano: `58` + `412/414/424/416/426/422` + siete dígitos. Se admiten formatos nacionales (`0412…`) e internacionales (`+58412…`), espacios, paréntesis y guiones, guardando el número como `58412…`. Los datos antiguos no se verifican ni se corrigen automáticamente.

Configuración privada en el archivo local de entorno:

```dotenv
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_TOKEN=
WHATSAPP_API_VERSION=v25.0
WHATSAPP_AUTH_TEMPLATE=
WHATSAPP_AUTH_LANGUAGE=es
```

`WHATSAPP_AUTH_TEMPLATE` debe ser el nombre exacto de una plantilla **Authentication** aprobada por Meta, con botón **Copy code**. El idioma debe coincidir con el aprobado (por ejemplo, `es` o `en_US`). `hello_world` no sirve para verificar códigos. Sin estos datos, la pantalla informa que el envío está pendiente y el servidor lo rechaza explícitamente.

Antes de usar la nueva pantalla, aplica la migración que agrega los campos de verificación a clientes, conservando los registros existentes. Después de configurar el entorno, actualiza la caché de configuración:

```powershell
php artisan migrate
php artisan config:cache
```

El código tiene seis dígitos, vence a los cinco minutos y permite cinco intentos. Se requieren autorización explícita para recibir el OTP, 60 segundos entre envíos y un máximo de tres solicitudes por usuario cada diez minutos. La confirmación admite diez solicitudes por minuto. Los límites de envío y confirmación usan contadores independientes. Se guarda únicamente el hash del código, no se expone al serializar el cliente ni se conserva como entrada anterior de sesión.

La API Graph usa TLS, tiempos máximos de conexión y respuesta, y no reintenta automáticamente el POST. Un mensaje aceptado por Meta no acredita su entrega ni la titularidad: solo confirmar el código habilita `Customer::hasVerifiedWhatsAppPhone()`. Cambiar el número invalida la verificación y el código pendiente, pero conserva el intervalo mínimo entre envíos; cambiar únicamente el formato no elimina la verificación.

El OTP solo verifica la titularidad; las notificaciones transaccionales se describen en la Fase 2. La autorización del OTP no es consentimiento de marketing. No registres tokens, códigos, números ni respuestas completas en herramientas de observabilidad. Las pruebas utilizan HTTP simulado, sin mensajes reales. Revertir la migración elimina los datos de verificación, por lo que en entornos compartidos se recomienda una corrección hacia adelante.

## Notificaciones multicanal

`CustomerNotificationService` centraliza los eventos mediante DTOs tipados. Programa un trabajo por canal **después del commit**, en las colas `notifications-email` y `notifications-whatsapp` de la conexión `database`, aunque las demás tareas de la aplicación sigan usando `sync`. SMTP y Meta nunca se ejecutan dentro de las operaciones de guardar perfil, vehículo o mantenimiento. Los trabajos se procesan independientemente y en paralelo mediante dos workers.

- Perfil del cliente y vehículos: creación, modificación, baja lógica, eliminación definitiva y reactivación. Se conserva una descripción del vehículo antes de eliminarlo.
- Creación de mantenimientos de taller o personales: para taller se conservan los correos existentes y las copias a administradores activos. Los cambios de estado conservan su correo, sin reutilizar la plantilla de creación de WhatsApp.
- Modificación y eliminación individual de mantenimientos: Email, conservando una descripción antes de borrar. Los cambios de estado del taller no generan un segundo correo adicional. No se agregan permisos ni pantallas de edición/eliminación; los borrados masivos de historiales al dar de baja un vehículo quedan cubiertos por el aviso del vehículo, sin generar un correo por cada orden.
- Recordatorios: se mantienen los criterios y permisos existentes, con selección automática dos días antes. Una dirección de correo inválida falla únicamente en Email, no bloquea WhatsApp verificado.
- Suscripciones: clientes Propietario de Flota y administradores activos del taller, tres días antes y el día del vencimiento. Solo se notifica la suscripción más reciente del taller. Un administrador sin cliente asociado y verificación OTP recibe solo Email.

Las notificaciones de mantenimiento usan la clave primaria entera del cliente asociado a la orden, incluso cuando los identificadores enviados desde el formulario llegan como texto.

Email se programa siempre; WhatsApp se omite sin error si el número no está verificado. Se vuelve a comprobar la verificación al ejecutar el trabajo, vinculada al mismo teléfono, para no enviar a números cambiados después de encolar. La Fase 1 continúa invalidando la verificación antes de notificar los cambios de teléfono; no se duplica el OTP ni se modifica su botón.

Configuración privada, con nombres e idioma exactos de las plantillas aprobadas:

```dotenv
WHATSAPP_TPL_LANG=es_MX
WHATSAPP_TPL_CAMBIO_CUENTA=
WHATSAPP_TPL_NUEVO_MANT=
WHATSAPP_TPL_RECORDATORIO_MANT=
WHATSAPP_TPL_VENCIMIENTO_SUSC=
```

Todas las peticiones son `type: template`, con parámetros de texto del body en el orden solicitado para cada evento. Se comparten las credenciales y el cliente Graph del OTP; las notificaciones usan un timeout máximo de **8 segundos**, TLS y sin reintento automático. Los parámetros reemplazan saltos de línea y tabulaciones, colapsan espacios y usan `N/A` si quedan vacíos. El idioma de notificaciones es independiente de `WHATSAPP_AUTH_LANGUAGE`.

Inicia estos comandos en procesos distintos y mantenlos activos mediante el supervisor de procesos de tu servidor:

```powershell
php artisan queue:work database --queue=notifications-email --tries=1 --timeout=30
php artisan queue:work database --queue=notifications-whatsapp --tries=1 --timeout=30
```

Se requieren las tablas estándar `jobs` y `cache`; los contadores de idempotencia usan la caché compartida `database`, no la caché en memoria de cada proceso. No se instala un nuevo proveedor ni se crean tablas adicionales. Reinicia los workers y actualiza `config:cache` al desplegar cambios. Sin workers, los avisos permanecen pendientes; no se envían sincrónicamente como alternativa.

Si Meta todavía no ha aprobado las plantillas, puedes mantener activo únicamente el worker de `notifications-email`: el correo no depende del worker de WhatsApp. En localhost, el worker debe seguir ejecutándose mientras pruebas; al reiniciar el equipo debes iniciarlo de nuevo.

El scheduler ejecuta `notifications:subscription-expiry` a las 08:05 de Caracas y mantiene `maintenance:send-reminders` a las 08:00. Los recordatorios y vencimientos tienen deduplicación atómica por evento, destinatario, canal y día de Caracas, tanto al encolar como al procesar. La identidad del cliente permanece estable si posteriormente se crea su usuario del portal. Se realiza como máximo un intento por canal al día: no hay reintentos automáticos tras una respuesta incierta, para evitar cobros o mensajes duplicados. `reminder_sent_at` registra ahora la solicitud encolada, no la entrega confirmada; los avisos de interfaz hablan de solicitudes/programación.

Los logs de este servicio contienen únicamente evento, ID de usuario (nulo si el cliente no tiene acceso al portal), canal, estado y código de error seguro. No contienen tokens, cabeceras, teléfonos, parámetros ni respuestas completas. “Éxito” significa aceptación del envío por el canal, no recepción en el dispositivo o bandeja de entrada. Los fallos de entrega o de encolado quedan explícitos en logs y no revierten los datos de la operación principal.

## Tecnologías y requisitos

| Componente | Referencia del proyecto |
|---|---|
| Backend | Laravel 13, PHP y Eloquent. |
| PHP | Entorno de trabajo actual: PHP 8.5. La restricción raíz es `^8.3`; la compatibilidad efectiva también depende de las dependencias bloqueadas. |
| Dependencias PHP | Composer 2; versiones reproducibles en [composer.lock](composer.lock). |
| Base de datos | MySQL/MariaDB para el entorno de trabajo; pruebas configuradas con SQLite en memoria. |
| Interfaz | Blade y Bootstrap 5.3.3 servido por CDN en los layouts operativos. |
| Herramientas frontend | Vite 8 y Tailwind CSS 4 declarados en [package.json](package.json). No sustituyen el estilo Bootstrap de las vistas operativas. |
| Pruebas y formato | PHPUnit 12 y Laravel Pint. |

Necesitas:

- PHP y Composer disponibles en la terminal.
- Un motor de base de datos y una base creada para la aplicación.
- Extensiones PHP compatibles con las dependencias; `pdo_mysql` para MySQL y `pdo_sqlite` para las pruebas.
- Permisos de escritura en [storage](storage/) y [bootstrap/cache](bootstrap/cache/).
- Acceso a los recursos CDN y, según configuración, a SMTP y Cloudflare Turnstile.
- Node.js/npm compatibles con Vite 8 si vas a compilar los recursos frontend.

Verificación inicial:

```powershell
php -v
composer -V
```

## Instalación local

Los ejemplos de terminal utilizan PowerShell. Ajusta las rutas a tu equipo.

### 1. Obtener el código e instalar dependencias

```powershell
git clone https://github.com/jfsantana/gestionAutomotriz.git
Set-Location gestionAutomotriz
composer install
composer check-platform-reqs
```

Usa `composer install`, no `composer update`, para respetar las versiones del repositorio.

### 2. Configurar el entorno

Solo si aún no tienes configuración local:

```powershell
Copy-Item .env.example .env
```

El ejemplo del repositorio utiliza SQLite. Para el entorno MySQL/MariaDB, configura tu archivo local con valores propios:

```dotenv
APP_NAME=AutoBitacora
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
APP_LOCALE=es

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gestion_automotriz
DB_USERNAME=usuario_de_aplicacion
DB_PASSWORD=REEMPLAZAR_LOCALMENTE

MAIL_MAILER=log
```

- Crea previamente la base indicada y concede al usuario los permisos necesarios.
- `APP_URL` debe coincidir con la dirección real utilizada por los usuarios; es esencial para los enlaces de invitación y correo.
- Configura tus propias claves `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY`, con el dominio autorizado. No reutilices claves incluidas en archivos de ejemplo para una instalación compartida.
- El autorregistro exige captcha válido: sin claves configuradas, con claves de prueba o si falla Cloudflare, no se crea la cuenta. La conexión verifica TLS; configura los certificados de PHP correctamente, sin desactivar esa verificación.
- No publiques el archivo local de entorno ni sus valores en commits, issues o capturas.
- La zona general de la aplicación está fijada en UTC en [config/app.php](config/app.php). Los recordatorios por email programan expresamente la zona `America/Caracas`; añadir una variable `APP_TIMEZONE` por sí sola no cambia esa configuración.

### 3. Inicializar la instalación

En una base nueva:

```powershell
php artisan key:generate
php artisan migrate
php artisan storage:link
```

**No regeneres la clave de una instalación existente.** Conserva una copia protegida de la clave y de la configuración.

Para preparar una instalación **local de pruebas**:

```powershell
php artisan db:seed
```

El [DatabaseSeeder](database/seeders/DatabaseSeeder.php) crea la cuenta inicial de superadministración y la política de plataforma.

> **Precaución:** el [SuperAdminSeeder](database/seeders/SuperAdminSeeder.php) contiene credenciales predefinidas y utiliza `updateOrCreate`; volver a ejecutarlo puede restablecer los datos de esa cuenta. No lo ejecutes sin revisión en un entorno compartido o de producción. Las credenciales deben entregarse por un canal privado y sustituirse mediante un procedimiento administrativo seguro antes de publicar el servicio. Este README no las reproduce.

### 4. Recursos frontend

Si vas a trabajar con los recursos de Vite:

```powershell
npm install
npm run build
```

Para desarrollo continuo, utiliza `npm run dev` en otra terminal. Las vistas administrativas actuales cargan Bootstrap desde CDN: modificar sus clases Blade no exige recompilar Bootstrap.

La paginación global usa las vistas de Bootstrap 5, configuradas en [AppServiceProvider](app/Providers/AppServiceProvider.php), tanto en los listados administrativos como en el portal de clientes. Mantén esa configuración para evitar flechas SVG sin estilos de Tailwind.

### 5. Iniciar el servidor

Alternativa de desarrollo:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Abre la dirección que muestra Artisan. El acceso de usuarios comienza en `/login`.

En WAMP/Apache:

1. Configura el VirtualHost con raíz pública en `C:\wamp64\www\gestionAutomotriz\public`.
2. Habilita la reescritura de URL y permite que se aplique la configuración de [public/.htaccess](public/.htaccess).
3. Configura el nombre local en el archivo `hosts`, si lo necesitas.
4. Ajusta `APP_URL` y reinicia los servicios cuando corresponda.

**No expongas la raíz del repositorio como DocumentRoot.** Solo [public](public/) debe ser accesible como raíz web.

### 6. Primera configuración funcional

Con la cuenta de superadministración:

1. Acepta las políticas vigentes.
2. Registra la empresa/taller.
3. Define el plan y asigna su suscripción.
4. Crea un administrador asociado a esa empresa.
5. Con el administrador del taller, registra personal y servicios.
6. Registra un cliente, su vehículo y una primera orden de prueba.

El procedimiento de usuario está desarrollado en el [manual](Documentacion/Manual-de-Usuario.md).

## Correo y tareas programadas

### Configuración de entrega

Configura un transporte real, por ejemplo SMTP, mediante `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` y `MAIL_FROM_NAME`, según tu proveedor y [config/mail.php](config/mail.php).

Los transportes `log` y `array` **no entregan mensajes a buzones**. No publiques credenciales SMTP. Después de modificar configuración cacheada, utiliza el procedimiento de limpieza/reconstrucción de caché de tu entorno.

Los envíos actuales de invitaciones, avisos y recordatorios son síncronos; no necesitan un trabajador de colas para esas operaciones.

### Tipos de correo

| Evento | Comportamiento |
|---|---|
| Invitación al portal | Enlace con token de activación, de un solo uso y vigencia de 48 horas. No depende de un proveedor SMTP específico. |
| Creación de orden del taller | Intenta avisar al propietario y copiar a los administradores activos de esa empresa con correo válido. |
| Cambio real de estado | Envía un nuevo aviso. Editar otros datos sin cambiar el estado no genera ese aviso. |
| Recordatorio automático | Dos días calendario antes de la fecha de vencimiento, a las 08:00 de Caracas. |
| Recordatorio manual | Desde la lista de recordatorios, por un administrador activo autorizado; admite vencidos y controles solo por kilometraje. |

Los avisos de órdenes no incluyen los registros personales del portal. Si el correo de una orden no puede enviarse, se conserva el mantenimiento y se informa la advertencia. Los recordatorios no llevan copias ni constituyen una confirmación de cita.

### Programador

La tarea definida en [routes/console.php](routes/console.php) ejecuta `maintenance:send-reminders` a las **08:00 en `America/Caracas`**, evitando solapamientos.

También ejecuta `customers:suspend-incomplete-registrations` cada cinco minutos. Solo los nuevos autorregistros gratuitos (formulario o Google) tienen un plazo de 72 horas para registrar su primer vehículo. Cumplido el plazo, la cuenta sin vehículo se suspende con estado `INCOMPLETE`, sin borrar usuarios ni clientes. Registrar el primer vehículo cancela el plazo, incluso si después se da de baja.

Las cuentas anteriores, las creadas por talleres, las vinculadas a talleres y aquellas con plan premium o registros de pago (incluidos pendientes e históricos) no se suspenden por esta política. La suspensión bloquea sesiones abiertas e inicios de sesión. Para una reactivación administrativa revisada, restablece `is_active = true` y `account_status = ACTIVE`; no se inicia otro plazo automático. No hay un formulario nuevo de reactivación.

Al desplegar esta actualización, ejecuta `php artisan migrate --force`, configura claves Turnstile propias y reconstruye la caché de configuración según el procedimiento del servidor. La política automática requiere que el programador esté funcionando; puede aplicar la suspensión hasta cinco minutos después del vencimiento.

En el Programador de tareas de Windows:

- Programa una ejecución **cada minuto**.
- Programa/script: ruta absoluta al ejecutable de PHP.
- Argumentos: `artisan schedule:run`.
- Directorio de inicio: raíz de esta instalación.
- Usa una cuenta con permisos para ejecutar PHP y escribir en los registros.

Comprobación de la programación:

```powershell
php artisan schedule:list
```

Para desarrollo, `php artisan schedule:work` mantiene el programador en primer plano.

### Comandos operativos

| Comando | Efecto |
|---|---|
| `php artisan maintenance:process-reminders` | Evalúa y muestra los recordatorios; no envía correos. |
| `php artisan maintenance:send-reminders` | Envía los avisos elegibles para vencimientos dentro de dos días. |
| `php artisan maintenance:send-reminders --company=1` | Limita el envío a la empresa indicada. |
| `php artisan subscriptions:process-expired` | Actualiza a vencidas las suscripciones activas o de prueba cuya vigencia terminó. Modifica datos. |
| `php artisan customers:suspend-incomplete-registrations` | Suspende autorregistros elegibles sin vehículo con plazo de 72 horas vencido; conserva los datos. Modifica datos. |

`subscriptions:process-expired` **no está programado automáticamente** en la configuración actual. Si se requiere esa actualización periódica, el responsable técnico debe programarla expresamente. El control de acceso también evalúa la vigencia al utilizar los módulos.

### Reiniciar los datos de pruebas locales

En el menú del perfil, **Reiniciar datos de pruebas** aparece únicamente para la cuenta activa `jsantana` con rol `super_admin` y `APP_ENV=local`. Las rutas también rechazan otros usuarios y entornos, aunque se intente acceder directamente. No configures QAS ni producción como entorno local.

1. Comprueba la base de datos indicada en la pantalla. Haz un respaldo si necesitas conservar información y evita operaciones simultáneas; detén temporalmente trabajadores de colas y procesos de pruebas.
2. Revisa los contadores de registros, incluidos los dados de baja.
3. Introduce tu contraseña actual, escribe exactamente `BORRAR DATOS DE PRUEBAS` y acepta la advertencia de borrado irreversible.
4. Confirma el borrado. Se renovará tu sesión y regresarás al panel sin desconectarte; las sesiones anteriores se eliminan.

Se eliminan clientes, vehículos, servicios, mantenimientos, empresas/talleres, todos los demás usuarios (incluidos otros superadministradores), pagos y solicitudes, suscripciones asignadas, invitaciones, asociaciones, transferencias antiguas cuando su tabla exista, trabajos de cola, sesiones y enlaces de recuperación de contraseña. Los planes, tarifas, políticas, la aceptación de políticas de `jsantana`, las marcas de vehículos, las migraciones y los archivos generales de la aplicación se conservan.

El reinicio no ejecuta migraciones, no modifica el esquema, no reinicia secuencias de IDs y no crea un respaldo automático. Los registros se borran dentro de una transacción con claves foráneas habilitadas. Si falla la base de datos, se revierte el borrado y no se tocan archivos. Tras confirmar la transacción se eliminan únicamente las fotos y logotipos referenciados dentro de `vehicles/`, `maintenance_photos/` y `company_logos/` del disco público, sin borrados recursivos de carpetas.

Si falla la eliminación de archivos, la pantalla de reinicio informa que los datos ya se borraron pero el reinicio quedó incompleto, sin cerrar tu sesión; revisa en los registros las rutas y permisos pendientes. Volver a ejecutar el reinicio no elimina automáticamente esos archivos sin referencia.

Los envíos manuales y automáticos comparten el máximo de **un correo por mantenimiento y día de Caracas**, incluso si se modifica el vencimiento. El transporte debe aceptar el mensaje antes de guardar `reminder_sent_at`. En un fallo ambiguo de SMTP o una interrupción posterior a la aceptación, consulta al proveedor antes de reintentar: la marca local no garantiza una entrega exactamente una vez.

Los envíos automáticos exigen una orden completada del taller, empresa operativa, asociaciones coherentes, cliente/vehículo disponibles y correo válido. Los controles sin fecha no permiten calcular el aviso de dos días.

Si el servidor no estuvo disponible a la hora programada, el comando puede ejecutarse manualmente ese mismo día; no recupera avisos atrasados de otros días.

## Integridad y operaciones sensibles

### Traslado de clientes

Solo el superadministrador puede cambiar la empresa de un cliente desde su edición. El traslado incluye sus vehículos, órdenes —también con baja lógica—, cuenta e invitaciones del portal, dentro de una transacción.

Se conservan fechas, costos, observaciones, fotografías y textos históricos. Se desvinculan referencias a servicios, mecánicos y registradores de otras empresas, conservando los registradores superadministradores. El traslado no envía correos.

Si hay conflictos de placas en destino o asociaciones ambiguas entre órdenes y propietarios, se rechaza el traslado completo.

Para reconciliar datos históricos con la empresa actual de un cliente, comienza por la simulación:

```powershell
php artisan ownership:reconcile-customer 2
```

Solo después de revisar el alcance y contar con respaldo:

```powershell
php artisan ownership:reconcile-customer 2 --apply
```

Sustituye `2` por el ID real. Sin `--apply` no modifica datos. La aplicación no adivina propietarios ni corrige asociaciones ambiguas; esas situaciones requieren revisión.

### Baja de vehículos y cuentas

- **Dar de Baja (Liberar Placa), en la ficha administrativa:** elimina definitivamente el vehículo y sus órdenes; elimina también los registros de evidencias asociados. No es una simple desactivación.
- **Eliminar Vehículo (Soft Delete):** utiliza baja lógica. No equivale a liberar la placa mediante la acción anterior.
- **Baja desde el portal del cliente:** marca el vehículo como dado de baja y aplica baja lógica al vehículo y a sus órdenes. No transfiere su historial al comprador.
- **Baja de cuenta del cliente:** desactiva su acceso y cierra la sesión; no debe describirse como borrado completo de todos sus datos.

No hay un procedimiento de recuperación desde la interfaz documentado para estas bajas. La eliminación de registros tampoco debe interpretarse como garantía de borrado físico de todos los archivos o copias de respaldo.

## Estructura del proyecto

| Ubicación | Responsabilidad |
|---|---|
| [app/Domain](app/Domain/) | Modelos y organización por compañías, usuarios, vehículos, mantenimiento, recordatorios y suscripciones. |
| [app/Http](app/Http/) | Controladores, validación y middleware de acceso. |
| [app/Services](app/Services/) | Pertenencia de clientes, suscripciones, notificaciones, recordatorios y diagnóstico. |
| [app/Console/Commands](app/Console/Commands/) | Procesos operativos ejecutables con Artisan. |
| [resources/views](resources/views/) | Pantallas Blade administrativas y portal del cliente. |
| [resources/views/components](resources/views/components/) | Menú, barra, mensajes, iconos compartidos y encabezados. |
| [database](database/) | Migraciones, factories y seeders. |
| [routes](routes/) | Rutas web y programación de tareas. |
| [tests](tests/) | Pruebas automatizadas. |
| [Documentacion](Documentacion/) | Manual de usuario. |

## Pruebas y mantenimiento

### Pruebas

[phpunit.xml](phpunit.xml) configura SQLite en memoria y correo de prueba. Verifica que `pdo_sqlite` esté disponible y no utilices una base de producción para ejecutar pruebas.

```powershell
php artisan test --compact
```

Para una cobertura específica:

```powershell
php artisan test --compact tests\Feature\StaffManagementTest.php
php artisan test --compact tests\Feature\SectionHeadingTest.php
```

Herramientas de revisión:

```powershell
php vendor\bin\pint --dirty --format agent
php artisan view:cache
git diff --check
```

La validación visual móvil es complementaria: una prueba de respuesta HTTP no demuestra por sí sola ausencia de desplazamiento horizontal.

### Diagnóstico y soporte

- `/health`: diagnóstico JSON público; devuelve HTTP 200 cuando está correcto y 503 cuando detecta problemas.
- `/up`: comprobación de salud incorporada por Laravel.
- Consulta [storage/logs](storage/logs/) y el canal de registro configurado.
- La tarea automática escribe su salida en `storage\logs\maintenance-reminders.log`.
- Para cambios de vistas que no se reflejen, considera `php artisan view:clear` y una recarga forzada del navegador.
- Para cambios de configuración local no reflejados, utiliza `php artisan config:clear`.

Antes de publicar un incidente, elimina datos personales, credenciales, tokens de invitación y contenidos sensibles de los registros.

### Antes de exponer una instalación

- Configura HTTPS, `APP_DEBUG=false` y una URL pública correcta.
- Revisa las credenciales iniciales y las claves de los servicios externos.
- Restringe el acceso administrativo y evalúa la exposición del diagnóstico público.
- Respalda base de datos, archivos cargados y configuración protegida; prueba la restauración.
- Configura y verifica SMTP y el programador.
- Revisa las migraciones antes de aplicarlas sobre datos existentes.
- Confirma permisos de escritura y raíz pública del servidor.
- Valida los flujos reales de cada perfil con datos de prueba, sin enviar correos a clientes reales por accidente.

## Colaboración en GitHub

1. Abre un issue que describa el problema o alcance funcional.
2. Trabaja en una rama específica y mantén el cambio acotado.
3. No alteres el aislamiento entre empresas ni los permisos como parte de un ajuste visual.
4. Añade pruebas cuando cambie comportamiento; ejecuta las pruebas afectadas y el formato.
5. Para cambios de interfaz, comprueba móvil y escritorio, textos largos, estados vacíos y las acciones existentes.
6. Actualiza este README y el [manual](Documentacion/Manual-de-Usuario.md) cuando cambien procedimientos o pantallas.
7. En la solicitud de cambios, indica qué cambió, cómo se probó y si requiere migraciones o configuración.

**No incluir en GitHub:** archivos de entorno privados, contraseñas, claves, tokens, respaldos, fotos de clientes, datos personales ni registros sin anonimizar.
