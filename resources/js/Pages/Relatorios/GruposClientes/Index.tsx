// Relatório Grupos de clientes (customer_group) · charter/casos ao lado.
// Não calcula valor: as linhas vêm de ReportController::consultaGrupoDeClientes, a mesma consulta
// do DataTable da Blade. Desenho: relatorios-data.jsx `customer_group` (grupo × total vendido).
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
type Filtros = { customer_group_id: string; location_id: string; start_date: string; end_date: string };
type Props = {
  /** `participacao` = % do grupo no total do período, pronto do servidor (onda F-backend). */
  linhas: { grupo: string | null; total: number; participacao: number | null }[];
  /** Soma das linhas, feita no servidor. */
  total: number;
  filtros: Filtros;
  grupos: Opcao[];
  locais: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function GruposClientesIndex({ linhas, total, filtros, grupos, locais, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const filtrar = (mudanca: Partial<Filtros>) =>
    router.get('/reports/customer-group', { tela: 'nova', ...filtros, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'total', 'filtros'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], valor: string, campo: 'customer_group_id' | 'location_id') => (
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
        <PageHeader title="Grupos de clientes" subtitle="Quanto cada grupo de clientes comprou no período" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={2}>
          {filtro('Grupo de clientes', 'Todos os grupos', grupos, filtros.customer_group_id, 'customer_group_id')}
          {filtro('Local', 'Todos os locais', locais, filtros.location_id, 'location_id')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => filtrar({ start_date, end_date })} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-hidden rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Total vendido por grupo de clientes no período</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Grupo de clientes</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Total vendido</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Participação</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={3} texto="Nenhuma venda no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.grupo ?? 'sem-grupo'}-${i}`} className="border-t">
                  <td className="px-[10px] py-[5px]">{l.grupo || 'Sem grupo'}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{dinheiro(l.total)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums" data-testid="gc-participacao">{textoDaParticipacao(l.participacao)}</td>
                </tr>
              ))}
            </tbody>
            {linhas.length > 0 ? (
              <tfoot className="border-t bg-muted font-semibold">
                <tr>
                  <th scope="row" className="px-[10px] py-[7px] text-left">Total do período</th>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums" data-testid="gc-total">{dinheiro(total)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{total > 0 ? '100%' : ''}</td>
                </tr>
              </tfoot>
            ) : null}
          </table>
        </div>
      </Stack>
    </>
  );
}

GruposClientesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default GruposClientesIndex;
