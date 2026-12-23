// Cor do ponto da etapa no Pátio. A cor vem do `color` do SaleProcessStage (seeder do FSM) e não
// tem token semântico 1:1, então fica num ponto só, em vez de espalhada nas telas. O resto da
// tela usa os tokens do DS.

export interface StageTone {
  dot: string;
}

const TONE_BY_COLOR: Record<string, StageTone> = {
  gray: { dot: 'bg-slate-400' },
  blue: { dot: 'bg-blue-400' },
  amber: { dot: 'bg-amber-400' },
  violet: { dot: 'bg-violet-400' },
  indigo: { dot: 'bg-indigo-400' },
  emerald: { dot: 'bg-emerald-400' },
  green: { dot: 'bg-green-400' },
  cyan: { dot: 'bg-cyan-400' },
  rose: { dot: 'bg-rose-400' },
  orange: { dot: 'bg-orange-400' },
};

const FALLBACK_TONE: StageTone = { dot: 'bg-slate-400' };

export function toneForColor(color: string | null | undefined): StageTone {
  return (color ? TONE_BY_COLOR[color] : undefined) ?? FALLBACK_TONE;
}
