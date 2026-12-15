<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)
//
// Gateway SIMULADO para tests/release_gateway.php (router de `php -S`): imita POST /boveda/firmar del gateway de Adri
// para el tipo uw_version. ARMA el JSON firmado por su cuenta a partir de `datos` (claves exactas, `format` y `name`
// puestos por él), como gateway/boveda_firma.py::armar; una repetición de la misma versión devuelve lo firmado la
// primera vez (con su released_at). Una versión NUEVA pide el toque de la llave (Tarea 17 del gateway): contesta 202
// {id, url, caduca} las dos primeras veces y después, según FAKE_GW_DIR/desenlace: aprobada (firma lo que se guardó en la
// PRIMERA llamada), rechazada, caducada, nunca, otra (otro id) o corte (un 503 entre medias y luego firma). Estado en la carpeta FAKE_GW_DIR: clave de prueba, token, modo, firmas y peticiones.

$dir = (string) getenv('FAKE_GW_DIR');
$reply = function (int $code, array $body, array $headers = []): never {
    http_response_code($code);
    header('Content-Type: application/json');
    foreach ($headers as $h) header($h);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};
$raw = (string) file_get_contents('php://input');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
file_put_contents("$dir/requests.log", json_encode(['uri' => $_SERVER['REQUEST_URI'], 'method' => $_SERVER['REQUEST_METHOD'], 'auth' => $auth, 'body' => $raw]) . "\n", FILE_APPEND);
$mode = is_file("$dir/mode") ? trim((string) file_get_contents("$dir/mode")) : 'ok';
$token = trim((string) file_get_contents("$dir/token"));

if ($_SERVER['REQUEST_URI'] !== '/boveda/firmar' || $_SERVER['REQUEST_METHOD'] !== 'POST') $reply(404, ['error' => 'no']);
if ($mode === '401' || !hash_equals("Bearer $token", $auth)) $reply(401, ['error' => 'no_autorizado', 'frase' => 'Token no válido.']);
if ($mode === '403') $reply(403, ['error' => 'ventana_cerrada', 'frase' => 'La bóveda está cerrada para firmar con Universal Web: no hay ninguna ventana abierta con su clave de firma. Pide abrirla desde el panel. No se ha firmado nada.']);
if (str_starts_with($mode, '403:')) $reply(403, ['error' => substr($mode, 4), 'frase' => 'Rechazo de la bóveda (' . substr($mode, 4) . '). No se ha firmado nada.']);
if ($mode === '500' || $mode === '429') $reply((int) $mode, ['error' => 'x', 'frase' => "Rechazo con eco del token $token."]);
if ($mode === 'c1') $reply(403, ['error' => 'x', 'frase' => "Antes\u{9b}2Jdespués"]);
if ($mode === '302') $reply(302, [], ['Location: https://otro.example/boveda/firmar']);
if ($mode === 'basura') { http_response_code(200); echo '<html>no</html>'; exit; }

$req = json_decode($raw, true);
$d = $req['datos'] ?? null;
$keys = ['version', 'file', 'sha256', 'size', 'min_php', 'schema', 'changelog', 'released_at'];
if (($req['tipo'] ?? '') !== 'uw_version' || !is_array($d) || array_diff($keys, array_keys($d)) || array_diff(array_keys($d), $keys)
    || !is_int($d['size']) || !is_int($d['schema']) || !preg_match('/^[0-9a-f]{64}$/', (string) $d['sha256'])
    || $d['file'] !== "universal-web-{$d['version']}.zip"
    || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', (string) $d['released_at'])) {
    $reply(400, ['error' => 'entrada_mala', 'frase' => 'Petición de firma no válida. No se ha firmado nada.']);
}
$msg = json_encode(['format' => 1, 'name' => 'universal-web', 'version' => $d['version'], 'file' => $d['file'], 'sha256' => $d['sha256'],
    'size' => $d['size'], 'min_php' => $d['min_php'], 'schema' => $d['schema'], 'changelog' => $d['changelog'], 'released_at' => $d['released_at']],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$store = "$dir/signed-{$d['version']}.json";
$sk = base64_decode(trim((string) file_get_contents("$dir/sk")), true);
if (is_file($store)) {
    $prev = json_decode((string) file_get_contents($store), true);
    if ($prev['sha256'] !== $d['sha256']) $reply(409, ['error' => 'version_ya_firmada', 'frase' => 'Ya se firmó con otro contenido.']);
    $reply(200, ['mensaje_b64' => $prev['m'], 'firma_b64' => $prev['s']]);
}
$ped = "$dir/pedida-{$d['version']}.json";
$p = is_file($ped) ? json_decode((string) file_get_contents($ped), true) : ['sha256' => $d['sha256'], 'm' => base64_encode($msg), 'n' => 0];
$p['n']++;
file_put_contents($ped, json_encode($p));
$end = is_file("$dir/desenlace") ? trim((string) file_get_contents("$dir/desenlace")) : 'aprobada';
$id = str_repeat('A', 43);
$wait = ['id' => $id, 'url' => "https://gw.test/llaves/s/$id", 'caduca' => '2026-12-15T12:05:00+00:00'];
if ($end === 'mala_url') $reply(202, ['url' => "https://gw.test/\x1b[2J"] + $wait);
if ($end === 'corte' && $p['n'] === 2) $reply(503, ['error' => 'no_disponible', 'frase' => 'x']);
if ($p['n'] <= 2 || $end === 'nunca') $reply(202, $wait);
if ($end === 'rechazada') $reply(409, ['error' => 'firma_rechazada', 'frase' => 'La firma de esta versión no se autorizó. No se ha firmado nada.']);
if ($end === 'caducada') $reply(410, ['error' => 'firma_caducada', 'frase' => 'Nadie aprobó la firma a tiempo. No se ha firmado nada.']);
if ($end === 'otra') $reply(202, ['id' => str_repeat('B', 43), 'url' => 'https://gw.test/llaves/s/' . str_repeat('B', 43)] + $wait);
$msg = base64_decode($p['m']);
if ($mode === 'otro_mensaje') $msg = str_replace($d['sha256'], str_repeat('0', 64), $msg);
if ($mode === 'otras_notas') $msg = json_encode(array_replace(json_decode($msg, true), ['changelog' => $d['changelog'] . ' [pulsa](https://malo.example)']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($mode === 'firma_mala') $sk = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
$sig = sodium_crypto_sign_detached($msg, $sk);
file_put_contents($store, json_encode(['sha256' => $d['sha256'], 'm' => base64_encode($msg), 's' => base64_encode($sig)]));
$reply(200, ['mensaje_b64' => base64_encode($msg), 'firma_b64' => base64_encode($sig)]);
