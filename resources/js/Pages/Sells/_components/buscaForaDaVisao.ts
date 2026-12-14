// Quantas linhas que a busca trouxe a visão salva está escondendo (UC-SIDX-10).
// Só conta com busca ativa e visão diferente de "Todas"; respeita o filtro de origem, que é
// escolha explícita de quem usa a tela.
export function contarForaDaVisao<T extends { source?: string | null }>(
  linhas: T[],
  filtroDaVisao: (l: T) => boolean,
  opcoes: { buscando: boolean; visaoId: string; origem: string },
): number {
  if (!opcoes.buscando || opcoes.visaoId === 'todas') return 0;
  return linhas.filter(
    (l) => !filtroDaVisao(l) && (!opcoes.origem || (l.source ?? 'balcao') === opcoes.origem),
  ).length;
}
