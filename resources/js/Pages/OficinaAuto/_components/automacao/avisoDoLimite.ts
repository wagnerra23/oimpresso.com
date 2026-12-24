// Por que a IA está parada nesta empresa. Quem decide é o servidor; aqui só se explica antes do clique.
import type { LimiteDaIa } from '@/Hooks/useLimiteDaIa';

export function avisoDoLimite(ia: LimiteDaIa): string | null {
  if (!ia.parada) return null;
  return ia.franquia === null ? 'A sua empresa ainda não tem limite de IA definido. Fale com o suporte do oimpresso.' : 'O limite de IA deste mês acabou. Volta no dia 1º.';
}
