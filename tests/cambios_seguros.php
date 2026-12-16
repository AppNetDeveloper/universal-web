<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// Cambiar una web publicada sin perderla, sobre una base de datos temporal:
//   php tests/cambios_seguros.php        → código de salida 0 si todo pasa
// Cubre: qué versión queda guardada y cómo volver, aviso de que lo quitado pinta la página, recortes por escalones,
// copia de seguridad con plantilla/borrador/redirecciones, HTML pegado en un bloque, avisos de formularios y cabeceras.

$dir = sys_get_temp_dir() . '/uw-cambios-' . getmypid();
@mkdir($dir, 0700, true);
putenv("UW_DATA=$dir");
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . '; migrate();'));
file_put_contents("$dir/config.php", "<?php return ['secret' => '" . bin2hex(random_bytes(16)) . "'];\n");
require dirname(__DIR__) . '/app/bootstrap.php';
register_shutdown_function(fn() => exec('rm -rf ' . escapeshellarg($dir) . ' ' . escapeshellarg(UW_PUBLIC . '/media/taller-cambios')));

$fails = 0;
function ok(string $name, bool $cond, string $info = ''): void
{
    global $fails;
    if (!$cond) $fails++;
    printf("%s %-66s %s\n", $cond ? 'ok  ' : 'FAIL', $name, $cond ? '' : mb_substr($info, 0, 700));
}

$site = site_create('Taller Cambios', 'taller-cambios', ['cambios.test']);
$sid = (int) $site['id'];
McpContext::$token = ['id' => 0, 'site_id' => $sid, 'scopes' => ['read', 'write', 'publish', 'code', 'messages', 'backup'], 'owner_role' => 'admin', 'name' => 't', 'owner_name' => ''];
Actor::set('system', null, 'test');
$call = function (string $n, array $a = []) {
    $r = mcp_call($n, $a);
    return $r['isError'] ? ['_error' => $r['content'][0]['text']] : json_decode($r['content'][0]['text'], true);
};
$avisos = fn(array $r) => implode(' | ', $r['warnings'] ?? []);

$call('page_save', ['slug' => 'index', 'title' => 'Inicio', 'status' => 'published', 'blocks' => [
    ['type' => 'hero', 'data' => ['title' => 'Taller']], ['type' => 'stats', 'data' => ['items' => [['value' => '12', 'label' => 'años']]]]]]);

// ---- code_update: versión guardada, cómo volver y qué se ha quitado
$relleno = str_repeat("// comentario de relleno para que el fichero pese\n", 60);
$pinta = "document.querySelector('main').innerHTML = atob('PGRpdj4=');\nvar s = document.createElement('style'); s.textContent = '.x{}'; document.head.appendChild(s);\n";
$css = ".stats{display:grid;background:#123}\n.no-usada-en-la-web{color:red}\n" . str_repeat(".relleno{margin:0}\n", 100);
$r = $call('code_update', ['js' => $relleno . $pinta, 'css' => $css]);
$v1 = $r['code']['version'] ?? 0;
ok('code_update no repite el código entero en la respuesta', !isset($r['code']['js']) && ($r['code']['js_bytes'] ?? 0) === strlen($relleno . $pinta), json_encode($r));
ok('añadir código no avisa de nada quitado', ($r['warnings'] ?? null) === [], json_encode($r));

$r = $call('code_update', ['js' => $relleno]);
ok('quitar el JS que pinta la página avisa y nombra qué', str_contains($avisos($r), 'innerHTML') && str_contains($avisos($r), 'js'), json_encode($r));
ok('dice qué versión queda guardada', ($r['previous_saved']['version'] ?? null) === $v1, json_encode($r));
ok('dice la llamada exacta para volver', str_contains($r['previous_saved']['undo'] ?? '', 'code_restore') && str_contains($r['previous_saved']['undo'], (string) ($r['previous_saved']['id'] ?? 'x')), json_encode($r));
$r = $call('code_restore', ['id' => $r['previous_saved']['id']]);
ok('esa llamada devuelve el JS tal cual', site_code($sid)['js'] === $relleno . $pinta && ($r['now_version'] ?? 0) > $v1 && !isset($r['code']['js']), json_encode($r));

$r = $call('code_update', ['js' => str_replace('comentario', 'comentarios', $relleno) . $pinta]);
ok('retocar el JS sin quitar lo que pinta no avisa', ($r['warnings'] ?? null) === [], json_encode($r));
$r = $call('code_update', ['js' => str_replace('comentario', 'comentarios', $relleno) . $pinta]);
ok('guardar lo mismo dice que no hay cambios', array_key_exists('previous_saved', $r) && $r['previous_saved'] === null && str_contains($r['note'] ?? '', 'Sin cambios'), json_encode($r));

$r = $call('code_update', ['css' => str_replace('.no-usada-en-la-web{color:red}', '', $css)]);
ok('quitar CSS de una clase que nadie usa no avisa', ($r['warnings'] ?? null) === [], json_encode($r));
$r = $call('code_update', ['css' => str_replace('.stats{display:grid;background:#123}', '', $css)]);
ok('quitar CSS de una clase que la web usa avisa y la nombra', str_contains($avisos($r), '.stats') && !str_contains($avisos($r), 'no-usada'), json_encode($r));
$call('code_update', ['head_html' => '<link rel="stylesheet" href="/media/x.css"><meta name="a" content="b">']);
$r = $call('code_update', ['head_html' => '<meta name="a" content="b">']);
ok('quitar una hoja de estilos del <head> avisa', str_contains($avisos($r), 'head_html'), json_encode($r));
$call('code_update', ['head_html' => '<meta name="google-site-verification" content="b">']);
$r = $call('code_update', ['head_html' => '<meta name="google-site-verification" content="c">']);
ok('cambiar una verificación del <head> no avisa', ($r['warnings'] ?? null) === [], json_encode($r));

// Recorte rechazado: el rechazo también dice que pinta
$r = $call('code_update', ['js' => '// nada']);
ok('el rechazo por recorte dice que lo quitado pinta', str_contains($r['_error'] ?? '', 'confirm_replace') && str_contains($r['_error'], 'innerHTML'), json_encode($r));

// Recorte por escalones: cada paso quita poco, el día entero quita casi todo
$grande = str_repeat("// linea de diseño que se irá recortando poco a poco\n", 2000);
$call('code_update', ['js' => $grande]);
q('DELETE FROM site_code_history WHERE site_id = ?', [$sid]);
$v0 = site_code($sid)['version'];
foreach ([0.7, 0.45] as $f) $r = $call('code_update', ['js' => substr($grande, 0, (int) (strlen($grande) * $f))]);
ok('un recorte por escalones se cuenta desde el principio del día', str_contains($avisos($r), (string) strlen($grande)) && str_contains($avisos($r), "versión $v0") && str_contains($avisos($r), 'code_restore'), json_encode($r));

// ---- plantilla: lo mismo
$lay = fn(string $x) => "<!doctype html><html lang=\"{{lang}}\"><head>{{{head}}}</head><body data-path=\"{{path}}\"><nav>{{{menu_html}}}</nav><p>$x</p>{{{content}}}{{{credit}}}</body></html>";
$r1 = $call('template_update', ['layout' => $lay('UNO'), 'css' => '.stats{color:red}', 'enabled' => true]);
$r = $call('template_update', ['layout' => $lay('DOS')]);
ok('template_update en vivo dice que ya se ve, qué guarda y cómo volver', str_contains($r['note'] ?? '', 'visitantes') && ($r['previous_saved']['version'] ?? null) === $r1['version'] && str_contains($r['previous_saved']['undo'] ?? '', 'template_restore'), json_encode($r));
$r = $call('template_restore', ['id' => $r['previous_saved']['id']]);
ok('template_restore con ese id devuelve la plantilla', str_contains(tpl_get($sid)['layout'], 'UNO') && isset($r['previous_saved']['id']), json_encode($r));
$r = $call('template_update', ['css' => '']);
ok('quitar CSS de la plantilla que la web usa avisa', str_contains($avisos($r), '.stats'), json_encode($r));
$r = $call('template_update', ['layout' => $lay('BORRADOR'), 'enabled' => false]);
ok('un borrador no guarda versión ni avisa de perder nada', array_key_exists('previous_saved', $r) && $r['previous_saved'] === null && str_contains($r['note'], 'BORRADOR'), json_encode($r));
ok('explica cómo ver OTRA página con el borrador', str_contains($r['preview_note'] ?? '', '_tpl='), json_encode($r));
$r = $call('template_update', ['layout' => str_replace('<p>', '<h1>Fijo</h1><p>', $lay('X')), 'enabled' => false]);
ok('una plantilla con <h1> fijo avisa de que saldrán dos', str_contains($avisos($r), '<h1>'), json_encode($r));
$g = $call('template_get');
ok('template_get explica cuándo se rellena cada marcador', isset($g['placeholders']['cuando_se_rellenan']) && str_contains(json_encode($g['placeholders'], JSON_UNESCAPED_UNICODE), 'data-path'), json_encode($g['placeholders'] ?? null));

// ---- páginas
$r = $call('page_save', ['slug' => 'index', 'title' => 'Inicio 2']);
ok('page_save dice cómo volver a lo anterior', str_contains($r['previous_saved']['undo'] ?? '', 'page_restore') && !empty($r['previous_saved']['id']), json_encode($r['previous_saved'] ?? null));
$r = $call('page_patch', ['slug' => 'index', 'ops' => [['op' => 'insert', 'block' => ['type' => 'text', 'data' => ['title' => 'Hola', 'body' => '<div class="a"><h2>Título</h2></div>']]]]]);
ok('HTML pegado en un bloque de texto avisa', str_contains(json_encode($r['check'], JSON_UNESCAPED_UNICODE), 'HTML') && $r['check']['ok'] === false, json_encode($r));
ok('page_patch dice cómo volver', !empty($r['previous_saved']['id']), json_encode($r));
$call('page_restore', ['slug' => 'index', 'version_id' => $r['previous_saved']['id']]);
ok('y esa versión es la de antes', count((new SiteService($site))->page('index')['blocks']) === 2);
$r = $call('page_patch', ['slug' => 'index', 'ops' => [['op' => 'insert', 'block' => ['type' => 'text', 'data' => ['title' => 'Precio < 30 € y > 10 €', 'body' => "Texto **normal** con `<div>` de ejemplo.\n\n```\n<section>\n```"]]]]]);
ok('Markdown normal, signos < > y código de ejemplo no avisan', !str_contains(json_encode($r['check'], JSON_UNESCAPED_UNICODE), 'pegado'), json_encode($r['check']));

// ---- cabecera en cifras y testimonios (sin ella, igual que antes)
foreach (array_map('basename', glob(UW_ROOT . '/themes/*', GLOB_ONLYDIR)) as $th) {
    $svc = new SiteService(['theme' => $th] + $site);
    $sin = render_blocks($svc, [['type' => 'stats', 'data' => ['items' => [['value' => '1', 'label' => 'a']]]], ['type' => 'testimonials', 'data' => ['title' => 'Q', 'items' => [['quote' => 'q', 'name' => 'n']]]]]);
    $con = render_blocks($svc, [['type' => 'stats', 'data' => ['eyebrow' => 'ANTE', 'title' => 'TITULO', 'items' => [['value' => '1', 'label' => 'a']]]], ['type' => 'testimonials', 'data' => ['eyebrow' => 'ANTE2', 'title' => 'Q', 'subtitle' => 'SUB', 'items' => [['quote' => 'q', 'name' => 'n']]]]]);
    if (!(str_contains($con, 'ANTE<') && str_contains($con, 'TITULO') && str_contains($con, 'ANTE2') && str_contains($con, 'SUB') && !str_contains($sin, 'eyebrow') && substr_count($sin, 'section-head') === 1)) ok("cabecera en cifras y testimonios ($th)", false, $con);
}
ok('cifras y testimonios admiten antetítulo y título en todos los temas', true);

// ---- formularios: mensajes que nadie ve
$base = json_encode($call('site_check'), JSON_UNESCAPED_UNICODE);
ok('sin mensajes no hay aviso de formularios', !str_contains($base, 'Formularios'), $base);
insert('messages', ['site_id' => $sid, 'name' => 'Nombre Secreto', 'email' => 'secreto@example.com', 'subject' => '', 'body' => 'cuerpo secreto', 'page' => '/', 'ip' => '', 'created_at' => now(), 'mail_status' => 'off']);
$c = json_encode($call('site_check'), JSON_UNESCAPED_UNICODE);
ok('mensajes sin leer y avisos apagados salen en site_check', str_contains($c, 'Formularios') && str_contains($c, 'sin leer'), $c);
ok('sin datos de quien escribió', !str_contains($c, 'ecreto'), $c);
insert('messages', ['site_id' => $sid, 'name' => 'N', 'email' => 'n@example.com', 'subject' => '', 'body' => 'x', 'page' => '/', 'ip' => '', 'created_at' => now(), 'mail_status' => 'failed', 'mail_error' => 'clave 1234 rechazada', 'is_read' => 1]);
$c = json_encode($call('site_check'), JSON_UNESCAPED_UNICODE);
ok('un aviso por correo que falló se dice, sin el error interno', str_contains($c, 'no se pudo enviar') && !str_contains($c, '1234'), $c);
$g = $call('site_get');
ok('site_get trae el estado de los formularios', ($g['forms'] ?? null) === ['messages_unread' => 1, 'email_notifications' => false, 'email_failed_30d' => 1], json_encode($g['forms'] ?? null));

// ---- copia de seguridad: plantilla, borrador, historial y redirecciones
q('INSERT INTO redirects (site_id, lang, from_path, to_path, hits, created_at) VALUES (?, ?, ?, ?, 3, ?)', [$sid, '', '/vieja', '/', now()]);
$antes = tpl_get($sid); $borr = tpl_draft($sid)['layout']; $nh = count(tpl_history($sid));
$exp = bk_export_site($site);
ok('la copia incluye plantilla, borrador, historial y redirecciones', ($exp['site_template']['layout'] ?? '') === $antes['layout'] && ($exp['site_template_draft']['layout'] ?? '') === $borr && count($exp['site_template_history'] ?? []) === $nh && count($exp['redirects'] ?? []) === 1, json_encode(array_keys($exp)));
$bk = backup_create($sid);
tpl_save($sid, ['layout' => $lay('ROTA'), 'css' => 'x{}']);
q('DELETE FROM site_template_draft WHERE site_id = ?', [$sid]); q('DELETE FROM redirects WHERE site_id = ?', [$sid]);
backup_restore_site($sid, $bk['name']);
ok('restaurar devuelve la plantilla, su borrador y las redirecciones', tpl_get($sid)['layout'] === $antes['layout'] && tpl_get($sid)['enabled'] === $antes['enabled'] && (tpl_draft($sid)['layout'] ?? '') === $borr && count(tpl_history($sid)) === $nh && redirect_find($sid, '/vieja'), tpl_get($sid)['layout']);
// Copia de una versión anterior (sin esas claves): no toca lo que hay
$vieja = array_diff_key(bk_export_site($site), array_flip(['site_template', 'site_template_history', 'site_template_draft', 'redirects']));
$w = "$dir/vieja"; @mkdir($w);
$av = bk_apply_site(site_by_id($sid), ['data' => $vieja, 'work' => $w, 'files' => 0, 'warnings' => []], false);
ok('una copia antigua sin plantilla deja la actual y lo avisa', tpl_get($sid)['layout'] === $antes['layout'] && str_contains(implode(' ', $av), 'plantilla'), json_encode($av));

// ---- una copia manipulada no escribe fuera de la carpeta de la web ni mete código en la plantilla
$w = "$dir/mala"; @mkdir($w);
$mala = bk_export_site(site_by_id($sid));
$mala['redirects'] = [
    ['lang' => '', 'from_path' => '/../../../../fuera-red', 'to_path' => '/', 'hits' => 0, 'created_at' => now()],
    ['lang' => '', 'from_path' => '/a\\..\\b', 'to_path' => '/', 'hits' => 0, 'created_at' => now()],
    ['lang' => '', 'from_path' => '/api/pages.json', 'to_path' => '/', 'hits' => 0, 'created_at' => now()],
    ['lang' => '', 'from_path' => '/linea', 'to_path' => "/x\n/admin https://malo.example 301", 'hits' => 0, 'created_at' => now()],
    ['lang' => '', 'from_path' => '/js', 'to_path' => 'javascript:alert(1)', 'hits' => 0, 'created_at' => now()],
    ['lang' => '', 'from_path' => '/buena/?x=1', 'to_path' => '/', 'hits' => 7, 'created_at' => now()],
];
$pag = $mala['pages'][0];
$mala['pages'][] = ['slug' => '../../../../../fuera-slug', 'path' => '', 'title' => 'S'] + $pag;
$mala['pages'][] = ['slug' => 'ruta-mala', 'path' => '/../../../../../fuera-ruta', 'title' => 'R'] + $pag;
$mala['pages'][] = ['slug' => 'ruta-buena', 'path' => '/guias/ok.html', 'title' => 'B'] + $pag;
$mala['site_template']['layout'] = str_replace('</body>', '<script>alert(1)</script></body>', $antes['layout']);
$mala['site_template_draft']['layout'] = str_replace('</body>', '<img src=x onerror=alert(1)></body>', $antes['layout']);
$av = implode(' ', bk_apply_site(site_by_id($sid), ['data' => $mala, 'work' => $w, 'files' => 0, 'warnings' => []], false));
$reds = redirect_list($sid);
ok('solo entra la redirección buena, normalizada', count($reds) === 1 && $reds[0]['from_path'] === '/buena' && str_contains($av, 'redirecci'), json_encode($reds) . $av);
ok('una página con slug o ruta peligrosos entra saneada o sin ruta', !val("SELECT COUNT(*) FROM pages WHERE site_id = ? AND (slug LIKE '%..%' OR path LIKE '%..%')", [$sid]) && val("SELECT path FROM pages WHERE site_id = ? AND slug = 'ruta-buena'", [$sid]) === '/guias/ok.html', json_encode(rows('SELECT slug, path FROM pages WHERE site_id = ?', [$sid])));
ok('una plantilla o borrador con código no se restaura y se avisa', !str_contains(tpl_get($sid)['layout'], '<script') && tpl_draft($sid) === null && str_contains($av, 'plantilla'), $av);
// Segunda capa: aunque la fila mala ya esté en la base, generar la estática no escribe fuera
foreach (["INSERT INTO redirects (site_id, lang, from_path, to_path, hits, created_at) VALUES ($sid, '', '/../../../../fuera-red', '/', 0, '2026-01-01')", "UPDATE pages SET slug = '../../../../../fuera-slug' WHERE site_id = $sid AND slug = 'ruta-buena'"] as $sql) {
    q("DELETE FROM redirects WHERE site_id = ?", [$sid]);
    q($sql);
    $err = '';
    try { publish_build(new SiteService(site_by_id($sid))); } catch (UwError $e) { $err = $e->getMessage(); }
    ok('publish_build rechaza la ruta y lo dice', str_contains($err, 'no válida'), $err ?: 'no lanzó');
    q("DELETE FROM redirects WHERE site_id = ?", [$sid]);
}
$fuera = array_filter(explode("\n", (string) shell_exec('find ' . escapeshellarg(dirname($dir)) . ' ' . escapeshellarg(UW_ROOT) . " -name 'fuera-*' 2>/dev/null")));
ok('no hay ningún fichero fuera de la carpeta', !$fuera, implode(',', $fuera));
q("DELETE FROM pages WHERE site_id = ? AND slug LIKE '%..%'", [$sid]);
[$bd] = publish_build(new SiteService(site_by_id($sid)));
ok('una web sana se sigue generando', is_file("$bd/index.html") && is_file("$bd/_redirects") === false);

echo $fails ? "\n$fails fallo(s)\n" : "\nTodo bien\n";
exit($fails ? 1 : 0);
