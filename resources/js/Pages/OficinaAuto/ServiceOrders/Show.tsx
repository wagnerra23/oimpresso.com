// @memcofre tela=/oficina-auto/ordens-servico/{id} module=OficinaAuto
// V0 scaffold (US-OFICINA-001) — ADR 0137. Detalhe OS.
// Wave 5 US-OFICINA-005-bis (2026-05-26): seção "Itens da OS" com CTA Adicionar
// via Sheet 480px lateral. Depende do backend PR #1624 (ServiceOrderItemController).
// RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-show.md

import { useCallback, useMemo, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { Wrench, ArrowLeft, Edit, Package, Printer, Fuel } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { PageHeader } from '@/Components/PageHeader';
import { PageHeaderPrimary } from '@/Components/PageHeader/PageHeaderPrimary';
import { printServiceOrder } from '@/Lib/printServiceOrder';
import ServiceOrderItemRow, {
  type ServiceOrderItemDto,
} from './_components/ServiceOrderItemRow';
import ServiceOrderItemFormSheet from './_components/ServiceOrderItemFormSheet';
import DviBudgetSection, { type DviItemDto } from './_components/DviBudgetSection';
import ServiceOrderStagePipeline from './_components/ServiceOrderStagePipeline';
import ServiceOrderFsmActionPanel from './_components/ServiceOrderFsmActionPanel';
import ApprovalGateCard from './_components/ApprovalGateCard';
import FiscalSplitCard from './_components/FiscalSplitCard';
import ServiceOrderStatusBadge from './_components/ServiceOrderStatusBadge';
import { CobrancaOficina } from './_components/CobrancaOficina';
import type { CobrancaDaOficina } from './_components/avisoDaCobranca';
import { ConfirmarAcaoDialog } from '../_components/ConfirmarAcaoDialog';

interface ServiceOrder {
  id: number;
  status: string;
  entered_at: string | null;
  expected_completion: string | null;
  completed_at: string | null;
  delivered_at: string | null;
  mileage_at_service: number | null;
  fuel_level_at_entry: number | null;
  entry_damages: string[] | null;
  transaction_id: number | null;
  notes: string | null;
  vehicle: {
    id: number;
    plate: string;
    secondary_plate: string | null;
    vehicle_type: string;
  } | null;
  items?: ServiceOrderItemDto[];
  dvi_items?: DviItemDto[];
}

interface Props {
  order: ServiceOrder;
  /** Venda da conclusão → título no Financeiro (UC-OSH-27). */
  cobranca?: CobrancaDaOficina;
}

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

function toFloat(value: number | string | null | undefined): number {
  if (value === null || value === undefined || value === '') return 0;
  const n = typeof value === 'string' ? parseFloat(value) : value;
  return Number.isNaN(n) ? 0 : n;
}

function formatBRL(value: number | string | null | undefined): string {
  return toFloat(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export default function ServiceOrdersShow({ order, cobranca }: Props) {
  // Estado local de items (optimistic UI — espelha order.items inicial do payload Inertia).
  const [items, setItems] = useState<ServiceOrderItemDto[]>(order.items ?? []);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<ServiceOrderItemDto | null>(null);
  const [busyItemId, setBusyItemId] = useState<number | null>(null);
  // Item aguardando confirmação de exclusão (AlertDialog do DS no lugar do window.confirm).
  const [itemAExcluir, setItemAExcluir] = useState<ServiceOrderItemDto | null>(null);
  // Mesmo critério do quadro: previsão vencida e OS não terminal = atrasada (o badge ignora terminais).
  const atrasada = !!order.expected_completion && new Date(order.expected_completion).getTime() < Date.now();

  const totalOs = useMemo(
    () => items.reduce((sum, it) => sum + toFloat(it.valor_total), 0),
    [items],
  );

  const handleAdd = useCallback(() => {
    setEditingItem(null);
    setSheetOpen(true);
  }, []);

  const handleEdit = useCallback((item: ServiceOrderItemDto) => {
    setEditingItem(item);
    setSheetOpen(true);
  }, []);

  const handleSaved = useCallback((saved: ServiceOrderItemDto) => {
    setItems((prev) => {
      const idx = prev.findIndex((it) => it.id === saved.id);
      if (idx >= 0) {
        const next = [...prev];
        next[idx] = saved;
        return next;
      }
      return [...prev, saved];
    });
  }, []);

  const handleDelete = useCallback(
    async (item: ServiceOrderItemDto) => {
      setItemAExcluir(null);
      setBusyItemId(item.id);
      // Optimistic remove — restaura se DELETE falhar
      const previousItems = items;
      setItems((prev) => prev.filter((it) => it.id !== item.id));
      try {
        const res = await fetch(
          `/oficina-auto/ordens-servico/${order.id}/items/${item.id}`,
          {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
              Accept: 'application/json',
              'X-CSRF-TOKEN': getCsrfToken(),
              'X-Requested-With': 'XMLHttpRequest',
            },
          },
        );
        if (!res.ok) {
          setItems(previousItems);
          const json = await res.json().catch(() => ({}));
          toast.error(json?.message ?? `Erro HTTP ${res.status}`);
          return;
        }
        toast.success('Item excluído.');
      } catch (e) {
        setItems(previousItems);
        toast.error(e instanceof Error ? e.message : 'Erro de rede.');
      } finally {
        setBusyItemId(null);
      }
    },
    [items, order.id],
  );

  return (
    <>
      <Head title={`OS #${order.id} · Oficina Auto`} />
      <div className="px-4 py-6 max-w-4xl mx-auto">
        <PageHeader
          title={`OS #${order.id}`}
          subtitle={order.vehicle ? `${order.vehicle.plate} (${order.vehicle.vehicle_type})` : 'Sem veículo vinculado'}
          leading={<Wrench className="mr-2 inline-block size-[18px] align-[-2px] text-primary" />}
          actions={
            <div className="flex gap-2">
              <Link href="/oficina-auto/ordens-servico">
                <Button variant="ghost">
                  <ArrowLeft className="size-4 mr-1" />
                  Voltar
                </Button>
              </Link>
              {/* Gap 3 US-OFICINA-037 — Imprimir OS A4 nota-fiscal-like.
                  IFRAME oculto + window.print() via printServiceOrder helper
                  (espelha pattern Sells printSaleReceipt). */}
              <Button
                variant="ghost"
                onClick={async () => {
                  try {
                    await printServiceOrder({
                      printUrl: `/oficina-auto/ordens-servico/${order.id}/print`,
                      osNumber: order.id,
                    });
                  } catch (e) {
                    toast.error(
                      e instanceof Error ? e.message : 'Falha ao gerar impressão.',
                    );
                  }
                }}
                title="Imprimir OS · A4 nota-fiscal-like"
              >
                <Printer className="size-4 mr-1" />
                Imprimir OS
              </Button>
              <Link href={`/oficina-auto/ordens-servico/${order.id}/edit`}>
                <Button>
                  <Edit className="size-4 mr-1" />
                  Editar
                </Button>
              </Link>
            </div>
          }
        />

        <div className="rounded-md border bg-card p-4">
          <dl className="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
            <div>
              <dt className="text-muted-foreground">Status</dt>
              <dd className="font-medium">
                <ServiceOrderStatusBadge status={order.status} isOverdue={atrasada} />
              </dd>
            </div>
            <div>
              <dt className="text-muted-foreground">KM na entrada</dt>
              <dd className="font-medium tabular-nums">{order.mileage_at_service?.toLocaleString('pt-BR') ?? '—'}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Entrada</dt>
              <dd>{order.entered_at ? new Date(order.entered_at).toLocaleString('pt-BR') : '—'}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Previsão entrega</dt>
              <dd>{order.expected_completion ? new Date(order.expected_completion).toLocaleString('pt-BR') : '—'}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Conclusão</dt>
              <dd>{order.completed_at ? new Date(order.completed_at).toLocaleString('pt-BR') : '—'}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Entrega cliente</dt>
              <dd>{order.delivered_at ? new Date(order.delivered_at).toLocaleString('pt-BR') : '—'}</dd>
            </div>
            {order.transaction_id && (
              <div className="col-span-2">
                <dt className="text-muted-foreground">Venda vinculada</dt>
                <dd className="font-mono">
                  <Link href={`/sells/${order.transaction_id}`} className="hover:underline">
                    #{order.transaction_id}
                  </Link>
                </dd>
              </div>
            )}
            {order.vehicle && (
              <div className="col-span-2">
                <dt className="text-muted-foreground">Veículo</dt>
                <dd>
                  <Link href={`/oficina-auto/veiculos/${order.vehicle.id}`} className="font-mono hover:underline">
                    {order.vehicle.plate}
                  </Link>
                  {order.vehicle.secondary_plate && <span className="text-muted-foreground"> + {order.vehicle.secondary_plate}</span>}
                </dd>
              </div>
            )}
          </dl>

          {order.notes && (
            <div className="mt-4 pt-4 border-t">
              <p className="text-sm font-medium mb-1">Observações</p>
              <p className="text-sm text-muted-foreground whitespace-pre-wrap">{order.notes}</p>
            </div>
          )}

          {/* Check-in de entrada — US-OFICINA-038/039 (delta protótipo Cowork Nova OS) */}
          {(order.fuel_level_at_entry !== null ||
            (order.entry_damages?.length ?? 0) > 0) && (
            <div className="mt-4 pt-4 border-t space-y-3">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                Check-in de entrada
              </p>
              {order.fuel_level_at_entry !== null && (
                <div className="flex items-center gap-3">
                  <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
                    <Fuel className="size-3.5" />
                    Combustível
                  </span>
                  <div className="flex-1 max-w-xs h-2 rounded-full bg-muted overflow-hidden">
                    <div
                      className="h-full bg-primary"
                      style={{ width: `${Math.max(0, Math.min(100, order.fuel_level_at_entry))}%` }}
                    />
                  </div>
                  <span className="text-xs tabular-nums text-muted-foreground">
                    {order.fuel_level_at_entry}%
                  </span>
                </div>
              )}
              {(order.entry_damages?.length ?? 0) > 0 && (
                <div>
                  <p className="text-sm text-muted-foreground mb-1">Avarias na entrada</p>
                  <div className="flex flex-wrap gap-1.5">
                    {order.entry_damages!.map((d, i) => (
                      <span
                        key={`${d}-${i}`}
                        className="rounded-full bg-secondary text-secondary-foreground text-xs px-2 py-0.5"
                      >
                        {d}
                      </span>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )}
        </div>

        {/* Stepper FSM "você está aqui" — o protótipo o põe no topo (oficina-os-page.jsx:49-63, uso :151).
            O componente já existia e estava ORFAO (zero consumidor .tsx); aqui ele é ligado, não criado.
            Autossuficiente: busca /service-orders/{id}/fsm/actions (Routes/web.php:140). */}
        <ServiceOrderStagePipeline serviceOrderId={order.id} enabled />

        {/* Ações de etapa na própria tela da OS (achado do teste por tarefa 2026-12-06: avançar
            exigia voltar ao Quadro e abrir o card). É o MESMO painel do drawer do quadro —
            transição pelo ExecuteStageActionService no servidor, RBAC por etapa e confirmação
            nas ações críticas (UX Anti-patterns do charter). */}
        <section className="mt-4 rounded-md border bg-card p-4" aria-labelledby="os-etapa-titulo">
          <h2 id="os-etapa-titulo" className="mb-2 text-sm font-semibold text-foreground">
            Avançar etapa
          </h2>
          <ServiceOrderFsmActionPanel
            serviceOrderId={order.id}
            enabled
            onTransition={() => router.reload()}
          />
        </section>

        {cobranca && (
          <section className="mt-4 rounded-md border bg-card p-4" data-contract="os-cobranca">
            <CobrancaOficina cobranca={cobranca} />
          </section>
        )}

        {/* Gate de aprovação do cliente (US-OFICINA-041) — execução travada até aprovar */}
        <ApprovalGateCard serviceOrderId={order.id} status={order.status} />

        {/* Vistoria DVI → orçamento (US-OFICINA-040) — item reprovado vira linha de orçamento */}
        <DviBudgetSection
          serviceOrderId={order.id}
          dviItems={order.dvi_items ?? []}
          onItemAdded={handleSaved}
        />

        {/* ──────────────────────────────────────────────────────────────────
            Seção "Itens da OS" — Wave 5 US-OFICINA-005-bis (2026-05-26).
            Lista peças/mão-de-obra/terceiros lançados via Controller PR #1624.
            CTA "Adicionar item" (PageHeaderPrimary roxo 295 ADR 0190) abre Sheet
            lateral 480px com form. Optimistic UI nos save/delete.
            ────────────────────────────────────────────────────────────────── */}
        <section className="mt-6">
          <div className="flex items-center justify-between mb-3">
            <div className="flex items-center gap-2">
              <Package className="size-4 text-muted-foreground" />
              <h2 className="text-sm font-semibold text-foreground">Itens da OS</h2>
              {items.length > 0 && (
                <span className="text-[11px] text-muted-foreground tabular-nums">
                  ({items.length})
                </span>
              )}
            </div>
            <PageHeaderPrimary
              label="Adicionar item"
              icon={Package}
              onClick={handleAdd}
              data-testid="add-item-button"
            />
          </div>

          {items.length > 0 ? (
            <>
              <ul className="divide-y divide-border border border-border rounded-md overflow-hidden bg-card">
                {items.map((item) => (
                  <ServiceOrderItemRow
                    key={item.id}
                    item={item}
                    onEdit={handleEdit}
                    onDelete={setItemAExcluir}
                    busy={busyItemId === item.id}
                  />
                ))}
              </ul>
              <div className="mt-2 flex items-center justify-between px-1">
                <span className="text-[10.5px] uppercase tracking-wider text-muted-foreground">
                  Total OS
                </span>
                <span className="text-sm tabular-nums font-semibold text-success">
                  {formatBRL(totalOs)}
                </span>
              </div>
            </>
          ) : (
            <div className="rounded-md border border-dashed border-border p-6 text-center">
              <Package className="size-5 mx-auto text-muted-foreground mb-2" />
              <p className="text-sm text-muted-foreground">
                Nenhum item lançado ainda.
              </p>
              <p className="text-[11px] text-muted-foreground/80 mt-1">
                Use "Adicionar item" pra lançar peças, mão-de-obra ou serviços.
              </p>
            </div>
          )}
        </section>

        {/* Painel fiscal — split NF-e 55 (peças) / NFS-e (mão de obra) · US-OFICINA-042 */}
        <FiscalSplitCard items={items} />

        <ServiceOrderItemFormSheet
          serviceOrderId={order.id}
          item={editingItem}
          open={sheetOpen}
          onOpenChange={setSheetOpen}
          onSaved={handleSaved}
        />

        <ConfirmarAcaoDialog
          aberto={itemAExcluir !== null}
          titulo="Excluir item da OS?"
          descricao={
            itemAExcluir
              ? `"${itemAExcluir.descricao}" sai da OS e o total é refeito. Esta ação não pode ser desfeita.`
              : ''
          }
          confirmar="Excluir item"
          destrutivo
          onConfirmar={() => itemAExcluir && handleDelete(itemAExcluir)}
          onFechar={() => setItemAExcluir(null)}
        />
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ServiceOrdersShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
