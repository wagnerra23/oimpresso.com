// Regras puras da escolha financeira da devolução (onda 3), fora do componente para o
// fast refresh (react-refresh/only-export-components).

import type { Escolha, ParcelaDaVenda, SituacaoFinanceira } from './EscolhaFinanceira';
import { hojeLocal } from '@/Lib/datetime-br';

/** Parcelas a receber com saldo, na ordem do servidor (do vencimento mais próximo ao último). */
export function parcelasEmAberto(s: SituacaoFinanceira): ParcelaDaVenda[] {
  return s.parcelas.filter((p) => p.aberto > 0.005);
}

/** Prévia do agrupamento automático do "abater" (decisão 4, 2026-12-10). */
export interface PreviaDoAgrupamento {
  numero: string;
  aberto: number;
  /** + o cliente paga · − a loja paga ao cliente · 0 nada a pagar. */
  saldo: number;
  /** Vencimento da parcela nova (null sem parcela nova). */
  vencimento: string | null;
  /** Boleto registrado no banco: não agrupa sozinho (fica para o Financeiro). */
  comBoleto: boolean;
}

/**
 * O agrupamento que o recebimento faz sozinho com a parcela escolhida no "abater" (decisão 8) —
 * a mesma regra de FinanceiroDaDevolucao::agruparSozinho: aberto da parcela − valor, vencendo com
 * a parcela (a parcela a pagar da devolução vence com ela, nunca antes de hoje). Sem parcela: null.
 */
export function previaDoAgrupamento(parcela: ParcelaDaVenda | undefined, valor: number, hoje: string): PreviaDoAgrupamento | null {
  if (!parcela || parcela.aberto <= 0.005) return null;
  const saldo = Math.round((parcela.aberto - valor) * 100) / 100;
  return {
    numero: parcela.numero,
    aberto: parcela.aberto,
    saldo,
    vencimento: saldo > 0.005 ? parcela.vencimento : saldo < -0.005 ? (parcela.vencimento > hoje ? parcela.vencimento : hoje) : null,
    comBoleto: parcela.boleto,
  };
}

/** A escolha está completa para enviar? (Parcela pede vencimento; estorno pede autorização.) */
export function escolhaCompleta(e: Escolha): boolean {
  if (!e.opcao) return false;
  if (e.opcao === 'parcela') return /^\d{4}-\d{2}-\d{2}$/.test(e.vencimento) && e.forma !== '';
  if (e.opcao === 'estorno') return e.autorizacao.trim() !== '';
  if (e.opcao === 'devolver') return e.metodo !== '';
  return true;
}

/**
 * Escolha inicial: a primeira opção liberada pelo servidor, vencimento em 7 dias e, para o
 * "abater", a próxima parcela em aberto (decisão 8, 2026-12-10).
 */
export function escolhaInicial(s: SituacaoFinanceira): Escolha {
  const em7 = new Date();
  em7.setDate(em7.getDate() + 7);
  return { opcao: s.padrao, forma: s.sem_nota ? 'acerto' : 'pix', vencimento: hojeLocal(em7), autorizacao: '', metodo: s.devolver?.formas.find((f) => f.valor === 'cash')?.valor ?? '', parcela: parcelasEmAberto(s)[0]?.titulo_id ?? null };
}
