// Relatório de itens (items_report) · charter/casos ao lado.
// Cada saída (venda, ajuste, transferência ou fabricação) ao lado da compra de onde ela saiu. Não calcula valor: linhas, rodapé e total chegam
// prontos do controller (consultaItens, a mesma consulta do DataTable da Blade), 25 por página no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { LinkDaVenda } from '../_shared/LinkDaVenda';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { RelatoriosTotalDoPeriodo } from '../_shared/RelatoriosTotalDoPeriodo';
import { SeletorComBusca } from '../_shared/SeletorComBusca';
import { SeletorDeFabricacao, SeletorDoFiltro } from '../_shared/SeletorDoFiltro';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { DicaDeRolagem } from '../_shared/DicaDeRolagem';

type Opcao = { id: number; nome: string };
type Filtros = {
  purchase_start: string; purchase_end: string; sale_start: string; sale_end: string;
  supplier_id: string; customer_id: string; location_id: string; only_mfg_products: string; q: string;
};
type Linha = {
  produto: string; sku: string; descricao: string;
  compra: string; compra_id: number | null; compra_em: string; lote: string; fornecedor: string;
  /** null = quem abre não vê preço de compra. */
  custo: number | null;
  saida: string; venda_id: number | null; saida_em: string; baixa: string; cliente: string; local: string;
  quantidade: number; devolvido: number; unidade: string;
  /** Fora da venda o valor é custo: null para quem não vê preço de compra. */
  preco: number | null; subtotal: number | null;
};
type Props = {
  linhas: Linha[];
  rodape: { por_unidade: { unidade: string; quantidade: number }[]; subtotal: number };
  total_periodo?: number;
  ve_custo: boolean;
  mostra_lote: boolean;
  mostra_fabricacao: boolean;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  fornecedores: Opcao[];
  clientes: Opcao[];
  locais: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const URL = '/reports/items-report';

function ItensIndex({ linhas, rodape, total_periodo, ve_custo, mostra_lote, mostra_fabricacao, paginacao, filtros, fornecedores, clientes, locais, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number | null) => (v === null ? '—' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`);
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get(URL, { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'total_periodo', 'paginacao', 'filtros'],
    });

  const th = 'px-[8px] py-[7px] font-semibold max-sm:px-1.5';
  const td = 'px-[8px] py-[5px] max-sm:px-1.5';
  const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;
  const miudo = 'block text-[11px] text-muted-foreground';
  /** Embaixo na tela; no papel, ao lado do anterior, para a linha ocupar duas alturas e não três. */
  const aoLadoNoPapel = 'block print:inline print:before:content-["_·_"]';
  const colunas = ve_custo ? 10 : 9;

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Itens" subtitle="De qual compra saiu cada item vendido ou baixado, e por quanto" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <PeriodoRelatorio rotulo="Saída" inicio={filtros.sale_start} fim={filtros.sale_end} onChange={(sale_start, sale_end) => navegar({ sale_start, sale_end })} aceitaVazio />
          <PeriodoRelatorio rotulo="Compra" semAtalhos inicio={filtros.purchase_start} fim={filtros.purchase_end} onChange={(purchase_start, purchase_end) => navegar({ purchase_start, purchase_end })} aceitaVazio />
          <SeletorComBusca rotulo="Fornecedor" todos="Todos os fornecedores" opcoes={fornecedores} valor={filtros.supplier_id} escolher={supplier_id => navegar({ supplier_id })} />
          <SeletorComBusca rotulo="Cliente" todos="Todos os clientes" opcoes={clientes} valor={filtros.customer_id} escolher={customer_id => navegar({ customer_id })} />
          <SeletorDoFiltro rotulo="Loja" todos="Todas as lojas" opcoes={locais} valor={filtros.location_id} escolher={location_id => navegar({ location_id })} />
          {mostra_fabricacao ? <SeletorDeFabricacao valor={filtros.only_mfg_products} escolher={only_mfg_products => navegar({ only_mfg_products })} /> : null}
          <RelatoriosBusca rotulo="Buscar" dica="Produto, SKU, lote, compra ou venda" valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="between" align="center" wrap gap={2}>
          {/* A folha com parte da lista soma só as linhas que estão nela, no pé. */}
          <div className={paginacao.ultima > 1 ? 'print:hidden' : undefined}>
            <Deferred data="total_periodo" fallback={<RelatoriosTotalDoPeriodo rotulo="Total das saídas" valor={null} />}>
              <RelatoriosTotalDoPeriodo rotulo="Total das saídas" valor={dinheiro(total_periodo ?? 0)} dica={ve_custo ? 'Vendas a preço de venda e as outras saídas a custo, em todas as páginas' : 'Só as vendas, em todas as páginas'} />
            </Deferred>
          </div>
          <RelatoriosAcoes url={URL} filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <DicaDeRolagem />
        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Itens, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left`}>Produto</th>
                <th scope="col" className={`${th} text-right sm:hidden`}>Saiu</th>
                <th scope="col" className={`${th} text-left`}>Compra</th>
                <th scope="col" className={`${th} text-left`}>Fornecedor</th>
                {ve_custo ? <th scope="col" className={`${th} text-right`}>Preço de compra</th> : null}
                <th scope="col" className={`${th} text-left`}>Saída</th>
                <th scope="col" className={`${th} text-left`}>Cliente e loja</th>
                <th scope="col" className={`${th} text-right`}>Qtd.</th>
                <th scope="col" className={`${th} text-right`}>Preço de venda</th>
                <th scope="col" className={`${th} text-right`}>Subtotal</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={colunas} texto="Nenhum item saiu no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.compra}-${l.saida}-${l.sku}-${i}`} className="border-t align-top">
                  <td className={`${td} min-w-36 max-sm:min-w-24`}>
                    {l.produto}<span className={miudo}>{l.sku}</span>
                    {l.descricao ? <span className={miudo}>{l.descricao}</span> : null}
                  </td>
                  {/* No celular, quanto saiu e por quanto vem junto do nome; no computador, no fim da linha. */}
                  <td className={`${num} sm:hidden`}>{dinheiro(l.subtotal)}<span className={miudo}>{qtd(l.quantidade, l.unidade)}</span></td>
                  <td className={`${td} whitespace-nowrap`}>
                    {l.compra_id
                      ? <a href={`/purchases/${l.compra_id}`} className="text-primary underline-offset-2 hover:underline" title={`Abrir a compra ${l.compra}`}>{l.compra}</a>
                      : l.compra || '—'}
                    <span className={`${miudo} print:whitespace-nowrap`}>{l.compra_em}{mostra_lote && l.lote ? <span className={aoLadoNoPapel}>lote {l.lote}</span> : null}</span>
                  </td>
                  <td className={`${td} min-w-24`}>{l.fornecedor || '—'}</td>
                  {ve_custo ? <td className={num}>{dinheiro(l.custo)}</td> : null}
                  <td className={`${td} whitespace-nowrap`}>
                    {l.baixa ? <span className="print:whitespace-nowrap">{l.saida}<span className={`text-[11px] text-muted-foreground ${aoLadoNoPapel}`}>{l.baixa}</span></span> : <LinkDaVenda id={l.venda_id ?? undefined} numero={l.saida} />}
                    <span className={miudo}>{l.saida_em}</span>
                  </td>
                  <td className={`${td} min-w-36`}>{l.cliente || (l.baixa ? '—' : 'Sem cliente')}<span className={miudo}>{l.local}</span></td>
                  <td className={num}>
                    {qtd(l.quantidade, l.unidade)}
                    {l.devolvido > 0 ? <span className={miudo}>{qtd(l.devolvido, l.unidade)} devolvido</span> : null}
                  </td>
                  <td className={num}>{dinheiro(l.preco)}</td>
                  <td className={num}>{dinheiro(l.subtotal)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" className={`${th} text-left`}>Total desta página</th>
                <td className={`${num} sm:hidden`}>{dinheiro(rodape.subtotal)}</td>
                <td colSpan={colunas - 5} />
                <td className={num}>{rodape.por_unidade.map(r => qtd(r.quantidade, r.unidade)).join(', ') || '0'}</td>
                <td />
                <td className={num} data-testid="rit-rodape-subtotal">{dinheiro(rodape.subtotal)}</td>
              </tr>
            </tfoot>
          </table>
        </div>
        {ve_custo ? null : (
          <p data-contract="nota-do-custo" className="text-xs text-muted-foreground">O preço de compra e o valor das saídas que não são venda aparecem para quem tem a permissão de ver preço de compra.</p>
        )}

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

ItensIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ItensIndex;
