// Escalas do prontuário (US-PSI-004 · UC-PSIP-07). Só os pontos por item: o texto dos itens fica
// com o instrumento oficial que o psicólogo aplica. O servidor calcula escore e alerta; o alerta
// do item 9 do PHQ-9 chega aqui só quando quem olha é o autor da aplicação.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { AlertTriangle, LineChart } from 'lucide-react';
import Chart from '@/Components/shared/Chart';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { dataBR } from './tipos';
import { hojeLocal } from '@/Lib/datetime-br';

export interface EscalaDef { nome: string; itens: number; max_item: number }
export interface EscalaAplicada { id: number; escala: string; aplicada_em: string; escore: number; alerta: boolean }

function Aplicar({ planoId, defs }: { planoId: number; defs: Record<string, EscalaDef> }) {
  const chaves = Object.keys(defs);
  const primeira = chaves[0] ?? '';
  const { data, setData, post, processing, errors, reset } = useForm({
    escala: primeira,
    aplicada_em: hojeLocal(),
    pontos: Array<string>(defs[primeira]?.itens ?? 0).fill(''),
  });
  const def = defs[data.escala];
  const trocar = (k: string) => setData((d) => ({ ...d, escala: k, pontos: Array<string>(defs[k]?.itens ?? 0).fill('') }));
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    post(`/psicologia/planos/${planoId}/escalas`, { preserveScroll: true, onSuccess: () => reset('pontos') });
  };
  if (!def) return null;

  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar} aria-label="Aplicar escala">
        <Inline gap={2} wrap align="end">
          <Stack gap={1}>
            <Label htmlFor="psi-escala">Escala</Label>
            <Select value={data.escala} onValueChange={trocar}>
              <SelectTrigger id="psi-escala" className="w-64"><SelectValue /></SelectTrigger>
              <SelectContent>{chaves.map((k) => <SelectItem key={k} value={k}>{defs[k]?.nome ?? k}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="psi-escala-data">Aplicada em</Label>
            <Input id="psi-escala-data" type="date" value={data.aplicada_em} onChange={(e) => setData('aplicada_em', e.target.value)} />
          </Stack>
        </Inline>
        <Inline gap={2} wrap>
          {data.pontos.map((v, i) => (
            <Stack key={i} gap={1} className="w-16">
              <Label htmlFor={`psi-item-${i}`}>Item {i + 1}</Label>
              <Input id={`psi-item-${i}`} type="number" min={0} max={def.max_item} required value={v}
                onChange={(e) => setData('pontos', data.pontos.map((p, j) => (j === i ? e.target.value : p)))} />
            </Stack>
          ))}
        </Inline>
        {Object.entries(errors).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
        <Button type="submit" size="sm" disabled={processing} className="self-start">Gravar aplicação</Button>
      </form>
    </Stack>
  );
}

export function EscalasPaciente({ planoId, defs, aplicadas, escrever }: { planoId: number; defs: Record<string, EscalaDef>; aplicadas: EscalaAplicada[]; escrever: boolean }) {
  const [aberto, setAberto] = useState(false);
  const alertas = aplicadas.filter((a) => a.alerta);
  const escalas = [...new Set(aplicadas.map((a) => a.escala))];

  return (
    <Stack gap={3}>
      {alertas.length > 0 && (
        <Inline gap={2} align="center" role="alert" className="rounded-md border border-destructive/40 p-2 text-sm text-destructive" data-contract="psi-alerta-risco">
          <AlertTriangle className="size-4" aria-hidden="true" />
          Item 9 do PHQ-9 positivo em {alertas.map((a) => dataBR(a.aplicada_em)).join(', ')}. Só você vê este aviso.
        </Inline>
      )}
      {escrever && (aberto ? <Aplicar planoId={planoId} defs={defs} /> : <Button size="sm" variant="outline" className="self-start" onClick={() => setAberto(true)}>Aplicar escala</Button>)}
      {escalas.length === 0 ? (
        <EmptyState icon="line-chart" title="Nenhuma escala aplicada" description="O gráfico de cada escala aparece depois da primeira aplicação." />
      ) : escalas.map((k) => (
        <Stack key={k} gap={1}>
          <Inline gap={2} align="center" className="text-xs font-semibold"><LineChart className="size-4" aria-hidden="true" />{defs[k]?.nome ?? k}</Inline>
          <Chart type="line" height={120} data={aplicadas.filter((a) => a.escala === k).map((a) => ({ label: dataBR(a.aplicada_em), value: a.escore }))} />
        </Stack>
      ))}
    </Stack>
  );
}
