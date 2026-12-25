/**
 * Põe o que falta da venda na forma escolhida (UC-VLOJ-795): na linha que ainda está em zero, se houver uma, ou numa linha nova. Antes o
 * atalho sempre abria o "Pagamento 2" e deixava o 1 vazio na tela. O crédito da cliente (`advance`) não muda de forma.
 */
export function porOQueFalta<P extends { amount: number | string; method: string }>(pagamentos: P[], falta: number, metodo: string): P[] {
  const vazia = falta > 0 ? pagamentos.findIndex((p) => !(Number(p.amount) > 0) && p.method !== 'advance') : -1;
  if (vazia >= 0) return pagamentos.map((p, i) => (i === vazia ? { ...p, amount: falta, method: metodo } : p));
  return [...pagamentos, { amount: falta, method: metodo, paid_on: '', account_id: null, note: '' } as unknown as P];
}
