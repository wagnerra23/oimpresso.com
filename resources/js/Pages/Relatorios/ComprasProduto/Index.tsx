// Relatório Compras por produto (product_purchase_report) · charter/casos ao lado.
// Não calcula valor: quantidade, ajustado, preço, subtotal e rodapé chegam prontos do controller
// (consultaComprasPorProduto, a mesma consulta do DataTable da Blade), 25 por página no servidor.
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
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { SeletorComBusca } from '../_shared/SeletorComBusca';

type Opcao = { id: number; nome: string };
type Filtros = { supplier_id: string; location_id: string; brand_id: string; start_date: string; end_date: string; q?: string };
type CampoSelect = 'location_id' | 'brand_id';
type Linha = {
  produto: string; sku: string; fornecedor: string; compra: string; compra_id?: number; data: string;
  quantidade: number; ajustado: number; preco_unitario: number | null; subtotal: number | null; unidade: string;
};
type Rodape = { subtotal: number | null; por_unidade: { unidade: string; quantidade: number; ajustado: number }[] };
type Props = {
  linhas: Linha[];
  rodape: Rodape;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  fornecedores: Opcao[];
  locais: Opcao[];
  marcas: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function ComprasProdutoIndex({ linhas, rodape, paginacao, filtros, fornecedores, locais, marcas, moeda }: Props) {
  const consulta = useCarregando();
  // Nulo: quem não vê o preço de compra (UC-EST-94).
  const dinheiro = (v: number | null) => v === null ? '—' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();
  // Como o __sum_stock da Blade: "10,00 UN, 5,00 KG".
  const porUnidade = (campo: 'quantidade' | 'ajustado') => rodape.por_unidade.map(r => qtd(r[campo], r.unidade)).join(', ') || '0';

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/product-purchase-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros'],
    });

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
        <PageHeader title="Compras por produto" subtitle="Quanto de cada produto entrou, de qual fornecedor e a que preço" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <SeletorComBusca rotulo="Fornecedor" todos="Todos os fornecedores" opcoes={fornecedores} valor={filtros.supplier_id} escolher={supplier_id => navegar({ supplier_id })} />
          {filtro('Loja', 'Todas as lojas', locais, 'location_id')}
          {filtro('Marca', 'Todas as marcas', marcas, 'brand_id')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
          <RelatoriosBusca rotulo="Buscar produto" dica="Produto, SKU, fornecedor ou ref." valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/product-purchase-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Compras por produto, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Produto</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">SKU</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Fornecedor</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Ref.</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Data</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Qtd.</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Ajustado</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold whitespace-nowrap">Preço unit.</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={9} texto="Nenhuma compra no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.compra}-${l.sku}-${i}`} className="border-t">
                  <td className="min-w-48 px-[10px] py-[5px]">{l.produto}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.sku}</td>
                  <td className="min-w-48 px-[10px] py-[5px]">{l.fornecedor}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs">
                    {l.compra_id
                      ? <a href={`/purchases/${l.compra_id}`} className="text-primary underline-offset-2 hover:underline" title={`Abrir a compra ${l.compra}`}>{l.compra}</a>
                      : l.compra}
                  </td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.data}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{qtd(l.quantidade, l.unidade)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{qtd(l.ajustado, l.unidade)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(l.preco_unitario)}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(l.subtotal)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={5} className="px-[10px] py-[7px] text-left">Total desta página</th>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{porUnidade('quantidade')}</td>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{porUnidade('ajustado')}</td>
                <td />
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap" data-testid="cpr-rodape-subtotal">{dinheiro(rodape.subtotal)}</td>
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

ComprasProdutoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ComprasProdutoIndex;
