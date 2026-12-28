import * as React from 'react';
import { Icon } from '@/Components/Icon';
import PageHeaderModuleNav from '@/Components/shared/PageHeaderModuleNav';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import { NomeDaTela } from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { cn } from '@/Lib/utils';

/**
 * PageHeader — cabeçalho padronizado de tela operacional.
 *
 * @deprecated CONGELADO em migração F4 (MANUAL-CSS-JS.md §5) — tela NOVA usa o canon
 * `@/Components/PageHeader` (v3.8 flat 3 zonas · ADR 0189/0190). O ratchet
 * `pageheader-gate` (config/pageheader-shared-baseline.json) falha o CI se uma tela
 * nova importar este arquivo. Tela EXISTENTE migra o header no mesmo PR em que for
 * tocada (aprovação visual por tela). Este arquivo só é deletado quando o contador
 * zerar — até lá segue funcional pras ~104 telas atuais.
 *
 * Layout:
 *   [icon] Titulo grande [⌄ moduleNav]      [slot action]
 *          Descricao opcional abaixo
 *
 * Wagner 2026-05-17: navegação intra-módulo vive dentro do `action` slot
 * (preferiu botões action sobre chips numerados). O slot aceita qualquer
 * ReactNode — pra primary + tabs com overflow, ver `PageHeaderTabs`.
 *
 * Após `hideTopbar=true` virar default no AppShellV2 (mesma data), `moduleNav`
 * prop renderiza um dropdown compacto ⌄ ao lado do título — pega items via
 * `useAutoModuleNav` (Resources/menus/topnav.php). Silencioso se módulo
 * não tem topnav configurado.
 *
 * Uso:
 *   <PageHeader
 *     icon="calendar-clock"
 *     title="Aprovações pendentes"
 *     moduleNav
 *     description="12 solicitações aguardando revisão"
 *     action={<Button variant="ghost" size="sm" onClick={() => router.reload()}>Recarregar</Button>}
 *   />
 *
 * Regras Design System: R-DS-001 (primitivas), R-DS-002 (tokens), R-DS-003 (lucide).
 */
interface Props {
  title: string;
  description?: string;
  icon?: string;
  action?: React.ReactNode;
  /** Quando true, renderiza dropdown ⌄ ao lado do título com outras telas do módulo. */
  moduleNav?: boolean;
  className?: string;
}

export default function PageHeader({ title, description, icon, action, moduleNav, className }: Props) {
  const doMenu = useNomeNoMenu(); // menu por ramo (ADR 0511): o nome da aba, sem o ícone, que já está no menu
  return (
    <div
      data-slot="page-header"
      className={cn(
        'flex flex-col gap-3 pb-4 border-b border-border md:flex-row md:items-center md:justify-between',
        className,
      )}
    >
      <div className="flex items-start gap-3 min-w-0">
        {icon && !doMenu && (
          <div
            aria-hidden
            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
          >
            <Icon name={icon} size={20} />
          </div>
        )}
        <div className="min-w-0">
          <div className="flex items-center gap-2 min-w-0">
            {/* ADR 0110 §Tipografia canon: h1 = text-2xl font-semibold tracking-tight (mobile escala pra text-xl). */}
            <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-foreground leading-tight truncate">
              {doMenu ? <NomeDaTela {...doMenu} /> : title}
            </h1>
            {moduleNav && <PageHeaderModuleNav />}
          </div>
          {description && (
            // ADR 0110 §Tipografia canon: subtitle = text-sm text-muted-foreground leading-relaxed.
            <p className="mt-1 text-sm text-muted-foreground leading-relaxed max-w-2xl">{description}</p>
          )}
        </div>
      </div>
      {action && <div data-slot="page-header-action" className="shrink-0">{action}</div>}
    </div>
  );
}
