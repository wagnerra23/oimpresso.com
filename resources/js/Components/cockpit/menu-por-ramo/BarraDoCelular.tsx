// Barra fixa do celular: menu, nome do lugar e busca. A ação principal é o botão que cada tela já tem.
import { Menu, Search } from 'lucide-react';
import { Inline } from '@/Components/layout';
import type { OndeEstou } from './menu';

const BOTAO = 'inline-flex size-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

export default function BarraDoCelular({ onde, titulo, menuAberto, onMenu, onBuscar }: {
  onde: OndeEstou | null;
  titulo: string;
  menuAberto: boolean;
  onMenu: () => void;
  onBuscar: () => void;
}) {
  return (
    <Inline asChild className="h-14 gap-0.5 border-b border-border bg-background px-1.5">
      <header data-contract="barra-do-celular">
        <button type="button" className={BOTAO} onClick={onMenu} aria-label={menuAberto ? 'Fechar menu' : 'Abrir menu'} aria-expanded={menuAberto}>
          <Menu size={21} aria-hidden="true" />
        </button>
        <span className="min-w-0 flex-1 truncate text-base font-bold">{onde?.lugar.nome ?? titulo}</span>
        <button type="button" className={BOTAO} onClick={onBuscar} aria-label="Buscar tela ou ação">
          <Search size={20} aria-hidden="true" />
        </button>
      </header>
    </Inline>
  );
}
