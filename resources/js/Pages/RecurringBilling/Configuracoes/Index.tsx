// Configurações Cobrança Recorrente — Page Inertia v9,75 Onda 8 (read-only stub).
// Onda 23 v9,75 — refinos Cowork: Tour onboarding (13) + CheatSheet `?` (18) + atalhos teclado.
// Charter: ./Index.charter.md
// Visual canon: prototipo-ui/cowork/Wagner/legado/recurring/recurring-page.jsx (tab Configurações).
// Refs: ADR 0104 MWART · 0107 visual gate · 0093 multi-tenant Tier 0 · skill inertia-defer-default

import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head } from '@inertiajs/react';
import { Inline } from '@/Components/layout';
// Onda 23 v9,75 — sub-components Cowork refinos.
// TOUR_DONE_KEY compartilhada: user que fez tour no Index não vê aqui (e vice-versa).
// TourConfiguracoes é local: steps específicos da página (Gateways/Dunning/NFe/Webhooks).
import { TOUR_DONE_KEY } from '../_components/TourOnboarding';
import CheatSheet from '../_components/CheatSheet';
import {
  AlertTriangle,
  Banknote,
  Check,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Copy,
  ExternalLink,
  FileText,
  Info,
  Plus,
  Receipt,
  Settings,
  Webhook,
  X,
  XCircle,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

// ────────────────────────────────────────────────────────────────
// TIPOS — espelham ConfiguracoesController PHP
// ────────────────────────────────────────────────────────────────

type Severity = 'info' | 'warn' | 'bad';
type Banco = 'inter' | 'c6' | 'asaas';
type Ambiente = 'production' | 'sandbox';

interface ReguaItem {
  ordem: number;
  dias: number;
  rotulo: string;
  descricao: string;
  severidade: Severity;
}

interface Regua {
  descricao: string;
  retentativas: ReguaItem[];
  canais_aviso: Array<{ canal: string; disponivel: boolean }>;
  editavel_em: string;
}

interface NfeAuto {
  ativo: boolean;
  descricao: string;
  us_ref: string;
  editavel_em: string;
}

interface WebhookRow {
  gateway: string;
  gateway_label: string;
  rotulo: string;
  metodo: string;
  url: string;
  /** Nome do header que o controller do webhook lê (constante AUTH_HEADER). */
  auth_header: string;
  auth: string;
  docs_link: string;
}

interface GatewayRow {
  id: number;
  banco: Banco;
  banco_label: string;
  ambiente: Ambiente;
  ambiente_label: string;
  ativo: boolean;
  nome_display: string | null;
  conta_bancaria_id: number | null;
  criado_em: string | null;
}

interface PageProps {
  regua_dunning: Regua;
  nfe_auto: NfeAuto;
  webhooks: WebhookRow[];
  gateways?: GatewayRow[];
}

// ────────────────────────────────────────────────────────────────
// HELPERS
// ────────────────────────────────────────────────────────────────

const SEVERITY_TOKENS: Record<
  Severity,
  { bg: string; text: string; ring: string; icon: LucideIcon; iconColor: string }
> = {
  info: {
    bg: 'bg-info-soft',
    text: 'text-info-fg',
    ring: 'ring-info/20',
    icon: Info,
    iconColor: 'text-info',
  },
  warn: {
    bg: 'bg-warning-soft',
    text: 'text-warning-fg',
    ring: 'ring-warning/20',
    icon: AlertTriangle,
    iconColor: 'text-warning',
  },
  bad: {
    bg: 'bg-destructive-soft',
    text: 'text-destructive-fg',
    ring: 'ring-destructive/20',
    icon: XCircle,
    iconColor: 'text-destructive',
  },
};

const BANCO_BG: Record<Banco, string> = {
  inter: 'bg-orange-100 text-orange-800 ring-orange-200',
  c6: 'bg-stone-900 text-white ring-stone-700',
  asaas: 'bg-emerald-100 text-emerald-800 ring-emerald-200',
};

// ────────────────────────────────────────────────────────────────
// PAGE
// ────────────────────────────────────────────────────────────────

export default function ConfiguracoesIndex(props: PageProps) {
  const noMenu = useAbasNoShell(); // menu por ramo (ADR 0511): o lugar e a volta já estão nas abas
  const { regua_dunning, nfe_auto, webhooks } = props;
  // Onda 23 v9,75 — overlays modal state (Tour 1ª vez + CheatSheet `?`)
  const [showTour, setShowTour] = useState(false);
  const [showCheatsheet, setShowCheatsheet] = useState(false);

  // Onda 23 v9,75 — Tour onboarding 1ª vez (TOUR_DONE_KEY compartilhada com Index.tsx)
  useEffect(() => {
    try {
      if (localStorage.getItem(TOUR_DONE_KEY) !== '1') {
        setShowTour(true);
      }
    } catch {
      // silently ignore (private mode etc)
    }
  }, []);

  // Onda 23 v9,75 — atalhos teclado básicos (? abre CheatSheet · Esc fecha modais).
  // Ctrl/Cmd+C deixado nativo: botões "Copiar" por webhook já existem (WebhookCard) e
  // browser default permite copiar texto selecionado do <code> sem interceptação.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement;
      const inField = t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable;
      if (inField && e.key !== 'Escape') return;
      if (e.key === '?') {
        e.preventDefault();
        setShowCheatsheet(true);
      } else if (e.key === 'Escape') {
        setShowCheatsheet(false);
        setShowTour(false);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  return (
    <>
      <Head title="Configurações · Cobrança Recorrente" />

      <div className="min-h-screen bg-muted p-4 md:p-6">
        {/* ── HEADER ── */}
        <header className="mb-6" data-contract="cabecalho">
          <div className="flex items-start justify-between gap-3">
            <div className="flex items-center gap-3">
              {!noMenu && <span className="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                <Settings size={20} />
              </span>}
              <div>
                <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                  <TituloDoMenu title="Configurações · cobrança recorrente" />
                </h1>
                <div className="mt-0.5 text-sm text-muted-foreground">
                  Gateways de pagamento, régua de dunning, NFe automática e webhooks por gateway.
                </div>
              </div>
            </div>
            {/* Onda 23 v9,75 — hint atalho `?` (CheatSheet) */}
            <button
              type="button"
              onClick={() => setShowCheatsheet(true)}
              title="Ver atalhos de teclado"
              className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
            >
              atalhos
              <kbd className="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-foreground ring-1 ring-border">?</kbd>
            </button>
          </div>
        </header>

        {/* ── GRID 4 SEÇÕES (cards verticais, mobile-first 1col, ≥lg 2cols) ── */}
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {/* a. GATEWAYS */}
          <SectionCard data-contract="gateways"
            icon={Banknote}
            title="Gateways de boleto/pix"
            subtitle="Credenciais ativas e sandbox cadastradas neste business."
          >
            <Deferred data="gateways" fallback={<GatewaysSkeleton />}>
              <GatewaysContent gateways={props.gateways || []} />
            </Deferred>
          </SectionCard>

          {/* b. RÉGUA DUNNING */}
          <SectionCard data-contract="dunning"
            icon={Receipt}
            title="Régua de dunning (cobrança)"
            subtitle="Cronograma de retentativas quando uma fatura falha no pagamento."
          >
            <p className="mb-4 text-sm leading-relaxed text-foreground">
              {regua_dunning.descricao}
            </p>

            <Inline gap={2} wrap className="mb-4 text-xs" data-contract="dunning-canais">
              <span className="text-muted-foreground">Aviso ao cliente:</span>
              {regua_dunning.canais_aviso.map((c) => (
                <span
                  key={c.canal}
                  className="rounded-full bg-muted px-2 py-0.5 font-medium text-muted-foreground ring-1 ring-border"
                >
                  {c.canal} · {c.disponivel ? 'disponível' : 'não disponível'}
                </span>
              ))}
            </Inline>

            <div className="space-y-2">
              {regua_dunning.retentativas.map((r) => {
                const t = SEVERITY_TOKENS[r.severidade];
                const Icon = t.icon;
                return (
                  <div
                    key={r.ordem}
                    className={`flex items-start gap-3 rounded-lg p-3 ring-1 ${t.bg} ${t.ring}`}
                  >
                    <span className={`mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-card ring-1 ${t.ring}`}>
                      <Icon size={14} className={t.iconColor} />
                    </span>
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center justify-between gap-2">
                        <div className={`text-sm font-semibold ${t.text}`}>{r.rotulo}</div>
                        <span className={`shrink-0 rounded-full bg-card px-2 py-0.5 text-[11px] font-medium tabular-nums ring-1 ${t.text} ${t.ring}`}>
                          +{r.dias}d
                        </span>
                      </div>
                      <p className={`mt-0.5 text-xs leading-relaxed ${t.text}`}>{r.descricao}</p>
                    </div>
                  </div>
                );
              })}
            </div>

            <div className="mt-3 rounded-lg bg-muted px-3 py-2 text-[11px] italic text-muted-foreground ring-1 ring-border">
              {regua_dunning.editavel_em}
            </div>
          </SectionCard>

          {/* c. NFe AUTO */}
          <SectionCard data-contract="nfe"
            icon={FileText}
            title="NFe-de-boleto-pago automática"
            subtitle="Emissão fiscal disparada automaticamente ao receber pagamento."
          >
            <div className="mb-4 flex items-center justify-between rounded-lg bg-muted px-4 py-3 ring-1 ring-border">
              <div className="flex items-center gap-3">
                <span
                  className={`inline-flex h-6 w-11 items-center rounded-full p-0.5 transition-colors ${
                    nfe_auto.ativo ? 'bg-success' : 'bg-stone-300'
                  }`}
                >
                  <span
                    className={`inline-block h-5 w-5 transform rounded-full bg-card shadow-sm transition-transform ${
                      nfe_auto.ativo ? 'translate-x-5' : 'translate-x-0'
                    }`}
                  />
                </span>
                <div>
                  <div className="text-sm font-medium text-foreground">
                    {nfe_auto.ativo ? 'Ativada' : 'Desativada'}
                  </div>
                  <div className="text-[11px] text-muted-foreground">
                    Ref. <code className="rounded bg-card px-1.5 py-0.5 font-mono text-[10px] ring-1 ring-border">{nfe_auto.us_ref}</code>
                  </div>
                </div>
              </div>
              <span className="rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground ring-1 ring-border">
                Em breve
              </span>
            </div>

            <p className="text-sm leading-relaxed text-foreground">{nfe_auto.descricao}</p>

            <div className="mt-3 rounded-lg bg-muted px-3 py-2 text-[11px] italic text-muted-foreground ring-1 ring-border">
              {nfe_auto.editavel_em}
            </div>
          </SectionCard>

          {/* d. WEBHOOKS */}
          <SectionCard data-contract="webhooks"
            icon={Webhook}
            title="Webhooks"
            subtitle="URLs canônicas pra colar no painel admin do gateway."
          >
            <div className="space-y-3">
              {webhooks.map((w) => (
                <WebhookCard key={w.gateway} webhook={w} />
              ))}
            </div>
          </SectionCard>
        </div>
      </div>

      {/* Onda 23 v9,75 — Tour onboarding 1ª vez (4 steps Configurações) + CheatSheet (?) */}
      {showTour && <TourConfiguracoes onClose={() => setShowTour(false)} />}
      {showCheatsheet && <CheatSheet onClose={() => setShowCheatsheet(false)} />}
    </>
  );
}

// ────────────────────────────────────────────────────────────────
// TOUR INLINE — 4 steps específicos Configurações (Onda 23 v9,75)
// TOUR_DONE_KEY compartilhada com Index.tsx (user faz tour 1× pra
// toda área Cobrança Recorrente, não 1 vez por sub-rota).
// ────────────────────────────────────────────────────────────────

const TOUR_STEPS_CONFIG: Array<{ title: string; body: string }> = [
  {
    title: 'Gateways de pagamento',
    body: 'Configuram quais bancos recebem cobrança — Inter PJ, C6 Bank ou Asaas. Sandbox = teste, production = real.',
  },
  {
    title: 'Régua de dunning',
    body: 'Retentativas quando a fatura falha: 3, 7 e 15 dias. Aviso ao cliente por e-mail ou WhatsApp ainda não está disponível.',
  },
  {
    title: 'NFe automática (US-RB-044)',
    body: 'Emite NFe automaticamente ao receber InvoicePaid — Listener via NfeBrasil. Liga/desliga aqui em breve.',
  },
  {
    title: 'Webhooks por gateway',
    body: 'URLs canônicas pra colar no painel admin do banco/gateway. Botão "Copiar" duplica a URL para área de transferência.',
  },
];

function TourConfiguracoes({ onClose }: { onClose: () => void }) {
  const [step, setStep] = useState(0);

  function close(setDone: boolean) {
    if (setDone) {
      try {
        localStorage.setItem(TOUR_DONE_KEY, '1');
      } catch {
        /* ignore */
      }
    }
    onClose();
  }

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') close(false);
      else if (e.key === 'ArrowRight' && step < TOUR_STEPS_CONFIG.length - 1) setStep(step + 1);
      else if (e.key === 'ArrowLeft' && step > 0) setStep(step - 1);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step]);

  const cur = TOUR_STEPS_CONFIG[step] ?? TOUR_STEPS_CONFIG[0]!;
  const isLast = step === TOUR_STEPS_CONFIG.length - 1;

  return (
    <div
      role="dialog"
      aria-modal="true"
      className="fixed inset-0 z-50 flex items-center justify-center bg-stone-900/30 backdrop-blur-sm"
    >
      <div className="w-full max-w-md rounded-lg bg-card shadow-2xl ring-1 ring-border">
        <header className="flex items-center justify-between border-b border-border px-4 py-3">
          <div className="flex items-center gap-2 text-xs text-muted-foreground">
            <span className="rounded bg-primary/10 px-2 py-0.5 font-semibold text-primary">
              {step + 1}/{TOUR_STEPS_CONFIG.length}
            </span>
            <span>Tour · Configurações</span>
          </div>
          <button
            type="button"
            onClick={() => close(false)}
            aria-label="Fechar"
            className="rounded p-1 hover:bg-muted"
          >
            <X size={14} className="text-muted-foreground" />
          </button>
        </header>
        <div className="px-6 py-6">
          <h3 className="text-lg font-bold text-foreground">{cur.title}</h3>
          <p className="mt-2 text-sm text-foreground">{cur.body}</p>
        </div>
        <footer className="flex items-center justify-between gap-2 border-t border-border px-4 py-3">
          <button
            type="button"
            onClick={() => close(true)}
            className="text-xs text-muted-foreground hover:text-foreground"
          >
            Não mostrar mais
          </button>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setStep(Math.max(0, step - 1))}
              disabled={step === 0}
              className="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-1.5 text-xs text-foreground hover:bg-muted disabled:opacity-40"
            >
              <ChevronLeft size={12} /> Anterior
            </button>
            {!isLast && (
              <button
                type="button"
                onClick={() => setStep(step + 1)}
                className="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-white hover:bg-primary"
              >
                Próximo <ChevronRight size={12} />
              </button>
            )}
            {isLast && (
              <button
                type="button"
                onClick={() => close(true)}
                className="rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-white hover:bg-primary"
              >
                Começar
              </button>
            )}
          </div>
        </footer>
      </div>
    </div>
  );
}

// ────────────────────────────────────────────────────────────────
// SUB-COMPONENTES
// ────────────────────────────────────────────────────────────────

function SectionCard({
  icon: Icon,
  title,
  subtitle,
  children,
  'data-contract': dataContract,
}: {
  icon: LucideIcon;
  title: string;
  subtitle?: string;
  children: ReactNode;
  'data-contract'?: string;
}) {
  return (
    <section data-contract={dataContract} className="overflow-hidden rounded-lg bg-card shadow-sm ring-1 ring-border">
      <header className="flex items-start gap-3 border-b border-border px-5 py-4">
        <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
          <Icon size={16} />
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="text-base font-semibold text-foreground">{title}</h2>
          {subtitle && <p className="mt-0.5 text-xs text-muted-foreground">{subtitle}</p>}
        </div>
      </header>
      <div className="p-5">{children}</div>
    </section>
  );
}

function GatewaysContent({ gateways }: { gateways: GatewayRow[] }) {
  if (gateways.length === 0) {
    return (
      <div className="rounded-lg border-2 border-dashed border-border p-8 text-center">
        <Banknote size={28} className="mx-auto text-muted-foreground" />
        <div className="mt-2 text-sm font-medium text-foreground">
          Nenhum gateway cadastrado
        </div>
        <div className="mt-1 text-xs text-muted-foreground">
          Cadastre uma credencial Inter PJ, C6 ou Asaas para começar a cobrar.
        </div>
        <a
          href="/financeiro/contas-bancarias"
          className="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-sm font-medium text-white hover:bg-primary"
        >
          <Plus size={14} />
          Adicionar gateway
        </a>
      </div>
    );
  }

  return (
    <div>
      <ul className="space-y-2">
        {gateways.map((g) => (
          <li
            key={g.id}
            className="flex items-center gap-3 rounded-lg border border-border px-3 py-2.5"
          >
            <span
              className={`inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-xs font-bold ring-1 ${BANCO_BG[g.banco]}`}
              title={g.banco_label}
            >
              {g.banco === 'inter' ? 'I' : g.banco === 'c6' ? 'C6' : 'A'}
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex items-center gap-2">
                <div className="truncate text-sm font-semibold text-foreground">
                  {g.nome_display || g.banco_label}
                </div>
                {g.ambiente === 'sandbox' && (
                  <span className="rounded-full bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-amber-700 ring-1 ring-amber-200">
                    sandbox
                  </span>
                )}
              </div>
              <div className="mt-0.5 truncate text-[11px] text-muted-foreground">
                {g.banco_label} · {g.ambiente_label}
              </div>
            </div>
            {g.ativo ? (
              <span className="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-medium text-success-fg ring-1 ring-success/20">
                <CheckCircle2 size={11} />
                ativo
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground ring-1 ring-border">
                <XCircle size={11} />
                inativo
              </span>
            )}
          </li>
        ))}
      </ul>

      <a
        href="/financeiro/contas-bancarias"
        className="mt-4 inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-sm font-medium text-foreground hover:bg-muted"
        title="Cadastro fica em Contas Bancárias (Onda futura move pra cá)"
      >
        <Plus size={14} />
        Adicionar gateway
        <span className="ml-1 rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">em breve aqui</span>
      </a>
    </div>
  );
}

function WebhookCard({ webhook }: { webhook: WebhookRow }) {
  const [copied, setCopied] = useState(false);

  function handleCopy() {
    if (navigator?.clipboard?.writeText) {
      navigator.clipboard
        .writeText(webhook.url)
        .then(() => {
          setCopied(true);
          setTimeout(() => setCopied(false), 1500);
        })
        .catch(() => {
          // fallback silencioso — Wagner pode copiar manualmente
        });
    }
  }

  return (
    <div className="rounded-lg border border-border p-3">
      <div className="flex items-center justify-between gap-2">
        <div className="flex items-center gap-2">
          <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-foreground ring-1 ring-border">
            {webhook.metodo}
          </span>
          <span className="text-sm font-semibold text-foreground">{webhook.gateway_label}</span>
        </div>
        <a
          href={webhook.docs_link}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
        >
          docs
          <ExternalLink size={10} />
        </a>
      </div>

      <div className="mt-1 text-xs text-muted-foreground">{webhook.rotulo}</div>

      <div className="mt-2 flex items-center gap-2">
        <code className="flex-1 truncate rounded-lg bg-muted px-3 py-2 font-mono text-xs text-foreground ring-1 ring-border">
          {webhook.url}
        </code>
        <button
          type="button"
          onClick={handleCopy}
          className={`inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-medium transition ${
            copied
              ? 'bg-success text-white'
              : 'bg-card text-foreground ring-1 ring-border hover:bg-muted'
          }`}
          title="Copiar URL pra área de transferência"
        >
          {copied ? <Check size={12} /> : <Copy size={12} />}
          {copied ? 'Copiado!' : 'Copiar'}
        </button>
      </div>

      <div className="mt-2 rounded-lg bg-muted px-3 py-2 text-[11px] leading-relaxed text-muted-foreground ring-1 ring-border">
        <span className="font-semibold text-foreground">Autenticação:</span> {webhook.auth}
      </div>
    </div>
  );
}

// ────────────────────────────────────────────────────────────────
// SKELETONS (Inertia::defer fallback)
// ────────────────────────────────────────────────────────────────

function GatewaysSkeleton() {
  return (
    <ul className="space-y-2">
      {Array.from({ length: 3 }).map((_, i) => (
        <li key={i} className="flex items-center gap-3 rounded-lg border border-border px-3 py-2.5">
          <div className="h-8 w-8 animate-pulse rounded-lg bg-muted" />
          <div className="flex-1 space-y-1">
            <div className="h-3 w-32 animate-pulse rounded bg-muted" />
            <div className="h-2 w-48 animate-pulse rounded bg-muted" />
          </div>
          <div className="h-5 w-14 animate-pulse rounded-full bg-muted" />
        </li>
      ))}
    </ul>
  );
}

ConfiguracoesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
