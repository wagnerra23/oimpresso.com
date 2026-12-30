// Cobrança Recorrente — primeiro Page Inertia (v9,75 Ondas 3+4+5).
// Visual canon: prototipo-ui/cowork/Wagner/legado/recurring/recurring-page.jsx (MORTO 2026-08-25 — sem fonte no repo) (Refino #1 — 3-col base).
// Charter: ./Index.charter.md
// Refs: ADR 0104 MWART · 0107 visual gate · 0114 Cowork loop · 0093 multi-tenant Tier 0

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, router } from '@inertiajs/react';
import { Inline } from '@/Components/layout'; // F3b — layout via primitivos (ADR 0253)
// Onda 12/13/18 v9,75 — sub-components Cowork refinos
import TroubleshooterOverlay from './_components/TroubleshooterOverlay';
import PresentationMode from './_components/PresentationMode';
import TourOnboarding, { TOUR_DONE_KEY } from './_components/TourOnboarding';
import CheatSheet from './_components/CheatSheet';
import CmdPalette from './_components/CmdPalette';
import JanaPanel from './_components/JanaPanel';
import PixAutomaticoBloco, { type PixAutoStatus } from './_components/PixAutomaticoBloco';
import CartaoRecorrenteBloco, { type CartaoRecorrente } from './_components/CartaoRecorrenteBloco';
import NotaFiscalBloco from './_components/NotaFiscalBloco';
import { notaDeGravada, notaParaPayload, notaValida, type NotaGravada } from './_components/notaFiscal';
import { formDoRascunho, type RascunhoAssinatura } from './_components/rascunhoAssinatura';
import { printSubDetail, installPrintStyles } from './_components/printExtractStyles';
import { FiltroChip, FiltroSep, type ChipTom } from './_components/FiltroChip';
import { assinaturasAtivas, ticketMedio, precisamDeAcao } from './_components/kpis';
import ContratoBloco from './_components/ContratoBloco';
import AcaoDoContratoDialog from './_components/AcaoDoContratoDialog';
import CancelarAssinaturaDialog from './_components/CancelarAssinaturaDialog';
import type { Acao } from './_components/contrato';
import HistoricoPagamentos from './_components/HistoricoPagamentos';
import type { HistoricoMes } from './_components/historico';
import { Segmented } from '@/Components/ui/segmented';
import {
  Banknote,
  CreditCard,
  Pause,
  Pencil,
  Play,
  Plus,
  RefreshCw,
  Search,
  Star,
  XCircle,
  Zap,
  type LucideIcon,
} from 'lucide-react';
// Onda 21 v9,75 — componentes DS pro drawer Nova assinatura (conformidade ui:lint R1 + eslint ds/*).
import RecurringBillingSubNav from './_components/RecurringBillingSubNav';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription, SheetFooter } from '@/Components/ui/sheet';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Button } from '@/Components/ui/button';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { FieldError, FieldSuccess, RequiredMark } from '@/Components/ui/field-state';
import {
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { hojeLocal } from '@/Lib/datetime-br';

// ────────────────────────────────────────────────────────────────
// TIPOS — espelham SubscriptionIndexPresenter (PHP)
// ────────────────────────────────────────────────────────────────

type VisualStatus = 'em_dia' | 'atrasada' | 'retentando' | 'falhou' | 'pausada' | 'cancelada';
type PaymentMethod = 'pix' | 'boleto' | 'card';
type FiscalType = 'nfe' | 'nfse' | 'none';
type Tab = 'assinaturas' | 'planos' | 'faturas' | 'configuracoes';

interface Filters {
  /** CSV de status visuais marcados ("retentando,falhou"); vazio = todos. */
  status_visual: string;
  plan_id?: number;
  when: string;
  busca: string;
  // F3b (2026-06-29) — preset "Personalizado": intervalo custom de próxima cobrança.
  from?: string;
  to?: string;
}

interface Kpis {
  mrr: number;
  mrr_delta: number;
  churn_count: number;
  churn_rate: number;
  next_charge_when: string;
  next_charge_value: number;
  next_charge_count: number;
  failed_count: number;
  retrying_count: number;
  active_count: number;
  /** Pagam alguma coisa: fora teste grátis e cortesia. Divide o ticket médio. */
  paying_count: number;
  /** Em teste grátis: contam nas ativas, mas ainda não pagam. */
  trialing_count: number;
  paused_count: number;
  total_ltv: number;
  /** Contagem por status visual pros chips do filtro (carteira inteira). */
  status_counts?: Record<VisualStatus, number>;
}

interface SubRow {
  id: number;
  client: string;
  cnpj: string | null;
  plan_id: number;
  plan_name: string;
  plan_cycle: string;
  since: string | null;
  method: PaymentMethod;
  status: VisualStatus;
  retry: number | null;
  retry_max: number;
  next_at: string | null;
  next_value: number;
  /** O que o contrato cobra a cada período, com licenças, itens e descontos. `next_value` é o valor combinado, que se edita. */
  cobra: number;
  /** Quanto a próxima fatura deve cobrar, com o que está lançado para ela. Nulo: não sai fatura. */
  proxima_fatura: number | null;
  /** Fatura única: no principal, quantos contratos vão nela e o total; na filial, em qual contrato ela sai. */
  fatura_junta?: { contratos: number; total: number } | { principal: number } | null;
  /** Fim do teste grátis, só de quem está nele. */
  teste_ate: string | null;
  /** Quanto entra na receita do mês, com itens e descontos: anual vale 1/12; pausado, cancelado e teste, zero. */
  por_mes: number;
  os: string | null;
  is_pinned: boolean;
  paid: number | null;
  missed: number | null;
  ltv: number | null;
  // Licenças do Office Impresso contratadas (decisão [W] 2026-12-21). null = não informado.
  licencas?: number | null;
  contact: { name: string; phone: string; email: string | null };
  note: { body: string; by: string; at: string | null } | null;
  // type = efetivo (o da assinatura ou o herdado do plano); origem diz de onde veio; nota = o que a assinatura gravou.
  fiscal: {
    type: FiscalType;
    origem?: 'assinatura' | 'plano' | 'nenhum';
    servico?: string | null;
    nota?: NotaGravada | null;
    plano_type?: FiscalType | null;
    channels: string[];
    last_nf: string | null;
  };
  // US-RB-020 — null = recurso desligado; status null = sem mandato ainda.
  pix_automatico?: { status: PixAutoStatus | null; pix_copia_cola: string | null } | null;
  // US-RB-011 — null = recurso desligado; ultimos_4 null = nenhum cartão salvo. Nunca o token.
  cartao_recorrente?: CartaoRecorrente | null;
  churn_reason: string | null;
  paused_until: string | null;
  canceled_at: string | null;
  // UC-RBSUB-17 — faturas reais dos últimos 12 meses (pelo vencimento); sem valor.
  historico?: HistoricoMes[] | null;
}

interface SubsPaginated {
  data: SubRow[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

interface PlanRow {
  id: number;
  name: string;
  cycle: string;
  cycle_label: string;
  price: number;
  items: string | null;
  fiscal_type: FiscalType;
  /** Dias de teste grátis que a nova assinatura vai ter; zero quando a empresa não usa. */
  dias_gratis: number;
}

interface PageProps {
  filters: Filters;
  tab: Tab;
  /** `null`: a pessoa só vê parte das contas, e o total é da empresa inteira. */
  kpis?: Kpis | null;
  subscriptions?: SubsPaginated;
  plans?: PlanRow[];
  openCreate?: boolean;
  // UC-RBSUB-14 / UC-JUNICA-83: mensalidade que a Jana preencheu (?rascunho={id}); null sem rascunho.
  rascunhoAssinatura?: RascunhoAssinatura | null;
}

// Filtro por plano: shadcn Select proíbe SelectItem value="" — sentinel pro "todos".
const ALL_PLANS = '__todos__';

// ────────────────────────────────────────────────────────────────
// HELPERS
// ────────────────────────────────────────────────────────────────

const BRL = (n: number) =>
  n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });


function hueFor(name: string): number {
  let h = 0;
  for (let i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) >>> 0;
  return h % 360;
}

function initials(name: string): string {
  return (name || '')
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0] || '')
    .join('')
    .toUpperCase()
    .slice(0, 2);
}

function daysAgoLabel(iso: string | null): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (isNaN(d.getTime())) return null;
  const diff = Math.floor((Date.now() - d.getTime()) / 86400000);
  if (diff <= 0) return 'hoje';
  if (diff === 1) return 'ontem';
  if (diff < 30) return `há ${diff}d`;
  if (diff < 365) return `há ${Math.floor(diff / 30)}m`;
  return `há ${Math.floor(diff / 365)}a`;
}

function nextLabel(iso: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (isNaN(d.getTime())) return iso;
  const diff = Math.ceil((d.getTime() - Date.now()) / 86400000);
  if (diff === 0) return 'hoje';
  if (diff === 1) return 'amanhã';
  if (diff < 0) return `há ${-diff}d`;
  return `em ${diff} dias`;
}

function nextDateBR(iso: string | null): string | null {
  if (!iso) return null;
  // Só a data: sem a hora, o navegador lê como UTC e mostra o dia anterior no Brasil.
  const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso}T00:00:00` : iso);
  if (isNaN(d.getTime())) return null;
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' });
}

const STATUS_STYLES: Record<VisualStatus, { label: string; classes: string; dot: string }> = {
  em_dia: {
    label: 'em dia',
    classes: 'bg-success-soft text-success-fg ring-success/30',
    dot: 'bg-success',
  },
  atrasada: {
    label: 'em atraso',
    classes: 'bg-destructive-soft text-destructive-fg ring-destructive/30',
    dot: 'bg-destructive',
  },
  retentando: {
    label: 'retentando',
    classes: 'bg-warning-soft text-warning-fg ring-warning/30',
    dot: 'bg-warning',
  },
  falhou: {
    label: 'falhou',
    classes: 'bg-destructive-soft text-destructive-fg ring-destructive/30',
    dot: 'bg-destructive',
  },
  pausada: {
    label: 'pausada',
    classes: 'bg-muted text-foreground ring-border',
    dot: 'bg-muted-foreground',
  },
  cancelada: {
    label: 'cancelada',
    classes: 'bg-muted text-muted-foreground ring-border line-through',
    dot: 'bg-border',
  },
};

const METHOD_ICONS: Record<PaymentMethod, LucideIcon> = {
  pix: Zap,
  boleto: Banknote,
  card: CreditCard,
};

// Badge categórico por TIPO fiscal (nfe/nfse). Forma do protótipo `.cr-fiscal-badge`: NF-e no
// acento (accent-soft/accent), NFS-e no verde — em token do DS (2026-12-19, era blue/emerald cru).
const FISCAL_TYPE_BADGE: Record<string, string> = {
  nfe: 'bg-primary/10 text-primary',
  nfse: 'bg-success-soft text-success-fg',
};
const FISCAL_TYPE_BADGE_NONE = 'bg-muted text-muted-foreground';

// ────────────────────────────────────────────────────────────────
// SUB-COMPONENTES
// ────────────────────────────────────────────────────────────────

function Avatar({ name, size = 28 }: { name: string; size?: number }) {
  const h = hueFor(name);
  return (
    <span
      className="inline-flex items-center justify-center rounded-full font-semibold text-white shrink-0"
      style={{
        width: size,
        height: size,
        fontSize: size * 0.42,
        background: `linear-gradient(135deg, oklch(0.70 0.10 ${h}), oklch(0.50 0.13 ${h}))`,
      }}
    >
      {initials(name)}
    </span>
  );
}

function StatusBadge({ status, retry, retryMax, emTeste = false }: { status: VisualStatus; retry?: number | null; retryMax?: number; emTeste?: boolean }) {
  const s = STATUS_STYLES[status];
  if (emTeste && status === 'em_dia') {
    return <span className="inline-flex rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground ring-1 ring-border">em teste</span>;
  }
  if (status === 'retentando' && retry != null) {
    const max = retryMax || 3;
    return (
      <span className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ${s.classes}`}>
        <span className="flex gap-0.5" aria-hidden="true">
          {Array.from({ length: max }, (_, i) => (
            <span
              key={i}
              className={`h-1 w-1 rounded-full ${i < retry ? 'bg-warning-fg' : 'bg-warning/30'}`}
            />
          ))}
        </span>
        retentando {retry}/{max}
      </span>
    );
  }
  if (status === 'falhou' && retry != null) {
    return (
      <span className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ${s.classes}`}>
        falhou {retry}x
      </span>
    );
  }
  return (
    <span className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ${s.classes}`}>
      {s.label}
    </span>
  );
}

function MethodIcon({ method, size = 12 }: { method: PaymentMethod; size?: number }) {
  const Icon = METHOD_ICONS[method];
  return <Icon size={size} className="text-muted-foreground" />;
}

function KpiCard({ label, value, delta, deltaTone = 'neutral', hero = false }: {
  label: string;
  value: ReactNode;
  delta?: ReactNode;
  deltaTone?: 'ok' | 'warn' | 'bad' | 'neutral';
  hero?: boolean;
}) {
  // Tons em token do DS (2026-12-19 — eram emerald/amber/rose cru).
  const deltaCls = {
    ok: 'text-success-fg',
    warn: 'text-warning-fg',
    bad: 'text-destructive-fg',
    neutral: 'text-muted-foreground',
  }[deltaTone];

  if (hero) {
    // Forma do protótipo `.cr-stat-hero`: no claro, fundo = cor do texto e valor = cor da superfície.
    // No escuro o cartão NÃO inverte para claro (catraca tema-escuro: nenhuma superfície clara no
    // escuro); fica no tom `muted`, destacado do resto pelo contraste do valor. Sem sparkline: o protótipo não tem, e a que havia aqui era inventada a
    // partir do MRR atual (não havia histórico por trás — gap de confiança do scorecard 07-05).
    return (
      <div data-contract="kpi-mrr" className="rounded-lg bg-foreground p-4 text-background shadow-sm ring-1 ring-foreground dark:bg-muted dark:text-foreground dark:ring-border">
        <div className="text-[11px] font-medium uppercase tracking-wider text-background/75 dark:text-muted-foreground">{label}</div>
        <div className="mt-2 text-2xl font-bold tabular-nums">{value}</div>
        {delta && <div className="mt-1 text-xs font-medium text-background/80 dark:text-muted-foreground">{delta}</div>}
      </div>
    );
  }
  return (
    <div className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
      <div className="text-[11px] font-medium uppercase tracking-wider text-muted-foreground">{label}</div>
      <div className="mt-2 text-2xl font-bold text-foreground tabular-nums">{value}</div>
      {delta && <div className={`mt-1 text-xs font-medium ${deltaCls}`}>{delta}</div>}
    </div>
  );
}

/** Abaixo de 1100px (charter: 3ª coluna só em ≥1100px) o detalhe abre por cima da lista. Sem
 *  matchMedia (SSR, teste) vale a tela larga, o comportamento de antes. */
const QUERY_ESTREITA = '(max-width: 1099px)';
const mq = (): MediaQueryList | null =>
  typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia(QUERY_ESTREITA) : null;
function useTelaEstreita(): boolean {
  const [estreita, setEstreita] = useState<boolean>(() => mq()?.matches ?? false);
  useEffect(() => {
    const m = mq();
    if (!m) return;
    const onChange = () => setEstreita(m.matches);
    onChange();
    m.addEventListener?.('change', onChange);
    return () => m.removeEventListener?.('change', onChange);
  }, []);
  return estreita;
}

// ────────────────────────────────────────────────────────────────
// PAGE
// ────────────────────────────────────────────────────────────────

export default function RecurringBillingIndex(props: PageProps) {
  const { filters, kpis, subscriptions, plans } = props;
  // A página é sempre a vista Assinaturas; as outras 3 têm rota própria (RecurringBillingSubNav).
  const [tab] = useState<Tab>(props.tab || 'assinaturas');
  const [activeId, setActiveId] = useState<number | null>(null);
  // Abaixo de 1100px: o detalhe é uma folha por cima da lista, aberta pela linha (UC-RBSUB-18).
  const estreita = useTelaEstreita();
  const [detalheAberto, setDetalheAberto] = useState(false);
  const abrirLinha = (id: number) => {
    setActiveId(id);
    if (estreita) setDetalheAberto(true);
  };
  // Onda 21 v9,75 — drawer "Nova assinatura" (auto-abre via ?new=1 / atalho N).
  // Rascunho da Jana abre o drawer Nova assinatura já preenchido (a pessoa confere e salva).
  const [showCreate, setShowCreate] = useState<boolean>((props.openCreate ?? false) || !!props.rascunhoAssinatura);
  // Onda 24 v9,75 — drawer Editar cobrança (valor/ciclo/forma → PUT).
  const [editSub, setEditSub] = useState<SubRow | null>(null);
  // Filtro em linha (2026-12-10 [W]): status multi-select, igual aos chips do Financeiro.
  const [statusFilter, setStatusFilter] = useState<VisualStatus[]>(
    (filters.status_visual || '').split(',').filter(Boolean) as VisualStatus[],
  );
  const [planFilter, setPlanFilter] = useState<number>(filters.plan_id || 0);
  // Onda 13/14/18 v9,75 — overlays modal state
  const [showCheatsheet, setShowCheatsheet] = useState(false);
  const [showPresentation, setShowPresentation] = useState(false);
  const [showCmdPalette, setShowCmdPalette] = useState(false);
  const [showTour, setShowTour] = useState(false);
  const [trouble, setTrouble] = useState<'boleto-recusado' | 'cartao-expirado' | 'cliente-sumiu' | 'suspensao' | null>(null);

  // Onda 13 v9,75 — Tour onboarding primeira vez + print styles install
  useEffect(() => {
    try {
      installPrintStyles();
      if (localStorage.getItem(TOUR_DONE_KEY) !== '1') {
        setShowTour(true);
      }
    } catch {
      // silently ignore (private mode etc)
    }
  }, []);
  const [whenFilter, setWhenFilter] = useState<string>(filters.when || 'any');
  // F3b (2026-06-29) — intervalo custom do preset "Personalizado" (próxima cobrança).
  const [customFrom, setCustomFrom] = useState<string>(filters.from || '');
  const [customTo, setCustomTo] = useState<string>(filters.to || '');
  const [search, setSearch] = useState<string>(filters.busca || '');
  const [onlyPinned, setOnlyPinned] = useState(false);
  const searchRef = useRef<HTMLInputElement>(null);

  // Reload server-side on filter change (Inertia partial reload — só re-fetch subscriptions+kpis)
  function applyFilters(next: Partial<{ status: VisualStatus[]; plan: number; when: string; q: string; from: string; to: string }>) {
    const nextWhen = next.when ?? whenFilter;
    router.reload({
      data: {
        status: (next.status ?? statusFilter).join(','),
        plan_id: (next.plan ?? planFilter) || '',
        when: nextWhen,
        q: next.q ?? search,
        // F3b — intervalo só vai quando o preset é "Personalizado"; senão limpa.
        from: nextWhen === 'custom' ? (next.from ?? customFrom) : '',
        to: nextWhen === 'custom' ? (next.to ?? customTo) : '',
      },
      only: ['subscriptions', 'kpis'],
    });
  }

  const subsData = useMemo(() => subscriptions?.data || [], [subscriptions]);

  // Filtros client-side adicionais (favoritos)
  const filtered = useMemo(() => {
    if (!onlyPinned) return subsData;
    return subsData.filter((s) => s.is_pinned);
  }, [subsData, onlyPinned]);

  const active = useMemo(() => {
    if (!activeId) return filtered[0] ?? null;
    return filtered.find((s) => s.id === activeId) ?? filtered[0] ?? null;
  }, [filtered, activeId]);

  const filteredMrr = filtered.reduce((acc, s) => acc + (s.por_mes || 0), 0);

  // Onda 18 v9,75 — atalhos teclado completos (depois de filtered+active calculados).
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      // Onda 21 — drawer aberto: Sheet gerencia teclado (Esc/foco), ignora atalhos globais.
      if (showCreate || (estreita && detalheAberto)) return;
      const t = e.target as HTMLElement;
      const inField = t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable;
      if (inField && e.key !== 'Escape') return;
      if (e.key === '/') {
        e.preventDefault();
        searchRef.current?.focus();
      } else if (e.key === 'Escape') {
        (t as HTMLInputElement).blur?.();
      } else if ((e.key === 'j' || e.key === 'k') && !e.metaKey && !e.ctrlKey) {
        e.preventDefault();
        const idx = filtered.findIndex((s) => s.id === active?.id);
        if (e.key === 'j' && idx >= 0 && idx < filtered.length - 1) {
          const next = filtered[idx + 1];
          if (next) setActiveId(next.id);
        } else if (e.key === 'k' && idx > 0) {
          const prev = filtered[idx - 1];
          if (prev) setActiveId(prev.id);
        }
      } else if ((e.key === 'b' || e.key === 'B') && !e.metaKey && !e.ctrlKey) {
        if (active) {
          e.preventDefault();
          router.post(`/recurring-billing/${active.id}/favorite`, {} as Record<string, never>, {
            preserveScroll: true,
            onSuccess: () => router.reload({ only: ['subscriptions'] }),
          });
        }
      } else if (e.key === '?') {
        e.preventDefault();
        setShowCheatsheet(true);
      } else if (e.key === 'P' && e.shiftKey) {
        e.preventDefault();
        setShowPresentation(true);
      } else if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) {
        // Onda 14 v9,75 — ⌘K abre CmdPalette
        e.preventDefault();
        setShowCmdPalette(true);
      } else if ((e.key === 'n' || e.key === 'N') && !e.metaKey && !e.ctrlKey) {
        // Onda 21 v9,75 — N abre drawer Nova assinatura
        e.preventDefault();
        setShowCreate(true);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [filtered, active, showCreate, estreita, detalheAberto]);

  // ── Filtros temporais
  const WHEN_FILTERS: Array<{ key: string; label: string }> = [
    { key: 'any', label: 'Qualquer data' },
    { key: 'today', label: 'Hoje' },
    { key: 'tomorrow', label: 'Amanhã' },
    { key: 'week', label: 'Esta semana' },
    { key: 'month', label: 'Próx. 30 dias' },
    { key: 'custom', label: 'Personalizado' },
  ];

  // ── Filtros status
  // Chips multi-select (nenhum marcado = todas). Tom = cor semântica do status.
  const STATUS_FILTERS: Array<{ key: VisualStatus; label: string; tom: ChipTom }> = [
    { key: 'em_dia', label: 'Em dia', tom: 'success' },
    { key: 'atrasada', label: 'Em atraso', tom: 'destructive' },
    { key: 'retentando', label: 'Retentando', tom: 'warning' },
    { key: 'falhou', label: 'Falharam', tom: 'destructive' },
    { key: 'pausada', label: 'Pausadas', tom: 'muted' },
    { key: 'cancelada', label: 'Canceladas', tom: 'muted' },
  ];
  // Protótipo: "vazio total" = carteira sem nada e sem recorte aplicado.
  const vazioTotal =
    search.trim() === '' && statusFilter.length === 0 && !onlyPinned && !planFilter && whenFilter === 'any';
  const limparFiltros = () => {
    setStatusFilter([]);
    setPlanFilter(0);
    setWhenFilter('any');
    setCustomFrom('');
    setCustomTo('');
    setSearch('');
    setOnlyPinned(false);
    router.reload({ data: { status: '', plan_id: '', when: 'any', q: '', from: '', to: '' }, only: ['subscriptions', 'kpis'] });
  };
  const toggleStatus = (k: VisualStatus) => {
    const next = statusFilter.includes(k) ? statusFilter.filter((x) => x !== k) : [...statusFilter, k];
    setStatusFilter(next);
    applyFilters({ status: next });
  };

  return (
    <>
      <Head title="Cobrança Recorrente" />

      <div className="min-h-screen bg-muted p-4 md:p-6">
        {/* ── HEADER ── */}
        <header className="mb-4" data-contract="cabecalho">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div>
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">Cobrança recorrente</h1>
              <div className="mt-1 font-mono text-[11px] uppercase tracking-wider text-muted-foreground">
                {kpis ? (
                  <>
                    {kpis.active_count - kpis.trialing_count} ATIVAS{kpis.trialing_count > 0 ? ` · ${kpis.trialing_count} EM TESTE` : ''} · MRR {BRL(kpis.mrr)} · CHURN {kpis.churn_rate}%
                  </>
                ) : (
                  kpis === undefined && 'carregando…'
                )}
              </div>
            </div>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => setShowCreate(true)}
                className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-2 text-sm font-medium text-primary-foreground shadow-sm hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                title="Nova assinatura (N)"
                aria-keyshortcuts="N"
              >
                <Plus size={14} aria-hidden="true" />
                Nova assinatura
                <kbd aria-hidden="true" className="ml-1 rounded bg-primary-foreground/20 px-1 text-[10px] font-mono">N</kbd>
              </button>
            </div>
          </div>
        </header>

        {/* Navegação das 4 vistas abaixo do título, como no protótipo (ph-nav) — era um grupo de
            abas com contador à direita do título até 2026-11-23 (medição #11360, divergência 3). */}
        <RecurringBillingSubNav ativa="recurring-billing" />

        {/* ── 4 KPI CARDS ── */}
        <Deferred data="kpis" fallback={<KpiSkeleton />}>
          {kpis && (
            <div data-contract="kpis" className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              {/* Hint do protótipo (`KpiStrip`): ativas + ticket médio. Antes: "baseline", porque o
                  backend manda mrr_delta = 0 fixo (SubscriptionIndexPresenter::computeKpis). */}
              <KpiCard
                label="MRR · receita recorrente"
                value={BRL(kpis.mrr)}
                delta={`${assinaturasAtivas(kpis.active_count, kpis.trialing_count)} · ticket médio ${BRL(ticketMedio(kpis.mrr, kpis.paying_count))}`}
                hero
              />
              <KpiCard
                label="Churn este mês"
                value={`${kpis.churn_count} ${kpis.churn_count === 1 ? 'cancelamento' : 'cancelamentos'}`}
                delta={`taxa ${kpis.churn_rate}%`}
                deltaTone={kpis.churn_count > 0 ? 'warn' : 'neutral'}
              />
              <KpiCard
                label="Próxima cobrança"
                value={kpis.next_charge_when}
                delta={`${BRL(kpis.next_charge_value)} · ${kpis.next_charge_count} ${kpis.next_charge_count === 1 ? 'cobrança' : 'cobranças'}`}
                deltaTone="neutral"
              />
              {/* Protótipo: "Retentando ou falhou" = as duas situações que pedem ação. Antes o rótulo
                  era "Retentado falhos" e o número só contava as que falharam. */}
              <KpiCard
                label="Retentando ou falhou"
                value={precisamDeAcao(kpis)}
                delta={precisamDeAcao(kpis) > 0 ? 'requer ação' : 'nada pendente'}
                deltaTone={precisamDeAcao(kpis) > 0 ? 'bad' : 'neutral'}
              />
            </div>
          )}
        </Deferred>

        {/* ── 3-COL BODY (sub-tab Assinaturas) ──
            Onda 22 v9,75: removido placeholder "em construção" morto — as abas
            Planos/Faturas/Configurações navegam via router.visit pras Pages reais
            (Ondas 6/7/8), então `tab` é sempre 'assinaturas' nesta página. */}
        {tab === 'assinaturas' && (
          <>
          {/* ── FILTRO EM LINHA (2026-12-10 [W]: "em linha, igual ao financeiro") ──
              Era uma coluna de 220px à esquerda. Agora são duas linhas acima da lista,
              na mesma anatomia do Financeiro Unificado: linha 1 = data (segmentado) +
              resumo do recorte; linha 2 = chips de status multi-select + favoritos +
              plano + busca. */}
          <div data-contract="filtros" className="mb-3 rounded-lg bg-card p-2.5 shadow-sm ring-1 ring-border">
            <div className="flex flex-wrap items-center gap-2">
              <span className="whitespace-nowrap text-[11px] font-medium uppercase tracking-widest text-muted-foreground">
                Próxima cobrança
              </span>
              <div className="max-w-full overflow-x-auto">
              <Segmented
                value={whenFilter}
                onValueChange={(v) => {
                  setWhenFilter(v);
                  applyFilters({ when: v });
                }}
                options={WHEN_FILTERS.map((f) => ({ value: f.key, label: f.label }))}
                aria-label="Próxima cobrança"
              />
              </div>
              {/* F3b (2026-06-29 · [W]) — "Personalizado" revela o intervalo na própria linha. */}
              {whenFilter === 'custom' && (
                <Inline gap={2}>
                  <span className="text-[12px] text-muted-foreground">De</span>
                  <Input
                    type="date"
                    value={customFrom}
                    max={customTo || undefined}
                    onChange={(e) => { setCustomFrom(e.target.value); applyFilters({ when: 'custom', from: e.target.value }); }}
                    className="h-7 w-auto"
                    aria-label="Próxima cobrança de"
                  />
                  <span className="text-[12px] text-muted-foreground">até</span>
                  <Input
                    type="date"
                    value={customTo}
                    min={customFrom || undefined}
                    onChange={(e) => { setCustomTo(e.target.value); applyFilters({ when: 'custom', to: e.target.value }); }}
                    className="h-7 w-auto"
                    aria-label="Próxima cobrança até"
                  />
                </Inline>
              )}
              <div role="status" aria-live="polite" className="ml-auto whitespace-nowrap text-[12px] text-muted-foreground tabular-nums">
                {filtered.length} de {subscriptions?.meta.total ?? subsData.length} · MRR filtrado{' '}
                <span className="font-mono font-semibold text-foreground">{BRL(filteredMrr)}</span>
              </div>
            </div>

            <div className="mt-2 flex flex-wrap items-center gap-2">
              <div role="group" aria-label="Filtrar por situação" className="flex flex-wrap items-center gap-1.5">
                {STATUS_FILTERS.map((f) => (
                  <FiltroChip
                    key={f.key}
                    label={f.label}
                    tom={f.tom}
                    on={statusFilter.includes(f.key)}
                    count={kpis?.status_counts?.[f.key]}
                    onClick={() => toggleStatus(f.key)}
                  />
                ))}
              </div>
              <FiltroSep />
              <FiltroChip
                caixa={false}
                tom="warning"
                on={onlyPinned}
                onClick={() => setOnlyPinned((p) => !p)}
                icon={<Star size={12} aria-hidden className={onlyPinned ? 'fill-current' : ''} />}
                label="Favoritos"
                count={subsData.filter((s) => s.is_pinned).length}
                title="Mostrar só as assinaturas marcadas com estrela (atalho B marca a selecionada)"
              />
              {plans && plans.length > 0 && (
                <>
                  <FiltroSep />
                  <Select
                    value={String(planFilter || ALL_PLANS)}
                    onValueChange={(v) => {
                      const id = v === ALL_PLANS ? 0 : Number(v);
                      setPlanFilter(id);
                      applyFilters({ plan: id });
                    }}
                  >
                    <SelectTrigger variant="shadcn" size="sm" className="max-w-[240px] text-[12px]" aria-label="Plano">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={ALL_PLANS}>Todos os planos</SelectItem>
                      {plans.map((p) => (
                        <SelectItem key={p.id} value={String(p.id)}>
                          {p.name} · {BRL(p.price)}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </>
              )}
              <div className="relative ml-auto w-full min-w-[160px] max-w-[280px] sm:w-auto sm:flex-1">
                <Search size={14} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
                <Input
                  ref={searchRef}
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') applyFilters({ q: search });
                  }}
                  placeholder="Buscar (/) — cliente, CNPJ"
                  className="cw-input-icon-left cw-input-icon-right h-7"
                  aria-label="Buscar assinaturas"
                />
                <kbd className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 rounded bg-card px-1.5 py-0.5 text-[10px] font-mono text-muted-foreground ring-1 ring-border">
                  /
                </kbd>
              </div>
            </div>
          </div>

          <div className={`grid gap-3 ${estreita ? 'grid-cols-1' : 'grid-cols-[1fr_340px]'}`}>
            {/* COL 1 · LISTA */}
            <section data-contract="lista" aria-label="Assinaturas" className="overflow-hidden rounded-lg bg-card shadow-sm ring-1 ring-border">
              <Deferred data="subscriptions" fallback={<ListSkeleton />}>
                <div className="max-h-[calc(100vh-360px)] overflow-y-auto">
                  {filtered.length === 0 && (
                    <div className="p-8 text-center">
                      <div className="font-medium text-foreground">Nada por aqui.</div>
                      {/* Protótipo: carteira vazia e recorte vazio dizem coisas diferentes. */}
                      <div className="mt-1 text-sm text-muted-foreground">
                        {vazioTotal ? 'Nenhuma assinatura cadastrada ainda.' : 'Nenhuma assinatura com este filtro + busca.'}
                      </div>
                      {vazioTotal ? (
                        <Button type="button" size="sm" className="mt-3" onClick={() => setShowCreate(true)}>
                          <Plus size={14} aria-hidden="true" /> Nova assinatura
                        </Button>
                      ) : (
                        <Button type="button" size="sm" variant="outline" className="mt-3" onClick={limparFiltros}>
                          Limpar filtros
                        </Button>
                      )}
                    </div>
                  )}
                  {filtered.map((s) => {
                    const isActive = active?.id === s.id;
                    // Estreita: "aberta" = a folha do detalhe está mostrando esta linha.
                    const aberta = isActive && (!estreita || detalheAberto);
                    const proxima = s.status !== 'cancelada' ? nextDateBR(s.next_at) : null;
                    // Forma do protótipo `SubRow`: a estrela e o "abrir" são dois <button> reais
                    // (Tab + Enter/Espaço), não um <div onClick> — gap A11y do scorecard 07-05.
                    return (
                      <div
                        key={s.id}
                        data-contract="linha-assinatura"
                        className={`flex items-center gap-3 border-b border-border px-3 py-2.5 transition ${
                          isActive
                            ? 'border-l-2 border-l-primary bg-primary/5'
                            : 'hover:bg-muted'
                        }`}
                      >
                        {/* Onda 19 v9,75 — favorito persistente (POST backend). */}
                        <button
                          type="button"
                          aria-pressed={s.is_pinned}
                          aria-label={`Favoritar ${s.client}`}
                          title={s.is_pinned ? 'Desfavoritar' : 'Favoritar (B)'}
                          onClick={() => {
                            router.post(`/recurring-billing/${s.id}/favorite`, {}, {
                              preserveScroll: true,
                              onSuccess: () => router.reload({ only: ['subscriptions'] }),
                            });
                          }}
                          className="shrink-0 rounded p-0.5 hover:bg-warning-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                          <Star
                            size={14}
                            aria-hidden="true"
                            className={s.is_pinned ? 'fill-warning text-warning' : 'text-muted-foreground hover:text-warning'}
                          />
                        </button>
                        <button
                          type="button"
                          onClick={() => abrirLinha(s.id)}
                          aria-label={`Abrir assinatura de ${s.client}`}
                          aria-expanded={aberta}
                          aria-haspopup={estreita ? 'dialog' : undefined}
                          className="flex min-w-0 flex-1 cursor-pointer items-center gap-3 rounded-md text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1"
                        >
                          <Avatar name={s.client} />
                          <div className="min-w-0 flex-1">
                            <div className="flex items-center gap-1.5 truncate text-sm font-semibold text-foreground">
                              <span className="truncate">{s.client}</span>
                            </div>
                            <div className="truncate text-xs text-muted-foreground">
                              {s.plan_name} · {s.plan_cycle} · desde {daysAgoLabel(s.since) || '—'}
                              {proxima ? ` · próx. ${proxima}` : ''}
                            </div>
                          </div>
                          <div className="flex flex-col items-end gap-1">
                            <StatusBadge status={s.status} retry={s.retry} retryMax={s.retry_max} emTeste={s.teste_ate !== null} />
                            {s.status !== 'cancelada' && s.status !== 'pausada' && (
                              <span className="inline-flex items-center gap-1 text-xs font-medium tabular-nums text-foreground">
                                <MethodIcon method={s.method} size={11} />
                                {BRL(s.proxima_fatura ?? s.cobra)}
                              </span>
                            )}
                          </div>
                        </button>
                      </div>
                    );
                  })}
                </div>
              </Deferred>
            </section>

            {/* COL 2 · DETAIL DRAWER — só em ≥1100px; abaixo disso é a folha logo depois. */}
            {!estreita && (
              <aside aria-label="Detalhe da assinatura" className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
                {!active && (
                  <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
                    Selecione uma assinatura
                  </div>
                )}
                {active && <DetailDrawer sub={active} onTrouble={setTrouble} onEdit={setEditSub} />}
              </aside>
            )}
          </div>
          </>
        )}
      </div>

      {/* UC-RBSUB-18 — abaixo de 1100px o detalhe abre por cima da lista, como o `Drawer` do protótipo
          (role=dialog, Esc fecha, o foco volta para a linha). Sheet do DS = Radix Dialog. */}
      {estreita && (
        <Sheet open={detalheAberto && !!active} onOpenChange={(o) => setDetalheAberto(o)}>
          <SheetContent side="right" className="w-full gap-0 overflow-y-auto p-4 sm:max-w-[560px]">
            <SheetHeader className="p-0 pb-2">
              <SheetTitle className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                Assinatura{active ? ` · ${active.id}` : ''}
              </SheetTitle>
              <SheetDescription className="sr-only">Detalhe da assinatura selecionada na lista</SheetDescription>
            </SheetHeader>
            <Button type="button" variant="ghost" size="sm" className="mb-2 self-start" onClick={() => setDetalheAberto(false)}>
              ← Voltar para a lista
            </Button>
            {active && <DetailDrawer sub={active} onTrouble={setTrouble} onEdit={setEditSub} />}
          </SheetContent>
        </Sheet>
      )}

      {/* Onda 12 v9,75 — Troubleshooters árvore decisão (auto-sugestão para retentando/falhou). */}
      {trouble && <TroubleshooterOverlay troubleId={trouble} onClose={() => setTrouble(null)} />}

      {/* Onda 13 v9,75 — Modo apresentação (⇧P) + Tour onboarding 1ª vez + CheatSheet (?) */}
      {showPresentation && kpis && (
        <PresentationMode
          kpis={kpis}
          subs={subsData}
          plans={plans || []}
          onClose={() => setShowPresentation(false)}
        />
      )}
      {showTour && <TourOnboarding onClose={() => setShowTour(false)} />}
      {showCheatsheet && <CheatSheet onClose={() => setShowCheatsheet(false)} />}

      {/* Onda 21 v9,75 — drawer Nova assinatura (POST recurring-billing.store) */}
      {showCreate && (
        <NewSubscriptionDrawer
          plans={plans || []}
          rascunho={props.rascunhoAssinatura ?? null}
          onClose={() => setShowCreate(false)}
          onCreated={() => {
            setShowCreate(false);
            router.reload({ only: ['subscriptions', 'kpis'] });
          }}
        />
      )}

      {/* Onda 24 v9,75 — drawer Editar cobrança (PUT recurring-billing.update) */}
      {editSub && (
        <EditSubscriptionDrawer
          sub={editSub}
          onClose={() => setEditSub(null)}
          onSaved={() => {
            setEditSub(null);
            router.reload({ only: ['subscriptions', 'kpis'] });
          }}
        />
      )}

      {/* Onda 14 v9,75 — CmdPalette ⌘K com Jana IA fallback graceful */}
      {showCmdPalette && (
        <CmdPalette
          subs={subsData}
          plans={plans || []}
          onClose={() => setShowCmdPalette(false)}
          onPick={(item) => {
            setShowCmdPalette(false);
            if (item.kind === 'sub') {
              setActiveId(Number(item.id));
            } else if (item.kind === 'plan') {
              router.visit('/recurring-billing/planos');
            }
          }}
        />
      )}
    </>
  );
}

// ────────────────────────────────────────────────────────────────
// DETAIL DRAWER (coluna 3)
// ────────────────────────────────────────────────────────────────

// Onda 9 v9,75 — handlers POST pra ações executáveis do drawer.
function postAction(url: string, payload: Record<string, unknown> = {}, confirmMsg?: string) {
  if (confirmMsg && !window.confirm(confirmMsg)) return;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  router.post(url, payload as any, {
    preserveScroll: true,
    onSuccess: () => router.reload({ only: ['subscriptions', 'kpis'] }),
  });
}

/** UC-RBCTR-57 — pausar dizendo até quando. */
const PAUSAR: Acao = {
  chave: 'pausar', titulo: 'Pausar a assinatura', confirmar: 'Pausar', texto: 'Enquanto estiver pausada, nenhuma fatura nova sai. Os meses parados não são cobrados depois.',
  campos: [{ nome: 'paused_until', rotulo: 'Volta em', tipo: 'data', dica: 'Vazio, fica pausada até alguém reativar.' }],
};

type TroubleId = 'boleto-recusado' | 'cartao-expirado' | 'cliente-sumiu' | 'suspensao';
function DetailDrawer({ sub, onTrouble, onEdit }: { sub: SubRow; onTrouble?: (t: TroubleId | null) => void; onEdit?: (sub: SubRow) => void }) {
  const fiscalLabels: Record<FiscalType, { label: string; long: string }> = {
    nfe: { label: 'NFe', long: 'NFe · Nota Fiscal Eletrônica' },
    nfse: { label: 'NFS-e', long: 'NFS-e · Nota Fiscal de Serviços' },
    none: { label: 'Não emite', long: 'Sem emissão de nota fiscal' },
  };
  const fiscal = fiscalLabels[sub.fiscal?.type ?? 'none'];

  // Onda 12 v9,75 — sugere troubleshooter por método + status crítico
  const suggestedTrouble: TroubleId | null =
    sub.status === 'retentando' || sub.status === 'falhou'
      ? sub.method === 'card'
        ? 'cartao-expirado'
        : (sub.missed ?? 0) >= 3
          ? 'suspensao'
          : 'boleto-recusado'
      : null;

  // UC-RBSUB-24: o diálogo pergunta também o que fazer com a fatura que já saiu.
  const [cancelando, setCancelando] = useState<{ motivo: string; origem: HTMLElement | null } | null>(null);
  const [pausando, setPausando] = useState(false);
  // O histórico se atualiza junto quando algo muda no contrato.
  const [mudancas, setMudancas] = useState(0);
  const abrirCancelamento = (motivo: string) => setCancelando({ motivo, origem: document.activeElement as HTMLElement | null });

  return (
    <div className="space-y-4">
      {cancelando && (
        <CancelarAssinaturaDialog
          subId={sub.id}
          cliente={sub.client}
          motivoInicial={cancelando.motivo}
          origem={cancelando.origem}
          onClose={() => setCancelando(null)}
        />
      )}
      {pausando && (
        <AcaoDoContratoDialog acao={PAUSAR} url={`${sub.id}/pausar`} onClose={() => setPausando(false)} onFeito={() => router.reload({ only: ['subscriptions', 'kpis'] })} />
      )}
      {/* Header — Onda 13 v9,75 add botão PDF (print extrato) */}
      <div className="flex items-start gap-3 border-b border-border pb-3">
        <Avatar name={sub.client} size={40} />
        <div className="min-w-0 flex-1">
          <h3 className="truncate text-base font-semibold text-foreground">{sub.client}</h3>
          <div className="truncate text-xs text-muted-foreground">{sub.cnpj || '—'}</div>
        </div>
        <button
          type="button"
          title="Imprimir extrato (⇧E)"
          onClick={() => printSubDetail(sub.id)}
          className="inline-flex items-center gap-1 rounded border border-border px-2 py-1 text-[10px] text-foreground hover:bg-muted"
        >
          PDF
        </button>
        <StatusBadge status={sub.status} retry={sub.retry} retryMax={sub.retry_max} emTeste={sub.teste_ate !== null} />
      </div>

      {/* Card próxima cobrança */}
      {sub.status !== 'cancelada' && (
        <div data-contract="proxima-cobranca" className={`rounded-lg p-3 ${
          sub.status === 'falhou'
            ? 'bg-destructive-soft ring-1 ring-destructive/30'
            : sub.status === 'retentando'
              ? 'bg-warning-soft ring-1 ring-warning/30'
              : 'bg-primary/10 ring-1 ring-primary/30'
        }`}>
          <div className="text-[11px] font-semibold uppercase tracking-wider text-foreground">
            {sub.status === 'falhou' ? 'Ação manual' : 'Próxima cobrança'}
          </div>
          <div className="mt-1 flex items-end justify-between">
            <div>
              <div className="text-lg font-bold text-foreground">{sub.proxima_fatura === null ? 'Nenhuma fatura prevista' : sub.proxima_fatura === 0 ? 'Nada a cobrar' : nextLabel(sub.next_at)}</div>
              <div className="text-xs text-foreground">
                {sub.proxima_fatura !== null ? `${nextDateBR(sub.next_at)} · ciclo ${sub.plan_cycle}` : sub.status === 'pausada' ? 'A assinatura está pausada.' : 'O contrato acaba antes da próxima data.'}
              </div>
              {sub.proxima_fatura === 0 && !sub.fatura_junta && <div className="text-xs text-foreground">O desconto cobre a próxima fatura inteira.</div>}
              {sub.fatura_junta && (
                <div className="text-xs text-foreground">
                  {'total' in sub.fatura_junta
                    ? `Fatura única: ${sub.fatura_junta.contratos} contratos. Deste, ${BRL(sub.proxima_fatura ?? 0)}.`
                    : `Sai na fatura do contrato #${sub.fatura_junta.principal}.`}
                </div>
              )}
            </div>
            <div className="text-right">
              <div className="font-mono text-base font-semibold tabular-nums text-foreground">
                {sub.proxima_fatura === null ? '' : BRL(sub.fatura_junta && 'total' in sub.fatura_junta ? sub.fatura_junta.total : sub.proxima_fatura)}
              </div>
              <div className="mt-0.5 inline-flex items-center gap-1 text-[11px] text-foreground">
                <MethodIcon method={sub.method} size={10} />
                {sub.method === 'pix' ? 'Pix' : sub.method === 'boleto' ? 'Boleto' : 'Cartão'}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* KV grid */}
      <dl className="grid grid-cols-2 gap-x-3 gap-y-2 text-xs">
        <dt className="text-muted-foreground">Plano</dt>
        <dd className="font-medium text-foreground">{sub.plan_name}</dd>
        <dt className="text-muted-foreground">Ciclo</dt>
        <dd className="text-foreground">{sub.plan_cycle}</dd>
        <dt className="text-muted-foreground">Cliente desde</dt>
        <dd className="text-foreground">{daysAgoLabel(sub.since) || '—'}</dd>
        {sub.ltv !== null && (
          <>
            <dt className="text-muted-foreground">Cobranças pagas</dt>
            <dd className="font-mono tabular-nums text-foreground">{sub.paid}</dd>
            <dt className="text-muted-foreground">Falhas</dt>
            <dd className={`font-mono tabular-nums ${(sub.missed ?? 0) > 0 ? 'text-destructive font-semibold' : 'text-foreground'}`}>
              {sub.missed}
            </dd>
            <dt className="text-muted-foreground">Já pagou, no total</dt>
            <dd className="font-mono tabular-nums text-foreground">{BRL(sub.ltv)}</dd>
          </>
        )}
        <dt className="text-muted-foreground">Contato</dt>
        <dd className="truncate text-foreground">
          {sub.contact.name}{sub.contact.phone && sub.contact.phone !== '—' && <> · <span className="font-mono">{sub.contact.phone}</span></>}
        </dd>
        {sub.os && (
          <>
            <dt className="text-muted-foreground">OS recente</dt>
            <dd className="font-mono text-foreground">{sub.os}</dd>
          </>
        )}
        {sub.churn_reason && (
          <>
            <dt className="text-muted-foreground">Motivo cancelamento</dt>
            <dd className="text-foreground">{sub.churn_reason}</dd>
          </>
        )}
      </dl>

      {/* Nota pinada */}
      {sub.note && (
        <div className="rounded-lg bg-warning-soft p-3 ring-1 ring-warning/30">
          <div className="text-[10px] font-semibold uppercase tracking-wider text-warning-fg">Nota fixada</div>
          <p className="mt-1 text-xs text-foreground">{sub.note.body}</p>
        </div>
      )}

      {/* US-RB-072 — só aparece na empresa com alguma função do contrato ligada. */}
      <ContratoBloco subId={sub.id} onMudou={() => { setMudancas((n) => n + 1); router.reload({ only: ['subscriptions', 'kpis'] }); }} />

      {/* Bloco Fiscal */}
      <div className="rounded-lg border border-border p-3">
        <div className="flex items-center justify-between">
          <div>
            <span className={`inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold ${
              FISCAL_TYPE_BADGE[sub.fiscal?.type ?? ''] ?? FISCAL_TYPE_BADGE_NONE
            }`}>
              {fiscal.label}
            </span>
            <div className="mt-1 text-[10px] text-muted-foreground">
              {fiscal.long}
              {sub.fiscal?.origem === 'plano' && ' · herdada do plano'}
              {sub.fiscal?.origem === 'assinatura' && ' · definida na assinatura'}
              {sub.fiscal?.type === 'nfse' && sub.fiscal?.servico ? ` · serviço ${sub.fiscal.servico}` : ''}
            </div>
          </div>
          {sub.fiscal?.last_nf && (
            <button
              type="button"
              onClick={() => postAction(`/recurring-billing/${sub.id}/reenviar-nfe`, {}, `Reenviar ${sub.fiscal?.last_nf}?`)}
              className="inline-flex items-center gap-1 rounded border border-border px-2 py-1 text-[11px] text-foreground hover:bg-muted"
              title="Reenviar última NFe por e-mail/WhatsApp"
            >
              <RefreshCw size={10} />
              Reenviar
            </button>
          )}
        </div>
      </div>

      {/* US-RB-020 — Pix Automático (BCB): pedir autorização + QR. Só com o recurso ligado. */}
      {sub.status !== 'cancelada' && sub.pix_automatico && (
        <PixAutomaticoBloco key={sub.id} subId={sub.id} inicial={sub.pix_automatico} />
      )}

      {/* US-RB-011 — Cartão recorrente: bandeira e final do cartão salvo. Só no cartão e com o recurso ligado. */}
      {sub.status !== 'cancelada' && sub.method === 'card' && sub.cartao_recorrente && (
        <CartaoRecorrenteBloco cartao={sub.cartao_recorrente} />
      )}

      {/* UC-RBSUB-17 — faturas reais dos últimos 12 meses (era estimativa no front até 2026-12-19). */}
      {sub.historico !== null && <HistoricoPagamentos historico={sub.historico} />}

      {/* Onda 16/19 v9,75 — Timeline append-only + input nota persistente. */}
      <SubscriptionTimeline subId={sub.id} subStatus={sub.status} mudancas={mudancas} />

      {/* Onda 15 v9,75 — JanaPanel IA Sugerir/Resumir/Perguntar (fallback graceful sem IA real) */}
      {sub.status !== 'cancelada' && <JanaPanel sub={sub} />}

      {/* Ações executáveis — Onda 9 v9,75 wiring real. */}
      {sub.status !== 'cancelada' && (
        <div className="flex flex-wrap gap-2 pt-2">
          {onEdit && (
            <ActionBtn
              icon={Pencil}
              label="Editar"
              onClick={() => onEdit(sub)}
            />
          )}
          {(sub.status === 'em_dia' || sub.status === 'atrasada') && (
            <>
              <ActionBtn
                icon={Pause}
                label="Pausar"
                hint="P"
                onClick={() => setPausando(true)}
              />
              <ActionBtn
                icon={XCircle}
                label="Cancelar"
                onClick={() => abrirCancelamento(sub.status === 'atrasada' ? 'inadimplência' : 'outro')}
              />
            </>
          )}
          {(sub.status === 'retentando' || sub.status === 'falhou') && (
            <>
              <ActionBtn
                icon={Pause}
                label="Pausar"
                hint="P"
                onClick={() => setPausando(true)}
              />
              {suggestedTrouble && onTrouble && (
                <ActionBtn
                  icon={RefreshCw}
                  label="Diagnosticar"
                  primary
                  onClick={() => onTrouble(suggestedTrouble)}
                />
              )}
              <ActionBtn
                icon={XCircle}
                label="Cancelar"
                onClick={() => abrirCancelamento('inadimplência')}
              />
            </>
          )}
          {sub.status === 'pausada' && (
            <ActionBtn
              icon={XCircle}
              label="Cancelar"
              onClick={() => abrirCancelamento('outro')}
            />
          )}
          {sub.status === 'pausada' && (
            <ActionBtn
              icon={Play}
              label="Reativar"
              hint="R"
              primary
              onClick={() => postAction(
                `/recurring-billing/${sub.id}/reativar`,
                {},
                sub.next_at && sub.next_at < new Date().toLocaleDateString('en-CA')
                  ? `Reativar esta assinatura? O que venceu desde ${nextDateBR(sub.next_at)}, durante a pausa, não será cobrado.`
                  : 'Reativar esta assinatura?',
              )}
            />
          )}
        </div>
      )}
    </div>
  );
}

// Onda 16+19 v9,75 — Timeline append-only + input nota persistente.
interface TimelineEvent {
  id: number;
  kind: string;
  by_actor: string;
  body: string;
  occurred_at: string;
}
function SubscriptionTimeline({ subId, subStatus, mudancas }: { subId: number; subStatus: VisualStatus; mudancas: number }) {
  const [events, setEvents] = useState<TimelineEvent[]>([]);
  const [loading, setLoading] = useState(true);
  const [noteText, setNoteText] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    let cancel = false;
    setLoading(true);
    fetch(`/recurring-billing/${subId}/events`, { headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : { events: [] }))
      .then((d) => {
        if (!cancel) {
          setEvents(d.events || []);
          setLoading(false);
        }
      })
      .catch(() => !cancel && setLoading(false));
    return () => {
      cancel = true;
    };
  }, [subId, subStatus, mudancas]);

  function submitNote() {
    if (!noteText.trim() || submitting) return;
    setSubmitting(true);
    fetch(`/recurring-billing/${subId}/events`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
      },
      body: JSON.stringify({ body: noteText, kind: 'note' }),
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        setSubmitting(false);
        if (d?.event || d?.ok) {
          setNoteText('');
          // Reload events
          fetch(`/recurring-billing/${subId}/events`, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((dd) => setEvents(dd.events || []));
        }
      })
      .catch(() => setSubmitting(false));
  }

  const kindStyle: Record<string, { dot: string; label: string }> = {
    note: { dot: 'bg-warning', label: 'nota' },
    'event-create': { dot: 'bg-primary', label: 'criou' },
    'event-status': { dot: 'bg-muted-foreground', label: 'status' },
    'event-plan': { dot: 'bg-info', label: 'plano' },
    'event-charge': { dot: 'bg-success', label: 'cobrança' },
    'event-retry': { dot: 'bg-warning', label: 'nova tentativa' },
    'event-nf': { dot: 'bg-info', label: 'nota fiscal' },
  };

  return (
    <div className="rounded-lg border border-border p-3">
      <div className="mb-2 flex items-center justify-between">
        <div className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
          Notas & Eventos {events.length > 0 ? `· ${events.length}` : ''}
        </div>
      </div>

      {subStatus !== 'cancelada' && (
        <div className="mb-3 flex items-center gap-2">
          <Input
            type="text"
            value={noteText}
            onChange={(e) => setNoteText(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submitNote();
              }
            }}
            placeholder="Anotar internamente…"
            className="flex-1"
            aria-label="Anotar internamente"
            maxLength={5000}
          />
          <button
            type="button"
            onClick={submitNote}
            disabled={submitting || !noteText.trim()}
            className="rounded-lg bg-primary px-3 py-1 text-xs font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
          >
            Anotar
          </button>
        </div>
      )}

      {loading && (
        <div className="space-y-1.5">
          {Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-8 animate-pulse rounded bg-muted" />
          ))}
        </div>
      )}

      {!loading && events.length === 0 && (
        <div className="py-3 text-center text-[11px] text-muted-foreground">
          Nenhum evento registrado.
        </div>
      )}

      {!loading && events.length > 0 && (
        <ul className="space-y-2 max-h-64 overflow-y-auto">
          {events.map((ev) => {
            const ks = kindStyle[ev.kind] || { dot: 'bg-border', label: ev.kind };
            const when = new Date(ev.occurred_at).toLocaleString('pt-BR', {
              day: '2-digit',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
            });
            return (
              <li key={ev.id} className="flex gap-2 text-xs">
                <span aria-hidden="true" className={`mt-1 h-2 w-2 shrink-0 rounded-full ${ks.dot}`} />
                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-1.5 text-[10px] text-muted-foreground">
                    <span className="font-semibold uppercase">{ks.label}</span>
                    <span>·</span>
                    <span>{ev.by_actor}</span>
                    <span>·</span>
                    <span>{when}</span>
                  </div>
                  <div className="text-foreground">{ev.body}</div>
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

function ActionBtn({ icon: Icon, label, hint, primary = false, onClick }: {
  icon: LucideIcon;
  label: string;
  hint?: string;
  primary?: boolean;
  onClick?: () => void;
}) {
  const cls = primary
    ? 'bg-primary text-primary-foreground hover:opacity-90'
    : 'bg-card text-foreground ring-1 ring-border hover:bg-muted';
  return (
    <button
      type="button"
      onClick={onClick}
      className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${cls}`}
    >
      <Icon size={12} />
      {label}
      {hint && (
        <kbd className={`rounded px-1 text-[10px] font-mono ${
          primary ? 'bg-primary-foreground/20' : 'bg-muted text-muted-foreground ring-1 ring-border'
        }`}>{hint}</kbd>
      )}
    </button>
  );
}

// ────────────────────────────────────────────────────────────────
// SKELETONS (Inertia::defer fallback)
// ────────────────────────────────────────────────────────────────

function KpiSkeleton() {
  return (
    <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {Array.from({ length: 4 }).map((_, i) => (
        <div key={i} className="h-24 animate-pulse rounded-lg bg-muted" />
      ))}
    </div>
  );
}

function ListSkeleton() {
  return (
    <div className="divide-y divide-border">
      {Array.from({ length: 6 }).map((_, i) => (
        <div key={i} className="flex items-center gap-3 px-3 py-2.5">
          <div className="h-7 w-7 animate-pulse rounded-full bg-muted" />
          <div className="flex-1 space-y-1">
            <div className="h-3 w-32 animate-pulse rounded bg-muted" />
            <div className="h-2 w-48 animate-pulse rounded bg-muted" />
          </div>
          <div className="h-4 w-16 animate-pulse rounded-full bg-muted" />
        </div>
      ))}
    </div>
  );
}


// ────────────────────────────────────────────────────────────────
// NEW SUBSCRIPTION DRAWER (Onda 21 v9,75)
// Drawer lateral (Sheet DS) — cria Subscription via POST recurring-billing.store.
// Cliente via busca debounced (recurring-billing.contacts.search, Tier 0).
// 100% componentes DS (Sheet/Input/Select/Textarea/Label/FieldError) — ui:lint R1
// + eslint ds/no-native-select + ds/no-adhoc-status-text + a11y label limpos.
// ────────────────────────────────────────────────────────────────

interface ContactHit {
  id: number;
  // null quando achado por CPF/CNPJ ou e-mail por quem não vê os clientes (seguimento U2 r2).
  name: string | null;
  mobile: string | null;
  email: string | null;
  tax_number: string | null;
}

const CYCLE_DB_TO_PT: Record<string, string> = {
  monthly: 'mensal',
  quarterly: 'trimestral',
  semiannual: 'semestral',
  yearly: 'anual',
};

// shadcn Select proíbe SelectItem value="" — sentinel pro "sem plano".
const NO_PLAN = '__none__';

function NewSubscriptionDrawer({
  plans,
  rascunho,
  onClose,
  onCreated,
}: {
  plans: PlanRow[];
  rascunho: RascunhoAssinatura | null;
  onClose: () => void;
  onCreated: () => void;
}) {
  const defaultNext = useMemo(() => {
    const d = new Date();
    d.setMonth(d.getMonth() + 1);
    return hojeLocal(d);
  }, []);
  const todayStr = useMemo(() => hojeLocal(), []);
  // UC-RBSUB-14: com rascunho da Jana, o estado inicial vem dele; sem rascunho, os padrões de sempre.
  const [inicial] = useState(() => formDoRascunho(rascunho, { semPlano: NO_PLAN, dataProxima: defaultNext, hoje: todayStr }));

  // ── Cliente (busca debounced)
  const [contactId, setContactId] = useState<number | null>(inicial.contactId);
  const [contactLabel, setContactLabel] = useState(inicial.contactLabel);
  const [query, setQuery] = useState(inicial.contactLabel);
  const [hits, setHits] = useState<ContactHit[]>([]);
  const [searching, setSearching] = useState(false);
  const [openDropdown, setOpenDropdown] = useState(false);
  // 429 do limite por minuto (LimiteDeBusca): mostra a mensagem do servidor, não "nenhum cliente".
  const [avisoBusca, setAvisoBusca] = useState<string | null>(null);

  // ── Campos do form
  const [planId, setPlanId] = useState<string>(inicial.planId);
  const [valor, setValor] = useState(inicial.valor);
  const [ciclo, setCiclo] = useState(inicial.ciclo);
  const [dataProxima, setDataProxima] = useState(inicial.dataProxima);
  const [gateway, setGateway] = useState(inicial.gateway);
  const [forma, setForma] = useState(inicial.forma);
  const [descricao, setDescricao] = useState(inicial.descricao);
  const [nota, setNota] = useState(inicial.nota);

  const [submitting, setSubmitting] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  // UC-RBSUB-26: uma chave por formulário aberto. Repetir o envio (clique duplo, conexão lenta) não cria outro contrato.
  const [envioChave] = useState(() => crypto.randomUUID());

  // Debounce da busca de cliente.
  useEffect(() => {
    if (contactId && query === contactLabel) return; // já selecionado, não re-busca
    if (query.trim().length < 2) {
      setHits([]);
      return;
    }
    let cancel = false;
    setSearching(true);
    const t = setTimeout(() => {
      fetch(`/recurring-billing/contacts/search?q=${encodeURIComponent(query.trim())}`, {
        headers: { Accept: 'application/json' },
      })
        .then(async (r) => {
          if (r.status === 429) {
            const corpo = await r.json().catch(() => ({}));
            if (!cancel) setAvisoBusca(typeof corpo?.message === 'string' && corpo.message !== '' ? corpo.message : 'Espere um minuto para buscar por número de novo.');
            return { contacts: [] };
          }
          if (!cancel) setAvisoBusca(null);
          return r.ok ? r.json() : { contacts: [] };
        })
        .then((d) => {
          if (!cancel) {
            setHits(d.contacts || []);
            setOpenDropdown(true);
            setSearching(false);
          }
        })
        .catch(() => !cancel && setSearching(false));
    }, 300);
    return () => {
      cancel = true;
      clearTimeout(t);
    };
  }, [query, contactId, contactLabel]);

  function pickContact(c: ContactHit) {
    setContactId(c.id);
    setContactLabel(c.name ?? 'Cliente encontrado');
    setQuery(c.name ?? 'Cliente encontrado');
    setOpenDropdown(false);
  }

  function pickPlan(id: string) {
    setPlanId(id);
    const p = plans.find((pl) => String(pl.id) === id);
    if (p) {
      setValor(String(p.price));
      setCiclo(CYCLE_DB_TO_PT[p.cycle] ?? ciclo);
    }
  }

  function submit() {
    if (submitting) return;
    setErrors({});
    setSubmitting(true);
    const payload = {
      contact_id: contactId,
      plan_id: planId === NO_PLAN ? null : Number(planId),
      valor: valor === '' ? null : Number(valor),
      ciclo,
      data_proxima_cobranca: dataProxima,
      gateway,
      forma_pagamento: forma,
      descricao: descricao || null,
      nota: notaParaPayload(nota),
      // Fecha o rascunho da Jana ao salvar (o store só fecha o rascunho aberto desta pessoa).
      rascunho_id: rascunho?.id ?? null,
      envio_chave: envioChave,
    };
    router.post(
      '/recurring-billing',
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      payload as any,
      {
        preserveScroll: true,
        onSuccess: () => {
          setSubmitting(false);
          onCreated();
        },
        onError: (errs) => {
          setSubmitting(false);
          setErrors(errs as Record<string, string>);
        },
      },
    );
  }

  const canSubmit = contactId !== null && valor !== '' && Number(valor) > 0 && !!dataProxima && notaValida(nota);
  const diasGratis = plans.find((pl) => String(pl.id) === planId)?.dias_gratis ?? 0;
  const planoFiscal = plans.find((pl) => String(pl.id) === planId)?.fiscal_type ?? null;

  return (
    <Sheet
      open
      onOpenChange={(o) => {
        if (!o) onClose();
      }}
    >
      <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[760px]">
        <SheetHeader className="border-b px-6 py-4">
          <SheetTitle>Nova assinatura</SheetTitle>
          <SheetDescription>
            {rascunho ? 'A Jana preencheu a partir da conversa. Confira e salve.' : 'Cadastrar cobrança recorrente para um cliente'}
          </SheetDescription>
        </SheetHeader>

        <div className="flex-1 overflow-y-auto px-6 py-5">
          <div className="grid grid-cols-1 gap-5">
            {/* Cliente */}
            <div className="relative">
              <Label htmlFor="rb-cliente" className="cw-label">
                Cliente <RequiredMark />
              </Label>
              <div className="relative">
                <Search
                  size={14}
                  className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  variant="cowork"
                  id="rb-cliente"
                  className="pl-8"
                  value={query}
                  onChange={(e) => {
                    setQuery(e.target.value);
                    setContactId(null);
                  }}
                  onFocus={() => hits.length > 0 && setOpenDropdown(true)}
                  placeholder="Buscar por nome, telefone, e-mail ou CNPJ…"
                  autoComplete="off"
                  autoFocus
                />
              </div>
              {contactId && (
                <FieldSuccess className="mt-1">Cliente selecionado: {contactLabel}</FieldSuccess>
              )}
              {openDropdown && contactId === null && (searching || hits.length > 0 || query.trim().length >= 2) && (
                <div className="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border bg-popover shadow-lg">
                  {searching && <div className="px-3 py-2 text-xs text-muted-foreground">Buscando…</div>}
                  {!searching &&
                    hits.map((c) => (
                      <button
                        key={c.id}
                        type="button"
                        onClick={() => pickContact(c)}
                        className="flex w-full flex-col items-start border-b px-3 py-2 text-left last:border-0 hover:bg-muted"
                      >
                        <span className="text-sm font-medium text-foreground">{c.name ?? 'Cliente encontrado'}</span>
                        <span className="text-[11px] text-muted-foreground">
                          {[c.mobile, c.tax_number, c.email].filter(Boolean).join(' · ') || 'sem contato'}
                        </span>
                      </button>
                    ))}
                  {!searching && hits.length === 0 && query.trim().length >= 2 && (
                    <div className="px-3 py-2 text-xs text-muted-foreground">{avisoBusca ?? 'Nenhum cliente encontrado. Cadastre em Clientes e volte aqui.'}</div>
                  )}
                </div>
              )}
              <FieldError>{errors.contact_id}</FieldError>
            </div>

            {/* Plano (opcional) */}
            <div>
              <Label htmlFor="rb-plano" className="cw-label">
                Plano <span className="font-normal text-muted-foreground">(opcional — preenche valor e ciclo)</span>
              </Label>
              <Select value={planId} onValueChange={pickPlan}>
                <SelectTrigger id="rb-plano" variant="cowork" className="w-full">
                  <SelectValue placeholder="Sem plano (avulso)" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NO_PLAN}>Sem plano (avulso)</SelectItem>
                  {plans.map((p) => (
                    <SelectItem key={p.id} value={String(p.id)}>
                      {p.name} · {p.cycle_label} · {BRL(p.price)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            {/* Valor + Ciclo */}
            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label htmlFor="rb-valor" className="cw-label">
                  Valor <RequiredMark />
                </Label>
                <Input
                  variant="cowork"
                  id="rb-valor"
                  type="number"
                  step="0.01"
                  min="0.01"
                  value={valor}
                  onChange={(e) => setValor(e.target.value)}
                  placeholder="0,00"
                />
                <FieldError>{errors.valor}</FieldError>
              </div>
              <div>
                <Label htmlFor="rb-ciclo" className="cw-label">
                  Ciclo <RequiredMark />
                </Label>
                <Select value={ciclo} onValueChange={setCiclo}>
                  <SelectTrigger id="rb-ciclo" variant="cowork" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="mensal">Mensal</SelectItem>
                    <SelectItem value="trimestral">Trimestral</SelectItem>
                    <SelectItem value="semestral">Semestral</SelectItem>
                    <SelectItem value="anual">Anual</SelectItem>
                  </SelectContent>
                </Select>
                <FieldError>{errors.ciclo}</FieldError>
              </div>
            </div>

            {/* Próxima cobrança */}
            <div>
              <Label htmlFor="rb-data" className="cw-label">
                Próxima cobrança <RequiredMark />
              </Label>
              <Input
                variant="cowork"
                id="rb-data"
                type="date"
                value={dataProxima}
                min={todayStr}
                onChange={(e) => setDataProxima(e.target.value)}
              />
              {diasGratis > 0 && (
                <p className="mt-1 text-xs text-muted-foreground">Este plano tem {diasGratis} dias grátis. A assinatura começa em teste, e a primeira cobrança só sai depois dele.</p>
              )}
              <FieldError>{errors.data_proxima_cobranca}</FieldError>
            </div>

            {/* Gateway + Forma de pagamento */}
            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label htmlFor="rb-gateway" className="cw-label">
                  Gateway <RequiredMark />
                </Label>
                <Select value={gateway} onValueChange={setGateway}>
                  <SelectTrigger id="rb-gateway" variant="cowork" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="inter">Banco Inter</SelectItem>
                    <SelectItem value="asaas">Asaas</SelectItem>
                  </SelectContent>
                </Select>
                <FieldError>{errors.gateway}</FieldError>
              </div>
              <div>
                <Label htmlFor="rb-forma" className="cw-label">
                  Forma de pagamento <RequiredMark />
                </Label>
                <Select value={forma} onValueChange={setForma}>
                  <SelectTrigger id="rb-forma" variant="cowork" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="boleto">Boleto</SelectItem>
                    <SelectItem value="pix">Pix</SelectItem>
                    <SelectItem value="cartao">Cartão</SelectItem>
                  </SelectContent>
                </Select>
                <FieldError>{errors.forma_pagamento}</FieldError>
              </div>
            </div>

            {/* Descrição */}
            <div>
              <Label htmlFor="rb-descricao" className="cw-label">
                Descrição <span className="font-normal text-muted-foreground">(opcional)</span>
              </Label>
              <Textarea
                id="rb-descricao"
                value={descricao}
                onChange={(e) => setDescricao(e.target.value)}
                rows={2}
                maxLength={255}
                placeholder="Ex.: Mensalidade manutenção mensal…"
              />
              <FieldError>{errors.descricao}</FieldError>
            </div>

            {/* Nota fiscal da assinatura (metadata.nota) — UC-RBSUB-13 */}
            <NotaFiscalBloco
              value={nota}
              onChange={setNota}
              planoFiscal={planoFiscal}
              dataReferencia={dataProxima}
              cliente={contactId ? contactLabel : null}
              errors={errors}
              idPrefix="rb"
            />
          </div>
        </div>

        <SheetFooter className="flex-row justify-end gap-2 border-t px-6 py-4">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="button" onClick={submit} disabled={!canSubmit || submitting}>
            <Plus size={14} />
            {submitting ? 'Criando…' : 'Criar assinatura'}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

// ────────────────────────────────────────────────────────────────
// EDIT SUBSCRIPTION DRAWER (Onda 24 v9,75)
// Drawer enxuto (Sheet DS) — edita valor/ciclo/forma via PUT recurring-billing.update.
// Espelha UpdateAssinaturaRequest (só esses 3 campos editáveis). Não toca cliente/
// plano/data (imutáveis pós-criação). Isolado do NewSubscriptionDrawer pra não
// arriscar o fluxo de criação que já está live.
// ────────────────────────────────────────────────────────────────

function EditSubscriptionDrawer({
  sub,
  onClose,
  onSaved,
}: {
  sub: SubRow;
  onClose: () => void;
  onSaved: () => void;
}) {
  const cicloInicial = ['mensal', 'trimestral', 'semestral', 'anual'].includes(sub.plan_cycle)
    ? sub.plan_cycle
    : 'mensal';
  const [valor, setValor] = useState(sub.next_value != null ? String(sub.next_value) : '');
  const [ciclo, setCiclo] = useState(cicloInicial);
  const [forma, setForma] = useState(sub.method === 'card' ? 'cartao' : (sub.method ?? 'boleto'));
  const [nota, setNota] = useState(() => notaDeGravada(sub.fiscal?.nota));
  const [licencas, setLicencas] = useState(sub.licencas != null ? String(sub.licencas) : '');
  // Tipo do plano para o rótulo "Herdar": quando a assinatura herda, o efetivo é o do plano.
  const planoFiscal = sub.fiscal?.plano_type ?? null;
  const [submitting, setSubmitting] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  function submit() {
    if (submitting) return;
    setErrors({});
    setSubmitting(true);
    const payload = {
      valor: valor === '' ? null : Number(valor),
      ciclo,
      forma_pagamento: forma,
      nota: notaParaPayload(nota),
      licencas_contratadas: licencas.trim() === '' ? null : Number(licencas),
    };
    router.put(
      `/recurring-billing/${sub.id}`,
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      payload as any,
      {
        preserveScroll: true,
        onSuccess: () => {
          setSubmitting(false);
          onSaved();
        },
        onError: (errs) => {
          setSubmitting(false);
          setErrors(errs as Record<string, string>);
        },
      },
    );
  }

  const licencasValidas = licencas.trim() === '' || (/^\d+$/.test(licencas.trim()) && Number(licencas) >= 1 && Number(licencas) <= 999);
  const canSubmit = valor !== '' && Number(valor) > 0 && notaValida(nota) && licencasValidas;

  return (
    <Sheet
      open
      onOpenChange={(o) => {
        if (!o) onClose();
      }}
    >
      <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-[560px]">
        <SheetHeader className="border-b px-6 py-4">
          <SheetTitle>Editar cobrança</SheetTitle>
          <SheetDescription>{sub.client} · atualizar valor, ciclo, forma de pagamento ou nota fiscal</SheetDescription>
        </SheetHeader>

        <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
            <div>
              <Label htmlFor="ed-valor" className="cw-label">
                Valor <RequiredMark />
              </Label>
              <Input
                variant="cowork"
                id="ed-valor"
                type="number"
                step="0.01"
                min="0.01"
                value={valor}
                onChange={(e) => setValor(e.target.value)}
                placeholder="0,00"
                autoFocus
              />
              <FieldError>{errors.valor}</FieldError>
            </div>

            <div>
              <Label htmlFor="ed-ciclo" className="cw-label">
                Ciclo <RequiredMark />
              </Label>
              <Select value={ciclo} onValueChange={setCiclo}>
                <SelectTrigger id="ed-ciclo" variant="cowork" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="mensal">Mensal</SelectItem>
                  <SelectItem value="trimestral">Trimestral</SelectItem>
                  <SelectItem value="semestral">Semestral</SelectItem>
                  <SelectItem value="anual">Anual</SelectItem>
                </SelectContent>
              </Select>
              <FieldError>{errors.ciclo}</FieldError>
            </div>

            <div>
              <Label htmlFor="ed-forma" className="cw-label">
                Forma de pagamento <RequiredMark />
              </Label>
              <Select value={forma} onValueChange={setForma}>
                <SelectTrigger id="ed-forma" variant="cowork" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="boleto">Boleto</SelectItem>
                  <SelectItem value="pix">Pix</SelectItem>
                  <SelectItem value="cartao">Cartão</SelectItem>
                </SelectContent>
              </Select>
              <FieldError>{errors.forma_pagamento}</FieldError>
            </div>

            {/* Licenças do Office Impresso contratadas — UC-RBSUB-19 (decisão [W] 2026-12-21) */}
            <div>
              <Label htmlFor="ed-licencas" className="cw-label">
                Licenças contratadas
              </Label>
              <Input
                variant="cowork"
                id="ed-licencas"
                type="number"
                step="1"
                min="1"
                max="999"
                inputMode="numeric"
                value={licencas}
                onChange={(e) => setLicencas(e.target.value)}
                placeholder="Não informado"
                aria-describedby="ed-licencas-dica"
              />
              <p id="ed-licencas-dica" className="mt-1 text-xs text-muted-foreground">
                Quantas máquinas do Office Impresso o cliente pode usar. Vazio = não informado.
              </p>
              <FieldError>{errors.licencas_contratadas ?? (licencasValidas ? undefined : 'Use um número inteiro de 1 a 999.')}</FieldError>
            </div>

            {/* Nota fiscal da assinatura (metadata.nota) — UC-RBSUB-13 */}
            <NotaFiscalBloco
              value={nota}
              onChange={setNota}
              planoFiscal={planoFiscal}
              dataReferencia={sub.next_at ?? null}
              cliente={sub.client}
              errors={errors}
              idPrefix="ed"
            />
        </div>

        <SheetFooter className="flex-row justify-end gap-2 border-t px-6 py-4">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="button" onClick={submit} disabled={!canSubmit || submitting}>
            <Pencil size={14} />
            {submitting ? 'Salvando…' : 'Salvar alterações'}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

RecurringBillingIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
