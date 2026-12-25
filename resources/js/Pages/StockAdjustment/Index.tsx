// @memcofre
//   tela: /stock-adjustments
//   module: Inventory / StockAdjustment (raiz UltimatePOS)
//   tipo: LIST (MWART Wave2 B5)
//   rules: R-ADJ-001 (Tier 0), R-ADJ-002 (type), R-ADJ-003 (recovered<=total), R-ADJ-004 (ownership)
//   adrs: 0104, 0093, 0114, 0149

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { router } from '@inertiajs/react';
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
import { Plus, Eye, Trash2, FileText, PackageMinus, X } from 'lucide-react';
import DetalheAjusteDialog from './_components/DetalheAjusteDialog';

// ---------- Tipos ----------

type AdjustmentType = 'normal' | 'abnormal';

interface AdjustmentRow {
  id: number;
  ref_no: string;
  transaction_date: string;
  location_name: string;
  adjustment_type: AdjustmentType;
  final_total: number | null; // nulo: a empresa esconde o custo de quem não vê preço de compra
  total_amount_recovered: number;
  additional_notes: string | null;
  motivo?: string | null;
  added_by: string;
}

/** "Furto: levaram da arara". Sem motivo, só a observação, como antes. */
const motivoENota = (r: Pick<AdjustmentRow, 'motivo' | 'additional_notes'>) => [r.motivo, r.additional_notes].filter(Boolean).join(': ');

interface Filters {
  location_id: string;
  start_date: string;
  end_date: string;
}

interface Permissions {
  view: boolean;
  create: boolean;
  delete: boolean;
  view_purchase_price: boolean;
}

interface Option {
  id: number | string;
  label: string;
}

interface Props {
  rows: AdjustmentRow[];
  filters: Filters;
  business_locations: Option[];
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

// ---------- Componente ----------

function StockAdjustmentIndex({ rows, filters, business_locations, permissions }: Props) {
  const [busca, setBusca] = useState('');
  const buscaRef = useRef<HTMLInputElement>(null);
  useAtalhoBusca(buscaRef);

  // UC-AJIDX-04: qualquer filtro ligado (servidor ou busca local) liga o "Limpar filtros".
  const temFiltro = Boolean(busca || filters.location_id || filters.start_date || filters.end_date);
  const limparFiltros = () => {
    setBusca('');
    if (filters.location_id || filters.start_date || filters.end_date) {
      aplicar({ location_id: '', start_date: '', end_date: '' });
    }
  };

  const aplicar = (patch: Partial<Filters>) => {
    // D-14: partial reload — só re-busca o que muda com filtro.
    // business_locations é closure no controller (por business) — pula no partial.
    router.get('/stock-adjustments', { ...filters, ...patch }, {
      preserveState: true, preserveScroll: true, replace: true,
      only: ['rows', 'filters'],
    });
  };

  const rowsFiltradas = useMemo(() => {
    if (!busca) return rows;
    const q = busca.toLowerCase();
    return rows.filter(r =>
      r.ref_no.toLowerCase().includes(q) ||
      r.location_name.toLowerCase().includes(q) ||
      motivoENota(r).toLowerCase().includes(q)
    );
  }, [rows, busca]);

  // Confirmação destrutiva pelo DS. O `confirm()` nativo não respeita o tema, não é
  // estilizável e não tem foco/ARIA gerenciados. Padrão imitado de
  // Essentials/Holidays/Index.tsx, que já usa AlertDialog para o mesmo ato (ADR 0011).
  const [alvoExclusao, setAlvoExclusao] = useState<AdjustmentRow | null>(null);
  const [verId, setVerId] = useState<number | null>(null);

  const confirmarExclusao = () => {
    if (!alvoExclusao) return;
    router.delete(`/stock-adjustments/${alvoExclusao.id}`, { preserveScroll: true });
    setAlvoExclusao(null);
  };

  return (
    <>
      {/* Header canon (@/Components/PageHeader, ADR 0189/0190 · ADR 0409): migrado ao tocar a tela
          para o "Ver" abrir o detalhe. Mesmo mapeamento do Repair (#8531). */}
      <div data-contract="est-aj-cabecalho">
        <PageHeader
          leading={<Icon name="package" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
          title="Ajustes de estoque"
          subtitle={`${rowsFiltradas.length} ${rowsFiltradas.length === 1 ? 'ajuste' : 'ajustes'}`}
          actions={permissions.create && (
            <Button size="sm" onClick={() => router.visit('/stock-adjustments/create')}>
              <Plus className="h-4 w-4 mr-1" /> Novo ajuste
            </Button>
          )}
        />
      </div>

      <Card className="mt-4 sticky top-14 z-10" data-contract="est-aj-toolbar">
        <CardContent className="p-3 flex flex-wrap items-center gap-2">
          {/* Select do DS (sentinela `__todas__`, nunca value="" — §5 2026-06-29) no lugar do
              <select> nativo: tema, foco e teclado iguais às outras listas (Purchase/Index). */}
          <Select value={filters.location_id ? String(filters.location_id) : '__todas__'}
                  onValueChange={(v) => aplicar({ location_id: v === '__todas__' ? '' : v })}>
            <SelectTrigger variant="shadcn" size="sm" aria-label="Filtrar por local" className="text-[12.5px]">
              <SelectValue placeholder="Todas as filiais" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__todas__">Todas as filiais</SelectItem>
              {business_locations.map(l => <SafeSelectItem key={l.id} value={String(l.id ?? '')}>{l.label}</SafeSelectItem>)}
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
              placeholder="Buscar ref / filial / motivo…"
              aria-label="Buscar na lista"
              aria-keyshortcuts="/"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Escape') setBusca(''); }}
              className="h-8 w-[260px] text-[12.5px]"
              // padding em style: `.cw-input` declara padding fora de @layer e venceria `pr-7`
              // (§5 2026-10-14, mesmo mecanismo do bundle × utilitário).
              style={{ paddingRight: 28 }}
            />
            <kbd className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border border-border px-1 text-[10px] text-muted-foreground" aria-hidden="true">/</kbd>
          </div>
        </CardContent>
      </Card>

      {/* Legenda do trilho — o `info` da Toolbar do protótipo, literal. Sem ela a faixa
          vermelha é decoração; com ela é afordância. */}
      <p className="mt-2 px-1 text-[11.5px] text-muted-foreground">
        Trilho vermelho = ajuste anormal. Excluir devolve o saldo (UC-EST-05).
      </p>

      <Card className="mt-3" data-contract="est-aj-tabela">
        <CardContent className="p-0 overflow-x-auto">
          <table className="w-full min-w-[960px] border-collapse">
            <caption className="sr-only">Ajustes de estoque</caption>
            <thead>
              <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border bg-muted/40">
                <th scope="col" className="pl-4 pr-2 py-2 text-left font-medium">Data</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Ref. Nº</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Filial</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Tipo</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Valor ajustado</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Recuperado</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Motivo do ajuste</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Lançado por</th>
                <th scope="col" className="pl-2 pr-4 py-2 w-[100px] text-right font-medium">Ações</th>
              </tr>
            </thead>
            <tbody>
              {rowsFiltradas.map(r => (
                <tr
                  key={r.id}
                  className={
                    'h-11 text-[13px] border-b border-border hover:bg-muted/60' +
                    // Trilho vermelho no ajuste anormal — `state: "urgent"` do protótipo
                    // (`estoque-page.jsx`, AbaAjustes). A classe é a MESMA de
                    // `CLASSE_ESTADO.urgent` em `Components/shared/DataTable.tsx`: esta tela
                    // monta a `<table>` à mão, então reusa o token, não o componente.
                    (r.adjustment_type === 'abnormal'
                      ? ' [&>td:first-child]:shadow-[inset_3px_0_0_var(--color-destructive)]'
                      : '')
                  }
                >
                  <td className="pl-4 pr-2 tabular-nums">{formatDateTime(r.transaction_date)}</td>
                  <td className="px-2 font-medium text-foreground">{r.ref_no}</td>
                  <td className="px-2 text-foreground">{r.location_name}</td>
                  <td className="px-2">
                    <StatusBadge kind="ajuste_estoque" value={r.adjustment_type} />
                  </td>
                  <td className="px-2 text-right tabular-nums font-medium">
                    {permissions.view_purchase_price && r.final_total !== null ? brl(r.final_total) : '—'}
                  </td>
                  <td className="px-2 text-right tabular-nums">
                    <span className={r.total_amount_recovered > 0 ? 'text-success-fg' : 'text-muted-foreground'}>
                      {permissions.view_purchase_price ? brl(r.total_amount_recovered) : '—'}
                    </span>
                  </td>
                  {/* Coluna do protótipo (`COLS_AJ` → `{ key: 'motivo', label: 'Motivo do ajuste' }`).
                      O dado já chegava e só alimentava a busca — não é prop nova. */}
                  <td className="px-2 text-muted-foreground text-[12px] max-w-[300px]">
                    <span className="block truncate" title={motivoENota(r) || undefined}>
                      {motivoENota(r) || '—'}
                    </span>
                  </td>
                  <td className="px-2 text-muted-foreground text-[12px]">{r.added_by || '—'}</td>
                  <td className="pl-2 pr-4 text-right">
                    <div className="inline-flex gap-1">
                      <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => setVerId(r.id)} title="Ver" aria-label={`Ver ajuste ${r.ref_no}`}>
                        <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      {permissions.delete && (
                        <Button size="sm" variant="ghost" className="h-7 w-7 p-0 text-destructive" onClick={() => setAlvoExclusao(r)} title="Excluir" aria-label={`Excluir ajuste ${r.ref_no}`}>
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
                      {temFiltro ? (
                        <>
                          <FileText className="h-10 w-10 text-muted-foreground/50" aria-hidden="true" />
                          <div className="text-sm text-muted-foreground">Nenhum ajuste com os filtros atuais.</div>
                          <Button size="sm" variant="outline" onClick={limparFiltros}>Limpar filtros</Button>
                        </>
                      ) : (
                        <>
                          <PackageMinus className="h-10 w-10 text-muted-foreground/50" aria-hidden="true" />
                          <div className="text-sm text-muted-foreground">Nenhum ajuste de estoque registrado.</div>
                          {permissions.create && (
                            <Button size="sm" onClick={() => router.visit('/stock-adjustments/create')}>
                              + Registrar primeiro ajuste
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

      <DetalheAjusteDialog id={verId} onClose={() => setVerId(null)} />
      <AlertDialog open={alvoExclusao !== null} onOpenChange={(aberto) => !aberto && setAlvoExclusao(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir ajuste de estoque?</AlertDialogTitle>
            <AlertDialogDescription>
              O ajuste {alvoExclusao?.ref_no} será excluído e o estoque movimentado por ele
              volta ao estado anterior. Esta ação não pode ser desfeita.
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

StockAdjustmentIndex.layout = (page: ReactNode) => (
  <AppShellV2
    title="Ajustes de estoque"
    breadcrumbItems={[{ label: 'Estoque', href: '#' }, { label: 'Ajustes' }]}
  >
    {page}
  </AppShellV2>
);

export default StockAdjustmentIndex;
