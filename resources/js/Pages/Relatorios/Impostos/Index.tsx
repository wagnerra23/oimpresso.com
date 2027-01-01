// Relatório de impostos: notas emitidas e de compra (do XML) e, como histórico, as três abas do imposto antigo · charter/casos ao lado.
// Não calcula imposto: cada coluna de alíquota chega pronta do controller (impostoPorAliquota, a mesma conta da coluna
// do DataTable da Blade), 25 por página no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { SeletorComBusca } from '../_shared/SeletorComBusca';

type Tipo = 'nota_saida' | 'nota_entrada' | 'purchase' | 'sell' | 'expense';
type Opcao = { id: number; nome: string };
type Filtros = { location_id: string; contact_id: string; start_date: string; end_date: string };
type Linha = {
  data: string; referencia: string; contato: string; documento: string; total: number; pagamento: string;
  desconto: number; desconto_tipo: string; impostos: Record<string, number>; aviso?: string;
};
type Props = {
  tipo: Tipo;
  resumo: { diferenca: number } | null;
  aliquotas: { id: string; nome: string }[];
  linhas: Linha[];
  rodape: { total: number; impostos: Record<string, number> };
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  locais: Opcao[];
  contatos: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';
type AbaImposto = { valor: Tipo; nome: string; referencia: string; contato: string };
// Tupla não-vazia: ABAS[0] é sempre uma aba (o fallback do find não fica 'possivelmente undefined').
const ABAS: [AbaImposto, ...AbaImposto[]] = [
  { valor: 'nota_saida', nome: 'Notas emitidas', referencia: 'Nota', contato: 'Cliente' },
  { valor: 'nota_entrada', nome: 'Notas de compra', referencia: 'Nota', contato: 'Fornecedor' },
  { valor: 'purchase', nome: 'Imposto antigo: compras', referencia: 'Ref.', contato: 'Fornecedor' },
  { valor: 'sell', nome: 'Imposto antigo: vendas', referencia: 'Nº da venda', contato: 'Cliente' },
  { valor: 'expense', nome: 'Imposto antigo: despesas', referencia: 'Ref.', contato: '' },
];

function RelatorioImpostosIndex({ tipo, resumo, aliquotas, linhas, rodape, paginacao, filtros, locais, contatos, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;
  const aba = ABAS.find(a => a.valor === tipo) ?? ABAS[0];
  const comContato = aba.contato !== '';
  const dasNotas = tipo === 'nota_saida' || tipo === 'nota_entrada';
  // Como a coluna da Blade: percentual com "%", fixo em moeda.
  const desconto = (l: Linha) => (l.desconto_tipo === 'percentage' ? `${formatDecimalPtBR(Number(l.desconto), 2)}%` : dinheiro(l.desconto));

  const navegar = (mudanca: Partial<Filtros> & { page?: number; tipo?: Tipo }) =>
    router.get('/reports/tax-details', { tela: 'nova', tipo, ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true,
    });

  const seletor = (rotulo: string, todos: string, opcoes: Opcao[], campo: 'location_id') => (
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

  const th = 'px-[10px] py-[7px] font-semibold';
  const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';
  const colunasFixas = dasNotas || !comContato ? 5 : 7;

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Relatório de impostos" subtitle="O imposto das notas emitidas e das notas de compra" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* As abas à vista (antes escondidas num select "Aba"): a atual fica marcada. */}
        <SubNav
          ariaLabel="Tipo de imposto"
          value={tipo}
          onChange={v => v !== tipo && navegar({ tipo: v as Tipo })}
          items={ABAS.map(a => ({ value: a.valor, label: a.nome, testId: `aba-${a.valor}` }))}
        />
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {seletor('Loja', 'Todas as lojas', locais, 'location_id')}
          <SeletorComBusca rotulo="Contato" todos="Todos os contatos" opcoes={contatos} valor={filtros.contact_id} escolher={contact_id => navegar({ contact_id })} />
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
        </Inline>

        {/* O topo da Blade: imposto de saída menos imposto de entrada (e despesas), calculado no servidor. */}
        {resumo ? <div data-contract="resumo" className="rounded-lg border bg-card px-4 py-3">
          <p className="text-sm text-muted-foreground">Imposto de saída menos imposto de entrada</p>
          <p className="font-mono text-xl font-semibold tabular-nums" data-testid="rim-resumo-diferenca">{dinheiro(resumo.diferenca)}</p>
        </div> : null}

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/tax-details" classica="/reports/tax-report" filtros={{ tipo, ...filtros }} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">{aba.nome}, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={`${th} text-left`}>Data</th>
                <th scope="col" className={`${th} text-left`}>{aba.referencia}</th>
                {comContato ? <th scope="col" className={`${th} text-left`}>{aba.contato}</th> : null}
                <th scope="col" className={`${th} text-left whitespace-nowrap`}>CPF/CNPJ</th>
                <th scope="col" className={`${th} text-right`}>Total</th>
                {dasNotas ? null : <th scope="col" className={`${th} text-left`}>Pagamento</th>}
                {comContato && !dasNotas ? <th scope="col" className={`${th} text-right`}>Desconto</th> : null}
                {aliquotas.map(a => <th key={a.id} scope="col" className={`${th} text-right whitespace-nowrap`}>{a.nome}</th>)}
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={colunasFixas + aliquotas.length} texto={dasNotas ? 'Nenhuma nota no período.' : 'Nenhuma transação com imposto no período.'} />
              ) : linhas.map((l, i) => (
                <tr key={`${l.referencia}-${i}`} className="border-t">
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.data}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs">{l.referencia}</td>
                  {comContato ? <td className="min-w-48 px-[10px] py-[5px]">{l.contato}{l.aviso ? <span className="block text-xs text-muted-foreground">{l.aviso}</span> : null}</td> : null}
                  <td className="px-[10px] py-[5px] font-mono text-xs">{l.documento}</td>
                  <td className={num}>{dinheiro(l.total)}</td>
                  {dasNotas ? null : <td className="min-w-40 px-[10px] py-[5px]">{l.pagamento}</td>}
                  {comContato && !dasNotas ? <td className={num}>{desconto(l)}</td> : null}
                  {/* Como a Blade: célula vazia quando a alíquota não tem imposto na transação. */}
                  {aliquotas.map(a => <td key={a.id} className={num}>{(l.impostos[a.id] ?? 0) > 0 ? dinheiro(l.impostos[a.id] ?? 0) : ''}</td>)}
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={comContato ? 4 : 3} className="px-[10px] py-[7px] text-left">Total desta página</th>
                <td className={num} data-testid="rim-rodape-total">{dinheiro(rodape.total)}</td>
                {dasNotas ? null : <td colSpan={comContato ? 2 : 1} />}
                {aliquotas.map(a => <td key={a.id} className={num}>{dinheiro(rodape.impostos[a.id] ?? 0)}</td>)}
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

RelatorioImpostosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default RelatorioImpostosIndex;
