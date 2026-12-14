// @memcofre
//   tela: /expenses
//   module: Financeiro
//   stories: US-MWART-016 (thread financeiro/13)
//   permissao: all_expense.access ou view_own_expense (o escopo vem do ExpenseController::consultaDespesas)
//
// Lista de despesas atrás da flag `useV2FinanceiroDespesas` (ExpenseController::FLAG_V2); desligada,
// `/expenses` segue na Blade `expense.index`. `?classico=1` força a Blade com a flag ligada.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/Financeiro/RUNBOOK-despesas.md
// Âncora de design: prototipo-ui/cowork/Wagner/financeiro-legado.jsx → telaDespesas()
//
// O rodapé soma SÓ a página visível, como a Blade (fnDrawCallback + sum_table_col): mudar isso
// é a decisão D-DESP-TOTAL, do [W]. Drawer e ações (US-MWART-017): Editar abre a edição existente;
// Excluir chama o mesmo `destroy`; pagamento fica na tela clássica (escrever valor aqui é decisão [W]).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import type { ColumnDef } from '@tanstack/react-table';
import { Grid, Inline, Stack } from '@/Components/layout';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import NovaDespesaSheet, { type OpcoesNova } from './_components/NovaDespesaSheet';

export interface Despesa {
  id: number; data: string; ref: string; estorno: boolean; recorrente: boolean; gerada_de: string | null; recorrencia: string;
  categoria: string | null; subcategoria: string | null; local: string | null; status: 'paid' | 'due' | 'partial' | string;
  imposto: string | null; total: number; devido: number; para: string; contato: string | null; nota: string | null;
  criado_por: string; documento: string | null;
}
type Lista = Record<string, string>;
type Opcoes = OpcoesNova;
type Filtros = Record<'location_id' | 'expense_for' | 'contact_id' | 'expense_category_id' | 'expense_sub_category_id' | 'payment_status' | 'start_date' | 'end_date', string>;
interface Props { filtros: Filtros; opcoes?: Opcoes; despesas?: PaginatorShape<Despesa>; pode: { add: boolean; edit: boolean; delete: boolean } }

/** Sentinela do Radix Select para "todos" (valor vazio não é permitido em SelectItem). */
const TODOS = '__todos';
const STATUS: Lista = { paid: 'Pago', due: 'Devido', partial: 'Parcial' };
const brl = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

function filtrar(filtros: Filtros, k: keyof Filtros, v: string) {
  router.get('/expenses', { ...filtros, [k]: v === TODOS ? '' : v }, {
    only: ['filtros', 'despesas'], preserveState: true, preserveScroll: true, replace: true,
  });
}

/** Limpar volta ao recorte padrão do servidor (mesmo `only`, sem tocar no que a lista soma). */
function limparFiltros() {
  router.get('/expenses', {}, { only: ['filtros', 'despesas'], preserveState: true, preserveScroll: true, replace: true });
}

function Filtro({ rotulo, k, filtros, opcoes }: { rotulo: string; k: keyof Filtros; filtros: Filtros; opcoes: Lista }) {
  return (
    <Stack gap={1} className="min-w-44">
      <label htmlFor={`desp-${k}`} className="text-xs text-muted-foreground">{rotulo}</label>
      <Select value={filtros[k] || TODOS} onValueChange={(v) => filtrar(filtros, k, v)}>
        <SelectTrigger id={`desp-${k}`}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value={TODOS}>Todos</SelectItem>
          {Object.entries(opcoes).filter(([id]) => id).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}
        </SelectContent>
      </Select>
    </Stack>
  );
}

const colunas: ColumnDef<Despesa>[] = [
  // Rótulos literais da Blade expense/index (os mesmos do protótipo financeiro-legado.jsx).
  { accessorKey: 'data', header: 'Data' },
  {
    accessorKey: 'ref', header: 'Nº de referência',
    cell: ({ row: { original: d } }) => (
      <Inline gap={1}>
        <span className="font-mono">{d.ref}</span>
        {d.recorrente && <Badge variant="outline">Recorrente</Badge>}
        {d.gerada_de && <Badge variant="outline" title={`Gerada de ${d.gerada_de}`}>Gerada</Badge>}
        {d.estorno && <Badge variant="secondary">Estorno</Badge>}
      </Inline>
    ),
  },
  { accessorKey: 'recorrencia', header: 'Detalhes de recorrência', cell: ({ getValue }) => getValue<string>() || 'não recorrente' },
  { accessorKey: 'categoria', header: 'Categoria de despesa' },
  { accessorKey: 'subcategoria', header: 'Subcategoria' },
  { accessorKey: 'local', header: 'Local' },
  { accessorKey: 'status', header: 'Status do pagamento', cell: ({ getValue }) => <Badge variant="outline">{STATUS[getValue<string>()] ?? getValue<string>()}</Badge> },
  { accessorKey: 'imposto', header: 'Imposto' },
  { accessorKey: 'total', header: 'Valor total', meta: { align: 'right', mono: true }, cell: ({ getValue }) => brl(getValue<number>()) },
  { accessorKey: 'devido', header: 'Valor devido', meta: { align: 'right', mono: true }, cell: ({ getValue }) => brl(getValue<number>()) },
  { accessorKey: 'para', header: 'Despesa para' },
  { accessorKey: 'contato', header: 'Contato' },
  { accessorKey: 'nota', header: 'Nota de despesas' },
  { accessorKey: 'criado_por', header: 'Adicionado por' },
];

function xsrf(): string {
  return decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Exclusão pelo MESMO `destroy` da Blade (apaga também pagamentos de caixa e AccountTransaction). */
async function excluirDespesa(id: number): Promise<{ success: boolean; msg?: string }> {
  try {
    const r = await fetch(`/expenses/${id}`, {
      method: 'DELETE',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf(), Accept: 'application/json' },
    });
    return r.ok ? await r.json() : { success: false };
  } catch {
    return { success: false };
  }
}

function Campo({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return (
    <Stack gap={0}>
      <span className="text-xs text-muted-foreground">{rotulo}</span>
      <span>{children || '—'}</span>
    </Stack>
  );
}

function FinanceiroDespesasIndex({ filtros, opcoes, despesas, pode }: Props) {
  const linhas = useMemo(() => despesas?.data ?? [], [despesas]);
  const [aberta, setAberta] = useState<Despesa | null>(null);
  const [confirmar, setConfirmar] = useState(false);
  const [aviso, setAviso] = useState('');
  const [avisoErro, setAvisoErro] = useState(false);
  const [excluindo, setExcluindo] = useState(false);
  const [nova, setNova] = useState(false);
  const temFiltro = Object.values(filtros).some((v) => v);

  async function excluir() {
    if (!aberta || excluindo) return;
    setExcluindo(true);
    const r = await excluirDespesa(aberta.id);
    setExcluindo(false);
    setConfirmar(false);
    if (r.success) {
      setAberta(null);
      setAvisoErro(false);
      setAviso(r.msg ?? 'Despesa excluída.');
      router.reload({ only: ['despesas'] });
    } else {
      setAvisoErro(true);
      setAviso(r.msg ?? 'Não foi possível excluir a despesa. Atualize a página e tente de novo; se continuar, exclua pela tela clássica.');
    }
  }
  // Rodapé = soma das linhas desta página, com o sinal que o servidor já aplicou (estorno negativo).
  const rodape = useMemo(() => ({
    total: linhas.reduce((a, d) => a + d.total, 0),
    devido: linhas.reduce((a, d) => a + d.devido, 0),
    status: Object.entries(linhas.reduce<Record<string, number>>((a, d) => ({ ...a, [d.status]: (a[d.status] ?? 0) + 1 }), {}))
      .map(([s, n]) => `${STATUS[s] ?? s}: ${n}`).join(' · '),
  }), [linhas]);

  return (
    <div className="fin-curadoria">
      <div data-contract="cabecalho">
        <PageHeader title="Despesas" subtitle={<>Lançamentos de despesa e estorno, com o que falta pagar</>}
          below={<FinanceiroAbas active="despesas" />}
        >
          <Inline className="ml-auto flex-shrink-0">
            {pode.add && opcoes && <PageHeaderPrimary label="Nova despesa" onClick={() => setNova(true)} />}
          </Inline>
        </PageHeader>
      </div>

      <Stack gap={4} className="px-6 pt-4">
        <Deferred data="opcoes" fallback={<p role="status" className="text-sm text-muted-foreground">Carregando filtros…</p>}>
          <Inline data-contract="filtros" wrap gap={3}>
            {opcoes && <>
              <Filtro rotulo="Local" k="location_id" filtros={filtros} opcoes={opcoes.locais} />
              <Filtro rotulo="Despesa para" k="expense_for" filtros={filtros} opcoes={opcoes.usuarios} />
              <Filtro rotulo="Contato" k="contact_id" filtros={filtros} opcoes={opcoes.contatos} />
              <Filtro rotulo="Categoria" k="expense_category_id" filtros={filtros} opcoes={opcoes.categorias} />
              <Filtro rotulo="Subcategoria" k="expense_sub_category_id" filtros={filtros} opcoes={opcoes.subcategorias} />
              <Filtro rotulo="Pagamento" k="payment_status" filtros={filtros} opcoes={STATUS} />
            </>}
            {(['start_date', 'end_date'] as const).map((k) => (
              <Stack key={k} gap={1}>
                <label htmlFor={`desp-${k}`} className="text-xs text-muted-foreground">{k === 'start_date' ? 'De' : 'Até'}</label>
                <Input id={`desp-${k}`} type="date" value={filtros[k]} onChange={(e) => e.target.value && filtrar(filtros, k, e.target.value)} />
              </Stack>
            ))}
            {temFiltro && (
              <Button type="button" variant="ghost" size="sm" className="self-end" onClick={limparFiltros}>
                Limpar filtros
              </Button>
            )}
          </Inline>
        </Deferred>

        <Deferred data="despesas" fallback={<p role="status" className="py-6 text-sm text-muted-foreground">Carregando despesas…</p>}>
          <Stack gap={2} data-contract="lista">
            {aviso && (
              <p role={avisoErro ? 'alert' : 'status'} className={`text-sm ${avisoErro ? 'text-destructive' : 'text-muted-foreground'}`}>
                {aviso}
              </p>
            )}
            <DataTable columns={colunas} data={linhas} pagination={despesas} caption="Despesas do período"
              rowKey={(d) => d.id} onRowClick={setAberta} emptyMessage={temFiltro ? 'Nenhuma despesa com esses filtros. Use "Limpar filtros" para ver todas.' : 'Nenhuma despesa no período.'} />
            <Inline data-contract="rodape" gap={4} justify="end" className="text-sm">
              <span>{rodape.status || '—'}</span>
              <span>Total desta página: <b className="font-mono">{brl(rodape.total)}</b></span>
              <span>Devido desta página: <b className="font-mono">{brl(rodape.devido)}</b></span>
            </Inline>
          </Stack>
        </Deferred>
      </Stack>

      <Sheet open={!!aberta} onOpenChange={(v) => !v && setAberta(null)}>
        <SheetContent data-contract="drawer" className="w-full overflow-y-auto p-0 sm:max-w-[760px]">
          <header className="os-drawer-head">
            <div className="os-drawer-head-l">
              <SheetTitle asChild><h2 className="m-0 font-mono">{aberta?.ref}</h2></SheetTitle>
              <SheetDescription asChild><p>{aberta?.estorno ? 'Estorno de despesa' : 'Despesa'} · {aberta?.data}</p></SheetDescription>
            </div>
          </header>
          {aberta && (
            <Stack gap={4} className="p-5 text-sm">
              <Grid cols={2} gap={3}>
                <Campo rotulo="Total">{brl(aberta.total)}</Campo>
                <Campo rotulo="Devido">{brl(aberta.devido)}</Campo>
                <Campo rotulo="Pagamento">{STATUS[aberta.status] ?? aberta.status}</Campo>
                <Campo rotulo="Imposto">{aberta.imposto}</Campo>
                <Campo rotulo="Categoria">{aberta.categoria}</Campo>
                <Campo rotulo="Subcategoria">{aberta.subcategoria}</Campo>
                <Campo rotulo="Local">{aberta.local}</Campo>
                <Campo rotulo="Despesa para">{aberta.para}</Campo>
                <Campo rotulo="Contato">{aberta.contato}</Campo>
                <Campo rotulo="Criado por">{aberta.criado_por}</Campo>
                {aberta.gerada_de && <Campo rotulo="Gerada pela recorrência de">{aberta.gerada_de}</Campo>}
              </Grid>
              <Campo rotulo="Nota">{aberta.nota}</Campo>
              <p className="text-xs text-muted-foreground">
                Pagamento ({aberta.status !== 'paid' ? 'adicionar e ' : ''}ver) continua na tela clássica.
              </p>
              <Inline data-contract="drawer-acoes" wrap gap={2} className="border-t pt-4">
                {pode.edit && <Button asChild variant="outline"><a href={`/expenses/${aberta.id}/edit`}>Editar</a></Button>}
                {aberta.documento && <Button asChild variant="outline"><a href={`/uploads/documents/${aberta.documento}`} download>Baixar documento</a></Button>}
                <Button asChild variant="outline"><a href="/expenses?classico=1">Pagamento na tela clássica</a></Button>
                {pode.delete && <Button variant="destructive" className="ml-auto" onClick={() => setConfirmar(true)}>Excluir</Button>}
              </Inline>
            </Stack>
          )}
        </SheetContent>
      </Sheet>

      {opcoes && (
        <NovaDespesaSheet aberta={nova} fechar={() => setNova(false)} opcoes={opcoes}
          gravou={(msg) => { setNova(false); setAviso(msg); router.reload({ only: ['despesas'] }); }} />
      )}

      <AlertDialog open={confirmar} onOpenChange={setConfirmar}>
        <AlertDialogContent data-contract="confirm-excluir">
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir {aberta?.ref}?</AlertDialogTitle>
            <AlertDialogDescription>Os pagamentos de caixa e os lançamentos de conta desta despesa saem junto. Não dá para desfazer.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={excluindo}>Cancelar</AlertDialogCancel>
            <AlertDialogAction variant="destructive" disabled={excluindo} aria-busy={excluindo || undefined}
              onClick={(e) => { e.preventDefault(); void excluir(); }}>
              {excluindo ? 'Excluindo…' : 'Excluir despesa'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

FinanceiroDespesasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default FinanceiroDespesasIndex;
