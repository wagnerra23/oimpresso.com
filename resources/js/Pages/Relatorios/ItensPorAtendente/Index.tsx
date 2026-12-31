// Relatório Equipe de serviço, aba "itens por atendente" · charter/casos ao lado.
// Não calcula valor: desconto, total e rodapé chegam prontos do controller (consultaItensPorAtendente, a mesma
// consulta do DataTable da Blade), 25 por página no servidor.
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
import { LinkDaVenda } from '../_shared/LinkDaVenda';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { VariantesAtendentes } from '../_shared/VariantesAtendentes';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { DicaDeRolagem } from '../_shared/DicaDeRolagem';

type Opcao = { id: number; nome: string };
type Filtros = { service_staff_id: string; location_id: string; start_date: string; end_date: string };
type Linha = {
  data: string; venda: string; venda_id?: number; atendente: string; produto: string; quantidade: number; unidade: string;
  preco: number; desconto: number; imposto: number; preco_com_imposto: number; total: number;
};
type Rodape = {
  por_unidade: { unidade: string; quantidade: number }[];
  preco: number; desconto: number; imposto: number; preco_com_imposto: number; total: number;
};
type Props = {
  linhas: Linha[];
  rodape: Rodape;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  atendentes: Opcao[];
  locais: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function ItensPorAtendenteIndex({ linhas, rodape, paginacao, filtros, atendentes, locais, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/service-staff-line-orders', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: 'service_staff_id' | 'location_id') => (
    <CampoFiltro rotulo={rotulo} largura={filtros[campo] ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  const th = 'px-[10px] py-[7px] font-semibold max-sm:px-1.5';
  const td = 'px-[10px] py-[5px] max-sm:px-1.5';
  const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Relatórios" suffix=" · Atendentes" subtitle="O que cada atendente vendeu, item a item" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <VariantesAtendentes atual="itens" filtros={filtros} />
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {filtro('Atendente', 'Todos os atendentes', atendentes, 'service_staff_id')}
          {filtro('Local', 'Todos os locais', locais, 'location_id')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/service-staff-line-orders" classica="/reports/service-staff-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <DicaDeRolagem />
        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Itens vendidos por atendente, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left`}>Data</th>
                <th scope="col" className={`${th} text-left`}>Venda</th>
                <th scope="col" className={`${th} text-left max-sm:hidden`}>Atendente</th>
                <th scope="col" className={`${th} text-left`}>Produto</th>
                <th scope="col" className={`${th} text-right sm:hidden`}>Total</th>
                <th scope="col" className={`${th} text-right`}>Qtd.</th>
                <th scope="col" className={`${th} text-right`}>Preço</th>
                <th scope="col" className={`${th} text-right`}>Desconto</th>
                <th scope="col" className={`${th} text-right`}>Imposto</th>
                <th scope="col" className={`${th} text-right whitespace-nowrap`}>Preço c/ imposto</th>
                <th scope="col" className={`${th} text-right max-sm:hidden`}>Total</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={11} texto="Nenhum item vendido por atendente no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.venda}-${i}`} className="border-t">
                  <td className={`${td} whitespace-nowrap`}>{l.data}</td>
                  <td className={`${td} font-mono text-xs`}><LinkDaVenda id={l.venda_id} numero={l.venda} /></td>
                  <td className={`${td} min-w-28 max-sm:hidden`}>{l.atendente}</td>
                  {/* No celular o atendente vai em cima do produto, com o total ao lado. */}
                  <td className={`${td} min-w-48 max-sm:min-w-20`}><span className="block font-medium sm:hidden">{l.atendente}</span>{l.produto}</td>
                  <td className={`${num} sm:hidden`}>{dinheiro(l.total)}</td>
                  <td className={num}>{qtd(l.quantidade, l.unidade)}</td>
                  <td className={num}>{dinheiro(l.preco)}</td>
                  <td className={num}>{dinheiro(l.desconto)}</td>
                  <td className={num}>{dinheiro(l.imposto)}</td>
                  <td className={num}>{dinheiro(l.preco_com_imposto)}</td>
                  <td className={`${num} max-sm:hidden`}>{dinheiro(l.total)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={3} className={`${th} text-left`}>Total desta página</th>
                <td className="max-sm:hidden" />
                <td className={`${num} sm:hidden`}>{dinheiro(rodape.total)}</td>
                <td className={num}>{rodape.por_unidade.map(r => qtd(r.quantidade, r.unidade)).join(', ') || '0'}</td>
                <td className={num}>{dinheiro(rodape.preco)}</td>
                <td className={num}>{dinheiro(rodape.desconto)}</td>
                <td className={num}>{dinheiro(rodape.imposto)}</td>
                <td className={num}>{dinheiro(rodape.preco_com_imposto)}</td>
                <td className={`${num} max-sm:hidden`} data-testid="ria-rodape-total">{dinheiro(rodape.total)}</td>
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

ItensPorAtendenteIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ItensPorAtendenteIndex;
