// Números da compra no formato que o servidor lê sem erro (US-ESTOQUE-006).
//
// O formulário vai como FormData, então todo número vira texto. O `num_uf` do servidor lê "ponto + 3
// dígitos" como milhar: um custo de 21.375 (22,50 com 5% de desconto) era gravado como 21375, e a
// quantidade 2.125 como 2125. `paraNumUf` manda com vírgula decimal e sem separador de milhar.
import { paraNumUf } from '@/Lib/numberPtBR';

/** Casas das colunas de quantidade e custo da compra no banco. */
export const CASAS_DA_COMPRA = 4;

/**
 * Na edição o número já gravado vai e volta: sai do banco dividido pelo câmbio e volta multiplicado. Com 4 casas,
 * salvar sem mexer mudava o custo (UC-PUREDT-11).
 */
export const CASAS_DA_EDICAO = 12;

const CAMPOS_DA_LINHA = [
  'quantity',
  'pp_without_discount',
  'discount_percent',
  'purchase_price',
  'purchase_price_inc_tax',
  'item_tax',
] as const;

type CampoDaLinha = (typeof CAMPOS_DA_LINHA)[number];

const texto = (valor: unknown, casas = CASAS_DA_COMPRA) => paraNumUf(Number(valor) || 0, casas);

/** A linha da compra com quantidade, custos, desconto e imposto prontos para o servidor. */
export function linhaDaCompraParaServidor<T extends Record<CampoDaLinha, number>>(
  linha: T,
  casas = CASAS_DA_COMPRA
): Omit<T, CampoDaLinha> & Record<CampoDaLinha, string> {
  const numeros = Object.fromEntries(CAMPOS_DA_LINHA.map((c) => [c, texto(linha[c], casas)])) as Record<CampoDaLinha, string>;
  return { ...linha, ...numeros };
}

/** O custo que veio do cadastro ou do pedido, sempre em reais. Some quando a pessoa digita o preço. */
export interface CustoEmReais {
  pp_without_discount: number;
  item_tax: number;
}

/** Reais na moeda da compra. Sem câmbio digitado ainda, fica o valor em reais até ele chegar. */
export function naMoedaDaCompra(emReais: number, cambio: number): number {
  return cambio > 0 ? Math.round((emReais / cambio) * 10000) / 10000 : emReais;
}

type LinhaComCusto = { em_reais?: CustoEmReais; pp_without_discount: number; discount_percent: number; item_tax: number; purchase_price: number; purchase_price_inc_tax: number };

/** Valor digitado na moeda da compra, em reais. Sem câmbio, não há o que converter. */
export function digitadoEmReais(valor: number, cambio: number): number {
  return cambio > 0 ? Math.round(valor * cambio * 10000) / 10000 : valor;
}

/** A nota do fornecedor vem em reais e a tela passa para reais: o custo do cadastro volta exato; o digitado, vezes o câmbio. */
export function linhaDeVoltaAosReais<T extends LinhaComCusto>(linha: T, cambio: number): T {
  const custo = linha.em_reais ?? { pp_without_discount: digitadoEmReais(linha.pp_without_discount, cambio), item_tax: digitadoEmReais(linha.item_tax, cambio) };
  return { ...linhaPeloCambio({ ...linha, em_reais: custo }, 1), em_reais: undefined };
}

/** Refaz o preço da linha que ainda está com o custo do cadastro; a que a pessoa digitou não muda. */
export function linhaPeloCambio<T extends LinhaComCusto>(linha: T, cambio: number): T {
  if (!linha.em_reais) return linha;
  const base = naMoedaDaCompra(linha.em_reais.pp_without_discount, cambio);
  const imposto = naMoedaDaCompra(linha.em_reais.item_tax, cambio);
  const preco = base * (1 - (linha.discount_percent || 0) / 100);
  return { ...linha, pp_without_discount: base, item_tax: imposto, purchase_price: preco, purchase_price_inc_tax: preco + imposto };
}

/**
 * Desconto, imposto, frete e totais. O câmbio (`exchange_rate`) fica de fora: o servidor o usa cru na
 * conta, sem passar pelo `num_uf`.
 */
export function valoresDaCompraParaServidor(
  dados: { discount_amount: number; tax_amount: number; shipping_charges: number },
  totais: { subtotal: number; final: number },
  casas = CASAS_DA_COMPRA
) {
  return {
    discount_amount: texto(dados.discount_amount, casas),
    tax_amount: texto(dados.tax_amount, casas),
    shipping_charges: texto(dados.shipping_charges, casas),
    total_before_tax: texto(totais.subtotal, casas),
    final_total: texto(totais.final, casas),
  };
}
