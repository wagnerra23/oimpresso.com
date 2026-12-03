// Tamanhos do padrão "Navegação e usabilidade para todos" (PR U2 · U2-07): no celular, letra de pelo
// menos 16 px e alvo de toque de pelo menos 44 px. Um lugar só, para as telas da clínica não divergirem.
// Campos usam `variant="shadcn"`: o `.cw-input` (cowork-fields.css) é CSS sem layer, fixa 30 px × 12,5 px
// e ganha das utilitárias do Tailwind — no celular, para quem tem dor e névoa, isso é pequeno demais.
export const CAMPO = 'h-11 text-base md:text-base';
export const GATILHO = 'w-full text-base data-[size=default]:h-11';
export const BOTAO = 'min-h-11 text-base';

const doisDigitos = (n: number) => String(n).padStart(2, '0');

/** "2026-12-03" no fuso de quem usa (não em UTC). */
export function diaIso(d: Date): string {
  return `${d.getFullYear()}-${doisDigitos(d.getMonth() + 1)}-${doisDigitos(d.getDate())}`;
}

/**
 * Dia e hora da próxima meia hora cheia — o horário que a recepção mais marca. Depois das 23:30 a
 * sugestão é 00:00 do DIA SEGUINTE (nunca "00:00" de hoje, que já passou).
 */
export function proximoHorario(agora = new Date()): { dia: string; hora: string } {
  const d = new Date(agora.getTime());
  d.setSeconds(0, 0);
  d.setMinutes(d.getMinutes() < 30 ? 30 : 60); // 60 = hora seguinte; às 23h, o dia seguinte
  return { dia: diaIso(d), hora: `${doisDigitos(d.getHours())}:${doisDigitos(d.getMinutes())}` };
}

export const diaBr = (iso: string) => {
  const [a = 1970, m = 1, d = 1] = iso.slice(0, 10).split('-').map(Number);
  return new Date(a, m - 1, d).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
};
