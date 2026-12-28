/**
 * A tela da venda abre mesmo sem internet (chave `venda_sem_internet`, UC-VLOJ-813). Guarda no navegador uma cópia da
 * página e dos arquivos dela; quem entrega a cópia, só com a rede fora, é o public/sw-venda.js.
 *
 * Uma cópia por empresa e pessoa: a de outra pessoa sai assim que alguém entra, troca de empresa ou sai do sistema.
 */
const PREFIXO = 'oimpresso-venda-';
const TELAS = ['/sells/create', '/pos/create'];
const UMA_HORA = 60 * 60 * 1000;
const da = () => typeof caches !== 'undefined' && typeof navigator !== 'undefined' && 'serviceWorker' in navigator;

export const nomeDaCopia = (empresa: number | string, pessoa: number | string) => `${PREFIXO}${empresa}-${pessoa}`;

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
    await navigator.serviceWorker.register('/sw-venda.js', { scope: tela });
    const cache = await caches.open(nomeDaCopia(empresa, pessoa));
    const antes = Number((await cache.match(tela))?.headers.get('X-Guardada-Em') ?? 0);
    if (Date.now() - antes < UMA_HORA) return;
    const [pagina, lista] = await Promise.all([
      fetch(tela, { headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' }),
      fetch('/loja/venda-sem-internet?arquivos=1', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' }),
    ]);
    // Sessão vencida manda para o login: essa página não é a da venda.
    if (!pagina.ok || pagina.redirected || !lista.ok) return;
    const { arquivos = [] } = (await lista.json()) as { arquivos?: string[] };
    if (arquivos.length === 0) return;
    // Os arquivos têm o conteúdo no nome: os que já estão guardados não descem de novo.
    const ja = new Set((await cache.keys()).map((r) => new URL(r.url).pathname));
    await cache.addAll(arquivos.filter((a) => !ja.has(a)));
    // A página por último: se algo faltou, vale a cópia anterior inteira.
    await cache.put(tela, new Response(await pagina.text(), { headers: { 'Content-Type': 'text/html; charset=utf-8', 'X-Guardada-Em': String(Date.now()) } }));
    const agora = new Set([...arquivos, ...TELAS]);
    for (const r of await cache.keys()) if (!agora.has(new URL(r.url).pathname)) await cache.delete(r);
  } catch { /* sem rede ou sem espaço: a venda segue, só não abre a tela com a internet fora */ }
}

/** A loja desligou a regra: some a cópia e quem a entregava. */
export async function esquecerATela(): Promise<void> {
  if (!da()) return;
  await limparCopias(null);
  try {
    for (const r of await navigator.serviceWorker.getRegistrations()) if (TELAS.includes(new URL(r.scope).pathname)) await r.unregister();
  } catch { /* nada registrado */ }
}
