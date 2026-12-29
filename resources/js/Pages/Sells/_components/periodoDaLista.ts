// Períodos prontos das listas de Vendas (Lista do POS e Remessas), os mesmos do calendário da tela antiga.
// A conta parte do "hoje" que o servidor manda, no fuso da empresa: o relógio do navegador pode estar em outro dia.

export interface Periodo {
  chave: string;
  de: string;
  ate: string;
}

export const PERIODOS: Array<[string, string]> = [
  ['hoje', 'Hoje'],
  ['ontem', 'Ontem'],
  ['7', 'Últimos 7 dias'],
  ['30', 'Últimos 30 dias'],
  ['mes', 'Este mês'],
  ['mes_passado', 'Mês passado'],
  ['ano', 'Este ano'],
];
export const SEM_PERIODO: Periodo = { chave: '', de: '', ate: '' };

/** AAAA-MM-DD somando dias e meses em UTC, sem passar pelo fuso do navegador. */
const dia = (a: number, m: number, d: number) => new Date(Date.UTC(a, m, d)).toISOString().slice(0, 10);

export function periodoPronto(chave: string, hoje: string): Periodo {
  const [a = 0, m1 = 1, d = 1] = hoje.split('-').map(Number);
  const m = m1 - 1;
  const faixas: Record<string, [string, string]> = {
    hoje: [hoje, hoje],
    ontem: [dia(a, m, d - 1), dia(a, m, d - 1)],
    '7': [dia(a, m, d - 6), hoje],
    '30': [dia(a, m, d - 29), hoje],
    mes: [dia(a, m, 1), dia(a, m + 1, 0)],
    mes_passado: [dia(a, m - 1, 1), dia(a, m, 0)],
    ano: [dia(a, 0, 1), dia(a, 11, 31)],
  };
  const faixa = faixas[chave];
  return faixa ? { chave, de: faixa[0], ate: faixa[1] } : SEM_PERIODO;
}
