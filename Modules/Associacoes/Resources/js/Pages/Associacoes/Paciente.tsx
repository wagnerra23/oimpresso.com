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
import { MensalidadeBadge } from './_components/mensalidade';
import { ROTULO_TITULO, moedaBR, type Mensalidade } from './_components/mensalidade-formato';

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
  // ADR 0470: abas Mensalidade e Portal.
  pode_editar?: boolean;
  mensalidade?: Mensalidade & { historico: { numero: string; vencimento: string; valor: number; situacao: string }[]; financeiro_url: string };
  portal?: { ate: string | null };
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

/** Aba Dados: o cadastro da associada (canvas AssocAssociadaDados). */
function Dados({ p }: { p: Props }) {
  const a = p.associada;
  return (
    <Card>
      <CardHeader><CardTitle>Dados</CardTitle></CardHeader>
      <CardContent>
        <div className="divide-y divide-border">
          <Linha titulo="Nome" valor={a.nome || '—'} />
          <Linha titulo="Celular" valor={a.celular || '—'} />
          <Linha titulo="Cidade" valor={[a.cidade, a.uf].filter(Boolean).join('/') || '—'} />
          <Linha titulo="Associação" valor={a.associacao.nome} />
          <Linha titulo="Associada desde" valor={a.entrou_em ? dataBR(a.entrou_em) : '—'} />
          <Linha titulo="Situação" valor={a.situacao === 'ativa' ? 'Ativa' : 'Desligada'} />
        </div>
      </CardContent>
    </Card>
  );
}

/** Aba Mensalidade (canvas AssocAssociada): situação, títulos do Financeiro e ações. */
function MensalidadeDaAssociada({ p }: { p: Props }) {
  const m = p.mensalidade;
  if (!m) return null;
  const vencidas = m.historico.filter((h) => h.situacao === 'atrasada');
  const somaVencida = vencidas.reduce((t, h) => t + h.valor, 0);
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
      <Card>
        <CardHeader><CardTitle>Mensalidade</CardTitle></CardHeader>
        <CardContent className="flex flex-col gap-3">
          <MensalidadeBadge m={m} />
          {vencidas.length > 0 && (
            <p className="text-sm text-destructive">{vencidas.length} {vencidas.length === 1 ? 'mensalidade vencida' : 'mensalidades vencidas'} · {moedaBR(somaVencida)}. A baixa é feita no Financeiro quando o pagamento entra.</p>
          )}
          <div className="flex flex-wrap gap-2">
            {p.pode_editar && m.situacao === 'sem_mensalidade' && (
              <Button onClick={() => router.post(`/associacoes/associadas/${p.associada.id}/mensalidade`, {}, { preserveScroll: true })}>Gerar mensalidade</Button>
            )}
            <Button variant="outline" asChild><a href={m.financeiro_url}>Ver no Financeiro</a></Button>
          </div>
          {p.pode_editar && m.situacao !== 'sem_mensalidade' && (
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" size="sm" onClick={() => router.post('/associacoes/mensalidades/lote', { acao: 'pagar', associadas: [p.associada.id] }, { preserveScroll: true })}>Marcar como pago</Button>
              <Button variant="destructive" size="sm" onClick={() => window.confirm('Suspender a mensalidade desta associada?') && router.post('/associacoes/mensalidades/lote', { acao: 'suspender', associadas: [p.associada.id] }, { preserveScroll: true })}>Suspender mensalidade</Button>
            </div>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Títulos da mensalidade</CardTitle></CardHeader>
        <CardContent>
          {m.historico.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhuma mensalidade gerada ainda.</p>
          ) : (
            <table className="w-full text-sm">
              <caption className="sr-only">Títulos da mensalidade, os mesmos do Financeiro</caption>
              <thead><tr className="text-left text-muted-foreground"><th className="py-2 font-medium">Fatura</th><th className="py-2 font-medium">Vencimento</th><th className="py-2 text-right font-medium">Valor</th><th className="py-2 font-medium">Situação</th></tr></thead>
              <tbody>
                {m.historico.map((h) => (
                  <tr key={h.numero} className="border-t border-border">
                    <td className="py-2 tabular-nums">{h.numero}</td>
                    <td className="py-2 tabular-nums">{dataBR(h.vencimento)}</td>
                    <td className="py-2 text-right tabular-nums">{moedaBR(h.valor)}</td>
                    <td className="py-2"><Badge variant={ROTULO_TITULO[h.situacao]?.tom ?? 'neutral'}>{ROTULO_TITULO[h.situacao]?.texto ?? h.situacao}</Badge></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

/** Aba Portal: até quando vale o link da área da associada e a carteirinha que ela acompanha lá. */
function Portal({ p }: { p: Props }) {
  return (
    <div className="grid items-start gap-6 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle>Portal da associada</CardTitle></CardHeader>
        <CardContent className="flex flex-col gap-2 text-sm">
          {p.portal?.ate ? <p>O link da área dela vale até <strong>{dataBR(p.portal.ate)}</strong>. Lá ela vê a mensalidade, a próxima assembleia e a carteirinha.</p>
            : <p className="text-muted-foreground">Sem link ativo. Gere o link e o PIN em Associadas › Área.</p>}
        </CardContent>
      </Card>
      <Caminho p={p} />
    </div>
  );
}

export default function Paciente(props: Props) {
  const { associada: a } = props;
  const inicial = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('aba') : null;
  const [aba, setAba] = useState(inicial && ['dados', 'mensalidade', 'autorizacoes', 'portal', 'documentos', 'saude'].includes(inicial) ? inicial : 'dados');
  const sub = [
    a.associacao.sigla ?? a.associacao.nome,
    [a.cidade, a.uf].filter(Boolean).join('/'),
    a.celular || null,
    a.entrou_em ? `associada desde ${dataBR(a.entrou_em)}` : null,
  ].filter(Boolean).join(' · ');
  // ADR 0470 D6: a página da associada — Dados · Mensalidade · Autorizações · Portal · Documentos · Saúde.
  // Saúde é o dossiê de saúde (duas camadas: sem o aceite `dossie_saude`, o servidor não manda CID, dor nem laudo).
  const abas = [
    { value: 'dados', label: 'Dados' },
    { value: 'mensalidade', label: 'Mensalidade' },
    { value: 'autorizacoes', label: 'Autorizações' },
    { value: 'portal', label: 'Portal' },
    { value: 'documentos', label: 'Documentos' },
    { value: 'saude', label: 'Saúde' },
  ];

  return (
    <AppShellV2 breadcrumbItems={[{ label: 'Associação', href: '/associacoes' }, { label: 'Associadas', href: '/associacoes/associadas' }, { label: a.nome || 'Associada' }]}>
      <div data-contract="cabecalho">
        <PageHeader
          title={a.nome || 'Associada'}
          subtitle={sub}
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Badge variant={a.situacao === 'ativa' ? 'success' : 'neutral'}>{a.situacao === 'ativa' ? 'Ativa' : 'Desligada'}</Badge>
              {props.mensalidade && <MensalidadeBadge m={props.mensalidade} />}
              <Badge variant={props.saude ? 'info' : 'neutral'}>{props.saude ? 'Saúde liberada' : 'Saúde fechada'}</Badge>
              <Button variant="outline" onClick={() => router.visit('/associacoes/associadas')}>Associadas</Button>
            </div>
          }
        />
      </div>
      <div className="flex flex-col gap-6 p-6">
        <div className="overflow-x-auto"><Segmented value={aba} onValueChange={setAba} options={abas} /></div>
        {aba === 'dados' && <Dados p={props} />}
        {aba === 'mensalidade' && <MensalidadeDaAssociada p={props} />}
        {aba === 'autorizacoes' && <Autorizacoes p={props} />}
        {aba === 'portal' && <Portal p={props} />}
        {aba === 'documentos' && <Documentos p={props} />}
        {aba === 'saude' && <VisaoGeral p={props} />}
      </div>
    </AppShellV2>
  );
}