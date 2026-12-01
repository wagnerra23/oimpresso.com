// Formatação da coluna do paciente e da aba Evolução (US-FISIO-073). Só formata; não calcula.
/** "2026-10-03" → "03/10". */
export const diaMes = (d: string) => `${d.slice(8, 10)}/${d.slice(5, 7)}`;
/** Diferença com sinal tipográfico: −6 · +2 · 0. */
export const comSinal = (v: number) => (v > 0 ? `+${String(v).replace('.', ',')}` : v < 0 ? `−${String(-v).replace('.', ',')}` : '0');
