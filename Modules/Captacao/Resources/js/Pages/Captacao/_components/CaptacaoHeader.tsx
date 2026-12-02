// CaptacaoHeader — o header de TODA tela da Captação (ADR 0470 · protótipo CaptProjetos/CaptProjeto).
//
// Molde do `FisioAreaHeader`: canon `PageHeader` + `below` com as abas do módulo. As abas vêm do
// `ModuleTabs`, que lê os `ghosts` publicados pelo `DataController` da Captação — uma definição só
// para o menu e para as abas (Projetos · Fontes · Emendas · Aportes · Prestação de contas).
// O breadcrumb fica no `AppShellV2` (`breadcrumbItems`), passado pelo `layout` de cada tela.

import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';

export type CaptacaoAba = 'projetos' | 'fontes' | 'emendas' | 'aportes' | 'prestacao';

export interface CaptacaoHeaderProps {
  /** Aba do módulo em que a tela mora. */
  active: CaptacaoAba;
  title: string;
  subtitle?: ReactNode;
  actions?: ReactNode;
  /** Abaixo das abas (faixa de informações, progresso…). */
  children?: ReactNode;
}

export default function CaptacaoHeader({ active, title, subtitle, actions, children }: CaptacaoHeaderProps) {
  return (
    <div>
      <PageHeader
        title={title}
        subtitle={subtitle}
        actions={actions}
        below={
          <div className="px-6 pt-3">
            <ModuleTabs modulo="Captação" active={active} />
          </div>
        }
      />
      {children}
    </div>
  );
}

/** Breadcrumb do AppShellV2: Captação › <tela> [› <item>]. */
export function trilhaCaptacao(tela: string, href?: string, item?: string): Array<{ label: string; href?: string }> {
  const trilha: Array<{ label: string; href?: string }> = [{ label: 'Captação', href: '/captacao/projetos' }];
  trilha.push(item ? { label: tela, href } : { label: tela });
  if (item) trilha.push({ label: item });
  return trilha;
}