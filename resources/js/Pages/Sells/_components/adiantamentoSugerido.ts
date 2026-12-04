/**
 * Quanto do crédito do cliente (saldo de Adiantamento) entra num pagamento "Adiantamento".
 *
 * Ao escolher a forma "Adiantamento" na venda, o valor já vem preenchido com o menor entre:
 * - o crédito do cliente (`contacts.balance`: vale-troca, adiantamento já pago);
 * - o que falta receber da venda, sem contar este pagamento.
 * A pessoa pode alterar o valor; o servidor recusa o que passar do crédito.
 *
 * Valor (regra mestre): conta em centavos inteiros e devolve com 2 casas, para não mandar float
 * ambíguo ao parser pt-BR do servidor (incidente 2026-06-05, `num_uf`).
 */
export function adiantamentoSugerido(credito: number, totalVenda: number, pagoEmOutrasFormas: number): number {
  const centavos = (n: number) => (Number.isFinite(n) ? Math.round(n * 100) : 0);
  const falta = Math.max(centavos(totalVenda) - centavos(pagoEmOutrasFormas), 0);
  const disponivel = Math.max(centavos(credito), 0);

  return Math.min(disponivel, falta) / 100;
}

/** `balance` chega do servidor como string MySQL ("385.8000") ou número; vazio vale 0. */
export function creditoDoCliente(balance: number | string | null | undefined): number {
  const n = typeof balance === 'number' ? balance : Number.parseFloat(String(balance ?? ''));

  return Number.isFinite(n) && n > 0 ? n : 0;
}
