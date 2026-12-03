// FisioAreaHeader — o header de TODA tela da clínica no Fisio.
//
// Antes cada tela montava o próprio `<PageHeader>` só com título e subtítulo, e a navegação
// entre as telas existia apenas no submenu lateral de 11 itens. Agora o header é um só, no
// molde do `PontoAreaHeader` (canon `PageHeader` + `below` com as abas de área):
//   · Zona L — marca do módulo + título e subtítulo da tela;
//   · Zona R — as ações da tela (cada tela passa as suas);
//   · faixa abaixo — `FisioSubNav`, as abas do módulo, com a aba da tela marcada.
//
// A ficha do paciente usa o `FisioPacienteHeader` (abas do paciente), não este: duas barras
// de abas empilhadas confundem mais do que orientam.

import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import FisioSubNav, { type FisioAba } from './FisioSubNav';

export interface FisioAreaHeaderProps {
  /** Aba do módulo em que a tela mora. Sem aba (Pacientes e a ficha moram na SAÚDE, lote N1),
   *  o header sai sem a faixa de abas do Fisio. */
  active?: FisioAba;
  title: string;
  subtitle?: ReactNode;
  actions?: ReactNode;
}

export default function FisioAreaHeader({ active, title, subtitle, actions }: FisioAreaHeaderProps) {
  return (
    <div data-contract="fisio-area-header">
      <PageHeader
        leading={
          <span aria-hidden className="mr-2 inline-flex translate-y-[1px] align-middle text-muted-foreground">
            <Icon name="heart-pulse" size={18} strokeWidth={1.8} />
          </span>
        }
        title={title}
        subtitle={subtitle}
        actions={actions}
        below={
          active ? (
            <div className="px-6 pt-[15px]">
              <FisioSubNav active={active} />
            </div>
          ) : undefined
        }
      />
    </div>
  );
}
