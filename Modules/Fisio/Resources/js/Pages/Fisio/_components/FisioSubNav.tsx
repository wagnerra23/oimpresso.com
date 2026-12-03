// FisioSubNav — abas do módulo Fisio, iguais em todas as telas da clínica.
//
// Mesmo padrão do `PontoSubNav` (ADR 0182 · ADR 0418): as abas NÃO são escritas aqui. Elas
// vêm dos `ghosts` que o `DataController::modifyAdminMenu` do Fisio declara na entrada
// "Fisio" do `shell.menu`. Menu e abas saem da mesma lista, então não discordam, e a
// permissão de cada aba (Pesquisa, Relatório) é decidida uma vez só, no servidor.
//
// Sem a entrada "Fisio" no menu (empresa sem o pacote ou usuário sem `fisio.access`), não
// renderiza nada — a rota já devolveria 403 nesse caso.

import { usePage } from '@inertiajs/react';
import PageHeaderTabs, { type PageHeaderGhost } from '@/Components/shared/PageHeaderTabs';

/** Keys dos ghosts declarados no DataController do Fisio. */
export type FisioAba =
  | 'painel'
  | 'agenda'
  | 'pacientes'
  | 'biblioteca'
  | 'protocolos'
  | 'fiscal'
  | 'configuracoes'
  | 'pesquisa'
  | 'relatorio'
  | 'recepcao';

interface ItemDoMenu {
  label?: string;
  ghosts?: PageHeaderGhost[];
}

export default function FisioSubNav({ active }: { active: FisioAba }) {
  const shell = (usePage().props as { shell?: { menu?: ItemDoMenu[] } }).shell;
  const fisio = shell?.menu?.find((m) => m.label?.toLowerCase() === 'fisio');

  if (!fisio?.ghosts?.length) return null;

  return (
    <PageHeaderTabs
      ghosts={fisio.ghosts}
      activeGhostKey={active}
      group="comercial"
      // Todas as abas visíveis e rolagem horizontal até a ativa, como no Ponto (ADR 0418).
      maxVisible={fisio.ghosts.length}
      scrollable
      density="compact"
    />
  );
}
