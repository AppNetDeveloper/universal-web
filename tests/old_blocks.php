<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// Páginas guardadas por una versión anterior, cuando sus bloques tenían menos campos:
//   php tests/old_blocks.php        → código de salida 0 si todo pasa
// Visto en la 0.5.8: «Cifras» ganó un título y toda página guardada antes respondía 500 en /md/…, a los agentes de IA y en
// /llms-full.txt. Las demás pruebas guardan con page_save, que rellena los campos: aquí se escribe directo en la base.
// Un bloque de cada tipo, sin ningún campo, pasa por todo lo que lee bloques; cualquier aviso de PHP es un fallo.

$dir = sys_get_temp_dir() . '/uw-old-' . getmypid();
@mkdir($dir, 0700, true);
putenv("UW_DATA=$dir");
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . '; migrate();'));
file_put_contents("$dir/config.php", "<?php return ['secret' => '" . bin2hex(random_bytes(16)) . "'];\n");
require dirname(__DIR__) . '/app/bootstrap.php';
register_shutdown_function(fn() => exec('rm -rf ' . escapeshellarg($dir)));
ob_start(); // las cabeceras de las respuestas simuladas no chocan con lo que imprime la prueba

$fails = 0;
function ok(string $name, bool $cond, string $info = ''): void
{
    global $fails;
    if (!$cond) $fails++;
    printf("%s %-62s %s\n", $cond ? 'ok  ' : 'FAIL', $name, $cond ? '' : $info);
}

/** Ejecuta $f y devuelve [resultado, avisos de PHP y excepciones]. */
function sin_avisos(callable $f): array
{
    $w = [];
    set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$w) { if (error_reporting() & $no) $w[] = "$msg (" . basename($file) . ":$line)"; return true; });
    $r = null;
    try { $r = $f(); } catch (Throwable $e) { $w[] = get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'; }
    finally { restore_error_handler(); }
    return [$r, array_values(array_unique($w))];
}

$site = site_create('Web Antigua', 'web-antigua', ['antigua.test']);
$svc = new SiteService($site);
Actor::set('token', 0, 'test');
McpContext::$token = ['id' => 0, 'site_id' => $site['id'], 'scopes' => ['read', 'write', 'publish'], 'owner_role' => 'admin', 'name' => 't', 'owner_name' => ''];
$guardar = function (string $slug, array $blocks) use ($svc): int {
    $id = (int) ($svc->page($slug)['id'] ?? $svc->savePage(['slug' => $slug, 'title' => "Página $slug", 'status' => 'published', 'blocks' => []])['id']);
    update('pages', ['blocks' => json_enc($blocks), 'status' => 'published'], 'id = ?', [$id]);
    return $id;
};
$pedir = function (string $path, string $ua = '') use ($site): string {
    $_SERVER['REQUEST_URI'] = $path; $_SERVER['HTTP_HOST'] = 'antigua.test'; $_SERVER['HTTP_USER_AGENT'] = $ua;
    ob_start();
    try { front_handle(new SiteService($site), $path, 'GET'); return (string) ob_get_contents(); } finally { ob_end_clean(); }
};
$consumidores = fn(string $slug, string $ruta): array => [
    "$ruta (visitante)" => fn() => $pedir($ruta, 'Mozilla/5.0'),
    "$ruta (agente de IA)" => fn() => $pedir($ruta, 'GPTBot/1.0'),
    "/md/$slug.md" => fn() => $pedir("/md/$slug.md"),
    '/llms.txt' => fn() => $pedir('/llms.txt'),
    '/llms-full.txt' => fn() => $pedir('/llms-full.txt'),
    'API de la página' => fn() => blocks_with_html($svc->page($slug)['blocks'], $svc),
    'geo_audit' => fn() => geo_audit($svc),
    'geo_opening_hours' => fn() => geo_opening_hours($svc),
    'seo_audit' => fn() => $svc->seoAudit(),
    'seo_autofix' => fn() => seo_autofix($svc, false, fn() => true),
    'seo_analyze' => fn() => seo_analyze($svc, 'page', $slug),
    'site_check' => fn() => site_check($svc),
    'page_get (MCP)' => fn() => mcp_call('page_get', ['slug' => $slug])['isError'] ? throw new RuntimeException('page_get da error') : 1,
    'page_faq (MCP)' => fn() => mcp_call('page_faq', ['slug' => $slug])['isError'] ? throw new RuntimeException('page_faq da error') : 1,
];

// 1) El caso real: cifras guardadas por la 0.5.7, sin antetítulo, título ni subtítulo
$cifras = ['type' => 'stats', 'data' => ['items' => [['value' => '12', 'label' => 'años'], ['value' => '300', 'label' => 'clientes']]]];
$guardar('index', [['type' => 'hero', 'data' => ['title' => 'Energía clara', 'subtitle' => 'Desde 2014']], $cifras]);
foreach ($consumidores('index', '/') as $n => $f) {
    [$r, $w] = sin_avisos($f);
    ok("cifras antiguas: $n", !$w, implode(' | ', $w));
    if (in_array($n, ['/ (agente de IA)', '/md/index.md', '/llms-full.txt'], true)) {
        ok("cifras antiguas: $n lleva el contenido", str_contains((string) $r, "# Energía clara\n\nDesde 2014\n\n- 12 años\n- 300 clientes\n"), (string) $r);
    }
}

// 2) Un bloque de cada tipo sin un solo campo; las listas, con un elemento vacío
$vacios = [];
foreach (block_types() as $tipo => $def) {
    $data = [];
    foreach ($def['fields'] as $c) if ($c['type'] === 'list') $data[$c['name']] = [new stdClass()];
    $vacios[] = ['type' => $tipo, 'data' => $data ?: new stdClass()];
    $guardar('b-' . str_replace('_', '-', $tipo), [['type' => 'text', 'data' => ['title' => 'Antes', 'body' => 'Texto de antes.']], end($vacios), ['type' => 'text', 'data' => ['title' => 'Después', 'body' => 'Texto de después.']]]);
}
foreach (array_keys(block_types()) as $tipo) {
    $slug = 'b-' . str_replace('_', '-', $tipo);
    foreach (["/$slug" => 'Mozilla/5.0', "/md/$slug.md" => ''] as $ruta => $ua) {
        [$r, $w] = sin_avisos(fn() => $pedir($ruta, $ua));
        ok("bloque $tipo sin campos: $ruta", !$w && str_contains((string) $r, 'Texto de antes.') && str_contains((string) $r, 'Texto de después.'), implode(' | ', $w) ?: 'falta el contenido de alrededor');
    }
}
$guardar('todos', $vacios);
foreach ($consumidores('todos', '/todos') as $n => $f) {
    [, $w] = sin_avisos($f);
    ok("todos los tipos vacíos: $n", !$w, implode(' | ', $w));
}
[$r, $w] = sin_avisos(fn() => publish_build($svc));
ok('publicación estática: sale entera con las copias .md', !$w && is_file("$r[0]/md/index.md") && is_file("$r[0]/md/todos.md") && is_file("$r[0]/llms-full.txt"), implode(' | ', $w) ?: json_encode($r));

// 3) Completar al leer no cuenta como cambio de contenido ni toca lo guardado
$id = $guardar('historial', [$cifras]);
$crudo = fn(): array => row('SELECT blocks, content_at FROM pages WHERE id = ?', [$id]);
update('pages', ['content_at' => '2026-01-01 00:00:00'], 'id = ?', [$id]);
$antes = $crudo();
$versiones = fn(): int => (int) val('SELECT COUNT(*) FROM content_versions WHERE site_id = ? AND kind = ? AND slug = ?', [$site['id'], 'page', 'historial']);
$n = $versiones();
$svc->savePage(['title' => $svc->pageById($id)['title']], $id);
ok('guardar sin cambios: ni versión nueva ni fecha nueva', $crudo() === $antes && $versiones() === $n, json_encode($crudo()));
$svc->savePage(['status' => 'draft'], $id);
ok('cambiar solo el estado conserva los bloques y la fecha', $crudo() === $antes, json_encode($crudo()));
$svc->savePage(['blocks' => $svc->pageById($id)['blocks']], $id);
ok('volver a guardar la página completa lo guardado', array_key_exists('title', json_dec($crudo()['blocks'])[0]['data']));

// 4) Lo que no se entiende no se pierde ni rompe
$raro = complete_blocks([['type' => 'futuro', 'data' => ['x' => 1]], 'texto', ['data' => []], ['type' => 'text']]);
ok('tipo desconocido se respeta; lo que no es un bloque se salta', count($raro) === 2 && $raro[0]['data'] === ['x' => 1] && $raro[1]['data'] === ['title' => '', 'body' => ''], json_encode($raro));

echo $fails ? "\n$fails fallo(s)\n" : "\nTodo bien\n";
ob_end_flush();
exit($fails ? 1 : 0);
