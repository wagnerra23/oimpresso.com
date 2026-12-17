// Quando foi a última conversa de um assunto, como no protótipo ("Última conversa, ontem: …", UC-JUNICA-64).

/** "hoje às 14:05", "ontem", "sexta" (até 6 dias) ou "03/12". */
export function quandoFoi(iso: string, agora: Date = new Date()): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const dias = Math.round((dia(agora) - dia(d)) / 86_400_000);
  if (dias <= 0) return `hoje às ${d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`;
  if (dias === 1) return 'ontem';
  if (dias < 7) return d.toLocaleDateString('pt-BR', { weekday: 'long' }).split('-')[0] ?? '';
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}
