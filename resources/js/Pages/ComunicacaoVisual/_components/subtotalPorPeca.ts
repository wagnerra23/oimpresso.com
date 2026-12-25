import type { Regra } from './RegrasNaCalculadora';

/** Subtotal da peça cobrada por unidade (letra pela altura, parte de veículo), espelho de RegrasDePreco::porPeca no servidor.
 *  Nulo = cobra por m², ou a letra é menor que a menor da tabela (o servidor recusa). */
export function subtotalPorPeca(peca: { regra_peca_id?: number | null; altura_m: number; quantidade: number }, regras: Regra[]): number | null {
  const r = regras.find((x) => x.id === peca.regra_peca_id);
  if (!r) return null;
  const faixa = r.tipo !== 'letra' ? r : regras.filter((x) => x.tipo === 'letra' && x.nome === r.nome && x.a_partir_de <= Math.round(peca.altura_m * 1e5) / 1e3)
    .sort((a, b) => b.a_partir_de - a.a_partir_de)[0];
  return faixa ? Math.round(faixa.valor * peca.quantidade * 100) / 100 : null;
}
