// Filtro em linha da Cobrança Recorrente (2026-12-10 [W]: "em linha, igual ao financeiro").
// Mesma anatomia do `.fin-filter-cb` / `.fin-filter-toggle` do Financeiro Unificado
// (caixinha + rótulo + contagem; ligado = fundo suave e borda na cor do status), mas em
// tokens do DS: o CSS do Financeiro vive escopado em `.fin-cowork` e não vale aqui.
import { Check } from 'lucide-react';
import type { ReactNode } from 'react';

export type ChipTom = 'success' | 'warning' | 'destructive' | 'muted' | 'primary';

// Classes estáticas por tom (Tailwind precisa do literal inteiro).
const TOM_ON: Record<ChipTom, string> = {
  success: 'border-success/60 bg-success-soft text-success-fg',
  warning: 'border-warning/60 bg-warning-soft text-warning-fg',
  destructive: 'border-destructive/60 bg-destructive-soft text-destructive-fg',
  muted: 'border-muted-foreground/50 bg-muted text-foreground',
  primary: 'border-primary/50 bg-primary/10 text-primary',
};
const TOM_BOX: Record<ChipTom, string> = {
  success: 'border-success bg-success text-white',
  warning: 'border-warning bg-warning text-white',
  destructive: 'border-destructive bg-destructive text-white',
  muted: 'border-muted-foreground bg-muted-foreground text-white',
  primary: 'border-primary bg-primary text-white',
};

export function FiltroChip({
  label,
  count,
  on,
  tom,
  onClick,
  icon,
  caixa = true,
  title,
}: {
  label: string;
  count?: number;
  on: boolean;
  tom: ChipTom;
  onClick: () => void;
  icon?: ReactNode;
  /** false = toggle (sem caixinha), como o "Só atrasados" do Financeiro. */
  caixa?: boolean;
  title?: string;
}) {
  return (
    <button
      type="button"
      aria-pressed={on}
      title={title}
      onClick={onClick}
      className={
        'inline-flex h-7 items-center gap-1.5 rounded-md border px-2.5 text-[12.5px] transition ' +
        (on
          ? `${TOM_ON[tom]} font-semibold`
          : 'border-border bg-card font-medium text-muted-foreground hover:border-muted-foreground hover:text-foreground')
      }
    >
      {caixa && (
        <span
          aria-hidden
          className={
            'inline-grid size-3.5 shrink-0 place-items-center rounded-[3px] border-[1.5px] ' +
            (on ? TOM_BOX[tom] : 'border-muted-foreground')
          }
        >
          {on && <Check size={10} strokeWidth={3} />}
        </span>
      )}
      {icon}
      <span>{label}</span>
      {count !== undefined && (
        <span
          className={
            'rounded px-1.5 text-[11px] tabular-nums ' + (on ? 'bg-card' : 'bg-muted')
          }
        >
          {count}
        </span>
      )}
    </button>
  );
}

export function FiltroSep() {
  return <span aria-hidden className="mx-1 h-5 w-px bg-border" />;
}
