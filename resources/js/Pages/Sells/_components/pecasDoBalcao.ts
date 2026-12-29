// Balcão de peças na venda (US-AP-016, 017 e 019): o que falta no carrinho e a busca da peça oferecida.
import { pedir } from '@/Lib/pedir';
import type { ProductSearchResult } from './ProductSearchAutocomplete';
import type { SaldoVisto } from './saldoVisto';

export interface BalcaoLigado { similares: boolean; carro: boolean; perdida: boolean; casco: boolean }
export interface PecaOferecida { variation_id: number; product_id: number; nome: string; sku: string; preco: number; saldo: number | null; motor?: string }
export interface LinhaDoCarrinho { variation_id: number | null; name: string; quantity: number | string; saldo_visto?: SaldoVisto | null; loja_saida_id?: number | null }
export interface EmFalta { peca: number; nome: string; pedida: number; falta: number }

/** As peças que a venda leva acima do saldo que a busca mostrou nesta loja. */
export function emFalta(linhas: LinhaDoCarrinho[], loja: number | null): EmFalta[] {
  const soma = new Map<number, { nome: string; pedida: number; saldo: number }>();
  linhas.forEach((l) => {
    if (l.variation_id === null || !l.saldo_visto || l.saldo_visto.loja !== loja || l.loja_saida_id) return;
    const s = soma.get(l.variation_id) ?? { nome: l.name, pedida: 0, saldo: l.saldo_visto.qtd };
    soma.set(l.variation_id, { ...s, pedida: s.pedida + (Number(l.quantity) || 0) });
  });
  return [...soma].filter(([, s]) => s.pedida > s.saldo + 1e-9)
    .map(([peca, s]) => ({ peca, nome: s.nome, pedida: s.pedida, falta: Math.round((s.pedida - Math.max(0, s.saldo)) * 10000) / 10000 }));
}

/** A peça como a busca da venda devolve, com o preço da tabela e da promoção: o preço oferecido na lista não vai para a venda. */
export async function buscarParaVenda(p: PecaOferecida, loja: number, tabela: number | null, cliente: number | null): Promise<ProductSearchResult> {
  const q = new URLSearchParams({ term: p.sku, location_id: String(loja) });
  if (tabela) q.set('price_group', String(tabela));
  if (cliente) q.set('contact_id', String(cliente));
  q.append('search_fields[]', 'sku');
  const achada = (await pedir<ProductSearchResult[]>(`/products/list?${q.toString()}`)).find((x) => Number(x.variation_id) === p.variation_id);
  if (!achada) throw new Error('Não deu para pôr esta peça na venda. Procure pelo código dela.');
  return achada;
}
