// Cliente da OS na edição (UC-OED-19): a OS pode nascer sem cliente, e sem ele concluir não cobra
// ninguém. Mesmo combobox da Nova OS. Depois de faturada o cliente é o da venda e não muda aqui.
import { useState } from 'react';
import { Check, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import {
  Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList,
} from '@/Components/ui/command';
import { Label } from '@/Components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { cn } from '@/Lib/utils';

export interface ClienteOpcao {
  id: number;
  name: string;
}

interface Props {
  clientes: ClienteOpcao[];
  valor: string;
  erro?: string;
  /** O que dizer quando ninguém foi escolhido; sem isto, o aviso da OS. */
  dica?: string;
  /** No cadastro do veículo o campo segue a forma dos vizinhos. */
  noCadastro?: boolean;
  onEscolher: (id: string) => void;
}

export default function CampoCliente({ clientes, valor, erro, dica = 'Sem cliente, concluir o serviço não gera cobrança.', noCadastro = false, onEscolher }: Props) {
  const [aberto, setAberto] = useState(false);
  const escolhido = clientes.find((c) => String(c.id) === valor);

  return (
    <div data-field="contact_id">
      {noCadastro ? <Label htmlFor="contact_id">Cliente</Label> : <Label htmlFor="contact_id" variant="shadcn" className="mb-[5px] text-[12.5px]">Cliente</Label>}
      <Popover open={aberto} onOpenChange={setAberto}>
        <PopoverTrigger asChild>
          <Button
            id="contact_id"
            type="button"
            variant="outline"
            role="combobox"
            aria-expanded={aberto}
            aria-invalid={!!erro}
            size={noCadastro ? 'sm' : 'default'}
            className={cn('w-full justify-between font-normal', noCadastro && 'h-[30px]')}
          >
            <span className={cn(!escolhido && 'text-muted-foreground')}>
              {escolhido ? escolhido.name : 'Selecione o cliente…'}
            </span>
            <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
          </Button>
        </PopoverTrigger>
        <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
          <Command>
            <CommandInput placeholder="Buscar cliente…" />
            <CommandList>
              <CommandEmpty>Nenhum cliente encontrado.</CommandEmpty>
              <CommandGroup>
                {clientes.map((c) => (
                  <CommandItem
                    key={c.id}
                    value={`${c.name} ${c.id}`}
                    onSelect={() => {
                      onEscolher(String(c.id));
                      setAberto(false);
                    }}
                  >
                    <Check className={cn('mr-2 size-4', valor === String(c.id) ? 'opacity-100' : 'opacity-0')} />
                    {c.name}
                  </CommandItem>
                ))}
              </CommandGroup>
            </CommandList>
          </Command>
        </PopoverContent>
      </Popover>
      {erro ? (
        <p className="text-sm text-destructive mt-1">{erro}</p>
      ) : (
        !escolhido && (
          <p className="text-xs text-muted-foreground mt-1">{dica}</p>
        )
      )}
    </div>
  );
}
