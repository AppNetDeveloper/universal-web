<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// Barra de crédito de una plantilla a medida (0.5.3, osteofutura.com, 5-dic):
//   php tests/credit_bar.php        → código de salida 0 si todo pasa
// Si la plantilla no pone {{{credit}}}, Universal Web añade <footer class="uw-credit-bar"> al final. Iba sin estilo:
// con el body a margin:0 el texto quedaba pegado al borde de la pantalla (medido en móvil). Ahora lleva su respiro
// propio, con especificidad cero (la plantilla lo cambia si quiere), y no se añade si la plantilla ya lo pone.

$dir = sys_get_temp_dir() . '/uw-credit-' . getmypid();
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
function home(SiteService $svc): string
{
    $saved = [$_SERVER, $_GET, $_COOKIE];
    $_SERVER = ['REQUEST_URI' => '/', 'HTTP_HOST' => 'prueba.test', 'REQUEST_METHOD' => 'GET'] + $_SERVER;
    $_GET = []; $_COOKIE = [];
    Out::$capture = true;
    Out::reset();
    ob_start();
    try {
        front_handle(new SiteService(site_by_id($svc->id())), '/', 'GET');
        return (string) ob_get_clean();
    } finally {
        Out::$capture = false;
        [$_SERVER, $_GET, $_COOKIE] = $saved;
    }
}

Actor::set('system', null, 'test');
$site = site_create('Web Prueba', 'web-prueba', ['prueba.test']);
$svc = new SiteService($site);

$sin = '<html lang="{{lang}}"><head>{{{head}}}<style>body{margin:0}</style></head><body>{{{content}}}</body></html>';
tpl_save($svc->id(), ['layout' => $sin, 'enabled' => true, 'base_assets' => false]);
$html = home($svc);
ok('sin {{{credit}}}: se añade la barra', str_contains($html, 'class="uw-credit-bar"'), $html);
ok('la barra lleva su propio respiro (padding)', (bool) preg_match('#<style>[^<]*:where\(\.uw-credit-bar\)\{[^}]*padding#', $html), $html);
ok('el estilo no le gana a la plantilla (:where, especificidad 0)', !preg_match('#class="uw-credit-bar"[^>]*style=#', $html), $html);
ok('el crédito sigue diciendo bionicadri.com', str_contains($html, 'bionicadri.com'), $html);

$con = '<html lang="{{lang}}"><head>{{{head}}}</head><body>{{{content}}}<footer>{{{credit}}}</footer></body></html>';
tpl_save($svc->id(), ['layout' => $con, 'enabled' => true, 'base_assets' => false]);
$html = home($svc);
ok('con {{{credit}}}: no se añade otra barra', !str_contains($html, '<footer class="uw-credit-bar">'), $html);
ok('con {{{credit}}}: el crédito sale una vez', substr_count($html, 'class="uw-credit"') === 1, $html);

// osteofutura.com (0.5.3 en vivo, 5-dic): su plantilla pone {{{credit}}} suelto en el <body>, sin envoltorio: 0 px del borde.
$suelto = '<html lang="{{lang}}"><head>{{{head}}}<style>body{margin:0}</style></head><body>{{{content}}}{{{credit}}}</body></html>';
tpl_save($svc->id(), ['layout' => $suelto, 'enabled' => true, 'base_assets' => false]);
$html = home($svc);
ok('crédito suelto en el body: lleva su respiro', (bool) preg_match('#<style>[^<]*:where\(body>\.uw-credit\)\{[^}]*padding#', $html), $html);
ok('crédito suelto: no se añade otra barra', !str_contains($html, '<footer class="uw-credit-bar">'), $html);

echo $fails ? "\n$fails fallos\n" : "\nTodo bien\n";
exit($fails ? 1 : 0);
