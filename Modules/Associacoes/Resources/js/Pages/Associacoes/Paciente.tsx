// Associacoes/Paciente — dossiê do paciente (US-ASSOC-020 · [W] 2026-12-02).
// Uma associada vista pela associação dela, na ordem decidida: atendimentos → caminho até o
// reconhecimento como PcD → direitos → documentos. Acesso em duas camadas: sem o aceite
// `dossie_saude` da associada, o servidor nem manda CID, dor ou laudo (`saude` = null).
// Protótipo: prototipo-ui/cowork/Wagner/prototipos/associacoes/DossiePaciente.dc.html (PR #11779).
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, Lock } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import { cn } from '@/Lib/utils';
import { dataBR } from './_components/tipos';

interface Etapa { n: number; titulo: string; dica: string }
interface Carteirinha { etapa: number; etapas: (Etapa & { data: string | null })[]; recado: string | null }
interface Direito { nivel: string; numero: string; titulo: string; resumo: string | null; como_usar: string | null; situacao: string; oficial: string | null }
interface Termo { finalidade: string; titulo: string; texto: string; obrigatorio: boolean }
interface Props {
  associada: {
    id: number; nome: string; celular: string; cidade: string; uf: string | null; situacao: string; entrou_em: string | null;
    associacao: { id: number; nome: string; sigla: string | null };
  };
  carteirinha: Carteirinha | null;
  etapas: Etapa[];
  documentos: { chave: string; titulo: string; entregue: boolean }[];
  direitos: Direito[];
  autorizacoes: Record<string, boolean>;
  termos: Termo[];
  saude: { desde: string | null; cid: string | null; dor: { data: string; nota: number }[]; laudo: string | null } | null;
}

const NIVEL: Record<string, string> = { federal: 'Federal', estadual: 'Estadual', municipal: 'Municipal' };
const SEM_NIVEL = 'Lei';

function Linha({ titulo, valor, muted }: { titulo: string; valor: string; muted?: boolean }) {
  return (
    <div className="flex items-baseline justify-between gap-4 py-2.5">
      <span className="text-sm text-muted-foreground">{titulo}</span>
      <span className={cn('text-right text-sm font-medium', muted && 'font-normal text-muted-foreground')}>{valor}</span>
    </div>
  );
}

function Atendimentos() {
  return (
    <Card>
      <CardHeader><CardTitle>Atendimentos</CardTitle></CardHeader>
      <CardContent>
        <p className="text-sm text-muted-foreground">Nenhum atendimento registrado ainda. Agenda, presença e dor de 0 a 10 aparecem aqui.</p>
      </CardContent>
    </Card>
  );
}

function Caminho({ p }: { p: Props }) {
  const atual = p.carteirinha?.etapa ?? 0;
  const data = (n: number) => p.carteirinha?.etapas.find((e) => e.n === n)?.data ?? null;
  return (
    <Card>
      <CardHeader>
        <CardTitle>Caminho até o reconhecimento como PcD</CardTitle>
        <p className="text-sm text-muted-foreground">
          {atual === 0 ? 'Sem pedido de carteirinha ainda. A associação abre o pedido pela lista de associadas.' : atual === 6 ? 'Carteirinha emitida.' : `Agora: ${p.etapas[atual - 1]?.titulo ?? ''}.`}
        </p>
      </CardHeader>
      <CardContent>
        <ol className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {p.etapas.map((e) => {
            const feita = e.n < atual || atual === 6;
            const agora = e.n === atual && atual !== 6;
            return (
              <li key={e.n} className={cn('flex flex-col gap-1 rounded-lg border p-3', agora && 'border-primary bg-primary/5')}>
                <div className="flex items-center gap-2">
                  <span className={cn('flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums', feita ? 'bg-primary text-primary-foreground' : agora ? 'border-2 border-primary text-primary' : 'border text-muted-foreground')}>
                    {feita ? <Check className="size-3.5" aria-hidden="true" /> : e.n}
                  </span>
                  <span className={cn('text-sm font-medium', !feita && !agora && 'text-muted-foreground')}>{e.titulo}</span>
                </div>
                <p className="text-xs text-muted-foreground">{feita || agora ? (data(e.n) ? `${agora ? 'Desde' : 'Em'} ${dataBR(data(e.n))}` : agora ? 'Agora' : 'Feito') : e.dica}</p>
              </li>
            );
          })}
        </ol>
        {p.carteirinha?.recado && <p className="mt-4 rounded-lg bg-muted px-3 py-2 text-sm"><span className="font-medium">Recado: </span>{p.carteirinha.recado}</p>}
      </CardContent>
    </Card>
  );
}

function Direitos({ p, limite }: { p: Props; limite?: number }) {
  const lista = limite ? p.direitos.slice(0, limite) : p.direitos;
  const lugar = [p.associada.cidade, p.associada.uf].filter(Boolean).join('/');
  return (
    <Card>
      <CardHeader>
        <CardTitle>Direitos <span className="text-sm font-normal text-muted-foreground">· {p.direitos.length}</span></CardTitle>
        <p className="text-sm text-muted-foreground">Leis que valem {lugar ? `em ${lugar}` : 'para ela'}, mantidas pela equipe VivaFibro.</p>
      </CardHeader>
      <CardContent>
        {lista.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma lei na biblioteca para esta cidade ainda.</p> : (
          <ul className="divide-y divide-border">
            {lista.map((d, i) => (
              <li key={`${d.numero}-${i}`} className="flex flex-col gap-1 py-3">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-sm font-semibold">{d.numero}</span>
                  <Badge variant="neutral">{NIVEL[d.nivel] ?? SEM_NIVEL}</Badge>
                </div>
                {d.titulo !== d.numero && <p className="text-sm font-medium">{d.titulo}</p>}
                {d.como_usar && <p className="text-sm text-muted-foreground"><span className="font-medium text-foreground">Como usar: </span>{d.como_usar}</p>}
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

function Saude({ p }: { p: Props }) {
  if (p.saude === null) {
    return (
      <Card>
        <CardHeader><CardTitle className="flex items-center gap-2"><Lock className="size-4 text-muted-foreground" aria-hidden="true" />Saúde</CardTitle></CardHeader>
        <CardContent className="flex flex-col gap-3">
          <p className="text-sm">CID, dor de 0 a 10 e laudo ficam fechados até a associada autorizar.</p>
          <p className="text-sm text-muted-foreground">Ela autoriza na área dela, em "Mostrar minha saúde à associação". Gere o link pelo botão Área, na lista de associadas.</p>
          <Button variant="outline" className="self-start" onClick={() => router.visit('/associacoes/associadas')}>Pedir autorização ao associado</Button>
        </CardContent>
      </Card>
    );
  }
  const s = p.saude;
  return (
    <Card>
      <CardHeader>
        <CardTitle>Saúde</CardTitle>
        <p className="text-sm text-muted-foreground">{s.desde ? `Liberado pela associada em ${dataBR(s.desde)}.` : 'Liberado pela associada.'}</p>
      </CardHeader>
      <CardContent className="divide-y divide-border">
        <Linha titulo="CID" valor={s.cid ?? '—'} muted={!s.cid} />
        <Linha titulo="Dor de 0 a 10" valor={s.dor.length ? `${s.dor[s.dor.length - 1]?.nota ?? '—'} no último atendimento` : 'Sem registro ainda'} muted={!s.dor.length} />
        <Linha titulo="Laudo" valor={s.laudo ?? 'Sem laudo ainda'} muted={!s.laudo} />
      </CardContent>
    </Card>
  );
}

function Documentos({ p }: { p: Props }) {
  const faltam = p.documentos.filter((d) => !d.entregue).length;
  return (
    <Card>
      <CardHeader>
        <CardTitle>Documentos da carteirinha</CardTitle>
        <p className="text-sm text-muted-foreground">{faltam === 0 ? 'Todos entregues.' : `${faltam === 1 ? 'Falta 1 documento' : `Faltam ${faltam} documentos`}.`}</p>
      </CardHeader>
      <CardContent className="divide-y divide-border">
        {p.documentos.map((d) => (
          <div key={d.chave} className="flex items-center justify-between gap-4 py-2.5">
            <span className="text-sm">{d.titulo}</span>
            <Badge variant={d.entregue ? 'success' : 'warning'}>{d.entregue ? 'Entregue' : 'Falta'}</Badge>
          </div>
        ))}
      </CardContent>
    </Card>
  );
}

function Autorizacoes({ p }: { p: Props }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Autorizações</CardTitle>
        <p className="text-sm text-muted-foreground">Dadas pela associada. Ela retira pela área dela quando quiser.</p>
      </CardHeader>
      <CardContent className="divide-y divide-border">
        {p.termos.map((t) => (
          <div key={t.finalidade} className="flex items-center justify-between gap-4 py-2.5">
            <span className="text-sm">{t.titulo}</span>
            <Badge variant={p.autorizacoes[t.finalidade] ? 'success' : 'neutral'}>{p.autorizacoes[t.finalidade] ? 'Autorizado' : 'Não autorizado'}</Badge>
          </div>
        ))}
      </CardContent>
    </Card>
  );
}

function VisaoGeral({ p }: { p: Props }) {
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
      <div className="flex flex-col gap-6">
        <Atendimentos />
        <Caminho p={p} />
        <Direitos p={p} limite={4} />
      </div>
      <div className="flex flex-col gap-6">
        <Saude p={p} />
        <Documentos p={p} />
        <Autorizacoes p={p} />
      </div>
    </div>
  );
}

export default function Paciente(props: Props) {
  const { associada: a } = props;
  const [aba, setAba] = useState('geral');
  const etapa = props.carteirinha?.etapa ?? 0;
  const sub = [
    a.associacao.sigla ?? a.associacao.nome,
    [a.cidade, a.uf].filter(Boolean).join('/'),
    a.celular || null,
    a.entrou_em ? `associada desde ${dataBR(a.entrou_em)}` : null,
  ].filter(Boolean).join(' · ');
  const abas = [
    { value: 'geral', label: 'Visão geral' },
    { value: 'caminho', label: `Caminho PcD (${etapa}/6)` },
    { value: 'direitos', label: `Direitos (${props.direitos.length})` },
    { value: 'documentos', label: 'Documentos' },
  ];

  return (
    <AppShellV2>
      <PageHeader
        title={a.nome || 'Associada'}
        subtitle={sub}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Badge variant={a.situacao === 'ativa' ? 'success' : 'neutral'}>{a.situacao === 'ativa' ? 'Ativa' : 'Desligada'}</Badge>
            <Badge variant={props.saude ? 'info' : 'neutral'}>{props.saude ? 'Saúde liberada' : 'Saúde fechada'}</Badge>
            <Button variant="outline" onClick={() => router.visit('/associacoes/associadas')}>Associadas</Button>
          </div>
        }
      />
      <div className="flex flex-col gap-6 p-6">
        <div className="overflow-x-auto"><Segmented value={aba} onValueChange={setAba} options={abas} /></div>
        {aba === 'geral' && <VisaoGeral p={props} />}
        {aba === 'caminho' && <Caminho p={props} />}
        {aba === 'direitos' && <Direitos p={props} />}
        {aba === 'documentos' && (
          <div className="grid items-start gap-6 lg:grid-cols-2">
            <Documentos p={props} />
            <Autorizacoes p={props} />
          </div>
        )}
      </div>
    </AppShellV2>
  );
}
