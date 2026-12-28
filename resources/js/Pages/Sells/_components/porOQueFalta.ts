/** A linha que o atalho preenche: a que está em zero, ou a nova (a próxima depois da última). */
export function linhaDoQueFalta(pagamentos: { amount: number | string; method: string }[], falta: number): number {
  const vazia = falta > 0 ? pagamentos.findIndex((p) => !(Number(p.amount) > 0) && p.method !== 'advance') : -1;
  return vazia >= 0 ? vazia : pagamentos.length;
}

/**
 * O total mudou, e o valor desta linha veio do atalho: ela continua pagando o que falta (UC-VLOJ-804). Sem isto, tirar a peça de
 * 50,00 e pôr outra de 90,00 deixava os 50,00 na linha e abria uma venda a prazo que ninguém pediu. As outras linhas não mudam.
 */
export function acompanharOTotal<P extends { amount: number | string }>(pagamentos: P[], linha: number, aPagar: number): P[] {
  if (!pagamentos[linha]) return pagamentos;
  const outras = pagamentos.reduce((soma, p, i) => (i === linha ? soma : soma + Math.round((Number(p.amount) || 0) * 100)), 0);
  const valor = Math.max(0, Math.round(aPagar * 100) - outras) / 100;
  return Number(pagamentos[linha].amount) === valor ? pagamentos : pagamentos.map((p, i) => (i === linha ? { ...p, amount: valor } : p));
}

/**
 * Põe o que falta da venda na forma escolhida (UC-VLOJ-795): na linha que ainda está em zero, se houver uma, ou numa linha nova. Antes o
 * atalho sempre abria o "Pagamento 2" e deixava o 1 vazio na tela. O crédito da cliente (`advance`) não muda de forma.
 */
export function porOQueFalta<P extends { amount: number | string; method: string }>(pagamentos: P[], falta: number, metodo: string): P[] {
  const linha = linhaDoQueFalta(pagamentos, falta);
  if (linha < pagamentos.length) return pagamentos.map((p, i) => (i === linha ? { ...p, amount: falta, method: metodo } : p));
  return [...pagamentos, { amount: falta, method: metodo, paid_on: '', account_id: null, note: '' } as unknown as P];
}
