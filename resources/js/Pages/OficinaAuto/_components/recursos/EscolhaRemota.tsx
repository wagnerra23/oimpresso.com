// Escolha com busca no servidor (pessoa, fornecedor, compra…): Popover + Command, sem carregar a lista inteira.
import { ChevronsUpDown } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { cn } from '@/Lib/utils';
import { pedir } from './api';

/** `detalhe` (código e saldo) e `preco` vêm só na busca de peça. */
export interface Opcao { id: number; nome: string; detalhe?: string; preco?: number | null }
export type TipoDeBusca = 'usuario' | 'cliente' | 'fornecedor' | 'seguradora' | 'unidade' | 'compra' | 'veiculo' | 'peca' | 'conversa';

interface Props<O extends Opcao> {
  id: string;
  /** Busca da lista geral; ou `url`, de uma rota própria que responde `{ opcoes }`. */
  tipo?: TipoDeBusca;
  url?: string;
  valor: O | null;
  onEscolher: (v: O | null) => void;
  /** Texto menor ao lado do nome, como o saldo da peça. */
  detalhe?: (o: O) => string | null;
  /** Mostra "Nenhum" no topo, para tirar a escolha. */
  opcional?: boolean;
  invalido?: boolean;
}

export default function EscolhaRemota<O extends Opcao = Opcao>({ id, tipo, url, valor, onEscolher, detalhe, opcional = false, invalido = false }: Props<O>) {
  const [aberto, setAberto] = useState(false);
  const [q, setQ] = useState('');
  const [opcoes, setOpcoes] = useState<O[] | null>(null);
  const [falhou, setFalhou] = useState(false);

  useEffect(() => {
    if (!aberto) return;
    let vale = true;
    setOpcoes(null);
    setFalhou(false);
    const espera = setTimeout(() => {
      pedir<{ opcoes: O[] }>(`${url ? `${url}?` : `opcoes?tipo=${tipo}&`}q=${encodeURIComponent(q)}`)
        .then((r) => { if (vale) setOpcoes(r.opcoes); })
        .catch(() => { if (vale) { setOpcoes([]); setFalhou(true); } });
    }, q === '' ? 0 : 250);
    return () => { vale = false; clearTimeout(espera); };
  }, [aberto, q, tipo, url]);

  const escolher = (v: O | null) => { onEscolher(v); setAberto(false); setQ(''); };

  return (
    <Popover open={aberto} onOpenChange={setAberto}>
      <PopoverTrigger asChild>
        <Button id={id} type="button" variant="outline" role="combobox" aria-expanded={aberto} aria-invalid={invalido} className="w-full justify-between font-normal">
          <span className={cn('min-w-0 overflow-hidden text-ellipsis', !valor && 'text-muted-foreground')}>{valor?.nome ?? 'Escolha'}</span>
          <ChevronsUpDown className="size-4 shrink-0 opacity-50" aria-hidden />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-[var(--radix-popover-trigger-width)] min-w-64 p-0" align="start">
        <Command shouldFilter={false}>
          <CommandInput placeholder="Buscar" value={q} onValueChange={setQ} />
          <CommandList>
            <CommandEmpty>{opcoes === null ? 'Buscando…' : falhou ? 'A busca falhou. Tente de novo.' : 'Nada encontrado.'}</CommandEmpty>
            <CommandGroup>
              {opcional && valor ? <CommandItem value="nenhum" onSelect={() => escolher(null)}>Nenhum</CommandItem> : null}
              {(opcoes ?? []).map((o) => {
                const menor = detalhe ? detalhe(o) : o.detalhe;
                return (
                  <CommandItem key={o.id} value={String(o.id)} onSelect={() => escolher(o)}>
                    <span className="min-w-0 break-words">{o.nome}{menor ? <span className="block text-xs text-muted-foreground">{menor}</span> : null}</span>
                  </CommandItem>
                );
              })}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
