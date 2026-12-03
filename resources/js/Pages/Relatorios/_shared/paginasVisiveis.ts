// Quais números de página a paginação dos relatórios mostra. Mesma regra do `Pagination` do
// Design System: até 7 páginas mostra todas; acima disso, 1 … vizinhas da atual … última.
export type ItemDePagina = number | '…';

export function paginasVisiveis(atual: number, ultima: number): ItemDePagina[] {
  if (ultima <= 7) return Array.from({ length: ultima }, (_, i) => i + 1);
  const itens: ItemDePagina[] = [1];
  const de = Math.max(2, atual - 1);
  const ate = Math.min(ultima - 1, atual + 1);
  if (de > 2) itens.push('…');
  for (let p = de; p <= ate; p++) itens.push(p);
  if (ate < ultima - 1) itens.push('…');
  itens.push(ultima);
  return itens;
}
