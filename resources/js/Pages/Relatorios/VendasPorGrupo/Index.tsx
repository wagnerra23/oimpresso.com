// Relatório Vendas por produto, abas "Por categoria" e "Por marca" · charter/casos ao lado.
// Não calcula valor: estoque, quantidade, subtotal e rodapé chegam prontos do controller (consultaVendasPorGrupo,
// a mesma consulta do DataTable da Blade), 25 por página no servidor.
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
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { VariantesVendas } from '../_shared/VariantesVendas';

type Linha = { id: number; nome: string; estoque: number; quantidade: number; subtotal: number; no_rodape: boolean };
type Props = OpcoesDasVendas & {
  por: 'categoria' | 'marca';
  linhas: Linha[];
  rodape: { estoque: number; quantidade: number; subtotal: number };
  paginacao: PaginacaoInfo;
  filtros: FiltrosDasVendas;
  moeda: { simbolo: string; casas: number };
};

const URL = '/reports/product-sell-grouped-by';

function VendasPorGrupoIndex({ por, linhas, rodape, paginacao, filtros, moeda, ...opcoes }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const qtd = (v: number) => formatDecimalPtBR(Number(v), 2);
  const group_by = por === 'marca' ? 'brand' : 'category';
  const rotulo = por === 'marca' ? 'Marca' : 'Categoria';

  const navegar = (mudanca: Partial<FiltrosDasVendas> & { page?: number }) =>
    router.get(URL, { tela: 'nova', group_by, ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros'],
    });

  const th = 'px-[10px] py-[7px] font-semibold max-sm:px-1.5';
  const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap max-sm:px-1.5 max-sm:text-[11px]';

  return (
    <>
      <div data-contract="header">
        <PageHeader title={`Vendas por ${por}`} subtitle={`Quanto saiu de cada ${por}, em quantidade e em valor`} />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <VariantesVendas atual={por} filtros={filtros} />
        <FiltrosVendas filtros={filtros} navegar={navegar} dica="Produto ou SKU" {...opcoes} />

        <Inline justify="end">
          <RelatoriosAcoes url={URL} classica="/reports/product-sell-report" filtros={{ group_by, ...filtros }} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Vendas por {por}, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left`}>{rotulo}</th>
                <th scope="col" className={`${th} text-right sm:whitespace-nowrap`}>Estoque atual</th>
                <th scope="col" className={`${th} text-right sm:whitespace-nowrap`}>Qtd. vendida</th>
                <th scope="col" className={`${th} text-right`}>Subtotal</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={4} texto="Nenhuma venda no período." />
              ) : linhas.map(l => (
                <tr key={l.id} className="border-t">
                  <td className={l.id ? 'px-[10px] py-[5px] max-sm:px-1.5 sm:min-w-40' : 'px-[10px] py-[5px] italic text-muted-foreground max-sm:px-1.5 sm:min-w-40'}>{l.nome}</td>
                  <td className={num}>{qtd(l.estoque)}</td>
                  <td className={num}>{qtd(l.quantidade)}</td>
                  <td className={num}>{dinheiro(l.subtotal)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" className="px-[10px] py-[7px] text-left max-sm:px-1.5">Total desta página</th>
                <td className={num}>{qtd(rodape.estoque)}</td>
                <td className={num}>{qtd(rodape.quantidade)}</td>
                <td className={num} data-testid="vpg-rodape-subtotal">{dinheiro(rodape.subtotal)}</td>
              </tr>
            </tfoot>
          </table>
        </div>
        <p data-contract="nota-do-estoque" className="text-xs text-muted-foreground">
          O estoque atual soma só os produtos de cada {por} vendidos com os filtros acima, não todos os que ela tem. As quantidades juntam unidades de medida diferentes.
        </p>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

VendasPorGrupoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default VendasPorGrupoIndex;
