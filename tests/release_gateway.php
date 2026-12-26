<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// bin/release con UW_FIRMAR_POR_GATEWAY=1: la bóveda del gateway firma (la clave privada no está en esta máquina).
//   php tests/release_gateway.php        → código de salida 0 si todo pasa (sin base de datos; necesita libsodium, zip y curl)
// Un gateway simulado (tests/release_gateway_fake.php con `php -S`) firma con un par DESECHABLE; la copia del código que
// se publica lleva esa pública en UPDATE_PUBLIC_KEY y el paquete se comprueba con el verificador real
// (update_verify_envelope de app/update.php). Cubre: firma correcta, repetición con otra hora, ventana cerrada, firma
// mala, mensaje cambiado, redirección, token con permisos abiertos, token que nunca aparece, sin la opción = como antes.

$repo = dirname(__DIR__);
$T = sys_get_temp_dir() . '/uw-relgw-' . getmypid();
@mkdir($T, 0700, true);
$php = escapeshellarg(PHP_BINARY);
$server = null;
register_shutdown_function(function () use (&$server, $T) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    exec('rm -rf ' . escapeshellarg($T));
});

$fails = 0;
function ok(string $name, bool $cond, string $info = ''): void
{
    global $fails;
    if (!$cond) $fails++;
    printf("%s %-62s %s\n", $cond ? 'ok  ' : 'FAIL', $name, $cond ? '' : $info);
}
/** Ejecuta una orden; devuelve [código, stdout, stderr]. */
function run(string $cmd, array $env = []): array
{
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $rc = proc_close($p);
    clearstatcache();
    return [$rc, (string) $out, (string) $err];
}

foreach (['sodium_crypto_sign_keypair', 'curl_init'] as $f) if (!function_exists($f)) { echo "Falta $f: no se puede probar\n"; exit(1); }

// Par desechable del «gateway» y copia del código con esa pública en UPDATE_PUBLIC_KEY
$kp = sodium_crypto_sign_keypair();
$testPub = base64_encode(sodium_crypto_sign_publickey($kp));
$gwDir = "$T/gw";
@mkdir($gwDir, 0700, true);
file_put_contents("$gwDir/sk", base64_encode(sodium_crypto_sign_secretkey($kp)));
$token = 'Tok_' . substr(strtr(base64_encode(random_bytes(40)), '+/', '-_'), 0, 39);
file_put_contents("$gwDir/token", $token);
$tokFile = "$T/boveda.token";
file_put_contents($tokFile, "$token\n");
chmod($tokFile, 0600);

$src = "$T/src";
exec('mkdir -p ' . escapeshellarg($src) . ' && git -C ' . escapeshellarg($repo) . ' ls-files --cached --others --exclude-standard -z | (cd ' . escapeshellarg($repo) . ' && xargs -0 cp -a --parents -t ' . escapeshellarg($src) . ')');
$upd = (string) file_get_contents("$src/app/update.php");
file_put_contents("$src/app/update.php", (string) preg_replace("/const UPDATE_PUBLIC_KEY = '[^']+';/", "const UPDATE_PUBLIC_KEY = '$testPub';", $upd));
$version = trim((string) preg_replace("/.*const UW_VERSION = '([^']+)'.*/s", '$1', (string) file_get_contents("$src/app/core.php")));

// Gateway simulado en un puerto libre de loopback
$port = 0;
for ($i = 0; $i < 20 && !$port; $i++) {
    $try = random_int(20000, 60000);
    $s = @stream_socket_server("tcp://127.0.0.1:$try");
    if ($s) { fclose($s); $port = $try; }
}
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/release_gateway_fake.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['FAKE_GW_DIR' => $gwDir] + getenv());
for ($i = 0; $i < 50; $i++) { $c = @fsockopen('127.0.0.1', $port); if ($c) { fclose($c); break; } usleep(100000); }

$gwEnv = ['UW_FIRMAR_POR_GATEWAY' => '1', 'GW_BOVEDA_URL' => "http://127.0.0.1:$port", 'GW_BOVEDA_TOKEN_FILE' => $tokFile,
    'UW_FIRMA_INTERVALO_MS' => '50', 'UW_FIRMA_ESPERA_S' => '2'];
$reset = function (string $mode = 'ok', string $end = 'aprobada') use ($gwDir) {
    foreach (glob("$gwDir/{signed-*,pedida-*,requests.log,mode}", GLOB_BRACE) as $f) unlink($f);
    file_put_contents("$gwDir/desenlace", $end);
    file_put_contents("$gwDir/mode", $mode);
};
$requests = fn() => is_file("$gwDir/requests.log") ? array_map(fn($l) => json_decode($l, true), file("$gwDir/requests.log", FILE_IGNORE_NEW_LINES)) : [];
$release = function (string $out, array $env = [], string $extra = '') use ($php, $src): array {
    // Sin el gateway y sin --key, bin/release abriría la clave de publicación de verdad: aquí no se deja llegar a eso
    if (($env['UW_FIRMAR_POR_GATEWAY'] ?? '') !== '1' && !str_starts_with($extra, '--key=')) throw new LogicException('prueba sin gateway y sin --key');
    return run("$php " . escapeshellarg("$src/bin/release") . ' --src=' . escapeshellarg($src) . ' --out=' . escapeshellarg($out) . " $extra", $env);
};
/** Lo comprueba el verificador real del panel (app/update.php de la copia), en otro proceso. */
$verify = function (string $dist) use ($php, $src, $version): array {
    $code = 'require ' . var_export("$src/app/core.php", true) . '; require ' . var_export("$src/app/update.php", true) . ';'
        . '$m = update_verify_envelope((string) file_get_contents(' . var_export("$dist/universal-web-$version.update.json", true) . '));'
        . 'echo json_encode($m);';
    [$rc, $o, $e] = run("$php -r " . escapeshellarg($code));
    return [$rc, json_decode($o, true), $e];
};
$noToken = function (string $dist, string ...$texts) use ($token): bool {
    foreach ($texts as $t) if (str_contains($t, $token)) return false;
    foreach (glob("$dist/*") ?: [] as $f) if (str_contains((string) file_get_contents($f), $token)) return false;
    return true;
};
$empty = fn(string $dist) => !is_dir($dist) || (glob("$dist/{,.}*[!.]*", GLOB_BRACE) ?: []) === [];

// ---------------------------------------------------------------- firma correcta
$reset();
$d1 = "$T/d1";
[$rc, $o, $e] = $release($d1, $gwEnv);
ok('con UW_FIRMAR_POR_GATEWAY firma el gateway', $rc === 0 && is_file("$d1/universal-web-$version.update.json"), $o . $e);
[$vrc, $m, $ve] = $verify($d1);
ok('el verificador real (update_verify_envelope) acepta el sobre', $vrc === 0 && ($m['version'] ?? '') === $version, $ve);
ok('el sha256 y el tamaño firmados son los del zip', ($m['sha256'] ?? '') === hash_file('sha256', "$d1/universal-web-$version.zip") && ($m['size'] ?? 0) === filesize("$d1/universal-web-$version.zip"));
ok('format y name los pone el gateway y llegan', ($m['format'] ?? 0) === 1 && ($m['name'] ?? '') === 'universal-web');
$env1 = json_decode((string) file_get_contents("$d1/universal-web-$version.update.json"), true);
ok('public_key del sobre = la de UPDATE_PUBLIC_KEY', ($env1['public_key'] ?? '') === $testPub);
ok('instaladores de un archivo: universal-web.zip y .sha256', is_file("$d1/universal-web.zip") && is_file("$d1/universal-web.zip.sha256") && is_file("$d1/universal-web-$version.zip.sha256"));
$reqs = $requests();
$datos = json_decode((string) ($reqs[0]['body'] ?? ''), true)['datos'] ?? [];
ok('espera el toque repitiendo la MISMA petición', count($reqs) === 3 && count(array_unique(array_column($reqs, 'body'))) === 1);
ok('enseña el enlace una vez, la versión y la huella', substr_count($e, 'https://gw.test/llaves/s/') === 1 && str_contains($e, $version) && str_contains($e, substr((string) ($datos['sha256'] ?? '?'), 0, 12)), $e);
ok('enseña lo mismo que la página: PHP, tamaño, esquema y huella de las notas', str_contains($e, "PHP mínimo: {$datos['min_php']}\n")
    && str_contains($e, "Tamaño: {$datos['size']} bytes\n") && str_contains($e, "Esquema de datos: {$datos['schema']}\n")
    && str_contains($e, "Huella del fichero: " . substr($datos['sha256'], 0, 12) . " (sha256 entero: {$datos['sha256']})\n")
    && str_contains($e, 'Notas: huella ' . substr(hash('sha256', $datos['changelog']), 0, 12) . ', ' . mb_strlen($datos['changelog']) . ' caracteres'), $e);
ok('tipo uw_version y sin format/name', !isset($datos['format']) && !isset($datos['name']) && ($datos['file'] ?? '') === "universal-web-$version.zip");
ok('Authorization: Bearer <token> (y solo en la cabecera)', ($reqs[0]['auth'] ?? '') === "Bearer $token" && !str_contains((string) ($reqs[0]['body'] ?? ''), $token));
ok('el token no sale en la salida ni en dist/', $noToken($d1, $o, $e));
ok('no quedan temporales en dist/', glob("$d1/.*part*") === [] && glob("$d1/*.part") === []);
file_put_contents("$T/peticion-uw.json", (string) ($reqs[0]['body'] ?? ''));

// ---------------------------------------------------------------- repetición: misma versión, otra hora → la firma original
sleep(1);
$d2 = "$T/d2";
[$rc, $o, $e] = $release($d2, $gwEnv);
$env2 = json_decode((string) @file_get_contents("$d2/universal-web-$version.update.json"), true);
$p1 = json_decode((string) base64_decode($env1['payload']), true);
$p2 = json_decode((string) base64_decode((string) ($env2['payload'] ?? '')), true);
$asked = json_decode((string) ($requests()[3]['body'] ?? ''), true)['datos']['released_at'] ?? '';
ok('repetición: se pidió con otra hora', $asked !== '' && $asked !== ($p1['released_at'] ?? ''));
ok('repetición: el sobre lleva la firma y la hora de la primera', $rc === 0 && ($env2['sig'] ?? '') === $env1['sig'] && ($p2['released_at'] ?? '') === $p1['released_at'], $o . $e);
ok('repetición: lo dice', str_contains($o, $p1['released_at']), $o);
ok('repetición: verifica con el verificador real', $verify($d2)[0] === 0);

// El mismo zip ya firmado, pero con otras notas (alguien lo pidió antes cambiándolas): no se publica y se dice qué pasa
$reset('otras_notas');
[$rc, $o, $e] = $release("$T/d3", $gwEnv);
ok('otras notas: dice que ya se firmó con otras notas y cuáles', $rc === 1 && str_contains($e, 'ya se firmó con otras notas')
    && str_contains($e, substr(hash('sha256', $p1['changelog'] . ' [pulsa](https://malo.example)'), 0, 12)) && !str_contains($e, 'malo.example'), $o . $e);
ok('otras notas: nada escrito', $empty("$T/d3"));

// ---------------------------------------------------------------- fallos: nada escrito
foreach (['403' => 'ventana', '401' => 'token', '500' => 'HTTP 500', '429' => 'HTTP 429', '302' => 'redirecci', 'basura' => 'forma',
          'firma_mala' => 'NO verifica', 'otro_mensaje' => 'distinto'] as $mode => $says) {
    $mode = (string) $mode;
    $reset($mode);
    $d = "$T/f-$mode";
    [$rc, $o, $e] = $release($d, $gwEnv);
    ok("$mode: sale con error y lo explica", $rc === 1 && str_contains($e, $says), trim($o . $e));
    ok("$mode: no escribe nada en dist/", $empty($d), implode(',', glob("$d/{,.}*", GLOB_BRACE) ?: []));
    ok("$mode: el token no aparece", $noToken($d, $o, $e));
    if ($mode === '302') ok('302: no sigue la redirección', count($requests()) === 1);
}

// El toque de la llave que no llega: nada escrito y un error que lo explica
foreach (['rechazada' => 'no se autoriz', 'caducada' => 'a tiempo', 'nunca' => 'Nadie ha tocado', 'otra' => 'ya no vale', 'mala_url' => 'forma'] as $end => $says) {
    $reset('ok', $end);
    $t0 = microtime(true);
    [$rc, $o, $e] = $release("$T/e-$end", $gwEnv);
    ok("toque $end: error claro y nada en dist/", $rc === 1 && str_contains($e, $says) && !str_contains($e, "\x1b") && $empty("$T/e-$end") && $noToken("$T/e-$end", $o, $e), $e);
    if ($end === 'nunca') ok('toque nunca: la espera tiene un máximo', microtime(true) - $t0 < 15);
}
// Parar con Ctrl+C mientras espera tampoco deja el zip a medias
if (function_exists('pcntl_async_signals') && trim((string) shell_exec('command -v timeout')) !== '') {
    $reset('ok', 'nunca');
    $p = proc_open(['timeout', '-s', 'INT', '1', PHP_BINARY, "$src/bin/release", "--src=$src", "--out=$T/e-int"],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['UW_FIRMA_ESPERA_S' => '20'] + $gwEnv + getenv());
    proc_close($p);
    clearstatcache();
    ok('Ctrl+C mientras espera: no queda nada en dist/', count($requests()) > 0 && $empty("$T/e-int"), implode(',', glob("$T/e-int/{,.}*", GLOB_BRACE) ?: []));
    // Ya firmado, las señales vuelven a ser las de siempre: aquí se para (TERM) mientras escribe la copia para los instaladores (una tubería que nadie lee)
    $reset();
    @mkdir("$T/e-sig", 0700);
    posix_mkfifo("$T/e-sig/universal-web.zip", 0600);
    [$rc, $o, $e] = run('timeout -k 3 -s TERM 3 ' . "$php " . escapeshellarg("$src/bin/release") . ' --src=' . escapeshellarg($src) . ' --out=' . escapeshellarg("$T/e-sig"), $gwEnv);
    ok('parar después de firmar: termina y no dice «antes de firmar»', is_file("$T/e-sig/universal-web-$version.zip") && $rc === 124 && !str_contains($e, 'parado antes'), "rc=$rc $e");
} else echo "--   Ctrl+C mientras espera: sin pcntl o sin «timeout», no se prueba\n";
$reset('ok', 'corte');
[$rc, $o, $e] = $release("$T/e-corte", $gwEnv);
ok('un 503 mientras espera no pierde la solicitud', $rc === 0 && $verify("$T/e-corte")[0] === 0, $o . $e);

// Firmada pero no se puede escribir algo de dist/ (una carpeta ocupa el sitio; a root no le paran los permisos)
foreach (["universal-web-$version.zip", "universal-web-$version.update.json", 'universal-web.zip', 'universal-web.zip.sha256', "universal-web-$version.zip.sha256"] as $n) {
    $reset();
    $d = "$T/w-$n";
    @mkdir("$d/$n", 0700, true);
    [$rc, $o, $e] = $release($d, $gwEnv);
    ok("no se puede escribir $n: error y no dice «firmada»", $rc === 1 && !str_contains($o, "Versión $version firmada") && str_contains($e, 'no se pudo escribir')
        && str_contains($e, 'la firma será la misma') && glob("$d/{,.}*.part", GLOB_BRACE) === [], "rc=$rc $o$e");
    rmdir("$d/$n");
    [$rc, $o, $e] = $release($d, $gwEnv);
    ok("  y al repetir la orden sale bien", $rc === 0 && $verify($d)[0] === 0, $o . $e);
}
$reset();
[$rc, $o, $e] = $release('/proc/uw-no-existe', $gwEnv);
ok('carpeta de salida imposible: ni se pide la firma', $rc === 1 && $requests() === [] && str_contains($e, 'no puedo crear el zip'), "rc=$rc $o$e");

// La frase del gateway no puede mandar órdenes a la terminal: U+009B (CSI de 8 bits) sale como un espacio
$reset('c1');
[$rc, $o, $e] = $release("$T/c1", $gwEnv);
ok('U+009B en la frase del gateway → espacio', $rc === 1 && str_contains($e, 'Antes 2Jdespués') && !str_contains($e, "\u{9b}"), bin2hex($e));

// Un 403 que no es falta de ventana (dos claves de UW, consumidor dado de baja…) no dice «pide una ventana»
foreach (['varios_secretos', 'consumidor_revocado', 'boveda_muerta'] as $code) {
    $reset("403:$code");
    [$rc, $o, $e] = $release("$T/c-$code", $gwEnv);
    ok("403 $code: no dice que falte la ventana y da su código y frase", $rc === 1 && !str_contains($e, 'abra una') && str_contains($e, $code) && str_contains($e, "Rechazo de la bóveda ($code)") && $empty("$T/c-$code"), $e);
}
$reset('403:no_elegido');
[$rc, $o, $e] = $release("$T/c-no_elegido", $gwEnv);
ok('403 no_elegido: sí es falta de ventana con la clave', $rc === 1 && str_contains($e, 'abra una'), $e);

// ---------------------------------------------------------------- token y opciones
$reset();
chmod($tokFile, 0644);
[$rc, $o, $e] = $release("$T/t1", $gwEnv);
ok('token legible por otros: no se envía', $rc === 1 && $requests() === [] && str_contains($e, '600') && $empty("$T/t1"), $e);
chmod($tokFile, 0600);
file_put_contents("$T/pem.token", "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEI\n-----END PRIVATE KEY-----\n");
chmod("$T/pem.token", 0600);
[$rc, $o, $e] = $release("$T/t2", ['GW_BOVEDA_TOKEN_FILE' => "$T/pem.token"] + $gwEnv);
ok('fichero que no es un token: no se envía ni se enseña', $rc === 1 && $requests() === [] && !str_contains($e, 'BEGIN'), $e);
[$rc, $o, $e] = $release("$T/t3", ['GW_BOVEDA_URL' => "http://gw.example"] + $gwEnv);
ok('http fuera de esta máquina: no se envía', $rc === 1 && $requests() === [] && str_contains($e, 'https'), $e);
foreach (['http://u:secreto@gw.example', 'ftp://u:secreto@gw.example'] as $url) {
    [$rc, $o, $e] = $release("$T/t3", ['GW_BOVEDA_URL' => $url] + $gwEnv);
    ok("la contraseña de la dirección no se imprime ($url)", $rc === 1 && $requests() === [] && !str_contains($o . $e, 'secreto') && str_contains($e, 'gw.example'), $e);
}
foreach (['--key=/nope.key', '--other-key', '--init-key'] as $flag) {
    [$rc, $o, $e] = $release("$T/t4", $gwEnv, $flag);
    ok("con el gateway, $flag es un error", $rc === 1 && $requests() === [] && str_contains($e, 'UW_FIRMAR_POR_GATEWAY'), $e);
}

// ---------------------------------------------------------------- sin la opción: como siempre (clave local)
$reset();
$keyFile = "$T/test.key";
file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey($kp)) . "\n");
chmod($keyFile, 0600);
[$rc, $o, $e] = $release("$T/local", ['UW_FIRMAR_POR_GATEWAY' => ''], '--key=' . escapeshellarg($keyFile));
ok('sin la opción firma la clave local y no llama al gateway', $rc === 0 && $requests() === [] && $verify("$T/local")[0] === 0, $o . $e);
mkdir("$T/local2/universal-web.zip", 0700, true);
[$rc, $o, $e] = $release("$T/local2", ['UW_FIRMAR_POR_GATEWAY' => ''], '--key=' . escapeshellarg($keyFile));
ok('clave local y no se puede escribir: error, sin prometer la misma firma', $rc === 1 && str_contains($e, 'no se pudo escribir') && !str_contains($e, 'será la misma'), "rc=$rc $o$e");

// ---------------------------------------------------------------- el paquete no depende de la máquina
$reset();
$shas = [];
foreach (['UTC', 'Europe/Madrid', 'Pacific/Auckland'] as $i => $tz) {
    [$rc, $o, $e] = $release("$T/tz$i", $gwEnv + ['TZ' => $tz]);
    $shas[] = (string) @hash_file('sha256', "$T/tz$i/universal-web-$version.zip");
}
ok('mismo código, otra zona horaria: la misma huella', count(array_unique($shas)) === 1 && strlen($shas[0]) === 64, implode(' ', $shas));
ok('el token por defecto es el de la bóveda de esta casa', str_contains((string) file_get_contents("$src/bin/release"), "?: '/root/.config/boveda/agente-adri.token'"));
echo $fails ? "\n$fails fallos\n" : "\nTodo bien\n";
exit($fails ? 1 : 0);
