// Busca + filtro de tipo da lista de Categorias (UC-CAT-06). Só organiza o que já veio do
// servidor — nada é gravado nem recalculado.

export type TipoCategoria = 'receita' | 'despesa' | 'ambos';
export type FiltroTipo = 'todos' | TipoCategoria;

/**
 * "Ambos" aparece tanto em Receita quanto em Despesa, porque a categoria serve aos dois lados.
 * A busca casa o nome sem diferenciar maiúscula/minúscula.
 */
export function filtrarCategorias<T extends { nome: string; tipo: TipoCategoria }>(
  lista: T[],
  busca: string,
  tipo: FiltroTipo,
): T[] {
  const q = busca.trim().toLocaleLowerCase('pt-BR');
  return lista.filter((c) => {
    if (tipo !== 'todos' && c.tipo !== tipo && c.tipo !== 'ambos') return false;
    return !q || c.nome.toLocaleLowerCase('pt-BR').includes(q);
  });
}
