const HORA = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

/** "16/12 às 09:12" (vazio se a data não vale). */
export function quandoFoi(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : HORA.format(d).replace(',', ' às');
}
