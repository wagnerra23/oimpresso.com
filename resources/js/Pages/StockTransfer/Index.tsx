// @memcofre
//   tela: /stock-transfers
//   module: Inventory / StockTransfer (raiz UltimatePOS)
//   tipo: LIST (MWART Wave2 B5)
//   rules: R-XFER-001 (Tier 0), R-XFER-002 (ownership), R-XFER-003 (status), R-XFER-004 (origem ≠ destino)
//   adrs: 0104, 0093, 0114, 0149
//
// Runbook: memory/requisitos/Inventory/RUNBOOK-stock-transfer-index.md
// Charter: ./Index.charter.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { router } from '@inertiajs/react';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { toast } from 'sonner';
import { useMemo, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { useAtalhoBusca } from '@/Hooks/useAtalhoBusca';
import StatusBadge from '@/Components/shared/StatusBadge';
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
import { Plus, Eye, Pencil, Trash2, Printer, ArrowRight, Truck, FileText, X } from 'lucide-react';
import DetalheTransferenciaDialog from './_components/DetalheTransferenciaDialog';

// ---------- Tipos ----------

type TransferStatus = 'pending' | 'in_transit' | 'completed' | 'final';

interface TransferRow {
  id: number;
  ref_no: string;
  transaction_date: string;
  location_from: string;
  location_to: string;
  status: TransferStatus;
  shipping_charges: number;
  final_total: number | null; // nulo: a empresa esconde o custo de quem não vê preço de compra
  additional_notes: string | null;
  /** Peça em trânsito fora do saldo: a origem já baixou, o destino ainda não somou (UC-VLOJ-744). */
  saiu_da_origem?: boolean;
}

interface Filters {
  location_id: string;
  status: string;
  start_date: string;
  end_date: string;
}

interface Permissions {
  view: boolean;
  create: boolean;
  update: boolean;
  delete: boolean;
  view_purchase_price: boolean;
}

interface Option {
  id: number | string;
  label: string;
}

interface Props {
  rows: TransferRow[];
  filters: Filters;
  business_locations: Option[];
  statuses: Record<string, string>;
  permissions: Permissions;
}

// ---------- Helpers ----------

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

const formatDateTime = (v: string) => {
  if (!v) return '—';
  const d = new Date(v.replace(' ', 'T'));
  return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
};

const STATUS_LABEL_DEFAULT: Record<TransferStatus, string> = {
  pending: 'Pendente',
  in_transit: 'Em trânsito',
  completed: 'Concluída',
  final: 'Concluída',
};

// ---------- Componente ----------

function StockTransferIndex({ rows, filters, business_locations, statuses, permissions }: Props) {
  const [busca, setBusca] = useState('');
  const buscaRef = useRef<HTMLInputElement>(null);
  useAtalhoBusca(buscaRef);

  // UC-TRIDX-05: qualquer filtro ligado (servidor ou busca local) liga o "Limpar filtros".
  const temFiltro = Boolean(busca || filters.location_id || filters.status || filters.start_date || filters.end_date);
  const limparFiltros = () => {
    setBusca('');
    if (filters.location_id || filters.status || filters.start_date || filters.end_date) {
      aplicar({ location_id: '', status: '', start_date: '', end_date: '' });
    }
  };

  const aplicar = (patch: Partial<Filters>) => {
    // D-14: partial reload — só re-busca o que muda com filtro.
    // business_locations é closure no controller; statuses é estático por request.
    router.get('/stock-transfers', { ...filters, ...patch }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['rows', 'filters'],
    });
  };

  const rowsFiltradas = useMemo(() => {
    if (!busca) return rows;
    const q = busca.toLowerCase();
    return rows.filter(r =>
      r.ref_no.toLowerCase().includes(q) ||
      r.location_from.toLowerCase().includes(q) ||
      r.location_to.toLowerCase().includes(q)
    );
  }, [rows, busca]);

  const labelStatus = (s: TransferStatus) => statuses[s] ?? STATUS_LABEL_DEFAULT[s];

  /**
   * R-XFER-003 do charter ("status final só após `completed` — estoque movido") +
   * UC-INV-02 de `Estoque/Movimentacao.casos.md` ("só status terminal `final`/`received`
   * mexe saldo").
   *
   * Medido nos 3 sites do `StockTransferController`, e não inferido do nome do status:
   *  - `updateStatus()` só chama `decreaseProductQuantity` (origem) + `updateProductQuantity`
   *    (destino) dentro do `if ($status == 'completed' ...)`;
   *  - no fim dele o registro vira `final` (venda) + `received` (compra) — os dois terminais
   *    que o UC-INV-02 nomeia;
   *  - `indexInertia()` devolve `final` para a tela JÁ como `completed`.
   *
   * Logo `completed` aqui é o alias de UI do terminal do banco, e é o único valor que a
   * tela pode receber tendo o saldo movido. `final` fica no teste por completude do tipo.
   */
  const mexeuNoSaldo = (s: TransferStatus) => s === 'completed' || s === 'final';

  // A rota é `stock-transfers/print/{id}` e responde JSON com o recibo em HTML (o mesmo da
  // Blade, `stock_transfer.print`). Abrir `/stock-transfers/{id}/print` numa aba dava 404.
  // `printSaleReceipt` já busca esse JSON e imprime o HTML com o CSS do recibo.
  const imprimir = async (r: TransferRow) => {
    try {
      await printSaleReceipt({ printUrl: `/stock-transfers/print/${r.id}`, invoiceNo: r.ref_no });
    } catch {
      toast.error('Não foi possível gerar a impressão desta transferência.');
    }
  };

  // Confirmação destrutiva pelo DS. O `confirm()` nativo não respeita o tema, não é
  // estilizável e não tem foco/ARIA gerenciados. Padrão imitado de
  // Essentials/Holidays/Index.tsx, que já usa AlertDialog para o mesmo ato (ADR 0011).
  const [alvoExclusao, setAlvoExclusao] = useState<TransferRow | null>(null);
  const [verId, setVerId] = useState<number | null>(null);

  const confirmarExclusao = () => {
    if (!alvoExclusao) return;
    router.delete(`/stock-transfers/${alvoExclusao.id}`, { preserveScroll: true });
    setAlvoExclusao(null);
  };

  return (
    <>
      {/* Header canon (@/Components/PageHeader, ADR 0189/0190 · ADR 0409): migrado ao tocar a tela
          para o "Ver" abrir o detalhe. Mesmo mapeamento do Repair (#8531). */}
      <div data-contract="est-tr-cabecalho">
        <PageHeader
          leading={<Icon name="truck" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
          title="Transferências de estoque"
          subtitle={`${rowsFiltradas.length} ${rowsFiltradas.length === 1 ? 'transferência' : 'transferências'}`}
          actions={permissions.create && (
            <Button size="sm" onClick={() => router.visit('/stock-transfers/create')}>
              <Plus className="h-4 w-4 mr-1" /> Nova transferência
            </Button>
          )}
        />
      </div>

      <Card className="mt-4 sticky top-14 z-10" data-contract="est-tr-toolbar">
        <CardContent className="p-3 flex flex-wrap items-center gap-2">
          {/* Select do DS (sentinela `__todos__`, nunca value="" — §5 2026-06-29) no lugar dos
              <select> nativos: tema, foco e teclado iguais às outras listas (Purchase/Index). */}
          <Select value={filters.location_id ? String(filters.location_id) : '__todos__'}
                  onValueChange={(v) => aplicar({ location_id: v === '__todos__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Filtrar por local" className="text-[12.5px]">
              <SelectValue placeholder="Todas as filiais" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__todos__">Todas as filiais</SelectItem>
              {business_locations.map(l => <SafeSelectItem key={l.id} value={String(l.id ?? '')}>{l.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>

          <Select value={filters.status || '__todos__'}
                  onValueChange={(v) => aplicar({ status: v === '__todos__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Filtrar por status" className="text-[12.5px]">
              <SelectValue placeholder="Todos os status" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__todos__">Todos os status</SelectItem>
              {Object.entries(statuses).map(([key, label]) => (
                <SafeSelectItem key={key} value={key}>{label}</SafeSelectItem>
              ))}
            </SelectContent>
          </Select>

          <Input
            type="date"
            value={filters.start_date}
            onChange={(e) => aplicar({ start_date: e.target.value })}
            className="h-8 w-[140px] text-[12.5px]"
            aria-label="Data inicial"
            title="Data inicial"
          />
          <Input
            type="date"
            value={filters.end_date}
            onChange={(e) => aplicar({ end_date: e.target.value })}
            className="h-8 w-[140px] text-[12.5px]"
            aria-label="Data final"
            title="Data final"
          />

          {temFiltro && (
            <Button size="sm" variant="ghost" className="h-8 text-[12.5px]" onClick={limparFiltros}>
              <X className="h-3.5 w-3.5 mr-1" aria-hidden="true" /> Limpar filtros
            </Button>
          )}

          <div className="relative ml-auto">
            <Input
              ref={buscaRef}
              placeholder="Buscar ref / filial…"
              aria-label="Buscar na lista"
              aria-keyshortcuts="/"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Escape') setBusca(''); }}
              className="h-8 w-[220px] text-[12.5px]"
              // padding em style: `.cw-input` declara padding fora de @layer e venceria `pr-7`
              // (§5 2026-10-14, mesmo mecanismo do bundle × utilitário).
              style={{ paddingRight: 28 }}
            />
            <kbd className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border border-border px-1 text-[10px] text-muted-foreground" aria-hidden="true">/</kbd>
          </div>
        </CardContent>
      </Card>

      {/* Legenda dos estados de linha — o `info` da Toolbar do protótipo, literal. */}
      <p className="mt-2 px-1 text-[11.5px] text-muted-foreground">
        {rows.some((r) => r.saiu_da_origem)
          ? 'Pendente só reserva. Em trânsito já baixa a origem e soma no destino ao receber. Concluída move o saldo das duas.'
          : 'Pendente e em trânsito só reservam. Concluída e finalizada movem o saldo (R-XFER-005).'}
      </p>

      <Card className="mt-3" data-contract="est-tr-tabela">
        <CardContent className="p-0 overflow-x-auto">
          <table className="w-full min-w-[900px] border-collapse">
            <caption className="sr-only">Transferências de estoque</caption>
            <thead>
              <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border bg-muted/40">
                <th scope="col" className="pl-4 pr-2 py-2 text-left font-medium">Data</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Ref. Nº</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Origem → Destino</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Status</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Mexeu no saldo?</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Frete</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Total</th>
                <th scope="col" className="pl-2 pr-4 py-2 w-[140px] text-right font-medium">Ações</th>
              </tr>
            </thead>
            <tbody>
              {rowsFiltradas.map(r => (
                <tr
                  key={r.id}
                  className={
                    'h-11 text-[13px] border-b border-border hover:bg-muted/60' +
                    // Estados de linha do protótipo (`estoque-page.jsx`, AbaTransferencias):
                    // `state: pending ? "urgent" : move ? "archived" : undefined`.
                    // Classes idênticas a `CLASSE_ESTADO` de `Components/shared/DataTable.tsx`
                    // — a `<table>` aqui é manual, então reusa o token, não o componente.
                    // O predicado do "já moveu" é o `mexeuNoSaldo` que esta tela já media
                    // (medido nos 3 sites do controller), NÃO o nome do status do protótipo.
                    (r.status === 'pending'
                      ? ' [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-destructive)]'
                      : mexeuNoSaldo(r.status)
                        ? ' opacity-60'
                        : '')
                  }
                >
                  <td className="pl-4 pr-2 tabular-nums">{formatDateTime(r.transaction_date)}</td>
                  <td className="px-2 font-medium text-foreground">{r.ref_no}</td>
                  <td className="px-2 text-foreground">
                    <span className="text-[12px] text-muted-foreground">{r.location_from}</span>
                    <ArrowRight className="inline h-3 w-3 mx-1 text-muted-foreground" aria-label="para" />
                    <span className="text-[12px]">{r.location_to}</span>
                  </td>
                  <td className="px-2">
                    {/* T7: o rótulo do servidor (`statuses`) manda — a badge só empresta a cor. */}
                    <StatusBadge kind="transferencia_estoque" value={r.status} label={labelStatus(r.status)} />
                  </td>
                  <td className="px-2 text-[12px]">
                    {mexeuNoSaldo(r.status)
                      ? <span className="font-medium">Sim</span>
                      : r.saiu_da_origem
                        ? <span className="font-medium">Saiu da origem, falta entrar no destino</span>
                        : <span className="text-muted-foreground">Não</span>}
                  </td>
                  <td className="px-2 text-right tabular-nums text-muted-foreground">
                    {permissions.view_purchase_price ? brl(r.shipping_charges) : '—'}
                  </td>
                  <td className="px-2 text-right tabular-nums font-medium">
                    {permissions.view_purchase_price && r.final_total !== null ? brl(r.final_total) : '—'}
                  </td>
                  <td className="pl-2 pr-4 text-right">
                    <div className="inline-flex gap-1">
                      <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => setVerId(r.id)} title="Ver" aria-label={`Ver transferência ${r.ref_no}`}>
                        <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => void imprimir(r)} title="Imprimir" aria-label={`Imprimir ${r.ref_no}`}>
                        <Printer className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      {/* Paridade Blade: editar só o que ainda não moveu saldo, com `purchase.update`; o
                          `edit()`/`update()` exigem `purchase.create`. */}
                      {permissions.update && permissions.create && !mexeuNoSaldo(r.status) && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => router.visit(`/stock-transfers/${r.id}/edit`)} title="Editar" aria-label={`Editar ${r.ref_no}`}>
                          <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                      {permissions.delete && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0 text-destructive" onClick={() => setAlvoExclusao(r)} title="Excluir" aria-label={`Excluir transferência ${r.ref_no}`}>
                          <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {rowsFiltradas.length === 0 && (
                <tr>
                  <td colSpan={8} className="py-16">
                    <div className="flex flex-col items-center gap-3 text-center">
                      {temFiltro ? (
                        <>
                          <FileText className="h-10 w-10 text-muted-foreground/50" aria-hidden="true" />
                          <div className="text-sm text-muted-foreground">Nenhuma transferência com os filtros atuais.</div>
                          <Button size="sm" variant="outline" onClick={limparFiltros}>Limpar filtros</Button>
                        </>
                      ) : (
                        <>
                          <Truck className="h-10 w-10 text-muted-foreground/50" aria-hidden="true" />
                          <div className="text-sm text-muted-foreground">Nenhuma transferência registrada.</div>
                          {permissions.create && (
                            <Button size="sm" onClick={() => router.visit('/stock-transfers/create')}>
                              + Registrar primeira transferência
                            </Button>
                          )}
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </CardContent>
      </Card>

      <DetalheTransferenciaDialog id={verId} onClose={() => setVerId(null)} />
      <AlertDialog open={alvoExclusao !== null} onOpenChange={(aberto) => !aberto && setAlvoExclusao(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir transferência?</AlertDialogTitle>
            <AlertDialogDescription>
              A transferência {alvoExclusao?.ref_no} será excluída
              {alvoExclusao && mexeuNoSaldo(alvoExclusao.status)
                ? ', e o saldo movido entre os locais volta ao estado anterior.'
                : alvoExclusao?.saiu_da_origem
                  ? ', e o que saiu da origem volta para o saldo dela.'
                  : '. Ela ainda não movimentou saldo.'}
              {' '}Esta ação não pode ser desfeita.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={confirmarExclusao}
              className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
            >
              Excluir
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

StockTransferIndex.layout = (page: ReactNode) => (
  <AppShellV2
    title="Transferências de estoque"
    breadcrumbItems={[{ label: 'Estoque', href: '#' }, { label: 'Transferências' }]}
  >
    {page}
  </AppShellV2>
);

export default StockTransferIndex;
