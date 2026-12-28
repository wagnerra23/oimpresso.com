// Contas dos cartões da carteira (/recurring-billing). Só exibição: nada aqui grava nem muda valor.
// Forma do protótipo `KpiStrip` (prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx).

/** Ticket médio do card MRR: MRR ÷ assinaturas que pagam. Teste grátis e cortesia não trazem receita e não dividem.
 *  Sem nenhuma, divide por 1, como o protótipo. */
export const ticketMedio = (mrr: number, pagantes: number): number => (mrr || 0) / Math.max(pagantes || 0, 1);

/** "3 assinaturas ativas, 1 em teste". Quem está em teste ainda não paga: aparece à parte. */
export const assinaturasAtivas = (ativas: number, emTeste: number): string => {
  const n = ativas - emTeste;
  return `${n} ${n === 1 ? 'assinatura ativa' : 'assinaturas ativas'}${emTeste > 0 ? `, ${emTeste} em teste` : ''}`;
};

/** 4º cartão "Retentando ou falhou": as duas situações que pedem ação. */
export const precisamDeAcao = (k: { failed_count: number; retrying_count: number }): number =>
  (k.failed_count || 0) + (k.retrying_count || 0);
