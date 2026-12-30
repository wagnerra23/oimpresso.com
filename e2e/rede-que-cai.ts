import http from 'node:http';
import type { Socket } from 'node:net';

/**
 * Uma "internet" que dá para cortar de verdade: o navegador fala com esta porta, que repassa ao servidor. Cortada, a conexão
 * é recusada para a página E para o service worker. O `setOffline` do Playwright só emula: na primeira rodada, com ele
 * ligado, a tela abriu sem ser pela cópia. Aqui não há o que chegar ao servidor.
 *
 * O servidor escreve o próprio endereço nas páginas (APP_URL); aqui ele vira o desta porta, para tudo ser a mesma origem.
 */
export function redeQueCai(porta: number, servidor: string) {
  const alvo = new URL(servidor);
  const minha = `127.0.0.1:${porta}`;
  const abertas = new Set<Socket>();
  const trocar = (s: string) => s.replaceAll(alvo.host, minha);
  const srv = http.createServer((q, r) => {
    const { 'accept-encoding': _compacta, ...cabecalhos } = q.headers;
    const ida = http.request({ host: alvo.hostname, port: alvo.port, method: q.method, path: q.url, headers: { ...cabecalhos, host: alvo.host } }, (volta) => {
      const h = { ...volta.headers };
      if (typeof h.location === 'string') h.location = trocar(h.location);
      if (!/^text\/|json|javascript/.test(String(h['content-type'] ?? ''))) {
        r.writeHead(volta.statusCode ?? 502, h);
        volta.pipe(r);
        return;
      }
      const partes: Buffer[] = [];
      volta.on('data', (p: Buffer) => partes.push(p));
      volta.on('end', () => {
        const corpo = Buffer.from(trocar(Buffer.concat(partes).toString('utf8')), 'utf8');
        delete h['transfer-encoding'];
        r.writeHead(volta.statusCode ?? 502, { ...h, 'content-length': String(corpo.length) });
        r.end(corpo);
      });
    });
    ida.on('error', () => r.destroy());
    r.on('close', () => { if (!r.writableEnded) ida.destroy(); });
    q.pipe(ida);
  });
  srv.on('connection', (s) => { abertas.add(s); s.on('close', () => abertas.delete(s)); });

  return {
    endereco: `http://${minha}`,
    voltar: () => new Promise<void>((ok, erro) => { srv.once('error', erro); srv.listen(porta, '127.0.0.1', () => { srv.off('error', erro); ok(); }); }),
    cair: () => new Promise<void>((ok) => {
      if (!srv.listening) { ok(); return; }
      srv.close(() => ok());
      abertas.forEach((s) => s.destroy());
    }),
  };
}
