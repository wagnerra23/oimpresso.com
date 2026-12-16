// atoms-settings.tsx — DriverChip · HealthBadge · Toggle · FileField
import { type ReactNode, type ButtonHTMLAttributes } from 'react';
import { Upload } from 'lucide-react';
import { DRIVERS, cn, type GatewayKey } from '../_lib/gateway-shared';
import { HEALTH_STYLES, type HealthStatus } from '../_lib/gateway-shared';

export function HealthBadge({ status }: { status: HealthStatus }) {
  const s = HEALTH_STYLES[status] || HEALTH_STYLES.ok;
  return (
    <span className={cn(
      'inline-flex items-center gap-1 text-[10.5px] font-medium px-1.5 py-0.5 rounded border border-current/20',
      s.bg, s.fg,
    )}>
      <span className={cn('w-1 h-1 rounded-full', s.dot)} />
      {s.label}
    </span>
  );
}

export function DriverChip({ driver, size = 'sm' }: { driver: string; size?: 'sm' | 'lg' }) {
  const d = DRIVERS[driver as GatewayKey];
  if (!d) return <span className="text-stone-400">{driver}</span>;
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className={cn(
        'rounded-sm grid place-items-center text-white font-bold tracking-tight shrink-0',
        size === 'lg' ? 'w-7 h-7 text-[12px]' : 'w-5 h-5 text-[10px]',
        d.dot,
      )}>{d.sigla}</span>
      <span className={cn('font-medium', size === 'lg' ? 'text-[13px]' : 'text-[12px] text-stone-700')}>{d.nome}</span>
      {d.deprecated && (
        <span className="text-[9.5px] uppercase font-bold px-1 py-0.5 rounded bg-[var(--warn-soft)] text-[var(--warn)] border border-[var(--warn)]/30">deprecated</span>
      )}
    </span>
  );
}

export function Toggle({ on, onConfirm, title, label }: { on: boolean; onConfirm: (newVal: boolean) => void; title?: string; label?: string }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={on}
      onClick={e => { e.stopPropagation(); onConfirm(!on); }}
      title={title || (on ? 'Desativar' : 'Ativar')}
      className={cn('inline-flex w-9 h-5 rounded-full p-0.5 transition cursor-pointer', on ? 'bg-success' : 'bg-[var(--border-2)]')}
      aria-label={label ?? 'Ativo'}
    >
      <span className={cn('w-4 h-4 rounded-full bg-white shadow-sm transition', on && 'translate-x-4')} />
    </button>
  );
}

export function FileField({
  label,
  hint,
  accept,
  onFile,
  selectedFileName,
}: {
  label: string;
  hint?: string;
  accept?: string;
  onFile?: (file: File | null) => void;
  selectedFileName?: string;
}) {
  const hasFile = !!selectedFileName;
  return (
    <label className="block cursor-pointer">
      <div className="text-[10px] uppercase tracking-widest text-stone-500 font-medium mb-1">{label}</div>
      <div className={cn(
        'h-8 border rounded flex items-center gap-2 px-2 text-[11.5px] transition',
        hasFile
          ? 'bg-success-soft border-success/30 text-success-fg'
          : 'bg-white border-stone-300 border-dashed text-stone-500 hover:border-[var(--text-mute)]',
      )}>
        <Upload className="h-3 w-3" />
        <span className="truncate">{hasFile ? selectedFileName : `arrastar arquivo ${accept || ''} ou clicar`}</span>
      </div>
      <input
        type="file"
        accept={accept}
        className="hidden"
        onChange={e => onFile?.(e.target.files?.[0] ?? null)}
      />
      {hint && <div className="text-[10.5px] text-stone-500 mt-1">{hint}</div>}
    </label>
  );
}

export function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="block">
      <div className="text-[10px] uppercase tracking-widest text-stone-500 font-medium mb-1">{label}</div>
      {children}
    </label>
  );
}

// ── Vieram de Pages/Financeiro/Cobranca/_components/atoms.tsx (2026-12-09) ──
// A Cobrança trocou estes átomos pelos do Design System e os removeu de lá. Esta tela importava
// os três atravessando módulo; eles foram trazidos para cá IGUAIS, para esta tela não mudar de
// forma no mesmo PR. Migrar esta tela para Button/KpiCard/PageHeader do DS é trabalho dela.

interface BtnProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'default' | 'outline' | 'ghost' | 'primary' | 'danger';
  size?: 'xs' | 'sm' | 'md' | 'lg';
}

export function Btn({ variant = 'default', size = 'sm', className, children, ...rest }: BtnProps) {
  const sizes = {
    xs: 'h-6 px-2 text-[11.5px]',
    sm: 'h-7 px-2.5 text-[12px]',
    md: 'h-8 px-3 text-[12.5px]',
    lg: 'h-9 px-4 text-[13px]',
  };
  const variants = {
    default: 'bg-stone-900 text-white hover:bg-stone-800',
    outline: 'bg-white border border-stone-300 text-stone-800 hover:bg-stone-50',
    ghost:   'text-stone-600 hover:bg-stone-100',
    primary: 'bg-orange-500 text-white hover:bg-orange-600',
    danger:  'text-destructive hover:bg-destructive-soft',
  };
  return (
    <button
      {...rest}
      className={cn(
        'inline-flex items-center gap-1.5 rounded-md font-medium transition disabled:opacity-50 disabled:cursor-not-allowed focus-visible:ring-2 focus-visible:ring-stone-400 focus-visible:ring-offset-2',
        sizes[size], variants[variant], className,
      )}
    >
      {children}
    </button>
  );
}

interface KpiCardProps {
  label: string;
  value: ReactNode;
  sub?: ReactNode;
  tone?: 'default' | 'dark' | 'emerald' | 'rose' | 'fuchsia' | 'violet';
  icon?: ReactNode;
  contextual?: boolean;
}

export function KpiCard({ label, value, sub, tone = 'default', icon, contextual }: KpiCardProps) {
  const tones = {
    default: 'bg-white border-stone-200',
    dark:    'bg-stone-900 text-white border-[var(--text)]',
    emerald: 'bg-white border-stone-200',
    rose:    'bg-white border-stone-200',
    fuchsia: 'bg-fuchsia-50 border-fuchsia-200',
    violet:  'bg-[var(--accent-soft)] border-[var(--accent)]/30',
  };
  const valueTone = {
    default: 'text-stone-900',
    dark:    'text-white',
    emerald: 'text-[var(--pos)]',
    rose:    'text-[var(--neg)]',
    fuchsia: 'text-fuchsia-700',
    violet:  'text-[var(--accent)]',
  };
  return (
    <div className={cn('rounded-md border p-3.5 flex flex-col gap-1 relative', tones[tone])}>
      {contextual && (
        <span className="absolute top-2 right-2 text-[9px] uppercase tracking-widest font-medium text-stone-400">contextual</span>
      )}
      <div className="flex items-center gap-1.5">
        {icon && <span className={tone === 'dark' ? 'text-stone-400' : 'text-stone-400'}>{icon}</span>}
        <div className={cn(
          'text-[10px] uppercase tracking-widest font-medium',
          tone === 'dark' ? 'text-stone-400' : 'text-stone-500',
        )}>{label}</div>
      </div>
      <div className={cn(
        'text-[20px] font-semibold tabular-nums tracking-tight',
        valueTone[tone] || 'text-stone-900',
      )}>{value}</div>
      {sub && <div className={cn(
        'text-[11px] tabular-nums',
        tone === 'dark' ? 'text-stone-400' : 'text-stone-500',
      )}>{sub}</div>}
    </div>
  );
}

export function PageHeader({ title, breadcrumb, right }: {
  title: string;
  breadcrumb?: ReactNode;
  right?: ReactNode;
}) {
  return (
    <header className="h-12 px-6 bg-white border-b border-stone-200 flex items-center gap-4 shrink-0">
      <div className="min-w-0 flex-1 flex items-baseline gap-3">
        <div className="text-[15px] font-semibold tracking-tight whitespace-nowrap">{title}</div>
        <div className="text-[11.5px] text-stone-500 whitespace-nowrap truncate">{breadcrumb}</div>
      </div>
      <div className="flex items-center gap-2 shrink-0">{right}</div>
    </header>
  );
}
