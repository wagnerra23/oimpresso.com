// @memcofre tela=/financeiro/extrato/{contaId} module=Financeiro

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { FormEvent, useMemo, useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { ArrowDown, ArrowDownCircle, ArrowUp, ArrowUpCircle, ArrowUpDown, RefreshCw, ArrowLeft, Search, Loader2 } from 'lucide-react';
import { Skeleton } from '@/Components/ui/skeleton';
import { periodoPreset, ordenarLancamentos, type PeriodoPreset, type Ordem } from './_lib/periodo';
import { PageHeader } from '@/Components/PageHeader';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { piiMask } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

interface Lancamento {
  id: number;
  data: string;
  valor: number;
  tipo: 'C' | 'D';
  descricao: string;
  contraparte_documento: string | null;
  contraparte_nome: string | null;
}

interface Props {
  conta: {
    id: number;
    nome: string;
    banco_nome: string;
    numero_conta: string | null;
    saldo_cached: number | null;
    saldo_atualizado_em: string | null;
  };
  // lancamentos/totais chegam via Inertia::defer — undefined no 1º render (guard obrigatório, lição #2515)
  lancamentos?: Lancamento[];
  filtros: { from: string; to: string };
  totais?: { creditos: number; debitos: number; count: number };
}

const fmtBrl = (v: number | null) =>
  v === null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const fmtDate = (iso: string) => {
  const [y, m, d] = iso.split('-');
  return `${d}/${m}/${y}`;
};

const PRESETS: { chave: PeriodoPreset; label: string }[] = [
  { chave: 'hoje', label: 'Hoje' },
  { chave: '7d', label: '7 dias' },
  { chave: '30d', label: '30 dias' },
  { chave: 'mes', label: 'Este mês' },
  { chave: 'mes_passado', label: 'Mês passado' },
];

function Index({ conta, lancamentos, filtros, totais }: Props) {
  const [from, setFrom] = useState(filtros.from);
  const [to, setTo] = useState(filtros.to);
  const [aplicando, setAplicando] = useState(false);
  const [busca, setBusca] = useState('');
  const [ordem, setOrdem] = useState<Ordem>({ coluna: 'data', dir: 'desc' }) // mesmo default do servidor: mais recente primeiro;

  // `lancamentos` chega por Inertia::defer: undefined = ainda carregando (mostra esqueleto,
  // nunca "Nenhum lançamento", que mentiria durante a carga).
  const carregando = lancamentos === undefined;
  const lista = useMemo(() => lancamentos ?? [], [lancamentos]);
  const periodoInvalido = !!from && !!to && from > to;

  const filtrados = useMemo(() => {
    const q = busca.trim().toLocaleLowerCase('pt-BR');
    if (!q) return lista;
    return lista.filter((l) =>
      `${l.descricao} ${l.contraparte_nome ?? ''}`.toLocaleLowerCase('pt-BR').includes(q));
  }, [lista, busca]);
  // UC-EXT-10: ordenar por Data ou Valor só reordena o que já veio — nenhum total muda.
  const visiveis = useMemo(() => ordenarLancamentos(filtrados, ordem), [filtrados, ordem]);
  const alternar = (coluna: Ordem['coluna']) =>
    setOrdem((o) => (o.coluna === coluna ? { coluna, dir: o.dir === 'asc' ? 'desc' : 'asc' } : { coluna, dir: coluna === 'valor' ? 'desc' : 'asc' }));
  const ariaSort = (coluna: Ordem['coluna']) =>
    ordem.coluna === coluna ? (ordem.dir === 'asc' ? 'ascending' : 'descending') : 'none';
  const IconeOrdem = ({ coluna }: { coluna: Ordem['coluna'] }) => {
    const I = ordem.coluna !== coluna ? ArrowUpDown : ordem.dir === 'asc' ? ArrowUp : ArrowDown;
    return <I className="h-3.5 w-3.5" aria-hidden="true" />;
  };

  const aplicar = (periodo: { from: string; to: string }) => {
    if (!periodo.from || !periodo.to || periodo.from > periodo.to) return;
    // D-14: partial reload — só re-busca o que muda com filtro de período
    // (conta é por business → closure no controller, pula no partial).
    router.get(
      route('financeiro.extrato.index', conta.id),
      periodo,
      {
        preserveScroll: true,
        preserveState: true,
        only: ['lancamentos', 'totais', 'filtros'],
        onStart: () => setAplicando(true),
        onFinish: () => setAplicando(false),
      }
    );
  };

  const aplicarFiltro = (e?: FormEvent) => {
    e?.preventDefault();
    aplicar({ from, to });
  };

  const usarPreset = (chave: PeriodoPreset) => {
    const p = periodoPreset(chave);
    setFrom(p.from);
    setTo(p.to);
    aplicar(p);
  };

  const noMenuPorRamo = useAbasNoShell(); // o título fala da aba, e o banco vai para a linha de baixo
  const presetAtivo = PRESETS.find((p) => {
    const v = periodoPreset(p.chave);
    return v.from === filtros.from && v.to === filtros.to;
  })?.chave;

  return (
    // Wave 4 (2026-05-31) — header canon via <PageHeader> + FinanceiroSubNav (substitui os-page-h inline)
    <div className="fin-curadoria vendas-aplus p-6 space-y-6">
      <PageHeader
        title={`Extrato · ${conta.banco_nome}`}
        subtitle={`${noMenuPorRamo ? `${conta.banco_nome} · ` : ''}${conta.nome}${conta.numero_conta ? ` · Conta ${conta.numero_conta}` : ''}`}
        actions={
          <Button variant="outline" size="sm" onClick={() => router.visit(route('financeiro.contas-bancarias.index'))}>
            <ArrowLeft className="h-4 w-4 mr-1.5" /> Voltar para contas
          </Button>
        }
        below={<FinanceiroAbas active="extrato" />}
      />

      <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium">Saldo atual</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-2xl font-bold tabular-nums">{fmtBrl(conta.saldo_cached)}</div>
            <p className="text-xs text-muted-foreground">
              {conta.saldo_atualizado_em
                ? `Sincronizado em ${new Date(conta.saldo_atualizado_em).toLocaleString('pt-BR')}`
                : 'Sem sync'}
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium flex items-center gap-2">
              <ArrowDownCircle className="h-4 w-4 text-success" aria-hidden="true" /> Créditos
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-2xl font-bold tabular-nums text-success">{fmtBrl(totais?.creditos ?? null)}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium flex items-center gap-2">
              <ArrowUpCircle className="h-4 w-4 text-destructive" aria-hidden="true" /> Débitos
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-2xl font-bold tabular-nums text-destructive">{fmtBrl(totais?.debitos ?? null)}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium">Lançamentos</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-2xl font-bold">{totais?.count ?? '—'}</div>
            <p className="text-xs text-muted-foreground">no período</p>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardContent className="pt-6 space-y-3">
          <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Atalhos de período">
            <span className="text-xs text-muted-foreground mr-1">Período:</span>
            {PRESETS.map((p) => (
              <Button
                key={p.chave}
                type="button"
                size="sm"
                variant={presetAtivo === p.chave ? 'default' : 'outline'}
                aria-pressed={presetAtivo === p.chave}
                className="h-7 text-xs"
                disabled={aplicando}
                onClick={() => usarPreset(p.chave)}
              >
                {p.label}
              </Button>
            ))}
          </div>
          <form onSubmit={aplicarFiltro} className="flex flex-wrap items-end gap-3" noValidate>
            <div className="space-y-1">
              <label htmlFor="extrato-de" className="text-xs text-muted-foreground">De</label>
              <Input id="extrato-de" type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="w-40"
                aria-invalid={periodoInvalido || undefined} aria-describedby={periodoInvalido ? 'extrato-periodo-erro' : undefined} />
            </div>
            <div className="space-y-1">
              <label htmlFor="extrato-ate" className="text-xs text-muted-foreground">Até</label>
              <Input id="extrato-ate" type="date" value={to} onChange={(e) => setTo(e.target.value)} className="w-40"
                aria-invalid={periodoInvalido || undefined} aria-describedby={periodoInvalido ? 'extrato-periodo-erro' : undefined} />
            </div>
            <Button type="submit" size="sm" disabled={aplicando || periodoInvalido || !from || !to}>
              {aplicando
                ? <Loader2 className="h-4 w-4 mr-2 animate-spin" aria-hidden="true" />
                : <RefreshCw className="h-4 w-4 mr-2" aria-hidden="true" />}
              {aplicando ? 'Aplicando…' : 'Aplicar filtro'}
            </Button>
            <div className="space-y-1 ml-auto">
              <label htmlFor="extrato-busca" className="text-xs text-muted-foreground">Buscar na lista</label>
              <div className="relative">
                <Search className="h-4 w-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" aria-hidden="true" />
                <Input id="extrato-busca" type="search" value={busca} onChange={(e) => setBusca(e.target.value)}
                  placeholder="Descrição ou contraparte" className="w-64 pl-8" />
              </div>
            </div>
          </form>
          {periodoInvalido && (
            <p id="extrato-periodo-erro" role="alert" className="text-xs text-destructive m-0">
              A data inicial ("De") está depois da final ("Até"). Ajuste uma das duas para aplicar.
            </p>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardContent className="pt-6">
          {carregando ? (
            <div className="space-y-2 py-2" aria-busy="true" aria-label="Carregando lançamentos">
              {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-8 w-full" />)}
            </div>
          ) : lista.length === 0 ? (
            <div className="text-center py-12 text-muted-foreground space-y-3">
              <p className="m-0">Nenhum lançamento no período {fmtDate(filtros.from)} a {fmtDate(filtros.to)}.</p>
              <p className="text-xs m-0">
                O extrato é sincronizado todo dia às 07:00 (horário de Brasília). Se a conta foi conectada agora, aguarde o próximo ciclo.
              </p>
              {presetAtivo !== '30d' && (
                <Button type="button" size="sm" variant="outline" onClick={() => usarPreset('30d')} disabled={aplicando}>
                  Ver os últimos 30 dias
                </Button>
              )}
            </div>
          ) : visiveis.length === 0 ? (
            <div className="text-center py-12 text-muted-foreground space-y-3">
              <p className="m-0">Nenhum lançamento com "{busca}" neste período.</p>
              <Button type="button" size="sm" variant="outline" onClick={() => setBusca('')}>Limpar busca</Button>
            </div>
          ) : (
            <div className="overflow-x-auto">
            {busca.trim() && (
              <p className="text-xs text-muted-foreground mb-2" aria-live="polite">
                Mostrando {visiveis.length} de {lista.length} lançamentos do período (os totais acima são do período inteiro).
              </p>
            )}
            <table className="w-full text-sm">
              <caption className="sr-only">Lançamentos de {fmtDate(filtros.from)} a {fmtDate(filtros.to)}</caption>
              <thead className="text-left text-xs text-muted-foreground border-b">
                <tr>
                  <th scope="col" className="py-2 pr-4 font-medium" aria-sort={ariaSort('data')}>
                    <button type="button" onClick={() => alternar('data')} className="inline-flex items-center gap-1 hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm">
                      Data <IconeOrdem coluna="data" />
                    </button>
                  </th>
                  <th scope="col" className="py-2 pr-4 font-medium">Descrição</th>
                  <th scope="col" className="py-2 pr-4 font-medium">Contraparte</th>
                  <th scope="col" className="py-2 pr-4 font-medium text-right" aria-sort={ariaSort('valor')}>
                    <button type="button" onClick={() => alternar('valor')} className="inline-flex items-center gap-1 hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm">
                      Valor <IconeOrdem coluna="valor" />
                    </button>
                  </th>
                </tr>
              </thead>
              <tbody>
                {visiveis.map((l) => (
                  <tr key={l.id} className="border-b hover:bg-muted/30">
                    <td className="py-2 pr-4 whitespace-nowrap">{fmtDate(l.data)}</td>
                    <td className="py-2 pr-4">{l.descricao}</td>
                    <td className="py-2 pr-4 text-muted-foreground">
                      {l.contraparte_nome ?? '—'}
                      {l.contraparte_documento ? (
                        <span className="font-mono"> · {piiMask(l.contraparte_documento)}</span>
                      ) : ''}
                    </td>
                    <td
                      className={`py-2 pr-4 text-right font-mono tabular-nums whitespace-nowrap ${
                        l.tipo === 'C' ? 'text-success' : 'text-destructive'
                      }`}
                    >
                      <span className="sr-only">{l.tipo === 'C' ? 'Crédito ' : 'Débito '}</span>
                      <span aria-hidden="true">{l.tipo === 'C' ? '+' : '-'} </span>{fmtBrl(l.valor)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

Index.layout = (page: React.ReactNode) => (
  <AppShellV2>
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default Index;
