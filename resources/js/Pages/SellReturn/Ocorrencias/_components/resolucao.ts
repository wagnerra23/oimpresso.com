// Onda 4 · resolução por item do registro de devolução de venda (protótipo Devolução V3.2, `RS`).
// Regras puras, fora dos componentes para o fast refresh (react-refresh/only-export-components).
//
// REGRA MESTRE: estas contas são PRÉVIA. O servidor (OcorrenciaDevolucaoVenda::montarRascunho)
// refaz tudo com as linhas travadas; a tela mostra a divergência quando o total não bate.
//   devolver  valor = quantidade × (preço − abatido por unidade)        (A2: preço que sobrou)
//   abater    base  = saldo × (preço − abatido por unidade)             (A1: sobre o que sobrou)
//             valor = arred(base × % ÷ 100)
//   refazer   não tira valor da venda; "referência" = quantidade × preço

// `nao_entra` não vai ao servidor (o item fica de fora); o Select do DS não aceita valor vazio.
export type Resolucao = 'nao_entra' | 'devolver' | 'refazer' | 'abater';

export const RESOLUCOES: { valor: Resolucao; rotulo: string; dica: string }[] = [
  { valor: 'nao_entra', rotulo: 'Não entra', dica: '' },
  { valor: 'devolver', rotulo: 'Devolver', dica: 'Volta ao estoque · NF-e de devolução' },
  { valor: 'refazer', rotulo: 'Refazer', dica: 'Fica com o cliente · OS de retrabalho' },
  { valor: 'abater', rotulo: 'Abater', dica: 'Fica com o cliente · Nota de Crédito' },
];

/** O abatimento sem NF-e 55 não gera documento fiscal: a dica muda. */
export function dicaDaResolucao(r: Resolucao, abatimentoSoFinanceiro: boolean): string {
  if (r === 'abater' && abatimentoSoFinanceiro) return 'Fica com o cliente · abatimento só no financeiro';
  return RESOLUCOES.find((x) => x.valor === r)?.dica ?? '';
}

export const PERCENTUAL_PADRAO = '10';

const arred = (n: number, casas = 2): number => {
  const f = 10 ** casas;
  return Math.round((n + Number.EPSILON) * f) / f;
};

/** Preço que sobrou por unidade da linha (preço − o que já foi abatido). */
export function precoQueSobrou(preco: number, abatido: number): number {
  return arred(Math.max(0, preco - abatido));
}

/** A1: base do abatimento = o que o item ainda vale com o cliente. */
export function baseDoAbatimento(saldo: number, preco: number, abatido: number): number {
  return arred(saldo * precoQueSobrou(preco, abatido));
}

export function valorDoAbatimento(saldo: number, preco: number, abatido: number, percentual: number): number {
  if (!(percentual > 0) || percentual > 100) return 0;
  return arred((baseDoAbatimento(saldo, preco, abatido) * percentual) / 100);
}

/** Padrões ao trocar a resolução (protótipo `setRs`): devolver = o saldo, refazer = 1, abater = 10%. */
export function quantidadePadrao(r: Resolucao, saldo: number, atual: string, txt: (n: number) => string): string {
  if (r === 'devolver') return atual || txt(saldo);
  if (r === 'refazer') return atual || txt(Math.min(1, saldo) || saldo);
  return atual;
}

/** "Ao concluir, sai nesta ordem: 1. NF-e de devolução → 2. Nota de Crédito → 3. OS de retrabalho." */
export function sequenciaDosDocumentos(devolver: number, notaDeCredito: number, refazer: number): string | null {
  const seq = [devolver ? 'NF-e de devolução' : null, notaDeCredito ? 'Nota de Crédito' : null, refazer ? 'OS de retrabalho' : null].filter(
    (x): x is string => x !== null,
  );
  if (seq.length < 2) return null;
  return `Ao concluir, sai nesta ordem: ${seq.map((x, i) => `${i + 1}. ${x}`).join(' → ')}. Cada item entra em um documento só.`;
}
