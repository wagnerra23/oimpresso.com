// @memcofre
//   layout: AppShellV2 (Cockpit)
//   adrs: UI-0008, ADR 0039 (cockpit como layout-mae do ERP)
//   nota: layout-mae 3-colunas (Sidebar 260 + Main 1fr + LinkedApps 320). Usa
//         shell.menu via Inertia shared props. Shell ÚNICO do ERP em React —
//         AppShell legado removido em 2026-05-04 (ver git log).

import { Head, router, usePage } from '@inertiajs/react';
import { ReactNode, useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  Bell,
  BookOpen,
  Brain,
  Building2,
  CalendarRange,
  CheckSquare,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ClipboardList,
  Compass,
  Flag,
  FolderKanban,
  Gavel,
  GitBranch,
  Inbox,
  KanbanSquare,
  LayoutDashboard,
  List,
  ListChecks,
  type LucideIcon,
  Menu,
  MessageSquare,
  Search,
  Settings,
  ShieldCheck,
  Smartphone,
  Target,
  TrendingDown,
  TrendingUp,
  Undo2,
  Users,
  Workflow,
  Wrench,
  X,
  Zap,
} from 'lucide-react';

// Mapa estático dos ícones usados em topnav.php — evita `import * as Lucide`
// que quebraria tree-shake e adicionaria ~330 KB ao bundle.
// Pra adicionar ícone novo: importar acima + adicionar entry aqui.
const TOPNAV_ICON_MAP: Record<string, LucideIcon> = {
  Activity,
  AlertTriangle,
  Bell,
  BookOpen,
  Brain,
  Building2,
  CalendarRange,
  CheckSquare,
  ClipboardList,
  Compass,
  Flag,
  FolderKanban,
  Gavel,
  GitBranch,
  Inbox,
  KanbanSquare,
  LayoutDashboard,
  List,
  ListChecks,
  MessageSquare,
  Search,
  Settings,
  ShieldCheck,
  Smartphone,
  Target,
  TrendingDown,
  TrendingUp,
  Users,
  Workflow,
  Wrench,
  Zap,
};

import { useAutoModuleNav } from '@/Hooks/usePageProps';
import { aoClicarNoShell, telaAbriuNoShell } from '@/Lib/navegar-no-shell';
import { avisarQueAtualizou } from '@/Lib/tela-ao-lado';
import CommandPalette from '@/Components/CommandPalette';
import BuscaPessoas, { BotaoBuscaPessoas } from '@/Components/shared/BuscaPessoas';
import PwaInstallBanner from '@/Components/shared/PwaInstallBanner';
import ConsentBanner from '@/Components/shared/ConsentBanner';
import { AvisoNoAlto, type Aviso } from '@/Components/shared/NovidadesDoSistema';
import ReclamarOuSugerir from '@/Components/shared/ReclamarOuSugerir';
import Sino from '@/Components/shared/Sino';
import { useTempoRealDoLayout, type ConfigDoTempoReal } from '@/Lib/tempo-real';
import RelatarChamado from '@/Components/shared/RelatarChamado';
import PainelDoAssistente from '@/Components/shared/PainelDoAssistente';

import '../../css/foundations.css';
import '../../css/cockpit.css';

import {
  CompanyPicker,
  SidebarFooter,
  SidebarMenu,
  SidebarReopenHandle,
} from '@/Components/cockpit/Sidebar';
import {
  AbasDoShell, SEM_ABAS_NO_SHELL, enderecosDoMenu, ondeEstou, useMenuAnterior, usarMenuAnterior, tituloDaTela, type AbasNoShell, type MenuNovo,
} from '@/Components/cockpit/menu-por-ramo/menu';
import { vigiarAlinhamento } from '@/Components/cockpit/menu-por-ramo/alinhar';
import { lembrarTela } from '@/Components/cockpit/menu-por-ramo/recentes';
import MenuLateral, { TrocarDeMenu } from '@/Components/cockpit/menu-por-ramo/MenuLateral';
import BarraDoLugar from '@/Components/cockpit/menu-por-ramo/BarraDoLugar';
import BarraDoCelular from '@/Components/cockpit/menu-por-ramo/BarraDoCelular';
import BuscaDeTelas from '@/Components/cockpit/menu-por-ramo/BuscaDeTelas';
import { useSidebarShortcut } from '@/Components/cockpit/useSidebarShortcut';
import { LinkedAppsPanel } from '@/Components/cockpit/LinkedApps';
import { AvisoDoPlano } from '@/Components/cockpit/AvisoDoPlano';
import { AvisoDoSistema } from '@/Components/cockpit/AvisoDoSistema';
import { NfeCertBadge } from '@/Components/cockpit/NfeCertBadge';
import {
  AUTO_RAIL_MQ,
  CockpitShellProps,
  ConversaFoco,
  LS,
  ShellMenuItem,
  SidebarMode,
  Vibe,
  abrirSuperadmin,
  isUserMenuItem,
} from '@/Components/cockpit/shared';

interface AppShellV2Props {
  /** Título da aba do navegador */
  title?: string;
  /** Conteúdo do main column (chat / dashboard / lista CRUD / etc) */
  children: ReactNode;
  /**
   * Shell props (business + user). OPCIONAL — se omitido, lê de
   * `shell.cockpit` via Inertia shared props (HandleInertiaRequests::share).
   * Páginas que já têm os dados (ex.: Copiloto/Cockpit que recebe via Props
   * próprios) podem passar pra evitar dupla query.
   */
  business?: { nome: string; opcoes: Array<{ id: number; nome: string; iniciais: string; ativa: boolean }> };
  user?: { nome: string; nomeCurto: string; email: string; cargo: string; iniciais: string };
  /** Conversas pra Sidebar Chat. Opcional — default vazio (Chat tab fica só com atalhos). */
  conversas?: { fixadas: ConversaResumo[]; rotinas: Rotina[]; recentes: ConversaResumo[] };
  /** Conversa em foco (opcional) — alimenta LinkedAppsPanel + breadcrumb */
  conversaFoco?: ConversaFoco;
  /** Id da conversa ativa pra highlight na sidebar */
  activeConvId?: string;
  /** Handler quando usuário clica em conversa na sidebar */
  onSelectConv?: (id: string) => void;
  /** Override do breadcrumb — array de strings ou React nodes. Default: business / Chat / conversaFoco.titulo */
  breadcrumb?: ReactNode[];
  /** Alternativa ao `breadcrumb` em formato `{ label, href? }[]` (compat). Convertido internamente. */
  breadcrumbItems?: Array<{ label: string; href?: string }>;
  /**
   * Esconde a barra superior (breadcrumb + topnav do módulo) inteira.
   * Default invertido pra TRUE em 2026-05-17 (Wagner): topbar global removida
   * em todo o ERP, navegação fica por sidebar + PageHeader. Páginas que ainda
   * querem topnav-de-módulo passam `hideTopbar={false}` explicitamente.
   * Caso original (Caixa Unificada V4) usava esta prop quando default era false.
   */
  hideTopbar?: boolean;
}

// ── BreadcrumbModuleDropdown ──────────────────────────────────────────
// Segundo item do breadcrumb vira dropdown listando outras telas do módulo.
// Alimentado pelo hook useAutoModuleNav() que lê de shell.topnavs[Modulo]
// (Modules/<Nome>/Resources/menus/topnav.php — ADR arq/0011).
function BreadcrumbModuleDropdown({
  label,
  items,
}: {
  label: string;
  items: Array<{ label: string; href?: string; icon?: string }>;
}) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLSpanElement>(null);
  useEffect(() => {
    if (!open) return;
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [open]);

  // Sem items: renderiza estático (não vira dropdown)
  if (!items || items.length === 0) {
    return <span className="bc-cur">{label}</span>;
  }

  return (
    <span className="bc-mod" ref={ref} style={{ position: 'relative' }}>
      <button
        type="button"
        className="bc-mod-btn"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
      >
        {label}
        <ChevronDown size={11} style={{ marginLeft: 3, opacity: 0.6 }} />
      </button>
      {open && (
        <div className="bc-mod-dd">
          {items.map((it, i) => {
            const IconCmp = it.icon ? TOPNAV_ICON_MAP[it.icon] : undefined;
            return (
              <a
                key={i}
                href={it.href ?? '#'}
                className="bc-mod-dd-i"
                onClick={() => setOpen(false)}
              >
                {IconCmp ? <IconCmp size={14} /> : <span style={{ width: 14, display: 'inline-block' }} />}
                <span>{it.label}</span>
              </a>
            );
          })}
        </div>
      )}
    </span>
  );
}

interface CockpitShellPropsRaw {
  businessNome?: string;
  businesses?: Array<{ id: number; nome: string; iniciais: string; ativa: boolean }>;
  usuarioNome?: string;
  usuarioNomeCurto?: string;
  usuarioEmail?: string;
  usuarioCargo?: string;
  usuarioIniciais?: string;
}

// Espelha o anti-flash do inertia.blade.php: a classe `.dark` no <html> é a FONTE
// ÚNICA do que o modo `auto` (ui_theme NULL) resolveu — ele já cruzou localStorage
// `oi.theme` + prefers-color-scheme antes do primeiro paint. Ler daqui mantém shell
// e Tailwind no MESMO tema por construção, em vez de dois colapsos independentes.
// Guard de SSR: no bundle node não existe `document`. Cai em 'light' porque o
// servidor não tem como saber a preferência do SO — é exatamente por isso que o
// anti-flash existe. (SSR está inerte hoje: `bootstrap/ssr/ssr.mjs` não é buildado
// e não há daemon na 13714 — daemon no Hostinger é proibido, ADR 0062.)
function resolveAutoTheme(): 'light' | 'dark' {
  if (typeof document === 'undefined') return 'light';
  return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

// Com a barra do lugar, a coluna vira pilha: as barras no alto e a tela rolando embaixo. A folga de 48px do
// celular era do botão flutuante do menu, que a barra substitui.
/** Altura da faixa "Voltar para X" do acesso de suporte, em px. */
const FAIXA_DO_SUPORTE = 32;
const COLUNA_COM_BARRA: React.CSSProperties = { display: 'flex', flexDirection: 'column' };
const TELA_SOB_A_BARRA: React.CSSProperties = { flex: '1 1 0%', paddingTop: 0 };

export default function AppShellV2({
  title,
  children,
  business: businessProp,
  user: userProp,
  conversas: conversasProp,
  conversaFoco,
  activeConvId,
  onSelectConv,
  breadcrumb,
  breadcrumbItems,
  hideTopbar = true,
}: AppShellV2Props) {
  // Pega o menu compartilhado do shell (LegacyMenuAdapter via Inertia share)
  const page = usePage();
  const allProps = page.props as {
    shell?: {
      menu?: ShellMenuItem[];
      /** Menu por ramo (ADR 0511); nulo com a chave da empresa desligada. */
      menu_novo?: MenuNovo | null;
      /** Estado da chave, só para o superadmin (é ele quem liga). */
      menu_novo_chave?: boolean | null;
      sidebar_counts?: { atendimento?: number; jana?: number } | null;
      cockpit?: CockpitShellPropsRaw;
      /** ADR 0475 · PR U2: espaço da empresa (`associacao`, `clinica`) ou null. */
      espaco?: string | null;
      /** HandleInertiaRequests::sidebarShortcuts — `ia` = módulo Jana liberado (false no espaço/VivaFibro). */
      /** `lado` = a mesma tela sem o menu, no painel ao lado da conversa (MolduraAoLado, UC-SHELL). */
      moldura?: 'lado' | 'inteira';
      /** Aviso da empresa de software: problema em aberto ou manutenção perto (US-FORJA-030). */
      do_sistema?: { aviso: Aviso | null } | null;
      shortcuts?: { ia?: boolean; tarefas?: boolean; atendimento?: boolean } | null;
    };
    auth?: {
      user?: { id?: number; business_id?: number; ui_theme?: 'light' | 'dark' | null };
      switched_from?: { user_id: number; username: string } | null;
    };
  };
  const shellProps = allProps?.shell;
  // Moldura ao lado (RUNBOOK-tela-unica §8, etapa 1): a MESMA tela, sem menu, barra de cima, painéis
  // e botões flutuantes, para caber no painel ao lado da conversa da Jana. O servidor só manda `lado`
  // quando a chave está ligada para a empresa.
  const aoLado = shellProps?.moldura === 'lado';
  // Conexão única de tempo real (UC-SHELL-32): alimenta o sino, a contagem do menu e a Caixa.
  // No painel ao lado a tela de fora já tem a dela.
  useTempoRealDoLayout(aoLado ? null : (page.props as { tempo_real?: ConfigDoTempoReal | null }).tempo_real, page.component);
  // Nas navegações dentro do quadro a URL perde o `?lado=1`: o cabeçalho mantém a moldura.
  useEffect(() => {
    if (!aoLado) return undefined;
    return router.on('before', (evento) => {
      const visita = evento.detail.visit;
      visita.headers = { ...visita.headers, 'X-Moldura': 'lado' };
    });
  }, [aoLado]);
  // Salvou e recarregou dentro do quadro: avisa o painel, que conta à conversa o que mudou (UC-JUNICA-33).
  useEffect(() => {
    if (!aoLado) return undefined;
    return router.on('success', () => avisarQueAtualizou());
  }, [aoLado]);
  // Quem rola é o `.main-body`, não a janela: com o shell montado entre telas, a rolagem da tela
  // anterior ficaria na nova. Só ao trocar de TELA — filtro, aba e paginação da mesma tela mantêm a
  // posição. É layout effect para rodar antes do `useEffect` da tela que rola até um item em foco.
  const mainBodyRef = useRef<HTMLElement>(null);
  const telaAnterior = useRef(page.component);
  useLayoutEffect(() => {
    if (telaAnterior.current === page.component) return;
    telaAnterior.current = page.component;
    if (mainBodyRef.current) mainBodyRef.current.scrollTop = 0;
  }, [page.component]);
  // [W] 2026-12-22: as telas do "Super Admin" e os itens de admin (Módulos, Backup, CMS...)
  // são itens do grupo PLATAFORMA. Os que sobram (sem o item "Super Admin" no menu) seguem
  // pra cascata do avatar — ver abrirSuperadmin.
  // useMemo: o `useSidebarShortcut` reinstala o listener quando a referência muda.
  const menuBruto = shellProps?.menu;
  const { menu: shellMenu, avulsos: superadminItems } = useMemo(
    () => abrirSuperadmin(menuBruto ?? []),
    [menuBruto],
  );
  // Tema do user — aplicado no .cockpit pra cores ficarem coerentes com
  // shadcn (que usa dark mode automatico via classe 'dark' no <html>).
  // `ui_theme` NULL = "seguir sistema" (95% da base em 2026-07-16: 117/123).
  // Quem resolve o `auto` é o anti-flash do inertia.blade.php, que já pôs (ou não)
  // `.dark` no <html> antes do primeiro paint — ler a classe é espelhar a decisão
  // dele. O `?? 'light'` de antes CHUTAVA light: o Blade colapsava auto→dark e o
  // React colapsava auto→light no mesmo request, e o shell ficava claro por baixo
  // do Tailwind escuro (ADR 0340).
  const userTheme = allProps?.auth?.user?.ui_theme ?? resolveAutoTheme();
  // Wagner 2026-05-20: superadmin switched para conta de outro user (Modules/Superadmin
  // "Sign in as user"). Banner "Voltar para X" no topo de toda tela Inertia, espelha
  // link Blade em resources/views/layouts/partials/header.blade.php (linha 47-49).
  const switchedFrom = allProps?.auth?.switched_from ?? null;
  // Menu por ramo (ADR 0511): lugares no lado, abas no alto, busca e barra no celular. Quem escolheu o
  // menu anterior neste navegador, e a empresa com a chave desligada, seguem no menu de sempre.
  const menuDoRamo = shellProps?.menu_novo ?? null;
  const noAnterior = useMenuAnterior();
  const menuNovo = aoLado || noAnterior ? null : menuDoRamo;
  const onde = useMemo(() => (menuNovo ? ondeEstou(menuNovo, page.url) : null), [menuNovo, page.url]);
  // Números das abas que a tela aberta informa; trocar de tela limpa.
  const [numerosDasAbas, setNumerosDasAbas] = useState<{ tela: string; numeros: Record<string, number | string> }>({ tela: '', numeros: {} });
  const abasNoShell = useMemo<AbasNoShell>(() => (menuNovo
    ? { enderecos: enderecosDoMenu(menuNovo), tela: page.url, titulo: tituloDaTela(onde, page.url), anotar: (numeros) => setNumerosDasAbas({ tela: page.component, numeros }) }
    : SEM_ABAS_NO_SHELL), [menuNovo, onde, page.component, page.url]);
  // Título e blocos de toda tela começam na linha das abas; no menu anterior, cada uma na margem dela.
  const menuNovoEmUso = !!menuNovo;
  useLayoutEffect(() => {
    const corpo = mainBodyRef.current;
    return menuNovoEmUso && corpo ? vigiarAlinhamento(corpo) : undefined;
  }, [menuNovoEmUso, page.component]);
  // As últimas telas abertas, para a busca oferecer antes de a pessoa digitar.
  useEffect(() => { if (menuNovoEmUso) lembrarTela(onde); }, [menuNovoEmUso, onde]);
  const [telasOpen, setTelasOpen] = useState(false);
  const chaveDoMenu = shellProps?.menu_novo_chave ?? null;
  const userMenuItems = [
    ...shellMenu.filter((i) => isUserMenuItem(i.label)),
    ...(menuNovo?.conta ?? []).map((t) => ({ label: t.nome, href: t.href })),
  ];

  // Fallback pra business + user via shell.cockpit (Inertia shared) quando a
  // página não passa via props. Isso permite páginas MemCofre/Financeiro/etc
  // usar <AppShellV2 title="...">{content}</...> sem boilerplate.
  const cockpitShared = shellProps?.cockpit;
  const business = businessProp ?? {
    nome: cockpitShared?.businessNome ?? 'Oimpresso',
    opcoes: cockpitShared?.businesses ?? [],
  };
  const user = userProp ?? {
    nome: cockpitShared?.usuarioNome ?? 'Usuário',
    nomeCurto: cockpitShared?.usuarioNomeCurto ?? 'Usuário',
    email: cockpitShared?.usuarioEmail ?? '',
    cargo: cockpitShared?.usuarioCargo ?? 'Usuário',
    iniciais: cockpitShared?.usuarioIniciais ?? '?',
  };
  // `conversas` aceito por compat — sidebar single-pane (UI-0011) NÃO renderiza
  // mais conversas. Páginas que precisam do conv switcher devem renderizar lista
  // própria dentro do main column (Pages/Copiloto/Chat.tsx faz isso).
   
  const _conversasIgnored = conversasProp;

  // ── State do shell (apps colapsado + conversa ativa fallback)
  // Sidebar tab REMOVIDO em 2026-05-05 — sidebar agora é single-pane com Menu.
  const [linkedCollapsed, setLinkedCollapsed] = useState<boolean>(() => {
    if (typeof window === 'undefined') return false;
    return localStorage.getItem(LS.LINKED) === '1';
  });

  // ── Sidebar mode (expanded | rail) — Wagner 2026-05-16.
  // Espelha protótipo Cowork _cowork-export-2026-05-15/sidebar.jsx (modes
  // expanded/rail + alça collapse na borda direita + atalho ⌘\).
  // Auto-rail (ADR UI-0030): sem escolha persistida, o modo VEM DA LARGURA.
  const [sidebarMode, setSidebarMode] = useState<SidebarMode>(() => {
    if (typeof window === 'undefined') return 'expanded';
    const v = localStorage.getItem(LS.SB_MODE);
    // A lista filtra valores antigos/inválidos do `localStorage`; `hidden` entra
    // NELA, sem trocar o parse. Mesmo filtro do protótipo (`app.jsx`, `modoSalvo`).
    if (v === 'rail' || v === 'expanded' || v === 'hidden') return v;
    return window.matchMedia(AUTO_RAIL_MQ).matches ? 'rail' : 'expanded';
  });
  const sidebarModeRef = useRef(sidebarMode);
  sidebarModeRef.current = sidebarMode;

  // Persistimos SÓ a escolha manual. O `useEffect` que havia aqui gravava
  // TODO valor, inclusive o automático — o que transforma o primeiro load numa
  // janela estreita em preferência permanente (a regra automática dispara uma
  // vez por navegador e nunca mais solta). Não é hipótese: é o que o protótipo
  // faz, e foi medido no espelho em 2026-09-02 — uma chave `rail` sobrevivente
  // de um run a 1279 mantinha o protótipo em rail a 1728, o que quase virou
  // "o protótipo é rail a 1728" na comparação daquele dia.
  // `useCallback` com deps [] (só usa setter + ref, ambos estáveis) porque o
  // atalho ⌘\ vive num `useEffect([])`: sem isso o exhaustive-deps acusa.
  const chooseSidebarMode = useCallback((v: SidebarMode) => {
    try { localStorage.setItem(LS.SB_MODE, v); } catch { /* storage bloqueado */ }
    setSidebarMode(v);
  }, []);
  const toggleSidebarMode = useCallback(
    () => chooseSidebarMode(sidebarModeRef.current === 'rail' ? 'expanded' : 'rail'),
    [chooseSidebarMode],
  );
  // ⌘⇧\ some com a sidebar inteira (3º modo). Passa por `chooseSidebarMode`, ou
  // seja PERSISTE — e por isso `hidden` é só manual: o auto-rail abaixo nunca o
  // escolhe, senão uma janela estreita esconderia o menu sozinha e sem aviso.
  const toggleSidebarHidden = useCallback(
    () => chooseSidebarMode(sidebarModeRef.current === 'hidden' ? 'expanded' : 'hidden'),
    [chooseSidebarMode],
  );

  // Enquanto NÃO houver escolha manual, o modo acompanha a largura ao vivo. O
  // protótipo só decide no mount; aqui segue, senão plugar/desplugar monitor
  // externo deixa o shell no modo errado até dar F5.
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const mq = window.matchMedia(AUTO_RAIL_MQ);
    const handler = () => {
      if (localStorage.getItem(LS.SB_MODE)) return; // escolha do usuário vence
      setSidebarMode(mq.matches ? 'rail' : 'expanded');
    };
    mq.addEventListener('change', handler);
    return () => mq.removeEventListener('change', handler);
  }, []);

  // ── Atalhos de teclado `G X` (ADR 0180 Fase 8). Instalado AQUI, e não dentro
  // do `SidebarMenu`, por dois motivos: o `SidebarMenu` tem retorno antecipado
  // antes dos hooks (menu vazio / modo rail), e é aqui que o `shellMenu` existe
  // uma vez só — o `<SidebarMenu>` é montado num lugar só, mas depender disso
  // pra não duplicar listener seria frágil.
  useSidebarShortcut(shellMenu);

  // ── Mobile: sidebar vira drawer off-canvas (≤768px) — Wagner 2026-06-17
  // (handoff Cowork). No celular o menu flutua por cima do conteúdo (não
  // empurra); hambúrguer fixo + backdrop. Desktop (≥769px) intocado.
  const [isMobile, setIsMobile] = useState<boolean>(
    () => typeof window !== 'undefined' && window.matchMedia('(max-width: 768px)').matches,
  );
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const mq = window.matchMedia('(max-width: 768px)');
    const handler = () => setIsMobile(mq.matches);
    mq.addEventListener('change', handler);
    return () => mq.removeEventListener('change', handler);
  }, []);
  // Fecha o drawer ao navegar (Inertia troca page.url sem desmontar o shell).
  useEffect(() => { setMobileMenuOpen(false); telaAbriuNoShell(page.url); }, [page.url]);
  // Trava o scroll do body enquanto o drawer está aberto.
  useEffect(() => {
    if (!(isMobile && mobileMenuOpen)) return;
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => { document.body.style.overflow = prev; };
  }, [isMobile, mobileMenuOpen]);
  // Esc fecha a gaveta, e o foco volta ao botão que a abriu. Lista aberta dentro dela responde antes.
  useEffect(() => {
    if (!(isMobile && mobileMenuOpen)) return undefined;
    const esc = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || e.defaultPrevented) return;
      setMobileMenuOpen(false);
      document.querySelector<HTMLElement>('[data-contract="barra-do-celular"] button, .sb-mobile-toggle')?.focus();
    };
    window.addEventListener('keydown', esc);
    return () => window.removeEventListener('keydown', esc);
  }, [isMobile, mobileMenuOpen]);
  // No mobile o drawer abre sempre EXPANDIDO (rail de 56px é inútil como menu).
  const renderSidebarMode: SidebarMode = isMobile ? 'expanded' : sidebarMode;

  // ── Command Palette global (PMG-002, ADR 0100) — atalho Cmd/Ctrl+K
  const [paletteOpen, setPaletteOpen] = useState<boolean>(false);
  // PR U2 (U2-02): no espaço de uma empresa (associação, clínica), o Cmd/Ctrl+K e a barra do topo
  // abrem a busca de PESSOAS (nome, CPF, telefone). Fora de espaço, segue a paleta de sempre.
  const espaco = shellProps?.espaco ?? null;
  const [buscaOpen, setBuscaOpen] = useState<boolean>(false);

  // ── Painel do assistente (onda A): a Jana em toda tela, num Sheet à direita — Ctrl/Cmd+J.
  // Só com o módulo de IA liberado (`shell.shortcuts.ia === true`); no espaço da associação e no
  // endereço VivaFibro o backend manda false. Quem não tem `jana.chat` vê o aviso do próprio painel.
  const iaAtiva = shellProps?.shortcuts?.ia === true;
  const [assistenteOpen, setAssistenteOpen] = useState<boolean>(false);
  // Conversa guardada por usuário + empresa: trocar de empresa não reaproveita a conversa da outra.
  const escopoAssistente = `${allProps?.auth?.user?.id ?? 0}:${allProps?.auth?.user?.business_id ?? 0}`;
  useEffect(() => {
    if (!iaAtiva) return;
    function onKeyAssistente(e: KeyboardEvent) {
      // Como o ⌘K: vale com qualquer foco, inclusive digitando (J não é digitado com Ctrl/⌘).
      if ((e.metaKey || e.ctrlKey) && !e.shiftKey && !e.altKey && (e.key === 'j' || e.key === 'J')) {
        if (e.defaultPrevented) return;
        e.preventDefault();
        setAssistenteOpen((v) => !v);
      }
    }
    window.addEventListener('keydown', onKeyAssistente);
    return () => window.removeEventListener('keydown', onKeyAssistente);
  }, [iaAtiva]);

  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      // Cmd+K (Mac) ou Ctrl+K (Windows/Linux) — Command Palette
      // Uma tela com paleta própria toma o atalho com `preventDefault()` numa escuta de captura
      // (roda antes desta, que é de bolha); aqui o evento já tratado não abre a busca geral.
      if ((e.metaKey || e.ctrlKey) && (e.key === 'k' || e.key === 'K')) {
        if (e.defaultPrevented) return;
        e.preventDefault();
        if (espaco) setBuscaOpen((v) => !v);
        else if (menuNovo) setTelasOpen((v) => !v);
        else setPaletteOpen((v) => !v);
        return;
      }
      // Cmd/Ctrl+\ alterna rail↔expanded; com Shift, alterna hidden↔expanded
      // (espelha `prototipo-ui/cowork/Wagner/app.jsx`, único lugar onde os dois convivem).
      //
      // A guarda de campo de texto vale só DESTE ramo, e não do ⌘K acima: `\` é um
      // caractere digitável, então em `input`/`textarea`/`contenteditable` o atalho
      // competiria com a digitação; o ⌘K é palette global e deve funcionar em
      // qualquer foco — por isso ele retorna ANTES e nunca chega aqui.
      if ((e.metaKey || e.ctrlKey) && e.key === '\\') {
        const alvo = e.target as HTMLElement | null;
        const digitando =
          !!alvo &&
          (alvo.tagName === 'INPUT' || alvo.tagName === 'TEXTAREA' || alvo.isContentEditable);
        if (digitando) return;
        e.preventDefault();
        if (e.shiftKey) toggleSidebarHidden();
        else toggleSidebarMode();
      }
    }
    window.addEventListener('keydown', onKey);
    if (!menuNovo) return () => window.removeEventListener('keydown', onKey);
    // Menu por ramo: fica por último na fila a cada tecla. A tela que se registrou depois (Vendas) responde antes, e não abrem duas buscas.
    const porUltimo = () => {
      window.removeEventListener('keydown', onKey);
      window.addEventListener('keydown', onKey);
    };
    window.addEventListener('keydown', porUltimo, true);
    return () => {
      window.removeEventListener('keydown', porUltimo, true);
      window.removeEventListener('keydown', onKey);
    };
  }, [toggleSidebarMode, toggleSidebarHidden, espaco, menuNovo]);

  // Activeconv-id fallback se a página não fornecer (controlado externamente)
  const [internalActiveConv, setInternalActiveConv] = useState<string>(() => {
    if (typeof window === 'undefined') return conversaFoco?.id ?? '';
    return localStorage.getItem(LS.CONV) || conversaFoco?.id || '';
  });
  const effectiveActiveConvId = activeConvId ?? internalActiveConv;
  const effectiveOnSelectConv = onSelectConv ?? setInternalActiveConv;

  // Da gaveta do celular ou do lado: a busca abre sobre a tela, com a gaveta fechada.
  const buscarTela = () => { setMobileMenuOpen(false); setTelasOpen(true); };
  // A busca de tarefas da equipe segue para quem tem o quadro dela no menu.
  const temEquipe = !!menuNovo?.grupos.some((g) => g.lugares.some((l) => l.telas.some((t) => t.href.startsWith('/forja/trabalho'))));

  // ── Vibe (no menu do usuário) e densidade.
  // O painel flutuante "Tweaks" saiu em 2026-12-09: era ferramenta do protótipo, o CSS dele
  // (`.cockpit-tweaks*`) foi apagado em 2026-04-30 (5a7074d93a) e desde então ele aparecia
  // aberto como texto solto no canto da tela. A vibe já tinha ido pro menu do usuário; a
  // densidade fica no valor que o navegador já guardou (padrão 50).
  const [vibe, setVibe] = useState<Vibe>(() => {
    if (typeof window === 'undefined') return 'workspace';
    return (localStorage.getItem(LS.TW_VIBE) as Vibe) || 'workspace';
  });
  const [density] = useState<number>(() => {
    if (typeof window === 'undefined') return 50;
    const v = Number(localStorage.getItem(LS.TW_DENSITY));
    return isFinite(v) && v > 0 ? v : 50;
  });

  // ── Persistência localStorage
  // (LS.TAB removido — sidebar single-pane não tem toggle Chat/Menu mais)
  useEffect(() => { localStorage.setItem(LS.LINKED, linkedCollapsed ? '1' : '0'); }, [linkedCollapsed]);
  useEffect(() => {
    if (effectiveActiveConvId) localStorage.setItem(LS.CONV, effectiveActiveConvId);
  }, [effectiveActiveConvId]);
  useEffect(() => { localStorage.setItem(LS.TW_VIBE, vibe); }, [vibe]);

  // ── CSS vars dinâmicas (só DENSIDADE — UI-0034)
  // Este style inline já reescreveu `--accent`/`--accent-2`/`--accent-soft`/`--bubble-me` a
  // partir de um seletor de matiz (`accentHue`, localStorage). Isso saiu: estilo inline vence
  // QUALQUER seletor, então a preferência de UM navegador mandava na cor do Design System —
  // e o azul que ela produzia (hue 220, o default até 2026-06-08) não existe na paleta do DS.
  // Cor de acento agora vem SÓ do CSS gerado do DTCG, que já tem par de tema nos três
  // (`_generated-cockpit-light/dark.css`, hue 295). Densidade continua aqui: é layout do
  // usuário, não token de cor.
  const cockpitStyle: React.CSSProperties = {
    ['--row-h' as never]: menuNovo && isMobile ? '44px' : `${26 + (density / 100) * 16}px`,
    ['--card-pad' as never]: `${8 + (density / 100) * 8}px`,
    // A faixa do acesso de suporte fica por cima de tudo: o shell e a gaveta do celular começam embaixo dela.
    ...(switchedFrom && !aoLado ? { ['--faixa-do-suporte' as never]: `${FAIXA_DO_SUPORTE}px` } : null),
  };
  const densityLabel = density < 30 ? 'skim' : density > 70 ? 'briefing' : 'normal';

  // ── Module nav (auto-detecta o módulo ativo via URL e popula dropdown)
  // Hook compartilhado — alimentado por Resources/menus/topnav.php
  // de cada modulo (ADR arq/0011).
  const moduleNav = useAutoModuleNav();
  const moduleSlug = moduleNav?.moduleLabel ?? 'Chat';
  const moduleItems = moduleNav?.items ?? [];
  // Path atual normalizado pra match de active state no topnav horizontal
  const currentPath = (page.url.split('?')[0]?.split('#')[0] ?? page.url) as string;

  // ── Breadcrumb computado
  let crumb: ReactNode[];
  if (breadcrumb) {
    crumb = breadcrumb;
  } else if (breadcrumbItems) {
    // Formato compat: { label, href? }[]
    // Heurística: PRIMEIRO item vira dropdown se houver topnav do módulo ativo
    // (primeiro item costuma ser o nome do módulo).
    crumb = breadcrumbItems.map((b, i) => {
      const isFirst = i === 0;
      const isCurrent = i === breadcrumbItems.length - 1;
      if (isFirst && moduleItems.length > 0) {
        return <BreadcrumbModuleDropdown key={i} label={b.label} items={moduleItems} />;
      }
      return b.href ? (
        <a key={i} href={b.href} className="bc-link">{b.label}</a>
      ) : (
        <span key={i} className={isCurrent ? 'bc-cur' : ''}>{b.label}</span>
      );
    });
  } else {
    // Default: business / [moduleSlug com dropdown se houver items] / [conversaFoco.titulo]
    crumb = [
      business.nome,
      <BreadcrumbModuleDropdown
        key="mod"
        label={moduleSlug}
        items={moduleItems}
      />,
      ...(conversaFoco ? [conversaFoco.titulo] : []),
    ];
  }

  return (
    <>
      {title && <Head title={title} />}
      {/* PWA install banner (US-FIN-036) — auto-detecta rota /financeiro/* e
          beforeinstallprompt; fora desse contexto renderiza null. */}
      {!aoLado && <PwaInstallBanner />}
      {/* Consent banner LGPD (ADR 0191) — portão pra analytics/tracking.
          Auto-detecta `consent.needs_banner` via Inertia share; fora desse
          contexto renderiza null. */}
      {!aoLado && <ConsentBanner />}
      {!aoLado && switchedFrom && (
        <a
          href={`/sign-in-as-user/${switchedFrom.user_id}`}
          role="alert"
          aria-label={`Voltar para ${switchedFrom.username}`}
          style={{
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            gap: 8,
            height: FAIXA_DO_SUPORTE,
            padding: '0 16px',
            overflow: 'hidden',
            whiteSpace: 'nowrap',
            background: '#dc2626',
            color: '#fff',
            fontSize: 12.5,
            fontWeight: 600,
            textDecoration: 'none',
            position: 'relative',
            zIndex: 9999,
          }}
        >
          <Undo2 size={14} />
          Voltar para {switchedFrom.username}
        </a>
      )}
      <div
        className="cockpit"
        data-linked={aoLado || !conversaFoco || linkedCollapsed ? 'off' : 'on'}
        data-sidebar={aoLado ? 'hidden' : sidebarMode}
        data-moldura={aoLado ? 'lado' : 'inteira'}
        data-mobile-menu={mobileMenuOpen ? 'open' : 'closed'}
        data-vibe={vibe}
        data-density={densityLabel}
        data-theme={userTheme}
        style={cockpitStyle}
      >
        {/* SIDEBAR — single-pane (UI-0011, 2026-05-05). Toggle Chat/Menu removido.
            Modos expanded/rail (Wagner 2026-05-16) e hidden (2026-09-11) — protótipo
            Cowork sidebar.jsx. Em `hidden` a `<aside>` inteira sai do DOM: quem volta a
            abrir é a `SidebarReopenHandle` logo abaixo (ou ⌘⇧ barra invertida).
            No MOBILE ela monta sempre — lá o menu é drawer off-canvas e `hidden` não
            se aplica (mesma condição do protótipo, `app.jsx`). */}
        {!aoLado && (isMobile || sidebarMode !== 'hidden') && (
          /* Os links seguem `<a href>` (abrir em nova aba, sem JS); o clique simples troca só a
             página filha (UC-SHELL-10). */
          // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions -- delegação: quem recebe o clique (e o Enter) é o link
          <aside className={`sb${renderSidebarMode === 'rail' ? ' sb--rail' : ''}`} data-contract="sb-modos" onClick={aoClicarNoShell}>
            {/* Sino (UC-SHELL-35) ao lado do nome da empresa; na barra recolhida, logo abaixo dele.
                No celular com o menu por ramo ele fica na barra fixa do alto, não aqui. */}
            <div className="sb-top" data-contract="sb-topo" style={renderSidebarMode === 'rail' ? { gap: 6 } : { display: 'flex', alignItems: 'center', gap: 6 }}>
              <div style={{ flex: '1 1 auto', minWidth: 0 }}>
                <CompanyPicker businesses={business.opcoes} fallbackNome={business.nome} />
              </div>
              {!(isMobile && menuNovo) && <Sino />}
            </div>
            {/* Alerta cert NFe vencendo/vencido (US-NFE-001 último item) — só renderiza
                em estados críticos via shared prop shell.nfe_cert_status. Silencioso
                quando OK ou business não emite NFe. */}
            <NfeCertBadge />
            <AvisoDoSistema />
            <AvisoDoPlano />
            <nav className="sb-body" aria-label="Navegação principal" data-contract="sb-corpo">
              {menuNovo ? (
                <MenuLateral
                  menu={menuNovo}
                  onde={onde}
                  modo={renderSidebarMode === 'rail' ? 'rail' : 'expanded'}
                  umPorVez={isMobile}
                  numeros={{ jana: shellProps?.sidebar_counts?.jana, atendimento: shellProps?.sidebar_counts?.atendimento }}
                  onBuscar={buscarTela}
                  onAnterior={() => usarMenuAnterior(true)}
                />
              ) : (
                <>
                  <SidebarMenu items={shellMenu} mode={renderSidebarMode} />
                  {menuDoRamo && renderSidebarMode !== 'rail' && <div className="px-2 pb-2"><TrocarDeMenu rotulo="Usar o menu novo" onClick={() => usarMenuAnterior(false)} /></div>}
                </>
              )}
            </nav>
            {/* "Reclamar ou sugerir" fixo no pé da barra (ADR 0105, UC-SHELL-05): o flutuante
                no canto inferior direito cobria as opções da venda (ROTA LIVRE, 2026-12-11). */}
            <div style={{ padding: '4px 8px' }} data-contract="sb-reclamar">
              <ReclamarOuSugerir variante="sidebar" compacto={renderSidebarMode === 'rail'} />
            </div>
            <SidebarFooter
              nome={user.nome}
              email={user.email}
              cargo={user.cargo}
              iniciais={user.iniciais}
              superadminItems={menuNovo ? [] : superadminItems}
              userMenuItems={userMenuItems}
              vibe={vibe}
              onVibe={setVibe}
              recolhido={renderSidebarMode === 'rail'}
              menuPorRamo={chaveDoMenu}
            />
            {/* Alça collapse/expand na borda direita — espelha .sb-collapse-handle
                do protótipo Cowork. Aparece on-hover, atalho ⌘\ duplicado no useEffect. */}
            <button
              type="button"
              className="sb-collapse-handle"
              data-contract="sb-alcas"
              onClick={toggleSidebarMode}
              title={sidebarMode === 'rail' ? 'Expandir sidebar (⌘\\)' : 'Recolher sidebar (⌘\\)'}
              aria-label={sidebarMode === 'rail' ? 'Expandir sidebar' : 'Recolher sidebar'}
            >
              {sidebarMode === 'rail' ? <ChevronRight size={12} /> : <ChevronLeft size={12} />}
            </button>
          </aside>
        )}
        {/* Alça de reabrir — só no desktop em `hidden`. É `position: fixed`, logo NÃO
            entra no grid; quem tira a coluna é `.cockpit[data-sidebar="hidden"]`. */}
        {!aoLado && !isMobile && sidebarMode === 'hidden' && (
          <SidebarReopenHandle onOpen={() => chooseSidebarMode('expanded')} />
        )}

        {/* Mobile (≤768px): hambúrguer flutuante + backdrop — Wagner 2026-06-17
            (handoff Cowork). Só monta no mobile; no desktop não existe no DOM. */}
        {!aoLado && isMobile && !menuNovo && (
          <button
            type="button"
            className="sb-mobile-toggle"
            onClick={() => setMobileMenuOpen((v) => !v)}
            aria-label={mobileMenuOpen ? 'Fechar menu' : 'Abrir menu'}
            aria-expanded={mobileMenuOpen}
          >
            {mobileMenuOpen ? <X size={20} /> : <Menu size={20} />}
          </button>
        )}
        {!aoLado && isMobile && mobileMenuOpen && (
          <div
            className="sb-mobile-backdrop"
            onClick={() => setMobileMenuOpen(false)}
            aria-hidden
          />
        )}

        {/* MAIN COLUMN */}
        <div className={menuNovo ? 'main max-md:[&_.os-btn.primary]:min-h-11' : 'main'} data-topbar={hideTopbar || aoLado ? 'hidden' : 'on'} style={menuNovo ? COLUNA_COM_BARRA : undefined}>
          {menuNovo && (
            <div className="shrink-0" data-clarity-unmask="True">
              {isMobile && (
                <BarraDoCelular empresa={business.nome} menuAberto={mobileMenuOpen} onMenu={() => setMobileMenuOpen((v) => !v)} onBuscar={buscarTela} acoes={<Sino onde="celular" />} />
              )}
              {onde && <BarraDoLugar onde={onde} numeros={numerosDasAbas.tela === page.component ? numerosDasAbas.numeros : undefined} />}
            </div>
          )}
          {!hideTopbar && !aoLado && !(menuNovo && isMobile) && (
          /* ADR 0191 — data-clarity-unmask: breadcrumb + topnav são contexto
             de navegação não-PII; desmascarar pra heatmap fazer sentido
             visual no dashboard Clarity. Forms/listagens com dados de
             cliente seguem mascarados pelo mask-all default. */
          // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- delegação: quem recebe o clique (e o Enter) é o link
          <header className="topbar" data-clarity-unmask="True" onClick={aoClicarNoShell}>
            <div className="bc">
              {crumb.map((part, i) => (
                <span key={i} style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                  {i > 0 && <span className="bc-sep">/</span>}
                  {typeof part === 'string' ? <span>{part}</span> : part}
                </span>
              ))}
            </div>

            {/* TopNav horizontal do módulo INLINE com breadcrumb (Wagner 2026-05-08:
                "fica mais fluidico").
                Auto-detect via useAutoModuleNav() lendo shell.topnavs[Module]
                alimentado por Modules/<Mod>/Resources/menus/topnav.php
                e config/core_topnavs.php (ADR 0107 §gap topnav). */}
            {moduleItems.length > 0 && !onde && (
              <>
                <span className="bc-sep" style={{ margin: '0 4px' }}>|</span>
                <nav
                  className="topnav-module-inline"
                  aria-label="Navegação do módulo"
                  style={{ display: 'flex', alignItems: 'center', gap: 4, flexWrap: 'wrap' }}
                >
                  {moduleItems.map((item, i) => {
                    const href = item.href ?? '#';
                    const itemRoot = '/' + (href.split('/').slice(1, 3).join('/'));
                    const isActive = currentPath.startsWith(itemRoot) && itemRoot !== '/';
                    const Icon = item.icon ? TOPNAV_ICON_MAP[item.icon] : undefined;
                    return (
                      <a
                        key={i}
                        href={href}
                        className={`topnav-chip${isActive ? ' active' : ''}`}
                        style={{
                          display: 'inline-flex',
                          alignItems: 'center',
                          gap: 5,
                          padding: '4px 10px',
                          borderRadius: 6,
                          fontSize: 12.5,
                          fontWeight: isActive ? 600 : 500,
                          color: isActive ? 'var(--text)' : 'var(--text-dim)',
                          background: isActive ? 'var(--surface-2)' : 'transparent',
                          textDecoration: 'none',
                          transition: 'background 120ms, color 120ms',
                          whiteSpace: 'nowrap',
                        }}
                        onMouseEnter={(e) => {
                          if (!isActive) e.currentTarget.style.background = 'var(--surface-2)';
                        }}
                        onMouseLeave={(e) => {
                          if (!isActive) e.currentTarget.style.background = 'transparent';
                        }}
                      >
                        {Icon && <Icon size={13} />}
                        <span>{item.label}</span>
                      </a>
                    );
                  })}
                </nav>
              </>
            )}

            {/* Toggle LinkedApps — só renderiza quando há painel pra alternar.
               Sem `conversaFoco`, o LinkedAppsPanel não é montado (linha ~487)
               então o botão chevron ficava órfão e confundia o usuário com o
               chevron de páginas que têm sidebar própria (ex: Whatsapp UX
               polish round 2 — Wagner 2026-05-11). */}
            {/* Lado direito: toggle LinkedApps. "Reclamar ou sugerir" mora no pé da barra
               lateral desde 2026-12-11 (um lugar só, em toda tela). */}
            <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: 8 }}>
              {conversaFoco && (
                <button
                  className="icon-btn"
                  type="button"
                  title={linkedCollapsed ? 'Mostrar Apps' : 'Esconder Apps'}
                  onClick={() => setLinkedCollapsed((v) => !v)}
                  style={{
                    background: 'transparent', border: 'none', cursor: 'pointer',
                    width: 28, height: 28, borderRadius: 6,
                    display: 'grid', placeItems: 'center', color: 'var(--text-dim)',
                  }}
                >
                  <ChevronDown
                    size={14}
                    style={{ transform: linkedCollapsed ? 'rotate(90deg)' : 'rotate(-90deg)' }}
                  />
                </button>
              )}
            </div>
          </header>
          )}
          {/* Barra lateral escondida (modo `hidden`, desktop): o botão volta como ícone flutuante
             no canto inferior ESQUERDO — os botões de ação das telas ficam à direita. */}
          {!aoLado && !isMobile && sidebarMode === 'hidden' && <ReclamarOuSugerir variante="flutuante" />}
          {!aoLado && <RelatarChamado />}
          {!aoLado && <AvisoNoAlto aviso={shellProps?.do_sistema?.aviso} />}

          <main className="main-body" data-menu-por-ramo={menuNovo ? '' : undefined} ref={mainBodyRef} style={menuNovo ? TELA_SOB_A_BARRA : undefined}>
            {espaco && (
              <div className={menuNovo ? 'px-4 pt-3 sm:px-6' : 'px-4 pt-3 pl-14 md:pl-4'} data-contract="barra-busca-pessoas">
                <BotaoBuscaPessoas onAbrir={() => setBuscaOpen(true)} />
              </div>
            )}
            <AbasDoShell.Provider value={abasNoShell}>{children}</AbasDoShell.Provider>
          </main>
        </div>

        {/* APPS VINCULADOS (opcional, só aparece se tem conversaFoco) */}
        {!aoLado && !linkedCollapsed && conversaFoco && <LinkedAppsPanel conv={conversaFoco} />}

        {/* COMMAND PALETTE (Cmd+K global — PMG-002, ADR 0100) */}
        {!aoLado && <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />}
        {menuNovo && (
          <BuscaDeTelas menu={menuNovo} open={telasOpen} onOpenChange={setTelasOpen} onEquipe={temEquipe ? () => setPaletteOpen(true) : undefined} />
        )}
        {espaco && <BuscaPessoas open={buscaOpen} onOpenChange={setBuscaOpen} />}
        {/* PAINEL DO ASSISTENTE (Ctrl/Cmd+J — onda A): Jana em toda tela, só lê e explica. */}
        {!aoLado && iaAtiva && (
          <PainelDoAssistente open={assistenteOpen} onOpenChange={setAssistenteOpen} escopo={escopoAssistente} />
        )}
      </div>
    </>
  );
}
