/**
 * Multa e juros da parcela vencida (chave `juros_no_crediario`), para a gaveta propor o valor.
 *
 * TIER 0 — VALOR. A mesma conta de `App\Services\Loja\AcrescimoPorAtraso`, em centavos inteiros: multa uma vez,
 * juros simples por dia (mês de 30 dias) sobre o que falta. Quem decide é o servidor: ele refaz a conta e recusa
 * o que não bate.
 */
export interface RegraDeAcrescimo {
  multa_pct: number;
  juros_mes_pct: number;
  pode_dispensar: boolean;
}

export interface Acrescimo {
  dias: number;
  /** centavos */
  multa: number;
  juros: number;
}

const dia = (iso: string): number => {
  const [a = 1970, m = 1, d = 1] = iso.slice(0, 10).split('-').map(Number);
  return Math.round(Date.UTC(a, m - 1, d) / 86400000);
};

export const centavos = (v: number): number => Math.round((Number(v) || 0) * 100);

export function calcularAcrescimo(principal: number, vencimento: string, em: string, regra: Pick<RegraDeAcrescimo, 'multa_pct' | 'juros_mes_pct'>, pagoAte?: string | null): Acrescimo {
  if (!vencimento || !em) return { dias: 0, multa: 0, juros: 0 };
  const dias = Math.max(0, dia(em) - dia(vencimento));
  if (dias === 0 || principal <= 0) return { dias: 0, multa: 0, juros: 0 };
  const desde = pagoAte && pagoAte > vencimento ? pagoAte : vencimento;
  const diasDeJuros = Math.max(0, dia(em) - dia(desde));
  return {
    dias,
    multa: pagoAte ? 0 : Math.round((principal * Math.round(regra.multa_pct * 100)) / 10000),
    juros: Math.round((principal * Math.round(regra.juros_mes_pct * 100) * diasDeJuros) / 300000),
  };
}
