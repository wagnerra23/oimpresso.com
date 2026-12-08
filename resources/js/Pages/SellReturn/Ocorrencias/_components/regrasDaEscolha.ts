// Regras puras da escolha financeira da devolução (onda 3), fora do componente para o
// fast refresh (react-refresh/only-export-components).

import type { Escolha, SituacaoFinanceira } from './EscolhaFinanceira';

/** A escolha está completa para enviar? (Parcela pede vencimento; estorno pede autorização.) */
export function escolhaCompleta(e: Escolha): boolean {
  if (!e.opcao) return false;
  if (e.opcao === 'parcela') return /^\d{4}-\d{2}-\d{2}$/.test(e.vencimento) && e.forma !== '';
  if (e.opcao === 'estorno') return e.autorizacao.trim() !== '';
  return true;
}

/** Escolha inicial: a primeira opção liberada pelo servidor, vencimento em 7 dias. */
export function escolhaInicial(s: SituacaoFinanceira): Escolha {
  const em7 = new Date();
  em7.setDate(em7.getDate() + 7);
  return { opcao: s.padrao, forma: s.sem_nota ? 'acerto' : 'pix', vencimento: em7.toISOString().slice(0, 10), autorizacao: '' };
}
