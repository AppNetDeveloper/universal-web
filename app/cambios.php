<?php
declare(strict_types=1);
// Universal Web · Copyright (c) 2026 BionicAdri · Licencia BionicAdri 2.0 (ver LICENSE)

/**
 * Qué pasa con la web al cambiar su código, plantilla o páginas por MCP: qué versión queda guardada, cómo volver y qué
 * pintaba lo que se ha quitado.
 *
 * Visto en osteofutura.com (dic-2026): una IA retiró el JavaScript que maquetaba la página. La respuesta era solo
 * «guardado», los textos seguían ahí y nadie vio que la web se había quedado sin diseño hasta días después.
 * Son avisos, no frenos: el cambio se hace igual.
 */

/** Lo que, en el JavaScript de una web, escribe contenido o estilos en la página. */
const PAINT_SIGNS = ['innerHTML' => '/\b(?:inner|outer)HTML\b/', 'insertAdjacentHTML' => '/\binsertAdjacent(?:HTML|Element)\b/', 'document.write' => '/\bdocument\.write/',
    'createElement' => '/\bcreateElement(?:NS)?\b/', 'appendChild / append' => '/\.(?:appendChild|append|prepend|replaceChildren|replaceWith|insertBefore)\(/',
    'classList / className' => '/\b(?:classList|className)\b/', 'estilos (style, cssText, insertRule)' => '/\.style\b|\bcssText\b|\binsertRule\b|<style/i',
    'contenido comprimido (atob, DecompressionStream)' => '/\batob\(|\bDecompressionStream\b/', 'plantillas con HTML' => '/<(?:section|div|article|main|h[1-6])\b/i'];

/** Señales que había en $old y ya no están en $new: ['innerHTML', …]. Un retoque que las conserva no cuenta. */
function js_paint_lost(string $old, string $new): array
{
    return array_keys(array_filter(PAINT_SIGNS, fn($re) => preg_match($re, $old) === 1 && preg_match($re, $new) !== 1));
}

/** Clases con reglas propias en un CSS. */
function css_classes(string $css): array
{
    $css = (string) preg_replace(['#/\*.*?\*/#s', '#url\([^)]*\)#i', '#"[^"]*"|\'[^\']*\'#'], '', $css);
    preg_match_all('/[^{};]*(?=\{)/', $css, $sel);
    preg_match_all('/\.(-?[a-zA-Z_][\w-]*)/', implode(' ', $sel[0]), $m);
    return array_values(array_unique($m[1]));
}

/** Clases que usan las páginas publicadas (portada y hasta $max en total), más las que nombra el JavaScript de la web. */
function site_classes_in_use(SiteService $svc, int $max = 6): array
{
    $paths = array_slice(array_values(array_unique(['/', ...array_column($svc->pages(true), 'public_path')])), 0, $max);
    $in = [];
    foreach ($paths as $p) {
        try { $html = (string) site_check_render($svc, $p)['body']; } catch (Throwable) { continue; }
        preg_match_all('/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $m);
        foreach (preg_split('/\s+/', implode(' ', [...$m[1], ...$m[2]]), -1, PREG_SPLIT_NO_EMPTY) as $c) $in[$c] = true;
    }
    return $in;
}

/**
 * Avisos de un cambio de código o plantilla YA aplicado: lo quitado que daba aspecto a la web.
 * $css = [campo => [antes, ahora]] · $js = [antes, ahora] · $head = [antes, ahora]
 */
function paint_warnings(SiteService $svc, array $css, array $js = ['', ''], array $head = ['', '']): array
{
    $look = ' Los textos pueden seguir ahí y la web verse sin diseño: ábrela en un navegador (móvil y escritorio) y compárala con cómo estaba antes de darla por buena.';
    $w = [];
    if ($js[0] !== $js[1] && ($lost = js_paint_lost($js[0], $js[1])))
        $w[] = 'El js quitado escribía contenido o estilos en la página: ' . implode(', ', $lost) . '.' . $look;
    $used = null;
    foreach ($css as $f => [$old, $new]) {
        if ($old === $new) continue;
        $gone = array_diff(css_classes($old), css_classes($new));
        if (!$gone) continue;
        $used ??= site_classes_in_use($svc);
        $jsNow = site_code($svc->id())['js'];
        $hit = array_values(array_filter($gone, fn($c) => isset($used[$c]) || preg_match('/(?<![\w-])' . preg_quote($c, '/') . '(?![\w-])/', $jsNow)));
        if ($hit) $w[] = "El $f ya no tiene reglas para " . count($hit) . ' clase(s) que la web usa: ' . implode(', ', array_map(fn($c) => ".$c", array_slice($hit, 0, 12))) . (count($hit) > 12 ? '…' : '') . '.' . $look;
    }
    $n = fn(string $h) => preg_match_all('#<style\b|<link\b[^>]*\bstylesheet\b|<script\b#i', $h);
    if ($n($head[1]) < $n($head[0])) $w[] = 'Del head_html se ha quitado alguna hoja de estilos, fuente o script.' . $look;
    return $w;
}

/** Lo que ha cambiado hoy en total: diez recortes pequeños quitan lo mismo que uno grande y ninguno salta el freno. */
function code_day_shrink(int $siteId, array $now): array
{
    $h = row("SELECT * FROM site_code_history WHERE site_id = ? AND substr(created_at, 1, 10) = ? ORDER BY id LIMIT 1", [$siteId, substr(now(), 0, 10)]);
    if (!$h || (int) $h['version'] >= (int) $now['version'] - 1) return []; // un solo cambio hoy: ya lo cuentan los avisos de arriba
    $w = [];
    foreach (['css', 'js', 'head_html'] as $f) {
        $a = strlen((string) $h[$f]); $b = strlen((string) $now[$f]);
        if ($a < 2000 || $b >= $a * 0.6) continue;
        $lost = $f === 'js' ? js_paint_lost((string) $h[$f], (string) $now[$f]) : [];
        $w[] = "Hoy, en " . ((int) $now['version'] - (int) $h['version']) . " cambios, «{$f}» ha pasado de $a a $b bytes" . ($lost ? ' y ya no lleva ' . implode(', ', $lost) : '')
            . ". Cómo estaba al empezar el día: versión {$h['version']} (code_restore con id={$h['id']}).";
    }
    return $w;
}

/** Última versión guardada de código ('code') o plantilla ('template') y la llamada que la devuelve. Null si el cambio no guardó ninguna. */
function previous_saved(int $siteId, string $what, int $versionBefore, int $versionNow): ?array
{
    if ($versionNow === $versionBefore) return null;
    $h = row("SELECT id, version FROM site_{$what}_history WHERE site_id = ? ORDER BY id DESC LIMIT 1", [$siteId]);
    return $h ? ['version' => (int) $h['version'], 'id' => (int) $h['id'], 'undo' => "{$what}_restore con id={$h['id']} deja la web como estaba antes de este cambio"] : null;
}

/** Respuesta de code_update y code_restore: sin repetir el código (puede pesar 400 KB y taparía los avisos). */
function code_change_result(SiteService $svc, array $before, array $now): array
{
    $warnings = [...paint_warnings($svc, ['css' => [$before['css'], $now['css']]], [$before['js'], $now['js']], [$before['head_html'], $now['head_html']]),
        ...code_day_shrink($svc->id(), $now)];
    $r = ['warnings' => $warnings, 'previous_saved' => previous_saved($svc->id(), 'code', (int) $before['version'], (int) $now['version']),
        'code' => ['version' => (int) $now['version'], 'updated_at' => $now['updated_at'], 'favicon' => $now['favicon']]];
    foreach (['css', 'js', 'head_html'] as $f) $r['code'][$f . '_bytes'] = strlen((string) $now[$f]);
    if ($r['previous_saved'] === null) $r['note'] = 'Sin cambios: lo enviado es igual a lo que ya había.';
    return $r;
}

/** Id de la última versión guardada de cualquier página de la web (para saber cuál ha dejado un cambio). */
function page_version_mark(SiteService $svc): int
{
    return (int) val("SELECT COALESCE(MAX(id), 0) FROM content_versions WHERE site_id = ? AND kind = 'page'", [$svc->id()]);
}

function page_previous_saved(SiteService $svc, int $mark, string $slug): array
{
    $h = row("SELECT id, slug, lang FROM content_versions WHERE site_id = ? AND kind = 'page' AND id > ? ORDER BY id LIMIT 1", [$svc->id(), $mark]);
    if (!$h || $h['slug'] !== $slug) return []; // página nueva, sin cambios o renombrada (la dirección vieja ya no es esta)
    return ['previous_saved' => ['id' => (int) $h['id'], 'undo' => "page_restore con slug=\"{$slug}\" y version_id={$h['id']} la deja como estaba antes de este cambio"]];
}

/** HTML escrito en un campo que se muestra como texto: el visitante ve las etiquetas. Devuelve los sitios donde pasa. */
function blocks_literal_html(array $blocks): array
{
    $types = block_types();
    $re = '#</?(?:div|section|article|header|footer|main|nav|span|p|h[1-6]|ul|ol|li|table|t[rdh]|img|a|br|strong|b|em|i|style|script|button|iframe|svg|figure|form|input)(?:\s[^<>]*)?/?>#i';
    $out = [];
    $scan = function (array $fields, array $data, string $where) use (&$scan, &$out, $re) {
        foreach ($fields as $f) {
            $v = $data[$f['name']] ?? null;
            if ($f['type'] === 'list' && is_array($v)) { foreach (array_values(array_filter($v, 'is_array')) as $j => $it) $scan($f['fields'], $it, "$where {$f['name']}[$j]"); continue; }
            if (!is_string($v) || !in_array($f['type'], ['text', 'textarea', 'markdown'], true)) continue;
            if (preg_match($re, (string) preg_replace('/```.*?(?:```|$)|`[^`\n]*`/s', '', $v), $m)) $out[] = "$where, campo {$f['name']}: " . mb_substr($m[0], 0, 60);
        }
    };
    foreach (array_values($blocks) as $i => $b) if (isset($types[$b['type'] ?? ''])) $scan($types[$b['type']]['fields'], (array) ($b['data'] ?? []), "Bloque #$i ({$b['type']})");
    return $out;
}
