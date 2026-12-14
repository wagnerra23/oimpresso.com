// Relatório Compras e vendas (purchase_sell) · charter/casos ao lado.
// Não calcula valor: mostra o JSON de GET /reports/purchase-sell (ajax), com os parâmetros do
// report.js (start_date, end_date, location_id). Desenho: relatorios-page.jsx `Resumo`.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Grid, Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';

type Opcao = { id: number; nome: string };
type Props = {
  locais: Opcao[];
  periodo: { inicio: string; fim: string };
  moeda: { simbolo: string; casas: number };
};
type Num = number | string | null;
type Totais = {
  purchase: { total_purchase_exc_tax: Num; total_purchase_inc_tax: Num; purchase_due: Num };
  sell: { total_sell_exc_tax: Num; total_sell_inc_tax: Num; invoice_due: Num };
  total_purchase_return: Num;
  total_sell_return: Num;
  difference: { total: Num; due: Num };
};

const TODOS = 'todos';

/** Filtro guardado na URL (local, de, até): recarregar ou mandar o link mantém o recorte. */
function daUrl(chave: string): string | null {
  if (typeof window === 'undefined') return null;
  return new URLSearchParams(window.location.search).get(chave);
}

function CompraVendaIndex({ locais, periodo, moeda }: Props) {
  const [local, setLocal] = useState(() => daUrl('location_id') ?? '');
  const [inicio, setInicio] = useState(() => daUrl('start_date') ?? periodo.inicio);
  const [fim, setFim] = useState(() => daUrl('end_date') ?? periodo.fim);
  const [tentativa, setTentativa] = useState(0);
  const [dados, setDados] = useState<Totais | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  // null do SUM (período sem movimento) vira 0, como o __currency_trans_from_en da Blade.
  const dinheiro = (v: Num | undefined) =>
    dados === null ? '…' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v ?? 0), moeda.casas)}`;

  useEffect(() => {
    if (typeof window === 'undefined') return;
    const url = new URL(window.location.href);
    url.searchParams.set('tela', 'nova');
    url.searchParams.set('location_id', local);
    url.searchParams.set('start_date', inicio);
    url.searchParams.set('end_date', fim);
    window.history.replaceState(window.history.state, '', url);
  }, [local, inicio, fim]);

  useEffect(() => {
    let vivo = true;
    setDados(null);
    setErro(null);
    const q = new URLSearchParams({ start_date: inicio, end_date: fim, location_id: local });
    fetch(`/reports/purchase-sell?${q}`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then(r => {
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
        return r.json() as Promise<Totais>;
      })
      .then(d => { if (vivo) setDados(d); })
      .catch(() => { if (vivo) setErro('Não foi possível carregar os totais.'); });
    return () => { vivo = false; };
  }, [local, inicio, fim, tentativa]);

  const painel = (titulo: string, linhas: [string, Num | undefined, string][]) => (
    <section className="overflow-hidden rounded-lg border bg-card" aria-label={titulo}>
      <h2 className="border-b bg-muted px-4 py-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">{titulo}</h2>
      <dl>
        {linhas.map(([rotulo, valor, id]) => (
          <Inline key={id} align="baseline" justify="between" gap={3} className="border-b px-4 py-2 last:border-b-0">
            <dt className="text-sm text-muted-foreground">{rotulo}</dt>
            <dd className="font-mono tabular-nums" data-testid={id}>{dados === null && !erro ? <Skeleton className="h-4 w-24" aria-hidden="true" /> : dinheiro(valor)}</dd>
          </Inline>
        ))}
      </dl>
    </section>
  );

  // Cor como o __highlight da Blade: positivo verde, negativo vermelho.
  const fecho = (rotulo: string, valor: Num | undefined, id: string) => {
    const n = Number(valor ?? 0);
    const tom = dados === null || n === 0 ? 'text-foreground' : n > 0 ? 'text-success' : 'text-destructive';
    return (
      <Stack gap={1} className="rounded-lg border bg-muted px-4 py-3">
        <span className="text-xs uppercase tracking-wider text-muted-foreground">{rotulo}</span>
        {dados === null && !erro
          ? <Skeleton className="h-8 w-36" aria-hidden="true" />
          : <span className={`font-mono text-2xl font-semibold tabular-nums ${tom}`} data-testid={id}>{dinheiro(valor)}</span>}
      </Stack>
    );
  };

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Compras e vendas" subtitle="Compras e vendas do período, com devoluções e o que ficou a pagar e a receber" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <Inline data-contract="filtros" wrap gap={2}>
          {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
          <CampoFiltro rotulo="Local" largura="w-60">
            <Select value={local || TODOS} onValueChange={v => setLocal(v === TODOS ? '' : v)}>
              <SelectTrigger aria-label="Local"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Todos os locais</SafeSelectItem>
                {locais.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </CampoFiltro>
          <PeriodoRelatorio inicio={inicio} fim={fim} onChange={(i, f) => { setInicio(i); setFim(f); }} aceitaVazio />
        </Inline>

        <div aria-live="polite" className="sr-only">{dados === null && !erro ? 'Carregando totais' : ''}</div>
        {erro && (
          <Alert variant="destructive" data-contract="erro-consulta">
            <AlertTitle>{erro}</AlertTitle>
            <AlertDescription>
              <p>Confira a conexão e tente de novo; o filtro escolhido continua valendo.</p>
              <Button type="button" size="sm" variant="outline" className="mt-2" onClick={() => setTentativa(t => t + 1)}>Tentar de novo</Button>
            </AlertDescription>
          </Alert>
        )}

        <Grid data-contract="resumo" fit="md" gap={3}>
          {painel('Compras', [
            ['Total de compras', dados?.purchase.total_purchase_exc_tax, 'cv-compra-total'],
            ['Compras com imposto', dados?.purchase.total_purchase_inc_tax, 'cv-compra-imposto'],
            ['Devoluções de compra com imposto', dados?.total_purchase_return, 'cv-compra-devolucao'],
            ['A pagar (compras)', dados?.purchase.purchase_due, 'cv-compra-apagar'],
          ])}
          {painel('Vendas', [
            ['Total de vendas', dados?.sell.total_sell_exc_tax, 'cv-venda-total'],
            ['Vendas com imposto', dados?.sell.total_sell_inc_tax, 'cv-venda-imposto'],
            ['Devoluções de venda com imposto', dados?.total_sell_return, 'cv-venda-devolucao'],
            ['A receber (vendas)', dados?.sell.invoice_due, 'cv-venda-areceber'],
          ])}
        </Grid>

        <Grid data-contract="fecho" fit="md" gap={3}>
          {fecho('Diferença (vendas − devoluções) − (compras − devoluções)', dados?.difference.total, 'cv-diferenca')}
          {fecho('Diferença a receber − a pagar', dados?.difference.due, 'cv-diferenca-devida')}
        </Grid>
      </Stack>
    </>
  );
}

CompraVendaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default CompraVendaIndex;
