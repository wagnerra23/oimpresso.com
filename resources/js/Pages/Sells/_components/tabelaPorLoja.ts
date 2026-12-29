// Trocar a loja (Local) no caixa troca a tabela de preço para a daquela loja (M06, UC-VLOJ-55 e 56).
//
// A tela Blade antiga trocava (public/js/pos.js, `select_location_id`); a React ficava com a tabela da loja em que
// a venda abriu. Só decisão aqui, sem rede: a Create.tsx busca o preço novo em `/products/list` e aplica com
// `comPrecosNovos`. A regra é da empresa (`tabela_por_loja`); desligada, `tabelas` vem nula e nada muda.
//
// Preço que a vendedora digitou não muda: a linha guarda em `preco_tabela` o preço com que entrou, e só é
// recalculada enquanto o preço dela ainda é esse. Linha sem `preco_tabela` (rascunho antigo) também fica como está.

/** Loja → tabela de preço dela (nulo = preço de venda normal). Vem do servidor. */
export type TabelasPorLoja = Record<string, number | null>;

/** Prop `precoDaLoja` do Sells/Create; nula com as duas regras desligadas. */
export interface PrecoDaLojaProps {
  /** Nulo = regra `tabela_por_loja` desligada. */
  tabelaPorLoja: TabelasPorLoja | null;
  /** Regra `promocao_no_caixa`: a promoção é por loja e por cliente, então trocar um dos dois refaz o preço. */
  promocaoNoCaixa: boolean;
}

export interface LinhaComPreco {
  variation_id: number | null;
  unit_price: number;
  preco_tabela?: number;
  /** O preço é o combinado no pedido de venda (pedidoAEntregar.ts): trocar loja ou cliente não o refaz. */
  do_pedido?: unknown;
}

/** A tabela com que a venda fica na loja escolhida. Cliente com tabela própria continua na dele. */
export function tabelaDaLoja(
  tabelas: TabelasPorLoja | null | undefined,
  lojaId: number | null,
  atual: number | null,
  doCliente: number | null = null,
): number | null {
  if (!tabelas || lojaId === null) return atual;
  if (doCliente !== null) return doCliente;
  return tabelas[String(lojaId)] || null;
}

/** O preço da linha ainda é o que veio da tabela (ninguém digitou outro)? */
export function precoVeioDaTabela(linha: LinhaComPreco): boolean {
  return linha.preco_tabela !== undefined && Math.abs(Number(linha.unit_price) - linha.preco_tabela) < 0.005;
}

/** Marca as linhas que entram já com o preço da tabela (venda aberta por link ou por OS). */
export function marcarPrecoDaTabela<T extends LinhaComPreco>(linhas: T[]): T[] {
  return linhas.map((l) => (l.do_pedido ? l : { ...l, preco_tabela: l.unit_price }));
}

/** Aplica os preços novos (variação → preço) nas linhas da tabela; `semPreco` conta as que a busca não achou. */
export function comPrecosNovos<T extends LinhaComPreco>(linhas: T[], novos: Map<number, number>): { linhas: T[]; semPreco: number } {
  let semPreco = 0;
  const saida = linhas.map((l) => {
    if (l.variation_id === null || !precoVeioDaTabela(l)) return l;
    const preco = novos.get(l.variation_id);
    if (preco === undefined || !Number.isFinite(preco)) {
      semPreco++;
      return l;
    }
    return { ...l, unit_price: preco, preco_tabela: preco };
  });
  return { linhas: saida, semPreco };
}
