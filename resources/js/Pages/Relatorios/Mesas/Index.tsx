// Relatório por mesa (table_report) · charter/casos ao lado.
// Não calcula valor: o total de cada mesa chega pronto do controller (consultaMesas, a mesma consulta do DataTable
// da Blade), 25 por página no servidor. A Blade não tem rodapé.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';

type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; start_date: string; end_date: string };
type Props = {
  linhas: { mesa: string; total: number }[];
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  locais: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function MesasIndex({ linhas, paginacao, filtros, locais, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/table-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'paginacao', 'filtros'],
    });

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Relatório por mesa" subtitle="Quanto cada mesa vendeu no período" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={2}>
          <CampoFiltro rotulo="Local" largura="w-52">
            <Select value={filtros.location_id || TODOS} onValueChange={v => navegar({ location_id: v === TODOS ? '' : v })}>
              <SelectTrigger aria-label="Local"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Todos os locais</SafeSelectItem>
                {locais.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </CampoFiltro>
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Total vendido por mesa, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Mesa</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Total vendido</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={2} texto="Nenhuma venda em mesa no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.mesa}-${i}`} className="border-t">
                  <td className="px-[10px] py-[5px]">{l.mesa}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(l.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

MesasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default MesasIndex;
