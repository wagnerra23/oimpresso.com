// Menu "Colunas" — o `MenuColunas` do protótipo (produto-blade.jsx) no `ui/dropdown-menu`.
// É o "Visibilidade da coluna" da lista Blade, agora visível pro operador e lembrado no
// navegador (`oimpresso.produto.lista.colunas`).
//
// "Voltar às larguras de saída" desfaz as larguras arrastadas, que também ficam lembradas no
// navegador (UC-PIDX-16). Só aparece quando há largura ajustada.

import { LayoutGrid } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { BOTAO_TOOLBAR, visibilidadePadrao, type ColunaOpcional } from './tipos';

interface Props {
  colunas: ColunaOpcional[];
  visiveis: Record<string, boolean>;
  aoMudar: (visiveis: Record<string, boolean>) => void;
  /** Há coluna com largura arrastada (lembrada no navegador). */
  larguraAjustada?: boolean;
  aoRestaurarLarguras?: () => void;
  /** Onde o menu abre: o `.cockpit`, que entrega a fonte e os tokens (lápide §5 2026-10-19). */
  container?: HTMLElement | null;
}

export default function MenuColunas({ colunas, visiveis, aoMudar, larguraAjustada = false, aoRestaurarLarguras, container = null }: Props) {
  const n = colunas.filter((c) => visiveis[c.id]).length;
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        {/* Ícone `grid` do `MenuColunas` do protótipo e o tamanho dos botões da toolbar. */}
        <Button variant="outline" size="sm" className={BOTAO_TOOLBAR}>
          <LayoutGrid size={12} aria-hidden /> Colunas <span className="font-mono opacity-60">{n}</span>
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="min-w-[236px]" container={container}>
        {colunas.map((c) => (
          <DropdownMenuCheckboxItem
            key={c.id}
            checked={visiveis[c.id] === true}
            // Mantém o menu aberto: o operador costuma ligar/desligar várias de uma vez.
            onSelect={(e) => e.preventDefault()}
            onCheckedChange={(v) => aoMudar({ ...visiveis, [c.id]: v === true })}
          >
            {c.rotulo}
          </DropdownMenuCheckboxItem>
        ))}
        <DropdownMenuSeparator />
        <DropdownMenuItem onSelect={() => aoMudar(visibilidadePadrao(colunas))}>Voltar ao padrão</DropdownMenuItem>
        {larguraAjustada && aoRestaurarLarguras && (
          <DropdownMenuItem onSelect={aoRestaurarLarguras}>Voltar às larguras de saída</DropdownMenuItem>
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
