// URL do CSV de um relatório: a mesma rota da tela, os filtros e a ordem atuais, e `formato=csv`.
export function urlDoCsv(url: string, filtros: Record<string, string | number | null | undefined>): string {
  const qs = new URLSearchParams({ tela: 'nova' });
  for (const [chave, valor] of Object.entries(filtros)) {
    if (valor !== null && valor !== undefined && valor !== '') qs.set(chave, String(valor));
  }
  qs.set('formato', 'csv');

  return `${url}?${qs.toString()}`;
}
