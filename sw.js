// Guarda vídeos e músicas da TV no próprio aparelho (baixa uma vez só).
// Para desfazer: restaurar index-backup-2026-12-24.html.
const CACHE = 'tv-midia-v1';
const MIDIA = /\.(mp4|webm|mp3|m4a)$/i;
const CONFERE_A_CADA = 12 * 60 * 60 * 1000;
const baixando = new Map();

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

async function guarda(c, url, resposta) {
  const h = new Headers(resposta.headers);
  h.set('x-visto', String(Date.now()));
  const copia = new Response(await resposta.blob(), { status: 200, headers: h });
  try { await c.put(url, copia.clone()); } catch (e) {}
  return copia;
}

async function obter(url) {
  const c = await caches.open(CACHE);
  const salvo = await c.match(url);
  if (salvo) {
    if (Date.now() - Number(salvo.headers.get('x-visto')) < CONFERE_A_CADA) return salvo;
    try {
      const h = await fetch(url, { method: 'HEAD', cache: 'no-store' });
      if (!h.ok || h.headers.get('last-modified') === salvo.headers.get('last-modified')) return guarda(c, url, salvo);
    } catch (e) { return salvo; }
  }
  if (!baixando.has(url)) {
    baixando.set(url, (async () => {
      const r = await fetch(url, { cache: 'no-store' });
      if (r.status === 200) return guarda(c, url, r);
      return salvo || r;
    })().finally(() => baixando.delete(url)));
  }
  return (await baixando.get(url)).clone();
}

async function responde(req) {
  const resposta = await obter(req.url);
  const faixa = /bytes=(\d*)-(\d*)/.exec(req.headers.get('range') || '');
  if (!faixa || resposta.status !== 200) return resposta;
  const dados = await resposta.blob();
  let ini = faixa[1] ? Number(faixa[1]) : dados.size - Number(faixa[2]);
  let fim = faixa[1] && faixa[2] ? Math.min(Number(faixa[2]), dados.size - 1) : dados.size - 1;
  if (ini < 0) ini = 0;
  return new Response(dados.slice(ini, fim + 1), { status: 206, headers: {
    'Content-Type': resposta.headers.get('Content-Type') || '',
    'Content-Range': 'bytes ' + ini + '-' + fim + '/' + dados.size,
    'Content-Length': String(fim - ini + 1),
    'Accept-Ranges': 'bytes'
  } });
}

self.addEventListener('fetch', e => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !MIDIA.test(u.pathname)) return;
  e.respondWith(responde(e.request).catch(() => fetch(e.request)));
});
