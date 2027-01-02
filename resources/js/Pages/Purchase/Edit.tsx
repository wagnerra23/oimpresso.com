// @memcofre
//   tela: /purchases/{id}/edit
//   module: Purchase
//   tipo: FORM EDIT (MWART Wave2 B5)
//   rules: R-PUR-001 (Tier 0), R-PUR-005 (canBeEdited), R-PUR-006 (no return exists), R-PUR-007 (purchase.update)
//   adrs: 0104, 0093, 0114, 0149
//
// Runbook: memory/requisitos/Inventory/RUNBOOK-purchase-edit.md
// Charter: ./Edit.charter.md
//
// Reaproveita ~80% pattern do Create.tsx (props, layout, repeater, totais).
// Diferença: prop `purchase` pré-popula form + método PUT em vez de POST.

import AppShellV2 from '@/Layouts/AppShellV2';
import SupplierCombobox, { type PickedSupplier } from '@/Pages/Purchase/_components/SupplierCombobox';
import ParcelasDaCompra from '@/Pages/Purchase/_components/ParcelasDaCompra';
import { campoDasParcelas, estadoInicial, problemaNasParcelas, type ParcelasDaCompraProps } from '@/Pages/Purchase/_components/parcelasDaCompra';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { router, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { FieldError } from '@/Components/ui/field-state';
import { erroDosItens } from '@/Pages/Purchase/_components/erroDosItens';
import { gravarPorCima } from '@/Lib/mesma-versao';
import { perguntaDaData } from '@/Lib/data-distante';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Plus, Trash2, Search, ShoppingCart, ArrowLeft, Save } from 'lucide-react';
import {
  camposDespesasAdicionais,
  somaDespesasAdicionais,
  type AdditionalExpense,
} from './_components/despesasAdicionais';
import { CASAS_DA_EDICAO, linhaDaCompraParaServidor, valoresDaCompraParaServidor } from './_components/numerosDaCompra';

// ---------- Tipos ----------

type DiscountType = 'fixed' | 'percentage';
type PurchaseStatus = 'received' | 'pending' | 'ordered';

interface OptionMap {
  [id: number]: string;
}

interface TaxRate {
  id: number;
  name: string;
  amount: number;
}

interface CurrencyDetails {
  symbol: string;
  code: string;
  thousand_separator: string;
  decimal_separator: string;
  decimal: number;
}

interface Permissions {
  edit_price: boolean;
  view_purchase_price: boolean;
  create_supplier?: boolean;
}

interface PurchaseLineDraft {
  id: number | null;
  product_name: string;
  product_id: number | null;
  variation_id: number | null;
  /** Unidade base do produto e a unidade em que o item foi comprado (null = a base). */
  product_unit_id: number | null;
  sub_unit_id: number | null;
  unit_name: string;
  quantity: number;
  pp_without_discount: number;
  discount_percent: number;
  item_tax: number;
  tax_id: number | null;
  purchase_price: number;
  purchase_price_inc_tax: number;
}

interface PurchaseEditPayload {
  id: number;
  ref_no: string;
  status: PurchaseStatus;
  contact_id: number;
  contact_name: string;
  transaction_date: string;
  location_id: number;
  discount_type: DiscountType;
  discount_amount: number;
  tax_id: number | null;
  tax_amount: number;
  shipping_charges: number;
  /** Sempre as 4 posições. Opcional só para payload antigo (cache do Inertia). */
  additional_expenses?: AdditionalExpense[];
  additional_notes: string | null;
  exchange_rate: number;
  total_before_tax: number;
  final_total: number;
  purchase_lines: PurchaseLineDraft[];
}

export interface PurchaseEditPageProps {
  /** UC-PUREDT-20 — impressão da compra como foi aberta. */
  versao?: string;
  purchase: PurchaseEditPayload;
  business_locations: OptionMap;
  taxes: TaxRate[];
  order_statuses: Record<string, string>;
  currency: CurrencyDetails;
  permissions: Permissions;
  /** Compra em parcelas (chave `parcelas_na_compra`); null = desligada. */
  parcelas_compra?: ParcelasDaCompraProps | null;
}

// ---------- Helpers ----------

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

/** O número gravado pode ter 12 casas (custo de caixa, valor com câmbio); o campo mostra 4 e guarda o inteiro. */
const noCampo = (v: number) => Math.round((Number(v) || 0) * 1e4) / 1e4;

function somar(
  linhas: PurchaseLineDraft[],
  dados: { discount_type: DiscountType; discount_amount: number; tax_amount: number; shipping_charges: number },
  despesas: number
) {
  const subtotal = linhas.reduce((acc, l) => acc + l.purchase_price_inc_tax * l.quantity, 0);
  const descontoValor = dados.discount_type === 'percentage' ? (subtotal * (dados.discount_amount || 0)) / 100 : dados.discount_amount || 0;
  const totalImpostos = dados.tax_amount || 0;
  const frete = dados.shipping_charges || 0;
  return { subtotal, descontoValor, totalImpostos, frete, final: subtotal - descontoValor + totalImpostos + frete + despesas };
}

// ---------- Página ----------

function PurchaseEdit({
  purchase,
  business_locations,
  taxes,
  order_statuses,
  currency,
  permissions,
  parcelas_compra = null,
  versao,
}: PurchaseEditPageProps) {
  const [busca, setBusca] = useState('');
  // ADR ARQ-0008: imposto antigo só aparece na compra que já o tem.
  const temImpostoAntigo = !!purchase.tax_id;
  // UC-PUREDT-21: o fornecedor aparece pelo nome; o servidor continua recebendo só o contact_id.
  const [fornecedor, setFornecedor] = useState<PickedSupplier | null>(
    purchase.contact_id ? { id: purchase.contact_id, label: purchase.contact_name || 'Fornecedor sem nome' } : null
  );
  const [erroFornecedor, setErroFornecedor] = useState<string | null>(null);
  const [erroItens, setErroItens] = useState<string | null>(null);
  const [linhas, setLinhas] = useState<PurchaseLineDraft[]>(
    purchase.purchase_lines.length > 0 ? purchase.purchase_lines : []
  );

  const form = useForm({
    _method: 'PUT',
    ref_no: purchase.ref_no ?? '',
    status: purchase.status,
    contact_id: String(purchase.contact_id ?? ''),
    transaction_date: purchase.transaction_date,
    location_id: String(purchase.location_id ?? ''),
    discount_type: purchase.discount_type ?? 'fixed',
    discount_amount: purchase.discount_amount ?? 0,
    tax_id: purchase.tax_id ? String(purchase.tax_id) : '',
    tax_amount: purchase.tax_amount ?? 0,
    shipping_charges: purchase.shipping_charges ?? 0,
    additional_notes: purchase.additional_notes ?? '',
    exchange_rate: purchase.exchange_rate ?? 1,
    total_before_tax: purchase.total_before_tax ?? 0,
    final_total: purchase.final_total ?? 0,
    purchases: linhas,
  });

  // As despesas não são editadas nesta tela: são exibidas, somadas e devolvidas como vieram.
  const despesas = purchase.additional_expenses ?? [];
  const totalDespesas = somaDespesasAdicionais(despesas);

  // A soma de como a compra abriu. Sem mexer em valor, volta o total gravado, e não a soma dos arredondados.
  const [aoAbrir] = useState(() => somar(purchase.purchase_lines, purchase, totalDespesas));
  const folga = 0.05 + purchase.purchase_lines.reduce((s, l) => s + l.quantity * 0.005, 0);
  const gravadoFecha = Math.abs(aoAbrir.final - purchase.final_total) <= folga;

  const soma = somar(linhas, form.data, totalDespesas);
  const intacto = Math.abs(soma.final - aoAbrir.final) < 1e-9 && Math.abs(soma.subtotal - aoAbrir.subtotal) < 1e-9;
  const totais = intacto && gravadoFecha ? { ...soma, subtotal: purchase.total_before_tax, final: purchase.final_total } : soma;

  // Compra em outra moeda: a tela trabalha na moeda da compra e o servidor converte pelo câmbio.
  const cambio = purchase.exchange_rate || 1;
  const emOutraMoeda = cambio !== 1;
  const dinheiro = (v: number) =>
    emOutraMoeda ? `${currency.symbol} ${new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v ?? 0)}` : brl(v);

  // Compra em parcelas (chave `parcelas_na_compra`); sem a prop, a tela é a de sempre.
  const [parcelas, setParcelas] = useState(() => estadoInicial(parcelas_compra));
  const [erroParcelas, setErroParcelas] = useState<string | null>(null);
  const aParcelar = totais.final * cambio - (parcelas_compra?.pago ?? 0); // parcela é na moeda da empresa

  const adicionarLinhaVazia = () => {
    setLinhas((prev) => [
      ...prev,
      {
        id: null,
        product_name: busca || '',
        product_id: null,
        variation_id: null,
        product_unit_id: null,
        sub_unit_id: null,
        unit_name: 'un',
        quantity: 1,
        pp_without_discount: 0,
        discount_percent: 0,
        item_tax: 0,
        tax_id: null,
        purchase_price: 0,
        purchase_price_inc_tax: 0,
      },
    ]);
    setBusca('');
  };

  const removerLinha = (idx: number) => setLinhas((prev) => prev.filter((_, i) => i !== idx));

  const atualizarLinha = <K extends keyof PurchaseLineDraft>(
    idx: number,
    campo: K,
    valor: PurchaseLineDraft[K]
  ) => {
    setLinhas((prev) =>
      prev.map((l, i) => {
        if (i !== idx) return l;
        const next = { ...l, [campo]: valor };
        if (campo === 'pp_without_discount' || campo === 'discount_percent') {
          const base = Number(next.pp_without_discount) || 0;
          const desc = (Number(next.discount_percent) || 0) / 100;
          next.purchase_price = base * (1 - desc);
          next.purchase_price_inc_tax = next.purchase_price + (next.item_tax || 0);
        }
        return next;
      })
    );
  };

  // UC-PURCRE-29 — a data que a pessoa mudou para longe de hoje é perguntada; a compra antiga com a data dela, não.
  const { pedir: perguntar, dialogo: perguntaAberta } = useConfirmarAcao();
  const enviar = (e?: React.FormEvent, porCima = false, dataConferida = false) => {
    e?.preventDefault();
    setErroFornecedor(fornecedor ? null : 'Escolha o fornecedor.');
    if (!fornecedor) return;
    if (linhas.length === 0) {
      setErroItens('A compra precisa de ao menos um item.');
      return;
    }
    if (linhas.some((l) => !l.variation_id)) {
      setErroItens('Há item sem produto do cadastro. Remova a linha digitada à mão.');
      return;
    }
    setErroItens(null);
    const problema = parcelas_compra?.tem_paga ? null : problemaNasParcelas(!!parcelas_compra, parcelas, aParcelar, form.data.transaction_date);
    setErroParcelas(problema);
    if (problema) return;
    const mesmaData = form.data.transaction_date.slice(0, 16) === purchase.transaction_date.slice(0, 16);
    const pergunta = dataConferida || mesmaData ? null : perguntaDaData('da compra', form.data.transaction_date, () => enviar(undefined, porCima, true));
    if (pergunta) { perguntar(pergunta); return; }
    form.transform((dados) => ({
      ...dados,
      // createOrUpdatePurchaseLines só ATUALIZA a linha que vem com `purchase_line_id` — sem ele
      // cria uma nova e apaga a antiga (perde o vínculo com as vendas). E lê `purchase_line_tax_id`
      // sem isset: a chave tem que existir em toda linha, senão o update() quebra (UC-PUREDT-08).
      purchases: linhas.map(({ id, ...l }) => ({
        ...linhaDaCompraParaServidor(l, CASAS_DA_EDICAO),
        // Vazio = unidade base. Lote, validade e vínculo com o pedido não vão: ausente, o servidor mantém.
        product_unit_id: l.product_unit_id ?? '',
        sub_unit_id: l.sub_unit_id ?? '',
        ...(id ? { purchase_line_id: id } : {}),
        purchase_line_tax_id: l.tax_id ?? '',
      })),
      ...camposDespesasAdicionais(despesas),
      ...campoDasParcelas(!!parcelas_compra, parcelas, aParcelar, form.data.transaction_date),
      ...valoresDaCompraParaServidor(dados, totais, CASAS_DA_EDICAO),
      ...(versao ? { _versao: versao } : {}),
      ...(porCima ? { _por_cima: 1 } : {}),
    }));
    form.post(`/purchases/${purchase.id}`, {
      forceFormData: true,
      preserveScroll: true,
      // UC-PUREDT-20 — outra pessoa mudou a compra com esta tela aberta: pergunta antes de gravar por cima.
      onError: (erros) => { if (gravarPorCima(erros as Record<string, string>)) enviar(undefined, true, true); },
    });
  };

  const localOptions = Object.entries(business_locations);

  return (
    <form onSubmit={enviar}>
      {perguntaAberta}
      <PageHeader
        leading={<Icon name="shopping-cart" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title={`Editar compra ${purchase.ref_no || '#' + purchase.id}`}
        subtitle="Ajuste de campos da compra (dentro do período permitido)."
        actions={
          <div className="flex gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/purchases/${purchase.id}`)}>
              <ArrowLeft className="h-4 w-4 mr-1" /> Cancelar
            </Button>
            <Button type="submit" size="sm" disabled={form.processing}>
              <Save className="h-4 w-4 mr-1" /> {form.processing ? 'Salvando…' : 'Salvar alterações'}
            </Button>
          </div>
        }
      />

      <div className="px-6 pb-8">
      <Card className="mt-4 gap-2 py-3">
        <CardHeader className="px-4">
          <h3 className="text-[11px] uppercase tracking-widest text-stone-500 font-medium">Dados gerais</h3>
        </CardHeader>
        <CardContent className="px-4">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <Label className="text-[12px] text-stone-600">Loja *</Label>
              <Select
                value={form.data.location_id || '__none__'}
                onValueChange={(v) => form.setData('location_id', v === '__none__' ? '' : v)}
                required
              >
                <SelectTrigger aria-label="Loja" className="mt-1 w-full text-[13px]">
                  <SelectValue placeholder="Selecione…" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="__none__">Selecione…</SelectItem>
                  {localOptions.map(([id, name]) => (
                    <SelectItem key={id} value={String(id)}>{name}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {form.errors.location_id && <p className="text-destructive text-[11px] mt-1">{form.errors.location_id}</p>}
            </div>

            <div>
              <Label htmlFor="contact_id" className="text-[12px] text-stone-600">Fornecedor *</Label>
              <SupplierCombobox
                podeCadastrar={permissions.create_supplier}
                value={fornecedor}
                onChange={(s) => {
                  setFornecedor(s);
                  setErroFornecedor(null);
                  form.setData('contact_id', s ? String(s.id) : '');
                }}
                disabled={form.processing}
                invalid={!!(erroFornecedor ?? form.errors.contact_id)}
              />
              {(erroFornecedor ?? form.errors.contact_id) && <p role="alert" className="text-destructive text-[11px] mt-1">{erroFornecedor ?? form.errors.contact_id}</p>}
            </div>

            <div>
              <Label className="text-[12px] text-stone-600">Ref. Nº</Label>
              <Input
                className="mt-1 h-9 text-[13px]"
                value={form.data.ref_no}
                onChange={(e) => form.setData('ref_no', e.target.value)}
              />
            </div>

            <div>
              <Label className="text-[12px] text-stone-600">Data *</Label>
              <Input
                type="datetime-local"
                className="mt-1 h-9 text-[13px]"
                value={(form.data.transaction_date || '').replace(' ', 'T').slice(0, 16)}
                onChange={(e) => form.setData('transaction_date', e.target.value.replace('T', ' '))}
                required
              />
            </div>

            <div>
              <Label className="text-[12px] text-stone-600">Status *</Label>
              <Select
                value={form.data.status}
                onValueChange={(v) => form.setData('status', v as PurchaseStatus)}
                required
              >
                <SelectTrigger aria-label="Status" className="mt-1 w-full text-[13px]">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {Object.entries(order_statuses).map(([key, label]) => (
                    <SelectItem key={key} value={key}>{label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
        </CardContent>
      </Card>

      <Card className="mt-3 gap-2 py-3">
        <CardHeader className="px-4 flex flex-row items-center gap-2">
          <h3 className="text-[11px] uppercase tracking-widest text-stone-500 font-medium flex-1">Itens da compra</h3>
          <span className="text-[11px] text-stone-500">{linhas.length} {linhas.length === 1 ? 'item' : 'itens'}</span>
        </CardHeader>
        <CardContent className="px-4">
          <div className="flex gap-2 items-center mb-3">
            <div className="relative flex-1">
              <Search className="absolute left-2 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-stone-400" />
              <Input
                placeholder="Buscar produto…"
                className="h-9 text-[13px]"
                style={{ paddingLeft: 28 }}
                value={busca}
                onChange={(e) => setBusca(e.target.value)}
                onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); adicionarLinhaVazia(); } }}
              />
            </div>
            <Button type="button" size="sm" variant="outline" onClick={adicionarLinhaVazia}>
              <Plus className="h-4 w-4 mr-1" /> Adicionar item
            </Button>
          </div>

          <FieldError className="mb-2">{erroItens ?? (form.errors as Record<string, string | undefined>).purchases ?? erroDosItens(form.errors, linhas)}</FieldError>
          {linhas.length === 0 ? (
            <div className="py-10 text-center">
              <ShoppingCart className="h-10 w-10 mx-auto text-stone-300 mb-2" />
              <p className="text-stone-500 text-sm">Nenhum item.</p>
            </div>
          ) : (
            <div className="overflow-x-auto">
            <table className="w-full border-collapse">
              <thead>
                <tr className="text-[10px] uppercase tracking-widest text-stone-500 border-b border-stone-200 bg-stone-50/40">
                  <th className="px-2 py-2 text-left font-medium">Produto</th>
                  <th className="px-2 py-2 text-right font-medium w-32">Qtd</th>
                  <th className="px-2 py-2 text-right font-medium w-24">Custo unit.</th>
                  <th className="px-2 py-2 text-right font-medium w-20">Desc %</th>
                  <th className="px-2 py-2 text-right font-medium w-24">Subtotal</th>
                  <th className="px-2 py-2 w-10 text-right font-medium"></th>
                </tr>
              </thead>
              <tbody>
                {linhas.map((linha, idx) => (
                  <tr key={idx} className="h-11 text-[13px] border-b border-stone-100">
                    <td className="px-2">
                      <Input
                        className="h-8 max-md:min-w-36 text-[12.5px]"
                        value={linha.product_name}
                        onChange={(e) => atualizarLinha(idx, 'product_name', e.target.value)}
                      />
                    </td>
                    <td className="px-2 text-right">
                      <Inline gap={1} wrap={false}>
                        <Input
                          type="number"
                          step="any"
                          aria-label={`Quantidade de ${linha.product_name || 'item'}, em ${linha.unit_name}`}
                          className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                          value={noCampo(linha.quantity)}
                          onChange={(e) => atualizarLinha(idx, 'quantity', Number(e.target.value))}
                        />
                        <span className="text-xs text-muted-foreground">{linha.unit_name}</span>
                      </Inline>
                    </td>
                    <td className="px-2 text-right">
                      <Input
                        type="number"
                        step="any"
                        className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                        value={noCampo(linha.pp_without_discount)}
                        onChange={(e) => atualizarLinha(idx, 'pp_without_discount', Number(e.target.value))}
                      />
                    </td>
                    <td className="px-2 text-right">
                      <Input
                        type="number"
                        step="0.01"
                        className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                        value={linha.discount_percent}
                        onChange={(e) => atualizarLinha(idx, 'discount_percent', Number(e.target.value))}
                      />
                    </td>
                    <td className="px-2 text-right tabular-nums">
                      {dinheiro(linha.purchase_price_inc_tax * linha.quantity)}
                    </td>
                    <td className="px-2 text-right">
                      <Button type="button" size="sm" variant="ghost" className="h-7 w-7 p-0 text-destructive" onClick={() => removerLinha(idx)} title="Remover">
                        <Trash2 className="h-3.5 w-3.5" />
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            </div>
          )}
        </CardContent>
      </Card>

      <div className="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
        <Card>
          <CardHeader className="px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-stone-500 font-medium">{temImpostoAntigo ? 'Desconto / Impostos / Frete' : 'Desconto / Frete'}</h3>
          </CardHeader>
          <CardContent className="px-4 space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label className="text-[12px] text-stone-600">Tipo desconto</Label>
                <Select
                  value={form.data.discount_type}
                  onValueChange={(v) => form.setData('discount_type', v as DiscountType)}
                >
                  <SelectTrigger aria-label="Tipo desconto" className="mt-1 w-full text-[13px]">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="fixed">Valor fixo ({currency.symbol})</SelectItem>
                    <SelectItem value="percentage">Percentual (%)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div>
                <Label className="text-[12px] text-stone-600">Valor desconto</Label>
                <Input
                  type="number"
                  step="any"
                  className="mt-1 h-9 text-[13px] tabular-nums"
                  value={noCampo(form.data.discount_amount)}
                  onChange={(e) => form.setData('discount_amount', Number(e.target.value))}
                />
                <FieldError className="mt-1">{form.errors.discount_amount}</FieldError>
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              {temImpostoAntigo && (
              <div>
                <Label className="text-[12px] text-stone-600">Imposto global</Label>
                <Select
                  value={form.data.tax_id || '__none__'}
                  onValueChange={(v) => form.setData('tax_id', v === '__none__' ? '' : v)}
                >
                  <SelectTrigger aria-label="Imposto global" className="mt-1 w-full text-[13px]">
                    <SelectValue placeholder="Nenhum" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">Nenhum</SelectItem>
                    {taxes.map((t) => (
                      <SelectItem key={t.id} value={String(t.id)}>{t.name} ({t.amount}%)</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              )}
              <div>
                <Label className="text-[12px] text-stone-600">Frete ({currency.symbol})</Label>
                <Input
                  type="number"
                  step="any"
                  className="mt-1 h-9 text-[13px] tabular-nums"
                  value={noCampo(form.data.shipping_charges)}
                  onChange={(e) => form.setData('shipping_charges', Number(e.target.value))}
                />
              </div>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="px-4">
            <h3 className="text-[11px] uppercase tracking-widest text-stone-500 font-medium">Totais</h3>
          </CardHeader>
          <CardContent className="px-4 text-[13px] space-y-1.5">
            <div className="flex justify-between"><span className="text-stone-500">Subtotal itens</span><span className="tabular-nums">{dinheiro(totais.subtotal)}</span></div>
            <div className="flex justify-between"><span className="text-stone-500">Desconto</span><span className="tabular-nums text-destructive">- {dinheiro(totais.descontoValor)}</span></div>
            <div className="flex justify-between"><span className="text-stone-500">Impostos</span><span className="tabular-nums">+ {dinheiro(totais.totalImpostos)}</span></div>
            {[
              ...(totais.frete > 0 ? [{ rotulo: 'Frete', valor: totais.frete }] : []),
              ...despesas
                .filter((d) => Number(d.value) !== 0)
                .map((d) => ({ rotulo: d.key?.trim() || 'Despesa adicional', valor: Number(d.value) })),
            ].map((acrescimo, i) => (
              <div key={`acrescimo-${i}`} className="flex justify-between"><span className="text-stone-500">{acrescimo.rotulo}</span><span className="tabular-nums">+ {dinheiro(acrescimo.valor)}</span></div>
            ))}
            <div className="flex justify-between border-t border-stone-200 pt-2 mt-2">
              <span className="font-semibold">Total final</span>
              <span className="tabular-nums font-semibold text-[15px]">{dinheiro(totais.final)}</span>
            </div>
            {emOutraMoeda && (
              <p className="text-xs text-muted-foreground">
                Valores em {currency.symbol}. No câmbio {cambio.toLocaleString('pt-BR', { maximumFractionDigits: 3 })}, {brl(totais.final * cambio)}.
              </p>
            )}
            {!gravadoFecha && (
              <p role="status" className="text-xs text-warning-fg">
                O total gravado é {dinheiro(purchase.final_total)} e a soma dos itens dá {dinheiro(aoAbrir.final)}. Ao salvar, vale a soma.
              </p>
            )}
            {permissions.view_purchase_price === false && (
              <p className="text-stone-400 text-[11px] mt-2">Sem permissão pra ver preços.</p>
            )}
          </CardContent>
        </Card>
      </div>

      {parcelas_compra && (
        <ParcelasDaCompra
          total={aParcelar}
          dataCompra={form.data.transaction_date}
          valor={parcelas}
          onChange={setParcelas}
          temPaga={parcelas_compra.tem_paga}
          erro={erroParcelas ?? (form.errors as Record<string, string | undefined>).parcelas_compra}
        />
      )}

      <Card className="mt-3 gap-2 py-3">
        <CardHeader className="px-4">
          <h3 className="text-[11px] uppercase tracking-widest text-stone-500 font-medium">Notas adicionais</h3>
        </CardHeader>
        <CardContent className="px-4">
          <Textarea
            value={form.data.additional_notes}
            onChange={(e) => form.setData('additional_notes', e.target.value)}
            className="min-h-[80px] text-[13px]"
          />
        </CardContent>
      </Card>
      </div>
    </form>
  );
}

PurchaseEdit.layout = (page: ReactNode) => (
  <AppShellV2
    title="Editar compra"
    breadcrumbItems={[
      { label: 'Compras', href: '/purchases' },
      { label: 'Editar' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default PurchaseEdit;
