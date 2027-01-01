// Filtro de escolha para lista grande (cliente, contato, fornecedor): mesmo rótulo e mesma caixa do `SeletorDoFiltro`, com
// busca. Só os primeiros achados vão para a tela: com 12.885 clientes, a lista inteira travava a página por 6 segundos.
import { useMemo, useState } from 'react';
import { Check, ChevronDown } from 'lucide-react';
import { LETRA_DO_SISTEMA, semAcento } from '@/Components/cockpit/menu-por-ramo/menu';
import { Inline } from '@/Components/layout';
import { Command, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { CampoFiltro } from './CampoFiltro';

export const MAXIMO_NA_LISTA = 50;

type Props = {
  rotulo: string;
  todos: string;
  opcoes: { id: number | string; nome: string }[];
  valor?: string;
  escolher: (valor: string) => void;
};

export function SeletorComBusca({ rotulo, todos, opcoes, valor, escolher }: Props) {
  const [aberto, setAberto] = useState(false);
  const [termo, setTermo] = useState('');

  const indice = useMemo(() => (aberto ? opcoes.filter(o => o.id).map(o => ({ id: String(o.id), nome: o.nome, busca: semAcento(o.nome) })) : []), [aberto, opcoes]);
  const achados = useMemo(() => {
    const palavras = semAcento(termo).split(/\s+/).filter(Boolean);
    return palavras.length === 0 ? indice : indice.filter(o => palavras.every(p => o.busca.includes(p)));
  }, [indice, termo]);
  const escolhido = valor ? (opcoes.find(o => String(o.id) === valor)?.nome ?? 'Fora da lista') : todos;

  const abrir = (abre: boolean) => {
    setAberto(abre);
    if (!abre) setTermo('');
  };
  const aplicar = (novo: string) => {
    abrir(false);
    if (novo !== (valor ?? '')) escolher(novo);
  };
  const marca = (ligado: boolean) => <Check className={ligado ? 'size-4 shrink-0' : 'size-4 shrink-0 opacity-0'} aria-hidden />;

  return (
    <CampoFiltro rotulo={rotulo} largura={valor ? 'w-52' : 'w-52 print:hidden'}>
      <Popover open={aberto} onOpenChange={abrir}>
        <Inline asChild justify="between" className="cw-input text-left">
          <PopoverTrigger role="combobox" aria-label={rotulo} aria-expanded={aberto} title={valor ? escolhido : undefined}>
            <span className="truncate">{escolhido}</span>
            <ChevronDown className="size-4 shrink-0 opacity-50" aria-hidden />
          </PopoverTrigger>
        </Inline>
        <PopoverContent align="start" className={`w-80 max-w-[calc(100vw-2rem)] p-0 ${LETRA_DO_SISTEMA}`}>
          <Command shouldFilter={false} label={rotulo}>
            <CommandInput value={termo} onValueChange={setTermo} placeholder="Digite para buscar" aria-label={`Buscar em ${rotulo}`} />
            <CommandList>
              {termo.trim() === '' ? <CommandItem value="todos" onSelect={() => aplicar('')}>{marca(!valor)}{todos}</CommandItem> : null}
              {achados.slice(0, MAXIMO_NA_LISTA).map(o => (
                <CommandItem key={o.id} value={o.id} onSelect={() => aplicar(o.id)}>{marca(o.id === valor)}{o.nome}</CommandItem>
              ))}
            </CommandList>
          </Command>
          {achados.length === 0 || achados.length > MAXIMO_NA_LISTA ? (
            <p role="status" className="border-t px-3 py-2 text-xs text-muted-foreground">
              {achados.length === 0
                ? 'Nada encontrado. Confira o nome ou tente só uma parte dele.'
                : `Mostrando ${MAXIMO_NA_LISTA} de ${achados.length.toLocaleString('pt-BR')}. Digite para achar os outros.`}
            </p>
          ) : null}
        </PopoverContent>
      </Popover>
    </CampoFiltro>
  );
}
