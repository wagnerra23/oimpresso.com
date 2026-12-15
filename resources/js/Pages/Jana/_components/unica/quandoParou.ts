// Desde quando a IA está fora, em português simples (UC-JUNICA-25).

/** "hoje às 14:05", "ontem às 09:30" ou "em 10/12 às 14:05". */
export function quandoParou(desde: string, agora: Date = new Date()): string {
  const d = new Date(desde);
  if (Number.isNaN(d.getTime())) return '';
  const hora = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const dias = Math.round((dia(agora) - dia(d)) / 86_400_000);
  if (dias === 0) return `hoje às ${hora}`;
  if (dias === 1) return `ontem às ${hora}`;
  return `em ${d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })} às ${hora}`;
}
