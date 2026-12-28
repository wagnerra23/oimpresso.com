// Relatório Vendas por produto (product_sell_report, aba "Detalhado") · charter/casos ao lado.
// Não calcula valor: quantidade, preços, desconto, imposto, subtotal e rodapé chegam prontos do controller
// (consultaVendasPorProduto, a mesma consulta do DataTable da Blade), 25 por página no servidor.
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
  produto: string; sku: string; cliente: string; contato: string; venda: string; venda_id?: number; campos?: string[]; data: string;
  quantidade: number; unidade: string; preco_unitario: number; desconto_tipo: string; desconto: number;
  imposto: number; imposto_nome: string; preco_com_imposto: number; subtotal: number; pagamento: string; combo_filho: boolean;
};
type Rodape = {
  subtotal: number;
  por_unidade: { unidade: string; quantidade: number }[];
  por_imposto: { imposto: string; valor: number }[];
};
type Props = OpcoesDasVendas & {
  linhas: Linha[];
  rodape: Rodape;
  /** Rótulos dos campos personalizados 1 e 2 do produto que a empresa nomeou. */
  campos?: string[];
  paginacao: PaginacaoInfo;
  filtros: FiltrosDasVendas;
  moeda: { simbolo: string; casas: number };
};

const URL = '/reports/product-sell-report';

function VendasProdutoIndex({ linhas, rodape, campos = [], paginacao, filtros, moeda, ...opcoes }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();
  // Como a coluna da Blade: percentual com "%", fixo só o número, sem desconto em branco.
  const desconto = (l: Linha) =>
    l.desconto_tipo === 'percentage' ? `${formatDecimalPtBR(Number(l.desconto), 2)} %`
      : l.desconto_tipo === 'fixed' ? formatDecimalPtBR(Number(l.desconto), 2) : '';

  // Desconto e imposto só ocupam coluna quando alguma linha da página os tem (o CSV leva todas): sem isso o subtotal
  // ficava fora da tela no computador.
  const comDesconto = linhas.some(l => desconto(l) !== '');
  const comImposto = linhas.some(l => Number(l.imposto) !== 0 || l.imposto_nome !== '');
  const comPrecoFinal = comDesconto || comImposto;
  const colunas = 9 + campos.length + [comDesconto, comImposto, comPrecoFinal].filter(Boolean).length;

  const navegar = (mudanca: Partial<FiltrosDasVendas> & { page?: number }) =>
    router.get(URL, { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros'],
    });

  const th = 'px-[10px] py-[7px] font-semibold';
  const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Vendas por produto" subtitle="Quanto de cada produto saiu, para qual cliente e por quanto" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <VariantesVendas atual="detalhado" filtros={filtros} />
        <FiltrosVendas filtros={filtros} navegar={navegar} dica="Produto, SKU, cliente ou venda" {...opcoes} />

        <Inline justify="end">
          <RelatoriosAcoes url={URL} classica="/reports/product-sell-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Vendas por produto, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left`}>Produto</th>
                <th scope="col" className={`${th} text-left`}>SKU</th>
                {campos.map(c => <th key={c} scope="col" className={`${th} text-left`}>{c}</th>)}
                <th scope="col" className={`${th} text-left`}>Cliente</th>
                <th scope="col" className={`${th} text-left`}>Venda</th>
                <th scope="col" className={`${th} text-left`}>Data</th>
                <th scope="col" className={`${th} text-right`}>Qtd.</th>
                <th scope="col" className={`${th} text-right whitespace-nowrap`}>Preço unit.</th>
                {comDesconto ? <th scope="col" className={`${th} text-right`}>Desconto</th> : null}
                {comImposto ? <th scope="col" className={`${th} text-right`}>Imposto</th> : null}
                {comPrecoFinal ? <th scope="col" className={`${th} text-right`}>Preço c/ imposto</th> : null}
                <th scope="col" className={`${th} text-right`}>Subtotal</th>
                <th scope="col" className={`${th} text-left`}>Pagamento</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={colunas} texto="Nenhuma venda no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.venda}-${l.sku}-${i}`} className={l.combo_filho ? 'border-t text-muted-foreground' : 'border-t'}>
                  <td className="min-w-48 px-[10px] py-[5px]">{l.combo_filho ? `↳ ${l.produto}` : l.produto}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.sku}</td>
                  {campos.map((c, n) => <td key={c} className="min-w-24 px-[10px] py-[5px]">{l.campos?.[n]}</td>)}
                  <td className="min-w-48 px-[10px] py-[5px]">{l.cliente}{l.contato ? <small className="block font-mono text-muted-foreground">{l.contato}</small> : null}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap"><LinkDaVenda id={l.venda_id} numero={l.venda} /></td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.data}</td>
                  <td className={num}>{qtd(l.quantidade, l.unidade)}</td>
                  <td className={num}>{dinheiro(l.preco_unitario)}</td>
                  {comDesconto ? <td className={num}>{desconto(l)}</td> : null}
                  {comImposto ? <td className={num}>{dinheiro(l.imposto)}{l.imposto_nome ? <small className="block">({l.imposto_nome})</small> : null}</td> : null}
                  {comPrecoFinal ? <td className={num}>{dinheiro(l.preco_com_imposto)}</td> : null}
                  <td className={num}>{dinheiro(l.subtotal)}</td>
                  <td className="px-[10px] py-[5px]">{l.pagamento}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={5 + campos.length} className="px-[10px] py-[7px] text-left">Total desta página</th>
                <td className={num}>{rodape.por_unidade.map(r => qtd(r.quantidade, r.unidade)).join(', ') || '0'}</td>
                <td colSpan={comDesconto ? 2 : 1} />
                {comImposto ? <td className={num}>{rodape.por_imposto.map(r => `${r.imposto}: ${dinheiro(r.valor)}`).join(', ')}</td> : null}
                {comPrecoFinal ? <td /> : null}
                <td className={num} data-testid="vpr-rodape-subtotal">{dinheiro(rodape.subtotal)}</td>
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

VendasProdutoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default VendasProdutoIndex;
