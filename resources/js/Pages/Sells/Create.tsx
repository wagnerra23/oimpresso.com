// US-SELL-004 — F3 FRONTEND INCREMENTAL: triagem visibilidade campos.
// 18 campos legacy → 8 sempre visíveis + 10 colapsáveis em <details>.
// Refs: ADR 0104 (MWART canônico), ADR 0105 (3 graus regulação),
//        RUNBOOK Sells/create §3.3, SPEC Sells US-SELL-004.
//
// Visíveis (8): Local, Cliente, Data, Status, [Produtos], [Pagamentos], Desconto inline, Notas
// Colapsáveis (10): price_group, commission_agent, pay_term, invoice_scheme,
//                   invoice_no, document, tax_rate, shipping (5 campos como bloco)
//
// Próximos PRs ainda virão:
//   - US-SELL-005: bloco produtos real (busca + tabela + cálculos)
//   - US-SELL-006: bloco pagamentos real + frete
//   - US-SELL-007: atalhos / Esc Cmd+Enter + auto-save draft localStorage

import { Inline } from '@/Components/layout';
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { perguntaDaData } from '@/Lib/data-distante';
import { numerosDoFormulario } from '@/Lib/numero-em-formulario';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { useAtalhoGravar } from '@/Hooks/useAtalhoGravar';
import { itensNoCelular } from '@/Lib/itens-no-celular';
import { cn } from '@/Lib/utils';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import ReceberPix from './_components/ReceberPix';
import { abriuDaCopia, esquecerATela, guardarATela } from '@/Lib/telaSemInternet';
import FilaSemInternet from './_components/FilaSemInternet';
import { chaveDaFila, chaveDoEnvio, guardarPecas, guardarVenda, impedimento, novoUuid, sessaoDeOutro, temInternet, type Envio } from './_components/semInternet';
import { useAuth, useBusiness } from '@/Hooks/usePageProps';
import { AlertTriangle, CreditCard, FileText, Loader2, Package, Plus, Printer, Receipt, Search, Settings2, Trash2, Truck, Wrench } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import MercosulPlate from '@/Components/shared/MercosulPlate';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import ProductSearchAutocomplete, {
  type ProductSearchResult,
} from './_components/ProductSearchAutocomplete';
import { precoDaBusca, skuDaBusca, variacaoDaBusca, pedeSerieDaBusca } from './_components/precoDaBusca';
import {
  comPrecosNovos,
  marcarPrecoDaTabela,
  precoVeioDaTabela,
  tabelaDaLoja,
  type PrecoDaLojaProps,
} from './_components/tabelaPorLoja';
import CustomerSearchAutocomplete, {
  type CustomerSearchResult,
  type VehicleOption,
} from './_components/CustomerSearchAutocomplete';
import QuickAddVehicleSheet from './_components/QuickAddVehicleSheet';
import PaymentRow, { type Payment } from './_components/PaymentRow';
import AvisoPecaReservada from '@/Components/shared/AvisoPecaReservada';
import AvisoSemSaldo from './_components/AvisoSemSaldo';
import { usePecasReservadas } from '@/Components/shared/usePecasReservadas';
import { saldoVisto, type SaldoVisto } from './_components/saldoVisto';
import PagarRestanteEm from './_components/PagarRestanteEm';
import { acompanharOTotal, linhaDoQueFalta, porOQueFalta } from './_components/porOQueFalta';
import CrediarioParcelas from './_components/CrediarioParcelas';
import { camposDoCrediario, CREDIARIO_INICIAL } from './_components/crediario';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { dropdownEntries } from './_components/dropdownEntries';
import { camposDePedidoDeVenda, camposDeSubtipo, ehPedidoDeVenda } from './_components/subtipoVenda';
import ReparoSection, { type RepairPosProps } from './_components/ReparoSection';
import {
  camposDeReparo,
  itensDoChecklist,
  pecasParaCarrinho,
  reparoInicial,
  reparoValido,
} from './_components/reparoVenda';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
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
import { toast } from 'sonner';
import { CampoDoCupom, LinhasDosDescontosDaLoja } from './_components/DescontosDaLojaNaVenda';
import PedidoPorGrade from './_components/PedidoPorGrade';
import BalcaoDePecas from './_components/BalcaoDePecas';
import type { BalcaoLigado } from './_components/pecasDoBalcao';
import CascoNaVenda from './_components/CascoNaVenda';
import { camposDoCasco, useCasco } from './_components/casco';
import { camposDaFaixa, refazerFaixas, useGradeNaTroca, type Faixa, type LinhaDaVenda } from './_components/pedidoPorGrade';
import { camposDosDescontosDaLoja, useDescontosDaLoja, type DescontosDaLojaProps } from './_components/descontosDaLoja';
import { camposDoIcmsSt, useIcmsSt } from '@/Hooks/useIcmsSt';
import { LinhaDoIcmsSt } from './_components/LinhaDoIcmsSt';
import { camposDaLinhaDoPedido, camposDoPedido, descontoDoPedidoAoAbrir, impostoDoPedido, useDescontoDoPedido, type LinhaDoPedido } from './_components/pedidoAEntregar';
import ValesPresente from './_components/ValesPresente';
import LiberarDesconto from './_components/LiberarDesconto';
import { haQuantoTempo } from '@/Lib/datetime-br';
import SaidaDeOutraLoja, { type ModoDaSaida } from './_components/SaidaDeOutraLoja';
import { camposDosVales, pagoComVales, type ValeNaVenda } from './_components/valesPresente';
import ResgatePontos, { type PontosFidelidadeConfig } from './_components/ResgatePontos';
import { adiantamentoSugerido, creditoAbatido, creditoDoCliente, linhaDoCredito } from './_components/adiantamentoSugerido';
import {
  camposDeOrigem,
  itensIniciais,
  temPrefill,
  type VendaPreenchidaProps,
} from './_components/vendaPreenchida';

interface OptionMap {
  [id: number]: string;
}

interface Location {
  id: number;
  name: string;
  selling_price_group_id: number | null;
}

interface Contact {
  id: number;
  name: string;
}

interface InvoiceScheme {
  id: number;
  name: string;
}

const SEM_FAIXAS: Faixa[] = [];

export interface SellsCreatePageProps {
  businessLocations: OptionMap;
  blAttributes: Record<number, Record<string, unknown>>;
  defaultLocation: Location | null;
  walkInCustomer: Contact;
  paymentTypes: Record<string, string>;
  invoiceSchemes: OptionMap;
  defaultInvoiceScheme: InvoiceScheme | null;
  invoiceLayouts?: OptionMap;
  // taxes vem como Record<id, name> do TaxRate::forBusinessDropdown (pluck('name', 'id')).
  // Não é array — usar Object.entries.
  taxes: Record<number, string>;
  priceGroups: OptionMap;
  defaultPriceGroupId: number | null;
  /** Regras da loja `tabela_por_loja` e `promocao_no_caixa`; null = desligadas (tela de sempre). */
  precoDaLoja?: PrecoDaLojaProps | null;
  /** Nomes que a empresa deu aos campos personalizados do produto, para a busca (UC-V459). */
  nomesDosCampos?: Record<string, string>;
  /** Venda em parcelas com carnê (chave `crediario`); null = desligada (tela de sempre). */
  crediario?: { maxParcelas: number } | null;
  /** Chaves `leve_pague` e `cupom` (UC-VLOJ-200 a 214); null = as duas desligadas (tela de sempre). */
  /** US-SELL-078 — a empresa pode ter ICMS-ST na venda (alíquota interna cadastrada). */
  icmsStNaVenda?: boolean;
  descontosDaLoja?: DescontosDaLojaProps | null;
  /** Chave `pedido_por_grade` (UC-VLOJ-500): pedido digitado na grade, com preço por quantidade; null = desligada. */
  pedidoPorGrade?: { faixas: Faixa[] } | null;
  /** Chave `vale_presente` (UC-VLOJ-221): o pagamento aceita vale-presente. */
  valePresente?: boolean;
  /** Balcão de peças (US-AP-016 a 019): similares, peça pelo carro, venda perdida e casco; null = tudo desligado. */
  balcaoDePecas?: BalcaoLigado | null;
  /** Chave `pix_confirmado_no_caixa` (UC-VLOJ-372) com conta de cobrança ligada; null = Pix como sempre. */
  pixNoCaixa?: { podeLiberar: boolean } | null;
  /** Chave `venda_sem_internet` (UC-VLOJ-368): sem rede, a venda paga fica guardada no navegador e é enviada depois. */
  vendaSemInternet?: boolean;
  /** Chave `peca_de_outra_loja` (UC-VLOJ-408): a linha pode sair de outra loja da rede. */
  pecaDeOutraLoja?: boolean;
  /** UC-FNFE-144: a empresa leva o pedido de compra do cliente na NF-e. */
  pedidoDoCliente?: boolean;
  shippingStatuses: Record<string, string>;
  defaultDatetime: string;
  commissionAgents: OptionMap;
  customerGroups: OptionMap;
  accounts: OptionMap;
  typesOfService: OptionMap;
  // ADR 0251 — veículo na venda direta de oficina. hasOficinaAuto = gate per-business
  // (vestuário/ROTA LIVRE vem false → seção some). vehicleTypes alimenta o dropdown
  // do cadastro rápido (QuickAddVehicleSheet).
  hasOficinaAuto?: boolean;
  vehicleTypes?: OptionMap;
  categories?: Record<string, unknown> | false;
  brands?: Record<string, unknown> | false;
  shortcuts?: Record<string, string> | null;
  featuredProducts?: Array<Record<string, unknown>>;
  users: OptionMap | [];
  permissions: {
    editDiscount: boolean;
    editPrice: boolean;
    maxDiscount?: number | null;
    /** false = a busca de cliente não oferece "Cadastrar"; ausente (balcão) = oferece, e o servidor decide. */
    criarCliente?: boolean;
  };
  subType: string | null;
  /** Opções da seção Reparo (UC-S05) — só vem na venda aberta como reparo. */
  repairPos?: RepairPosProps | null;
  statuses?: Record<string, string>;
  isOrderRequestEnabled?: boolean;
  /** US-SELL-079 — resgate de pontos de fidelidade; null = escondido (flag ou empresa sem pontos). */
  pontosFidelidade?: PontosFidelidadeConfig | null;
  /** US-SELL-080 — cliente/produto/origem vindos do link (?contact_id=&product_id=&qty=&origem=); null = tela de sempre. */
  prefill?: VendaPreenchidaProps | null;
}

const ADVANCED_OPEN_KEY = 'oimpresso.sells.create.advanced.open';
// US-SELL-007 — auto-save draft. STORAGE_KEY DEVE incluir business_id + user_id
// (Tier 0 multi-tenant ADR 0093) — sem isso ROTA LIVRE biz=4 leria draft de biz=1.
const DRAFT_TTL_MS = 24 * 60 * 60 * 1000;

// US-SELL-010 — campos dentro do <details> "Mais opções". Se erro cair em algum
// destes, o details abre automaticamente pra Larissa achar o campo (gap UX
// detectado pelo design-arte agent 2026-05-13).
const COLLAPSED_FIELD_KEYS = [
  'invoice_scheme_id',
  'invoice_no',
  'document',
  'pay_term_number',
  'pay_term_type',
  'sinal_minimo_pct',
  'price_group_id',
  'commission_agent_id',
  'tax_rate_id',
  'shipping_details',
  'shipping_address',
  'shipping_charges',
  'shipping_status',
  'delivered_to',
];

/** Inteiro sem casas; quebrado com as casas que tem, até 4 (o que o banco guarda). */
const casasDaQuantidade = (q: number) => Math.min(4, (String(Math.round((Number(q) || 0) * 10000) / 10000).split('.')[1] ?? '').length);

// FieldError — exibe erro de validação por campo. Inline (canon: componente
// reusável só ao 2º uso; aqui é local). role="alert" pra screen reader.
function FieldError({ message }: { message?: string }) {
  if (!message) return null;
  return (
    <p className="text-xs text-destructive mt-1" role="alert">
      {message}
    </p>
  );
}

// dropdownEntries movido pra _components/dropdownEntries.ts (utility shared local).

// Converte "DD/MM/YYYY HH:mm" (formato backend/session) → "YYYY-MM-DDTHH:mm" (datetime-local input).
function toDatetimeLocal(val: string): string {
  const m = val.match(/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}):(\d{2})/);
  if (!m) return '';
  return `${m[3]}-${m[2]}-${m[1]}T${m[4]}:${m[5]}`;
}

// Converte "YYYY-MM-DDTHH:mm" (datetime-local input) → "DD/MM/YYYY HH:mm" (formato backend).
function fromDatetimeLocal(val: string): string {
  const m = val.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
  if (!m) return val;
  return `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}`;
}

// 2026-06-04 (Wagner) — agora local em ISO "YYYY-MM-DDTHH:mm" pro datetime-local.
function nowLocalIso(): string {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

// Default robusto da data da venda: usa o defaultDatetime do backend SE ele
// parsear pro formato esperado; senão cai pra HOJE. Antes, quando o date_format
// do business não era d/m/Y, o toDatetimeLocal retornava '' → campo vazio → venda
// salva sem data → sumia da consulta (que filtra por data). Pedido Wagner.
function defaultTransactionDate(backendDefault: string): string {
  return toDatetimeLocal(backendDefault) ? backendDefault : fromDatetimeLocal(nowLocalIso());
}

/** Venda guardada sem internet: a tela recomeça limpa sem depender do servidor (que não responde). */
export default function SellsCreate(props: SellsCreatePageProps) {
  const [versao, setVersao] = useState(0);
  // UC-VLOJ-821: a tela que abriu da cópia guardada traz a hora do dia em que foi guardada; aqui ela começa com a de agora.
  // eslint-disable-next-line react-hooks/exhaustive-deps -- cada venda nova (versao) olha o relógio de novo
  const defaultDatetime = useMemo(() => (abriuDaCopia() ? fromDatetimeLocal(nowLocalIso()) : props.defaultDatetime), [versao, props.defaultDatetime]);
  return <TelaDaVenda key={versao} {...props} defaultDatetime={defaultDatetime} prefill={versao > 0 ? null : props.prefill} versao={versao} onGuardada={() => setVersao((n) => n + 1)} />;
}

function TelaDaVenda(props: SellsCreatePageProps & { versao: number; onGuardada: () => void }) {
  // UC-S07 — venda aberta a partir de uma OS (/pos/create?sub_type=repair&job_sheet_id=N).
  const osOrigem = props.repairPos?.osOrigem ?? null;
  // US-SELL-080 — venda aberta por link com cliente/produto. A OS (UC-S07) tem precedência.
  const prefill = osOrigem ? null : (props.prefill ?? null);
  const pedido = prefill?.pedido ?? null; // US-ESTOQUE-094 — pedido de venda a entregar
  // UC-S17 — /sells/create?sale_type=sales_order: grava pedido, que não baixa estoque nem gera conta a receber.
  const isPedido = ehPedidoDeVenda(props.subType);
  const auth = useAuth();
  const business = useBusiness();
  // Defaults conservadores ROTA LIVRE: status=final, transaction_date=HOJE (robusto).
  const { data, setData, post, processing, errors, clearErrors, transform } = useForm({
    location_id: osOrigem?.location_id ?? prefill?.location_id ?? props.defaultLocation?.id ?? null,
    contact_id: props.walkInCustomer.id,
    transaction_date: defaultTransactionDate(props.defaultDatetime),
    status: (isPedido ? 'ordered' : 'final') as 'final' | 'quotation' | 'draft' | 'proforma' | 'ordered',
    invoice_scheme_id: props.defaultInvoiceScheme?.id ?? null,
    invoice_no: '',
    pay_term_number: '' as string | number,
    pay_term_type: 'days' as 'days' | 'months',
    // P-026 — sinal mínimo (%) para liberar a produção; vem do cliente e o vendedor pode trocar.
    // Vazio = segue o cliente/empresa (SinalDaOrdem::minimo).
    sinal_minimo_pct: '' as string,
    price_group_id: props.defaultPriceGroupId,
    commission_agent_id: (pedido?.comissao ?? null) as number | null,
    tax_rate_id: (pedido?.imposto?.id ?? null) as number | null,
    // ADR 0251 — veículo na venda direta de oficina. null = sem veículo. Só
    // relevante quando OficinaAuto habilitado; em vestuário fica sempre null.
    vehicle_id: null as number | null,
    // UC-S05 — dados do aparelho/atendimento na venda de reparo (seção Reparo).
    reparo: osOrigem
      ? { ...reparoInicial(props.repairPos?.defaultStatusId), ...osOrigem.reparo, repair_job_sheet_id: osOrigem.job_sheet_id }
      : reparoInicial(props.repairPos?.defaultStatusId),
    // UC-S07 — peças da OS entram como se adicionadas à mão (preço do /products/list).
    // US-SELL-080 — produto do link entra com o preço que teria se adicionado à mão.
    products: (osOrigem ? marcarPrecoDaTabela(pecasParaCarrinho(osOrigem.pecas)) : marcarPrecoDaTabela(itensIniciais(prefill))) as Array<{
      product_id: number;
      variation_id: number | null;
      name: string;
      // Variation name (ex "P", "M", "G") — exibido como `{name} - {variation}` no
      // carrinho pra Larissa identificar tamanho da peça. Sem isso, vestuário com
      // variável vê só "Camiseta" sem distinguir tamanho selecionado.
      variation: string | null;
      sku: string;
      quantity: number;
      unit_price: number;
      discount: number;
      // Paridade Edit — desconto per-line R$ (fixed) ou % (percentage).
      discount_type: 'fixed' | 'percentage';
      // Paridade Edit — IMEI/serial opcional por linha (Blade legacy).
      imei_number?: string;
      /** Só da tela: o produto controla número de série (cadastro do produto). */
      pede_serie?: boolean;
      loja_saida_id?: number | null; // a peça sai desta outra loja (chave `peca_de_outra_loja`)
      /** Preço com que a linha veio da tabela; diferente do unit_price = a vendedora digitou (tabelaPorLoja.ts). */
      preco_tabela?: number;
      /** Saldo que a busca mostrou: só avisa na tela (AvisoSemSaldo), não vai no envio. */
      saldo_visto?: SaldoVisto | null;
      /** Veio da grade: o preço cheio, o da promoção e a faixa (pedidoPorGrade.ts). */
      da_grade?: LinhaDaVenda['da_grade'];
      /** Item de um pedido a entregar (pedidoAEntregar.ts). */
      do_pedido?: LinhaDoPedido;
    }>,
    payments: [
      {
        amount: 0,
        method: 'cash',
        paid_on: '',
        account_id: null as number | null,
        note: '',
      },
    ] as Payment[],
    ...descontoDoPedidoAoAbrir(pedido, prefill?.itens ?? []),
    // UC-VLOJ-209 — cupom aplicado; some do pedido com a chave desligada (ver camposDosDescontosDaLoja).
    cupom_codigo: '',
    // US-SELL-079 — pontos resgatados e o valor deles (o servidor confere os dois).
    rp_redeemed: 0,
    rp_redeemed_amount: '0.00',
    notes: prefill?.nota ?? '',
    /** Nota interna pra equipe (separada de notes/additional_notes). Backend: TransactionUtil staff_note. */
    staff_note: '',
    /** UC-FNFE-144: número do pedido de compra do cliente; vai em cada item da NF-e. */
    pedido_do_cliente: '',
    /** Assinatura recorrente (Blade legacy is_recurring). Paridade com Edit.tsx. */
    is_recurring: 0 as 0 | 1,
    /** P-154 — venda de bonificação (vai como sub_type=bonificacao; ver subtipoVenda.ts). */
    bonificacao: false,
    /** Endereço cobrança ≠ entrega (Blade legacy customer_secondary_address). Paridade Edit. */
    customer_secondary_address: '',
    /** Documento anexo (file upload Blade legacy sell_document). Paridade Edit. */
    sell_document: null as File | null,
    shipping: {
      details: '',
      address: '',
      cost: 0,
      status: '' as string,
      deliver_to: '',
    },
    additional_expenses: [
      { key: '', value: 0 },
      { key: '', value: 0 },
      { key: '', value: 0 },
      { key: '', value: 0 },
    ] as Array<{ key: string; value: number }>,
  });

  // A recusa do servidor (ex.: desconto acima do limite) some quando a pessoa corrige a venda.
  useEffect(() => {
    if (Object.keys(errors).length === 0) return;
    clearErrors();
    toast.dismiss('venda-recusada');
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só quando a venda muda
  }, [data]);

  // Persistir <details> open state em localStorage (DESIGN.md §12)
  const [advancedOpen, setAdvancedOpen] = useState<boolean>(false);
  useEffect(() => {
    try {
      const stored = localStorage.getItem(ADVANCED_OPEN_KEY);
      if (stored === 'true') setAdvancedOpen(true);
    } catch {
      // localStorage indisponível (incognito raro); fica fechado
    }
  }, []);
  const handleAdvancedToggle = (e: React.SyntheticEvent<HTMLDetailsElement>) => {
    const open = e.currentTarget.open;
    setAdvancedOpen(open);
    try {
      localStorage.setItem(ADVANCED_OPEN_KEY, String(open));
    } catch {
      // ignore
    }
  };

  // Regras da loja `tabela_por_loja` e `promocao_no_caixa`; nulo = as duas desligadas (tela de sempre).
  const precoDaLoja = props.precoDaLoja ?? null;
  const hasMultiplePriceGroups = Object.keys(props.priceGroups).length > 1;
  const hasCommissionAgent = Object.keys(props.commissionAgents).length > 0;
  const hasTypesOfService = Object.keys(props.typesOfService).length > 0;

  // ADR 0251 — Veículo na venda. Gate per-business: vestuário (ROTA LIVRE) vem
  // hasOficinaAuto=false → toda a seção de veículo some. customerVehicles = catálogo
  // do cliente selecionado (vem do payload getCustomers). quickAddVehicleOpen abre o
  // drawer de cadastro rápido (sem perder a venda).
  const hasOficinaAuto = props.hasOficinaAuto === true;
  // UC-S05 — venda aberta como reparo (/pos/create?sub_type=repair) com o módulo na assinatura.
  const isReparo = props.subType === 'repair' && !!props.repairPos;
  const [customerVehicles, setCustomerVehicles] = useState<VehicleOption[]>([]);
  const [quickAddVehicleOpen, setQuickAddVehicleOpen] = useState(false);

  // Cálculos de produtos
  const productSearchRef = useRef<HTMLDivElement>(null);
  // Paridade Edit — desconto % calcula sobre o bruto da linha; R$ é valor direto.
  const lineDiscountValue = (p: { quantity: number; unit_price: number; discount: number; discount_type: 'fixed' | 'percentage' }) =>
    p.discount_type === 'percentage'
      ? (p.quantity * p.unit_price * p.discount) / 100
      : p.discount;
  const subtotalProdutos = useMemo(
    () =>
      data.products.reduce((acc, p) => {
        const lineSubtotal = p.quantity * p.unit_price - lineDiscountValue(p);
        return acc + Math.max(lineSubtotal, 0);
      }, 0),
    [data.products],
  );

  // UC-VLOJ-200 a 214 — leve N pague M e cupom, calculados pelo servidor (zeros com as chaves desligadas).
  const descontosDaLoja = props.descontosDaLoja ?? null;
  const daLoja = useDescontosDaLoja(descontosDaLoja, data);

  const descontoPedido = useMemo(() => {
    if (data.discount_type === 'percentage') {
      return ((subtotalProdutos - daLoja.levePague) * data.discount_amount) / 100;
    }
    return data.discount_amount;
  }, [subtotalProdutos, daLoja.levePague, data.discount_amount, data.discount_type]);

  useDescontoDoPedido(pedido, data.products, data.discount_type, data.discount_amount, (v) => setData('discount_amount', v));
  const impostoPedido = impostoDoPedido(pedido, data.products, data.tax_rate_id, subtotalProdutos - daLoja.levePague - descontoPedido);

  // UC-VALC-06 a 08 — o que o servidor recusa aparece aqui antes: quantidade zero ou negativa e desconto maior que o valor.
  const problemaDoItem = (p: (typeof data.products)[number]): string | undefined => {
    if (!((Number(p.quantity) || 0) > 0)) {
      return data.status === 'final' || Number(p.quantity) < 0 ? 'A quantidade precisa ser maior que zero.' : undefined;
    }
    return lineDiscountValue(p) > p.quantity * p.unit_price + 0.01 ? 'O desconto é maior que o preço do item.' : undefined;
  };
  const motivoDoItem = (p: (typeof data.products)[number]): string | undefined =>
    problemaDoItem(p) ?? (p.variation_id != null ? (errors as Record<string, string>)['item.' + p.variation_id] : undefined);
  const itemComProblema = data.products.some((p) => problemaDoItem(p) !== undefined);

  // max_discount: null/undefined = sem limite.
  const [discountError, setDiscountError] = useState<string | null>(null);
  const maxDiscount = props.permissions.maxDiscount != null ? Number(props.permissions.maxDiscount) : null;

  const additionalExpensesTotal = useMemo(
    () => data.additional_expenses.reduce((acc, e) => acc + (Number(e.value) || 0), 0),
    [data.additional_expenses],
  );
  // O frete e as despesas também são valor da venda: o desconto pode passar dos itens e caber neles.
  const descontoMaximo = subtotalProdutos + (Number(data.shipping.cost) || 0) + additionalExpensesTotal;
  const descontoPassaDoValor = data.products.length > 0 && !itemComProblema && (data.discount_type === 'percentage' ? data.discount_amount > 100 : data.discount_amount > descontoMaximo + 0.01);

  const totalSemSt = useMemo(
    () =>
      Math.max(
        subtotalProdutos - daLoja.levePague - descontoPedido - daLoja.cupom - Number(data.rp_redeemed_amount) + data.shipping.cost + additionalExpensesTotal + impostoPedido,
        0,
      ),
    [subtotalProdutos, daLoja.levePague, daLoja.cupom, descontoPedido, data.rp_redeemed_amount, data.shipping.cost, additionalExpensesTotal, impostoPedido],
  );

  // US-SELL-078 — o ICMS-ST entra no total, pela conta da NF-e no servidor.
  const consultaSt = useMemo(
    () => ({
      location_id: data.location_id,
      contact_id: data.contact_id,
      itens: data.products
        .filter((p) => p.variation_id != null)
        .map((p) => ({ variation_id: Number(p.variation_id), quantidade: p.quantity, valor_unitario: p.unit_price })),
      total_sem_st: Math.round(totalSemSt * 100) / 100,
      frete: data.shipping.cost,
    }),
    [data.location_id, data.contact_id, data.products, totalSemSt, data.shipping.cost],
  );
  const icmsSt = useIcmsSt(props.icmsStNaVenda === true, consultaSt);
  const totalGeral = icmsSt.valor > 0 ? Math.round(totalSemSt * 100) / 100 + icmsSt.valor : totalSemSt;

  const formatBRL = (value: number) =>
    value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

  const validateDiscount = (type: string, amount: number) => {
    if (maxDiscount == null || maxDiscount <= 0) { setDiscountError(null); return; }
    if (type === 'percentage' && amount > maxDiscount) {
      setDiscountError(`Desconto máximo permitido: ${maxDiscount}%`);
    } else if (type === 'fixed') {
      const maxFixed = (subtotalProdutos * maxDiscount) / 100;
      setDiscountError(amount > maxFixed ? `Desconto máximo: ${formatBRL(maxFixed)}` : null);
    } else {
      setDiscountError(null);
    }
  };

  // Dor 1 Larissa — handler add produto.
  //   - Mesmo product_id + mesma variation_id  → incrementa qty (+1) na linha existente
  //   - Mesmo product_id + variation_id diferente → adiciona linha nova (sem toast —
  //     R6 2026-05-27 fechou popover de variações, Larissa escolheu explicitamente)
  //   - product_id novo → push linha nova
  const faixasDaGrade = props.pedidoPorGrade?.faixas ?? SEM_FAIXAS;
  useGradeNaTroca(!!props.pedidoPorGrade, faixasDaGrade, data.products, data.location_id, data.price_group_id, data.contact_id,
    (muda) => setData((d) => ({ ...d, products: muda(d.products) })));
  // US-SELL-088 — peça com reserva de outra venda ou OS nesta loja. A OS e a reserva que esta venda está levando não contam.
  const reservadas = usePecasReservadas(data.location_id, data.products.map((p) => p.variation_id), {
    os: osOrigem?.job_sheet_id,
    origem: prefill?.origem,
  });
  const handleAddProduct = (p: ProductSearchResult) => {
    const incomingVariationId = p.variation_id ?? null;
    // UC-S25 — procura pela variação, não só pelo produto: bipar P, G, G, G dá 1 P e 3 G, não quatro linhas.
    const onde = data.products.findIndex(
      (row) => row.product_id === p.product_id && row.variation_id === incomingVariationId,
    );
    const existing = data.products[onde];

    // Caso 1a — mesmo product_id E mesma variation_id: incrementa qty da linha
    // existente. Fix Dor 1 Larissa (rollback V2 2026-05-13): MARTELO-P + MARTELO-P
    // criava 2 linhas distintas — agora vira 1 linha com qty 2.
    if (existing) {
      const newQty = Number(existing.quantity) + 1;
      setData(
        'products',
        refazerFaixas(data.products.map((row, i) =>
          i === onde // só esta linha: um rascunho antigo pode trazer a mesma variação em duas
            ? { ...row, quantity: newQty, saldo_visto: saldoVisto(p, data.location_id) }
            : row,
        ), faixasDaGrade),
      );
      toast.success(`${p.name} — quantidade ${newQty}`, { duration: 1500 });
      return;
    }

    // Caso 1b/2 — product_id novo OU variação diferente: adiciona linha nova.
    // Larissa @ Rota Livre (vestuário) reportou 2026-05-27: "tamanho não aparece
    // e SKU sem código". Causa: handleAddProduct salvava só `name` (sem variation)
    // e `sku` do produto base. Fix: incluir `variation` no state + usar `sub_sku`
    // da variação no display (SKU da variação ≠ SKU do produto).
    const variacao = variacaoDaBusca(p.variation);
    setData('products', [
      ...data.products,
      {
        product_id: p.product_id,
        variation_id: incomingVariationId,
        name: p.name,
        variation: variacao,
        sku: skuDaBusca(p),
        quantity: 1,
        // Preço do grupo quando a busca veio com `price_group` (ver precoDaBusca.ts).
        unit_price: precoDaBusca(p),
        preco_tabela: precoDaBusca(p),
        saldo_visto: saldoVisto(p, data.location_id),
        discount: 0,
        discount_type: 'fixed' as const,
        imei_number: '',
        pede_serie: pedeSerieDaBusca(p),
      },
    ]);
  };

  // Bug R3 (E) — recalcular preço retroativo ao trocar Grupo de preço.
  //
  // Cenário Larissa: adiciona "Blusa P" (R$ [redacted Tier 0] padrão), depois muda Grupo → ATACADO.
  // Antes do fix: linha continuava R$ [redacted Tier 0] (preço congelado no add).
  // Depois do fix: refetch /products/list?term=<name>&location_id=X&price_group=Y
  //                pra cada linha, atualiza unit_price com variation_group_price
  //                (legacy pattern public/js/pos.js linhas 265-266).
  //
  // Failsafe: se refetch falha ou variation_id não aparece no resultado, MANTÉM
  // preço atual (sem warning visual — só console.warn). Não quebra fluxo.
  //
  // 1 request HTTP por linha — OK pra primeiro fix (Larissa raramente tem >5 itens).
  // Batch/debounce fica pra otimização futura se necessário.
  //
  // R3 escopo SÓ no handler de price_group_id. Não toca __number_uf, handleAddProduct,
  // ou submit (PR R4 outro agent vai trabalhar handler add).
  const handlePriceGroupChange = async (newGroupId: number | null) => {
    setData('price_group_id', newGroupId);

    // Com uma das regras de preço da loja ligada, o preço digitado pela vendedora fica (ver recalcularDaTabela).
    if (precoDaLoja) return recalcularDaTabela(data.location_id, newGroupId, data.contact_id);

    // Sem linhas adicionadas → nada a refetchar
    if (data.products.length === 0) return;

    // Sem location → endpoint /products/list não filtra direito (skip refetch)
    if (!data.location_id) {
      console.warn('[Sells/Create] price group changed sem location_id, skip recalc');
      return;
    }

    // Refetch concorrente pra cada linha. Promise.all com Settled pra não quebrar
    // tudo se 1 falhar.
    const requests = data.products.map(async (line) => {
      if (!line.variation_id || line.da_grade || line.do_pedido) return null; // linha sem variation → skip; a da grade refaz em useGradeNaTroca; a do pedido fica
      const params = new URLSearchParams({ term: line.name });
      params.set('location_id', String(data.location_id));
      if (newGroupId) params.set('price_group', String(newGroupId));

      try {
        const res = await fetch(`/products/list?${params.toString()}`, {
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
        });
        if (!res.ok) return null;
        const arr = (await res.json()) as Array<{
          variation_id: number;
          selling_price?: number;
          variation_group_price?: number;
        }>;
        const match = Array.isArray(arr)
          ? arr.find((r) => r.variation_id === line.variation_id)
          : undefined;
        if (!match) return null;
        // Pattern legacy public/js/pos.js: variation_group_price tem prioridade
        const newPrice = precoDaBusca(match, line.unit_price);
        return { variation_id: line.variation_id, unit_price: newPrice };
      } catch (err) {
        console.warn(
          '[Sells/Create] refetch preço falhou pra linha',
          line.variation_id,
          err,
        );
        return null;
      }
    });

    const results = await Promise.all(requests);

    // Aplica atualizações em batch (1 setData só, evita N re-renders)
    const atualizar = (line: (typeof data.products)[number]) => {
      const found = results.find(
        (r) => r && r.variation_id === line.variation_id,
      );
      if (!found) return line; // failsafe: mantém preço atual
      return { ...line, unit_price: found.unit_price, preco_tabela: found.unit_price };
    };
    setData((d) => ({ ...d, products: d.products.map(atualizar) }));
  };

  // UC-VLOJ-55/56 — preço por loja e promoção no caixa. Refaz o preço das linhas que vieram da tabela; o preço que a
  // vendedora digitou fica. `vez` descarta a resposta de uma troca que já foi trocada de novo.
  const vezDoRecalculo = useRef(0);
  const recalcularDaTabela = async (lojaId: number | null, tabelaId: number | null, contactId: number) => {
    const vez = ++vezDoRecalculo.current;
    const linhas = data.products.filter((l) => l.variation_id !== null && !l.da_grade && precoVeioDaTabela(l));
    if (!lojaId || linhas.length === 0) return;
    const novos = new Map<number, number>();
    await Promise.all(
      linhas.map(async (l) => {
        const params = new URLSearchParams({ term: l.name, location_id: String(lojaId) });
        if (tabelaId) params.set('price_group', String(tabelaId));
        if (precoDaLoja?.promocaoNoCaixa) params.set('contact_id', String(contactId));
        try {
          const res = await fetch(`/products/list?${params.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
          });
          if (!res.ok) return;
          const achada = ((await res.json()) as ProductSearchResult[]).find((r) => r.variation_id === l.variation_id);
          if (achada) novos.set(achada.variation_id, precoDaBusca(achada));
        } catch {
          // Sem resposta: a linha fica com o preço que tinha e entra no aviso abaixo.
        }
      }),
    );
    if (vez !== vezDoRecalculo.current) return;
    setData((d) => ({ ...d, products: comPrecosNovos(d.products, novos).linhas }));
    const { semPreco } = comPrecosNovos(linhas, novos);
    if (semPreco > 0) {
      toast.warning(`${semPreco} item(ns) sem preço nesta loja: confira o valor antes de salvar.`, { duration: 8000 });
    }
  };

  // Tabela própria do cliente escolhido (nulo = não tem): vence a tabela da loja.
  const [tabelaDoCliente, setTabelaDoCliente] = useState<number | null>(null);
  const handleLocationChange = (lojaId: number | null) => {
    setData('location_id', lojaId);
    if (!precoDaLoja) return;
    const tabelaId = tabelaDaLoja(precoDaLoja.tabelaPorLoja, lojaId, data.price_group_id, tabelaDoCliente);
    if (tabelaId !== data.price_group_id) setData('price_group_id', tabelaId);
    void recalcularDaTabela(lojaId, tabelaId, data.contact_id);
  };
  // Trocou (ou tirou) o cliente: vale a tabela dele, senão a da loja; e a promoção pode não valer para o grupo dele.
  const refazerPrecoDoCliente = (contactId: number, tabelaDele: number | null, atual: number | null) => {
    setTabelaDoCliente(tabelaDele);
    if (!precoDaLoja) return;
    const tabelaId = tabelaDaLoja(precoDaLoja.tabelaPorLoja, data.location_id, tabelaDele ?? atual, tabelaDele);
    setData('price_group_id', tabelaId);
    void recalcularDaTabela(data.location_id, tabelaId, contactId);
  };

  // R8 (2026-05-28) — Bug 2 hotfix Larissa "preço diferenciado" ainda aberto.
  // Quando troca cliente, auto-aplica:
  //   - selling_price_group_id (recalcula unit_price do carrinho via handlePriceGroupChange)
  //   - pay_term_number/pay_term_type (cliente VIP "30 dias" não estava puxando)
  //   - shipping_address (endereço de entrega pré-fill)
  //
  // Backend ContactController@getCustomers já devolve TODOS estes campos (linhas
  // 2150-2176). Antes deste fix, o handler descartava — só salvava contact_id.
  // Paridade Blade `customer_id.on('change')` em public/js/pos.js.
  //
  // shipping_address vive em data.shipping.address (nested) — setData usa dot path.
  // Saldo de Adiantamento do cliente escolhido (crédito, não dívida). 0 = cliente padrão/sem crédito.
  const [creditoCliente, setCreditoCliente] = useState(0);
  // P-011 — o crédito é abatido sozinho; "Não usar o crédito" desliga só nesta venda.
  const [usarCredito, setUsarCredito] = useState(true);

  const handleCustomerSelect = (c: CustomerSearchResult) => {
    setData('contact_id', c.id);
    // Crédito do cliente (vale-troca, adiantamento): abatido sozinho na venda (P-011).
    // Trocar de cliente troca o crédito e volta a abater.
    setCreditoCliente(creditoDoCliente(c.balance));
    setUsarCredito(true);
    if (c.pay_term_number !== null && c.pay_term_number !== undefined && c.pay_term_number !== '') {
      setData('pay_term_number', String(c.pay_term_number));
    }
    if (c.pay_term_type === 'days' || c.pay_term_type === 'months') {
      setData('pay_term_type', c.pay_term_type);
    }
    // P-026 — o sinal do cliente preenche a venda; trocar de cliente troca o sinal.
    setData(
      'sinal_minimo_pct',
      c.sinal_minimo_pct !== null && c.sinal_minimo_pct !== undefined && c.sinal_minimo_pct !== ''
        ? String(Number(c.sinal_minimo_pct)).replace('.', ',')
        : '',
    );
    // Shipping address — `data.shipping.address` é nested. Usa spread pra preservar
    // outros campos (details, cost, status, deliver_to) que user pode ter editado.
    if (c.shipping_address && c.shipping_address !== '') {
      setData('shipping', { ...data.shipping, address: c.shipping_address });
    }
    // Grupo de preço — `handlePriceGroupChange` já existe (R3) e recalcula linhas.
    // null/undefined → não muda (preserva default já aplicado).
    if (c.selling_price_group_id !== null && c.selling_price_group_id !== undefined) {
      void handlePriceGroupChange(c.selling_price_group_id);
    }
    refazerPrecoDoCliente(c.id, c.selling_price_group_id ?? null, data.price_group_id);
    // ADR 0251 — catálogo de veículos do cliente alimenta o seletor. Auto-seleciona
    // quando o cliente tem 1 veículo só (caso comum oficina); senão deixa o vendedor
    // escolher. Troca de cliente reseta o veículo (não vaza veículo de outro dono).
    const vs = c.vehicles ?? [];
    setCustomerVehicles(vs);
    setData('vehicle_id', vs.length === 1 ? vs[0].id : null);
  };

  // R8 — reset ao limpar cliente. Volta pros defaults (walk-in + props default).
  const handleCustomerClear = () => {
    setData('contact_id', props.walkInCustomer.id);
    setCreditoCliente(0);
    setUsarCredito(true);
    setData('pay_term_number', '');
    setData('pay_term_type', 'days');
    setData('sinal_minimo_pct', '');
    // ADR 0251 — sem cliente, não há catálogo de veículos.
    setCustomerVehicles([]);
    setData('vehicle_id', null);
    // shipping fica como user editou — não auto-limpa (pode ser endereço manual)
    // price_group volta ao default do business
    if (props.defaultPriceGroupId !== data.price_group_id) {
      void handlePriceGroupChange(props.defaultPriceGroupId);
    }
    refazerPrecoDoCliente(props.walkInCustomer.id, null, props.defaultPriceGroupId);
  };

  const handleProductChange = (
    idx: number,
    field: 'quantity' | 'unit_price' | 'discount',
    value: number,
  ) => {
    const next = [...data.products];
    next[idx] = { ...next[idx], [field]: value };
    setData('products', field === 'quantity' ? refazerFaixas(next, faixasDaGrade) : next);
  };

  // Paridade Edit — toggle R$/% por linha (discount_type é union, não number).
  const handleProductDiscountType = (idx: number, type: 'fixed' | 'percentage') => {
    const next = [...data.products];
    next[idx] = { ...next[idx], discount_type: type };
    setData('products', next);
  };

  const handleRemoveProduct = (idx: number) => {
    setData(
      'products',
      refazerFaixas(data.products.filter((_, i) => i !== idx), faixasDaGrade),
    );
  };

  // Pagamentos
  // P-011 — crédito do cliente abatido sozinho: menor entre o crédito e o total, acompanha o total.
  const valorCreditoAbatido = creditoAbatido(creditoCliente, totalGeral, usarCredito);
  // UC-VLOJ-221 — vale-presente: paga o que falta depois do crédito. Fora do rascunho salvo no navegador: o código vale dinheiro.
  const [vales, setVales] = useState<ValeNaVenda[]>([]);
  const casco = useCasco(props.balcaoDePecas?.casco, data.products);
  const pagosComVale = useMemo(() => pagoComVales(vales, totalGeral - valorCreditoAbatido), [vales, totalGeral, valorCreditoAbatido]);
  const valorDosVales = pagosComVale.reduce((acc, v) => acc + v, 0);
  const totalPago = useMemo(
    () => valorCreditoAbatido + valorDosVales + data.payments.reduce((acc, p) => acc + (Number(p.amount) || 0), 0),
    [data.payments, valorCreditoAbatido, valorDosVales],
  );
  const saldoPagamento = totalPago - totalGeral;
  // UC-VLOJ-804 — a linha cujo valor veio do atalho acompanha o total até a pessoa digitar nela. Nulo = todas digitadas.
  const [linhaAutomatica, setLinhaAutomatica] = useState<number | null>(null);
  const aPagarCentavos = Math.round((totalGeral - valorCreditoAbatido - valorDosVales) * 100);
  useEffect(() => {
    if (linhaAutomatica === null) return;
    const acertados = acompanharOTotal(data.payments, linhaAutomatica, aPagarCentavos / 100);
    if (acertados !== data.payments) setData('payments', acertados);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só quando o total a pagar muda
  }, [aPagarCentavos]);
  const [crediario, setCrediario] = useState(CREDIARIO_INICIAL);
  const pagamentoStatus =
    Math.abs(saldoPagamento) < 0.01
      ? 'exato'
      : saldoPagamento < 0
        ? 'falta'
        : 'troco';

  const handlePaymentChange = (
    idx: number,
    field: keyof Payment,
    value: string | number | null,
  ) => {
    const next = [...data.payments];
    next[idx] = { ...next[idx], [field]: value } as Payment;
    if (idx === linhaAutomatica && (field === 'amount' || value === 'advance')) setLinhaAutomatica(null);
    // Ao escolher "Adiantamento" numa linha, o valor vem com o crédito que AINDA sobra (o abatido
    // sozinho já conta), limitado ao que falta receber sem contar esta linha. A pessoa pode
    // alterar; o servidor confere o saldo.
    if (field === 'method' && value === 'advance' && creditoCliente > 0) {
      const pagoEmOutras =
        valorCreditoAbatido + valorDosVales + next.reduce((acc, p, i) => (i === idx ? acc : acc + (Number(p.amount) || 0)), 0);
      next[idx] = {
        ...next[idx],
        amount: adiantamentoSugerido(creditoCliente - valorCreditoAbatido, totalGeral, pagoEmOutras),
      };
    }
    setData('payments', next);
  };

  // "Adicionar pagamento" abre sempre uma linha nova, em dinheiro, com o saldo que falta. Os atalhos "Restante em …" usam `porOQueFalta`.
  const faltaPagar = Math.round(Math.max(-saldoPagamento, 0) * 100) / 100;
  const handleAddPayment = (method: string = 'cash') => {
    if (faltaPagar > 0) setLinhaAutomatica(data.payments.length);
    setData('payments', [
      ...data.payments,
      {
        // Regra Mestre valor: 2 casas antes do envio — senão num_uf lê 33.915 como milhar (×1000).
        amount: faltaPagar,
        method,
        paid_on: '',
        account_id: null,
        note: '',
      },
    ]);
  };

  const handleRemovePayment = (idx: number) => {
    setLinhaAutomatica((n) => (n === null || n === idx ? null : n > idx ? n - 1 : n));
    setData(
      'payments',
      data.payments.filter((_, i) => i !== idx),
    );
  };

  const focusProductSearch = () => {
    const input = productSearchRef.current?.querySelector<HTMLInputElement>(
      'input[type="search"]',
    );
    input?.focus();
  };

  // Itens count pra KPI card
  const itensCount = Math.round(data.products.reduce((acc, p) => acc + (Number(p.quantity) || 0), 0) * 10000) / 10000; // 2,4 + 1,2 dava 3.5999999999999996

  // Submit handler — POST /sells via Inertia. Backend SellController@store / SellPosController@store
  // recebe o payload e cria Transaction + TransactionSellLine + payments.
  // Refs: ADR 0104 (MWART F2 backend baseline), Inertia useForm docs.
  // Wagner 2026-05-27: removida exigência `Math.abs(totalPago - totalGeral) < 0.01`.
  // Venda a prazo / fiado: Larissa @ Rota Livre vende cliente leva produto + paga
  // depois. Backend cria venda com payment_status=due automaticamente quando
  // totalPago < totalGeral. Indicador no rodapé mostra saldo devedor (falta /
  // exato / troco), mas botão Salvar habilita pra qualquer combinação válida.
  // Paridade Blade legacy POS que sempre permitiu finalizar venda sem pagamento.
  const canSubmit =
    !processing &&
    data.products.length > 0 &&
    data.location_id !== null &&
    !discountError &&
    !itemComProblema &&
    !descontoPassaDoValor &&
    !daLoja.calculando &&
    !icmsSt.calculando &&
    // Status do reparo é obrigatório, como o <select required> do POS Blade.
    (!isReparo || reparoValido(data.reparo));

  const [saidaModo, setSaidaModo] = useState<ModoDaSaida>('retirada'); // peça que sai de outra loja
  const comImpressao = useRef(false); // liberada pela gerente, salva do mesmo jeito que foi pedida
  const conferindoRede = useRef(false);
  const ultimoEnvio = useRef<Envio | null>(null);
  useEffect(() => {
    if (props.vendaSemInternet && business?.id && data.location_id) void guardarPecas(business.id, data.location_id, data.price_group_id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [props.vendaSemInternet, data.location_id, data.price_group_id]);
  // UC-VLOJ-821 — a tela abre mesmo com a internet fora; desligada a regra, a cópia some deste computador.
  useEffect(() => {
    void (props.vendaSemInternet && business?.id && auth?.user?.id ? guardarATela(business.id, auth.user.id) : esquecerATela());
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [props.vendaSemInternet]);
  // UC-VLOJ-372 — Pix que o banco confirmou para esta venda, e a janela que espera por ele.
  const pixConfirmado = useRef<{ id: number | null; centavos: number } | null>(null);
  const [recebendoPix, setRecebendoPix] = useState(false);
  const pixCentavos = data.payments.reduce((n, p) => n + (p.method === 'custom_pay_1' ? Math.round(Number(p.amount || 0) * 100) : 0), 0);
  // UC-S24 — vender a prazo é permitido, mas só depois de a pessoa dizer que é a prazo. Guarda o valor aceito, em
  // centavos: se o que falta mudar, pergunta de novo. Parcelas do crediário e bonificação já dizem isso sozinhas.
  const aPrazoAceito = useRef<number | null>(null);
  const [perguntaAPrazo, setPerguntaAPrazo] = useState(false);
  const faltaCentavos = Math.round(faltaPagar * 100);
  const precisaPerguntarAPrazo =
    data.status === 'final' && pagamentoStatus === 'falta' && !(props.crediario && crediario.ativo) && !data.bonificacao;
  const semClienteEscolhido = data.contact_id === props.walkInCustomer.id;
  // UC-S23 — data de outro ano é perguntada uma vez; confirmada, vale até a pessoa mudar a data.
  const { pedir: perguntar, dialogo: perguntaAberta } = useConfirmarAcao();
  const dataConfirmada = useRef<string | null>(null);
  const handleSubmit = (withPrint = false) => {
    if (!canSubmit) return;
    const pergunta = dataConfirmada.current === data.transaction_date ? null
      : perguntaDaData('da venda', data.transaction_date, () => { dataConfirmada.current = data.transaction_date; handleSubmit(withPrint); });
    if (pergunta) { perguntar(pergunta); return; }
    comImpressao.current = withPrint;
    if (precisaPerguntarAPrazo && aPrazoAceito.current !== faltaCentavos) {
      setPerguntaAPrazo(true);
      return;
    }
    if (props.pixNoCaixa && data.status === 'final' && pixCentavos > 0 && navigator.onLine !== false && pixConfirmado.current?.centavos !== pixCentavos) {
      setRecebendoPix(true);
      return;
    }

    // R9 (2026-05-28) — guard transaction_date drift +2h47.
    //
    // Cenário catalogado em session log 2026-05-27: Larissa salvou venda 18:00
    // mas DB gravou transaction_date=20:47 (+2h47 drift = tempo ficou na tela).
    // Root cause provável: input chega vazio no POST (user limpou o input, ou
    // toDatetimeLocal não casou formato AM/PM, ou state perdeu durante sub-views)
    // → SellPosController@store:435 fallback `\Carbon::now()` sobrescreve com
    // hora do MOMENTO do submit (não da abertura).
    //
    // Fix preventivo: validar transaction_date ANTES do POST. Se vazio/inválido,
    // re-aplica defaultDatetime (sempre válido do backend) + console.warn pra
    // rastreabilidade.
    const TX_DATE_RE = /^\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}/;
    if (!data.transaction_date || !TX_DATE_RE.test(data.transaction_date)) {
      console.warn(
        '[Sells/Create] transaction_date inválido no submit:',
        JSON.stringify(data.transaction_date),
        '— recuperando defaultDatetime:',
        JSON.stringify(props.defaultDatetime),
      );
      setData('transaction_date', props.defaultDatetime);
    }

    // Transform: mapeia state UX-friendly do React pra payload que SellPosController@store
    // espera (Blade legacy field names + flat shipping + is_direct_sale flag obrigatório).
    // Refs: SellPosController@store linhas 352-680 + sell/create.blade.php Form::* fields.
    const montar = (d: typeof data) => ({
      ...d,
      // R9 anti-drift — fallback em camada de transform (defesa em profundidade).
      // Se setData acima não flushou ainda (race com Inertia post), garante valor.
      transaction_date:
        d.transaction_date && TX_DATE_RE.test(d.transaction_date)
          ? d.transaction_date
          : props.defaultDatetime,
      // Flag CRÍTICO: sem is_direct_sale=1, controller cai em cashRegister check (linha 364).
      is_direct_sale: 1,
      // Reparo é um TIPO de venda (decisão [W] 2026-10-01): aberto por ?sub_type=repair,
      // o envio carrega o tipo. Não muda valor nem estoque — ver subtipoVenda.ts.
      ...camposDeSubtipo(props.subType, d.bonificacao && !isPedido),
      bonificacao: undefined,
      // O estado aninhado não vai pro servidor; vão só os campos repair_* (UC-S05).
      reparo: undefined,
      ...(isReparo && props.repairPos
        ? camposDeReparo(
            d.reparo,
            itensDoChecklist(
              props.repairPos.checklistPadrao,
              props.repairPos.modelos.find((m) => m.id === d.reparo.repair_model_id),
            ),
          )
        : {}),
      // US-SELL-080 — origem da venda (ex.: fisio_pacote:12), já validada pelo servidor.
      ...camposDeOrigem(prefill),
      ...camposDoPedido(pedido, d.products),
      cupom_codigo: undefined,
      ...(props.pecaDeOutraLoja && d.products.some((p) => p.loja_saida_id) ? { saida_modo: saidaModo } : {}),
      ...camposDosDescontosDaLoja(descontosDaLoja, daLoja.conta),
      ...camposDosVales(vales, pagosComVale),
      ...camposDoCasco(props.balcaoDePecas?.casco, casco),
      ...(props.pixNoCaixa && pixConfirmado.current ? (pixConfirmado.current.id ? { pix_confirmado: pixConfirmado.current.id } : { pix_sem_confirmacao: 1 }) : {}),
      is_save_and_print: withPrint ? 1 : 0,
      // Rename pra Blade legacy convention. P-011: o crédito abatido vai como uma linha
      // "Adiantamento" na frente; o servidor baixa o saldo do cliente e recusa se passar dele.
      payment: (() => {
        const credito = linhaDoCredito(valorCreditoAbatido, d.payments[0]?.paid_on ?? '');
        return credito ? [credito, ...d.payments] : d.payments;
      })(),
      ...camposDoCrediario(!!props.crediario, d.status, crediario, totalPago, totalGeral, d.transaction_date, props.crediario?.maxParcelas),
      ...camposDePedidoDeVenda(props.subType),
      commission_agent: d.commission_agent_id,
      price_group: d.price_group_id,
      // P-026 — "50,5" → 50.5 (2 casas); vazio → null (segue cliente/empresa).
      sinal_minimo_pct: (() => {
        const t = String(d.sinal_minimo_pct ?? '').trim().replace(',', '.');
        if (t === '') return null;
        const n = Number(t);
        return Number.isFinite(n) ? Math.round(n * 100) / 100 : t;
      })(),
      sale_note: d.notes,
      additional_notes: d.notes,
      // Paridade Edit — nota interna equipe + assinatura recorrente (Blade legacy).
      staff_note: d.staff_note,
      ...(props.pedidoDoCliente ? { pedido_do_cliente: d.pedido_do_cliente } : {}),
      is_recurring: d.is_recurring ? 1 : 0,
      // Paridade Edit — endereço de cobrança ≠ entrega (Blade legacy).
      customer_secondary_address: d.customer_secondary_address,
      // Paridade Edit — documento anexo. Inertia auto-detecta File e usa
      // FormData só quando há anexo (caminho JSON comum intacto sem documento).
      // Backend: SellPosController@store:586 uploadFile($request,'sell_document').
      sell_document: d.sell_document,
      // Flatten shipping object pra campos top-level
      shipping_details: d.shipping.details,
      shipping_address: d.shipping.address,
      shipping_charges: d.shipping.cost,
      shipping_status: d.shipping.status,
      delivered_to: d.shipping.deliver_to,
      // Despesas adicionais (Blade: additional_expense_key_N + additional_expense_value_N)
      additional_expense_key_1: d.additional_expenses[0]?.key ?? '',
      additional_expense_value_1: d.additional_expenses[0]?.value ?? '',
      additional_expense_key_2: d.additional_expenses[1]?.key ?? '',
      additional_expense_value_2: d.additional_expenses[1]?.value ?? '',
      additional_expense_key_3: d.additional_expenses[2]?.key ?? '',
      additional_expense_value_3: d.additional_expenses[2]?.value ?? '',
      additional_expense_key_4: d.additional_expenses[3]?.key ?? '',
      additional_expense_value_4: d.additional_expenses[3]?.value ?? '',
      // Total calculado client-side (backend re-calcula via productUtil mas evita 422).
      // INCIDENTE 2026-06-05: desconto percentual gera total fracionado de 5 casas
      // (ex 204.99605). Enviar arredondado a 2 casas evita float "204.99605" que o
      // num_uf pt-BR do backend interpretava como milhar e inflava p/ 20.499.605.
      final_total: Math.round(totalGeral * 100) / 100,
      ...camposDoIcmsSt(props.icmsStNaVenda === true, icmsSt.valor),
      // Campos hidden Blade que controller espera
      default_price_group: d.price_group_id,
      // Products precisam de campos que ProductUtil acessa direto (Undefined array key
      // se faltar). Refs: app/Utils/ProductUtil.php:650 calculateInvoiceTotal +
      // TransactionUtil.php:297-394 createOrUpdateSellLines.
      products: d.products.map((p) => ({
        ...p,
        pede_serie: undefined, // só da tela
        preco_tabela: undefined, // só da tela
        saldo_visto: undefined, // só da tela
        ...camposDaFaixa(p),
        unit_price_inc_tax: p.unit_price, // sem tax separado por linha (tax via tax_rate_id pedido)
        item_tax: 0,
        tax_id: null,
        line_discount_type: p.discount_type ?? 'fixed',
        line_discount_amount: p.discount,
        // Paridade Edit — IMEI/serial opcional por linha (Blade legacy).
        imei_number: p.imei_number ?? '',
        // SellPosController:581 acessa $product['enable_stock'] direto. Se faltar,
        // Undefined array key. Defaults seguros: stock-managed e single-type.
        // Idealmente search API retornaria isso por produto — TODO US-SELL-PRODUCT-META.
        enable_stock: 1,
        product_type: 'single',
        ...camposDaLinhaDoPedido(p),
      })),
    });
    transform((d) => (d.sell_document ? numerosDoFormulario(montar(d)) : montar(d))); // UC-VALC-09
    // UC-VLOJ-368 — com a chave ligada, cada venda leva uma chave própria: se a rede cair no meio, a fila reenvia a
    // mesma e o servidor não grava duas. Desligada, o caminho é o de sempre.
    // UC-VLOJ-714: salvar de novo a mesma venda, depois de o servidor demorar, leva a mesma chave.
    ultimoEnvio.current = props.vendaSemInternet ? chaveDoEnvio(ultimoEnvio.current, JSON.stringify(montar(data))) : null;
    const uuid = ultimoEnvio.current?.uuid ?? null;
    const guardar = () => {
      const agora = fromDatetimeLocal(nowLocalIso());
      const payload = JSON.parse(JSON.stringify({ ...montar(data), transaction_date: data.transaction_date === props.defaultDatetime ? agora : data.transaction_date })) as Record<string, unknown>;
      const nao = impedimento(payload) ?? (props.pixNoCaixa && pixCentavos > 0 ? 'Sem internet o banco não confirma o Pix. Receba em dinheiro ou cartão.' : null);
      if (nao) { toast.error(nao, { duration: 8000 }); return; }
      const guardou = guardarVenda(chaveDaFila(business?.id ?? 0, auth?.user?.id ?? 0), {
        uuid: uuid ?? novoUuid(), vendidaEm: new Date().toISOString(), payload, cliente: data.contact_id === props.walkInCustomer.id ? props.walkInCustomer.name : 'Cliente cadastrado',
        total: Math.round(totalGeral * 100) / 100, pecas: data.products.reduce((n, x) => n + x.quantity, 0),
        horaAutomatica: data.transaction_date === props.defaultDatetime,
      });
      if (!guardou) { toast.error('Este navegador está sem espaço para guardar a venda. Anote e lance quando a internet voltar.', { duration: 10000 }); return; }
      apagarRascunho();
      toast.success('Venda guardada neste computador. Ela é enviada quando a internet voltar.', { duration: 8000 });
      props.onGuardada();
    };
    // POST /pos -> SellPosController@store (mesma rota do Blade legacy form em
    // sell/create.blade.php:58). SellController@store é stub vazio — toda a
    // lógica de criar Transaction + payments + estoque vive em SellPosController.
    // UC-VLOJ-803 — o rascunho sai ANTES do envio e volta se não gravou. Depois de gravar, a volta pode ser uma carga de página
    // inteira (sistema recém-publicado, tela antiga): o `onSuccess` não roda, e a venda já gravada era oferecida de novo.
    // Saindo da página com o envio no ar, ninguém sabe se gravou: quem responde é o aviso da volta (UC-S22).
    const naoGravou = () => { if (saindoDaPagina.current) return; enviandoVenda.current = false; esquecerEnvio(); gravarRascunho(); };
    const enviar = () => { enviandoVenda.current = true; apagarRascunho(); lembrarEnvio(); post('/pos', {
      preserveScroll: true,
      onNetworkError: () => { naoGravou(); if (uuid) { guardar(); return false; } },
      onHttpException: naoGravou,
      onCancel: naoGravou,
      // Sessão vencida leva ao login, e plano no limite volta para esta tela: a venda não gravou.
      onSuccess: (page) => { esquecerEnvio(); if (page?.component?.startsWith('Site/Login') || page?.component === 'Sells/Create') naoGravou(); },
      onError: (errs) => {
        naoGravou();
        // Venda BLOQUEADA pelo store (limite de crédito, estoque/compra, etc).
        // O backend retorna back()->withErrors(['venda' => msg]) em vez de
        // redirecionar pra lista — assim o carrinho fica intacto e o operador
        // corrige sem perder a venda. Mostramos o motivo em toast (8s).
        if (errs.venda) {
          toast.error(errs.venda, { id: 'venda-recusada', duration: 8000 });
        }
        // Erro POR ITEM (estoque/compra: chave 'item.{variation_id}') → rola
        // pra seção de Produtos, onde a linha já fica contornada em vermelho.
        const hasItemError = Object.keys(errs).some((k) => k.startsWith('item.'));
        if (hasItemError) {
          document.getElementById('sec-produtos')?.scrollIntoView({ behavior: 'smooth' });
          return;
        }
        // Senão, rola pro topo da primeira seção com erro pra Wagner ver feedback.
        const firstErrorKey = Object.keys(errs)[0];
        if (firstErrorKey) {
          const sectionMap: Record<string, string> = {
            location_id: 'sec-dados',
            contact_id: 'sec-dados',
            transaction_date: 'sec-dados',
            products: 'sec-produtos',
            payments: 'sec-pagamento',
            invoice_no: 'sec-mais-opcoes',
          };
          const section = sectionMap[firstErrorKey] ?? 'sec-dados';
          document.getElementById(section)?.scrollIntoView({ behavior: 'smooth' });
        }
      },
    }); };
    if (!uuid) { enviar(); return; }
    if (conferindoRede.current) return;
    conferindoRede.current = true;
    // Data que a pessoa não mexeu vai com a hora de agora, pelo relógio do servidor (UC-VLOJ-821); a escolhida fica.
    transform((d) => { const v = montar(d); return { ...v, envio_uuid: uuid, data_automatica: v.transaction_date === props.defaultDatetime }; });
    void temInternet().then((rede) => {
      const { ok, lento } = rede;
      conferindoRede.current = false;
      if (sessaoDeOutro(rede, chaveDaFila(business?.id ?? 0, auth?.user?.id ?? 0))) {
        toast.error('Outra pessoa entrou no sistema neste computador. Esta venda não foi salva: entre com o seu usuário, ou atualize a página para vender com o dela.', { duration: 10000 });
        return;
      }
      if (!ok) { guardar(); return; }
      if (lento) toast.info('O servidor está demorando. A venda está sendo salva: espere a confirmação.', { duration: 8000 });
      enviar();
    });
  };

  // Cmd+Enter / Ctrl+Enter salva o que está na tela (UC-S30).
  useAtalhoGravar(() => handleSubmit(), canSubmit);

  // US-SELL-007 — Esc top-level: blur active element (sair de input/select/textarea).
  // Autocompletes (ProductSearch, CustomerSearch) já têm Esc próprio em _components/.
  useEffect(() => {
    const onEsc = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        const active = document.activeElement as HTMLElement | null;
        if (active && typeof active.blur === 'function' && active !== document.body) {
          active.blur();
        }
      }
    };
    window.addEventListener('keydown', onEsc);
    return () => window.removeEventListener('keydown', onEsc);
  }, []);

  // US-SELL-007 — Atalho `/` top-level: foca busca de produto (canon Cockpit list/form).
  // PR-FIX-2 audit 2026-05-15 — elimina débito "em breve" do empty state e cumpre
  // promessa do charter §UX Targets. Não dispara quando user está digitando em
  // input/textarea/select/contentEditable (evita roubar `/` em campo de busca/notas).
  useEffect(() => {
    const onSlash = (e: KeyboardEvent) => {
      if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
      const active = document.activeElement as HTMLElement | null;
      const tag = active?.tagName.toLowerCase();
      if (
        tag === 'input' ||
        tag === 'textarea' ||
        tag === 'select' ||
        active?.isContentEditable
      ) {
        return;
      }
      e.preventDefault();
      const input = productSearchRef.current?.querySelector<HTMLInputElement>(
        'input[type="search"]',
      );
      input?.focus();
    };
    window.addEventListener('keydown', onSlash);
    return () => window.removeEventListener('keydown', onSlash);
  }, []);

  // US-SELL-010 — Auto-open <details> "Mais opções" quando erro está em campo colapsado.
  // Larissa scrola pro erro mas a seção fica fechada — sem isso ela não acha o campo.
  // Detectado pelo design-arte agent 2026-05-13 como maior gap UX restante.
  useEffect(() => {
    const errKeys = Object.keys(errors);
    if (errKeys.length === 0) return;
    const hasCollapsedError = errKeys.some((k) => COLLAPSED_FIELD_KEYS.includes(k));
    if (hasCollapsedError && !advancedOpen) {
      setAdvancedOpen(true);
      try {
        localStorage.setItem(ADVANCED_OPEN_KEY, 'true');
      } catch {
        // ignore
      }
    }
  }, [errors, advancedOpen]);

  // US-SELL-007 — Auto-save draft localStorage debounced 500ms.
  // STORAGE_KEY com business_id + user_id (Tier 0 multi-tenant ADR 0093).
  // Larissa atende telefone no meio — não pode perder rascunho ao F5.
  const draftKey = useMemo(() => {
    const bizId = business?.id;
    const userId = auth?.user?.id;
    if (!bizId || !userId) return null;
    // UC-S07 — venda da OS não usa rascunho: recuperar outra venda por cima da OS misturaria
    // carrinho e cliente de origens diferentes.
    if (osOrigem) return null;
    // US-SELL-080 — idem para a venda aberta por link com cliente/produto.
    if (temPrefill(prefill)) return null;
    // UC-S17 — o rascunho é de venda: recuperado no pedido, traria pagamento e situação de venda.
    if (isPedido) return null;
    return `oimpresso.sells.create.draft.${bizId}.${userId}`;
  }, [auth, business, osOrigem, prefill, isPedido]);

  // Recover ao montar (apenas 1x). Pergunta antes — Larissa pode ter terminado em outro tab.
  // Wagner 2026-05-27 HOTFIX: substituído window.confirm() nativo (botões cinza do browser,
  // destoa do resto da UI) por AlertDialog shadcn estilizado. Smoke prod 2026-05-27 (Larissa
  // achou estranho — UI inconsistente). Mantém mesma semântica: OK→recupera, Cancelar→descarta.
  const recoveredRef = useRef(false);
  const [draftRecover, setDraftRecover] = useState<{ data: typeof data; savedAt: number; dataAutomatica?: boolean } | null>(null);
  // 2026-06-04 (Wagner) — Cancelar com confirmação: se há venda montada
  // (produtos ou notas), pede confirmação antes de sair pra não perder tudo
  // num clique acidental. Carrinho vazio sai direto (sem fricção).
  const [cancelConfirm, setCancelConfirm] = useState(false);
  useEffect(() => {
    if (!draftKey || recoveredRef.current) return;
    recoveredRef.current = true;
    try {
      const raw = localStorage.getItem(draftKey);
      if (!raw) return;
      const parsed = JSON.parse(raw) as { data: typeof data; savedAt: number; dataAutomatica?: boolean };
      if (!parsed?.savedAt || Date.now() - parsed.savedAt > DRAFT_TTL_MS) {
        localStorage.removeItem(draftKey);
        return;
      }
      setDraftRecover({ data: parsed.data, savedAt: parsed.savedAt, dataAutomatica: parsed.dataAutomatica });
    } catch {
      // Draft corrompido — descartar silenciosamente.
      try {
        localStorage.removeItem(draftKey);
      } catch {
        // ignore
      }
    }
     
  }, [draftKey]);

  const handleDraftRecover = () => {
    // Draft não guarda File — restaura preservando sell_document=null.
    // Rascunho anterior ao UC-S05 não tem `reparo` (a chave do draft é a mesma pra venda
    // comum e reparo) — sem o fallback, a seção Reparo leria undefined.
    porNaTela(draftRecover);
    setDraftRecover(null);
  };

  const porNaTela = (guardado: typeof draftRecover) => {
    if (guardado) {
      setData({
        ...guardado.data,
        // A data que ninguém escolheu não é a do dia do rascunho (UC-VLOJ-821).
        ...(props.vendaSemInternet && guardado.dataAutomatica ? { transaction_date: props.defaultDatetime } : {}),
        // Spread sobre o inicial: rascunho da onda 2 não tem checklist/senha/padrão (UC-S06).
        reparo: { ...reparoInicial(props.repairPos?.defaultStatusId), ...(guardado.data.reparo ?? {}) },
        sell_document: null,
      });
      setLinhaAutomatica(null); // o valor recuperado fica como estava
    }
  };

  const handleDraftDiscard = () => {
    apagarRascunho();
    setDraftRecover(null);
  };

  // Cancelar: confirma se há trabalho a perder (produtos ou notas), senão sai direto.
  const handleCancelClick = () => {
    if (data.products.length > 0 || (data.notes ?? '').trim() !== '') {
      setCancelConfirm(true);
      return;
    }
    router.visit('/sells');
  };

  // UC-S22 — atualizou a página com a venda sendo salva. A volta vinha vazia e calada, e a pessoa fazia a venda de novo.
  const chaveDoEnvioNoAr = draftKey ? `${draftKey}.enviando` : null;
  const saindoDaPagina = useRef(false);
  const [envioCortado, setEnvioCortado] = useState<{ data: typeof data; savedAt: number; dataAutomatica?: boolean; total: number; perguntado?: boolean } | null>(null);
  const lembrarEnvio = () => {
    if (!chaveDoEnvioNoAr) return;
    try {
      const { sell_document: _file, ...semArquivo } = data;
      localStorage.setItem(chaveDoEnvioNoAr, JSON.stringify({ data: semArquivo, savedAt: Date.now(), dataAutomatica: data.transaction_date === props.defaultDatetime, total: Math.round(totalGeral * 100) / 100 }));
    } catch { /* navegador sem espaço: fica sem o aviso */ }
  };
  const esquecerEnvio = () => {
    if (!chaveDoEnvioNoAr) return;
    try { localStorage.removeItem(chaveDoEnvioNoAr); } catch { /* ignore */ }
  };
  useEffect(() => {
    const aoSair = () => { saindoDaPagina.current = true; };
    const aoVoltar = () => { saindoDaPagina.current = false; };
    window.addEventListener('pagehide', aoSair);
    window.addEventListener('pageshow', aoVoltar);
    return () => { window.removeEventListener('pagehide', aoSair); window.removeEventListener('pageshow', aoVoltar); };
  }, []);
  useEffect(() => {
    if (!chaveDoEnvioNoAr) return;
    try {
      const cru = localStorage.getItem(chaveDoEnvioNoAr);
      if (!cru) return;
      const navegacao = performance.getEntriesByType?.('navigation')[0] as PerformanceNavigationTiming | undefined;
      const envio = JSON.parse(cru) as NonNullable<typeof envioCortado>;
      // Só quem atualizou a página, e logo em seguida. Gravada com carga inteira da lista, a venda não passa por aqui.
      // Depois de perguntado, o registro fica até a pessoa responder: ir olhar a lista não joga fora o que ela digitou.
      const idade = Date.now() - envio.savedAt;
      if (envio.perguntado ? idade < DRAFT_TTL_MS : navegacao?.type === 'reload' && idade < 10 * 60_000) {
        setEnvioCortado(envio);
        localStorage.setItem(chaveDoEnvioNoAr, JSON.stringify({ ...envio, perguntado: true }));
      } else {
        localStorage.removeItem(chaveDoEnvioNoAr);
      }
    } catch { /* registro estragado: fica sem o aviso */ }
  }, [chaveDoEnvioNoAr]);

  const responderEnvio = (recuperar: boolean) => {
    if (recuperar) porNaTela(envioCortado);
    setEnvioCortado(null);
    esquecerEnvio();
  };
  const conferirNaLista = () => router.visit('/sells'); // o aviso e o que foi digitado esperam a volta

  const enviandoVenda = useRef(false);
  const gravarRascunho = () => {
    if (!draftKey) return;
    try {
      // File (sell_document) não serializa em JSON — exclui do draft.
      const { sell_document: _file, ...draftData } = data;
      localStorage.setItem(draftKey, JSON.stringify({ data: draftData, savedAt: Date.now(), dataAutomatica: data.transaction_date === props.defaultDatetime }));
    } catch {
      // localStorage quota / incognito — silencioso.
    }
  };
  const apagarRascunho = () => {
    if (!draftKey) return;
    try { localStorage.removeItem(draftKey); } catch { /* ignore */ }
  };

  // Auto-save debounced 500ms quando data mudar. Só quando muda: gravar a tela recém-aberta punha uma venda vazia por cima do
  // rascunho que a pergunta ainda estava oferecendo (UC-VLOJ-803).
  const aoAbrir = useRef(data);
  useEffect(() => {
    if (!draftKey || !recoveredRef.current || data === aoAbrir.current) return;
    const t = setTimeout(() => { if (!enviandoVenda.current) gravarRascunho(); }, 500);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- gravarRascunho lê o data desta renderização
  }, [data, draftKey]);

  // postMessage: recebe contato criado na aba de cadastro (/contacts/create-page).
  const [forcedCustomer, setForcedCustomer] = useState<CustomerSearchResult | null>(null);

  // UC-S07 — o cliente da OS entra pelo MESMO caminho de quando o operador o escolhe:
  // contato, prazo, endereço e — se o cliente tiver grupo de preço — a reprecificação.
  useEffect(() => {
    // US-SELL-080 — o cliente do link entra pelo mesmo caminho; avisos do que foi ignorado.
    prefill?.avisos?.forEach((aviso) => toast.warning(aviso));
    const clienteInicial = osOrigem?.cliente ?? prefill?.cliente ?? null;
    if (!clienteInicial) return;
    // O cliente vai INTEIRO para a busca: ela chama `handleCustomerSelect` de novo ao recebê-lo, e só
    // com id e nome o crédito dele (UC-SADI-02) e o sinal voltavam a zero logo depois de abrir.
    handleCustomerSelect(clienteInicial as unknown as CustomerSearchResult);
    setForcedCustomer(clienteInicial as unknown as CustomerSearchResult);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  useEffect(() => {
    const handler = (event: MessageEvent) => {
      if (event.data?.type === 'contact_created' && event.data?.contact) {
        const c = event.data.contact as { id: number; name: string };
        setData('contact_id', c.id);
        setForcedCustomer({ id: c.id, text: c.name });
      }
    };
    window.addEventListener('message', handler);
    return () => window.removeEventListener('message', handler);
  }, []);

  // Smooth scroll pra seção quando user clica numa aba.
  const scrollToSection = (id: string) => {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  // Scroll-spy: detecta qual aba está visível e marca como ativa (pattern Cockpit canon).
  // Ref: Pages/Forja/Board/DetailSheet.tsx — abas com border-b-2 border-primary -mb-px no estado ativo.
  const sectionIds = ['sec-dados', 'sec-reparo', 'sec-produtos', 'sec-pagamento', 'sec-resumo', 'sec-mais-opcoes'];
  const [activeSection, setActiveSection] = useState<string>('sec-dados');
  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        // Pega entries visíveis ordenadas por position no DOM. Top entry vence.
        const visible = entries
          .filter((e) => e.isIntersecting)
          .map((e) => e.target.id);
        if (visible.length > 0) {
          // Mantém a primeira seção (mais ao topo) como "ativa".
          const first = sectionIds.find((id) => visible.includes(id));
          if (first) setActiveSection(first);
        }
      },
      { rootMargin: '-128px 0px -50% 0px', threshold: 0 },
    );
    sectionIds.forEach((id) => {
      const el = document.getElementById(id);
      if (el) observer.observe(el);
    });
    return () => observer.disconnect();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return (
    <div className="flex-1 bg-muted/30 flex flex-col">
      {perguntaAberta}
      {props.vendaSemInternet && <FilaSemInternet empresa={business?.id ?? 0} pessoa={auth?.user?.id ?? 0} versao={props.versao} />}
      {/* Header sticky no topo + abas seção (pattern Office/OS canon) */}
      <div className="sticky top-0 z-30 bg-background/95 backdrop-blur border-b border-border">
        <div className="container mx-auto px-8 pt-6 pb-3 max-w-7xl">
          <div className="flex items-start gap-4">
            <div className="flex-1 min-w-0">
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                {isPedido ? 'Adicionar pedido de venda' : 'Adicionar venda'}
              </h1>
              <p className="text-sm text-muted-foreground mt-1 leading-relaxed">
                {isPedido ? 'O pedido não baixa estoque nem gera conta a receber. Isso acontece quando ele vira venda.' : 'Registre uma venda completa — cliente, produtos, pagamento e frete.'}
              </p>
            </div>
          </div>

          {/* Filter pills — pattern Cockpit canon (rounded-full + counter, ref exemplo OS Officeimpresso) */}
          <nav
            className="flex items-center gap-2 mt-4 flex-wrap"
            aria-label="Seções do cadastro"
          >
            {[
              { id: 'sec-dados', label: 'Dados', icon: FileText, count: undefined as number | undefined },
              ...(isReparo ? [{ id: 'sec-reparo', label: 'Reparo', icon: Wrench, count: undefined as number | undefined }] : []),
              { id: 'sec-produtos', label: 'Produtos', icon: Package, count: itensCount > 0 ? itensCount : undefined },
              // Desconto (card Resumo) antes do Pagamento — aplica desconto e vê o total
              // correto ANTES de lançar a parte financeira (Wagner 2026-06-18).
              { id: 'sec-resumo', label: 'Resumo', icon: Receipt, count: undefined },
              ...(isPedido ? [] : [{ id: 'sec-pagamento', label: 'Pagamento', icon: CreditCard, count: undefined as number | undefined }]),
              { id: 'sec-mais-opcoes', label: 'Mais opções', icon: Settings2, count: undefined },
            ].map((tab) => {
              const isActive = activeSection === tab.id;
              const Icon = tab.icon;
              return (
                <Button
                  key={tab.id}
                  type="button"
                  variant={isActive ? 'default' : 'ghost'}
                  size="sm"
                  onClick={() => scrollToSection(tab.id)}
                  className="rounded-full text-xs"
                  aria-current={isActive ? 'true' : undefined}
                >
                  <Icon size={13} />
                  {tab.label}
                  {tab.count !== undefined && tab.count > 0 && (
                    <span
                      className={
                        'ml-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] tabular-nums ' +
                        (isActive ? 'bg-primary-foreground/20' : 'bg-background border border-border')
                      }
                    >
                      {tab.count.toLocaleString('pt-BR', { maximumFractionDigits: 4 })}
                    </span>
                  )}
                </Button>
              );
            })}
          </nav>
        </div>
      </div>

      <div className="container mx-auto py-6 px-8 space-y-6 max-w-7xl flex-1">

      {/* KPI cards — 4 cards GIGANTES, value text-3xl, label uppercase tracking-widest. Estado da arte. */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
          <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">
            Itens
          </div>
          <div className="text-4xl font-semibold tabular-nums text-foreground mt-3">
            {itensCount.toLocaleString('pt-BR', { maximumFractionDigits: 4 })}
          </div>
        </div>
        <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
          <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">
            {isPedido ? 'Total do pedido' : 'Total venda'}
          </div>
          <div className="text-3xl font-semibold tabular-nums text-foreground mt-3">
            {formatBRL(totalGeral)}
          </div>
        </div>
        {!isPedido && (<>
        <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
          <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">
            Pago
          </div>
          <div className="text-3xl font-semibold tabular-nums text-foreground mt-3">
            {formatBRL(totalPago)}
          </div>
        </div>
        {/*
          G1 (tela-venda-arte 2026-05-31) — board flagou "cor crua" aqui, mas
          AVALIADO e MANTIDO de propósito: amber/blue/emerald é SEMÂNTICA DE STATUS
          de pagamento (falta / troco / exato). O projeto mantém cores de status
          intocadas por convenção (resources/css/cowork-payment-gateway-bundle.css:12)
          e o charter lista "tone semântico" como Goal. Tokenizar (--success/--warning)
          é decisão de fundações DS-v3 (ADR), não cleanup desta tela.
          2026-12-07 — os tokens de status já existem nas fundações (--color-warning-soft,
          --color-info-soft, --color-success-soft; usados no SaleSheet e no indicador "exato"
          desta tela). A semântica falta/troco/exato fica igual; muda só a origem da cor
          (token em vez de paleta crua). Mudança visual: entra no pacote de aprovação [W].
        */}
        <div
          className={
            'rounded-lg border p-6 shadow-sm ' +
            (totalGeral === 0
              ? 'border-border bg-background'
              : pagamentoStatus === 'falta'
                ? 'border-warning/20 bg-warning-soft'
                : pagamentoStatus === 'troco'
                  ? 'border-info/20 bg-info-soft'
                  : 'border-success/20 bg-success-soft')
          }
        >
          <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">
            Status pgto
          </div>
          <div
            className={
              'text-2xl max-sm:text-lg font-semibold tabular-nums mt-3 ' +
              (totalGeral === 0
                ? 'text-foreground/70'
                : pagamentoStatus === 'falta'
                  ? 'text-warning-fg'
                  : pagamentoStatus === 'troco'
                    ? 'text-info-fg'
                    : 'text-success')
            }
          >
            {totalGeral === 0
              ? 'Aguardando'
              : pagamentoStatus === 'falta'
                ? `Falta ${formatBRL(Math.abs(saldoPagamento))}`
                : pagamentoStatus === 'troco'
                  ? `Troco ${formatBRL(saldoPagamento)}`
                  : 'Confere ✓'}
          </div>
        </div>
        </>)}
      </div>

      {/* Conteúdo das seções — espaçamento generoso */}
      <div className="space-y-6">

      {envioCortado && (
        <Alert data-contract="envio-cortado">
          <AlertTriangle aria-hidden />
          <AlertTitle className="line-clamp-none">A página foi atualizada enquanto a venda de {formatBRL(envioCortado.total)} era salva</AlertTitle>
          <AlertDescription>
            <p>Ela pode já estar gravada. Confira na lista de vendas antes de fazer de novo: este aviso espera você voltar.</p>
            <Inline gap={2} wrap className="mt-2">
              <Button type="button" size="sm" onClick={conferirNaLista}>Ver as vendas</Button>
              <Button type="button" size="sm" variant="outline" onClick={() => responderEnvio(true)}>Não está lá, recuperar</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => responderEnvio(false)}>Já está gravada</Button>
            </Inline>
          </AlertDescription>
        </Alert>
      )}

      {/* Linha 1: Cliente + Data + Status + Local — 4 campos sempre visíveis */}
      <Card id="sec-dados" className="shadow-sm bg-background border-border scroll-mt-32">
        <CardHeader>
          <CardTitle className="text-base">Dados da venda</CardTitle>
        </CardHeader>
        <CardContent className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="space-y-1.5">
            <Label htmlFor="contact_id">Cliente</Label>
            <CustomerSearchAutocomplete
              defaultName={props.walkInCustomer.name}
              onSelect={handleCustomerSelect}
              onClear={handleCustomerClear}
              forcedValue={forcedCustomer}
              podeCadastrar={props.permissions.criarCliente !== false}
            />
            <p className="text-xs text-muted-foreground">
              Digite duas letras do nome ou do telefone. Limpe para voltar ao cliente padrão.
            </p>
            <FieldError message={errors.contact_id as string | undefined} />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="transaction_date">Data da venda</Label>
            <Input
              id="transaction_date"
              type="datetime-local"
              value={toDatetimeLocal(data.transaction_date) || nowLocalIso()}
              onChange={(e) => setData('transaction_date', fromDatetimeLocal(e.target.value))}
            />
            <FieldError message={errors.transaction_date as string | undefined} />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="status">Status</Label>
            <Select
              value={data.status}
              onValueChange={(v) => setData('status', v as typeof data.status)}
              disabled={isPedido}
            >
              <SelectTrigger id="status">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {isPedido && <SelectItem value="ordered">Pedido</SelectItem>}
                <SelectItem value="final">Final</SelectItem>
                <SelectItem value="draft">Rascunho</SelectItem>
                <SelectItem value="quotation">Orçamento</SelectItem>
                <SelectItem value="proforma">Pró-forma</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="location_id">Loja</Label>
            <Select
              value={data.location_id ? String(data.location_id) : ''}
              onValueChange={(v) => handleLocationChange(v ? Number(v) : null)}
            >
              {/* Nome comprido fica numa linha, cortado com reticências: em duas ele saía do campo. */}
              <SelectTrigger id="location_id" className="[&>[data-slot=select-value]]:truncate">
                <SelectValue placeholder="Selecionar loja" />
              </SelectTrigger>
              <SelectContent>
                {dropdownEntries(props.businessLocations).map(([id, name]) => (
                  <SelectItem key={id} value={id}>
                    {name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError message={errors.location_id as string | undefined} />
          </div>

          {/* ADR 0251 — Veículo na venda direta de oficina. Só aparece quando
              OficinaAuto habilitado pro business (vestuário/ROTA LIVRE não vê).
              Consome contact.vehicles[]; plaquinha Mercosul reusada do OficinaAuto. */}
          {hasOficinaAuto && (
            <div className="space-y-2 md:col-span-2 lg:col-span-4">
              <Label className="flex items-center gap-2">
                <Truck className="h-4 w-4 text-muted-foreground" />
                Veículo
                {data.vehicle_id !== null && (
                  <span className="rounded bg-primary/10 px-1.5 text-[10px] font-medium text-primary">
                    selecionado
                  </span>
                )}
              </Label>

              {data.contact_id !== props.walkInCustomer.id ? (
                <div className="flex flex-wrap items-center gap-2">
                  {customerVehicles.map((v) => {
                    const selected = data.vehicle_id === v.id;
                    const typeLabel = (props.vehicleTypes ?? {})[v.vehicle_type ?? ''] ?? v.vehicle_type ?? '';
                    return (
                      <button
                        key={v.id}
                        type="button"
                        onClick={() => setData('vehicle_id', selected ? null : v.id)}
                        aria-pressed={selected}
                        className={
                          'flex items-center gap-2 rounded-md border p-2 text-left transition-colors ' +
                          (selected
                            ? 'border-primary bg-primary/5 ring-1 ring-primary'
                            : 'border-border hover:bg-muted/50')
                        }
                      >
                        <MercosulPlate plate={v.plate} size="sm" />
                        {v.secondary_plate && <MercosulPlate plate={v.secondary_plate} size="sm" />}
                        {typeLabel && (
                          <span className="text-xs text-muted-foreground pr-1">{typeLabel}</span>
                        )}
                      </button>
                    );
                  })}

                  <button
                    type="button"
                    onClick={() => setQuickAddVehicleOpen(true)}
                    className="flex items-center gap-1.5 rounded-md border border-dashed border-border p-2 text-sm text-muted-foreground transition-colors hover:bg-muted/50"
                  >
                    <Plus className="h-4 w-4" />
                    Cadastrar veículo
                  </button>
                </div>
              ) : (
                <p className="text-xs text-muted-foreground">
                  Selecione o cliente pra escolher ou cadastrar o veículo do atendimento.
                </p>
              )}

              {data.contact_id !== props.walkInCustomer.id && customerVehicles.length === 0 && (
                <p className="text-xs text-muted-foreground">
                  Cliente sem veículo cadastrado — use <b>Cadastrar veículo</b>.
                </p>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      {/* UC-S05 — seção Reparo, só na venda aberta como reparo. */}
      {isReparo && props.repairPos && (
        <ReparoSection
          opcoes={props.repairPos}
          valor={data.reparo}
          onChange={(r) => setData('reparo', r)}
        />
      )}

      {/* Bloco produtos — busca + tabela editável (US-SELL-005) */}
      <Card id="sec-produtos" className="shadow-sm bg-background border-border scroll-mt-32">
        <CardHeader>
          <CardTitle className="text-base">Produtos</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <div ref={productSearchRef}>
            <ProductSearchAutocomplete
              locationId={data.location_id}
              priceGroupId={data.price_group_id}
              contactId={precoDaLoja?.promocaoNoCaixa ? data.contact_id : null}
              onSelect={handleAddProduct}
              nomesDosCampos={props.nomesDosCampos}
            />
          </div>
          {props.pedidoPorGrade && (
            <PedidoPorGrade
              faixas={faixasDaGrade}
              loja={data.location_id}
              tabela={data.price_group_id}
              cliente={data.contact_id}
              linhas={data.products}
              finalizada={data.status === 'final'}
              onConfirmar={(produto, novas) => setData('products', [
                ...data.products.filter((l) => l.product_id !== produto),
                ...novas.map((n) => ({ ...n, discount: 0, discount_type: 'fixed' as const, imei_number: '' })),
              ])}
            />
          )}
          {props.balcaoDePecas && (
            <BalcaoDePecas ligado={props.balcaoDePecas} loja={data.location_id} tabela={data.price_group_id} cliente={data.contact_id || null} linhas={data.products} onAdicionar={handleAddProduct} />
          )}

          {data.products.length === 0 ? (
            <EmptyState
              icon="package"
              title="Nenhum produto adicionado"
              description="Use a busca acima ou aperte / pra focar."
              action={
                <Button variant="outline" size="sm" onClick={focusProductSearch}>
                  Buscar produto
                </Button>
              }
            />
          ) : (
            <>
            {/* No celular a tabela rola para o lado e levaria o motivo junto. */}
            {data.products.map((p, idx) => {
              const motivo = motivoDoItem(p);
              return motivo ? (
                <p key={`motivo-${p.variation_id}-${idx}`} className="mb-2 text-xs font-medium text-destructive md:hidden">
                  {p.name}: {motivo}
                </p>
              ) : null;
            })}
            <div className="overflow-x-auto rounded-md border border-border">
              <table className={cn('w-full text-sm', itensNoCelular.tabela)}>
                <thead className={cn('bg-muted/50', itensNoCelular.cabecalho)}>
                  <tr className="text-left text-xs font-medium text-muted-foreground">
                    <th className="px-3 py-2">Produto</th>
                    <th className="px-3 py-2 w-24">Qtd.</th>
                    <th className="px-3 py-2 w-32">Preço unit.</th>
                    <th className="px-3 py-2 w-32">Desconto</th>
                    <th className="px-3 py-2 w-32 text-right">Subtotal</th>
                    <th className="px-3 py-2 w-12"></th>
                  </tr>
                </thead>
                <tbody className={cn('divide-y divide-border', itensNoCelular.corpo)}>
                  {data.products.map((p, idx) => {
                    const lineSubtotal = Math.max(
                      p.quantity * p.unit_price - lineDiscountValue(p),
                      0,
                    );
                    // Erro POR ITEM vindo do backend (estoque/compra insuficiente):
                    // contorna a linha exata + mostra o motivo embaixo do produto,
                    // em vez de só um aviso genérico no topo. 2026-06-04 (Wagner).
                    const itemError = motivoDoItem(p);
                    return (
                      <tr
                        key={`${p.product_id}-${p.variation_id}-${idx}`}
                        className={cn(itensNoCelular.linha, itemError && 'bg-destructive/5')}
                      >
                        <td
                          className={cn('min-w-40 px-3 py-2 align-top', itensNoCelular.produto, itemError && 'border-l-2 border-destructive max-sm:pl-2')}
                        >
                          <div className="font-medium text-foreground">
                            {p.name}
                            {p.variation && <> — <span className="text-muted-foreground">{p.variation}</span></>}
                          </div>
                          <div className="text-xs text-muted-foreground">SKU {p.sku}</div>
                          {/* IMEI/serial por linha: só no produto que controla série, ou na venda que já tem um. */}
                          {(p.pede_serie || p.imei_number) && <Input
                            type="text"
                            value={p.imei_number ?? ''}
                            onChange={(e) => {
                              const next = [...data.products];
                              next[idx] = { ...next[idx], imei_number: e.target.value };
                              setData('products', next);
                            }}
                            placeholder="IMEI / nº série (opcional)"
                            className="mt-1 h-7 text-xs"
                            aria-label={`IMEI ou número de série de ${p.name}`}
                          />}
                          {props.pecaDeOutraLoja && data.status === 'final' && (
                            <SaidaDeOutraLoja
                              key={`${p.variation_id}-${data.location_id}`}
                              peca={p.variation ? `${p.name} ${p.variation}` : p.name}
                              variacao={p.variation_id ?? null}
                              loja={data.location_id}
                              quantidade={Number(p.quantity) || 0}
                              escolhida={p.loja_saida_id ?? null}
                              modo={saidaModo}
                              onEscolher={(id) => setData('products', data.products.map((row, i) => (i === idx ? { ...row, loja_saida_id: id } : row)))}
                              onModo={setSaidaModo}
                            />
                          )}
                          {!itemError && data.status === 'final' && !p.loja_saida_id && (
                            <AvisoSemSaldo
                              saldo={p.saldo_visto}
                              loja={data.location_id}
                              pedida={data.products.reduce((n, x) => (x.variation_id === p.variation_id && !x.loja_saida_id ? n + (Number(x.quantity) || 0) : n), 0)}
                            />
                          )}
                          {data.status === 'final' && !p.loja_saida_id && (
                            <AvisoPecaReservada
                              reserva={reservadas[String(p.variation_id)]}
                              pedida={data.products.reduce((n, x) => (x.variation_id === p.variation_id && !x.loja_saida_id ? n + (Number(x.quantity) || 0) : n), 0)}
                            />
                          )}
                          {itemError && (
                            <div className="mt-1 hidden items-start gap-1 text-xs font-medium text-destructive md:flex">
                              <AlertTriangle className="h-3.5 w-3.5 shrink-0 mt-px" />
                              <span>{itemError}</span>
                            </div>
                          )}
                        </td>
                        <td className={cn('px-3 py-2', itensNoCelular.quantidade)}>
                          {/* NumericInputPtBR — paridade Blade __read_number/__write_number.
                              Bug origem R$ [redacted Tier 0]k Larissa (2026-05-27): type=number+Number(...) virou parser pt-BR-safe. */}
                          <NumericInputPtBR
                            value={p.quantity}
                            onChange={(n) => handleProductChange(idx, 'quantity', n)}
                            // Produto por m² ou metro: 2,4 aparecia como "2" e a venda cobrava 2,4.
                            precision={casasDaQuantidade(p.quantity)}
                            aria-label={`Quantidade de ${p.name}`}
                            className="h-8 min-w-20 tabular-nums"
                          />
                        </td>
                        <td className={cn('px-3 py-2', itensNoCelular.preco)}>
                          <NumericInputPtBR
                            value={p.unit_price}
                            onChange={(n) => handleProductChange(idx, 'unit_price', n)}
                            precision={2}
                            disabled={!props.permissions.editPrice}
                            aria-label={`Preço unitário de ${p.name}`}
                            className="h-8 min-w-24 tabular-nums"
                          />
                        </td>
                        <td className={cn('px-3 py-2 max-sm:col-span-2', itensNoCelular.desconto)}>
                          {/* Paridade Edit — input desconto + toggle R$/% per-line. */}
                          <div className="flex items-center gap-1">
                            <NumericInputPtBR
                              value={p.discount}
                              onChange={(n) => handleProductChange(idx, 'discount', n)}
                              precision={2}
                              disabled={!props.permissions.editDiscount}
                              aria-label={`Desconto em ${p.name}`}
                              className="h-8 min-w-20 tabular-nums"
                            />
                            <Select
                              value={p.discount_type}
                              onValueChange={(v) =>
                                handleProductDiscountType(idx, v as 'fixed' | 'percentage')
                              }
                              disabled={!props.permissions.editDiscount}
                            >
                              <SelectTrigger
                                size="sm"
                                aria-label={`Tipo de desconto de ${p.name}: R$ ou %`}
                                className="h-8 w-14 text-xs"
                              >
                                <SelectValue />
                              </SelectTrigger>
                              <SelectContent>
                                <SelectItem value="fixed">R$</SelectItem>
                                <SelectItem value="percentage">%</SelectItem>
                              </SelectContent>
                            </Select>
                          </div>
                        </td>
                        <td className={cn('px-3 py-2 text-right tabular-nums font-medium text-foreground align-middle', itensNoCelular.subtotal)}>
                          {formatBRL(lineSubtotal)}
                        </td>
                        <td className={cn('px-3 py-2 text-right align-middle', itensNoCelular.remover)}>
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={() => handleRemoveProduct(idx)}
                            aria-label={`Remover ${p.name}`}
                            className="text-muted-foreground hover:text-destructive max-sm:size-11 pointer-coarse:size-11"
                          >
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
                <tfoot className={cn('bg-muted/30 border-t border-border', itensNoCelular.rodape)}>
                  <tr className={cn('text-sm', itensNoCelular.linhaDoRodape)}>
                    {/* Total de itens no próprio card — evita rolar até o KPI do topo (Wagner 2026-06-18). */}
                    <td className="px-3 py-2 text-muted-foreground tabular-nums">
                      {itensCount.toLocaleString('pt-BR', { maximumFractionDigits: 4 })} {itensCount === 1 ? 'item' : 'itens'}
                    </td>
                    <td colSpan={3} className="px-3 py-2 text-right font-medium text-foreground">
                      Subtotal
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums font-semibold text-foreground">
                      {formatBRL(subtotalProdutos)}
                    </td>
                    <td></td>
                  </tr>
                </tfoot>
              </table>
            </div>
            </>
          )}
        </CardContent>
      </Card>

      {/* Desconto inline + Notas — sempre visíveis (8 campos visíveis: 4 acima + 1 desconto + 1 nota + produtos + pagamentos) */}
      <Card id="sec-resumo" className="shadow-sm bg-background border-border scroll-mt-32">
        <CardHeader>
          <CardTitle className="text-base">Resumo</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="discount_type">Tipo de desconto</Label>
              <Select
                value={data.discount_type}
                onValueChange={(v) => {
                  const newType = v as typeof data.discount_type;
                  setData('discount_type', newType);
                  validateDiscount(newType, data.discount_amount);
                }}
              >
                <SelectTrigger id="discount_type">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="percentage">Porcentagem</SelectItem>
                  <SelectItem value="fixed">Valor fixo</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="discount_amount">
                Valor do desconto
                {maxDiscount != null && maxDiscount > 0 && (
                  <span className="ml-1 text-xs text-muted-foreground">(máx {maxDiscount}%)</span>
                )}
              </Label>
              <Input
                id="discount_amount"
                type="number"
                inputMode="decimal"
                step="0.01"
                value={data.discount_amount}
                onChange={(e) => {
                  const v = Number(e.target.value);
                  setData('discount_amount', v);
                  validateDiscount(data.discount_type, v);
                }}
                disabled={!props.permissions.editDiscount}
              />
              {discountError && <FieldError message={discountError} />}
              {!discountError && descontoPassaDoValor && <FieldError message={`O desconto é maior que o valor da venda (${formatBRL(descontoMaximo)}).`} />}
            </div>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="notes">Notas</Label>
            <Textarea
              id="notes"
              value={data.notes}
              onChange={(e) => setData('notes', e.target.value)}
              placeholder="Observações sobre a venda…"
              rows={3}
            />
          </div>

          {/* Despesas adicionais (embalagem, etiquetagem, etc) */}
          <details className="rounded-md border border-border">
            <summary className="cursor-pointer px-4 py-2.5 text-sm font-medium text-muted-foreground hover:text-foreground select-none">
              Despesas adicionais
              {additionalExpensesTotal > 0 && (
                <span className="ml-2 text-xs text-foreground tabular-nums">({formatBRL(additionalExpensesTotal)})</span>
              )}
            </summary>
            <div className="px-4 pb-4 pt-2 space-y-2 border-t border-border">
              {data.additional_expenses.map((exp, i) => (
                <div key={i} className="grid grid-cols-2 gap-2">
                  <Input
                    type="text"
                    value={exp.key}
                    onChange={(e) => {
                      const next = [...data.additional_expenses];
                      next[i] = { key: e.target.value, value: next[i]?.value ?? 0 };
                      setData('additional_expenses', next);
                    }}
                    placeholder={`Descrição ${i + 1}`}
                    className="text-sm"
                  />
                  <Input
                    type="number"
                    inputMode="decimal"
                    step="0.01"
                    min="0"
                    value={exp.value || ''}
                    onChange={(e) => {
                      const next = [...data.additional_expenses];
                      next[i] = { key: next[i]?.key ?? '', value: Number(e.target.value) };
                      setData('additional_expenses', next);
                    }}
                    placeholder="R$ 0,00"
                    className="text-sm tabular-nums"
                  />
                </div>
              ))}
            </div>
          </details>

          {props.pontosFidelidade && (
            <ResgatePontos
              config={props.pontosFidelidade}
              contactId={data.contact_id !== props.walkInCustomer.id ? data.contact_id : null}
              pontos={data.rp_redeemed}
              totalAntes={subtotalProdutos - daLoja.levePague - descontoPedido - daLoja.cupom}
              onChange={(pontos, valor) => {
                setData('rp_redeemed', pontos);
                setData('rp_redeemed_amount', valor);
              }}
            />
          )}

          {descontosDaLoja && (
            <CampoDoCupom
              props={descontosDaLoja}
              codigo={data.cupom_codigo ?? ''}
              conta={daLoja.conta}
              calculando={daLoja.calculando}
              finalizada={data.status === 'final'}
              onChange={(codigo) => setData('cupom_codigo', codigo)}
            />
          )}

          {/* Total consolidado */}
          <div className="rounded-md border border-border bg-muted/30 p-4 space-y-1.5 text-sm">
            <div className="flex justify-between text-muted-foreground">
              <span>Subtotal produtos</span>
              <span className="tabular-nums">{formatBRL(subtotalProdutos)}</span>
            </div>
            {descontosDaLoja && <LinhasDosDescontosDaLoja conta={daLoja.conta} erro={daLoja.erro} />}
            {descontoPedido > 0 && (
              <div className="flex justify-between text-muted-foreground">
                <span>
                  Desconto do pedido
                  {data.discount_type === 'percentage' && data.discount_amount > 0 && (
                    <span className="text-xs"> ({data.discount_amount}%)</span>
                  )}
                </span>
                <span className="tabular-nums">- {formatBRL(descontoPedido)}</span>
              </div>
            )}
            {Number(data.rp_redeemed_amount) > 0 && (
              <Inline gap={0} justify="between" className="text-muted-foreground">
                <span>Resgate de {props.pontosFidelidade?.nome.toLowerCase()} ({data.rp_redeemed})</span>
                <span className="tabular-nums">- {formatBRL(Number(data.rp_redeemed_amount))}</span>
              </Inline>
            )}
            {data.shipping.cost > 0 && (
              <div className="flex justify-between text-muted-foreground">
                <span>Frete</span>
                <span className="tabular-nums">+ {formatBRL(data.shipping.cost)}</span>
              </div>
            )}
            {additionalExpensesTotal > 0 && (
              <div className="flex justify-between text-muted-foreground">
                <span>Despesas adicionais</span>
                <span className="tabular-nums">+ {formatBRL(additionalExpensesTotal)}</span>
              </div>
            )}
            {impostoPedido > 0 && (
              <Inline gap={0} justify="between" className="text-muted-foreground">
                <span>{pedido?.imposto?.nome} do pedido {pedido?.numero}</span>
                <span className="tabular-nums">+ {formatBRL(impostoPedido)}</span>
              </Inline>
            )}
            <LinhaDoIcmsSt valor={icmsSt.valor} erro={icmsSt.erro} formatar={formatBRL} />
            <div className="flex justify-between border-t border-border pt-2 text-base font-semibold text-foreground">
              <span>Total geral</span>
              <span className="tabular-nums">{formatBRL(totalGeral)}</span>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Bloco pagamentos — split de pagamento + indicador saldo (US-SELL-006) */}
      {!isPedido && (
      <Card id="sec-pagamento" className="shadow-sm bg-background border-border scroll-mt-32">
        <CardHeader>
          <div className="flex items-center justify-between">
            <CardTitle className="text-base">Pagamento</CardTitle>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => handleAddPayment()}
            >
              <Plus className="h-4 w-4 mr-1" />
              Adicionar pagamento
            </Button>
          </div>
        </CardHeader>
        <CardContent className="space-y-3">
          {/* P-011 — crédito do cliente abatido sozinho; recusar é a exceção. */}
          {creditoCliente > 0 && (
            <Inline
              gap={3}
              justify="between"
              className="rounded-md border border-border bg-muted/40 p-3 text-sm"
              data-testid="credito-cliente-abatido"
            >
              <span>
                {usarCredito
                  ? `Crédito do cliente abatido: ${formatBRL(valorCreditoAbatido)} (de ${formatBRL(creditoCliente)})`
                  : `Crédito do cliente não usado nesta venda: ${formatBRL(creditoCliente)} disponível`}
              </span>
              <Button type="button" variant="outline" size="sm" onClick={() => setUsarCredito((u) => !u)}>
                {usarCredito ? 'Não usar o crédito' : 'Usar o crédito'}
              </Button>
            </Inline>
          )}
          {props.valePresente && (
            <ValesPresente vales={vales} pagos={pagosComVale} finalizada={data.status === 'final'} onChange={setVales} />
          )}
          {props.balcaoDePecas?.casco && <CascoNaVenda casco={casco} formas={props.paymentTypes} totalDaVenda={totalGeral} finalizada={data.status === 'final'} />}
          {data.payments.map((p, idx) => (
            <PaymentRow
              key={idx}
              payment={p}
              index={idx}
              paymentTypes={props.paymentTypes}
              accounts={props.accounts}
              defaultDatetime={props.defaultDatetime}
              onChange={handlePaymentChange}
              onRemove={handleRemovePayment}
              removable={data.payments.length > 1}
            />
          ))}

          {/* Indicador saldo de pagamento */}
          {totalGeral > 0 && (
            <div
              className={
                'rounded-md border p-3 text-sm flex flex-wrap items-center justify-between gap-3 ' +
                (pagamentoStatus === 'falta'
                  ? 'border-warning/20 bg-warning-soft text-warning-fg'
                  : pagamentoStatus === 'troco'
                    ? 'border-info/20 bg-info-soft text-info-fg'
                    : 'border-success/20 bg-success-soft text-success-fg')
              }
            >
              <div role="status" aria-live="polite">
                <div className="font-medium">
                  {pagamentoStatus === 'exato' && 'Total pago confere com a venda'}
                  {pagamentoStatus === 'falta' &&
                    `Falta ${formatBRL(Math.abs(saldoPagamento))} pra fechar`}
                  {pagamentoStatus === 'troco' &&
                    `Troco de ${formatBRL(saldoPagamento)}`}
                </div>
                <div className="text-xs text-muted-foreground">
                  Pago {formatBRL(totalPago)} · Total venda {formatBRL(totalGeral)}
                </div>
              </div>
              {/* UC-S09 — 1 clique paga o que falta no método escolhido (protótipo: vc-pay-grid). */}
              {pagamentoStatus === 'falta' && (
                <PagarRestanteEm
                  paymentTypes={props.paymentTypes}
                  restanteTexto={formatBRL(Math.abs(saldoPagamento))}
                  // UC-VLOJ-795: a linha que está em zero recebe o que falta; 2 casas antes do envio (Regra Mestre valor).
                  onEscolher={(m) => {
                    setLinhaAutomatica(linhaDoQueFalta(data.payments, faltaPagar));
                    setData('payments', porOQueFalta(data.payments, faltaPagar, m));
                  }}
                />
              )}
            </div>
          )}
          {props.crediario && data.status === 'final' && (
            <CrediarioParcelas
              maxParcelas={props.crediario.maxParcelas}
              clienteId={data.contact_id !== props.walkInCustomer.id ? data.contact_id : null}
              total={totalGeral}
              totalPago={totalPago}
              dataVenda={data.transaction_date}
              valor={crediario}
              onChange={setCrediario}
              formatBRL={formatBRL}
            />
          )}
        </CardContent>
      </Card>
      )}

      {/* Mais opções — 10 campos colapsáveis em <details> com persistência localStorage */}
      <details
        id="sec-mais-opcoes"
        open={advancedOpen}
        onToggle={handleAdvancedToggle}
        className="rounded-lg border border-border bg-card scroll-mt-32"
      >
        <summary className="cursor-pointer px-6 py-4 font-medium text-foreground hover:bg-muted/50 select-none">
          Mais opções (frete, fatura, comissão, prazo)
        </summary>
        <div className="px-6 pb-6 space-y-6 border-t border-border pt-4">
          {/* Linha colapsável 1: invoice + faturamento */}
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="invoice_scheme_id">Esquema da fatura</Label>
              <Select
                value={data.invoice_scheme_id ? String(data.invoice_scheme_id) : ''}
                onValueChange={(v) => setData('invoice_scheme_id', v ? Number(v) : null)}
              >
                <SelectTrigger id="invoice_scheme_id">
                  <SelectValue placeholder="Padrão" />
                </SelectTrigger>
                <SelectContent>
                  {dropdownEntries(props.invoiceSchemes).map(([id, name]) => (
                    <SelectItem key={id} value={id}>
                      {name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="invoice_no">Nº da fatura</Label>
              <Input
                id="invoice_no"
                value={data.invoice_no}
                onChange={(e) => setData('invoice_no', e.target.value)}
                placeholder="Auto-gerado se vazio"
              />
              <FieldError message={errors.invoice_no as string | undefined} />
            </div>

          </div>

          {/* Linha colapsável 2: prazo + comissão + price group (cada um só se aplicável) */}
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="pay_term_number">Prazo de pagamento</Label>
              <div className="flex gap-2">
                <Input
                  id="pay_term_number"
                  type="number"
                  value={data.pay_term_number}
                  onChange={(e) => setData('pay_term_number', e.target.value)}
                  placeholder="Nº"
                  className="min-w-20 flex-1"
                />
                <Select
                  value={data.pay_term_type}
                  onValueChange={(v) =>
                    setData('pay_term_type', v as typeof data.pay_term_type)
                  }
                >
                  <SelectTrigger aria-label="Dias ou meses" className="w-28 shrink">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="days">Dias</SelectItem>
                    <SelectItem value="months">Meses</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="sinal_minimo_pct">Sinal para liberar a produção (%)</Label>
              <Input
                id="sinal_minimo_pct"
                inputMode="decimal"
                value={data.sinal_minimo_pct}
                onChange={(e) => setData('sinal_minimo_pct', e.target.value.replace(/[^\d,.]/g, ''))}
                placeholder="o do cliente ou da empresa"
              />
              <FieldError message={errors.sinal_minimo_pct as string | undefined} />
            </div>

            {hasCommissionAgent && (
              <div className="space-y-1.5">
                <Label htmlFor="commission_agent_id">Comissionista</Label>
                <Select
                  value={data.commission_agent_id ? String(data.commission_agent_id) : ''}
                  onValueChange={(v) =>
                    setData('commission_agent_id', v ? Number(v) : null)
                  }
                >
                  <SelectTrigger id="commission_agent_id">
                    <SelectValue placeholder="Nenhum" />
                  </SelectTrigger>
                  <SelectContent>
                    {dropdownEntries(props.commissionAgents).map(([id, name]) => (
                      <SelectItem key={id} value={id}>
                        {name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}

            {hasMultiplePriceGroups && (
              <div className="space-y-1.5">
                <Label htmlFor="price_group_id">Grupo de preço</Label>
                <Select
                  value={data.price_group_id ? String(data.price_group_id) : ''}
                  onValueChange={(v) => handlePriceGroupChange(v ? Number(v) : null)}
                >
                  <SelectTrigger id="price_group_id">
                    <SelectValue placeholder="Padrão" />
                  </SelectTrigger>
                  <SelectContent>
                    {dropdownEntries(props.priceGroups).map(([id, name]) => (
                      <SelectItem key={id} value={id}>
                        {name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}
          </div>

          {props.pedidoDoCliente && (
            <div className="space-y-1.5">
              <Label htmlFor="pedido_do_cliente">Pedido do cliente</Label>
              <Input
                id="pedido_do_cliente"
                value={data.pedido_do_cliente}
                onChange={(e) => setData('pedido_do_cliente', e.target.value)}
                maxLength={15}
                placeholder="Número do pedido de compra dele. Vai na NF-e."
              />
            </div>
          )}

          {/* Paridade Edit — Nota interna (equipe) + Assinatura recorrente */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="staff_note">Nota interna (equipe)</Label>
              <Textarea
                id="staff_note"
                value={data.staff_note}
                onChange={(e) => setData('staff_note', e.target.value)}
                placeholder="Observação visível só pra equipe — não aparece no recibo."
                rows={2}
              />
            </div>
            <div className="flex items-start gap-2 pt-7">
              <Checkbox
                id="is_recurring"
                checked={data.is_recurring === 1}
                onCheckedChange={(c) => setData('is_recurring', c === true ? 1 : 0)}
                className="mt-1"
              />
              <div className="flex-1">
                <Label htmlFor="is_recurring" className="cursor-pointer">
                  Assinatura recorrente
                </Label>
                <p className="text-xs text-muted-foreground mt-0.5">
                  Marca esta venda como recorrente (gera próxima fatura automática).
                </p>
              </div>
            </div>
            {!isReparo && !isPedido && (
              <Inline gap={2} align="start" className="pt-7">
                <Checkbox
                  id="bonificacao"
                  checked={data.bonificacao}
                  onCheckedChange={(c) => setData('bonificacao', c === true)}
                  className="mt-1"
                />
                <div className="flex-1">
                  <Label htmlFor="bonificacao" className="cursor-pointer">
                    Bonificação
                  </Label>
                  <p className="text-xs text-muted-foreground mt-0.5">
                    Mercadoria dada ao cliente, sem cobrança. O estoque baixa como numa venda.
                  </p>
                </div>
              </Inline>
            )}
          </div>

          {/* Paridade Edit — endereço de cobrança ≠ entrega (NF-e faturamento separado) */}
          <div className="space-y-1.5">
            <Label htmlFor="customer_secondary_address">
              Endereço de cobrança (se diferente de entrega)
            </Label>
            <Textarea
              id="customer_secondary_address"
              value={data.customer_secondary_address}
              onChange={(e) => setData('customer_secondary_address', e.target.value)}
              rows={2}
              placeholder="Deixe em branco se cobrança = entrega."
            />
            <p className="text-xs text-muted-foreground">
              Usado pra NF-e quando cliente solicita faturamento em endereço diferente.
            </p>
          </div>

          {/* Paridade Edit — Anexar documento (Blade legacy sell_document upload) */}
          <div className="space-y-1.5">
            <Label htmlFor="sell_document">Anexar documento (opcional)</Label>
            <input
              id="sell_document"
              type="file"
              accept=".pdf,.csv,.zip,.doc,.docx,.jpg,.jpeg,.png"
              onChange={(e) => {
                const file = e.target.files?.[0] ?? null;
                if (file && file.size > 5 * 1024 * 1024) {
                  toast.error('Arquivo maior que 5MB. Tente comprimir antes de enviar.');
                  e.target.value = '';
                  return;
                }
                setData('sell_document', file);
              }}
              className="mt-1 block w-full text-sm text-muted-foreground file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-input file:bg-background file:text-foreground file:text-xs hover:file:bg-muted"
            />
            <p className="text-xs text-muted-foreground">
              Aceita .pdf, .csv, .zip, .doc, .docx, .jpg, .png — máx 5MB.
            </p>
            {data.sell_document && (
              <p className="text-xs text-muted-foreground">
                Arquivo selecionado: <span className="font-medium text-foreground">{data.sell_document.name}</span>
              </p>
            )}
          </div>

          {/* Bloco frete colapsável dentro de Mais opções (5 campos juntos) */}
          <div className="rounded-md border border-border p-4 space-y-4">
            <h3 className="text-sm font-semibold text-foreground">Entrega / Frete</h3>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label htmlFor="shipping_details">Detalhes de envio</Label>
                <Input
                  id="shipping_details"
                  value={data.shipping.details}
                  onChange={(e) =>
                    setData('shipping', { ...data.shipping, details: e.target.value })
                  }
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="shipping_address">Endereço de entrega</Label>
                <Input
                  id="shipping_address"
                  value={data.shipping.address}
                  onChange={(e) =>
                    setData('shipping', { ...data.shipping, address: e.target.value })
                  }
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="shipping_cost">Custo de envio</Label>
                <Input
                  id="shipping_cost"
                  type="number"
                  inputMode="decimal"
                  step="0.01"
                  value={data.shipping.cost}
                  onChange={(e) =>
                    setData('shipping', { ...data.shipping, cost: Number(e.target.value) })
                  }
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="shipping_status">Status da remessa</Label>
                <Select
                  value={data.shipping.status}
                  onValueChange={(v) => setData('shipping', { ...data.shipping, status: v })}
                >
                  <SelectTrigger id="shipping_status">
                    <SelectValue placeholder="Selecionar" />
                  </SelectTrigger>
                  <SelectContent>
                    {dropdownEntries(props.shippingStatuses).map(([k, label]) => (
                      <SelectItem key={k} value={k}>
                        {label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5 md:col-span-2">
                <Label htmlFor="shipping_deliver_to">Entregar a</Label>
                <Input
                  id="shipping_deliver_to"
                  value={data.shipping.deliver_to}
                  onChange={(e) =>
                    setData('shipping', { ...data.shipping, deliver_to: e.target.value })
                  }
                />
              </div>
            </div>
          </div>
        </div>
      </details>

      </div>
      </div>

      {/* Footer sticky — pattern Office/OS: ações principais sempre acessíveis no fim do form longo */}
      <div className="sticky bottom-0 z-30 bg-background/95 backdrop-blur border-t border-border shadow-[0_-1px_3px_rgba(0,0,0,0.04)]">
        <div className="container mx-auto px-8 py-3 max-w-7xl flex items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch max-sm:gap-2 max-sm:px-4">
          {/* Validação inline — diz por que botão tá desabilitado, sem precisar adivinhar */}
          <div className="text-xs text-muted-foreground flex-1 min-w-0">
            {Object.keys(errors).length > 0 ? (
              <span className="text-destructive font-medium">
                {Object.values(errors)[0] as string}
              </span>
            ) : !canSubmit && data.products.length === 0 ? (
              <span>Adicione pelo menos 1 produto</span>
            ) : !canSubmit && data.location_id === null ? (
              <span>Selecione a loja da venda</span>
            ) : isPedido ? (
              <span>Pedido de {formatBRL(totalGeral)} — sem baixa de estoque nem cobrança</span>
            ) : pagamentoStatus === 'falta' && data.status !== 'final' ? (
              <span>Ainda não é venda: nada a receber por enquanto.</span>
            ) : pagamentoStatus === 'falta' ? (
              // Info-level (não bloqueia mais — venda a prazo permitida).
              // text-warning é token semântico canon (--color-warning).
              <span className="text-warning">
                Venda a prazo — saldo devedor {formatBRL(Math.abs(saldoPagamento))}
              </span>
            ) : pagamentoStatus === 'troco' ? (
              <span>Troco {formatBRL(saldoPagamento)}</span>
            ) : (
              <span className="hidden md:inline">Atalho: Ctrl+Enter pra salvar</span>
            )}
          </div>
          <div className="flex items-center gap-2 shrink-0 max-sm:flex-wrap max-sm:[&>button]:flex-auto max-sm:[&>button:last-child]:basis-full">
            <Button variant="outline" onClick={handleCancelClick}>
              Cancelar
            </Button>
            <Button variant="outline" onClick={() => handleSubmit(true)} disabled={!canSubmit}>
              {processing && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
              <Printer className="h-4 w-4 mr-1.5" />
              {processing ? 'Salvando…' : 'Salvar e Imprimir'}
            </Button>
            <Button onClick={() => handleSubmit()} disabled={!canSubmit}>
              {processing && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
              {processing ? 'Salvando…' : isPedido ? 'Salvar pedido' : 'Salvar venda'}
            </Button>
          </div>
        </div>
      </div>

      {/* Wagner 2026-05-27 HOTFIX: AlertDialog shadcn substitui window.confirm() nativo
          do browser pra auto-save de rascunho (US-SELL-007). Smoke prod 2026-05-27: UI
          consistente com resto da app, evita "alert cinza ugly" que destoava. */}
      {/* 2026-08-26 — fechar o diálogo NÃO descarta mais o rascunho.
          Antes o onOpenChange chamava handleDraftDiscard(), que faz
          localStorage.removeItem() — irreversível. Ou seja: Esc, clique fora ou
          qualquer fechamento que não fosse o botão "Recuperar" apagava a venda
          montada, em silêncio e sem confirmação. Quem está no balcão com fila na
          frente fecha diálogo por reflexo — e foi assim que a ROTA LIVRE (biz=4)
          perdeu o que tinha digitado e passou a anotar código de produto no papel
          durante as janelas de deploy. Agora só o botão "Descartar" apaga; fechar
          por engano preserva o rascunho e a pergunta volta na próxima montagem
          (o TTL de 24h continua limpando sozinho o que ficou para trás). */}
      <AlertDialog open={!!draftRecover} onOpenChange={(open) => { if (!open) setDraftRecover(null); }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Recuperar rascunho de venda?</AlertDialogTitle>
            <AlertDialogDescription>
              Encontramos um rascunho salvo automaticamente <strong>{haQuantoTempo(draftRecover?.savedAt ?? Date.now())}</strong>.
              Você pode recuperar e continuar de onde parou ou descartar e começar do zero.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel onClick={handleDraftDiscard}>Descartar</AlertDialogCancel>
            <AlertDialogAction onClick={handleDraftRecover}>Recuperar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* 2026-06-04 (Wagner) — confirmar Cancelar quando há venda montada, pra
          o operador não perder tudo num clique acidental (autosave cobre F5,
          não navegação forçada). */}
      <AlertDialog open={cancelConfirm} onOpenChange={setCancelConfirm}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Descartar esta venda?</AlertDialogTitle>
            <AlertDialogDescription>
              Você montou produtos/observações nesta venda. Se sair agora, perde o
              que foi preenchido. Deseja realmente descartar e voltar pra lista?
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Continuar editando</AlertDialogCancel>
            <AlertDialogAction onClick={() => { router.visit('/sells'); }}>
              Descartar e sair
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* UC-S24 — o foco nasce em "Voltar e receber": Enter por reflexo não vira fiado. */}
      <AlertDialog open={perguntaAPrazo} onOpenChange={setPerguntaAPrazo}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Gravar a prazo?</AlertDialogTitle>
            <AlertDialogDescription>
              Faltam <strong>{formatBRL(faltaPagar)}</strong> para fechar esta venda.{' '}
              {semClienteEscolhido
                ? 'Nenhum cliente foi escolhido: o valor fica em aberto sem dizer quem deve.'
                : 'O valor fica em aberto no nome do cliente.'}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Voltar e receber</AlertDialogCancel>
            <AlertDialogAction onClick={() => { aPrazoAceito.current = faltaCentavos; handleSubmit(comImpressao.current); }}>
              Gravar a prazo
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {recebendoPix && data.location_id !== null && (
        <ReceberPix valor={pixCentavos / 100} loja={data.location_id} cliente={data.contact_id} podeLiberar={props.pixNoCaixa?.podeLiberar ?? false}
          onConfirmado={(id) => { pixConfirmado.current = { id, centavos: pixCentavos }; setRecebendoPix(false); handleSubmit(comImpressao.current); }}
          onSemConfirmacao={() => { pixConfirmado.current = { id: null, centavos: pixCentavos }; setRecebendoPix(false); handleSubmit(comImpressao.current); }}
          onFechar={() => setRecebendoPix(false)} />
      )}
      <LiberarDesconto
        pedido={(errors as Record<string, string | undefined>).precisa_da_gerente}
        motivo={(errors as Record<string, string | undefined>).venda}
        salvarDeNovo={() => handleSubmit(comImpressao.current)}
      />

      {/* ADR 0251 — cadastro rápido de veículo sem perder a venda (drawer lateral) */}
      {hasOficinaAuto && (
        <QuickAddVehicleSheet
          open={quickAddVehicleOpen}
          onClose={() => setQuickAddVehicleOpen(false)}
          contactId={data.contact_id !== props.walkInCustomer.id ? data.contact_id : null}
          vehicleTypes={props.vehicleTypes ?? {}}
          onCreated={(v) => {
            setCustomerVehicles((prev) => [v, ...prev.filter((x) => x.id !== v.id)]);
            setData('vehicle_id', v.id);
          }}
        />
      )}
    </div>
  );
}

// Persistent Layout — auto-mem preference_persistent_layouts.
SellsCreate.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
