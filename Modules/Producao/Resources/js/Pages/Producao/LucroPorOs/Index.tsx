// Relatório Lucro por OS (grupo Gráfica · US-REL-003) · charter/casos ao lado.
// Não calcula valor: linhas, total da página e total do período vêm do RelatorioLucroPorOsController (serviço
// LucroPorOs, que reusa o PrevistoRealizadoDaOrdem e o CustoRealService), 25 por página no servidor.
// Garantia e Abatido (G-6, devolução onda 5): custo das OS de retrabalho em garantia e abatimento da devolução
// na linha da venda; o lucro e a margem já chegam descontados deles.
// Onda E (2026-12-14): a OS aparece com o número do Quadro e da Ficha ("OP 57", UC-LOS-06) e o total do período que não
// carrega vira aviso com "Tentar de novo" em vez de skeleton eterno (UC-LOS-07).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Skeleton } from '@/Components/ui/skeleton';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '@/Pages/Relatorios/_shared/Paginacao';

type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; contact_id: string; stage_id: string; start_date: string; end_date: string };
type CampoSelect = 'location_id' | 'contact_id' | 'stage_id';
type Valor = 'receita' | 'material' | 'maquina' | 'pessoa' | 'instalacao' | 'custo' | 'garantia' | 'abatido' | 'lucro';
type Linha = Record<Valor, string> & {
  id: number; venda: string | null; cliente: string; vendido_em: string; pronta_em: string | null;
  etapa: string; status: string; margem_pct: string | null; margem_sem_garantia_pct: string | null; confere: boolean;
};
type TotalPeriodo = {
  os: number; receita: string; custo: string; garantia: string; abatido: string; lucro: string; margem_pct: string | null;
};
type Props = {
  linhas: Linha[];
  total_pagina: Record<Valor, string>;
  /** Deferido: soma todas as OS do filtro. */
  total_periodo?: TotalPeriodo;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  clientes: Opcao[];
  locais: Opcao[];
  etapas: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';
const VALORES: { k: Valor; rotulo: string }[] = [
  { k: 'receita', rotulo: 'Receita' },
  { k: 'material', rotulo: 'Material' },
  { k: 'maquina', rotulo: 'Hora de máquina' },
  { k: 'pessoa', rotulo: 'Hora de pessoa' },
  { k: 'instalacao', rotulo: 'Instalação' },
  { k: 'custo', rotulo: 'Custo' },
  { k: 'garantia', rotulo: 'Garantia' },
  { k: 'abatido', rotulo: 'Abatido' },
  { k: 'lucro', rotulo: 'Lucro' },
];
const TH = 'px-[10px] py-[7px] font-semibold';
const TD = 'px-[10px] py-[5px]';
const NUM = `${TD} text-right font-mono text-xs tabular-nums whitespace-nowrap`;

/** "2026-10-07 14:32:00" → "07/10/2026" (só formata o texto que o servidor mandou). */
function data(v: string | null) {
  const m = v ? /^(\d{4})-(\d{2})-(\d{2})/.exec(v) : null;
  return m ? `${m[3]}/${m[2]}/${m[1]}` : '—';
}

function LucroPorOsIndex({ linhas, total_pagina, total_periodo, paginacao, filtros, clientes, locais, etapas, moeda }: Props) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido('total_periodo', total_periodo === undefined); // UC-LOS-07
  const dinheiro = (v: string) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const pct = (v: string | null) => (v === null ? '—' : `${formatDecimalPtBR(Number(v), 2)}%`);

  // Trocar de página não muda o total do período: só filtro novo recalcula os cartões.
  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/producao/relatorios/lucro-por-os', { ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['linhas', 'total_pagina', 'paginacao', 'filtros', ...(mudanca.page === undefined ? ['total_periodo'] : [])],
    });

  /** '' = todos; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: CampoSelect) => (
    <div className="w-60">
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </div>
  );

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Lucro por OS" subtitle="Receita menos material, hora de máquina, hora de pessoa, instalação, garantia e abatimento, OS por OS" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={2}>
          {filtro('Local', 'Todos os locais', locais, 'location_id')}
          {filtro('Cliente', 'Todos os clientes', clientes, 'contact_id')}
          {filtro('Etapa', 'Todas as etapas', etapas, 'stage_id')}
          <div className="w-40"><Input type="date" aria-label="Início" value={filtros.start_date} onChange={e => navegar({ start_date: e.target.value })} /></div>
          <div className="w-40"><Input type="date" aria-label="Fim" value={filtros.end_date} onChange={e => navegar({ end_date: e.target.value })} /></div>
        </Inline>

        <Deferred data="total_periodo" fallback={falhou ? (
          <Alert variant="destructive" data-contract="total-periodo-erro">
            <AlertDescription><Inline gap={3} wrap>Não foi possível somar o período. A tabela abaixo segue valendo.
              <Button size="sm" variant="outline" onClick={tentarDeNovo}>Tentar de novo</Button></Inline></AlertDescription>
          </Alert>
        ) : <Skeleton className="h-24 w-full" />}>
          {total_periodo ? (
            <KpiGrid cols={5} data-contract="total-periodo">
              <KpiCard label="Receita das OS" value={dinheiro(total_periodo.receita)} tone="info"
                description={`${total_periodo.os} OS no período`} />
              <KpiCard label="Custo total" value={dinheiro(total_periodo.custo)} tone="warning" />
              <KpiCard label="Garantia" value={dinheiro(total_periodo.garantia)} tone="danger"
                description={`Abatido na devolução: ${dinheiro(total_periodo.abatido)}`} />
              <KpiCard label="Lucro" value={dinheiro(total_periodo.lucro)} tone="success" />
              <KpiCard label="Margem média" value={pct(total_periodo.margem_pct)} tone="info" />
            </KpiGrid>
          ) : <span />}
        </Deferred>

        <div data-contract="tabela" className="overflow-x-auto rounded-lg border bg-card">
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Lucro por OS, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${TH} text-left`}>OS</th>
                <th scope="col" className={`${TH} text-left`}>Venda</th>
                <th scope="col" className={`${TH} text-left`}>Cliente</th>
                <th scope="col" className={`${TH} text-left`}>Etapa</th>
                <th scope="col" className={`${TH} text-left`}>Pronta em</th>
                {VALORES.map(v => <th key={v.k} scope="col" className={`${TH} text-right`}>{v.rotulo}</th>)}
                <th scope="col" className={`${TH} text-right`}>Margem</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <tr><td colSpan={15} className="px-4 py-6 text-center text-muted-foreground">Nenhuma OS no período.</td></tr>
              ) : linhas.map(l => (
                <tr key={l.id} className="border-t" data-testid={`los-linha-${l.id}`}>
                  <td className={`${TD} font-mono text-xs`}><a className="underline-offset-2 hover:underline" href={`/producao/ordens/${l.id}`}>OP {l.id}</a></td>
                  <td className={`${TD} font-mono text-xs`}>{l.venda ?? ''}</td>
                  <td className={TD}>{l.cliente}</td>
                  <td className={TD}>
                    {l.etapa}
                    {l.status === 'em_andamento' && <span className="ml-1 text-[11px] text-muted-foreground">(em andamento)</span>}
                  </td>
                  <td className={`${TD} whitespace-nowrap`}>{data(l.pronta_em)}</td>
                  {VALORES.map(v => <td key={v.k} className={NUM}>{dinheiro(l[v.k])}</td>)}
                  <td className={NUM}
                    title={l.margem_sem_garantia_pct !== l.margem_pct ? `Sem garantia e abatimento: ${pct(l.margem_sem_garantia_pct)}` : undefined}>
                    {pct(l.margem_pct)}
                    {!l.confere && <span className="ml-1 text-[11px] text-destructive" title="As colunas recalculadas hoje não somam o custo congelado na conclusão da OS.">não confere</span>}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={5} className={`${TH} text-left`}>Total desta página</th>
                {VALORES.map(v => <td key={v.k} className={NUM} data-testid={`los-total-${v.k}`}>{dinheiro(total_pagina[v.k])}</td>)}
                <td />
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

LucroPorOsIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default LucroPorOsIndex;
