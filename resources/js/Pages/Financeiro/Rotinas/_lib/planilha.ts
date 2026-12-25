export interface Quadro { colunas: string[]; linhas: string[][]; resumo: [string, string][] }

/** O quadro como planilha: ponto e vírgula, que o Excel daqui abre direto. O que começa como fórmula vai como texto. */
export function planilha(p: Quadro): string {
  const celula = (v: string) => `"${(/^[=+\-@\t]/.test(v) ? `'${v}` : v).replaceAll('"', '""')}"`;
  return `\uFEFF${[p.colunas, ...p.linhas, [], ...p.resumo].map((l) => l.map(celula).join(';')).join('\r\n')}`;
}
