import { hojeLocal } from '@/Lib/datetime-br';

/** US-FIN-099: só a conta a receber, em aberto e já vencida pode ser dada como perda. O servidor confere de novo. */
export function podeDarComoPerda(l: { kind: 'receivable' | 'payable'; status: string; valor_aberto: number; vencimento: string }, hoje = hojeLocal()): boolean {
  return l.kind === 'receivable' && l.status !== 'recebido' && l.valor_aberto > 0 && l.vencimento < hoje;
}
