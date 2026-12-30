// Barra fixa do celular: menu, nome da empresa e busca. O nome da tela já está na aba e no título, logo abaixo.
// A ação principal é o botão que cada tela já tem.
import type { ReactNode } from 'react';
import { Menu, Search } from 'lucide-react';
import { Inline } from '@/Components/layout';

const BOTAO = 'inline-flex size-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

export default function BarraDoCelular({ empresa, menuAberto, onMenu, onBuscar, acoes }: {
  empresa: string;
  menuAberto: boolean;
  onMenu: () => void;
  onBuscar: () => void;
  /** O que o layout põe entre o nome da empresa e a busca (o sino). */
  acoes?: ReactNode;
}) {
  return (
    <Inline asChild className="h-14 gap-0.5 border-b border-border bg-background px-1.5">
      <header data-contract="barra-do-celular">
        <button type="button" className={BOTAO} onClick={onMenu} aria-label={menuAberto ? 'Fechar menu' : 'Abrir menu'} aria-expanded={menuAberto}>
          <Menu size={21} aria-hidden="true" />
        </button>
        <span className="min-w-0 flex-1 truncate text-base font-bold">{empresa}</span>
        {acoes}
        <button type="button" className={BOTAO} onClick={onBuscar} aria-label="Buscar tela ou ação">
          <Search size={20} aria-hidden="true" />
        </button>
      </header>
    </Inline>
  );
}
