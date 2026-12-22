// @memcofre
//   modulo: Cockpit (shared)
//   adrs: UI-0008 (cockpit como layout-mae)
//   nota: tipos + helpers + LS keys compartilhados entre Layouts/AppShellV2 e
//         Components/cockpit/*. Single source of truth pra dados do cockpit.

// ── tipos ───────────────────────────────────────────────────────────────

export interface ConversaResumo {
  id: string;
  titulo: string;
  unread?: number;
  origem?: string | null;
  /** 'ativa' | 'arquivada' — filtro Todas|Arquivadas do Chat da Jana. */
  status?: string | null;
  ativa?: boolean;
  /**
   * Resumo de UMA linha da ultima mensagem da conversa (90 chars, reticencia).
   * Vem de `ChatController::resumirParaPreview` sobre `jana_mensagens`, NAO de
   * coluna de `jana_conversas` — provado por UC-JCHAT-12.
   */
  preview?: string | null;
  /**
   * ISO-8601 da ultima mensagem. CRU de proposito: formatar no servidor
   * herdaria o shift +3h que `format_date` aplica pra cliente legado (ADR 0066)
   * e o card mostraria hora errada. Quem formata e o browser, que sabe o fuso.
   */
  ultima_em?: string | null;
}

export interface Rotina {
  id: string;
  titulo: string;
  frequencia: string;
}

export interface AvatarRef {
  iniciais: string;
  gradId: number;
}

export interface Mensagem {
  id: number;
  autor: 'me' | 'them';
  texto: string;
  hora: string;
  dia?: string;
  lida?: boolean;
  whoAvatar?: AvatarRef;
  whoNome?: string;
}

export interface OsContext {
  numero: string;
  cliente: string;
  estagio: string;
  prazo: string;
}

export interface FinContext {
  saldo: string;
  boletos: string;
}

export interface HistoricoEvent {
  quando: string;
  quem: string;
  oque: string;
}

export interface AnexoFile {
  nome: string;
  tamanho: string;
}

export interface ConversaFoco {
  id: string;
  titulo: string;
  tipo: string;
  online?: boolean;
  avatar?: AvatarRef;
  cliente?: {
    nome: string;
    telefone: string;
    ultimoContato: string;
  };
  os?: OsContext;
  financeiro?: FinContext;
  historico?: HistoricoEvent[];
  anexos?: AnexoFile[];
  mensagens: Mensagem[];
}

export interface BusinessOpt {
  id: number;
  nome: string;
  iniciais: string;
  ativa: boolean;
  /** Profissional vinculado a outra associação: POST aqui troca a empresa ativa (ADR 0472). */
  trocaUrl?: string | null;
}

// MenuItem do shell global (vem via Inertia shared props)
export interface ShellMenuItem {
  label: string;
  href?: string;
  icon?: string;
  inertia?: boolean;
  /**
   * Grupo sidebar declarado pelo DataController do módulo (data['group']).
   * Quando presente, findGroupKey usa este valor em vez de match por label —
   * permite que o módulo declare seu grupo sem hardcode no frontend.
   * Valores canon: office | oficina-auto | fin | estoque | fiscal | rh |
   *                conhecimento | dashboard | jana | governanca | plataforma
   */
  group?: string;
  /**
   * Atalho de teclado declarado pelo DataController do módulo (ADR 0180
   * Fase 4). Formato validado no backend por `App\Sidebar\SidebarMenuItem`:
   * `G X` ou `G X Y`. Chega ao React via pass-through do `LegacyMenuAdapter`.
   * Consumido por `useSidebarShortcut` (índice + listener) e pelo slot
   * `.sb-item-end` do `SidebarMenuItem` (dica visual no hover/foco).
   */
  shortcut?: string;
  /**
   * Sub-telas do item ("ghosts"), declaradas pelo DataController do módulo
   * (ADR 0180 Fase 4) e repassadas pelo `LegacyMenuAdapter`. O protótipo Cowork
   * as renderiza no SIDEBAR, sob o item ATIVO, com teto de 5 + "⋯ mais N", e usa
   * o total como contador no slot direito do item.
   * Ver ADR UI-0028 (protótipo soberano na FORMA).
   */
  ghosts?: Array<{ key?: string; label: string; href: string; icon?: string }>;
  children?: ShellMenuItem[];
}

// Bundle de props "shell" pra paginas que usam AppShellV2
export interface CockpitShellProps {
  business: { nome: string; opcoes: BusinessOpt[] };
  user: {
    nome: string;
    nomeCurto: string;
    email: string;
    cargo: string;
    iniciais: string;
  };
  conversas: {
    fixadas: ConversaResumo[];
    rotinas: Rotina[];
    recentes: ConversaResumo[];
  };
}

// ── Vibes ───────────────────────────────────────────────────────────────

export type Vibe = 'workspace' | 'daylight' | 'focus';

export const VIBES: Array<{ id: Vibe; label: string }> = [
  { id: 'workspace', label: 'workspace' },
  { id: 'daylight', label: 'daylight' },
  { id: 'focus', label: 'focus' },
];

// ── Tabs do chat (tipos de conversa) ────────────────────────────────────

export const CHAT_TABS: Array<{ id: string; label: string }> = [
  { id: 'todos', label: 'Todos' },
  { id: 'os', label: 'OS' },
  { id: 'equipe', label: 'Equipe' },
  { id: 'clientes', label: 'Clientes' },
];

// ── localStorage keys (oimpresso.cockpit.*) ─────────────────────────────

export const LS = {
  TAB: 'oimpresso.cockpit.sidebar.tab',
  CHAT_TAB: 'oimpresso.cockpit.chat.tab',
  LINKED: 'oimpresso.cockpit.linked.collapsed',
  CONV: 'oimpresso.cockpit.conv',
  TW_VIBE: 'oimpresso.cockpit.tweaks.vibe',
  TW_DENSITY: 'oimpresso.cockpit.tweaks.density',
  TW_OPEN: 'oimpresso.cockpit.tweaks.open',
  SUPER_EXPANDED: 'oimpresso.cockpit.superadmin.expanded',
  SB_MODE: 'oimpresso.sb.mode',
} as const;

// O 3º modo (`hidden`, sidebar fora do grid + alça de reabrir) vem do protótipo
// Cowork (`prototipo-ui/cowork/Wagner/app.jsx:574` filtra a mesma lista de 3). Ao contrário
// de `rail`, ele NUNCA é automático: o auto-rail da ADR UI-0030 só decide entre
// `rail` e `expanded` — `hidden` é escolha manual (⌘⇧\ ou a alça), e só por isso
// pode desaparecer com o menu sem prender ninguém fora de uma janela estreita.
export type SidebarMode = 'expanded' | 'rail' | 'hidden';

// ── Auto-rail responsivo (ADR UI-0030) ─────────────────────────────────────
// Até esta largura o shell NASCE em rail (56px) em vez de expandido (260px),
// como o shell do protótipo Cowork (`prototipo-ui/cowork/Wagner/app.jsx`).
//
// Por que 1280 INCLUSIVE, se o protótipo usa `innerWidth < 1280` (rail só a
// partir de 1279)? Medido no espelho em 2026-09-02 (tabela na ADR UI-0030):
// a `cockpit.css` já trata `@media (max-width: 1280px)` como a banda estreita
// do shell — é onde o painel Linked colapsa pra 0. Dois limiares de "estreito"
// no mesmo shell (≤1280 pro painel, ≤1279 pro rail) seria drift; 1280 é a
// largura do monitor do [W], e é justamente o caso que motivou o pedido.
export const AUTO_RAIL_MAX_W = 1280;
export const AUTO_RAIL_MQ = `(max-width: ${AUTO_RAIL_MAX_W}px)`;

// Hue OKLCH por grupo (espelha GROUP_META do prototipo Cowork
// _cowork-export-2026-05-15/data.jsx). Aplicado via CSS var --gh nos
// elementos sb-group (dot + label) e sb-rail-group (tooltip + ícone).
//
// Sidebar v3 (ADR 0180, 2026-05-21): 8 keys canon (3 topo + 5 grupos).
// Keys v2 preservadas durante migração faseada — Sidebar.tsx normaliza
// via LEGACY_GROUP_MAP, mas alguns callers leem hue direto pela key
// declarada. Cleanup das keys v2 vai na Fase 9.
export const SIDEBAR_GROUP_HUE: Record<string, number> = {
  // ── Topo v3 (3 fixos) — cores brand fixas ──
  ia: 215,           // azul brand — calma/inteligência
  atendimento: 30,   // laranja — acolhedor
  equipe: 275,       // roxo — colaboração

  // ── 8 grupos canon Wagner 2026-05-22 — ESCALA CANON espaçada no círculo
  //     cromático pra distinção visual ≥25° entre cada grupo. Ordem semântica:
  //     vermelho (energia) → âmbar (vendas) → verde (dinheiro) → ciano (técnico)
  //     → azul (dados) → índigo (sistema) → magenta (organização).
  producao: 8,       // vermelho — energia/atividade intensa (fábrica/OS)
  comercial: 55,     // âmbar/ouro — dinheiro/vendas
  pessoas: 88,       // verde-limão — calor humano/crescimento (RH)
  financas: 145,     // verde — dinheiro/finance
  fiscal: 175,       // turquesa — oficial/técnico (NF-e/SPED)
  cadastro: 202,     // ciano — dados/registro
  sistema: 245,      // índigo — autoridade/configuração
  estoque: 315,      // magenta — organização/inventory
  // ADR 0462 ([W] 2026-12-01): grupos de vertical, nos vãos livres do círculo.
  saude: 340,        // rosa — cuidado/clínica
  rede: 115,         // verde-oliva — rede de associações e captação
  // ADR 0468 D3: JURÍDICO do escritório. Mesmo hue de REDE: os dois nunca aparecem na mesma empresa.
  juridico: 115,
  // [W] 2026-12-22: RESTAURANTE. Mesmo laranja do atalho Atendimento, que não é grupo.
  restaurante: 30,

  // ── Legacy v2 aliases (preservadas durante migração — removíveis na F9) ──
  vender: 55,        // → comercial
  operar: 8,         // → producao

  // ── Legacy v2 (preservadas durante migração faseada — removidas na F9) ──
  office: 60,             // → vender
  oficina: 350,           // → operar
  'fin-op': 145,          // → financas
  'fin-analise': 155,     // → financas
  'fin-config': 135,      // → financas
  fin: 145,               // → financas
  estoque: 350,           // → operar
  fiscal: 145,            // → financas (era 200, conflitava com sistema)
  rh: 295,                // → pessoas
  conhecimento: 220,      // → ia
  rel: 220,               // → ia
  governanca: 200,        // → sistema (era 270, conflitava com equipe)
  // `plataforma: 200` REMOVIDO em 2026-09-08. Era alias v2 de um grupo que
  // apontava pra `sistema`; desde que PLATAFORMA virou grupo CANON (Sidebar.tsx),
  // esta linha deixaria de ser alias e passaria a COLORIR o cabeçalho de ciano —
  // enquanto o design declara `hue: null` pra ele ("PLATAFORMA é neutro (sem
  // hue)", GROUP_META em prototipo-ui/cowork/Wagner/data.jsx). Ausência aqui é o que
  // deixa `hue === undefined` e o grupo neutro, mesmo caminho do `mais`.
  // Pego pelo render em `tests/js/sidebar-plataforma-forja.test.tsx`, não por
  // leitura: o ícone saía com `color: oklch(0.65 0.15 200)`.
};

// ── helpers ─────────────────────────────────────────────────────────────

// Gradiente determinístico por id (mesma empresa = mesma cor)
export function gradientFor(id: number): string {
  const hue = (id * 47) % 360;
  return `linear-gradient(135deg, oklch(0.55 0.15 ${hue}), oklch(0.65 0.15 ${(hue + 60) % 360}))`;
}

/**
 * Instante da ultima mensagem em rotulo curto, como a ancora (`t.quando`).
 *
 * Formatado AQUI e nao no servidor de proposito: `ChatController` manda
 * `ultima_em` em ISO-8601 cru porque formatar la herdaria o shift +3h que
 * `format_date` aplica pra cliente legado (ADR 0066) — o card mostraria hora
 * errada pra quem cair naquele caminho. O browser sabe o fuso e o locale.
 *
 * Escala da ancora: hoje -> "09:38" · ontem -> "ontem" · dentro da semana ->
 * dia curto ("ter") · mais velho -> "05/mai". Devolve null quando nao ha dado,
 * e o card simplesmente nao desenha a linha — nao inventa "agora".
 */
export function rotuloQuando(iso?: string | null, agora: Date = new Date()): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;

  const dia = (x: Date) => Math.floor((x.getTime() - x.getTimezoneOffset() * 60000) / 86400000);
  const delta = dia(agora) - dia(d);

  if (delta <= 0) return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  if (delta === 1) return 'ontem';
  if (delta < 7) return d.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '');
  // Montado a mao: `toLocaleDateString('pt-BR', {day, month:'short'})` devolve
  // "05 de mai." — MEDIDO — e a ancora escreve "05/mai". Formato longo num
  // rotulo de 10.5px estouraria a linha do titulo.
  const dd = String(d.getDate()).padStart(2, '0');
  const mes = d.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '');
  return `${dd}/${mes}`;
}

// Wagner 2026-05-22 REVIVED: cascata "Superadmin" do user dropdown footer
// RESTAURADA. Admin de plataforma (Módulos/Backup/CMS/Conector/Office Impresso/
// Personalizar) sai do menu principal e vai pra cascade no rodapé esquerdo
// (avatar user). Mantém menu principal limpo + agrupa admin onde faz sentido.
//
// Histórico:
// - 2026-04-27: SUPERADMIN_LABELS criado pra filtrar items pro user dropdown
// - 2026-05-10: Wagner removeu (admin de plataforma virou grupo PLATAFORMA)
// - 2026-05-22: Wagner reviveu (sidebar v3 — admin volta pra cascade rodapé)
//
// - 2026-12-22: com o item "Super Admin" no menu, entram no grupo PLATAFORMA
//   (ver `abrirSuperadmin`); a cascade segue só pra quem não tem esse item.
//
// SidebarMenu.principais exclui esses labels do menu principal, menos os que
// `abrirSuperadmin` pôs em PLATAFORMA. SidebarUserMenu renderiza cascade lateral.
export const SUPERADMIN_LABELS = new Set<string>([
  'Módulos', 'Modulos', 'Manage Modules',
  'Backup',
  'CMS', 'Cms',
  'Conector', 'Connector',
  'Office Impresso', 'Officeimpresso',
  'Personalizar',
]);

export function isSuperadminMenu(label: string): boolean {
  return SUPERADMIN_LABELS.has(label.trim());
}

/** Ordem do grupo PLATAFORMA para o superadmin: as telas do módulo na ordem das abas
 *  (`ghosts` do DataController), depois os itens de admin que não são aba. */
const ORDEM_ADMIN = ['Backup', 'CMS', 'Conector', 'Office Impresso'];

const semLink = (href?: string) => !href || /^\/?#$/.test(href);

/**
 * Item que é dropdown no backend chega sem link próprio — o Conector publica
 * `Menu::dropdown` com um filho (Clientes) e saía com `href="/#"` (medido em produção
 * 2026-11-19). Com um filho, a linha leva ao filho e mantém o rótulo do pai; com
 * vários, cada filho vira uma linha "Pai · Filho". As sub-telas (`ghosts`) ficam.
 */
function linhasDoItem(item: ShellMenuItem): ShellMenuItem[] {
  const filhos = (item.children ?? []).filter((c) => !semLink(c.href));
  if (!semLink(item.href) || filhos.length === 0) return [{ ...item, children: undefined }];
  const [unico] = filhos;
  if (filhos.length === 1 && unico) return [{ ...item, href: unico.href, children: undefined }];
  return filhos.map((c) => ({ ...c, label: `${item.label} · ${c.label}`, children: undefined }));
}

/**
 * [W] 2026-12-22: "o submenu Super admin não preciso mais? os itens podem ficar no nível
 * primário" + "Visão geral deve ir para primeiro item". O item "Super Admin" some e cada
 * tela dele vira um item do grupo PLATAFORMA, junto com os itens de admin (Módulos,
 * Backup, CMS...). Uma linha por tela: item de admin que já é aba não se repete.
 * Substitui o aninhamento de 2026-11-19.
 *
 * As abas das telas (`SuperadminTabs`) leem o `shell.menu` cru, então não mudam.
 *
 * Só vale quando o item "Super Admin" existe no menu (o backend publica com o gate
 * `can('superadmin')`). Sem ele, os itens de admin seguem pra cascata do avatar —
 * nada some para quem não tem o item.
 */
export function abrirSuperadmin(menu: ShellMenuItem[]): {
  menu: ShellMenuItem[];
  avulsos: ShellMenuItem[];
} {
  const pai = menu.find((i) => /^super\s?admin$/i.test(i.label.trim()));
  const admin = menu.filter((i) => isSuperadminMenu(i.label));
  if (!pai) return { menu, avulsos: admin };

  const telas: ShellMenuItem[] = pai.ghosts?.length
    ? pai.ghosts.map(({ label, href }) => ({ label, href }))
    : [{ label: pai.label, href: pai.href }];
  const pos = (i: ShellMenuItem) => {
    const n = ORDEM_ADMIN.indexOf(i.label.trim());
    return n < 0 ? ORDEM_ADMIN.length : n;
  };
  const caminho = (href?: string) => (href ? new URL(href, 'http://x').pathname : '');
  // A aba pode ser também item de admin (Módulos, Backup): fica a linha da aba.
  const extras = [...admin]
    .sort((a, b) => pos(a) - pos(b))
    .flatMap(linhasDoItem)
    .filter((l) => !telas.some((t) => caminho(t.href) === caminho(l.href)));
  const linhas = [...telas, ...extras].map((l) => ({ ...l, group: 'plataforma' }));

  return {
    // No lugar do pai; quem põe as linhas à frente de Forja e Plataforma é a `ordem` do grupo.
    menu: menu.filter((i) => !isSuperadminMenu(i.label)).flatMap((i) => (i === pai ? linhas : [i])),
    avulsos: [],
  };
}

// Items que vão pro user dropdown footer (botão de avatar/usuário no rodapé)
// em vez de aparecerem no menu principal — Wagner 2026-05-05.
// Mantém shell.menu canônico (LegacyMenuAdapter); o SidebarMenu filtra
// e o SidebarUserMenu renderiza dentro do dropdown.
// [W] 2026-11-04: Configurações e Gerenciamento de usuários saíram daqui e foram
// pro grupo SISTEMA da sidebar ("ficou muito escondido" no menu do avatar). Ver
// SIDEBAR_GROUPS.sistema. A lista fica vazia, e o mecanismo, pronto pra reuso.
export const USER_MENU_LABELS = new Set<string>([]);

export function isUserMenuItem(label: string): boolean {
  return USER_MENU_LABELS.has(label.trim());
}
