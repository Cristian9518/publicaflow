# Avisos de terceros

PublicaFlow se distribuye bajo la licencia MIT incluida en `LICENSE`. Esa licencia cubre el código fuente y los recursos originales del proyecto (incluido el logotipo de PublicaFlow), pero no altera las licencias ni los derechos de marca de terceros.

## Dependencias

Las dependencias instaladas mediante Composer y npm conservan sus propias licencias y avisos:

- **Backend PHP:** Laravel Framework, Laravel MCP, Laravel Passport, Laravel Tinker y paquetes de Symfony/Guzzle/otros incluidos en `composer.lock`. Predominan licencias permisivas MIT, BSD-3-Clause y Apache-2.0; los paquetes de Nette incluidos ofrecen una alternativa BSD-3-Clause además de GPL. Los textos completos de cada licencia están en `vendor/*/LICENSE*` tras `composer install`.
- **Frontend:** Vite, `laravel-vite-plugin`, `concurrently` y demás dependencias de `package-lock.json` usan licencias permisivas (MIT, ISC, Apache-2.0, MPL-2.0, BSD y otras compatibles con la distribución del proyecto). Sus textos están en `node_modules/*/LICENSE*` tras `npm ci`.
- **Tipografía:** Geist se usa a través de `@fontsource-variable/geist` bajo **SIL Open Font License 1.1 (OFL-1.1)**. Los archivos generados por `npm run build` no se versionan en Git.

## Marcas y servicios

Facebook, Instagram, Threads, Meta, Google, YouTube, TikTok y Zernio son marcas de sus respectivos titulares. PublicaFlow no está afiliado, patrocinado ni respaldado por esas empresas. Los nombres se usan únicamente para identificar las integraciones disponibles. El uso de las APIs y marcas de cada plataforma se rige por sus propios términos, políticas de desarrollador y procesos de aprobación; la licencia MIT no concede derechos sobre esas marcas ni sobre las cuentas o credenciales de terceros.

El icono y los distintivos de red de la interfaz son recursos originales y simplificados del proyecto; no se incluyen logotipos oficiales de las plataformas.
