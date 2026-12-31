// @memcofre
//   tela: /purchases
//   module: Purchase (raiz UltimatePOS, não Modules/)
//   tipo: LIST (MWART migracao-blade-react piloto)
//   stories: piloto skill migracao-blade-react v0.1.0
//   rules: R-PUR-001 (multi-tenant business_id), R-PUR-002 (permitted_locations)
//   adrs: 0141 (skill migracao), 0104 (MWART), 0093 (Tier 0), 0110 (Cockpit V2)
//
// Origem: protótipo Cowork "Compras" (prototipo-ui/cowork/Wagner/legado/compras/visual-source.html (MORTO 2026-08-13 — sem fonte no repo)).
// Snapshot paridade: memory/mwart-inventory/purchase/index.snapshot.md
// Persona: Wagner/Maiara — compras escritório, lista densa, ações rápidas inline.
// Tokens: stone (neutro), emerald (paid/received), rose (overdue/cancel), amber (partial/pending), accent (status badges).

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { router } from '@inertiajs/react';
import { useState, useMemo, useRef, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Plus, Eye, Edit, Trash2, Printer, FileText, Barcode, X, Undo2 } from 'lucide-react';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { useAtalhoBusca } from '@/Hooks/useAtalhoBusca';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { ajustarIntervalo } from '@/Pages/Relatorios/_shared/periodo';
import DataDoFiltro from './_components/DataDoFiltro';

// ---------- Tipos ----------

type PurchaseStatus = 'received' | 'pending' | 'ordered';
type PaymentStatus = 'paid' | 'due' | 'partial' | 'overdue';

interface PurchaseRow {
  id: number;
  ref_no: string;
  transaction_date: string; // ISO yyyy-mm-dd HH:mm:ss
  location_name: string;
  supplier_name: string;
  supplier_business_name: string | null;
  status: PurchaseStatus;
  payment_status: PaymentStatus;
  final_total: number | null;
  amount_paid: number | null;
  payment_due: number | null;
  added_by_name: string;
  return_exists: boolean;
  return_due: number | null;
  document: string | null;
  /** Onda 5 (Devolução V3.2): recebida e com algum item com saldo para devolver ao fornecedor. */
  pode_devolver?: boolean;
}

interface Filters {
  location_id: string;
  supplier_id: string;
  status: string;
  payment_status: string;
  start_date: string;
  end_date: string;
}

interface Option {
  id: number | string;
  label: string;
}

interface Permissions {
  view: boolean;
  /** A impressão traz os preços: some para quem não os vê. */
  print?: boolean;
  create: boolean;
  update: boolean;
  delete: boolean;
  update_status: boolean;
  payments: boolean;
}

interface Props {
  rows: PurchaseRow[];
  /** Quantas compras atendem aos filtros; passa de `rows` quando a lista chega ao limite. */
  total: number;
  filters: Filters;
  business_locations: Option[];
  suppliers: Option[];
  order_statuses: Option[];
  permissions: Permissions;
}

// ---------- Helpers ----------

/** Nulo = o servidor não manda o valor a quem não vê preço de compra (UC-EST-91). */
const brl = (v: number | null) =>
  v === null ? '—' : new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

const inteiro = (v: number) => v.toLocaleString('pt-BR');

const formatDateTime = (v: string) => {
  if (!v) return '—';
  const d = new Date(v.replace(' ', 'T'));
  return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
};

const STATUS_PILL: Record<PurchaseStatus, string> = {
  received: 'bg-success-soft text-success-fg border-success/20',
  pending: 'bg-warning-soft text-warning-fg border-warning/20',
  // neutro, como o kind `documento` do StatusBadge pinta `ordered` (sai o blue-* cru)
  ordered: 'bg-muted text-muted-foreground border-border',
};

const STATUS_LABEL: Record<PurchaseStatus, string> = {
  received: 'Recebido',
  pending: 'Pendente',
  ordered: 'Solicitado',
};

const PAYMENT_PILL: Record<PaymentStatus, string> = {
  paid: 'bg-success-soft text-success-fg border-success/20',
  due: 'bg-muted text-foreground border-border',
  partial: 'bg-warning-soft text-warning-fg border-warning/20',
  overdue: 'bg-destructive-soft text-destructive-fg border-destructive/20',
};

const PAYMENT_LABEL: Record<PaymentStatus, string> = {
  paid: 'Pago',
  due: 'Em aberto',
  partial: 'Parcial',
  overdue: 'Vencido',
};

// ---------- Componentes ----------

function StatusPill({ s }: { s: PurchaseStatus }) {
  return (
    <span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${STATUS_PILL[s]}`}>
      {STATUS_LABEL[s]}
    </span>
  );
}

function PaymentPill({ s }: { s: PaymentStatus }) {
  return (
    <span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${PAYMENT_PILL[s]}`}>
      {PAYMENT_LABEL[s]}
    </span>
  );
}

// ---------- Página principal ----------

function PurchaseIndex({ rows, total, filters, business_locations, suppliers, order_statuses, permissions }: Props) {
  const [busca, setBusca] = useState('');
  const buscaRef = useRef<HTMLInputElement>(null);
  useAtalhoBusca(buscaRef);

  const aplicar = (patch: Partial<Filters>) => {
    // D-14: partial reload — só re-busca o que muda com filtro.
    // business_locations/suppliers/order_statuses são closures no controller
    // (por business) — nem rodam query no partial reload.
    router.get('/purchases', { ...filters, ...patch }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['rows', 'total', 'filters'],
    });
  };
  const mudarData = (lado: 'inicio' | 'fim', v: string) => {
    const r = ajustarIntervalo(lado === 'inicio' ? v : filters.start_date, lado === 'fim' ? v : filters.end_date, lado);
    aplicar({ start_date: r.inicio, end_date: r.fim });
  };
  // UC-PURIDX-11: a lista tem limite; sem dizer, quem não acha a compra conclui que ela não existe.
  const faltam = total > rows.length;

  const rowsFiltradas = useMemo(() => {
    if (!busca) return rows;
    const q = busca.toLowerCase();
    return rows.filter(r =>
      r.ref_no.toLowerCase().includes(q) ||
      r.supplier_name.toLowerCase().includes(q) ||
      (r.supplier_business_name ?? '').toLowerCase().includes(q)
    );
  }, [rows, busca]);

  const onView = (id: number) => router.visit(`/purchases/${id}`);
  const onEdit = (id: number) => router.visit(`/purchases/${id}/edit`);
  // Confirmação destrutiva pelo AlertDialog do DS (foco preso, Esc cancela, texto do impacto),
  // mesmo padrão de StockAdjustment/Index e StockTransfer/Index. A exclusão continua exigindo
  // confirmação explícita e saindo por `router.delete` (charter, Anti-hooks).
  const [alvoExclusao, setAlvoExclusao] = useState<PurchaseRow | null>(null);
  const onDelete = (r: PurchaseRow) => setAlvoExclusao(r);
  const confirmarExclusao = () => {
    if (!alvoExclusao) return;
    router.delete(`/purchases/${alvoExclusao.id}`, { preserveScroll: true });
    setAlvoExclusao(null);
  };

  // UC-PURIDX-07: qualquer filtro ligado (servidor ou busca local) liga o "Limpar filtros".
  const filtroServidor = Boolean(
    filters.location_id || filters.supplier_id || filters.status
      || filters.payment_status || filters.start_date || filters.end_date,
  );
  const temFiltro = Boolean(busca) || filtroServidor;
  const limparFiltros = () => {
    setBusca('');
    if (filtroServidor) {
      aplicar({ location_id: '', supplier_id: '', status: '', payment_status: '', start_date: '', end_date: '' });
    }
  };

  return (
    <>
      {/* Header canon (@/Components/PageHeader, ADR 0189/0190 · ADR 0409): migrado ao tocar a tela,
          mesmo mapeamento de Purchase/Show e das listas de Estoque (icon→leading, description→subtitle,
          action→actions). */}
      <PageHeader
        leading={<Icon name="shopping-cart" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Compras"
        subtitle={faltam && !busca
          ? `${inteiro(rows.length)} de ${inteiro(total)} compras`
          : `${rowsFiltradas.length} ${rowsFiltradas.length === 1 ? 'compra' : 'compras'}`}
        actions={permissions.create && (
          <Button size="sm" onClick={() => router.visit('/purchases/create')}>
            <Plus className="h-4 w-4 mr-1" /> Nova compra
          </Button>
        )}
      />

      <div className="px-6 pb-8">
      {/* Filtros sticky */}
      <Card className="mt-4 py-2 sticky top-14 z-10">
        <CardContent className="p-3 flex flex-wrap items-center gap-2">
          <Select value={filters.location_id || '__none__'}
                  onValueChange={(v) => aplicar({ location_id: v === '__none__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Filial" className="text-[12.5px]">
              <SelectValue placeholder="Todas as filiais" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__none__">Todas as filiais</SelectItem>
              {business_locations.map(l => <SafeSelectItem key={l.id} value={String(l.id ?? '')}>{l.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>

          <Select value={filters.supplier_id || '__none__'}
                  onValueChange={(v) => aplicar({ supplier_id: v === '__none__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Fornecedor" className="text-[12.5px]">
              <SelectValue placeholder="Todos os fornecedores" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__none__">Todos os fornecedores</SelectItem>
              {suppliers.map(s => <SafeSelectItem key={s.id} value={String(s.id ?? '')}>{s.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>

          <Select value={filters.status || '__none__'}
                  onValueChange={(v) => aplicar({ status: v === '__none__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Status" className="text-[12.5px]">
              <SelectValue placeholder="Todos os status" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__none__">Todos os status</SelectItem>
              {order_statuses.map(s => <SafeSelectItem key={s.id} value={String(s.id ?? '')}>{s.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>

          <Select value={filters.payment_status || '__none__'}
                  onValueChange={(v) => aplicar({ payment_status: v === '__none__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Pagamento" className="text-[12.5px]">
              <SelectValue placeholder="Pagamento (todos)" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__none__">Pagamento (todos)</SelectItem>
              <SelectItem value="paid">Pago</SelectItem>
              <SelectItem value="due">Em aberto</SelectItem>
              <SelectItem value="partial">Parcial</SelectItem>
              <SelectItem value="overdue">Vencido</SelectItem>
            </SelectContent>
          </Select>

          <DataDoFiltro rotulo="Data inicial" valor={filters.start_date} onMudar={(v) => mudarData('inicio', v)} />
          <DataDoFiltro rotulo="Data final" valor={filters.end_date} onMudar={(v) => mudarData('fim', v)} />

          {temFiltro && (
            <Button size="sm" variant="ghost" className="h-8 text-[12.5px]" onClick={limparFiltros}>
              <X className="h-3.5 w-3.5 mr-1" aria-hidden="true" /> Limpar filtros
            </Button>
          )}

          <div className="relative ml-auto">
            <Input
              ref={buscaRef}
              placeholder="Buscar ref / fornecedor…"
              aria-label="Buscar na lista"
              aria-keyshortcuts="/"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Escape') setBusca(''); }}
              className="h-8 w-[220px] text-[12.5px]"
              // padding em style: `.cw-input` declara padding fora de @layer e venceria `pr-7`
              // (§5 2026-10-14, mesmo mecanismo do bundle × utilitário).
              style={{ paddingRight: 28, width: 220 }}
            />
            <kbd className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border border-border px-1 text-[10px] text-muted-foreground" aria-hidden="true">/</kbd>
          </div>
        </CardContent>
      </Card>

      {faltam && (
        <Alert role="status" className="mt-3" data-contract="limite-da-lista">
          <AlertDescription>
            Mostrando as {inteiro(rows.length)} compras mais recentes de {inteiro(total)}. Para ver as outras, filtre por
            data, fornecedor ou filial. A busca procura só entre as {inteiro(rows.length)} mostradas.
          </AlertDescription>
        </Alert>
      )}

      {/* Tabela */}
      <Card className="mt-3 py-0 overflow-hidden">
        <CardContent className="p-0 overflow-x-auto">
          <table className="w-full min-w-[1000px] border-collapse">
            <caption className="sr-only">Compras</caption>
            <thead>
              <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border bg-muted/40">
                <th scope="col" className="pl-4 pr-2 py-2 text-left font-medium">Data</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Ref. Nº</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Filial</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Fornecedor</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Status</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Pagamento</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Total</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">A pagar</th>
                <th scope="col" className="pl-2 pr-4 py-2 w-[140px] text-right font-medium">Ações</th>
              </tr>
            </thead>
            <tbody>
              {rowsFiltradas.map(r => (
                <tr key={r.id} className="h-11 text-[13px] border-b border-border hover:bg-muted/60">
                  <td className="pl-4 pr-2 tabular-nums">{formatDateTime(r.transaction_date)}</td>
                  <td className="px-2 font-medium text-foreground">
                    {r.ref_no}
                    {r.return_exists && <span className="ml-1 text-[10px] text-destructive">↶ devolução</span>}
                  </td>
                  <td className="px-2 text-foreground">{r.location_name}</td>
                  <td className="px-2 text-foreground">
                    {r.supplier_business_name && <span className="block text-[11px] text-muted-foreground">{r.supplier_business_name}</span>}
                    {r.supplier_name}
                  </td>
                  <td className="px-2"><StatusPill s={r.status} /></td>
                  <td className="px-2"><PaymentPill s={r.payment_status} /></td>
                  <td className="px-2 text-right tabular-nums font-medium">{brl(r.final_total)}</td>
                  <td className="px-2 text-right tabular-nums">
                    <span className={(r.payment_due ?? 0) > 0 ? 'text-destructive-fg font-medium' : 'text-muted-foreground'}>
                      {brl(r.payment_due)}
                    </span>
                    {/* O valor devolvido não sai sozinho do "A pagar": sem este aviso, quem paga pela lista paga a mais. */}
                    {(r.return_due ?? 0) > 0.005 && (r.payment_due ?? 0) > 0.005 && (
                      <span className="block text-[11px] text-muted-foreground" data-contract="devolucao-a-acertar">
                        devolução a acertar: {brl(r.return_due)}
                      </span>
                    )}
                  </td>
                  <td className="pl-2 pr-4 text-right">
                    <div className="inline-flex gap-1">
                      {permissions.view && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => onView(r.id)} title="Ver" aria-label={`Ver compra ${r.ref_no}`}>
                          <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                      {permissions.view && permissions.print !== false && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => window.open(`/purchases/print/${r.id}`, '_blank')} title="Imprimir" aria-label={`Imprimir compra ${r.ref_no}`}>
                          <Printer className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                      <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => window.open(`/labels/show?purchase_id=${r.id}`, '_blank')} title="Imprimir etiquetas" aria-label={`Imprimir etiquetas da compra ${r.ref_no}`}>
                        <Barcode className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      {permissions.update && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => onEdit(r.id)} title="Editar" aria-label={`Editar compra ${r.ref_no}`}>
                          <Edit className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                      {permissions.update && r.pode_devolver && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => { window.location.href = `/purchase-return/add/${r.id}`; }} title="Devolver ao fornecedor" aria-label={`Devolver ao fornecedor itens da compra ${r.ref_no}`}>
                          <Undo2 className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                      {permissions.delete && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0 text-destructive" onClick={() => onDelete(r)} title="Excluir" aria-label={`Excluir compra ${r.ref_no}`}>
                          <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {rowsFiltradas.length === 0 && (
                <tr>
                  <td colSpan={9} className="py-16">
                    <div className="flex flex-col items-center gap-3 text-center">
                      <FileText className="h-10 w-10 text-muted-foreground/50" aria-hidden="true" />
                      <div className="text-sm text-muted-foreground">
                        {temFiltro
                          ? 'Nenhuma compra com os filtros atuais.'
                          : 'Ainda não há compras registradas.'}
                      </div>
                      {temFiltro && (
                        <Button size="sm" variant="outline" onClick={limparFiltros}>Limpar filtros</Button>
                      )}
                      {permissions.create && !temFiltro && (
                        <Button size="sm" onClick={() => router.visit('/purchases/create')}>
                          + Registrar primeira compra
                        </Button>
                      )}
                    </div>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </CardContent>
      </Card>
      </div>

      <AlertDialog open={alvoExclusao !== null} onOpenChange={(aberto) => !aberto && setAlvoExclusao(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir compra?</AlertDialogTitle>
            <AlertDialogDescription>
              A compra {alvoExclusao?.ref_no} será excluída. Esta ação não pode ser desfeita.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={confirmarExclusao}
              variant="destructive"
            >
              Excluir
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

PurchaseIndex.layout = (page: ReactNode) => (
  <AppShellV2
    title="Compras"
    breadcrumbItems={[{ label: 'Compras' }]}
  >
    {page}
  </AppShellV2>
);

export default PurchaseIndex;
