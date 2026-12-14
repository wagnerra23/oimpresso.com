// Atalhos de período dos relatórios — mesmas janelas ROLANTES do `PeriodBar` do Design System:
// Dia = hoje → hoje · Semana = hoje-6 → hoje (últimos 7 dias) · Mês = hoje-29 → hoje (últimos 30 dias).
// Datas em 'AAAA-MM-DD', o formato que os relatórios já mandam como start_date/end_date.

export type Atalho = 'dia' | 'semana' | 'mes';

export const ATALHOS: { id: Atalho; rotulo: string; diasAntes: number }[] = [
  { id: 'dia', rotulo: 'Dia', diasAntes: 0 },
  { id: 'semana', rotulo: 'Semana', diasAntes: 6 },
  { id: 'mes', rotulo: 'Mês', diasAntes: 29 },
];

/** Data local (não UTC) em 'AAAA-MM-DD'. */
export function paraISO(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function janelaDoAtalho(atalho: Atalho, hoje: Date = new Date()): { inicio: string; fim: string } {
  const dias = ATALHOS.find((a) => a.id === atalho)!.diasAntes;
  const inicio = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate() - dias);
  return { inicio: paraISO(inicio), fim: paraISO(hoje) };
}

/** Qual atalho o intervalo atual corresponde, ou null quando é personalizado. */
export function atalhoAtivo(inicio: string, fim: string, hoje: Date = new Date()): Atalho | null {
  for (const a of ATALHOS) {
    const j = janelaDoAtalho(a.id, hoje);
    if (j.inicio === inicio && j.fim === fim) return a.id;
  }
  return null;
}

/** Ao mudar uma ponta, a outra acompanha se o intervalo ficaria invertido (como no PeriodBar do DS). */
export function ajustarIntervalo(inicio: string, fim: string, mudou: 'inicio' | 'fim'): { inicio: string; fim: string } {
  if (inicio && fim && inicio > fim) return mudou === 'inicio' ? { inicio, fim: inicio } : { inicio: fim, fim };
  return { inicio, fim };
}

/**
 * Data completa e plausível ('AAAA-MM-DD' com ano ≥ 1900). Digitando o ano no campo nativo, o navegador
 * emite datas parciais válidas (0002-…, 0020-…, 0202-…) a cada tecla: sem esta guarda, cada uma virava
 * uma consulta ao servidor. O calendário do navegador sempre entrega a data completa.
 */
export function dataCompleta(valor: string): boolean {
  return /^\d{4}-\d{2}-\d{2}$/.test(valor) && Number(valor.slice(0, 4)) >= 1900;
}
