// AssociacaoHeader — o header de TODA tela da Associação (ADR 0470 D6 · canvas aprovado "Associação").
//
// Molde do `FisioAreaHeader`/`CaptacaoHeader`: canon `PageHeader` + `below` com as abas do módulo.
// As abas vêm do `ModuleTabs`, que lê os `ghosts` publicados pelo DataController do Associacoes —
// uma definição só para menu e abas (Painel · Associadas · Mensalidades · Assembleias · Documentos e
// diretoria · Dossiê). Cada associação é uma empresa (ADR 0470 D0): nenhuma aba pede id.
// O breadcrumb fica no `AppShellV2` (`breadcrumbItems`), passado pelo `layout` de cada tela.

import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';

export type AssociacaoAba = 'painel' | 'associadas' | 'mensalidades' | 'assembleias' | 'documentos' | 'dossie';

export interface AssociacaoHeaderProps {
  active: AssociacaoAba;
  title: string;
  subtitle?: ReactNode;
  actions?: ReactNode;
  /** Contagem por aba (ex.: { mensalidades: 9 }). */
  badges?: Partial<Record<AssociacaoAba, number | null>>;
}

export default function AssociacaoHeader({ active, title, subtitle, actions, badges }: AssociacaoHeaderProps) {
  return (
    <div>
      <PageHeader
        title={title}
        subtitle={subtitle}
        actions={actions}
        below={
          <div className="px-6 pt-3">
            <ModuleTabs modulo={['Associação', 'Associações']} active={active} badges={badges} />
          </div>
        }
      />
    </div>
  );
}

/** Breadcrumb do AppShellV2: Associação › <tela> [› <item>]. */
export function trilhaAssociacao(tela: string, href?: string, item?: string): Array<{ label: string; href?: string }> {
  const trilha: Array<{ label: string; href?: string }> = [{ label: 'Associação', href: '/associacoes' }];
  trilha.push(item ? { label: tela, href } : { label: tela });
  if (item) trilha.push({ label: item });
  return trilha;
}