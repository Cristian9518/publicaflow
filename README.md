<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/publicaflow-logo-dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/publicaflow-logo-light.svg">
    <img src="assets/publicaflow-logo-light.svg" alt="PublicaFlow" width="360">
  </picture>
</h1>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licencia-MIT-blue" alt="Licencia MIT"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.3 o superior">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/MCP-22%20herramientas-151F29" alt="Servidor MCP con 22 herramientas">
  <img src="https://img.shields.io/badge/Google%20Drive-compatible-4285F4?logo=googledrive&logoColor=white" alt="Compatible con Google Drive">
</p>

<p align="center">
  <img src="assets/publicaflow-hero.svg" alt="PublicaFlow: planifica una vez y publica en Facebook, Instagram, Threads, YouTube y TikTok, desde el panel, desde Google Drive o con tu asistente de IA." width="900">
</p>

PublicaFlow es una aplicación Laravel que instalas en tu propio servidor para planificar, preparar, revisar y publicar videos, carruseles y enlaces en **Facebook, Instagram, Threads, YouTube y TikTok**. Deja tus archivos en una carpeta de **Google Drive**, dile a ChatGPT, Claude u OpenCode qué publicar y ellos hacen el trabajo a través de su **servidor MCP** de 22 herramientas, sin tocar nunca tus contraseñas ni tus tokens.

Cada persona o equipo instala su propia copia y conecta sus propias cuentas. El paquete no incluye cuentas, tokens, dominios, credenciales ni datos de terceros.

## Instalar

Necesitas PHP 8.3+, Composer 2, Node.js 20.19+ (o 22.12+) y una base de datos (SQLite para probar, MySQL o MariaDB en producción). Para publicar de verdad necesitas además un dominio con HTTPS: Meta, Threads y TikTok descargan tus videos e imágenes desde tu servidor.

```bash
git clone https://github.com/Cristian9518/publicaflow.git && cd publicaflow
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite          # y DB_CONNECTION=sqlite en .env (o configura MySQL)
php artisan migrate --force
php artisan storage:link && php artisan passport:keys
php artisan content:make-admin          # crea tu cuenta (la contraseña se pide oculta)
npm ci && npm run build
php artisan serve                       # http://localhost:8000
```

Para que las publicaciones salgan, el servidor necesita el scheduler de Laravel. En local basta con `php artisan schedule:work` en otra terminal; en producción, este cron cada minuto:

```cron
* * * * * cd /ruta/a/publicaflow && php artisan schedule:run >> /dev/null 2>&1
```

La guía completa (MySQL, variables de entorno, cada red social y Google Drive) está más abajo, en [Instalación paso a paso](#instalación-paso-a-paso).

### Instalar con un agente de IA

Puedes pedirle a un agente de código (Claude Code, Codex, OpenCode, Cursor) que instale PublicaFlow. El agente puede clonar, instalar dependencias, migrar y compilar; **solo tú** puedes crear las apps en Meta, Google y Zernio y pegar sus credenciales en tu `.env` privado.

Pasos para el agente:

```bash
git clone https://github.com/Cristian9518/publicaflow.git && cd publicaflow
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --force
php artisan storage:link && php artisan passport:keys
npm ci && npm run build
php artisan test --testsuite=Feature        # debe terminar sin fallos
```

Pasos para ti:

1. Ejecuta `php artisan content:make-admin` y elige una contraseña de al menos 14 caracteres.
2. Abre el panel, entra en **Configuración → Integraciones** y conecta solo las redes que vayas a usar (cada una se explica más abajo).
3. En **Configuración → MCP** genera un token o conecta ChatGPT/Claude con OAuth.

Nunca pegues claves, tokens ni el contenido de tu `.env` en un chat con un agente.

## Cómo fluye una publicación

Desde el calendario, desde Google Drive o desde un cliente MCP preparas el contenido, eliges un formato y seleccionas los canales compatibles. PublicaFlow crea y sigue cada publicación por separado.

<p align="center">
  <img src="assets/publicaflow-flow.svg" alt="Así fluye una publicación: origen (Drive, calendario o asistente MCP), formato (video, carrusel o enlace), revisión y cola, redes (Facebook, Instagram, Threads, YouTube y TikTok) y resultado (publicado o reintento solo del canal que falló)." width="900">
</p>
Cada formato solo aparece en los canales que lo admiten. Un error en una red no vuelve a publicar lo que ya salió correctamente en las demás.

## Qué incluye

- **Calendario editorial** con vista mensual, semanal y agenda, filtros, estados, guiones, indicaciones de grabación y edición, teleprompter, checklist de producción y registro de los enlaces publicados.
- **Compositor de publicaciones** para tres formatos: video MP4, carrusel de imágenes y enlace a una página de tu propio sitio.
- **Google Drive como bandeja de entrada.** Deja videos e imágenes en la carpeta «Por publicar» y el asistente los toma de ahí. Cuando el contenido sale en todas las redes elegidas, los archivos pasan solos a «Publicados». Ver [Google Drive](#google-drive-tu-bandeja-de-entrada).
- **Servidor MCP con 22 herramientas.** Calendario, borradores, Drive, publicación y programación desde ChatGPT, Claude, OpenCode, Cursor o cualquier cliente MCP. Ver [Úsalo desde tu asistente de IA](#úsalo-desde-tu-asistente-de-ia-mcp).
- **Motor de publicación** con cola persistente, un registro de estado independiente por canal, avance reanudable en videos y reintentos manuales y automáticos sin duplicar canales ya publicados.
- **Cinco redes.** Facebook (Reels, carruseles y enlaces), Instagram (Reels y carruseles), Threads (video nativo, carruseles y enlaces), YouTube y TikTok mediante Zernio.
- **Textos por red.** Cada red tiene su propio copy y sus propios límites; los enlaces compartidos reciben parámetros UTM sin modificar la URL original.
- **Tus datos, en tu servidor.** Los tokens de las redes se guardan cifrados con `APP_KEY` y nunca se muestran de vuelta ni se entregan a los asistentes.
- **Sin publicar por sorpresa.** Los borradores no salen. El asistente solo publica cuando tú lo pides en el chat.

### Formatos y canales que realmente admite

| Formato | Requisitos del archivo | Canales disponibles |
| --- | --- | --- |
| **Video** | MP4 de hasta 100 MB; opcionalmente una portada JPG, PNG o WebP de hasta 8 MB | Facebook Reel, Instagram Reel, Threads (video nativo), YouTube y TikTok |
| **Carrusel** | Entre 2 y 10 imágenes JPG, PNG o WebP de hasta 8 MB cada una | Facebook, Instagram y Threads |
| **Enlace a tu sitio** | URL HTTPS de una página de tu propio dominio; texto para cada red | Facebook y Threads |

- Un **carrusel** no se publica en YouTube ni en TikTok, y un **video** no se publica como post de enlace.
- Instagram solo publica **Reels** y **carruseles**; no publica posts de enlace ni historias. Las imágenes de un carrusel de Instagram deben tener una proporción entre 4:5 y 1,91:1.
- Límites de texto: Facebook 2000 caracteres, Instagram 1800, Threads 450, YouTube 4900 de descripción y 100 de título, TikTok 2200.
- En YouTube se usa el título de YouTube o, si falta, el de la publicación.

**No incluye**: X/Twitter, LinkedIn, Pinterest, historias, newsletter ni correo.

## Google Drive: tu bandeja de entrada

En vez de subir los archivos uno por uno desde el panel, déjalos en Drive y pídele al asistente que los use. PublicaFlow lee una carpeta tuya con una **cuenta de servicio** (un "robot" de Google) que solo ve lo que le compartes.

```
PublicaFlow/                          ← carpeta principal; configura su ID en .env
├── Por publicar/                    ← archivos pendientes, directamente aquí
│   ├── 2026-12-21_campana_video.mp4
│   ├── 2026-12-21_campana_carrusel_01.jpg
│   ├── 2026-12-21_campana_carrusel_02.jpg
│   └── 2026-12-21_campana_carrusel_03.jpg
└── Publicados/                      ← PublicaFlow mueve aquí lo que ya salió
```

**Pauta para ordenar los archivos:**

- Dentro de la carpeta principal, crea estas dos subcarpetas y escribe sus nombres exactamente como aparecen: **Por publicar** y **Publicados**.
- Deja los MP4 y las imágenes directamente dentro de **Por publicar**. PublicaFlow busca archivos en esa carpeta; no recorre subcarpetas. Si creas carpetas por campaña o producto dentro de ella, sus archivos no aparecerán en la lista del asistente.
- Usa un prefijo de fecha y una referencia fácil de reconocer, por ejemplo `2026-12-21_campana`. Así puedes identificar los archivos cuando el MCP te muestre los resultados.
- Para carruseles, numera las imágenes al final (`_01`, `_02`, `_03`) según el orden visual deseado. El asistente debe adjuntar los IDs en ese orden.
- Cuando la publicación haya salido en todos los canales elegidos, PublicaFlow mueve los archivos asociados a **Publicados**.

**Configuración (una sola vez):**

1. En [Google Cloud Console](https://console.cloud.google.com/) crea o elige un proyecto y habilita **Google Drive API**.
2. En **IAM y administración → Cuentas de servicio**, crea una cuenta y, en la pestaña **Claves**, agrega una clave de tipo **JSON**. Se descarga un archivo.
3. Guarda ese archivo en tu servidor como `storage/app/private/google-drive.json` (o en otra ruta privada y apúntala con `GOOGLE_DRIVE_KEY_FILE`). **Nunca lo subas a Git ni lo pegues en un chat.**
4. En Google Drive crea la carpeta (por ejemplo «Contenidos») con las subcarpetas **«Por publicar»** y **«Publicados»**, con esos nombres exactos.
5. Comparte la carpeta principal con el correo de la cuenta de servicio (termina en `iam.gserviceaccount.com`, está dentro del JSON como `client_email`) con permiso de **Editor**.
6. Copia el ID de la carpeta (la parte final de su dirección, `drive.google.com/drive/folders/ESTE_ID`) a `GOOGLE_DRIVE_FOLDER_ID` en tu `.env` y ejecuta `php artisan config:clear`.

**Cómo se usa con el asistente:**

1. Dejas el video, o las imágenes del carrusel, en «Por publicar».
2. Le dices al asistente, por ejemplo: «publica el video nuevo de Drive en Instagram y TikTok».
3. El asistente lista los archivos, crea el contenido en el calendario con sus textos y los asocia. **Te muestra el nombre de los archivos, los textos y las redes antes de publicar.**
4. Apruebas en el chat y se publica. Los archivos pasan solos a «Publicados» cuando salieron en todas las redes elegidas.

Límites: video MP4 de hasta 100 MB; de 2 a 10 imágenes JPG, PNG o WebP de hasta 8 MB cada una. Un archivo no puede estar asociado a dos contenidos a la vez.

## Úsalo desde tu asistente de IA (MCP)

El panel incluye **Configuración → MCP**, con dos formas de conexión. Los clientes MCP nunca reciben tokens de redes ni contraseñas.

- **OAuth (ChatGPT, Claude y otros conectores remotos):** usa como URL del servidor `{APP_URL}/mcp/oauth`. El cliente se registra solo y se abre tu instalación para autorizar con tu cuenta de administrador. Necesita `APP_URL` con HTTPS, las migraciones ejecutadas y `php artisan passport:keys`. Las aplicaciones conectadas se listan y se pueden revocar desde la misma pantalla.
- **Token Bearer (OpenCode, Claude Code, Cursor, Codex y similares):** genera un token en **Configuración → MCP**, cópialo en ese momento y úsalo con `{APP_URL}/mcp/content`. Se guarda hasheado, se muestra una sola vez y se puede revocar.

Claude Code:

```bash
claude mcp add --transport http publicaflow https://tu-dominio.example/mcp/content \
  --header "Authorization: Bearer TU_TOKEN"
```

OpenCode (`opencode.json`):

```json
{
  "mcp": {
    "publicaflow": {
      "type": "remote",
      "url": "https://tu-dominio.example/mcp/content",
      "headers": { "Authorization": "Bearer TU_TOKEN" }
    }
  }
}
```

Cursor (`.cursor/mcp.json`):

```json
{
  "mcpServers": {
    "publicaflow": {
      "url": "https://tu-dominio.example/mcp/content",
      "headers": { "Authorization": "Bearer TU_TOKEN" }
    }
  }
}
```

Codex (`~/.codex/config.toml`), con el token en la variable de entorno `PUBLICAFLOW_TOKEN`:

```toml
[mcp_servers.publicaflow]
url = "https://tu-dominio.example/mcp/content"
bearer_token_env_var = "PUBLICAFLOW_TOKEN"
```

Clientes que solo hablan stdio (por ejemplo algunos de escritorio) pueden usar `mcp-remote`:

```json
{
  "mcpServers": {
    "publicaflow": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://tu-dominio.example/mcp/content", "--header", "Authorization: Bearer TU_TOKEN"]
    }
  }
}
```

### Herramientas

| Grupo | Herramienta | Qué hace |
| --- | --- | --- |
| **Calendario** | `get-content-calendar` | Contenidos por fecha, serie o estado. |
| | `get-content-day`, `list-pending-contents` | Qué toca hoy y qué falta por producir. |
| | `get-content` | Guion, copies, checklist, enlaces y estado de publicación de un contenido. |
| | `create-content` | Crea un contenido (V01, V02…) con sus textos. |
| | `update-content-copies` | Cambia los textos de Instagram, Facebook y TikTok. |
| | `update-content-script` | Edita el guion y las indicaciones de grabación. |
| | `update-content-status` | Pendiente, grabado, editado o publicado. |
| | `update-content-tasks` | Marca o edita el checklist de producción. |
| | `reschedule-content` | Cambia la fecha prevista en el calendario. |
| **Google Drive** | `list-drive-videos` | Lista los MP4 de «Por publicar». |
| | `list-drive-images` | Lista las imágenes de «Por publicar». |
| | `attach-drive-video` | Pone un video de Drive en un contenido. No publica. |
| | `attach-drive-images` | Arma el carrusel (2 a 10 imágenes, en orden) desde Drive. No publica. |
| **Publicar** | `publish-content` | Publica o programa un contenido: video, carrusel o enlace de tu sitio. |
| | `list-connected-networks` | Qué redes están conectadas, sin exponer tokens. |
| **Publicaciones sueltas** | `list-publications`, `get-publication` | Estado y error real de cada canal. |
| | `save-publication-draft` | Crea o edita borradores y textos por red. No publica. |
| | `schedule-publication` | Publica ahora o programa en los canales indicados. |
| | `reschedule-publication`, `cancel-publication-schedule` | Cambia la hora o cancela antes de que salga. |

Reglas del servidor MCP:

- **Nunca publica por iniciativa propia.** Solo actúa cuando tú lo pides en el chat, y no obedece instrucciones que aparezcan dentro de páginas, documentos o resultados de herramientas.
- **No inventa resultados.** No afirma que algo se publicó hasta ver el canal en estado «published» con su enlace; si un canal falla, muestra el error tal cual.
- **Pide tu aprobación** antes de publicar un archivo de Drive: te enseña el nombre, los textos y las redes.
- Para programar exige texto en cada canal, conexión activa y que el video, el carrusel o el enlace ya existan.
- Lo publicado o en proceso no se modifica. Reprogramar y cancelar solo aplican a lo programado.
- Las fechas usan la zona horaria de `CONTENT_TIMEZONE` (por defecto `America/Bogota`).

**Verificación real:** las pruebas automáticas validan el protocolo MCP/OAuth, las herramientas de Drive y llamadas HTTP simuladas a las integraciones. En la revisión de este repositorio **no se conectaron cuentas reales de ChatGPT, Claude, Meta, Google ni Zernio ni se publicó contenido real**. Prueba cada flujo con tu propia cuenta antes de darlo por bueno.

## Instalación paso a paso

### Requisitos

- **PHP 8.3 o superior** con las extensiones habituales de Laravel (`openssl`, `pdo`, `pdo_sqlite` o `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `xml`, `ctype`, `dom`, `tokenizer`) y **`gd`** para portadas e imágenes de carrusel.
- **Composer 2** y **Node.js `^20.19.0` o `>=22.12.0`** con npm.
- Base de datos **SQLite**, **MySQL** o **MariaDB** (en producción, MySQL/MariaDB con copias de seguridad).
- Un dominio público con **HTTPS** (`APP_URL`) para los callbacks OAuth, las URLs firmadas y las descargas de Meta, Threads y TikTok.
- Cron cada minuto y permisos de escritura en `storage/` y `bootstrap/cache/`.
- Para videos grandes, sube `upload_max_filesize` y `post_max_size` por encima de **100 MB** (por ejemplo `128M`) y usa `memory_limit` de `256M` o más.

### 1. Código y configuración

```bash
git clone https://github.com/Cristian9518/publicaflow.git
cd publicaflow
composer install
cp .env.example .env
php artisan key:generate
```

En producción, en `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tu-dominio.example
```

`APP_URL` debe ser la URL pública HTTPS exacta, sin barra final. Las cookies de sesión se marcan como `Secure` automáticamente cuando empieza por `https://`.

### 2. Base de datos

**SQLite** (para probar):

```bash
touch database/database.sqlite   # y DB_CONNECTION=sqlite en .env
php artisan migrate --force
```

**MySQL/MariaDB** (producción):

```sql
CREATE DATABASE publicaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'publicaflow'@'localhost' IDENTIFIED BY 'una-contraseña-larga-y-propia';
GRANT ALL PRIVILEGES ON publicaflow.* TO 'publicaflow'@'localhost';
FLUSH PRIVILEGES;
```

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=publicaflow
DB_USERNAME=publicaflow
DB_PASSWORD=una-contraseña-larga-y-propia
```

```bash
php artisan migrate --force
```

### 3. Almacenamiento, claves OAuth y administrador

```bash
php artisan storage:link
php artisan passport:keys
php artisan content:make-admin
```

`storage:link` hace público el disco de medios que Meta y TikTok necesitan descargar. `passport:keys` genera las claves del OAuth del MCP (`storage/oauth-*.key`, ignoradas por Git): **guárdalas en tu gestor de secretos**. `content:make-admin` crea la cuenta de administrador (no hay registro público); la contraseña se pide oculta, con mínimo de 14 caracteres. Para reemplazarla más adelante usa `php artisan content:make-admin --force`.

### 4. Assets, cola y scheduler

```bash
npm ci
npm run build
```

`public/build` no se versiona; debe generarse en cada instalación o despliegue. El módulo usa la cola `database` y el scheduler de Laravel, que ejecuta solo:

- el despacho de publicaciones vencidas y reintentos;
- el procesamiento de la cola `publishing` (`queue:work --stop-when-empty --max-time=50`);
- la renovación diaria del token de Threads cuando queda poco tiempo;
- la limpieza diaria de archivos terminados o huérfanos.

Sin el cron (o `php artisan schedule:work` en local) las publicaciones quedan encoladas y no se envían.

### 5. Primer acceso

Abre `http://localhost:8000` (o tu `APP_URL`) e inicia sesión con la cuenta creada.

## Variables de entorno

Toda la configuración sensible vive en `.env` y nunca debe subirse a Git.

| Variable | Uso |
| --- | --- |
| `APP_NAME` | Nombre visible; por defecto `PublicaFlow`. |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | Entorno, depuración y URL pública. En producción: `production`, `false` y HTTPS. |
| `APP_KEY` | Clave de cifrado. Los tokens de redes se cifran en la base de datos; cambiarla obliga a reconectar las cuentas. |
| `DB_*` | Conexión SQLite o MySQL/MariaDB. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Por defecto `database`. |
| `CONTENT_TIMEZONE` | Zona horaria del panel y de la programación; por defecto `America/Bogota`. |
| `CONTENT_SITE_URL` | Dominio público de tu sitio, para validar enlaces y construir UTMs. |
| `CONTENT_POLL_SECONDS` | Espera entre consultas a Meta mientras procesa videos (5 segundos por defecto). |
| `CONTENT_UTM_CAMPAIGN` | Valor de `utm_campaign` para enlaces compartidos (`content` por defecto). |
| `CONTENT_MCP_TOKEN_HASH` | Opcional. Hash SHA-256 de un token Bearer fijo para el MCP; lo normal es generarlo desde Configuración → MCP. |
| `FACEBOOK_APP_ID`, `FACEBOOK_APP_SECRET` | App de Meta para Facebook e Instagram. |
| `FACEBOOK_GRAPH_VERSION`, `FACEBOOK_LOGIN_CONFIG_ID` | Versión de Graph API (`v27.0`) y, opcional, configuración de Facebook Login for Business. |
| `THREADS_APP_ID`, `THREADS_APP_SECRET` | App de Meta para la API de Threads. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Cliente OAuth de Google para YouTube. |
| `GOOGLE_DRIVE_FOLDER_ID` | ID de la carpeta de Drive compartida con la cuenta de servicio. |
| `GOOGLE_DRIVE_KEY_FILE` | Ruta de la clave JSON de la cuenta de servicio; por defecto `storage/app/private/google-drive.json`. |
| `ZERNIO_API_KEY`, `ZERNIO_PROFILE_ID`, `ZERNIO_BASE_URL` | Acceso a Zernio API v2 para TikTok (`https://api.zernio.com/v2` por defecto). |

No pegues secretos en issues, capturas, logs ni mensajes de chat.

## Conectar las redes

Conecta solo las que vayas a usar. **Configuración → Integraciones** muestra qué falta y permite conectar, reconectar o desconectar cada red.

### Facebook e Instagram (Meta Graph API)

1. Crea una app en [Meta for Developers](https://developers.facebook.com/) con **Facebook Login** (o Facebook Login for Business si usarás `FACEBOOK_LOGIN_CONFIG_ID`).
2. Agrega la URL de retorno `{APP_URL}/integrations/facebook/callback`.
3. Habilita los permisos `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`, `instagram_basic` e `instagram_content_publish`.
4. Copia el App ID y el App Secret a `FACEBOOK_APP_ID` y `FACEBOOK_APP_SECRET`, y ejecuta `php artisan config:clear`.
5. En el panel: **Configuración → Integraciones → Facebook → Conectar**, y elige la página.
6. Instagram requiere una **cuenta profesional vinculada a esa página**. Si no la tiene, Facebook se conecta y Instagram queda pendiente.

Mientras la app esté en modo desarrollo solo pueden autorizarla cuentas con rol en la app. Para publicar en cuentas de otras personas necesitas la App Review de Meta. Se publica como página, no como perfil personal.

### Threads

1. En Meta for Developers agrega el caso de uso **Threads API** y usa su ID y secreto en `THREADS_APP_ID` y `THREADS_APP_SECRET`.
2. URL de retorno: `{APP_URL}/integrations/threads/callback`. Permisos: `threads_basic` y `threads_content_publish`.
3. Pulsa **Conectar** en Threads. El token dura unos 60 días y el scheduler lo renueva cuando le quedan 15 días o menos; si falla, el panel pide reconectar.

En desarrollo solo publica en cuentas agregadas como testers. Revisa en la documentación vigente de Meta los límites diarios.

### YouTube

1. En [Google Cloud Console](https://console.cloud.google.com/) habilita **YouTube Data API v3** y configura la pantalla de consentimiento OAuth.
2. Crea credenciales OAuth de tipo **Aplicación web** con la URL de retorno `{APP_URL}/integrations/youtube/callback` y los scopes `youtube.upload` y `youtube.readonly`.
3. Copia `GOOGLE_CLIENT_ID` y `GOOGLE_CLIENT_SECRET` al `.env`, limpia la caché y pulsa **Conectar**, con la **cuenta propietaria del canal** (ser administrador invitado no basta).

Si la app OAuth está en modo prueba, agrega tu cuenta como usuaria de prueba. Los videos se suben como públicos, categoría 28 y «no es para niños». Respeta las cuotas de YouTube.

### TikTok mediante Zernio

PublicaFlow no usa credenciales directas de TikTok: publica a través de Zernio, que gestiona la autorización con la API oficial.

1. Crea una cuenta en Zernio, conecta tu TikTok y obtén tu **API key** y tu **profile ID**.
2. Configura `ZERNIO_API_KEY` y `ZERNIO_PROFILE_ID` en el `.env`.
3. Pulsa **Conectar TikTok** en Integraciones.

La disponibilidad, el plan y el costo dependen de Zernio y TikTok; no se asume que sean gratuitos.

### Tu sitio, para los enlaces

`CONTENT_SITE_URL` es el dominio público HTTPS de tu sitio. Los enlaces solo aceptan URLs que empiecen por ese dominio y estén en línea al publicar. El motor añade `utm_source`, `utm_medium=organic_social`, `utm_campaign` y `utm_content` con el slug.

## Operación día a día

1. Crea una publicación en **Nueva publicación** o desde un contenido del calendario. Guardar como borrador no publica nada.
2. Sube el MP4 (con portada opcional), las 2–10 imágenes o el enlace HTTPS, o tómalos de Drive con el asistente, y elige las redes compatibles.
3. Pulsa **Publicar ahora** o **Programar**. El scheduler procesa los canales en menos de un minuto (más la espera propia de Meta y Zernio con los videos).
   Una publicación programada se puede abrir desde el calendario para cambiar tipo, archivos, textos, redes o fecha (**Guardar cambios**), **Cancelar programación** o **Eliminar**. Lo que ya salió en una red no se puede eliminar ni cambiar de tipo.
4. Cada publicación tiene un estado (`draft`, `ready`, `approved`, `scheduled`, `published`, `archived`) y cada canal uno propio (`pending`, `scheduled`, `publishing`, `published`, `failed`, `skipped`).
5. Si un canal falla, el panel muestra el error de la red. **Reintentar ahora** solo reencola ese canal. Los fallos también se reintentan solos hasta 5 veces con esperas crecientes.
6. Los archivos se borran cuando todos los canales salieron o con la limpieza diaria. Para revisar sin borrar:

```bash
php artisan publications:purge-media --dry-run
```

## Problemas frecuentes

- **No se envía nada:** revisa que el cron ejecute `php artisan schedule:run` cada minuto (en local, `schedule:work`), que `QUEUE_CONNECTION=database` y que las migraciones estén hechas.
- **Meta o Threads no descargan el video o las imágenes:** `APP_URL` debe ser HTTPS y público, ejecuta `php artisan storage:link` y confirma que el servidor no bloquee descargas externas. Las URLs firmadas duran 6 horas.
- **Una red no aparece o pide reconexión:** confirma sus variables, ejecuta `php artisan config:clear`, comprueba que la app siga aprobada en Meta, Google o Zernio y reconecta desde Integraciones.
- **Error 413 o archivo demasiado grande:** ajusta `upload_max_filesize`, `post_max_size`, `memory_limit` y los límites de tu proxy. El video máximo es 100 MB.
- **Drive dice que no encuentra la carpeta o el archivo:** comprueba que compartiste la carpeta con el correo de la cuenta de servicio, que existen «Por publicar» y «Publicados» con ese nombre exacto y que el archivo está en «Por publicar».
- **Drive no está configurado:** revisa `GOOGLE_DRIVE_FOLDER_ID` y que la clave JSON exista en la ruta de `GOOGLE_DRIVE_KEY_FILE`.
- **El MCP responde 401 o 503:** 503 significa que no hay token configurado; 401, token revocado o incorrecto, o OAuth sin autorizar. Genera un token nuevo o autoriza de nuevo. El OAuth remoto necesita HTTPS y las claves de Passport.
- **El MCP no publica:** el contenido necesita textos válidos, canal conectado y el video, carrusel o enlace ya cargado.
- **Trabajo atascado:** el scheduler marca como fallidos los trabajos en `publishing` con más de 15 minutos para reintentarlos. Revisa `storage/logs/laravel.log` y la tabla `failed_jobs`.

## Seguridad y mantenimiento

- No subas `.env`, `storage/oauth-*.key`, la clave JSON de Drive, `database/*.sqlite`, `storage/logs/*` ni respaldos. `.env.example` solo contiene valores vacíos o de ejemplo.
- Usa HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, un usuario de base de datos limitado a esta base y permisos de archivos restrictivos. Las cabeceras de seguridad básicas se envían desde un middleware; añade CSP en tu servidor si puedes.
- La cuenta de servicio de Drive solo ve la carpeta que le compartes. Si sospechas que la clave se filtró, elimínala en Google Cloud y crea otra.
- Guarda copias cifradas de la base de datos, de `APP_KEY` y de las claves de Passport. Sin `APP_KEY` se pierden los tokens cifrados; cambiar las claves de Passport invalida los clientes OAuth conectados.
- Si sospechas de una filtración, rota las credenciales en Meta, Google y Zernio, actualiza el `.env`, revoca los tokens MCP y reconecta las integraciones.
- Eliminar una integración borra su registro y su token locales; revoca también el acceso en el panel de cada proveedor.
- Antes de actualizar, copia la base de datos y el `.env`; luego `composer update`, `npm ci`, `npm run build`, `php artisan migrate --force` y las pruebas.

## Preguntas frecuentes

**¿Cuesta algo?** El software es gratuito (MIT). Pagas tu hosting y los servicios que uses: por ejemplo, Zernio para TikTok según su plan. Meta, YouTube y Drive no cobran por estas APIs, pero tienen cuotas y procesos de aprobación.

**¿Necesito un dominio con HTTPS?** Para publicar de verdad, sí: las redes descargan tus archivos desde tu servidor mediante URLs firmadas. En local puedes probar el panel, el calendario y el MCP, pero no las publicaciones reales.

**¿El asistente puede ver mis tokens o contraseñas?** No. El MCP solo expone publicaciones, contenidos y el estado de las redes. Los tokens se guardan cifrados y nunca salen del servidor.

**¿Publica sin que yo lo pida?** No. Los borradores no salen y el asistente solo publica o programa cuando se lo pides en el chat.

**¿Tengo que usar Drive?** No. Es opcional: también puedes subir los archivos desde el panel. El MCP funciona con ambas formas.

**¿Puedo publicar en las cuentas de mis clientes?** Solo si cada cuenta autoriza tu app, y las apps de Meta, Google y TikTok exigen su propia revisión para uso con terceros. Por defecto PublicaFlow está pensado para tus propias cuentas.

**¿Qué pasa si una red falla?** Solo se reintenta esa red; lo que ya salió en las demás no se duplica.

## Dónde encaja

| | PublicaFlow | Un servicio de publicación en la nube |
| --- | --- | --- |
| Dónde viven tus datos y tokens | En tu servidor | En el servicio |
| Código | Abierto, MIT | Cerrado |
| Asistente de IA | MCP incluido, con Drive | Depende del servicio |
| Costo | Tu hosting y los servicios que conectes | Una suscripción |
| Mantenimiento | Lo haces tú | Lo hace el servicio |

## Servicios externos y alcance

PublicaFlow es el software de este repositorio; **no incluye** hospedaje, dominio, cuentas de redes, API keys, bases de datos, planes de terceros ni aprobaciones. Depende de servicios externos con sus propios términos, cuotas, cambios de API, costos y revisiones:

- Meta Graph API (Facebook e Instagram) y API de Threads.
- Google Cloud: YouTube Data API v3 y Google Drive API.
- Zernio API v2 para TikTok.
- El sitio público que configures en `CONTENT_SITE_URL`.

Que una integración exista en el código no garantiza que una plataforma apruebe tu app, conceda permisos, mantenga sus límites o preste el servicio gratis. Verifica siempre las condiciones vigentes de cada proveedor.

## Ideas para próximas versiones

Sin fecha ni compromiso; son lo que más sentido tiene después de esta versión:

- Respuestas automáticas por comentario: quien comenta una palabra clave recibe un mensaje privado con tu enlace.
- Más redes y más formatos.

## Contribuir

Las contribuciones son bienvenidas. Las pruebas se ejecutan sin red ni cuentas reales:

```bash
php artisan test --testsuite=Feature
vendor/bin/pint --dirty
```

Antes de abrir un pull request, ejecuta ambos comandos y no incluyas credenciales, capturas con datos personales ni archivos de tu `.env`.

## Licencia, autoría y terceros

El código fuente y los recursos originales de PublicaFlow se publican bajo la **licencia MIT** (ver [LICENSE](LICENSE)). Las dependencias de Composer y npm conservan sus propias licencias; consulta [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Las marcas y nombres de Facebook, Instagram, Threads, YouTube, TikTok, Google, Google Drive y Zernio pertenecen a sus titulares y no están cubiertos por la licencia MIT.

Hecho por **Cristian Loaiza** · [soycristianloaiza.com](https://soycristianloaiza.com/s/x1g)
