// Wave 1 W1-A — MWART /sells/{id} (Detalhar venda).
// Refs: ADR 0104 (MWART canon), ADR 0149 (screen-pattern reuse Index/SaleSheet),
//       ADR 0107 (visual gate), ADR 0143 (FSM Pipeline LIVE), ADR 0093 (multi-tenant Tier 0).
//
// Layout 2 cols (8/4): esquerda headline + linhas + pagamentos + atividades;
//                       direita FSM action panel + timeline + ações.
// Detail vem DEFERRED (Inertia::defer no controller — RUNBOOK-inertia-defer-pattern).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import {
  ArrowLeft,
  CreditCard,
  Edit,
  Eye,
  Mail,
  MapPin,
  PackageCheck,
  Package,
  Phone,
  Printer,
  Smile,
  Trash2,
  Truck,
  User as UserIcon,
} from 'lucide-react';
import { toast } from 'sonner';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import MercosulPlate from '@/Components/shared/MercosulPlate';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { cn } from '@/Lib/utils';
import { printSaleReceipt, type PrintSaleMode } from '@/Lib/printSaleReceipt';
import { ImprimirCrediario, QuemRetirou, type VendaNoCrediario } from './_components/VendaNoCrediario';
import ExcluirPagamento from './_components/ExcluirPagamento';
import { unidadeDeMedida } from './_components/v3/calculo-item';
import VdNextActionPanel from './_components/VdNextActionPanel';
import FsmActionPanel from './_components/FsmActionPanel';
import VdNfeEmitModal, { type NfeEmitVenda } from './_components/VdNfeEmitModal';
import VdNfseEmitModal, { type NfseEmitVenda } from './_components/VdNfseEmitModal';
import MandarAjustar from './_components/MandarAjustar';
import ImprimirCupomDePresente from './_components/ImprimirCupomDePresente';
import SaleReciboPrint80mm from './_components/SaleReciboPrint80mm';
import SaleOrcamentoA4 from './_components/SaleOrcamentoA4';
import { comAsBaixas, faltaDaVenda, linhasDoPapel, pagoPorDevolucao, type CobrancaDaVenda, type EmpresaNoPapel, type RecebimentoDoFinanceiro } from './_components/papel-da-venda';
import SellsCheatSheet, { SELLS_SHOW_SHORTCUTS } from './_components/SellsCheatSheet';
import SaleTimeline from './_components/SaleTimeline';
import SaleJourneyStepper, { type SaleJourney } from './_components/SaleJourneyStepper';
import { fmtDataBr } from '@/Lib/datetime-br';

// Modos de impressão KB-9.75 Cowork bundle 2026-05-26 P2 gaps #8 + #9
type CoworkPrintMode = 'recibo-80mm' | 'orcamento-a4' | null;

interface Customer {
  id: number;
  name: string;
  mobile: string | null;
  email: string | null;
}

interface Headline extends CobrancaDaVenda {
  id: number;
  invoice_no: string;
  transaction_date: string;
  final_total: number;
  total_paid: number;
  payment_status: 'paid' | 'due' | 'partial' | string;
  status: 'final' | 'draft' | 'quotation' | 'proforma' | string;
  /** Origem da venda — balcao (default) | oficina (OS) | online. Source-agnostic. */
  source?: 'balcao' | 'oficina' | 'online' | string | null;
  /** Status da NF mais recente (null = ainda não faturada) — gateia o CTA "Enviar pra faturamento". */
  fiscal_status?: string | null;
  current_stage_key: string | null;
  customer: Customer | null;
  location: { id: number; name: string } | null;
  /** ADR 0251 — veículo da venda direta de oficina (placa na consulta). null = sem veículo. */
  vehicle?: { id: number; plate: string; secondary_plate?: string | null } | null;
  /** UC-FLX-06 — data prometida ao cliente (AAAA-MM-DD). null = sem data. */
  prazo_prometido?: string | null;
  /** Todos os itens são serviço: a nota é a NFS-e, e a NF-e não é oferecida. */
  so_servico?: boolean;
}

const quantos = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

/** "2026-10-26" → "26/10/2026" sem passar por Date (fuso não desloca o dia). */
function formatDiaMesAno(iso: string | null | undefined): string | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');
  return m ? `${m[3]}/${m[2]}/${m[1]}` : null;
}

interface SaleLine {
  id: number;
  product_name: string;
  variacao?: string | null;
  product_sku: string;
  quantity: number;
  unit_price: number;
  discount: number;
  subtotal: number;
  tax_amount: number;
  unit: string;
  /** UC-VSHOW-31: o que foi feito, uma linha por peça ou serviço. */
  note?: string | null;
  /** UC-VSHOW-50: "3 peças de 0,73 × 2,37 m", na venda por medida. */
  medida?: string | null;
}

interface SalePayment {
  id: number;
  amount: number;
  method: string;
  /** Nome da forma, com o que a empresa deu às vagas livres. */
  forma?: string | null;
  paid_on: string | null;
  note: string | null;
  troco?: boolean;
}

interface Activity {
  description: string;
  causer_name: string;
  created_at: string;
}

/**
 * UC-VSHOW-08 · custo do orçamento aberto: o guardado no dia ao lado do de hoje.
 * Só vem preenchido em rascunho e para quem tem `view_purchase_price`.
 */
interface CustoOrcamento {
  data: string | null;
  linhas: { id: number; previsto: number | null; hoje: number | null; mudou: boolean }[];
  total_previsto: number;
  total_hoje: number;
  margem_prevista_pct: number | null;
  margem_hoje_pct: number | null;
  itens_mudaram: number;
}

/**
 * UC-FLX-23 · US-SELL-073 · protocolo de entrega gravado pelo app das lojas (`app_entregas`).
 * `volumes` nulo = o app não informou. `assinatura_url` é assinada e vale 10 min.
 */
interface EntregaVenda {
  protocolo: string;
  registrado_em: string;
  recebido_por: string;
  documento: string | null;
  volumes: number | null;
  itens: { linha_id: number; produto: string | null; quantidade: number | null; conferido: boolean }[];
  com_assinatura: boolean;
  assinatura_url: string | null;
  sem_assinatura_motivo: string | null;
}

/**
 * UC-FLX-04 · quando o cliente abriu o link público do orçamento. Só vem em orçamento
 * (rascunho de cotação); datas no formato do banco, 'AAAA-MM-DD HH:MM:SS'.
 */
interface AcessoOrcamento {
  aberto: boolean;
  primeira: string | null;
  ultima: string | null;
  vezes: number;
}

/**
 * US-SELL-071 · pesquisa de satisfação depois da entrega. Só vem para quem tem `sell.view`.
 * `atendimento` = tarefa aberta no CRM quando a nota ficou igual ou abaixo do limite da empresa.
 */
interface PesquisaEntrega {
  canal: string;
  status: string;
  motivo: string | null;
  nota: number | null;
  respondido_em: string | null;
  atendimento: { id: number; titulo: string; status: string; url: string | null } | null;
}

/** UC-VSHOW-28 · item de venda importada cujo produto não existe mais: só texto, sem link. */
interface ItemSoTexto {
  id: number;
  codigo: string | null;
  descricao: string;
  quantidade: number;
  unidade: string | null;
  valor_unitario: number | null;
}

interface ShowDetail {
  lines: SaleLine[];
  itens_texto?: ItemSoTexto[];
  /** Somam no total sem ser produto: mão de obra, serviço de terceiro, taxa. */
  valores_a_parte?: { nome: string; valor: number }[];
  custo?: CustoOrcamento | null;
  entrega?: EntregaVenda | null;
  acesso?: AcessoOrcamento | null;
  pesquisa?: PesquisaEntrega | null;
  payments: SalePayment[];
  /** Baixas feitas na tela do Financeiro: lista própria, só leitura. */
  recebimentos_financeiro?: RecebimentoDoFinanceiro[];
  excluir_pagamentos?: number[];
  /** O que falta de cada parcela da venda em parcelas (UC-VSHOW-56); vazio sem plano. */
  parcelas_abertas?: { numero: string; vencimento: string; forma: string; valor: number }[];
  taxes: { order_taxes: Record<string, number>; line_taxes: Record<string, number> };
  activities: Activity[];
  shipping: { details: string; address: string; cost: number; status: string | null };
  notes: string | null;
  /** Dados da empresa no alto do recibo de 80mm e do orçamento A4 (UC-VSHOW-43). */
  empresa_no_papel: EmpresaNoPapel;
  sub_type: string | null;
  sales_orders: string[];
  statuses: Record<string, string>;
  shipping_statuses: Record<string, string>;
  is_warranty_enabled: boolean;
}

export interface SellsShowPageProps {
  saleId: number;
  headline: Headline;
  /** Breadcrumb "onde a venda está" (oficina). show=false em varejo/ROTA LIVRE. */
  journey?: SaleJourney;
  detail?: ShowDetail;  // deferred
  permissions: { edit: boolean; delete: boolean; print: boolean };
  urls: { edit: string; destroy: string; print: string; sheet_data: string; back: string };
  /** Crediário (chave `crediario`): papel das parcelas e quem retirou. null = desligada ou sem parcelas. */
  crediario?: VendaNoCrediario | null;
  /** Endereço do cupom de presente (chave `cupom_de_presente`). null = desligada ou venda não finalizada. */
  cupomDePresente?: string | null;
  /** Endereço de Ajuste e bainha com esta venda (chave `ajuste_de_peca`). null = desligada ou venda não finalizada. */
  ajusteDaPeca?: string | null;
}

const PAYMENT_STATUS_LABEL: Record<string, string> = {
  paid: 'Pago',
  due: 'A receber',
  partial: 'Parcial',
  bonificacao: 'Bonificação',
};

const PAYMENT_STATUS_TONE: Record<string, string> = {
  // Tokens de estado do DS (pares -soft/-fg já carregam claro+escuro), mesmos do `badge.tsx`.
  paid: 'bg-success-soft text-success-fg border-success/20',
  due: 'bg-warning-soft text-warning-fg border-warning/20',
  partial: 'bg-info-soft text-info-fg border-info/20',
};

const PAYMENT_METHOD_LABEL: Record<string, string> = {
  cash: 'Dinheiro',
  card: 'Cartão',
  bank_transfer: 'Transferência',
  custom_pay_1: 'PIX',
  custom_pay_2: 'Boleto',
};

function formatBRL(value: number): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);
}

function formatDateTime(input: string): string {
  if (!input) return '';
  const d = new Date(input);
  if (Number.isNaN(d.getTime())) return input;
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d);
}

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

function DetailSkeleton() {
  return (
    <div className="space-y-4">
      <div className="h-32 bg-muted/40 rounded-lg animate-pulse" />
      <div className="h-48 bg-muted/40 rounded-lg animate-pulse" />
      <div className="h-32 bg-muted/40 rounded-lg animate-pulse" />
    </div>
  );
}

export default function SellsShow(props: SellsShowPageProps) {
  const { headline, urls, permissions, journey } = props;
  const [isPrinting, setIsPrinting] = useState(false);
  const [isDeleting, setIsDeleting] = useState(false);
  const [confirmarExclusao, setConfirmarExclusao] = useState(false);
  // KB-9.75 P0 gaps #2/#3 — emit modals abertos via VdNextActionPanel gate.
  const [emitModalKind, setEmitModalKind] = useState<'nfe' | 'nfse' | null>(null);
  // KB-9.75 P2 gaps #8/#9 — printMode controla render dos overlays Cowork (Recibo 80mm + Orçamento A4)
  const [printMode, setPrintMode] = useState<CoworkPrintMode>(null);
  // KB-9.75 P3 gap #12 — cheat-sheet overlay '?' (Cowork bundle 2026-05-26).
  const [cheatOpen, setCheatOpen] = useState(false);
  // P4 parking lot #11 — refresh trigger pro SaleTimeline unified
  // (incrementa quando VdNextActionPanel/Emit* dispatcham CustomEvents).
  const [timelineRefreshKey, setTimelineRefreshKey] = useState(0);

  useEffect(() => {
    const bump = () => setTimelineRefreshKey((k) => k + 1);
    const events = [
      'oimpresso:venda-invoiced',
      'oimpresso:venda-paid',
      'oimpresso:venda-emitted-nfe',
      'oimpresso:venda-emitted-nfse',
    ];
    events.forEach((ev) => window.addEventListener(ev, bump));
    return () => {
      events.forEach((ev) => window.removeEventListener(ev, bump));
    };
  }, []);

  // /sells/{id}/print só responde a AJAX (SellPosController::printInvoice).
  // Render via iframe oculto + CSS legacy (Bootstrap 3 + .print_section) — pattern equivale
  // ao legacy public/js/app.js:1656 (a.print-invoice → __print_receipt). 3 modos do legacy
  // sale_pos/show.blade.php:413/416 (invoice / packing_slip / delivery_note).
  // Ref para o "Tentar de novo" do toast chamar a versão atual (o callback muda com isPrinting).
  const handlePrintRef = useRef<((mode?: PrintSaleMode) => Promise<void>) | null>(null);
  const handlePrint = useCallback(
    async (mode: PrintSaleMode = 'invoice') => {
      if (!permissions.print || isPrinting) return;
      setIsPrinting(true);
      try {
        await printSaleReceipt({ printUrl: urls.print, invoiceNo: headline.invoice_no, mode });
      } catch (err) {
        console.error('Falha ao imprimir venda', err);
        // Toast com o motivo e a saída (tentar de novo), em vez do alert nativo que trava a tela.
        toast.error(
          `Não foi possível imprimir a venda #${headline.invoice_no}: ${err instanceof Error ? err.message : 'erro ao gerar o recibo.'}`,
          { action: { label: 'Tentar de novo', onClick: () => { void handlePrintRef.current?.(mode); } } },
        );
      } finally {
        setIsPrinting(false);
      }
    },
    [headline.invoice_no, isPrinting, permissions.print, urls.print],
  );
  handlePrintRef.current = handlePrint;

  // KB-9.75 Cowork P2 gaps #8/#9 — abrir overlay print-only (não usa rota /sells/{id}/print legacy)
  const handleCoworkPrint = useCallback((mode: Exclude<CoworkPrintMode, null>) => {
    if (!permissions.print) return;
    setPrintMode(mode);
  }, [permissions.print]);

  const handleCoworkPrintClose = useCallback(() => setPrintMode(null), []);

  // Excluir venda — endpoint legacy SellPosController::destroy (JSON, exige request()->ajax()).
  // Mesmo padrão fetch+CSRF de FsmActionPanel. On success volta pra listagem (/sells).
  const handleDelete = useCallback(async () => {
    if (!permissions.delete || isDeleting) return;
    // A confirmação agora é o AlertDialog (botão Excluir → confirmarExclusao=true); o
    // window.confirm nativo não dizia o que some nem seguia o tema.
    setIsDeleting(true);
    try {
      const csrf = getCsrfToken();
      const res = await fetch(urls.destroy, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const json = await res.json().catch(() => null);
      if (!res.ok || !json?.success) {
        toast.error(json?.msg ?? `Falha ao excluir (HTTP ${res.status})`);
        return;
      }
      toast.success(json?.msg ?? 'Venda excluída.');
      router.visit(urls.back);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Erro ao excluir a venda.');
    } finally {
      setIsDeleting(false);
      setConfirmarExclusao(false);
    }
  }, [permissions.delete, isDeleting, urls.destroy, urls.back]);

  // Atalhos teclado E (edit) + P (print) + ? (cheat-sheet KB-9.75 gap #12) + Esc (back/close).
  // Quando cheatOpen, todos os outros atalhos ficam suprimidos — o próprio
  // SellsCheatSheet possui seu listener pra Esc/? (fecha o overlay).
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if (
        e.target instanceof HTMLInputElement ||
        e.target instanceof HTMLTextAreaElement
      ) {
        return;
      }
      // Suprime atalhos enquanto cheat-sheet aberta — o overlay tem listener próprio.
      if (cheatOpen) return;
      if (e.key === '?') {
        e.preventDefault();
        setCheatOpen(true);
        return;
      }
      if (e.key === 'e' && permissions.edit) {
        e.preventDefault();
        router.visit(urls.edit);
      }
      if (e.key === 'p' && permissions.print) {
        e.preventDefault();
        handlePrint('invoice');
      }
      if (e.key === 'Escape') {
        e.preventDefault();
        router.visit(urls.back);
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [cheatOpen, permissions.edit, permissions.print, urls.edit, urls.back, handlePrint]);

  const totalFalta = Math.max(0, faltaDaVenda(headline));
  // UC-VSHOW-49: a bonificação não está "a receber"; é entrega sem cobrança.
  const situacao = headline.sem_cobranca ? 'bonificacao' : headline.payment_status;
  const paymentStatusLabel = PAYMENT_STATUS_LABEL[situacao] ?? situacao;
  const paymentStatusTone = PAYMENT_STATUS_TONE[situacao] ?? 'bg-muted/50 text-muted-foreground border-border';

  return (
    <>
      <Head title={`Venda #${headline.invoice_no}`} />

      {/* US-SELL-SHOW-COWORK marker — wrapper scoped pra CSS family sells-cowork (KB-9.75).
          NÃO altera funcionalidade nem props. Apenas habilita tokens visuais oklch/IBM Plex
          via resources/css/sells-cowork-show.css. Charter Show.charter.md preservado. */}
      <div className="sells-cowork-show container mx-auto px-6 py-6 space-y-6">
        {/* Header */}
        <div className="flex items-start justify-between gap-4 flex-wrap">
          <div className="flex items-start gap-3">
            <Button variant="ghost" size="icon" asChild aria-label="Voltar">
              <Link href={urls.back}>
                <ArrowLeft className="h-4 w-4" />
              </Link>
            </Button>
            <div>
              <h1 className="text-2xl font-semibold tracking-tight">
                Venda #{headline.invoice_no}
              </h1>
              <p className="text-sm text-muted-foreground mt-1">
                {formatDateTime(headline.transaction_date)}
                {headline.location ? ` · ${headline.location.name}` : ''}
                {formatDiaMesAno(headline.prazo_prometido) && (
                  <span data-testid="prazo-prometido">
                    {' · '}Entrega prometida:{' '}
                    <span className="tabular-nums text-foreground">{formatDiaMesAno(headline.prazo_prometido)}</span>
                  </span>
                )}
              </p>
              <QuemRetirou crediario={props.crediario} />
            </div>
          </div>

          <div className="flex items-center gap-2">
            {permissions.print && (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="outline" size="sm" disabled={isPrinting}>
                    <Printer className="h-4 w-4 mr-2" />
                    {isPrinting ? 'Gerando…' : 'Imprimir'}
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  <DropdownMenuItem onSelect={() => handlePrint('invoice')}>
                    Recibo / fatura (P)
                  </DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => handlePrint('packing_slip')}>
                    Romaneio
                  </DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => handlePrint('delivery_note')}>
                    Nota de entrega
                  </DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => handleCoworkPrint('recibo-80mm')}>
                    Recibo térmico (80mm)
                  </DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => handleCoworkPrint('orcamento-a4')}>
                    Orçamento A4
                  </DropdownMenuItem>
                  <ImprimirCrediario crediario={props.crediario} />
                  <ImprimirCupomDePresente url={props.cupomDePresente} />
                </DropdownMenuContent>
              </DropdownMenu>
            )}
            <MandarAjustar url={props.ajusteDaPeca} />
            {permissions.edit && (
              <Button variant="default" size="sm" asChild>
                <Link href={urls.edit}>
                  <Edit className="h-4 w-4 mr-2" />
                  Editar
                </Link>
              </Button>
            )}
            {permissions.delete && (
              <Button
                variant="destructive"
                size="sm"
                onClick={() => setConfirmarExclusao(true)}
                disabled={isDeleting}
              >
                <Trash2 className="h-4 w-4 mr-2" />
                {isDeleting ? 'Excluindo…' : 'Excluir'}
              </Button>
            )}
          </div>
        </div>

        {/* Breadcrumb "onde a venda está" — só em venda de oficina (Wagner 2026-06-05).
            journey.show=false em varejo/ROTA LIVRE → não renderiza. */}
        {journey?.show && <SaleJourneyStepper journey={journey} />}

        {/* KPIs grandes (4-col canon V2) */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <KpiCard
            label="Total"
            value={formatBRL(headline.final_total)}
            icon="receipt"
            tone="default"
          />
          <KpiCard
            label="Pago"
            value={formatBRL(headline.total_paid)}
            description={pagoPorDevolucao(headline, formatBRL) ?? undefined}
            icon="credit-card"
            tone="success"
          />
          <KpiCard
            label="Falta"
            value={formatBRL(totalFalta)}
            icon="file-text"
            tone={totalFalta > 0 ? 'warning' : 'default'}
          />
          <div className="rounded-lg border border-border bg-card p-4 flex flex-col gap-2 shadow-sm">
            <span className="text-[11px] font-semibold text-muted-foreground uppercase tracking-widest">
              Status pgto
            </span>
            <span
              className={`inline-flex items-center px-2.5 py-1 rounded-md text-sm font-medium border self-start ${paymentStatusTone}`}
            >
              {paymentStatusLabel}
            </span>
          </div>
        </div>

        {/* Layout 2-col: 8/4 */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          {/* COLUNA ESQUERDA — headline + linhas + pagamentos + activities */}
          <div className="lg:col-span-8 space-y-6">
            {/* Cliente */}
            {headline.customer && (
              <section className="rounded-lg border border-border bg-card p-5">
                <div className="flex items-center gap-2 mb-3">
                  <UserIcon className="h-4 w-4 text-muted-foreground" />
                  <h2 className="font-semibold text-sm">Cliente</h2>
                </div>
                <div className="space-y-1">
                  <p className="font-medium text-base">{headline.customer.name}</p>
                  {headline.customer.mobile && (
                    <p className="text-sm text-muted-foreground flex items-center gap-2">
                      <Phone className="h-3 w-3" />
                      {headline.customer.mobile}
                    </p>
                  )}
                  {headline.customer.email && (
                    <p className="text-sm text-muted-foreground flex items-center gap-2">
                      <Mail className="h-3 w-3" />
                      {headline.customer.email}
                    </p>
                  )}
                </div>
              </section>
            )}

            {/* ADR 0251 — Veículo do atendimento (venda direta de oficina). Plaquinha
                Mercosul reusada do OficinaAuto. Só aparece quando a venda tem veículo. */}
            {headline.vehicle && (
              <section className="rounded-lg border border-border bg-card p-5">
                <div className="flex items-center gap-2 mb-3">
                  <Truck className="h-4 w-4 text-muted-foreground" />
                  <h2 className="font-semibold text-sm">Veículo</h2>
                </div>
                <div className="flex items-center gap-2">
                  <MercosulPlate plate={headline.vehicle.plate} size="md" />
                  {headline.vehicle.secondary_plate && (
                    <MercosulPlate plate={headline.vehicle.secondary_plate} size="md" />
                  )}
                </div>
              </section>
            )}

            {/* UC-FLX-23 · protocolo de entrega do app. Vem no detalhe deferido; sem entrega não aparece. */}
            <Deferred data="detail" fallback={null}>
              {props.detail?.entrega ? <EntregaSection entrega={props.detail.entrega} /> : null}
            </Deferred>

            {/* Linhas + pagamentos + atividades — deferred */}
            <Deferred data="detail" fallback={<DetailSkeleton />}>
              <ShowDetailSections
                detail={props.detail}
                headline={headline}
                timelineRefreshKey={timelineRefreshKey}
              />
            </Deferred>
          </div>

          {/* COLUNA DIREITA — Próxima ação hero + Pipeline FSM completo + Atalhos */}
          {/* self-start: esticada pela grade, a coluna fazia o `min-height: 100%` do painel de
              próxima ação abrir um vão antes de "Todas as transições". */}
          <aside className="lg:col-span-4 space-y-4 self-start">
            {/* VdNextActionPanel — KB-9.75 Cowork 2026-05-26 P0 gap #1.
                Próxima ação contextual + gates fiscais ("emita NF antes de faturar").
                Glossário BR corrigido: Faturar (emit NF + título) ≠ Receber (baixa título).
                Guard removido (fix 2026-05-26): VdNextActionPanel já tem proprio early-return
                via fetch /api/sells/{id}/fsm-actions → data.in_pipeline. Headline.current_stage_key
                pode vir null mesmo quando backend pipeline FSM está ativo (current_stage_id
                derivado, não eager-loaded — pre-existing inconsistência). */}
            <VdNextActionPanel
              saleId={headline.id}
              paymentStatus={headline.payment_status}
              saleStatus={headline.status}
              fiscalStatus={headline.fiscal_status}
              soServico={headline.so_servico}
              currentStageKey={headline.current_stage_key}
              onTransition={() => {
                // Refresh sheet — Inertia partial reload do detail
                router.reload({ only: ['detail', 'headline'] });
              }}
              onOpenEmit={(kind) => setEmitModalKind(kind)}
            />

            {/* Pipeline — todas transições disponíveis (FsmActionPanel completo).
                Mesmo guard removido — componente decide via /api/sells/{id}/fsm-actions. */}
            <section className="rounded-lg border border-border bg-card p-4">
              <h2 className="font-semibold text-sm mb-3">Todas as transições</h2>
              <FsmActionPanel
                saleId={headline.id}
                enabled={true}
                onTransition={() => {
                  router.reload({ only: ['detail', 'headline'] });
                }}
              />
            </section>

            {/* Atalhos hint */}
            <section className="rounded-lg border border-border bg-card p-4">
              <h2 className="font-semibold text-sm mb-2">Atalhos</h2>
              <div className="space-y-1.5 text-xs text-muted-foreground">
                {permissions.edit && <div><kbd className="px-1.5 py-0.5 bg-muted rounded">E</kbd> Editar</div>}
                {permissions.print && <div><kbd className="px-1.5 py-0.5 bg-muted rounded">P</kbd> Imprimir</div>}
                <div><kbd className="px-1.5 py-0.5 bg-muted rounded">Esc</kbd> Voltar</div>
              </div>
            </section>
          </aside>
        </div>

        {/* KB-9.75 P3 gap #12 — cheat-sheet overlay '?' (Cowork bundle 2026-05-26).
            Lista canon SELLS_SHOW_SHORTCUTS exporta os atalhos da tela Detalhe. */}
        <SellsCheatSheet
          open={cheatOpen}
          onClose={() => setCheatOpen(false)}
          shortcuts={SELLS_SHOW_SHORTCUTS}
          title="Atalhos · Detalhe da venda"
          footerLeft="Vendas opera sem mouse — atalhos persistem em Lista, Caixa, Detalhe e Edição."
        />
      </div>

      {/* KB-9.75 P0 gaps #2/#3 — emit modals abertos pelo gate fiscal do VdNextActionPanel.
          Stub UI 3-step (review → preview XML → mock SEFAZ/Prefeitura). Backend real
          (Modules/NfeBrasil + Modules/NfseBrasil) wire-up no próximo PR. */}
      <VdNfeEmitModal
        open={emitModalKind === 'nfe'}
        venda={
          emitModalKind === 'nfe'
            ? {
                id: headline.id,
                invoice_no: headline.invoice_no,
                customer_name: headline.customer?.name ?? null,
                customer_doc: null,
                itemsList: (props.detail?.lines ?? []).map((l): {
                  id: number;
                  produto: string;
                  ncm?: string;
                  cfop?: string;
                  cst?: string;
                  qtd: number;
                  unit: number;
                  subtotal: number;
                } => ({
                  id: l.id,
                  produto: l.product_name,
                  ncm: '00000000',
                  cfop: '5102',
                  cst: '00',
                  qtd: l.quantity,
                  unit: l.unit_price,
                  subtotal: l.subtotal,
                })),
                total: headline.final_total,
              } satisfies NfeEmitVenda
            : null
        }
        onClose={() => setEmitModalKind(null)}
        onSuccess={() => router.reload({ only: ['detail', 'headline'] })}
      />
      <VdNfseEmitModal
        open={emitModalKind === 'nfse'}
        venda={
          emitModalKind === 'nfse'
            ? {
                id: headline.id,
                invoice_no: headline.invoice_no,
                customer_name: headline.customer?.name ?? null,
                customer_doc: null,
                itemsList: (props.detail?.lines ?? []).map((l) => ({
                  id: l.id,
                  servico: l.product_name,
                  qtd: l.quantity,
                  unit: l.unit_price,
                  subtotal: l.subtotal,
                })),
                total: headline.final_total,
              } satisfies NfseEmitVenda
            : null
        }
        onClose={() => setEmitModalKind(null)}
        onSuccess={() => router.reload({ only: ['detail', 'headline'] })}
      />

      <AlertDialog
        open={confirmarExclusao}
        onOpenChange={(aberto) => {
          if (!aberto && !isDeleting) setConfirmarExclusao(false);
        }}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir a venda #{headline.invoice_no}?</AlertDialogTitle>
            <AlertDialogDescription>
              A venda sai da lista e não dá para desfazer. Se o servidor recusar a exclusão,
              o motivo aparece num aviso.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isDeleting}>Cancelar</AlertDialogCancel>
            <Button variant="destructive" onClick={handleDelete} disabled={isDeleting}>
              {isDeleting ? 'Excluindo…' : 'Excluir venda'}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* KB-9.75 Cowork P2 gaps #8/#9 — overlays print-only.
          Wrapper `sells-cowork` aplica os tokens CSS canon (`.sells-cowork .vd-receipt-paper`).
          Renderizam só quando user seleciona no dropdown "Imprimir" E detail deferred já chegou. */}
      {printMode === 'recibo-80mm' && props.detail && (
        <div className="sells-cowork">
          <SaleReciboPrint80mm
            headline={headline}
            detail={{ linhas: linhasDoPapel(props.detail), payments: comAsBaixas(props.detail.payments, props.detail.recebimentos_financeiro), frete: props.detail.shipping.cost }}
            empresa={props.detail.empresa_no_papel}
            onClose={handleCoworkPrintClose}
          />
        </div>
      )}
      {printMode === 'orcamento-a4' && props.detail && (
        <div className="sells-cowork">
          <SaleOrcamentoA4
            headline={headline}
            detail={{ linhas: linhasDoPapel(props.detail), frete: props.detail.shipping.cost, notes: props.detail.notes }}
            empresa={props.detail.empresa_no_papel}
            onClose={handleCoworkPrintClose}
          />
        </div>
      )}
    </>
  );
}

function formatPct(v: number | null): string {
  return v === null ? '—' : `${v.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

/** UC-FLX-23 · protocolo de entrega: data, quem recebeu, volumes, itens e a assinatura. */
function EntregaSection({ entrega }: { entrega: EntregaVenda }) {
  return (
    <section className="rounded-lg border border-border bg-card p-5" data-testid="entrega-venda">
      <Inline gap={2} className="mb-3">
        <PackageCheck className="h-4 w-4 text-muted-foreground" />
        <h2 className="font-semibold text-sm">Entrega</h2>
        <span className="text-xs text-muted-foreground tabular-nums">{entrega.protocolo}</span>
      </Inline>
      <Grid asChild cols={1} gap={3} className="sm:grid-cols-3 text-sm">
        <dl>
        <div>
          <dt className="text-xs text-muted-foreground">Entregue em</dt>
          <dd className="tabular-nums">{formatDateTime(entrega.registrado_em)}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Recebido por</dt>
          <dd className="font-medium">{entrega.recebido_por}</dd>
          {entrega.documento && <dd className="text-xs text-muted-foreground">{entrega.documento}</dd>}
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Volumes</dt>
          <dd className="tabular-nums">{entrega.volumes ?? 'Não informado'}</dd>
        </div>
        </dl>
      </Grid>
      {entrega.itens.length > 0 && (
        <ul className="mt-3 space-y-1 text-sm">
          {entrega.itens.map((i) => (
            <Inline asChild key={i.linha_id} gap={3} justify="between">
              <li>
              <span>{i.produto ?? `Item ${i.linha_id}`}</span>
              <span className="text-muted-foreground tabular-nums">
                {i.quantidade !== null && `${i.quantidade.toLocaleString('pt-BR')} · `}
                {i.conferido ? 'conferido' : 'não conferido'}
              </span>
              </li>
            </Inline>
          ))}
        </ul>
      )}
      <div className="mt-3 text-sm">
        {entrega.assinatura_url ? (
          <img
            src={entrega.assinatura_url}
            alt={`Assinatura de ${entrega.recebido_por}`}
            className="h-20 rounded border border-border bg-white"
          />
        ) : entrega.sem_assinatura_motivo ? (
          <p className="text-muted-foreground">Sem assinatura: {entrega.sem_assinatura_motivo}</p>
        ) : null}
      </div>
    </section>
  );
}

/** UC-VSHOW-08 · faixa do custo do orçamento: avisa quando o custo de hoje se afastou do guardado. */
function CustoDoOrcamento({ custo }: { custo: CustoOrcamento }) {
  const mudou = custo.itens_mudaram > 0;
  // 'AAAA-MM-DD' formatado pelo texto: `new Date()` leria em UTC e mostraria o dia anterior no Brasil.
  const data = custo.data ? custo.data.slice(0, 10).split('-').reverse().join('/') : null;

  return (
    <div
      role={mudou ? 'status' : undefined}
      data-testid="custo-orcamento"
      className={
        'flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-2.5 border-b border-border text-xs '
        + (mudou ? 'bg-warning-soft text-warning-fg' : 'bg-muted/20 text-muted-foreground')
      }
    >
      <span className="font-medium">
        {mudou
          ? `O custo de ${custo.itens_mudaram} item(s) mudou desde o orçamento${data ? ` (${data})` : ''}`
          : `Custo guardado no orçamento${data ? ` (${data})` : ''}`}
      </span>
      <span className="tabular-nums">
        Custo {formatBRL(custo.total_previsto)} → hoje {formatBRL(custo.total_hoje)}
      </span>
      <span className="tabular-nums">
        Margem {formatPct(custo.margem_prevista_pct)} → {formatPct(custo.margem_hoje_pct)}
      </span>
    </div>
  );
}

/** 'AAAA-MM-DD HH:MM:SS' → 'dd/mm hh:mm', pelo texto (sem `new Date()`, que trocaria o fuso). */
function diaHora(v: string | null): string {
  if (!v) return '';
  const [d = '', h = ''] = v.split(' ');
  const [, m, dia] = d.split('-');
  return `${dia}/${m} ${h.slice(0, 5)}`.trim();
}

/** UC-FLX-04 · faixa do termômetro: o cliente já abriu o orçamento? */
function AcessoDoOrcamento({ acesso }: { acesso: AcessoOrcamento }) {
  let texto = 'Ainda não aberto pelo cliente';
  if (acesso.aberto) {
    texto = `Aberto pelo cliente em ${diaHora(acesso.primeira)}`;
    if (acesso.vezes > 1) {
      texto += ` (${acesso.vezes} vezes, a última em ${diaHora(acesso.ultima)})`;
    }
  }

  return (
    <div
      data-testid="acesso-orcamento"
      className={
        'flex items-center gap-2 px-5 py-2.5 border-b border-border bg-muted/20 text-xs '
        + (acesso.aberto ? 'text-foreground' : 'text-muted-foreground')
      }
    >
      <Eye className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
      <span className="font-medium">{texto}</span>
    </div>
  );
}

const CANAL_PESQUISA: Record<string, string> = { whatsapp: 'WhatsApp', email: 'e-mail' };
const MOTIVO_PESQUISA: Record<string, string> = { opt_out: 'o cliente não aceita mensagens', sem_canal: 'cliente sem WhatsApp nem e-mail',
  sem_contato: 'venda sem cliente', falha_envio: 'o e-mail falhou', pendente: 'em envio' };

/** US-SELL-071 · nota da pesquisa depois da entrega e o atendimento aberto na nota baixa. */
function PesquisaDaEntrega({ pesquisa }: { pesquisa: PesquisaEntrega }) {
  const canal = CANAL_PESQUISA[pesquisa.canal] ?? pesquisa.canal;
  const quando = pesquisa.respondido_em ? pesquisa.respondido_em.slice(0, 10).split('-').reverse().join('/') : null;
  const resumo = pesquisa.nota !== null
    ? `Nota ${pesquisa.nota} de 5${quando ? ` · respondida em ${quando}` : ''}`
    : pesquisa.status === 'enviado'
      ? `Enviada por ${canal}, sem resposta ainda`
      : `Não enviada${pesquisa.motivo ? ` — ${MOTIVO_PESQUISA[pesquisa.motivo] ?? pesquisa.motivo}` : ''}`;
  return (
    <section className="rounded-lg border border-border bg-card p-5" data-testid="pesquisa-entrega">
      <Inline gap={2} className="mb-3">
        <Smile className="h-4 w-4 text-muted-foreground" />
        <h2 className="font-semibold text-sm">Pesquisa de satisfação</h2>
      </Inline>
      <div className="space-y-1 text-sm">
        <p className={pesquisa.nota !== null ? 'font-semibold tabular-nums' : 'text-muted-foreground'}>{resumo}</p>
        {pesquisa.atendimento && (
          <p className="text-muted-foreground">
            Atendimento no CRM: {pesquisa.atendimento.titulo}
            {pesquisa.atendimento.url && (
              <> · <a className="underline" href={pesquisa.atendimento.url}>abrir agenda</a></>
            )}
          </p>
        )}
      </div>
    </section>
  );
}

/** Custo da linha (guardado e de hoje), só quando o orçamento trouxe custo. */
function CustoDaLinha({ linha }: { linha?: CustoOrcamento['linhas'][number] }) {
  if (!linha || linha.previsto === null) return null;

  return (
    <div className={'text-xs tabular-nums ' + (linha.mudou ? 'text-warning-fg' : 'text-muted-foreground')}>
      Custo {formatBRL(linha.previsto)}
      {linha.hoje !== null && ` · hoje ${formatBRL(linha.hoje)}`}
    </div>
  );
}

interface ShowDetailSectionsProps {
  detail?: ShowDetail;
  headline: Headline;
  /** P4 parking lot #11 — bump pro SaleTimeline unified re-fetch. */
  timelineRefreshKey?: number;
}

/** No celular as cinco colunas não cabem: o produto ocupa a linha inteira e, embaixo, a conta com o subtotal à direita (UC-VSHOW-52). */
const LINHA_NO_CELULAR = 'max-sm:flex max-sm:flex-wrap max-sm:items-baseline max-sm:gap-x-2 max-sm:gap-y-1 max-sm:px-5 max-sm:py-3 max-sm:[&>td]:p-0';
const UNITARIO_NO_CELULAR = "max-sm:before:content-['×_']";

function ShowDetailSections({ detail, headline, timelineRefreshKey = 0 }: ShowDetailSectionsProps) {
  if (!detail) return <DetailSkeleton />;
  const itensTexto = detail.itens_texto ?? [];
  const aParte = detail.valores_a_parte ?? [];
  const recebimentos = detail.recebimentos_financeiro ?? [];
  const porDevolucao = Math.min(headline.por_devolucao ?? 0, headline.total_paid);
  const emDinheiro = headline.total_paid - porDevolucao;
  const parcelasAbertas = detail.parcelas_abertas ?? [];
  const nomeDaForma = (p: SalePayment) => p.forma ?? PAYMENT_METHOD_LABEL[p.method] ?? p.method;

  return (
    <>
      {/* Linhas da venda */}
      <section className="rounded-lg border border-border bg-card overflow-hidden">
        <div className="flex items-center gap-2 px-5 py-3 border-b border-border bg-muted/30">
          <Package className="h-4 w-4 text-muted-foreground" />
          <h2 className="font-semibold text-sm">Itens da venda</h2>
          <span className="ml-auto text-xs text-muted-foreground">
            {quantos(detail.lines.length + itensTexto.length + aParte.length, 'item', 'itens')}
          </span>
        </div>
        {detail.acesso && <AcessoDoOrcamento acesso={detail.acesso} />}
        {detail.custo && <CustoDoOrcamento custo={detail.custo} />}
        {detail.lines.length === 0 && itensTexto.length === 0 && aParte.length === 0 ? (
          <EmptyState
            icon="package"
            title="Nenhum item"
            description="Esta venda não tem produtos."
          />
        ) : (
          <table className="w-full text-sm max-sm:block">
            <thead className="max-sm:hidden text-xs text-muted-foreground uppercase tracking-wide">
              <tr className="border-b border-border">
                <th className="text-left px-5 py-2 font-medium">Produto</th>
                <th className="text-right px-3 py-2 font-medium">Qtd</th>
                <th className="text-right px-3 py-2 font-medium">Unit</th>
                <th className="text-right px-3 py-2 font-medium">Desc.</th>
                <th className="text-right px-5 py-2 font-medium">Subtotal</th>
              </tr>
            </thead>
            <tbody className="max-sm:block">
              {detail.lines.map((line, idx) => (
                <tr
                  key={line.id}
                  className={cn(LINHA_NO_CELULAR, idx % 2 === 0 ? 'bg-transparent' : 'bg-muted/20')}
                >
                  <td className="px-5 py-3 max-sm:w-full">
                    <div className="font-medium">{line.product_name}{line.variacao && <span className="font-normal"> · {line.variacao}</span>}</div>
                    {line.product_sku && (
                      <div className="text-xs text-muted-foreground">{line.product_sku}</div>
                    )}
                    {line.medida && <div className="text-xs text-muted-foreground">{line.medida}</div>}
                    {line.note && <div className="mt-1 whitespace-pre-line text-xs text-muted-foreground">{line.note}</div>}
                    <CustoDaLinha linha={detail.custo?.linhas.find((c) => c.id === line.id)} />
                  </td>
                  <td className="px-3 py-3 whitespace-nowrap text-right tabular-nums">
                    {Number(line.quantity).toLocaleString('pt-BR', { maximumFractionDigits: 4 })} {unidadeDeMedida(line.unit ?? '')}
                  </td>
                  <td className={cn(UNITARIO_NO_CELULAR, 'px-3 py-3 text-right tabular-nums')}>
                    {formatBRL(line.unit_price)}
                  </td>
                  <td className={cn('px-3 py-3 text-right tabular-nums text-muted-foreground', line.discount > 0 ? "max-sm:before:content-['desc._']" : 'max-sm:hidden')}>
                    {line.discount > 0 ? formatBRL(line.discount) : '—'}
                  </td>
                  <td className="px-5 py-3 text-right tabular-nums font-semibold max-sm:ml-auto">
                    {formatBRL(line.subtotal)}
                  </td>
                </tr>
              ))}
              {itensTexto.map((item) => (
                <tr key={`texto-${item.id}`} className={cn(LINHA_NO_CELULAR, 'border-t border-border')} data-item-so-texto>
                  <td className="px-5 py-3 max-sm:w-full">
                    <div className="font-medium">{item.descricao}</div>
                    <div className="text-xs text-muted-foreground">
                      {item.codigo ? `${item.codigo} · ` : ''}produto não cadastrado
                    </div>
                  </td>
                  <td className="px-3 py-3 text-right tabular-nums">
                    {item.quantidade} {item.unidade ?? ''}
                  </td>
                  <td className={cn(UNITARIO_NO_CELULAR, 'px-3 py-3 text-right tabular-nums')}>
                    {item.valor_unitario !== null ? formatBRL(item.valor_unitario) : '—'}
                  </td>
                  <td className="px-3 py-3 text-right tabular-nums text-muted-foreground max-sm:hidden">—</td>
                  <td className="px-5 py-3 text-right tabular-nums font-semibold max-sm:ml-auto">
                    {item.valor_unitario !== null ? formatBRL(item.valor_unitario * item.quantidade) : '—'}
                  </td>
                </tr>
              ))}
              {aParte.map((v, i) => (
                <tr key={`a-parte-${i}`} className={cn(LINHA_NO_CELULAR, 'border-t border-border')} data-valor-a-parte>
                  <td className="px-5 py-3 font-medium" colSpan={4}>{v.nome}</td>
                  <td className="px-5 py-3 text-right tabular-nums font-semibold max-sm:ml-auto">{formatBRL(v.valor)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>

      {/* Pagamentos */}
      <section className="rounded-lg border border-border bg-card overflow-hidden">
        <div className="flex items-center gap-2 px-5 py-3 border-b border-border bg-muted/30">
          <CreditCard className="h-4 w-4 text-muted-foreground" />
          <h2 className="font-semibold text-sm">Pagamentos</h2>
          <span className="ml-auto text-xs text-muted-foreground">{quantos(detail.payments.length + recebimentos.length, 'lançamento', 'lançamentos')}</span>
        </div>
        {detail.payments.length === 0 && recebimentos.length === 0 ? (
          <EmptyState
            icon="credit-card"
            title={emDinheiro > 0.005 ? 'Recebida pelo Financeiro' : porDevolucao > 0 ? 'Abatida por devolução' : 'Nenhum pagamento registrado'}
            description={[
              porDevolucao > 0 && `A devolução abateu ${formatBRL(porDevolucao)} da conta, sem entrada de dinheiro.`,
              emDinheiro > 0.005 && `Entraram ${formatBRL(emDinheiro)} pela baixa do título; a forma e a data estão no Financeiro.`,
              headline.sem_cobranca && 'Bonificação: entrega sem cobrança.',
              faltaDaVenda(headline) > 0 && `Falta receber ${formatBRL(faltaDaVenda(headline))}.`,
              (headline.a_descontar ?? 0) > 0 && `Há ${formatBRL(headline.a_descontar ?? 0)} de devolução a descontar no acerto.`,
            ].filter(Boolean).join(' ') || 'Esta venda não tem valor a receber.'}
          />
        ) : (
          <div className="divide-y divide-border">
            {detail.payments.map((p) => (
              <div key={p.id} className="flex items-center justify-between px-5 py-3">
                <div className="space-y-0.5">
                  <div className="font-medium text-sm">
                    {p.troco && 'Troco em '}{nomeDaForma(p)}
                  </div>
                  {p.paid_on && (
                    <div className="text-xs text-muted-foreground">
                      {formatDateTime(p.paid_on)}
                    </div>
                  )}
                  {p.note && (
                    <div className="text-xs text-muted-foreground italic">{p.note}</div>
                  )}
                </div>
                <Inline gap={2} align="center" className="text-right tabular-nums font-semibold">
                  {formatBRL(p.amount)}
                  {detail.excluir_pagamentos?.includes(p.id) && (
                    <ExcluirPagamento id={p.id} valor={formatBRL(p.amount)} forma={nomeDaForma(p)} onExcluiu={() => router.reload()} />
                  )}
                </Inline>
              </div>
            ))}
          </div>
        )}
        {/* UC-VSHOW-34: o que entrou pela tela do Financeiro. Só leitura; desfazer é lá. */}
        {recebimentos.length > 0 && (
          <div className={detail.payments.length > 0 ? 'border-t border-border' : undefined} data-testid="recebimentos-financeiro">
            <h3 className="px-5 pt-3 text-xs text-muted-foreground">Recebido pelo Financeiro</h3>
            <ul className="divide-y divide-border">
              {recebimentos.map((r) => (
                <Inline asChild key={r.id} gap={3} align="center" justify="between" className="px-5 py-3">
                  <li>
                    <div className="space-y-0.5">
                      <div className="font-medium text-sm">{r.forma}</div>
                      <div className="text-xs text-muted-foreground">{fmtDataBr(r.data)}</div>
                    </div>
                    <span className="tabular-nums font-semibold">{formatBRL(r.valor)}</span>
                  </li>
                </Inline>
              ))}
            </ul>
          </div>
        )}
        {parcelasAbertas.length > 0 && (
          <div className="border-t border-border" data-testid="parcelas-abertas">
            <h3 className="px-5 pt-3 text-xs text-muted-foreground">Parcelas a receber</h3>
            <ul className="divide-y divide-border">
              {parcelasAbertas.map((p) => (
                <Inline asChild key={`${p.numero}-${p.vencimento}`} gap={3} align="center" justify="between" className="px-5 py-3">
                  <li>
                    <div className="space-y-0.5">
                      <div className="font-medium text-sm">{p.numero ? `Parcela ${p.numero}` : 'Falta receber'}{p.forma && ` · ${p.forma}`}</div>
                      <div className="text-xs text-muted-foreground">{/^\d/.test(p.vencimento) ? `vence em ${p.vencimento}` : p.vencimento}</div>
                    </div>
                    <span className="tabular-nums font-semibold">{formatBRL(p.valor)}</span>
                  </li>
                </Inline>
              ))}
            </ul>
          </div>
        )}
      </section>

      {/* Frete (se houver) */}
      {detail.shipping.cost > 0 && (
        <section className="rounded-lg border border-border bg-card p-5">
          <div className="flex items-center gap-2 mb-3">
            <MapPin className="h-4 w-4 text-muted-foreground" />
            <h2 className="font-semibold text-sm">Frete</h2>
          </div>
          <div className="space-y-1 text-sm">
            {detail.shipping.address && (
              <p className="text-muted-foreground">{detail.shipping.address}</p>
            )}
            {detail.shipping.details && (
              <p className="text-muted-foreground italic">{detail.shipping.details}</p>
            )}
            <p className="font-semibold tabular-nums mt-2">
              Custo: {formatBRL(detail.shipping.cost)}
            </p>
          </div>
        </section>
      )}

      {detail.pesquisa && <PesquisaDaEntrega pesquisa={detail.pesquisa} />}

      {/* Histórico unificado — P4 parking lot #11 (FSM + payments + activities
          + comments + audit num único stream cronológico reverso). */}
      <section className="rounded-lg border border-border bg-card overflow-hidden sells-cowork-show">
        <div className="flex items-center gap-2 px-5 py-3 border-b border-border bg-muted/30">
          <h2 className="font-semibold text-sm">Histórico</h2>
          <span className="ml-auto text-xs text-muted-foreground">
            Etapas, pagamentos e anotações
          </span>
        </div>
        <div className="px-5 py-4">
          <SaleTimeline
            saleId={headline.id}
            enabled
            mode="unified"
            refreshKey={timelineRefreshKey}
          />
        </div>
      </section>
    </>
  );
}

SellsShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
