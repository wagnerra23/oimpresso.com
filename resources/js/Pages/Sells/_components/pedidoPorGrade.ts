// Pedido de atacado pela grade e preço por quantidade (chave `pedido_por_grade`, UC-VLOJ-500 a 505).
//
// A faixa conta as peças do MESMO modelo na venda, somando cores e tamanhos. A linha guarda em `da_grade` o preço cheio e o da
// promoção, para refazer a conta quando a quantidade muda. Preço que a vendedora digitou fica. O servidor confere ao gravar
// (App\Services\Loja\PedidoPorGrade): a conta dos dois é a mesma, em centavos.
import { useEffect, useRef } from 'react';
import { precoVeioDaTabela, type LinhaComPreco } from './tabelaPorLoja';

export interface Faixa { minimo: number; pct: number }
export interface PrecoNaGrade { cheio: number; promocao: number | null }
export interface PecaDaGrade extends PrecoNaGrade { nome: string | null; sku: string; saldo: number }
export interface GradeDaVenda {
  product_id: number; nome: string; mode: '2d' | 'matrix-1d' | 'single';
  rows: { id: string | number; label: string }[]; cols: { id: string | number; label: string }[];
  cellVariationMap: Record<string, number>; pecas: Record<string, PecaDaGrade>;
  /** Falsos: a peça não controla estoque; a empresa vende sem estoque ou a peça pode sair de outra loja. */
  controla_estoque?: boolean; trava_no_saldo?: boolean;
}
export interface LinhaDaVenda extends LinhaComPreco { product_id: number; quantity: number; da_grade?: PrecoNaGrade & { pct: number } }

export const pctDaFaixa = (faixas: Faixa[], pecas: number): number => faixas.reduce((p, f) => (pecas >= f.minimo ? f.pct : p), 0);

export function precoDaFaixa(p: PrecoNaGrade, pct: number): number {
  const daFaixa = Math.floor((Math.round(p.cheio * 100) * (10000 - Math.round(pct * 100)) + 5000) / 10000) / 100;
  return p.promocao === null ? daFaixa : Math.min(daFaixa, p.promocao);
}

/** Refaz a faixa de cada modelo. Lista sem linha da grade volta a mesma. */
export function refazerFaixas<T extends LinhaDaVenda>(linhas: T[], faixas: Faixa[]): T[] {
  if (!linhas.some((l) => l.da_grade)) return linhas;
  const pecas = new Map<number, number>();
  linhas.forEach((l) => pecas.set(l.product_id, (pecas.get(l.product_id) ?? 0) + Number(l.quantity)));
  return linhas.map((l) => {
    if (!l.da_grade) return l;
    const pct = pctDaFaixa(faixas, pecas.get(l.product_id) ?? 0);
    const preco = precoDaFaixa(l.da_grade, pct);
    return { ...l, da_grade: { ...l.da_grade, pct }, ...(precoVeioDaTabela(l) ? { unit_price: preco, preco_tabela: preco } : {}) };
  });
}

/** O que vai com a linha: só declara a faixa quando o preço é o dela. */
export const camposDaFaixa = (l: LinhaDaVenda) => ({ da_grade: undefined, ...(l.da_grade && l.da_grade.pct > 0 && precoVeioDaTabela(l) ? { faixa_pct: l.da_grade.pct } : {}) });

export async function buscarGrade(produto: number, loja: number, tabela: number | null, cliente: number): Promise<GradeDaVenda | null> {
  try {
    const p = new URLSearchParams({ loja: String(loja), cliente: String(cliente), ...(tabela ? { tabela: String(tabela) } : {}) });
    const r = await fetch(`/loja/pedido-por-grade/${produto}?${p}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return r.ok ? ((await r.json()) as GradeDaVenda) : null;
  } catch {
    return null;
  }
}

/** Trocou a loja, a tabela ou o cliente: busca de novo o preço das peças que vieram da grade. */
export function useGradeNaTroca<T extends LinhaDaVenda>(ligado: boolean, faixas: Faixa[], linhas: T[], loja: number | null, tabela: number | null, cliente: number, aplicar: (muda: (l: T[]) => T[]) => void) {
  const chave = `${loja}|${tabela}|${cliente}`;
  const antes = useRef(chave);
  useEffect(() => {
    if (antes.current === chave) return undefined;
    antes.current = chave;
    const produtos = [...new Set(linhas.filter((l) => l.da_grade).map((l) => l.product_id))];
    if (!ligado || !loja || produtos.length === 0) return undefined;
    let vale = true;
    void Promise.all(produtos.map((p) => buscarGrade(p, loja, tabela, cliente))).then((grades) => {
      if (!vale) return;
      const novos = Object.assign({}, ...grades.map((g) => g?.pecas ?? {})) as Record<string, PecaDaGrade>;
      aplicar((atuais) => refazerFaixas(atuais.map((l) => {
        const n = novos[String(l.variation_id)];
        return l.da_grade && n ? { ...l, da_grade: { cheio: n.cheio, promocao: n.promocao, pct: l.da_grade.pct } } : l;
      }), faixas));
    });
    return () => { vale = false; };
    // Só a troca dispara: mudar a quantidade refaz a faixa na própria tela, sem rede.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chave]);
}
