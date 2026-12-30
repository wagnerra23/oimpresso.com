// Os preços de uma linha da edição em massa: o que mostrar e o que mandar (UC-PBULK-09 · UC-PBULK-13).
//
// A tela guarda só o que a pessoa mexeu. O servidor refaz os outros a partir dele com a mesma conta
// (ProductController::aplicarPrecosMexidos), então o que aparece aqui é o que vai ficar gravado:
//   - compra: ou sem imposto, ou com imposto;
//   - venda: ou o lucro (%), ou sem imposto, ou com imposto. Mexer num deles solta os outros dois;
//   - mudar só a compra não muda a venda: refaz o lucro;
//   - trocar só o imposto mantém os preços sem imposto e refaz os com imposto.

import { arredondar, margemDe, somarPercentual } from '../formulario/precos';

export type CampoDePreco = 'default_purchase_price' | 'dpp_inc_tax' | 'profit_percent' | 'default_sell_price' | 'sell_price_inc_tax';
export type PrecosMexidos = Partial<Record<CampoDePreco, number>> & { group_prices?: Record<string, number> };

export interface VariacaoDoLote {
  id: number;
  name: string;
  subSku: string;
  /** Compra sem imposto. */
  /** Custo e % de lucro vêm nulos para quem não vê o custo (UC-EST-92). */
  defaultPurchasePrice: number | null;
  purchasePriceIncTax: number | null;
  profitPercent: number | null;
  /** Venda com imposto. */
  defaultSellPrice: number;
  /** Venda sem imposto. */
  sellPriceExcTax: number;
  /** Só as tabelas em que a variação tem preço. `percentage`: o valor é um percentual, não dinheiro. */
  groupPrices: Record<string, { valor: number; tipo: string }>;
}

const DA_COMPRA: CampoDePreco[] = ['default_purchase_price', 'dpp_inc_tax'];
const DA_VENDA: CampoDePreco[] = ['profit_percent', 'default_sell_price', 'sell_price_inc_tax'];

/** Quatro casas, como a coluna e o `round(…, 4)` do servidor. */
const quatroCasas = (n: number) => Math.round((n + Number.EPSILON) * 10_000) / 10_000;
const semImposto = (n: number, aliquota: number) => quatroCasas((n * 100) / (100 + aliquota));

export function precosDaLinha(v: VariacaoDoLote, m: PrecosMexidos, aliquota: number, impostoMudou: boolean): Record<CampoDePreco, number> {
  const compra = m.dpp_inc_tax !== undefined ? semImposto(m.dpp_inc_tax, aliquota) : (m.default_purchase_price ?? v.defaultPurchasePrice ?? 0);
  const compraMudou = DA_COMPRA.some((c) => m[c] !== undefined);
  const venda =
    m.sell_price_inc_tax !== undefined ? semImposto(m.sell_price_inc_tax, aliquota)
    : m.default_sell_price !== undefined ? m.default_sell_price
    : m.profit_percent !== undefined ? quatroCasas(somarPercentual(compra, m.profit_percent))
    : v.sellPriceExcTax;
  const vendaMudou = DA_VENDA.some((c) => m[c] !== undefined);
  return {
    default_purchase_price: arredondar(compra),
    dpp_inc_tax: arredondar(m.dpp_inc_tax ?? (compraMudou || impostoMudou ? somarPercentual(compra, aliquota) : (v.purchasePriceIncTax ?? 0))),
    profit_percent: arredondar(m.profit_percent ?? (compraMudou || vendaMudou ? margemDe(compra, venda) : (v.profitPercent ?? 0))),
    default_sell_price: arredondar(venda),
    sell_price_inc_tax: arredondar(m.sell_price_inc_tax ?? (vendaMudou || impostoMudou ? somarPercentual(venda, aliquota) : v.defaultSellPrice)),
  };
}

/** A linha depois de a pessoa digitar `valor` em `campo`. Voltar ao que a tela mostrava é não ter mexido. */
export function mexerNoPreco(v: VariacaoDoLote, m: PrecosMexidos, campo: CampoDePreco, valor: number, aliquota: number, impostoMudou: boolean): PrecosMexidos {
  const semEle: PrecosMexidos = { ...m };
  for (const irmao of DA_COMPRA.includes(campo) ? DA_COMPRA : DA_VENDA) delete semEle[irmao];
  // O mesmo campo de novo, com o mesmo valor: nada muda (o campo repete o valor ao perder o foco).
  if (precosDaLinha(v, m, aliquota, impostoMudou)[campo] === valor) return m;
  return precosDaLinha(v, semEle, aliquota, impostoMudou)[campo] === valor ? semEle : { ...semEle, [campo]: valor };
}

/** O preço numa tabela de preço. Vazio, ou igual ao gravado, não vai no envio. */
export function mexerNaTabela(v: VariacaoDoLote, m: PrecosMexidos, tabela: string, valor: number | null): PrecosMexidos {
  const { [tabela]: _tirado, ...resto } = m.group_prices ?? {};
  const gravado = v.groupPrices[tabela];
  const mexeu = valor !== null && (gravado ? valor !== arredondar(gravado.valor) : valor !== 0);
  const group_prices = mexeu ? { ...resto, [tabela]: valor } : resto;
  const { group_prices: _antes, ...precos } = m;
  return Object.keys(group_prices).length > 0 ? { ...precos, group_prices } : precos;
}

export const quantosPrecos = (m: PrecosMexidos) =>
  [...DA_COMPRA, ...DA_VENDA].filter((c) => m[c] !== undefined).length + Object.keys(m.group_prices ?? {}).length;
