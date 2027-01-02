// US-SELL-008 — Drawer lateral direito de detalhes da venda (pattern Cockpit canon).
// Refs: exemplo Officeimpresso/OS Anthropic claude.ai/design (gold-standard Wagner aprovou),
//        Pages/Forja/Board/DetailSheet.tsx (pattern fonte interno).

import { useCallback, useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
  AlertTriangle,
  CheckCircle2,
  Copy,
  CreditCard,
  ExternalLink,
  FileText,
  Loader2,
  MonitorPlay,
  Package,
  Pencil,
  Phone,
  Plus,
  MoreHorizontal,
  Printer,
  Receipt,
  Undo2,
  X,
} from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetDescription,
} from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import SubNav from '@/Components/shared/SubNav';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { toast } from 'sonner';
import MultaEJuros from '@/Components/shared/MultaEJuros';
import ExcluirPagamento from './ExcluirPagamento';
import { unidadeDeMedida } from './v3/calculo-item';
import { useCockpit } from '@/Hooks/useCockpit';
import useDevidoDaVenda from './useDevidoDaVenda';
import { hojeLocal } from './visaoSalva';
import FiscalSection from './FiscalSection';
import FsmActionPanel from './FsmActionPanel';
import SaleTimeline from './SaleTimeline';
import CriarOsButton from './CriarOsButton';
import { printSaleReceipt, type PrintSaleMode } from '@/Lib/printSaleReceipt';
import MandarAjustar from './MandarAjustar';
import ImprimirCupomDePresente from './ImprimirCupomDePresente';
import { ImprimirCrediario, QuemRetirou, type VendaNoCrediario } from './VendaNoCrediario';
// US-SELL-COWORK-R2-IA — painel ✦ IA do drawer (Cowork KB-9.75 Onda 2).
// Toggle ON via botão ✦ no header; chama POST /sells/{id}/ai-ask (3 modos).
import SaleAiPanel from './SaleAiPanel';
// US-SELL-COWORK-R3-CURADORIA — Onda 3 KB-9.75:
// comentários inline por item · audit trail · linkify cross-link.
import SaleItemComments, { useSaleItemComments } from './SaleItemComments';
import SaleAuditTrail, { type SaleAuditInput } from './SaleAuditTrail';
import SaleLinkifier from './SaleLinkifier';
// US-SELL-COWORK-R4-DISTRIBUICAO — Onda 4 KB-9.75:
// transcript A4 print · presentation fullscreen · WhatsApp message preview.
import SaleTranscriptPDF from './SaleTranscriptPDF';
import { cn } from '@/Lib/utils';
import { EMBAIXO_DA_FAIXA } from './embaixoDaFaixa';
import { comAsBaixas, faltaDaVenda, pagoPorDevolucao, type CobrancaDaVenda, type EmpresaNoPapel, type RecebimentoDoFinanceiro } from './papel-da-venda';
import SalePresentationMode from './SalePresentationMode';
import SaleMessagePreview from './SaleMessagePreview';
// F3 PaymentGateway UI Tela 3 — chip cobrança vinculada (ADR 0144 + ADR 0170).
import CobrancaChip, { type CobrancaState } from './CobrancaChip';
// Núcleo da gráfica V3 (US-SELL-083) — cartão do gerente (decide na gaveta), painel da produção e a vaga de faturar/receber.
import { CartaoDoGerente } from './sale-sheet/CartaoDoGerente';
import { ProducaoDaVenda } from './sale-sheet/ProducaoDaVenda';
import { FaturarReceber } from './sale-sheet/FaturarReceber';
import { ABAS_VENDA, type AbaVenda } from './sale-sheet/abasDaVenda';
import { fmtDataBr } from '@/Lib/datetime-br';

interface Customer {
  id: number;
  name: string;
  secondary: string | null;
  mobile: string | null;
  email: string | null;
}

interface Line {
  id: number;
  product_name: string | null;
  /** Tamanho e cor da peça; nulo sem grade. */
  variacao?: string | null;
  /** "3 peças de 2,37 × 0,73 m"; nulo quando o item não foi vendido por medida. */
  medida?: string | null;
  /** Sigla da unidade do item vendido por medida: "5,19 m²" no lugar de "5,19×". */
  unidade?: string | null;
  product_sku: string | null;
  quantity: number;
  unit_price: number;
  discount: number;
  /** Quanto o desconto do item tirou, em reais; zero quando o preço gravado já é o líquido (UC-SH-36). */
  desconto_da_linha?: number;
  subtotal: number;
}

interface Payment {
  id: number;
  amount: number;
  method: string;
  /** Nome da forma, com o que a empresa deu às vagas livres. */
  forma?: string | null;
  paid_on: string | null;
  note: string | null;
  troco?: boolean;
}

interface SaleDetail extends CobrancaDaVenda {
  id: number;
  invoice_no: string;
  transaction_date: string;
  final_total: number;
  /** Só vem com a chave `juros_no_crediario` ligada. */
  cobra_atraso?: boolean;
  total_paid: number;
  tax_amount: number;
  discount_amount: number;
  /** 'fixed' = R$ direto · 'percentage' = % sobre o subtotal. Espelha Create/Edit.tsx. */
  discount_type: 'fixed' | 'percentage' | null;
  shipping_charges: number;
  payment_status: string;
  shipping_status: string | null;
  status: string;
  additional_notes: string | null;
  customer: Customer | null;
  location: { id: number; name: string } | null;
  /** Empresa e vendedor no alto do "Resumo" impresso (UC-VSHOW-43). */
  empresa_no_papel?: EmpresaNoPapel;
  vendedor?: string | null;
  lines: Line[];
  payments: Payment[];
  /** As formas pelo nome ("Dinheiro + PIX"), com o que entrou pelo Financeiro. */
  forma_pagamento?: string | null;
  /** Baixas feitas na tela do Financeiro: lista própria, só leitura. */
  recebimentos_financeiro?: RecebimentoDoFinanceiro[];
  /** false = o plano da empresa não tem oficina nem produção: sem "Criar OS". */
  os_liberada?: boolean;
  /** Todos os itens são serviço: a nota é a NFS-e, e NF-e e NFC-e não são oferecidas. */
  so_servico?: boolean;
  nota_emitida?: boolean;
  /** Os que a pessoa pode excluir: o do banco, o do extrato, o da folha e o troco ficam de fora. */
  excluir_pagamentos?: number[];
  urls: {
    edit: string;
    print: string;
    /** Devolução (venda retorno). null/ausente quando sem permissão access_sell_return. */
    sell_return_add?: string | null;
    /** UC-SH-18 — orçamento reaberto na Venda V3. null/ausente fora de orçamento ou sem permissão de alterar. */
    editar_v3?: string | null;
  };
  /** F3 PaymentGateway — cobrança vinculada (ADR 0144 + 0170). null = não emitida. */
  cobranca?: CobrancaState | null;
  /** Crediário (chave `crediario`): papel das parcelas e quem retirou. null = desligada ou sem parcelas. */
  crediario?: VendaNoCrediario | null;
  /** Endereço do cupom de presente (chave `cupom_de_presente`). null = desligada ou venda não finalizada. */
  cupom_de_presente?: string | null;
  /** Endereço da ordem de entrega (função `ordem_de_entrega`). null = desligada ou venda não finalizada. */
  ordem_de_entrega?: string | null;
  /** Endereço de Ajuste e bainha com esta venda (chave `ajuste_de_peca`). */
  ajuste_da_peca?: string | null;
  /** Empresa com o pacote fiscal_module (lote 3.3 NfeBrasil). false = sem a seção fiscal. */
  fiscal_liberado?: boolean;
  /** P-031 — venda de onde esta foi duplicada (null = não duplicada). */
  duplicated_from?: VendaRef | null;
  /** P-031 — vendas duplicadas a partir desta. */
  duplicated_into?: VendaRef[];
}

interface VendaRef {
  id: number;
  invoice_no: string;
}

interface Props {
  saleId: number | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** US-SELL-COWORK-R2-IA — quando true, abre o painel IA assim que drawer monta. */
  initialAiOpen?: boolean;
  /** Aba em que a venda abre, vinda do link (`/sells?open=ID&aba=fiscal`). Sem ela, abre em Itens. */
  initialAba?: AbaVenda;
  /** Abre já na confirmação de cancelar a venda (UC-SIDX-43). */
  cancelarAoAbrir?: boolean;
  onSaleChanged?: () => void;
}

const PAYMENT_METHODS_OPTIONS = [
  { value: 'cash', label: 'Dinheiro' },
  { value: 'custom_pay_1', label: 'PIX' },
  { value: 'card', label: 'Cartão' },
  { value: 'bank_transfer', label: 'Transferência' },
  { value: 'custom_pay_2', label: 'Boleto' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'other', label: 'Outros' },
];

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

const formatBRL = (value: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);

const formatPercent = (value: number) =>
  new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }).format(value) + '%';

const formatDate = (iso: string) => {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d);
};

/** "14/05/2026 às 08:50" — linha de data do cabeçalho, como no protótipo. */
const formatDataHora = (iso: string) => {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const data = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(d);
  const hora = new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit' }).format(d);
  return `${data} às ${hora}`;
};

/** Quantidade do item: inteiro sem casas, fracionado com até 3 (12,5 m² → "12,5"). */
const formatQtd = (q: number) => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(q);

const PAYMENT_METHOD_LABEL: Record<string, string> = {
  cash: 'Dinheiro',
  card: 'Cartão',
  cheque: 'Cheque',
  bank_transfer: 'Transferência',
  other: 'Outros',
  custom_pay_1: 'Pix',
  custom_pay_2: 'Boleto',
  custom_pay_3: 'Crediário',
};

const PAYMENT_STATUS_LABEL: Record<string, string> = {
  paid: 'Pago',
  due: 'A receber',
  partial: 'Parcial',
  bonificacao: 'Bonificação',
};

const PAYMENT_STATUS_STYLE: Record<string, string> = {
  paid: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300',
  due: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300',
  partial: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300',
};

export default function SaleSheet({
  saleId,
  open,
  onOpenChange,
  onSaleChanged,
  initialAiOpen = false,
  initialAba = 'itens',
  cancelarAoAbrir = false,
}: Props) {
  const cockpit = useCockpit();
  const [data, setData] = useState<SaleDetail | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Abas da gaveta (protótipo: Itens · Fiscal · Pagamento · Timeline · ✦ IA). A ✦ IA substitui o
  // antigo botão de abrir/fechar a IA (US-SELL-COWORK-R2-IA); entrada via ⌘K ✦ abre direto nela.
  const [aba, setAba] = useState<AbaVenda>(initialAiOpen ? 'ia' : initialAba);
  // US-SELL-COWORK-R3-CURADORIA — hook compartilhado de comentários por item.
  const itemComments = useSaleItemComments();
  // US-SELL-COWORK-R4-DISTRIBUICAO — overlays transcript A4 + presentation fullscreen.
  const [transcriptOpen, setTranscriptOpen] = useState(false);
  const [presentationOpen, setPresentationOpen] = useState(false);
  // /sells/{id}/print só responde a AJAX — target="_blank" devolvia tela branca.
  const [isPrinting, setIsPrinting] = useState(false);
  // Cada venda abre na aba Itens; entrada via ⌘K ✦ (initialAiOpen) abre na ✦ IA, e a do link na aba pedida.
  useEffect(() => {
    setAba(saleId != null && initialAiOpen ? 'ia' : initialAba);
  }, [saleId, initialAiOpen, initialAba]);

  // State pra "Adicionar pagamento" inline.
  const [showAddPayment, setShowAddPayment] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [paymentError, setPaymentError] = useState<string | null>(null);
  const [paymentDraft, setPaymentDraft] = useState({
    amount: '',
    method: 'custom_pay_1',
    paid_on: hojeLocal(),
    note: '',
  });

  const fetchData = useCallback(async () => {
    if (!saleId) return;
    setLoading(true);
    setError(null);
    try {
      const r = await fetch(`/sells/${saleId}/sheet-data`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const json = await r.json();
      setData(json);
    } catch (e) {
      setError(String((e as Error)?.message || e));
    } finally {
      setLoading(false);
    }
  }, [saleId]);

  useEffect(() => {
    if (!saleId || !open) {
      setData(null);
      setError(null);
      setShowAddPayment(false);
      setPaymentError(null);
      return;
    }
    fetchData();
  }, [saleId, open, fetchData]);

  // Parcela vencida com multa e juros da loja (chave `juros_no_crediario`): o servidor diz quanto é.
  const atraso = useDevidoDaVenda(showAddPayment && data?.cobra_atraso ? saleId : null, paymentDraft.paid_on, (v) =>
    setPaymentDraft((d) => ({ ...d, amount: v.toFixed(2) })));

  const handleSubmitPayment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!saleId) return;
    setSubmitting(true);
    setPaymentError(null);
    try {
      const res = await fetch(`/sells/${saleId}/quick-payment`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': getCsrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          amount: Number(paymentDraft.amount.replace(',', '.')),
          method: paymentDraft.method,
          paid_on: paymentDraft.paid_on,
          note: paymentDraft.note || null,
          ...(atraso.dispensar ? { dispensar_acrescimo: 1 } : {}),
        }),
      });
      const json = await res.json();
      if (!res.ok || !json.success) {
        const validation = json.errors
          ? Object.values(json.errors).flat().join(' · ')
          : json.msg || 'Falha ao registrar pagamento.';
        setPaymentError(validation);
        return;
      }
      // Sucesso — fecha form, reseta draft, refetcha sheet, notifica Index.
      setShowAddPayment(false);
      setPaymentDraft({ amount: '', method: 'custom_pay_1', paid_on: hojeLocal(), note: '' });
      await fetchData();
      onSaleChanged?.();
    } catch (err) {
      setPaymentError(String((err as Error)?.message || err));
    } finally {
      setSubmitting(false);
    }
  };

  const nomeDaForma = (p: Payment) => p.forma ?? PAYMENT_METHOD_LABEL[p.method] ?? p.method;
  const recebimentos = data?.recebimentos_financeiro ?? [];
  const formaPagamento = data?.forma_pagamento ?? (data?.payments[0] ? nomeDaForma(data.payments[0]) : null);

  const saldoDevedor = data ? faltaDaVenda(data) : 0;
  const notaDoPago = data ? pagoPorDevolucao(data, formatBRL) : null;
  // UC-VSHOW-49: a bonificação não está "a receber"; é entrega sem cobrança.
  const situacao = data?.sem_cobranca ? 'bonificacao' : (data?.payment_status ?? '');

  // Resumo de valores — espelha a fórmula canônica de Sells/Create.tsx:
  //   subtotalProdutos = Σ (qty × unit_price − desconto_linha)  [já vem pronto em l.subtotal]
  //   descontoVenda    = type==='percentage' ? subtotal×amount/100 : amount  ('fixed')
  // Display-only: o Total exibido é sempre o final_total autoritativo do backend (nunca recalculado).
  const subtotalProdutos = data
    ? data.lines.reduce((sum, l) => sum + l.subtotal, 0)
    : 0;
  const descontoVenda = data
    ? data.discount_type === 'percentage'
      ? (subtotalProdutos * data.discount_amount) / 100
      : data.discount_amount
    : 0;

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="right"
        container={cockpit} /* fora do .cockpit a letra e o tema escuro do app não chegam */
        className={cn(EMBAIXO_DA_FAIXA, 'w-full sm:max-w-[560px] flex flex-col gap-0 p-0 overflow-hidden')}
      >
        {/* UC-SIDX-11 — enquanto carrega (ou se a carga falha) a gaveta também precisa de título:
            sem ele o Radix acusa "DialogContent requires a DialogTitle" no console e o leitor de
            tela anuncia uma janela sem nome (T6 do teste de usabilidade por tarefa). */}
        {(loading || !data) && (
          <SheetTitle className="sr-only">
            {error && !loading ? 'Não foi possível carregar a venda' : 'Carregando a venda'}
          </SheetTitle>
        )}
        {(loading || !data) && (
          <SheetDescription className="sr-only">Detalhes da venda selecionada na lista.</SheetDescription>
        )}

        {loading && (
          <div className="flex-1 flex items-center justify-center" aria-busy="true">
            <Loader2 className="h-6 w-6 animate-spin text-muted-foreground" aria-hidden="true" />
          </div>
        )}

        {error && !loading && (
          <div className="flex-1 flex items-center justify-center p-6 text-center">
            <div>
              <AlertTriangle className="h-8 w-8 text-destructive mx-auto mb-2" />
              <p className="text-sm text-foreground font-medium">Não foi possível carregar a venda</p>
              <p className="text-xs text-muted-foreground mt-1">{error}</p>
            </div>
          </div>
        )}

        {!loading && data && (
          <>
            {/* Cabeçalho — gabarito do protótipo (`vendas-page.jsx` VendaDetailDrawer, .os-drawer-head):
                à esquerda nº · cliente · observação · data e local; à direita total · situação · Editar.
                O nome acessível da gaveta segue "Venda <número>" (UC-SIDX-11) pelo trecho sr-only. */}
            {/* No celular o total e o Editar descem para a linha de baixo: ao lado, espremiam o nome e a data. */}
            <SheetHeader className="px-6 pt-5 pb-4 border-b border-border space-y-0 max-sm:px-4 max-sm:pt-4 max-sm:pb-2">
              <div className="flex items-start gap-3 pr-8 max-sm:flex-col max-sm:items-stretch max-sm:gap-1 max-sm:pr-0">
                <div className="min-w-0 flex-1 space-y-1 max-sm:pr-10">
                  <span className="font-mono text-[11px] text-muted-foreground">#{data.invoice_no}</span>
                  <SheetTitle className="text-[17px] font-semibold tracking-tight text-foreground leading-snug">
                    <span className="sr-only">Venda {data.invoice_no} — </span>
                    {data.customer ? data.customer.name : 'Cliente não informado'}
                  </SheetTitle>
                  {data.customer?.secondary && (
                    <p className="text-[12.5px] text-muted-foreground">{data.customer.secondary}</p>
                  )}
                  <SheetDescription className="text-xs text-muted-foreground">
                    {formatDataHora(data.transaction_date)}
                    {data.location && ` · ${data.location.name}`}
                  </SheetDescription>
                  <QuemRetirou crediario={data.crediario} />
                  {(data.customer?.mobile || data.customer?.email) && (
                    <Inline gap={3} wrap className="text-xs text-muted-foreground">
                      {data.customer?.mobile && (
                        <span className="inline-flex items-center gap-1">
                          <Phone size={11} aria-hidden="true" />
                          {data.customer.mobile}
                        </span>
                      )}
                      {data.customer?.email && (
                        <span className="inline-flex items-center gap-1">
                          <ExternalLink size={11} aria-hidden="true" />
                          {data.customer.email}
                        </span>
                      )}
                    </Inline>
                  )}
                  {data.duplicated_from && (
                    <Inline gap={2} className="text-muted-foreground text-xs" data-testid="sale-duplicada-de">
                      <Copy size={12} />
                      Duplicada de{' '}
                      <Link href={`/sells/${data.duplicated_from.id}`} className="underline">
                        #{data.duplicated_from.invoice_no}
                      </Link>
                    </Inline>
                  )}
                  {(data.duplicated_into?.length ?? 0) > 0 && (
                    <Inline gap={2} wrap className="text-muted-foreground text-xs" data-testid="sale-duplicada-em">
                      <Copy size={12} />
                      Duplicada em
                      {data.duplicated_into!.map((v) => (
                        <Link key={v.id} href={`/sells/${v.id}`} className="underline">
                          #{v.invoice_no}
                        </Link>
                      ))}
                    </Inline>
                  )}
                </div>
                <div className="flex flex-shrink-0 flex-wrap items-center justify-end gap-2.5 max-sm:justify-start">
                  <span className="font-mono text-lg font-bold tracking-tight tabular-nums text-foreground">
                    {formatBRL(data.final_total)}
                  </span>
                  {data.status === 'draft' ? (
                    // Rascunho (pílula Rascunhos da consulta): não tem pagamento — o selo diz o estado real.
                    <span className="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                      Rascunho
                    </span>
                  ) : (
                    <PaymentBadge status={situacao} />
                  )}
                  {data.shipping_status && data.shipping_status !== 'delivered' && (
                    <span className="inline-flex items-center rounded-full border border-warning/20 bg-warning-soft px-2.5 py-0.5 text-[11px] font-medium text-warning-fg">
                      Frete: {data.shipping_status}
                    </span>
                  )}
                  <Button size="sm" variant="ghost" asChild className="h-7 px-2 text-xs max-sm:ml-auto max-sm:h-11 max-sm:px-3" title="Editar venda">
                    <Link href={data.urls.edit}>
                      <Pencil size={11} className="mr-1" aria-hidden="true" />
                      {data.status === 'draft' ? 'Continuar venda' : 'Editar'}
                    </Link>
                  </Button>
                </div>
              </div>
            </SheetHeader>

            {/* Conteúdo com rolagem: etapa · produção · abas (fixas no topo ao rolar) · conteúdo da aba */}
            <div className="flex-1 overflow-y-auto bg-muted/20">
              {/* Etapa do fluxo — painel único (protótipo fsm-etapa.jsx); substitui a antiga seção
                  "Pipeline FSM" do fim da gaveta. Segue executando as transições (UC-SIDX-17). */}
              <div className="px-5 pt-3">
                <FsmActionPanel
                  saleId={data.id}
                  enabled={open}
                  variante="etapa"
                  cancelarAoAbrir={cancelarAoAbrir}
                  onTransition={() => {
                    // Refresh sheet-data + history após transição bem-sucedida
                    void fetchData();
                    onSaleChanged?.();
                  }}
                />
              </div>

              {/* Núcleo da gráfica V3 (US-SELL-083): o que o gerente propõe sobre a venda e as OS dela
                  (só o dono vê, e decide ali mesmo: onda D, UC-MOTOR-300..310), e o painel das OS do
                  PCP — etapa, prova da arte, material e "Entregue" travado. Somem quando não há nada a
                  mostrar. No protótipo a produção da venda fica logo abaixo da etapa. Faturar e receber
                  saíram daqui em 2026-12-18 ([L]): empurravam as abas para baixo da dobra, e o protótipo
                  não tem bloco entre a produção e as abas. O checklist da nota mora na aba Fiscal e o
                  a receber, com o "Receber", na aba Pagamento. */}
              <div className="px-5 pt-3 space-y-3 empty:hidden">
                <CartaoDoGerente transactionId={data.id} enabled={open} />
                <ProducaoDaVenda
                  transactionId={data.id}
                  enabled={open}
                  numeroVenda={data.invoice_no}
                  nomeCliente={data.customer?.name ?? null}
                  celularCliente={data.customer?.mobile ?? null}
                />
              </div>

              <AbasDaVenda
                aba={aba}
                onAba={setAba}
                contagens={{ itens: data.lines.length, pagamento: data.payments.length + recebimentos.length }}
              />

              <div
                role="tabpanel"
                aria-label={ABAS_VENDA.find((t) => t.key === aba)?.label}
                className="px-6 py-4 space-y-6"
              >
                {aba === 'itens' && (
                  <>
                    <Section title="Itens da venda">
                      {data.lines.length === 0 ? (
                        <p className="text-xs text-muted-foreground">Sem produtos.</p>
                      ) : (
                        <div className="rounded-lg border border-border bg-card overflow-hidden">
                          {data.lines.map((l, idx) => (
                            <div
                              key={l.id}
                              className="grid grid-cols-[minmax(0,1fr)_60px_76px_92px_auto] items-center gap-3 border-b max-sm:grid-cols-[auto_minmax(0,1fr)_auto_auto] max-sm:gap-y-1 max-sm:[&>:first-child]:col-span-full border-border/60 px-3.5 py-2.5 text-[12.5px] last:border-b-0"
                            >
                              <div className="min-w-0">
                                <b className="block font-semibold text-foreground">{l.product_name ?? '—'}{l.variacao && <span className="font-normal"> · {l.variacao}</span>}</b>
                                {l.product_sku && (
                                  <small className="block font-mono text-[11px] text-muted-foreground">
                                    {l.product_sku}
                                  </small>
                                )}
                                {l.medida && <small className="block text-[11px] text-muted-foreground">{l.medida}</small>}
                                {(l.desconto_da_linha ?? 0) > 0 && <small className="block text-[11px] text-muted-foreground">desconto de {formatBRL(l.desconto_da_linha ?? 0)}</small>}
                              </div>
                              <span className="text-right font-mono tabular-nums text-muted-foreground">
                                {formatQtd(l.quantity)}{l.medida && l.unidade ? ` ${unidadeDeMedida(l.unidade)}` : '×'}
                              </span>
                              <span className="text-right font-mono tabular-nums text-muted-foreground">
                                {formatBRL(l.unit_price)}
                              </span>
                              <span className="text-right font-mono font-bold tabular-nums text-foreground">
                                {formatBRL(l.subtotal)}
                              </span>
                              {/* Ações do item — protótipo `.vd-item-c-acts`: lápis + comentário.
                                  O lápis leva à tela Editar da venda (quantidade e preço se mudam lá);
                                  a edição no próprio item do protótipo mexe em valor e estoque e não
                                  existe no servidor (regra mestre de valor/estoque). */}
                              <div className="sells-cowork-curadoria flex flex-shrink-0 items-center justify-end gap-[3px]">
                                <Link
                                  href={data.urls.edit}
                                  className="inline-grid size-[26px] place-items-center rounded border border-border text-muted-foreground transition-colors hover:border-warning hover:bg-warning-soft hover:text-warning-fg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                  title="Editar quantidade e preço (abre a tela Editar)"
                                  aria-label={`Editar ${l.product_name ?? 'item'} na tela Editar da venda`}
                                  data-testid="venda-item-editar"
                                >
                                  <Pencil size={12} aria-hidden="true" />
                                </Link>
                                <SaleItemComments
                                  venda_id={data.id}
                                  item_idx={idx}
                                  controller={itemComments}
                                />
                              </div>
                            </div>
                          ))}
                        </div>
                      )}

                      {/* Rodapé dos itens — Total (protótipo .vd-items-foot). Desconto, frete e impostos
                          viram linha só quando existem. Total = final_total do backend, nunca recalculado. */}
                      {data.lines.length > 0 && (
                        <div className="mt-3 space-y-1 px-1 font-mono text-[12.5px]">
                          {(descontoVenda > 0 || data.shipping_charges > 0 || data.tax_amount > 0) && (
                            <>
                              <Inline justify="end" gap={3}>
                                <span className="text-muted-foreground">Subtotal</span>
                                <span className="tabular-nums text-foreground">{formatBRL(subtotalProdutos)}</span>
                              </Inline>
                              {descontoVenda > 0 && (
                                <Inline justify="end" gap={3}>
                                  <span className="text-muted-foreground">
                                    Desconto
                                    {data.discount_type === 'percentage' && data.discount_amount > 0 && (
                                      <span className="ml-1">({formatPercent(data.discount_amount)})</span>
                                    )}
                                  </span>
                                  <span className="tabular-nums text-success">− {formatBRL(descontoVenda)}</span>
                                </Inline>
                              )}
                              {data.shipping_charges > 0 && (
                                <Inline justify="end" gap={3}>
                                  <span className="text-muted-foreground">Frete</span>
                                  <span className="tabular-nums text-foreground">+ {formatBRL(data.shipping_charges)}</span>
                                </Inline>
                              )}
                              {data.tax_amount > 0 && (
                                <Inline justify="end" gap={3}>
                                  <span className="text-muted-foreground">Impostos</span>
                                  <span className="tabular-nums text-foreground">+ {formatBRL(data.tax_amount)}</span>
                                </Inline>
                              )}
                            </>
                          )}
                          <Inline justify="end" gap={3} className="pt-1">
                            <span className="text-muted-foreground">Total</span>
                            <b className="text-base font-bold tracking-tight tabular-nums text-foreground">
                              {formatBRL(data.final_total)}
                            </b>
                          </Inline>
                        </div>
                      )}
                    </Section>

                    {/* Notas (com linkify cross-link #V- #OS- #CLI- #orc-) */}
                    {data.additional_notes && (
                      <Section title="Observações" icon={Receipt}>
                        <p className="text-sm text-muted-foreground whitespace-pre-wrap sells-cowork-curadoria">
                          <SaleLinkifier text={data.additional_notes} />
                        </p>
                      </Section>
                    )}

                    {/* US-OFICINA-OS-LINK — Criar OS a partir da venda. Só para a empresa cujo plano tem oficina ou
                        produção (`OrdemDeServicoNaVenda`); sem a resposta do servidor, aparece como antes. */}
                    {data.os_liberada !== false && (
                      <section>
                        <div className="flex items-center justify-between mb-2">
                          <h3 className="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground flex items-center gap-1.5">
                            <Package size={11} />
                            Ordem de Serviço
                          </h3>
                          <CriarOsButton
                            transactionId={data.id}
                            onCreated={() => {
                              void fetchData();
                              onSaleChanged?.();
                            }}
                          />
                        </div>
                        <p className="text-xs text-muted-foreground">
                          Crie uma ordem de serviço para a venda toda ou uma para cada produto. Clicar de novo não
                          repete a ordem que já existe.
                        </p>
                      </section>
                    )}
                  </>
                )}

                {aba === 'fiscal' && (
                  <>
                    {/* O que falta para a nota (US-SELL-084, UC-SH-10..14), antes das emissões: quem abre
                        a aba para emitir vê primeiro se já pode. Some sem a flag da venda V3. */}
                    {data.fiscal_liberado !== false && <FaturarReceber transactionId={data.id} parte="faturar" />}
                    {/* Fiscal — emissões NFC-e/NFe + ações (US-NFE-MANUAL). Só com o pacote fiscal_module:
                        sem ele as rotas /nfe-brasil/* respondem 403 (lote 3.3). */}
                    {data.fiscal_liberado !== false ? (
                      <FiscalSection saleId={data.id} enabled={open} soServico={data.so_servico} notaEmitida={data.nota_emitida} total={data.final_total} />
                    ) : (
                      <p className="text-xs text-muted-foreground">
                        Emissão de nota não está liberada para esta empresa.
                      </p>
                    )}
                  </>
                )}

                {aba === 'pagamento' && (
                  <>
                    {/* Resumo do pagamento — protótipo .vd-pay-meta (dl de 2 colunas). No mesmo cartão, embaixo,
                        o título do Financeiro com o "Receber" (US-SELL-084, UC-SH-15): um bloco só, sem repetir
                        Total e Saldo. Recebeu, a gaveta relê a venda e o Pago do resumo se atualiza. */}
                    <Section title="Pagamento">
                      <div className="rounded-lg border border-border bg-card text-[12.5px]">
                        <dl className="grid grid-cols-[110px_minmax(0,1fr)] gap-x-4 gap-y-2 px-4 py-3">
                          <dt className="text-muted-foreground">Total</dt>
                          <dd className="font-mono tabular-nums text-foreground">{formatBRL(data.final_total)}</dd>
                          <dt className="text-muted-foreground">Pago</dt>
                          <dd className={'font-mono tabular-nums ' + (data.payment_status === 'paid' ? 'text-success-fg' : 'text-foreground')}>
                            {formatBRL(data.total_paid)}
                            {notaDoPago && <span className="block font-sans text-[11.5px] leading-[1.35] text-muted-foreground">{notaDoPago}</span>}
                          </dd>
                          <dt className="text-muted-foreground">Saldo</dt>
                          <dd className={'font-mono font-semibold tabular-nums ' + (saldoDevedor > 0 ? 'text-warning-fg' : 'text-success-fg')}>
                            {formatBRL(saldoDevedor)}
                          </dd>
                          {(data.a_descontar ?? 0) > 0 && (
                            <>
                              <dt className="text-muted-foreground">Devolução</dt>
                              <dd className="text-foreground">{formatBRL(data.a_descontar ?? 0)} a descontar no acerto</dd>
                            </>
                          )}
                          <dt className="text-muted-foreground">Forma</dt>
                          <dd className="text-foreground">
                            {formaPagamento ?? '—'}
                          </dd>
                          <dt className="text-muted-foreground">Status</dt>
                          <dd>
                            {data.status === 'draft' ? (
                              <span className="text-muted-foreground">Rascunho</span>
                            ) : (
                              <PaymentBadge status={situacao} />
                            )}
                          </dd>
                        </dl>
                        <FaturarReceber
                          transactionId={data.id}
                          parte="receber"
                          venda={{ pago: data.total_paid, saldo: saldoDevedor }}
                          onRecebido={() => {
                            void fetchData();
                            onSaleChanged?.();
                          }}
                        />
                      </div>
                    </Section>

                    {/* Histórico de pagamentos + ação rápida */}
                    <section>
                      <div className="flex items-center justify-between mb-2">
                        <h3 className="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground flex items-center gap-1.5">
                          <CreditCard size={11} />
                          Pagamentos ({data.payments.length + recebimentos.length})
                        </h3>
                        {data.payment_status !== 'paid' && !data.sem_cobranca && data.status !== 'draft' && !showAddPayment && (
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              setShowAddPayment(true);
                              setPaymentDraft((prev) => ({
                                ...prev,
                                amount: saldoDevedor > 0 ? saldoDevedor.toFixed(2) : '',
                              }));
                            }}
                            className="h-7 px-2 text-xs"
                          >
                            <Plus size={12} className="mr-1" />
                            Adicionar
                          </Button>
                        )}
                      </div>
                      {showAddPayment && (
                        <form
                          onSubmit={handleSubmitPayment}
                          className="rounded-md border border-border bg-muted/20 p-3 mb-3 space-y-3"
                        >
                          <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                              <Label htmlFor="qp-amount" className="text-xs">Valor</Label>
                              <Input
                                id="qp-amount"
                                type="text"
                                inputMode="decimal"
                                value={paymentDraft.amount}
                                onChange={(e) => setPaymentDraft({ ...paymentDraft, amount: e.target.value })}
                                placeholder="0,00"
                                required
                                autoFocus
                              />
                            </div>
                            <div className="space-y-1.5">
                              <Label htmlFor="qp-method" className="text-xs">Forma</Label>
                              <Select value={paymentDraft.method} onValueChange={(v) => setPaymentDraft({ ...paymentDraft, method: v })}>
                                <SelectTrigger id="qp-method" aria-label="Forma de pagamento" className="w-full">
                                  <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                  {PAYMENT_METHODS_OPTIONS.map((m) => (
                                    <SelectItem key={m.value} value={m.value}>{m.label}</SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                            </div>
                          </div>
                          <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                              <Label htmlFor="qp-date" className="text-xs">Data</Label>
                              <Input
                                id="qp-date"
                                type="date"
                                value={paymentDraft.paid_on}
                                onChange={(e) => setPaymentDraft({ ...paymentDraft, paid_on: e.target.value })}
                                required
                              />
                            </div>
                            <div className="space-y-1.5 flex items-end text-xs text-muted-foreground tabular-nums">
                              Saldo: <span className="ml-1 font-medium text-foreground">{formatBRL(saldoDevedor)}</span>
                            </div>
                          </div>
                          <div className="space-y-1.5">
                            <Label htmlFor="qp-note" className="text-xs">Observação (opcional)</Label>
                            <Textarea
                              id="qp-note"
                              value={paymentDraft.note}
                              onChange={(e) => setPaymentDraft({ ...paymentDraft, note: e.target.value })}
                              rows={2}
                              className="text-sm"
                            />
                          </div>
                          <MultaEJuros devido={atraso.devido} dispensar={atraso.dispensar} onDispensar={atraso.setDispensar} />
                          {paymentError && (
                            <div className="rounded-md bg-destructive-soft border border-destructive/20 px-2.5 py-2 text-xs text-destructive-fg">
                              {paymentError}
                            </div>
                          )}
                          <div className="flex items-center justify-end gap-2">
                            <Button
                              type="button"
                              variant="ghost"
                              size="sm"
                              onClick={() => {
                                setShowAddPayment(false);
                                setPaymentError(null);
                              }}
                              disabled={submitting}
                            >
                              <X size={14} className="mr-1" />
                              Cancelar
                            </Button>
                            <Button type="submit" size="sm" disabled={submitting || !paymentDraft.amount}>
                              {submitting ? (
                                <Loader2 size={14} className="mr-1 animate-spin" />
                              ) : (
                                <CheckCircle2 size={14} className="mr-1" />
                              )}
                              Registrar
                            </Button>
                          </div>
                        </form>
                      )}

                      {data.payments.length === 0 ? (
                        recebimentos.length === 0 && (
                          <p className="text-xs text-muted-foreground">
                            {notaDoPago ?? (data.total_paid > 0
                              ? 'Recebida pelo Financeiro. A forma e a data estão na baixa do título.'
                              : 'Nenhum pagamento registrado.')}
                          </p>
                        )
                      ) : (
                        <ul className="space-y-2">
                          {data.payments.map((p) => (
                            <li key={p.id} className="flex items-start gap-3 text-sm">
                              <CheckCircle2 size={14} className="text-success mt-0.5 flex-shrink-0" />
                              <div className="flex-1 min-w-0">
                                <div className="flex items-baseline justify-between gap-2">
                                  <span className="font-medium text-foreground tabular-nums">{formatBRL(p.amount)}</span>
                                  <span className="text-xs text-muted-foreground">
                                    {p.paid_on ? formatDate(p.paid_on) : '—'}
                                  </span>
                                </div>
                                <div className="text-xs text-muted-foreground">
                                  {p.troco && 'Troco em '}{nomeDaForma(p)}
                                  {p.note && ` · ${p.note}`}
                                </div>
                              </div>
                              {data.excluir_pagamentos?.includes(p.id) && (
                                <ExcluirPagamento
                                  id={p.id}
                                  valor={formatBRL(p.amount)}
                                  forma={nomeDaForma(p)}
                                  onExcluiu={() => {
                                    void fetchData();
                                    onSaleChanged?.();
                                  }}
                                />
                              )}
                            </li>
                          ))}
                        </ul>
                      )}
                      {recebimentos.length > 0 && (
                        <div className="mt-3" data-testid="recebimentos-financeiro">
                          <h4 className="mb-1.5 text-xs text-muted-foreground">Recebido pelo Financeiro</h4>
                          <ul className="space-y-1 text-sm">
                            {recebimentos.map((r) => (
                              <Inline asChild key={r.id} gap={2} justify="between">
                                <li>
                                  <span>{r.forma}<span className="text-xs text-muted-foreground"> · {fmtDataBr(r.data)}</span></span>
                                  <span className="font-medium tabular-nums">{formatBRL(r.valor)}</span>
                                </li>
                              </Inline>
                            ))}
                          </ul>
                        </div>
                      )}
                    </section>

                    {/* US-SELL-COWORK-R4-DISTRIBUICAO — preview mensagem WhatsApp (3 templates).
                        No protótipo a mensagem ao cliente fica na aba Pagamento. */}
                    <Section title="Mensagem WhatsApp" icon={Phone}>
                      <div className="sells-cowork-distribuicao">
                        <SaleMessagePreview
                          venda={{
                            invoice_no: data.invoice_no,
                            transaction_date: data.transaction_date,
                            final_total: data.final_total,
                            payment_status: data.payment_status,
                            sem_cobranca: data.sem_cobranca,
                            payment_method: formaPagamento,
                            customer_name: data.customer?.name ?? null,
                            customer_mobile: data.customer?.mobile ?? null,
                            seller_name: null,
                            pay_term_days: null,
                            due_date: null,
                          }}
                        />
                      </div>
                    </Section>
                  </>
                )}

                {aba === 'timeline' && (
                  <>
                    {/* Linha do tempo — timeline cross-source unificado (P4 parking lot #11), no desenho
                        do protótipo (VdRichTimeline): eixo vertical, ícone redondo, mais antigo primeiro. */}
                    <SaleTimeline saleId={data.id} enabled={open} mode="unified" variante="linha" />

                    {/* US-SELL-COWORK-R3-CURADORIA Onda 3.5 (PR #1051 plug) — audit trail plugado em
                        sale_stage_history real via /sells/{id}/audit (ADR 0143 FSM). Em erro/loading,
                        SaleAuditTrail faz fallback automático pro modo determinístico via prop `venda`. */}
                    <div className="sells-cowork-curadoria">
                      <SaleAuditTrail
                        realApiUrl={`/sells/${data.id}/audit`}
                        venda={
                          {
                            id: data.id,
                            invoice_no: data.invoice_no,
                            transaction_date: data.transaction_date,
                            lines: data.lines.map((l) => ({
                              product_name: l.product_name,
                              quantity: l.quantity,
                              unit_price: l.unit_price,
                            })),
                            payments: data.payments.map((p) => ({
                              amount: p.amount,
                              method: p.method,
                              paid_on: p.paid_on ?? data.transaction_date,
                            })),
                          } satisfies SaleAuditInput
                        }
                      />
                    </div>
                  </>
                )}

                {/* US-SELL-COWORK-R2-IA — painel ✦ IA da venda; só pergunta quando a aba abre. */}
                {aba === 'ia' && <SaleAiPanel saleId={data.id} enabled={aba === 'ia'} />}
              </div>
            </div>

            {/* Footer ações sticky — Editar subiu para o cabeçalho, como no protótipo */}
            {/* No celular, botão com altura de dedo; sem os ícones eles cabem em duas linhas, e não em três. */}
            <div className="border-t border-border px-4 py-2.5 bg-background flex items-center justify-end gap-1 flex-wrap max-sm:justify-start max-sm:gap-1.5 max-sm:py-2 max-sm:[&_:is(button,a)]:min-h-11 max-sm:[&_:is(button,a)_svg]:hidden">
              {/* F3 PaymentGateway UI Tela 3 — chip cobrança vinculada (ADR 0144 + 0170). */}
              {/* Venda paga não oferece cobrança nova; a que já existe continua à vista. */}
              {data.cobranca && !(data.cobranca.kind === 'none' && (data.payment_status === 'paid' || data.sem_cobranca)) && (
                <CobrancaChip
                  venda={{
                    id: data.id,
                    invoice_no: data.invoice_no,
                    customer_name: data.customer?.name ?? null,
                    final_total: data.final_total,
                  }}
                  state={data.cobranca}
                />
              )}
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="outline" size="sm" disabled={isPrinting}>
                    <Printer size={14} className="mr-1.5" />
                    {isPrinting ? 'Gerando…' : 'Imprimir'}
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" container={cockpit}>
                  {(['invoice', 'packing_slip', 'delivery_note'] as PrintSaleMode[]).map((mode) => (
                    <DropdownMenuItem
                      key={mode}
                      onSelect={async () => {
                        if (isPrinting) return;
                        setIsPrinting(true);
                        try {
                          await printSaleReceipt({
                            printUrl: data.urls.print,
                            invoiceNo: data.invoice_no,
                            mode,
                          });
                        } catch (err) {
                          console.error('Falha ao imprimir venda', err);
                          toast.error(err instanceof Error ? err.message : 'Não foi possível gerar o recibo.');
                        } finally {
                          setIsPrinting(false);
                        }
                      }}
                    >
                      {mode === 'invoice' && 'Recibo / fatura'}
                      {mode === 'packing_slip' && 'Romaneio'}
                      {mode === 'delivery_note' && 'Nota de entrega'}
                    </DropdownMenuItem>
                  ))}
                  <ImprimirCrediario crediario={data.crediario} />
                  <ImprimirCupomDePresente url={data.cupom_de_presente} />
                  {data.ordem_de_entrega && (
                    <DropdownMenuItem asChild>
                      <a href={data.ordem_de_entrega} target="_blank" rel="noopener noreferrer">Ordem de entrega</a>
                    </DropdownMenuItem>
                  )}
                </DropdownMenuContent>
              </DropdownMenu>
              <MandarAjustar url={data.ajuste_da_peca} />
              <Button size="sm" variant="outline" asChild title="Abrir a venda em página inteira">
                <Link href={`/sells/${data.id}`}>
                  Ver tela →
                </Link>
              </Button>
              {data.urls.sell_return_add && data.status !== 'draft' && (
                <Button size="sm" variant="outline" asChild title="Devolução — retorno da peça pro estoque">
                  {/* Visita Inertia: o SellReturnController@add só serve o React (SellReturn/Add)
                      quando recebe X-Inertia; uma carga completa cai no Blade legado. */}
                  <Link href={data.urls.sell_return_add}>
                    <Undo2 size={14} className="mr-1.5" />
                    Devolução
                  </Link>
                </Button>
              )}
              {data.urls.editar_v3 && (
                <Button size="sm" variant="outline" asChild title="Reabre o orçamento na Venda V3, com as medidas de cada item">
                  <Link href={data.urls.editar_v3}>Abrir na V3</Link>
                </Button>
              )}
              {/* US-SELL-COWORK-R4-DISTRIBUICAO — Transcript A4 + Apresentar fullscreen. Ficam no menu para o
                  rodapé caber numa linha e sobrar altura para os itens da venda. */}
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="outline" size="sm" aria-label="Mais ações da venda" title="Mais ações">
                    <MoreHorizontal size={14} aria-hidden="true" />
                    <span className="sm:hidden">Mais</span>
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" container={cockpit}>
                  <DropdownMenuItem onSelect={() => setTranscriptOpen(true)}>
                    <FileText size={14} className="mr-1.5" />
                    Resumo em A4
                  </DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => setPresentationOpen(true)}>
                    <MonitorPlay size={14} className="mr-1.5" />
                    Apresentar em tela cheia
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            </div>

            {/* US-SELL-COWORK-R4-DISTRIBUICAO — overlays escopados em .sells-cowork-distribuicao */}
            <div className="sells-cowork-distribuicao">
              <SaleTranscriptPDF
                open={transcriptOpen}
                onClose={() => setTranscriptOpen(false)}
                venda={{
                  id: data.id,
                  invoice_no: data.invoice_no,
                  transaction_date: data.transaction_date,
                  final_total: data.final_total,
                  total_paid: data.total_paid,
                  sem_cobranca: data.sem_cobranca,
                  a_descontar: data.a_descontar,
                  por_devolucao: data.por_devolucao,
                  falta: data.falta,
                  payment_status: data.payment_status,
                  customer_name: data.customer?.name ?? null,
                  customer_secondary: data.customer?.secondary ?? null,
                  customer_doc: null,
                  seller_name: data.vendedor ?? null,
                  business_name: data.empresa_no_papel?.nome,
                  business_cnpj: data.empresa_no_papel?.cnpj,
                  frete: data.shipping_charges,
                  lines: data.lines.map((l) => ({
                    id: l.id,
                    product_name: l.variacao ? `${l.product_name ?? ''} · ${l.variacao}` : l.product_name,
                    product_sku: l.product_sku,
                    medida: l.medida,
                    quantity: l.quantity,
                    unit_price: l.unit_price,
                    subtotal: Math.round((l.subtotal + (l.desconto_da_linha ?? 0)) * 100) / 100,
                  })),
                  // Desconto e imposto retido na baixa quitam a conta, mas não são forma de pagar.
                  payments: comAsBaixas(data.payments, recebimentos.filter((r) => r.forma_de_pagar !== false)).map((p) => ({
                    id: p.id,
                    amount: p.amount,
                    method: p.method,
                    forma: p.forma,
                    paid_on: p.paid_on,
                    troco: p.troco,
                  })),
                  additional_notes: data.additional_notes,
                }}
              />
              <SalePresentationMode
                open={presentationOpen}
                onClose={() => setPresentationOpen(false)}
                venda={{
                  customer_name: data.customer?.name ?? null,
                  final_total: data.final_total,
                  payment_status: data.payment_status,
                  sem_cobranca: data.sem_cobranca,
                  payment_method: formaPagamento,
                  business_name: data.empresa_no_papel?.nome,
                  lines: data.lines.map((l) => ({
                    product_name: l.product_name,
                    quantity: l.quantity,
                    subtotal: l.subtotal,
                  })),
                }}
              />
            </div>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}

// ─── Subcomponents ───────────────────────────────────────────────────────────

function Section({
  title,
  icon: Icon,
  children,
}: {
  title: string;
  icon?: typeof Package;
  children: React.ReactNode;
}) {
  return (
    <section>
      <h3 className="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground mb-2 flex items-center gap-1.5">
        {Icon && <Icon size={11} />}
        {title}
      </h3>
      {children}
    </section>
  );
}

/**
 * Barra de abas da gaveta — protótipo `.vd-drawer-tabs`, feita com o `SubNav` do design system
 * (variante sublinhada, modo controlado). Fica presa no topo ao rolar o conteúdo.
 */
function AbasDaVenda({
  aba,
  onAba,
  contagens,
}: {
  aba: AbaVenda;
  onAba: (a: AbaVenda) => void;
  contagens: Partial<Record<AbaVenda, number>>;
}) {
  const itens = ABAS_VENDA.map((t) => {
    const n = contagens[t.key];
    return { value: t.key, label: t.label, badge: n != null && n > 0 ? n : undefined, testId: `venda-aba-${t.key}` };
  });
  return (
    <div className="sticky top-0 z-10 mt-3 bg-background">
      <SubNav
        items={itens}
        value={aba}
        onChange={(v) => onAba(v as AbaVenda)}
        ariaLabel="Abas da venda"
        className="px-5 border-border"
      />
    </div>
  );
}

function PaymentBadge({ status }: { status: string }) {
  const cls = PAYMENT_STATUS_STYLE[status] ?? 'bg-muted text-muted-foreground border-border';
  const label = PAYMENT_STATUS_LABEL[status] ?? status;
  return (
    <span className={'inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium ' + cls}>
      {label}
    </span>
  );
}
