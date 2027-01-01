// O que a venda reaberta já tem gravado e a V3 não edita: embalagem, despesas, imposto do pedido, pontos e
// arredondamento (UC-V457). Antes o total saía só de itens, desconto e frete, e salvar o orçamento da tela
// antiga sem mexer em nada baixava o total.
//
// ⚠️ TIER 0 — VALOR. A conta é a do `pos.js::calculate_billing_details`:
//   total = itens + imposto((itens − desconto − pontos) × taxa) − desconto − pontos + frete + embalagem + despesas
// e o arredondamento por último. Sem mudança na tela, o total gravado volta igual, sem refazer a conta.
import { fmtBR, parseBR, submitSafe } from './numeros';

export type ValoresGravados = {
  /** `transactions.final_total` e `round_off_amount` como estão no banco. */
  total: number;
  arredondamento: number;
  /** Imposto do pedido (`tax_id`), com a taxa do cadastro em %. */
  imposto: { nome: string; taxa: number } | null;
  /** Só com tipo de serviço, como no Blade; 'percent' é % da soma dos itens. */
  embalagem: { tipo: 'fixed' | 'percent'; valor: number } | null;
  despesas: { nome: string; valor: number }[];
  /** Desconto por pontos resgatados (`rp_redeemed_amount`). */
  pontos: number;
  /** ICMS ST da nota (`icms_st_valor`). O servidor refaz a conta e recusa se os itens mudaram o imposto. */
  icmsSt: number;
};

/** O que a venda tem numa linha e a V3 não mostra. Volta no envio como estava. */
export type LinhaGravada = {
  unitarioComImposto: number;
  garantiaId: number | null;
  atendenteId: number | null;
  quantidadeSecundaria: number;
};

export type LinhaDoResumo = { rotulo: string; valor: number };

/** `linhas` = quantos itens: cada um pode ter meio centavo de arredondamento na venda gravada antes do UC-V465. */
export type ContaDaVenda = { subtotal: number; desconto: number; frete: number; /** Acréscimo da venda, que a tela edita (UC-V477). */ acrescimo?: number; linhas?: number };

/** Cada valor gravado como linha do fechamento, com o sinal com que entra no total. */
function partes(g: ValoresGravados, c: ContaDaVenda): { imposto: number; linhas: LinhaDoResumo[] } {
  const imposto = g.imposto ? ((c.subtotal - c.desconto - g.pontos) * g.imposto.taxa) / 100 : 0;
  const embalagem = !g.embalagem ? 0 : g.embalagem.tipo === 'percent' ? (c.subtotal * g.embalagem.valor) / 100 : g.embalagem.valor;
  return {
    imposto,
    linhas: [
      { rotulo: 'Embalagem', valor: embalagem },
      ...g.despesas.map((d) => ({ rotulo: d.nome || 'Despesa extra', valor: d.valor })),
      { rotulo: 'ICMS ST', valor: g.icmsSt },
      { rotulo: 'Pontos resgatados', valor: -g.pontos },
    ].filter((l) => l.valor !== 0),
  };
}

function semArredondar(g: ValoresGravados, c: ContaDaVenda): number {
  const p = partes(g, c);
  return c.subtotal - c.desconto + c.frete + (c.acrescimo ?? 0) + p.imposto + p.linhas.reduce((s, l) => s + l.valor, 0);
}

export type TotalGravado = {
  total: number;
  arredondamento: number;
  imposto: number;
  linhas: LinhaDoResumo[];
};

/**
 * Total da venda reaberta. `inicial` é a conta com o que veio do banco; `agora`, com o que está na tela.
 * A diferença que o total gravado tinha e nenhuma parte explica continua (e aparece no fechamento): a tela
 * não apaga nem conserta sozinha um valor que não entende.
 */
export function totalComGravados(
  g: ValoresGravados,
  inicial: ContaDaVenda,
  agora: ContaDaVenda,
  arredondar: (total: number) => { total: number; diferenca: number },
): TotalGravado {
  const antes = semArredondar(g, inicial);
  const depois = semArredondar(g, agora);
  const p = partes(g, agora);
  // Menos de 1 centavo é o arredondamento da própria conta de 2 casas, não um valor.
  const sobra = submitSafe(g.total - g.arredondamento - antes);
  // A venda gravada antes do UC-V465 arredondava só a soma: até meio centavo por linha é isso, não outro valor.
  const deCentavo = (inicial.linhas ?? 0) > 1 && Math.abs(sobra) <= 0.005 * ((inicial.linhas ?? 0) + 1);
  const linhas = Math.abs(sobra) >= 0.01 ? [...p.linhas, { rotulo: deCentavo ? 'Arredondamento das linhas' : 'Outros valores já gravados', valor: sobra }] : p.linhas;
  if (Math.abs(depois - antes) < 0.005) {
    return { total: g.total, arredondamento: g.arredondamento, imposto: submitSafe(p.imposto), linhas };
  }
  const r = arredondar(submitSafe(Math.max(depois + (Math.abs(sobra) >= 0.01 && !deCentavo ? sobra : 0), 0)));
  return { total: r.total, arredondamento: r.diferenca, imposto: submitSafe(p.imposto), linhas: deCentavo ? p.linhas : linhas };
}

/** "+ 12,50" ou "− 5,00", como as outras linhas do fechamento. */
export function comSinal(v: number): string {
  return `${v < 0 ? '−' : '+'} ${fmtBR(Math.abs(v))}`;
}

/** Mesmo número, escrito como for ("5", "5,00"): a pessoa não mudou o campo. */
export function mesmoNumero(a: string, b: string): boolean {
  return Math.abs(parseBR(a) - parseBR(b)) < 1e-9;
}
