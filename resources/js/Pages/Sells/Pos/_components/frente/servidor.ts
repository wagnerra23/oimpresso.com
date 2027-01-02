// O que a frente de caixa lê enquanto vende. Gravar a venda é do `POST /pos`, na página.
import { buscarNoNavegador } from '../../../_components/semInternet';
import type { Cliente, Item, Produto } from './carrinho';

const CABECALHO = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

export async function ler<T>(url: string, signal?: AbortSignal): Promise<T> {
  const r = await fetch(url, { headers: CABECALHO, credentials: 'same-origin', signal });
  if (!r.ok) throw new Error(String(r.status));
  return r.json() as Promise<T>;
}

export interface Filtro { q?: string; codigo?: string; categoria?: number | null; marca?: number | null; variacoes?: number[]; pagina?: number }
export interface Lista { produtos: Produto[]; tem_mais: boolean }
export interface Onde { loja: number; tabela: number | null; cliente: number }

export async function lerProdutos(onde: Onde, f: Filtro, signal?: AbortSignal): Promise<Lista> {
  const p = new URLSearchParams({ location_id: String(onde.loja), cliente: String(onde.cliente) });
  if (onde.tabela) p.set('tabela', String(onde.tabela));
  if (f.q) p.set('q', f.q);
  if (f.codigo) p.set('codigo', f.codigo);
  if (f.categoria) p.set('categoria', String(f.categoria));
  if (f.marca) p.set('marca', String(f.marca));
  if (f.pagina) p.set('pagina', String(f.pagina));
  f.variacoes?.forEach((v) => p.append('variacoes[]', String(v)));
  try {
    return await ler<Lista>(`/loja/frente-de-caixa/produtos?${p.toString()}`, signal);
  } catch (e) {
    const guardadas = signal?.aborted || f.variacoes ? null : doNavegador(onde, f.codigo ?? f.q ?? '');
    if (guardadas) return guardadas;
    throw e;
  }
}

/** Sem rede, as peças guardadas neste computador (chave `venda_sem_internet`). Nulo = não há lista. */
function doNavegador(onde: Onde, termo: string): Lista | null {
  const linhas = buscarNoNavegador<Record<string, unknown>>(onde.loja, onde.tabela, termo);
  if (!linhas) return null;
  const porProduto = new Map<number, Produto>();
  for (const l of linhas) {
    const id = Number(l.product_id);
    const nome = String(l.variation ?? '');
    const p = porProduto.get(id) ?? { id, nome: String(l.name ?? ''), sku: String(l.sku ?? ''), foto: null, controla_estoque: Number(l.enable_stock ?? 1) === 1, pecas: [] };
    p.pecas.push({ id: Number(l.variation_id), nome: nome === 'DUMMY' ? '' : nome, tamanho: null, cor: null, sku: String(l.sub_sku ?? ''), ean: '', preco: Number(l.variation_group_price ?? l.selling_price ?? 0), cheio: null, saldo: Number(l.qty_available ?? 0) });
    porProduto.set(id, p);
  }
  return { produtos: [...porProduto.values()], tem_mais: false };
}

export const lerCliente = (id: number) => ler<Cliente>(`/loja/frente-de-caixa/clientes/${id}`);

export interface ClienteAchado { id: number; text: string; mobile?: string | null }
export async function acharClientes(q: string, signal?: AbortSignal): Promise<ClienteAchado[]> {
  const j = await ler<ClienteAchado[] | { data: ClienteAchado[] }>(`/contacts/customers?${new URLSearchParams({ q, documento: '1' }).toString()}`, signal);
  return (Array.isArray(j) ? j : j.data ?? []).slice(0, 12);
}

export interface Suspensa { id: number; nome: string; total: number; pecas: number; quando: string; quem: string }
export interface CarrinhoGuardado { itens: Item[]; desconto: number; vendedora: number | null }
export interface Recente { id: number; numero: string; data: string; total: number; cliente: string }
export interface LinhaQueVolta { sell_line_id: number; produto: string; permite_decimal: boolean; preco_unitario: number; saldo: number }
export interface VendaDaTroca {
  id: number; numero: string; cliente: string | null; contact_id: number; paga: boolean; aceita_vale: boolean;
  desconto: { tipo: 'fixed' | 'percentage'; valor: number }; linhas: LinhaQueVolta[]; motivos: { codigo: string; rotulo: string }[];
}
export interface Turno {
  id: number; user_id: number; aberto_em: string; loja: string; formas: { chave: string; rotulo: string; vendas: number }[];
  troco_inicial: number; vendas: number; movimentos: number; despesas: number; devolucoes: number; esperado: number; cartoes: number; cheques: number; confere_por_forma: boolean;
}

/** A devolução responde o motivo em `mensagem`. `duvida` = a rede caiu e não se sabe se gravou. */
export async function postarDevolucao<T>(url: string, corpo: Record<string, unknown>): Promise<{ ok: true; dados: T } | { ok: false; mensagem: string; duvida: boolean }> {
  try {
    const r = await fetch(url, {
      method: 'POST', credentials: 'same-origin', body: JSON.stringify(corpo),
      headers: { ...CABECALHO, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '' },
    });
    const j = (await r.json().catch(() => null)) as (T & { mensagem?: string; message?: string }) | null;
    if (r.ok && j) return { ok: true, dados: j };
    return { ok: false, duvida: r.status >= 500, mensagem: (r.status < 500 && (j?.mensagem ?? j?.message)) || 'Não deu para concluir agora.' };
  } catch {
    return { ok: false, duvida: true, mensagem: 'A internet caiu no meio.' };
  }
}

/** "2027-01-02 14:05:00" → "14:05" hoje, "02/01 14:05" em outro dia. */
export function diaEHora(q: string): string {
  const [dia = '', hora = ''] = q.replace('T', ' ').split(' ');
  const [, mes = '', d = ''] = dia.split('-');
  return dia === new Date().toLocaleDateString('sv-SE') ? hora.slice(0, 5) : `${d}/${mes} ${hora.slice(0, 5)}`;
}
