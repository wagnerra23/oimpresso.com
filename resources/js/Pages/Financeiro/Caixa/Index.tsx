// @memcofre tela=/financeiro/caixa module=Financeiro
// Wagner 2026-05-21 Fase 6 deprecação legacy Soft (wrapper Inertia).
// Tela read-only sobre cash_registers core UltimatePOS. Lifecycle (abrir/fechar)
// continua na header POS — esta tela é descoberta + histórico no Financeiro.

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { ReactNode, useMemo, useState } from 'react';
import { AlertTriangle, CheckCircle2, Info, Lightbulb, Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';

interface CaixaRow {
  id: number;
  status: 'open' | 'close';
  open_time: string | null;
  close_time: string | null;
  closing_amount: number;
  total_credit: number;
  total_debit: number;
  total_card_slips: number;
  total_cheques: number;
  closing_note: string | null;
  user_id: number;
  user_name: string;
  location_id: number;
  location_name: string;
  // ADR 0183 PR C — ponte fin_titulos status integração
  fin_titulo_id: number | null;
  fin_titulo_status: string | null;
  fin_titulo_valor: number | null;
  integracao_status: 'lancado' | 'pendente' | 'nao_aplicavel';
  /** US-FIN-099 — só vem na empresa que ligou a conferência; valores em reais. */
  conferencia?: {
    formas: { forma: string; esperado: number; contado: number; diferenca: number }[];
    justificativa: string | null;
    conferido_por: string | null;
    pode_aprovar: boolean;
  } | null;
}

interface Stats {
  total_caixas: number;
  caixas_abertos: number;
  soma_fechamentos: number;
}

interface Props {
  caixas: CaixaRow[];
  stats: Stats;
  filters: { status: string | null; limit: number };
  links: { pos_create: string; cash_register_legacy: string };
  conferencia?: boolean;
}

function fmtMoney(v: number): string {
  return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function fmtDateTime(s: string | null): string {
  if (!s) return '—';
  try {
    const d = new Date(s);
    return d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
  } catch {
    return s;
  }
}

// UX 2026-12: status do turno com a variante semântica do DS (success/neutral) — sai o
// emerald cru que o scorecard apontava (gap Pre-Flight-conformance).
function StatusTurno({ status }: { status: 'open' | 'close' }) {
  return status === 'open'
    ? <Badge variant="success">Aberto</Badge>
    : <Badge variant="neutral">Fechado</Badge>;
}

// US-FIN-099 — sobra ou falta do fechamento, por forma, e o "conferi" de outra pessoa. Só mostra: a diferença vem pronta.
const NOME_FORMA: Record<string, string> = { cash: 'dinheiro', card: 'cartão', cheque: 'cheque', bank_transfer: 'transferência', other: 'outros' };

function Conferencia({ turno }: { turno: CaixaRow }) {
  const c = turno.conferencia;
  if (!c) return <span className="text-muted-foreground">—</span>;
  const comDiferenca = c.formas.filter((f) => f.diferenca !== 0);
  return (
    <>
      {comDiferenca.length === 0
        ? <span className="text-success">Bateu</span>
        : comDiferenca.map((f) => (
          <span key={f.forma} className={`block whitespace-nowrap ${f.diferenca < 0 ? 'text-destructive' : 'text-warning-fg'}`}>
            {f.diferenca < 0 ? 'Falta' : 'Sobra'} {fmtMoney(Math.abs(f.diferenca))} em {NOME_FORMA[f.forma] ?? f.forma}
          </span>
        ))}
      {c.justificativa && <span className="block text-muted-foreground">{c.justificativa}</span>}
      {c.conferido_por
        ? <span className="block text-muted-foreground">Conferido por {c.conferido_por}</span>
        : c.pode_aprovar && (
          <Button type="button" size="sm" variant="outline" className="mt-1 h-7 text-xs" onClick={() => router.post(`/financeiro/caixa/${turno.id}/aprovar`, {}, { preserveScroll: true })}>
            Conferi
          </Button>
        )}
    </>
  );
}

function Caixa({ caixas, stats, filters, links, conferencia = false }: Props) {
  const saldoAtual = useMemo(
    () => caixas.reduce((acc, c) => acc + (c.total_credit - c.total_debit), 0),
    [caixas]
  );

  // Turno a lançar no Financeiro (AlertDialog no lugar do confirm() nativo) e o turno cujo
  // lançamento está em andamento — o "carregando" é só daquela linha, não da tabela toda.
  const [aLancar, setALancar] = useState<CaixaRow | null>(null);
  const [lancandoId, setLancandoId] = useState<number | null>(null);
  // Enquanto o filtro recarrega a lista, a tabela fica esmaecida e marcada como ocupada.
  const [filtrando, setFiltrando] = useState(false);

  const lancar = (c: CaixaRow) => {
    setLancandoId(c.id);
    router.post(`/financeiro/caixa/${c.id}/lancar`, {}, {
      preserveScroll: true,
      onSuccess: () => router.reload({ only: ['caixas'] }),
      onError: () => toast.error(`Não foi possível lançar o caixa #${c.id}. Tente de novo; se repetir, confira se o turno está fechado.`),
      onFinish: () => setLancandoId(null),
    });
  };

  const setStatusFilter = (s: 'open' | 'close' | null) => {
    // D-14: partial reload — só re-busca o que muda com filtro
    // (stats/links são por business → closures no controller, pulam no partial).
    router.visit('/financeiro/caixa', {
      data: s ? { status: s } : {},
      preserveScroll: true,
      replace: true,
      only: ['caixas', 'filters'],
      onStart: () => setFiltrando(true),
      onFinish: () => setFiltrando(false),
    });
  };

  return (
    <div className="fin-curadoria p-6 max-w-7xl mx-auto space-y-6">
      {/* Wave 4 (2026-05-25): migrado pra <PageHeader> canon v3.8 (PR #1496) */}
      <PageHeader
        title="Caixa do turno"
        suffix=" · Histórico e fechamentos"
        subtitle={
          <>
            Visão read-only dos turnos de caixa (abertura e fechamento) feitos pela equipe via tela
            POS. Para abrir ou fechar um caixa, use os botões na header da{' '}
            <a href={links.pos_create} className="underline text-success">
              tela de venda
            </a>
            .
          </>
        }
        below={<FinanceiroAbas active="caixa" />}
      >
      </PageHeader>

      {/* Banner explicativo — esta tela é WRAPPER, não substitui POS */}
      <Inline role="note" align="start" gap={2} className="rounded-md border border-info/20 bg-info-soft px-4 py-3 text-sm text-info-fg">
        <Info className="h-4 w-4 mt-0.5 shrink-0" aria-hidden="true" />
        <div>
        <strong>Por que essa tela existe?</strong>
        <span className="ml-1">
          Fluxo de Caixa (mensal) ≠ Caixa do turno (POS). Esta é uma vista do Financeiro pros
          fechamentos de turno feitos no balcão. O ciclo abre/vende/fecha continua na{' '}
          <a href={links.pos_create} className="underline">
            tela POS
          </a>
          . Versão legacy:{' '}
          <a href={links.cash_register_legacy} className="underline">
            {links.cash_register_legacy}
          </a>
          .
        </span>
        </div>
      </Inline>

      {/* KPI cards */}
      <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div className="rounded-md border bg-card p-4">
          <div className="text-xs text-muted-foreground uppercase tracking-wide">Caixas registrados</div>
          <div className="text-2xl font-semibold mt-1">{stats.total_caixas}</div>
        </div>
        <div className="rounded-md border bg-card p-4">
          <div className="text-xs text-muted-foreground uppercase tracking-wide">Caixas abertos agora</div>
          <div className="text-2xl font-semibold mt-1 text-success">
            {stats.caixas_abertos}
          </div>
        </div>
        <div className="rounded-md border bg-card p-4">
          <div className="text-xs text-muted-foreground uppercase tracking-wide">
            Soma de fechamentos
          </div>
          <div className="text-2xl font-semibold mt-1 tabular-nums">{fmtMoney(stats.soma_fechamentos)}</div>
        </div>
        <div className="rounded-md border bg-card p-4">
          <div className="text-xs text-muted-foreground uppercase tracking-wide">
            Saldo nos últimos {caixas.length} mostrados
          </div>
          <div className="text-2xl font-semibold mt-1 tabular-nums">{fmtMoney(saldoAtual)}</div>
        </div>
      </div>

      {/* Filtros — Segmented do DS (setas do teclado trocam a opção, foco visível). */}
      <Inline wrap gap={2}>
        <span className="text-sm text-muted-foreground" id="caixa-filtro-rotulo">Filtrar:</span>
        <Segmented
          aria-labelledby="caixa-filtro-rotulo"
          value={filters.status ?? 'todos'}
          onValueChange={(v) => setStatusFilter(v === 'todos' ? null : (v as 'open' | 'close'))}
          options={[
            { value: 'todos', label: 'Todos' },
            { value: 'open', label: 'Abertos' },
            { value: 'close', label: 'Fechados' },
          ]}
        />
        <span className="ml-auto text-xs text-muted-foreground">
          Mostrando últimos {caixas.length} (limite {filters.limit})
        </span>
      </Inline>

      {/* Tabela */}
      <section
        className={`rounded-md border bg-card overflow-x-auto transition-opacity ${filtrando ? 'opacity-60' : ''}`}
        aria-busy={filtrando}
      >
        {caixas.length === 0 ? (
          <div className="px-5 py-12 text-center text-sm text-muted-foreground space-y-3">
            <p className="m-0">
              {filters.status
                ? `Nenhum caixa ${filters.status === 'open' ? 'aberto' : 'fechado'} nos últimos turnos.`
                : 'Nenhum turno de caixa registrado ainda.'}
            </p>
            <Inline wrap justify="center" gap={2}>
              {filters.status && (
                <Button size="sm" variant="outline" onClick={() => setStatusFilter(null)}>
                  Ver todos os turnos
                </Button>
              )}
              <a href={links.pos_create} className="inline-flex items-center text-sm text-primary underline underline-offset-2">
                Ir para a tela de venda (POS)
              </a>
            </Inline>
          </div>
        ) : (
          <table className="w-full text-sm">
            <caption className="sr-only">
              Turnos de caixa{filters.status ? (filters.status === 'open' ? ' abertos' : ' fechados') : ''}, do mais recente ao mais antigo
            </caption>
            <thead className="bg-muted/50 text-xs text-muted-foreground">
              <tr className="text-left">
                <th scope="col" className="px-4 py-2 font-medium">#</th>
                <th scope="col" className="px-4 py-2 font-medium">Status</th>
                <th scope="col" className="px-4 py-2 font-medium">Operador</th>
                <th scope="col" className="px-4 py-2 font-medium">Loja</th>
                <th scope="col" className="px-4 py-2 font-medium">Abertura</th>
                <th scope="col" className="px-4 py-2 font-medium">Fechamento</th>
                <th scope="col" className="px-4 py-2 font-medium text-right">Entradas</th>
                <th scope="col" className="px-4 py-2 font-medium text-right">Saídas</th>
                <th scope="col" className="px-4 py-2 font-medium text-right">Fechou em</th>
                {conferencia && <th scope="col" className="px-4 py-2 font-medium">Conferência</th>}
                <th scope="col" className="px-4 py-2 font-medium">Financeiro</th>
              </tr>
            </thead>
            <tbody>
              {caixas.map((c) => {
                return (
                  <tr key={c.id} className="border-t hover:bg-muted/50">
                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">#{c.id}</td>
                    <td className="px-4 py-3">
                      <StatusTurno status={c.status} />
                    </td>
                    <td className="px-4 py-3">{c.user_name}</td>
                    <td className="px-4 py-3 text-foreground">{c.location_name}</td>
                    <td className="px-4 py-3 text-foreground">{fmtDateTime(c.open_time)}</td>
                    <td className="px-4 py-3 text-foreground">
                      {c.status === 'open' ? '—' : fmtDateTime(c.close_time)}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap text-success">
                      {fmtMoney(c.total_credit)}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap text-destructive">
                      {fmtMoney(c.total_debit)}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap font-medium">
                      {c.status === 'open' ? '—' : fmtMoney(c.closing_amount)}
                    </td>
                    {conferencia && <td className="px-4 py-3 text-xs"><Conferencia turno={c} /></td>}
                    {/* ADR 0183 PR C — status integração ponte fin_titulos */}
                    <td className="px-4 py-3">
                      {c.integracao_status === 'lancado' && c.fin_titulo_id && (
                        <a
                          href={`/financeiro/unificado?titulo=${c.fin_titulo_id}`}
                          className="inline-flex items-center gap-1 text-success hover:underline text-xs"
                          title={`Título #${c.fin_titulo_id} · ${c.fin_titulo_status ?? '—'} · ${c.fin_titulo_valor ? fmtMoney(c.fin_titulo_valor) : '—'}`}
                          aria-label={`Lançado no Financeiro: abrir título #${c.fin_titulo_id}`}
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" /> Título #{c.fin_titulo_id}
                        </a>
                      )}
                      {c.integracao_status === 'pendente' && (
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => setALancar(c)}
                          disabled={lancandoId === c.id}
                          aria-busy={lancandoId === c.id}
                          className="h-7 gap-1 border-warning/40 text-warning-fg hover:bg-warning-soft text-xs"
                          title="Caixa fechado ainda sem título no Financeiro — clique para lançar"
                        >
                          {lancandoId === c.id
                            ? <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                            : <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />}
                          {lancandoId === c.id ? 'Lançando…' : 'Lançar agora'}
                        </Button>
                      )}
                      {c.integracao_status === 'nao_aplicavel' && (
                        <span className="text-muted-foreground text-xs">—</span>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
      </section>

      <div className="text-xs text-muted-foreground">
        <Lightbulb className="h-3.5 w-3.5 mr-1 inline align-text-bottom" /> Para fechar um caixa aberto, clique no botão "Fechar caixa registradora" na header da{' '}
        <a href={links.pos_create} className="underline">
          tela POS
        </a>
        .
      </div>

      <AlertDialog open={aLancar !== null} onOpenChange={(o) => { if (!o) setALancar(null); }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Lançar o caixa #{aLancar?.id} no Financeiro?</AlertDialogTitle>
            <AlertDialogDescription>
              Cria o título deste turno fechado ({aLancar?.user_name} · {aLancar?.location_name}) com os valores
              já registrados no fechamento. Pode clicar de novo sem medo: se o título já existir, nada é duplicado.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => { if (aLancar) lancar(aLancar); setALancar(null); }}>
              Lançar no Financeiro
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

Caixa.layout = (page: ReactNode) => (
  <AppShellV2
    title="Financeiro — Caixa do turno"
    breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Caixa do turno' }]}
  >
    {page}
  </AppShellV2>
);

export default Caixa;
