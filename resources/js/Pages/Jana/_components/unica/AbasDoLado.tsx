// As abas do painel ao lado (UC-JUNICA-23). Largo: no fim da barra de cima, já com uma aba.
// Estreito: na linha do título do painel, como um menu com o nome da aba à vista, como no protótipo.
//
// Teclado (padrão de abas do WAI-ARIA): só a aba à vista entra no Tab, as setas trocam de aba e
// Delete fecha. O X fica dentro da aba, só para o mouse: um botão a mais dentro da lista de abas é
// filho proibido para o leitor de tela.

import { ChevronDown, X } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { cn } from '@/Lib/utils';
import type { RegistroLigado } from './motor';
import { chaveDe } from './abas';

export default function AbasDoLado({
  abas,
  ativa,
  estreito,
  apertada = false,
  onEscolher,
  onFechar,
  onEsc,
}: {
  abas: RegistroLigado[];
  ativa: string | null;
  estreito: boolean;
  /** Barra apertada (até 1.100 px): as abas podem ocupar até 58%, como no protótipo. */
  apertada?: boolean;
  onEscolher: (chave: string) => void;
  onFechar: (chave: string) => void;
  /** Esc com o foco numa aba: fecha o painel (largo, as abas ficam fora dele). */
  onEsc?: () => void;
}) {
  const primeira = abas[0];
  if (!primeira) return null;
  const focarAtiva = () => requestAnimationFrame(() => document.getElementById('jana-aba-ativa')?.focus());

  if (estreito) {
    const atual = abas.find((r) => chaveDe(r) === ativa) ?? primeira;
    return (
      <div className="min-w-0 flex-1" data-contract="unica-abas">
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="outline" size="sm" className="min-h-11 w-full justify-between" aria-label={`${atual.rotulo}. Abertos ao lado: ${abas.length}`}>
              <span className="truncate">{atual.rotulo}</span>
              <ChevronDown className="size-4 shrink-0" aria-hidden />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start">
            {abas.map((r) => (
              <DropdownMenuItem key={chaveDe(r)} className="min-h-11" onSelect={() => onEscolher(chaveDe(r))}>
                {r.rotulo}
              </DropdownMenuItem>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    );
  }

  return (
    <>
    <span id="jana-aba-dica" hidden>
      Delete fecha a aba.
    </span>
    <Inline
      gap={1}
      align="end"
      // eslint-disable-next-line no-restricted-syntax -- abas de registro com fechar por aba, setas e Delete: o SubNav do DS não fecha aba nem troca pelas setas
      role="tablist"
      aria-label="Abertos ao lado"
      data-contract="unica-abas"
      className={cn('-my-1 ml-1.5 min-w-0 shrink self-stretch overflow-hidden border-l border-border pl-1.5', apertada ? 'max-w-[58%]' : 'max-w-[46%]')}
      onKeyDown={(e) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        const i = abas.findIndex((r) => chaveDe(r) === ativa);
        const prox = abas[(i + (e.key === 'ArrowRight' ? 1 : abas.length - 1)) % abas.length];
        if (!prox) return;
        e.preventDefault();
        onEscolher(chaveDe(prox));
        focarAtiva();
      }}
    >
      {abas.map((r) => {
        const k = chaveDe(r);
        const on = k === ativa;
        return (
          <Button
            key={k}
            variant="ghost"
            size="sm"
            role="tab"
            id={on ? 'jana-aba-ativa' : undefined}
            aria-selected={on}
            aria-controls={on ? 'jana-lado-conteudo' : undefined}
            tabIndex={on || (!ativa && r === primeira) ? 0 : -1}
            title={r.rotulo}
            aria-describedby="jana-aba-dica"
            className={cn(
              'h-full min-w-18 max-w-44 flex-1 basis-0 gap-1 rounded-b-none border-b-2 pr-1.5',
              on ? 'border-primary bg-muted font-semibold text-foreground' : 'border-transparent font-normal text-muted-foreground',
            )}
            onClick={() => onEscolher(k)}
            onKeyDown={(e) => {
              if (e.key === 'Escape' && onEsc) {
                e.preventDefault();
                onEsc();
                return;
              }
              if (e.key !== 'Delete') return;
              e.preventDefault();
              onFechar(k);
              focarAtiva();
            }}
          >
            <span className="truncate">{r.rotulo}</span>
            <Inline asChild gap={0} justify="center" className="size-6 shrink-0 rounded text-muted-foreground hover:bg-background hover:text-foreground">
              <span
                aria-hidden
                data-fechar-aba={k}
                title={`Fechar a aba ${r.rotulo}`}
                onClick={(e) => {
                  e.stopPropagation();
                  onFechar(k);
                }}
              >
                <X className="size-3.5" />
              </span>
            </Inline>
          </Button>
        );
      })}
    </Inline>
    </>
  );
}
