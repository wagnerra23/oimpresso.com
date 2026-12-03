// Tamanhos do padrão "Navegação e usabilidade para todos" (PR U2 · U2-07): no celular, letra de pelo
// menos 16 px e alvo de toque de pelo menos 44 px. Um lugar só, para as telas da clínica não divergirem.
// Campos usam `variant="shadcn"`: o `.cw-input` (cowork-fields.css) é CSS sem layer, fixa 30 px × 12,5 px
// e ganha das utilitárias do Tailwind — no celular, para quem tem dor e névoa, isso é pequeno demais.
export const CAMPO = 'h-11 text-base md:text-base';
export const GATILHO = 'w-full text-base data-[size=default]:h-11';
export const BOTAO = 'min-h-11 text-base';

/** "14:30" da próxima meia hora cheia — o horário que a recepção mais marca. */
export function proximaMeiaHora(agora = new Date()): string {
  const d = new Date(agora.getTime());
  d.setSeconds(0, 0);
  d.setMinutes(d.getMinutes() < 30 ? 30 : 60);
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

export const diaBr = (iso: string) => {
  const [a = 1970, m = 1, d = 1] = iso.slice(0, 10).split('-').map(Number);
  return new Date(a, m - 1, d).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
};
