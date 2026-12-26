<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// La «consola» de la web (errores de visitantes y de PHP):
//   php tests/site_errors.php        → código de salida 0 si todo pasa
// Visto en una web real: site_check sumaba todas las repeticiones de la vida de cada error como «de los últimos 7 días» y
// las juntaba en una sola cifra, que se leyó como errores de JavaScript cuando casi todo eran archivos.

$dir = sys_get_temp_dir() . '/uw-errors-' . getmypid();
@mkdir($dir, 0700, true);
putenv("UW_DATA=$dir");
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . '; migrate();'));
file_put_contents("$dir/config.php", "<?php return ['secret' => '" . bin2hex(random_bytes(16)) . "'];\n");
require dirname(__DIR__) . '/app/bootstrap.php';
register_shutdown_function(fn() => exec('rm -rf ' . escapeshellarg($dir)));
ob_start();

$fails = 0;
function ok(string $name, bool $cond, string $info = ''): void
{
    global $fails;
    if (!$cond) $fails++;
    printf("%s %-70s %s\n", $cond ? 'ok  ' : 'FAIL', $name, $cond ? '' : mb_substr($info, 0, 400));
}

$site = site_create('Web Errores', 'web-errores', ['errores.test']);
$svc = new SiteService($site);
Actor::set('system', null, 'test');
$svc->savePage(['slug' => 'inicio', 'title' => 'Inicio', 'status' => 'published', 'blocks' => [['type' => 'hero', 'data' => ['title' => 'Hola']]]]);
$aviso = function (SiteService $s): string {
    foreach (site_check($s)['issues'] as $i) if ($i['where'] === 'Visitantes') return $i['message'];
    return '';
};
$lista = fn(array $a = []): array => (mcp_tools()['errors_list']['handler'])($svc, $a);

ok('sin errores, site_check no avisa de visitantes', $aviso($svc) === '', $aviso($svc));
for ($i = 0; $i < 3; $i++) errors_record($site['id'], 'resource', 'img no carga', 'https://errores.test/media/1/a.webp', 'Página: /');
errors_record($site['id'], 'js', 'x is not defined', 'https://errores.test/site-assets/custom.js', 'Página: /');
for ($i = 0; $i < 2; $i++) errors_record($site['id'], 'php', 'Undefined array key "t"', '/', 'themes/propio/x.php:3');
ok('cuenta cada origen por separado', $aviso($svc) === 'En los últimos 7 días: 3 archivo(s) que no cargaron en visitantes, 1 de JavaScript en visitantes, 2 del servidor (PHP)', $aviso($svc));
ok('sin errores de la plataforma no hay nota para soporte', !isset($lista()['platform_note']));
ok('errors_list dice la versión de Universal Web', ($lista()['universal_web_version'] ?? '') === UW_VERSION);

// Repeticiones de hace un mes: siguen en la lista (total), pero no son de los últimos 7 días
$id = (int) val("SELECT id FROM site_errors WHERE source = 'resource'");
$antes = date('Y-m-d', time() - 30 * 86400);
q('UPDATE site_errors SET count = count + 500, first_at = ? WHERE id = ?', ["$antes 10:00:00", $id]);
try { q('INSERT INTO site_error_days (error_id, day, count) VALUES (?, ?, 500)', [$id, $antes]); } catch (Throwable $e) { ok('existe el recuento por día', false, $e->getMessage()); }
ok('lo de hace un mes no se suma a los 7 días', str_contains($aviso($svc), ': 3 archivo(s)'), $aviso($svc));
$seis = date('Y-m-d', time() - 6 * 86400); $siete = date('Y-m-d', time() - 7 * 86400);
q('UPDATE site_error_days SET day = ? WHERE error_id = ? AND day = ?', [$seis, $id, $antes]);
ok('el sexto día hacia atrás todavía cuenta', str_contains($aviso($svc), ': 503 archivo(s)'), $aviso($svc));
q('UPDATE site_error_days SET day = ? WHERE error_id = ? AND day = ?', [$siete, $id, $seis]);
ok('el séptimo ya no', str_contains($aviso($svc), ': 3 archivo(s)'), $aviso($svc));

// Fallo dentro de app/: es de la plataforma
errors_record($site['id'], 'php', 'Undefined array key "title"', '/md/inicio.md', 'app/geo.php:69');
$l = $lista();
ok('un fallo en app/ lleva nota: es de la plataforma, avisar a soporte', str_contains($l['platform_note'] ?? '', 'soporte') && str_contains($l['platform_note'] ?? '', 'app/'), json_enc($l['platform_note'] ?? null));
ok('la nota no sale si se piden solo los de JavaScript', !isset($lista(['source' => 'js'])['platform_note']));

errors_clear($site['id']);
ok('vaciar el registro vacía también los días', (int) val('SELECT COUNT(*) FROM site_error_days') === 0);

// Instalación que viene de la 0.5.9 (esquema 17, sin recuento por día)
db()->exec('DROP TABLE IF EXISTS site_error_days');
q("UPDATE meta SET value = '17' WHERE key = 'schema_version'");
$hoy = now(); $viejo = date('Y-m-d H:i:s', time() - 40 * 86400);
foreach ([['h1', 900, $viejo, $hoy], ['h2', 50, $viejo, $viejo]] as [$h, $n, $first, $last]) {
    q('INSERT INTO site_errors (site_id, hash, source, message, url, count, first_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$site['id'], $h, 'resource', 'img no carga', "/media/$h.webp", $n, $first, $last]);
}
ensure_schema();
ensure_schema();
ok('al actualizar, lo antiguo cuenta una vez (su última fecha), no su total', str_contains($aviso($svc), ': 1 archivo(s)'), $aviso($svc));
errors_record($site['id'], 'resource', 'img no carga', '/media/h3.webp');
ok('y lo nuevo se suma', str_contains($aviso($svc), ': 2 archivo(s)'), $aviso($svc));

ob_end_flush();
echo $fails ? "$fails FALLOS\n" : "Todo bien\n";
exit($fails ? 1 : 0);
