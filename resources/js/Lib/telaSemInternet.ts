/**
 * A tela da venda abre mesmo sem internet (chave `venda_sem_internet`, UC-VLOJ-813). Guarda no navegador uma cópia da
 * página e dos arquivos dela; quem entrega a cópia, só com a rede fora, é o public/sw-venda.js.
 *
 * Uma cópia por empresa e pessoa. Ela some quando a pessoa sai, quando outra entra, quando troca de empresa, quando perde o
 * acesso à venda e quando a loja desliga a regra. Vai só o que a tela mostra a quem está nela, sem a ficha do cliente.
 */
const PREFIXO = 'oimpresso-venda-';
const TELAS = ['/sells/create', '/pos/create'];
const UMA_HORA = 60 * 60 * 1000;
const CINCO_MINUTOS = 5 * 60 * 1000;
const PING = '/loja/venda-sem-internet';
const da = () => typeof caches !== 'undefined' && typeof navigator !== 'undefined' && 'serviceWorker' in navigator;

export const nomeDaCopia = (empresa: number | string, pessoa: number | string) => `${PREFIXO}${empresa}-${pessoa}`;

const MARCA = 'oimpresso-copia';
/** A página aberta veio da cópia (e não do servidor): a data e a hora dela são as do dia em que foi guardada. */
export const abriuDaCopia = () => typeof document !== 'undefined' && document.querySelector(`meta[name="${MARCA}"]`) !== null;
/** Chegou uma página nova do servidor: o que está na tela já não é a cópia. */
export const veioDoServidor = () => { document.querySelector(`meta[name="${MARCA}"]`)?.remove(); };

/** Apaga as cópias das telas que não são desta pessoa nesta empresa. Nulo = ninguém entrou: apaga todas. */
export async function limparCopias(manter: string | null): Promise<void> {
  if (!da()) return;
  try {
    for (const nome of await caches.keys()) if (nome.startsWith(PREFIXO) && nome !== manter) await caches.delete(nome);
  } catch { /* navegador sem espaço ou em modo privado: não há cópia para apagar */ }
}

/** Guarda a tela em que a pessoa está. Uma vez por hora; sem rede ou sem espaço, fica a cópia que já havia. */
export async function guardarATela(empresa: number | string, pessoa: number | string): Promise<void> {
  const tela = window.location.pathname;
  if (!da() || !TELAS.includes(tela)) return;
  try {
    await limparCopias(nomeDaCopia(empresa, pessoa));
    await navigator.serviceWorker.register('/sw-venda.js', { scope: tela });
    const cache = await caches.open(nomeDaCopia(empresa, pessoa));
    const antes = Number((await cache.match(tela))?.headers.get('X-Guardada-Em') ?? 0);
    if (Date.now() - antes < UMA_HORA) return;
    const [pagina, lista] = await Promise.all([
      fetch(tela, { headers: { Accept: 'text/html', 'X-Copia-Da-Tela': '1' }, credentials: 'same-origin', cache: 'no-store' }),
      fetch(`${PING}?arquivos=1`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' }),
    ]);
    // Sessão vencida manda para o login, e quem perdeu o acesso leva recusa: a cópia que havia não vale mais.
    if (pagina.redirected || [401, 403, 404, 419].includes(pagina.status)) { await limparCopias(null); return; }
    if (!pagina.ok || !lista.ok) return;
    const { arquivos = [] } = (await lista.json()) as { arquivos?: string[] };
    if (arquivos.length === 0) return;
    // Os arquivos têm o conteúdo no nome: os que já estão guardados não descem de novo.
    const ja = new Set((await cache.keys()).map((r) => new URL(r.url).pathname));
    await cache.addAll(arquivos.filter((a) => !ja.has(a)));
    // A página por último: se algo faltou, vale a cópia anterior inteira.
    await cache.put(tela, new Response((await pagina.text()).replace(/<head>/i, `<head><meta name="${MARCA}" content="1">`), { headers: { 'Content-Type': 'text/html; charset=utf-8', 'X-Guardada-Em': String(Date.now()) } }));
    const agora = new Set([...arquivos, ...TELAS]);
    for (const r of await cache.keys()) if (!agora.has(new URL(r.url).pathname)) await cache.delete(r);
  } catch { /* sem rede ou sem espaço: a venda segue, só não abre a tela com a internet fora */ }
}

let conferidoEm = 0;
/** Em qualquer tela, a cada cinco minutos: quem não pode mais vender, ou a loja que desligou a regra, fica sem a cópia. */
export async function conferirOAcesso(nome: string): Promise<void> {
  if (!da() || Date.now() - conferidoEm < CINCO_MINUTOS) return;
  try {
    if (!(await caches.keys()).includes(nome)) return;
    conferidoEm = Date.now();
    const r = await fetch(PING, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
    const vende = r.ok ? ((await r.json()) as { vende?: boolean }).vende !== false : r.status >= 500;
    if (!vende) await limparCopias(null);
  } catch { /* sem rede: é para isso que a cópia existe */ }
}

/** A loja desligou a regra: some a cópia e quem a entregava. */
export async function esquecerATela(): Promise<void> {
  if (!da()) return;
  await limparCopias(null);
  try {
    for (const r of await navigator.serviceWorker.getRegistrations()) if (TELAS.includes(new URL(r.scope).pathname)) await r.unregister();
  } catch { /* nada registrado */ }
}
