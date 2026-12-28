// A compra lida da foto: o que a pessoa confere e o corpo de POST /loja/ia/compra/gravar.
export interface ItemLido {
  descricao: string; referencia: string | null; codigo_barras: string | null; tamanho: string | null; cor: string | null;
  quantidade: number | null; custo: number | null; peca: { variation_id: number; nome: string } | null;
}
export interface CompraLida { fornecedor: string | null; contact_id: number | null; numero: string | null; total: number | null; itens: ItemLido[] }

const centavos = (v: number) => Math.round(v * 100) / 100;
export const totalDaCompra = (itens: ItemLido[]) => centavos(itens.reduce((s, i) => s + (i.quantidade ?? 0) * (i.custo ?? 0), 0));

/** O que falta para gravar, ou nulo. A diferença para o total do papel é aviso, não trava: frete e desconto existem. */
export function problemaDaCompra(contactId: number | null, lojaId: number | null, itens: ItemLido[]): string | null {
  if (itens.length === 0) return 'Não há item para gravar.';
  if (!contactId) return 'Escolha o fornecedor.';
  if (!lojaId) return 'Escolha a loja.';
  if (itens.some((i) => i.peca === null)) return 'Escolha a peça de cada linha, ou tire a linha.';
  if (itens.some((i) => !i.quantidade)) return 'Preencha a quantidade de cada linha.';
  if (itens.some((i) => !i.custo)) return 'Preencha o custo de cada linha.';
  return null;
}

/** `chave` é a da foto lida: clicar duas vezes grava uma compra só. `mesmoAssim` = a pessoa viu que o número já existe. */
export const corpoDaCompra = (contactId: number, lojaId: number, numero: string, itens: ItemLido[], chave = '', mesmoAssim = false) => ({
  contact_id: contactId, location_id: lojaId, numero, ...(chave ? { chave } : {}), ...(mesmoAssim ? { confirmar_repetida: true } : {}),
  itens: itens.map((i) => ({ variation_id: i.peca?.variation_id, quantidade: i.quantidade, custo: i.custo })),
});
