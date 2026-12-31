// @memcofre
//   tela: /purchases/{id}
//   module: Purchase
//   tipo: DETAIL (MWART migracao-blade-react PR2 piloto)
//   rules: R-PUR-001 (business_id Tier 0), R-PUR-002 (permissions)
//   adrs: 0141 (skill), 0104 (MWART), 0093 (Tier 0), 0110 (Cockpit V2)
//
// Substitui Blade legacy show.blade.php + show_details.blade.php (430+ linhas).
// Mata bug 500 em prod (DNS1D::getBarcodePNG linha 430 quebrada).
// Snapshot paridade: memory/mwart-inventory/purchase/show.snapshot.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Deferred, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { Edit, Trash2, Printer, ArrowLeft, FileText, Download, PackageCheck, Undo2 } from 'lucide-react';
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
import PrecosPropostos, { type PrecosPropostosPayload } from './_components/PrecosPropostos';

// ---------- Tipos ----------

type PurchaseStatus = 'received' | 'pending' | 'ordered';
type PaymentStatus = 'paid' | 'due' | 'partial' | 'overdue';

interface PurchaseLine {
  id: number;
  product_name: string;
  sku: string;
  variation_name: string | null;
  quantity: number;
  unit_name: string;
  /** Custos nulos = quem abriu não vê preço de compra (UC-EST-91). */
  pp_without_discount: number | null;
  discount_percent: number | null;
  purchase_price: number | null;
  item_tax: number | null;
  tax_name: string | null;
  purchase_price_inc_tax: number | null;
  subtotal: number | null;
  lot_number: string | null;
  mfg_date: string | null;
  exp_date: string | null;
}

/** Item da compra importada do Delphi cujo produto não existe mais (UC-PURSHW-14 · decisão [W] 2A). */
interface ItemSoTexto {
  id: number;
  codigo: string | null;
  descricao: string;
  quantidade: number;
  unidade: string | null;
  valor_unitario: number | null;
  subtotal: number | null;
}

interface PaymentLine {
  id: number;
  paid_on: string;
  payment_ref_no: string | null;
  amount: number | null;
  method_label: string;
  note: string | null;
}

interface PurchaseDetail {
  id: number;
  ref_no: string;
  transaction_date: string;
  type: 'purchase' | 'purchase_return' | 'purchase_order';
  status: PurchaseStatus;
  payment_status: PaymentStatus;
  additional_notes: string | null;
  // Supplier
  supplier_name: string;
  supplier_business_name: string | null;
  supplier_address: string | null;
  supplier_tax_number: string | null;
  supplier_mobile: string | null;
  supplier_email: string | null;
  // Business + location
  business_name: string;
  business_tax_label_1: string | null;
  business_tax_number_1: string | null;
  business_tax_label_2: string | null;
  business_tax_number_2: string | null;
  location_name: string;
  location_landmark: string | null;
  location_city_state: string | null;
  location_mobile: string | null;
  location_email: string | null;
  // Document
  document_path: string | null;
  document_name: string | null;
  // Items + totais
  purchase_lines: PurchaseLine[];
  itens_texto?: ItemSoTexto[];
  itens_texto_total?: number | null;
  payment_lines: PaymentLine[];
  net_total: number | null;
  discount_type: 'fixed' | 'percentage';
  discount_amount: number | null;
  discount_value: number | null;
  tax_breakdown: { name: string; amount: number }[];
  shipping_charges: number | null;
  /** Só as despesas adicionais com valor, já com o nome de exibição (UC-PURSHW-15). */
  additional_expenses?: { name: string; amount: number }[];
  final_total: number | null;
  amount_paid: number | null;
  payment_due: number | null;
}

interface Permissions {
  update: boolean;
  delete: boolean;
  payments: boolean;
  aprovar_preco: boolean;
  /** US-COM-034: a empresa ligou a conferência da mercadoria. */
  conferir?: boolean;
  /** Onda 5 (Devolução V3.2): purchase.update, compra recebida e algum item com saldo para devolver. */
  devolver?: boolean;
  /** A impressão traz os preços: some para quem não os vê. */
  print?: boolean;
  /** Quem não vê o preço não abre o Editar, mas marca a mercadoria como recebida por aqui (UC-EST-91). */
  receber?: boolean;
}

interface Props {
  purchase: PurchaseDetail;
  permissions: Permissions;
  precos_propostos?: PrecosPropostosPayload | null;
  /** Markup da loja em % (chave `markup_na_compra`); null = desligada. */
  markup_na_compra?: number | null;
}

// ---------- Helpers ----------

const brl = (v: number | null) =>
  v === null ? '—' : new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

const formatDateTime = (v: string) => {
  if (!v) return '—';
  const d = new Date(v.replace(' ', 'T'));
  return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
};

const STATUS_LABEL: Record<PurchaseStatus, string> = {
  received: 'Recebido',
  pending: 'Pendente',
  ordered: 'Solicitado',
};

const STATUS_PILL: Record<PurchaseStatus, string> = {
  received: 'bg-success-soft text-success-fg border-success/20',
  pending: 'bg-warning-soft text-warning-fg border-warning/20',
  // neutro, como o kind `documento` do StatusBadge pinta `ordered` (sai o blue-* cru)
  ordered: 'bg-muted text-muted-foreground border-border',
};

const PAYMENT_LABEL: Record<PaymentStatus, string> = {
  paid: 'Pago',
  due: 'Em aberto',
  partial: 'Parcial',
  overdue: 'Vencido',
};

const PAYMENT_PILL: Record<PaymentStatus, string> = {
  paid: 'bg-success-soft text-success-fg border-success/20',
  due: 'bg-muted text-foreground border-border',
  partial: 'bg-warning-soft text-warning-fg border-warning/20',
  overdue: 'bg-destructive-soft text-destructive-fg border-destructive/20',
};

// ---------- Página principal ----------

function PurchaseShow({ purchase, permissions, precos_propostos, markup_na_compra = null }: Props) {
  // Confirmação destrutiva pelo AlertDialog do DS (foco preso, Esc cancela, tema respeitado),
  // no lugar do confirm() nativo. Mesmo padrão de Purchase/Index e das listas de Estoque.
  const [confirmandoExclusao, setConfirmandoExclusao] = useState(false);
  const onDelete = () => setConfirmandoExclusao(true);
  const confirmarExclusao = () => {
    setConfirmandoExclusao(false);
    router.delete(`/purchases/${purchase.id}`);
  };

  const [confirmandoChegada, setConfirmandoChegada] = useState(false);
  const [recebendo, setRecebendo] = useState(false);
  const receber = async () => {
    setConfirmandoChegada(false);
    setRecebendo(true);
    try {
      const resposta = await fetch('/purchases/update-status', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({ purchase_id: purchase.id, status: 'received' }),
      });
      const r = (await resposta.json().catch(() => ({}))) as { success?: number | boolean; msg?: string; message?: string };
      if (resposta.ok && r.success) {
        toast.success('Mercadoria recebida: o estoque já conta com ela.');
        router.reload();
      } else {
        toast.error(r.msg ?? r.message ?? 'A compra não foi marcada como recebida. Tente de novo.');
      }
    } catch {
      toast.error('Sem conexão: a compra não foi marcada como recebida. Tente de novo.');
    } finally {
      setRecebendo(false);
    }
  };

  return (
    <>
      <PageHeader
        leading={<Icon name="shopping-cart" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title={`Compra ${purchase.ref_no || '#' + purchase.id}`}
        subtitle={
          <span className="inline-flex gap-2 items-center">
            <span className="text-[12px]">{formatDateTime(purchase.transaction_date)}</span>
            <span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${STATUS_PILL[purchase.status]}`}>
              {STATUS_LABEL[purchase.status]}
            </span>
            <span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${PAYMENT_PILL[purchase.payment_status]}`}>
              {PAYMENT_LABEL[purchase.payment_status]}
            </span>
          </span>
        }
        actions={
          <>
            <Button variant="outline" size="sm" onClick={() => router.visit('/purchases')}>
              <ArrowLeft className="h-4 w-4 mr-1" /> Voltar
            </Button>
            {permissions.print !== false && (
              <Button variant="outline" size="sm" onClick={() => window.open(`/purchases/print/${purchase.id}`, '_blank')}>
                <Printer className="h-4 w-4 mr-1" /> Imprimir
              </Button>
            )}
            {permissions.receber && (
              <Button size="sm" onClick={() => setConfirmandoChegada(true)} disabled={recebendo}>
                <PackageCheck className="h-4 w-4 mr-1" /> Marcar como recebida
              </Button>
            )}
            {permissions.conferir && (
              <Button variant="outline" size="sm" onClick={() => router.visit(`/compras/${purchase.id}/conferencia`)}>
                <PackageCheck className="h-4 w-4 mr-1" /> Conferir mercadoria
              </Button>
            )}
            {permissions.update && (
              <Button variant="outline" size="sm" onClick={() => router.visit(`/purchases/${purchase.id}/edit`)}>
                <Edit className="h-4 w-4 mr-1" /> Editar
              </Button>
            )}
            {permissions.devolver && (
              // /purchase-return/add/{id} leva à tela nova com a flag useV2ComprasDevolucoes ligada; desligada, à antiga.
              <Button variant="outline" size="sm" onClick={() => { window.location.href = `/purchase-return/add/${purchase.id}`; }}>
                <Undo2 className="h-4 w-4 mr-1" /> Devolver ao fornecedor
              </Button>
            )}
            {permissions.delete && (
              <Button variant="outline" size="sm" className="text-destructive" onClick={onDelete}>
                <Trash2 className="h-4 w-4 mr-1" /> Excluir
              </Button>
            )}
          </>
        }
      />

      <AlertDialog open={confirmandoExclusao} onOpenChange={setConfirmandoExclusao}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir compra?</AlertDialogTitle>
            <AlertDialogDescription>
              A compra {purchase.ref_no || '#' + purchase.id} será excluída. Esta ação não pode ser desfeita.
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

      <AlertDialog open={confirmandoChegada} onOpenChange={setConfirmandoChegada}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>A mercadoria chegou?</AlertDialogTitle>
            <AlertDialogDescription>
              Os itens da compra {purchase.ref_no || '#' + purchase.id} entram no estoque de {purchase.location_name}, na quantidade desta tela.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => void receber()}>Marcar como recebida</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <div className="px-6 pb-8">
      {/* 3 cards: Fornecedor / Empresa / Resumo */}
      <div className="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
        <Card>
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Fornecedor</h3>
          </CardHeader>
          <CardContent className="px-4 pb-4 text-[13px] space-y-1">
            {purchase.supplier_business_name && <div className="font-medium">{purchase.supplier_business_name}</div>}
            <div className={purchase.supplier_business_name ? 'text-muted-foreground' : 'font-medium'}>{purchase.supplier_name}</div>
            {purchase.supplier_address && <div className="text-muted-foreground text-[12px]">{purchase.supplier_address}</div>}
            {purchase.supplier_tax_number && <div className="text-muted-foreground text-[12px]">CNPJ/CPF: {purchase.supplier_tax_number}</div>}
            {purchase.supplier_mobile && <div className="text-muted-foreground text-[12px]">Tel: {purchase.supplier_mobile}</div>}
            {purchase.supplier_email && <div className="text-muted-foreground text-[12px]">{purchase.supplier_email}</div>}
            {purchase.document_path && (
              <a href={purchase.document_path} download={purchase.document_name ?? ''} className="inline-flex items-center text-primary hover:underline text-[12px] mt-2">
                <Download className="h-3 w-3 mr-1" /> Documento anexo
              </a>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Empresa</h3>
          </CardHeader>
          <CardContent className="px-4 pb-4 text-[13px] space-y-1">
            <div className="font-medium">{purchase.business_name}</div>
            <div className="text-muted-foreground">{purchase.location_name}</div>
            {purchase.location_landmark && <div className="text-muted-foreground text-[12px]">{purchase.location_landmark}</div>}
            {purchase.location_city_state && <div className="text-muted-foreground text-[12px]">{purchase.location_city_state}</div>}
            {purchase.business_tax_label_1 && purchase.business_tax_number_1 && (
              <div className="text-muted-foreground text-[12px]">{purchase.business_tax_label_1}: {purchase.business_tax_number_1}</div>
            )}
            {purchase.business_tax_label_2 && purchase.business_tax_number_2 && (
              <div className="text-muted-foreground text-[12px]">{purchase.business_tax_label_2}: {purchase.business_tax_number_2}</div>
            )}
            {purchase.location_mobile && <div className="text-muted-foreground text-[12px]">Tel: {purchase.location_mobile}</div>}
            {purchase.location_email && <div className="text-muted-foreground text-[12px]">{purchase.location_email}</div>}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Resumo</h3>
          </CardHeader>
          <CardContent className="px-4 pb-4 text-[13px] space-y-2">
            <div className="flex justify-between"><span className="text-muted-foreground">Ref. Nº</span><span className="font-medium tabular-nums">{purchase.ref_no || '—'}</span></div>
            <div className="flex justify-between"><span className="text-muted-foreground">Data</span><span className="tabular-nums">{formatDateTime(purchase.transaction_date)}</span></div>
            <div className="flex justify-between items-center"><span className="text-muted-foreground">Status</span><span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${STATUS_PILL[purchase.status]}`}>{STATUS_LABEL[purchase.status]}</span></div>
            <div className="flex justify-between items-center"><span className="text-muted-foreground">Pagamento</span><span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[11px] font-medium ${PAYMENT_PILL[purchase.payment_status]}`}>{PAYMENT_LABEL[purchase.payment_status]}</span></div>
          </CardContent>
        </Card>
      </div>

      {/* Tabela items — rola na horizontal em vez de espremer as 8 colunas em 1280px. */}
      <Card className="mt-4">
        <CardContent className="p-0 overflow-x-auto">
          <table className="w-full min-w-[820px] border-collapse">
            <caption className="sr-only">Itens da compra</caption>
            <thead>
              <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border bg-muted/40">
                <th scope="col" className="pl-4 pr-2 py-2 w-8 text-left font-medium">#</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">Produto</th>
                <th scope="col" className="px-2 py-2 text-left font-medium">SKU</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Qtd</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Custo unit.</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Desc %</th>
                <th scope="col" className="px-2 py-2 text-right font-medium">Imposto</th>
                <th scope="col" className="pl-2 pr-4 py-2 text-right font-medium">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              {purchase.purchase_lines.map((line, idx) => (
                <tr key={line.id} className="h-11 text-[13px] border-b border-border">
                  <td className="pl-4 pr-2 text-muted-foreground tabular-nums">{idx + 1}</td>
                  <td className="px-2">
                    <div className="font-medium text-foreground">{line.product_name}</div>
                    {line.variation_name && <div className="text-[11px] text-muted-foreground">{line.variation_name}</div>}
                  </td>
                  <td className="px-2 text-muted-foreground tabular-nums text-[12px]">{line.sku}</td>
                  <td className="px-2 text-right tabular-nums">{line.quantity} <span className="text-muted-foreground text-[11px]">{line.unit_name}</span></td>
                  <td className="px-2 text-right tabular-nums">{brl(line.pp_without_discount)}</td>
                  <td className="px-2 text-right tabular-nums text-muted-foreground">{line.discount_percent === null ? '—' : `${line.discount_percent.toFixed(2)}%`}</td>
                  <td className="px-2 text-right tabular-nums text-muted-foreground">
                    {brl(line.item_tax)}
                    {line.tax_name && <div className="text-[10px] text-muted-foreground">({line.tax_name})</div>}
                  </td>
                  <td className="pl-2 pr-4 text-right tabular-nums font-medium">{brl(line.subtotal)}</td>
                </tr>
              ))}
              {(purchase.itens_texto ?? []).map((item, idx) => (
                <tr key={`texto-${item.id}`} className="h-11 text-[13px] border-b border-border">
                  <td className="pl-4 pr-2 text-muted-foreground tabular-nums">{purchase.purchase_lines.length + idx + 1}</td>
                  <td className="px-2">
                    <div className="font-medium text-foreground">{item.descricao}</div>
                    <div className="text-[11px] text-muted-foreground">
                      {item.codigo ? `${item.codigo} · ` : ''}produto não cadastrado
                    </div>
                  </td>
                  <td className="px-2 text-muted-foreground tabular-nums text-[12px]">—</td>
                  <td className="px-2 text-right tabular-nums">{item.quantidade} <span className="text-muted-foreground text-[11px]">{item.unidade ?? ''}</span></td>
                  <td className="px-2 text-right tabular-nums">{item.valor_unitario === null ? '—' : brl(item.valor_unitario)}</td>
                  <td className="px-2 text-right tabular-nums text-muted-foreground">—</td>
                  <td className="px-2 text-right tabular-nums text-muted-foreground">—</td>
                  <td className="pl-2 pr-4 text-right tabular-nums font-medium">{brl(item.subtotal)}</td>
                </tr>
              ))}
              {purchase.purchase_lines.length === 0 && (purchase.itens_texto ?? []).length === 0 && (
                <tr>
                  <td colSpan={8} className="py-8 text-center text-muted-foreground text-sm">
                    <FileText className="h-8 w-8 mx-auto mb-2 text-muted-foreground/50" />
                    Esta compra não tem itens.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </CardContent>
      </Card>

      {/* Preços propostos pelo recebimento (US-COM-028) — prop deferida */}
      <Deferred data="precos_propostos" fallback={null}>
        <PrecosPropostos dados={precos_propostos ?? null} podeAprovar={permissions.aprovar_preco} markup={markup_na_compra === null ? null : { compra: purchase.id, padrao: Number(markup_na_compra) }} />
      </Deferred>

      {/* Pagamentos + Totais */}
      <div className="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3">
        <Card>
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Pagamentos</h3>
          </CardHeader>
          <CardContent className="px-4 pb-4 text-[13px]">
            {purchase.payment_lines.length === 0 ? (
              <div className="text-muted-foreground py-4 text-center text-[12px]">Sem pagamentos registrados.</div>
            ) : (
              <table className="w-full text-[12px]">
                <thead>
                  <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border">
                    <th scope="col" className="py-1.5 text-left font-medium">Data</th>
                    <th scope="col" className="py-1.5 text-left font-medium">Método</th>
                    <th scope="col" className="py-1.5 text-right font-medium">Valor</th>
                  </tr>
                </thead>
                <tbody>
                  {purchase.payment_lines.map((p) => (
                    <tr key={p.id} className="border-b border-border">
                      <td className="py-1.5 tabular-nums">{formatDateTime(p.paid_on)}</td>
                      <td className="py-1.5 text-foreground">{p.method_label}{p.note && <span className="text-muted-foreground text-[11px]"> · {p.note}</span>}</td>
                      <td className="py-1.5 text-right tabular-nums">{brl(p.amount)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Totais</h3>
          </CardHeader>
          {purchase.final_total === null ? (
            <CardContent className="px-4 pb-4 text-[13px] text-muted-foreground">Os valores desta compra não aparecem no seu acesso.</CardContent>
          ) : (
          <CardContent className="px-4 pb-4 text-[13px] space-y-1.5">
            <div className="flex justify-between"><span className="text-muted-foreground">Subtotal</span><span className="tabular-nums">{brl(purchase.net_total)}</span></div>
            <div className="flex justify-between"><span className="text-muted-foreground">Desconto {purchase.discount_type === 'percentage' && `(${purchase.discount_amount}%)`}</span><span className="tabular-nums text-destructive">- {brl(purchase.discount_value)}</span></div>
            {purchase.tax_breakdown.map((t) => (
              <div key={t.name} className="flex justify-between"><span className="text-muted-foreground">{t.name}</span><span className="tabular-nums">+ {brl(t.amount)}</span></div>
            ))}
            {(purchase.shipping_charges ?? 0) > 0 && (
              <div className="flex justify-between"><span className="text-muted-foreground">Frete</span><span className="tabular-nums">+ {brl(purchase.shipping_charges)}</span></div>
            )}
            {(purchase.additional_expenses ?? []).map((d, i) => (
              <div key={`despesa-${i}`} className="flex justify-between"><span className="text-muted-foreground">{d.name}</span><span className="tabular-nums">+ {brl(d.amount)}</span></div>
            ))}
            <div className="flex justify-between border-t border-border pt-1.5 mt-1.5">
              <span className="font-semibold">Total geral</span>
              <span className="tabular-nums font-semibold text-[15px]">{brl(purchase.final_total)}</span>
            </div>
            <div className="flex justify-between text-success-fg">
              <span>Pago</span><span className="tabular-nums">{brl(purchase.amount_paid)}</span>
            </div>
            <div className="flex justify-between">
              <span className={(purchase.payment_due ?? 0) > 0 ? 'font-medium text-destructive' : 'text-muted-foreground'}>A pagar</span>
              <span className={`tabular-nums ${(purchase.payment_due ?? 0) > 0 ? 'font-medium text-destructive' : 'text-muted-foreground'}`}>{brl(purchase.payment_due)}</span>
            </div>
          </CardContent>
          )}
        </Card>
      </div>

      {/* Notas adicionais */}
      {purchase.additional_notes && (
        <Card className="mt-4">
          <CardHeader className="pb-2 pt-3 px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Notas adicionais</h3>
          </CardHeader>
          <CardContent className="px-4 pb-4 text-[13px] text-foreground whitespace-pre-wrap">
            {purchase.additional_notes}
          </CardContent>
        </Card>
      )}
      </div>
    </>
  );
}

PurchaseShow.layout = (page: ReactNode) => (
  <AppShellV2
    title="Detalhe da compra"
    breadcrumbItems={[
      { label: 'Compras', href: '/purchases' },
      { label: 'Detalhe' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default PurchaseShow;
