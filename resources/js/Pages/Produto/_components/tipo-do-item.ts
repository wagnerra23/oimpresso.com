// Tipo do item do cadastro de produto (`products.tipo_item`): o que o item é para a empresa.
// Não é o tipo do cadastro (único, variável, composição) nem a natureza fiscal. A mesma lista de
// App\Domain\Produto\TipoDoItem::OPCOES. Arquivo próprio para os componentes exportarem só componente.

export type TipoDoItem = 'produto' | 'servico' | 'materia_prima' | 'uso_consumo' | 'patrimonio';

export const TIPOS_DO_ITEM: ReadonlyArray<readonly [TipoDoItem, string]> = [
  ['produto', 'Produto'],
  ['servico', 'Serviço'],
  ['materia_prima', 'Matéria-prima'],
  ['uso_consumo', 'Uso e consumo'],
  ['patrimonio', 'Patrimônio'],
];

/** O valor do seletor para "não informado": o Select não aceita item com valor vazio. */
export const SEM_TIPO_DO_ITEM = 'nao_informado';

/** Nome na tela; vazio ou fora da lista = "Não informado". */
export function nomeDoTipoDoItem(valor: string | null | undefined): string {
  return TIPOS_DO_ITEM.find(([v]) => v === valor)?.[1] ?? 'Não informado';
}

/** Como o tipo veio do sistema antigo (Delphi), só leitura. */
export interface TipoDeOrigem {
  nome: string | null;
  modelo: string | null;
}

/** "Serviço (modelo PRODUTO)": o nome e o modelo como estavam lá, sem tradução. */
export function textoDaOrigem(origem: TipoDeOrigem | null | undefined): string | null {
  if (!origem) return null;
  if (origem.nome && origem.modelo) return `${origem.nome} (modelo ${origem.modelo})`;
  return origem.nome ?? (origem.modelo ? `modelo ${origem.modelo}` : null);
}
