// Aperçu de l'interface (build de production) derrière le proxy de code-server ou en local.
//   node tools/preview/serve.mjs <dossier du build> [port=4310] [api=http://127.0.0.1:8040]
// - écoute sur 0.0.0.0 ;
// - pose la CSP de production (lue dans deploy/nginx.conf) et les en-têtes de sécurité ;
// - relaie /api vers Symfony ; accepte aussi les chemins préfixés par /proxy/<port> (test sans proxy).
import { createServer, request } from 'node:http';
import { readFile, stat } from 'node:fs/promises';
import { extname, join, resolve, sep } from 'node:path';

const root = resolve(process.argv[2] ?? 'frontend/dist/preview/browser');
const port = Number(process.argv[3] ?? 4310);
const api = new URL(process.argv[4] ?? 'http://127.0.0.1:8040');
const nginx = await readFile(new URL('../../deploy/nginx.conf', import.meta.url), 'utf8');
const csp = /Content-Security-Policy "([^"]+)"/.exec(nginx)?.[1];
if (!csp) throw new Error('CSP introuvable dans deploy/nginx.conf');

const prefix = `/proxy/${port}`;
const types = {
  '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json',
  '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.svg': 'image/svg+xml', '.png': 'image/png',
};
const security = {
  'Content-Security-Policy': csp,
  'X-Content-Type-Options': 'nosniff',
  'Referrer-Policy': 'strict-origin-when-cross-origin',
  'Cross-Origin-Opener-Policy': 'same-origin',
  'X-Frame-Options': 'DENY',
};

createServer(async (req, res) => {
  res.on('finish', () => console.log(`${new Date().toISOString()} ${req.method} ${req.url} → ${res.statusCode}`));
  let path = req.url ?? '/';
  if (path === prefix || path.startsWith(prefix + '/')) path = path.slice(prefix.length) || '/';

  if (path.startsWith('/api/')) {
    const upstream = request(
      { host: api.hostname, port: api.port, path, method: req.method, headers: { ...req.headers, host: req.headers.host } },
      (r) => { res.writeHead(r.statusCode ?? 502, r.headers); r.pipe(res); },
    );
    upstream.on('error', () => { res.writeHead(502).end('API injoignable'); });
    req.pipe(upstream);
    return;
  }

  let file = resolve(join(root, decodeURIComponent(path.split('?')[0])));
  if (file !== root && !file.startsWith(root + sep)) { res.writeHead(403).end(); return; }
  try {
    if (!(await stat(file)).isFile()) throw new Error();
  } catch {
    file = join(root, 'index.html'); // routes Angular
  }
  const hashed = /\.[A-Za-z0-9_-]{8,}\.(js|css)$|chunk-|media\//.test(file);
  let body;
  try {
    body = await readFile(file);
  } catch {
    // Build en cours (dossier vidé puis réécrit) : on ne tombe pas, on demande de réessayer.
    res.writeHead(503, { ...security, 'Content-Type': 'text/plain; charset=utf-8', 'Retry-After': '5' }).end('Build en cours, réessayez dans quelques secondes.');
    return;
  }
  res.writeHead(200, {
    ...security,
    'Content-Type': types[extname(file)] ?? 'application/octet-stream',
    'Cache-Control': hashed ? 'public, max-age=31536000, immutable' : 'no-cache',
  });
  res.end(body);
}).listen(port, '0.0.0.0', () => console.log(`Aperçu sur http://0.0.0.0:${port}/ (API : ${api.origin})`));
