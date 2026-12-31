// Relatório de Lotes (lot_report) · charter/casos ao lado.
// Não calcula nada: estoque, vendido, ajustado e o rodapé por unidade chegam prontos do controller
// (consultaLotes, a mesma consulta do DataTable da Blade), 25 por página no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import RastreioDoLoteSheet, { type AlvoRastreio } from './_components/RastreioDoLoteSheet';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { SeletorDeFabricacao, SeletorDoFiltro } from '../_shared/SeletorDoFiltro';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { DicaDeRolagem } from '../_shared/DicaDeRolagem';

type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; category_id: string; brand_id: string; unit_id: string; product_id?: string; sub_category_id?: string; only_mfg_products?: string; q?: string };
type Linha = {
  lote_ids: number[]; sku: string; produto: string; lote: string; validade: string; vencido: boolean;
  estoque: number; vendido: number; ajustado: number; unidade: string;
};
type Rodape = { unidade: string; estoque: number; vendido: number; ajustado: number };
type Props = {
  linhas: Linha[];
  rodape: Rodape[];
  /** Vê compras e tem o Producao no pacote — o mesmo que o JSON do rastreio exige. */
  podeRastrear: boolean;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  /** UC-RLT-07: nome do produto filtrado (vindo do painel da consulta de produto); null sem filtro. */
  produto?: string | null;
  locais: Opcao[];
  categorias: Opcao[];
  marcas: Opcao[];
  unidades: Opcao[];
  /** Da categoria escolhida; vazio sem categoria. */
  subcategorias?: Opcao[];
  /** Só com o módulo de Fabricação. */
  mostra_fabricacao?: boolean;
};

const TODOS = 'todos';

function LotesIndex({ linhas, rodape, podeRastrear, paginacao, filtros, produto, locais, categorias, marcas, unidades, subcategorias = [], mostra_fabricacao = false }: Props) {
  const consulta = useCarregando();
  const [rastreio, setRastreio] = useState<AlvoRastreio | null>(null);
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();
  // Como o __sum_stock da Blade: "10,00 UN, 5,00 KG".
  // No celular, uma unidade por linha: todas na mesma alargavam a coluna e cortavam o estoque.
  const porUnidade = (campo: 'estoque' | 'vendido' | 'ajustado') => rodape.length === 0 ? '0' : rodape.map((r, i) => (
    <span key={r.unidade} className="max-sm:block">{i > 0 ? <span className="max-sm:hidden">, </span> : null}{qtd(r[campo], r.unidade)}</span>
  ));

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/lot-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros', 'subcategorias', 'produto'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: Exclude<keyof Filtros, 'product_id'>) => (
    <CampoFiltro rotulo={rotulo} largura={filtros[campo] ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v, ...(campo === 'category_id' ? { sub_category_id: '' } : {}) })}>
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
        <PageHeader title="Lotes" subtitle="Estoque, vendido e ajustado de cada lote, com a validade" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {filtro('Local', 'Todos os locais', locais, 'location_id')}
          {filtro('Categoria', 'Todas as categorias', categorias, 'category_id')}
          {subcategorias.length > 0 ? <SeletorDoFiltro rotulo="Subcategoria" todos="Todas as subcategorias" opcoes={subcategorias} valor={filtros.sub_category_id} escolher={sub_category_id => navegar({ sub_category_id })} /> : null}
          {filtro('Marca', 'Todas as marcas', marcas, 'brand_id')}
          {filtro('Unidade', 'Todas as unidades', unidades, 'unit_id')}
          {mostra_fabricacao ? <SeletorDeFabricacao valor={filtros.only_mfg_products} escolher={only_mfg_products => navegar({ only_mfg_products })} /> : null}
          {/* UC-RLT-07: quem chega do painel do produto vê só os lotes dele, e pode tirar o filtro. */}
          {filtros.product_id && (
            <Button
              variant="outline"
              size="sm"
              data-contract="filtro-produto"
              aria-label={`Remover o filtro do produto ${produto ?? ''}`.trim()}
              onClick={() => navegar({ product_id: '' })}
            >
              {`Produto: ${produto ?? 'não encontrado'}`} <span aria-hidden>✕</span>
            </Button>
          )}
          <RelatoriosBusca rotulo="Buscar" dica="Produto, SKU ou lote" valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/lot-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <DicaDeRolagem />
        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Lotes, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left max-sm:hidden`}>SKU</th>
                <th scope="col" className={`${th} text-left`}>Produto</th>
                <th scope="col" className={`${th} text-left`}>Lote</th>
                <th scope="col" className={`${th} text-right`}>Estoque</th>
                <th scope="col" className={`${th} text-left`}>Validade</th>
                <th scope="col" className={`${th} text-right`}>Vendido</th>
                <th scope="col" className={`${th} text-right`}>Ajustado</th>
                {podeRastrear && <th scope="col" className={th}><span className="sr-only">Ações</span></th>}
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={podeRastrear ? 8 : 7} texto="Nenhum lote." dica="Tire algum filtro para ver mais lotes." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.sku}-${l.lote}-${i}`} className="border-t">
                  <td className={`${td} font-mono text-xs whitespace-nowrap max-sm:hidden`}>{l.sku}</td>
                  {/* No celular o SKU vai embaixo do nome, e o estoque fica à vista sem arrastar. */}
                  <td className={`${td} min-w-48 max-sm:min-w-28`}>{l.produto}<span className="block text-[11px] text-muted-foreground sm:hidden">{l.sku}</span></td>
                  <td className={`${td} font-mono text-xs whitespace-nowrap`}>{l.lote}</td>
                  <td className={num}>{qtd(l.estoque, l.unidade)}</td>
                  <td className={`${td} whitespace-nowrap`}>
                    {l.validade || '—'}{l.vencido && <Badge variant="danger" className="ml-2 align-middle text-[10.5px]">vencido</Badge>}
                  </td>
                  <td className={num}>{qtd(l.vendido, l.unidade)}</td>
                  <td className={num}>{qtd(l.ajustado, l.unidade)}</td>
                  {podeRastrear && (
                    <td className={`${td} text-right`}>
                      <Button type="button" variant="link" size="xs"
                        aria-label={`Rastrear o lote ${l.lote}`}
                        onClick={() => setRastreio({ ids: l.lote_ids, lote: l.lote, produto: l.produto, unidade: l.unidade })}>
                        Rastrear
                      </Button>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <td className="max-sm:hidden" />
                <th scope="row" colSpan={2} className={`${th} text-left`}>Total desta página</th>
                <td className={num} data-testid="lt-rodape-estoque">{porUnidade('estoque')}</td>
                <td />
                <td className={num}>{porUnidade('vendido')}</td>
                <td className={num}>{porUnidade('ajustado')}</td>
                {podeRastrear && <td />}
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
      <RastreioDoLoteSheet alvo={rastreio} onFechar={() => setRastreio(null)} />
    </>
  );
}

LotesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default LotesIndex;
