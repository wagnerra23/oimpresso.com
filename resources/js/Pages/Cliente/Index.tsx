// W1-B3 Cliente/Index — listagem de clientes Inertia/React (MWART F3).
// Refs:
//   - ADR 0104 (MWART canônico) · ADR 0107 (visual gate) · ADR 0149 (pattern reuse)
//   - ADR 0093 (multi-tenant Tier 0) · ADR 0110 (Cockpit V2)
//   - Blueprint Cowork: prototipo-ui/cowork/Wagner/legado/clientes/cowork-app.jsx (MORTO 2026-08-25 — sem fonte no repo)
//   - Reuse pattern de Pages/Sells/Index.tsx (gold-standard W1-A)
// Backend: ContactController::index() — Inertia::render dual via config('mwart.cliente_index.enabled')

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Briefcase,
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronsLeft,
  ChevronsRight,
  CornerDownLeft,
  CreditCard,
  Download,
  Edit,
  Eye,
  Keyboard,
  Layers,
  List,
  Loader2,
  MapPin,
  MoreVertical,
  Phone,
  Plus,
  RotateCcw,
  Search,
  Star,
  Trash2,
  Truck,
  Upload,
  UserCheck,
  UserX,
  Users,
  X,
} from 'lucide-react';
import { toast } from 'sonner';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useRecuoDoTitulo } from '@/Components/cockpit/menu-por-ramo/menu';
import { PageHeaderPrimary } from '@/Components/PageHeader';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetDescription,
} from '@/Components/ui/sheet';
import { Inline } from '@/Components/layout';
import { useCampoEscondido } from '@/Lib/campo-escondido';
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
// Wave C-FE — 5 tabs cadastrais com autosave on blur (ADR 0179).
import IdentificacaoTab from './_drawer/IdentificacaoTab';
import ContatoTab from './_drawer/ContatoTab';
import EnderecoTab, { CAMPOS_DO_ENDERECO, type CampoDoEndereco } from './_drawer/EnderecoTab';
import ComercialTab, { type PriceGroupOption } from './_drawer/ComercialTab';
import ClassificacaoTab from './_drawer/ClassificacaoTab';
// Wave D/E/F — OSs wrapper, IA 4 cards, Auditoria timeline LGPD (ADR 0179).
import OssTab, { type OssSubTabKey } from './_drawer/OssTab';
import IATab from './_drawer/IATab';
// Wagner 2026-05-27 iteracao 2: Placas promovido pra tab principal (botao header).
import PlacasMainTab from './_drawer/PlacasMainTab';
// Wave G — listagem turbinada (avatar HSL hash + Pills semânticos).
import { Avatar as ClienteAvatar } from './_components/Avatar';
import { ActiveChip } from './_components/ActiveChip';
import { tipoDoRascunho } from './_drawer/tipo-do-rascunho';
import { lerTipoLembrado, tipoInicial } from './_drawer/tipo-lembrado';
import { TipoPill, TagChip, FrescorPill, SaldoCell } from './_components/Pills';
// PTDP Onda 2 — KPI strip clicável (5 cards-filtro · substitui 4 KpiCard estáticos).
import {
  KpiStripClickable,
  type KpiCardDef,
  type KpiKey,
} from './_components/KpiStripClickable';

interface ClienteKpis {
  total: number;
  com_os_aberta: number;
  com_atraso: number;
  /** A-15 — clientes com saldo a receber (vencido ou não). Subtítulo e KPI "Com saldo". */
  com_saldo: number;
  // Onda 3 — counts reais server-side (antes estimados client-side sobre a página).
  vips: number;
  sem_compra_90d: number;
  novos_mes: number;
  valor_total_aberto: number | null;
}

interface ClienteRow {
  id: number;
  name: string;
  // PII mascarado server-side — nunca plain digits no client.
  tax_number_masked: string | null;
  cpf_cnpj_masked?: string | null;
  contact_id: string | null;
  mobile: string | null;
  total_os: number;
  os_abertas: number;
  os_atrasadas: number;
  valor_aberto: number | null;
  // G-17 (2026-12-16) — resumo do Extrato na gaveta: soma das vendas válidas e saldo a favor.
  valor_total?: number | null;
  credito_a_favor?: number | null;
  status: 'late' | 'active' | 'idle';
  last_os_at: string | null;
  // UC-CIDX-16 — data da exclusão ('AAAA-MM-DD HH:MM'); só vem no filtro "Excluídos".
  excluido_em?: string | null;
  // Thread cliente/02 — venda mais recente (coluna "Última OS"). null = sem venda.
  last_os?: { id: number; invoice_no: string } | null;
  // Wave C — campos cadastrais opcionais propagados pelo ContactController::index
  // payload defer customers (Wave G expandirá full coverage). Cada Tab usa
  // fallback ?? '' / null nos campos missing.
  // Z-2.1: created_at pra subtitle drawer "cadastrado há Xd".
  created_at?: string | null;
  tipo?: 'PF' | 'PJ' | null;
  fantasia?: string | null;
  ie?: string | null;
  rg?: string | null;
  nascimento?: string | null;
  contato?: string | null;
  cargo?: string | null;
  tamanho_blusa?: string | null;
  tamanho_calca?: string | null;
  tamanho_calcado?: string | null;
  tel?: string | null;
  tel2?: string | null;
  landline?: string | null;
  email?: string | null;
  site?: string | null;
  canal?: 'whatsapp' | 'email' | 'telefone' | 'presencial' | null;
  cep?: string | null;
  endereco?: string | null;
  address_line_1?: string | null;
  numero?: string | null;
  complemento?: string | null;
  bairro?: string | null;
  cidade?: string | null;
  city?: string | null;
  uf?: string | null;
  state?: string | null;
  limite_credito?: number | null;
  prazo_padrao_dias?: number | null;
  // Tabela de preço REAL (FK customer_groups). Substitui o fake tabela_preco_padrao.
  customer_group_id?: number | null;
  tabela_preco_padrao?: string | null;
  pgto_padrao?: string | null;
  // Mensagem exibida como alerta ao vendedor no POS (migrado do Delphi).
  mensagem_venda?: string | null;
  obs_comercial?: string | null;
  segmento?: string | null;
  tags?: string[] | null;
  vip?: boolean | null;
  // Wave G — listagem turbinada (ADR 0179). Server-side em ContactController::buildClienteIndexCustomers.
  avatar_hash_seed?: string | null;     // string p/ HSL determinístico — default = name
  saldo_devedor?: number | null;        // valor_aberto - balance (positivo = cliente nos deve)
  last_purchase_at?: string | null;     // ISO; FrescorPill calcula 4 estados client-side
  // ADR 0188 Onda 4 — flags multi-papel (Drawer seção "Papéis").
  is_customer?: boolean | null;
  is_supplier?: boolean | null;
  is_employee?: boolean | null;
  is_representative?: boolean | null;
  // ADR 0195 Bucket A — flag `bloqueado` (separada de `status` enum derivado).
  // Sells/Financeiro consultam pra impedir checkout/cobrança mesmo quando ativo.
  bloqueado?: boolean | null;
  // Consumidor/fornecedor padrão (walk-in). destroy() protege server-side;
  // front esconde "Excluir" pra ele. Wagner 2026-06-08.
  is_default?: boolean | null;
  /** contacts.contact_status ('active' | 'inactive') — Ativar/Desativar cadastro no ⋮. */
  contact_status?: string | null;
  // Wagner 2026-05-27 iteracao 2 — contador veiculos pro botao header drawer.
  // Lazy: count so existe se modulo OficinaAuto instalado (gate hasTable).
  vehicles_count?: number | null;
  // Wagner 2026-06-01 — contador de anexos (document-notes com media) pro chip
  // "📎 N anexos" no header do drawer. Count server-side em ContactController.
  documents_count?: number | null;
}

interface ListMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
  sort: SortKey;
  dir: SortDir;
}

/** ADR 0188 + ADR 0246 — Slot 2 PT-01 multi-type. 6 valores aceitos. Default `'customer'`. */
export type ContactRoleType = 'customer' | 'supplier' | 'employee' | 'representative' | 'other' | 'all';

/**
 * ADR 0188 — Slot 2 PT-01 ModuleTopNav (sub-tabs ghost).
 *
 * Title H1 + label "Novo X" + count noun mudam por papel. `all` é leitura agregada
 * (sem CTA "Novo") · papéis específicos têm CTA pra criar com pre-fill correto.
 *
 * Pegadinha: `?type=X` no `<a href>` casa com `Route::get('/cliente')` que merge
 * em `request()->query` antes de chamar `ContactController::index()` (routes/web.php).
 */
const SLOT2_TABS: Array<{
  key: ContactRoleType;
  label: string;        // nome completo (mobile + screen reader title)
  shortLabel: string;   // ADR 0189 v3.1: nome encurtado p/ desktop md+
  href: string;
  Icon: typeof Users;
  iconName: string;     // nome lucide (kebab) pro PageHeaderTabs canônico
}> = [
  { key: 'all',            label: 'Todos',          shortLabel: 'Todos',    href: '/cliente?type=all',            Icon: List,      iconName: 'list' },
  { key: 'customer',       label: 'Clientes',       shortLabel: 'Clientes', href: '/cliente?type=customer',       Icon: Users,     iconName: 'users' },
  { key: 'supplier',       label: 'Fornecedores',   shortLabel: 'Fornec.',  href: '/cliente?type=supplier',       Icon: Truck,     iconName: 'truck' },
  { key: 'employee',       label: 'Funcionários',   shortLabel: 'Equipe',   href: '/cliente?type=employee',       Icon: Briefcase, iconName: 'briefcase' },
  { key: 'representative', label: 'Representantes', shortLabel: 'Repr.',    href: '/cliente?type=representative', Icon: UserCheck, iconName: 'user-check' },
  // ADR 0246 (2026-06-03) — categoria "Outros" pra cadastros sem CPF/CNPJ
  // obrigatório (prospects, leads, contatos avulsos, migração legacy WR Comercial).
  { key: 'other',          label: 'Outros',         shortLabel: 'Outros',   href: '/cliente?type=other',          Icon: Layers,    iconName: 'layers' },
];

// Rótulo do contador da barra de filtros, por papel (singular, plural), como o Toolbar do protótipo.
const CONTADOR_ROTULO: Record<ContactRoleType, [string, string]> = {
  customer: ['cliente', 'clientes'],
  supplier: ['fornecedor', 'fornecedores'],
  employee: ['funcionário', 'funcionários'],
  representative: ['representante', 'representantes'],
  other: ['cadastro', 'cadastros'],
  all: ['contato', 'contatos'],
};

const ROLE_TITLE: Record<ContactRoleType, { title: string; singular: string; collective: string }> = {
  customer:       { title: 'Clientes',       singular: 'cliente',       collective: 'cadastrados' },
  supplier:       { title: 'Fornecedores',   singular: 'fornecedor',    collective: 'cadastrados' },
  employee:       { title: 'Funcionários',   singular: 'funcionário',   collective: 'cadastrados' },
  representative: { title: 'Representantes', singular: 'representante', collective: 'cadastrados' },
  // O botão da aba Outros é "Novo cadastro", como o `ROLE_DEFS.other.cta` do protótipo
  // (`clientes-page.jsx`). Antes saía "Novo outros" (medição 2026-11-25, A-05).
  other:          { title: 'Outros',         singular: 'cadastro',      collective: 'cadastrados' },
  all:            { title: 'Contatos',       singular: 'contato',       collective: 'cadastros'   },
};

export interface ClienteIndexPageProps {
  /** ADR 0188 — papel ativo (vindo do `?type=X` URL · backend valida whitelist). */
  activeType?: ContactRoleType;
  kpis: ClienteKpis;
  /**
   * ADR 0189 v3.1 + LEARNINGS AP18 (2026-05-25): counter por papel canon do
   * subnav Zona C. Backend devolve via deferred prop — `undefined` enquanto
   * carrega. NUNCA recalcular via `rows.filter(r => r.type === X)` — rows
   * traz só tipo ativo server-side filtered → outros retornariam 0 (bug).
   */
  tab_counts?: Record<ContactRoleType, number>;
  customers: {
    data: ClienteRow[];
    meta: ListMeta;
  };
  /** UC-CIDX-54 — a ficha pedida no link (`?contact_id=`); null sem pedido ou sem permissão. */
  contatoDoLink?: ClienteRow | null;
  permissions: {
    create: boolean;
    view: boolean;
    import: boolean;
    /** customer.delete || supplier.delete — gate do "Excluir" no menu ⋮. */
    delete: boolean;
    /** customer.update || supplier.update — gate do "Ativar/Desativar cadastro" no menu ⋮. */
    update?: boolean;
    /** customer.view — gate de "Grupos de clientes" e "Mapa de clientes" (as rotas exigem). */
    view_all?: boolean;
    /** UC-SEGU-41 — false: a lista veio sem saldo; a coluna e as abas de venda e pagamento somem. */
    ver_valores?: boolean;
  };
  /**
   * Tabelas de preço REAIS do business (customer_groups id+name). Server-side
   * em ContactController::index (scope business_id). Alimenta o dropdown de
   * tabela de preço no drawer ComercialTab — substitui o enum fake hardcoded.
   */
  priceGroups?: PriceGroupOption[];
  /** P-087 — tabelas de preço (selling_price_groups) do business, pra tabela própria do cliente. */
  sellingPriceGroups?: PriceGroupOption[];
  /** Wagner 2026-05-27 — gate sub-tab "Placas" do OssTab drawer. true se modulo
   *  OficinaAuto ativo no business. Default false (biz=4 Larissa vestuario). */
  oficinaauto_enabled?: boolean;
  /** A loja usa os tamanhos da cliente (regra da loja): a ficha os mostra em qualquer tipo de pessoa (UC-VLOJ-806). */
  tamanhosDaCliente?: boolean;
}

// 'excluidos' (UC-CIDX-16) não fica em STATUS_FILTER_VALUES: não volta pelo ?status= nem pelo
// localStorage — só pelo ?excluidos=1 que o próprio filtro põe na URL ao recarregar do servidor.
/** Id de tela do cadastro que ainda não existe no servidor (UC-VLOJ-805). */
const CADASTRO_NOVO = -1;

type StatusFilter = '' | 'late' | 'active' | 'idle' | 'excluidos';
type SortKey = 'recent' | 'name' | 'total_os' | 'valor_aberto' | 'last_os_at';
type SortDir = 'asc' | 'desc';

const STATUS_FILTER_STORAGE_KEY = 'oimpresso.cliente.lastStatus';
const STATUS_FILTER_VALUES = ['', 'late', 'active', 'idle'] as const;
const PER_PAGE_OPTIONS = [25, 50, 100];

const STATUS_LABEL: Record<string, string> = {
  late: 'Atrasado',
  active: 'Ativo',
  idle: 'Sem OS',
};

const STATUS_STYLE: Record<string, string> = {
  late: 'bg-destructive-soft text-destructive-fg border-destructive/20',
  active: 'bg-info-soft text-info-fg border-info/20',
  idle: 'bg-muted text-muted-foreground border-border',
};

const formatDate = (iso: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
  }).format(d);
};

function readStoredStatusFilter(): StatusFilter {
  if (typeof window === 'undefined') return '';
  try {
    const params = new URLSearchParams(window.location.search);
    if (params.get('excluidos') === '1') return 'excluidos';
    const fromUrl = params.get('status');
    if (fromUrl !== null && (STATUS_FILTER_VALUES as readonly string[]).includes(fromUrl)) {
      return fromUrl as StatusFilter;
    }
  } catch (_) { /* SSR */ }
  try {
    const v = window.localStorage.getItem(STATUS_FILTER_STORAGE_KEY);
    if (v !== null && (STATUS_FILTER_VALUES as readonly string[]).includes(v)) {
      return v as StatusFilter;
    }
  } catch (_) { /* localStorage indisponível */ }
  return '';
}

/** Nome da linha: o nome; sem ele, a fantasia; sem os dois, vazio (a célula mostra "Sem nome"). */
function nomeDeExibicao(row: { name?: string | null; fantasia?: string | null }): string {
  return (row.name ?? '').trim() || (row.fantasia ?? '').trim();
}

// ─── Wave G — Constantes filtros + hook useFavoritos ─────────────────────────

const TIPO_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'PF', label: 'Pessoa física' },
  { value: 'PJ', label: 'Pessoa jurídica' },
];

const UF_OPTIONS = [
  'AC','AL','AM','AP','BA','CE','DF','ES','GO','MA','MG','MS','MT',
  'PA','PB','PE','PI','PR','RJ','RN','RO','RR','RS','SC','SE','SP','TO',
];

const TAG_OPTIONS = [
  'varejo','atacado','corporativo','evento','parceiro','agência','governo','vip','reincidente',
];

const STALE_OPTIONS: Array<{ value: string; label: string }> = [
  { value: '15', label: '15 dias' },
  { value: '30', label: '30 dias' },
  { value: '90', label: '90 dias' },
  { value: '180', label: '6 meses' },
  { value: '365', label: '1 ano' },
];

const SALDO_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'devedor', label: 'Em débito' },
  { value: 'zerado', label: 'Sem saldo' },
];

const FAVORITOS_STORAGE_KEY = 'oimpresso.cliente.favoritos';

/**
 * Wave G — Hook Star pessoal localStorage.
 *
 * Per-USER per-BROWSER (Q1 wave-G decisão: client-only, sem sync server).
 * Coluna `favorito_users` JSON em Contact existe (Wave B migration) mas é
 * reservada pra futura sync server-side opcional. Por ora, localStorage cobre
 * 100% da UX da Larissa biz=4 ROTA LIVRE (1 usuário só).
 *
 * Edge: SSR / localStorage indisponível → Set vazio (não quebra render).
 */
function useFavoritos(): { favs: Set<number>; toggle: (id: number) => void; isFav: (id: number) => boolean } {
  const [favs, setFavs] = useState<Set<number>>(() => {
    if (typeof window === 'undefined') return new Set();
    try {
      const raw = window.localStorage.getItem(FAVORITOS_STORAGE_KEY);
      if (!raw) return new Set();
      const parsed = JSON.parse(raw);
      if (!Array.isArray(parsed)) return new Set();
      return new Set(parsed.filter((x) => typeof x === 'number'));
    } catch {
      return new Set();
    }
  });

  const toggle = useCallback((id: number) => {
    setFavs((cur) => {
      const next = new Set(cur);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      try {
        window.localStorage.setItem(FAVORITOS_STORAGE_KEY, JSON.stringify([...next]));
      } catch (_) { /* localStorage indisponível — silencia */ }
      return next;
    });
  }, []);

  const isFav = useCallback((id: number) => favs.has(id), [favs]);

  return { favs, toggle, isFav };
}

export default function ClienteIndex(props: ClienteIndexPageProps) {
  const verValores = props.permissions.ver_valores !== false;
  const [statusFilter, setStatusFilter] = useState<StatusFilter>(() => readStoredStatusFilter());
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  useEffect(() => {
    const t = setTimeout(() => setSearch(searchInput.trim()), 300);
    return () => clearTimeout(t);
  }, [searchInput]);

  // Fix 2026-05-26 — search server-side via router.reload. Antes filtrava
  // `rows` em memória (página paginada do backend) → busca só achava entre
  // os 25-50 da página atual. Agora `q` vai pro Controller, bate LIKE em
  // name/tax_number/mobile/contact_id/fantasia (ADR 0093 multi-tenant scope
  // já no Builder). Debounce 300ms já existente acima evita request por
  // keystroke. Skip primeiro render (mount) pra não disparar reload vazio.
  const isSearchMounted = useRef(false);
  useEffect(() => {
    if (!isSearchMounted.current) {
      isSearchMounted.current = true;
      return;
    }
    router.reload({
      only: ['customers'],
      data: { q: search || undefined, page: 1, per_page: perPageRef.current, sort: sortRef.current.key, dir: sortRef.current.dir },
      preserveScroll: true,
      preserveState: true,
    });
  }, [search]);

  const [page, setPage] = useState(1);
  // Default 50 = default do backend (ContactController per_page). Antes era 25 e
  // o placar mostrava "/ N" do servidor (50) divergindo do dropdown — bug Wagner.
  const [perPage, setPerPage] = useState(50);
  // Lê o perPage atual dentro do effect de busca sem virar dep (evita reload duplo
  // ao trocar página + mantém o tamanho de página ao buscar).
  const perPageRef = useRef(perPage);
  perPageRef.current = perPage;
  // Default 'recent' (id desc) — job-aligned, sem lixo alfabético de símbolo no topo.
  const [sortKey, setSortKey] = useState<SortKey>('recent');
  const [sortDir, setSortDir] = useState<SortDir>('desc');
  // Lê o sort atual nos reloads sem virar dep (igual perPageRef).
  const sortRef = useRef({ key: sortKey, dir: sortDir });
  sortRef.current = { key: sortKey, dir: sortDir };
  const [openContactId, setOpenContactId] = useState<number | null>(null);
  // 2026-06-08 (Wagner "arrumar botões da contacts") — aba-alvo do drawer ao abrir.
  // Consolidação ADR 0179: o menu ⋮ da linha não manda mais pra Blade legacy
  // (/contacts/{id}, /contacts/{id}/edit, /contacts/ledger). Tudo abre o drawer
  // 760 — "Editar" cai na Identificação, "Extrato" cai em Operações›Extrato.
  const [openTab, setOpenTab] = useState<DrawerTab>('identificacao');
  // Entrada única do drawer: garante reset da aba-alvo em cada abertura (sem
  // herdar a aba da última ação — ex: abrir via Extrato e depois clicar a linha).
  const openDrawer = useCallback((id: number, tab: DrawerTab = 'identificacao') => {
    setOpenTab(tab);
    setOpenContactId(id);
  }, []);

  // 2026-06-08 (Wagner "exclusão de contato pela tela") — soft delete via
  // DELETE /contacts/{id} (ContactController::destroy). O backend é a fonte de
  // verdade das travas: escopo business_id (Tier 0 ADR 0093), bloqueia se há
  // qualquer transação/venda/OS, protege is_default e grava ActivityLog
  // (LGPD). Aqui só confirmamos e tratamos o JSON {success,msg}.
  const [deleteTarget, setDeleteTarget] = useState<ClienteRow | null>(null);
  const [deleting, setDeleting] = useState(false);
  const confirmDelete = useCallback(async () => {
    if (!deleteTarget || deleting) return;
    setDeleting(true);
    try {
      const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const r = await fetch(`/contacts/${deleteTarget.id}`, {
        method: 'DELETE',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const json = await r.json().catch(() => ({ success: false }));
      if (r.ok && json?.success) {
        toast.success(json.msg || 'Contato excluído.');
        // Se o drawer do excluído estiver aberto, fecha. Recarrega a lista.
        if (openContactId === deleteTarget.id) setOpenContactId(null);
        setDeleteTarget(null);
        router.reload({ only: ['customers', 'kpis', 'tab_counts'], preserveScroll: true });
      } else {
        // Caso típico: contato com vendas/OS — backend devolve success:false +
        // msg "você não pode excluir este contato". Mantém o dialog aberto.
        toast.error(json?.msg || 'Não foi possível excluir este contato.');
      }
    } catch {
      toast.error('Falha de rede ao excluir. Verifique a conexão e tente de novo.');
    } finally {
      setDeleting(false);
    }
  }, [deleteTarget, deleting, openContactId]);

  // ADR 0179 evolução 2026-05-25 — "Novo cliente" via drawer 760 modo 'novo'.
  // State declarado aqui; callback (que depende de activeType) está DEPOIS
  // da declaração de activeType pra evitar Temporal Dead Zone (TDZ).
  // Draft placeholder otimista — alimenta ClienteSheet com row sintética pro
  // drawer renderizar tabs ANTES do router.reload trazer a row real do backend.
  // Sem isso, ClienteSheet faz rows.find(id) que retorna null pra draft recém
  // criado fora da página paginada da listagem → tabs vazias.
  const [draftContact, setDraftContact] = useState<ClienteRow | null>(null);

  // UC-CIDX-56 — a ficha grava campo a campo; a lista recarrega ao fechar a gaveta, se algo foi gravado.
  // O campo que perdeu o foco no clique em "Salvar" termina de gravar com a gaveta já fechada: aí
  // recarrega na hora. Antes a linha ficava "Sem nome" até a pessoa recarregar a página.
  const gavetaAberta = useRef(false);
  gavetaAberta.current = openContactId !== null;
  // O id aberto agora: a busca do CNPJ termina depois de o cadastro novo ganhar o id dele.
  const idAberto = useRef(openContactId);
  idAberto.current = openContactId;
  const gravouNaFicha = useRef(false);
  const recarregarLista = useCallback(() => {
    gravouNaFicha.current = false;
    router.reload({ only: ['customers', 'kpis', 'tab_counts'] });
  }, []);
  const aoGravarNaFicha = useCallback(() => {
    if (gavetaAberta.current) gravouNaFicha.current = true;
    else recarregarLista();
  }, [recarregarLista]);

  // UC-CIDX-54 — `/cliente/{id}` cai em `?contact_id={id}&tab=…`: abre a gaveta quando a ficha chega.
  // Ela entra pelo mesmo `draftContact` do cadastro novo, porque pode não estar na página atual.
  // Uma vez por id: recarregar a lista não reabre a gaveta que a pessoa fechou.
  const contatoDoLink = props.contatoDoLink ?? null;
  const linkAberto = useRef<number | null>(null);
  useEffect(() => {
    if (!contatoDoLink || linkAberto.current === contatoDoLink.id) return;
    linkAberto.current = contatoDoLink.id;
    setDraftContact(contatoDoLink);
    openDrawer(contatoDoLink.id, abaDoLink());
  }, [contatoDoLink, openDrawer]);

  // Wave G — 5 filtros adicionais (Status legacy já tratado em statusFilter).
  // Tipo PF/PJ · UF (27) · Tags (multi) · Sem compra há (5 ranges) · Saldo (devedor/zerado).
  const [tipoFilter, setTipoFilter] = useState<string>('');
  const [ufFilter, setUfFilter] = useState<string>('');
  const [tagsFilter, setTagsFilter] = useState<string[]>([]);
  const [staleFilter, setStaleFilter] = useState<string>('');
  const [saldoFilter, setSaldoFilter] = useState<string>('');
  // Grupo de clientes (FK `customer_group_id`), como o filtro "Grupo" do protótipo. Filtra a
  // página carregada, igual aos outros filtros desta barra (os grupos vêm em `priceGroups`).
  const [grupoFilter, setGrupoFilter] = useState<string>('');

  // PTDP Onda 2 — KPI strip clicável (5 cards-filtro).
  // Filtros adicionais (não cobertos pelos 6 FilterDropdown): novos do mês.
  const [activeKpiKey, setActiveKpiKey] = useState<KpiKey | null>(null);
  const [recentMonthFilter, setRecentMonthFilter] = useState(false);

  // PTDP Onda 2 — handler aplicar/desaplicar KPI card.
  const applyKpiCard = useCallback((card: KpiCardDef | null) => {
    if (!card) {
      setActiveKpiKey(null);
      setStatusFilter('');
      setTagsFilter([]);
      setStaleFilter('');
      setSaldoFilter('');
      setRecentMonthFilter(false);
      return;
    }
    setActiveKpiKey(card.key);
    setStatusFilter((card.filters.statusFilter ?? '') as StatusFilter);
    setTagsFilter(card.filters.tagsFilter ?? []);
    setStaleFilter(card.filters.staleFilter ?? '');
    setSaldoFilter(card.filters.saldoFilter ?? '');
    setRecentMonthFilter(card.filters.recentMonthFilter ?? false);
  }, []);

  // Wave G — Star pessoal localStorage (per-user per-browser).
  const { toggle: toggleFav, isFav } = useFavoritos();

  // KB-9.75 N2/N3/P2 — Slice A (Wagner approved 2026-05-21):
  // ⌘K (palette) · ? (cheat-sheet) · J/K (row nav) · Enter (open) · / (focus search)
  const searchInputRef = useRef<HTMLInputElement>(null);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [cheatOpen, setCheatOpen] = useState(false);
  const [focusedIndex, setFocusedIndex] = useState<number | null>(null);

  useEffect(() => {
    try {
      window.localStorage.setItem(STATUS_FILTER_STORAGE_KEY, statusFilter);
    } catch (_) { /* localStorage indisponível */ }
  }, [statusFilter]);

  // UC-CIDX-16 — "Excluídos" vem do servidor (cadastros com deleted_at). Entrar ou sair do
  // filtro recarrega a lista; `excluidos: undefined` tira o parâmetro da URL.
  const modoExcluidos = statusFilter === 'excluidos';
  const modoExcluidosMontado = useRef(false);
  useEffect(() => {
    if (!modoExcluidosMontado.current) {
      modoExcluidosMontado.current = true;
      return;
    }
    router.reload({
      only: ['customers'],
      data: { excluidos: modoExcluidos ? 1 : undefined, page: 1 },
    });
  }, [modoExcluidos]);

  const [restaurando, setRestaurando] = useState<number | null>(null);
  const restaurar = useCallback(async (row: ClienteRow) => {
    if (restaurando !== null) return;
    setRestaurando(row.id);
    try {
      const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const r = await fetch(`/contacts/${row.id}/restore`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      const json = await r.json().catch(() => null);
      if (r.ok && json?.success) {
        toast.success(json.msg || 'Cadastro restaurado.');
        router.reload({ only: ['customers', 'kpis', 'tab_counts'] });
      } else {
        toast.error(json?.msg || 'Não foi possível restaurar este cadastro.');
      }
    } catch {
      toast.error('Falha de rede ao restaurar. Verifique a conexão e tente de novo.');
    } finally {
      setRestaurando(null);
    }
  }, [restaurando]);

  // Ativar/Desativar cadastro pelo ⋮ da linha, como no protótipo ("muda na hora, avisa e deixa
  // desfazer"). Usa o endpoint que a ficha já usava (ContactController::updateStatus): manda o estado
  // pedido, e não "inverta", para não reativar um cadastro que outra pessoa acabou de desativar.
  const [alternandoStatus, setAlternandoStatus] = useState<number | null>(null);
  const enviarStatusCadastro = useCallback(async (row: ClienteRow, status: 'active' | 'inactive'): Promise<boolean> => {
    const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
    const fd = new FormData();
    fd.append('status', status);
    const r = await fetch(`/contacts/update-status/${row.id}`, {
      method: 'POST',
      body: fd,
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    const json = await r.json().catch(() => null);
    return r.ok && !!json?.success;
  }, []);
  const alternarStatusCadastro = useCallback(async (row: ClienteRow) => {
    if (alternandoStatus !== null) return;
    const estavaAtivo = (row.contact_status ?? 'active') === 'active';
    const novo = estavaAtivo ? 'inactive' : 'active';
    setAlternandoStatus(row.id);
    try {
      if (await enviarStatusCadastro(row, novo)) {
        router.reload({ only: ['customers', 'kpis', 'tab_counts'] });
        toast.success(estavaAtivo ? `Cadastro de ${row.name} desativado.` : `Cadastro de ${row.name} ativado.`, {
          action: {
            label: 'Desfazer',
            onClick: () => {
              void enviarStatusCadastro(row, estavaAtivo ? 'active' : 'inactive').then((ok) => {
                if (ok) router.reload({ only: ['customers', 'kpis', 'tab_counts'] });
                else toast.error('Não foi possível desfazer. Altere o cadastro de novo pelo menu.');
              });
            },
          },
        });
      } else {
        toast.error('Não foi possível alterar este cadastro.');
      }
    } catch {
      toast.error('Falha de rede ao alterar o cadastro. Verifique a conexão e tente de novo.');
    } finally {
      setAlternandoStatus(null);
    }
  }, [alternandoStatus, enviarStatusCadastro]);

  useEffect(() => {
    setPage(1);
  }, [statusFilter, search, sortKey, sortDir, perPage, tipoFilter, ufFilter, tagsFilter, staleFilter, saldoFilter, grupoFilter, recentMonthFilter]);

  const rows = props.customers?.data ?? [];
  const meta = props.customers?.meta ?? null;
  const kpis = props.kpis;
  // ADR 0188 — Slot 2 PT-01 multi-type. Backend valida whitelist + default 'customer'.
  const activeType: ContactRoleType = props.activeType ?? 'customer';

  // ADR 0179 evolução 2026-05-25 — "Novo cliente" via drawer 760 modo 'novo'.
  // UC-VLOJ-805 — a gaveta abre sobre um cadastro que só existe na tela (id -1). POST /cliente/draft cria no
  // servidor quando há nome; abrir e desistir não deixa mais um "Sem nome" na lista. Dali em diante,
  // autosave on blur preenche conforme user digita. Substitui /contacts/create Blade
  // (que tinha bugs Inertia handler + validation errors invisíveis na Blade).
  // Declarado AQUI (após activeType) pra evitar Temporal Dead Zone — hotfix TDZ.
  const createNewContactDraft = useCallback(() => {
    const placeholderContact: ClienteRow = {
      id: CADASTRO_NOVO,
      name: '',
      tax_number_masked: null,
      contact_id: null,
      mobile: null,
      total_os: 0,
      os_abertas: 0,
      os_atrasadas: 0,
      valor_aberto: 0,
      status: 'idle',
      last_os_at: null,
      avatar_hash_seed: '',
      cidade: null,
      uf: null,
      saldo_devedor: 0,
      last_purchase_at: null,
      created_at: new Date().toISOString(),
      // UC-CIDX-48 — o cadastro novo sem tipo abre em PF (cliente de balcão); fornecedor novo sem
      // escolha lembrada continua abrindo em PJ.
      tipo: tipoDoRascunho(activeType) === 'supplier' && lerTipoLembrado() === null ? 'PJ' : null,
      fantasia: null,
      tags: [],
      segmento: null,
      vip: false,
    } as unknown as ClienteRow;
    setDraftContact(placeholderContact);
    setOpenTab('identificacao');
    setOpenContactId(CADASTRO_NOVO);
  }, [activeType]);

  const criarCadastro = useCallback(async (nome: string): Promise<{ id: number } | { erro: string }> => {
    try {
      const r = await fetch('/cliente/draft', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        // UC-CIDX-45 — `papel` faz o cadastro das abas Funcionários/Representantes/Outros
        // nascer no papel da aba (o servidor ignora nas demais).
        body: JSON.stringify({ type: tipoDoRascunho(activeType), papel: activeType, nome }),
      });
      const j = (await r.json().catch(() => ({}))) as { id?: number; errors?: { nome?: string[] } };
      if (r.ok && Number(j.id) > 0) return { id: Number(j.id) };
      if (r.status === 403) return { erro: 'Você não tem permissão para criar este cadastro.' };
      return { erro: j.errors?.nome?.[0] ?? 'Não foi possível criar o cadastro. Tente de novo.' };
    } catch {
      return { erro: 'Falha de rede: o cadastro ainda não foi criado. Tente de novo.' };
    }
  }, [activeType]);

  // O cadastro nasceu: a gaveta aberta passa a ser a dele, com o que já foi digitado. Fechada, só a lista muda.
  const aoCriarCadastro = useCallback((id: number, campos: Record<string, unknown>) => {
    if (gavetaAberta.current) {
      setDraftContact((prev) => (prev && prev.id === CADASTRO_NOVO ? ({ ...prev, ...campos, id, name: String(campos.nome ?? '').trim() } as ClienteRow) : prev));
      setOpenContactId((atual) => (atual === CADASTRO_NOVO ? id : atual));
    }
    aoGravarNaFicha();
  }, [aoGravarNaFicha]);

  const filteredRows = useMemo(() => {
    let r = rows;
    // "Excluídos" é filtro do servidor (onlyTrashed); os demais filtram a página em memória.
    if (statusFilter && statusFilter !== 'excluidos') r = r.filter((x) => x.status === statusFilter);
    // Fix 2026-05-26 — busca por nome/tax_number/mobile MIGROU pro backend
    // (useEffect [search] acima dispara router.reload com `q`). Aqui rows
    // já vem filtrado server-side; filtro client-side seria duplicado e
    // amputaria resultados que casam o `q` SQL mas não o regex JS (acentos,
    // case). Filtros locais abaixo continuam (tipo/UF/tags/stale/saldo).
    // Wave G — filtros novos. Cada um é AND independente (espelha protótipo Cowork).
    if (tipoFilter) r = r.filter((x) => x.tipo === tipoFilter);
    if (ufFilter) r = r.filter((x) => (x.uf ?? x.state ?? '') === ufFilter);
    if (grupoFilter) r = r.filter((x) => String(x.customer_group_id ?? '') === grupoFilter);
    if (tagsFilter.length > 0) {
      // Multi-select: cliente deve ter TODAS as tags marcadas (AND, não OR).
      // Espelha protótipo Cowork (clientes-table.jsx: `fTags.every(t => c.tags.includes(t))`).
      r = r.filter((x) => {
        const xt = x.tags ?? [];
        return tagsFilter.every((t) => xt.includes(t));
      });
    }
    if (staleFilter) {
      const days = parseInt(staleFilter, 10);
      if (!Number.isNaN(days)) {
        const cutoff = Date.now() - days * 86400000;
        r = r.filter((x) => {
          // "Sem compra há X dias" — last_purchase_at deve ser anterior ao cutoff
          // OU não existir (cliente sem histórico = inclui no filtro stale).
          if (!x.last_purchase_at) return true;
          const t = new Date(x.last_purchase_at).getTime();
          if (Number.isNaN(t)) return true;
          return t < cutoff;
        });
      }
    }
    if (saldoFilter === 'devedor') {
      r = r.filter((x) => (x.saldo_devedor ?? x.valor_aberto ?? 0) > 0);
    } else if (saldoFilter === 'zerado') {
      r = r.filter((x) => {
        const s = x.saldo_devedor ?? x.valor_aberto ?? 0;
        return s <= 0;
      });
    }
    // PTDP Onda 2 — KPI "Novos este mês" · client-side via created_at.
    if (recentMonthFilter) {
      const monthStart = new Date();
      monthStart.setDate(1);
      monthStart.setHours(0, 0, 0, 0);
      const startTs = monthStart.getTime();
      r = r.filter((x) => {
        if (!x.created_at) return false;
        const t = new Date(x.created_at).getTime();
        return !Number.isNaN(t) && t >= startTs;
      });
    }
    return r;
  }, [rows, statusFilter, tipoFilter, ufFilter, tagsFilter, staleFilter, saldoFilter, grupoFilter, recentMonthFilter]);

  // Opções do filtro Grupo: os grupos de cliente da empresa (customer_groups, escopo business_id no
  // ContactController::index — a mesma lista da tabela de preço da aba Comercial).
  const gruposOptions = useMemo(
    () => (props.priceGroups ?? []).map((g) => ({ value: String(g.id), label: g.name })),
    [props.priceGroups],
  );

  // Contador da barra de filtros. Filtro da página ("Excluídos" é do servidor e não conta aqui).
  const filtrosDaPaginaAtivos = !!(
    (statusFilter && statusFilter !== 'excluidos') || tipoFilter || ufFilter || tagsFilter.length > 0 ||
    staleFilter || saldoFilter || grupoFilter || recentMonthFilter
  );
  const contadorTexto = (() => {
    if (filtrosDaPaginaAtivos) {
      return `${filteredRows.length.toLocaleString('pt-BR')} de ${rows.length.toLocaleString('pt-BR')} nesta página`;
    }
    const total = meta?.total ?? rows.length;
    const [um, varios] = CONTADOR_ROTULO[activeType];
    return total === 1 ? `1 ${um} encontrado` : `${total.toLocaleString('pt-BR')} ${varios} encontrados`;
  })();

  // Onda 3 (2026-06-12) — os 5 counts dos KPI cards agora vêm TODOS reais do backend
  // (`kpis.*`, scoped business_id). Removido o estimado client-side sobre as 50 rows da
  // página (que mostrava "número sem prova": VIPs/Sem90/Novos da amostra, não do negócio).

  // KB-9.75 Slice A — reset row focus when the result set shrinks/changes.
  useEffect(() => {
    setFocusedIndex(null);
  }, [search, statusFilter, sortKey, sortDir, page]);

  // KB-9.75 Slice A — global keydown listener (Tier A skill "Charter Anti-pattern: no sessionStorage")
  // Gates: skip when typing in inputs/textareas and when any modal is open (palette/cheat have own handlers).
  useEffect(() => {
    const isTypingTarget = (target: EventTarget | null): boolean => {
      if (!(target instanceof HTMLElement)) return false;
      const tag = target.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
      if (target.isContentEditable) return true;
      return false;
    };

    const onKey = (e: KeyboardEvent) => {
      // ⌘K / Ctrl+K — global trigger, even inside inputs (matches Slack/Linear/GitHub).
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setPaletteOpen(true);
        return;
      }

      // Suspend all other shortcuts while a modal is open OR while typing in form fields.
      if (paletteOpen || cheatOpen) return;
      if (isTypingTarget(e.target)) return;

      if (e.key === '?') {
        e.preventDefault();
        setCheatOpen(true);
        return;
      }

      if (e.key === '/') {
        e.preventDefault();
        searchInputRef.current?.focus();
        searchInputRef.current?.select();
        return;
      }

      if (e.key === 'j' || e.key === 'J') {
        if (filteredRows.length === 0) return;
        e.preventDefault();
        setFocusedIndex((i) => (i === null ? 0 : Math.min(i + 1, filteredRows.length - 1)));
        return;
      }

      if (e.key === 'k' || e.key === 'K') {
        if (filteredRows.length === 0) return;
        e.preventDefault();
        setFocusedIndex((i) => (i === null ? filteredRows.length - 1 : Math.max(i - 1, 0)));
        return;
      }

      if (e.key === 'Enter' && focusedIndex !== null) {
        e.preventDefault();
        const row = filteredRows[focusedIndex];
        if (row && !row.excluido_em) openDrawer(row.id);
        return;
      }

      if (e.key === 'Escape' && focusedIndex !== null) {
        setFocusedIndex(null);
        return;
      }
    };

    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [paletteOpen, cheatOpen, filteredRows, focusedIndex, openDrawer]);

  // Sort server-side (bug Wagner): antes só mexia state e NÃO re-buscava (cabeçalho
  // morto, igual paginação). Agora manda sort/dir pro backend (whitelist) e reseta
  // pra página 1. name=asc default; demais (recent/total_os/valor_aberto/last_os_at)=desc.
  const handleSort = useCallback((key: SortKey) => {
    const newDir: SortDir = key === sortKey
      ? (sortDir === 'asc' ? 'desc' : 'asc')
      : (key === 'name' ? 'asc' : 'desc');
    setSortKey(key);
    setSortDir(newDir);
    setPage(1);
    router.reload({
      only: ['customers'],
      data: { q: search || undefined, page: 1, per_page: perPageRef.current, sort: key, dir: newDir },
    });
  }, [sortKey, sortDir, search]);

  // Wave G — pills array removido (substituído por 6 FilterDropdown — ver nav acima).
  // KPIs/contadores ficam no header (subtítulo inline) + count "X de Y" ao lado dos filtros.

  // ADR 0189 v3.1 + LEARNINGS AP18 (2026-05-25): counter por tab vem do
  // backend via `props.tab_counts` (deferred). NUNCA via `rows.filter`
  // porque rows traz só tipo ativo (server-side filtered) → outros
  // tipos retornariam 0 (bug detectado em prod 2026-05-25).
  // Fallback {0,0,0,0,0} enquanto deferred carrega.
  const tabCounts: Record<ContactRoleType, number> = props.tab_counts ?? {
    all:            kpis?.total ?? 0,
    customer:       0,
    supplier:       0,
    employee:       0,
    representative: 0,
  };

  // Barra de abas canônica (PageHeaderTabs) — faixa própria abaixo do header,
  // fiel ao protótipo cadastro (`.cli-moduletopnav`): label completo + ícone +
  // badge de contagem ([W] 2026-07-14: trazer contadores de volta).
  const { cabecalho, recuo } = useRecuoDoTitulo<HTMLElement>();
  const contactGhosts = SLOT2_TABS.map((t) => ({
    key: t.key,
    label: t.label,
    href: t.href,
    icon: t.iconName,
    badge: tabCounts[t.key],
  }));

  return (
    /* canon v3.4 (Wagner 2026-05-25): bg-page-cream substitui bg-slate-50 — fundo cream
       warm hue 90 espelha `.cockpit` /sells canon Cowork. Cria afinidade visual com cards
       brancos (mesma família temperatura) sem competir com filtros coloridos.
       Token `--color-page-cream` definido em resources/css/inertia.css @theme block. */
    <div className="flex-1 bg-page-cream py-4">
     {/* Fluid layout — Wagner 2026-05-25: tabela contatos usa 100% da largura disponível
         (pattern Linear/Notion/Stripe Dashboard em listas). `w-full px-6` (24px respiro
         lateral) + `py-4` (16px respiro topo+rodapé) — Wagner pediu "respiro nas laterais
         e em cima".
         canon v3.8 (Wagner 2026-05-25): space-y-3 (12px) → space-y-4 (16px) — gaps maiores
         entre blocos (Header→KPI→Toolbar→Tabela) pra cada um respirar melhor. */}
     <div className="w-full px-6 space-y-2">
      {/* ───── BLOCO 1 · HEADER TRANSPARENTE + border-b warm (canon v3.4 polish · 2026-05-25) ─────
          Wagner pediu remover `bg-background border rounded-t-lg` pra header herdar
          o cream `--color-page-cream` do parent — espelha `/sells` canon Cowork exato.
          v3.4 polish: adicionado `border-b` warm pra criar linha divisora visual entre
          BLOCO 1 e BLOCO 2 (espelha `.vd-toolbar` border-bottom em /sells).
          dark-aware (2026-07-15): `var(--border)` (light 0.90 warm → dark 0.34) substitui
          o hardcoded `oklch(0.93 0.004 90)` que ficava claro no tema dark. */}
      <header
        ref={cabecalho}
        data-contract="header-identidade"
        className="border-b overflow-visible"
        style={{ borderBottomColor: 'var(--border)' }}
      >
        {/* Wagner 2026-05-25: BLOCO 1 header padding canon Vendas (referência /sells):
            pt-6 px-6 pb-3.5 (24px topo+lateral · 14px rodapé). Bottom menor pra underline
            da tab ativa casar com border-bottom do card via -mb-px (pattern canon). */}
        {/* Linha embaixo da faixa do título, acima das abas — a mesma da Fabricação
            (`.mfg-root .os-page-h{border-bottom:1px solid var(--border)}`). No protótipo
            (`clientes-page.jsx`) o título é o `PageHeader` do DS, que traz essa linha, e as abas
            vêm logo depois. Até 2026-12-10 só existia a linha de baixo das abas ([F]). */}
        <div
          className="flex items-center gap-4 pt-6 px-6 pb-3.5 min-h-[60px] border-b"
          style={{ borderBottomColor: 'var(--border)', ...recuo }}
        >
          {/* ZONA L · identidade */}
          <div className="flex-1 min-w-0">
            {/* H1 22px peso 600 — o do protótipo (`clientes-page.jsx`, cabeçalho `.os-page-h`),
                medido nos dois lados em 2026-11-21. Até essa data era 700 (canon v3.2 de 2026-05-25,
                que espelhava /sells). */}
            <h1 className="text-[22px] font-semibold tracking-tight text-[color:var(--text)] leading-snug">
              {ROLE_TITLE[activeType].title}
            </h1>
            <p className="text-xs text-[color:var(--text-mute)] mt-0.5 tabular-nums">
              {(kpis?.total ?? 0).toLocaleString('pt-BR')} {ROLE_TITLE[activeType].collective}
              {' · '}
              {(kpis?.com_os_aberta ?? 0).toLocaleString('pt-BR')} {(kpis?.com_os_aberta ?? 0) === 1 ? 'ativo' : 'ativos'}
              {(kpis?.com_saldo ?? 0) > 0 && (
                <>
                  {' · '}
                  <strong className="text-destructive font-medium">
                    {(kpis.com_saldo).toLocaleString('pt-BR')} com saldo
                  </strong>
                </>
              )}
            </p>
          </div>

          {/* ZONA C · subnav MOVIDA pra faixa própria abaixo do header ([W] 2026-07-14:
              "mesma posição do Clientes/protótipo em todas") — ver <PageHeaderTabs> logo após o header. */}

          {/* ZONA R · actions (apenas ⋮ + primary roxo) */}
          <div className="flex-shrink-0 flex items-center gap-1.5">
            {(props.permissions.import || props.permissions.view) && (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  {/* AP17 LEARNINGS: ghost puro (border-0) · Decisão #2 ícones: size 16 stroke 1.75 vector-effect */}
                  <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Mais ações"
                    title="Importar / Exportar / Grupos"
                    className="h-8 w-8 border-0"
                  >
                    <MoreVertical
                      className="h-4 w-4 shrink-0"
                      strokeWidth={1.75}
                      style={{ vectorEffect: 'non-scaling-stroke' }}
                    />
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="cw-dropdown-content w-56">
                  {/* SEÇÃO DADOS — ADR 0189 v3.1 SPEC §4.5 */}
                  {(props.permissions.import || props.permissions.view) && (
                    <>
                      <div className="px-2 pt-2 pb-1 text-[10.5px] font-semibold uppercase tracking-wider text-muted-foreground">
                        Dados
                      </div>
                      {props.permissions.import && (
                        <DropdownMenuItem asChild>
                          <a href="/contacts/import">
                            <Upload className="mr-2 h-4 w-4 shrink-0" strokeWidth={1.75} style={{ vectorEffect: 'non-scaling-stroke' }} />
                            Importar
                          </a>
                        </DropdownMenuItem>
                      )}
                      {props.permissions.view && (
                        <DropdownMenuItem asChild>
                          <a href="/cliente/export" title="Baixar CSV de contatos (UTF-8)">
                            <Download className="mr-2 h-4 w-4 shrink-0" strokeWidth={1.75} style={{ vectorEffect: 'non-scaling-stroke' }} />
                            Exportar CSV
                          </a>
                        </DropdownMenuItem>
                      )}
                      {props.permissions.view_all && <DropdownMenuSeparator />}
                    </>
                  )}
                  {/* SEÇÃO CONFIGURAÇÃO — só aparece com customer.view (os dois itens exigem). */}
                  {props.permissions.view_all && (
                    <div className="px-2 pt-1 pb-1 text-[10.5px] font-semibold uppercase tracking-wider text-muted-foreground">
                      Configuração
                    </div>
                  )}
                  {/* As duas rotas exigem customer.view: sem ela, quem só vê os próprios clientes
                      recebia 403 ao clicar em "Grupos de clientes". "Mapa de clientes" vem do protótipo. */}
                  {props.permissions.view_all && (
                    <>
                      <DropdownMenuItem asChild>
                        <a href="/customer-group" title="Cadastrar grupos/tipos de cliente (VIP, atacado, varejo, etc)">
                          <Layers className="mr-2 h-4 w-4 shrink-0" strokeWidth={1.75} style={{ vectorEffect: 'non-scaling-stroke' }} />
                          Grupos de clientes
                        </a>
                      </DropdownMenuItem>
                      <DropdownMenuItem asChild>
                        <a href="/contacts/map" title="Ver os clientes no mapa">
                          <MapPin className="mr-2 h-4 w-4 shrink-0" strokeWidth={1.75} style={{ vectorEffect: 'non-scaling-stroke' }} />
                          Mapa de clientes
                        </a>
                      </DropdownMenuItem>
                    </>
                  )}
                </DropdownMenuContent>
              </DropdownMenu>
            )}
            {/* Primary roxo universal (ADR 0190) — `all` não tem CTA pq é leitura agregada.
                ADR 0190 supersede pattern hue-per-grupo · usa PageHeaderPrimary canon. */}
            {props.permissions.create && activeType !== 'all' && (
              <PageHeaderPrimary
                label={`Novo ${ROLE_TITLE[activeType].singular}`}
                onClick={createNewContactDraft}
              />
            )}
          </div>
        </div>

        {/* Faixa de abas CANÔNICA full-width abaixo do título — PageHeaderTabs, fiel ao
            protótipo cadastro (`.cli-moduletopnav`): faixa própria (não inline), label
            completo + ícone roxo + badge de contagem. Vale desktop e mobile (scroll-x
            embutido). [W] 2026-07-14: "mesma posição do Clientes/protótipo em todas". */}
        <div className={recuo ? undefined : 'px-6'} data-contract="perspectivas-fornecedor-funcionario-representante">
          <PageHeaderTabs
            ghosts={contactGhosts}
            activeGhostKey={activeType}
            maxVisible={6}
            // Tema escuro 2026-12-02: aba ativa só com o sublinhado, sem fundo, e inativas em peso 500,
            // como o `TabBar` do protótipo (`clientes-page.jsx`). O fundo roxo vinha do default `activeFill`.
            density="compact"
            activeFill={false}
          />
        </div>
      </header>

      {/* ───── BLOCO 2 · KPI STRIP FLUTUANTE (sem moldura · 5 cards autossuficientes) ─────
          Wagner 2026-05-25: removido wrapper externo `bg-background border rounded-lg` pra
          eliminar "duplo fundo" (wrapper branco com 5 cards branco internos cada um já com
          border + rounded próprios). Pattern Linear/Notion · cards flutuam direto · respiro
          lateral vem do parent `<div w-full px-6>`. Toolbar de busca/filtros foi pra header
          do BLOCO 3 (header do card da tabela, separada por border-b). */}
      <Deferred data="kpis" fallback={<KpiSkeleton />}>
        <KpiStripClickable
          ativos={kpis?.com_os_aberta ?? 0}
          comSaldo={kpis?.com_saldo ?? 0}
          vips={kpis?.vips ?? 0}
          sem90={kpis?.sem_compra_90d ?? 0}
          novos={kpis?.novos_mes ?? 0}
          activeKey={activeKpiKey}
          onApply={applyKpiCard}
        />
      </Deferred>

      {/* ───── BLOCO 3 · TOOLBAR transparente + LISTA card warm (canon v3.5 · 2026-05-25) ─────
          Wagner sessao polish #4: toolbar transparente herda cream do parent (espelha
          /sells `.vd-tabs-row` bg `rgba(0,0,0,0)`). Busca AGORA a direita (ml-auto),
          filtros a esquerda. Linha divisora warm `var(--border)` (dark-aware) igual a linha
          entre BLOCO 1 e BLOCO 2 (consistencia visual canon v3.4 · corrige claro no dark). */}
      <div className="overflow-visible">
        <div
          className="px-4 py-3 border-b"
          style={{ borderBottomColor: 'var(--border)' }}
        >
          {/* Barra no desenho do protótipo (`clientes-page.jsx` Toolbar · `.cli-toolbar-v2`): a busca vem
              primeiro, em faixa própria, com a dica de atalho à direita; os filtros vêm embaixo, com o
              contador encostado na direita. Até 2026-11-21 a busca ficava por último, à direita. */}
          <div className="flex flex-col gap-2.5" aria-label="Filtros e busca de contato" data-contract="filtros-busca">
            <div className="relative w-full">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground pointer-events-none" />
              {/* Espaço dos ícones via `.cw-input-icon-*` (o `pl-9/pr-9` do Tailwind perde para o `.cw-input`
                  sem layer — ver cowork-fields.css). O recuo da dica vai em style, que vence a classe. */}
              <Input
                ref={searchInputRef}
                type="search"
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
                placeholder="Buscar nome, CNPJ/CPF, contato, telefone, cidade..."
                className="cw-input-icon-left cw-input-icon-right"
                style={{ borderColor: 'var(--border)', background: 'var(--bg-2)', height: 39, borderRadius: 6, ...(searchInput ? {} : { paddingRight: 190 }) }}
                aria-label="Buscar contato"
              />
              {searchInput ? (
                <button
                  type="button"
                  onClick={() => setSearchInput('')}
                  aria-label="Limpar busca"
                  className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground hover:text-foreground"
                >
                  <X className="h-4 w-4" />
                </button>
              ) : (
                <span
                  className="absolute right-3 top-1/2 -translate-y-1/2 hidden sm:flex items-center gap-1 whitespace-nowrap text-[11px] text-muted-foreground pointer-events-none"
                  aria-hidden="true"
                >
                  <kbd className="rounded-[3px] border border-border bg-muted px-[5px] py-px font-mono text-[10px] text-muted-foreground">/</kbd>
                  pra focar ·
                  <kbd className="rounded-[3px] border border-border bg-muted px-[5px] py-px font-mono text-[10px] text-muted-foreground">⌘K</kbd>
                  global
                </span>
              )}
            </div>

            {/* Filtros combobox — cada FilterDropdown reseta page=1 via useEffect [filtros, perPage]. */}
            <nav
              className="flex items-center gap-1.5 flex-wrap"
              aria-label="Filtros de contato"
            >
              <FilterDropdown
                label="Status"
                value={statusFilter}
                onChange={(v) => setStatusFilter(v as StatusFilter)}
                options={[
                  { value: 'active', label: 'Ativo (com OS aberta)' },
                  { value: 'late', label: 'Atrasado' },
                  { value: 'idle', label: 'Sem OS' },
                  { value: 'excluidos', label: 'Excluídos' },
                ]}
              />
              <FilterDropdown
                label="Tipo"
                value={tipoFilter}
                onChange={setTipoFilter}
                options={TIPO_OPTIONS}
              />
              <FilterDropdown
                label="UF"
                value={ufFilter}
                onChange={setUfFilter}
                options={UF_OPTIONS.map((u) => ({ value: u, label: u }))}
              />
              <FilterDropdown
                label="Tags"
                value={tagsFilter}
                onChange={(v) => setTagsFilter(v as string[])}
                options={TAG_OPTIONS.map((t) => ({ value: t, label: t }))}
                multi
              />
              <FilterDropdown
                label="Sem compra há"
                value={staleFilter}
                onChange={setStaleFilter}
                options={STALE_OPTIONS}
              />
              <FilterDropdown
                label="Grupo"
                value={grupoFilter}
                onChange={(v) => setGrupoFilter(v as string)}
                options={gruposOptions}
              />
              <FilterDropdown
                label="Saldo"
                value={saldoFilter}
                onChange={setSaldoFilter}
                options={SALDO_OPTIONS}
              />
              {/* Contador do protótipo ("N clientes encontrados"). Sem filtro da página, é o total do
                  servidor (`meta.total`) — antes mostrava o tamanho da página ("50 registros"). Com filtro
                  da página, diz que conta só a página carregada, porque é o que esses filtros alcançam. */}
              <span className="ml-auto self-end text-[11.5px] text-muted-foreground tabular-nums">
                {contadorTexto}
              </span>
            </nav>
          </div>

          {/* Z-2.1 — ActiveChips removíveis (alinhado ao protótipo Cowork). */}
          {(tipoFilter || statusFilter || ufFilter || tagsFilter.length > 0 || staleFilter || grupoFilter || saldoFilter) && (
            <div className="flex flex-wrap items-center gap-1.5 mt-3" aria-label="Filtros ativos">
              {tipoFilter && (
                <ActiveChip label="Tipo" value={tipoFilter} onRemove={() => setTipoFilter('')} />
              )}
              {statusFilter && (
                <ActiveChip label="Status" value={statusFilter} onRemove={() => setStatusFilter('')} />
              )}
              {ufFilter && (
                <ActiveChip label="UF" value={ufFilter} onRemove={() => setUfFilter('')} />
              )}
              {tagsFilter.length > 0 && (
                <ActiveChip label="Tags" value={tagsFilter} onRemove={() => setTagsFilter([])} />
              )}
              {staleFilter && (
                <ActiveChip label="Sem compra há" value={staleFilter} onRemove={() => setStaleFilter('')} />
              )}
              {grupoFilter && (
                <ActiveChip
                  label="Grupo"
                  value={gruposOptions.find((g) => g.value === grupoFilter)?.label ?? grupoFilter}
                  onRemove={() => setGrupoFilter('')}
                />
              )}
              {saldoFilter && (
                <ActiveChip
                  label="Saldo"
                  value={saldoFilter}
                  variant={saldoFilter === 'devedor' ? 'danger' : 'default'}
                  onRemove={() => setSaldoFilter('')}
                />
              )}
              <button
                type="button"
                onClick={() => {
                  setTipoFilter('');
                  setStatusFilter('');
                  setUfFilter('');
                  setTagsFilter([]);
                  setStaleFilter('');
                  setGrupoFilter('');
                  setSaldoFilter('');
                }}
                className="text-[10px] text-muted-foreground underline-offset-2 hover:underline hover:text-foreground ml-1"
              >
                limpar tudo
              </button>
            </div>
          )}
        </div>

        <Deferred data="customers" fallback={<TableSkeleton />}>
          {/* 2026-12-01: cantos de 8px de volta (`rounded-[8px]`: aqui `rounded-lg` vale 12px) (protótipo `.cli-table-v2`, UI-0029). Histórico: canon v3.6 (Wagner 2026-05-25): tabela FLAT — `rounded-lg` removido pra
              parar com aparencia de card. Lista usa borders retas igual /sells.
              canon v3.7 (Wagner 2026-05-25): `mt-1` (4px) gap entre toolbar e tabela
              pra evitar borders coladas.
              canon v3.9 (Wagner 2026-05-25 polish #5): `mt-0` — lista COLADA na
              linha separadora da toolbar (Wagner: "remova o espaço entre lista
              e a linha, cole nela"). 0px gap · borders compartilham · cleaner.
              2026-12-04 (UI-0029, o protótipo manda na forma): volta a folga de 14px entre a linha da barra
              de filtros e a tabela — o `padding-top` do `.os-table-wrap` do protótipo (medido no render local,
              1440px: 14px). Colada, a moldura da tabela encostava na linha e no contador. */}
          <div className="mt-[14px] rounded-[8px] border border-border bg-[var(--surface)] overflow-hidden" data-contract="tabela-linhas">
            <div className="overflow-x-auto">
              {/* Wave G — Tabela turbinada (paridade Cowork blueprint score 9,4/10).
                  Colunas: Avatar HSL · Cliente+sub · Tipo · Documento · Cidade/UF ·
                  Frescor · Saldo (vermelho devedor) · OS · Tags+Star · Ações. */}
              <table className="w-full text-sm">
                <thead className="bg-[var(--bg)]">
                  <tr className="border-b border-border">
                    <SortableTh sortKey="name" current={sortKey} dir={sortDir} onSort={handleSort}>Cliente</SortableTh>
                    <Th className="w-14">Tipo</Th>
                    <Th className="w-44">Documento</Th>
                    <Th className="w-28">Cidade/UF</Th>
                    <SortableTh sortKey="last_os_at" current={sortKey} dir={sortDir} onSort={handleSort} className="w-36">Frescor</SortableTh>
                    {verValores && <SortableTh sortKey="valor_aberto" current={sortKey} dir={sortDir} onSort={handleSort} align="right" className="w-28">Saldo</SortableTh>}
                    <SortableTh sortKey="total_os" current={sortKey} dir={sortDir} onSort={handleSort} align="right" className="w-14">OS</SortableTh>
                    <Th>Tags</Th>
                    <Th className="w-24 whitespace-nowrap">Última OS</Th>
                    <Th className="w-10 text-center"><span className="sr-only">Favorito</span></Th>
                    <Th className="w-10 text-center"><span className="sr-only">Ações</span></Th>
                  </tr>
                </thead>
                <tbody>
                  {filteredRows.length === 0 ? (
                    <tr>
                      <td colSpan={verValores ? 11 : 10} className="text-center py-12 text-muted-foreground text-xs">
                        Nenhum cliente encontrado nesse filtro.
                      </td>
                    </tr>
                  ) : (
                    filteredRows.map((row, idx) => {
                      const isOpen = openContactId === row.id;
                      const isFocused = focusedIndex === idx;
                      const tags = row.tags ?? [];
                      const tagsVisible = tags.slice(0, 2);
                      const tagsExtra = Math.max(0, tags.length - 2);
                      const isFavorito = isFav(row.id);
                      // Saldo p/ exibir: prefere saldo_devedor (Wave G computed) e cai p/ valor_aberto legacy.
                      const saldoExibir = row.saldo_devedor ?? row.valor_aberto ?? 0;
                      return (
                        <tr
                          key={row.id}
                          className={
                            'border-b border-[color-mix(in_oklch,var(--border)_70%,transparent)] cursor-pointer transition-colors ' +
                            (isOpen
                              ? 'bg-primary/10'
                              : isFocused
                                ? 'bg-primary/5 ring-2 ring-inset ring-primary/40'
                                : 'hover:bg-muted/40')
                          }
                          onClick={() => {
                            setFocusedIndex(idx);
                            // Cadastro excluído não abre a gaveta (os endpoints dela não o enxergam);
                            // a ação dele é Restaurar, no menu ⋮.
                            if (!row.excluido_em) openDrawer(row.id);
                          }}
                        >
                          <td className="px-3 py-2.5">
                            {/* Thread cliente/02 — foto dentro da célula Cliente, como no protótipo
                                (clientes-page.jsx `.cli-name`: avatar 32px + bloco, gap 10px). */}
                            <div className="flex items-center gap-2.5 min-w-0 max-w-[260px] 2xl:max-w-[460px]">
                            {/* Wave G — Avatar HSL hash determinístico (Pages/Cliente/_components/Avatar.tsx). */}
                            <ClienteAvatar
                              name={nomeDeExibicao(row)}
                              size={32}
                              seed={row.avatar_hash_seed ?? row.name}
                            />
                            <div className="min-w-0">
                            <div className="text-foreground text-[13px] font-semibold leading-tight flex items-center gap-1.5">
                              {nomeDeExibicao(row) || (
                                // Cadastro sem nome nem fantasia (dado de migração): antes a linha
                                // ficava em branco com avatar "?" (medição 2026-11-25, A-12).
                                <span className="italic font-normal text-muted-foreground">Sem nome</span>
                              )}
                              {row.excluido_em && (
                                <span className="inline-flex items-center rounded bg-destructive-soft px-1 py-0 text-[9px] font-semibold text-destructive-fg">
                                  Excluído em {formatDate(row.excluido_em.replace(' ', 'T'))}
                                </span>
                              )}
                              {row.vip && (
                                <span
                                  className="inline-flex items-center rounded bg-yellow-100 px-1 py-0 text-[9px] font-semibold text-yellow-800 dark:bg-yellow-950/40 dark:text-yellow-300"
                                  title="Cliente VIP"
                                >
                                  VIP
                                </span>
                              )}
                            </div>
                            {/* Sub-nome: fantasia (PJ) ou telefone. Suprime quando a fantasia
                                == razão social (legado preenche fantasia = nome → duplicava
                                a identidade na lista, desperdiçando a linha. Bug Wagner). */}
                            {(() => {
                              const f = row.fantasia?.trim();
                              // Sem nome, a fantasia já subiu para a 1ª linha (nomeDeExibicao): não repete.
                              const fant = f && (row.name ?? '').trim() && f.toLowerCase() !== (row.name ?? '').trim().toLowerCase() ? f : null;
                              if (!fant && !row.mobile) return null;
                              return (
                                <div className="text-[11px] text-muted-foreground/70 leading-tight mt-0.5 flex items-center gap-1">
                                  {fant ? (
                                    <span className="truncate">{fant}</span>
                                  ) : (
                                    <>
                                      <Phone size={9} className="opacity-60" />
                                      <span className="tabular-nums">{row.mobile}</span>
                                    </>
                                  )}
                                </div>
                              );
                            })()}
                            </div>
                            </div>
                          </td>
                          <td className="px-3 py-2.5">
                            <TipoPill tipo={row.tipo ?? null} />
                          </td>
                          <td className="px-3 py-2.5">
                            <span className="font-mono text-[11.5px] tracking-[-0.01em] text-muted-foreground tabular-nums whitespace-nowrap">
                              {row.tax_number_masked ?? '—'}
                            </span>
                          </td>
                          <td className="px-3 py-2.5">
                            <CidadeUf cidade={row.cidade ?? row.city} uf={row.uf ?? row.state} />
                          </td>
                          <td className="px-3 py-2.5">
                            <FrescorPill lastPurchaseAt={row.last_purchase_at ?? row.last_os_at ?? null} />
                          </td>
                          {verValores && (
                            <td className="px-3 py-2.5 text-right">
                              <SaldoCell valor={saldoExibir} />
                            </td>
                          )}
                          <td className="px-3 py-2.5 text-right tabular-nums text-foreground">{row.total_os}</td>
                          <td className="px-3 py-2.5">
                            {tags.length === 0 ? (
                              <span className="text-xs text-muted-foreground/50">—</span>
                            ) : (
                              <div className="flex items-center gap-1 flex-wrap">
                                {tagsVisible.map((t) => (
                                  <TagChip key={t} tag={t} />
                                ))}
                                {tagsExtra > 0 && (
                                  <span
                                    className="text-[10px] text-muted-foreground tabular-nums"
                                    title={tags.slice(2).join(', ')}
                                  >
                                    +{tagsExtra}
                                  </span>
                                )}
                              </div>
                            )}
                          </td>
                          {/* Thread cliente/02 — "Última OS" do protótipo: nº da venda mais recente,
                              mono 11.5px semibold, leva à venda sem abrir o drawer da linha. */}
                          <td className="px-3 py-2.5" onClick={(e) => e.stopPropagation()}>
                            {row.last_os ? (
                              <a
                                href={`/sells/${row.last_os.id}`}
                                className="font-mono text-[11.5px] font-semibold tracking-[-0.01em] text-primary hover:underline"
                                aria-label={`Ver venda ${row.last_os.invoice_no}`}
                              >
                                {row.last_os.invoice_no}
                              </a>
                            ) : (
                              <span className="text-xs text-muted-foreground/50">—</span>
                            )}
                          </td>
                          {/* Star pessoal localStorage — toggle não abre drawer. */}
                          <td
                            className="px-2 py-2.5 text-center"
                            onClick={(e) => e.stopPropagation()}
                          >
                            <button
                              type="button"
                              onClick={() => toggleFav(row.id)}
                              aria-label={isFavorito ? 'Remover dos favoritos' : 'Marcar como favorito'}
                              aria-pressed={isFavorito}
                              title={isFavorito ? 'Favorito (clique pra remover)' : 'Marcar como favorito'}
                              className={
                                'inline-flex h-7 w-7 items-center justify-center rounded transition-colors ' +
                                (isFavorito
                                  ? 'text-warning hover:bg-warning-soft'
                                  : 'text-muted-foreground/40 hover:text-warning hover:bg-muted')
                              }
                            >
                              <Star
                                size={14}
                                fill={isFavorito ? 'currentColor' : 'none'}
                                strokeWidth={2}
                              />
                            </button>
                          </td>
                          <td className="px-2 py-2.5 text-center" onClick={(e) => e.stopPropagation()}>
                            <ActionsMenu
                              row={row}
                              canDelete={props.permissions.delete}
                              onView={() => openDrawer(row.id)}
                              onEdit={() => openDrawer(row.id, 'identificacao')}
                              onExtrato={verValores ? () => openDrawer(row.id, 'operacoes') : undefined}
                              onDelete={() => setDeleteTarget(row)}
                              onRestore={() => restaurar(row)}
                              restoring={restaurando === row.id}
                              canToggleStatus={!!props.permissions.update}
                              onToggleStatus={() => alternarStatusCadastro(row)}
                              togglingStatus={alternandoStatus === row.id}
                            />
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {meta && meta.total > 0 && (
            <Pagination
              meta={meta}
              perPage={perPage}
              onShowShortcuts={() => setCheatOpen(true)}
              onPageChange={(p) => {
                // Antes só atualizava o state (não buscava) → setas mortas. Agora
                // manda page pro servidor (paginate() lê da query) — bug Wagner.
                setPage(p);
                router.reload({
                  only: ['customers'],
                  data: { q: search || undefined, page: p, per_page: perPage, sort: sortRef.current.key, dir: sortRef.current.dir },
                });
              }}
              onPerPageChange={(n) => {
                setPerPage(n);
                setPage(1);
                router.reload({
                  only: ['customers', 'kpis', 'tab_counts'],
                  data: { q: search || undefined, page: 1, per_page: n, sort: sortRef.current.key, dir: sortRef.current.dir },
                });
              }}
            />
          )}
        </Deferred>
      </div>

      <ClienteSheet
        contactId={openContactId}
        open={openContactId !== null}
        initialTab={openTab}
        rows={rows}
        draftContact={draftContact}
        priceGroups={props.priceGroups ?? []}
        sellingPriceGroups={props.sellingPriceGroups ?? []}
        oficinaAutoEnabled={props.oficinaauto_enabled ?? false}
        verValores={verValores}
        onOpenChange={(open) => {
          if (!open) setDraftContact(null);
          if (!open) setOpenContactId(null);
          if (!open && gravouNaFicha.current) recarregarLista();
        }}
        onGravado={aoGravarNaFicha}
        onCriar={criarCadastro}
        onCriado={aoCriarCadastro}
        tamanhosSempre={props.tamanhosDaCliente ?? false}
        onContactUpdated={(patched) => {
          // Fix 2026-05-25 — atualiza draftContact com campos PATCHados (endereço,
          // contato, name, fantasia). EnderecoTab re-renderiza no próximo ciclo.
          setDraftContact((prev) => {
            if (!prev || prev.id !== idAberto.current) return prev;
            return { ...prev, ...patched } as ClienteRow;
          });
        }}
      />

      {/* KB-9.75 Slice A — Command Palette + Cheat-sheet + FAB. State efêmero, sem persistência. */}
      {paletteOpen && (
        <CommandPalette
          rows={rows}
          onClose={() => setPaletteOpen(false)}
          onSelectContact={(id) => {
            setPaletteOpen(false);
            openDrawer(id);
          }}
          onClearFilters={() => {
            setStatusFilter('');
            setSearchInput('');
            setSearch('');
            setFocusedIndex(null);
          }}
          onCreateDraft={createNewContactDraft}
        />
      )}
      {cheatOpen && <CheatSheet onClose={() => setCheatOpen(false)} />}

      {/* 2026-06-08 — confirmação de exclusão (ação destrutiva → AlertDialog,
          nunca delete num clique só). Soft delete server-side; reversível. */}
      <AlertDialog
        open={deleteTarget !== null}
        onOpenChange={(o) => { if (!o && !deleting) setDeleteTarget(null); }}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir contato?</AlertDialogTitle>
            <AlertDialogDescription>
              {deleteTarget ? (
                <>
                  <strong>{deleteTarget.name || 'Este contato'}</strong> será excluído e
                  continua guardado: aparece no filtro Status › Excluídos, de onde pode ser restaurado.
                  Contatos com venda, compra, OS, assinatura, cobrança, veículo ou crédito não podem
                  ser excluídos — nesse caso o sistema avisa e nada muda.
                </>
              ) : null}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={deleting}>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={(e) => { e.preventDefault(); confirmDelete(); }}
              disabled={deleting}
              variant="destructive"
            >
              {deleting ? 'Excluindo…' : 'Excluir'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
     </div>
    </div>
  );
}

ClienteIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

// ─── Subcomponents ───────────────────────────────────────────────────────────

function KpiSkeleton() {
  return (
    <div className="grid grid-cols-1 sm:grid-cols-4 gap-4 mt-6">
      {[0, 1, 2, 3].map((i) => (
        <div key={i} className="rounded-lg border border-border bg-background p-5 shadow-sm h-28 animate-pulse" />
      ))}
    </div>
  );
}

function TableSkeleton() {
  return (
    <div className="rounded-lg border border-border bg-background overflow-hidden">
      <div className="p-8 text-center text-muted-foreground text-xs">
        <Loader2 className="inline-block h-4 w-4 animate-spin mr-2" />
        Carregando clientes…
      </div>
    </div>
  );
}

// ─── Wave G — FilterDropdown ──────────────────────────────────────────────────
// Componente filtro dropdown com suporte single/multi-select + Limpar option.
// Espelha protótipo Cowork (clientes-listagem.jsx::FilterDropdown).
// Mouse-out fecha popover; tecla Esc fecha; click fora fecha.

interface FilterDropdownOption {
  value: string;
  label: string;
}

interface FilterDropdownProps {
  label: string;
  value: string | string[];
  options: FilterDropdownOption[];
  onChange: (v: string | string[]) => void;
  multi?: boolean;
}

function FilterDropdown({ label, value, options, onChange, multi = false }: FilterDropdownProps) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onClick = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) {
        setOpen(false);
      }
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onClick);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  const arrayValue = multi ? (Array.isArray(value) ? value : []) : [];
  const singleValue = !multi ? (typeof value === 'string' ? value : '') : '';
  const hasSel = multi ? arrayValue.length > 0 : !!singleValue;

  // Label exibido no botão.
  const displayLabel = (() => {
    if (multi) {
      if (arrayValue.length === 0) return label;
      if (arrayValue.length === 1) return `${label}: ${arrayValue[0]}`;
      return `${label} (${arrayValue.length})`;
    }
    if (!singleValue) return label;
    const opt = options.find((o) => o.value === singleValue);
    return opt ? `${label}: ${opt.label}` : `${label}: ${singleValue}`;
  })();

  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        // 2026-12-01: filtro inativo com borda cinza, como `.cli-fdrop-btn` do protótipo (UI-0029).
        // Histórico: canon v3.6 (Wagner 2026-05-25): FILTRO INATIVO ghost/flat — `border-transparent
        // bg-transparent` (zero peso visual, herda fundo cream do toolbar). FILTRO ATIVO
        // mantido como antes — border-blue + bg-blue + text-blue (estado claro de selecionado).
        className={
          'inline-flex items-center gap-1 rounded-md border px-2.5 py-[5px] text-xs leading-[1.4] font-medium transition-colors ' +
          (hasSel
            ? 'border-primary/40 bg-primary/10 text-primary'
            : 'border-[color:var(--border)] bg-transparent text-[color:var(--text-dim)] hover:bg-muted/50 hover:text-foreground')
        }
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        <span>{displayLabel}</span>
        <ChevronDown size={11} className="opacity-70" />
      </button>
      {open && (
        <div
          className="absolute z-50 top-full mt-1 left-0 min-w-[180px] max-h-[320px] overflow-y-auto rounded-md border border-border bg-background shadow-lg p-1"
        >
          {!multi && singleValue && (
            <button
              type="button"
              onClick={() => {
                onChange('');
                setOpen(false);
              }}
              className="w-full text-left rounded px-2 py-1.5 text-xs text-muted-foreground hover:bg-muted border-b border-border mb-0.5"
            >
              Limpar
            </button>
          )}
          {multi && arrayValue.length > 0 && (
            <button
              type="button"
              onClick={() => onChange([])}
              className="w-full text-left rounded px-2 py-1.5 text-xs text-muted-foreground hover:bg-muted border-b border-border mb-0.5"
            >
              Limpar tudo
            </button>
          )}
          {/* "Limpar" fica fora da lista: dentro de um listbox só cabe opção (axe aria-required-children). */}
          <div role="listbox" aria-label={label} aria-multiselectable={multi || undefined}>
          {options.map((opt) => {
            const isOn = multi ? arrayValue.includes(opt.value) : singleValue === opt.value;
            return (
              <button
                key={opt.value}
                type="button"
                role="option"
                aria-selected={isOn}
                onClick={() => {
                  if (multi) {
                    onChange(isOn ? arrayValue.filter((x) => x !== opt.value) : [...arrayValue, opt.value]);
                  } else {
                    onChange(isOn ? '' : opt.value);
                    setOpen(false);
                  }
                }}
                className={
                  'w-full text-left rounded px-2 py-1.5 text-xs flex items-center gap-2 transition-colors ' +
                  (isOn
                    ? 'bg-primary/10 text-primary'
                    : 'text-foreground hover:bg-muted')
                }
              >
                {multi && (
                  <span
                    className={
                      'inline-flex h-3.5 w-3.5 items-center justify-center rounded border ' +
                      (isOn
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-background')
                    }
                  >
                    {isOn && <Check size={9} strokeWidth={3} />}
                  </span>
                )}
                <span className="flex-1">{opt.label}</span>
                {!multi && isOn && <Check size={11} className="text-primary" />}
              </button>
            );
          })}
          </div>
        </div>
      )}
    </div>
  );
}

// Cidade/UF da linha, no desenho do protótipo (`.cli-city-line` + `.cli-city-uf`): cidade com o
// alfinete em cima, UF em mono embaixo. Sem cidade, a UF aparece sozinha; sem as duas, "—".
function CidadeUf({ cidade, uf }: { cidade?: string | null; uf?: string | null }) {
  const c = cidade?.trim();
  const u = uf?.trim();
  if (!c && !u) return <span className="text-xs text-muted-foreground/50">—</span>;
  return (
    <div className="min-w-0">
      {c && (
        <div className="inline-flex items-center gap-1 text-xs leading-[1.3] text-foreground">
          <MapPin size={10} className="shrink-0 opacity-50" aria-hidden="true" />
          <span className="truncate">{c}</span>
        </div>
      )}
      {u && (
        <div className={'font-mono text-[10.5px] font-semibold tracking-[0.04em] text-muted-foreground' + (c ? ' mt-px' : '')}>
          {u}
        </div>
      )}
    </div>
  );
}

function Th({ children, className = '' }: { children: ReactNode; className?: string }) {
  return (
    <th
      className={
        'text-left px-3 py-2.5 text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[color:var(--text-mute)] ' +
        className
      }
    >
      {children}
    </th>
  );
}

function SortableTh({
  children,
  sortKey,
  current,
  dir,
  onSort,
  className = '',
  align = 'left',
}: {
  children: ReactNode;
  sortKey: SortKey;
  current: SortKey;
  dir: SortDir;
  onSort: (k: SortKey) => void;
  className?: string;
  align?: 'left' | 'right';
}) {
  const active = current === sortKey;
  const Icon = !active ? ArrowUpDown : dir === 'asc' ? ArrowUp : ArrowDown;
  return (
    <th
      aria-sort={active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none'}
      className={
        (align === 'right' ? 'text-right ' : 'text-left ') +
        'px-3 py-2.5 text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[color:var(--text-mute)] ' +
        className
      }
    >
      <button
        type="button"
        onClick={() => onSort(sortKey)}
        // `uppercase` no próprio botão: o reset do navegador zera `text-transform` em <button>, e
        // o do <th> não chegava ao texto — "Cliente", "Saldo", "OS" saíam em caixa normal ao lado
        // de "TIPO", "CIDADE/UF" (medição 2026-11-25, A-08).
        className={
          'inline-flex items-center gap-1 uppercase transition-colors hover:text-foreground ' +
          (active ? 'text-foreground' : '')
        }
      >
        {children}
        <Icon size={12} className={active ? '' : 'opacity-40'} />
      </button>
    </th>
  );
}

function StatusBadge({ status }: { status: ClienteRow['status'] }) {
  const cls = STATUS_STYLE[status] ?? 'bg-muted text-muted-foreground border-border';
  const label = STATUS_LABEL[status] ?? status;
  return (
    <span className={'inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium ' + cls}>
      {label}
    </span>
  );
}

// 2026-06-08 (Wagner "arrumar botões da contacts" + "exclusão de contato") —
// menu ⋮ consolidado no drawer 760 (ADR 0179: drawer substitui página/edit
// full-page Blade legacy). "Editar"/"Extrato" abrem o drawer na aba certa (não
// vão mais pra /contacts/{id}/edit · /contacts/ledger). "Excluir" voltou
// funcional (soft delete via DELETE /contacts/{id}) — gated por canDelete
// (customer/supplier.delete) e escondido pro is_default (walk-in). A trava de
// "tem venda/OS → não exclui" é server-side (destroy()).
function ActionsMenu({
  row,
  canDelete,
  onView,
  onEdit,
  onExtrato,
  onDelete,
  onRestore,
  restoring = false,
  canToggleStatus = false,
  onToggleStatus,
  togglingStatus = false,
}: {
  row: ClienteRow;
  canDelete: boolean;
  canToggleStatus?: boolean;
  onToggleStatus?: () => void;
  togglingStatus?: boolean;
  onView: () => void;
  onEdit: () => void;
  /** Ausente quando a pessoa não lê valores (UC-SEGU-41). */
  onExtrato?: () => void;
  onDelete: () => void;
  onRestore?: () => void;
  restoring?: boolean;
}) {
  const showDelete = canDelete && !row.is_default;
  // UC-CIDX-16 — cadastro excluído: a única ação é Restaurar (mesma permissão de excluir).
  if (row.excluido_em) {
    if (!canDelete || !onRestore) return null;
    return (
      <Button type="button" variant="outline" size="sm" onClick={onRestore} disabled={restoring}>
        <RotateCcw size={14} className="mr-1.5" />
        {restoring ? 'Restaurando…' : 'Restaurar'}
      </Button>
    );
  }
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <button
          type="button"
          className="inline-flex h-8 w-8 items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
          aria-label={`Ações de ${row.name || 'contato'}`}
          onClick={(e) => e.stopPropagation()}
        >
          <MoreVertical size={16} />
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="cw-dropdown-content w-48">
        <DropdownMenuItem onClick={onView}>
          <Eye size={14} className="mr-2" />
          Ver detalhes
        </DropdownMenuItem>
        <DropdownMenuItem onClick={onEdit}>
          <Edit size={14} className="mr-2" />
          Editar
        </DropdownMenuItem>
        {onExtrato && (
          <DropdownMenuItem onClick={onExtrato}>
            <CreditCard size={14} className="mr-2" />
            Extrato
          </DropdownMenuItem>
        )}
        {/* Ativar/Desativar cadastro (protótipo). O consumidor final padrão (walk-in) fica de fora,
            como no Excluir: desativá-lo tiraria o cliente padrão das vendas. */}
        {canToggleStatus && onToggleStatus && !row.is_default && (
          <>
            <DropdownMenuSeparator />
            <DropdownMenuItem onClick={onToggleStatus} disabled={togglingStatus}>
              {(row.contact_status ?? 'active') === 'active' ? (
                <>
                  <UserX size={14} className="mr-2" />
                  Desativar cadastro
                </>
              ) : (
                <>
                  <UserCheck size={14} className="mr-2" />
                  Ativar cadastro
                </>
              )}
            </DropdownMenuItem>
          </>
        )}
        {showDelete && (
          <>
            <DropdownMenuSeparator />
            <DropdownMenuItem
              onClick={onDelete}
              className="text-destructive focus:bg-destructive-soft focus:text-destructive-fg"
            >
              <Trash2 size={14} className="mr-2" />
              Excluir
            </DropdownMenuItem>
          </>
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

// ─── Wave B (ADR 0179) ─────────────────────────────────────────────────────
// ClienteSheet: drawer 480 → 760 + 8 tabs cadastrais (Identificacao, Contato,
// Endereco, Comercial, Classificacao, OSs, IA, Auditoria).
//
// Tabs cadastrais (1-5): importadas de `./_drawer/*Tab.tsx` (Agent C-FE Wave C
// produz). Placeholder enquanto Wave C nao mergeia.
// Tabs operacionais (6 OSs, 7 IA, 8 Auditoria): placeholders pra Wave D/E/F.
//
// Header rico (Cowork blueprint score 9,4/10):
//   - Avatar grande (TODO Wave G: HSL hash deterministico)
//   - Toggle PF/PJ + nome + "cadastrado ha Xd"
//   - Badge Ativo/Inativo (status semantico Cockpit V2)
//   - Botoes "Imprimir ficha" (window.print) + "Falar com Copiloto -> /ia/chat"
//
// KB-9.75 atalhos preservados (linhas 174-280, 892+) -- ClienteSheet nao
// toca em key handlers globais; o Sheet Radix ja faz Esc-to-close nativo.

const ABAS_DO_LINK = ['identificacao', 'contato', 'endereco', 'comercial', 'classificacao', 'operacoes', 'placas', 'ia'] as const;

/** A aba pedida em `?tab=`; sem pedido, ou com nome que a gaveta não tem, Identificação. */
function abaDoLink(): DrawerTab {
  const pedida = new URLSearchParams(window.location.search).get('tab');
  return ABAS_DO_LINK.find((a) => a === pedida) ?? 'identificacao';
}

/** O campo do endereço pedido em `?campo=`, só para o cliente do link. */
function campoDoLink(id: number): CampoDoEndereco | null {
  const pedido = new URLSearchParams(window.location.search);
  return pedido.get('contact_id') === String(id) ? CAMPOS_DO_ENDERECO.find((c) => c === pedido.get('campo')) ?? null : null;
}

type DrawerTab =
  | 'identificacao'
  | 'contato'
  | 'endereco'
  | 'comercial'
  | 'classificacao'
  | 'operacoes'
  | 'placas'
  | 'ia';

// Wagner 2026-05-27 iteracao 2 (Proposta F): 6 tabs principais focadas em
// CADASTRO/OPERACOES editaveis. Tabs read-only (placas/ia) viraram BOTOES NO
// HEADER do drawer (acesso 1-clique sem poluir tab bar). Rename oss→operacoes
// (semantica clara: OSs ficavam dentro mas agora so coisas REAIS de OS —
// Extrato/Vendas/Pagamentos/Documentos/Pessoas/Assinaturas/Pontos/Auditoria).
// Wagner 2026-06-13: Auditoria saiu do chip e virou sub-aba de Operações
// ("chips e abas são a mesma coisa — integrar").
const DRAWER_TABS: Array<{ key: DrawerTab; label: string }> = [
  { key: 'identificacao', label: 'Identificação' },
  { key: 'contato',       label: 'Contato' },
  { key: 'endereco',      label: 'Endereço' },
  { key: 'comercial',     label: 'Comercial' },
  { key: 'classificacao', label: 'Classificação' },
  { key: 'operacoes',     label: 'Operações' },
];

function relativeDate(iso: string | null | undefined): string {
  // "cadastrado ha Xd" -- usa created_at do contact. Fallback "—" se ausente.
  // Wave G troca por relDate util (Lib/relDate.ts).
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  const diffMs = Date.now() - d.getTime();
  const days = Math.floor(diffMs / (1000 * 60 * 60 * 24));
  if (days < 1) return 'hoje';
  if (days < 30) return `há ${days}d`;
  const months = Math.floor(days / 30);
  if (months < 12) return `há ${months}m`;
  const years = Math.floor(months / 12);
  return `há ${years}a`;
}

function ClienteSheet({
  contactId,
  open,
  initialTab = 'identificacao',
  rows,
  draftContact,
  priceGroups = [],
  sellingPriceGroups = [],
  oficinaAutoEnabled = false,
  verValores = true,
  onOpenChange,
  onContactUpdated,
  onGravado,
  onCriar,
  onCriado,
  tamanhosSempre = false,
}: {
  contactId: number | null;
  open: boolean;
  /** Aba em que o drawer abre. Menu ⋮ da linha usa pra "Editar" (identificacao)
   *  e "Extrato" (operacoes›ledger). Default identificacao (clique na linha). */
  initialTab?: DrawerTab;
  rows: ClienteRow[];
  /** Hotfix 2026-05-25 — modo 'novo cliente' passa contact placeholder direto
   * via state Index.tsx pra não depender do `rows.find()` (que falha porque
   * draft recém-criado pode estar fora da página paginada da listagem). */
  draftContact?: ClienteRow | null;
  /** Tabelas de preço REAIS (customer_groups) pro dropdown do ComercialTab. */
  priceGroups?: PriceGroupOption[];
  /** P-087 — tabelas de preço (selling_price_groups) pra tabela própria do cliente. */
  sellingPriceGroups?: PriceGroupOption[];
  /** Wagner 2026-05-27 — gate sub-tab "Placas" do OssTab. */
  oficinaAutoEnabled?: boolean;
  /** UC-SEGU-41 — false tira de Operações as abas de venda, pagamento e saldo. */
  verValores?: boolean;
  onOpenChange: (open: boolean) => void;
  /** Fix 2026-05-25 — IdentificacaoTab chama isso após PATCH endereço/contato
   * sucesso pra atualizar draftContact no Index.tsx DIRETO (sem router.reload
   * que pode não popular paginação). EnderecoTab re-renderiza com campos novos. */
  onContactUpdated?: (patched: Record<string, unknown>) => void;
  /** Um campo da ficha foi gravado no servidor (UC-CIDX-56). Chega também depois de fechar a gaveta. */
  onGravado?: () => void;
  onCriar?: (nome: string) => Promise<{ id: number } | { erro: string }>;
  onCriado?: (id: number, campos: Record<string, unknown>) => void;
  tamanhosSempre?: boolean;
}) {
  const limiteEscondido = useCampoEscondido('limite');
  // A gaveta é um portal do Radix e, sem `container`, monta no <body>, fora do `.cockpit` — onde
  // moram os tokens e a fonte do Design System. Medido em produção em 2026-11-21 (empresa 1, tema
  // escuro): a gaveta saía na fonte do sistema em vez da IBM Plex Sans e com 7 tokens do DS vazios.
  // O conserto é o mesmo da gaveta da Fabricação (lápide §5 2026-10-19): o portal monta no
  // `.cockpit`. Layout effect para que, aberta na 1ª renderização (`?contact_id=`), ela já nasça lá.
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null);
  useLayoutEffect(() => setCockpit(document.querySelector<HTMLElement>('.cockpit')), []);
  const contact = useMemo(() => {
    // Prioridade: draftContact (modo novo) → rows.find (modo edit).
    if (draftContact && draftContact.id === contactId) return draftContact;
    return rows.find((r) => r.id === contactId) ?? null;
  }, [rows, contactId, draftContact]);
  /** Ainda sem nome, e por isso sem cadastro no servidor: as outras abas não têm onde gravar (UC-VLOJ-805). */
  const semCadastro = contact?.id === CADASTRO_NOVO;
  const [activeTab, setActiveTab] = useState<DrawerTab>('identificacao');
  // Tipo do cabeçalho: o mesmo campo `contact.tipo` que a IdentificacaoTab lê (com o mesmo
  // padrão PJ quando falta). Antes era um estado fixo em 'PJ' sem nenhum `setTipo`, e a gaveta
  // dizia "Pessoa jurídica" até para contato com CPF (medição 2026-11-25, A-01). Acompanha a troca
  // feita na aba Identificação pelo `onSaved` dela.
  const tipoDoContato: 'PF' | 'PJ' = contact ? tipoInicial(contact) : 'PJ';
  const [tipo, setTipo] = useState<'PF' | 'PJ'>(tipoDoContato);
  useEffect(() => {
    setTipo(tipoDoContato);
  }, [contact?.id, tipoDoContato]);
  // Fix Wagner 2026-05-27 — version counter pra forçar remount do EnderecoTab
  // SÓ quando CNPJ lookup explicitamente persistir endereço (sobrescrita autorizada
  // pelo user). Tabs cadastrais agora usam useEffect deps `[contact.id]` apenas
  // (preserva state local quando user troca de aba). Sem isso, pós CNPJ lookup
  // o EnderecoTab continuaria mostrando state local antigo. Incrementar key
  // descarta state local e re-monta com novo `contact.zip_code/address_line_1/...`.
  const [enderecoVersion, setEnderecoVersion] = useState(0);
  // Wagner 2026-06-01 — sub-aba ativa da tab Operações (OssTab). Controlada aqui
  // pra o chip header "📎 N anexos" cair direto em Documentos. Reset p/ 'ledger'
  // quando entra na tab Operações pelo caminho normal (tab bar).
  const [opsSubTab, setOpsSubTab] = useState<OssSubTabKey>('ledger');
  // Wagner 2026-06-01 — contagem VIVA de anexos pro chip "📎 N anexos". null =
  // usa o valor estático do payload (documents_count); quando o painel Documentos
  // carrega/sobe/exclui, o OssTab reporta o número real e o chip passa a refletir.
  const [liveAnexosCount, setLiveAnexosCount] = useState<number | null>(null);

  // Reset tab ao abrir contact diferente. Abre na aba pedida pelo chamador
  // (default "Identificação"; menu ⋮ pede "operacoes" pra Extrato). Entrar em
  // Operações já cai na sub-aba Extrato ('ledger').
  // O cadastro novo que ganhou o id dele é o mesmo cliente: quem já foi para o endereço fica lá (UC-VLOJ-805).
  const idAnterior = useRef<number | null>(null);
  useEffect(() => {
    const nasceuAgora = idAnterior.current === CADASTRO_NOVO && (contactId ?? 0) > 0;
    idAnterior.current = open ? contactId : null;
    if (open && contactId && !nasceuAgora) {
      setActiveTab(initialTab);
      if (initialTab === 'operacoes') setOpsSubTab('ledger');
      setLiveAnexosCount(null); // novo contact → count do payload até o painel carregar
    }
  }, [open, contactId, initialTab]);

  // Z-2.1: Atalho 1-8 troca tab quando drawer aberto. Alinhado ao protótipo Cowork.
  // Pulado quando user está digitando em input/textarea (form fields cadastrais).
  useEffect(() => {
    if (!open) return;
    const TAB_ORDER: DrawerTab[] = [
      'identificacao', 'contato', 'endereco', 'comercial',
      'classificacao', 'operacoes', 'ia', 'placas',
    ];
    const onKey = (e: KeyboardEvent) => {
      const target = e.target;
      if (target instanceof HTMLElement) {
        const tag = target.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
        if (target.isContentEditable) return;
      }
      if (e.metaKey || e.ctrlKey || e.altKey) return;
      const n = parseInt(e.key, 10);
      if (!Number.isNaN(n) && n >= 1 && n <= 8) {
        e.preventDefault();
        setActiveTab(TAB_ORDER[n - 1]);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        data-contract="drawer-de-detalhe"
        side="right"
        container={cockpit}
        showCloseButton={false}
        // 760px conforme ADR 0179 + Cowork blueprint. Larissa biz=4 1280x1024:
        // 760 + AppShellV2 sidebar 240 + main padding ~= 1024px (cabe sem
        // scroll horizontal). Pest Wave B asserta `w-[760px]` no HTML.
        // cw-sheet (ADR UI-0015): bg --cw-bg sutil — destaca seções brancas dentro
        // No celular, a tela inteira: sem o limite, a metade esquerda ficava fora da vista (UC-CIDX-57).
        className="cw-sheet w-[760px] max-[760px]:w-full sm:max-w-[760px] p-0 flex flex-col gap-0"
        // Tema escuro 2026-12-02: o `.cw-sheet` pinta `--cw-bg-2` (L 0,19) no escuro; o protótipo usa
        // `--bg` (L 0,26) nos dois temas. Em `style` porque o bundle vence utilitário.
        // 2026-12-01: véu e sombra do protótipo (`.os-drawer-back` preto a 18% · `.cd-drawer`).
        // Medido em produção: véu a 50% e painel sem sombra.
        overlayClassName="bg-black/[0.18] dark:bg-black/[0.45]"
        style={{ background: 'var(--bg)', boxShadow: '0 18px 50px -18px oklch(0.2 0.02 282 / 0.3), 0 4px 14px -6px oklch(0.2 0.02 282 / 0.16)' }}
        // Fix Wagner 2026-05-27 — ESC dentro do drawer (ex: dispensar erro
        // "CEP não encontrado" após Buscar CEP, ou limpar focus de um input)
        // fechava o Sheet inteiro perdendo todo o trabalho não-salvo. Drawer
        // tem botão X visível (top-right) + click no overlay pra fechar — ESC
        // é foot-gun. Padrão Notion/Linear: ESC NUNCA fecha drawer de edição.
        onEscapeKeyDown={(e) => e.preventDefault()}
      >
        {/* ─── Header rico ─────────────────────────────────────────────── */}
        {/* Topo no desenho do protótipo (`cliente-drawer760.jsx` `.cd-head`, 2026-12-02):
            linha 1 = nome + selo do CADASTRO (Ativo/Inativo/Bloqueado) + VIP; linha 2 = PF/PJ ·
            documento · cidade/UF · cadastrado há; à direita Imprimir, Jana e o fechar. Antes o
            selo era a situação de OS ("Sem OS"/"Ativo") e os botões ficavam numa 2ª linha. */}
        <SheetHeader
          className="cw-sheet-header px-[18px] pt-[14px] pb-[10px] gap-0"
          style={{ background: 'transparent', borderBottomColor: 'var(--border)' }}
        >
          <Inline wrap align="start" className="gap-[14px] gap-y-2">
            <Inline className="gap-[11px] flex-[1_1_260px] min-w-0">
              <ClienteAvatar
                name={contact?.name ?? '?'}
                seed={contact?.avatar_hash_seed ?? String(contact?.id ?? 0)}
                size={40}
              />
              <div className="min-w-0">
                <Inline className="min-w-0">
                  <SheetTitle className="text-[15px] font-semibold leading-tight truncate text-[color:var(--text)]">
                    {contact?.name ?? 'Cliente'}
                  </SheetTitle>
                  {/* Wagner 2026-06-12 — badge status movido pra ESTA linha de identidade (longe do
                      fechar). 2026-12-02: o selo passa a ser o do cadastro, como no protótipo. */}
                  <span
                    className={
                      'inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 font-mono text-[10.5px] ' +
                      (contact?.bloqueado
                        ? 'bg-destructive-soft text-destructive-fg border-transparent'
                        : (contact?.contact_status ?? 'active') === 'inactive'
                          ? 'bg-muted text-muted-foreground border-border'
                          : 'bg-success/10 text-success border-success/30')
                    }
                  >
                    {contact?.bloqueado
                      ? 'Bloqueado'
                      : (contact?.contact_status ?? 'active') === 'inactive'
                        ? 'Inativo'
                        : 'Ativo'}
                  </span>
                  {contact?.vip && (
                    <span className="inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 font-mono text-[10.5px] bg-warning/10 text-warning border-warning/30">
                      VIP
                    </span>
                  )}
                </Inline>
                <SheetDescription className="mt-0.5 flex flex-wrap items-center gap-[7px] text-[11.5px] text-[color:var(--text-dim)]">
                  <span className="inline-flex items-center rounded-full border border-primary/40 bg-primary/10 px-[7px] font-mono text-[10.5px] text-primary">
                    {tipo}
                  </span>
                  {contact?.tax_number_masked && (
                    <span className="font-mono tabular-nums">{contact.tax_number_masked}</span>
                  )}
                  {(contact?.city || contact?.cidade || contact?.uf || contact?.state) && (
                    <span className="before:mr-[7px] before:opacity-60 before:content-['·']">
                      {[contact?.city ?? contact?.cidade, contact?.uf ?? contact?.state].filter(Boolean).join('/')}
                    </span>
                  )}
                  {/* Z-2.1: ContactController::index payload inclui created_at. */}
                  <span className="before:mr-[7px] before:opacity-60 before:content-['·']">
                    {semCadastro ? 'cadastro novo' : `cadastrado ${relativeDate(contact?.created_at ?? null)}`}
                  </span>
                </SheetDescription>
              </div>
            </Inline>

            {/* Botoes acao -- Imprimir + Jana + fechar, à direita como no protótipo. ADR UI-0015. */}
            <Inline className="flex-none gap-[7px]">
              <Button
                variant="cowork-ghost"
                // Botões do `.cd-btn` do protótipo: ghost transparente em `--text-dim`, 12px, cantos 8px.
                style={{ background: 'transparent', color: 'var(--text-dim)', fontSize: 12, fontWeight: 400, borderRadius: 8 }}
                onClick={() => {
                  if (typeof window !== 'undefined') window.print();
                }}
              >
                Imprimir ficha
              </Button>
              {!semCadastro && (
              <Button asChild variant="cowork-primary" style={{ fontSize: 12, borderRadius: 8 }}>
                <a
                  href={contact ? `/ia/chat?context=cliente:${contact.id}` : '#'}
                  title="Abre a Jana com o contexto deste cliente"
                >
                  Falar com a Jana →
                </a>
              </Button>
              )}
              <SheetClose
                className="inline-flex size-[30px] items-center justify-center rounded-[8px] border border-border text-[color:var(--text-dim)] transition-colors hover:text-foreground"
                aria-label="Fechar"
              >
                <X size={16} aria-hidden />
              </SheetClose>
            </Inline>
          </Inline>
        </SheetHeader>

        {/* Atalhos da gaveta (Placas · IA · anexos) numa faixa própria, como `.cd-chipsrow` do protótipo.
            Wagner 2026-05-27 (Proposta F): entidades secundárias a 1 clique sem poluir as abas.
            Auditoria saiu daqui 2026-06-13 → virou sub-aba de Operações (rail). */}
        <Inline
          wrap
          className="gap-[7px] border-b border-border bg-[var(--bg-2)] px-[18px] py-[9px]"
          role="toolbar"
          aria-label="Atalhos do drawer"
        >
          {oficinaAutoEnabled && (
            <button
              type="button"
              onClick={() => setActiveTab('placas')}
              className={
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11.5px] transition-colors ' +
                (activeTab === 'placas'
                  ? 'border-primary/50 bg-primary/10 text-primary'
                  : 'border-border bg-[var(--surface)] text-[color:var(--text-dim)] hover:text-foreground')
              }
              aria-pressed={activeTab === 'placas'}
              title="Ver veiculos cadastrados pra este cliente"
            >
              <span className="rounded-full bg-[color-mix(in_oklch,var(--border)_55%,transparent)] px-[5px] font-mono text-[10.5px]">{contact?.vehicles_count ?? 0}</span>
              <span>placas</span>
            </button>
          )}
          {verValores && (
            <button
              type="button"
              onClick={() => setActiveTab('ia')}
              className={
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11.5px] transition-colors ' +
                (activeTab === 'ia'
                  ? 'border-primary/50 bg-primary/10 text-primary'
                  : 'border-border bg-[var(--surface)] text-[color:var(--text-dim)] hover:text-foreground')
              }
              aria-pressed={activeTab === 'ia'}
              title="Cards de inteligencia (perfil/risco)"
            >
              <span>IA</span>
            </button>
          )}
          {/* Wagner 2026-06-01 — chip "anexos": abre Operações → Documentos. Universal (sem gate). */}
          <button
            type="button"
            onClick={() => {
              setOpsSubTab('documents');
              setActiveTab('operacoes');
            }}
            className={
              'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11.5px] transition-colors ' +
              (activeTab === 'operacoes' && opsSubTab === 'documents'
                ? 'border-primary/50 bg-primary/10 text-primary'
                : 'border-border bg-[var(--surface)] text-[color:var(--text-dim)] hover:text-foreground')
            }
            aria-pressed={activeTab === 'operacoes' && opsSubTab === 'documents'}
            title="Ver anexos do cliente (comprovantes, contratos, fotos)"
          >
            <span className="rounded-full bg-[color-mix(in_oklch,var(--border)_55%,transparent)] px-[5px] font-mono text-[10.5px]">{liveAnexosCount ?? contact?.documents_count ?? 0}</span>
            <span>anexos</span>
          </button>
          <span className="ml-auto text-[10.5px] text-[color:var(--text-dim)]">
            <kbd className="rounded-[5px] border border-border px-[5px] font-mono text-[10.5px]">1</kbd>–
            <kbd className="rounded-[5px] border border-border px-[5px] font-mono text-[10.5px]">6</kbd> troca de aba
          </span>
        </Inline>

        {/* ─── 8 Tabs (pattern Show.tsx canon -- border-b-2 + overflow-x-auto) */}
        <nav
          className="border-b border-border px-[18px] flex gap-1 overflow-x-auto"
          role="tablist"
          aria-label="Tabs do cliente"
        >
          {DRAWER_TABS.map((t) => {
            const isActive = activeTab === t.key;
            return (
              <button
                key={t.key}
                type="button"
                role="tab"
                aria-selected={isActive}
                onClick={() => {
                  setActiveTab(t.key);
                  // Entrar em Operações pela tab bar começa no Extrato (não herda
                  // 'documents' deixado por um clique anterior no chip de anexos).
                  if (t.key === 'operacoes') setOpsSubTab('ledger');
                }}
                className={
                  // 2026-12-01: abas no tamanho do protótipo (12px, 30px de altura; ativa em texto escuro
                  // e peso 600 com sublinhado roxo). Antes 14px, 42px e texto roxo.
                  'inline-flex items-center gap-2 h-[30px] px-[14px] text-[12px] font-medium border-b-2 transition-colors -mb-px whitespace-nowrap ' +
                  (isActive
                    ? 'border-primary text-[color:var(--text)] font-semibold'
                    : 'border-transparent text-[color:var(--text-dim)] hover:text-foreground')
                }
              >
                {t.label}
              </button>
            );
          })}
        </nav>

        {/* ─── Tab content scrollable ──────────────────────────────────── */}
        <div
          role="tabpanel"
          className="flex-1 overflow-y-auto px-6 py-5"
          data-testid="cliente-drawer-tabpanel"
        >
          {contact && (
            <>
              {/* Tabs cadastrais 1-5 — Wagner 2026-05-27: MOUNTED SEMPRE (hidden via
                  CSS quando inativo) pra preservar state local + debounces pendentes
                  quando user troca de aba antes do autosave 800ms disparar. Padrão
                  Notion/Linear. Render-condicional anterior desmontava o componente,
                  matando state + cleanup clearTimeout matando debounces → user digita
                  CEP/número/etc e troca pra aba "Contato" em <800ms → valor sumia.
                  Tabs read-only (placas/ia) seguem condicionais — desmontar
                  é OK pra elas (consultas pesadas, sem state user-editável).
                  Auditoria agora é sub-aba de Operações (desmonta junto do OssTab). */}
              <div hidden={activeTab !== 'identificacao'}>
                <IdentificacaoTab
                  contact={contact}
                  onCriar={onCriar}
                  onCriado={onCriado}
                  tamanhosSempre={tamanhosSempre}
                  onCnpjEnderecoPersisted={() => {
                    router.reload({ only: ['customers'], preserveScroll: true, preserveState: true });
                    onGravado?.();
                    // Força remount do EnderecoTab pra sincronizar com novos campos
                    // da BrasilAPI (CEP/logradouro/bairro/cidade/UF). Sobrescrita
                    // autorizada (user clicou "Buscar CNPJ").
                    setEnderecoVersion((v) => v + 1);
                  }}
                  onContactUpdated={onContactUpdated}
                  onSaved={(field, value) => {
                    onGravado?.();
                    if (field === 'tipo' && (value === 'PF' || value === 'PJ')) setTipo(value);
                  }}
                />
              </div>
              {semCadastro && activeTab !== 'identificacao' && (
                <p className="text-sm text-muted-foreground" role="status">Preencha o nome em Identificação para abrir esta aba.</p>
              )}
              {!semCadastro && (<>
              <div hidden={activeTab !== 'contato'}>
                <ContatoTab contact={contact} onSaved={onGravado} />
              </div>
              <div hidden={activeTab !== 'endereco'}>
                <EnderecoTab
                  key={enderecoVersion}
                  contact={contact}
                  onContactUpdated={onContactUpdated}
                  onSaved={onGravado}
                  focar={campoDoLink(contact.id)}
                />
              </div>
              <div hidden={activeTab !== 'comercial'}>
                <ComercialTab contact={contact} priceGroups={priceGroups} sellingPriceGroups={sellingPriceGroups} limiteEscondido={limiteEscondido} onSaved={onGravado} />
              </div>
              <div hidden={activeTab !== 'classificacao'}>
                <ClassificacaoTab contact={contact} onSaved={onGravado} />
              </div>
              {activeTab === 'operacoes' && (
                <OssTab
                  contact={{ id: contact.id, name: contact.name }}
                  activeSubTab={opsSubTab}
                  onSubTabChange={setOpsSubTab}
                  /* Wagner 2026-06-01 — habilita anexar/excluir/notas no drawer.
                     Legado concede view/create/delete de documentos a quem vê o
                     contato (DocumentAndNoteController::__getPermission p/ App\Contact). */
                  permissions={{ upload: true, delete_document: true, edit_note: true }}
                  verValores={verValores}
                  /* chip "📎 N anexos" reflete a contagem viva após load/upload/delete */
                  onDocumentsCountChange={setLiveAnexosCount}
                  resumo={{
                    totalOs: contact.total_os ?? 0,
                    osAbertas: contact.os_abertas ?? 0,
                    osAtrasadas: contact.os_atrasadas ?? 0,
                    valorTotal: contact.valor_total ?? 0,
                    saldoDevedor: contact.saldo_devedor ?? contact.valor_aberto ?? 0,
                    creditoAFavor: contact.credito_a_favor ?? 0,
                    lastPurchaseAt: contact.last_purchase_at ?? contact.last_os_at ?? null,
                  }}
                />
              )}
              {activeTab === 'placas' && oficinaAutoEnabled && (
                <PlacasMainTab contactId={contact.id} />
              )}
              {activeTab === 'ia' && verValores && (
                <IATab contact={{ id: contact.id, name: contact.name }} />
              )}
              </>)}
            </>
          )}
        </div>

        {/* ─── Footer ──────────────────────────────────────────────────── */}
        <div className="border-t border-border bg-[var(--bg-2)] px-[18px] py-3 flex items-center justify-between">
          {/* O protótipo (`.cd-foot-pend`) mostra "N pendência(s)"; aqui era o texto fixo "1 pendência"
              para todo cliente, sem cálculo. Sai até existir a contagem real (decisão [W] do que conta). */}
          <div className="text-xs text-muted-foreground" />
          <div className="flex items-center gap-2">
            <Button
              variant="cowork-ghost"
              style={{ background: 'transparent', color: 'var(--text-dim)', fontSize: 12, fontWeight: 400, borderRadius: 8 }}
              onClick={() => onOpenChange(false)}
            >
              Cancelar
            </Button>
            <Button
              variant="cowork-primary"
              style={{ fontSize: 12, borderRadius: 8 }}
              onClick={() => {
                // Placeholder Wave B -- Wave C dispara PATCH autosave on blur.
                // router.reload only:['contact'] refresca payload sem rerender total.
                // TODO Wave C: substituir por toast "Salvo" + reload partial.
                // UC-VLOJ-805: sem nome não há cadastro. Fechar aqui perderia o digitado em silêncio.
                const campoDoNome = document.getElementById('id-nome') as HTMLInputElement | null;
                if (semCadastro && (campoDoNome?.value.trim().length ?? 0) < 3) {
                  setActiveTab('identificacao');
                  toast.error('Preencha o nome para criar o cadastro.');
                  campoDoNome?.focus();
                  return;
                }
                onOpenChange(false);
              }}
            >
              Salvar
            </Button>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
}

function Pagination({
  meta,
  perPage,
  onPageChange,
  onPerPageChange,
  onShowShortcuts,
}: {
  meta: ListMeta;
  perPage: number;
  onPageChange: (p: number) => void;
  onPerPageChange: (n: number) => void;
  /** Abre o cheat-sheet de atalhos — encaixado no rodapé (antes era FAB flutuante). */
  onShowShortcuts: () => void;
}) {
  const { current_page, last_page, total, from, to } = meta;
  const canPrev = current_page > 1;
  const canNext = current_page < last_page;
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 mt-3 px-1">
      <div className="text-xs text-muted-foreground">
        {/* Atalhos de teclado — discreto no canto do rodapé (Wagner 2026-06-15:
            "não gostei dele flutuante, deve ficar mais discreto, só encaixar").
            Sem wrapper flex extra (ratchet de layout · ADR 0253): o botão já é
            inline-flex e o texto flui inline ao lado. */}
        <button
          type="button"
          onClick={onShowShortcuts}
          aria-label="Atalhos de teclado"
          title="Atalhos de teclado (?)"
          className="inline-flex items-center gap-1.5 align-middle -ml-1 mr-1.5 rounded-md px-1.5 py-1 text-muted-foreground hover:bg-muted hover:text-foreground transition-colors"
        >
          <Keyboard size={14} />
          <Kbd>?</Kbd>
        </button>
        {total === 0
          ? 'Nenhum cliente'
          : `Mostrando ${from ?? 0}–${to ?? 0} de ${total.toLocaleString('pt-BR')}`}
      </div>
      <div className="flex items-center gap-3">
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <span>Por página</span>
          <Select value={String(perPage)} onValueChange={(v) => onPerPageChange(Number(v))}>
            <SelectTrigger variant="shadcn" size="sm" className="h-7 w-fit text-xs" aria-label="Itens por página">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {PER_PAGE_OPTIONS.map((n) => (
                <SelectItem key={n} value={String(n)}>
                  {n}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex items-center gap-1">
          <PageBtn onClick={() => onPageChange(1)} disabled={!canPrev} aria-label="Primeira página">
            <ChevronsLeft size={14} />
          </PageBtn>
          <PageBtn onClick={() => onPageChange(current_page - 1)} disabled={!canPrev} aria-label="Página anterior">
            <ChevronLeft size={14} />
          </PageBtn>
          <span className="px-2 text-xs tabular-nums text-foreground">
            {current_page} <span className="text-muted-foreground">/ {last_page}</span>
          </span>
          <PageBtn onClick={() => onPageChange(current_page + 1)} disabled={!canNext} aria-label="Próxima página">
            <ChevronRight size={14} />
          </PageBtn>
          <PageBtn onClick={() => onPageChange(last_page)} disabled={!canNext} aria-label="Última página">
            <ChevronsRight size={14} />
          </PageBtn>
        </div>
      </div>
    </div>
  );
}

function PageBtn({
  children,
  onClick,
  disabled,
  ...rest
}: React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return (
    <button
      type="button"
      onClick={onClick}
      disabled={disabled}
      {...rest}
      className="inline-flex h-7 w-7 items-center justify-center rounded border border-border bg-background text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-background"
    >
      {children}
    </button>
  );
}

// ─── KB-9.75 Slice A subcomponents ──────────────────────────────────────────
// Ref: prototipo-ui/cowork/Wagner/legado/clientes/clientes-975.jsx (MORTO 2026-08-25 — sem fonte no repo) (CommandPalette · CheatSheet)
// Charter: Pages/Cliente/Index.charter.md (Slice A não introduz Non-Goal nem Anti-hook).

type PaletteAction = {
  id: string;
  label: string;
  icon: typeof Plus;
  href?: string;
  action?: () => void;
};

function CommandPalette({
  rows,
  onClose,
  onSelectContact,
  onClearFilters,
  onCreateDraft,
}: {
  rows: ClienteRow[];
  onClose: () => void;
  onSelectContact: (id: number) => void;
  onClearFilters: () => void;
  onCreateDraft: () => void;
}) {
  const [query, setQuery] = useState('');
  const [selectedIdx, setSelectedIdx] = useState(0);

  const results = useMemo(() => {
    if (!query.trim()) return rows.slice(0, 8);
    const q = query.toLowerCase();
    return rows
      .filter(
        (r) =>
          r.name.toLowerCase().includes(q) ||
          (r.tax_number_masked ?? '').toLowerCase().includes(q) ||
          (r.mobile ?? '').includes(q),
      )
      .slice(0, 8);
  }, [rows, query]);

  const actions: PaletteAction[] = [
    { id: 'novo', label: 'Novo cliente', icon: Plus, action: () => { onClose(); onCreateDraft(); } },
    { id: 'importar', label: 'Importar clientes', icon: Upload, href: '/contacts/import' },
    { id: 'clear', label: 'Limpar filtros desta página', icon: X, action: onClearFilters },
  ];

  // Combined navigable items: rows first, then actions. Index is absolute.
  const totalItems = results.length + actions.length;

  useEffect(() => {
    setSelectedIdx(0);
  }, [query]);

  const activate = useCallback(
    (absIdx: number) => {
      if (absIdx < results.length) {
        const r = results[absIdx];
        if (r) onSelectContact(r.id);
        return;
      }
      const a = actions[absIdx - results.length];
      if (!a) return;
      if (a.href) {
        window.location.href = a.href;
      } else if (a.action) {
        a.action();
        onClose();
      }
    },
    [results, actions, onSelectContact, onClose],
  );

  const onInputKey = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setSelectedIdx((i) => Math.min(i + 1, Math.max(totalItems - 1, 0)));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setSelectedIdx((i) => Math.max(i - 1, 0));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      activate(selectedIdx);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      onClose();
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-start justify-center pt-24"
      role="dialog"
      aria-modal="true"
      aria-label="Busca rápida"
    >
      <div className="absolute inset-0 bg-black/40" onClick={onClose} aria-hidden="true" />
      <div className="relative w-full max-w-2xl rounded-lg border border-border bg-background shadow-2xl mx-4">
        <div className="flex items-center gap-2 border-b border-border px-4 py-3">
          <Search size={16} className="text-muted-foreground" aria-hidden="true" />
          <input
            type="text"
            autoFocus
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            onKeyDown={onInputKey}
            placeholder="Buscar cliente por nome, CNPJ/CPF, telefone — ou escolha uma ação…"
            className="flex-1 bg-transparent text-sm text-foreground placeholder:text-muted-foreground outline-none"
            aria-label="Termo de busca"
            // Caixa de combinação (WAI-ARIA APG): o foco fica no campo e as setas mudam a opção ativa.
            role="combobox"
            aria-expanded="true"
            aria-controls="cli-palette-lista"
            aria-autocomplete="list"
            aria-activedescendant={totalItems > 0 ? `cli-palette-opt-${selectedIdx}` : undefined}
          />
          <Kbd>Esc</Kbd>
        </div>

        <div className="max-h-[60vh] overflow-y-auto p-2">
          {query.trim() && results.length === 0 && (
            <div className="px-3 py-6 text-center text-xs text-muted-foreground">
              Sem clientes pra <span className="font-medium text-foreground">"{query}"</span>.
              Tente outro termo ou crie um novo cliente abaixo.
            </div>
          )}

          <div id="cli-palette-lista" role="listbox" aria-label="Resultados da busca rápida">
          {results.length > 0 && (
            <div role="group" aria-labelledby="cli-palette-g-clientes">
              <div id="cli-palette-g-clientes" className="px-2 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                Clientes {query.trim() ? `(${results.length})` : '(recentes)'}
              </div>
              {results.map((r, idx) => {
                const sel = selectedIdx === idx;
                return (
                  <button
                    key={r.id}
                    id={`cli-palette-opt-${idx}`}
                    type="button"
                    role="option"
                    tabIndex={-1}
                    onClick={() => activate(idx)}
                    onMouseEnter={() => setSelectedIdx(idx)}
                    className={
                      'w-full text-left flex items-center gap-3 rounded-md px-3 py-2 transition-colors ' +
                      (sel ? 'bg-muted text-foreground' : 'hover:bg-muted/50')
                    }
                    aria-selected={sel}
                  >
                    <ClienteAvatar name={r.name} size={32} />
                    <div className="flex-1 min-w-0">
                      <div className="text-sm text-foreground truncate">{r.name}</div>
                      <div className="text-[11px] text-muted-foreground tabular-nums truncate">
                        {r.tax_number_masked ?? '—'}
                        {r.mobile ? ` · ${r.mobile}` : ''}
                      </div>
                    </div>
                    <StatusBadge status={r.status} />
                  </button>
                );
              })}
            </div>
          )}

          <div role="group" aria-labelledby="cli-palette-g-acoes" className="mt-2 pt-2 border-t border-border">
            <div id="cli-palette-g-acoes" className="px-2 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
              Ações
            </div>
            {actions.map((a, idx) => {
              const absIdx = results.length + idx;
              const sel = selectedIdx === absIdx;
              const Icon = a.icon;
              const cls =
                'w-full text-left flex items-center gap-3 rounded-md px-3 py-2 transition-colors ' +
                (sel ? 'bg-muted text-foreground' : 'hover:bg-muted/50 text-muted-foreground');
              if (a.href) {
                return (
                  <a key={a.id} id={`cli-palette-opt-${absIdx}`} role="option" tabIndex={-1} href={a.href} onMouseEnter={() => setSelectedIdx(absIdx)} className={cls} aria-selected={sel}>
                    <Icon size={14} />
                    <span className="text-sm">{a.label}</span>
                  </a>
                );
              }
              return (
                <button
                  key={a.id}
                  id={`cli-palette-opt-${absIdx}`}
                  type="button"
                  role="option"
                  tabIndex={-1}
                  onClick={() => activate(absIdx)}
                  onMouseEnter={() => setSelectedIdx(absIdx)}
                  className={cls}
                  aria-selected={sel}
                >
                  <Icon size={14} />
                  <span className="text-sm">{a.label}</span>
                </button>
              );
            })}
          </div>
          </div>
        </div>

        <div className="flex items-center gap-3 border-t border-border px-4 py-2 text-[10px] text-muted-foreground">
          <span className="inline-flex items-center gap-1">
            <Kbd>↑</Kbd>
            <Kbd>↓</Kbd> navegar
          </span>
          <span className="inline-flex items-center gap-1">
            <Kbd>
              <CornerDownLeft size={10} />
            </Kbd>{' '}
            abrir
          </span>
          <span className="inline-flex items-center gap-1">
            <Kbd>Esc</Kbd> fechar
          </span>
        </div>
      </div>
    </div>
  );
}

function CheatSheet({ onClose }: { onClose: () => void }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        onClose();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  const items: Array<{ keys: ReactNode[]; label: string }> = [
    { keys: [<Kbd key="meta">⌘</Kbd>, <Kbd key="k">K</Kbd>], label: 'busca global do sistema' },
    { keys: [<Kbd key="slash">/</Kbd>], label: 'Focar busca da página' },
    { keys: [<Kbd key="j">J</Kbd>], label: 'Próxima linha' },
    { keys: [<Kbd key="k2">K</Kbd>], label: 'Linha anterior' },
    { keys: [<Kbd key="enter">Enter</Kbd>], label: 'Abrir cliente focado' },
    { keys: [<Kbd key="esc">Esc</Kbd>], label: 'Fechar modal ou cancelar foco' },
    { keys: [<Kbd key="q">?</Kbd>], label: 'Mostrar atalhos (este painel)' },
  ];

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center"
      role="dialog"
      aria-modal="true"
      aria-label="Atalhos de teclado"
    >
      <div className="absolute inset-0 bg-black/40" onClick={onClose} aria-hidden="true" />
      <div className="relative w-full max-w-md rounded-lg border border-border bg-background shadow-2xl mx-4">
        <div className="flex items-center justify-between border-b border-border px-4 py-3">
          <div className="flex items-center gap-2">
            <Keyboard size={16} className="text-muted-foreground" />
            <h2 className="text-sm font-semibold text-foreground">Atalhos de teclado</h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Fechar painel de atalhos"
            className="text-muted-foreground hover:text-foreground"
          >
            <X size={16} />
          </button>
        </div>
        <ul className="p-2 space-y-0.5">
          {items.map((it) => (
            <li
              key={it.label}
              className="flex items-center justify-between gap-3 rounded-md px-3 py-2 hover:bg-muted/40"
            >
              <span className="text-sm text-foreground">{it.label}</span>
              <span className="flex items-center gap-1">{it.keys}</span>
            </li>
          ))}
        </ul>
        <div className="border-t border-border px-4 py-2 text-[10px] text-muted-foreground">
          Atalhos pausam quando você está digitando em um campo. <Kbd>⌘K</Kbd> sempre funciona.
        </div>
      </div>
    </div>
  );
}

function Kbd({ children }: { children: ReactNode }) {
  return (
    <kbd className="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded border border-border bg-muted px-1.5 text-[10px] font-medium text-muted-foreground tabular-nums">
      {children}
    </kbd>
  );
}
