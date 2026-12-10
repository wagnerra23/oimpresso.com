// Regras puras da escolha financeira da devolução (onda 3), fora do componente para o
// fast refresh (react-refresh/only-export-components).

import type { Escolha, ParcelaDaVenda, SituacaoFinanceira } from './EscolhaFinanceira';

/** Prévia do agrupamento automático do "abater" (decisão 4, 2026-12-10). */
export interface PreviaDoAgrupamento {
  numeros: string[];
  /** + o cliente paga · − a loja paga ao cliente · 0 nada a pagar. */
  saldo: number;
  /** Vencimento da parcela nova (null sem parcela nova). */
  vencimento: string | null;
  /** Parcelas com boleto registrado no banco: não agrupa sozinho (fica para o Financeiro). */
  comBoleto: string[];
}

/**
 * As parcelas em aberto, da que vence antes para a última, até cobrir o valor da devolução —
 * a mesma regra de FinanceiroDaDevolucao::parcelasParaAgrupar. O vencimento da parcela nova é o da
 * parcela original mais próxima; se sobra a pagar ao cliente, vence hoje (a parcela a pagar da
 * devolução vence hoje). Sem parcela em aberto: null.
 */
export function previaDoAgrupamento(parcelas: ParcelaDaVenda[], valor: number, hoje: string): PreviaDoAgrupamento | null {
  const abertas = parcelas
    .filter((p) => p.aberto > 0.005)
    .sort((a, b) => (a.vencimento === b.vencimento ? a.titulo_id - b.titulo_id : a.vencimento < b.vencimento ? -1 : 1));
  const escolhidas: ParcelaDaVenda[] = [];
  let soma = 0;
  for (const p of abertas) {
    if (soma >= valor - 0.005) break;
    escolhidas.push(p);
    soma = Math.round((soma + p.aberto) * 100) / 100;
  }
  if (escolhidas.length === 0) return null;
  const saldo = Math.round((soma - valor) * 100) / 100;
  return {
    numeros: escolhidas.map((p) => p.numero),
    saldo,
    vencimento: saldo > 0.005 ? escolhidas[0].vencimento : saldo < -0.005 ? hoje : null,
    comBoleto: escolhidas.filter((p) => p.boleto).map((p) => p.numero),
  };
}

/** A escolha está completa para enviar? (Parcela pede vencimento; estorno pede autorização.) */
export function escolhaCompleta(e: Escolha): boolean {
  if (!e.opcao) return false;
  if (e.opcao === 'parcela') return /^\d{4}-\d{2}-\d{2}$/.test(e.vencimento) && e.forma !== '';
  if (e.opcao === 'estorno') return e.autorizacao.trim() !== '';
  return true;
}

/** Escolha inicial: a primeira opção liberada pelo servidor, vencimento em 7 dias. */
export function escolhaInicial(s: SituacaoFinanceira): Escolha {
  const em7 = new Date();
  em7.setDate(em7.getDate() + 7);
  return { opcao: s.padrao, forma: s.sem_nota ? 'acerto' : 'pix', vencimento: em7.toISOString().slice(0, 10), autorizacao: '' };
}
