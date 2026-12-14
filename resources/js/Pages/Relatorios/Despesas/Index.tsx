// Relatório de Despesas (expense_report) · charter/casos ao lado.
// Não calcula valor: linhas e total vêm do ReportController::getExpenseReport, da mesma consulta
// que a Blade recebe. Desenho: relatorios-data.jsx `expense_report` (tabela categoria × total).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { textoDaParticipacao } from '../_shared/participacao';

type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; category: string; start_date: string; end_date: string };
type Props = {
  /** `participacao` = % da categoria no total do período, pronto do servidor (onda F-backend). */
  linhas: { categoria: string | null; total: number; participacao: number | null }[];
  total: number;
  filtros: Filtros;
  locais: Opcao[];
  categorias: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function DespesasIndex({ linhas, total, filtros, locais, categorias, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const filtrar = (mudanca: Partial<Filtros>) =>
    router.get('/reports/expense-report', { tela: 'nova', ...filtros, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'total', 'filtros'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], valor: string, campo: 'location_id' | 'category') => (
    <CampoFiltro rotulo={rotulo} largura="w-60">
      <Select value={valor || TODOS} onValueChange={v => filtrar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Despesas" subtitle="Despesa somada por categoria no período" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={2}>
          {filtro('Local', 'Todos os locais', locais, filtros.location_id, 'location_id')}
          {filtro('Categoria de despesa', 'Todas as categorias', categorias, filtros.category, 'category')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => filtrar({ start_date, end_date })} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-hidden rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Despesas por categoria no período</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Categoria de despesa</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Total da despesa</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Participação</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={3} texto="Nenhuma despesa no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.categoria ?? 'outros'}-${i}`} className="border-t">
                  <td className="px-[10px] py-[5px]">{l.categoria || 'Outros'}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{dinheiro(l.total)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums" data-testid="desp-participacao">{textoDaParticipacao(l.participacao)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" className="px-[10px] py-[7px] text-left">Total</th>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums" data-testid="desp-total">{dinheiro(total)}</td>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{linhas.length > 0 && total > 0 ? '100%' : ''}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </Stack>
    </>
  );
}

DespesasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default DespesasIndex;
