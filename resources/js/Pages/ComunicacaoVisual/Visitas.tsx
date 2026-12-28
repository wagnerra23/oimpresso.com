/**
 * Pages/ComunicacaoVisual/Visitas — agenda de visita técnica da semana (US-COMVIS-062).
 *
 * Em cima, o que precisa de alguém: visita feita que ainda não virou orçamento e a que espera nova data. Embaixo, a
 * semana por dia. Marcar abre ao lado; quem recusa (técnico ocupado, data passada) é a API.
 *
 * @see Visitas.charter.md · Visitas.casos.md · Modules/ComunicacaoVisual/Http/Controllers/VisitaController.php
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Ruler } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CampoRotulado, Recusa } from './_components/campo';
import { API, ESTADO, chamar, ddmm, hora, medidaDigitada, somaDias, useAcao } from './_lib/campo';

export interface LinhaVisita { id: number; tipo: string; inicio: string; fim: string; endereco: string | null; status: string; tecnico: string; cliente: string | null; orcamento: string | null }
interface Opcao { id: number; nome: string }
interface Props {
  semana: string;
  tipos: Record<string, string>;
  podeMarcar: boolean;
  tecnicos: Opcao[];
  clientes: Opcao[];
  orcamentos: { id: number; numero: string }[];
  visitas?: LinhaVisita[];
  paradas?: LinhaVisita[];
}

const DIAS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];

export default function Visitas({ semana, tipos, podeMarcar, tecnicos, clientes, orcamentos, visitas, paradas }: Props) {
  const ir = (d: string) => router.get('/comunicacao-visual/visitas', { dia: d }, { preserveScroll: true });
  return (
    <>
      <Head title="Comunicação Visual: visitas" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Ruler className="h-5 w-5 text-primary" aria-hidden="true" />} title="Visitas técnicas" subtitle="Medir e fotografar o local antes de orçar ou fabricar." below={<ModuleTabs modulo="Comunicação Visual" active="visitas" />} />
      </div>
      <div className="space-y-4 p-6">
        <Inline wrap gap={2} data-contract="semana">
          <Button type="button" variant="outline" size="sm" onClick={() => ir(somaDias(semana, -7))}><ChevronLeft className="mr-1 h-4 w-4" aria-hidden="true" /> Semana anterior</Button>
          <Button type="button" variant="outline" size="sm" onClick={() => ir(somaDias(semana, 7))}>Próxima semana <ChevronRight className="ml-1 h-4 w-4" aria-hidden="true" /></Button>
          <span className="ml-2 text-sm font-medium">{ddmm(semana)} a {ddmm(somaDias(semana, 6))}</span>
        </Inline>
        <Grid cols={1} gap={6} className={podeMarcar ? 'items-start xl:grid-cols-[minmax(0,1fr)_390px]' : 'items-start'}>
          <Stack gap={4}>
            <Deferred data="paradas" fallback={<Skeleton className="h-16" />}><Paradas visitas={paradas ?? []} /></Deferred>
            <Card data-contract="visitas">
              <CardHeader><CardTitle>Semana</CardTitle></CardHeader>
              <CardContent><Deferred data="visitas" fallback={<Skeleton className="h-40" />}><Semana semana={semana} visitas={visitas ?? []} /></Deferred></CardContent>
            </Card>
          </Stack>
          {podeMarcar && <Marcar semana={semana} tipos={tipos} tecnicos={tecnicos} clientes={clientes} orcamentos={orcamentos} />}
        </Grid>
      </div>
    </>
  );
}

function Linha({ v, comDia }: { v: LinhaVisita; comDia?: boolean }) {
  const [rotulo, tom] = ESTADO[v.status] ?? [v.status, 'neutral'];
  return (
    <li>
      <Link href={`/comunicacao-visual/visitas/${v.id}`} className="block rounded-md px-2 py-2 hover:bg-muted" data-visita={v.id}>
        <Inline wrap gap={2}>
          <span className="font-mono text-xs font-semibold">{comDia ? `${ddmm(v.inicio)} ` : ''}{hora(v.inicio)}–{hora(v.fim)}</span>
          <span className="text-sm font-medium">{v.cliente ?? 'Sem cliente'}</span>
          <span className="text-sm text-muted-foreground">{[v.tipo, v.tecnico, v.orcamento && `orçamento ${v.orcamento}`].filter(Boolean).join(' · ')}</span>
          <Badge variant={tom} className="ml-auto">{rotulo}</Badge>
        </Inline>
        {v.endereco && <span className="text-xs text-muted-foreground">{v.endereco}</span>}
      </Link>
    </li>
  );
}

export function Paradas({ visitas }: { visitas: LinhaVisita[] }) {
  if (visitas.length === 0) return null;
  return (
    <Card data-contract="paradas">
      <CardHeader><CardTitle>Precisa de alguém ({visitas.length})</CardTitle></CardHeader>
      <CardContent>
        <p className="mb-2 text-sm text-muted-foreground">Visita feita sem orçamento, ou cliente ausente sem nova data.</p>
        <ul className="divide-y divide-border">{visitas.map((v) => <Linha key={v.id} v={v} comDia />)}</ul>
      </CardContent>
    </Card>
  );
}

export function Semana({ semana, visitas }: { semana: string; visitas: LinhaVisita[] }) {
  if (visitas.length === 0) return <p className="text-sm text-muted-foreground">Nenhuma visita marcada nesta semana.</p>;
  return (
    <Stack gap={3}>
      {DIAS.map((d, i) => {
        const iso = somaDias(semana, i);
        const doDia = visitas.filter((v) => v.inicio.slice(0, 10) === iso);
        return doDia.length === 0 ? null : (
          <section key={iso} aria-label={`${d} ${ddmm(iso)}`}>
            <h3 className="text-xs font-semibold text-muted-foreground">{d} {ddmm(iso)}</h3>
            <ul className="divide-y divide-border">{doDia.map((v) => <Linha key={v.id} v={v} />)}</ul>
          </section>
        );
      })}
    </Stack>
  );
}

function Escolha({ id, rotulo, valor, onMudar, opcoes, vazio }: { id: string; rotulo: string; valor: string; onMudar: (v: string) => void; opcoes: [string, string][]; vazio: string }) {
  return (
    <CampoRotulado id={id} rotulo={rotulo}>
      <Select value={valor} onValueChange={onMudar}>
        <SelectTrigger id={id} className="w-full"><SelectValue placeholder={vazio} /></SelectTrigger>
        <SelectContent>{opcoes.map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent>
      </Select>
    </CampoRotulado>
  );
}

export function Marcar({ semana, tipos, tecnicos, clientes, orcamentos }: Pick<Props, 'semana' | 'tipos' | 'tecnicos' | 'clientes' | 'orcamentos'>) {
  // A semana aberta é a de hoje ou passada: o dia começa em hoje, que é o primeiro que a API aceita.
  const hoje = new Date().toLocaleDateString('sv-SE');
  const vazio = { tipo: '', tecnico: '', cliente: '', orcamento: '', dia: semana < hoje ? hoje : semana, de: '09:00', ate: '10:00', endereco: '', taxa: '' };
  const [f, setF] = useState(vazio);
  const { ocupado, erro, agir, setErro } = useAcao(['visitas', 'paradas']);
  const [ok, setOk] = useState(false);
  const muda = (k: keyof typeof vazio) => (v: string) => { setOk(false); setF((a) => ({ ...a, [k]: v })); };
  async function salvar(e: FormEvent) {
    e.preventDefault();
    if (!f.tipo || !f.tecnico) { setErro('Escolha o tipo da visita e quem vai.'); return; }
    const foi = await agir(() => chamar('POST', `${API}/visitas`, {
      tipo: f.tipo, tecnico_id: Number(f.tecnico), contato_id: f.cliente ? Number(f.cliente) : null, orcamento_id: f.orcamento ? Number(f.orcamento) : null,
      inicio: `${f.dia} ${f.de}`, fim: `${f.dia} ${f.ate}`, endereco: f.endereco.trim() || null, taxa: f.taxa.trim() ? medidaDigitada(f.taxa) : null,
    }));
    if (foi) { setF({ ...vazio, dia: f.dia }); setOk(true); }
  }
  return (
    <Card data-contract="marcar">
      <CardHeader><CardTitle>Marcar visita</CardTitle></CardHeader>
      <CardContent>
        <Stack asChild gap={3}>
          <form onSubmit={salvar}>
            <Recusa erro={erro} />
            {ok && <p role="status" className="text-sm">Visita marcada.</p>}
            <Escolha id="vis-tipo" rotulo="O que vai medir" valor={f.tipo} onMudar={muda('tipo')} opcoes={Object.entries(tipos)} vazio="Escolha o tipo" />
            <Escolha id="vis-cliente" rotulo="Cliente" valor={f.cliente} onMudar={muda('cliente')} opcoes={clientes.map((c) => [String(c.id), c.nome])} vazio="Escolha o cliente" />
            {orcamentos.length > 0 && <Escolha id="vis-orcamento" rotulo="Orçamento, se já existe" valor={f.orcamento} onMudar={muda('orcamento')} opcoes={orcamentos.map((o) => [String(o.id), o.numero])} vazio="Nenhum" />}
            <Escolha id="vis-tecnico" rotulo="Quem vai" valor={f.tecnico} onMudar={muda('tecnico')} opcoes={tecnicos.map((t) => [String(t.id), t.nome || `Pessoa ${t.id}`])} vazio="Escolha a pessoa" />
            <CampoRotulado id="vis-dia" rotulo="Dia"><Input id="vis-dia" type="date" required min={hoje} value={f.dia} onChange={(e) => muda('dia')(e.target.value)} /></CampoRotulado>
            <Grid cols={2} gap={2}>
              <CampoRotulado id="vis-de" rotulo="Início"><Input id="vis-de" type="time" required value={f.de} onChange={(e) => muda('de')(e.target.value)} /></CampoRotulado>
              <CampoRotulado id="vis-ate" rotulo="Fim"><Input id="vis-ate" type="time" required value={f.ate} onChange={(e) => muda('ate')(e.target.value)} /></CampoRotulado>
            </Grid>
            <CampoRotulado id="vis-endereco" rotulo="Endereço"><Input id="vis-endereco" maxLength={255} placeholder="Vazio usa o do cadastro" value={f.endereco} onChange={(e) => muda('endereco')(e.target.value)} /></CampoRotulado>
            <CampoRotulado id="vis-taxa" rotulo="Taxa da visita"><Input id="vis-taxa" inputMode="decimal" placeholder="Sem taxa" value={f.taxa} onChange={(e) => muda('taxa')(e.target.value)} /></CampoRotulado>
            <Button type="submit" disabled={ocupado}>{ocupado ? 'Marcando…' : 'Marcar visita'}</Button>
          </form>
        </Stack>
      </CardContent>
    </Card>
  );
}

Visitas.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Visitas técnicas' }]}>{page}</AppShellV2>
);
