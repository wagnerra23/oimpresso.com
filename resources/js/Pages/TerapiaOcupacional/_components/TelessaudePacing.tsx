// Lado da TO do termo de telessaúde (US-TO-005 · Res. COFFITO 619/2025) e do diário de pacing (US-TO-004),
// no prontuário. O paciente aceita o termo e lança o diário no app (Public/Diario.tsx).
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { BellRing, FileSignature } from 'lucide-react';
import Chart from '@/Components/shared/Chart';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { dataBR, quandoBR } from './tipos';
import { ROTULO_MODALIDADE, ROTULO_SITUACAO_TERMO, ROTULO_WHATSAPP, type PainelPacing, type TermoTelessaude } from './pacing';

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };
const VARIANTE_SITUACAO = { pendente: 'warning', aceito: 'success', revogado: 'danger' } as const;

export function CartaoTermo({ planoId, termo, podeEscrever }: { planoId: number; termo: TermoTelessaude | null; podeEscrever: boolean }) {
  const form = useForm<{ modalidades: string[] }>({ modalidades: ['tele_sincrona', 'tele_assincrona'] });
  const [aberto, setAberto] = useState(false);
  const marcar = (m: string, v: boolean) => form.setData('modalidades', v ? [...new Set([...form.data.modalidades, m])] : form.data.modalidades.filter((x) => x !== m));
  const emitir = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/terapia-ocupacional/planos/${planoId}/termo`, { ...OPCOES, onSuccess: () => setAberto(false) });
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract="to-termo" aria-labelledby="to-termo-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between">
          <h2 id="to-termo-titulo" className={ROTULO}>Termo de telessaúde</h2>
          {podeEscrever && !aberto && (
            <Button size="sm" variant="outline" onClick={() => setAberto(true)}>
              <FileSignature className="size-4" aria-hidden="true" /> {termo ? 'Emitir nova versão' : 'Emitir termo'}
            </Button>
          )}
        </Inline>
        {termo === null ? (
          <p className="text-sm text-muted-foreground">Sem termo. Atendimento a distância e diário de pacing só depois do aceite do paciente (Res. COFFITO 619/2025).</p>
        ) : (
          <Stack gap={1}>
            <Inline gap={2} align="center" wrap>
              <Badge variant={VARIANTE_SITUACAO[termo.situacao]}>{ROTULO_SITUACAO_TERMO[termo.situacao]}</Badge>
              <span className="text-xs text-muted-foreground">
                {termo.modalidades.map((m) => ROTULO_MODALIDADE[m] ?? m).join(' · ')} · versão {termo.versao} · emitido em {quandoBR(termo.emitido_em)} · {termo.crefito}
              </span>
            </Inline>
            {termo.eventos.map((e, i) => (
              <p key={i} className="text-xs text-muted-foreground">
                {e.tipo === 'aceite' ? 'Aceito' : 'Revogado'} por {e.nome} ({e.papel}) em {quandoBR(e.em)} · <span className="font-mono">{e.hash}</span>
              </p>
            ))}
          </Stack>
        )}
        {aberto && (
          <Stack gap={2} asChild>
            <form onSubmit={emitir}>
              {['tele_sincrona', 'tele_assincrona'].map((m) => (
                <Inline key={m} gap={2} align="center">
                  <Checkbox id={`to-termo-${m}`} checked={form.data.modalidades.includes(m)} onCheckedChange={(v) => marcar(m, v === true)} />
                  <Label htmlFor={`to-termo-${m}`}>{ROTULO_MODALIDADE[m]}{m === 'tele_assincrona' ? ' (inclui o diário de pacing)' : ''}</Label>
                </Inline>
              ))}
              {form.errors.modalidades && <p className="text-xs text-destructive">{form.errors.modalidades}</p>}
              <Inline gap={2} justify="end">
                <Button type="button" variant="ghost" onClick={() => setAberto(false)}>Cancelar</Button>
                <Button type="submit" disabled={form.processing || form.data.modalidades.length === 0}>Emitir para o paciente aceitar</Button>
              </Inline>
            </form>
          </Stack>
        )}
      </section>
    </Stack>
  );
}

export function CartaoPacing({ planoId, pacing, podeEscrever }: { planoId: number; pacing: PainelPacing; podeEscrever: boolean }) {
  const form = useForm({ blocos_dia: pacing.cota ? String(pacing.cota.blocos_dia) : '', orientacao: pacing.cota?.orientacao ?? '' });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/terapia-ocupacional/planos/${planoId}/pacing/cota`, OPCOES);
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract="to-pacing" aria-labelledby="to-pacing-titulo" asChild>
      <section>
        <h2 id="to-pacing-titulo" className={ROTULO}>Diário de pacing (app do paciente)</h2>
        {pacing.alertas.length > 0 && (
          <Stack gap={1} data-contract="to-pacing-alertas">
            {pacing.alertas.map((a) => (
              <Inline key={a.id} gap={2} align="start" className="rounded-md border border-warning/40 bg-warning/10 p-2 text-sm" asChild>
              <p>
                <BellRing className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                <span>
                  Pico em {dataBR(a.dia_pico)} (<span className="font-mono tabular-nums">{a.blocos_pico}</span> blocos, cota {a.cota}) e queda em {dataBR(a.dia_queda)}: energia{' '}
                  <span className="font-mono tabular-nums">{a.energia[0]} → {a.energia[1]}</span>, dor <span className="font-mono tabular-nums">{a.dor[0]} → {a.dor[1]}</span> ·{' '}
                  {ROTULO_WHATSAPP[a.whatsapp] ?? a.whatsapp}
                </span>
              </p>
              </Inline>
            ))}
          </Stack>
        )}
        {pacing.dias.length === 0 ? (
          <EmptyState icon="battery-medium" title="Nenhum lançamento ainda" description="Com o termo aceito, o paciente lança energia, dor e blocos de atividade por período no app." />
        ) : (
          <Grid gap={3} className="md:grid-cols-2">
            <figure aria-label="Energia média por dia">
              <Chart type="line" height={120} data={pacing.dias.map((d) => ({ label: dataBR(d.dia), value: d.energia }))} />
              <figcaption className="text-xs text-muted-foreground">Energia média por dia (0 a 10)</figcaption>
            </figure>
            <figure aria-label="Blocos de atividade por dia">
              <Chart type="bar" height={120} data={pacing.dias.map((d) => ({ label: dataBR(d.dia), value: d.blocos }))} />
              <figcaption className="text-xs text-muted-foreground">Blocos de {pacing.bloco_minutos} min por dia{pacing.cota ? ` · cota ${pacing.cota.blocos_dia}` : ''}</figcaption>
            </figure>
          </Grid>
        )}
        {podeEscrever && (
          <Stack gap={2} asChild>
            <form onSubmit={salvar}>
              <Grid gap={2} className="grid-cols-[120px_1fr]">
                <Stack gap={1}>
                  <Label htmlFor="to-cota">Cota (blocos/dia)</Label>
                  <Input id="to-cota" inputMode="numeric" value={form.data.blocos_dia} onChange={(e) => form.setData('blocos_dia', e.target.value)} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="to-cota-orientacao">Orientação ao paciente (opcional)</Label>
                  <Input id="to-cota-orientacao" value={form.data.orientacao} onChange={(e) => form.setData('orientacao', e.target.value)} />
                </Stack>
              </Grid>
              {(form.errors.blocos_dia || form.errors.orientacao) && <p className="text-xs text-destructive">{form.errors.blocos_dia ?? form.errors.orientacao}</p>}
              <Inline justify="end">
                <Button type="submit" size="sm" disabled={form.processing || form.data.blocos_dia === ''}>{pacing.cota ? 'Combinar nova cota' : 'Combinar cota'}</Button>
              </Inline>
            </form>
          </Stack>
        )}
      </section>
    </Stack>
  );
}