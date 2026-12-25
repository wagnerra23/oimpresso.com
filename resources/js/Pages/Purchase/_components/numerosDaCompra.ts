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
