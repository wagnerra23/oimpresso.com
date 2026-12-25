// As peças escolhidas em EscolherPecas.
export interface PecaEscolhida { variation_id: number; nome: string; quantidade: number; custo: number }

/** Soma na linha que já existe: a mesma peça não aparece duas vezes. */
export function juntar(atuais: PecaEscolhida[], novas: PecaEscolhida[]): PecaEscolhida[] {
  const mapa = new Map(atuais.map((p) => [p.variation_id, p]));
  novas.forEach((n) => { const a = mapa.get(n.variation_id); mapa.set(n.variation_id, a ? { ...n, quantidade: a.quantidade + n.quantidade } : n); });
  return [...mapa.values()];
}
