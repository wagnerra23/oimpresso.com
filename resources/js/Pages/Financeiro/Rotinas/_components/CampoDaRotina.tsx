// Um campo de rotina, pelo tipo que o servidor mandou (US-FIN-100). Só apresentação: não calcula nem valida valor.

import { useMemo, useState, type ChangeEvent } from 'react';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { CampoMoeda } from '@/Pages/Financeiro/Unificado/_components/CampoMoeda';
import { FinCampo } from '@/Pages/Financeiro/Unificado/_components/FinCampo';

export interface Campo {
  nome: string;
  rotulo: string;
  tipo: 'texto' | 'valor' | 'numero' | 'data' | 'mes' | 'escolha' | 'varios' | 'pares' | 'area';
  obrigatorio?: boolean;
  padrao?: unknown;
  dica?: string;
  opcoes?: { id: number | string; texto: string }[];
  /** Só em 'pares': o que vem depois da caixa. Com '%', a tela soma e diz se fecha em 100. */
  sufixo?: string;
}

export function CampoDaRotina({ campo, valor, onChange }: { campo: Campo; valor: unknown; onChange: (v: unknown) => void }) {
  const id = `rot-${campo.nome}`;
  const comum = { id, label: campo.rotulo, hint: campo.dica, required: campo.obrigatorio };

  switch (campo.tipo) {
    case 'valor':
      return <CampoMoeda {...comum} valor={Number(valor) || 0} onChange={onChange} />;
    case 'escolha':
      return (
        <FinCampo {...comum}>
          <Select value={valor === '' || valor == null ? undefined : String(valor)} onValueChange={onChange}>
            <SelectTrigger id={id}><SelectValue placeholder={campo.opcoes?.length ? 'Escolha' : 'Nada para escolher'} /></SelectTrigger>
            <SelectContent>
              {campo.opcoes?.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.texto}</SelectItem>)}
            </SelectContent>
          </Select>
        </FinCampo>
      );
    case 'varios':
      return <Varios campo={campo} valor={valor as (number | string)[]} onChange={onChange} />;
    case 'pares':
      return <Pares campo={campo} valor={valor as Record<string, string>} onChange={onChange} />;
    case 'area':
      return (
        <Stack gap={2} className="col-span-full">
          <FinCampo {...comum}>
            <Textarea id={id} rows={8} className="font-mono text-xs" value={String(valor ?? '')} onChange={(e) => onChange(e.target.value)} />
          </FinCampo>
          <Input type="file" accept=".csv,.txt,text/csv,text/plain" aria-label="Escolher arquivo CSV"
            onChange={async (e: ChangeEvent<HTMLInputElement>) => { const f = e.target.files?.[0]; if (f) onChange(await lerTexto(f)); }} />
        </Stack>
      );
    default:
      return (
        <FinCampo {...comum}>
          <Input id={id} type={{ data: 'date', mes: 'month', numero: 'number', texto: 'text' }[campo.tipo]} step={campo.tipo === 'numero' ? 'any' : undefined}
            value={String(valor ?? '')} onChange={(e) => onChange(e.target.value)} />
        </FinCampo>
      );
  }
}

/** O Excel brasileiro salva CSV em Windows-1252: sem isto, o acento chega trocado. */
async function lerTexto(f: File): Promise<string> {
  const bytes = await f.arrayBuffer();
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
  } catch {
    return new TextDecoder('windows-1252').decode(bytes);
  }
}

function Varios({ campo, valor, onChange }: { campo: Campo; valor: (number | string)[]; onChange: (v: unknown) => void }) {
  const [busca, setBusca] = useState('');
  const lista = useMemo(() => {
    const t = busca.trim().toLowerCase();
    return (campo.opcoes ?? []).filter((o) => !t || o.texto.toLowerCase().includes(t));
  }, [campo.opcoes, busca]);
  const todos = lista.length > 0 && lista.every((o) => valor.includes(o.id));

  return (
    <Stack asChild gap={2} className="col-span-full">
      <fieldset>
        <legend className="mb-1 text-sm font-medium">{campo.rotulo} · {valor.length} escolhida(s)</legend>
        <Input value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Buscar" aria-label={`Buscar em ${campo.rotulo}`} />
        <Stack gap={1} className="max-h-64 overflow-y-auto rounded-md border border-border p-2">
          {lista.length === 0 && <span className="text-sm text-muted-foreground">Nada encontrado.</span>}
          {lista.length > 1 && (
            <Item id={`rot-${campo.nome}-todos`} texto={busca ? 'Marcar todos os encontrados' : 'Marcar todos'} marcado={todos}
              onChange={() => onChange(todos ? valor.filter((v) => !lista.some((o) => o.id === v)) : [...new Set([...valor, ...lista.map((o) => o.id)])])} />
          )}
          {lista.map((o) => (
            <Item key={o.id} id={`rot-${campo.nome}-${o.id}`} texto={o.texto} marcado={valor.includes(o.id)}
              onChange={() => onChange(valor.includes(o.id) ? valor.filter((v) => v !== o.id) : [...valor, o.id])} />
          ))}
        </Stack>
      </fieldset>
    </Stack>
  );
}

function Item({ id, texto, marcado, onChange }: { id: string; texto: string; marcado: boolean; onChange: () => void }) {
  return (
    <Inline asChild gap={2} className="cursor-pointer text-sm">
      <label htmlFor={id}><Checkbox id={id} checked={marcado} onCheckedChange={onChange} />{texto}</label>
    </Inline>
  );
}

function Pares({ campo, valor, onChange }: { campo: Campo; valor: Record<string, string>; onChange: (v: unknown) => void }) {
  const opcoes = campo.opcoes ?? [];
  const soma = opcoes.reduce((s, o) => s + (Number(valor[o.id]) || 0), 0);
  const fecha = Math.abs(soma - 100) < 0.005;
  return (
    <Stack asChild gap={2} className="col-span-full">
      <fieldset>
        <legend className="mb-1 text-sm font-medium">{campo.rotulo}</legend>
        {opcoes.length === 0 && <span className="text-sm text-muted-foreground">Nada cadastrado ainda.</span>}
        <Stack gap={1} className="max-h-80 overflow-y-auto">
          {opcoes.map((o) => (
            <Inline key={o.id} justify="between" align="center" gap={3} className="w-full max-w-xl text-sm">
              <label htmlFor={`rot-${campo.nome}-${o.id}`} className="min-w-0 flex-1">{o.texto}</label>
              <Input id={`rot-${campo.nome}-${o.id}`} type="number" step="0.01" min="0" className="h-8 w-32 shrink-0 text-right" value={valor[o.id] ?? ''}
                onChange={(e) => onChange({ ...valor, [o.id]: e.target.value })} />
              {campo.sufixo && <span className="w-4 shrink-0 text-muted-foreground" aria-hidden>{campo.sufixo}</span>}
            </Inline>
          ))}
        </Stack>
        {campo.sufixo === '%' && opcoes.length > 0 && (
          <p className={`text-sm ${fecha ? 'text-muted-foreground' : 'text-warning-fg'}`} role="status">
            Soma: {soma.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%{fecha ? '.' : '. Precisa fechar em 100%.'}
          </p>
        )}
      </fieldset>
    </Stack>
  );
}
