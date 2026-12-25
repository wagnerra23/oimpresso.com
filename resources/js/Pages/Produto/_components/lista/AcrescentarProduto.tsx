// "Acrescentar produto" da edição em massa (UC-PBULK-17): busca por nome ou SKU e põe o produto no
// fim da lista aberta, sem voltar para a consulta e sem perder o que já foi digitado. Usa os mesmos
// endereços da tela antiga: /products/list-no-variation e /products/get-product-to-edit/{id}.
import { useEffect, useState } from 'react';
import { Plus } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Command, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';

interface Achado {
  product_id: number;
  name: string;
  sku: string | null;
}

async function ler<T>(url: string, signal?: AbortSignal): Promise<T> {
  const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal });
  if (!r.ok) throw new Error(String(r.status));
  return (await r.json()) as T;
}

export function AcrescentarProduto<P>({ jaNaLista, onAcrescentar }: { jaNaLista: number[]; onAcrescentar: (p: P) => void }) {
  const [aberto, setAberto] = useState(false);
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<Achado[]>([]);
  const [estado, setEstado] = useState<'parado' | 'buscando' | 'erro'>('parado');
  const termo = busca.trim();

  useEffect(() => {
    if (termo.length < 2) {
      setAchados([]);
      setEstado('parado');
      return;
    }
    setEstado('buscando');
    const controle = new AbortController();
    const espera = window.setTimeout(() => {
      ler<Achado[]>(`/products/list-no-variation?term=${encodeURIComponent(termo)}`, controle.signal)
        .then((r) => {
          setAchados(r.slice(0, 20));
          setEstado('parado');
        })
        .catch((e: Error) => {
          if (e.name !== 'AbortError') setEstado('erro');
        });
    }, 300);
    return () => {
      window.clearTimeout(espera);
      controle.abort();
    };
  }, [termo]);

  const escolher = async (a: Achado) => {
    setAberto(false);
    setBusca('');
    if (jaNaLista.includes(Number(a.product_id))) {
      toast.info(`${a.name} já está na lista.`);
      return;
    }
    try {
      onAcrescentar(await ler<P>(`/products/get-product-to-edit/${a.product_id}`));
    } catch {
      toast.error(`Não foi possível acrescentar ${a.name}.`);
    }
  };

  const dica =
    termo.length < 2 ? 'Digite ao menos 2 letras do nome ou do SKU.'
    : estado === 'buscando' ? 'Buscando…'
    : estado === 'erro' ? 'Não foi possível buscar produtos.'
    : 'Nenhum produto encontrado.';

  return (
    <Popover open={aberto} onOpenChange={setAberto}>
      <PopoverTrigger asChild>
        <Button type="button" variant="outline">
          <Plus className="mr-1.5 size-4" aria-hidden />
          Acrescentar produto
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-80 max-w-[90vw] p-0" align="start">
        <Command shouldFilter={false}>
          <CommandInput placeholder="Nome ou SKU do produto…" value={busca} onValueChange={setBusca} />
          <CommandList>
            <CommandGroup>
              {achados.map((a) => (
                <CommandItem key={a.product_id} value={String(a.product_id)} onSelect={() => void escolher(a)}>
                  <span className="truncate">{a.name}</span>
                  {a.sku && <span className="ml-auto pl-2 font-mono text-xs text-muted-foreground">{a.sku}</span>}
                </CommandItem>
              ))}
            </CommandGroup>
            {achados.length === 0 && <p className="px-3 pb-3 text-xs text-muted-foreground">{dica}</p>}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
