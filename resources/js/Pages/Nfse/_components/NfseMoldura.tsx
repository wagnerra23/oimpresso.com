// Moldura das telas de NFS-e (/nfse/emitir e /nfse/{id}).
//
// Com o pacote Fiscal liberado e `fiscal.nfse.view`, a tela entra no FxShell do Fiscal:
// cabeçalho e barra de abas do protótipo (`fiscal-page.jsx`), aba NFS-e ativa — a mesma
// casa da lista (`/nfse` redireciona para `/fiscal/nfse`). Sem isso, as abas do Fiscal
// dariam 403, e a tela fica com o PageHeader canon de antes.
//
// O FxShell mora em Pages/Fiscal/_components: estas telas são a aba NFS-e do Fiscal.

import type { ReactNode } from 'react';

import { PageHeader } from '@/Components/PageHeader';

import FxShell from '../../Fiscal/_components/FxShell';

import '../../../../css/fiscal-cockpit.css';

interface Props {
  abasFiscal: boolean;
  title: string;
  subtitle: string;
  leading?: ReactNode;
  actions?: ReactNode;
  children: ReactNode;
}

export default function NfseMoldura({ abasFiscal, title, subtitle, leading, actions, children }: Props) {
  if (abasFiscal) {
    return (
      <FxShell
        route="nfse"
        title={title}
        crumb={subtitle}
        actions={actions}
        cheats={[
          { keys: ['1'], label: 'Notas fiscais' },
          { keys: ['3'], label: 'Lista de NFS-e' },
        ]}
      >
        <div className="space-y-5" data-contract="nfse-moldura-fiscal">{children}</div>
      </FxShell>
    );
  }

  return (
    <div className="p-6 space-y-5">
      <PageHeader leading={leading} title={title} subtitle={subtitle} actions={actions} />
      {children}
    </div>
  );
}
