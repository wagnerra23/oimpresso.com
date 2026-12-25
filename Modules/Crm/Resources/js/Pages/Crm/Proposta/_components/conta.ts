// A conta da proposta na tela é a mesma do servidor (OfertaService): cada linha arredonda a 2 casas e a opção soma as linhas.
// Serve só para mostrar enquanto a pessoa digita; quem grava recalcula tudo no servidor.

export interface Item { tabela_id: number | null; descricao: string; tipo: 'mensal' | 'unico'; loja: string; quantidade: number; preco: number; desconto_pct: number; horas: number | null }
export interface OpcaoEditada { nome: string; itens: Item[] }

const duas = (v: number) => Math.round((v + Number.EPSILON) * 100) / 100;
export const cheio = (i: Item) => duas(i.quantidade * i.preco);
export const totalDaLinha = (i: Item) => duas(cheio(i) * (1 - i.desconto_pct / 100));

export function contaDaOpcao(o: OpcaoEditada) {
  const soma = (tipo: Item['tipo']) => duas(o.itens.filter((i) => i.tipo === tipo).reduce((s, i) => s + totalDaLinha(i), 0));
  const bruto = duas(o.itens.reduce((s, i) => s + cheio(i), 0));
  const mensal = soma('mensal');
  const unico = soma('unico');
  return { mensal, unico, desconto: duas(bruto - mensal - unico), desconto_pct: bruto > 0 ? duas(((bruto - mensal - unico) * 100) / bruto) : 0, maior_linha: Math.max(0, ...o.itens.map((i) => i.desconto_pct)) };
}
