/** "8:00-12:00, 13:00-18:00" → faixas. Devolve null quando não entende, para a pessoa corrigir. */
export function lerFaixas(texto: string): [string, string][] | null {
  if (texto.trim() === '') return [];
  const saida: [string, string][] = [];
  for (const parte of texto.split(',')) {
    const m = /^\s*(\d{1,2}):(\d{2})\s*(?:-|às|a|até)\s*(\d{1,2}):(\d{2})\s*$/.exec(parte);
    if (!m) return null;
    const abre = `${m[1]!.padStart(2, '0')}:${m[2]}`;
    const fecha = `${m[3]!.padStart(2, '0')}:${m[4]}`;
    if (abre >= fecha || fecha > '23:59' || m[2]! > '59' || m[4]! > '59') return null;
    saida.push([abre, fecha]);
  }
  return saida;
}
