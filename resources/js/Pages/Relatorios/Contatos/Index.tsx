// Relatório Clientes e fornecedores (contact) · charter/casos ao lado.
// Não calcula valor: colunas, devido (ReportController::devidoDoContato, a mesma conta da Blade) e rodapé
// da página chegam prontos do controller (consultaContatos, a mesma consulta do DataTable), 25 por página.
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

type Opcao = { id: number | string; nome: string };
type Filtros = { customer_group_id: string; contact_type: string; location_id: string; contact_id: string; start_date: string; end_date: string; q?: string };
type CampoSelect = 'customer_group_id' | 'contact_type' | 'location_id';
type Coluna = 'compras' | 'devolucoes_compra' | 'vendas' | 'devolucoes_venda' | 'saldo_inicial_devido' | 'devido';
type Linha = { id: number; nome: string } & Record<Coluna, number>;
type Props = {
  linhas: Linha[];
  rodape: Record<Coluna, number>;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  grupos: Opcao[];
  locais: Opcao[];
  contatos: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';
const TIPOS: Opcao[] = [{ id: 'customer', nome: 'Clientes' }, { id: 'supplier', nome: 'Fornecedores' }];
const COLUNAS: [Coluna, string][] = [
  ['compras', 'Total de compras'], ['devolucoes_compra', 'Devoluções de compra'], ['vendas', 'Total de vendas'],
  ['devolucoes_venda', 'Devoluções de venda'], ['saldo_inicial_devido', 'Saldo inicial devido'], ['devido', 'Total devido'],
];

function ContatosIndex({ linhas, rodape, paginacao, filtros, grupos, locais, contatos, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/customer-supplier', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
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
        <PageHeader title="Clientes e fornecedores" subtitle="Por contato: quanto comprou, devolveu, quanto vendemos e o que ainda está devido" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {filtro('Grupo de clientes', 'Todos os grupos', grupos, 'customer_group_id')}
          {filtro('Tipo de contato', 'Todos', TIPOS, 'contact_type')}
          {filtro('Loja', 'Todas as lojas', locais, 'location_id')}
          <SeletorComBusca rotulo="Contato" todos="Todos os contatos" opcoes={contatos} valor={filtros.contact_id} escolher={contact_id => navegar({ contact_id })} />
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} />
          <RelatoriosBusca rotulo="Buscar contato" dica="Nome ou razão social" valor={filtros.q} buscar={q => navegar({ q })} />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/customer-supplier" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Clientes e fornecedores, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Contato</th>
                {COLUNAS.map(([c, r]) => <th key={c} scope="col" className="px-[10px] py-[7px] text-right font-semibold whitespace-nowrap">{r}</th>)}
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={1 + COLUNAS.length} texto="Nenhum contato com movimento no período." />
              ) : linhas.map(l => (
                <tr key={l.id} className="border-t">
                  <td className="min-w-44 px-[10px] py-[5px]"><a href={`/contacts/${l.id}`} className="text-primary underline-offset-2 hover:underline" title={`Abrir a ficha de ${l.nome}`}>{l.nome}</a></td>
                  {COLUNAS.map(([c]) => <td key={c} className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(l[c])}</td>)}
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" className="px-[10px] py-[7px] text-left">Total desta página</th>
                {COLUNAS.map(([c]) => <td key={c} className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap" data-testid={`ct-rodape-${c}`}>{dinheiro(rodape[c] ?? 0)}</td>)}
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

ContatosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ContatosIndex;
