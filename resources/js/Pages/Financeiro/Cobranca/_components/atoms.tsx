// atoms.tsx — só o que é da Cobrança e não existe no Design System.
//
// 2026-12-09: Btn, StatusBadge, KpiCard, PageHeader e Field SAÍRAM daqui. Eram reimplementações
// de componentes que o DS já tem (`@/Components/ui/button`, `@/Components/ui/badge`,
// `@/Components/shared/KpiCard`, `@/Components/PageHeader`, `@/Components/ui/label`), e o scorecard
// da tela cobrava isso na dimensão internal_consistency. O que fica são os dois chips do domínio
// (gateway+tipo, origem), que não têm equivalente no DS, e o mapa de status para o `Badge` do DS.
import {
  DRIVERS, TIPOS, ORIGENS,
  cn, type CobrancaStatus, type CobrancaTipo, type GatewayKey, type OrigemType,
} from '../_lib/cobranca-shared';
import { Badge } from '@/Components/ui/badge';

type BadgeVariant = 'success' | 'info' | 'danger' | 'outline';

// `neutral` ficou de fora de propósito: medido no axe, o texto dele sobre o próprio fundo dá
// 4,46:1 a 12px, abaixo do AA. `outline` herda a cor do texto e passa.
const STATUS_BADGE: Record<CobrancaStatus, { variant: BadgeVariant; label: string }> = {
  emitida:   { variant: 'info',    label: 'Emitida' },
  paga:      { variant: 'success', label: 'Paga' },
  vencida:   { variant: 'danger',  label: 'Vencida' },
  cancelada: { variant: 'outline', label: 'Cancelada' },
  erro:      { variant: 'danger',  label: 'Erro' },
  pending:   { variant: 'outline', label: 'Pendente' },
};

export function CobrancaStatusBadge({ status }: { status: CobrancaStatus }) {
  const s = STATUS_BADGE[status];
  if (!s) return null;
  return <Badge variant={s.variant} dot>{s.label}</Badge>;
}

export function GatewayTipoChip({ gateway, tipo, compact = false }: {
  gateway: GatewayKey;
  tipo: CobrancaTipo;
  compact?: boolean;
}) {
  const drv = DRIVERS[gateway];
  const tp = TIPOS[tipo];
  if (!drv || !tp) return null;
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className={cn(
        'min-w-5 h-5 px-0.5 rounded-sm grid place-items-center text-white text-[11px] leading-none font-bold tracking-tight shrink-0',
        drv.dot,
      )} title={drv.nome}>{drv.sigla}</span>
      {!compact && (
        <span className={cn('text-[11px] font-medium px-1 py-0.5 rounded', tp.bg, tp.fg)}>
          {tp.short}
        </span>
      )}
    </span>
  );
}

export function OrigemChip({ tipo, label, onClick }: {
  tipo: OrigemType;
  label?: string;
  onClick?: () => void;
}) {
  const o = ORIGENS[tipo];
  if (!o) return null;
  const Tag = onClick ? 'button' : 'span';
  return (
    <Tag
      onClick={onClick}
      className={cn(
        'inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded transition',
        o.bg, o.fg, onClick && 'hover:opacity-80 cursor-pointer',
      )}
    >
      {label || o.label}
    </Tag>
  );
}
