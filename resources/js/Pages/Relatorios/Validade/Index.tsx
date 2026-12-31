// Relatório Validade de estoque (stock_expiry_report) · charter/casos ao lado.
// Só leitura e sem conta na tela: saldo e rodapé chegam prontos do controller (consultaValidade, a mesma consulta
// do DataTable da Blade), 25 por página no servidor.
// Onda F-backend (2026-12-14): selo "vencido" / "vence em N dias" pelos dias que o servidor conta no fuso do negócio.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { SeletorDeFabricacao, SeletorDoFiltro } from '../_shared/SeletorDoFiltro';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';

type Opcao = { id: number; nome: string };
type Faixa = { valor: string; nome: string };
type Filtros = { location_id: string; category_id: string; brand_id: string; unit_id: string; exp_date_filter: string; sub_category_id?: string; only_mfg_products?: string; q?: string };
type CampoSelect = 'location_id' | 'category_id' | 'brand_id' | 'unit_id';
type Linha = {
  produto: string; sku: string; local: string; saldo: number; unidade: string;
  lote: string; validade: string; fabricacao: string;
  /** Dias até vencer, contados no servidor (fuso do negócio): negativo = vencido, 0 = hoje, null = sem validade. */
  dias_para_vencer: number | null;
};

/** A partir de quantos dias o lote ganha o selo de "vence em". */
const AVISO_EM_DIAS = 30;

/** Selo com texto (não só cor) para vencido e para o que vence em até 30 dias. */
function SeloDaValidade({ dias }: { dias: number | null }) {
  if (dias === null || dias > AVISO_EM_DIAS) return null;
  if (dias < 0) {
    const n = Math.abs(dias);
    return <Badge variant="danger" className="ml-2 align-middle text-[10.5px]">vencido há {n} {n === 1 ? 'dia' : 'dias'}</Badge>;
  }
  if (dias === 0) return <Badge variant="danger" className="ml-2 align-middle text-[10.5px]">vence hoje</Badge>;
  return <Badge variant="warning" className="ml-2 align-middle text-[10.5px]">vence em {dias} {dias === 1 ? 'dia' : 'dias'}</Badge>;
}
type Props = {
  linhas: Linha[];
  rodape: { por_unidade: { unidade: string; saldo: number }[] };
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  locais: Opcao[];
  categorias: Opcao[];
  marcas: Opcao[];
  unidades: Opcao[];
  /** Da categoria escolhida; vazio sem categoria. */
  subcategorias?: Opcao[];
  /** Só com o módulo de Fabricação. */
  mostra_fabricacao?: boolean;
  faixas: Faixa[];
};

const TODOS = 'todos';

function ValidadeIndex({ linhas, rodape, paginacao, filtros, locais, categorias, marcas, unidades, faixas, subcategorias = [], mostra_fabricacao = false }: Props) {
  const consulta = useCarregando();
  const qtd = (v: number, unidade: string) => `${formatDecimalPtBR(Number(v), 2)} ${unidade}`.trim();

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/stock-expiry', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros', 'subcategorias'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: CampoSelect) => (
    <CampoFiltro rotulo={rotulo} largura="w-52">
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v, ...(campo === 'category_id' ? { sub_category_id: '' } : {}) })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  const th = 'px-[10px] py-[7px] text-left font-semibold';

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Validade de estoque" subtitle="Quanto ainda há de cada lote e quando vence" />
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
          <CampoFiltro rotulo="Ver estoque" largura="w-52">
            <Select value={filtros.exp_date_filter || TODOS} onValueChange={v => navegar({ exp_date_filter: v === TODOS ? '' : v })}>
              <SelectTrigger aria-label="Ver estoque"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Todas as validades</SafeSelectItem>
                {faixas.filter(f => f.valor).map(f => <SafeSelectItem key={f.valor} value={f.valor}>{f.nome}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </CampoFiltro>
          <RelatoriosBusca rotulo="Buscar" dica="Produto, SKU, lote ou local" valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/stock-expiry" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Validade de estoque, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={th}>Produto</th>
                <th scope="col" className={th}>SKU</th>
                <th scope="col" className={th}>Local</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Saldo</th>
                <th scope="col" className={th}>Lote</th>
                <th scope="col" className={th}>Validade</th>
                <th scope="col" className={th}>Fabricação</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={7} texto="Nenhum lote com saldo." dica="Tire algum filtro ou escolha outra faixa de validade." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.sku}-${l.lote}-${l.validade}-${i}`} className={l.dias_para_vencer !== null && l.dias_para_vencer < 0 ? 'border-t bg-destructive/10' : 'border-t'}>
                  <td className="min-w-48 px-[10px] py-[5px]">{l.produto}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.sku}</td>
                  <td className="min-w-24 px-[10px] py-[5px]">{l.local}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{qtd(l.saldo, l.unidade)}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">{l.lote}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap" data-testid="rvl-validade">{l.validade}<SeloDaValidade dias={l.dias_para_vencer} /></td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.fabricacao === '--' ? '—' : l.fabricacao}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={3} className="px-[10px] py-[7px] text-left">Total desta página</th>
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums" data-testid="rvl-rodape-saldo">
                  {rodape.por_unidade.map(r => qtd(r.saldo, r.unidade)).join(', ') || '0'}
                </td>
                <td colSpan={3} />
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

ValidadeIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ValidadeIndex;
