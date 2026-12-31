// atoms-settings.tsx — DriverChip · HealthBadge · Toggle · FileField
import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import { type ReactNode, type ButtonHTMLAttributes } from 'react';
import { Button } from '@/Components/ui/button';
import { Switch } from '@/Components/ui/switch';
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
  if (!d) return <span className="text-muted-foreground">{driver}</span>;
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className={cn(
        'rounded-sm grid place-items-center text-white font-bold tracking-tight shrink-0',
        size === 'lg' ? 'w-7 h-7 text-[12px]' : 'w-5 h-5 text-[10px]',
        d.dot,
      )}>{d.sigla}</span>
      <span className={cn('font-medium', size === 'lg' ? 'text-[13px]' : 'text-[12px] text-foreground')}>{d.nome}</span>
      {d.deprecated && (
        <span className="text-[9.5px] uppercase font-bold px-1 py-0.5 rounded bg-warning-soft text-warning-fg border border-warning/20">descontinuado</span>
      )}
    </span>
  );
}

export function Toggle({ on, onConfirm, title, label }: { on: boolean; onConfirm: (newVal: boolean) => void; title?: string; label?: string }) {
  return (
    <Switch
      checked={on}
      onCheckedChange={onConfirm}
      onClick={e => e.stopPropagation()}
      title={title || (on ? 'Desativar' : 'Ativar')}
      aria-label={label ?? 'Ativo'}
    />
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
      <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-1">{label}</div>
      <div className={cn(
        'h-8 border rounded flex items-center gap-2 px-2 text-[11.5px] transition',
        hasFile
          ? 'bg-success-soft border-success/30 text-success-fg'
          : 'bg-card border-input border-dashed text-muted-foreground hover:border-muted-foreground',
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
      {hint && <div className="text-[10.5px] text-muted-foreground mt-1">{hint}</div>}
    </label>
  );
}

export function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="block">
      <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-1">{label}</div>
      {children}
    </label>
  );
}

// ── Vieram de Pages/Financeiro/Cobranca/_components/atoms.tsx (2026-12-09) ──
// A Cobrança trocou estes átomos pelos do Design System e os removeu de lá. Esta tela importava
// os três atravessando módulo; eles foram trazidos para cá IGUAIS, para esta tela não mudar de
// forma no mesmo PR. Migrar esta tela para Button/KpiCard/PageHeader do DS é trabalho dela.

interface BtnProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'default' | 'outline' | 'ghost' | 'primary' | 'destructive';
  size?: 'xs' | 'sm';
}

/** Button do DS com os nomes que esta tela já usava; `primary` é o botão principal. */
export function Btn({ variant = 'default', size = 'sm', ...rest }: BtnProps) {
  return <Button variant={variant === 'primary' ? 'default' : variant} size={size} {...rest} />;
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
    default: 'bg-card border-border',
    dark:    'bg-muted border-border',
    emerald: 'bg-card border-border',
    rose:    'bg-card border-border',
    fuchsia: 'bg-primary/5 border-primary/20',
    violet:  'bg-primary/5 border-primary/20',
  };
  const valueTone = {
    default: 'text-foreground',
    dark:    'text-foreground',
    emerald: 'text-success-fg',
    rose:    'text-destructive-fg',
    fuchsia: 'text-primary',
    violet:  'text-primary',
  };
  return (
    <div className={cn('rounded-md border p-3.5 flex flex-col gap-1 relative', tones[tone])}>
      {contextual && (
        <span className="absolute top-2 right-2 text-[9px] uppercase tracking-widest font-medium text-muted-foreground">contextual</span>
      )}
      <div className="flex items-center gap-1.5">
        {icon && <span className={'text-muted-foreground'}>{icon}</span>}
        <div className={cn(
          'text-[10px] uppercase tracking-widest font-medium',
          'text-muted-foreground',
        )}>{label}</div>
      </div>
      <div className={cn(
        'text-[20px] font-semibold tabular-nums tracking-tight',
        valueTone[tone] || 'text-foreground',
      )}>{value}</div>
      {sub && <div className={cn(
        'text-[11px] tabular-nums',
        'text-muted-foreground',
      )}>{sub}</div>}
    </div>
  );
}

export function PageHeader({ title, breadcrumb, right }: {
  title: string;
  breadcrumb?: ReactNode;
  right?: ReactNode;
}) {
  const noMenu = useAbasNoShell();
  return (
    <header className={cn('px-6 bg-card border-b border-border flex items-center gap-4 shrink-0', noMenu ? 'min-h-12 pb-3.5' : 'h-12')}>
      <div className="min-w-0 flex-1 flex items-baseline gap-3">
        <h1 className={cn('font-semibold tracking-tight whitespace-nowrap', noMenu ? 'text-[22px]' : 'text-[15px]')}><TituloDoMenu title={title} /></h1>
        <div className="text-[11.5px] text-muted-foreground whitespace-nowrap truncate">{breadcrumb}</div>
      </div>
      <div className="flex items-center gap-2 shrink-0">{right}</div>
    </header>
  );
}
