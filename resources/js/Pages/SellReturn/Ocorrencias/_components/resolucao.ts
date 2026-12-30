// Onda 4 · resolução por item do registro de devolução de venda (protótipo Devolução V3.2, `RS`).
// Regras puras, fora dos componentes para o fast refresh (react-refresh/only-export-components).
//
// REGRA MESTRE: estas contas são PRÉVIA. O servidor (OcorrenciaDevolucaoVenda::montarRascunho)
// refaz tudo com as linhas travadas; a tela mostra a divergência quando o total não bate.
//   devolver  valor = quantidade × (preço − abatido por unidade)        (A2: preço que sobrou)
//   abater    base  = saldo × (preço − abatido por unidade)             (A1: sobre o que sobrou)
//             valor = arred(base × % ÷ 100)
//   refazer   não tira valor da venda; "referência" = quantidade × preço
//
// Partes (revisão do Wagner, 2026-12-09): o mesmo item pode ter várias partes, cada uma com a sua
// resolução, motivo e CAUSA (setor responsável). Devolver + refazer somam até o saldo; o abatimento
// vale sobre o que FICA com o cliente (saldo − o que volta nesta ocorrência) e, com duas partes
// "abater", a segunda vale sobre o que sobrou da primeira (abatimentosEmSequencia).

// `nao_entra` não vai ao servidor (o item fica de fora); o Select do DS não aceita valor vazio.
export type Resolucao = 'nao_entra' | 'devolver' | 'refazer' | 'abater';

export const RESOLUCOES: { valor: Resolucao; rotulo: string; dica: string }[] = [
  { valor: 'nao_entra', rotulo: 'Não entra', dica: '' },
  { valor: 'devolver', rotulo: 'Devolver', dica: 'Volta ao estoque · NF-e de devolução' },
  { valor: 'refazer', rotulo: 'Refazer', dica: 'Fica com o cliente · OS de retrabalho' },
  { valor: 'abater', rotulo: 'Abater', dica: 'Fica com o cliente · Nota de Crédito' },
];

/** O abatimento sem NF-e 55 não gera documento fiscal: a dica muda. A peça que vai para Perdas não volta ao estoque (UC-VLOJ-814). */
export function dicaDaResolucao(r: Resolucao, abatimentoSoFinanceiro: boolean, vaiParaPerdas = false): string {
  if (r === 'abater' && abatimentoSoFinanceiro) return 'Fica com o cliente · abatimento só no financeiro';
  if (r === 'devolver' && vaiParaPerdas) return 'Vai para Perdas · NF-e de devolução';
  return RESOLUCOES.find((x) => x.valor === r)?.dica ?? '';
}

/** Para onde vai o que volta, no cartão da NF-e: cada parte pode ir para um lado (UC-VLOJ-814). */
export function paraOndeVai(emPerdas: number, aDevolver: number): string {
  if (emPerdas === 0) return 'volta ao estoque';
  return emPerdas >= aDevolver ? 'vai para Perdas' : 'parte volta ao estoque, parte vai para Perdas';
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

/**
 * A1 com partes — a mesma conta do OcorrenciaDevolucaoVenda::abatimentosEmSequencia:
 *   fica  = saldo − o que volta nesta ocorrência
 *   base  = arred(fica × (preço − já abatido − o que as partes anteriores abateram por unidade))
 *   valor = arred(base × % ÷ 100)
 *   banner 1 un a 500,00 · 40% → 200,00 · +10% → base 300,00 → 30,00
 */
export function abatimentosEmSequencia(
  saldo: number,
  preco: number,
  abatido: number,
  devolver: number,
  percentuais: number[],
): { fica: number; base: number; valor: number }[] {
  const fica = Math.max(0, arred(saldo - devolver, 4));
  let aqui = 0;
  return percentuais.map((p) => {
    const base = fica > 0 ? arred(fica * precoQueSobrou(preco, abatido + aqui)) : 0;
    const valor = p > 0 && p <= 100 ? arred((base * p) / 100) : 0;
    if (fica > 0) aqui += valor / fica;
    return { fica, base, valor };
  });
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
  return `Ao concluir, sai nesta ordem: ${seq.map((x, i) => `${i + 1}. ${x}`).join(' → ')}. Cada parte entra no documento da sua resolução.`;
}
