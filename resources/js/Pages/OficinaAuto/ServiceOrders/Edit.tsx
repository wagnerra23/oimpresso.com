// @memcofre tela=/oficina-auto/ordens-servico/{id}/edit module=OficinaAuto
// V0 scaffold (US-OFICINA-001) — ADR 0137. Edição de OS em Sheet lateral.
// Wave 5 US-OFICINA-005-bis (2026-05-26): section inline "Itens da OS".
// 2026-05-26: refatorado de Page fullscreen → Sheet 720px lateral (Wagner pedido —
// layout validado cliente Martinho). Espelha Create #1676 pattern drawer.
// RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-edit.md

import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Wrench, Save, Package } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import { PageHeaderPrimary } from '@/Components/PageHeader/PageHeaderPrimary';
import ServiceOrderItemRow, {
  type ServiceOrderItemDto,
} from './_components/ServiceOrderItemRow';
import ServiceOrderItemFormSheet from './_components/ServiceOrderItemFormSheet';
import EntryCheckinFields from './_components/EntryCheckinFields';
import CampoCliente, { type ClienteOpcao } from './_components/CampoCliente';
import { pedir } from '../_components/recursos/api';
import ConfirmarKm from '../_components/recursos/ConfirmarKm';
import { ConfirmarAcaoDialog } from '../_components/ConfirmarAcaoDialog';
import { ResumoDeErros } from '@/Components/shared/ResumoDeErros';

/** Rótulo de cada campo, na ordem do formulário — alimenta o resumo de erros do topo. */
const ROTULOS_CAMPOS: Record<string, string> = {
  vehicle_id: 'Veículo',
  contact_id: 'Cliente',
  status: 'Status',
  mileage_at_service: 'KM na entrada',
  entered_at: 'Entrada',
  expected_completion: 'Previsão',
  completed_at: 'Concluída em',
  delivered_at: 'Entregue em',
  notes: 'Observações',
  fuel_level_at_entry: 'Nível de combustível',
};

interface ServiceOrder {
  id: number;
  vehicle_id: number;
  contact_id: number | null;
  transaction_id: number | null;
  status: string;
  mileage_at_service: number | null;
  fuel_level_at_entry: number | null;
  entry_damages: string[] | null;
  entered_at: string | null;
  expected_completion: string | null;
  completed_at: string | null;
  delivered_at: string | null;
  notes: string | null;
  current_stage_id?: number | null;
  items?: ServiceOrderItemDto[];
}

interface Vehicle {
  id: number;
  plate: string;
  secondary_plate: string | null;
  vehicle_type: string;
}

interface Props {
  order: ServiceOrder;
  vehicles: Vehicle[];
  statuses: Record<string, string>;
  contacts?: ClienteOpcao[];
  /** Função `controle`: a versão da OS que esta tela abriu. null = função desligada. */
  versao?: string | null;
}

function toLocalInput(value: string | null): string {
  if (!value) return '';
  return new Date(value).toISOString().slice(0, 16);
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

export default function ServiceOrdersEdit({ order, vehicles, statuses, contacts = [], versao = null }: Props) {
  // OS no fluxo de etapas e ainda não concluída: concluir só pela ação do fluxo (UC-OED-16).
  const concluirSoPeloFluxo = order.current_stage_id != null && order.status !== 'concluida';
  // Sheet abre por default (rota /edit dedicada); fechar volta pra Show ou Producao
  const [open, setOpen] = useState(true);

  const { data, setData, put, processing, errors, isDirty, transform } = useForm({
    vehicle_id: String(order.vehicle_id),
    contact_id: order.contact_id ? String(order.contact_id) : '',
    transaction_id: order.transaction_id ? String(order.transaction_id) : '',
    mileage_at_service: order.mileage_at_service?.toString() ?? '',
    km_confirmado: false,
    fuel_level_at_entry: order.fuel_level_at_entry?.toString() ?? '',
    entry_damages: order.entry_damages ?? [],
    status: order.status,
    entered_at: toLocalInput(order.entered_at),
    expected_completion: toLocalInput(order.expected_completion),
    completed_at: toLocalInput(order.completed_at),
    delivered_at: toLocalInput(order.delivered_at),
    notes: order.notes ?? '',
  });

  // Os itens são gravados um a um, aqui mesmo: cada um muda a versão, e quem salva é a mesma pessoa.
  const versaoAtual = useRef(versao);
  transform((d) => (versaoAtual.current ? { ...d, versao: versaoAtual.current } : d));
  const relerVersao = useCallback(() => {
    if (versaoAtual.current === null) return;
    pedir<{ versao: string }>(`ordens-servico/${order.id}/recursos`).then((r) => { versaoAtual.current = r.versao; }).catch(() => undefined);
  }, [order.id]);

  // ─── Items section state (Wave 5 US-OFICINA-005-bis) ─────────────────────
  const [items, setItems] = useState<ServiceOrderItemDto[]>(order.items ?? []);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<ServiceOrderItemDto | null>(null);
  const [busyItemId, setBusyItemId] = useState<number | null>(null);
  // Item aguardando confirmação de exclusão (AlertDialog do DS no lugar do window.confirm).
  const [itemAExcluir, setItemAExcluir] = useState<ServiceOrderItemDto | null>(null);
  const [confirmarDescarte, setConfirmarDescarte] = useState(false);

  // Quem não pode ver valores recebe os itens sem preço (função `equipe`).
  const semValores = items.some((it) => it.valor_total === null);
  const totalOs = useMemo(
    () => items.reduce((sum, it) => sum + toFloat(it.valor_total), 0),
    [items],
  );

  const handleAdd = useCallback(() => {
    setEditingItem(null);
    setSheetOpen(true);
  }, []);

  const handleEditItem = useCallback((item: ServiceOrderItemDto) => {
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
    relerVersao();
  }, [relerVersao]);

  const handleDelete = useCallback(
    async (item: ServiceOrderItemDto) => {
      setItemAExcluir(null);
      setBusyItemId(item.id);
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
        relerVersao();
      } catch (e) {
        setItems(previousItems);
        toast.error(e instanceof Error ? e.message : 'Erro de rede.');
      } finally {
        setBusyItemId(null);
      }
    },
    [items, order.id, relerVersao],
  );

  const formRef = useRef<HTMLFormElement>(null);
  // Ctrl+Enter (ou ⌘+Enter) salva de qualquer campo, inclusive do texto livre. Listener nativo
  // no <form> (o atalho é do formulário inteiro, não de um campo).
  const salvarRef = useRef<() => void>(() => {});
  salvarRef.current = () => {
    if (!processing) put(`/oficina-auto/ordens-servico/${order.id}`);
  };
  // O <form> nasce dentro do portal do Sheet num render posterior: guarda o nó em estado para o
  // efeito rodar quando ele existir (ref.current no 1º efeito ainda é null).
  const [formEl, setFormEl] = useState<HTMLFormElement | null>(null);
  useEffect(() => {
    const form = formEl;
    if (!form) return;
    function onKey(e: KeyboardEvent) {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
        e.preventDefault();
        salvarRef.current();
      }
    }
    form.addEventListener('keydown', onKey);
    return () => form.removeEventListener('keydown', onKey);
  }, [formEl]);

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    put(`/oficina-auto/ordens-servico/${order.id}`);
  }


  // Fechar com alteração não salva pede confirmação (itens já são gravados um a um).
  function pedirFechamento() {
    if (isDirty && !processing) {
      setConfirmarDescarte(true);
      return;
    }
    handleClose();
  }

  function handleClose() {
    setConfirmarDescarte(false);
    setOpen(false);
    // Aguardar animação de fechamento antes de navegar (200ms shadcn default)
    setTimeout(() => {
      // Preferir referer (drawer abriu de Producao/Show, volta pra origem)
      const referer = document.referrer;
      if (referer && referer.includes('/oficina-auto/')) {
        router.visit(referer);
      } else {
        router.visit(`/oficina-auto/ordens-servico/${order.id}`);
      }
    }, 200);
  }

  return (
    <>
      <Head title={`Editar OS #${order.id} · Oficina Auto`} />
      <Sheet open={open} onOpenChange={(o) => !o && pedirFechamento()}>
        <SheetContent
          side="right"
          className="w-full sm:max-w-[720px] overflow-y-auto"
        >
          <SheetHeader className="space-y-1 pb-3 border-b">
            <SheetTitle className="flex items-center gap-2 text-lg">
              <Wrench className="size-5" />
              Editar OS #{order.id}
            </SheetTitle>
            <SheetDescription className="text-xs">
              Atualizar status, datas, observações e itens
            </SheetDescription>
          </SheetHeader>

          <form
            ref={(el) => {
              formRef.current = el;
              setFormEl(el);
            }}
            onSubmit={handleSubmit}
            aria-keyshortcuts="Control+Enter"
            className="space-y-4 pt-4 px-1 pb-24"
          >
            <ResumoDeErros erros={errors} rotulos={ROTULOS_CAMPOS} />

            <div>
              <Label htmlFor="vehicle_id">Veículo *</Label>
              <Select value={data.vehicle_id} onValueChange={(v) => setData('vehicle_id', v)}>
                <SelectTrigger id="vehicle_id" aria-invalid={!!errors.vehicle_id}>
                  <SelectValue placeholder="Selecione o veículo…" />
                </SelectTrigger>
                <SelectContent>
                  {vehicles.map((v) => (
                    <SelectItem key={v.id} value={String(v.id)}>
                      {v.plate}
                      {v.secondary_plate ? ` + ${v.secondary_plate}` : ''} ({v.vehicle_type})
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.vehicle_id && (
                <p className="text-sm text-destructive mt-1">{errors.vehicle_id}</p>
              )}
            </div>

            {order.transaction_id === null && contacts.length > 0 && (
              <CampoCliente
                clientes={contacts}
                valor={data.contact_id}
                erro={errors.contact_id}
                onEscolher={(id) => setData('contact_id', id)}
              />
            )}

            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label htmlFor="status">Status *</Label>
                {/* Gap D1 (2026-12-07): numa OS que está no fluxo de etapas, "Concluída" sai
                    pela ação "Concluir serviço" (ConcluirOsOficina), que é o que gera a venda e
                    baixa o estoque. O select esconde a opção — e o servidor recusa
                    (UpdateServiceOrderRequest) — salvo se a OS já está concluída ou está fora
                    do pipeline (sem etapa por onde passar). UC-OED-16. */}
                <Select value={data.status} onValueChange={(v) => setData('status', v)}>
                  <SelectTrigger id="status" aria-invalid={!!errors.status}>
                    <SelectValue placeholder="Selecione o status…" />
                  </SelectTrigger>
                  <SelectContent>
                    {Object.entries(statuses)
                      .filter(([k]) => Boolean(k))
                      .filter(([k]) => k !== 'concluida' || !concluirSoPeloFluxo)
                      .map(([k, label]) => (
                        <SelectItem key={k} value={k}>
                          {label}
                        </SelectItem>
                      ))}
                  </SelectContent>
                </Select>
                {errors.status && <p className="text-sm text-destructive mt-1">{errors.status}</p>}
              </div>
              <div>
                <Label htmlFor="mileage_at_service">KM na entrada</Label>
                <Input
                  id="mileage_at_service"
                  type="number"
                  value={data.mileage_at_service}
                  onChange={(e) => setData('mileage_at_service', e.target.value)}
                  min={0}
                  aria-invalid={!!errors.mileage_at_service}
                />
                {errors.mileage_at_service && (
                  <p className="text-sm text-destructive mt-1">{errors.mileage_at_service}</p>
                )}
                <ConfirmarKm erro={errors.mileage_at_service} marcado={data.km_confirmado} onMarcar={(v) => setData('km_confirmado', v)} />
              </div>
            </div>

            {/* As 4 datas da OS agrupadas: antes eram 4 campos soltos lado a lado. */}
            <fieldset className="rounded-md border p-3">
              <legend className="px-1 text-xs font-medium text-muted-foreground">Datas da OS</legend>
              <div className="grid grid-cols-2 gap-4">
                {(
                  [
                    ['entered_at', 'Entrada'],
                    ['expected_completion', 'Previsão'],
                    ['completed_at', 'Concluída em'],
                    ['delivered_at', 'Entregue em'],
                  ] as const
                ).map(([campo, rotulo]) => (
                  <div key={campo}>
                    <Label htmlFor={campo}>{rotulo}</Label>
                    <Input
                      id={campo}
                      type="datetime-local"
                      value={data[campo]}
                      onChange={(e) => setData(campo, e.target.value)}
                      aria-invalid={!!errors[campo]}
                    />
                    {errors[campo] && (
                      <p className="text-sm text-destructive mt-1">{errors[campo]}</p>
                    )}
                  </div>
                ))}
              </div>
            </fieldset>

            <div>
              <Label htmlFor="notes">Observações</Label>
              <Textarea
                id="notes"
                value={data.notes}
                onChange={(e) => setData('notes', e.target.value)}
                rows={4}
                aria-invalid={!!errors.notes}
              />
              {errors.notes && <p className="text-sm text-destructive mt-1">{errors.notes}</p>}
            </div>

            <EntryCheckinFields
              fuelLevel={data.fuel_level_at_entry}
              damages={data.entry_damages}
              onFuelChange={(v) => setData('fuel_level_at_entry', v)}
              onDamagesChange={(v) => setData('entry_damages', v)}
              fuelError={errors.fuel_level_at_entry}
            />

            {/* ───── Section inline "Itens da OS" (Wave 5 US-OFICINA-005-bis) ───── */}
            <section className="pt-2">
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
                  data-testid="add-item-button-edit"
                />
              </div>

              {items.length > 0 ? (
                <>
                  <ul className="divide-y divide-border/60 border rounded-md overflow-hidden bg-background">
                    {items.map((item) => (
                      <ServiceOrderItemRow
                        key={item.id}
                        item={item}
                        onEdit={handleEditItem}
                        onDelete={setItemAExcluir}
                        busy={busyItemId === item.id}
                      />
                    ))}
                  </ul>
                  <div className="mt-2 flex items-center justify-between px-1">
                    <span className="text-[10.5px] uppercase tracking-wider text-muted-foreground">
                      Total OS
                    </span>
                    <span className="text-sm tabular-nums font-bold text-foreground">
                      {semValores ? '' : formatBRL(totalOs)}
                    </span>
                  </div>
                </>
              ) : (
                <div className="rounded-md border border-dashed p-6 text-center">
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

            {/* Footer sticky bottom — cockpit pattern (Create PR 1676) */}
            <div className="flex justify-end gap-2 pt-4 border-t sticky bottom-0 bg-background -mx-1 px-1 pb-2">
              <span className="mr-auto self-center text-xs text-muted-foreground">
                <kbd className="rounded border px-1 font-mono">Ctrl</kbd>+
                <kbd className="rounded border px-1 font-mono">Enter</kbd> salva
              </span>
              <Button variant="outline" type="button" onClick={pedirFechamento}>
                Cancelar
              </Button>
              <Button type="submit" disabled={processing}>
                <Save className="size-4 mr-1" />
                {processing ? 'Salvando…' : 'Salvar alterações'}
              </Button>
            </div>
          </form>
        </SheetContent>
      </Sheet>

      <ServiceOrderItemFormSheet
        serviceOrderId={order.id}
        item={editingItem}
        semValores={semValores}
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
      <ConfirmarAcaoDialog
        aberto={confirmarDescarte}
        titulo="Sair sem salvar?"
        descricao="As alterações da OS que você fez neste formulário não foram salvas. Os itens já lançados continuam gravados."
        confirmar="Sair sem salvar"
        cancelar="Continuar editando"
        destrutivo
        onConfirmar={handleClose}
        onFechar={() => setConfirmarDescarte(false)}
      />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ServiceOrdersEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
