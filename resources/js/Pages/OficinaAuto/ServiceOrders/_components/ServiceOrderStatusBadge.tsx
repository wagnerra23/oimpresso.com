// ServiceOrderStatusBadge — pílula visual do estado da OS
// Combina status (FSM ou string-livre V0) + orderType + flag overdue numa label semântica.
// Cores = tokens semânticos do DS (success/warning/destructive-soft + -fg) — sem paleta crua.

import { cn } from '@/Lib/utils';

export interface ServiceOrderStatusBadgeProps {
  status: string;
  // ADR 0265: domínio = reparo — order_type ∈ {manutencao, mecanica}
  orderType?: 'manutencao' | 'mecanica' | null;
  isOverdue?: boolean;
  className?: string;
}

interface BadgeStyle {
  label: string;
  classes: string;
}

function resolveBadge({ status, isOverdue }: ServiceOrderStatusBadgeProps): BadgeStyle {
  // Atrasada tem prioridade visual máxima (qualquer tipo de reparo ativo).
  if (isOverdue && !['concluida', 'cancelada', 'entregue'].includes(status)) {
    return {
      label: 'Atrasada',
      classes: 'bg-destructive-soft text-destructive-fg border-destructive/20',
    };
  }

  // Estados terminais (independem do tipo).
  if (status === 'concluida') {
    return {
      label: 'Concluída',
      classes: 'bg-success-soft text-success-fg border-success/20',
    };
  }
  if (status === 'cancelada') {
    return {
      label: 'Cancelada',
      classes: 'bg-muted text-muted-foreground border-border',
    };
  }
  if (status === 'entregue') {
    return {
      label: 'Entregue',
      classes: 'bg-success-soft text-success-fg border-success/20',
    };
  }

  // Estados ativos — diferencia pelo status (FSM reparo).
  switch (status) {
    case 'aberta':
      return {
        label: 'Aberta',
        classes: 'bg-muted text-muted-foreground border-border',
      };
    case 'orcamento':
      return {
        label: 'Aguardando aprovação',
        classes: 'bg-warning-soft text-warning-fg border-warning/40',
      };
    case 'aprovada':
      return {
        label: 'Aprovada',
        classes: 'bg-success-soft text-success-fg border-success/20',
      };
    case 'em_servico':
      return {
        label: 'Em serviço',
        classes: 'bg-warning-soft text-warning-fg border-warning/40',
      };
    case 'em_producao':
      return {
        label: 'Em produção',
        classes: 'bg-warning-soft text-warning-fg border-warning/40',
      };
    default:
      return {
        label: status,
        classes: 'bg-muted text-muted-foreground border-border',
      };
  }
}

export default function ServiceOrderStatusBadge(props: ServiceOrderStatusBadgeProps) {
  const { label, classes } = resolveBadge(props);
  return (
    <span
      className={cn(
        'inline-block px-2 py-0.5 text-xs font-medium rounded border whitespace-nowrap',
        classes,
        props.className,
      )}
    >
      {label}
    </span>
  );
}
