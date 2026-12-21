// FiltroCliente — filtro "Cliente" da tela Remessas, com busca no servidor.
//
// Antes o filtro era um Select com a lista inteira de clientes da empresa (prop deferida
// `filters.customers`). Medido em produção em 2026-12-18: 12.880 opções, e o navegador ficava
// 19,7 s com a thread presa desenhando todas no Select (o Radix monta os itens mesmo fechado).
//
// Agora é o papel "combobox" do Design System (REGISTRY_DS_COMPONENTES §Combobox): Popover +
// Command com `shouldFilter={false}`, porque quem filtra é o servidor. A busca vai em
// `GET /shipments/clientes?q=` (SellController::shipmentsClientes), com a mesma permissão da
// tela, e devolve só id e nome, no máximo 20.
import { useEffect, useState } from 'react';
import { Check, ChevronDown } from 'lucide-react';
import { Command, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';

export interface ClienteOpcao {
  id: number;
  nome: string;
}

const ESPERA_MS = 300;
const MINIMO = 2;

interface Props {
  url: string;
  /** Cliente escolhido; null = Todos. */
  valor: ClienteOpcao | null;
  onChange: (cliente: ClienteOpcao | null) => void;
}

export default function FiltroCliente({ url, valor, onChange }: Props) {
  const [aberto, setAberto] = useState(false);
  const [busca, setBusca] = useState('');
  const [resultados, setResultados] = useState<ClienteOpcao[]>([]);
  const [estado, setEstado] = useState<'parado' | 'buscando' | 'erro'>('parado');

  useEffect(() => {
    const termo = busca.trim();
    if (termo.length < MINIMO) {
      setResultados([]);
      setEstado('parado');
      return;
    }
    // "Buscando…" já na tecla: sem isso, durante a espera a lista dizia "Nenhum cliente encontrado".
    setEstado('buscando');
    const controle = new AbortController();
    const espera = window.setTimeout(async () => {
      try {
        const res = await fetch(`${url}?q=${encodeURIComponent(termo)}`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: controle.signal,
        });
        if (!res.ok) throw new Error(String(res.status));
        const json = (await res.json()) as { clientes?: ClienteOpcao[] };
        setResultados(json.clientes ?? []);
        setEstado('parado');
      } catch (e) {
        if ((e as Error).name === 'AbortError') return;
        setResultados([]);
        setEstado('erro');
      }
    }, ESPERA_MS);
    return () => {
      window.clearTimeout(espera);
      controle.abort();
    };
  }, [busca, url]);

  const escolher = (c: ClienteOpcao | null) => {
    onChange(c);
    setAberto(false);
    setBusca('');
  };

  // "Todos" fica sempre na lista, então o CommandEmpty do cmdk nunca apareceria: a dica é uma linha própria.
  const termo = busca.trim();
  const dica =
    estado === 'erro'
      ? 'Não foi possível buscar clientes.'
      : termo.length < MINIMO
        ? 'Digite ao menos 2 letras do nome ou o código.'
        : estado === 'buscando'
          ? 'Buscando…'
          : 'Nenhum cliente encontrado.';

  return (
    <Stack gap={1} className="text-xs text-muted-foreground">
      <span id="rem-cliente-rotulo">Cliente</span>
      <Popover open={aberto} onOpenChange={setAberto}>
        {/* Mesma base visual dos outros filtros (o SelectTrigger usa `cw-input`): altura, raio, fonte e seta. */}
        <PopoverTrigger asChild>
          <Inline asChild gap={2} justify="between">
            <button
              type="button"
              role="combobox"
              aria-expanded={aberto}
              aria-controls="rem-cliente-lista"
              aria-labelledby="rem-cliente-rotulo"
              data-contract="filtro-cliente"
              className="cw-input w-full text-left text-foreground"
            >
              <span className="truncate">{valor ? valor.nome : 'Todos'}</span>
              <ChevronDown className="size-4 shrink-0 text-muted-foreground opacity-50" aria-hidden />
            </button>
          </Inline>
        </PopoverTrigger>
        <PopoverContent id="rem-cliente-lista" className="w-[var(--radix-popover-trigger-width)] min-w-64 p-0" align="start">
          <Command shouldFilter={false}>
            <CommandInput placeholder="Buscar cliente por nome ou código…" value={busca} onValueChange={setBusca} />
            <CommandList>
              <CommandGroup>
                <CommandItem value="__todos__" onSelect={() => escolher(null)}>
                  <Check className={cn('mr-2 size-4', valor === null ? 'opacity-100' : 'opacity-0')} />
                  Todos
                </CommandItem>
                {resultados.map((c) => (
                  <CommandItem key={c.id} value={String(c.id)} onSelect={() => escolher(c)}>
                    <Check className={cn('mr-2 size-4', valor?.id === c.id ? 'opacity-100' : 'opacity-0')} />
                    <span className="truncate">{c.nome}</span>
                  </CommandItem>
                ))}
              </CommandGroup>
              {resultados.length === 0 && (
                <p data-contract="filtro-cliente-dica" className="px-3 pb-3 text-xs text-muted-foreground">{dica}</p>
              )}
            </CommandList>
          </Command>
        </PopoverContent>
      </Popover>
    </Stack>
  );
}
