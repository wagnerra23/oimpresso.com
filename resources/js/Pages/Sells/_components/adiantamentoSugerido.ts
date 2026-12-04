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

/**
 * Crédito abatido sozinho ao escolher o cliente (P-011, decisão [W] verificada em 2026-10-23:
 * o abatimento é automático e recusar é a exceção). É o menor entre o crédito e o total da
 * venda, e acompanha o total. Com "Não usar o crédito", é zero e o crédito fica intacto.
 */
export function creditoAbatido(credito: number, totalVenda: number, usar: boolean): number {
  return usar ? adiantamentoSugerido(credito, totalVenda, 0) : 0;
}

/**
 * Linha de pagamento "Adiantamento" que leva o crédito abatido para o servidor. Vai na frente
 * dos pagamentos que a pessoa lançou; sem abatimento, não há linha.
 */
export function linhaDoCredito(
  abatido: number,
  paidOn: string,
): { amount: number; method: 'advance'; paid_on: string; account_id: null; note: string } | null {
  if (!(abatido > 0)) return null;

  return { amount: abatido, method: 'advance', paid_on: paidOn, account_id: null, note: 'Crédito do cliente abatido na venda' };
}

/** `balance` chega do servidor como string MySQL ("385.8000") ou número; vazio vale 0. */
export function creditoDoCliente(balance: number | string | null | undefined): number {
  const n = typeof balance === 'number' ? balance : Number.parseFloat(String(balance ?? ''));

  return Number.isFinite(n) && n > 0 ? n : 0;
}
