// Relatório Vendas por produto, aba "Detalhado com compra" · charter/casos ao lado.
// Não calcula nada: as linhas chegam prontas do controller (consultaVendasComCompra, a mesma consulta do
// DataTable da Blade), 25 por página no servidor. A Blade não tem rodapé nesta aba.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { FiltrosVendas, type FiltrosDasVendas, type OpcoesDasVendas } from '../_shared/FiltrosVendas';
import { LinkDaVenda } from '../_shared/LinkDaVenda';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { VariantesVendas } from '../_shared/VariantesVendas';

type Linha = {
  produto: string; sku: string; cliente: string; venda: string; venda_id?: number; data: string; compra: string;
  estoque_inicial: boolean; lote: string; fornecedor: string; quantidade: number; unidade: string;
};
type Props = OpcoesDasVendas & {
  linhas: Linha[];
  paginacao: PaginacaoInfo;
  filtros: FiltrosDasVendas;
  mostra_lote: boolean;
};

const URL = '/reports/product-sell-report-with-purchase';

function VendasComCompraIndex({ linhas, paginacao, filtros, mostra_lote, ...opcoes }: Props) {
  const consulta = useCarregando();
  const navegar = (mudanca: Partial<FiltrosDasVendas> & { page?: number }) =>
    router.get(URL, { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'paginacao', 'filtros'],
    });

  const th = 'px-[10px] py-[7px] text-left font-semibold';
  const colunas = mostra_lote ? 9 : 8;

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Vendas por produto com a compra de origem" subtitle="De qual compra saiu cada item vendido" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <VariantesVendas atual="com-compra" filtros={filtros} />
        <FiltrosVendas filtros={filtros} navegar={navegar} dica="Produto, SKU, venda, compra ou lote" {...opcoes} />

        <Inline justify="end">
          <RelatoriosAcoes url={URL} classica="/reports/product-sell-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Vendas por produto com compra, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={th}>Produto</th>
                <th scope="col" className={th}>SKU</th>
                <th scope="col" className={th}>Cliente</th>
                <th scope="col" className={th}>Venda</th>
                <th scope="col" className={th}>Data</th>
                <th scope="col" className={th}>Compra</th>
                {mostra_lote ? <th scope="col" className={th}>Lote</th> : null}
                <th scope="col" className={th}>Fornecedor</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Qtd.</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={colunas} texto="Nenhuma venda no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.venda}-${l.sku}-${i}`} className="border-t">
                  <td className="min-w-48 px-[10px] py-[5px]">{l.produto}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.sku}</td>
                  <td className="min-w-48 px-[10px] py-[5px]">{l.cliente}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap"><LinkDaVenda id={l.venda_id} numero={l.venda} /></td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.data}</td>
                  <td className={l.estoque_inicial ? 'px-[10px] py-[5px] text-xs italic whitespace-nowrap text-muted-foreground' : 'px-[10px] py-[5px] font-mono text-xs'}>{l.compra}</td>
                  {mostra_lote ? <td className="px-[10px] py-[5px] font-mono text-xs">{l.lote}</td> : null}
                  <td className="min-w-40 px-[10px] py-[5px]">{l.fornecedor}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{`${formatDecimalPtBR(Number(l.quantidade), 2)} ${l.unidade}`.trim()}</td>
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

VendasComCompraIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default VendasComCompraIndex;
