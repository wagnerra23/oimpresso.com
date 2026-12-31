// Campo "Ordem de Serviço" da tarefa (US-ESS-024). A lista traz só as OS em aberto que a pessoa pode ver; o servidor
// confere de novo ao salvar. Empresa sem OS não vê o campo.
//
// `oculta`: a tarefa já está ligada a uma OS que esta pessoa não vê (ou que foi apagada). A tela diz isso e não envia
// o par `os_tipo`/`os_id`, então salvar o resto da tarefa não desfaz a ligação.

import { useMemo, useState } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { FieldError } from '@/Components/ui/field-state';
import { Inline, Stack } from '@/Components/layout';

export interface OsLigada {
  tipo: string;
  id: number;
  numero: string;
  cliente: string | null;
  href: string;
}

interface Props {
  ordens: OsLigada[];
  escolhida: OsLigada | null;
  oculta?: boolean;
  onChange: (os: OsLigada | null) => void;
  erro?: string;
}

const MAX = 12;
const normalizar = (s: string) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
const rotulo = (o: OsLigada) => (o.cliente ? `${o.numero} · ${o.cliente}` : o.numero);

export default function OsDaTarefa({ ordens, escolhida, oculta = false, onChange, erro }: Props) {
  const [termo, setTermo] = useState('');
  const [aberta, setAberta] = useState(false);
  const achadas = useMemo(() => {
    const q = normalizar(termo.trim());
    return (q ? ordens.filter((o) => normalizar(rotulo(o)).includes(q)) : ordens).slice(0, MAX);
  }, [ordens, termo]);

  if (oculta) {
    return (
      <Stack gap={1}>
        <span className="text-sm font-medium leading-none">Ordem de Serviço</span>
        <p className="text-sm text-muted-foreground">Ligada a uma OS que você não pode ver ou que foi apagada. A ligação continua ao salvar.</p>
      </Stack>
    );
  }
  if (!escolhida && ordens.length === 0) return null;

  return (
    <Stack gap={1} role="group" aria-label="Ordem de Serviço">
      <span className="text-sm font-medium leading-none">Ordem de Serviço</span>
      {escolhida ? (
        <Inline gap={2} wrap>
          <span className="min-w-0 break-words text-sm">{rotulo(escolhida)}</span>
          <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null)}>
            <X size={14} aria-hidden /> Desligar da OS
          </Button>
        </Inline>
      ) : (
        <Command
          shouldFilter={false}
          label="Buscar Ordem de Serviço"
          className="relative overflow-visible rounded-md border border-input bg-background"
          onFocus={() => setAberta(true)}
          onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setAberta(false); }}
        >
          <CommandInput
            value={termo}
            onValueChange={(v) => { setTermo(v); setAberta(true); }}
            placeholder="Buscar pelo número ou cliente…"
          />
          <CommandList className={`absolute left-0 right-0 top-full z-50 mt-1 max-h-64 rounded-md border bg-popover shadow-md ${aberta ? '' : 'hidden'}`}>
            <CommandEmpty>Nenhuma OS em aberto com esse número ou cliente.</CommandEmpty>
            {achadas.map((o) => (
              <CommandItem
                key={`${o.tipo}:${o.id}`}
                value={`${o.tipo}:${o.id}`}
                onSelect={() => { onChange(o); setTermo(''); setAberta(false); }}
              >
                {rotulo(o)}
              </CommandItem>
            ))}
          </CommandList>
        </Command>
      )}
      {erro ? <FieldError>{erro}</FieldError> : !escolhida && <p className="text-xs text-muted-foreground">Opcional. Sem OS, a tarefa fica avulsa.</p>}
    </Stack>
  );
}
