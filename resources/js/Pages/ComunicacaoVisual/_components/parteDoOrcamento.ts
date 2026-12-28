/**
 * Quanto custa aceitar só estas peças (US-COMVIS-030). É a MESMA conta de
 * `VersoesDoOrcamento::totaisDaParte` (PHP), em centavos inteiros: desconto na proporção de material + acabamento;
 * adicionais, instalação e entrega ficam inteiros. O servidor confere com este total antes de gravar.
 */
export interface OrcamentoDoCliente {
  itens: { id?: number; subtotal: number; valor_acabamentos?: number }[];
  desconto: number;
  extras: number;
  custo_instalacao: number;
  custo_entrega: number;
}
const cent = (v: number | undefined) => Math.round((v ?? 0) * 100);

export function totaisDaParte(o: OrcamentoDoCliente, ids: ReadonlySet<number>) {
  const dentro = o.itens.filter((i) => i.id != null && ids.has(i.id));
  const soma = (l: typeof o.itens, c: 'subtotal' | 'valor_acabamentos') => l.reduce((s, i) => s + cent(i[c]), 0);
  const subtotal = soma(dentro, 'subtotal');
  const acabamentos = soma(dentro, 'valor_acabamentos');
  const base = soma(o.itens, 'subtotal') + soma(o.itens, 'valor_acabamentos');
  const desconto = base > 0 ? Math.floor((2 * cent(o.desconto) * (subtotal + acabamentos) + base) / (2 * base)) : 0;
  const total = subtotal + acabamentos - desconto + cent(o.extras) + cent(o.custo_instalacao) + cent(o.custo_entrega);
  return { subtotal: subtotal / 100, acabamentos: acabamentos / 100, desconto: desconto / 100, total: total / 100 };
}
