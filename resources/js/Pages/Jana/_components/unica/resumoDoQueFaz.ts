// O resumo de "O que ela faz sozinha" em Ajustes (FazSozinha.tsx), fora do componente para o Fast Refresh.
import type { DegrauDoTipo } from './motor';

/** A linha de baixo da seção: como está hoje, sem abrir. */
export function resumoDoQueFazSozinha(degraus: DegrauDoTipo[]): string {
  const sozinha = degraus.filter((d) => d.degrau !== 'cada_um').length;
  if (sozinha === 0) return 'Hoje ela sempre pergunta antes';
  return sozinha === 1 ? '1 tipo de trabalho sem perguntar um a um' : `${sozinha} tipos de trabalho sem perguntar um a um`;
}
