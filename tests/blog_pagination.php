<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// Paginación del blog y texto alternativo de la imagen destacada (0.5.2, aviso de un cliente):
//   php tests/blog_pagination.php        → código de salida 0 si todo pasa
// Cubre: números de página como enlaces, 404 de una página que no existe, ?paged= → 301 a ?p=, canonical propio de cada
// página, entradas por página configurables (blog_per_page), exportación estática con todas las entradas en una página y
// alt de la imagen destacada desde la biblioteca de medios.

$dir = sys_get_temp_dir() . '/uw-blogpag-' . getmypid();
@mkdir($dir, 0700, true);
putenv("UW_DATA=$dir");
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . '; migrate();'));
file_put_contents("$dir/config.php", "<?php return ['secret' => '" . bin2hex(random_bytes(16)) . "'];\n");
require dirname(__DIR__) . '/app/bootstrap.php';
register_shutdown_function(fn() => exec('rm -rf ' . escapeshellarg($dir)));

$fails = 0;
function ok(string $name, bool $cond, string $info = ''): void
{
    global $fails;
    if (!$cond) $fails++;
    printf("%s %-62s %s\n", $cond ? 'ok  ' : 'FAIL', $name, $cond ? '' : mb_substr($info, 0, 400));
}
/** Pide una ruta del front como un visitante, con su query: [status, body, cabeceras]. */
function render(SiteService $svc, string $uri, bool $api = false): array
{
    $saved = [$_SERVER, $_GET, $_COOKIE];
    $_SERVER = ['REQUEST_URI' => $uri, 'HTTP_HOST' => 'prueba.test', 'REQUEST_METHOD' => 'GET', 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY)] + $_SERVER;
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $get);
    $_GET = $get;
    $_COOKIE = [];
    Out::$capture = true;
    Out::reset();
    ob_start();
    try {
        $fn = $api ? 'api_handle' : 'front_handle';
        $fn(new SiteService(site_by_id($svc->id())), (string) parse_url($uri, PHP_URL_PATH), 'GET');
        return [Out::$status, (string) ob_get_clean(), Out::$headers];
    } finally {
        Out::$capture = false;
        [$_SERVER, $_GET, $_COOKIE] = $saved;
    }
}
function canonical(string $html): string
{
    return preg_match('#<link rel="canonical" href="([^"]+)">#', $html, $m) ? $m[1] : '';
}
function cards(string $html): int
{
    return substr_count($html, 'class="card post-card"');
}

Actor::set('system', null, 'test');
$site = site_create('Web Prueba', 'web-prueba', ['prueba.test']);
$svc = new SiteService($site);
for ($i = 1; $i <= 20; $i++) {
    $svc->savePost(['slug' => "entrada-$i", 'title' => "Entrada $i", 'status' => 'published', 'tags' => $i <= 3 ? ['solar'] : [], 'content' => "Texto $i."]);
}

// ---------------------------------------------------------------- números y páginas que no existen (9 por página: 3 páginas)
[$st, $html] = render($svc, '/blog');
ok('/blog: 200 con 9 entradas', $st === 200 && cards($html) === 9, "status $st, " . cards($html));
ok('los números de página son enlaces', str_contains($html, 'href="/blog?p=2"') && str_contains($html, 'href="/blog?p=3"'), $html);
ok('la página actual va marcada con aria-current', (bool) preg_match('#<span[^>]*aria-current="page"[^>]*>1</span>#', $html));
ok('página 1: canonical a /blog', canonical($html) === 'http://prueba.test/blog', canonical($html));

[$st, $html] = render($svc, '/blog?p=2');
ok('/blog?p=2: 200 con 9 entradas', $st === 200 && cards($html) === 9);
ok('página 2: canonical propio', canonical($html) === 'http://prueba.test/blog?p=2', canonical($html));
ok('página 2: enlaza a la 1 sin ?p=1', str_contains($html, 'href="/blog"') && !str_contains($html, 'p=1"'));
ok('página 2: no es noindex', !str_contains($html, 'name="robots" content="noindex"'));
ok('página 2: el título dice la página', (bool) preg_match('#<title>[^<]*2[^<]*</title>#', $html));

[$st, $html] = render($svc, '/blog?p=3');
ok('/blog?p=3: 200 con las 2 últimas', $st === 200 && cards($html) === 2);

[$st] = render($svc, '/blog?p=4');
ok('/blog?p=4 (pasa del total): 404', $st === 404, "status $st");
[$st] = render($svc, '/blog?p=99');
ok('/blog?p=99: 404', $st === 404, "status $st");

[$st, , $h] = render($svc, '/blog?paged=2');
ok('?paged=2 → 301 a ?p=2', $st === 301 && ($h['location'] ?? '') === 'Location: /blog?p=2', json_encode($h));
[$st, , $h] = render($svc, '/blog?paged=1');
ok('?paged=1 → 301 a /blog', $st === 301 && ($h['location'] ?? '') === 'Location: /blog', json_encode($h));
[$st, , $h] = render($svc, '/blog?tag=solar&paged=2');
ok('?tag=…&paged=2 conserva la etiqueta', $st === 301 && ($h['location'] ?? '') === 'Location: /blog?tag=solar&p=2', json_encode($h));

// Por etiqueta: 3 entradas, una sola página.
[$st, $html] = render($svc, '/blog?tag=solar');
ok('etiqueta: 200 con 3 entradas y sin paginación', $st === 200 && cards($html) === 3 && !str_contains($html, 'class="pagination"'));
ok('etiqueta: página 2 no existe (404)', render($svc, '/blog?tag=solar&p=2')[0] === 404);

ok('etiqueta que no existe: 404 (no una página vacía)', render($svc, '/blog?tag=no-existe')[0] === 404);
[$st, $html] = render($svc, '/blog?tag[]=solar');
ok('?tag[]= (array) no se cuela: el blog normal', $st === 200 && cards($html) === 9 && !str_contains($html, 'Array'), "status $st");
[$st, $body] = render($svc, '/api/posts.json?tag[]=solar', true);
ok('API: ?tag[]= (array) no rompe', $st === 200 && (json_decode($body, true)['total'] ?? null) === 20, "status $st " . mb_substr($body, 0, 200));

// ---------------------------------------------------------------- entradas por página
$svc->updateSettings(['blog_per_page' => 6]);
[$st, $html] = render($svc, '/blog');
ok('blog_per_page=6: 6 entradas y 4 páginas', cards($html) === 6 && str_contains($html, 'href="/blog?p=4"'));
ok('blog_per_page=6: ?p=4 existe', render($svc, '/blog?p=4')[0] === 200);
$err = '';
try { $svc->updateSettings(['blog_per_page' => 0]); } catch (UwError $e) { $err = $e->getMessage(); }
ok('blog_per_page fuera de rango se rechaza con explicación', str_contains($err, 'blog_per_page'), $err);
$err = '';
try { $svc->updateSettings(['blog_per_page' => 'diez']); } catch (UwError $e) { $err = $e->getMessage(); }
ok('blog_per_page no numérico se rechaza', str_contains($err, 'blog_per_page'), $err);
$svc->updateSettings(['blog_per_page' => 9]);

// Ventana de números con muchas páginas: 1 … 5 6 7 … 20 (una entrada por página)
$svc->updateSettings(['blog_per_page' => 1]);
[, $html] = render($svc, '/blog?p=6');
ok('ventana: primera, vecinas, última y puntos', str_contains($html, 'href="/blog"') && str_contains($html, 'href="/blog?p=5"')
    && str_contains($html, 'href="/blog?p=7"') && str_contains($html, 'href="/blog?p=20"') && !str_contains($html, 'href="/blog?p=12"') && substr_count($html, '…') >= 2, $html);
$svc->updateSettings(['blog_per_page' => 9]);

// ---------------------------------------------------------------- estilo .html: los enlaces van directos a /blog.html
$svc->updateSettings(['url_style' => 'html']);
[, $html] = render($svc, '/blog.html?p=2');
ok('url_style html: enlaces a /blog.html?p=N sin saltos 301', str_contains($html, 'href="/blog.html?p=3"') && str_contains($html, 'href="/blog.html"'), $html);
ok('url_style html: canonical /blog.html?p=2', canonical($html) === 'http://prueba.test/blog.html?p=2', canonical($html));
$svc->updateSettings(['url_style' => 'clean']);

// ---------------------------------------------------------------- idioma con prefijo: /en/blog?p=2
$svc->updateSettings(['languages' => ['en']]);
// Un idioma solo cuenta como publicado con su portada publicada (liveLangs).
foreach (['es', 'en'] as $l) $svc->savePage(['slug' => 'index', 'lang' => $l, 'title' => "Inicio $l", 'status' => 'published', 'blocks' => [['type' => 'hero', 'data' => ['title' => "Inicio $l"]]]]);
for ($i = 1; $i <= 12; $i++) $svc->savePost(['slug' => "entrada-$i", 'lang' => 'en', 'title' => "Post $i", 'status' => 'published', 'content' => "Text $i."]);
[$st, $html] = render($svc, '/en/blog?p=2');
ok('/en/blog?p=2: 200 con las 3 últimas', $st === 200 && cards($html) === 3, "status $st, " . cards($html));
ok('/en/blog?p=2: enlaces y canonical con /en', str_contains($html, 'href="/en/blog"') && canonical($html) === 'http://prueba.test/en/blog?p=2', canonical($html));
ok('/en/blog?p=2: aria-label traducido', str_contains($html, 'aria-label="Page 1"'));
[$st, , $h] = render($svc, '/en/blog?paged=2');
ok('/en/blog?paged=2 → 301 a /en/blog?p=2', $st === 301 && ($h['location'] ?? '') === 'Location: /en/blog?p=2', json_encode($h));
ok('/en/blog?p=3: 404', render($svc, '/en/blog?p=3')[0] === 404);
[, $html] = render($svc, '/en/blog');
ok('/en/blog (página 1) conserva sus hreflang', str_contains($html, '<link rel="alternate" hreflang="es"'));
[, $html] = render($svc, '/blog?p=2');
ok('página 2 sin <link hreflang> (solo la 1 tiene equivalentes)', !str_contains($html, '<link rel="alternate" hreflang='));

// ---------------------------------------------------------------- exportación estática: todo el blog en una página
$all = publish_render(new SiteService(site_by_id($site['id'])), '/blog');
ok('estático: /blog con las 20 entradas y sin paginación', cards($all['body']) === 20 && !str_contains($all['body'], 'class="pagination"'), (string) cards($all['body']));

// ---------------------------------------------------------------- más de 100 entradas: nada se queda fuera
for ($i = 21; $i <= 130; $i++) $svc->savePost(['slug' => "entrada-$i", 'title' => "Entrada $i", 'status' => 'published', 'content' => "Texto $i."]);
$svc2 = new SiteService(site_by_id($site['id']));
ok('allPosts: las 130 (posts() no pasa de 100)', count($svc2->allPosts(['public' => true])) === 130 && count($svc2->posts(['public' => true, 'limit' => 500])) === 100);
$all = publish_render($svc2, '/blog');
ok('estático: /blog con las 130 entradas', cards($all['body']) === 130 && !str_contains($all['body'], 'class="pagination"'), (string) cards($all['body']));
[, $md] = render($svc, '/md/blog.md');
ok('/md/blog.md lista las 130', substr_count($md, '- [Entrada ') === 130, (string) substr_count($md, '- [Entrada '));
[, $full] = render($svc, '/llms-full.txt');
ok('llms-full.txt incluye la más antigua', str_contains($full, '# Entrada 1' . "\n"));
ok('auditoría SEO revisa entradas más allá de la 100', (function () use ($svc2) {
    foreach ($svc2->seoAudit()['issues'] ?? [] as $it) if (($it['where'] ?? '') === 'Entrada /blog/entrada-1') return true;
    return false;
})());

// ---------------------------------------------------------------- alt de la imagen destacada
insert('media', ['site_id' => $site['id'], 'path' => 'web-prueba/2026/12/placa-solar-abc123.webp', 'original_name' => 'placa.webp', 'mime' => 'image/webp',
    'size' => 10, 'alt' => 'Placas solares en una nave de Murcia', 'title' => '', 'kind' => 'image', 'ai_generated' => 0, 'created_at' => now()]);
insert('media', ['site_id' => $site['id'], 'path' => 'web-prueba/2026/12/sin-alt-def456.webp', 'original_name' => 'x.webp', 'mime' => 'image/webp',
    'size' => 10, 'alt' => '', 'title' => 'IMG 1234', 'kind' => 'image', 'ai_generated' => 0, 'created_at' => now()]);
$svc->savePost(['slug' => 'con-foto', 'title' => 'Ahorro con autoconsumo', 'status' => 'published', 'content' => 'Texto.', 'cover_image' => '/media/web-prueba/2026/12/placa-solar-abc123.webp']);
$svc->savePost(['slug' => 'foto-sin-alt', 'title' => 'Otra entrada', 'status' => 'published', 'content' => 'Texto.', 'cover_image' => '/media/web-prueba/2026/12/sin-alt-def456.webp']);
[, $html] = render($svc, '/blog/con-foto');
ok('imagen destacada: alt de la biblioteca', str_contains($html, 'alt="Placas solares en una nave de Murcia"'), $html);
[, $html] = render($svc, '/blog/foto-sin-alt');
ok('imagen destacada sin alt en la biblioteca: el título de la entrada', str_contains($html, 'class="article-cover"') && str_contains($html, 'alt="Otra entrada"'));

echo $fails ? "\n$fails fallo(s)\n" : "\nTodo OK\n";
exit($fails ? 1 : 0);
