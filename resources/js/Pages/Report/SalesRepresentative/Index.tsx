// Relatório de comissão por vendedor (resumo e as quatro listas) · charter/casos ao lado.
// Não calcula valor: mostra o JSON de /reports/sales-representative-total-{sell,expense,commission},
// com os parâmetros do report.js (vendedor, location_id, start_date, end_date).
import AppShellV2 from '@/Layouts/AppShellV2';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
// Mesmo rótulo de filtro e mesma barra de período (Dia/Semana/Mês + De/Até) da família Relatórios.
import { AvisoSoAsProprias } from '../../Relatorios/_shared/AvisoSoAsProprias';
import { CampoFiltro } from '../../Relatorios/_shared/CampoFiltro';
import { PeriodoRelatorio } from '../../Relatorios/_shared/PeriodoRelatorio';
import { RelatoriosAcoes } from '../../Relatorios/_shared/RelatoriosAcoes';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { ListasDoVendedor } from './_components/ListasDoVendedor';
import { RegrasDaComissao, type Regras } from './_components/RegrasDaComissao';

type Opcao = { id: number; nome: string };
type Props = {
  vendedores: Opcao[];
  locais: Opcao[];
  periodo: { inicio: string; fim: string };
  base_comissao: 'invoice_value' | 'payment_received';
  moeda: { simbolo: string; casas: number };
  /** Ausente = servidor antigo: o bloco de regras não aparece. */
  regras?: Regras;
  so_as_proprias?: boolean;
  pode_mudar_regras?: boolean;
};
type Venda = { total_sell_exc_tax: number; total_sell_return_exc_tax: number; total_sell: number };
type Comissao = {
  total_commission: number;
  commission_percentage: number;
  total_sales_with_commission?: number;
  total_payment_with_commission?: number;
};

const TODOS = 'todos';

async function buscar<T>(url: string, params: Record<string, string>): Promise<T> {
  const r = await fetch(`${url}?${new URLSearchParams(params)}`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });
  if (!r.ok) throw new Error(`HTTP ${r.status}`);
  return r.json() as Promise<T>;
}

/** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
function Filtro({ rotulo, todos, opcoes, valor, mudar }: { rotulo: string; todos: string; opcoes: Opcao[]; valor: string; mudar: (v: string) => void }) {
  return (
    // Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle.
    <CampoFiltro rotulo={rotulo} largura="w-60">
      <Select value={valor || TODOS} onValueChange={v => mudar(v === TODOS ? '' : v)}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );
}

function SalesRepresentativeIndex({ vendedores, locais, periodo, base_comissao, moeda, regras, pode_mudar_regras, so_as_proprias }: Props) {
  const [vendedor, setVendedor] = useState('');
  const [local, setLocal] = useState('');
  const [inicio, setInicio] = useState(periodo.inicio);
  const [fim, setFim] = useState(periodo.fim);
  const [venda, setVenda] = useState<Venda | null>(null);
  const [despesa, setDespesa] = useState<number | null>(null);
  const [comissao, setComissao] = useState<Comissao | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [tentativa, setTentativa] = useState(0);

  const dinheiro = (v: number | null | undefined) =>
    v == null ? '…' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  useEffect(() => {
    let vivo = true;
    const base = { location_id: local, start_date: inicio, end_date: fim };
    setVenda(null); setDespesa(null); setComissao(null); setErro(null);
    const falhou = () => vivo && setErro('Não foi possível carregar o resumo.');
    buscar<Venda>('/reports/sales-representative-total-sell', { ...base, created_by: vendedor })
      .then(d => vivo && setVenda(d)).catch(falhou);
    buscar<{ total_expense: number }>('/reports/sales-representative-total-expense', { ...base, expense_for: vendedor })
      .then(d => vivo && setDespesa(Number(d.total_expense ?? 0))).catch(falhou);
    if (vendedor) {
      buscar<Comissao>('/reports/sales-representative-total-commission', { ...base, commission_agent: vendedor })
        .then(d => vivo && setComissao(d)).catch(falhou);
    }
    return () => { vivo = false; };
  }, [vendedor, local, inicio, fim, tentativa, regras]);

  const carregando = !erro && (venda === null || despesa === null || (vendedor !== '' && comissao === null));

  /** Cartão de total: skeleton enquanto o endpoint responde (antes, reticências). Só formata o que veio. */
  const cartao = (rotulo: string, valor: number | null | undefined, testid: string, detalhe: ReactNode, destaque = false) => (
    <Stack gap={1} className={`rounded-lg border px-4 py-3 ${destaque ? 'bg-muted' : 'bg-card'}`}>
      <span className="text-xs uppercase tracking-wider text-muted-foreground">{rotulo}</span>
      {valor == null && !erro
        ? <Skeleton className="h-7 w-32" aria-hidden="true" />
        : <strong className="font-mono text-xl font-semibold tabular-nums" data-testid={testid}>{dinheiro(valor)}</strong>}
      {detalhe ? <span className="text-xs text-muted-foreground">{detalhe}</span> : null}
    </Stack>
  );

  const baseValor = comissao?.total_payment_with_commission ?? comissao?.total_sales_with_commission;
  const baseRotulo = base_comissao === 'payment_received' ? 'dos pagamentos recebidos' : 'das vendas faturadas';

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Comissão por vendedor" subtitle="Vendas, devoluções, comissão e despesas do período" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <AvisoSoAsProprias ligado={so_as_proprias} />
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <Filtro rotulo="Vendedor" todos={so_as_proprias ? 'Eu e minha equipe' : 'Todos os usuários'} opcoes={vendedores} valor={vendedor} mudar={setVendedor} />
          <Filtro rotulo="Local" todos="Todos os locais" opcoes={locais} valor={local} mudar={setLocal} />
          <PeriodoRelatorio inicio={inicio} fim={fim} onChange={(i, f) => { setInicio(i); setFim(f); }} aceitaVazio />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/sales-representative-report" />
        </Inline>

        {erro && (
          <Alert variant="destructive" data-contract="erro-consulta">
            <AlertTitle>{erro}</AlertTitle>
            <AlertDescription>
              <p>Confira a conexão e tente de novo; os filtros escolhidos continuam valendo.</p>
              <Button type="button" size="sm" variant="outline" className="mt-2" onClick={() => setTentativa(t => t + 1)}>Tentar de novo</Button>
            </AlertDescription>
          </Alert>
        )}
        <p role="status" aria-live="polite" className="sr-only">{carregando ? 'Atualizando o resumo…' : ''}</p>

        {/* Um cartão por número (antes, frases num bloco só): rótulo pequeno em cima, valor em destaque. */}
        <Grid data-contract="resumo" fit="md" gap={3}>
          {cartao('Vendas − devoluções', venda?.total_sell, 'sr-total-venda',
            venda ? <>{dinheiro(venda.total_sell_exc_tax)} vendidos − {dinheiro(venda.total_sell_return_exc_tax)} devolvidos</> : null)}
          {vendedor ? (
            cartao('Comissão', comissao?.total_commission, 'sr-total-comissao',
              comissao && Number(comissao.commission_percentage) !== 0 && baseValor != null
                ? <>{formatDecimalPtBR(Number(comissao.commission_percentage), 2)}% {baseRotulo}: {dinheiro(baseValor)}</>
                : null, true)
          ) : (
            <Stack gap={1} className="rounded-lg border border-dashed bg-card px-4 py-3">
              <span className="text-xs uppercase tracking-wider text-muted-foreground">Comissão</span>
              <span className="text-sm text-muted-foreground">Escolha um vendedor no filtro acima para ver a comissão.</span>
            </Stack>
          )}
          {cartao('Despesas', despesa, 'sr-total-despesa', null)}
        </Grid>

        <ListasDoVendedor vendedor={vendedor} local={local} inicio={inicio} fim={fim} comPagamentos={base_comissao === 'payment_received'} dinheiro={dinheiro} />

        {regras && (
          <RegrasDaComissao
            regras={regras}
            podeMudar={!!pode_mudar_regras}
            comissaoAtual={comissao ? Number(comissao.total_commission) : null}
            dinheiro={dinheiro}
            simular={vendedor
              ? (r) => buscar<Comissao>('/reports/sales-representative-total-commission', {
                  location_id: local, start_date: inicio, end_date: fim, commission_agent: vendedor, simular: r,
                }).then(d => Number(d.total_commission))
              : null}
          />
        )}
      </Stack>
    </>
  );
}

SalesRepresentativeIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default SalesRepresentativeIndex;
