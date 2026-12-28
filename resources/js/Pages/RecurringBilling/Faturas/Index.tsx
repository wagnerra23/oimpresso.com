// Faturas — cobrança recorrente · Onda 7 v9,75.
// Visual canon: família Cowork da Page principal RecurringBilling/Index.tsx.
// Charter: ./Index.charter.md
// Refs: ADR 0104 MWART · 0107 visual gate · 0114 Cowork loop · 0093 multi-tenant Tier 0

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import AcaoDoContratoDialog from '../_components/AcaoDoContratoDialog';
import {
  AlertCircle,
  Ban,
  Banknote,
  CalendarClock,
  CheckCircle2,
  Clock,
  Copy,
  FileText,
  Printer,
  Search,
  Wallet,
  type LucideIcon,
} from 'lucide-react';
import {
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from 'react';
// Onda 22 v9,75 — refinos Cowork na Page Faturas
import CheatSheet from '../_components/CheatSheet';
import TourOnboarding, { TOUR_DONE_KEY } from '../_components/TourOnboarding';
import { installPrintStyles } from '../_components/printExtractStyles';

// ────────────────────────────────────────────────────────────────
// TIPOS — espelham InvoiceController@index payload
// ────────────────────────────────────────────────────────────────

type InvoiceStatus = 'open' | 'paid' | 'overdue' | 'canceled' | 'refunded';
type Gateway = 'inter' | 'c6' | 'asaas';
type StatusFilter = 'all' | InvoiceStatus;
type GatewayFilter = 'all' | Gateway;
type PeriodoFilter = 'all' | 'mes_atual' | 'proximo_mes' | 'atrasados';

interface Filters {
  status: string;
  gateway: string;
  periodo: string;
  busca: string;
}

interface Kpis {
  total_pago_mes: number;
  total_pendente: number;
  total_atrasado: number;
  count_overdue: number;
  total_faturas: number;
}

interface InvoiceRow {
  id: number;
  numero_documento: string | null;
  cliente_nome: string;
  cliente_cnpj: string | null;
  subscription_id: number | null;
  plano_nome: string | null;
  valor: number;
  vencimento: string | null;
  dias_delta_venc: number | null; // positivo = futuro · negativo = atrasado · 0 = hoje
  is_overdue: boolean;
  pago_em: string | null;
  status: InvoiceStatus;
  gateway: Gateway | null;
  gateway_ref: string | null;
  is_cancelavel: boolean;
  // US-RECURRINGBILLING-003 — boleto pagável da fatura (null = ainda não tem)
  boleto: { pdf_url: string | null; linha_digitavel: string | null } | null;
  pode_gerar_boleto: boolean;
}

interface InvoicesPaginated {
  data: InvoiceRow[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

interface PageProps {
  filters: Filters;
  kpis?: Kpis;
  invoices?: InvoicesPaginated;
  podeAdiar?: boolean;
  encerrar?: Array<'perda' | 'devolucao'>;
}

// ────────────────────────────────────────────────────────────────
// HELPERS
// ────────────────────────────────────────────────────────────────

const BRL = (n: number) =>
  n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function dateBR(iso: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: '2-digit' });
}

function dueLabel(deltaDias: number | null): string {
  if (deltaDias === null) return '—';
  if (deltaDias === 0) return 'hoje';
  if (deltaDias === 1) return 'amanhã';
  if (deltaDias === -1) return 'ontem';
  if (deltaDias > 0) return `em ${deltaDias}d`;
  return `há ${Math.abs(deltaDias)}d`;
}

function numeroDe(inv: InvoiceRow): string {
  return inv.numero_documento || `#${inv.id}`;
}

// Os endpoints de fatura (cancelar, boleto) devolvem JSON, não resposta Inertia: chamados por
// `router.post`, o Inertia abre o JSON cru num modal. Por isso vão por fetch.
async function postJson(url: string, corpo?: Record<string, string>) {
  const r = await fetch(url, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: corpo ? JSON.stringify(corpo) : undefined,
  });
  const j = await r.json().catch(() => ({}));
  return { r, j };
}

// Pílula de status com borda de 1px (protótipo `cr-pill`, vista rb-faturas). Cor pelo sentido
// da fatura: pendente é normal (a vencer) e fica no tom da marca; só atrasada pede atenção.
const STATUS_STYLES: Record<InvoiceStatus, { label: string; classes: string }> = {
  open: {
    label: 'Pendente',
    classes: 'border-primary/25 bg-primary/10 text-primary',
  },
  paid: {
    label: 'Paga',
    classes: 'border-success/30 bg-success-soft text-success-fg',
  },
  overdue: {
    label: 'Atrasada',
    classes: 'border-destructive/30 bg-destructive-soft text-destructive-fg',
  },
  canceled: {
    label: 'Cancelada',
    classes: 'border-border bg-muted text-muted-foreground line-through',
  },
  refunded: {
    label: 'Reembolsada',
    classes: 'border-border bg-muted text-muted-foreground',
  },
};

const GATEWAY_LABEL: Record<Gateway, string> = {
  inter: 'Banco Inter',
  c6: 'C6 Bank',
  asaas: 'Asaas',
};

// Só os status que `rb_invoices.status` tem. O protótipo mostra também Parciais, Estornadas e
// Chargeback: o modelo não tem esses estados, então o filtro não os oferece.
const STATUS_PILLS: Array<{ key: StatusFilter; label: string }> = [
  { key: 'all', label: 'Todas' },
  { key: 'paid', label: 'Pagas' },
  { key: 'open', label: 'Pendentes' },
  { key: 'overdue', label: 'Atrasadas' },
  { key: 'refunded', label: 'Reembolsadas' },
  { key: 'canceled', label: 'Canceladas' },
];

const GATEWAY_OPTIONS: Array<{ key: GatewayFilter; label: string }> = [
  { key: 'all', label: 'Todos gateways' },
  { key: 'inter', label: 'Banco Inter' },
  { key: 'c6', label: 'C6 Bank' },
  { key: 'asaas', label: 'Asaas' },
];

const PERIODO_OPTIONS: Array<{ key: PeriodoFilter; label: string }> = [
  { key: 'all', label: 'Qualquer período' },
  { key: 'mes_atual', label: 'Mês atual' },
  { key: 'proximo_mes', label: 'Próximo mês' },
  { key: 'atrasados', label: 'Apenas atrasadas' },
];

// O `?` mostra só o que esta tela faz (o padrão do CheatSheet é o da lista de assinaturas).
const ATALHOS_FATURAS: Array<[string, string]> = [
  ['/', 'focar busca'],
  ['↵', 'aplicar a busca'],
  ['?', 'ver atalhos'],
  ['Esc', 'fechar'],
];

// ────────────────────────────────────────────────────────────────
// SUB-COMPONENTES
// ────────────────────────────────────────────────────────────────

function StatusBadge({ status }: { status: InvoiceStatus }) {
  const s = STATUS_STYLES[status];
  return (
    <span className={`inline-flex items-center whitespace-nowrap rounded-full border px-2 py-0.5 text-[11px] font-medium ${s.classes}`}>
      {s.label}
    </span>
  );
}

// Gateway como etiqueta de texto (protótipo `cr-fiscal-badge none`): neutra, sem cor por banco.
function GatewayBadge({ gateway }: { gateway: Gateway | null }) {
  if (!gateway) return <span className="text-muted-foreground">—</span>;
  return (
    <span className="inline-flex rounded-[5px] bg-muted px-[7px] py-0.5 text-[10px] font-semibold text-muted-foreground">
      {GATEWAY_LABEL[gateway]}
    </span>
  );
}

function KpiCard({
  label,
  value,
  delta,
  icon: Icon,
  tone = 'neutral',
  hero = false,
}: {
  label: string;
  value: ReactNode;
  delta?: string;
  icon?: LucideIcon;
  tone?: 'bad' | 'neutral';
  hero?: boolean;
}) {
  // Hero no tom do protótipo (`.cr-stat-hero { background: var(--text) }`), sem gráfico: o sparkline
  // que morava aqui era uma série inventada a partir do total do mês, não dado.
  // No tema escuro o hero NÃO inverte para claro (catraca tema-escuro: nenhuma superfície clara
  // no escuro); fica no tom `muted`, como o cartão MRR da carteira.
  if (hero) {
    return (
      <div className="rounded-lg bg-foreground p-4 text-background shadow-sm ring-1 ring-border dark:bg-muted dark:text-foreground">
        <div className="flex items-center justify-between text-[11px] font-medium uppercase tracking-wider text-background/70 dark:text-muted-foreground">
          <span>{label}</span>
          {Icon && <Icon size={14} aria-hidden="true" className="text-background/70 dark:text-muted-foreground" />}
        </div>
        <div className="mt-2 text-2xl font-bold tabular-nums">{value}</div>
        {delta && <div className="mt-1 text-xs font-medium text-background/70 dark:text-muted-foreground">{delta}</div>}
      </div>
    );
  }
  // Protótipo `Kpi tone="neg"`: o VALOR fica vermelho; a dica segue neutra.
  return (
    <div className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
      <div className="flex items-center justify-between text-[11px] font-medium uppercase tracking-wider text-muted-foreground">
        <span>{label}</span>
        {Icon && <Icon size={14} aria-hidden="true" className="text-muted-foreground" />}
      </div>
      <div className={`mt-2 text-2xl font-bold tabular-nums ${tone === 'bad' ? 'text-destructive-fg' : 'text-foreground'}`}>
        {value}
      </div>
      {delta && <div className="mt-1 text-xs font-medium text-muted-foreground">{delta}</div>}
    </div>
  );
}

function KpiSkeleton() {
  return (
    <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {Array.from({ length: 4 }).map((_, i) => (
        <div key={i} className="h-24 animate-pulse rounded-lg bg-muted" />
      ))}
    </div>
  );
}

function TableSkeleton() {
  return (
    <div className="divide-y divide-border">
      {Array.from({ length: 8 }).map((_, i) => (
        <div key={i} className="flex items-center gap-3 px-4 py-3">
          <div className="h-4 w-24 animate-pulse rounded bg-muted" />
          <div className="flex-1 space-y-1">
            <div className="h-3 w-48 animate-pulse rounded bg-muted" />
            <div className="h-2 w-32 animate-pulse rounded bg-muted" />
          </div>
          <div className="h-4 w-20 animate-pulse rounded bg-muted" />
          <div className="h-4 w-16 animate-pulse rounded-full bg-muted" />
        </div>
      ))}
    </div>
  );
}

// ────────────────────────────────────────────────────────────────
// CANCEL DIALOG (confirm)
// ────────────────────────────────────────────────────────────────

// AlertDialog do DS (charter §UX Anti-patterns: "AlertDialog confirm minimal com motivo opcional"):
// role=alertdialog, foco preso, Esc fecha e o foco volta ao botão da linha. Texto do protótipo
// (`Faturas()` > Confirm "Cancelar fatura").
function CancelDialog({
  invoice,
  onClose,
  onConfirm,
  busy,
  erro,
  origem,
}: {
  invoice: InvoiceRow;
  onClose: () => void;
  onConfirm: (motivo: string) => void;
  busy: boolean;
  erro: string | null;
  origem: HTMLElement | null;
}) {
  const [motivo, setMotivo] = useState('');

  return (
    <AlertDialog open onOpenChange={(aberto) => !aberto && !busy && onClose()}>
      {/* Sem AlertDialogTrigger o Radix devolve o foco a um trigger nulo (vai para o <body>):
          aqui ele volta ao botão "Cancelar" da linha que abriu o diálogo. */}
      <AlertDialogContent
        data-contract="confirm-cancelar"
        className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
        onCloseAutoFocus={(e) => {
          e.preventDefault();
          origem?.focus();
        }}
      >
        <AlertDialogHeader>
          <AlertDialogTitle>Cancelar fatura</AlertDialogTitle>
          <AlertDialogDescription>
            {numeroDe(invoice)} · {invoice.cliente_nome} · {BRL(invoice.valor)}. O boleto/Pix é cancelado no
            gateway e a fatura fica registrada como cancelada.
          </AlertDialogDescription>
        </AlertDialogHeader>

        <label className="block text-xs font-medium text-foreground">
          Motivo (opcional)
          <input
            type="text"
            value={motivo}
            onChange={(e) => setMotivo(e.target.value)}
            placeholder="Ex: duplicidade, solicitação do cliente"
            className="mt-1 w-full rounded-lg border border-border bg-card px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            disabled={busy}
          />
        </label>

        {erro && (
          <p role="alert" className="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs text-destructive-fg">
            {erro}
          </p>
        )}

        <AlertDialogFooter>
          <AlertDialogCancel disabled={busy}>Voltar</AlertDialogCancel>
          <Button variant="destructive" disabled={busy} onClick={() => onConfirm(motivo)}>
            <Ban size={14} aria-hidden="true" />
            {busy ? 'Cancelando…' : 'Confirmar cancelamento'}
          </Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}

// ────────────────────────────────────────────────────────────────
// PAGE
// ────────────────────────────────────────────────────────────────

export default function FaturasIndex(props: PageProps) {
  const { filters, kpis, invoices } = props;

  const [statusFilter, setStatusFilter] = useState<string>(filters.status || 'all');
  const [gatewayFilter, setGatewayFilter] = useState<string>(filters.gateway || 'all');
  const [periodoFilter, setPeriodoFilter] = useState<string>(filters.periodo || 'all');
  const [search, setSearch] = useState<string>(filters.busca || '');
  const [buscaAplicada, setBuscaAplicada] = useState<string>(filters.busca || '');
  const [cancelTarget, setCancelTarget] = useState<InvoiceRow | null>(null);
  // UC-RBFAT-35: só aparece com a função `adiar_fatura` ligada na empresa.
  const [adiar, setAdiar] = useState<InvoiceRow | null>(null);
  const [encerrar, setEncerrar] = useState<{ inv: InvoiceRow; como: 'perda' | 'devolver' } | null>(null);
  const [cancelBusy, setCancelBusy] = useState(false);
  const [cancelErro, setCancelErro] = useState<string | null>(null);
  const cancelOrigem = useRef<HTMLElement | null>(null);
  // Onda 22 v9,75 — overlays Cowork
  const [showCheatsheet, setShowCheatsheet] = useState(false);
  const [showTour, setShowTour] = useState(false);
  const searchRef = useRef<HTMLInputElement>(null);

  // Print styles + Tour 1ª vez
  useEffect(() => {
    try {
      installPrintStyles();
      if (localStorage.getItem(TOUR_DONE_KEY) !== '1') setShowTour(true);
    } catch {
      // private mode etc
    }
  }, []);

  // Atalhos teclado — Onda 18+22 v9,75
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement;
      // Diálogo aberto (cancelar) cuida do próprio teclado: Esc fecha ele, não a página.
      if (t.closest?.('[role="alertdialog"]')) return;
      const inField = t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable;
      if (inField && e.key !== 'Escape') return;
      if (e.key === '/') {
        e.preventDefault();
        searchRef.current?.focus();
      } else if (e.key === 'Escape') {
        (t as HTMLInputElement).blur?.();
        setShowCheatsheet(false);
      } else if (e.key === '?') {
        e.preventDefault();
        setShowCheatsheet(true);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  function applyFilters(next: Partial<{ status: string; gateway: string; periodo: string; q: string }>) {
    setBuscaAplicada(next.q ?? search);
    router.reload({
      data: {
        status: next.status ?? statusFilter,
        gateway: next.gateway ?? gatewayFilter,
        periodo: next.periodo ?? periodoFilter,
        q: next.q ?? search,
      },
      only: ['invoices', 'kpis'],
    });
  }

  function abrirCancelamento(inv: InvoiceRow, botao: HTMLElement) {
    cancelOrigem.current = botao;
    setCancelErro(null);
    setCancelTarget(inv);
  }

  // Motivo em branco não vai no corpo: o servidor grava o padrão ('ACERTOS') na auditoria, como antes.
  // Recusa do servidor (ex.: 422 "use estorno") fica no diálogo, que segue aberto para o operador ler.
  async function handleCancel(motivo: string) {
    if (!cancelTarget) return;
    setCancelBusy(true);
    setCancelErro(null);
    try {
      const m = motivo.trim();
      const { r, j } = await postJson(route('rb-invoices.cancel', cancelTarget.id), m ? { motivo: m } : undefined);
      if (!r.ok || !j.ok) {
        setCancelErro(
          r.status === 403
            ? 'Você não tem permissão para cancelar faturas.'
            : (j?.error ?? `Não foi possível cancelar a fatura (erro ${r.status}).`),
        );
        return;
      }
      toast.success(`Fatura ${numeroDe(cancelTarget)} cancelada.`);
      setCancelTarget(null);
      router.reload({ only: ['invoices', 'kpis'] });
    } catch {
      setCancelErro('Sem conexão. Tente de novo.');
    } finally {
      setCancelBusy(false);
    }
  }

  // US-RECURRINGBILLING-003 — gera o boleto (ou recebe o que a fatura já tem) e recarrega a lista.
  const [boletoBusy, setBoletoBusy] = useState<number | null>(null);
  async function gerarBoleto(inv: InvoiceRow) {
    setBoletoBusy(inv.id);
    try {
      const { r, j } = await postJson(route('rb-invoices.boleto', inv.id));
      if (!r.ok || !j.ok) {
        toast.error(j?.mensagem ?? `Não foi possível gerar o boleto (erro ${r.status}).`);
      } else {
        toast.success(j.mensagem ?? 'Boleto gerado.');
        router.reload({ only: ['invoices'] });
      }
    } catch {
      toast.error('Sem conexão. Tente de novo.');
    } finally {
      setBoletoBusy(null);
    }
  }

  async function copiarLinha(linha: string) {
    try {
      await navigator.clipboard.writeText(linha);
      toast.success('Linha digitável copiada.');
    } catch {
      toast.error('Não foi possível copiar. Selecione e copie à mão: ' + linha);
    }
  }

  const rows = invoices?.data || [];
  const semFiltro = statusFilter === 'all' && gatewayFilter === 'all' && periodoFilter === 'all' && !buscaAplicada.trim();

  return (
    <>
      <Head title="Faturas · cobrança recorrente" />

      <div className="min-h-screen bg-muted p-4 md:p-6">
        {/* ── HEADER ── */}
        <header className="mb-4" data-contract="cabecalho">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div>
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                Faturas · cobrança recorrente
              </h1>
              <div className="mt-1 font-mono text-[11px] uppercase tracking-wider text-muted-foreground">
                {kpis ? (
                  <>
                    {kpis.total_faturas} FATURAS · ATRASADAS {kpis.count_overdue}
                  </>
                ) : (
                  'carregando…'
                )}
              </div>
            </div>
          </div>
        </header>

        {/* ── 4 KPI CARDS ── */}
        <Deferred data="kpis" fallback={<KpiSkeleton />}>
          {kpis && (
            <div data-contract="kpis" className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <KpiCard
                label="Pago este mês"
                value={BRL(kpis.total_pago_mes)}
                delta="faturas liquidadas no mês corrente"
                icon={CheckCircle2}
                hero
              />
              <KpiCard
                label="Pendente"
                value={BRL(kpis.total_pendente)}
                delta="abertas com vencimento futuro"
                icon={Clock}
                tone="neutral"
              />
              <KpiCard
                label="Atrasado"
                value={BRL(kpis.total_atrasado)}
                delta={`${kpis.count_overdue} ${kpis.count_overdue === 1 ? 'fatura' : 'faturas'} vencidas`}
                icon={AlertCircle}
                tone={kpis.count_overdue > 0 ? 'bad' : 'neutral'}
              />
              <KpiCard
                label="Total de faturas"
                value={kpis.total_faturas.toLocaleString('pt-BR')}
                delta="histórico completo"
                icon={Wallet}
                tone="neutral"
              />
            </div>
          )}
        </Deferred>

        {/* ── FILTER BAR ── */}
        <div data-contract="filtros" className="mb-4 rounded-lg bg-card p-3 shadow-sm ring-1 ring-border">
          <div className="flex flex-wrap items-center gap-2">
            {/* Status — chips com borda (protótipo `CHIP`), na mesma linha do gateway e do período */}
            <div className="flex flex-wrap gap-1">
              {STATUS_PILLS.map((p) => {
                const on = statusFilter === p.key;
                return (
                  <button
                    key={p.key}
                    type="button"
                    aria-pressed={on}
                    onClick={() => {
                      setStatusFilter(p.key);
                      applyFilters({ status: p.key });
                    }}
                    className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-[5px] text-xs font-medium transition ${
                      on
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border bg-card text-muted-foreground hover:text-foreground'
                    }`}
                  >
                    {p.label}
                  </button>
                );
              })}
            </div>

            {/* Gateway e período com largura fixa (protótipo: 150px e 160px). A largura mora no contêiner:
                o trigger cowork traz `.cw-input { width: 100% }` fora de @layer, que vence `w-[150px]` —
                foi por isso que, até 2026-11-23, cada select ocupava a linha inteira (medido: 2213px a 2560). */}
            {/* Gateway dropdown */}
            <div className="w-[150px] shrink-0">
            <Select
              value={gatewayFilter}
              onValueChange={(v) => {
                setGatewayFilter(v as GatewayFilter);
                applyFilters({ gateway: v });
              }}
            >
              <SelectTrigger className="h-8 text-xs font-medium" aria-label="Gateway">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {GATEWAY_OPTIONS.map((g) => (
                  <SelectItem key={g.key} value={g.key}>{g.label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
            </div>

            {/* Periodo dropdown */}
            <div className="w-[160px] shrink-0">
            <Select
              value={periodoFilter}
              onValueChange={(v) => {
                setPeriodoFilter(v as PeriodoFilter);
                applyFilters({ periodo: v });
              }}
            >
              <SelectTrigger className="h-8 text-xs font-medium" aria-label="Período">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {PERIODO_OPTIONS.map((p) => (
                  <SelectItem key={p.key} value={p.key}>{p.label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
            </div>

          </div>
        </div>

        {/* ── TABELA ── */}
        <div data-contract="lista" className="overflow-hidden rounded-lg bg-card shadow-sm ring-1 ring-border">
          {/* Cabeçalho da lista: busca e contagem (protótipo `cr-list-head`) */}
          <div className="flex items-center gap-2.5 border-b border-border px-3 py-[9px]">
            <div className="flex flex-1 items-center gap-2 rounded-[7px] bg-muted px-2.5 py-[7px]">
              <Search size={14} className="text-muted-foreground" />
              <input
                ref={searchRef}
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') applyFilters({ q: search });
                }}
                placeholder="Buscar (/) — cliente, CNPJ, número da fatura"
                aria-label="Buscar faturas"
                className="flex-1 bg-transparent text-[13px] outline-none placeholder:text-muted-foreground"
              />
              <kbd className="rounded border border-border bg-card px-[5px] py-px font-mono text-[10px] text-muted-foreground">
                /
              </kbd>
            </div>
            {invoices?.meta && (
              <span className="text-xs tabular-nums text-muted-foreground">
                {rows.length} / {invoices.meta.total}
              </span>
            )}
          </div>
          <Deferred data="invoices" fallback={<TableSkeleton />}>
            {rows.length === 0 ? (
              // Dois vazios, como o protótipo: sem fatura nenhuma × filtro que não casa.
              <div role="status" className="flex flex-col items-center justify-center p-12 text-center">
                <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                  <Banknote size={22} aria-hidden="true" />
                </div>
                <div className="font-medium text-foreground">
                  {semFiltro ? 'Nenhuma fatura gerada ainda.' : 'Nenhuma fatura encontrada.'}
                </div>
                <div className="mt-1 text-sm text-muted-foreground">
                  {semFiltro
                    ? 'As faturas aparecem aqui quando as assinaturas chegam ao vencimento.'
                    : 'Ajuste os filtros ou a busca.'}
                </div>
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <caption className="sr-only">Faturas da cobrança recorrente</caption>
                  <thead className="border-b border-border bg-muted text-[11px] uppercase tracking-wider text-muted-foreground">
                    <tr>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Número</th>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Cliente</th>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Plano</th>
                      <th scope="col" className="px-4 py-2.5 text-right font-medium">Valor</th>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Vencimento</th>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Status</th>
                      <th scope="col" className="px-4 py-2.5 text-left font-medium">Gateway</th>
                      <th scope="col" className="px-4 py-2.5 text-right font-medium">Ações</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rows.map((inv) => (
                      <tr key={inv.id} className="hover:bg-muted">
                        <td className="px-4 py-3 font-mono text-xs text-foreground">
                          {inv.numero_documento || (
                            <span className="text-muted-foreground">#{inv.id}</span>
                          )}
                        </td>
                        <td className="max-w-[220px] px-4 py-3">
                          <div className="truncate font-medium text-foreground">{inv.cliente_nome}</div>
                          {inv.cliente_cnpj && (
                            <div className="truncate font-mono text-[11px] text-muted-foreground">
                              {inv.cliente_cnpj}
                            </div>
                          )}
                        </td>
                        <td className="max-w-[180px] truncate px-4 py-3 text-xs text-foreground">
                          {inv.plano_nome || <span className="italic text-muted-foreground">avulsa</span>}
                        </td>
                        <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums text-foreground">
                          {BRL(inv.valor)}
                        </td>
                        <td className="px-4 py-3 text-xs text-foreground">
                          <div>{dateBR(inv.vencimento)}</div>
                          <div
                            className={`mt-0.5 text-[11px] ${
                              inv.is_overdue ? 'font-medium text-destructive-fg' : 'text-muted-foreground'
                            }`}
                          >
                            {inv.status === 'open' || inv.status === 'overdue' ? dueLabel(inv.dias_delta_venc) : '—'}
                          </div>
                        </td>
                        <td className="px-4 py-3">
                          <StatusBadge status={inv.status} />
                        </td>
                        <td className="px-4 py-3">
                          <GatewayBadge gateway={inv.gateway} />
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex flex-wrap items-center justify-end gap-1.5">
                          {inv.boleto?.pdf_url && (
                            <a
                              href={inv.boleto.pdf_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted"
                              title="Abrir o PDF do boleto"
                              aria-label={`Imprimir boleto da fatura ${numeroDe(inv)} (abre em nova aba)`}
                            >
                              <Printer size={12} aria-hidden="true" />
                              Imprimir boleto
                            </a>
                          )}
                          {inv.boleto?.linha_digitavel && (
                            <button
                              type="button"
                              onClick={() => copiarLinha(inv.boleto!.linha_digitavel!)}
                              className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted"
                              title={inv.boleto.linha_digitavel}
                              aria-label={`Copiar linha digitável da fatura ${numeroDe(inv)}`}
                            >
                              <Copy size={12} aria-hidden="true" />
                              Copiar linha
                            </button>
                          )}
                          {inv.pode_gerar_boleto && (
                            <button
                              type="button"
                              onClick={() => gerarBoleto(inv)}
                              disabled={boletoBusy === inv.id}
                              className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted disabled:opacity-60"
                              title="Gerar o boleto desta fatura no banco"
                              aria-label={`Gerar boleto da fatura ${numeroDe(inv)}`}
                            >
                              <FileText size={12} aria-hidden="true" />
                              {boletoBusy === inv.id ? 'Gerando…' : 'Gerar boleto'}
                            </button>
                          )}
                          {props.podeAdiar && inv.is_cancelavel && (
                            <button
                              type="button"
                              onClick={() => setAdiar(inv)}
                              className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted"
                              aria-label={`Mudar o vencimento da fatura ${numeroDe(inv)}`}
                            >
                              <CalendarClock size={12} aria-hidden="true" />
                              Mudar data
                            </button>
                          )}
                          {inv.is_cancelavel && (
                            <button
                              type="button"
                              onClick={(e) => abrirCancelamento(inv, e.currentTarget)}
                              className="inline-flex items-center gap-1 rounded-lg border border-destructive/20 bg-card px-2.5 py-1 text-xs font-medium text-destructive-fg hover:bg-destructive-soft"
                              aria-label={`Cancelar fatura ${numeroDe(inv)}`}
                            >
                              <Ban size={12} aria-hidden="true" />
                              Cancelar
                            </button>
                          )}
                          {props.encerrar?.includes('perda') && inv.is_cancelavel && inv.is_overdue && (
                            <Button size="sm" variant="outline" className="h-7 px-2.5 text-xs" aria-label={`Dar como perda a fatura ${numeroDe(inv)}`} onClick={() => setEncerrar({ inv, como: 'perda' })}>Dar como perda</Button>
                          )}
                          {props.encerrar?.includes('devolucao') && inv.status === 'paid' && (
                            <Button size="sm" variant="outline" className="h-7 px-2.5 text-xs" aria-label={`Devolver o valor da fatura ${numeroDe(inv)}`} onClick={() => setEncerrar({ inv, como: 'devolver' })}>Devolver</Button>
                          )}
                          {!inv.is_cancelavel && !inv.boleto && !(props.encerrar?.includes('devolucao') && inv.status === 'paid') && (
                            <span className="text-[11px] italic text-muted-foreground">—</span>
                          )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Deferred>

          {/* Pagination footer */}
          {invoices?.meta && invoices.meta.last_page > 1 && (
            <nav aria-label="Paginação das faturas" className="flex items-center justify-between border-t border-border bg-muted/50 px-4 py-2.5 text-xs text-foreground">
              <span>
                Página <strong className="tabular-nums">{invoices.meta.current_page}</strong> de{' '}
                <strong className="tabular-nums">{invoices.meta.last_page}</strong> ·{' '}
                {invoices.meta.total} faturas
              </span>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  disabled={invoices.meta.current_page <= 1}
                  onClick={() =>
                    router.reload({
                      data: { page: invoices.meta.current_page - 1 },
                      only: ['invoices'],
                    })
                  }
                  className="rounded px-2 py-1 hover:bg-muted disabled:opacity-30"
                >
                  ← Anterior
                </button>
                <button
                  type="button"
                  disabled={invoices.meta.current_page >= invoices.meta.last_page}
                  onClick={() =>
                    router.reload({
                      data: { page: invoices.meta.current_page + 1 },
                      only: ['invoices'],
                    })
                  }
                  className="rounded px-2 py-1 hover:bg-muted disabled:opacity-30"
                >
                  Próxima →
                </button>
              </div>
            </nav>
          )}
        </div>

      </div>

      {/* Cancel dialog */}
      {cancelTarget && (
        <CancelDialog
          invoice={cancelTarget}
          onClose={() => !cancelBusy && setCancelTarget(null)}
          onConfirm={handleCancel}
          busy={cancelBusy}
          erro={cancelErro}
          origem={cancelOrigem.current}
        />
      )}

      {encerrar && (
        <AcaoDoContratoDialog
          acao={encerrar.como === 'perda' ? {
            chave: 'perda', titulo: 'Dar como perda', confirmar: 'Dar como perda', perigosa: true,
            texto: `${numeroDe(encerrar.inv)} · ${encerrar.inv.cliente_nome} · ${BRL(encerrar.inv.valor)}. A cobrança é cancelada no banco e a conta sai do que há a receber, sem contar como recebida.`,
            campos: [{ nome: 'motivo', rotulo: 'Motivo', tipo: 'texto', obrigatorio: true }],
          } : {
            chave: 'devolver', titulo: 'Devolver valor', confirmar: 'Devolver', umaVez: true,
            texto: `${numeroDe(encerrar.inv)} · ${encerrar.inv.cliente_nome} · ${BRL(encerrar.inv.valor)}. Nenhum dinheiro sai agora.`,
            campos: [
              { nome: 'valor_centavos', rotulo: 'Quanto devolver', tipo: 'dinheiro', obrigatorio: true },
              { nome: 'modo', rotulo: 'Como', tipo: 'escolha', obrigatorio: true, opcoes: [['credito', 'Crédito na próxima fatura'], ['dinheiro', 'Dinheiro, pelo contas a pagar']] },
              { nome: 'motivo', rotulo: 'Motivo', tipo: 'texto', obrigatorio: true },
            ],
          }}
          url={`contratos/faturas/${encerrar.inv.id}/${encerrar.como}`}
          onClose={() => setEncerrar(null)}
          onFeito={() => router.reload({ only: ['invoices', 'kpis'] })}
        />
      )}

      {adiar && (
        <AcaoDoContratoDialog
          acao={{
            chave: 'vencimento', titulo: 'Mudar o vencimento', confirmar: 'Mudar',
            texto: `${numeroDe(adiar)} · ${adiar.cliente_nome}. Muda só esta fatura e a conta a receber dela. O contrato segue no dia de sempre.`,
            campos: [{ nome: 'vencimento', rotulo: 'Novo vencimento', tipo: 'data', obrigatorio: true }],
          }}
          url={`contratos/faturas/${adiar.id}/vencimento`}
          onClose={() => setAdiar(null)}
          onFeito={() => router.reload({ only: ['invoices', 'kpis'] })}
        />
      )}

      {/* Onda 22 v9,75 — Tour onboarding 1ª vez + CheatSheet (?) */}
      {showTour && <TourOnboarding onClose={() => setShowTour(false)} />}
      {showCheatsheet && <CheatSheet atalhos={ATALHOS_FATURAS} onClose={() => setShowCheatsheet(false)} />}
    </>
  );
}

FaturasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
