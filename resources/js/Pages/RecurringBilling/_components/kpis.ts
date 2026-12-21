// Contas dos cartões da carteira (/recurring-billing). Só exibição: nada aqui grava nem muda valor.
// Forma do protótipo `KpiStrip` (prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx).

/** Ticket médio do card MRR: MRR ÷ assinaturas ativas. O presenter usa o mesmo conjunto para os
 *  dois (active/trialing/past_due). Sem ativas, divide por 1, como o protótipo. */
export const ticketMedio = (mrr: number, ativas: number): number => (mrr || 0) / Math.max(ativas || 0, 1);

/** 4º cartão "Retentando ou falhou": as duas situações que pedem ação. */
export const precisamDeAcao = (k: { failed_count: number; retrying_count: number }): number =>
  (k.failed_count || 0) + (k.retrying_count || 0);
