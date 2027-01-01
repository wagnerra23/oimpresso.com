// Relatório Pagamentos de venda (sell_payment_report) · charter/casos ao lado.
// Não calcula valor: linhas, sinal do troco, total da página e total do período vêm do ReportController
// (consultaPagamentosDeVenda, a mesma consulta do DataTable da Blade), 25 por página no servidor.
// Onda F-backend (2026-12-14): total do período deferido, venda como link, ordem por coluna e CSV.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { AvisoSoAsProprias } from '../_shared/AvisoSoAsProprias';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { RelatoriosColunaOrdenavel, type DirecaoDaOrdem } from '../_shared/RelatoriosColunaOrdenavel';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { RelatoriosTotalDoPeriodo } from '../_shared/RelatoriosTotalDoPeriodo';
import { SeletorComBusca } from '../_shared/SeletorComBusca';

type Opcao = { id: number | string; nome: string };
type Filtros = {
  supplier_id: string; location_id: string; customer_group_id: string; payment_types: string; start_date: string; end_date: string;
  ordem: string; direcao: DirecaoDaOrdem; q?: string;
};
type CampoSelect = 'location_id' | 'customer_group_id' | 'payment_types';
type Linha = {
  id: number; ref: string; pago_em: string; valor: number; cliente: string; grupo: string | null;
  forma: string; forma_detalhe?: string; documento_url?: string | null; troco: boolean; venda: string | null; venda_id: number | null;
};
type Props = {
  linhas: Linha[];
  total_pagina: number;
  /** Deferida: chega depois do primeiro desenho. */
  total_periodo?: number;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  clientes: Opcao[];
  locais: Opcao[];
  grupos: Opcao[];
  formas: Opcao[];
  so_as_proprias?: boolean;
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

/** "2026-10-07 14:32:00" → "07/10/2026 14:32" (só formata o texto que o servidor mandou). */
function dataHora(v: string) {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(v);
  return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : v;
}

function PagamentosVendaIndex({ linhas, total_pagina, total_periodo, paginacao, filtros, clientes, locais, grupos, formas, moeda, so_as_proprias }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  // Trocar de página não muda o total do período; filtro e ordem pedem a soma de novo ao servidor.
  const navegar = (mudanca: Partial<Filtros> & { page?: number }) => {
    const soPagina = Object.keys(mudanca).every(k => k === 'page');
    router.get('/reports/sell-payment-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['linhas', 'total_pagina', 'paginacao', 'filtros', ...(soPagina ? [] : ['total_periodo'])],
    });
  };
  const ordenar = (ordem: string, direcao: DirecaoDaOrdem) => navegar({ ordem, direcao });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: CampoSelect) => (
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

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Pagamentos de venda" subtitle="Cada recebimento de venda, com cliente, forma e valor" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <AvisoSoAsProprias ligado={so_as_proprias} />
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <SeletorComBusca rotulo="Cliente" todos="Todos os clientes" opcoes={clientes} valor={filtros.supplier_id} escolher={supplier_id => navegar({ supplier_id })} />
          {filtro('Loja', 'Todas as lojas', locais, 'location_id')}
          {filtro('Grupo de clientes', 'Todos os grupos', grupos, 'customer_group_id')}
          {filtro('Forma de pagamento', 'Todas as formas', formas, 'payment_types')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
          <RelatoriosBusca rotulo="Buscar pagamento" dica="Ref., nº da venda ou cliente" valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="between" wrap gap={null} className="gap-x-2 gap-y-3">
          <Deferred data="total_periodo" fallback={<RelatoriosTotalDoPeriodo valor={null} />}>
            <RelatoriosTotalDoPeriodo valor={dinheiro(total_periodo ?? 0)} />
          </Deferred>
          <RelatoriosAcoes url="/reports/sell-payment-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Pagamentos de venda, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Ref.</th>
                <RelatoriosColunaOrdenavel rotulo="Pago em" coluna="pago_em" ordem={filtros.ordem} direcao={filtros.direcao} onOrdenar={ordenar} primeira="desc" />
                <RelatoriosColunaOrdenavel rotulo="Valor" coluna="valor" ordem={filtros.ordem} direcao={filtros.direcao} onOrdenar={ordenar} primeira="desc" alinhar="right" />
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Cliente</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Grupo</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Forma</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Venda</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={7} texto="Nenhum pagamento no período." />
              ) : linhas.map(l => (
                <tr key={l.id} className="border-t">
                  <td className="px-[10px] py-[5px] font-mono text-xs">{l.ref}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{dataHora(l.pago_em)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(l.valor)}</td>
                  <td className="min-w-48 px-[10px] py-[5px]">{l.cliente}</td>
                  <td className="px-[10px] py-[5px]">{l.grupo ?? ''}</td>
                  <td className="min-w-64 px-[10px] py-[5px]">
                    {l.forma}
                    {l.forma_detalhe ? <span className="text-xs text-muted-foreground"> {l.forma_detalhe}</span> : null}
                    {l.documento_url ? <a href={l.documento_url} download className="ml-2 text-xs text-primary underline-offset-2 hover:underline">Baixar documento</a> : null}
                    {l.troco && <span className="text-xs text-muted-foreground"> (troco)</span>}
                  </td>
                  <td className="px-[10px] py-[5px] font-mono text-xs">
                    {l.venda_id && l.venda
                      ? <a href={`/sells/${l.venda_id}`} className="text-primary underline-offset-2 hover:underline" title={`Abrir a venda ${l.venda}`}>{l.venda}</a>
                      : (l.venda ?? '')}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={2} className="px-[10px] py-[7px] text-left">Total desta página</th>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap" data-testid="pv-total-pagina">{dinheiro(total_pagina)}</td>
                <td colSpan={4} />
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

PagamentosVendaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default PagamentosVendaIndex;
