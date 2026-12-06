// Atalhos de período do Extrato (UC-EXT-09). Só datas — nenhum valor é calculado aqui.

export type PeriodoPreset = 'hoje' | '7d' | '30d' | 'mes' | 'mes_passado';

/** Data local em yyyy-mm-dd (o `toISOString` daria o dia em UTC — à noite viraria amanhã). */
const isoLocal = (d: Date) => {
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const dia = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${m}-${dia}`;
};

/**
 * Atalhos de período (UC-EXT-09). Cada atalho é um CLIQUE explícito que aplica na hora —
 * a mudança do campo de data continua manual (anti-hook do charter: sem auto-apply no input).
 */
export function periodoPreset(chave: PeriodoPreset, hoje = new Date()): { from: string; to: string } {
  const d = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate());
  if (chave === 'hoje') return { from: isoLocal(d), to: isoLocal(d) };
  if (chave === '7d' || chave === '30d') {
    const ini = new Date(d);
    ini.setDate(ini.getDate() - (chave === '7d' ? 6 : 29));
    return { from: isoLocal(ini), to: isoLocal(d) };
  }
  if (chave === 'mes') return { from: isoLocal(new Date(d.getFullYear(), d.getMonth(), 1)), to: isoLocal(d) };
  return {
    from: isoLocal(new Date(d.getFullYear(), d.getMonth() - 1, 1)),
    to: isoLocal(new Date(d.getFullYear(), d.getMonth(), 0)),
  };
}
