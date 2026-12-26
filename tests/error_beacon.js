// node tests/error_beacon.js app/sitecheck.php → ejecuta el script real que avisa de errores en la web pública (22-dic).
const fs = require('fs');
const php = fs.readFileSync(process.argv[2], 'utf8');
const desde = php.indexOf('<script data-uw-errors>');
const js = php.slice(php.indexOf('>', desde) + 1, php.indexOf('</script>', desde));
function avisa(target) {
  const enviados = [], oyentes = {};
  const window = { addEventListener: (n, f) => { oyentes[n] = f; } };
  const navigator = { sendBeacon: (u, d) => { enviados.push(JSON.parse(d)); return true; } };
  new Function('window', 'navigator', 'location', js)(window, navigator, { pathname: '/fotos' });
  oyentes.error({ target });
  return enviados[0] || {};
}
const grande = 'https://w.test/media/1/a.webp', pequena = 'https://w.test/media/1/a-960w.webp';
const casos = [
  ['foto con srcset: la que falló es la pequeña', avisa({ tagName: 'IMG', src: grande, currentSrc: pequena }).source, pequena],
  ['y el detalle conserva la original', avisa({ tagName: 'IMG', src: grande, currentSrc: pequena }).detail, 'src: ' + grande],
  ['foto solo con srcset (sin src): es un archivo, no un error de JavaScript', avisa({ tagName: 'IMG', src: '', currentSrc: pequena }).kind, 'resource'],
  ['  y apunta la que falló, sin detalle', JSON.stringify([avisa({ tagName: 'IMG', src: '', currentSrc: pequena }).source, avisa({ tagName: 'IMG', src: '', currentSrc: pequena }).detail]), JSON.stringify([pequena, ''])],
  ['foto sin srcset', avisa({ tagName: 'IMG', src: grande, currentSrc: grande }).source, grande],
  ['sin detalle si son la misma', avisa({ tagName: 'IMG', src: grande, currentSrc: grande }).detail, ''],
  ['script (no tiene currentSrc)', avisa({ tagName: 'SCRIPT', src: 'https://w.test/x.js' }).source, 'https://w.test/x.js'],
  ['hoja de estilos', avisa({ tagName: 'LINK', href: 'https://w.test/x.css' }).source, 'https://w.test/x.css'],
  ['vídeo sin fuente elegida', avisa({ tagName: 'VIDEO', src: 'https://w.test/v.mp4', currentSrc: '' }).source, 'https://w.test/v.mp4'],
];
let mal = 0;
for (const [n, got, want] of casos) { const ok = got === want; if (!ok) mal++; console.log((ok ? 'ok  ' : 'FAIL') + ' ' + n + (ok ? '' : ' → ' + got)); }
process.exit(mal ? 1 : 0);
