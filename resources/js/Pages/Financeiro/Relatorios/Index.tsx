// @memcofre
//   tela: /financeiro/relatorios
//   module: Financeiro
//   status: implementada
//   stories: US-FIN-014
//   rules: R-FIN-001
//   adrs: ui/0002, arq/0005
//   tests: Modules/Financeiro/Tests/Feature/RelatoriosTest, tests/js/financeiro-resumo-periodo.test.tsx

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useId, useMemo, useRef, useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Skeleton } from '@/Components/ui/skeleton';
import EmptyState from '@/Components/shared/EmptyState';
import { Download, Info } from 'lucide-react';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader } from '@/Components/PageHeader';
import { Inline } from '@/Components/layout';

type TabId = 'fluxo' | 'resumo';

interface Filters {
  data_de: string;
  data_ate: string;
}

interface FluxoSemana {
  semana_inicio: string;
  semana_label: string;
  projetado_receber: number;
  projetado_pagar: number;
  realizado_receber: number;
  realizado_pagar: number;
}

interface Fluxo {
  semanas: FluxoSemana[];
  totais: {
    projetado_receber: number;
    projetado_pagar: number;
    realizado_receber: number;
    realizado_pagar: number;
    saldo_projetado: number;
    saldo_realizado: number;
  };
}

interface Resumo {
  periodo: { de: string; ate: string };
  a_receber: { valor: number; qtd: number; vencidos_qtd: number; vencidos_valor: number };
  a_pagar:   { valor: number; qtd: number; vencidos_qtd: number; vencidos_valor: number };
  recebido_periodo: { valor: number; qtd: number };
  pago_periodo:     { valor: number; qtd: number };
  saldo_aberto: number;
  saldo_periodo: number;
}

interface Props {
  filters: Filters;
  /** Deferido no Controller (`Inertia::defer`, grupo `fluxo`) — undefined até chegar. */
  fluxo?: Fluxo;
  /** Deferido no Controller (`Inertia::defer`, grupo `resumo`) — undefined até chegar. */
  resumo?: Resumo;
}

/** As duas visões da tela. Os ids (`fluxo`/`resumo`) são também o `tipo` do export CSV. */
const ABAS_RESUMO_PERIODO: { id: TabId; label: string }[] = [
  { id: 'fluxo', label: 'Previsto × realizado' },
  { id: 'resumo', label: 'Posição e vencidos' },
];

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

/** `2026-09-01` → `01/09/2026` (só apresentação; a data trafega em ISO). */
const dataBR = (iso: string) => (iso ? iso.split('-').reverse().join('/') : '');

const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

const isoLocal = (d: Date) => {
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};

/** Os 4 meses que o Controller usa como padrão (3 meses atrás, do dia 1, até o fim do mês atual). */
function ultimos4Meses(): Filters {
  const hoje = new Date();
  return {
    data_de: isoLocal(new Date(hoje.getFullYear(), hoje.getMonth() - 3, 1)),
    data_ate: isoLocal(new Date(hoje.getFullYear(), hoje.getMonth() + 1, 0)),
  };
}

/**
 * Lista do Financeiro já filtrada nos vencidos de um tipo. Os vencidos são a posição de HOJE,
 * de qualquer vencimento, então o intervalo vai de 2000 até hoje — sem ele a lista abriria
 * no mês atual e esconderia os atrasados antigos que o cartão está contando.
 */
function hrefVencidos(lente: 'receber' | 'pagar', hoje: Date = new Date()): string {
  const qs = new URLSearchParams({
    lente,
    overdue: '1',
    data_inicio: '2000-01-01',
    data_fim: isoLocal(hoje),
  });
  return `/financeiro/unificado?${qs.toString()}`;
}

function FinanceiroRelatorios({ filters, fluxo, resumo }: Props) {
  const [tab, setTab] = useState<TabId>('fluxo');
  const [dataDe, setDataDe] = useState(filters.data_de);
  const [dataAte, setDataAte] = useState(filters.data_ate);
  const [carregando, setCarregando] = useState(false);
  const [falhou, setFalhou] = useState(false);
  const idDe = useId();
  const idAte = useId();
  const idAvisoDatas = useId();

  const datasInvertidas = Boolean(dataDe && dataAte && dataDe > dataAte);
  const datasVazias = !dataDe || !dataAte;

  const aplicarFiltro = (patch: Partial<Filters> = {}) => {
    // D-14: partial reload — só re-busca o que muda com o período. `fluxo` e `resumo`
    // são deferidos no Controller; pedidos pelo nome aqui, vêm na mesma resposta.
    router.get(
      '/financeiro/relatorios',
      { data_de: dataDe, data_ate: dataAte, ...patch },
      {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['filters', 'fluxo', 'resumo'],
        onStart: () => { setCarregando(true); setFalhou(false); },
        onError: () => setFalhou(true),
        onFinish: () => setCarregando(false),
        onSuccess: (page) => {
          // O servidor troca as datas se vierem invertidas: o formulário mostra o que valeu.
          const f = (page.props as unknown as Props).filters;
          if (f) { setDataDe(f.data_de); setDataAte(f.data_ate); }
        },
      },
    );
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (datasVazias) return;
    aplicarFiltro();
  };

  const usarUltimos4Meses = () => {
    const f = ultimos4Meses();
    setDataDe(f.data_de);
    setDataAte(f.data_ate);
    aplicarFiltro(f);
  };

  const csvHref = useMemo(() => {
    const qs = new URLSearchParams({
      data_de: filters.data_de,
      data_ate: filters.data_ate,
      tipo: tab,
    });
    return `/financeiro/relatorios/export-csv?${qs.toString()}`;
  }, [filters.data_de, filters.data_ate, tab]);

  const periodoTexto = `${dataBR(filters.data_de)} a ${dataBR(filters.data_ate)}`;
  const abaAtual = ABAS_RESUMO_PERIODO.find((a) => a.id === tab)!;

  return (
    <div className="fin-curadoria vendas-aplus">
      <PageHeader
        title="Resumo do período"
        suffix=" · Financeiro"
        subtitle={<>Previsto × realizado e posição a receber e a pagar · <span className="tabular-nums">{periodoTexto}</span></>}
        actions={
          <Button asChild size="sm" variant="outline">
            <a
              href={csvHref}
              target="_blank"
              rel="noopener noreferrer"
              title={`Baixa a planilha da aba "${abaAtual.label}" do período ${periodoTexto}`}
            >
              <Download aria-hidden="true" />
              Exportar CSV
            </a>
          </Button>
        }
        below={<FinanceiroAbas active="relatorios" />}
      />

      {/* Filtro de período — Enter no campo aplica (é um form). */}
      <Card className="mt-6 mb-4">
        <CardContent className="pt-6">
          <form
            onSubmit={onSubmit}
            aria-label="Período do relatório"
            className="flex flex-col md:flex-row gap-3 md:items-end"
          >
            <div className="flex-1 min-w-[160px]">
              <label htmlFor={idDe} className="text-xs font-medium text-muted-foreground block mb-1">De</label>
              <Input
                id={idDe}
                type="date"
                value={dataDe}
                required
                onChange={(e) => setDataDe(e.target.value)}
                aria-describedby={datasInvertidas ? idAvisoDatas : undefined}
              />
            </div>
            <div className="flex-1 min-w-[160px]">
              <label htmlFor={idAte} className="text-xs font-medium text-muted-foreground block mb-1">Até</label>
              <Input
                id={idAte}
                type="date"
                value={dataAte}
                required
                onChange={(e) => setDataAte(e.target.value)}
                aria-describedby={datasInvertidas ? idAvisoDatas : undefined}
              />
            </div>
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={carregando || datasVazias}>
                {carregando ? 'Atualizando…' : 'Aplicar'}
              </Button>
              <Button type="button" size="sm" variant="ghost" disabled={carregando} onClick={usarUltimos4Meses}>
                Últimos 4 meses
              </Button>
            </Inline>
          </form>
          {datasInvertidas && (
            <p id={idAvisoDatas} className="mt-2 text-xs text-muted-foreground">
              A data inicial está depois da final: ao aplicar, as duas são trocadas.
            </p>
          )}
          {datasVazias && (
            <p className="mt-2 text-xs text-muted-foreground">Preencha as duas datas para aplicar.</p>
          )}
          {falhou && (
            <p role="alert" className="mt-2 text-xs text-destructive">
              Não foi possível atualizar o relatório. Confira as datas e tente de novo.
            </p>
          )}
        </CardContent>
      </Card>

      {/* UC-REL-05 — a DRE saiu daqui (2026-05-20) e vive em /financeiro/dre. Aviso estático:
          role="note" (não é alerta urgente, não deve ser anunciado como erro ao abrir a tela). */}
      <Alert role="note" className="mb-4 border-warning/40 bg-warning-soft text-foreground" data-testid="aviso-dre">
        <Info aria-hidden="true" />
        <AlertDescription className="text-foreground">
          <p>
            A DRE gerencial agora tem tela própria, com comparativo do mês anterior, % da receita
            líquida e exportação em PDF e Excel.{' '}
            <Link href="/financeiro/dre" className="font-semibold underline underline-offset-2">
              Abrir a DRE
            </Link>
          </p>
        </AlertDescription>
      </Alert>

      <AbasDoRelatorio ativa={tab} onChange={setTab} />

      {/* Região viva: anuncia o fim da atualização do período ao leitor de tela. */}
      <p className="sr-only" role="status" aria-live="polite">
        {carregando ? 'Atualizando o relatório…' : `Relatório de ${periodoTexto}`}
      </p>

      <div
        role="tabpanel"
        id={`rel-painel-${tab}`}
        aria-labelledby={`rel-aba-${tab}`}
        aria-busy={carregando || undefined}
        tabIndex={0}
        className={`focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-md transition-opacity ${carregando ? 'opacity-60' : ''}`}
      >
        {tab === 'fluxo' && (
          <Deferred data="fluxo" fallback={<PainelSkeleton />}>
            {fluxo ? (
              <FluxoPanel fluxo={fluxo} onUltimos4Meses={usarUltimos4Meses} />
            ) : (
              <PainelSkeleton />
            )}
          </Deferred>
        )}
        {tab === 'resumo' && (
          <Deferred data="resumo" fallback={<PainelSkeleton />}>
            {resumo ? <ResumoPanel resumo={resumo} /> : <PainelSkeleton />}
          </Deferred>
        )}
      </div>
    </div>
  );
}

// ──────────────────── DRE: removida 2026-05-20 (PR D wave reaplicação canon) ────────────────────
// DRE agora vive em /financeiro/dre como tela dedicada com hierarquia clássica.
// Ver: memory/requisitos/Financeiro/dre-visual-comparison.md (status approved).

// ──────────────────── Abas (WAI-ARIA tabs, ativação automática) ────────────────────

export function AbasDoRelatorio({ ativa, onChange }: { ativa: TabId; onChange: (t: TabId) => void }) {
  const refs = useRef<Partial<Record<TabId, HTMLButtonElement | null>>>({});

  const onKeyDown = (e: KeyboardEvent<HTMLButtonElement>, i: number) => {
    const n = ABAS_RESUMO_PERIODO.length;
    let alvo: number | null = null;
    if (e.key === 'ArrowRight') alvo = (i + 1) % n;
    else if (e.key === 'ArrowLeft') alvo = (i - 1 + n) % n;
    else if (e.key === 'Home') alvo = 0;
    else if (e.key === 'End') alvo = n - 1;
    if (alvo === null) return;
    const aba = ABAS_RESUMO_PERIODO[alvo];
    if (!aba) return; // alvo é sempre 0..n-1; a guarda só satisfaz o noUncheckedIndexedAccess
    e.preventDefault();
    const id = aba.id;
    onChange(id);
    refs.current[id]?.focus();
  };

  return (
    <div role="tablist" aria-label="Visões do resumo do período" className="border-b border-border flex gap-1 flex-wrap mb-4">
      {ABAS_RESUMO_PERIODO.map((aba, i) => {
        const ativo = aba.id === ativa;
        return (
          <button
            key={aba.id}
            ref={(el) => { refs.current[aba.id] = el; }}
            type="button"
            role="tab"
            id={`rel-aba-${aba.id}`}
            aria-selected={ativo}
            // Só o painel da aba ativa existe no DOM: apontar o inativo daria idref quebrado (axe).
            aria-controls={ativo ? `rel-painel-${aba.id}` : undefined}
            tabIndex={ativo ? 0 : -1}
            onClick={() => onChange(aba.id)}
            onKeyDown={(e) => onKeyDown(e, i)}
            className={`min-h-9 px-3 py-2 text-sm font-medium border-b-2 -mb-px transition-colors rounded-t-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
              ativo
                ? 'border-primary text-foreground'
                : 'border-transparent text-muted-foreground hover:text-foreground'
            }`}
          >
            {aba.label}
          </button>
        );
      })}
    </div>
  );
}

// ──────────────────── Fluxo (previsto × realizado) ────────────────────

export function FluxoPanel({ fluxo, onUltimos4Meses }: { fluxo: Fluxo; onUltimos4Meses?: () => void }) {
  const t = fluxo.totais;
  const semMovimento =
    t.projetado_receber === 0 && t.projetado_pagar === 0 && t.realizado_receber === 0 && t.realizado_pagar === 0;

  const max = Math.max(
    1,
    ...fluxo.semanas.map((s) =>
      Math.max(s.projetado_receber, s.projetado_pagar, s.realizado_receber, s.realizado_pagar),
    ),
  );

  return (
    <>
      {/* Faixa canon fin-stats: herói (saldo) + 4 cartões — as 5 colunas do grid do módulo. */}
      <div className="fin-stats mb-6">
        <div className="fin-stat fin-stat-hero">
          <small>Saldo realizado</small>
          <b className={t.saldo_realizado >= 0 ? 'fin-num-pos' : 'fin-num-neg'}>{brl(t.saldo_realizado)}</b>
          <span className="fin-stat-hint">
            Recebido − pago no período · previsto <b>{brl(t.saldo_projetado)}</b>
          </span>
        </div>
        <div className="fin-stat">
          <small>Entradas previstas</small>
          <b>{brl(t.projetado_receber)}</b>
          <span className="fin-stat-hint">A receber em aberto, vencendo no período</span>
        </div>
        <div className="fin-stat">
          <small>Entradas realizadas</small>
          <b className="fin-num-pos">{brl(t.realizado_receber)}</b>
          <span className="fin-stat-hint">Recebimentos baixados no período</span>
        </div>
        <div className="fin-stat">
          <small>Saídas previstas</small>
          <b>{brl(t.projetado_pagar)}</b>
          <span className="fin-stat-hint">A pagar em aberto, vencendo no período</span>
        </div>
        <div className="fin-stat">
          <small>Saídas realizadas</small>
          <b className="fin-num-neg">{brl(t.realizado_pagar)}</b>
          <span className="fin-stat-hint">Pagamentos baixados no período</span>
        </div>
      </div>

      <Card>
        <CardHeader>
          <CardTitle as="h2">Semana a semana</CardTitle>
          <CardDescription>
            Previsto = títulos em aberto pelo vencimento · Realizado = baixas pela data do pagamento
          </CardDescription>
        </CardHeader>
        <CardContent>
          {semMovimento ? (
            <EmptyState
              icon="calendar-x"
              title="Nenhum movimento neste período"
              description="Não há títulos vencendo nem baixas entre as datas escolhidas. Amplie o período ou confira os lançamentos."
              action={
                <Inline gap={2} wrap justify="center">
                  {onUltimos4Meses && (
                    <Button size="sm" variant="outline" onClick={onUltimos4Meses}>Ver os últimos 4 meses</Button>
                  )}
                  <Button asChild size="sm" variant="ghost">
                    <Link href="/financeiro/unificado">Abrir contas a receber e a pagar</Link>
                  </Button>
                </Inline>
              }
            />
          ) : (
            <>
              <LegendaFluxo />
              <div className="overflow-x-auto">
                <table className="w-full text-sm tabular-nums">
                  <caption className="sr-only">
                    Fluxo de caixa por semana: entradas e saídas previstas e realizadas. A coluna de barras repete os mesmos valores.
                  </caption>
                  <thead>
                    <tr className="border-b">
                      <th scope="col" className="text-left py-2 px-2 font-medium">Semana de</th>
                      <th scope="col" className="text-right py-2 px-2 font-medium">Entrada prevista</th>
                      <th scope="col" className="text-right py-2 px-2 font-medium">Entrada realizada</th>
                      <th scope="col" className="text-right py-2 px-2 font-medium">Saída prevista</th>
                      <th scope="col" className="text-right py-2 px-2 font-medium">Saída realizada</th>
                      <th scope="col" className="py-2 px-2 font-medium w-[28%]">
                        <span aria-hidden="true">Comparação</span>
                        <span className="sr-only">Barras (mesmos valores das colunas)</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    {fluxo.semanas.map((s) => (
                      <tr key={s.semana_inicio} className="border-b hover:bg-muted/40">
                        <th scope="row" className="py-2 px-2 font-mono text-xs font-normal text-left">{s.semana_label}</th>
                        <td className="text-right py-2 px-2 font-mono text-muted-foreground">{brl(s.projetado_receber)}</td>
                        <td className="text-right py-2 px-2 font-mono text-success font-semibold">{brl(s.realizado_receber)}</td>
                        <td className="text-right py-2 px-2 font-mono text-muted-foreground">{brl(s.projetado_pagar)}</td>
                        <td className="text-right py-2 px-2 font-mono text-destructive font-semibold">{brl(s.realizado_pagar)}</td>
                        <td className="py-2 px-2">
                          <FluxoBars semana={s} max={max} />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 font-semibold">
                      <th scope="row" className="py-2 px-2 text-left">Total</th>
                      <td className="text-right py-2 px-2 font-mono">{brl(t.projetado_receber)}</td>
                      <td className="text-right py-2 px-2 font-mono text-success">{brl(t.realizado_receber)}</td>
                      <td className="text-right py-2 px-2 font-mono">{brl(t.projetado_pagar)}</td>
                      <td className="text-right py-2 px-2 font-mono text-destructive">{brl(t.realizado_pagar)}</td>
                      <td />
                    </tr>
                  </tfoot>
                </table>
              </div>
            </>
          )}
        </CardContent>
      </Card>
    </>
  );
}

// ──────────────────── Posição e vencidos ────────────────────

export function ResumoPanel({ resumo, hoje }: { resumo: Resumo; hoje?: Date }) {
  const vencidosTotal = resumo.a_receber.vencidos_qtd + resumo.a_pagar.vencidos_qtd;
  const hintAberto = (r: Resumo['a_receber']) =>
    r.vencidos_qtd > 0
      ? `${plural(r.qtd, 'título', 'títulos')} · ${plural(r.vencidos_qtd, 'vencido', 'vencidos')}`
      : plural(r.qtd, 'título', 'títulos');

  return (
    <>
      <div className="fin-stats mb-6">
        <div className="fin-stat fin-stat-hero">
          <small>Saldo do período</small>
          <b className={resumo.saldo_periodo >= 0 ? 'fin-num-pos' : 'fin-num-neg'}>{brl(resumo.saldo_periodo)}</b>
          <span className="fin-stat-hint">
            Recebido − pago · em aberto hoje <b>{brl(resumo.saldo_aberto)}</b>
          </span>
        </div>
        <div className="fin-stat">
          <small>Recebido no período</small>
          <b className="fin-num-pos">{brl(resumo.recebido_periodo.valor)}</b>
          <span className="fin-stat-hint">{plural(resumo.recebido_periodo.qtd, 'baixa', 'baixas')}, com juros e descontos</span>
        </div>
        <div className="fin-stat">
          <small>Pago no período</small>
          <b className="fin-num-neg">{brl(resumo.pago_periodo.valor)}</b>
          <span className="fin-stat-hint">{plural(resumo.pago_periodo.qtd, 'baixa', 'baixas')}, com juros e descontos</span>
        </div>
        <div className="fin-stat">
          <small>A receber hoje</small>
          <b>{brl(resumo.a_receber.valor)}</b>
          <span className="fin-stat-hint">{hintAberto(resumo.a_receber)}</span>
        </div>
        <div className="fin-stat">
          <small>A pagar hoje</small>
          <b className={resumo.a_pagar.vencidos_qtd > 0 ? 'fin-num-neg' : ''}>{brl(resumo.a_pagar.valor)}</b>
          <span className="fin-stat-hint">{hintAberto(resumo.a_pagar)}</span>
        </div>
      </div>

      {vencidosTotal > 0 ? (
        <Card className="border-warning/40">
          <CardHeader>
            <CardTitle as="h2" className="flex items-center gap-2">
              Títulos vencidos
              <Badge variant="destructive">
                {vencidosTotal}
              </Badge>
            </CardTitle>
            <CardDescription>Posição de hoje, de qualquer vencimento — não depende do período escolhido</CardDescription>
          </CardHeader>
          <CardContent className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <BlocoVencidos
              titulo="A receber vencido"
              dados={resumo.a_receber}
              href={hrefVencidos('receber', hoje)}
              verbo="cobrar"
            />
            <BlocoVencidos
              titulo="A pagar vencido"
              dados={resumo.a_pagar}
              href={hrefVencidos('pagar', hoje)}
              verbo="pagar"
            />
          </CardContent>
        </Card>
      ) : (
        <p className="text-sm text-muted-foreground">Nenhum título vencido hoje, a receber ou a pagar.</p>
      )}
    </>
  );
}

function BlocoVencidos({
  titulo,
  dados,
  href,
  verbo,
}: {
  titulo: string;
  dados: Resumo['a_receber'];
  href: string;
  verbo: string;
}) {
  return (
    <div className="space-y-1">
      <div className="text-xs text-muted-foreground">{titulo}</div>
      <div className="text-2xl font-mono tabular-nums">{brl(dados.vencidos_valor)}</div>
      {dados.vencidos_qtd > 0 ? (
        <Link href={href} className="text-sm text-primary underline-offset-2 hover:underline">
          Ver {plural(dados.vencidos_qtd, 'título', 'títulos')} para {verbo}
        </Link>
      ) : (
        <span className="text-sm text-muted-foreground">Nenhum vencido</span>
      )}
    </div>
  );
}

// ──────────────────── helpers UI ────────────────────

/** Cores das barras — tokens do DS (success/destructive); previsto = mesma cor, mais clara. */
const COR = {
  entradaPrevista: 'bg-success/35',
  entradaRealizada: 'bg-success',
  saidaPrevista: 'bg-destructive/35',
  saidaRealizada: 'bg-destructive',
} as const;

function LegendaFluxo() {
  const item = (cor: string, texto: string) => (
    <li className="inline-flex items-center gap-1.5">
      <span aria-hidden="true" className={`inline-block h-2 w-4 rounded-full ${cor}`} />
      {texto}
    </li>
  );
  return (
    <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground" aria-label="Legenda das barras">
      {item(COR.entradaPrevista, 'Entrada prevista')}
      {item(COR.entradaRealizada, 'Entrada realizada')}
      {item(COR.saidaPrevista, 'Saída prevista')}
      {item(COR.saidaRealizada, 'Saída realizada')}
    </ul>
  );
}

/**
 * Barras de comparação da linha. Decorativas para o leitor de tela (aria-hidden): os mesmos
 * valores estão nas colunas da tabela, que são a alternativa textual. A largura é só
 * proporção visual (valor ÷ maior valor do período) — não é número exibido.
 */
function FluxoBars({ semana, max }: { semana: FluxoSemana; max: number }) {
  const cell = (v: number, color: string) => (
    <div className="h-2 bg-muted rounded-full overflow-hidden">
      <div className={`h-full ${color} rounded-full`} style={{ width: `${Math.min(100, (v / max) * 100)}%` }} />
    </div>
  );

  return (
    <div className="space-y-1" aria-hidden="true">
      {cell(semana.projetado_receber, COR.entradaPrevista)}
      {cell(semana.realizado_receber, COR.entradaRealizada)}
      {cell(semana.projetado_pagar, COR.saidaPrevista)}
      {cell(semana.realizado_pagar, COR.saidaRealizada)}
    </div>
  );
}

function PainelSkeleton() {
  return (
    <div aria-busy="true">
      <span className="sr-only">Carregando o relatório…</span>
      <div className="fin-stats mb-6">
        <Skeleton className="fin-stat-hero h-[96px]" />
        {Array.from({ length: 4 }).map((_, i) => (
          <Skeleton key={i} className="h-[76px]" />
        ))}
      </div>
      <Skeleton className="h-64 w-full" />
    </div>
  );
}

FinanceiroRelatorios.layout = (page: ReactNode) => (
  <AppShellV2 title="Financeiro — Resumo do período" breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Resumo do período' }]}>
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default FinanceiroRelatorios;
