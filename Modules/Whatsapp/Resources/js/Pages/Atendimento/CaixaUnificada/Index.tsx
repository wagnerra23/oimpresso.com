// @memcofre
//   tela: /atendimento/caixa-unificada
//   stories: US-WA-XXX (Caixa Unificada V4 — Cowork redesign omnichannel)
//   adrs: 0114 (Cowork loop) · 0135 (omnichannel) · 0093 (multi-tenant Tier 0) · 0107 (visual gate F3)
//   spec: memory/requisitos/Whatsapp/SPEC.md
//   visual-comparison: memory/requisitos/Whatsapp/CaixaUnificadaV4-visual-comparison.md
//   prototipo: prototipo-ui/cowork/Wagner/inbox-page.jsx
//   status: implementada PR-D wave fix — coexiste com /atendimento/inbox durante canary 7d
//   permissao: whatsapp.access
//
// Caixa Unificada V4 — redesign Cowork da Inbox omnichannel.
//
// Diferenças vs /atendimento/inbox (legacy Cockpit V2):
//   - Filtro de canal/conta no popover "Filtros" da lista (faixa horizontal removida — Onda 1/2 2026-06-16)
//   - 4 status canônicos no dropdown da lista (Abertas/Pendentes/Aguardando/Resolvidas)
//   - Banner amarelo "em homologação" pra canais preview-only
//   - Sidebar direita 8 sections (Fila/Atribuído/Canal/Tags/OS/Saldo/Histórico/Último/Ações)
//   - Composer com toggle Resp/Nota inline (⌘⇧N)
//   - Topnav direita: Filas | Canais | Broadcast | + Nova conversa (placeholders TODO)
//
// Coexiste com /atendimento/inbox durante canary 7d. Cutover (substituir
// rota Inbox legacy) em PR seguinte após Wagner aprovar a tela.
//
// Reusa endpoints backend do legacy: POST /atendimento/inbox/{id}/send,
// PATCH /atendimento/inbox/{id}, etc — sem duplicar contrato.

import { cn } from '@/Lib/utils';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { useEffect, useMemo, useRef, useState } from 'react';
import { router, Deferred, Head } from '@inertiajs/react';
import { Centrifuge } from 'centrifuge';
import { ChevronDown, Loader2, MessageSquareText, Sparkles } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { Card } from '@/Components/ui/card';
import EmptyState from '@/Components/shared/EmptyState';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';

import BroadcastSheet from './_components/BroadcastSheet';
import InboxCheatSheet from './_components/InboxCheatSheet';
import InboxGuiaDialog from './_components/InboxGuiaDialog';
import InboxMobileTabs, { type MobileView } from './_components/InboxMobileTabs';
import AvisosEPresenca, { type Aviso, type Presenca } from './_components/AvisosEPresenca';
import EncerrarDialog from './_components/EncerrarDialog';
import ChannelsDrawer from './_components/ChannelsDrawer';
import NewConversationDialog from './_components/NewConversationDialog';
import QueuesSheet from './_components/QueuesSheet';
import ConversationListV4 from './_components/ConversationListV4';
import ConversationThreadV4 from './_components/ConversationThreadV4';
import ContextSidebarV4 from './_components/ContextSidebarV4';
import { criarGuardaDeTroca } from './_components/trocaDeConversa';
import { pedidoDeNovaConversaNaUrl, tirarPedidoDeNovaConversaDaUrl } from './_components/novaConversaNaUrl';
import type {
  AccountItem,
  AssigneeItem,
  CaixaUnifConversation,
  CaixaUnifMessage,
  CaixaUnifStats,
  CaixaUnifStatus,
  CaixaUnifTab,
  CaixaUnifThread,
  CentrifugoConfig,
  ChannelCatalogItem,
  Paginated,
  QueueConfig,
  CustomerContext,
  UnhealthyChannel,
} from './_components/helpers';

// Recorte do shared `shell` só com as contagens do menu lateral. Inertia ≥3 faz
// deep-merge de chave pedida com ponto (core `mergeProps` → `nestedTopKeys`) e o
// servidor devolve SÓ `shell.sidebar_counts` (medido 2026-09-25) — o menu não é
// recalculado nem apagado. Sem isto o badge "Atendimento" só mudava com F5, porque
// toda recarga desta tela é parcial e `shell` nunca vinha junto.
const SIDEBAR_COUNTS = 'shell.sidebar_counts';

interface Props {
  /** D-14 perf: defer no backend — undefined até auto-fetch async resolver. */
  conversations?: Paginated<CaixaUnifConversation>;
  stats?: CaixaUnifStats;
  availableChannels?: ChannelCatalogItem[];
  availableAccounts?: AccountItem[];
  availableTags?: { id: number; slug: string; label: string; color: string }[];
  /** US-WA-302 — operadores atribuíveis (assignee picker da sidebar). */
  availableAssignees?: AssigneeItem[];
  /** US-WA-303 — templates ready do business (picker ⌘T do composer). */
  availableTemplates?: import('@/Pages/Whatsapp/_components/helpers').ReadyTemplate[];
  /** US-WA-301 (ADR 0267) — rows completas pro painel Filas (Sheet CRUD). */
  queuesAdmin?: import('./_components/helpers').QueueAdminItem[];
  canManageQueues?: boolean;
  /** `whatsapp.assign` — sem ela o responsável aparece, mas não dá para trocar. */
  canAssign?: boolean;

  businessId: number;
  /**
   * Wave 2 F1: `statusFilter` carrega valor de `tab` (CaixaUnifTab 7-valor) ou
   * CaixaUnifStatus legacy (4-valor). Backend mapeia ambos. Front trata como Tab.
   */
  statusFilter: CaixaUnifStatus | CaixaUnifTab;
  channelTypeFilter: string | null;
  // Wave 5 F1 — filtros power-user (sincronizam URL)
  within24h?: boolean | null;
  unlinked?: boolean;
  mediaInbound24h?: boolean;
  inboundAging?: '6h' | '12h' | '24h' | '48h' | '7d' | null;
  /** US-WA-323 — flag do disparo real da campanha (US-WA-322). */
  broadcastDisparoHabilitado?: boolean;
  orderBy?: 'last_message' | 'inbound' | 'espera';
  activeTagIds?: number[];
  accountFilter: number | null;
  queueFilter: string | null;
  q: string;
  thread: CaixaUnifThread | null;
  messages: CaixaUnifMessage[] | null;
  customerContext: CustomerContext | null;
  centrifugoConfig: CentrifugoConfig | null;
  /** US-WA-308 — canais ativos com sessão caída (banner "religar"). Eager. */
  unhealthyChannels?: UnhealthyChannel[];
  queues: Record<string, QueueConfig>;
  defaultQueue: string;
  // US-WA-335
  atendimento?: { ligados: string[]; assuntos: string[]; formularios: Record<string, string[]> };
  avisos?: Aviso[];
  minhaPresenca?: Presenca;
  digitando?: string[];
}

export default function CaixaUnificadaIndex({
  conversations, stats, availableChannels, availableAccounts, availableTags, availableAssignees, availableTemplates,
  queuesAdmin, canManageQueues, canAssign,
  businessId: _businessId,
  statusFilter, channelTypeFilter, accountFilter, queueFilter, q,
  thread, messages, customerContext, centrifugoConfig, unhealthyChannels,
  queues, defaultQueue: _defaultQueue,
  within24h, unlinked, mediaInbound24h, inboundAging, orderBy, activeTagIds, broadcastDisparoHabilitado = false,
  atendimento, avisos = [], minhaPresenca = { ausente: false, motivo: null }, digitando = [],
}: Props) {
  // US-WA-301 — painel Filas (Sheet in-place)
  const noMenu = useAbasNoShell(); // menu por ramo (ADR 0511)
  const [filasOpen, setFilasOpen] = useState(false);
  // US-WA-304 — drawer Canais e contas (Sheet in-place, charter §5)
  const [canaisOpen, setCanaisOpen] = useState(false);
  // US-WA-307 — dialog + Nova conversa. `?new=1` (botão "Nova conversa" do menu) já abre (UC-CXU-95).
  const [novaConvOpen, setNovaConvOpen] = useState(pedidoDeNovaConversaNaUrl);
  // US-WA-306 — broadcast fase 1 (pre-flight + draft; disparo é fase 2 ADR 0268)
  const [broadcastOpen, setBroadcastOpen] = useState(false);
  const [encerrarOpen, setEncerrarOpen] = useState(false);
  // Polish V2 §3 — cheat-sheet "?" de atalhos
  const [cheatOpen, setCheatOpen] = useState(false);
  // Guia (port inbox-cur) — troubleshooters + trilhas de onboarding
  const [guiaOpen, setGuiaOpen] = useState(false);
  // Polish V2 §5 — mobile tabs (<lg mostra 1 coluna por vez; desktop intacto)
  const [mobileView, setMobileView] = useState<MobileView>('list');
  // Contexto-drawer ([W] 2026-06-19): some a coluna fixa de Contexto; abre como drawer
  // lateral (overlay) por um botão na thread. Supersede o recolhível #2858.
  const [ctxDrawerOpen, setCtxDrawerOpen] = useState(false);
  // UC-CXU-24 — recarga de fundo (polling/Centrifugo) é assíncrona no Inertia 3 e,
  // por ser a mesma página, não é cancelada pela troca de conversa: chegava depois e
  // devolvia a tela à conversa anterior (medido em produção 2026-12-10). A guarda
  // cancela as recargas em voo ao trocar e segura novas até a troca terminar.
  const guardaTroca = useRef(criarGuardaDeTroca(router)).current;
  // Conversa clicada e ainda carregando: destaca na lista na hora, sem esperar o servidor.
  const [abrindoId, setAbrindoId] = useState<number | null>(null);

  // Centrifugo real-time (US-WA-068 anti-flash com preserveScroll + preserveState)
  useEffect(() => {
    if (!centrifugoConfig) return;

    const c = new Centrifuge(centrifugoConfig.wsUrl, { token: centrifugoConfig.token });

    // US-WA-069 — o servidor inscreve a conexão nos canais que o token lista (só os liberados
    // para este usuário). A tela não escolhe canal: escuta o que chegar na conexão.
    c.on('publication', (ctx: { data: Record<string, unknown> }) => {
      // UC-CXU-24 — troca de conversa em curso: a recarga voltaria com a URL antiga.
      if (!guardaTroca.podeRecarregar()) return;
      // US-WA-308 realtime — saúde de canal: o webhook publica `whatsmeow.*` em
      // `data.event` (mensagens usam `data.type`). Queda/volta de sessão recarrega
      // só a prop do banner "religar" (+ contas) — servidor segue source of truth,
      // sem duplicar a lógica de channel_health no client. (Phase B · Centrifugo ADR 0058.)
      const healthEvent = ctx.data?.event as string | undefined;
      if (
        healthEvent === 'whatsmeow.disconnected' ||
        healthEvent === 'whatsmeow.ban_detected' ||
        healthEvent === 'whatsmeow.paired'
      ) {
        router.reload({
          only: ['unhealthyChannels', 'availableAccounts'],
          preserveScroll: true,
          preserveState: true,
        });
        return;
      }

      const eventType = ctx.data?.type as string | undefined;
      if (eventType === 'aviso') {
        router.reload({ only: ['avisos'] });
        return;
      }
      if (eventType !== 'message.received' && eventType !== 'message.sent') return;
      const incomingConvId = ctx.data?.conversation_id as number | undefined;

      if (thread && incomingConvId === thread.id) {
        router.reload({
          only: ['messages', 'thread', 'conversations', 'stats', SIDEBAR_COUNTS],
          preserveScroll: true,
          preserveState: true,
        });
      } else {
        router.reload({
          only: ['conversations', 'stats', SIDEBAR_COUNTS],
          preserveScroll: true,
          preserveState: true,
        });
      }
    });

    c.connect();

    return () => {
      c.disconnect();
    };
  }, [centrifugoConfig?.token, centrifugoConfig?.wsUrl, thread?.id]);

  // Polling fallback 5s — defense in depth (US-WA-066)
  // SEMPRE roda em paralelo ao WSS; cliente real cancelou contrato por msg perdida.
  useEffect(() => {
    const interval = setInterval(() => {
      if (document.visibilityState !== 'visible') return;
      if (!guardaTroca.podeRecarregar()) return; // UC-CXU-24
      const only = thread
        ? ['messages', 'thread', 'digitando', 'conversations', 'stats', 'avisos', 'minhaPresenca', SIDEBAR_COUNTS]
        : ['conversations', 'stats', 'avisos', 'minhaPresenca', SIDEBAR_COUNTS];
      router.reload({ only, preserveScroll: true, preserveState: true });
    }, 5000);
    return () => clearInterval(interval);
  }, [thread?.id]);

  // Conversas abertas nesta sessão de lista: o servidor já zerou o unread delas,
  // mas a lista NÃO é rebuscada ao trocar thread (D-14). Sem isto o contador
  // ficava na tela até o próximo reload da lista ([W] 2026-09-25: "marca mas não
  // na hora"). Toda lista nova que chega do servidor é a verdade → limpa o override.
  const [abertasAgora, setAbertasAgora] = useState<ReadonlySet<number>>(() => new Set());
  useEffect(() => { setAbertasAgora(new Set()); }, [conversations]);
  const conversationsVisiveis = useMemo(() => {
    const pag = conversations as Paginated<CaixaUnifConversation> | undefined;
    if (!pag || abertasAgora.size === 0) return pag;
    return {
      ...pag,
      data: pag.data.map((c) => (abertasAgora.has(c.id) && c.unread_count > 0 ? { ...c, unread_count: 0 } : c)),
    };
  }, [conversations, abertasAgora]);

  function selectThread(id: number) {
    // Polish V2 §5 — no mobile, abrir conversa salta pra tab Thread
    setMobileView('thread');
    setAbertasAgora((prev) => new Set(prev).add(id));
    setAbrindoId(id);
    const troca = guardaTroca.iniciar();
    // Mesma estratégia perf do Inbox legacy: `conversations` NÃO precisa rebuscar
    // ao trocar thread — só thread+messages no `only:[]`.
    //
    // Filtros vêm da URL ATUAL, não das props: aba/filtro recarregam só
    // `conversations`+`stats`, então `statusFilter` e cia ficam congelados no valor
    // do carregamento inicial. Montar a query pelas props mandava `tab=all` e
    // descartava fila/24h/tags/ordem → abrir conversa em "Não lidas" perdia o
    // filtro ([W] 2026-09-25, reproduzido: ?tab=unread → ?tab=all&thread=561).
    const params = Object.fromEntries(new URLSearchParams(window.location.search));
    router.get(
      route('atendimento.caixa-unificada.index'),
      { ...params, thread: id },
      {
        preserveScroll: true,
        preserveState: true,
        // SIDEBAR_COUNTS: o servidor acabou de zerar o unread desta conversa →
        // o número "Atendimento" do menu lateral precisa baixar junto.
        only: ['thread', 'messages', 'digitando', 'customerContext', SIDEBAR_COUNTS],
        // onFinish roda também quando a visita é interrompida por outro clique:
        // só a troca mais recente libera a guarda e o destaque.
        onFinish: () => {
          guardaTroca.terminar(troca);
          setAbrindoId((atual) => (atual === id ? null : atual));
        },
      },
    );
  }

  function resolveThread() {
    if (!thread) return;
    if ((atendimento?.assuntos.length ?? 0) > 0) {
      setEncerrarOpen(true);
      return;
    }
    router.patch(
      route('atendimento.inbox.update_status', thread.id),
      { status: 'resolved' },
      {
        preserveScroll: true,
        preserveState: true,
        only: ['thread', 'conversations', 'stats'],
      },
    );
  }

  function setAwaitingHuman() {
    if (!thread) return;
    if (thread.status === 'awaiting_human' || thread.status === 'resolved') return;
    router.patch(
      route('atendimento.inbox.update_status', thread.id),
      { status: 'awaiting_human' },
      {
        preserveScroll: true,
        preserveState: true,
        only: ['thread', 'conversations', 'stats'],
      },
    );
  }

  // Wave 1 F1 paridade Inbox legacy — atalhos teclado J/K/E/A + "/" (ADR 0039 §2).
  // J/K navega lista · "/" foca busca · E resolve · A aguardando humano.
  // Filtra eventos em inputs/textareas/contentEditable e ignora com modifier keys.
  useEffect(() => {
    function handler(e: KeyboardEvent) {
      if (
        e.target instanceof HTMLInputElement ||
        e.target instanceof HTMLTextAreaElement ||
        (e.target instanceof HTMLElement && e.target.isContentEditable)
      ) return;
      if (e.metaKey || e.ctrlKey || e.altKey) return;

      if (e.key === '/') {
        e.preventDefault();
        const input = document.querySelector<HTMLInputElement>('[data-caixa-unif-search]');
        input?.focus();
        return;
      }

      const list = conversations?.data ?? [];

      if (e.key === 'j' || e.key === 'J') {
        if (list.length === 0) return;
        e.preventDefault();
        const idx = thread ? list.findIndex((c) => c.id === thread.id) : -1;
        const next = list[Math.min(idx + 1, list.length - 1)];
        if (next) selectThread(next.id);
        return;
      }
      if (e.key === 'k' || e.key === 'K') {
        if (list.length === 0) return;
        e.preventDefault();
        const idx = thread ? list.findIndex((c) => c.id === thread.id) : -1;
        const prev = list[Math.max(idx - 1, 0)];
        if (prev) selectThread(prev.id);
        return;
      }
      if (e.key === 'e' || e.key === 'E') {
        if (!thread || thread.status === 'resolved') return;
        e.preventDefault();
        resolveThread();
        return;
      }
      if (e.key === 'a' || e.key === 'A') {
        e.preventDefault();
        setAwaitingHuman();
        return;
      }
      // Polish V2 §3 — "?" abre/fecha o guia de atalhos
      if (e.key === '?') {
        e.preventDefault();
        setCheatOpen(v => !v);
        return;
      }
    }
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [thread?.id, thread?.status, conversations?.data]);

  // Header sub: "3 contas ativas · 5 filas · 8 abertas · 1 não lidas"
  const headerSub = stats
    ? [
        `${stats.active_accounts} ${stats.active_accounts === 1 ? 'conta ativa' : 'contas ativas'}`,
        `${stats.queues_count} ${stats.queues_count === 1 ? 'fila' : 'filas'}`,
        `${stats.abertas} ${stats.abertas === 1 ? 'aberta' : 'abertas'}`,
        ...(stats.unread > 0 ? [`${stats.unread} ${stats.unread === 1 ? 'não lida' : 'não lidas'}`] : []),
      ].join(' · ')
    : 'Carregando…';

  return (
    <div className="flex flex-col flex-1 min-h-0 gap-1" data-testid="caixa-unif-page">
      <Head title="Atendimento" />

      {/* Header da página */}
      <div data-ponta-a-ponta className={cn('flex flex-col gap-2 shrink-0 md:flex-row md:items-center md:justify-between md:gap-3', noMenu ? 'px-4 pt-4 md:px-6 md:pt-6' : 'px-3 md:px-1')} data-contract="atend-header">
        {/* Sem ícone-caixa — canon Cowork `os-page-h-l` é só título + subtítulo. */}
        <div className="flex items-center gap-2 min-w-0 flex-wrap">
          <div className="min-w-0">
            {/* Título 22px pelo token do DS (`--fs-7`) — decisão [W] D-PH-0923 (2026-09-23),
                playbook PageHeader/06; medido 14px × 22px no protótipo em 2026-09-08
                (CaixaUnificadaV4-visual-comparison.md, D4 DIVERGE). Tracking -0.015em vem
                da mesma âncora (`styles.css` `.os-page-h-l h1`). Não adota o
                `<PageHeader>` canon: ele traz `pt-6 px-6 pb-3.5` + `min-h-[60px]` + borda,
                o que mudaria a altura do header de uma tela de altura fixa (3 colunas). */}
            <h1 className="font-semibold text-[length:var(--fs-7)] tracking-[-0.015em] leading-tight truncate"><TituloDoMenu title="Atendimento" /></h1>
            <p className="text-[12.5px] text-muted-foreground truncate">
              {headerSub}
            </p>
          </div>
        </div>

        {/* Topnav direita: 5 ações (Templates funcional, 3 placeholders TODO US-WA-XXX) */}
        <div className="flex items-center gap-1.5 flex-wrap">
          <AvisosEPresenca avisos={avisos} presenca={minhaPresenca} onAbrir={selectThread} />
          {canManageQueues && (
            <a href={route('atendimento.painel.index')} className="inline-flex items-center px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors" data-testid="caixa-unif-topnav-painel">
              Painel
            </a>
          )}
          {/* Templates — dropdown que agrupa Jana + HSM (rotas existentes) */}
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <button
                type="button"
                className="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors"
                title="Templates Jana + HSM Meta"
                data-testid="caixa-unif-topnav-templates"
              >
                Templates
                <ChevronDown size={12} aria-hidden />
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
              <DropdownMenuLabel className="text-[10.5px] uppercase tracking-wide text-muted-foreground">
                Bibliotecas de templates
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem asChild>
                <a
                  href="/atendimento/canais/jana-templates"
                  className="flex items-center gap-2 cursor-pointer"
                  data-testid="caixa-unif-topnav-templates-jana"
                >
                  <Sparkles size={14} className="text-primary" aria-hidden />
                  <div className="flex flex-col">
                    <span className="text-[12px] font-medium">Templates Jana</span>
                    <span className="text-[10.5px] text-muted-foreground">Prompts internos IA</span>
                  </div>
                </a>
              </DropdownMenuItem>
              <DropdownMenuItem asChild>
                <a
                  href="/whatsapp/templates"
                  className="flex items-center gap-2 cursor-pointer"
                  data-testid="caixa-unif-topnav-templates-hsm"
                >
                  <MessageSquareText size={14} className="text-success" aria-hidden />
                  <div className="flex flex-col">
                    <span className="text-[12px] font-medium">Templates HSM</span>
                    <span className="text-[10.5px] text-muted-foreground">Meta-aprovados (fora 24h)</span>
                  </div>
                </a>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
          {/* US-WA-301 (ADR 0267) — painel Filas (Sheet CRUD, DB whatsapp_queues) */}
          <button
            type="button"
            onClick={() => setFilasOpen(true)}
            className="inline-flex items-center px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors"
            title="Configurar filas de atendimento"
            data-testid="caixa-unif-topnav-filas"
          >
            Filas
          </button>
          {/* US-WA-304 — vira drawer in-place (Sheet); página completa fica no link
              "Gerenciar" dentro do drawer */}
          <button
            type="button"
            onClick={() => setCanaisOpen(true)}
            className="inline-flex items-center px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors"
            title="Canais e contas (drawer)"
            data-testid="caixa-unif-topnav-canais"
          >
            Canais
          </button>
          {/* US-WA-306 — fase 1: pre-flight + rascunho (disparo = fase 2 ADR 0268) */}
          <button
            type="button"
            onClick={() => setBroadcastOpen(true)}
            className="inline-flex items-center px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors"
            title="Broadcast cross-canal — audiência + rascunho (disparo na fase 2)"
            data-testid="caixa-unif-topnav-broadcast"
          >
            Broadcast
          </button>
          {/* Guia (port inbox-cur) — troubleshooters + trilhas de onboarding */}
          <button
            type="button"
            onClick={() => setGuiaOpen(true)}
            className="inline-flex items-center px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors"
            title="Guia — diagnóstico guiado de atendimento + trilhas de onboarding"
            data-testid="caixa-unif-topnav-guia"
          >
            Guia
          </button>
          {/* US-WA-307 — abre dialog (find-or-create + thread aberta) */}
          <button
            type="button"
            onClick={() => setNovaConvOpen(true)}
            className="inline-flex items-center px-3 py-1.5 text-[11.5px] font-semibold bg-primary text-primary-foreground rounded hover:bg-primary/90 transition-colors"
            title="Iniciar nova conversa"
            data-testid="caixa-unif-topnav-nova"
          >
            + Nova conversa
          </button>
        </div>
      </div>

      {/* Polish V2 §5 — tabs mobile (abaixo de lg; desktop 3-col intacto) */}
      <InboxMobileTabs
        view={mobileView}
        onChange={(v) => { if (v === 'context') { setCtxDrawerOpen(true); } else { setMobileView(v); } }}
        hasThread={thread !== null}
        unread={stats?.unread ?? 0}
      />

      {/* Shell 2-col ([W] 2026-06-19) — Contexto saiu da grade fixa e virou drawer */}
      <div className="flex-1 grid grid-cols-1 lg:grid-cols-[320px_1fr] gap-0 min-h-0 overflow-hidden border rounded-md">
        {/* Lista esquerda — no mobile só aparece na tab Conversas */}
        <div className={mobileView === 'list' ? 'min-h-0 h-full' : 'min-h-0 h-full hidden lg:block'}>
        <Deferred
          data={['conversations', 'stats']}
          fallback={(
            <Card className="h-full flex flex-col rounded-none border-r border-l-0 border-y-0">
              <div className="border-b p-3 flex items-center gap-2">
                <div className="h-6 w-32 bg-muted/40 rounded animate-pulse" />
              </div>
              <div className="flex-1 p-2 space-y-2 overflow-hidden">
                {Array.from({ length: 8 }).map((_, i) => (
                  <div key={i} className="flex gap-2 items-center p-2">
                    <div className="h-9 w-9 rounded-full bg-muted/40 animate-pulse shrink-0" />
                    <div className="flex-1 space-y-1.5">
                      <div className="h-3 w-3/4 bg-muted/40 rounded animate-pulse" />
                      <div className="h-2 w-1/2 bg-muted/30 rounded animate-pulse" />
                    </div>
                  </div>
                ))}
                <div className="flex items-center justify-center pt-4 text-muted-foreground text-xs">
                  <Loader2 size={14} className="animate-spin mr-2" aria-hidden />
                  Carregando conversas…
                </div>
              </div>
            </Card>
          )}
        >
          <ConversationListV4
            conversations={conversationsVisiveis as Paginated<CaixaUnifConversation>}
            channels={availableChannels ?? []}
            accounts={availableAccounts ?? []}
            channelTypeFilter={channelTypeFilter}
            accountFilter={accountFilter}
            queues={queues}
            queueFilter={queueFilter}
            stats={stats ?? null}
            selectedId={abrindoId ?? thread?.id ?? null}
            status={statusFilter}
            q={q}
            onSelect={selectThread}
            within24h={within24h}
            unlinked={unlinked}
            mediaInbound24h={mediaInbound24h}
            inboundAging={inboundAging}
            orderBy={orderBy}
            availableTags={availableTags ?? []}
            activeTagIds={activeTagIds ?? []}
            unhealthyChannels={unhealthyChannels ?? []}
            canManageChannels={canManageQueues ?? false}
          />
        </Deferred>
        </div>

        {/* Thread central — no mobile só aparece na tab Thread */}
        <div className={mobileView === 'thread' ? 'min-w-0 min-h-0' : 'min-w-0 min-h-0 hidden lg:block'}>
          {thread && messages !== null ? (
            <ConversationThreadV4
              thread={thread}
              messages={messages}
              channels={availableChannels ?? []}
              onResolve={resolveThread}
              onOpenContext={() => setCtxDrawerOpen(true)}
              templates={availableTemplates ?? []}
              digitando={digitando}
              ligados={atendimento?.ligados ?? []}
            />
          ) : (
            <div className="h-full flex items-center justify-center bg-muted/15">
              <EmptyState
                icon="message-circle"
                variant="default"
                title="Selecione uma conversa"
                description={
                  conversations
                    ? `${conversations.total} ${conversations.total === 1 ? 'conversa' : 'conversas'} na caixa.`
                    : 'Carregando caixa unificada…'
                }
              />
            </div>
          )}
        </div>

        {/* Sidebar direita — só quando thread aberta */}
        {/* US-WA-301 — painel Filas (Sheet CRUD whatsapp_queues) */}
        <QueuesSheet
          open={filasOpen}
          onOpenChange={setFilasOpen}
          queues={queuesAdmin ?? []}
          availableTags={availableTags ?? []}
          canManage={canManageQueues ?? false}
          equipe={availableAssignees ?? []}
        />

        {/* US-WA-304 — drawer Canais e contas (reusa payloads já carregados) */}
        <ChannelsDrawer
          open={canaisOpen}
          onOpenChange={setCanaisOpen}
          channels={availableChannels ?? []}
          accounts={availableAccounts ?? []}
          canManageChannels={canManageQueues ?? false}
        />

        {/* US-WA-307 — + Nova conversa (find-or-create + abre thread) */}
        <NewConversationDialog
          open={novaConvOpen}
          onOpenChange={(aberto) => {
            setNovaConvOpen(aberto);
            // Fechou: recarregar a página não deve reabrir o diálogo.
            if (!aberto) tirarPedidoDeNovaConversaDaUrl();
          }}
          accounts={availableAccounts ?? []}
        />

        {/* US-WA-306 — broadcast fase 1 (ADR 0268) */}
        <BroadcastSheet
          open={broadcastOpen}
          onOpenChange={setBroadcastOpen}
          accounts={availableAccounts ?? []}
          templates={availableTemplates ?? []}
          disparoHabilitado={broadcastDisparoHabilitado}
        />

      </div>

      {/* Contexto-drawer ([W] 2026-06-19): some a coluna fixa; abre como overlay lateral
          (botão "Contexto" na thread / tab mobile). ContextSidebarV4 renderiza dentro,
          com open=true (cheio) e o ✕/recolher fechando o drawer. */}
      {thread && ctxDrawerOpen && (
        <>
          <div
            className="fixed inset-0 z-40 bg-black/40"
            onClick={() => setCtxDrawerOpen(false)}
            aria-hidden
          />
          <div
            className="fixed top-0 right-0 bottom-0 z-50 w-[400px] max-w-[92vw] flex flex-col min-h-0 bg-card border-l shadow-xl"
            role="dialog"
            aria-label="Contexto da conversa"
            data-testid="caixa-unif-ctx-drawer"
          >
            <Deferred data="availableChannels" fallback={null}>
              <ContextSidebarV4
                thread={thread}
                customerContext={customerContext}
                channels={availableChannels ?? []}
                queues={queues}
                availableTags={availableTags ?? []}
                availableAssignees={availableAssignees ?? []}
                canAssign={canAssign ?? false}
                open={true}
                onToggle={() => setCtxDrawerOpen(false)}
                onAbrir={selectThread}
                podeApagar={canManageQueues ?? false}
              />
            </Deferred>
          </div>
        </>
      )}

      {thread && encerrarOpen && (
        <EncerrarDialog
          key={thread.id}
          conversaId={thread.id}
          open
          onOpenChange={setEncerrarOpen}
          assuntos={atendimento?.assuntos ?? []}
          formularios={atendimento?.formularios ?? {}}
        />
      )}

      {/* Polish V2 §3 — cheat-sheet de atalhos ("?") */}
      <InboxCheatSheet open={cheatOpen} onOpenChange={setCheatOpen} />
      {/* Guia (port inbox-cur) — troubleshooters + trilhas */}
      <InboxGuiaDialog open={guiaOpen} onOpenChange={setGuiaOpen} />
    </div>
  );
}

CaixaUnificadaIndex.layout = (page: React.ReactElement) => <AppShellV2 hideTopbar>{page}</AppShellV2>;
