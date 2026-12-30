// Wave 1 W1-A — MWART /sells/{id}/edit (Editar venda).
// US-SELL-EDIT-COWORK — Onda Cowork (visual scoped form espelha família .sells-cowork).
// Refs: ADR 0104 (MWART canon), ADR 0149 (pattern reuse Sells/Create),
//       ADR 0143 (FSM safety — NUNCA toca current_stage_id), ADR 0093 (multi-tenant).
//
// Pattern derivado de Sells/Create — mesmo form layout filter-pills sticky.
// Diferenças: pre-fill via form deferred; submit PUT; guards canBeEdited/isReturnExist.
// Visual: classe outer `.sells-cowork-edit` aplica tokens oklch + tipografia IBM Plex
// (resources/css/sells-cowork-edit.css). Sem mudança funcional — só scope visual.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { ArrowLeft, CreditCard, FileText, Loader2, Package, Paperclip, Receipt, Save, Settings2, Trash2, Undo2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Checkbox } from '@/Components/ui/checkbox';
import { FieldSuccess } from '@/Components/ui/field-state';
import { useAuth, useBusiness } from '@/Hooks/usePageProps';
// ADR 0192 Onda 2 follow-up — editor commission_split mecânico/balcão.
import CommissionSplitEditor, { type CommissionSplitValue } from '@/Pages/Sells/_components/CommissionSplitEditor';
// PR #1657 — bloco Produtos real (paridade Create.tsx).
import ProductSearchAutocomplete, { type ProductSearchResult } from '@/Pages/Sells/_components/ProductSearchAutocomplete';
// PR #1661 — Customer search Cowork (paridade Create.tsx).
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import {
  linhaDoBanco,
  linhaParaEnvio,
  numeroParaEnvio,
  subtotalLinha,
  type LinhaEdicao,
  type LinhaGravada,
} from '@/Pages/Sells/_components/edicaoVenda';
import { haQuantoTempo } from '@/Lib/datetime-br';
import RefazerCarne, { type CarneDaVenda, type PedidoDeRefazer } from '@/Pages/Sells/_components/RefazerCarne';
import { gravarPorCima } from '@/Lib/mesma-versao';
import ReparoSection, { type RepairPosProps } from '@/Pages/Sells/_components/ReparoSection';
import {
  aplicarItens,
  descontoDoRascunho,
  assinatura,
  camposDoSalvar,
  type RascunhoJanaVenda,
} from '@/Pages/Sells/_components/rascunhoJanaVenda';
import {
  camposDeReparoEdicao,
  itensDoChecklist,
  reparoValido,
  type ReparoForm,
} from '@/Pages/Sells/_components/reparoVenda';

// PR parking-lot P2 — auto-save draft TTL (24h espelha Create.tsx).
const DRAFT_TTL_MS = 24 * 60 * 60 * 1000;

// Linha de produto editável no form Edit (espelha tipo Create.tsx).
// UC-SEDIT-09 — a linha da tela segue a semântica do SellPosController@update (edicaoVenda.ts).
type EditProductLine = LinhaEdicao;

// Tipo do row sellDetails que o backend serializer devolve (pré-fill).
// ⚠️ CONTRATO REAL: SellController@edit serializa o resultado CRU do join SQL
// com aliases FLAT (product_name, quantity_ordered, sell_price_inc_tax…),
// NÃO objetos aninhados. Decimais MySQL chegam como string ("2.5000").
// Guard backend: tests/Feature/Sells/SellsEditPrefillContractTest.php.
type BackendSellDetail = LinhaGravada;

interface Headline {
  id: number;
  invoice_no: string;
  type: string;
  status: string;
  current_stage_key: string | null;
  /** P-035 — venda de origem quando este rascunho nasceu de "Duplicar" (mesma empresa). */
  duplicated_from?: { id: number; invoice_no: string } | null;
  /** D-05 — itens que a cópia trouxe com o preço da tabela de hoje do cliente (≠ origem). */
  precos_da_tabela?: { produto: string; de: number; para: number }[];
}

interface EditFormPayload {
  transaction: {
    id: number;
    invoice_no: string;
    transaction_date: string;
    status: string;
    contact_id: number;
    location_id: number;
    final_total: number;
    discount_type: 'percentage' | 'fixed' | string;
    discount_amount: number;
    tax_id: number | null;
    tax_amount: number;
    shipping_details: string;
    shipping_address: string;
    shipping_charges: number;
    shipping_status: string | null;
    additional_notes: string | null;
    /** UC-FNFE-144: null = a empresa não usa o pedido do cliente. */
    pedido_do_cliente?: string | null;
    invoice_scheme_id: number | null;
    pay_term_number: number | null;
    pay_term_type: string | null;
    // ADR 0192 Onda 2 follow-up — split de comissão mecânico/balcão (JSON nullable).
    commission_split: CommissionSplitValue | null;
  };
  sellDetails: unknown[];
  taxes: Record<number, string>;
  commissionAgents: Record<number, string> | [];
  customerGroups: Record<number, string>;
  posSettings: Record<string, unknown>;
  invoiceSchemes: Record<number, string> | [];
  defaultInvoiceScheme: { id: number; name: string } | null;
  redeemDetails: Record<string, unknown> | [];
  permissions: { editDiscount: boolean; editPrice: boolean };
  shippingStatuses: Record<string, string>;
  warranties: Record<number, string> | [];
  statuses: Record<string, string>;
  salesOrders: Record<number, string> | [];
  paymentTypes: Record<string, string>;
  accounts: Record<number, string> | [];
  paymentLines: unknown[];
  isOrderRequestEnabled: boolean;
  customerDue: string;
  users: Record<number, string> | [];
  // PR #1663 — customer payload (backend eager-loaded $transaction->contact).
  customer: {
    id: number;
    name: string;
    mobile: string | null;
    email: string | null;
    /** Soma de outras vendas due deste cliente (R$) — pra alerta inline 'cliente vencido'. */
    dues_total: number;
  } | null;
  /** UC-SEDIT-12 — venda de reparo: opções do PDV de reparo + o que está gravado. */
  reparo?: { opcoes: RepairPosProps; valor: ReparoForm } | null;
  /** UC-VLOJ-598 — só vem na venda com carnê: as parcelas, para refazer quando o total mudar. */
  carne?: CarneDaVenda;
}

export interface SellsEditPageProps {
  saleId: number;
  /** UC-SEDIT-40 — impressão da venda como foi aberta. */
  versao?: string;
  headline: Headline;
  form?: EditFormPayload;  // deferred
  permissions: { editPrice: boolean; editDiscount: boolean; update: boolean };
  urls: { submit: string; cancel: string; back: string; commission_split?: string };
  /** UC-SEDIT-46 — por que o número de série não muda nesta venda (nota ou acerto); null = muda. */
  serieTravada?: string | null;
  /** UC-JUNICA-36 — a quantidade que a Jana preencheu na conversa (null sem rascunho). */
  rascunhoJana?: RascunhoJanaVenda | null;
  /** Nomes que a empresa deu aos campos personalizados do produto, para a busca (UC-V459). */
  nomesDosCampos?: Record<string, string>;
}

/** Os campos sem o anexo, que não vira texto. */
function semArquivo<T extends { sell_document: File | null }>(campos: T): Omit<T, 'sell_document'> {
  const { sell_document: _arquivo, ...resto } = campos;
  void _arquivo;
  return resto;
}

function FormSkeleton() {
  return (
    <div className="space-y-4">
      <div className="h-12 bg-muted/40 rounded-lg animate-pulse" />
      <div className="h-32 bg-muted/40 rounded-lg animate-pulse" />
      <div className="h-48 bg-muted/40 rounded-lg animate-pulse" />
      <div className="h-32 bg-muted/40 rounded-lg animate-pulse" />
    </div>
  );
}

export default function SellsEdit(props: SellsEditPageProps) {
  const { headline, urls, permissions } = props;
  // UC-JUNICA-36 — rascunho da Jana: a assinatura da venda logo depois de aplicado (null = não aplicado).
  const jana = props.rascunhoJana ?? null;
  const [janaAplicada, setJanaAplicada] = useState<string | null>(null);
  const [janaFora, setJanaFora] = useState(false);

  // useForm chamado SEMPRE no top-level (regra hooks React). Inicializado vazio
  // e re-populado via useEffect quando form deferred chegar.
  // UC-SEDIT-49 — a recusa volta para esta página sem o `form` (ele chega depois). A tela segue com o último lido:
  // sem isto o formulário desmontava e o que a pessoa digitou era trocado pelo que está gravado.
  const [formLido, setFormLido] = useState(props.form);
  if (props.form && props.form !== formLido) setFormLido(props.form);
  const form = props.form ?? (formLido?.transaction.id === props.saleId ? formLido : undefined);
  // A versão e o status de quando os campos foram preenchidos. A recusa traz os de agora; mandá-los esconderia que
  // outra pessoa mudou a venda no meio (UC-SEDIT-40).
  const lidaCom = useRef<{ versao?: string; status?: string }>({});
  // UC-SEDIT-51 — sobe quando a pessoa descarta o rascunho: os campos são preenchidos de novo com a venda gravada.
  const [leitura, setLeitura] = useState(0);
  // Os campos como foram preenchidos, para só guardar rascunho de venda mexida.
  const preenchido = useRef('');

  const initialTx = form?.transaction;
  const { data, setData, processing, errors } = useForm({
    transaction_date: initialTx?.transaction_date ?? '',
    contact_id: initialTx?.contact_id ?? 0,
    location_id: initialTx?.location_id ?? 0,
    status: initialTx?.status ?? 'final',
    discount_type: (initialTx?.discount_type ?? 'percentage') as 'percentage' | 'fixed',
    discount_amount: initialTx?.discount_amount ?? 0,
    tax_id: initialTx?.tax_id ?? null,
    shipping_details: initialTx?.shipping_details ?? '',
    shipping_address: initialTx?.shipping_address ?? '',
    shipping_charges: initialTx?.shipping_charges ?? 0,
    shipping_status: initialTx?.shipping_status ?? '',
    additional_notes: initialTx?.additional_notes ?? '',
    invoice_scheme_id: initialTx?.invoice_scheme_id ?? null,
    pay_term_number: initialTx?.pay_term_number ?? null,
    pay_term_type: initialTx?.pay_term_type ?? 'days',
    // PR #1657 — linhas de produto editáveis (paridade Create.tsx).
    products: [] as EditProductLine[],
    // PR parking-lot P1 — features só-no-Blade preservadas.
    /** Endereço cobrança ≠ entrega (Blade legacy `customer_secondary_address`). */
    customer_secondary_address: '',
    /** Nota interna pra equipe (separada de additional_notes). Backend: TransactionUtil staff_note. */
    staff_note: '',
    pedido_do_cliente: null as string | null,
    /** Assinatura recorrente (Blade legacy `is_recurring`). */
    is_recurring: 0 as 0 | 1,
    /** Responsável/comissionado (Blade legacy `commission_agent` select). */
    commission_agent: null as number | null,
    /** Documento anexo (file upload Blade legacy `sell_document`). */
    sell_document: null as File | null,
    /** UC-SEDIT-12 — seção Reparo; null fora da venda de reparo. */
    reparo: null as ReparoForm | null,
  });

  // Re-popula form quando deferred form chegar (initial render veio sem dados).
  useEffect(() => {
    if (form?.transaction) {
      const tx = form.transaction;
      // PR #1657 — converte sellDetails do backend pra EditProductLine[].
      // Fix 2026-06-10 (bug "venda em branco" ROTA LIVRE): ler os aliases FLAT
      // reais do join SQL — antes lia sl.product?.name / sl.quantity /
      // sl.unit_price_inc_tax (inexistentes) e TODA linha caía no fallback
      // ('—', qtd 1, R$ 0,00). Também honra line_discount_type real.
      // UC-SEDIT-09 — preço ANTES do desconto (unit_price_before_discount), não o preço já
      // descontado: antes a tela reaplicava o desconto e salvar sem mexer mudava o valor.
      const gravadas: EditProductLine[] =
        (form.sellDetails as BackendSellDetail[] | undefined)?.map(linhaDoBanco) ?? [];
      // UC-JUNICA-36 — com rascunho da Jana em dia, a tela já abre com as quantidades, os preços e o desconto dela.
      const comJana = jana !== null && !jana.vencido && jana.total !== null;
      const productsFromBackend = comJana ? aplicarItens(gravadas, jana, 'para') : gravadas;
      const descontoJana = comJana ? descontoDoRascunho(jana, 'para') : null;
      const inicial = {
        transaction_date: tx.transaction_date,
        contact_id: tx.contact_id,
        location_id: tx.location_id,
        status: tx.status,
        discount_type: descontoJana?.discount_type ?? ((tx.discount_type ?? 'percentage') as 'percentage' | 'fixed'),
        discount_amount: descontoJana?.discount_amount ?? tx.discount_amount ?? 0,
        tax_id: tx.tax_id ?? null,
        shipping_details: tx.shipping_details ?? '',
        shipping_address: tx.shipping_address ?? '',
        shipping_charges: tx.shipping_charges ?? 0,
        shipping_status: tx.shipping_status ?? '',
        additional_notes: tx.additional_notes ?? '',
        invoice_scheme_id: tx.invoice_scheme_id ?? null,
        pay_term_number: tx.pay_term_number ?? null,
        pay_term_type: tx.pay_term_type ?? 'days',
        products: productsFromBackend,
        // PR parking-lot P1 — backend pre-fill quando disponível.
        customer_secondary_address: (tx as unknown as { customer_secondary_address?: string }).customer_secondary_address ?? '',
        staff_note: (tx as unknown as { staff_note?: string }).staff_note ?? '',
        pedido_do_cliente: tx.pedido_do_cliente ?? null,
        is_recurring: ((tx as unknown as { is_recurring?: 0 | 1 }).is_recurring ?? 0) as 0 | 1,
        commission_agent: (tx as unknown as { commission_agent?: number | null }).commission_agent ?? null,
        sell_document: null,
        reparo: form.reparo?.valor ?? null,
      };
      setData(inicial);
      lidaCom.current = { versao: props.versao, status: tx.status };
      preenchido.current = JSON.stringify(semArquivo(inicial));
      setJanaAplicada(comJana ? assinatura(inicial) : null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [form?.transaction?.id, leitura]);

  // PR #1657 — handlers paridade Create.tsx pra add/update/remove produtos.
  const handleAddProduct = (p: ProductSearchResult) => {
    setData('products', [
      ...data.products,
      {
        sell_line_id: null,
        product_id: Number(p.product_id),
        variation_id: p.variation_id != null ? Number(p.variation_id) : null,
        name: p.name,
        sku: p.sku ?? p.sub_sku ?? '',
        quantity: 1,
        unit_price: Number(p.selling_price ?? 0),
        discount: 0,
        discount_type: 'fixed',
        imei_number: '',
        // Linha nova: preço com imposto já incluso (como na criação), sem valores gravados.
        tax_id: null,
        taxa_imposto: 0,
        gravado: null,
      },
    ]);
  };

  const handleUpdateProduct = (idx: number, patch: Partial<EditProductLine>) => {
    const next = [...data.products];
    next[idx] = { ...next[idx]!, ...patch };
    setData('products', next);
  };

  const handleRemoveProduct = (idx: number) => {
    setData('products', data.products.filter((_, i) => i !== idx));
  };

  // PR #1659 — converte EditProductLine[] → formato esperado pelo backend
  // SellPosController@update (TransactionUtil::createOrUpdateSellLines).
  // Keys esperadas: transaction_sell_lines_id (pra UPDATE), product_id, variation_id,
  // quantity, unit_price, line_discount_amount, line_discount_type.
  // PR parking-lot P1 — agora honra discount_type per-line + imei_number.
  // UC-SEDIT-09 — formato do SellPosController@update; números em pt-BR (edicaoVenda.ts).
  const buildProductsPayload = () => data.products.map(linhaParaEnvio);

  const [refazerCarne, setRefazerCarne] = useState<PedidoDeRefazer | null>(null);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    enviar(false);
  };

  const enviar = (porCima: boolean) => {
    if (!permissions.update || processing) return;
    const reparo = form?.reparo;
    if (reparo && data.reparo && !reparoValido(data.reparo)) return;
    // ⚠️ NUNCA setamos current_stage_id — FSM trait GuardsFsmTransitions ADR 0143 bloqueia.
    // PR #1659 — usar router.put direto pra customizar payload (Inertia useForm.put
    // não suporta transform; useForm.data é tipado e não bate com backend `products`
    // que precisa de transaction_sell_lines_id/line_discount_amount/etc).
    // PR parking-lot P1 — sell_document separado pq File precisa multipart (forceFormData).
    const { sell_document, ...rest } = data;
    const payload: Record<string, unknown> = {
      ...rest,
      products: buildProductsPayload(),
      // Backend espera tax_rate_id; frontend useForm tem tax_id (campo legacy serializer).
      tax_rate_id: data.tax_id,
      // PR parking-lot P1 — checkbox Inscrever-se? envia 0/1 (backend espera is_recurring).
      is_recurring: data.is_recurring ? 1 : 0,
      // UC-SEDIT-09 — o servidor calcula o final_total por diferença (a tela não calcula
      // imposto, embalagem nem despesas), e os números vão em pt-BR pro num_uf.
      calcular_total_no_servidor: 1,
      // UC-SEDIT-25 — o status que a tela leu: sem ele, o servidor não sabe se "rascunho" foi escolhido.
      status_lido: lidaCom.current.status,
      discount_amount: numeroParaEnvio(Number(data.discount_amount) || 0),
      shipping_charges: numeroParaEnvio(Number(data.shipping_charges) || 0),
      // UC-JUNICA-36 — o rascunho e o total mostrado, se a venda está como a Jana deixou (descartar ou mexer
      // muda a assinatura, e aí não vai).
      ...camposDoSalvar(jana, janaAplicada, assinatura(data)),
      // UC-FNFE-144 — sem a função ligada a tela não mostra o campo, e ele não vai.
      pedido_do_cliente: data.pedido_do_cliente ?? undefined,
      // UC-SEDIT-12 — o estado aninhado não vai; vão só os campos repair_* (o hook do Repair).
      reparo: undefined,
      // UC-VLOJ-598 — quem divide é o servidor; vai só em quantas e a partir de quando.
      refazer_parcelas: refazerCarne ?? undefined,
      // UC-SEDIT-40 — outra pessoa mudou a venda com esta tela aberta: o servidor avisa antes de gravar por cima.
      ...(lidaCom.current.versao ? { _versao: lidaCom.current.versao } : {}),
      ...(porCima ? { _por_cima: 1 } : {}),
      ...(reparo && data.reparo
        ? camposDeReparoEdicao(
            data.reparo,
            reparo.valor,
            itensDoChecklist(
              reparo.opcoes.checklistPadrao,
              reparo.opcoes.modelos.find((m) => m.id === data.reparo?.repair_model_id),
            ),
          )
        : {}),
    };
    const onError = (erros: Record<string, string>) => { if (gravarPorCima(erros)) enviar(true); };
    if (sell_document) {
      // Anexo presente — usa POST + _method=PUT pra multipart (Laravel form spoofing).
      // TransactionUtil::uploadFile($request, 'sell_document', 'documents') aceita esse nome.
      payload.sell_document = sell_document;
      payload._method = 'put';
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      router.post(urls.submit, payload as any, { preserveScroll: true, forceFormData: true, onError });
      return;
    }
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    router.put(urls.submit, payload as any, { preserveScroll: true, onError });
  };

  // Atalho Cmd+Enter pra submeter — agora chama handleSubmit programaticamente
  // (PR parking-lot P3 — antes chamava useForm.put que NÃO incluía products[]).
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
        e.preventDefault();
        if (!processing && permissions.update) {
          // Mesma rota do submit button click — products[] + imei + staff_note + etc.
          handleSubmit({ preventDefault: () => {} } as unknown as React.FormEvent);
        }
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [processing, permissions.update, data, refazerCarne]);

  // PR parking-lot P2 — auto-save draft localStorage (espelha Create.tsx US-SELL-007).
  // STORAGE_KEY com business_id + user_id + sale_id pra isolar:
  //   1. Multi-tenant Tier 0 (ADR 0093) — biz=4 nunca lê draft de biz=1
  //   2. Multi-sale — cada venda em edição tem sua chave própria (não vaza entre IDs)
  // TTL 24h — venda mexida há mais de 1 dia não restaura silenciosa.
  // Backend updated_at vence draft (se backend > draft.savedAt, descarta draft stale).
  const auth = useAuth();
  const business = useBusiness();
  const draftKey = useMemo(() => {
    const bizId = business?.id;
    const userId = auth?.user?.id;
    const saleId = props.saleId;
    if (!bizId || !userId || !saleId) return null;
    return `oimpresso.sells.b${bizId}.u${userId}.edit.${saleId}.draft`;
  }, [auth, business, props.saleId]);

  const [draftRestored, setDraftRestored] = useState(false);
  const recoveredRef = useRef(false);

  // Recover ao montar (apenas 1x). Espera form deferred chegar antes pra comparar
  // updated_at — se backend é mais novo que draft, descarta.
  useEffect(() => {
    if (!draftKey || recoveredRef.current) return;
    if (!form?.transaction) return; // aguarda deferred
    recoveredRef.current = true;
    try {
      const raw = localStorage.getItem(draftKey);
      if (!raw) return;
      const parsed = JSON.parse(raw) as { data: typeof data; savedAt: number };
      if (!parsed?.savedAt || Date.now() - parsed.savedAt > DRAFT_TTL_MS) {
        localStorage.removeItem(draftKey);
        return;
      }
      // Backend updated_at vs draft.savedAt — backend > draft = venda mudou no servidor.
      const txAny = form.transaction as unknown as { updated_at?: string };
      const backendUpdated = txAny.updated_at ? new Date(txAny.updated_at).getTime() : 0;
      if (backendUpdated > parsed.savedAt) {
        localStorage.removeItem(draftKey);
        return;
      }
      if (confirm(`Recuperar rascunho desta venda salvo ${haQuantoTempo(parsed.savedAt)}?`)) {
        // Restaura preservando sell_document=null (não serializável).
        setData({ ...parsed.data, sell_document: null });
        setDraftRestored(true);
      } else {
        localStorage.removeItem(draftKey);
      }
    } catch {
      try {
        localStorage.removeItem(draftKey);
      } catch {
        // ignore
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [draftKey, form?.transaction?.id]);

  // Auto-save debounced 500ms quando data mudar (após mount + form chegar).
  useEffect(() => {
    if (!draftKey || !recoveredRef.current) return;
    const t = setTimeout(() => {
      try {
        // Não serializa File (sell_document) — localStorage só aceita string.
        const serializable = semArquivo(data);
        // Nada mudou em relação à venda gravada: não há o que recuperar na próxima abertura.
        if (JSON.stringify(serializable) === preenchido.current) {
          localStorage.removeItem(draftKey);
          return;
        }
        localStorage.setItem(draftKey, JSON.stringify({ data: serializable, savedAt: Date.now() }));
      } catch {
        // localStorage quota / incognito — silencioso (Larissa não precisa saber).
      }
    }, 500);
    return () => clearTimeout(t);
  }, [data, draftKey]);

  // Descartar rascunho manualmente (botão visível no header quando draft restaurado).
  const discardDraft = () => {
    if (!draftKey) return;
    // Só depois que a venda gravada chegou: se a internet cair, o que a pessoa digitou continua na tela.
    router.reload({
      only: ['form', 'versao'],
      onSuccess: () => {
        try {
          localStorage.removeItem(draftKey);
        } catch {
          // ignore
        }
        setDraftRestored(false);
        setRefazerCarne(null);
        setLeitura((n) => n + 1);
      },
    });
  };

  // KB-9.75 paridade Create — KPIs derivadas do form deferred (PR #1655).
  // Pre-deferred: KPIs mostram placeholders. Post-deferred: valores reais.
  const itensCount = form?.sellDetails?.length ?? 0;
  const totalVenda = form?.transaction?.final_total ?? 0;
  const totalPago = useMemo(() => {
    if (!form?.paymentLines) return 0;
    return (form.paymentLines as Array<{ amount?: number }>).reduce(
      (acc, p) => acc + (Number(p.amount) || 0),
      0,
    );
  }, [form?.paymentLines]);
  const totalFalta = Math.max(totalVenda - totalPago, 0);
  const pagamentoStatus: 'paid' | 'falta' | 'zero' =
    totalVenda === 0 ? 'zero' : totalFalta === 0 ? 'paid' : 'falta';

  // KB-9.75 paridade Create — filter pills/tabs section scroll. Use IDs `edit-sec-*`
  // pra não colidir com Create `sec-*` quando user navega entre as duas no SPA.
  const [activeSection, setActiveSection] = useState<string>('edit-sec-dados');
  const scrollToSection = (id: string) => {
    const el = document.getElementById(id);
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      setActiveSection(id);
    }
  };

  const formatBRL = (value: number) =>
    value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

  return (
    <>
      <Head title={`Editar venda #${headline.invoice_no}`} />

      <div className="sells-cowork-edit flex-1 bg-muted/30 flex flex-col">
        {/* Header sticky no topo + filter pills (KB-9.75 paridade Create pattern) */}
        <div className="sticky top-0 z-30 bg-background/95 backdrop-blur border-b border-border">
          <div className="container mx-auto px-8 pt-6 pb-3 max-w-7xl">
            <div className="flex items-start gap-4">
              <Button variant="ghost" size="icon" asChild aria-label="Voltar">
                <Link href={urls.back}>
                  <ArrowLeft className="h-4 w-4" />
                </Link>
              </Button>
              <div className="flex-1 min-w-0">
                <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                  Editar venda #{headline.invoice_no}
                </h1>
                <p className="text-sm text-muted-foreground mt-1 leading-relaxed">
                  Status atual: <span className="font-medium">{headline.status}</span>
                  {headline.current_stage_key && (
                    <span className="ml-2">
                      · Pipeline: <span className="font-mono text-xs">{headline.current_stage_key}</span>
                    </span>
                  )}
                  {headline.duplicated_from && (
                    <span className="ml-2" data-testid="sells-edit-duplicada-de">
                      · Duplicada de{' '}
                      <Link href={`/sells/${headline.duplicated_from.id}`} className="underline">
                        #{headline.duplicated_from.invoice_no}
                      </Link>
                    </span>
                  )}
                </p>
                {headline.precos_da_tabela && headline.precos_da_tabela.length > 0 && (
                  <div
                    className="mt-2 rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-sm text-warning-fg"
                    data-testid="sells-edit-precos-da-tabela"
                    role="status"
                  >
                    <p className="font-medium">
                      {headline.precos_da_tabela.length === 1
                        ? '1 item veio com o preço da tabela de hoje do cliente:'
                        : `${headline.precos_da_tabela.length} itens vieram com o preço da tabela de hoje do cliente:`}
                    </p>
                    <ul className="mt-1 list-disc pl-5">
                      {headline.precos_da_tabela.map((p, i) => (
                        <li key={i}>
                          {p.produto}: {formatBRL(p.de)} → {formatBRL(p.para)}
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
              </div>
              {jana && !janaFora && (
                <RascunhoDaJana
                  rascunho={jana}
                  mexida={janaAplicada !== null && janaAplicada !== assinatura(data)}
                  onDescartar={() => {
                    setData({ ...data, products: aplicarItens(data.products, jana, 'de'), ...descontoDoRascunho(jana, 'de') });
                    setJanaFora(true);
                  }}
                />
              )}
              {/* PR parking-lot P2 — Descartar rascunho (visível só quando draft restaurado). */}
              {draftRestored && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={discardDraft}
                  className="shrink-0"
                  aria-label="Descartar rascunho auto-salvo e recarregar dados originais"
                >
                  <Undo2 className="h-3.5 w-3.5 mr-1.5" />
                  Descartar rascunho
                </Button>
              )}
            </div>

            {/* Filter pills paridade Create — Dados/Produtos/Pagamento/Resumo/Mais opções */}
            <nav className="flex items-center gap-2 mt-4 flex-wrap" aria-label="Seções da edição">
              {[
                { id: 'edit-sec-dados', label: 'Dados', icon: FileText, count: undefined as number | undefined },
                { id: 'edit-sec-produtos', label: 'Produtos', icon: Package, count: itensCount > 0 ? itensCount : undefined },
                { id: 'edit-sec-pagamento', label: 'Pagamento', icon: CreditCard, count: undefined },
                { id: 'edit-sec-resumo', label: 'Resumo', icon: Receipt, count: undefined },
                { id: 'edit-sec-mais-opcoes', label: 'Mais opções', icon: Settings2, count: undefined },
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
                      <span className={'ml-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] tabular-nums ' + (isActive ? 'bg-primary-foreground/20' : 'bg-background border border-border')}>
                        {tab.count}
                      </span>
                    )}
                  </Button>
                );
              })}
            </nav>
          </div>
        </div>

        <div className="container mx-auto py-6 px-8 space-y-6 max-w-7xl flex-1">
          {/* 4 KPI cards GIGANTES — paridade Create pattern KB-9.75 */}
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
              <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">Itens</div>
              <div className="text-4xl font-semibold tabular-nums text-foreground mt-3">{itensCount}</div>
            </div>
            <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
              <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">Total venda</div>
              <div className="text-3xl font-semibold tabular-nums text-foreground mt-3">{formatBRL(totalVenda)}</div>
            </div>
            <div className="rounded-lg border border-border bg-background p-6 shadow-sm">
              <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">Pago</div>
              <div className="text-3xl font-semibold tabular-nums text-foreground mt-3">{formatBRL(totalPago)}</div>
            </div>
            <div
              className={
                'rounded-lg border p-6 shadow-sm ' +
                (pagamentoStatus === 'zero'
                  ? 'border-border bg-background'
                  : pagamentoStatus === 'falta'
                    ? 'border-amber-500/40 bg-amber-50 dark:bg-amber-950/30'
                    : 'border-emerald-500/40 bg-emerald-50 dark:bg-emerald-950/30')
              }
            >
              <div className="text-[11px] font-semibold uppercase tracking-widest text-muted-foreground">Status pgto</div>
              <div className="text-3xl font-semibold tabular-nums mt-3">
                {pagamentoStatus === 'zero' && <span className="text-muted-foreground">—</span>}
                {pagamentoStatus === 'falta' && <span className="text-amber-700 dark:text-amber-300">{formatBRL(totalFalta)}</span>}
                {pagamentoStatus === 'paid' && <span className="text-success">Pago</span>}
              </div>
              {pagamentoStatus === 'falta' && (
                <p className="text-[11px] text-amber-700 dark:text-amber-300 mt-1">falta receber</p>
              )}
            </div>
          </div>

          {/* Form deferred — sections com IDs `edit-sec-*` pra scroll de pills */}
          {/* Fora do <Deferred> depois de lido: ele desmontaria o formulário na recusa (UC-SEDIT-49). */}
          {form ? (
            <EditFormBody
              nomesDosCampos={props.nomesDosCampos}
              data={data}
              setData={setData}
              errors={errors}
              processing={processing}
              permissions={permissions}
              urls={urls}
              form={form}
              onSubmit={handleSubmit}
              onAddProduct={handleAddProduct}
              onUpdateProduct={handleUpdateProduct}
              onRemoveProduct={handleRemoveProduct}
              serieTravada={props.serieTravada ?? null}
              carne={form?.carne && <RefazerCarne carne={form.carne} valor={refazerCarne} onChange={setRefazerCarne} />}
            />
          ) : (
            <Deferred data="form" fallback={<FormSkeleton />}>{null}</Deferred>
          )}
        </div>
      </div>
    </>
  );
}

interface EditFormData {
  transaction_date: string;
  contact_id: number;
  location_id: number;
  status: string;
  discount_type: 'percentage' | 'fixed';
  discount_amount: number;
  tax_id: number | null;
  shipping_details: string;
  shipping_address: string;
  shipping_charges: number;
  shipping_status: string | null;
  additional_notes: string | null;
  invoice_scheme_id: number | null;
  pay_term_number: number | null;
  pay_term_type: string;
  // PR #1657 — linhas produtos editáveis (paridade Create).
  products: EditProductLine[];
  // PR parking-lot P1 — features só-no-Blade preservadas.
  customer_secondary_address: string;
  staff_note: string;
  pedido_do_cliente: string | null;
  is_recurring: 0 | 1;
  commission_agent: number | null;
  sell_document: File | null;
  reparo: ReparoForm | null;
}

interface EditFormBodyProps {
  data: EditFormData;
  setData: (key: keyof EditFormData, value: EditFormData[keyof EditFormData]) => void;
  errors: Partial<Record<keyof EditFormData, string>>;
  processing: boolean;
  permissions: { editPrice: boolean; editDiscount: boolean; update: boolean };
  urls: { submit: string; cancel: string; back: string; commission_split?: string };
  form?: EditFormPayload;
  onSubmit: (e: React.FormEvent) => void;
  // PR #1657 — handlers produtos.
  onAddProduct: (p: ProductSearchResult) => void;
  onUpdateProduct: (idx: number, patch: Partial<EditProductLine>) => void;
  onRemoveProduct: (idx: number) => void;
  serieTravada: string | null;
  nomesDosCampos?: Record<string, string>;
  /** O bloco do carnê, só na venda com parcelas. */
  carne?: ReactNode;
}

function EditFormBody({ data, setData, errors, processing, permissions, urls, form, onSubmit, onAddProduct, onUpdateProduct, onRemoveProduct, serieTravada, nomesDosCampos, carne }: EditFormBodyProps) {
  // Anexo acima de 5 MB: aviso no próprio campo (antes era window.alert).
  const [erroAnexo, setErroAnexo] = useState<string | null>(null);
  if (!form) {
    return <FormSkeleton />;
  }

  return (
    <form onSubmit={onSubmit} className="space-y-6">
      {/* Bloco Dados básicos · ID scroll-target pra filter pill "Dados" */}
      <section id="edit-sec-dados" className="rounded-lg border border-border bg-card p-5 space-y-4 scroll-mt-32">
        <h2 className="font-semibold text-sm">Dados da venda</h2>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="md:col-span-2">
            <Label htmlFor="contact_id">Cliente</Label>
            <CustomerSearchAutocomplete
              defaultName={form.customer?.name ?? `Cliente #${data.contact_id || '—'}`}
              onSelect={(c) => setData('contact_id', c.id)}
              placeholder="Buscar cliente por nome, CPF/CNPJ ou telefone…"
              disabled={!permissions.update}
            />
            {/* PR 1663 — a dívida toda do cliente, vencida ou não (UC-SEDIT-10); a tela antiga diz o mesmo */}
            {form.customer && form.customer.dues_total > 0 && (
              <p className="text-xs text-amber-700 dark:text-amber-300 mt-1 font-medium">
                ⚠ Dívida total do cliente: {form.customer.dues_total.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
              </p>
            )}
            <p className="text-xs text-muted-foreground mt-1">
              Digite duas letras para trocar o cliente desta venda.
            </p>
            {errors.contact_id && (
              <p className="text-xs text-destructive mt-1" role="alert">{errors.contact_id}</p>
            )}
          </div>
          <div>
            <Label htmlFor="transaction_date">Data da venda</Label>
            <Input
              id="transaction_date"
              value={data.transaction_date}
              onChange={(e) => setData('transaction_date', e.target.value)}
              className="mt-1"
            />
            {errors.transaction_date && (
              <p className="text-xs text-destructive mt-1" role="alert">{errors.transaction_date}</p>
            )}
          </div>
          <div>
            <Label htmlFor="status">Status</Label>
            <Select value={data.status} onValueChange={(v) => setData('status', v)}>
              <SelectTrigger id="status" aria-label="Status" className="mt-1 w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {Object.entries(form.statuses).map(([k, label]) => (
                  <SelectItem key={k} value={k}>{label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>
      </section>

      {/* UC-SEDIT-12 — seção Reparo, só na venda de reparo (a mesma do PDV de reparo). */}
      {form.reparo && data.reparo && (
        <ReparoSection
          opcoes={form.reparo.opcoes}
          valor={data.reparo}
          onChange={(r) => setData('reparo', r)}
        />
      )}

      {/* Bloco Desconto + Notas · ID scroll-target pra filter pill "Resumo" */}
      <section id="edit-sec-resumo" className="rounded-lg border border-border bg-card p-5 space-y-4 scroll-mt-32">
        <h2 className="font-semibold text-sm">Desconto e observações</h2>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <Label htmlFor="discount_type">Tipo de desconto</Label>
            <Select
              value={data.discount_type}
              onValueChange={(v) => setData('discount_type', v as 'percentage' | 'fixed')}
              disabled={!permissions.editDiscount}
            >
              <SelectTrigger id="discount_type" aria-label="Tipo de desconto" className="mt-1 w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="percentage">Percentual (%)</SelectItem>
                <SelectItem value="fixed">Valor fixo (R$)</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <Label htmlFor="discount_amount">Valor desconto</Label>
            <Input
              id="discount_amount"
              type="number"
              step="0.01"
              value={data.discount_amount}
              onChange={(e) => setData('discount_amount', parseFloat(e.target.value) || 0)}
              disabled={!permissions.editDiscount}
              className="mt-1"
            />
          </div>
        </div>
        <div>
          <Label htmlFor="additional_notes">Observações</Label>
          <Textarea
            id="additional_notes"
            value={data.additional_notes ?? ''}
            onChange={(e) => setData('additional_notes', e.target.value)}
            className="mt-1"
            rows={3}
          />
        </div>
      </section>

      {/* Bloco Comissão (ADR 0192 Onda 2 follow-up) · ID scroll-target pra pill "Pagamento" */}
      <div id="edit-sec-pagamento" className="scroll-mt-32">
        {urls.commission_split && form.users && (
          <CommissionSplitEditor
            value={form.transaction.commission_split ?? null}
            users={form.users as Record<number, string>}
            saveUrl={urls.commission_split}
            disabled={!permissions.update}
          />
        )}
      </div>

      {/* Bloco Produtos real · paridade Create.tsx (PR 1657) */}
      <section id="edit-sec-produtos" className="rounded-lg border border-border bg-card p-5 space-y-4 scroll-mt-32">
        <div className="flex items-center gap-2">
          <Package className="h-4 w-4 text-muted-foreground" />
          <h2 className="font-semibold text-sm">Produtos</h2>
          <span className="ml-auto text-xs text-muted-foreground tabular-nums">
            {data.products.length} item(s)
          </span>
        </div>

        <ProductSearchAutocomplete
          locationId={data.location_id || null}
          onSelect={onAddProduct}
          nomesDosCampos={nomesDosCampos}
          disabled={!permissions.editPrice && !permissions.update}
          placeholder="Buscar produto por nome, SKU ou código de barras…"
        />

        {data.products.length === 0 ? (
          <div className="rounded-md border border-dashed border-border bg-muted/20 p-8 text-center">
            <Package className="inline-block h-6 w-6 text-muted-foreground" />
            <p className="text-sm text-muted-foreground mt-2">Nenhum produto na venda</p>
            <p className="text-xs text-muted-foreground mt-1">Use a busca acima pra adicionar</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="text-xs text-muted-foreground uppercase tracking-wide">
                <tr className="border-b border-border">
                  <th className="text-left px-3 py-2 font-medium">Produto</th>
                  <th className="text-right px-3 py-2 font-medium w-24">Qtd</th>
                  <th className="text-right px-3 py-2 font-medium w-32">Preço unit.</th>
                  <th className="text-right px-3 py-2 font-medium w-44">Desconto</th>
                  <th className="text-right px-3 py-2 font-medium w-32">Subtotal</th>
                  <th className="w-10" />
                </tr>
              </thead>
              <tbody>
                {data.products.map((p, idx) => {
                  // PR parking-lot P1 — desconto per-line agora honra discount_type (R$ vs %).
                  // UC-SEDIT-09 — regra do servidor: desconto fixo é POR UNIDADE.
                  const subtotal = subtotalLinha(p);
                  return (
                    <tr key={`${idx}-${p.product_id}`} className="border-b border-border last:border-0">
                      <td className="px-3 py-2">
                        <div className="font-medium">{p.name}</div>
                        {p.sku && <div className="text-xs text-muted-foreground">{p.sku}</div>}
                        {/* PR parking-lot P1 — IMEI/serial inline opcional (paridade Blade legacy). */}
                        <Textarea
                          rows={(p.imei_number ?? '').includes('\n') ? 3 : 1}
                          value={p.imei_number ?? ''}
                          onChange={(e) => onUpdateProduct(idx, { imei_number: e.target.value })}
                          placeholder="IMEI / nº série (opcional)"
                          className="mt-1 min-h-[30px]! min-w-48 py-1 text-xs"
                          aria-label={`IMEI ou número de série de ${p.name}`}
                          disabled={!permissions.update || serieTravada !== null}
                          aria-describedby={serieTravada !== null ? `serie-travada-${idx}` : undefined}
                        />
                        {serieTravada !== null && (
                          <p id={`serie-travada-${idx}`} className="mt-1 text-xs text-muted-foreground">O número de série não muda aqui. {serieTravada}</p>
                        )}
                      </td>
                      <td className="px-3 py-2 text-right">
                        <Input
                          type="number"
                          step="1"
                          min="0"
                          value={p.quantity}
                          onChange={(e) => onUpdateProduct(idx, { quantity: parseFloat(e.target.value) || 0 })}
                          className="text-right tabular-nums h-8 min-w-16"
                          disabled={!permissions.update || (p.adicionais?.length ?? 0) > 0}
                        />
                        {/* UC-SEDIT-19 — quantidade e preço estão na unidade da linha (caixa, fardo…). */}
                        {p.unidade?.nome && <div className="mt-1 text-xs text-muted-foreground">{p.unidade.nome}</div>}
                        {/* UC-SEDIT-20 — o adicional acompanha a quantidade do item; aqui ele volta como está. */}
                        {(p.adicionais?.length ?? 0) > 0 && (
                          <div className="mt-1 text-xs text-muted-foreground">Com adicional: a quantidade não muda aqui.</div>
                        )}
                      </td>
                      <td className="px-3 py-2 text-right">
                        <Input
                          type="number"
                          step="0.01"
                          min="0"
                          value={p.unit_price}
                          onChange={(e) => onUpdateProduct(idx, { unit_price: parseFloat(e.target.value) || 0 })}
                          className="text-right tabular-nums h-8 min-w-24"
                          disabled={!permissions.editPrice}
                        />
                      </td>
                      <td className="px-3 py-2 text-right">
                        {/* PR parking-lot P1 — toggle R$/% + input desconto per-line. */}
                        <div className="flex items-center gap-1 justify-end">
                          <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={p.discount}
                            onChange={(e) => onUpdateProduct(idx, { discount: parseFloat(e.target.value) || 0 })}
                            className="text-right tabular-nums h-8 w-20 min-w-16"
                            disabled={!permissions.editDiscount}
                            aria-label={`Desconto de ${p.name}`}
                          />
                          <Select
                            value={p.discount_type}
                            onValueChange={(v) => onUpdateProduct(idx, { discount_type: v as 'fixed' | 'percentage' })}
                            disabled={!permissions.editDiscount}
                          >
                            <SelectTrigger
                              size="sm"
                              aria-label={`Tipo de desconto de ${p.name}: R$ por unidade ou %`}
                              className="h-8 w-16 text-xs"
                            >
                              <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                              {/* UC-SEDIT-09 — o servidor aplica o desconto fixo POR UNIDADE. */}
                              <SelectItem value="fixed">R$/un</SelectItem>
                              <SelectItem value="percentage">%</SelectItem>
                            </SelectContent>
                          </Select>
                        </div>
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums font-semibold">
                        {subtotal.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                      </td>
                      <td className="px-2 py-2 text-right">
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          className="h-7 w-7 text-destructive hover:bg-destructive/10"
                          onClick={() => onRemoveProduct(idx)}
                          disabled={!permissions.update}
                          aria-label="Remover produto"
                        >
                          <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
              <tfoot>
                <tr className="border-t-2 border-border">
                  <td colSpan={4} className="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                    Total produtos
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums font-bold text-base">
                    {data.products
                      .reduce((acc, p) => acc + subtotalLinha(p), 0)
                      .toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                  </td>
                  <td />
                </tr>
              </tfoot>
            </table>
          </div>
        )}
      </section>

      {/* PR parking-lot P1 — Bloco Responsável + Notas equipe + Inscrever-se + Anexo.
          Sit acima de "Mais opções" porque são features visíveis com frequência (não advanced). */}
      <section className="rounded-lg border border-border bg-card p-5 space-y-4 scroll-mt-32">
        <h2 className="font-semibold text-sm">Responsável, notas e anexos</h2>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {/* PR parking-lot P1 — Responsável select avatar (Blade legacy commission_agent). */}
          <div>
            <Label htmlFor="commission_agent">Responsável / comissionado</Label>
            <Select
              value={data.commission_agent != null ? String(data.commission_agent) : '__none__'}
              onValueChange={(v) => setData('commission_agent', v === '__none__' ? null : Number(v))}
              disabled={!permissions.update}
            >
              <SelectTrigger id="commission_agent" aria-label="Responsável / comissionado" className="mt-1 w-full">
                <SelectValue placeholder="— Sem responsável —" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none__">— Sem responsável —</SelectItem>
                {Object.entries((form.users ?? {}) as Record<number, string>).map(([id, name]) => (
                  <SelectItem key={id} value={id}>{name}</SelectItem>
                ))}
              </SelectContent>
            </Select>
            <p className="text-xs text-muted-foreground mt-1">
              Usuário responsável pela venda (aparece no recibo + relatório comissão).
            </p>
          </div>

          {/* PR parking-lot P1 — Inscrever-se? checkbox (Blade legacy is_recurring). */}
          <div className="flex items-start gap-2 pt-6">
            <Checkbox
              id="is_recurring"
              checked={data.is_recurring === 1}
              onCheckedChange={(c) => setData('is_recurring', c === true ? 1 : 0)}
              disabled={!permissions.update}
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

          {data.pedido_do_cliente !== null && (
            <div className="md:col-span-2">
              <Label htmlFor="pedido_do_cliente">Pedido do cliente</Label>
              <Input
                id="pedido_do_cliente"
                value={data.pedido_do_cliente}
                onChange={(e) => setData('pedido_do_cliente', e.target.value)}
                disabled={!permissions.update}
                maxLength={15}
                placeholder="Número do pedido de compra dele. Vai na NF-e."
                className="mt-1"
              />
            </div>
          )}

          {/* PR parking-lot P1 — Notas equipe (staff_note, separado de additional_notes). */}
          <div className="md:col-span-2">
            <Label htmlFor="staff_note">Nota interna (equipe)</Label>
            <Textarea
              id="staff_note"
              value={data.staff_note}
              onChange={(e) => setData('staff_note', e.target.value)}
              disabled={!permissions.update}
              placeholder="Observação visível só pra equipe — não aparece no recibo."
              className="mt-1"
              rows={2}
            />
          </div>

          {/* PR parking-lot P1 — Anexar documento (Blade legacy sell_document upload). */}
          <div className="md:col-span-2">
            <Label htmlFor="sell_document">
              <Paperclip className="inline h-3.5 w-3.5 mr-1" />
              Anexar documento (opcional)
            </Label>
            <input
              id="sell_document"
              type="file"
              aria-invalid={erroAnexo ? true : undefined}
              aria-describedby={erroAnexo ? 'sell_document-erro' : undefined}
              accept=".pdf,.csv,.zip,.doc,.docx,.jpg,.jpeg,.png"
              onChange={(e) => {
                const file = e.target.files?.[0] ?? null;
                if (file && file.size > 5 * 1024 * 1024) {
                  setErroAnexo(`O arquivo "${file.name}" passa de 5 MB. Comprima ou escolha outro.`);
                  e.target.value = '';
                  return;
                }
                setErroAnexo(null);
                setData('sell_document', file);
              }}
              disabled={!permissions.update}
              className="mt-1 block w-full text-sm text-muted-foreground file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-input file:bg-background file:text-foreground file:text-xs hover:file:bg-muted disabled:opacity-50"
            />
            {erroAnexo && (
              <p id="sell_document-erro" role="alert" className="text-xs text-destructive-fg mt-1">
                {erroAnexo}
              </p>
            )}
            <p className="text-xs text-muted-foreground mt-1">
              Aceita .pdf, .csv, .zip, .doc, .docx, .jpg, .png — máx 5MB.
            </p>
            {data.sell_document && (
              <FieldSuccess className="mt-1 text-xs">
                Arquivo selecionado: <span className="font-medium">{data.sell_document.name}</span>
              </FieldSuccess>
            )}
          </div>
        </div>
      </section>

      {carne}

      {/* Bloco Frete (colapsável simples) · ID scroll-target pra pill "Mais opções" */}
      <details id="edit-sec-mais-opcoes" className="rounded-lg border border-border bg-card scroll-mt-32">
        <summary className="cursor-pointer p-5 font-semibold text-sm select-none">
          Frete e endereços
        </summary>
        <div className="p-5 pt-0 space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <Label htmlFor="shipping_charges">Frete (R$)</Label>
              <Input
                id="shipping_charges"
                type="number"
                step="0.01"
                value={data.shipping_charges}
                onChange={(e) => setData('shipping_charges', parseFloat(e.target.value) || 0)}
                className="mt-1"
              />
            </div>
            <div>
              <Label htmlFor="shipping_status">Status frete</Label>
              <Select
                value={data.shipping_status || '__none__'}
                onValueChange={(v) => setData('shipping_status', v === '__none__' ? '' : v)}
              >
                <SelectTrigger id="shipping_status" aria-label="Status frete" className="mt-1 w-full">
                  <SelectValue placeholder="— Selecione —" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="__none__">— Selecione —</SelectItem>
                  {Object.entries(form.shippingStatuses).map(([k, label]) => (
                    <SelectItem key={k} value={k}>{label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="md:col-span-2">
              <Label htmlFor="shipping_address">Endereço entrega</Label>
              <Textarea
                id="shipping_address"
                value={data.shipping_address}
                onChange={(e) => setData('shipping_address', e.target.value)}
                className="mt-1"
                rows={2}
                placeholder="Endereço pra onde o produto será entregue."
              />
            </div>
            {/* PR parking-lot P1 — endereço de cobrança ≠ entrega (Blade legacy customer_secondary_address). */}
            <div className="md:col-span-2">
              <Label htmlFor="customer_secondary_address">Endereço de cobrança (se diferente de entrega)</Label>
              <Textarea
                id="customer_secondary_address"
                value={data.customer_secondary_address}
                onChange={(e) => setData('customer_secondary_address', e.target.value)}
                className="mt-1"
                rows={2}
                placeholder="Deixe em branco se cobrança = entrega."
              />
              <p className="text-xs text-muted-foreground mt-1">
                Usado pra NF-e quando cliente solicita faturamento em endereço diferente.
              </p>
            </div>
            <div className="md:col-span-2">
              <Label htmlFor="shipping_details">Detalhes frete</Label>
              <Input
                id="shipping_details"
                value={data.shipping_details}
                onChange={(e) => setData('shipping_details', e.target.value)}
                className="mt-1"
              />
            </div>
          </div>
        </div>
      </details>

      {/* Footer sticky */}
      <div className="sticky bottom-0 -mx-6 px-6 py-4 bg-background/80 backdrop-blur border-t border-border flex items-center justify-end gap-3 z-10">
        <Button variant="outline" asChild>
          <Link href={urls.cancel}>Cancelar</Link>
        </Button>
        <Button
          type="submit"
          disabled={!permissions.update || processing}
          className="min-w-[140px]"
        >
          {processing ? (
            <>
              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
              Salvando…
            </>
          ) : (
            <>
              <Save className="h-4 w-4 mr-2" />
              Salvar venda
            </>
          )}
        </Button>
      </div>
    </form>
  );
}

SellsEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

/** "a quantidade não volta", "o preço e o desconto não voltam"…: o que a Jana mudou. */
function oQueMudou(r: RascunhoJanaVenda): string {
  const partes = [r.itens.length > 0 && 'a quantidade', (r.precos?.length ?? 0) > 0 && 'o preço', r.desconto && 'o desconto']
    .filter((p): p is string => Boolean(p));
  const ultimo = partes.pop() ?? 'a quantidade';
  return partes.length === 0 ? `${ultimo} não volta` : `${partes.join(', ')} e ${ultimo} não voltam`;
}

/** UC-JUNICA-36 — a faixa do que a Jana preencheu: antes → depois, o total e o aviso de que não volta. */
function RascunhoDaJana({ rascunho, mexida, onDescartar }: { rascunho: RascunhoJanaVenda; mexida: boolean; onDescartar: () => void }) {
  const reais = (v: string) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const qtd = (v: string) => Number(v).toLocaleString('pt-BR', { maximumFractionDigits: 4 });
  if (rascunho.vencido || !rascunho.total) {
    return (
      <div className="mt-2 rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-sm text-warning-fg" role="status" data-contract="rascunho-venda-jana-vencido">
        <p className="font-medium">A venda mudou depois que a Jana preencheu</p>
        <p>{rascunho.erro ?? 'A Jana tinha sugerido mudar a venda, mas a venda gravada já é outra. Nada foi trocado.'}</p>
      </div>
    );
  }
  return (
    <div className="mt-2 rounded-md border border-border bg-muted px-3 py-2 text-sm text-foreground" role="status" data-contract="rascunho-venda-jana">
      <ul className="list-disc pl-5">
        {rascunho.itens.map((i) => (
          <li key={i.linha}>A Jana preencheu: {i.rotulo} de {qtd(i.de)} para {qtd(i.para)}</li>
        ))}
        {rascunho.precos?.map((p) => (
          <li key={`preco-${p.linha}`}>A Jana preencheu: {p.rotulo} de {p.de_rotulo} para {p.para_rotulo}</li>
        ))}
        {rascunho.desconto && (
          <li>A Jana preencheu: desconto da venda de {rascunho.desconto.de_rotulo} para {rascunho.desconto.para_rotulo}</li>
        )}
      </ul>
      <p className="mt-1 font-medium">O total vai de {reais(rascunho.total.de)} para {reais(rascunho.total.para)}.</p>
      {mexida && <p className="mt-1">Você mudou a venda depois: o Salvar grava o que está na tela.</p>}
      <p className="mt-1 text-muted-foreground">Depois de salvo, {oQueMudou(rascunho)} pelo Desfazer.</p>
      <Button type="button" variant="outline" size="sm" className="mt-2" onClick={onDescartar}>
        Descartar o que a Jana preencheu
      </Button>
    </div>
  );
}
