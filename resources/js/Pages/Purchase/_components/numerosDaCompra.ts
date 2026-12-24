// Números da compra no formato que o servidor lê sem erro (US-ESTOQUE-006).
//
// O formulário vai como FormData, então todo número vira texto. O `num_uf` do servidor lê "ponto + 3
// dígitos" como milhar: um custo de 21.375 (22,50 com 5% de desconto) era gravado como 21375, e a
// quantidade 2.125 como 2125. `paraNumUf` manda com vírgula decimal e sem separador de milhar.
import { paraNumUf } from '@/Lib/numberPtBR';

/** Casas das colunas de quantidade e custo da compra no banco. */
export const CASAS_DA_COMPRA = 4;

const CAMPOS_DA_LINHA = [
  'quantity',
  'pp_without_discount',
  'discount_percent',
  'purchase_price',
  'purchase_price_inc_tax',
  'item_tax',
] as const;

type CampoDaLinha = (typeof CAMPOS_DA_LINHA)[number];

const texto = (valor: unknown) => paraNumUf(Number(valor) || 0, CASAS_DA_COMPRA);

/** A linha da compra com quantidade, custos, desconto e imposto prontos para o servidor. */
export function linhaDaCompraParaServidor<T extends Record<CampoDaLinha, number>>(
  linha: T
): Omit<T, CampoDaLinha> & Record<CampoDaLinha, string> {
  const numeros = Object.fromEntries(CAMPOS_DA_LINHA.map((c) => [c, texto(linha[c])])) as Record<CampoDaLinha, string>;
  return { ...linha, ...numeros };
}

/**
 * Desconto, imposto, frete e totais. O câmbio (`exchange_rate`) fica de fora: o servidor o usa cru na
 * conta, sem passar pelo `num_uf`.
 */
export function valoresDaCompraParaServidor(
  dados: { discount_amount: number; tax_amount: number; shipping_charges: number },
  totais: { subtotal: number; final: number }
) {
  return {
    discount_amount: texto(dados.discount_amount),
    tax_amount: texto(dados.tax_amount),
    shipping_charges: texto(dados.shipping_charges),
    total_before_tax: texto(totais.subtotal),
    final_total: texto(totais.final),
  };
}
