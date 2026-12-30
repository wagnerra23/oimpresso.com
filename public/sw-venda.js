/**
 * Abre a tela da venda quando a internet caiu (regra "Vender sem internet", UC-VLOJ-821).
 *
 * Só entra com a rede fora. Com internet, a página e os arquivos vêm do servidor, como sempre. Quem guarda a cópia é a
 * própria tela (resources/js/Lib/telaSemInternet.ts), uma por empresa e pessoa; aqui só se entrega. Venda, cliente e
 * qualquer envio (POST) nunca passam por este arquivo.
 */
const PREFIXO = 'oimpresso-venda-';
const TELAS = ['/sells/create', '/pos/create'];
const VALE_POR = 24 * 60 * 60 * 1000;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

async function achar(endereco) {
    for (const nome of await caches.keys()) {
        if (!nome.startsWith(PREFIXO)) continue;
        const copia = await (await caches.open(nome)).match(endereco, { ignoreVary: true });
        if (copia) return copia;
    }
    return null;
}

async function apagar() {
    for (const nome of await caches.keys()) if (nome.startsWith(PREFIXO)) await caches.delete(nome);
}

async function tela(request, caminho) {
    try {
        const r = await fetch(request);
        // Perdeu o acesso, saiu ou a sessão acabou: o servidor recusa ou manda para o login, e a cópia não vale mais.
        if (r.type === 'opaqueredirect' || r.redirected || [401, 403, 404, 419].includes(r.status)) await apagar();
        return r;
    } catch (semRede) {
        const copia = await achar(caminho);
        const em = Number(copia?.headers.get('X-Guardada-Em') ?? 0);
        if (!copia || Date.now() - em > VALE_POR) throw semRede;
        return copia;
    }
}

async function arquivo(request) {
    try {
        return await fetch(request);
    } catch (semRede) {
        const copia = await achar(request.url);
        if (!copia) throw semRede;
        return copia;
    }
}

self.addEventListener('fetch', (e) => {
    const { request } = e;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (request.mode === 'navigate') {
        if (TELAS.includes(url.pathname)) e.respondWith(tela(request, url.pathname));
        return;
    }
    if (url.pathname.startsWith('/build-inertia/')) e.respondWith(arquivo(request));
});
