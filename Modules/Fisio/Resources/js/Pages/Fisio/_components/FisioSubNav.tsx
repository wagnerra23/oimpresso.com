// FisioSubNav — abas do módulo Fisio, iguais em todas as telas da clínica.
//
// Mesmo padrão do `PontoSubNav` (ADR 0182 · ADR 0418): as abas NÃO são escritas aqui. Elas
// vêm dos `ghosts` que o `DataController::modifyAdminMenu` do Fisio declara na entrada
// "Fisioterapia" do `shell.menu`. Menu e abas saem da mesma lista, então não discordam, e a
// permissão de cada aba (Pesquisa, Relatório) é decidida uma vez só, no servidor.
//
// Sem a entrada do Fisio no menu (empresa sem o pacote ou usuário sem `fisio.access`), não
// renderiza nada — a rota já devolveria 403 nesse caso.

import { usePage } from '@inertiajs/react';
import PageHeaderTabs, { type PageHeaderGhost } from '@/Components/shared/PageHeaderTabs';

/** Keys dos ghosts declarados no DataController do Fisio. */
export type FisioAba =
  | 'painel'
  | 'agenda'
  | 'biblioteca'
  | 'protocolos'
  | 'fiscal'
  | 'configuracoes'
  | 'pesquisa'
  | 'relatorio'
  | 'recepcao';

interface ItemDoMenu {
  label?: string;
  href?: string;
  ghosts?: PageHeaderGhost[];
}

/** O endereço é do módulo Fisio? Aceita absoluto (`url('/fisio')`) e relativo. */
export function ehDoFisio(href?: string): boolean {
  if (!href) return false;
  const caminho = href.replace(/^https?:\/\/[^/]+/i, '');
  return caminho === '/fisio' || caminho.startsWith('/fisio/') || caminho.startsWith('/fisio?');
}

/** A entrada do Fisio no menu: a que aponta para /fisio e publica as abas (`ghosts`). */
export function itemDoFisio(menu?: ItemDoMenu[]): ItemDoMenu | undefined {
  return menu?.find((m) => !!m.ghosts?.length && ehDoFisio(m.href));
}

export default function FisioSubNav({ active }: { active: FisioAba }) {
  const shell = (usePage().props as { shell?: { menu?: ItemDoMenu[] } }).shell;
  // Pelo endereço, não pelo rótulo: o rótulo virou "Fisioterapia" (#11824) e a busca por
  // 'fisio' deixou as telas sem abas para quem tem o acesso completo.
  const fisio = itemDoFisio(shell?.menu);

  if (!fisio?.ghosts?.length) return null;

  return (
    <PageHeaderTabs
      ghosts={fisio.ghosts}
      activeGhostKey={active}
      // Cor do grupo SAÚDE (ADR 0462): o Fisio saiu de COMERCIAL em 2026-12-01.
      group="saude"
      // Todas as abas visíveis e rolagem horizontal até a ativa, como no Ponto (ADR 0418).
      maxVisible={fisio.ghosts.length}
      scrollable
      density="compact"
    />
  );
}
