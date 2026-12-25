/**
 * Crediário no balcão (chave `crediario`): divide o que falta receber em parcelas mensais.
 *
 * TIER 0 — VALOR. A conta é em centavos inteiros e a ÚLTIMA parcela fecha o centavo:
 * 100,00 em 3 = 33,33 + 33,33 + 33,34. O servidor confere de novo (PlanoDeParcelasDaVenda):
 * pago na venda + parcelas = total, ou a venda inteira volta.
 */

export interface ParcelaDoCrediario {
  valor: string;
  vencimento: string;
  forma_pagamento: 'outro';
}

export interface EstadoDoCrediario {
  ativo: boolean;
  quantidade: number;
  /** Primeiro vencimento (aaaa-mm-dd). Vazio = um mês depois da venda. */
  primeiro: string;
  /** Pessoa autorizada na ficha que retirou. Nulo = a própria cliente. */
  retiradoPor: number | null;
}

export const CREDIARIO_INICIAL: EstadoDoCrediario = { ativo: false, quantidade: 3, primeiro: '', retiradoPor: null };

export const emCentavos = (v: number): number => Math.round((Number(v) || 0) * 100);

const doisDigitos = (n: number) => String(n).padStart(2, '0');

/** Soma meses mantendo o dia; dia 31 em mês curto cai no último dia dele. */
export function somarMeses(iso: string, meses: number): string {
  const [ano = 1970, mes = 1, dia = 1] = iso.split('-').map(Number);
  const alvo = new Date(ano, mes - 1 + meses, 1);
  const ultimoDia = new Date(alvo.getFullYear(), alvo.getMonth() + 1, 0).getDate();
  return `${alvo.getFullYear()}-${doisDigitos(alvo.getMonth() + 1)}-${doisDigitos(Math.min(dia, ultimoDia))}`;
}

/** "24/12/2026 10:00" (formato do formulário) → "2026-12-24". */
export function diaDaVenda(dataHora: string): string {
  const m = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(dataHora);
  if (m) return `${m[3]}-${m[2]}-${m[1]}`;
  const hoje = new Date();
  return `${hoje.getFullYear()}-${doisDigitos(hoje.getMonth() + 1)}-${doisDigitos(hoje.getDate())}`;
}

/** Um valor em centavos → N partes iguais, com a diferença na última. */
export function dividirComSobraNaUltima(centavos: number, n: number): number[] {
  const partes = Math.max(1, Math.floor(n));
  const base = Math.floor(centavos / partes);
  return Array.from({ length: partes }, (_, i) => (i === partes - 1 ? centavos - base * (partes - 1) : base));
}

export const centavosParaCampo = (centavos: number): string => (centavos / 100).toFixed(2);

export function montarParcelas(
  faltaCentavos: number,
  crediario: Pick<EstadoDoCrediario, 'quantidade' | 'primeiro'>,
  diaVenda: string,
  maxParcelas = 48,
): ParcelaDoCrediario[] {
  // Nunca mais parcelas que centavos: parcela de 0,00 não existe.
  const n = Math.min(Math.max(1, Math.floor(crediario.quantidade) || 1), maxParcelas, Math.max(faltaCentavos, 1));
  if (faltaCentavos <= 0) return [];
  const primeiro = /^\d{4}-\d{2}-\d{2}$/.test(crediario.primeiro) ? crediario.primeiro : somarMeses(diaVenda, 1);
  return dividirComSobraNaUltima(faltaCentavos, n).map((c, i) => ({
    valor: centavosParaCampo(c),
    vencimento: somarMeses(primeiro, i),
    forma_pagamento: 'outro',
  }));
}

/** O que a venda envia. Nada quando a loja não usa crediário, na cotação ou sem parcelas: o envio é o de sempre. */
export function camposDoCrediario(
  ligado: boolean,
  status: string,
  crediario: EstadoDoCrediario,
  totalPago: number,
  total: number,
  dataVenda: string,
  maxParcelas?: number,
): { parcelas_plano?: ParcelaDoCrediario[]; retirado_por?: number } {
  if (!ligado || status !== 'final') return {};
  const falta = emCentavos(total) - emCentavos(totalPago);
  if (falta <= 0) return {};
  return {
    ...(crediario.ativo ? { parcelas_plano: montarParcelas(falta, crediario, diaDaVenda(dataVenda), maxParcelas) } : {}),
    ...(crediario.retiradoPor ? { retirado_por: crediario.retiradoPor } : {}),
  };
}
