// Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas (US-LC-003 · ADR 0461 D2/D8).
// Mostra só o instrumento com licença liberada; o número é "escore calculado", nunca diagnóstico.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Plus } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { dataBR } from './tipos';
import type { SerieInstrumento } from './GraficoEvolucao';

export interface InstrumentoComum {
  codigo: string;
  rotulo: string;
  marcos: string[];
  minimo: number;
  maximo: number;
  itens: number;
}

export interface MarcoAgenda {
  marco: string;
  data: string;
  pendentes: string[];
  lembrete: boolean;
}

export interface RespostaMarco {
  instrumento: string;
  marco: string;
  escore: number | null;
  origem: string;
}

export interface InstrumentosPlano {
  pode_registrar: boolean;
  lista: InstrumentoComum[];
  agenda: MarcoAgenda[];
  serie: SerieInstrumento[];
  respostas: RespostaMarco[];
}

export const ROTULO_MARCO: Record<string, string> = { basal: 'Basal', s4: '4 semanas', s8: '8 semanas', s12: '12 semanas' };

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

function Registrar({ planoId, lista, onClose }: { planoId: number; lista: InstrumentoComum[]; onClose: () => void }) {
  const [codigo, setCodigo] = useState(lista[0]?.codigo ?? '');
  const def = lista.find((i) => i.codigo === codigo);
  const form = useForm<{ instrumento: string; marco: string; respostas: { valor?: string; itens?: string[] } }>({
    instrumento: codigo,
    marco: def?.marcos[0] ?? '',
    respostas: {},
  });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/planos/${planoId}/respostas`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Registrar instrumento</SheetTitle>
          <SheetDescription>O sistema calcula o escore; a leitura é do profissional.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="p-4" asChild>
          <form onSubmit={enviar}>
            <Stack gap={1}>
              <Label htmlFor="lc-instr">Instrumento</Label>
              <Select value={codigo} onValueChange={(v) => { setCodigo(v); form.setData({ instrumento: v, marco: lista.find((i) => i.codigo === v)?.marcos[0] ?? '', respostas: {} }); }}>
                <SelectTrigger id="lc-instr"><SelectValue /></SelectTrigger>
                <SelectContent>{lista.map((i) => <SelectItem key={i.codigo} value={i.codigo}>{i.rotulo}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="lc-marco">Marco</Label>
              <Select value={form.data.marco} onValueChange={(v) => form.setData('marco', v)}>
                <SelectTrigger id="lc-marco"><SelectValue /></SelectTrigger>
                <SelectContent>{(def?.marcos ?? []).map((m) => <SelectItem key={m} value={m}>{ROTULO_MARCO[m] ?? m}</SelectItem>)}</SelectContent>
              </Select>
              {erros.marco && <p className="text-xs text-destructive">{erros.marco}</p>}
            </Stack>
            {def && def.itens > 1 ? (
              <Stack gap={1}>
                <Label>Itens de {def.minimo} a {def.maximo}</Label>
                <Grid gap={1} className="grid-cols-7">
                  {Array.from({ length: def.itens }, (_, n) => (
                    <Input key={n} aria-label={`Item ${n + 1}`} inputMode="numeric" value={form.data.respostas.itens?.[n] ?? ''}
                      onChange={(e) => { const itens = [...(form.data.respostas.itens ?? Array(def.itens).fill(''))]; itens[n] = e.target.value; form.setData('respostas', { itens }); }} />
                  ))}
                </Grid>
              </Stack>
            ) : (
              <Stack gap={1}>
                <Label htmlFor="lc-valor">Resposta de {def?.minimo} a {def?.maximo}</Label>
                <Input id="lc-valor" inputMode="numeric" value={form.data.respostas.valor ?? ''} onChange={(e) => form.setData('respostas', { valor: e.target.value })} />
              </Stack>
            )}
            {(erros.respostas || erros.instrumento) && <p className="text-xs text-destructive">{erros.respostas ?? erros.instrumento}</p>}
            <Button type="submit" disabled={form.processing}>Registrar</Button>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default function Instrumentos({ planoId, dados }: { planoId: number; dados: InstrumentosPlano }) {
  const [aberto, setAberto] = useState(false);
  const escore = (i: string, m: string) => dados.respostas.find((r) => r.instrumento === i && r.marco === m)?.escore;
  const lembretes = dados.agenda.filter((a) => a.lembrete);
  return (
    <Stack gap={3} className={CARTAO} data-contract="lc-instrumentos" aria-labelledby="lc-instrumentos-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between">
          <h2 id="lc-instrumentos-titulo" className={ROTULO}>Instrumentos comuns · escore calculado</h2>
          {dados.pode_registrar && dados.lista.length > 0 && <Button size="sm" variant="outline" onClick={() => setAberto(true)}><Plus className="size-4" aria-hidden="true" /> Registrar</Button>}
        </Inline>
        {lembretes.map((a) => (
          <p key={a.marco} className="text-xs text-warning" role="status">Lembrete: marco {ROTULO_MARCO[a.marco] ?? a.marco} ({dataBR(a.data)}) sem {a.pendentes.length === 1 ? '1 instrumento' : `${a.pendentes.length} instrumentos`}.</p>
        ))}
        <table className="w-full text-sm">
          <thead>
            <tr><th className="text-left font-medium">Instrumento</th>{dados.agenda.map((a) => <th key={a.marco} className="text-right font-medium">{ROTULO_MARCO[a.marco] ?? a.marco}<br /><span className="font-mono text-xs tabular-nums text-muted-foreground">{dataBR(a.data)}</span></th>)}</tr>
          </thead>
          <tbody>
            {dados.lista.map((i) => (
              <tr key={i.codigo}>
                <td>{i.rotulo}</td>
                {dados.agenda.map((a) => {
                  const v = escore(i.codigo, a.marco);
                  return <td key={a.marco} className="text-right font-mono tabular-nums">{!i.marcos.includes(a.marco) ? <span className="text-muted-foreground">·</span> : v == null ? <Badge variant="neutral">—</Badge> : v}</td>;
                })}
              </tr>
            ))}
          </tbody>
        </table>
        {aberto && <Registrar planoId={planoId} lista={dados.lista} onClose={() => setAberto(false)} />}
      </section>
    </Stack>
  );
}
