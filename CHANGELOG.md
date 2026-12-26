# Cambios de Universal Web

## [Sin publicar]

## [0.5.10] — 2026-12

Incluye también el arreglo de la 0.5.9 (páginas guardadas con una versión anterior).

### Errores: se apunta el archivo que falló de verdad y las cuentas dicen de qué son
- Con fotos adaptadas al móvil, el aviso de «no carga» guardaba la foto original aunque la que fallara fuera la versión
  pequeña. Ahora guarda la que falló (cada versión, en su fila) y la original queda en el detalle.
- `site_check` cuenta solo los últimos 7 días (sumaba todas las repeticiones desde el principio) y separa archivos,
  JavaScript y servidor. De lo anterior a actualizar solo consta la última vez de cada error: cuenta una.
- `errors_list` dice la versión de Universal Web y, si un fallo de PHP está en `app/`, que es de la plataforma.

## [0.5.9] — 2026-12

### Páginas guardadas con una versión anterior: vuelve a salir su versión para las IAs
- Desde la 0.5.8, una página con el bloque **Cifras** guardada antes de actualizar respondía **error 500** en su copia Markdown
  (`/md/….md`), a los agentes de IA (ChatGPT, Claude, Perplexity…) y en `/llms-full.txt`, y hacía fallar la auditoría GEO,
  `seo_autofix` y la publicación estática. Los visitantes veían la web bien; en **Errores** salía `Undefined array key "title"`
  (`app/geo.php:69`). La causa: Cifras ganó un título opcional y esas páginas no lo traían.
- **Arreglo para todos los bloques y campos**: al leer una página, los campos que su bloque no tenía cuando se guardó quedan
  vacíos. No hay que volver a guardar nada, y lo guardado, las fechas y el historial no cambian.

## [0.5.8] — 2026-12

### Historial: la versión buena ya no se pierde en una tarde de retoques
- Además de las 30 últimas versiones se guarda **la primera de cada día con cambios** (60 días): cómo estaba la web al
  empezar ese día. Vale para páginas, entradas, código propio y plantilla HTML. Visto en osteofutura.com: el diseño
  anterior se echó en falta a los cuatro días y decenas de retoques ya lo habían sacado del historial.

### Plantilla HTML: revisar un cambio ya no apaga la web
- **Borrador**: `template_update` con `layout`/`css` y `enabled=false` sobre una plantilla en marcha la dejaba apagada y
  la web pública salía con el tema por defecto (era justo el flujo que recomendaba `template_get`). Ahora se guarda en
  borrador, solo se ve en `preview_url`, y `enabled=true` sin nada más lo publica. Si la plantilla cambió entretanto,
  no se publica y se explica. `enabled=false` a secas sigue apagándola, y la respuesta lo dice.

### Cambiar una web publicada: qué se ha quitado y cómo volver
- `code_update`, `code_restore`, `template_update`, `template_restore`, `page_save` y `page_patch` devuelven `previous_saved`:
  qué versión queda guardada y **la llamada exacta para volver**. `code_update` ya no repite el código entero en la respuesta
  (podía pesar 400 KB): da versión y tamaños; el código se lee con `code_get`.
- **Avisos (`warnings`) si lo quitado daba aspecto a la web**: JavaScript que escribía contenido o estilos, CSS de clases que
  las páginas usan, hojas de estilo del `<head>`. También el recorte por escalones: cuánto se ha quitado en todo el día y la
  versión con la que empezó. Son avisos, no frenos. Visto en osteofutura.com: se retiró el JS que maquetaba la web y nadie lo vio.
- **La copia de seguridad de una web incluye la plantilla HTML**, su borrador, su historial y las redirecciones (antes no, y
  restaurarla no devolvía el diseño). Una copia antigua deja la plantilla que haya y lo avisa.
- **Seguridad:** al restaurar una copia, las direcciones de páginas, entradas y redirecciones y la plantilla pasan por las mismas
  reglas que al crearlas a mano, y la publicación estática rechaza cualquier ruta que salga de su carpeta. Una copia
  manipulada podía escribir ficheros `.json` o `.md` fuera de la carpeta de la web (slug de una página con `../`).
- `site_check`, `site_get` (`forms`) y la portada del panel avisan de **mensajes sin leer con los avisos por correo apagados**
  y de avisos que no se pudieron enviar. Solo recuentos.
- `page_save`/`page_patch` avisan de HTML pegado en un campo de texto, y la plantilla, de un `<h1>` fijo (saldrían dos).
- `template_get` explica cuándo se rellena cada marcador, cómo ver cualquier página con la vista previa y cómo acotar un
  cambio a una sola página con `{{path}}`.
- Bloques **Cifras** y **Testimonios**: antetítulo, título y subtítulo opcionales. Sin ellos salen igual que antes.

### Aviso de cookies
- Al retirar el permiso, la etiqueta de Google Analytics ya cargada deja de registrar cosas nuevas sin esperar
  a salir de la página (lo registrado con permiso segundos antes aún puede enviarse).

## [0.5.7] — 2026-12

### `page_patch` por MCP, más tolerante
- **Entiende los nombres que un agente escribe de forma natural**: `add`/`append`/`create`/`push` valen por `insert`,
  `remove`/`del` por `delete` y `set`/`edit`/`patch`/`modify` por `update`; `at`/`position`/`pos` valen por `index`; y
  una operación suelta (sin la lista `ops`) se acepta como lista de una. La respuesta dice en `notes` qué se entendió.
- **Operación desconocida**: el error explica cuáles valen, con un ejemplo, y que no se ha cambiado nada (visto en una
  web de Bootik: el agente repetía `add` sin saber por qué fallaba).

### Textos del panel y del manual
- **GEO**: «Falta el dirección de contacto» pasa a «Falta **la** dirección de contacto». Cada dato de contacto lleva
  ya su frase entera (dirección, teléfono, email), en español, inglés y rumano.
- **Un solo nombre para los tokens: «token de IA»**, como la pantalla **Tokens de IA**. Cambia en Seguridad, en el
  error del endpoint `/mcp` sin token válido, en el contenido de demostración y en el README.
- **Dónde se conecta en BionicAdri**: la pantalla se llama **Integraciones** (tarjeta Universal Web → Conectar). Lo
  dicen ahora el manual (§13) y el último paso del instalador («Conecta ADRI»); antes ponían «MCP → Universal Web».

## [0.5.6] — 2026-12

### Autor de las entradas creadas por MCP
- **El nombre del token ya no sale como autor**: una entrada creada por MCP sin `author` guardaba el nombre del token
  («MCP: ADRI (BionicAdri) (Admin)») y se publicaba como autor (`Person`) en el JSON-LD, en el Markdown para IAs y en
  `/api/posts.json` (visto en ingeniusenergia.com). Ahora queda sin firma y se atribuye a la propia web; con `author`
  se respeta lo que se pase. Desde el panel firma quien la crea, como antes.
- **Las ya guardadas se limpian solas al actualizar** (esquema 16): se vacía el autor que empieza por «MCP: », se vacía
  la caché de páginas y las webs con copia estática quedan marcadas para republicar. Un autor escrito a mano no se toca.
- La ficha de `post_save` explica qué poner en `author` (el nombre de la persona que firma; vacío = la propia web).

## [0.5.5] — 2026-12

### Datos estructurados (Person)
- **Webs de una persona**: nuevo tipo de negocio **Persona** (Ajustes → Visibilidad en IAs, o `site_update`
  `business.type = "Person"`) para abogados, médicos, autónomos con marca personal… La ficha de la web sale como
  `Person` en el JSON-LD, sin las propiedades de empresa que schema.org no admite en una persona (razón social, logo,
  zona de servicio, fundación, horario). La auditoría GEO ya no le pide año de fundación ni horario.
- **Una empresa ya no se declara como persona**: una entrada sin autor salía con `"author": {"@type": "Person", "name":
  "<nombre de la web>"}`. Ahora, sin autor o firmada con el nombre de la web o con su razón social, el autor es la propia
  entidad (`{"@id": ".../#org"}`); con el nombre de una persona sigue siendo `Person`.

## [0.5.4] — 2026-12

### Plantillas a medida
- **El crédito suelto en el `<body>` también respira**: una plantilla que pone `{{{credit}}}` directamente en el
  `<body>`, fuera de su pie (osteofutura.com), lo dejaba a 0 px del borde. Lleva el mismo respiro que la barra de la
  0.5.3, con especificidad cero; dentro de un pie de la plantilla no cambia nada.

## [0.5.3] — 2026-12

### Plantillas a medida
- **La barra de crédito ya no va pegada al borde**: si una plantilla a medida no pone `{{{credit}}}`, Universal Web
  añade al final `<footer class="uw-credit-bar">`, que iba sin estilo; con el `body` a `margin:0` el texto quedaba
  pegado al borde de la pantalla (medido en móvil en osteofutura.com). Ahora lleva su respiro (20 px, centrado, respeta
  las zonas seguras del móvil) con especificidad cero (`:where`): cualquier regla de la plantilla le gana.

## [0.5.2] — 2026-12

Paginación del blog y texto alternativo de la portada de las entradas, por el aviso de un cliente.

### Blog
- **Los números de página son enlaces**: `← Anterior 1 2 3 … 12 Siguiente →`, con la actual marcada (`aria-current`)
  y, con muchas páginas, la primera, la última y las vecinas de la actual. Antes solo había «Anterior», «Siguiente» y el
  texto «Página N de M».
- **Una página que no existe da 404**: `/blog?p=5` con 4 páginas respondía 200 sin entradas y «Página 5 de 4». La 1
  siempre existe (con el blog vacío sigue diciendo «Todavía no hay entradas»).
- **Cada página tiene su canonical** (`/blog?p=2`), sin `noindex`, y el título dice la página («Blog · Página 2»). Antes
  todas apuntaban a `/blog`. Las de una etiqueta (`/blog?tag=x`) siguen apuntando a `/blog`. Solo la página 1 lleva las
  alternativas hreflang.
- **`?paged=N` (WordPress) redirige con un 301 a `?p=N`**, para los enlaces de una web migrada; conserva la etiqueta.
- **Entradas por página configurables**: Ajustes → Blog, o `site_update` con `blog_per_page` (1 a 60; 9 por defecto).
- Los enlaces de la paginación van directos a la dirección de la web (`/blog.html?p=2` con direcciones .html), sin saltos 301.
- **Una etiqueta sin entradas da 404** (`/blog?tag=no-existe` respondía 200 con «Todavía no hay entradas»). Un
  `?tag[]=…` ya no se cuela como el texto «Array», tampoco en `/api/posts.json`.
- La exportación estática y la revisión del sitio siguen pintando el blog entero en una página.

### Blogs de más de 100 entradas
- La **exportación estática** solo generaba las 100 entradas más recientes: las más antiguas no tenían archivo y sus
  enlaces daban 404 en la web publicada. Tampoco salían en `/blog`, `llms-full.txt`, `/md/blog.md`, la instantánea de la
  API ni la auditoría SEO. Ahora se leen todas (`allPosts()`, en tandas de 100).
- Temas: `.pagination-current` y `.pagination-gap` en el tema por defecto; Cota, Lienzo, Prestigio, Rotundo, Sobrio,
  Sutil, Trayecto y Vibrante dan a la página actual la misma forma que a sus botones.

### Imagen de portada
- El alt de la portada de una entrada es el que tiene la imagen en **Medios**; si allí no tiene, el título (antes,
  siempre el título). Nueva función `seo_media_alt()`.

### Pruebas
- `tests/blog_pagination.php` (números, 404, canonical, `paged`, etiquetas, ajuste, .html, idioma con prefijo,
  exportación estática con 130 entradas, alt).
- `tests/update_flow.php`: limpia la caché de `stat` de PHP tras cada proceso externo. Leía un `maintenance.json` ya
  borrado por la fase 2 y fallaba en «0.4.1: fase 2 en un proceso nuevo» (también en la 0.5.1).

## [0.5.1] — 2026-11

Los diez temas de la 0.4.0 se ponen al nivel de los diez de la 0.5.0: textos de ejemplo, contraste con cualquier color de
marca y selector de idioma compacto.

### Textos de ejemplo en los 20 temas
- **Cálido, Corporativo, Default, Editorial, Industrial, Minimal, Natural, Noche, Prestigio y Vibrante** traen ya su
  `sample.json`: una empresa ficticia del sector de su ficha, 5 páginas y 2 entradas en español, inglés, rumano, francés,
  alemán, italiano y portugués, con las cifras y opiniones marcadas como ejemplo y sin datos de contacto.
- **Crear páginas iniciales** y la herramienta MCP `theme_sample` funcionan ahora con los 20 temas.

### Contraste AA con el color de marca
- En los temas de la 0.4.0, el acento usado como texto se oscurece (o, en Noche, se aclara) lo justo para llegar a AA aunque
  el cliente elija un amarillo o un azul marino; el texto sobre fondos de acento (botones, bandas, cifras, pasos) cambia
  de claro a oscuro según la luminosidad del acento. Medido con `#f5b400` y `#1e3a8a` y con el color por defecto de cada tema.
- Con el color por defecto de cada tema el aspecto es el mismo, salvo retoques mínimos de tono en textos secundarios y en
  el final de algunos degradados para llegar a AA (portada de Default y Minimal, botones de Corporativo, números de pasos de Vibrante).
- El tema Default aporta `--accent-large`, `--accent-deep` y `--on-accent-inv`, que heredan los temas que cuelgan de él
  (documentado en `docs/THEMES.md`).
- Corporativo (y por herencia Cálido e Industrial): el adorno de la imagen ya no se sale 2 px de la pantalla en móvil.

### Selector de idioma
- Con 4 idiomas o más, los 10 temas antiguos usan el desplegable compacto de los nuevos (se cierra con Escape o al pulsar
  fuera): con los 7 idiomas la cabecera cabe de 360 a 1440 px, también con el menú en alemán.

### Pruebas
- `tests/themes_render.php` exige `sample.json` en los 20 temas y lo revisa (7 idiomas, bloques válidos, descripciones SEO,
  opiniones marcadas como ejemplo, sin palabras vetadas) y pinta una web nueva con él. `ONLY_THEME=<tema>` lo limita a un tema.

## [0.5.0] — 2026-11

Diez temas nuevos, todos con modo claro y oscuro, y una ficha por tema para que la IA elija el diseño adecuado sin
abrirlos.

### Temas nuevos
- **Sobrio** (despachos: abogados, asesorías, gestorías), **Pulcro** (clínicas y consultas), **Horizonte**
  (inmobiliarias), **Rotundo** (tiendas y comercio local), **Orbital** (tecnología y SaaS), **Cuaderno** (academias y
  formación), **Trayecto** (transporte y logística), **Cota** (construcción y reformas), **Sutil** (belleza y estética) y
  **Lienzo** (portfolio y freelance).
- Siguen el **modo claro u oscuro del dispositivo** (`prefers-color-scheme`), con contraste AA en los dos.
- Contraste AA también con el color de marca del cliente: el acento usado como texto se oscurece (claro) o se aclara
  (oscuro) lo justo, aunque sea un amarillo o un azul marino.
- Con 4 idiomas o más, el selector de idioma es un desplegable compacto: con los 7 idiomas la cabecera cabe de 360 a
  1440 px.
- Misma mecánica que los temas de la 0.4.0: 7 idiomas, `hreflang`, JSON-LD, caché, CSP, CSS/JS propio de cada web,
  cookies y WhatsApp. Fuentes alojadas en el servidor (máximo 2 familias por tema, con su licencia OFL), sin recursos de
  terceros ni librerías JS.
- **Textos de ejemplo** de cada tema nuevo en español, inglés, rumano, francés, alemán, italiano y portugués
  (`sample.json`): 5 páginas y 2 entradas de una empresa ficticia, con las cifras y opiniones marcadas como ejemplo.

### Elegir tema
- **Ficha de cada tema** en `theme.json` (los 20): para qué empresa es y cuándo elegirlo en vez del parecido, sectores,
  estilo, colores, tipografía y modo oscuro.
- MCP **`theme_list`** (lectura): las fichas, filtrables por sector (`sector: "clínica"`). Con un token global no pide
  `site`, para elegir antes de `site_create`.
- MCP **`theme_sample`**: los textos de ejemplo de un tema en un idioma, como modelo de páginas.
- **Crear páginas iniciales** de una web nueva usa los textos de ejemplo del tema (si los trae) y su color sugerido.
- Panel → Temas: estilo de cada tema y aviso «Claro y oscuro».
- Los 20 temas que trae Universal Web cuentan como **de serie**: no se pueden borrar desde el panel ni pisar subiendo uno con el mismo nombre.
- Una web sin favicon propio ya no deja un 404 de `/favicon.ico` en la consola de cada visita (icono vacío por defecto).

### Actualizador
- Un tema propio con el mismo nombre de carpeta que un tema nuevo de serie no se sobrescribe al actualizar.

### Pruebas
- `tests/themes_render.php`: cada tema pinta portada, página con todos los bloques, blog, entrada, contacto y 404 en los
  7 idiomas sin avisos de PHP y con `hreflang` + `x-default`, JSON-LD, CSS/JS propio, crédito y un solo `<h1>`; revisa
  sus textos de ejemplo y que pase el validador de subida de temas.

### Riesgos al actualizar desde la 0.4.0
- Si tienes un **tema propio** con el mismo nombre de carpeta que uno nuevo (`sobrio`, `pulcro`, `horizonte`,
  `rotundo`, `orbital`, `cuaderno`, `trayecto`, `cota`, `sutil`, `lienzo`), el actualizador ya no lo pisa: lo deja como
  está, lo avisa entre los temas no tocados y ese tema nuevo no se instala. Si lo quieres, cambia antes el nombre del tuyo.
  (Si actualizas a mano descomprimiendo el paquete encima, sí se sustituye.)
- Los temas de la 0.4.0 no cambian de aspecto: solo ganan su ficha en `theme.json`.

## [0.4.0] — 2026-11

Universal Web ya puede alojar una web grande y en varios idiomas sin perder nada de SEO ni de GEO, y se actualiza sola
desde el panel.

### Idiomas
- Textos de los temas en **7 idiomas**: español, inglés, rumano, francés, alemán, italiano y portugués. Se pueden activar
  más por configuración (cualquier código ISO; sus textos fijos salen en inglés hasta que exista su diccionario).
- Cada página en su dirección por idioma, con `hreflang` de los idiomas en que existe + `x-default`, canonical propio,
  `og:locale` con región (`es_ES`, `en_GB`…; se cambia con `locales`) y `og:locale:alternate`.
- **Páginas que solo existen en algunos idiomas**: sin `hreflang`, selector ni sitemap en los demás, y una **301
  configurable** a su equivalente (ficha de la página o `page_languages` por MCP). Los menús y enlaces de ese idioma van
  directos al destino.
- El selector de idioma solo muestra los idiomas en los que existe la página.

### Direcciones exactas al migrar
- **Dirección fija** por página y entrada (`/precios.html`, `/guias/mudanza.html`, `/en/pricing.html`), validada (sin `..`,
  sin pisar rutas del sistema, con el prefijo de su idioma y sin repetirse).
- Estilo de direcciones **`.html`** por web (`url_style`): `/servicios.html`, `/blog/x.html`, `/blog.html`.
- La dirección pedida que no es la canónica responde **301** a la buena; cambiar la dirección de algo publicado crea la 301.
- **Importar redirecciones** de un texto o archivo «origen -> destino» (panel, MCP `redirect_import`), con el error de
  cada línea que no vale.
- Los enlaces internos a una dirección con 301 se escriben ya hacia su destino.

### GEO
- Copia en Markdown de cada página por idioma en `/md/<página>.md` y `/<xx>/md/…` (también `/<ruta>.md` y
  `Accept: text/markdown`); se mantienen las direcciones de la 0.3 (`/servicios.md`).
- `llms.txt` por idioma con enlace a cada página y a su Markdown; `llms-full.txt`.
- `.md` y `llms*.txt` con `X-Robots-Tag: noindex`.

### Datos estructurados, sitemap e IndexNow
- JSON-LD: `WebSite` y `WebPage` / `CollectionPage` con **`dateModified` real** (fecha del último cambio de contenido;
  guardar sin cambios no la mueve), `BlogPosting` con `inLanguage`, `BreadcrumbList` y `FAQPage` con `@id`.
- `sameAs` ampliable con la lista `same_as` (Wikidata, Wikipedia, LinkedIn…), además de las redes sociales.
- `sitemap.xml` con `lastmod` real y alternativas `xhtml:link` por idioma + `x-default`.
- IndexNow solo de lo que cambia (publicar, cambiar, despublicar, borrar).

### Velocidad
- **Caché de página completa**: la página generada se sirve sin cargar la aplicación (con `ETag` / 304). Se vacía sola
  con cada cambio y al cambiar el código, caduca en 1 h y nunca se usa con sesión, vista previa, Markdown, agentes de IA,
  consultas ni webs privadas. En una prueba local: de 2,6 ms a 0,18 ms por página (un archivo estático: 0,12 ms).
- Ajustes calculados una vez por petición.

### Seguridad
- Web pública con CSP de base (`base-uri`, `object-src 'none'`, `frame-ancestors`, `form-action`) y
  `Cross-Origin-Opener-Policy`.
- `.htaccess` de la raíz bloquea también `docs/`, `dist/`, `CHANGELOG.md` y `CONTRIBUTING.md`.
- La clave de la caché decide el esquema como `is_https()`: un `X-Forwarded-Proto` falso no envenena la copia https.
- `install.sh` ya no borra los temas propios al reinstalar (`rsync --delete` los protege).

### Actualizaciones desde el panel
- **Aviso** diario de versión nueva (y al entrar el superadmin), con su resumen de cambios. Sin red no se rompe nada.
- **Actualizar** con un botón (superadmin): firma ed25519 comprobada, copia completa, mantenimiento, cambio de código sin
  tocar datos, configuración, subidas ni temas propios, migraciones, caché y prueba de salud. **Si algo falla, vuelve
  sola a la versión anterior.** Botón **Volver a la versión anterior**.
- **Actualización automática** opcional (apagada de serie): solo correcciones (0.4.x) o todas; aviso por correo.
- CLI: `update:check`, `update --yes`, `update:rollback --yes`. `bin/release` empaqueta y firma.
- Por MCP solo se consulta: `update_status`.
- Lo que se enseña de una versión («qué cambia») sale de su sobre firmado, no de las notas de la release.
- Una versión que falló en automático no se reintenta sola; de un intento fallido no quedan copias en disco.

### MCP
- `page_save` / `post_save` con `path`; `site_update` con `url_style`, `same_as` y `locales`.
- Nuevas: `page_languages`, `redirect_import`, `page_faq`, `cache_clear`, `update_status`.

### Cómo actualizar desde la 0.3.0 (una sola vez, a mano)

La 0.3.0 no trae el actualizador: este paso es manual. Desde la 0.4.0 ya se hace con el botón del panel.

1. **Copia de seguridad**: Panel → Copias de seguridad → copia global (o `php bin/uw backup`). Guarda además una copia de
   `data/` y de `public/media/` fuera del servidor.
2. **Descarga** `universal-web-0.4.0.zip` y su `.sha256` de la release v0.4.0 y comprueba la huella:
   `sha256sum -c universal-web-0.4.0.zip.sha256`.
3. **Sustituye el código** descomprimiendo el zip **encima** de la instalación (por ejemplo `unzip -o
   universal-web-0.4.0.zip` en la carpeta de Universal Web, o subiendo los archivos por FTP y aceptando reemplazarlos).
   No borres ni sustituyas `data/` ni `public/media/` (el paquete no los trae). Si modificaste a mano algún tema de serie,
   guárdalo antes: este paso lo sobrescribe (desde la 0.4.0 el actualizador ya no toca los temas modificados).
   - VPS instalado con `install.sh`: basta con ejecutar el `install.sh` de la 0.4.0 (actualiza el código y conserva los datos).
   - Plesk con despliegue desde Git: haz `git pull` / despliega la etiqueta v0.4.0.
4. Si PHP-FPM tiene OPcache sin revalidación (`opcache.validate_timestamps=0`), reinícialo.
5. **Abre la web**: en la primera petición la base de datos pasa sola al esquema 15 (o ejecuta `php bin/uw site:list`).
   No se pierde nada: las fechas de «último cambio» salen de las que ya tenías.
6. Entra en **Plataforma → Actualizaciones**: debe decir 0.4.0. A partir de aquí, las siguientes versiones se instalan
   desde ahí.

### Riesgos al actualizar desde la 0.3.0
- En el paso manual, los `.htaccess` del paquete sustituyen a los tuyos: si los cambiaste (p. ej. la versión de PHP en
  cPanel), guárdalos antes. Desde la 0.4.0 el actualizador conserva los modificados y lo avisa.
- Si PHP-FPM tiene `opcache.validate_timestamps=0`, recárgalo tras actualizar desde la terminal.
- Los enlaces internos que apuntaban a una dirección con 301 ahora se escriben directos a su destino (es lo que quiere
  Google, pero cambia el HTML).
- La web pública envía una CSP de base: si cargas `<object>`/`<embed>`, o enmarcas tu web desde otro dominio, revísalo.
- La caché de página se activa sola: si tocas archivos del tema a mano sin pasar por el panel, vacíala (`cache_clear` o
  desactivar y activar en Seguridad y red) o espera una hora.

## [0.3.0] — 2026-11

Primera versión pública.
