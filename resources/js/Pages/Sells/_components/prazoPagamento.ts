// Prazo de recebimento na coluna Pagamento da lista de vendas (Sells/Index).
//
// [L] 2026-12-17: a pílula compacta mostrava "● —" (em dia, sem prazo) e "-5d", que não diziam
// nada. Agora o rótulo vai por extenso e a pílula só aparece quando há vencimento a mostrar.
// O `sla_kind`/`days_to_due` vêm do SellController (fresh | warning | overdue | paid).

export type SlaKind = 'fresh' | 'warning' | 'overdue' | 'paid';

/** Rótulo curto da pílula de prazo. */
export function slaShort(kind: SlaKind, days: number | null): string {
  if (kind === 'paid') return 'paga';
  if (days == null) return 'sem prazo';
  if (kind === 'overdue' || days < 0) return `atrasada ${Math.abs(days)}d`;
  if (days === 0) return 'vence hoje';
  return `vence em ${days}d`;
}

/**
 * A pílula de prazo só aparece quando há vencimento a mostrar: venda paga (a coluna Status já
 * diz) e venda sem prazo (era o "● —") ficam sem pílula.
 */
export function temPrazoAMostrar(row: { sla_kind: SlaKind; days_to_due: number | null }): boolean {
  return row.sla_kind !== 'paid' && row.days_to_due != null;
}
