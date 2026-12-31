// Relatório de estoque (stock_report) · charter/casos ao lado.
// Não calcula nada: estoque, valores, lucro potencial e rodapé chegam prontos do controller (getProductStockDetails e
// as contas da coluna da Blade), 25 por página no servidor. Preço e valores só vêm com a permissão, como na Blade.
// Onda F-backend (2026-12-14): busca por nome ou SKU e ordem por SKU/produto, as duas no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { Input } from '@/Components/ui/input';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { RelatoriosColunaOrdenavel, type DirecaoDaOrdem } from '../_shared/RelatoriosColunaOrdenavel';

type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; category_id: string; sub_category_id?: string; brand_id: string; unit_id: string; only_mfg_products?: string; q: string; ordem: string; direcao: DirecaoDaOrdem };
type CampoSelect = 'location_id' | 'category_id' | 'sub_category_id' | 'brand_id' | 'unit_id';
type Linha = {
  sku: string; produto: string; variacao: string; categoria: string; local: string; preco: number | null;
  estoque: number | null; unidade: string; valor_compra: number | null; valor_venda: number | null;
  lucro_potencial: number | null; vendido: number; transferido: number; ajustado: number; alerta: boolean;
  historico_url?: string; personalizados?: string[]; fabricado?: number | null;
};
type Resumo = { closing_stock_by_pp: number; closing_stock_by_sp: number; potential_profit: number; profit_margin: number };
type Rodape = {
  estoque: number; vendido: number; transferido: number; ajustado: number;
  valor_compra: number | null; valor_venda: number | null; lucro_potencial: number | null;
};
type Props = {
  linhas: Linha[];
  rodape: Rodape;
  mostra_preco: boolean;
  mostra_valor: boolean;
  /** Deferida, só com a permissão de ver o valor do estoque. */
  resumo?: Resumo | null;
  mostra_fabricacao?: boolean;
  personalizados?: { indice: number; rotulo: string }[];
  subcategorias?: Opcao[];
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  locais: Opcao[];
  categorias: Opcao[];
  marcas: Opcao[];
  unidades: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';

function EstoqueIndex({ linhas, rodape, mostra_preco, mostra_valor, resumo, mostra_fabricacao = false, personalizados = [], subcategorias = [], paginacao, filtros, locais, categorias, marcas, unidades, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number | null) => (v === null ? '' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`);
  const qtd = (v: number, unidade = '') => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();
  // Busca aplica com Enter ou ao sair do campo (não consulta a cada tecla).
  const [busca, setBusca] = useState(filtros.q ?? '');
  useEffect(() => setBusca(filtros.q ?? ''), [filtros.q]);
  const aplicarBusca = () => {
    if (busca.trim() !== (filtros.q ?? '')) navegar({ q: busca.trim() });
  };
  const ordenar = (ordem: string, direcao: DirecaoDaOrdem) => navegar({ ordem, direcao });

  // Página, ordem e busca não mudam o resumo do topo (como na clássica); os outros filtros pedem de novo ao servidor.
  const navegar = (mudanca: Partial<Filtros> & { page?: number }) => {
    const soLista = Object.keys(mudanca).every(k => ['page', 'ordem', 'direcao', 'q'].includes(k));
    router.get('/reports/stock-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['linhas', 'rodape', 'paginacao', 'filtros', 'personalizados', ...(soLista ? [] : ['resumo', 'subcategorias'])],
    });
  };

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: CampoSelect) => (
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

  const th = 'px-[10px] py-[7px] font-semibold';
  const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';
  // Sem produto com variação na página, a coluna só ocuparia espaço.
  const temVariacao = linhas.some(l => l.variacao);
  const colunas = (temVariacao ? 5 : 4) + (mostra_preco ? 1 : 0) + 1 + (mostra_valor ? 3 : 0) + 3 + personalizados.length + (mostra_fabricacao ? 1 : 0);
  const totais: { rotulo: string; valor: string; testid?: string }[] = [
    { rotulo: 'Estoque', valor: qtd(rodape.estoque) },
    ...(mostra_valor
      ? [
          { rotulo: 'Valor (compra)', valor: dinheiro(rodape.valor_compra) },
          { rotulo: 'Valor (venda)', valor: dinheiro(rodape.valor_venda) },
          { rotulo: 'Lucro potencial', valor: dinheiro(rodape.lucro_potencial), testid: 'res-rodape-lucro' },
        ]
      : []),
    { rotulo: 'Vendido', valor: qtd(rodape.vendido) },
    { rotulo: 'Transferido', valor: qtd(rodape.transferido) },
    { rotulo: 'Ajustado', valor: qtd(rodape.ajustado) },
  ];

  /** O resumo do topo da clássica: outra conta que não a da tabela (as duas já estavam lá), por isso a nota diz o que mede. */
  const blocoDoResumo = (r: Resumo | null) => (
    <Stack gap={2}>
      <Inline data-contract="resumo" wrap gap={null} align="start" className="gap-x-6 gap-y-3">
        {([
          ['Estoque pela compra', r && dinheiro(r.closing_stock_by_pp)],
          ['Estoque pela venda', r && dinheiro(r.closing_stock_by_sp)],
          ['Lucro potencial', r && dinheiro(r.potential_profit)],
          ['Margem', r && `${formatDecimalPtBR(Number(r.profit_margin), 2)}%`],
        ] as const).map(([rotulo, valor]) => (
          <Stack key={rotulo} gap={null} className="max-sm:w-[calc(50%-12px)]">
            <span className="text-xs text-muted-foreground">{rotulo}</span>
            <span className="font-mono text-sm font-semibold tabular-nums whitespace-nowrap">{valor ?? '…'}</span>
          </Stack>
        ))}
      </Inline>
      <p data-contract="nota-do-resumo" className="max-w-xl text-[11px] text-muted-foreground">
        Tudo o que foi comprado até hoje, também o que ainda não chegou, menos o vendido. Vale para todas as páginas dos filtros e não muda com a busca.
      </p>
    </Stack>
  );

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Relatório de estoque" subtitle="Quanto há de cada produto em cada local e quanto vale" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {filtro('Local', 'Todos os locais', locais, 'location_id')}
          {filtro('Categoria', 'Todas as categorias', categorias, 'category_id')}
          {subcategorias.length > 0 ? filtro('Subcategoria', 'Todas as subcategorias', subcategorias, 'sub_category_id') : null}
          {filtro('Marca', 'Todas as marcas', marcas, 'brand_id')}
          {filtro('Unidade', 'Todas as unidades', unidades, 'unit_id')}
          <CampoFiltro rotulo="Buscar produto" largura={filtros.q ? 'w-64' : 'w-64 print:hidden'}>
            <Input
              type="search" aria-label="Buscar por nome ou SKU" aria-describedby="estoque-busca-dica" placeholder="Nome ou SKU"
              value={busca}
              onChange={e => setBusca(e.target.value)}
              onBlur={aplicarBusca}
              onKeyDown={e => { if (e.key === 'Enter') aplicarBusca(); }}
            />
            <span id="estoque-busca-dica" className="text-[11px] text-muted-foreground print:hidden">Enter para buscar em todas as páginas</span>
          </CampoFiltro>
          {mostra_fabricacao ? (
            <CampoFiltro rotulo="Fabricação" largura={filtros.only_mfg_products === '1' ? 'w-52' : 'w-52 print:hidden'}>
              <Select value={filtros.only_mfg_products === '1' ? '1' : TODOS} onValueChange={v => navegar({ only_mfg_products: v === TODOS ? '' : v })}>
                <SelectTrigger aria-label="Fabricação"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={TODOS}>Todos os produtos</SafeSelectItem>
                  <SafeSelectItem value="1">Só os fabricados</SafeSelectItem>
                </SelectContent>
              </Select>
            </CampoFiltro>
          ) : null}
        </Inline>

        <Inline justify="between" align="start" wrap gap={null} className="gap-x-2 gap-y-3">
          {mostra_valor ? <Deferred data="resumo" fallback={blocoDoResumo(null)}>{blocoDoResumo(resumo ?? null)}</Deferred> : <span />}
          <RelatoriosAcoes url="/reports/stock-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Estoque por produto e local, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <RelatoriosColunaOrdenavel rotulo="SKU" coluna="sku" ordem={filtros.ordem} direcao={filtros.direcao} onOrdenar={ordenar} />
                <RelatoriosColunaOrdenavel rotulo="Produto" coluna="produto" ordem={filtros.ordem} direcao={filtros.direcao} onOrdenar={ordenar} />
                {temVariacao ? <th scope="col" className={`${th} text-left`}>Variação</th> : null}
                <th scope="col" className={`${th} text-left`}>Categoria</th>
                <th scope="col" className={`${th} text-left`}>Local</th>
                {mostra_preco ? <th scope="col" className={`${th} text-right whitespace-nowrap`}>Preço de venda</th> : null}
                <th scope="col" className={`${th} text-right`}>Estoque</th>
                {mostra_valor ? (
                  <>
                    <th scope="col" className={`${th} text-right whitespace-nowrap`}>Valor (compra)</th>
                    <th scope="col" className={`${th} text-right whitespace-nowrap`}>Valor (venda)</th>
                    <th scope="col" className={`${th} text-right whitespace-nowrap`}>Lucro potencial</th>
                  </>
                ) : null}
                <th scope="col" className={`${th} text-right`}>Vendido</th>
                <th scope="col" className={`${th} text-right`}>Transferido</th>
                <th scope="col" className={`${th} text-right`}>Ajustado</th>
                {personalizados.map(p => <th key={p.indice} scope="col" className={`${th} text-left`}>{p.rotulo}</th>)}
                {mostra_fabricacao ? <th scope="col" className={`${th} text-right whitespace-nowrap`}>Fabricado em estoque</th> : null}
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={colunas} texto={filtros.q ? `Nenhum produto com "${filtros.q}" no nome ou no SKU.` : 'Nenhum produto com os filtros escolhidos.'} dica={filtros.q ? 'Confira a grafia ou apague a busca.' : 'Tire algum filtro para ver mais produtos.'} />
              ) : linhas.map((l, i) => (
                <tr key={`${l.sku}-${l.local}-${i}`} className={l.alerta ? 'border-t bg-destructive/10' : 'border-t'}>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.sku}</td>
                  <td className="min-w-56 px-[10px] py-[5px]">
                    {l.historico_url
                      ? <a href={l.historico_url} className="text-primary underline-offset-2 hover:underline" title={`Histórico de estoque de ${l.produto}`}>{l.produto}</a>
                      : l.produto}
                    {/* O fundo vermelho sozinho não diz o porquê (nem para quem não distingue cor): selo com texto. */}
                    {l.alerta ? <Badge variant="danger" className="ml-2 align-middle text-[10.5px]">abaixo do mínimo</Badge> : null}
                  </td>
                  {temVariacao ? <td className="px-[10px] py-[5px]">{l.variacao}</td> : null}
                  <td className="px-[10px] py-[5px]">{l.categoria}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.local}</td>
                  {mostra_preco ? <td className={num}>{dinheiro(l.preco)}</td> : null}
                  <td className={num}>{l.estoque === null ? '--' : qtd(l.estoque, l.unidade)}</td>
                  {mostra_valor ? (
                    <>
                      <td className={num}>{dinheiro(l.valor_compra)}</td>
                      <td className={num}>{dinheiro(l.valor_venda)}</td>
                      <td className={num}>{dinheiro(l.lucro_potencial)}</td>
                    </>
                  ) : null}
                  <td className={num}>{qtd(l.vendido, l.unidade)}</td>
                  <td className={num}>{qtd(l.transferido, l.unidade)}</td>
                  <td className={num}>{qtd(l.ajustado, l.unidade)}</td>
                  {personalizados.map(p => <td key={p.indice} className="min-w-28 px-[10px] py-[5px]">{l.personalizados?.[p.indice] ?? ''}</td>)}
                  {mostra_fabricacao ? <td className={num}>{qtd(l.fabricado ?? 0, l.unidade)}</td> : null}
                </tr>
              ))}
            </tbody>
          </table>
          {/* Totais na forma de `.rel-totais` do relatorios-page.jsx: faixa sob a tabela, rótulo pequeno em caixa alta
              sobre o valor em mono. Mesmos números do rodapé de antes (somam a página); rótulo "Total —" como no protótipo, a pedido da Maiara. */}
          <Inline data-contract="totais" wrap gap={null} align="start" className="gap-4.5 border-t bg-[var(--bg-2)] px-3.5 py-2.5">
            {totais.map(t => (
              <Stack key={t.rotulo} gap={null} className="min-w-30 gap-px">
                <span className="text-[length:var(--fs-1)] leading-[1.5] font-normal uppercase tracking-[0.06em] text-[var(--text-mute)]">
                  Total — {t.rotulo}
                </span>
                <span
                  className="font-mono text-[length:var(--fs-4)] leading-[1.5] font-semibold tabular-nums whitespace-nowrap text-[var(--text)]"
                  data-testid={t.testid}
                >
                  {t.valor}
                </span>
              </Stack>
            ))}
            <p data-contract="nota-dos-totais" className="basis-full text-[11px] text-muted-foreground">Soma só desta página, pelo saldo de cada local: o que já chegou menos o que saiu.</p>
          </Inline>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

EstoqueIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default EstoqueIndex;
