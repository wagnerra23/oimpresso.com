// Escolha do paciente com busca por nome, para os diálogos do Fisio (Nova sessão, lista de espera,
// participante do estudo). Antes era um Select: numa clínica com muitos pacientes só dava para rolar.
//
// Popover + Command do DS, o combobox canônico. A lista é a que a tela já recebeu (prop adiada
// `pacientes`): a busca é local e não pede nada ao servidor.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { cn } from '@/Lib/utils';

interface Props {
  id: string;
  /** `undefined` enquanto a prop adiada não chegou. */
  pacientes?: { id: number; nome: string }[];
  valor: string;
  onEscolher: (id: string) => void;
  /** Id do elemento com a mensagem de erro, quando há erro. */
  erroId?: string;
}

const semAcento = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('pt-BR');

/** Todas as palavras digitadas precisam estar no nome, em qualquer ordem e sem contar acento. */
const filtrar = (_valor: string, busca: string, nomes?: string[]) => {
  const nome = semAcento((nomes ?? []).join(' '));
  return semAcento(busca).split(/\s+/).every((p) => nome.includes(p)) ? 1 : 0;
};

export default function EscolhaPaciente({ id, pacientes, valor, onEscolher, erroId }: Props) {
  const [aberto, setAberto] = useState(false);
  const escolhido = pacientes?.find((p) => String(p.id) === valor);

  return (
    // `modal`: dentro do Dialog a rolagem do fundo é travada; sem isto a lista não rola com o mouse.
    <Popover open={aberto} onOpenChange={setAberto} modal>
      <PopoverTrigger asChild>
        <Button id={id} type="button" variant="outline" role="combobox" aria-expanded={aberto}
          aria-invalid={erroId ? true : undefined} aria-describedby={erroId} className="w-full justify-between font-normal">
          <span className={cn('truncate', !escolhido && 'text-muted-foreground')}>{escolhido?.nome ?? 'Escolha o paciente'}</span>
          <ChevronsUpDown className="size-4 shrink-0 opacity-50" aria-hidden="true" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
        <Command filter={filtrar}>
          <CommandInput aria-label="Buscar paciente" placeholder="Buscar por nome" />
          <CommandList>
            {pacientes === undefined ? (
              <div className="flex flex-col items-start gap-2 p-3 text-sm text-muted-foreground">
                <p role="status">Carregando pacientes…</p>
                <Button type="button" size="sm" variant="outline" onClick={() => router.reload({ only: ['pacientes'] })}>Carregar de novo</Button>
              </div>
            ) : (
              <CommandEmpty>{pacientes.length === 0 ? 'Nenhum paciente para escolher.' : 'Nenhum paciente com esse nome.'}</CommandEmpty>
            )}
            <CommandGroup>
              {(pacientes ?? []).map((p) => (
                <CommandItem key={p.id} value={String(p.id)} keywords={[p.nome]}
                  onSelect={() => { onEscolher(String(p.id)); setAberto(false); }}>
                  <Check className={cn('size-4', String(p.id) === valor ? 'opacity-100' : 'opacity-0')} aria-hidden="true" />
                  {p.nome}
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
