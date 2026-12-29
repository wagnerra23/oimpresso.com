// Despesas adicionais da compra (`additional_expense_key_1..4` / `additional_expense_value_1..4`).
//
// São colunas do sistema base e entram no total da compra (public/js/purchase.js). A compra
// importada do Delphi grava ali as "outras despesas" da nota (decisão 2 de
// memory/decisions/proposals/2026-12-16-compra-importada-impostos-no-total-decisao-w.md).
import { paraNumUf } from '@/Lib/numberPtBR';
import { CASAS_DA_EDICAO } from './numerosDaCompra';

/** Uma das 4 despesas adicionais da compra. */
export interface AdditionalExpense {
  key: string | null;
  value: number;
}

/**
 * Campos `additional_expense_key_N` / `additional_expense_value_N` (N = 1..4) do formulário.
 *
 * A tela devolve as 4 posições como vieram, mesmo vazias (UC-PUREDT-09). O valor vai com vírgula e sem
 * arredondar: numa compra com câmbio ele sai dividido e o servidor multiplica de volta (UC-PUREDT-11).
 */
export function camposDespesasAdicionais(despesas: AdditionalExpense[] | undefined) {
  const campos: Record<string, string> = {};
  for (let n = 1; n <= 4; n++) {
    const d = despesas?.[n - 1];
    campos[`additional_expense_key_${n}`] = d?.key ?? '';
    campos[`additional_expense_value_${n}`] = paraNumUf(Number(d?.value) || 0, CASAS_DA_EDICAO);
  }
  return campos;
}

/** Soma das despesas adicionais que entram no total da compra. */
export function somaDespesasAdicionais(despesas: AdditionalExpense[] | undefined): number {
  return (despesas ?? []).reduce((acc, d) => acc + (Number(d?.value) || 0), 0);
}
