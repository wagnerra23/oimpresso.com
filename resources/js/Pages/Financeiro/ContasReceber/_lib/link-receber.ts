/**
 * UC-CRBX-01 — "Receber" de Contas a Receber abre o MESMO título na Visão Unificada, onde a baixa já
 * existe ("Recebi"). A tela não dá baixa (charter, Non-Goals): o link só leva até lá, com os filtros
 * que o Unificado já lê (`UnificadoController::parseFilters`): lente A receber, busca pelo número e o
 * intervalo de vencimento no próprio dia do título — sem isso, um título de outro mês ficaria fora do
 * período padrão (mês atual) e não apareceria.
 */
export function linkReceberNoUnificado(t: { numero: string | null; vencimento: string | null }): string {
  const q = new URLSearchParams({ lente: 'receber' });
  if (t.numero) q.set('busca', t.numero);
  if (t.vencimento) {
    q.set('data_inicio', t.vencimento);
    q.set('data_fim', t.vencimento);
  }
  return `/financeiro/unificado?${q.toString()}`;
}
