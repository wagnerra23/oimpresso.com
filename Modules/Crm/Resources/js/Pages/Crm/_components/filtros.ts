// Filtros da URL das telas do CRM — conta o que está ligado, para o contador do cartão "Filtros"
// e para decidir se o estado vazio oferece "Limpar filtros" (onda F de usabilidade, 2026-12-14).

/** Quantos dos `campos` estão preenchidos nos filtros da URL. */
export function contarFiltros(filtros: Record<string, string | undefined>, campos: string[]): number {
  return campos.filter((c) => !!filtros[c]).length;
}
