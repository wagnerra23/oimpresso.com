// Busca de telas e ações do menu desta pessoa, pelo nome novo ou pelo antigo. Tudo já veio no menu: sem pedido ao servidor.
import { useEffect, useMemo, useState } from 'react';
import { Users } from 'lucide-react';
import { Icon } from '@/Components/Icon';
import { cn } from '@/Lib/utils';
import { navegarNoShell } from '@/Lib/navegar-no-shell';
import { Command, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { LETRA_DO_SISTEMA, enderecoDo, procurar, sugestoes, type Achado, type MenuNovo } from './menu';
import { telasRecentes } from './recentes';

export default function BuscaDeTelas({ menu, open, onOpenChange, onEquipe, irPara = navegarNoShell, container }: {
  menu: MenuNovo;
  open: boolean;
  onOpenChange: (aberta: boolean) => void;
  /** Busca de tarefas da equipe, só para quem tem o Chamados no menu. */
  onEquipe?: () => void;
  /** Como a tela abre: na tela antiga, com carga completa. */
  irPara?: (href: string) => void;
  /** Onde a janela monta; sem ele, no <body>. */
  container?: HTMLElement | null;
}) {
  const [texto, setTexto] = useState('');
  useEffect(() => {
    if (!open) setTexto('');
  }, [open]);
  const achados = procurar(menu, texto);
  const ir = (href: string) => {
    onOpenChange(false);
    irPara(href);
  };
  const vazio = texto.trim() === '';
  const antes = useMemo(() => (open ? sugestoes(menu, telasRecentes(), window.location.pathname + window.location.search) : { recentes: [], acoes: [] }), [open, menu]);
  const linha = (a: Achado) => (
    <CommandItem key={`${a.acao ? 'acao' : 'tela'} ${a.tela.href}`} value={`${a.acao ? 'acao' : 'tela'} ${a.tela.href}`} onSelect={() => ir(a.tela.href)} className="min-h-12">
      <Icon name={a.icone} size={16} aria-hidden="true" style={a.cor === undefined ? undefined : { color: `oklch(0.6 0.13 ${a.cor})` }} />
      <span className="min-w-0">
        <span className="block truncate font-medium">{a.tela.nome}</span>
        <span className="block truncate text-xs text-muted-foreground">{a.caminho}{a.antes && ` · antes: ${a.antes}`}</span>
      </span>
    </CommandItem>
  );

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent container={container} className={cn('overflow-hidden p-0 md:top-[14vh] md:translate-y-0 max-md:top-0 max-md:left-0 max-md:h-dvh max-md:max-w-none max-md:translate-x-0 max-md:translate-y-0 max-md:rounded-none', LETRA_DO_SISTEMA)} data-contract="busca-de-telas">
        <DialogHeader className="sr-only">
          <DialogTitle>Buscar tela ou ação</DialogTitle>
          <DialogDescription>Digite o nome da tela, novo ou antigo.</DialogDescription>
        </DialogHeader>
        <Command shouldFilter={false} label="Buscar tela ou ação" className="**:data-[slot=command-input-wrapper]:h-14 **:data-[slot=command-input-wrapper]:pr-14">
          <CommandInput value={texto} onValueChange={setTexto} placeholder="Buscar tela ou ação" className="text-base" />
          <CommandList className="max-md:max-h-none md:max-h-[420px]">
            {vazio && (
              <>
              {antes.recentes.length > 0 && <CommandGroup heading="Abertas há pouco">{antes.recentes.map(linha)}</CommandGroup>}
              {antes.acoes.length > 0 && <CommandGroup heading="Criar">{antes.acoes.map(linha)}</CommandGroup>}
              </>
            )}
            {vazio && antes.recentes.length + antes.acoes.length === 0 && (
              <CommandGroup heading="Começar por">
                {menu.topo.concat(menu.grupos.flatMap((g) => g.lugares)).slice(0, 6).map((l) => (
                  <CommandItem key={l.chave} value={l.chave} onSelect={() => ir(enderecoDo(l))} className="min-h-11">
                    <Icon name={l.icone} size={16} aria-hidden="true" />
                    <span>{l.nome}</span>
                  </CommandItem>
                ))}
              </CommandGroup>
            )}
            {!vazio && achados.length === 0 && <p className="px-4 py-6 text-center text-sm text-muted-foreground" role="status">Nenhuma tela com esse nome no seu menu.<span className="mt-1 block">Se você precisa de uma que não aparece, peça o acesso a quem administra o sistema.</span></p>}
            {achados.length > 0 && (
              <CommandGroup heading="Telas e ações">
                {achados.map(linha)}
              </CommandGroup>
            )}
            {onEquipe && (
              <CommandGroup heading="Equipe">
                <CommandItem value="equipe" onSelect={() => { onOpenChange(false); onEquipe(); }} className="min-h-11">
                  <Users aria-hidden="true" />
                  <span>Buscar tarefas da equipe</span>
                </CommandItem>
              </CommandGroup>
            )}
          </CommandList>
        </Command>
      </DialogContent>
    </Dialog>
  );
}
