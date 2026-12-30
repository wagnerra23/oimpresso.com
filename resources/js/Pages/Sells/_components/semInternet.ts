/**
 * Vender quando a internet cai (chave `venda_sem_internet`, UC-VLOJ-368 a 371). O navegador guarda as peças da loja e a
 * fila de vendas; ao voltar, reenvia com a MESMA chave (`offline_uuid`), e o servidor (VendaOffline) grava uma vez só.
 *
 * Fila por empresa e pessoa: quem envia é quem vendeu, com a própria sessão. A fila nunca se apaga sozinha.
 */
export interface VendaGuardada { uuid: string; vendidaEm: string; payload: Record<string, unknown>; cliente: string; total: number; pecas: number; erro: string | null; /** A data é a de agora, e não uma escolhida pela pessoa. */ horaAutomatica?: boolean }
type Linha = Record<string, unknown>;

const FILA = 'oimpresso.sells.fila';
const PECAS = 'oimpresso.sells.pecas';
export const URL_DO_PING = '/loja/venda-sem-internet';

export const chaveDaFila = (empresa: number | string, pessoa: number | string) => `${FILA}.${empresa}.${pessoa}`;

export function lerFila(chave: string): VendaGuardada[] {
  try {
    const lista: unknown = JSON.parse(localStorage.getItem(chave) ?? '[]');
    return Array.isArray(lista) ? (lista as VendaGuardada[]) : [];
  } catch { return []; }
}

/** Vendas de outra pessoa neste computador, da mesma empresa: só avisa. */
export function filasDeOutros(empresa: number | string, pessoa: number | string): number {
  let n = 0;
  for (let i = 0; i < localStorage.length; i += 1) {
    const k = localStorage.key(i) ?? '';
    if (k.startsWith(`${FILA}.${empresa}.`) && k !== chaveDaFila(empresa, pessoa)) n += lerFila(k).length;
  }
  return n;
}

function gravarFila(chave: string, fila: VendaGuardada[]): boolean {
  const texto = JSON.stringify(fila);
  try { localStorage.setItem(chave, texto); return true; } catch {
    // Sem espaço: a venda vale mais que a lista de peças.
    Object.keys(localStorage).filter((k) => k.startsWith(PECAS)).forEach((k) => localStorage.removeItem(k));
    try { localStorage.setItem(chave, texto); return true; } catch { return false; }
  }
}

/** O que não dá para fazer sem o servidor conferir na hora. Nulo = pode guardar. */
export function impedimento(payload: Linha): string | null {
  if (payload.status !== 'final') return 'Sem internet só dá para guardar venda finalizada, não orçamento.';
  const pagamentos = (payload.payment ?? []) as Linha[];
  if (payload.vales_presente || pagamentos.some((p) => p.method === 'advance')) return 'Vale-presente e crédito do cliente precisam de internet para conferir o saldo. Tire e tente de novo.';
  if (payload.cupom_codigo || Number(payload.leve_pague_desconto ?? 0) > 0) return 'Cupom e leve e pague precisam de internet. Tire e tente de novo.';
  if (payload.parcelas_plano) return 'Venda em parcelas precisa de internet para conferir o limite.';
  if (payload.saida_modo) return 'Peça de outra loja precisa de internet para conferir o saldo.';
  const pago = pagamentos.reduce((s, p) => s + Number(p.amount ?? 0), 0);
  if (Math.round(pago * 100) < Math.round(Number(payload.final_total ?? 0) * 100)) return 'Sem internet só dá para vender com tudo pago: fiado precisa conferir o limite do cliente.';
  return null;
}

/** Guarda a venda. Falso = o navegador não tem espaço, e a venda continua na tela. */
export function guardarVenda(chave: string, v: Omit<VendaGuardada, 'erro'>): boolean {
  const fila = lerFila(chave);
  if (fila.some((x) => x.uuid === v.uuid)) return true;
  // Anexo não cabe no navegador; o resto vai inteiro.
  const { sell_document: _anexo, ...payload } = v.payload;
  return gravarFila(chave, [...fila, { ...v, payload, erro: null }]);
}
export const tirarDaFila = (chave: string, uuid: string) => gravarFila(chave, lerFila(chave).filter((v) => v.uuid !== uuid));
const marcarErro = (chave: string, uuid: string, erro: string) => gravarFila(chave, lerFila(chave).map((v) => (v.uuid === uuid ? { ...v, erro } : v)));

export interface Rede { ok: boolean; token: string; /** Há internet, mas o servidor passou do tempo. */ lento: boolean; /** A chave da fila de quem está na sessão; vazia = o servidor não disse. */ dono?: string }

/** A sessão é de outra pessoa ou de outra empresa (entrou em outra aba): o que está aqui não pode sair no nome dela. */
export const sessaoDeOutro = (rede: Rede, chave: string) => !!rede.dono && rede.dono !== chave;

/**
 * Internet de verdade: o navegador diz "online" com o wi-fi ligado e sem rede. Devolve o token novo da sessão.
 * Só a rede que falhou é falta de internet; o servidor que demora (UC-VLOJ-712) segue o caminho normal de salvar.
 */
export async function temInternet(espera = 4000): Promise<Rede> {
  if (navigator.onLine === false) return { ok: false, token: '', lento: false };
  const corta = new AbortController();
  const t = setTimeout(() => corta.abort(), espera);
  try {
    const r = await fetch(URL_DO_PING, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store', signal: corta.signal });
    // Respondeu, mesmo que "entre de novo": há internet.
    const j = (await r.json().catch(() => null)) as { token?: string; empresa?: number; pessoa?: number } | null;
    return { ok: true, token: j?.token ?? '', lento: false, dono: j?.empresa && j.pessoa ? chaveDaFila(j.empresa, j.pessoa) : '' };
  } catch { return { ok: corta.signal.aborted, token: '', lento: corta.signal.aborted }; } finally { clearTimeout(t); }
}

export interface Envio { uuid: string; retrato: string }

/** A chave da venda: salvar de novo a MESMA venda (o servidor demorou e não respondeu) leva a mesma, e ele não grava duas. */
export const chaveDoEnvio = (ultimo: Envio | null, retrato: string): Envio => (ultimo?.retrato === retrato ? ultimo : { uuid: novoUuid(), retrato });

/** Reenvia uma a uma. Gravada (agora ou antes) sai da fila; recusada fica, com o motivo; sem rede, para e espera. */
export async function enviarFila(chave: string, soEsta?: string): Promise<{ enviadas: number; falharam: number; deOutro?: boolean }> {
  const conta = { enviadas: 0, falharam: 0 };
  const pendentes = lerFila(chave).filter((v) => (soEsta ? v.uuid === soEsta : v.erro === null));
  if (pendentes.length === 0) return conta;
  const rede = await temInternet(20000);
  if (!rede.ok || rede.lento) return conta;
  // Sem marcar erro: quando a pessoa certa entrar, a fila sai sozinha.
  if (sessaoDeOutro(rede, chave)) return { ...conta, deOutro: true };
  if (rede.token === '') { pendentes.forEach((v) => marcarErro(chave, v.uuid, 'Sua sessão terminou. Entre de novo no sistema e envie outra vez.')); return { enviadas: 0, falharam: pendentes.length }; }
  for (const v of pendentes) {
    try {
      const r = await fetch('/pos', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': rede.token },
        body: JSON.stringify({ ...v.payload, envio_uuid: undefined, offline_uuid: v.uuid, offline_vendida_em: v.vendidaEm,
          // Há quanto tempo, e não a que horas: o relógio deste computador pode estar errado ou em outro fuso (UC-VLOJ-713).
          offline_ha_segundos: v.horaAutomatica ? Math.round((Date.now() - Date.parse(v.vendidaEm)) / 1000) : undefined }),
      });
      const j = (await r.json().catch(() => null)) as { success?: number; msg?: string; message?: string } | null;
      if (r.ok && j?.success === 1) { tirarDaFila(chave, v.uuid); conta.enviadas += 1; } else {
        marcarErro(chave, v.uuid, j?.msg || j?.message || 'O servidor não aceitou a venda. Tente de novo.');
        conta.falharam += 1;
      }
    } catch { break; }
  }
  return conta;
}

// ── Peças guardadas no navegador ─────────────────────────────────────────────────────────
const chaveDasPecas = (empresa: number | string, loja: number, tabela: number | null) => `${PECAS}.${empresa}.${loja}.${tabela ?? 0}`;
const VALE_POR = 24 * 60 * 60 * 1000;
let daEmpresa: number | string | null = null;

/** Traz as peças da loja (a mesma busca do caixa, sem termo) e guarda. Uma vez por hora. */
export async function guardarPecas(empresa: number | string, loja: number, tabela: number | null): Promise<void> {
  daEmpresa = empresa;
  const k = chaveDasPecas(empresa, loja, tabela);
  try {
    const { em } = JSON.parse(localStorage.getItem(k) ?? '{"em":0}') as { em: number };
    if (Date.now() - em < 60 * 60 * 1000) return;
    const p = new URLSearchParams({ location_id: String(loja), ...(tabela ? { price_group: String(tabela) } : {}) });
    const r = await fetch(`/products/list?${p.toString()}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    const linhas = r.ok ? ((await r.json()) as Linha[]) : [];
    if (Array.isArray(linhas) && linhas.length > 0) localStorage.setItem(k, JSON.stringify({ em: Date.now(), linhas }));
  } catch { /* sem rede ou sem espaço: fica a lista que já havia */ }
}

/** Busca nas peças guardadas. Nulo = a loja não usa a venda sem internet, ou não há lista recente. */
export function buscarNoNavegador<T>(loja: number | null, tabela: number | null, termo: string): T[] | null {
  if (daEmpresa === null || !loja) return null;
  try {
    const g = JSON.parse(localStorage.getItem(chaveDasPecas(daEmpresa, loja, tabela)) ?? 'null') as { em: number; linhas: Linha[] } | null;
    if (!g || Date.now() - g.em > VALE_POR) return null;
    const palavras = semAcento(termo).split(/\s+/).filter(Boolean);
    return g.linhas.filter((l) => {
      const alvo = semAcento(`${String(l.name ?? '')} ${String(l.variation ?? '')} ${String(l.sku ?? '')} ${String(l.sub_sku ?? '')}`);
      return palavras.every((p) => alvo.includes(p));
    }).slice(0, 60) as T[];
  } catch { return null; }
}
const semAcento = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
export const novoUuid = (): string => crypto.randomUUID();
