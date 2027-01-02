// @memcofre
//   tela: /purchases/create
//   module: Purchase (raiz UltimatePOS, não Modules/)
//   tipo: FORM CREATE (MWART Wave2 B5)
//   rules: R-PUR-001 (multi-tenant business_id Tier 0), R-PUR-002 (permitted_locations), R-PUR-003 (purchase.create)
//   adrs: 0104 (MWART), 0093 (Tier 0), 0114 (gate visual), 0149 (pattern reuse)
//
// Origem: Cowork "Compras" (prototipo-ui/cowork/Wagner/legado/compras/visual-source.html (MORTO 2026-08-13 — sem fonte no repo)).
// Runbook: memory/requisitos/Purchase/RUNBOOK-create.md
// Charter: ./Create.charter.md
// MVP1: dados gerais + itens (busca + tabela) + desconto/frete + total + notas. Pagamento V2.
// US-COM-005: modo grade tam×cor pra produto variável (combobox → GradeMatrixInput → linhas).

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Inline } from '@/Components/layout';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { FieldError } from '@/Components/ui/field-state';
import { Plus, Trash2, ShoppingCart, ArrowLeft, Save, LayoutGrid } from 'lucide-react';
import GradeMatrixInput, { type GradeCell } from '@/Pages/Purchase/_components/GradeMatrixInput';
import GradeProductCombobox, { type PickedProduct } from '@/Pages/Purchase/_components/GradeProductCombobox';
import SupplierCombobox from '@/Pages/Purchase/_components/SupplierCombobox';
import SugerirPelaCurva from '@/Pages/Purchase/_components/SugerirPelaCurva';
import type { SugestaoNaGrade } from '@/Pages/Purchase/_components/curvaDeCompra';
import PreencherPorPack from '@/Pages/Purchase/_components/PreencherPorPack';
import type { Pack } from '@/Pages/Purchase/_components/packs';
import ReceberDoPedido from '@/Pages/Purchase/_components/ReceberDoPedido';
import { linhasDoPedido, type PedidoAberto } from '@/Pages/Purchase/_components/pedidoAberto';
import { erroDosItens } from '@/Pages/Purchase/_components/erroDosItens';
import { filialInicial } from '@/Pages/Purchase/_components/filialInicial';
import ParcelasDaCompra from '@/Pages/Purchase/_components/ParcelasDaCompra';
import { campoDasParcelas, estadoInicial, problemaNasParcelas, type ParcelasDaCompraProps } from '@/Pages/Purchase/_components/parcelasDaCompra';
import { cn } from '@/Lib/utils';
import { itensNoCelular } from '@/Lib/itens-no-celular';
import { pedir } from '@/Lib/pedir';
import { perguntaDaData } from '@/Lib/data-distante';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import NotaDoFornecedor from '@/Pages/Purchase/_components/NotaDoFornecedor';
import { juntarLinhas, numero, prazoDaNota, dinheiroDaNota, type NotaDaCompra } from '@/Pages/Purchase/_components/contasDaNota';
import { CASAS_DA_COMPRA, CASAS_DA_EDICAO, digitadoEmReais, folhasDoPeso, linhaDaCompraParaServidor, linhaDeVoltaAosReais, linhaEmKg, linhaPeloCambio, naMoedaDaCompra, valoresDaCompraParaServidor, type CustoEmReais } from '@/Pages/Purchase/_components/numerosDaCompra';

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
  create_supplier: boolean;
  create_customer: boolean;
  edit_price: boolean;
  view_purchase_price: boolean;
}

interface PurchaseLineDraft {
  product_name: string;
  product_id: number | null;
  variation_id: number | null;
  unit_id: number | null;
  unit_name: string;
  quantity: number;
  pp_without_discount: number;
  discount_percent: number;
  item_tax: number;
  tax_id: number | null;
  purchase_price: number;
  purchase_price_inc_tax: number;
  /** US-COM-013: linha que veio de um pedido de compra (o store() soma no po_quantity_purchased). */
  purchase_order_line_id?: number;
  /** Só para mostrar na tela: quanto o pedido pediu e quanto já tinha chegado. */
  po_pedido?: number;
  po_recebido?: number;
  /** US-COM-003: o que veio da nota do fornecedor. Lote e datas são gravados; o resto é para conferir na tela. */
  item_da_nota?: number;
  lot_number?: string | null;
  exp_date?: string | null;
  mfg_date?: string | null;
  nota_quantidade?: number;
  nota_unidade?: string;
  nota_fator?: number;
  bonificacao?: boolean;
  acima_do_ultimo?: number;
  pedido_custo?: number;
  /** Compra em outra moeda: o custo do cadastro ou do pedido, em reais, para seguir o câmbio. */
  em_reais?: CustoEmReais;
  /** US-ESTOQUE-040: papel cadastrado. Com `em_kg`, quantidade e preço da linha são por kg, e o servidor grava em folhas. */
  kg_por_folha?: number;
  em_kg?: boolean;
  papel_em_kg?: boolean;
}

export interface PurchaseCreatePageProps {
  business_locations: OptionMap;
  taxes: TaxRate[];
  order_statuses: Record<string, string>;
  default_purchase_status: PurchaseStatus | null;
  payment_types: Record<string, string>;
  currency: CurrencyDetails;
  /** Último câmbio usado; nulo na empresa que compra só na moeda dela ou sem a regra `cambio_na_compra`. */
  cambio?: number | null;
  customer_groups: OptionMap;
  accounts: OptionMap;
  default_datetime: string;
  permissions: Permissions;
  common_settings: Record<string, unknown>;
  /** "Comprar" da lista de produtos: o produto que já entra como primeira linha (`?produto={id}`). */
  produto_inicial?: PickedProduct | null;
  /** US-VEST-031: a empresa tem o módulo Vestuário no pacote (mostra "Sugerir pela curva"). */
  curva_compra_disponivel?: boolean;
  /**
   * Onda E parte 3 — "Receber" da lista de pedidos (`?pedido={id}`): o pedido aberto desta empresa, para a tela
   * já entrar com fornecedor, filial e as linhas que faltam receber. Nulo = sem o parâmetro ou pedido que não serve.
   */
  pedido_inicial?: { id: number; ref: string; contact_id: number; contact_name: string; location_id: number } | null;
  /**
   * UC-PURCRE-22 (UC-JUNICA-36) — a compra que a Jana preencheu na conversa (`?rascunho={id}`): fornecedor, produto e
   * quantidade, sem valor. O produto entra pelo caminho da busca (custo da tela); o Salvar manda o `rascunho`.
   */
  rascunho_jana?: RascunhoCompraJana | null;
  /** Compra em parcelas (chave `parcelas_na_compra`); null = desligada. */
  parcelas_compra?: ParcelasDaCompraProps | null;
  /** Packs de fábrica (chave `pack_na_compra`); vazio = desligada ou nenhum cadastrado. */
  packs?: Pack[];
  /** US-COM-003: a empresa ligou a compra pela nota do fornecedor. Nulo = desligada. */
  compra_pela_nota?: { criar_produto: boolean } | null;
}

export interface RascunhoCompraJana {
  id: number;
  motivo: string | null;
  fornecedor: { id: number; nome: string } | null;
  itens: { product_id: number; label: string; quantidade: number }[];
}

// Layout da grade vindo de GET /purchases/grade-matrix (US-COM-005).
type GradeLayout = {
  product_id: number;
  product_name: string;
  type: string;
  mode: '2d' | 'matrix-1d' | 'single';
  rows: { id: string | number; label: string }[];
  cols: { id: string | number; label: string }[];
  cellVariationMap: Record<string, number>;
  unit_cost: number;
  /** US-ESTOQUE-040: kg por folha de cada variação que é papel cadastrado. */
  papel?: Record<string, number> | null;
};

// ---------- Helpers ----------

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

// ---------- Página ----------

function PurchaseCreate({
  business_locations,
  order_statuses,
  default_purchase_status,
  currency,
  cambio = null,
  permissions,
  default_datetime,
  common_settings,
  produto_inicial = null,
  curva_compra_disponivel = false,
  pedido_inicial = null,
  rascunho_jana = null,
  parcelas_compra = null,
  packs = [],
  compra_pela_nota = null,
}: PurchaseCreatePageProps) {
  // UC-PURCRE-22: só sem pedido a receber; o fornecedor da Jana entra como se a pessoa o tivesse escolhido.
  const jana = pedido_inicial ? null : rascunho_jana;
  const [janaGrade, setJanaGrade] = useState(false);
  // US-COM-013: o pedido de compra só aparece quando a empresa o usa (mesmo interruptor do Blade).
  const usaPedidoDeCompra = !!common_settings?.enable_purchase_order;
  const [linhas, setLinhas] = useState<PurchaseLineDraft[]>([]);
  const [nota, setNota] = useState<NotaDaCompra | null>(null);
  // Nota de compra já gravada, aberta só para ligar o que ficou sem produto: não preenche a compra nova.
  const notaNova = nota && !nota.compra_id ? nota : null;
  const foraDosItens = notaNova?.fora_dos_itens ?? 0;

  // Modo grade tam×cor (US-COM-005) — alimenta o MESMO `linhas` que o POST já envia.
  const [grade, setGrade] = useState<GradeLayout | null>(null);
  const [gradeCells, setGradeCells] = useState<GradeCell[]>([]);
  // US-VEST-031: a grade lê as quantidades iniciais só ao montar; a sugestão a remonta pela versão.
  const [gradeInicial, setGradeInicial] = useState<Record<string, number>>({});
  const [gradeVersao, setGradeVersao] = useState(0);
  const [gradeUnitCost, setGradeUnitCost] = useState(0);
  const [gradeCustoEmReais, setGradeCustoEmReais] = useState<number | null>(null);
  const [gradeLoading, setGradeLoading] = useState(false);
  const [gradeErro, setGradeErro] = useState<string | null>(null);
  const [erroItens, setErroItens] = useState<string | null>(null);
  // Onda E parte 3: estado do "Receber" vindo da lista de pedidos (carregando / pronto / erro).
  const [recebendo, setRecebendo] = useState<'carregando' | 'pronto' | 'erro' | null>(pedido_inicial ? 'carregando' : null);

  const form = useForm({
    ref_no: '' as string,
    // Receber um pedido é registrar a mercadoria que chegou: a compra já abre como Recebida (a pessoa pode trocar).
    status: (pedido_inicial && 'received' in order_statuses ? 'received' : (default_purchase_status ?? 'pending')) as PurchaseStatus,
    contact_id: (pedido_inicial ? String(pedido_inicial.contact_id) : jana?.fornecedor ? String(jana.fornecedor.id) : '') as string,
    contact_name: (pedido_inicial?.contact_name ?? jana?.fornecedor?.nome ?? '') as string,
    transaction_date: default_datetime,
    location_id: filialInicial(pedido_inicial, business_locations) as string,
    discount_type: 'fixed' as DiscountType,
    discount_amount: 0,
    tax_id: '' as string,
    tax_amount: 0,
    shipping_charges: 0,
    additional_notes: '' as string,
    exchange_rate: cambio ?? 1,
    total_before_tax: 0,
    final_total: 0,
    purchases: [] as PurchaseLineDraft[],
    purchase_order_ids: [] as number[],
  });

  // Totais reativos
  const totais = useMemo(() => {
    const subtotal = linhas.reduce(
      (acc, l) => acc + l.purchase_price_inc_tax * l.quantity,
      0
    );
    const descontoValor =
      form.data.discount_type === 'percentage'
        ? (subtotal * (form.data.discount_amount || 0)) / 100
        : form.data.discount_amount || 0;
    const totalImpostos = form.data.tax_amount || 0;
    const frete = form.data.shipping_charges || 0;
    const final = subtotal - descontoValor + totalImpostos + frete + foraDosItens;
    return { subtotal, descontoValor, totalImpostos, frete, final };
  }, [
    linhas,
    form.data.discount_type,
    form.data.discount_amount,
    form.data.tax_amount,
    form.data.shipping_charges,
    foraDosItens,
  ]);

  // Compra em parcelas (chave `parcelas_na_compra`); sem a prop, a tela é a de sempre.
  const [parcelas, setParcelas] = useState(() => estadoInicial(parcelas_compra));
  const [erroParcelas, setErroParcelas] = useState<string | null>(null);
  // O servidor grava tudo na moeda da empresa: valor digitado vezes o câmbio. A nota do fornecedor já vem em reais.
  const outraMoeda = cambio !== null && !notaNova;
  const simbolo = cambio !== null && !outraMoeda ? 'R$' : currency.symbol;
  const totalNaEmpresa = totais.final * (outraMoeda ? form.data.exchange_rate || 0 : 1);
  const moeda = (v: number) =>
    outraMoeda ? `${currency.symbol} ${v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : brl(v);
  // O custo do cadastro e o do pedido estão em reais: na compra em outra moeda entram divididos pelo câmbio.
  const comCustoEmReais = (l: PurchaseLineDraft): PurchaseLineDraft =>
    outraMoeda ? linhaPeloCambio({ ...l, em_reais: { pp_without_discount: l.pp_without_discount, item_tax: l.item_tax } }, form.data.exchange_rate) : l;
  const mudarCambio = (v: number) => {
    form.setData('exchange_rate', v);
    setLinhas((prev) => prev.map((l) => linhaPeloCambio(l, v)));
    if (gradeCustoEmReais !== null) setGradeUnitCost(naMoedaDaCompra(gradeCustoEmReais, v));
  };
  const aParcelar = totalNaEmpresa - (parcelas_compra?.pago ?? 0);

  const removerLinha = (idx: number) => {
    setLinhas((prev) => prev.filter((_, i) => i !== idx));
  };

  const atualizarLinha = <K extends keyof PurchaseLineDraft>(
    idx: number,
    campo: K,
    valor: PurchaseLineDraft[K]
  ) => {
    setLinhas((prev) =>
      prev.map((l, i) => {
        if (i !== idx) return l;
        const next = { ...l, [campo]: valor };
        if (campo === 'pp_without_discount') delete next.em_reais;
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

  // ---------- Pela nota do fornecedor (US-COM-003) ----------
  const receberNota = (n: NotaDaCompra) => {
    const primeira = !nota;
    setNota(n);
    if (n.compra_id) return;
    // A nota vem em reais e a tela passa para reais: o que já estava em outra moeda vem junto, uma vez só.
    const c = form.data.exchange_rate;
    if (outraMoeda) {
      setLinhas((prev) => prev.map((l) => linhaDeVoltaAosReais(l, c)));
      setGradeUnitCost(gradeCustoEmReais ?? digitadoEmReais(gradeUnitCost, c));
      setGradeCustoEmReais(null);
    }
    setLinhas((prev) => juntarLinhas(prev, n));
    setErroItens(null);
    form.setData({
      ...form.data,
      ...(outraMoeda
        ? {
            discount_amount: form.data.discount_type === 'percentage' ? form.data.discount_amount : digitadoEmReais(form.data.discount_amount, c),
            tax_amount: digitadoEmReais(form.data.tax_amount, c),
            shipping_charges: digitadoEmReais(form.data.shipping_charges, c),
          }
        : {}),
      contact_id: n.fornecedor ? String(n.fornecedor.id) : form.data.contact_id,
      contact_name: n.fornecedor?.nome ?? form.data.contact_name,
      ref_no: form.data.ref_no || n.numero,
      ...(primeira && n.vencimentos.length > 1
        ? { additional_notes: `Parcelas da nota ${n.numero}: ${n.vencimentos.map((v) => `${v.data.split('-').reverse().join('/')} ${dinheiroDaNota(v.valor)}`).join('; ')}.` }
        : {}),
    });
  };

  // Desfaz a ligação lembrada: o item volta para a lista de itens sem produto.
  const trocarProduto = (item: number) => {
    if (!notaNova) return;
    pedir<{ nota: NotaDaCompra }>(`/compras/notas/${notaNova.id}/ligar`, { item })
      .then((j) => receberNota(j.nota))
      .catch((e: Error) => setErroItens(e.message));
  };

  // ---------- Receber de um pedido de compra (US-COM-013) ----------
  // Cada linha entra com o que falta receber; a pessoa ajusta para o que chegou e o resto fica
  // no pedido. Os preços são os da linha do pedido.
  const trazerDoPedido = (pedido: PedidoAberto) => {
    setLinhas((prev) => [...prev, ...linhasDoPedido(pedido).map(comCustoEmReais)]);
    form.setData('purchase_order_ids', [...form.data.purchase_order_ids, pedido.id]);
    setErroItens(null);
  };

  // Onda E parte 3 — "Receber" da lista de pedidos: busca o pedido pelo MESMO endpoint do seletor
  // (GET /purchases/pedidos-abertos) e o traz como se a pessoa o tivesse escolhido ali.
  useEffect(() => {
    if (!pedido_inicial) return;
    const params = new URLSearchParams({ contact_id: String(pedido_inicial.contact_id), location_id: String(pedido_inicial.location_id) });
    let vivo = true;
    fetch(`/purchases/pedidos-abertos?${params.toString()}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((j: { pedidos?: PedidoAberto[] }) => {
        if (!vivo) return;
        const pedido = (j.pedidos ?? []).find((p) => p.id === pedido_inicial.id);
        if (pedido && pedido.linhas.length > 0) {
          trazerDoPedido(pedido);
          setRecebendo('pronto');
        } else {
          setRecebendo('erro');
        }
      })
      .catch(() => {
        if (vivo) setRecebendo('erro');
      });
    return () => {
      vivo = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só na abertura da tela
  }, []);

  // ---------- Modo grade tam×cor (US-COM-005) ----------
  const locationId = form.data.location_id ? Number(form.data.location_id) : null;

  // Expande células da grade (ou item simples) em PurchaseLineDraft e acumula em `linhas`.
  const adicionarLinhasGrade = (
    items: { variation_id: number | null; qty: number; sufixo: string }[],
    layout: GradeLayout,
    unitCost: number,
    emReais: boolean
  ) => {
    const novos: PurchaseLineDraft[] = items
      .filter((i) => i.qty > 0 && i.variation_id != null)
      .map((i) => ({
        product_name: `${layout.product_name}${i.sufixo ? ' ' + i.sufixo : ''}`,
        product_id: layout.product_id,
        variation_id: i.variation_id,
        unit_id: null,
        unit_name: 'un',
        quantity: i.qty,
        pp_without_discount: unitCost,
        discount_percent: 0,
        item_tax: 0,
        tax_id: null,
        purchase_price: unitCost,
        purchase_price_inc_tax: unitCost,
        ...(layout.papel?.[String(i.variation_id)] ? { kg_por_folha: layout.papel[String(i.variation_id)] } : {}),
      }))
      .map((l) => (emReais ? comCustoEmReais(l) : l));
    if (novos.length) setLinhas((prev) => [...prev, ...novos]);
  };

  const fecharGrade = () => {
    setGrade(null);
    setGradeCells([]);
    setGradeInicial({});
    setGradeErro(null);
  };

  // A remontagem não dispara o onChange da grade, então as células entram aqui também.
  const aplicarSugestao = ({ initialQty, cells }: SugestaoNaGrade) => {
    setGradeInicial(initialQty);
    setGradeCells(cells);
    setGradeVersao((v) => v + 1);
  };

  // `qtd`: a quantidade da linha de item simples (1 na busca; a da Jana no rascunho). Devolve o modo da grade.
  const escolherProduto = async (p: PickedProduct, qtd = 1): Promise<GradeLayout['mode'] | null> => {
    fecharGrade();
    setGradeLoading(true);
    try {
      const params = new URLSearchParams({ product_id: String(p.product_id) });
      if (locationId) params.set('location_id', String(locationId));
      const res = await fetch(`/purchases/grade-matrix?${params.toString()}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!res.ok) {
        setGradeErro('Não foi possível carregar a grade deste produto.');
        return null;
      }
      const data = (await res.json()) as GradeLayout;
      const custo = Number(data.unit_cost) || 0;
      setGradeCustoEmReais(outraMoeda ? custo : null);
      setGradeUnitCost(outraMoeda ? naMoedaDaCompra(custo, form.data.exchange_rate) : custo);
      if (data.mode === 'single') {
        // Item simples — adiciona 1 linha direto, sem abrir a matriz.
        const vid = data.cellVariationMap['single__qtd'] ?? null;
        adicionarLinhasGrade([{ variation_id: vid, qty: qtd, sufixo: '' }], data, custo, true);
        return data.mode;
      }
      setGrade(data);
      return data.mode;
    } catch {
      setGradeErro('Erro ao carregar a grade.');
      return null;
    } finally {
      setGradeLoading(false);
    }
  };

  // "Comprar" da lista de produtos: entra pelo MESMO caminho da busca (escolherProduto), então
  // o custo e a grade vêm do grade-matrix como se a pessoa tivesse escolhido o produto.
  useEffect(() => {
    if (produto_inicial) void escolherProduto(produto_inicial);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só na abertura da tela
  }, []);

  // UC-PURCRE-22: os itens da Jana entram pelo mesmo caminho, um por vez. Item com grade abre a grade para a pessoa
  // dividir a quantidade (só cabe uma aberta), e os seguintes esperam: a pessoa os escolhe na busca.
  useEffect(() => {
    if (!jana || jana.itens.length === 0) return;
    void (async () => {
      for (const i of jana.itens) {
        const modo = await escolherProduto({ product_id: i.product_id, label: i.label }, i.quantidade);
        if (modo !== null && modo !== 'single') {
          setJanaGrade(true);
          return;
        }
      }
    })();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só na abertura da tela
  }, []);

  const totalGrade = gradeCells.reduce((s, c) => s + c.qty, 0);

  const adicionarGradeACompra = () => {
    if (!grade) return;
    const items = gradeCells.map((c) => {
      const rl = grade.rows.find((r) => String(r.id) === String(c.rowId))?.label ?? '';
      const cl = grade.cols.find((co) => String(co.id) === String(c.colId))?.label ?? '';
      const sufixo = grade.mode === '2d' ? `${rl}/${cl}` : rl;
      return { variation_id: c.variationId, qty: c.qty, sufixo };
    });
    adicionarLinhasGrade(items, grade, gradeCustoEmReais ?? gradeUnitCost, gradeCustoEmReais !== null);
    fecharGrade();
  };

  // O prazo é o do primeiro vencimento; os pedidos são os que as linhas ainda na tela atendem.
  const dadosDaNota = (n: NotaDaCompra, dados: { transaction_date: string; purchase_order_ids: number[] }) => {
    const prazo = prazoDaNota(n, dados.transaction_date);
    return {
      nota_id: n.id,
      purchase_order_ids: [...new Set([...dados.purchase_order_ids, ...n.pedidos])],
      ...(prazo === null ? {} : { pay_term_number: prazo, pay_term_type: 'days' }),
    };
  };

  // UC-PURCRE-29 — data de outro ano é perguntada antes de gravar.
  const { pedir: perguntar, dialogo: perguntaAberta } = useConfirmarAcao();
  const enviar = (e: React.FormEvent) => {
    e.preventDefault();
    salvar(false);
  };
  const salvar = (dataConferida: boolean) => {
    // Item sem produto do cadastro (linha digitada à mão) não tem como entrar no estoque:
    // o store() exige product_id/variation_id e sem eles caía no "algo deu errado".
    if (!form.data.contact_id) {
      form.setError('contact_id', 'Escolha o fornecedor.');
      return;
    }
    if (linhas.length === 0 && !notaNova) {
      setErroItens('Adicione ao menos um item à compra.');
      return;
    }
    if (linhas.some((l) => !l.variation_id)) {
      setErroItens('Há item sem produto do cadastro. Escolha o produto na busca e remova a linha.');
      return;
    }
    if (outraMoeda && !(form.data.exchange_rate > 0)) {
      setErroItens(`Informe o câmbio: quanto vale 1 ${currency.symbol} em reais.`);
      return;
    }
    setErroItens(null);
    const problema = parcelas_compra?.tem_paga ? null : problemaNasParcelas(!!parcelas_compra, parcelas, aParcelar, form.data.transaction_date);
    setErroParcelas(problema);
    if (problema) return;
    const pergunta = dataConferida ? null : perguntaDaData('da compra', form.data.transaction_date, () => salvar(true));
    if (pergunta) { perguntar(pergunta); return; }
    form.transform((dados) => ({
      ...dados,
      // createOrUpdatePurchaseLines lê `purchase_line_tax_id` (não `tax_id`) sem isset →
      // a chave precisa existir em TODA linha (manual + grade), senão o warning vira 500.
      ...campoDasParcelas(!!parcelas_compra, parcelas, aParcelar, form.data.transaction_date),
      // Papel em kg vai com mais casas: com 4, o custo da folha não fecharia com o valor pago.
      purchases: linhas.map(({ em_reais: _doCadastro, kg_por_folha: _peso, papel_em_kg: daNotaEmKg, ...l }) => ({
        ...linhaDaCompraParaServidor(l, l.em_kg || daNotaEmKg ? CASAS_DA_EDICAO : CASAS_DA_COMPRA),
        purchase_line_tax_id: l.tax_id ?? '',
      })),
      ...valoresDaCompraParaServidor(dados, totais),
      ...(outraMoeda ? {} : { exchange_rate: 1 }),
      // UC-PURCRE-22: salvar a compra que a Jana preencheu fecha o rascunho dela.
      ...(jana ? { rascunho: jana.id } : {}),
      ...(notaNova ? dadosDaNota(notaNova, dados) : {}),
    }));
    form.post('/purchases', {
      forceFormData: true,
      preserveScroll: true,
    });
  };

  const localOptions = Object.entries(business_locations);

  return (
    <form onSubmit={enviar}>
      {perguntaAberta}
      {/* Header canon (@/Components/PageHeader, ADR 0189/0190 · ADR 0409): migrado ao tocar a tela
          para o "Comprar" da lista de produtos. Mesmo mapeamento do Repair (#8531). */}
      <PageHeader
        leading={<Icon name="shopping-cart" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title={pedido_inicial ? 'Receber pedido de compra' : 'Nova compra'}
        subtitle="Registrar entrada de mercadoria — fornecedor, itens, totais."
        actions={
          <div className="flex gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit('/purchases')}>
              <ArrowLeft className="h-4 w-4 mr-1" /> Cancelar
            </Button>
            <Button type="submit" size="sm" disabled={form.processing}>
              <Save className="h-4 w-4 mr-1" /> {form.processing ? 'Salvando…' : 'Salvar compra'}
            </Button>
          </div>
        }
      />

      <div className="px-6 pb-8">
      {pedido_inicial && recebendo && (
        <p
          role={recebendo === 'erro' ? 'alert' : 'status'}
          data-contract="purchase-recebendo-pedido"
          className={`mt-4 rounded-md border px-3 py-2 text-sm ${recebendo === 'erro' ? 'border-destructive text-destructive' : 'border-border text-muted-foreground'}`}
        >
          {recebendo === 'carregando' && <>Carregando o pedido de compra {pedido_inicial.ref}…</>}
          {recebendo === 'pronto' && (
            <>
              Recebendo o pedido de compra <strong className="text-foreground">{pedido_inicial.ref}</strong>: cada item entrou com o que
              falta chegar. Ajuste para o que chegou de verdade; o resto continua no pedido.
            </>
          )}
          {recebendo === 'erro' && (
            <>Não foi possível trazer o pedido {pedido_inicial.ref}: ele não tem mais nada a receber ou não está mais aberto. Escolha os itens abaixo.</>
          )}
        </p>
      )}

      {jana && (
        <p role="status" data-contract="purchase-rascunho-jana" className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm text-foreground">
          A Jana preencheu esta compra{jana.motivo ? ` (${jana.motivo.toLowerCase()})` : ''}: o custo é o do cadastro. Confira e toque em Salvar compra.
          {janaGrade && ' Divida a quantidade na grade; os itens seguintes, escolha na busca.'}
          {jana.itens.length === 0 && ' Os itens que ela tinha escolhido saíram do cadastro: escolha na busca.'}
        </p>
      )}

      {compra_pela_nota && !pedido_inicial && !jana && (
        <NotaDoFornecedor
          nota={nota}
          podeCriarFornecedor={permissions.create_supplier}
          podeCriarProduto={compra_pela_nota.criar_produto}
          onNota={receberNota}
        />
      )}

      {/* Card 1: dados gerais */}
      <Card className="mt-4 gap-2 py-3" data-contract="purchase-dados-gerais">
        <CardHeader className="px-4">
          <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Dados gerais</h3>
        </CardHeader>
        <CardContent className="px-4">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <Label htmlFor="location_id">Loja *</Label>
              <Select
                value={form.data.location_id || '__none__'}
                onValueChange={(v) => form.setData('location_id', v === '__none__' ? '' : v)}
                required
              >
                <SelectTrigger id="location_id" aria-label="Loja" className="mt-1 w-full text-[13px]">
                  <SelectValue placeholder="Selecione uma loja…" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="__none__">Selecione uma loja…</SelectItem>
                  {localOptions.map(([id, name]) => (
                    <SelectItem key={id} value={String(id)}>{name}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {form.errors.location_id && <p className="text-destructive text-[11px] mt-1">{form.errors.location_id}</p>}
            </div>

            <div>
              <Label htmlFor="contact_id">Fornecedor *</Label>
              <SupplierCombobox
                podeCadastrar={permissions.create_supplier}
                value={form.data.contact_id ? { id: Number(form.data.contact_id), label: form.data.contact_name } : null}
                onChange={(s) => form.setData({ ...form.data, contact_id: s ? String(s.id) : '', contact_name: s?.label ?? '' })}
                disabled={form.processing}
                invalid={!!form.errors.contact_id}
              />
              {form.errors.contact_id && <p className="text-destructive text-[11px] mt-1">{form.errors.contact_id}</p>}
            </div>

            <div>
              <Label htmlFor="ref_no">Ref. Nº</Label>
              <Input
                id="ref_no"
                placeholder="(auto-gerado se vazio)"
                className="mt-1 h-9 text-[13px]"
                value={form.data.ref_no}
                onChange={(e) => form.setData('ref_no', e.target.value)}
              />
            </div>

            <div>
              <Label htmlFor="transaction_date">Data *</Label>
              <Input
                id="transaction_date"
                type="datetime-local"
                className="mt-1 h-9 text-[13px]"
                value={form.data.transaction_date.replace(' ', 'T').slice(0, 16)}
                onChange={(e) => form.setData('transaction_date', e.target.value.replace('T', ' '))}
                required
              />
              {form.errors.transaction_date && <p className="text-destructive text-[11px] mt-1">{form.errors.transaction_date}</p>}
            </div>

            <div>
              <Label htmlFor="status">Status *</Label>
              <Select
                value={form.data.status}
                onValueChange={(v) => form.setData('status', v as PurchaseStatus)}
                required
              >
                <SelectTrigger id="status" aria-label="Status" className="mt-1 w-full text-[13px]">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {Object.entries(order_statuses).map(([key, label]) => (
                    <SelectItem key={key} value={key}>{label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {form.errors.status && <p className="text-destructive text-[11px] mt-1">{form.errors.status}</p>}
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Card 2: itens */}
      <Card className="mt-3 gap-2 py-3" data-contract="purchase-itens">
        <CardHeader className="px-4 flex flex-row items-center gap-2">
          <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium flex-1">Itens da compra</h3>
          <span className="text-[11px] text-muted-foreground">{linhas.length} {linhas.length === 1 ? 'item' : 'itens'}</span>
        </CardHeader>
        <CardContent className="px-4">
          {usaPedidoDeCompra && (
            <ReceberDoPedido
              contactId={form.data.contact_id ? Number(form.data.contact_id) : null}
              locationId={locationId}
              jaUsados={form.data.purchase_order_ids}
              onPick={trazerDoPedido}
            />
          )}

          {/* Modo grade tam×cor (US-COM-005) — produto variável → matriz → linhas */}
          <div className="mb-3 rounded-lg border border-border bg-muted/40 p-3">
            <div className="flex items-center gap-2 mb-2">
              <LayoutGrid className="h-3.5 w-3.5 text-muted-foreground" />
              <span className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium flex-1">
                Adicionar produto
              </span>
            </div>
            {!grade ? (
              <>
                <GradeProductCombobox locationId={locationId} onPick={escolherProduto} disabled={form.processing} />
                {gradeLoading && <p className="text-[12px] text-muted-foreground mt-2">Carregando grade…</p>}
                <FieldError className="mt-2">{gradeErro}</FieldError>
              </>
            ) : (
              <div className="space-y-2">
                <div className="flex items-center gap-3 flex-wrap">
                  <div className="text-[13px] font-medium text-foreground">{grade.product_name}</div>
                  <div className="flex items-center gap-1.5">
                    <Label>Custo unit. ({outraMoeda ? currency.symbol : 'R$'})</Label>
                    <Input
                      type="number"
                      step="0.01"
                      min={0}
                      value={gradeUnitCost}
                      onChange={(e) => {
                        setGradeCustoEmReais(null);
                        setGradeUnitCost(Number(e.target.value) || 0);
                      }}
                      className="h-8 w-24 text-[12.5px] text-right tabular-nums"
                      aria-label="Custo unitário da grade"
                    />
                  </div>
                  <div className="flex-1" />
                  <Button type="button" size="sm" variant="ghost" onClick={fecharGrade}>
                    Cancelar
                  </Button>
                  <Button type="button" size="sm" onClick={adicionarGradeACompra} disabled={totalGrade === 0}>
                    <Plus className="h-4 w-4 mr-1" /> Adicionar à compra
                    {totalGrade > 0 && <span className="ml-1 tabular-nums">({totalGrade} un)</span>}
                  </Button>
                </div>
                {curva_compra_disponivel && (
                  <SugerirPelaCurva
                    key={grade.product_id}
                    productId={grade.product_id}
                    rows={grade.rows}
                    cols={grade.cols}
                    cellVariationMap={grade.cellVariationMap}
                    onSugerir={aplicarSugestao}
                  />
                )}
                <PreencherPorPack
                  key={`pack-${grade.product_id}`}
                  packs={packs}
                  rows={grade.rows}
                  cols={grade.cols}
                  cellVariationMap={grade.cellVariationMap}
                  atuais={gradeCells}
                  onPreencher={aplicarSugestao}
                  onCusto={setGradeUnitCost}
                />
                <GradeMatrixInput
                  key={gradeVersao}
                  initialQty={gradeInicial}
                  rows={grade.rows}
                  cols={grade.cols}
                  cellVariationMap={grade.cellVariationMap}
                  unitCost={gradeUnitCost}
                  onChange={setGradeCells}
                  onCancel={fecharGrade}
                />
              </div>
            )}
          </div>

          <FieldError className="mb-2">{erroItens ?? form.errors.purchases ?? erroDosItens(form.errors, linhas)}</FieldError>
          {linhas.length === 0 ? (
            <div className="py-10 text-center">
              <ShoppingCart className="h-10 w-10 mx-auto text-muted-foreground/50 mb-2" />
              <p className="text-muted-foreground text-sm">Nenhum item adicionado.</p>
              <p className="text-muted-foreground text-[12px] mt-1">Busque o produto acima. O que tem tamanho e cor abre a grade.</p>
            </div>
          ) : (
            <div className="overflow-x-auto">
            <table className={cn('w-full border-collapse', itensNoCelular.tabela)}>
              <thead className={itensNoCelular.cabecalho}>
                <tr className="text-[10px] uppercase tracking-[0.08em] text-[var(--text-mute)] border-b border-border bg-muted/40">
                  <th className="px-2 py-2 text-left font-medium">Produto</th>
                  <th className="px-2 py-2 text-right font-medium w-24">Qtd</th>
                  <th className="px-2 py-2 text-right font-medium w-32">Custo unit.</th>
                  <th className="px-2 py-2 text-right font-medium w-20">Desc %</th>
                  <th className="px-2 py-2 text-right font-medium w-24">Subtotal</th>
                  <th className="px-2 py-2 w-10 text-right font-medium"></th>
                </tr>
              </thead>
              <tbody className={itensNoCelular.corpo}>
                {linhas.map((linha, idx) => (
                  <tr key={idx} className={cn('h-11 text-[13px] border-b border-border', itensNoCelular.linha)}>
                    <td className={cn('px-2', itensNoCelular.produto)}>
                      <Input
                        className="h-8 max-md:min-w-36 text-[12.5px]"
                        value={linha.product_name}
                        onChange={(e) => atualizarLinha(idx, 'product_name', e.target.value)}
                        placeholder="Nome do produto"
                      />
                      {linha.purchase_order_line_id != null && (
                        <p className="text-[11px] text-muted-foreground mt-0.5 tabular-nums">
                          Pedido {(linha.po_pedido ?? 0).toLocaleString('pt-BR')} · já recebido{' '}
                          {(linha.po_recebido ?? 0).toLocaleString('pt-BR')} · a receber{' '}
                          {Math.max(0, (linha.po_pedido ?? 0) - (linha.po_recebido ?? 0)).toLocaleString('pt-BR')}
                          {linha.quantity > (linha.po_pedido ?? 0) - (linha.po_recebido ?? 0) && (
                            <span className="text-destructive"> · acima do pedido</span>
                          )}
                        </p>
                      )}
                      {linha.kg_por_folha != null && (
                        <label className="mt-0.5 flex items-center gap-1.5 text-[11px] text-muted-foreground tabular-nums">
                          <Checkbox
                            checked={!!linha.em_kg}
                            onCheckedChange={(v) => setLinhas((prev) => prev.map((l, i) => (i === idx ? linhaEmKg(l, v === true) : l)))}
                          />
                          Comprei em kg
                          {linha.em_kg && (
                            <span>
                              · {numero(linha.quantity)} kg = {numero(folhasDoPeso(linha.quantity, linha.kg_por_folha))} folhas
                            </span>
                          )}
                        </label>
                      )}
                      {linha.item_da_nota != null && (
                        <p className="text-[11px] text-muted-foreground mt-0.5 tabular-nums">
                          Nota: {numero(linha.nota_quantidade ?? 0)} {linha.nota_unidade}
                          {linha.nota_fator !== 1 && <> × {numero(linha.nota_fator ?? 1)}</>}
                          {linha.lot_number && <> · lote {linha.lot_number}</>}
                          {linha.exp_date && <> · validade {linha.exp_date}</>}
                          {linha.item_tax > 0 && <> · com {dinheiroDaNota(linha.item_tax, 4)} de IPI e ST por unidade</>}
                          {linha.bonificacao && <> · bonificação, sem custo</>}
                          {linha.pedido_custo != null && Math.abs(linha.pedido_custo - linha.purchase_price_inc_tax) > 0.005 && (
                            <span className="text-destructive"> · no pedido era {dinheiroDaNota(linha.pedido_custo, 4)}</span>
                          )}
                          {(linha.acima_do_ultimo ?? 0) > 0 && <span className="text-destructive"> · {linha.acima_do_ultimo}% acima do último custo</span>}{' '}
                          <button type="button" className="underline" onClick={() => trocarProduto(linha.item_da_nota!)}>
                            trocar produto
                          </button>
                        </p>
                      )}
                    </td>
                    <td className={cn('px-2 text-right', itensNoCelular.quantidade)}>
                      <Input
                        type="number"
                        step="any"
                        className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                        aria-label={`Quantidade de ${linha.product_name || 'item'}`}
                        value={linha.quantity}
                        onChange={(e) => atualizarLinha(idx, 'quantity', Number(e.target.value))}
                      />
                    </td>
                    <td className={cn('px-2 text-right', itensNoCelular.custo)}>
                      <Input
                        type="number"
                        step="any"
                        className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                        aria-label={`Custo unitário de ${linha.product_name || 'item'}`}
                        value={linha.pp_without_discount}
                        onChange={(e) => atualizarLinha(idx, 'pp_without_discount', Number(e.target.value))}
                      />
                    </td>
                    <td className={cn('px-2 text-right', itensNoCelular.descontoPct)}>
                      <Input
                        type="number"
                        step="0.01"
                        className="h-8 max-md:min-w-20 text-[12.5px] text-right tabular-nums"
                        aria-label={`Desconto em % de ${linha.product_name || 'item'}`}
                        value={linha.discount_percent}
                        onChange={(e) => atualizarLinha(idx, 'discount_percent', Number(e.target.value))}
                      />
                    </td>
                    <td className={cn('px-2 text-right tabular-nums', itensNoCelular.subtotal, 'max-sm:col-span-1 max-sm:flex-col max-sm:justify-start max-sm:gap-2')}>
                      {moeda(linha.purchase_price_inc_tax * linha.quantity)}
                    </td>
                    <td className={cn('px-2 text-right', itensNoCelular.remover)}>
                      <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        className="h-7 w-7 p-0 text-destructive max-sm:size-11 pointer-coarse:size-11"
                        onClick={() => removerLinha(idx)}
                        title="Remover"
                        aria-label={`Remover ${linha.product_name || 'item'}`}
                      >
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

      {/* Card 3: totais */}
      <div className="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
        <Card className="gap-2 py-3" data-contract="purchase-descontos">
          <CardHeader className="px-4">
            <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Descontos / Frete</h3>
          </CardHeader>
          <CardContent className="px-4 space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label>Tipo desconto</Label>
                <Select
                  value={form.data.discount_type}
                  onValueChange={(v) => form.setData('discount_type', v as DiscountType)}
                >
                  <SelectTrigger aria-label="Tipo desconto" className="mt-1 w-full text-[13px]">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="fixed">Valor fixo ({simbolo})</SelectItem>
                    <SelectItem value="percentage">Percentual (%)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div>
                <Label htmlFor="discount_amount">Valor desconto</Label>
                <Input
                  id="discount_amount"
                  type="number"
                  step="0.01"
                  className="mt-1 h-9 text-[13px] tabular-nums"
                  value={form.data.discount_amount}
                  onChange={(e) => form.setData('discount_amount', Number(e.target.value))}
                />
                <FieldError className="mt-1">{form.errors.discount_amount}</FieldError>
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label htmlFor="shipping_charges">Frete ({simbolo})</Label>
                <Input
                  id="shipping_charges"
                  type="number"
                  step="0.01"
                  className="mt-1 h-9 text-[13px] tabular-nums"
                  value={form.data.shipping_charges}
                  onChange={(e) => form.setData('shipping_charges', Number(e.target.value))}
                />
              </div>
            </div>
            {outraMoeda && (
              <div>
                <Label htmlFor="exchange_rate">Câmbio: quanto vale 1 {currency.symbol} em reais</Label>
                <NumericInputPtBR id="exchange_rate" className="mt-1 h-9 text-[13px] tabular-nums" value={form.data.exchange_rate} precision={3} onChange={mudarCambio} />
                <p className="mt-1 text-xs text-muted-foreground">Digite preços, frete e desconto em {currency.symbol}. O estoque e o custo ficam em reais.</p>
              </div>
            )}
          </CardContent>
        </Card>

        <Card className="gap-2 py-3" data-contract="purchase-totais">
          <CardHeader className="px-4">
            <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Totais</h3>
          </CardHeader>
          <CardContent className="px-4 text-[13px] space-y-1.5">
            <div className="flex justify-between"><span>Subtotal itens</span><span className="tabular-nums">{moeda(totais.subtotal)}</span></div>
            <div className="flex justify-between"><span>Desconto</span><span className="tabular-nums text-destructive">- {moeda(totais.descontoValor)}</span></div>
            <div className="flex justify-between"><span>Impostos</span><span className="tabular-nums">+ {moeda(totais.totalImpostos)}</span></div>
            {totais.frete > 0 && (
              <div className="flex justify-between"><span>Frete</span><span className="tabular-nums">+ {moeda(totais.frete)}</span></div>
            )}
            {Math.abs(foraDosItens) >= 0.01 && (
              <Inline justify="between">
                <span>{notaNova && notaNova.itens_a_ligar.length > 0 ? 'Itens da nota ainda sem produto' : 'Arredondamento da nota'}</span>
                <span className="tabular-nums">{brl(foraDosItens)}</span>
              </Inline>
            )}
            <div className="flex justify-between border-t border-border pt-2 mt-2">
              <span className="font-semibold">Total final</span>
              <span className="tabular-nums font-semibold text-[15px]">{moeda(totais.final)}</span>
            </div>
            {outraMoeda && (
              <Inline justify="between" className="text-muted-foreground"><span>Em reais</span><span className="tabular-nums">{brl(totalNaEmpresa)}</span></Inline>
            )}
            {form.errors.final_total && <p className="text-destructive text-[11px] mt-1">{form.errors.final_total}</p>}
            {permissions.view_purchase_price === false && (
              <p className="text-muted-foreground text-[11px] mt-2">Você não tem permissão pra ver preços de compra.</p>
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

      {/* Card 4: notas */}
      <Card className="mt-3 gap-2 py-3" data-contract="purchase-notas">
        <CardHeader className="px-4">
          <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Notas adicionais</h3>
        </CardHeader>
        <CardContent className="px-4">
          <Textarea
            placeholder="Notas internas, instruções de recebimento, condições negociadas…"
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

PurchaseCreate.layout = (page: ReactNode) => (
  <AppShellV2
    title="Nova compra"
    breadcrumbItems={[
      { label: 'Compras', href: '/purchases' },
      { label: 'Nova' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default PurchaseCreate;
