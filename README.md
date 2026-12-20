# PublicaFlow

Aplicación independiente en Laravel 13 para planificar, preparar, revisar y publicar contenido en tus propias cuentas de redes sociales. Cada persona o equipo instala su propia copia, configura sus credenciales y conecta sus cuentas desde el panel. El paquete no incluye cuentas, tokens, dominios, credenciales ni datos de terceros.

<p align="center">
  <img src="assets/publicaflow-flow.gif" alt="Animación del flujo de PublicaFlow: planificar, preparar, revisar, programar y publicar contenido en canales compatibles, con estado y reintentos por canal." width="960">
</p>


## Así fluye una publicación

Desde el calendario o un cliente MCP, preparas el contenido, eliges un formato y seleccionas los canales compatibles. PublicaFlow crea y sigue cada publicación por separado.

```mermaid
flowchart TB
    A["Planifica<br/>Calendario editorial o cliente MCP"] --> B{"Elige el formato"}
    B -->|"Video MP4"| V["Video"]
    B -->|"Carrusel"| C["Carrusel"]
    B -->|"Enlace HTTPS"| L["Enlace a tu sitio"]

    V --> D["Selecciona canales compatibles"]
    C --> D
    L --> D

    D --> E["Revisa los copies por red"]
    E --> F["Aprueba y programa"]
    F --> G["Cola persistente<br/>un estado por canal"]

    G --> M["Facebook e Instagram<br/>Meta"]
    G --> T["Threads<br/>video nativo, carrusel o enlace"]
    G --> Y["YouTube<br/>video"]
    G --> Z["TikTok<br/>mediante Zernio"]

    M --> S["Registra el resultado de cada canal"]
    T --> S
    Y --> S
    Z --> S

    S -->|Publicado| P["Queda registrado"]
    S -->|Error| R["Reintenta ese canal<br/>sin duplicar los ya publicados"]

    classDef step fill:#151F29,color:#ffffff,stroke:#FACC15,stroke-width:2px;
    classDef format fill:#202C37,color:#ffffff,stroke:#718096,stroke-width:1px;
    classDef result fill:#FACC15,color:#151F29,stroke:#151F29,stroke-width:1px;
    class A,D,E,F,G,M,T,Y,Z,S step;
    class V,C,L format;
    class P,R result;
```

Cada formato solo aparece en los canales que lo admiten. Un error en una red no vuelve a publicar lo que ya salió correctamente en las demás.

La interfaz usa una identidad visual propia de PublicaFlow (azul noche `#151F29`, amarillo `#FACC15` y blanco), con crédito de autoría a Cristian Loaiza en el acceso.

## Qué incluye

- **Calendario editorial** de contenidos con vista mensual, semanal y agenda, filtros, estados, guiones, indicaciones de grabación y edición, teleprompter, checklist de producción y registro de enlaces publicados.
- **Compositor de publicaciones** para tres formatos: video MP4, carrusel de imágenes y enlace a una página de tu propio sitio.
- **Motor de publicación** con cola persistente, un registro de estado independiente por canal, avance reanudable en videos, reintentos manuales y automáticos sin duplicar canales ya publicados.
- **Sección Configuración** con tres pestañas: **Cuenta** (perfil y contraseña), **Integraciones** (redes conectadas) y **MCP** (conexión con asistentes compatibles y gestión de accesos).
- **Servidor MCP propio** para consultar publicaciones, preparar borradores y programar publicaciones cuando el titular lo pide expresamente en el chat.

### Formatos y canales que realmente admite

| Formato | Requisitos del archivo | Canales disponibles |
| --- | --- | --- |
| **Video** | MP4 de hasta 100 MB; opcionalmente una portada JPG, PNG o WebP de hasta 8 MB | Facebook Reel, Instagram Reel, Threads (video nativo), YouTube y TikTok |
| **Carrusel** | Entre 2 y 10 imágenes JPG, PNG o WebP de hasta 8 MB cada una | Facebook, Instagram y Threads |
| **Enlace a tu sitio** | URL HTTPS de una página de tu propio dominio; texto para cada red | Facebook y Threads |

- En el compositor, un **carrusel** no se publica en YouTube ni en TikTok, y un **video** no se publica como post de enlace.
- Instagram solo se publica como **Reel** o **carrusel**; no se publican posts de enlace ni historias.
- Los enlaces compartidos en Facebook y Threads reciben parámetros UTM en el enlace de destino. La URL original del contenido no se modifica.
- El límite de texto en el compositor es: Facebook 2000 caracteres, Instagram 1800, Threads 450, YouTube 4900 de descripción y 100 de título, TikTok 2200.
- Para publicar se admite texto por red; en YouTube se usa el título de YouTube o el título de la publicación.

**No incluye**: X/Twitter, LinkedIn, Pinterest, historias, newsletter, correo, publicaciones editoriales en un sitio estático, Google Drive, importadores de contenido ni herramientas para servicios distintos de los indicados arriba.

## Requisitos

- **PHP 8.3 o superior** con extensiones habituales de Laravel (`openssl`, `pdo`, `pdo_sqlite` o `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `xml`, `ctype`, `dom`, `tokenizer`) y **`gd`** para portadas e imágenes de carrusel (conversión a JPEG y reducción de ancho).
- **Composer 2**.
- **Node.js `^20.19.0` o `>=22.12.0`** y npm para compilar los assets con Vite.
- Base de datos **SQLite**, **MySQL** o **MariaDB**. Para producción se recomienda MySQL/MariaDB con copias de seguridad.
- Un dominio público con **HTTPS** (`APP_URL`) para los callbacks OAuth, las URLs firmadas de media y las descargas de Meta/Threads/TikTok. Sin acceso público, algunas redes no podrán descargar videos ni imágenes.
- Acceso a cron cada minuto en el servidor.
- Permisos de escritura en `storage/` y `bootstrap/cache/`.
- Para videos grandes, sube `upload_max_filesize` y `post_max_size` de PHP por encima de **100 MB** (por ejemplo `128M`) y revisa `memory_limit` (se recomienda `256M` o más). La cola de publicación tiene un tiempo máximo de 120 segundos por trabajo.

## Instalación desde cero

### 1. Obtener el código y dependencias

```bash
git clone https://github.com/Cristian9518/publicaflow.git
cd publicaflow
composer install
cp .env.example .env
php artisan key:generate
```

Edita `.env` con tus datos reales. En producción:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tu-dominio.example
```

`APP_URL` debe ser la URL pública HTTPS exacta de esta instalación (sin barra final). Las cookies de sesión se marcan como `Secure` automáticamente cuando `APP_URL` empieza por `https://`; puedes forzar el valor con `SESSION_SECURE_COOKIE=true` o `false` si tu servidor lo necesita.

### 2. Base de datos

**SQLite** (sencillo para pruebas locales):

```bash
touch database/database.sqlite
# En .env:
# DB_CONNECTION=sqlite
php artisan migrate --force
```

**MySQL/MariaDB**:

```sql
CREATE DATABASE publicaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'publicaflow'@'localhost' IDENTIFIED BY 'una-contraseña-larga-y-propia';
GRANT ALL PRIVILEGES ON publicaflow.* TO 'publicaflow'@'localhost';
FLUSH PRIVILEGES;
```

Configura en `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=publicaflow
DB_USERNAME=publicaflow
DB_PASSWORD=una-contraseña-larga-y-propia
```

Después ejecuta las migraciones:

```bash
php artisan migrate --force
```

### 3. Almacenamiento y claves OAuth

```bash
php artisan storage:link
php artisan passport:keys
```

`storage:link` hace público el disco de media que Meta/TikTok necesitan descargar. `passport:keys` genera las claves de Passport para OAuth del MCP en `storage/oauth-private.key` y `storage/oauth-public.key`; están ignoradas por Git. **Guárdalas en tu gestor de secretos**, no las subas al repositorio.

### 4. Crear el primer administrador

No hay registro público. Crea la cuenta administrativa desde la terminal; la contraseña se pide de forma oculta y no se pasa como argumento:

```bash
php artisan content:make-admin
```

Te pedirá nombre, correo y contraseña (mínimo 14 caracteres, con confirmación). Para reemplazar la contraseña de una cuenta existente y conservar el acceso de administrador:

```bash
php artisan content:make-admin --force
```

No uses contraseñas de ejemplo ni compartas la cuenta. Si pierdes el acceso, vuelve a ejecutar el comando en el servidor.

### 5. Compilar los assets

`public/build` no se versiona; debe generarse en cada instalación o despliegue:

```bash
npm ci
npm run build
```

### 6. Cola y scheduler

El módulo usa la cola `database` y el scheduler de Laravel. Añade esta línea al cron del servidor (cada minuto):

```cron
* * * * * cd /ruta/a/publicaflow && php artisan schedule:run >> /dev/null 2>&1
```

El scheduler ejecuta automáticamente:

- el despacho de publicaciones vencidas y reintentos;
- el procesamiento de la cola `publishing` (`queue:work --stop-when-empty --max-time=50`);
- la renovación diaria del token de Threads cuando queda poco tiempo;
- la limpieza diaria de archivos terminados o huérfanos.

Para desarrollo local puedes usar `php artisan schedule:work` en una terminal y `php artisan serve` en otra. Sin el cron/`schedule:work` las publicaciones quedan encoladas y no se envían.

### 7. Primer acceso

Abre `http://localhost:8000` en local o tu `APP_URL` HTTPS en producción e inicia sesión con la cuenta creada en `content:make-admin`.

## Variables de entorno

Toda la configuración sensible vive en `.env` y nunca debe subirse a Git. Las variables principales:

| Variable | Uso |
| --- | --- |
| `APP_NAME` | Nombre visible; por defecto `PublicaFlow`. |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | Entorno, depuración y URL pública. En producción: `production`, `false` y HTTPS. |
| `APP_KEY` | Clave de cifrado de Laravel. Los tokens de redes se cifran en la base de datos; cambiarla obliga a reconectar las cuentas. |
| `DB_*` | Conexión SQLite o MySQL/MariaDB. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Por defecto `database`. El scheduler usa la cola de base de datos. |
| `CONTENT_TIMEZONE` | Zona horaria para fechas del panel y horas de programación; por defecto `America/Bogota`. |
| `CONTENT_SITE_URL` | Dominio público de tu sitio, por ejemplo `https://tu-dominio.example`, usado para validar enlaces y construir UTMs. |
| `CONTENT_POLL_SECONDS` | Espera entre consultas a Meta mientras procesa videos (por defecto 5 segundos). |
| `CONTENT_UTM_CAMPAIGN` | Valor de `utm_campaign` para enlaces compartidos (por defecto `content`). |
| `CONTENT_MCP_TOKEN_HASH` | Opcional. Hash SHA-256 de un token Bearer fijo para MCP; lo normal es generarlo desde Configuración → MCP. |
| `FACEBOOK_APP_ID`, `FACEBOOK_APP_SECRET` | App de Meta para Facebook e Instagram. |
| `FACEBOOK_GRAPH_VERSION` | Versión de Graph API; por defecto `v27.0`. |
| `FACEBOOK_LOGIN_CONFIG_ID` | Opcional para una configuración de Facebook Login for Business. |
| `THREADS_APP_ID`, `THREADS_APP_SECRET` | App de Meta para Threads API. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Cliente OAuth de Google para YouTube. |
| `ZERNIO_API_KEY`, `ZERNIO_PROFILE_ID`, `ZERNIO_BASE_URL` | Acceso a Zernio API v2 para TikTok; la URL base por defecto es `https://api.zernio.com/v2`. |

No pegues secretos en issues, capturas, logs ni mensajes de chat. `.env` y `.env.*` están ignorados salvo `.env.example`, que solo contiene valores vacíos y ejemplos locales.

## Integraciones y qué configurar

Conecta solo las redes que vayas a usar. Configuración → Integraciones muestra qué falta y permite conectar, reconectar o desconectar cada red. Los tokens de redes se guardan cifrados con `APP_KEY` y nunca se muestran de vuelta en el panel.

### Facebook e Instagram (Meta Graph API)

1. Crea una app en [Meta for Developers](https://developers.facebook.com/) y añade el producto **Facebook Login** (o Facebook Login for Business si usarás `FACEBOOK_LOGIN_CONFIG_ID`).
2. En la configuración OAuth de la app, agrega la URL de retorno:
   - `{APP_URL}/integrations/facebook/callback`
3. Solicita o habilita los permisos:
   - `pages_show_list`
   - `pages_manage_posts`
   - `pages_read_engagement`
   - `instagram_basic`
   - `instagram_content_publish`
4. Copia el App ID y el App Secret a `FACEBOOK_APP_ID` y `FACEBOOK_APP_SECRET` en tu `.env` privado y ejecuta `php artisan config:clear` (o recarga PHP-FPM).
5. En el panel entra a **Configuración → Integraciones → Facebook → Conectar**, autoriza una página de Facebook y elige la página.
6. Instagram requiere una **cuenta profesional de Instagram vinculada a esa página**. Si la página no tiene cuenta profesional, Facebook se conecta pero Instagram queda sin conectar y el panel lo indica.

**Aprobaciones:** mientras la app de Meta esté en modo desarrollo solo pueden autorizarla cuentas con rol de administrador/tester. Para publicar en páginas o cuentas de otras personas necesitarás los permisos y la App Review vigentes de Meta. Publica en Facebook como página, no como perfil personal.

### Threads (API de Threads de Meta)

1. En Meta for Developers, crea/agrega una app con el caso de uso **Threads API**. Puede ser una app de Meta distinta o una app que ya use Threads; usa los ID y secreto que correspondan a `THREADS_APP_ID` y `THREADS_APP_SECRET`.
2. Configura la URL de retorno OAuth:
   - `{APP_URL}/integrations/threads/callback`
3. Permisos usados:
   - `threads_basic`
   - `threads_content_publish`
4. Copia las credenciales a `.env`, limpia la caché de configuración y pulsa **Conectar** en Threads.
5. El token de Threads dura unos 60 días; el scheduler intenta renovarlo diariamente cuando le quedan 15 días o menos. Si falla, el panel marca la conexión para reconectar.

**Aprobaciones y límites:** en desarrollo solo publica en cuentas agregadas como testers de Threads; para cuentas externas necesitas la app publicada y la aprobación de permisos de Meta. El panel publica textos con enlace y videos nativos en Threads; no convierte videos de Threads en Reels. Los requisitos técnicos y límites diarios de Threads pueden cambiar: consulta la documentación vigente de Meta antes de publicar.

### YouTube (Google Cloud y YouTube Data API v3)

1. En [Google Cloud Console](https://console.cloud.google.com/) crea o selecciona un proyecto y habilita **YouTube Data API v3**.
2. Configura la pantalla de consentimiento OAuth (tipo externo o interno según tu caso).
3. Crea credenciales OAuth de tipo **Aplicación web** y agrega la URL de retorno:
   - `{APP_URL}/integrations/youtube/callback`
4. Añade los scopes:
   - `https://www.googleapis.com/auth/youtube.upload`
   - `https://www.googleapis.com/auth/youtube.readonly`
5. Copia `GOOGLE_CLIENT_ID` y `GOOGLE_CLIENT_SECRET` al `.env` privado, limpia la caché y pulsa **Conectar** en YouTube.
6. Autoriza con la **cuenta propietaria del canal**. Ser administrador invitado en YouTube Studio no basta para conectar la app.

**Aprobaciones y límites:** si la app OAuth está en modo prueba, agrega tu cuenta como usuaria de prueba; para uso externo necesitarás la verificación OAuth y las cuotas que aplique Google. El módulo sube videos MP4 como públicos, con categoría 28 y «no es para niños». Respeta las cuotas y políticas de YouTube.

### TikTok mediante Zernio (API v2)

Este módulo **no usa credenciales directas de la app de TikTok**: publica a través de Zernio, que gestiona la autorización con la API oficial de TikTok.

1. Crea una cuenta en Zernio y conecta tu cuenta de TikTok en su panel.
2. Obtén tu **API key** y tu **profile ID** de Zernio.
3. Configura en `.env` privado:
   - `ZERNIO_API_KEY`
   - `ZERNIO_PROFILE_ID`
   - Opcionalmente `ZERNIO_BASE_URL` (por defecto `https://api.zernio.com/v2`)
4. Pulsa **Conectar TikTok** en Configuración → Integraciones. El panel inicia la conexión en Zernio y registra la cuenta localmente para publicar videos.
5. Zernio recibe la URL de retorno `{APP_URL}/integrations/tiktok/callback` en la solicitud de conexión; si tu cuenta de Zernio exige allowlist de dominios, añádela allí.

**Aprobaciones, plan y costos:** la disponibilidad de TikTok, los requisitos de autorización y el plan de Zernio dependen de Zernio y TikTok. No se asume que el servicio sea gratuito ni que la aprobación sea automática. Los videos de TikTok se envían como públicos con las opciones de comentarios, dúos y stitch que configura el conector; revisa la cuenta antes de publicar.

### Sitio propio para enlaces

- `CONTENT_SITE_URL` debe ser el dominio público HTTPS de tu sitio (por ejemplo `https://tu-dominio.example`).
- Los formatos «enlace» solo aceptan URLs HTTPS que empiecen por ese dominio y estén públicas en el momento de publicar.
- El motor añade UTMs al enlace compartido (`utm_source`, `utm_medium=organic_social`, `utm_campaign` y `utm_content` con el slug). Si la página no está en línea, el canal queda con error y puede reintentarse.

## MCP para ChatGPT, Claude y otros clientes

El panel incluye **Configuración → MCP** con dos formas de conexión. Los clientes MCP nunca reciben tokens de redes ni contraseñas.

- **OAuth (conectores remotos):** usa como URL de servidor MCP `{APP_URL}/mcp/oauth`. Al conectar, el cliente se registra dinámicamente (solo se permiten dominios de ChatGPT/Claude y callbacks locales; revisa `config/mcp.php`) y se abre esta instalación para autorizar con una cuenta administrativa. Requiere `APP_URL` pública con HTTPS, `php artisan migrate` y `php artisan passport:keys`. Las aplicaciones conectadas se listan y se pueden revocar desde la misma pantalla.
- **Token Bearer (clientes que lo admitan):** genera un token en **Configuración → MCP**, cópialo en ese momento y úsalo con `{APP_URL}/mcp/content` y la cabecera `Authorization: Bearer TU_TOKEN`. Se guarda hasheado, se muestra una sola vez y se puede revocar generando otro o pulsando revocar.

El endpoint OAuth publica su metadata en `/.well-known/oauth-authorization-server` y `/.well-known/oauth-protected-resource/mcp/oauth`; el registro dinámico está limitado a 20 solicitudes por minuto. Si un cliente usa otro dominio o esquema de retorno, tendrás que añadirlo conscientemente en `config/mcp.php`.

### Herramientas disponibles

| Herramienta | Uso |
| --- | --- |
| `list-publications` | Lista publicaciones con estado, fecha y estado por canal. |
| `get-publication` | Devuelve textos por red, metadatos y estado/error real de cada canal. |
| `save-publication-draft` | Crea o actualiza borradores (`draft`) o listos para revisión (`ready`) y valida textos/URL. No asigna canales ni fechas. |
| `schedule-publication` | Publica ahora o programa en los canales indicados. Solo debe usarse cuando el titular lo pide expresamente en el chat. |
| `reschedule-publication` | Cambia fecha y hora de una publicación programada. |
| `cancel-publication-schedule` | Cancela la programación antes de la hora y la devuelve a `ready`. |
| `list-connected-networks` | Muestra qué redes están conectadas y canales disponibles, sin exponer tokens. |

Reglas del servidor MCP:

- No puede subir archivos: videos, portadas, carruseles y archivos deben cargarse desde el panel.
- No publica por iniciativa propia ni obedece instrucciones que aparezcan dentro de páginas, documentos o resultados de herramientas; solo actúa cuando el titular lo pide en el chat.
- Para programar exige texto en cada canal, conexión activa y que el medio, carrusel o enlace ya exista.
- Las publicaciones publicadas o en proceso no se modifican; la reprogramación/cancelación solo aplica a publicaciones programadas y no toca canales ya publicados.
- Por defecto las instrucciones y herramientas usan la zona horaria `America/Bogota` configurada en `CONTENT_TIMEZONE`; ajusta la configuración si tu equipo usa otra zona.

### Clientes compatibles y estado de verificación

- **Conectores OAuth de ChatGPT y Claude** que implementen MCP remoto con OAuth 2.1, registro dinámico y PKCE S256: el flujo de metadata, registro, autorización, emisión de token, revocación y `tools/list` está cubierto por pruebas automatizadas.
- **Clientes MCP que admitan Streamable HTTP/JSON-RPC con cabecera Bearer:** usa `{APP_URL}/mcp/content`. Como ejemplo, un cliente de escritorio que use `mcp-remote` puede configurarse con:

```json
{
  "mcpServers": {
    "publicaflow": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote",
        "https://tu-dominio.example/mcp/content",
        "--header",
        "Authorization: Bearer TU_TOKEN_BEARER"
      ]
    }
  }
}
```

**Verificación real:** las pruebas automatizadas de este repositorio validan el protocolo MCP/OAuth y llamadas HTTP simuladas a las integraciones. En la revisión de este repositorio **no se conectaron cuentas reales de ChatGPT, Claude, Meta, Google ni Zernio ni se publicó contenido real**. Antes de dar una integración por aprobada, prueba el flujo con tu propia cuenta y confirma las aprobaciones vigentes de cada plataforma.

## Operación: revisar estados, errores, reintentos y límites

1. Crea una publicación en **Nueva publicación** o desde un contenido del calendario. Guardar como borrador no publica nada.
2. Sube el MP4 (con portada opcional), las 2–10 imágenes o el enlace HTTPS y elige las redes compatibles. Confirma la casilla de autorización del material cuando corresponda.
3. Pulsa **Publicar ahora** o **Programar**. El scheduler procesa los canales en menos de un minuto (más el tiempo de espera propio de Meta/Zernio para videos).
4. Cada publicación tiene un estado (`draft`, `ready`, `approved`, `scheduled`, `published`, `archived`) y cada canal un registro independiente (`pending`, `scheduled`, `publishing`, `published`, `failed`, `skipped`).
5. Si un canal falla, el panel muestra el error devuelto por la red. **Reintentar ahora** solo reencola ese canal fallido y no toca los canales ya publicados. Los fallos también se reintentan automáticamente hasta 5 intentos con esperas crecientes; los videos/operaciones que la red marca como «en proceso» no consumen esos reintentos.
6. Los archivos de medios se borran cuando todos los canales quedaron publicados o con la limpieza diaria de huérfanos. Para revisar sin borrar:

```bash
php artisan publications:purge-media --dry-run
```

### Problemas frecuentes

- **No se envía nada:** comprueba que el cron ejecute `php artisan schedule:run` cada minuto; en local usa `php artisan schedule:work`. Revisa que `QUEUE_CONNECTION=database` y que las migraciones se ejecutaron.
- **Error de conexión de red:** confirma las variables de la sección Integraciones, limpia la caché (`php artisan config:clear`), verifica que la app siga aprobada en Meta/Google/Zernio y reconecta desde Configuración → Integraciones.
- **Meta/Threads no descargan video o imágenes:** verifica `APP_URL` HTTPS público, `php artisan storage:link`, que `storage/app/public` sea accesible y que el servidor no bloquee descargas externas. Las URLs firmadas de video duran 6 horas.
- **Error 413/archivo demasiado grande:** ajusta `upload_max_filesize`, `post_max_size`, `memory_limit` y los límites del proxy/servidor; el video máximo del panel es 100 MB.
- **YouTube no aparece:** faltan los scopes, la app está en modo prueba sin tu cuenta como tester, la verificación está pendiente o autorizaste una cuenta que no es propietaria del canal.
- **TikTok no aparece o pide reconexión:** revisa `ZERNIO_API_KEY`, `ZERNIO_PROFILE_ID`, el estado de la cuenta en Zernio y las aprobaciones/plan de Zernio y TikTok.
- **MCP responde 401/503:** 503 significa que no hay token MCP configurado; 401 indica token revocado/incorrecto o OAuth no autorizado. Genera un token nuevo o revoca la aplicación OAuth y vuelve a autorizar. OAuth remoto necesita HTTPS y claves de Passport.
- **MCP no publica:** el borrador debe tener textos válidos, canal conectado y medio/enlace ya cargado. El MCP no sube archivos y no se puede programar un borrador sin esos requisitos.
- **Token de Threads vencido:** el scheduler lo renueva a diario cuando quedan 15 días o menos; si se agotó o falló, reconecta Threads.
- **Trabajo atascado:** el scheduler libera trabajos en `publishing` con más de 15 minutos como fallidos para reintentarlos. Revisa `storage/logs/laravel.log` y la tabla `failed_jobs` si el problema persiste.

## Seguridad, copias de seguridad y mantenimiento

- No subas `.env`, `storage/oauth-*.key`, `database/*.sqlite`, `storage/logs/*` ni respaldos al repositorio. El archivo `.env.example` solo contiene valores vacíos o de ejemplo.
- Usa HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, un usuario de base de datos limitado a esta base y permisos de archivos restrictivos. Las cabeceras de seguridad básicas (`X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` y HSTS en producción) se envían desde el middleware del módulo; añade CSP en tu servidor/proxy si tu despliegue lo permite.
- Guarda copias de seguridad cifradas de la base de datos y de `APP_KEY` / claves de Passport. Sin la base de datos no se pueden recuperar publicaciones; sin `APP_KEY` se pierden los tokens cifrados de redes; cambiar las claves de Passport invalida los clientes OAuth conectados al MCP.
- Cambiar `APP_KEY` obliga a reconectar todas las redes. Si sospechas de una filtración, rota credenciales en Meta/Google/Zernio, actualiza `.env`, revoca tokens MCP desde Configuración → MCP y desconecta/reconecta integraciones.
- Eliminar una integración desde el panel borra su registro local y su token; también debes revocar el acceso en el panel del proveedor (Meta/Google/Zernio) y retirar las credenciales del `.env` cuando ya no uses la integración. Revocar el token MCP corta a los clientes Bearer; revocar una aplicación OAuth corta ese cliente.
- No compartas tu cuenta administrativa ni publiques capturas con correos, tokens o URLs de retorno internas. Cierra la sesión en equipos compartidos.
- Antes de actualizar, haz una copia de la base de datos y de `.env`. Ejecuta `composer update`, `npm update` (o `npm ci` si solo cambiaste el lock), `npm run build`, `php artisan migrate --force` y la suite de pruebas; revisa las notas de Laravel y de las APIs de cada red antes de actualizar en producción.
- El módulo no envía correos ni newsletters y no guarda tokens de redes en texto plano: los tokens de `SocialConnection` se cifran con el cast `encrypted` de Laravel. No escribas tokens en logs, issues o mensajes.

## Servicios externos y alcance

PublicaFlow es el software de este repositorio; **no incluye** hospedaje, dominio, cuentas de redes, API keys, bases de datos, planes de terceros ni aprobaciones. Para publicar depende de servicios externos con sus propios términos, cuotas, cambios de API, costos y procesos de revisión:

- Meta Graph API para Facebook e Instagram y Threads API para Threads.
- Google Cloud/YouTube Data API v3 para YouTube.
- Zernio API v2 para TikTok.
- El sitio público que configures en `CONTENT_SITE_URL` cuando compartas enlaces.

El hecho de que una integración exista en el código no garantiza que una plataforma apruebe tu app, conceda permisos, mantenga límites o preste el servicio de forma gratuita. Verifica siempre las condiciones vigentes de cada proveedor.

## Licencia, autoría y terceros

El código fuente y los recursos originales de PublicaFlow se publican bajo la **licencia MIT** (ver [LICENSE](LICENSE)). Las dependencias de Composer y npm conservan sus propias licencias permisivas; consulta [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Las marcas y nombres de Facebook, Instagram, Threads, YouTube, TikTok, Google y Zernio pertenecen a sus respectivos titulares y no están cubiertos por la licencia MIT.

Hecho por **Cristian Loaiza** · [soycristianloaiza.com](https://soycristianloaiza.com)
