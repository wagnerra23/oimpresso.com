// UC-JUNICA-36 — a quantidade e o desconto que a Jana preencheu na conversa, na edição da venda aberta ao
// lado. O servidor manda o rascunho recalculado (`rascunhoJana` do SellController@edit); a tela aplica as
// quantidades e o desconto, mostra o antes → depois e, no Salvar, manda o rascunho e o total que mostrou. Se a pessoa
// mexeu na venda depois, o Salvar é o de sempre: o total já não é o que a Jana mostrou.
import { linhaParaEnvio, type LinhaEdicao } from './edicaoVenda';

export interface RascunhoJanaVenda {
  id: number;
  itens: { linha: number; rotulo: string; de: string; para: string }[];
  /** O desconto da venda inteira: valor com ponto e tipo da tela (`fixed` | `percentage`); rótulos prontos. */
  desconto?: { de: string; para: string; de_tipo: string; para_tipo: string; de_rotulo: string; para_rotulo: string } | null;
  /** Total de agora, recalculado no servidor; null quando vencido. */
  total: { de: string; para: string } | null;
  /** A venda gravada já não é a que a Jana viu (ou travou): nada é trocado. */
  vencido: boolean;
  erro: string | null;
}

/** As linhas com a quantidade da Jana (`para`) ou a gravada (`de`), casando pela linha da venda. */
export function aplicarQuantidades(linhas: LinhaEdicao[], r: RascunhoJanaVenda, lado: 'de' | 'para'): LinhaEdicao[] {
  return linhas.map((l) => {
    const item = r.itens.find((i) => i.linha === l.sell_line_id);
    return item ? { ...l, quantity: Number(item[lado]) } : l;
  });
}

/** O desconto da Jana (`para`) ou o gravado (`de`); sem desconto no rascunho, null (fica o da tela). */
export function descontoDoRascunho(
  r: RascunhoJanaVenda,
  lado: 'de' | 'para',
): { discount_type: 'percentage' | 'fixed'; discount_amount: number } | null {
  const d = r.desconto;
  if (!d) return null;
  const tipo = lado === 'de' ? d.de_tipo : d.para_tipo;
  return { discount_type: tipo === 'percentage' ? 'percentage' : 'fixed', discount_amount: Number(d[lado]) || 0 };
}

type Comparavel = {
  products: LinhaEdicao[];
  discount_type: string;
  discount_amount: number | string;
  shipping_charges: number | string;
  tax_id: number | null;
};

/** O que decide o total da venda, como o Salvar manda: igual = a pessoa não mexeu depois da Jana. */
export function assinatura(d: Comparavel): string {
  return JSON.stringify([
    d.products.map(linhaParaEnvio),
    d.discount_type,
    Number(d.discount_amount) || 0,
    Number(d.shipping_charges) || 0,
    d.tax_id ?? null,
  ]);
}

/** O que vai a mais no Salvar: o rascunho e o total mostrado, só se a tela está como a Jana deixou. */
export function camposDoSalvar(
  r: RascunhoJanaVenda | null | undefined,
  aplicadaEm: string | null,
  atual: string,
): { rascunho?: number; total_mostrado?: string } {
  if (!r || r.vencido || !r.total || aplicadaEm === null || aplicadaEm !== atual) return {};
  return { rascunho: r.id, total_mostrado: r.total.para };
}
