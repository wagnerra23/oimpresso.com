// Menu por ramo: as ações que ficavam no `⋯` das abas, ao lado do botão principal. Fora dele, nada.
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import PageHeaderTabs, { type PageHeaderOverflowItem } from '@/Components/shared/PageHeaderTabs';

export default function AcoesDaTela({ itens }: { itens: PageHeaderOverflowItem[] }) {
  return useAbasNoShell() && itens.length > 0 ? <PageHeaderTabs className="shrink-0" extraOverflowItems={itens} rotuloDoMais="Mais ações" /> : null;
}
