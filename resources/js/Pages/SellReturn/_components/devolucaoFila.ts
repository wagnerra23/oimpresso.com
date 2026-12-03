// Fila de vendas de uma mesma devolução (pedido [W] 2026-11-24: várias vendas do mesmo
// cliente numa devolução só). Cada venda tem a sua ocorrência; a fila só diz ao registro
// (SellReturn/Ocorrencias/Registrar) qual venda abrir depois de concluir.
// Não carrega valor nenhum: só ids, que o servidor escopa pelo business da sessão.

/**
 * Endereço do registro: a primeira venda abre, as demais seguem em `?fila=`. O registro é o das
 * ocorrências (ADR 0465, onda 1 passo 4); `/sell-return/add/{venda}` só redireciona para ele.
 */
export function urlDoRegistro(ids: number[], base = '/vendas/devolucoes/venda'): string {
  const [primeira, ...resto] = ids;
  return resto.length ? `${base}/${primeira}?fila=${resto.join(',')}` : `${base}/${primeira}`;
}

/** Ids que ainda faltam, lidos do `?fila=` da URL. Ignora o que não é inteiro positivo. */
export function lerFila(search: string): number[] {
  const valor = new URLSearchParams(search).get('fila') ?? '';
  return valor
    .split(',')
    .map((p) => Number(p.trim()))
    .filter((n) => Number.isInteger(n) && n > 0);
}
