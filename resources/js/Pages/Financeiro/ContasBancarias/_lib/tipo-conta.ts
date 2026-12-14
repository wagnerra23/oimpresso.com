/**
 * Caixa e cartão de crédito nunca emitem boleto: na lista de contas não cabe aviso de Gateways nem de
 * dados faltando (UC-CTB-18). O tipo vem do cadastro da conta (`account_types`, nome livre por
 * empresa), por isso a comparação ignora acento e maiúsculas; a conta-mãe do caixa do PDV vem
 * marcada com `tipo_conta='caixa'`.
 */
export function naoEmiteBoleto(account: { tipo: string | null; tipo_conta: string | null }): boolean {
  if (account.tipo_conta === 'caixa') return true;
  const tipo = (account.tipo ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();
  return /^(caixa|cartao)\b/.test(tipo);
}
