// @memcofre
//   tela: /superadmin
//   module: Superadmin
//   stories: SA-O1 (Blade/AdminLTE → Inertia)
//   permissao: superadmin
//
// Visão geral da plataforma. Responde uma pergunta: "está crescendo ou vazando?".
// Charter: ./Index.charter.md (draft) · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Wagner/superadmin-page.jsx → ViewVisao()
// RUNBOOK: memory/requisitos/Superadmin/RUNBOOK-dashboard.md
//
// Os blocos MRR, funil trial→pago, churn e receita por pacote NÃO estão aqui de propósito:
// não têm query no backend, e o protótipo os desenha com mock. Renderizar mock em produção
// seria fabricar número (UC-SADASH-05). Entram na SA-O1b, com query real.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { PageHeader } from '@/Components/PageHeader';
import { plural, tomDaAssinatura } from '../_components/assinatura';
import SuperadminTabs from '../_components/SuperadminTabs';
import NumerosDaPlataforma, { type ResumoDaPlataforma } from './_components/NumerosDaPlataforma';

interface Janela {
  inicio: string;
  fim: string;
  rotulo: string;
}

interface StatsPeriodo {
  new_subscriptions: number | string | null;
  new_registrations: number | string | null;
}

interface PontoTendencia {
  label: string;
  value: number;
}

interface NegocioRecente {
  id: number;
  nome: string;
  criado: string;
  assinatura: string;
}

interface Mrr {
  mrr: number;
  assinaturas: number;
  canceladas: number;
  fonte: string;
}

interface Props {
  periodo: string;
  janela: Janela;
  statsPeriodo?: StatsPeriodo;
  semAssinatura?: number;
  mrr?: Mrr;
  tendencia?: PontoTendencia[];
  recentes?: NegocioRecente[];
  plataforma?: ResumoDaPlataforma;
}

const PERIODOS = [
  { id: 'hoje', label: 'Hoje' },
  { id: 'semana', label: 'Semana' },
  { id: 'mes', label: 'Mês' },
  { id: 'ano', label: 'Ano' },
] as const;

const brl = (v: number) =>
  v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', minimumFractionDigits: 0, maximumFractionDigits: 0 });

const MESES: Record<string, string> = {
  Jan: 'jan', Feb: 'fev', Mar: 'mar', Apr: 'abr', May: 'mai', Jun: 'jun',
  Jul: 'jul', Aug: 'ago', Sep: 'set', Oct: 'out', Nov: 'nov', Dec: 'dez',
};

/** O servidor manda "Dec-2025"; a tela mostra "dez" e "2025". Rótulo fora do formato passa como veio. */
function mesEmPortugues(rotulo: string): { mes: string; ano: string } {
  const [mes = '', ano = ''] = rotulo.split('-');
  return MESES[mes] ? { mes: MESES[mes], ano } : { mes: rotulo, ano: '' };
}

/** Uma célula da faixa de números. Só ganha cor o que pede ação. */
function Kpi({ valor, rotulo, nota, atencao }: { valor: ReactNode; rotulo: string; nota: string; atencao?: boolean }) {
  return (
    <div className="flex flex-col gap-1.5 bg-card p-5">
      <span className="text-sm text-muted-foreground">{rotulo}</span>
      <span className="text-3xl font-semibold leading-none tracking-tight tabular-nums">{valor}</span>
      <span className={`text-xs ${atencao ? 'text-warning-fg' : 'text-muted-foreground'}`}>{nota}</span>
    </div>
  );
}

function KpiEsqueleto() {
  return (
    <div className="flex flex-col gap-2.5 bg-card p-5">
      <Skeleton className="h-4 w-32" />
      <Skeleton className="h-7 w-24" />
      <Skeleton className="h-3 w-40" />
    </div>
  );
}

/** Cartão com título à esquerda e o complemento (texto ou link) à direita. */
function Cartao({ titulo, extra, children }: { titulo: string; extra?: ReactNode; children: ReactNode }) {
  return (
    <Card className="gap-0 overflow-hidden py-0">
      <CardContent className="p-0">
        <header className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b px-5 py-4">
          <h2 className="text-sm font-semibold">{titulo}</h2>
          {extra}
        </header>
        {children}
      </CardContent>
    </Card>
  );
}

function SuperadminDashboard({ periodo, janela, statsPeriodo, semAssinatura, mrr, tendencia, recentes, plataforma }: Props) {
  // Partial reload: só os KPIs do período e a janela voltam do servidor. `semAssinatura`,
  // `tendencia` e `recentes` não dependem do período e ficam de fora do `only`.
  const trocarPeriodo = (novo: string) => {
    if (novo === periodo) return;
    router.reload({ only: ['statsPeriodo', 'janela', 'periodo'], data: { periodo: novo } });
  };

  return (
    <div className="pb-8">
      <PageHeader below={<SuperadminTabs />} title="Visão geral" subtitle="Todos os clientes da plataforma" />

      <div className="flex flex-wrap items-center gap-3 px-6 pt-4" data-contract="superadmin.dashboard.periodo">
        <div className="flex gap-0.5 rounded-md border bg-muted p-0.5" role="group" aria-label="Período">
          {PERIODOS.map((p) => (
            <button
              key={p.id}
              type="button"
              onClick={() => trocarPeriodo(p.id)}
              aria-pressed={periodo === p.id}
              className={
                'h-7 rounded px-3.5 text-xs transition-colors ' +
                (periodo === p.id
                  ? 'bg-background font-semibold text-foreground shadow-sm'
                  : 'text-muted-foreground hover:text-foreground')
              }
            >
              {p.label}
            </button>
          ))}
        </div>
        <span className="text-xs text-muted-foreground">{janela.rotulo}</span>
      </div>

      <div className="px-6 pt-4" data-contract="superadmin.dashboard.kpis">
        {/* Uma faixa só: o vão de 1px sobre o fundo de borda desenha as divisórias em qualquer largura. */}
        <div className="grid grid-cols-1 gap-px overflow-hidden rounded-lg border bg-border sm:grid-cols-2 xl:grid-cols-4">
          <Deferred data="statsPeriodo" fallback={<><KpiEsqueleto /><KpiEsqueleto /></>}>
            <KpisDoPeriodo statsPeriodo={statsPeriodo} />
          </Deferred>

          <Deferred data="semAssinatura" fallback={<KpiEsqueleto />}>
            <KpiSemAssinatura semAssinatura={semAssinatura} />
          </Deferred>

          <Deferred data="mrr" fallback={<KpiEsqueleto />}>
            <KpiMrr mrr={mrr} />
          </Deferred>
        </div>
      </div>

      <div className="px-6 pt-4" data-contract="superadmin.dashboard.tendencia">
        <Deferred data="tendencia" fallback={<Card><CardContent className="p-4"><Skeleton className="h-44 w-full" /></CardContent></Card>}>
          <Tendencia tendencia={tendencia} />
        </Deferred>
      </div>

      <div className="px-6 pt-4" data-contract="superadmin.dashboard.recentes">
        <Deferred data="recentes" fallback={<Card><CardContent className="p-4"><Skeleton className="h-40 w-full" /></CardContent></Card>}>
          <Recentes recentes={recentes} />
        </Deferred>
      </div>

      <div className="px-6 pt-6" data-contract="superadmin.dashboard.plataforma">
        <Deferred data="plataforma" fallback={<Skeleton className="h-64 w-full" />}>
          <NumerosDaPlataforma resumo={plataforma} />
        </Deferred>
      </div>
    </div>
  );
}

/*
 * O <Deferred> controla QUANDO renderizar (segura o filho até a prop chegar) — ele NÃO
 * injeta a prop. Por isso cada bloco recebe o valor explicitamente, como em
 * resources/js/Pages/Auditoria/Index.tsx:355. A prop segue opcional porque o primeiro
 * paint acontece antes de ela existir.
 */

function KpisDoPeriodo({ statsPeriodo }: { statsPeriodo?: StatsPeriodo }) {
  const receita = Number(statsPeriodo?.new_subscriptions ?? 0);
  const cadastros = Number(statsPeriodo?.new_registrations ?? 0);

  return (
    <>
      <Kpi valor={brl(receita)} rotulo="Novas assinaturas" nota="soma do valor contratado na janela" />
      <Kpi valor={cadastros} rotulo="Novos cadastros" nota="cadastro próprio + criados pelo superadmin" />
    </>
  );
}

function KpiSemAssinatura({ semAssinatura }: { semAssinatura?: number }) {
  const n = Number(semAssinatura ?? 0);

  return <Kpi valor={n} rotulo="Sem assinatura" nota={n > 0 ? 'cadastraram e não assinaram' : 'todos os negócios já assinaram'} atencao={n > 0} />;
}

function KpiMrr({ mrr }: { mrr?: Mrr }) {
  const valor = Number(mrr?.mrr ?? 0);
  const ativas = Number(mrr?.assinaturas ?? 0);
  const canceladas = Number(mrr?.canceladas ?? 0);
  const indisponivel = mrr?.fonte === 'indisponivel';

  // O número vem da cobrança recorrente (rb_subscriptions), não do licenciamento legado
  // (packages/subscriptions) — que está zerado e não cobra ninguém. A nota diz o que
  // sustenta o valor, e denuncia quando a fonte não pôde ser lida.
  const nota = indisponivel
    ? 'fonte de cobrança indisponível neste ambiente'
    : valor > 0
      ? `${plural(ativas, 'assinatura ativa', 'assinaturas ativas')}` +
        (canceladas > 0 ? ` · ${canceladas} cancelada${canceladas === 1 ? '' : 's'} em 30 dias` : '')
      : 'nenhuma assinatura ativa na cobrança recorrente';

  return <Kpi valor={brl(valor)} rotulo="Receita recorrente (MRR)" nota={nota} atencao={indisponivel} />;
}

function Tendencia({ tendencia }: { tendencia?: PontoTendencia[] }) {
  const serie = tendencia ?? [];
  const max = serie.reduce((a, p) => Math.max(a, p.value), 0);
  const ultimo = serie.at(-1);
  const nomeCompleto = (p: PontoTendencia) => {
    const { mes, ano } = mesEmPortugues(p.label);
    return ano ? `${mes}/${ano}` : mes;
  };

  // Série toda em zero é dita em texto: barra mínima igual em todo mês parece valor constante.
  const resumo = !ultimo
    ? 'sem dado no período'
    : max > 0
      ? `${brl(ultimo.value)} em ${nomeCompleto(ultimo)}`
      : `nenhum valor registrado em ${plural(serie.length, 'mês', 'meses')}`;

  return (
    <Cartao titulo="Tendência mensal de assinaturas" extra={<span className="text-xs text-muted-foreground">{resumo}</span>}>
      {serie.length === 0 ? (
        <p className="px-5 py-10 text-center text-sm text-muted-foreground">
          Nenhuma assinatura registrada nos últimos 12 meses.
        </p>
      ) : (
        <ol className={`flex items-stretch px-5 pb-4 pt-6 ${max > 0 ? 'h-60' : 'h-32'}`}>
          {serie.map((p, i) => {
            const { mes, ano } = mesEmPortugues(p.label);
            const atual = i === serie.length - 1;
            return (
              <li key={p.label} className="flex min-w-0 flex-1 flex-col items-center gap-2" title={`${nomeCompleto(p)}: ${brl(p.value)}`}>
                <span className="sr-only">{`${nomeCompleto(p)}: ${brl(p.value)}`}</span>
                <div aria-hidden="true" className="flex w-full flex-1 items-end justify-center border-b px-0.5 sm:px-1.5">
                  {p.value > 0 && (
                    <div
                      className={`w-full max-w-12 rounded-t-md ${atual ? 'bg-primary' : 'bg-primary/30'}`}
                      style={{ height: `${Math.max((p.value / max) * 100, 2)}%` }}
                    />
                  )}
                </div>
                <span aria-hidden="true" className={`text-center text-xs leading-tight ${atual ? 'font-semibold' : 'text-muted-foreground'}`}>
                  {mes}
                  {/* O ano aparece na primeira barra e na virada: a série tem o mesmo mês nas duas pontas. */}
                  <span className="hidden h-4 font-normal text-muted-foreground sm:block">{i === 0 || mes === 'jan' ? ano : ''}</span>
                </span>
              </li>
            );
          })}
        </ol>
      )}
    </Cartao>
  );
}

function Recentes({ recentes }: { recentes?: NegocioRecente[] }) {
  const linhas = recentes ?? [];

  return (
    <Cartao
      titulo="Cadastros recentes"
      extra={<Link href="/superadmin/business" className="text-xs font-medium text-primary hover:underline">Ver todos</Link>}
    >
      {linhas.length === 0 ? (
        <p className="px-5 py-10 text-center text-sm text-muted-foreground">Nenhum negócio cadastrado ainda.</p>
      ) : (
        <div className="relative overflow-x-auto">
          <table className="w-full min-w-md text-sm">
            <thead>
              <tr className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                <th scope="col" className="px-5 py-2.5 font-medium">Negócio</th>
                <th scope="col" className="px-5 py-2.5 font-medium">Assinatura</th>
                <th scope="col" className="px-5 py-2.5 text-right font-medium">Cadastro</th>
              </tr>
            </thead>
            <tbody>
              {linhas.map((n) => (
                <tr key={n.id} className="border-b last:border-0">
                  <td className="px-5 py-3">
                    <span className="block font-medium">{n.nome}</span>
                    <span className="block text-xs text-muted-foreground">negócio #{n.id}</span>
                  </td>
                  <td className="px-5 py-3"><Badge variant={tomDaAssinatura(n.assinatura)}>{n.assinatura}</Badge></td>
                  <td className="px-5 py-3 text-right tabular-nums text-muted-foreground">{n.criado}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Cartao>
  );
}

SuperadminDashboard.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default SuperadminDashboard;
