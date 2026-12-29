// Bateria de testes com reavaliação (US-EF-004 · UC-EFA-07). TC6, sentar-levantar 30 s, TUG, Borg e dor
// antes e depois; a dor de 24 h vem do check-in do app (servidor). Aviso de reavaliação: 6 semanas
// (alerta) e 12 (vencida). O servidor decide a situação; a tela só mostra.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import Chart from '@/Components/shared/Chart';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { dataBR } from './tipos';
import { hojeLocal } from '@/Lib/datetime-br';

export interface BateriaAplicada {
  id: number; aplicada_em: string; tc6_m: number | null; sentar_levantar_30s: number | null; tug_s: number | null;
  borg: number; dor_antes: number; dor_depois: number; dor_24h: number | null; observacao: string | null;
}
export type Reavaliacao = 'sem_bateria' | 'em_dia' | 'alerta' | 'vencida';

const SITUACAO: Record<Reavaliacao, { rotulo: string; variante: 'success' | 'warning' | 'danger' | 'neutral' }> = {
  sem_bateria: { rotulo: 'sem bateria aplicada', variante: 'neutral' },
  em_dia: { rotulo: 'reavaliação em dia', variante: 'success' },
  alerta: { rotulo: 'reavaliar: passou de 6 semanas', variante: 'warning' },
  vencida: { rotulo: 'reavaliação vencida: passou de 12 semanas', variante: 'danger' },
};
const CAMPOS = [['tc6_m', 'TC6 (m)'], ['sentar_levantar_30s', 'Sentar-levantar 30 s'], ['tug_s', 'TUG (s)'], ['borg', 'Borg (0-10)'], ['dor_antes', 'Dor antes'], ['dor_depois', 'Dor depois']] as const;
const SERIES = [['tc6_m', 'TC6 (metros)'], ['sentar_levantar_30s', 'Sentar-levantar em 30 s'], ['tug_s', 'TUG (segundos)']] as const;

export function BateriaTestes({ planoId, baterias, reavaliacao, podeAplicar }: { planoId: number; baterias: BateriaAplicada[]; reavaliacao: Reavaliacao; podeAplicar: boolean }) {
  const [aberto, setAberto] = useState(false);
  const { data, setData, post, processing, errors, reset } = useForm({
    aplicada_em: hojeLocal(), tc6_m: '', sentar_levantar_30s: '', tug_s: '', borg: '', dor_antes: '', dor_depois: '', observacao: '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    post(`/educacao-fisica/planos/${planoId}/baterias`, { preserveScroll: true, onSuccess: () => { reset(); setAberto(false); } });
  };
  const situacao = SITUACAO[reavaliacao];

  return (
    <Stack gap={3}>
      <Inline gap={2} align="center" data-contract="ef-reavaliacao"><Badge variant={situacao.variante}>{situacao.rotulo}</Badge></Inline>
      {podeAplicar && (aberto ? (
        <Stack gap={2} asChild>
          <form onSubmit={enviar} aria-label="Registrar bateria de testes">
            <Inline gap={2} wrap align="end">
              <Stack gap={1}><Label htmlFor="ef-bat-data">Aplicada em</Label><Input id="ef-bat-data" type="date" value={data.aplicada_em} onChange={(e) => setData('aplicada_em', e.target.value)} /></Stack>
              {CAMPOS.map(([k, r]) => (
                <Stack key={k} gap={1} className="w-28"><Label htmlFor={`ef-bat-${k}`}>{r}</Label>
                  <Input id={`ef-bat-${k}`} type="number" step={k === 'tug_s' ? '0.1' : '1'} value={data[k]} onChange={(e) => setData(k, e.target.value)} /></Stack>
              ))}
            </Inline>
            <Input aria-label="Observação" placeholder="Observação (opcional)" value={data.observacao} onChange={(e) => setData('observacao', e.target.value)} />
            {Object.entries(errors).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
            <Button type="submit" size="sm" disabled={processing} className="self-start">Registrar bateria</Button>
          </form>
        </Stack>
      ) : <Button size="sm" variant="outline" className="self-start" onClick={() => setAberto(true)}>Aplicar bateria</Button>)}
      {baterias.length === 0 ? (
        <EmptyState icon="activity" title="Nenhuma bateria" description="Aplique a primeira bateria para ter a linha de base e os gráficos de evolução." />
      ) : (
        <>
          {SERIES.map(([k, r]) => {
            const pontos = baterias.filter((b) => b[k] !== null).map((b) => ({ label: dataBR(b.aplicada_em), value: Number(b[k]) }));
            return pontos.length === 0 ? null : (
              <Stack key={k} gap={1}><span className="text-xs font-semibold">{r}</span><Chart type="line" height={110} data={pontos} /></Stack>
            );
          })}
          <Stack gap={0} divider asChild>
            <ol>
              {[...baterias].reverse().map((b) => (
                <li key={b.id} className="py-2 text-sm">
                  <span className="font-mono tabular-nums">{dataBR(b.aplicada_em)}</span> · Borg {b.borg} · dor antes {b.dor_antes}, depois {b.dor_depois}, 24 h {b.dor_24h ?? 'sem check-in no app'}
                </li>
              ))}
            </ol>
          </Stack>
        </>
      )}
    </Stack>
  );
}
