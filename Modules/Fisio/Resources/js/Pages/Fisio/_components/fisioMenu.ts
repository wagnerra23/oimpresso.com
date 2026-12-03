// Onde mora a entrada do Fisio no `shell.menu` — fora do FisioSubNav.tsx para o arquivo do
// componente exportar só componente (react-refresh/only-export-components).

import type { PageHeaderGhost } from '@/Components/shared/PageHeaderTabs';

export interface ItemDoMenu {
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
