// @memcofre
//   modulo: Cockpit (Sidebar)
//   adrs: UI-0008 (cockpit como layout-mae), UI-0011 (sidebar single-pane)
//   nota: sidebar single-pane (260px). Toggle Chat/Menu REMOVIDO em 2026-05-05.
//         Conteúdo: CompanyPicker (topo) + SidebarMenu (corpo) + SidebarFooter
//         com user dropdown + Superadmin accordion (rodapé). SidebarChat e
//         SidebarTabs removidos — conv switcher migrou pra Pages/Copiloto/Chat.tsx.

import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
  ArrowRightLeft, Banknote, BarChart3, Bell, BookOpen, Bot, Box, Calculator, Calendar,
  Check, ChevronDown, ChevronRight, ChevronUp, ClipboardList, Clock, CreditCard,
  Archive, Car, Factory, FileSearch, FileSpreadsheet, FileText, Folder, FolderKanban, HandCoins, Hash, Home, Inbox, Keyboard, LifeBuoy, LogOut,
  Globe, HeartPulse, LayoutGrid, List, Network, MessageCircle, Moon, Pencil, Phone, Plus, Printer, Scale, Send, Truck, Upload, Package, PackageCheck, Palette, Plug, Receipt,
  RefreshCw, Rocket, Search, Settings, Sheet, ShieldAlert, ShieldCheck, ShoppingCart, Sun,
  TrendingUp, UserCog, Users, Utensils, User, Vault, Wallet, Wrench,
  Apple, Brain, ChartColumn, CircleDollarSign, Coins, Dumbbell, FlaskConical, FolderOpen, Gavel, Hand,
  HandHeart, HeartHandshake, Landmark, LayoutDashboard, ListOrdered, PersonStanding, PiggyBank, Route,
  Signature, Stethoscope, UsersRound, ContactRound, ClipboardCheck, IdCard, ListChecks,
  type LucideIcon,
} from 'lucide-react';

import { useTheme } from '@/Hooks/useTheme';
import { VIBES, type Vibe } from './shared';
import { construirIndiceAtalhos } from './useSidebarShortcut';

/**
 * Sidebar counts reais (US-WA-083) — vem de
 * `HandleInertiaRequests::sidebarCounts()` via shared prop
 * `shell.sidebar_counts`. Pode ser null se módulo desinstalado ou page
 * não pediu lazy.
 */
interface SidebarCountsShared {
  atendimento: number;
  tarefas: number;
  chat: number;
  /** Decisões esperando o dono (motor). Ausente ou 0 = sem número. */
  jana?: number;
}

/**
 * Sidebar shortcuts visibility (Wagner 2026-05-18) — vem de
 * `HandleInertiaRequests::sidebarShortcuts()` via shared prop
 * `shell.shortcuts`. Cliente sem o módulo → flag false → shortcut some
 * do topo da sidebar (regra "cliente não quer módulo → some do menu").
 *
 * Espelha o padrão Cockpit (`prototipo-ui/_cowork-export-2026-05-15/`):
 *  - IA (Jana) substitui label "Chat"
 *  - Tarefas universal (MCP)
 *  - Atendimento condicional ao módulo Whatsapp instalado
 *
 * Equipe (Slack interno) entra como shortcut quando `Modules/Equipe`
 * for criado em PR separado.
 */
interface SidebarShortcutsShared {
  ia: boolean;
  tarefas: boolean;
  atendimento: boolean;
}

// Mapa estático de ícones por label do shell.menu (LegacyMenuAdapter entrega
// items flat sem campo `icon`; resolvemos via lookup case-insensitive).
// Items não mapeados caem em Hash genérico. Adicionar aqui ao escalar.
const MENU_ICON_MAP: Record<string, LucideIcon> = {
  // `findMenuIcon` cai em `Hash` quando não acha a chave, então TODO label novo
  // precisa entrar aqui — senão o ícone degrada em silêncio. 'visão geral' e
  // 'overview' são os dois locales da entry do painel (lang/{pt,en}/home.php).
  //
  // BarChart3 (não Home) porque é o que o DESIGN declara: `data.jsx` dá
  // `icon: "chart"` pra entry `dash-legacy`, e o `chart` do `icons.jsx` desenha
  // eixo + 3 barras crescentes — que é exatamente o BarChart3 do Lucide.
  iniciar: Home, início: Home, home: Home, dashboard: Home,
  'visão geral': BarChart3, 'visao geral': BarChart3, overview: BarChart3,
  'decisões do dia': ListChecks,
  contatos: Users, clientes: Users, crm: Users,
  produtos: Package,
  compras: ShoppingCart,
  vender: Receipt, vendas: Receipt,
  'consulta de os': FileSearch,
  'ordens de serviço': FileSearch,
  despesas: CreditCard,
  'contas de pagamento': Wallet,
  accounting: Calculator, contabilidade: Calculator,
  financeiro: Wallet,
  // Wagner 2026-05-26: grupo FINANÇAS = 4 entries flat (Caixa · Cobrança ·
  // Financeiro · Cobrança Recorrente). Gateway de Pagamento virou ghost da
  // Cobrança — removido como entry, mantém ícone aqui pra ghost render.
  caixa: Banknote,
  'caixa do pdv': Banknote, // ADR 0494: o rótulo da entrada mudou; sem isto o ícone vira '#'
  banco: Landmark,
  'cobrança': HandCoins,
  cobranca: HandCoins,
  'fluxo de caixa': TrendingUp,
  'dre / relatórios': FileSpreadsheet,
  'gateway de pagamento': CreditCard,
  'cobrança recorrente': RefreshCw,
  relatórios: BarChart3,
  reservas: Calendar,
  cocina: Utensils,
  cozinha: Utensils,
  mesas: LayoutGrid,
  modificadores: ListChecks,
  pedidos: ClipboardList,
  'modelos de notificação': Bell,
  configurações: Settings,
  copiloto: Bot,
  // [W] 2026-09-08: a Forja entra como ITEM do grupo PLATAFORMA (era só
  // shortcut de topo). `data.jsx` do Cowork declara `icon: "bot"` pra entry
  // `projects` — mesmo Bot do Copiloto. Sem esta linha o label cai em `Hash`.
  forja: Bot,
  ads: ShieldCheck,
  conector: Plug,
  'office impresso': Plug,
  officeimpresso: Plug,
  'transferências de estoque': ArrowRightLeft,
  'transferências de ações': ArrowRightLeft,
  'ajuste de estoque': PackageCheck,
  'contagem de estoque': PackageCheck,
  'gestão de ativos': Box,
  'gerenciamento de usuários': Users,
  hrm: UserCog,
  essenciais: Box,
  ponto: User, // protótipo data.jsx (grupo RH): `icon: "user"` — era Clock até 2026-09-28
  'bater ponto': Clock, // atalho do colaborador pra /ponto/mobile (REP-P · [W] 2026-09-29)
  reparar: Wrench,
  'team mcp': Rocket,
  projeto: FolderKanban,
  'project mgmt': ClipboardList,
  nfse: FileText,
  'nf-e brasil': FileText,
  // Wagner 2026-05-25: 3 entries flat do grupo FISCAL (substitui 1 entry "Fiscal").
  'notas fiscais': Receipt,
  'manifestação': Inbox,
  certificado: ShieldCheck,
  'cofre de memórias': Vault,
  'base de conhecimento': BookOpen,
  planilha: Sheet,
  suporte: LifeBuoy,
  // Sistema › Fluxos e regras (ADR 0435): protótipo data.jsx `icon: "cog"`.
  'fluxos e regras': Settings,
  // [W] 2026-12-02: grupos SAÚDE e REDE (ADR 0462). Sem estas linhas os itens novos caíam
  // no Hash genérico. Um ícone por profissão, para o olho achar o item sem ler o rótulo.
  pacientes: ContactRound,
  'linha de cuidado': Route,
  // Profissionais da Linha de cuidado (registro no conselho conferido) — antes caía no Hash genérico.
  profissionais: IdCard,
  fisio: PersonStanding,
  fisioterapia: PersonStanding,
  'equipe clínica': UsersRound,
  medicina: Stethoscope,
  psicologia: Brain,
  'nutrição': Apple, nutricao: Apple,
  'educação física': Dumbbell, 'educacao fisica': Dumbbell,
  'terapia ocupacional': Hand,
  'serviço social': HandHeart, 'servico social': HandHeart,
  'ficha técnica (apoio acr 2016)': FileText,
  'associações': HeartHandshake, associacoes: HeartHandshake, 'associação': HeartHandshake, associacao: HeartHandshake,
  associadas: Users,
  painel: LayoutDashboard,
  'captação': PiggyBank, captacao: PiggyBank,
  projetos: FolderOpen,
  'fontes de recurso': Landmark,
  aportes: Coins,
  'emendas parlamentares': Signature,
  'prestação de contas': CircleDollarSign,
  direitos: Scale,
  'jurídico': Gavel, juridico: Gavel,
  // Espaço da associação (ADR 0475 · U1): menu próprio da empresa de associação.
  inicio: Home,
  associados: Users,
  'saúde': HeartPulse, saude: HeartPulse,
  documentos: FolderOpen,
  // Espaço da clínica (PR U2 · ADR 0474): Hoje · Pacientes · Agenda · Equipe.
  hoje: Home,
  agenda: Calendar,
  equipe: UsersRound,
  // Itens da PLATAFORMA ([W] 2026-12-22).
  chamados: LifeBuoy,
  'módulos': Wrench,
  backup: Archive,
  cms: LayoutGrid,
  site: LayoutGrid,
  'associações e clínicas': HeartHandshake,
  'manutenção': Wrench,
};

/** Ícone de SUB-TELA (thread 14): o nome vem do dado (`ghost.icon`), no vocabulário do
 *  protótipo (`data.jsx`). Diferente do `findMenuIcon`, nome desconhecido devolve `null` —
 *  um `Hash` genérico numa sub-lista é ruído, não ícone. */
const GHOST_ICON_MAP: Record<string, LucideIcon> = {
  archive: Archive, audit: FileSearch, bell: Bell, book: BookOpen, car: Car, cash: Banknote,
  chart: BarChart3, chat: MessageCircle, check: Check, clients: Users, clock: Clock, cog: Settings,
  doc: FileText, factory: Factory, folder: Folder, globe: Globe, grid: LayoutGrid, inbox: Inbox,
  keyboard: Keyboard, list: List, orders: ClipboardList, pencil: Pencil, phone: Phone, plug: Plug,
  plus: Plus, print: Printer, product: Package, quote: FileSpreadsheet, receipt: Receipt,
  refresh: RefreshCw, scale: Scale, search: Search, send: Send, shield: ShieldCheck, truck: Truck,
  upload: Upload, user: User, users: Users, wrench: Wrench,
  // Nomes Lucide (kebab) que os módulos novos mandam em ghosts[].icon, ex.: abas do Fisio.
  'layout-dashboard': LayoutDashboard, calendar: Calendar, 'book-open': BookOpen, 'list-ordered': ListOrdered,
  'flask-conical': FlaskConical, 'chart-column': ChartColumn, settings: Settings, 'clipboard-check': ClipboardCheck,
};

function findGhostIcon(nome?: string): LucideIcon | null {
  return nome ? GHOST_ICON_MAP[nome] ?? null : null;
}

function findMenuIcon(label: string): LucideIcon {
  return MENU_ICON_MAP[label.trim().toLowerCase()] ?? Hash;
}

// Ícone Lucide por grupo canon (Wagner 2026-05-22 — capricho visual).
// Renderizado no header SidebarGroup ao lado do dot OKLCH + label uppercase.
const GROUP_ICON_MAP: Record<string, LucideIcon> = {
  cadastro:  BookOpen,      // cadastros/dados base
  comercial: ShoppingCart,  // vendas
  espaco:    HeartHandshake, // espaço da associação (ADR 0475)
  espaco_clinica: Stethoscope, // espaço da clínica do profissional (PR U2 · ADR 0474)
  saude:     HeartPulse,    // clínica/cuidado (ADR 0462)
  rede:      Network,       // associações/captação (ADR 0462)
  juridico:  Scale,         // escritório de advocacia (ADR 0468)
  restaurante: Utensils,    // restaurante ([W] 2026-12-22)
  financas:  Wallet,        // dinheiro
  fiscal:    FileText,      // NF-e/NFSe/SPED (Wagner 2026-05-22)
  producao:  Factory,       // fábrica/produção
  estoque:   Package,       // caixas/inventory
  pessoas:   Users,         // RH
  sistema:   Settings,      // configurações
  // `folder` do GROUP_META do design (prototipo-ui/cowork/Wagner/data.jsx).
  plataforma: Folder,
  mais:      Hash,          // fallback
};

import {
  BusinessOpt,
  LS,
  ShellMenuItem,
  SIDEBAR_GROUP_HUE,
  SidebarMode,
  gradientFor,
  isSuperadminMenu,
  isUserMenuItem,
} from './shared';

// ── Sidebar v3 — 5 grupos canon AUTORIZADOS (ADR 0180, 2026-05-22) ────────
//
// Wagner direção 2026-05-22: "não deve existir grupo IA, só tem 5 grupos
// autorizados". IA/Atendimento/Equipe são SHORTCUTS TOPO fixos (SidebarShortcuts),
// NÃO grupos. Items com group: 'ia'/'atendimento'/'equipe' são escondidos do
// sidebar (acessíveis via shortcut topo + PageHeader ghosts canon).
//
// Items legacy que não casam nos 5 canon caem automaticamente em MAIS (fallback
// no fim do sidebar, collapse fechado por default — fora do caminho).
//
// Substitui sidebar v2 (11 keys misturadas, ~50 labels visíveis) e a tentativa
// inicial v3 (8 keys com IA/Atendimento/Equipe duplicando shortcuts topo).
//
// Mental model: VENDER → OPERAR → FINANÇAS → PESSOAS → SISTEMA (verbos PT-BR
// Larissa-friendly, universal pros 4 verticais vestuário/oficina/gráfica/conserto).
//
// Wagner regra 2026-05-19: DataController declara `data['group']`, frontend
// NUNCA hardcode. `items[]` aqui só pra compat com módulos não-migrados (Fase 4
// ADR 0180 — 17 DataControllers migram em onda separada).
// Wagner 2026-05-22 ordem canon: CADASTRO → COMERCIAL → FINANÇAS → PRODUÇÃO
// → ESTOQUE → RH → SISTEMA. ("Financeiro abaixo do comercial" + "estoque
// acima do RH").
// `ordem` (opcional): sequência dos itens DENTRO do grupo, copiada do protótipo. Sem ela o grupo
// segue a ordem em que os módulos registram o menu — o `->order(N)` dos DataControllers NÃO chega
// aqui (o LegacyMenuAdapter lê `getItems()`, ordem de registro; medido 2026-09-29). `items` segue
// sendo só a regra de PERTENCER ao grupo, não de ordem: usá-la como ordem mexeria em COMERCIAL e
// SISTEMA, que ninguém pediu (simulado em prod, biz=1). Item fora de `ordem` vai depois, na ordem atual.
const SIDEBAR_GROUPS: Array<{ key: string; label: string; items: string[]; ordem?: string[] }> = [
  // ── Espaço da associação (ADR 0475 · U1, [W] 2026-12-03) ──
  // Só existe na empresa de associação: o ShellMenuBuilder entrega o menu do espaço já na
  // ordem de config/espacos.php, todo com `group => 'espaco'`. Nenhuma outra empresa manda
  // esse grupo, então para elas o sidebar não muda. Sem fallback por rótulo.
  {
    key: 'espaco',
    label: 'ASSOCIAÇÃO',
    items: [],
  },
  // ── Espaço da clínica do profissional (PR U2 · ADR 0474) ── mesmo contrato do espaço da
  // associação: só a empresa que é uma clínica manda `group => 'espaco_clinica'`, já filtrado
  // pelo nível da pessoa no servidor (config/espacos.php → `permissao`).
  {
    key: 'espaco_clinica',
    label: 'CLÍNICA',
    items: [],
  },
  {
    key: 'cadastro',
    label: 'CADASTRO',
    // Wagner 2026-05-22: Fabricação adicionada em CADASTRO (cadastro de receitas/BOM).
    items: ['Contatos', 'Clientes', 'Produtos', 'Produto/Serviço', 'Catálogo',
            'Equipamentos/Veículos', 'Equipamentos', 'Veículos',
            'Fabricação', 'Manufacturing', 'Produção'],
  },
  {
    key: 'comercial',
    label: 'COMERCIAL',
    // Wagner 2026-05-22: Crm + Vendas + Catalogue QR + Woocommerce (canal venda).
    // Wagner 2026-05-25: Oficina Auto MOVE pra COMERCIAL abaixo de Vendas
    // (operação de oficina = atividade comercial, não PRODUÇÃO). Sub-popover
    // legacy (Veículos + Ordens de Serviço) virou ghosts no PageHeader v3.
    // Wagner 2026-05-26: Catalogue QR + WooCommerce VIRARAM GHOSTS do hub
    // Vendas (declarados em app/Http/Middleware/AdminSidebarMenu.php no
    // dropdown __('sale.sale'), attrs `ghosts`). DataControllers
    // ProductCatalogue + Woocommerce viraram NO-OP no modifyAdminMenu —
    // canais de venda subordinados ao hub Vendas (overflow [...] PageHeader).
    items: ['Crm', 'CRM', 'Vendas', 'Oficina Auto'],
    // Protótipo `data.jsx`, grupo COMERCIAL ([W] 2026-11-04 "alinha o app"). Itens de pacote
    // que o protótipo não desenha vão depois, na ordem em que chegam. (Fisio saiu daqui para
    // SAÚDE em 2026-12-01 — ADR 0462.)
    ordem: ['CRM', 'Vendas', 'Oficina Auto', 'Vestuário'],
  },
  // ── Grupos de vertical (ADR 0462, emenda à ADR 0180 · [W] 2026-12-01, lote S1) ──
  // Logo após COMERCIAL. Pertencer ao grupo é declarado no DataController de cada módulo
  // (`'group' => 'saude' | 'rede'`); os `items` abaixo são só o fallback por label para
  // módulo que ainda não declara `group` (ex.: LinhaCuidado, PR #11706). O grupo só sai na
  // tela quando tem item visível — e o item só existe se o pacote do módulo está ativo e o
  // usuário tem a permissão (o `modifyAdminMenu` sai cedo sem isso). Nada de menu aqui.
  // ADR 0468 D3 (AdvPerícia): JURÍDICO do escritório, logo após COMERCIAL. Pertencer ao grupo é declarado
  // no DataController do Juridico (`'group' => 'juridico'`) só com o pacote `juridico_escritorio`; no modo
  // associação o item "Jurídico" segue em REDE. Ordem do protótipo `advpericia/Casos.dc.html`.
  {
    key: 'juridico',
    label: 'JURÍDICO',
    // Sem fallback por rótulo: "Casos" e "Prazos" são nomes comuns, e o fallback puxaria item de outro módulo.
    items: [],
    ordem: ['Casos', 'Receber histórico', 'Quesitos', 'Prazos'],
  },
  {
    key: 'saude',
    label: 'SAÚDE',
    // "Equipe clínica" é a entrada da coordenação que agrupa os módulos de profissão;
    // cada profissional vê só o módulo do seu conselho (permissão do próprio módulo).
    items: ['Pacientes', 'Linha de cuidado', 'Fisioterapia', 'Equipe clínica',
            'Medicina', 'Psicologia', 'Nutrição', 'Educação Física',
            'Terapia Ocupacional', 'Serviço Social'],
    // Lote N1 ([W] 2026-12-02): Pacientes no topo; as profissões vão juntas em Equipe clínica
    // (montada em SidebarMenu a partir de EQUIPE_CLINICA, só quando há duas ou mais).
    // "Profissionais" (da Linha de cuidado) logo abaixo dela, antes da Equipe clínica.
    ordem: ['Pacientes', 'Linha de cuidado', 'Profissionais', 'Equipe clínica', 'Fisioterapia'],
  },
  {
    // Key `rede` mantida (DataControllers declaram `'group' => 'rede'`); o rótulo virou ASSOCIAÇÃO
    // na ADR 0469 — não existe mais papel de "rede": é o trabalho da própria associação.
    key: 'rede',
    label: 'ASSOCIAÇÃO',
    // Jurídico só chega aqui para quem tem a permissão de advogado do próprio módulo.
    // ADR 0470 D6: o item é "Associação" (um link + abas); "Associações" fica como apelido do legado.
    items: ['Associação', 'Associações', 'Captação', 'Direitos', 'Jurídico'],
    ordem: ['Associação', 'Associações', 'Captação', 'Direitos', 'Jurídico'],
  },
  {
    // [W] 2026-12-22: "o Restaurante deve criar um grupo para essa vertical". O grupo é declarado no
    // DataController do Restaurante, só com o pacote `restaurante_module`. Sem fallback por rótulo:
    // "Pedidos" e "Reservas" são nomes comuns. Ordem = abas do protótipo; Modificadores (cadastro) no fim.
    key: 'restaurante',
    label: 'RESTAURANTE',
    items: [],
    ordem: ['Mesas', 'Reservas', 'Cozinha', 'Pedidos', 'Modificadores'],
  },
  {
    key: 'financas',
    label: 'FINANÇAS',
    // Wagner 2026-05-22: Fiscal SAI de FINANÇAS → vira grupo próprio FISCAL abaixo.
    // Wagner 2026-05-26: 4 entries FLAT canon (Caixa · Cobrança · Financeiro ·
    // Cobrança Recorrente). Gateway de Pagamento removido como entry (virou
    // ghost da Cobrança em Modules/Financeiro/Http/Controllers/DataController).
    // Espelha PR #1541 (Fiscal flat) — substitui 1 entry "Financeiro" + 13 ghosts
    // por 3 entries semanticamente paralelas no DataController do Financeiro,
    // mais "Cobrança Recorrente" que vem do RecurringBilling DataController.
    // Alias 'Financeiro' mantido pra label resolvido do __('financeiro::module_label').
    // [W] 2026-12-10: Cobrança virou aba do Financeiro e entrou "Banco" (Extrato · Conciliação ·
    // Contas bancárias). 'Cobrança' fica na lista pra empresa com cache de menu antigo.
    // [W] 2026-12-21: a entrada volta a ser "Caixa" (revê o "Caixa do PDV" da ADR 0494, que fica
    // na lista pelo mesmo motivo: empresa com cache de menu antigo).
    items: ['Caixa', 'Caixa do PDV', 'Cobrança', 'Financeiro', 'Banco', 'Cobrança Recorrente'],
    ordem: ['Caixa', 'Caixa do PDV', 'Financeiro', 'Banco', 'Cobrança', 'Cobrança Recorrente'],
  },
  {
    key: 'fiscal',
    label: 'FISCAL',
    // Wagner 2026-05-25: 3 entries flat — Notas Fiscais, Manifestação, Certificado.
    // (Substitui 1 entry "Fiscal" + ghosts PageHeader). Labels legacy mantidos
    // pra compat com módulos não-migrados ainda apontando labels antigos.
    // Wagner 2026-05-26: label 'Fiscal' REMOVIDO da whitelist — entry "Fiscal"
    // (cockpit dashboard order 93) foi desligada em Modules/Fiscal/Http/
    // Controllers/DataController pra eliminar duplicação visual com "Notas
    // Fiscais" logo abaixo. Rota /fiscal continua ativa via URL direta.
    // [W] 2026-12-21: volta a ser UMA entrada "Fiscal" com as sub-telas como abas (ghosts),
    // como no protótipo. O DataController declara `group => 'fiscal'`; os rótulos antigos ficam
    // na lista pelo cache de menu.
    items: ['Fiscal', 'Notas Fiscais', 'Manifestação', 'Certificado',
            'Notas fiscais', 'NFSe', 'NF-e Brasil', 'NF-e', 'NFC-e',
            'Certificado Digital'],
  },
  {
    key: 'producao',
    label: 'PRODUÇÃO',
    // Wagner 2026-05-22: Fabricação/Manufacturing/Produção MOVIDOS pra CADASTRO
    // (Wagner direção pm). Grupo PRODUÇÃO mantém só verticais OS.
    // Wagner 2026-05-25: 'Oficina Auto' MOVIDO pra COMERCIAL — dedup 2026-05-31
    // (entry duplicada aqui era dead code; findGroupKey já resolvia p/ COMERCIAL
    // por vir antes na ordem canon). Removida da whitelist PRODUÇÃO.
    // Wagner 2026-12-22: Reservas/Cozinha/Pedidos foram para o grupo RESTAURANTE.
    items: ['Comunicação Visual', 'Reparar', 'Assistência técnica',
            'Ordens de Serviço'],
    // Protótipo `data.jsx`.
    ordem: ['Painel de produção', 'Ordens de Serviço', 'Comunicação Visual', 'Assistência técnica'],
  },
  {
    key: 'estoque',
    label: 'ESTOQUE',
    // Wagner 2026-05-22: Reservas/Cocina/Pedidos/ComVisual/OficinaAuto/Reparar
    // SAEM do ESTOQUE → vão pro grupo PRODUÇÃO novo.
    // "Transferências de ações" era tradução errada de stock transfers; fica pelo cache antigo.
    items: ['Compras', 'Compra', 'Transferências de estoque', 'Transferências de ações', 'Transferência',
            'Ajuste de estoque', 'Contagem de estoque', 'Gestão de ativos', 'Patrimônio', 'Estoque', 'Inventário'],
    ordem: ['Compras', 'Transferências de estoque', 'Transferências de ações', 'Ajuste de estoque', 'Contagem de estoque', 'Patrimônio'],
  },
  {
    key: 'pessoas',
    // Wagner 2026-05-22: PESSOAS renomeado RH (popular com HRM + Ponto).
    label: 'RH',
    items: ['RH', 'HRM', 'Essenciais', 'Ponto', 'Bater ponto', 'Folha', 'Colaboradores'],
    // Protótipo `prototipo-ui/cowork/Wagner/data.jsx`, grupo RH: ponto → hrm → essenciais.
    // "Bater ponto" (atalho do colaborador pro REP-P, [W] 2026-09-29) logo depois de "Ponto".
    ordem: ['Ponto', 'Bater ponto', 'HRM', 'Essenciais'],
  },
  {
    key: 'sistema',
    label: 'SISTEMA',
    // Wagner 2026-05-22: Auditoria/Modelos de notificação/Relatórios/Dashboard
    // adicionados (eram módulos soltos em MAIS).
    // Wagner 2026-05-25: 'Governança' foi retirado desta lista quando a entry de
    // sidebar do Modules/Governance foi desligada. Em 2026-08-05 a entry voltou
    // ([W] — a Governança passa a receber telas do Jana, ADR 0366 §D-B), e ela
    // NÃO precisa voltar pra cá: o DataController declara `group => 'sistema'`,
    // que `findGroupKey` resolve no passo 1. Esta lista é só o fallback por label
    // pra módulo que não declara `group`.
    // [W] 2026-11-04: Configurações e Gerenciamento de usuários vieram do menu do
    // avatar (rodapé) pra cá — "ficou muito escondido". São dropdowns core do
    // AdminSidebarMenu (`business.settings`, `user.user_management`), que não
    // declaram `group`; caem aqui pelo label.
    items: ['Configurações', 'Settings',
            'Usuários', 'Gerenciamento de usuários', 'Gerenciamento de usuario', 'User Management',
            'Plataforma', 'Auditoria',
            'Modelos de notificação', 'Modelo de notificação',
            'Relatórios', 'Dashboard',
            // Wagner 2026-05-22: Planilha vai pra SISTEMA.
            'Planilhas', 'Planilha', 'Spreadsheet',
            // Superadmin top-level entry removida (PR #1407) — mantém alias
            // pra futuros DataControllers que ainda declarem com esse label.
            'Superadmin'],
    // Protótipo `data.jsx`, grupo SISTEMA ([W] 2026-11-04 "alinha o app").
    ordem: ['Auditoria', 'Fluxos e regras', 'Chamados', 'Usuários', 'Preferências',
            'Configurações', 'Conectar meu Claude', 'Relatórios', 'Arquivos', 'Base de Conhecimento', 'Planilhas', 'Governança'],
  },
  {
    key: 'plataforma',
    label: 'PLATAFORMA',
    // [W] 2026-09-08: "no sidebar pode colocar a Forja na PLATAFORMA, como está
    // no protótipo". A fonte é `prototipo-ui/cowork/Wagner/data.jsx` — grupo
    // `PLATAFORMA` ("era MAIS"), ÚLTIMO, fechado por default, `hue: null`
    // (neutro), ícone `folder`, com Tarefas · Equipe · Governança · Forja.
    // Conferido contra o Cowork VIVO por ID em 2026-09-08 (DesignSync.get_file
    // `data.jsx`, truncated:false) — espelho e vivo idênticos neste bloco.
    //
    // Por que NÃO renomeei o `mais` (que o design diz que "era" este grupo):
    // no vivo `mais` é o FALLBACK de `findGroupKey` — todo item sem `group`
    // declarado cai lá. Renomear faria módulo novo não-mapeado nascer dentro de
    // "Plataforma" por acidente, o que o design não diz em lugar nenhum. Então
    // `plataforma` é grupo EXPLÍCITO (último nomeado, logo antes do fallback) e
    // `mais` segue sendo o balde — que já só aparece quando tem item visível.
    //
    // Neutro (sem hue), espelhando o `hue: null` do GROUP_META do design: o
    // header só ganha cor quando `SIDEBAR_GROUP_HUE[key]` existe. Havia lá um
    // `plataforma: 200` legado (alias v2 → sistema) que, com a key virando canon,
    // passaria a pintar o grupo de ciano — removido no mesmo PR (shared.ts).
    // [W] 2026-11-04: Suporte (vinha de SISTEMA) e Super Admin (/superadmin, antes
    // só por URL) entram aqui. Os dois declaram `group => 'plataforma'` no backend;
    // os labels abaixo são o fallback se algum dia vierem sem `group`.
    // [W] 2026-12-22: a Forja saiu, virou Chamados e Equipe (ADR 0507).
    items: ['Suporte', 'Super Admin'],
    // [W] 2026-12-22: 8 itens, sem submenu, com "Visão geral" em primeiro. As telas de cada
    // item são abas dentro dele (ver `abrirSuperadmin`).
    ordem: ['Visão geral', 'Clientes', 'Chamados', 'Equipe', 'Office Impresso', 'Site', 'Associações e clínicas', 'Manutenção',
            'Suporte', 'Super Admin'],
  },
];

/** Profissões da linha de cuidado (ADR 0461) que a sidebar junta sob "Equipe clínica" quando o
 *  usuário enxerga duas ou mais; a ordem aqui é a ordem dos sub-itens. Lote N1 · [W] 2026-12-02. */
// [W] 2026-12-02: Fisioterapia entra na Equipe clínica, na ordem da linha de cuidado (ADR 0461).
const EQUIPE_CLINICA = ['medicina', 'fisioterapia', 'psicologia', 'nutrição', 'educação física', 'serviço social', 'terapia ocupacional'];

/**
 * SENTINEL pra items com group ia/atendimento/equipe — esses são SHORTCUTS TOPO
 * (Wagner 2026-05-22: "não deve existir grupo IA, só tem 5 grupos autorizados").
 * Render filtra `__hidden__` pra não duplicar com shortcut topo.
 */
const HIDDEN_GROUP = '__hidden__';

/**
 * LANDING_GROUP — entry FIXA no topo, fora dos grupos ([W] 2026-08-28).
 *
 * É o destino pós-login (a "Visão geral", /home — era /dashboard-legacy até 2026-10-29). Antes ela caía em
 * SISTEMA — o ÚLTIMO grupo — por match de label ('Dashboard' está em
 * `SIDEBAR_GROUPS.sistema.items`), ao lado de Auditoria e Planilha: a tela que
 * responde "como foi o período" classificada como ferramenta de sistema.
 *
 * Difere de HIDDEN_GROUP: `__hidden__` DESCARTA o item (porque um shortcut
 * hardcoded já o cobre); `landing` PRESERVA e renderiza no topo, lendo label,
 * href, ícone e `active` do que o middleware declarou. É a diferença entre o
 * frontend adivinhar e o frontend ler — regra [W] 2026-05-19.
 *
 * Não entra em SIDEBAR_GROUPS de propósito: `groupsToRender` itera SIDEBAR_GROUPS
 * (+ MAIS), então uma key ausente de lá nunca vira cabeçalho de grupo. É o que
 * garante que a entry apareça UMA vez só, no topo, e não duplicada.
 */
const LANDING_GROUP = 'landing';

/** Item de landing já resolvido com o seu estado de destaque. */
interface LandingEntry {
  item: ShellMenuItem;
  active: boolean;
}

/**
 * landingAtivo — o destaque do item de landing é derivado da URL corrente,
 * NÃO do atributo `active` que o middleware declara.
 *
 * Medido 2026-08-28: `LegacyMenuAdapter` (o serializador do `shell.menu`) monta
 * `group`, `children` e `href` — e **nunca** `active`. O `ShellMenuItem` também
 * não tem o campo. Ou seja, o `'active' => ...` do `AdminSidebarMenu` alimenta o
 * presenter Blade legado (`AdminlteCustomPresenter::getActiveState`), mas jamais
 * chega ao cockpit React. Ler `item.active` aqui seria ler um campo inexistente.
 *
 * Comparação por prefixo de path pra sobreviver a query string (`?aba=`,
 * `?periodo=`) — a Visão geral guarda estado em query string por contrato, então
 * igualdade estrita apagaria o destaque assim que o usuário trocasse de aba.
 */
function landingAtivo(href: string | undefined, urlCorrente: string): boolean {
  if (!href) return false;
  // Sem indexar array (`split()[0]` é `string | undefined` sob
  // noUncheckedIndexedAccess) — corta query/hash e barra final por regex.
  const soPath = (u: string) => u.replace(/[?#].*$/, '').replace(/\/+$/, '') || '/';
  const alvo = soPath(href);
  if (alvo === '/') return false; // '/' casaria com tudo — nunca serve de âncora
  const atual = soPath(urlCorrente);
  return atual === alvo || atual.startsWith(alvo + '/');
}

/**
 * LEGACY_GROUP_MAP — converte keys do sidebar v2 pros 5 grupos v3 canon
 * (Wagner 2026-05-22: 5 grupos autorizados — VENDER/OPERAR/FINANÇAS/PESSOAS/SISTEMA).
 *
 * Permite migração modulo-a-modulo: DataControllers não-migrados ainda
 * declaram `'group' => 'office'|'fin-op'|...` e caem no grupo canônico v3
 * correto. Espelha `App\Sidebar\SidebarGroup::fromLegacy()` (Fase 1).
 *
 * Keys `ia`/`atendimento`/`equipe` → `__hidden__` (shortcuts topo cobrem).
 *
 * Removível na Fase 9 (cleanup), quando todos os 17 DataControllers tiverem
 * migrado pro contrato v3 (Fase 4) com group canon.
 */
const LEGACY_GROUP_MAP: Record<string, string> = {
  // v2 → v3 canon (Wagner 2026-05-22: 7 grupos — CADASTRO/COMERCIAL/ESTOQUE/
  // PRODUÇÃO substituíram VENDER/OPERAR. FINANÇAS/PESSOAS/SISTEMA mantidos).
  office:       'comercial',  // VENDER virou COMERCIAL (Crm/Vendas)
  vender:       'comercial',  // alias antigo canon
  oficina:      'producao',   // OFICINA AUTO → PRODUÇÃO (Wagner 2026-05-22)
  operar:       'producao',   // OPERAR antigo → PRODUÇÃO (verticais OS)
  estoque:      'estoque',    // mantém — só Compras/Transferências/Ajuste/Estoque
  fin:          'financas',
  'fin-op':     'financas',
  'fin-analise':'financas',
  'fin-config': 'financas',
  fiscal:       'financas',
  rh:           'pessoas',
  conhecimento: 'sistema',
  rel:          HIDDEN_GROUP,
  governanca:   'sistema',
  // ⚠️ INALCANÇÁVEL desde 2026-09-08: `plataforma` virou key CANON em
  // SIDEBAR_GROUPS, e o passo 1 de `findGroupKey` (match por key) roda ANTES
  // deste mapa. Medido no mesmo dia: nenhum DataController declara
  // `group => 'plataforma'` hoje (`git grep "'group'" -- Modules/*/Http/
  // Controllers/DataController.php` → producao·crm·financas·fiscal·equipe·
  // sistema·ia·vender·atendimento), então a mudança de destino não move item
  // nenhum. Fica como registro do que a linha significava, não como regra viva.
  plataforma:   'sistema',
  // Shortcuts topo — items com esses groups são ESCONDIDOS do sidebar
  ia:           HIDDEN_GROUP,
  atendimento:  HIDDEN_GROUP,
  equipe:       HIDDEN_GROUP,
  // ADR 0475 (U1): item que só carrega as abas (ghosts) das telas da associação para o
  // ModuleTabs; no espaço da associação ele não aparece no sidebar.
  oculto:       HIDDEN_GROUP,
};

/**
 * Resolve grupo do sidebar pra um menu item.
 *
 * Prioridade (Wagner regra 2026-05-19 — DataController declara, frontend não hardcode):
 *  1. item.group v3 canon (uma das 5 keys vender/operar/financas/pessoas/sistema)
 *  2. item.group ia/atendimento/equipe → HIDDEN (shortcut topo cobre)
 *  3. item.group v2 legacy mapeada via LEGACY_GROUP_MAP
 *  4. Match por label string em SIDEBAR_GROUPS.items[] (compat módulos não-migrados)
 *  5. Fallback 'mais' (collapse fechado por default, FIM do sidebar)
 */
function findGroupKey(item: ShellMenuItem | string): string {
  // String legacy pra cobertura backwards-compat (alguns callers passam só label)
  if (typeof item === 'string') {
    const norm = item.trim();
    for (const g of SIDEBAR_GROUPS) {
      if (g.items.some((i) => i.toLowerCase() === norm.toLowerCase())) return g.key;
    }
    return 'mais';
  }

  // 0. landing → topo fixo, fora dos grupos. Vem ANTES de tudo porque
  // 'landing' não está em SIDEBAR_GROUPS (de propósito — ver LANDING_GROUP):
  // sem este ramo, cairia no match por label e daí em 'mais'.
  if (typeof item !== 'string' && item.group === LANDING_GROUP) return LANDING_GROUP;

  // 1+2. group declarado: 5 canon → grupo · ia/atendimento/equipe → HIDDEN · legacy → map
  if (item.group) {
    if (SIDEBAR_GROUPS.some((g) => g.key === item.group)) {
      return item.group;
    }
    if (LEGACY_GROUP_MAP[item.group] !== undefined) {
      return LEGACY_GROUP_MAP[item.group];
    }
  }

  // 3. fallback label match (módulos que ainda não declararam group)
  const norm = item.label.trim();
  for (const g of SIDEBAR_GROUPS) {
    if (g.items.some((i) => i.toLowerCase() === norm.toLowerCase())) return g.key;
  }
  return 'mais';
}

// ── CompanyPicker ──────────────────────────────────────────────────────

export function CompanyPicker({
  businesses,
  fallbackNome,
}: {
  businesses: BusinessOpt[];
  fallbackNome: string;
}) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  const ativa = businesses.find((b) => b.ativa) ?? businesses[0];
  const nome = ativa?.nome ?? fallbackNome;
  const iniciais = ativa?.iniciais ?? fallbackNome.slice(0, 2).toUpperCase();
  const grad = ativa ? gradientFor(ativa.id) : gradientFor(1);

  useEffect(() => {
    if (!open) return;
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [open]);

  return (
    <div className="sb-cp" ref={ref}>
      <button
        className="sb-cp-btn"
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={`Empresa: ${nome}. Trocar de empresa`}
      >
        <span className="avatar" style={{ background: grad }} aria-hidden="true">
          {iniciais}
        </span>
        <span className="name">{nome}</span>
        <ChevronDown size={14} />
      </button>
      {open && (
        <div className="sb-dd" role="menu">
          <div className="sb-dd-h">EMPRESAS</div>
          {businesses.length === 0 && (
            <div className="sb-dd-empty">Nenhuma empresa disponível</div>
          )}
          {businesses.map((b) => (
            <button
              key={b.id}
              type="button"
              role="menuitemradio"
              aria-checked={b.ativa}
              className={`sb-dd-i ${b.ativa ? 'active' : ''}`}
              onClick={() => {
                if (b.ativa) {
                  setOpen(false);
                  return;
                }
                setOpen(false);
                // Profissional em várias associações (ADR 0472 · US-LC-016): entra com o usuário
                // dele na empresa escolhida; a empresa ativa decide tudo o que ele vê.
                if (b.trocaUrl) {
                  router.post(b.trocaUrl);
                  return;
                }
                // TODO Fase 4: POST /copiloto/cockpit/switch-business (superadmin)
                alert(`Switch para "${b.nome}" — em breve (Fase 4 do cockpit).`);
              }}
            >
              <span
                className="avatar-sm"
                style={{ background: gradientFor(b.id) }}
                aria-hidden="true"
              >
                {b.iniciais}
              </span>
              <span className="name">{b.nome}</span>
              {b.ativa && <Check size={14} className="check" />}
            </button>
          ))}
          <div className="sb-dd-sep" />
          {/* Sem handler este item MENTIA: `role="menuitem"` anuncia algo
              acionável e o clique não fazia nada (medido no main em 2026-09-13).
              O destino existe — Superadmin › Negócios (`/superadmin/business`,
              com `create`) — mas QUEM pode abri-lo é decidido pelo middleware
              `superadmin`, que compara o `username` contra
              `config('constants.administrator_usernames')`. Essa regra não chega
              ao front: `props.auth.can` traz só as 5 chaves do Ponto, e
              `superadminItems` filtra LABELS de outros módulos (Módulos, Backup,
              CMS, …), cada um com permissão própria — nenhum é esta. Sem sinal
              confiável, navegar daria 403 pra maioria; o item então declara-se
              desabilitado COM o motivo, em vez de prometer.
              `aria-disabled` e não `disabled` nativo: menuitem desabilitado segue
              focável no padrão ARIA, e o `disabled` do HTML suprimiria o `title`
              — que é justamente o motivo. */}
          <button
            type="button"
            role="menuitem"
            className="sb-dd-foot"
            aria-disabled="true"
            title="Criar empresa é ação de superadmin, em Superadmin › Negócios"
          >
            + Adicionar empresa
          </button>
        </div>
      )}
    </div>
  );
}

// SidebarTabs + SidebarChat removidos em 2026-05-05 (UI-0011 single-pane).
// Histórico: dual Chat/Menu introduzido em UI-0008 (2026-04-27). Wagner pediu
// remoção em sessão 2026-05-05 — conteúdo de chat (atalhos + Fixadas + Rotinas
// + Recentes) migrou pra `Pages/Copiloto/Chat.tsx` como master/detail interno.

// ── SidebarMenuItem (recursivo p/ children) ─────────────────────────────

// Slot da direita do item: dica do atalho `G X`, visível só no hover/foco da
// linha. Espelha `ItemEnd` do protótipo (`prototipo-ui/cowork/Wagner/sidebar.jsx:31`),
// que reserva UMA célula de grid pro slot — assim nada empurra o label.
// O slot tem dois ocupantes: o contador de telas do hub (`.sb-ghost-count`) e a
// dica do atalho. Até 2026-09-10 este comentário dizia que o contador "não vem
// junto" por contrariar a ADR 0180 — a cláusula visual dela caiu na emenda
// daquele dia (UI-0029, PR #7186), e o contador já era passado em `telas=`.
function ItemEnd({ atalho, telas }: { atalho?: string; telas?: number }) {
  if (!atalho && !telas) return null;
  return (
    <span className={`sb-item-end${atalho ? ' has-kbd' : ''}`}>
      {!!telas && <span className="sb-ghost-count">{telas}</span>}
      {atalho && <span className="sb-kbd" aria-hidden="true">{atalho}</span>}
    </span>
  );
}

/** Teto de ghosts exibidos sob o item ativo — espelha `GHOST_TETO` do
 *  protótipo (`prototipo-ui/cowork/Wagner/sidebar.jsx`). O excedente vira "⋯ mais N". */
const GHOST_TETO = 5;

/** Rota ativa: o backend não propaga `active` pro React (o `LegacyMenuAdapter`
 *  descarta o atributo), então a comparação é client-side com o pathname. */
function rotaAtiva(href: string | undefined): boolean {
  if (!href || href === '#' || typeof window === 'undefined') return false;
  try {
    const alvo = new URL(href, window.location.origin).pathname.replace(/\/+$/, '');
    const atual = window.location.pathname.replace(/\/+$/, '');
    return alvo !== '' && (atual === alvo || atual.startsWith(`${alvo}/`));
  } catch {
    return false;
  }
}

/** Entre sub-telas que casam por prefixo (`/fisio` e `/fisio/agenda` em
 *  `/fisio/agenda`), só a de caminho mais longo é a ativa — um único
 *  `aria-current="page"` por lista. */
function hrefMaisEspecifico(hrefs: (string | undefined)[]): string | undefined {
  let melhor: string | undefined;
  let tamanho = -1;
  for (const h of hrefs) {
    if (!h || !rotaAtiva(h)) continue;
    const n = new URL(h, window.location.origin).pathname.replace(/\/+$/, '').length;
    if (n > tamanho) {
      melhor = h;
      tamanho = n;
    }
  }
  return melhor;
}

function SidebarMenuItem({
  item,
  atalhosUsaveis,
  irmaoMaisEspecifico,
}: {
  item: ShellMenuItem;
  atalhosUsaveis?: Set<string>;
  /** Href mais específico que casa entre os itens do MESMO grupo (/linha-cuidado e
   *  /linha-cuidado/profissionais): só ele fica ativo — nunca dois itens marcados. */
  irmaoMaisEspecifico?: string;
}) {
  // Dica só aparece pra atalho que o listener REALMENTE liga. Sequência em
  // conflito (duplicada ou prefixo) é descartada em `construirIndiceAtalhos` e
  // não vira dica — não prometemos atalho que não funciona.
  const atalho = item.shortcut && atalhosUsaveis?.has(item.shortcut) ? item.shortcut : undefined;
  // Ghosts (sub-telas) — ADR UI-0028: o protótipo os põe no SIDEBAR sob o item
  // ATIVO, com teto de 5 + "⋯ mais N", e usa o total como contador no slot.
  const ghosts = item.ghosts ?? [];
  const enderecos = [item.href, ...(item.rotas ?? [])];
  const ativo = enderecos.some(rotaAtiva) && (irmaoMaisEspecifico === undefined || enderecos.includes(irmaoMaisEspecifico));
  // Um único `aria-current="page"` por página: se a tela aberta é uma sub-tela
  // (ghost), é ela que carrega a marca — não o item pai, que só casa por prefixo.
  const hasChildren = !!item.children?.length;
  const ghostAtivo = ativo && ghosts.some((g) => rotaAtiva(g.href));
  // Item com filhos: filhos e ghosts dividem UM aria-current. O pai chega sem
  // href, então `ativo` é falso nele e a marca sai do conjunto inteiro — sem
  // isso, em /product-catalogue/catalogue-qr nada ficava marcado no Vendas.
  const ghostMarcado = hasChildren
    ? hrefMaisEspecifico([...item.children!.map((c) => c.href), ...ghosts.map((g) => g.href)])
    : ativo ? hrefMaisEspecifico(ghosts.map((g) => g.href)) : undefined;
  const [ghostsAbertos, setGhostsAbertos] = useState(false);
  // Espelha `GhostList` do protótipo (playbook sidebar/10): fechado, mostra o
  // teto; se a sub-tela ATIVA ficou além dele, ela é promovida pra última vaga
  // visível — nunca fica escondida atrás do "⋯ mais N".
  let ghostsVisiveis = ghosts;
  let ghostsOcultos = 0;
  if (!ghostsAbertos && ghosts.length > GHOST_TETO) {
    ghostsVisiveis = ghosts.slice(0, GHOST_TETO);
    const extras = ghosts.slice(GHOST_TETO);
    const promovido = extras.find((g) => rotaAtiva(g.href));
    if (promovido) ghostsVisiveis = ghosts.slice(0, GHOST_TETO - 1).concat(promovido);
    ghostsOcultos = ghosts.length - ghostsVisiveis.length;
  }
  // Item com filhos abre DENTRO do sidebar, como as sub-telas do Financeiro
  // ([W] 2026-11-06: "todos como o Financeiro"). Até aqui abria um popover
  // lateral (`.sb-item-popover`, UI-0011 2026-05-05). Os filhos usam as mesmas
  // linhas `sb-ghost` dos ghosts — um caminho só pra sub-tela no sidebar.
  // Abre sozinho quando a rota atual é um dos filhos ou um dos ghosts, sem
  // gravar preferência.
  const filhoAtivo = hasChildren && (
    item.children!.some((c) => rotaAtiva(c.href)) || ghosts.some((g) => rotaAtiva(g.href))
  );
  const filhoMarcado = ghostMarcado;
  // Ghost com o mesmo href de um filho: a marca fica no filho, nunca nos dois.
  const marcaNoFilho = hasChildren && item.children!.some((c) => c.href === ghostMarcado);
  const [isOpen, setIsOpen] = useState(filhoAtivo);
  // O menu não remonta mais a cada tela (UC-SHELL-10): chegar num filho também abre.
  useEffect(() => {
    if (filhoAtivo) setIsOpen(true);
  }, [filhoAtivo]);
  // Contador do item com filhos: filhos E ghosts, uma vez por tela. Contar só os filhos
  // mostrava "6" no Super Admin com 15 linhas abertas ([W] 2026-12-22).
  const filhos = item.children ?? [];
  const totalDeTelas = filhos.length + ghosts.filter((g) => !filhos.some((c) => c.href === g.href)).length;
  const href = item.href ?? '#';
  const Icon = findMenuIcon(item.label);

  // Sub-telas (ghosts) sob o item ATIVO, com teto + "⋯ mais N". Usado pelos
  // DOIS ramos: item com filhos também recebe ghosts do `AdminSidebarMenu`
  // (Vendas, Conector, Jana, Atendimento — medido em prod 2026-11-16, 16
  // atalhos que nunca chegavam ao DOM). Protótipo `sidebar.jsx` (MenuGroup):
  // a `GhostList` vem depois da cascata quando o item está ativo. Pai de
  // dropdown chega SEM href (`LegacyMenuAdapter::convertItem`), então `ativo`
  // é sempre falso nele: no ramo com filhos a condição é a cascata aberta —
  // que já abre sozinha quando a rota é de um filho.
  const linhasGhost = (mostrar: boolean) => mostrar && (
    <>
      {ghostsVisiveis.map((g) => {
        const GhostIcon = findGhostIcon(g.icon);
        return (
          <a
            key={g.key ?? g.href}
            href={g.href}
            className="sb-item sb-sub sb-ghost"
            aria-current={g.href === ghostMarcado && !marcaNoFilho ? 'page' : undefined}
          >
            {GhostIcon && <GhostIcon size={14} strokeWidth={1.6} className="ic" aria-hidden="true" />}
            <span className="label">{g.label}</span>
          </a>
        );
      })}
      {ghostsOcultos > 0 && (
        <button
          type="button"
          className="sb-ghost-more"
          onClick={() => setGhostsAbertos(true)}
          aria-expanded="false"
          aria-label={`Mostrar mais ${ghostsOcultos} tela(s) de ${item.label}`}
        >
          <span className="sb-ghost-more-d" aria-hidden="true">⋯</span>
          <span>mais {ghostsOcultos}</span>
        </button>
      )}
      {ghostsAbertos && ghosts.length > GHOST_TETO && (
        <button
          type="button"
          className="sb-ghost-more"
          onClick={() => setGhostsAbertos(false)}
          aria-expanded="true"
          aria-label={`Mostrar menos telas de ${item.label}`}
        >
          <span className="sb-ghost-more-d" aria-hidden="true">⌃</span>
          <span>mostrar menos</span>
        </button>
      )}
    </>
  );

  if (hasChildren) {
    return (
      <>
        <button
          type="button"
          className={`sb-item sb-sub${isOpen ? ' is-open' : ''}`}
          onClick={() => setIsOpen((v) => !v)}
          aria-expanded={isOpen}
        >
          <Icon size={16} strokeWidth={1.6} className="ic" />
          <span className="label">{item.label}</span>
          <ItemEnd atalho={atalho} telas={totalDeTelas} />
          <ChevronDown
            size={11}
            className="sb-item-chev"
            aria-hidden="true"
            style={{ opacity: 0.5, transform: isOpen ? 'rotate(0)' : 'rotate(-90deg)', transition: 'transform 120ms' }}
          />
        </button>
        {isOpen && item.children!.map((c, i) => (
          <a
            key={`${c.label}-${i}`}
            href={c.href ?? '#'}
            className="sb-item sb-sub sb-ghost"
            aria-current={c.href !== undefined && c.href === filhoMarcado ? 'page' : undefined}
          >
            <span className="label">{c.label}</span>
          </a>
        ))}
        {linhasGhost(isOpen)}
      </>
    );
  }

  return (
    <>
      {/* aria-current espelha `ItemRow` do protótipo (playbook sidebar/09). */}
      <a
        href={href}
        className={`sb-item sb-sub${ativo ? ' active' : ''}`}
        aria-current={ativo && !ghostAtivo ? 'page' : undefined}
      >
        <Icon size={16} strokeWidth={1.6} className="ic" />
        <span className="label">{item.label}</span>
        {!!item.pendentes && <span className="badge" title="Esperando triagem">{item.pendentes}</span>}
        <ItemEnd atalho={atalho} telas={ghosts.length} />
      </a>
      {linhasGhost(ativo)}
    </>
  );
}

// ── SidebarShortcuts — Tarefas + IA + Atendimento no topo (UI-0011) ──────
// Wagner 2026-05-08: "o whatszap precisa ir abaixo do chat" — entrypoint
// rápido pra Inbox ao lado do chat com a Jana.
//
// Renomeado 2026-05-11 (US-WA-082): "WhatsApp" → "Atendimento" pra refletir
// arquitetura omnichannel (ADR 0135). Hoje só Whatsapp Baileys/Meta/Z-API;
// amanhã Instagram DM, Messenger, Email, Mercado Livre — tudo entra no
// mesmo Inbox `/atendimento/inbox`. URL atualizada de `/whatsapp/conversations`
// legacy pra `/atendimento/inbox` (topnav já tinha mudado em US-WA-067).
//
// Renomeado 2026-05-18 (Wagner): "Chat" → "IA" pra refletir entry-point
// universal pra Jana (assistente IA). Ícone MessageSquare → Bot. Espelha
// `prototipo-ui/_cowork-export-2026-05-15/data.jsx` que tem `chat` =
// "Jana · Analista" no topo do sidebar Cockpit.
//
// Visibilidade condicional via `shell.shortcuts` shared prop: cliente sem
// o módulo (Jana/Whatsapp) NÃO vê o shortcut topo correspondente (regra
// "cliente não quer módulo → some do menu"). Default true preserva back-
// compat quando shared prop ainda não foi requisitada (lazy).
//
// Equipe (Slack interno) entra como 4º shortcut quando `Modules/Equipe`
// for criado (PR separado — sessão 2026-05-18 deixou plano A1).

function SidebarShortcuts({
  tarefasCount,
  janaCount,
  atendimentoCount,
  shortcuts,
  landing,
}: {
  tarefasCount?: number;
  janaCount?: number;
  atendimentoCount?: number;
  shortcuts?: SidebarShortcutsShared;
  landing: LandingEntry[];
}) {
  // Wagner 2026-05-22: Tarefas REMOVIDO (módulo ainda não definido).
  // Sequência canon TOPO: IA → Visão geral → Atendimento.
  //
  // [W] 2026-09-08: a Forja SAIU daqui e virou item do grupo PLATAFORMA. O
  // design (`prototipo-ui/cowork/Wagner/data.jsx`) declara três shortcuts de topo —
  // `chat` (IA) · `dash-legacy` (Visão geral) · `inbox` (Atendimento) — e põe a
  // Forja em PLATAFORMA. Manter os dois seria a mesma tela em duas portas do
  // mesmo menu, que a Constituição UI v2 (ADR UI-0013) proíbe.
  const showIa = shortcuts?.ia ?? true;
  const showAtendimento = shortcuts?.atendimento ?? true;
  // Só a tela única (/ia/unica, a conversa da Jana): as outras telas /ia/... já marcam o próprio
  // item no grupo da Jana, e a página tem um aria-current só.
  const janaAtiva = rotaAtiva('/ia/unica') && !landing.some((l) => l.active);

  return (
    <div className="sb-shortcuts">
      {showIa && (
        // Wagner 2026-05-25: sidebar IA aponta /ia/dashboard (Dashboard =
        // primeira aba canon da Jana + destino pós-login). Chat acessível
        // via aba "Copiloto" do PageHeader + FAB.
        // Na tela única da Jana o atalho é o item atual, como no protótipo (`sidebar.jsx`
        // marca o chat com aria-current). Medido em 2026-12-18: /ia/unica não marcava nada.
        <a
          href="/ia/dashboard"
          className={`sb-shortcut${janaAtiva ? ' active' : ''}`}
          aria-current={janaAtiva ? 'page' : undefined}
        >
          <Bot size={16} strokeWidth={1.6} />
          <span className="label">Jana</span>
          {!!janaCount && (
            <span className="badge" title="Decisões esperando você">
              {janaCount}
            </span>
          )}
        </a>
      )}
      {/* Visão geral — SEGUNDA, entre IA e os demais. Não é gosto: o design
          (`prototipo-ui/cowork/Wagner/data.jsx`, bloco "Shortcuts de topo") declara a
          ordem `chat` (IA) → `dash-legacy` (Visão geral) → `inbox`
          (Atendimento). A 1ª versão desta entry ficou ACIMA de tudo, o que
          diverge do contrato medido. `aria-current="page"` espelha o
          `sidebar.jsx` do design, que marca o item ativo semanticamente e não
          só por classe. */}
      {landing.map(({ item, active }, idx) => {
        const LandingIcon = findMenuIcon(item.label);
        return (
          <a
            key={`landing-${item.label}-${idx}`}
            href={item.href ?? '#'}
            className={`sb-shortcut${active ? ' active' : ''}`}
            aria-current={active ? 'page' : undefined}
          >
            <LandingIcon size={16} strokeWidth={1.6} />
            <span className="label">{item.label}</span>
          </a>
        );
      })}
      {/* Fusão 2026-06-16 punha aqui o hub ÚNICO "Forja" → /forja (cockpit do
          cowork loop que absorveu as telas do TeamMcp; antes era "Equipe" →
          /team-mcp/team). [W] 2026-09-08 moveu essa entry pro grupo PLATAFORMA,
          onde o design a declara — quem publica agora é o
          `Modules/Forja/Http/Controllers/DataController@modifyAdminMenu`. */}
      {showAtendimento && (
        <a href="/atendimento" className="sb-shortcut">
          <MessageCircle size={16} strokeWidth={1.6} />
          <span className="label">Atendimento</span>
          {!!atendimentoCount && <span className="badge">{atendimentoCount}</span>}
        </a>
      )}
    </div>
  );
}

// ── SidebarGroup — header com chevron à esquerda + popover suspenso lateral
//    Canon Cowork: chevron antes do label, rotação -90deg fechado / 0 aberto.
//    UI-0011 refinement Wagner 2026-05-05: submenu vira popover suspenso (não
//    inline) pra otimizar espaço vertical. Apenas um grupo aberto por vez. ──

function SidebarGroup({
  groupKey,
  label,
  children,
  total,
  defaultOpen = false,
  temAtivo = false,
}: {
  groupKey: string;
  label: string;
  children: React.ReactNode;
  /** Nº de itens do grupo — renderizado como `.sb-group-n` (paridade protótipo). */
  total?: number;
  defaultOpen?: boolean;
  /** O grupo contém a tela atual — abre mesmo se o usuário o fechou antes. */
  temAtivo?: boolean;
}) {
  // Inline accordion (não popover lateral) — Wagner 2026-05-05.
  // Persistência por grupo em LS pra não recarregar entre navegações.
  // Múltiplos grupos podem estar abertos simultaneamente.
  // PR #1674 — bump pra v2 invalida preferências antigas (smoke Wagner descobriu
  // grupos parecendo vazios porque ls.collapsed=true persistia mesmo com items).
  const lsKey = `oimpresso.cockpit.group.v2.${groupKey}.expanded`;
  const [expanded, setExpanded] = useState<boolean>(() => {
    if (temAtivo) return true;
    if (typeof window === 'undefined') return defaultOpen;
    const v = localStorage.getItem(lsKey);
    return v === null ? defaultOpen : v === '1';
  });
  // Grupo que contém a tela atual abre sozinho — `MenuGroup` do protótipo
  // (`if (hasActive && !open) setOpen(true)`). Só o CLIQUE persiste no
  // localStorage (mesma regra do auto-rail, UI-0030): abrir por estar na rota
  // não sobrescreve a preferência do usuário. Playbook sidebar/09.
  useEffect(() => {
    if (temAtivo) setExpanded(true);
  }, [temAtivo]);
  const alternar = () => {
    const proximo = !expanded;
    setExpanded(proximo);
    try {
      localStorage.setItem(lsKey, proximo ? '1' : '0');
    } catch {
      /* storage indisponível (modo privado) — a preferência só não persiste */
    }
  };

  // Hue OKLCH por grupo (canon Cowork) — aplica no dot + label header.
  // Items não mapeados (ex. 'mais') ficam neutros (sem var --gh).
  const hue = SIDEBAR_GROUP_HUE[groupKey];
  const groupStyle = hue !== undefined ? ({ ['--gh' as never]: String(hue) } as React.CSSProperties) : undefined;

  if (!label) {
    return <div className="sb-group sb-group-noheader">{children}</div>;
  }

  // Wagner 2026-05-22: ícone Lucide por grupo (capricho visual).
  const GroupIcon = GROUP_ICON_MAP[groupKey];

  return (
    <div className={`sb-group ${expanded ? 'is-open' : ''}`} style={groupStyle}>
      <button
        type="button"
        className="sb-group-h"
        onClick={alternar}
        aria-expanded={expanded}
      >
        {GroupIcon && (
          <GroupIcon
            size={12}
            strokeWidth={1.6}
            className="sb-group-ic"
            aria-hidden="true"
            style={hue !== undefined ? { color: `oklch(0.65 0.14 ${hue})` } : undefined}
          />
        )}
        {!GroupIcon && hue !== undefined && <span className="sb-group-dot" aria-hidden="true" />}
        <span className="sb-group-l">{label}</span>
        {/* Contador de itens do grupo — o protótipo mostra "CADASTRO 3".
            O `.sb-group-n` já existia no CSS e no flyout do rail; faltava
            só no accordion. */}
        {typeof total === 'number' && total > 0 && (
          <span className="sb-group-n">{total}</span>
        )}
        {/* Seta por último, como no protótipo (MenuGroup): o rótulo tem
            flex:1, então contador e seta vão pra direita. Playbook sidebar/08. */}
        <ChevronDown
          size={10}
          className="chev"
          style={{
            transform: expanded ? 'rotate(0)' : 'rotate(-90deg)',
            transition: 'transform 150ms',
          }}
        />
      </button>
      {expanded && <div className="sb-group-body">{children}</div>}
    </div>
  );
}

// ── SidebarMenu (agrupa shell.menu por scope — UI-0011) ─────────────────

export function SidebarMenu({ items, mode = 'expanded' }: { items: ShellMenuItem[]; mode?: SidebarMode }) {
  if (!items?.length) {
    return (
      <div className="sb-menu-stub">
        <p>Menu vazio — sem items disponíveis.</p>
      </div>
    );
  }
  // Filtra superadmin + user-menu items (Gerenciamento de usuários,
  // Configurações) — todos vão pro user dropdown no rodapé via SidebarFooter.
  const principais = items.filter(
    (i) => (!isSuperadminMenu(i.label) || i.group === 'plataforma') && !isUserMenuItem(i.label)
  );

  // Agrupa principais por (1) item.group declarado pelo DataController OU
  // (2) lookup table label match (legacy compat).
  // Items com group ia/atendimento/equipe caem em __hidden__ (Wagner 2026-05-22 —
  // shortcuts topo já cobrem, não duplicar) e são descartados depois.
  const groupedItems: Record<string, ShellMenuItem[]> = {};
  // "Decisões do dia" (grupo `ia`, sem abas) é coberta pelo atalho da Jana, onde é uma aba. Quem
  // não tem a Jana no menu ficava sem porta nenhuma para ela (produção, 2026-12-14): aí o item
  // sobe para o topo, ao lado da Visão geral.
  const temJana = principais.some((i) => i.group === 'ia' && !!i.ghosts?.length);
  for (const item of principais) {
    const semPorta = item.group === 'ia' && !temJana && !!item.href;
    const key = semPorta ? LANDING_GROUP : findGroupKey(item);
    if (key === HIDDEN_GROUP) continue; // skip — shortcut topo cobre
    if (!groupedItems[key]) groupedItems[key] = [];
    groupedItems[key].push(item);
  }
  // Lote N1 (ADR 0462 · [W] 2026-12-02): com duas ou mais profissões visíveis, elas entram juntas
  // sob "Equipe clínica"; com uma só, ela fica solta no grupo. Cada profissão só chega aqui com o
  // pacote ativo e a permissão do próprio módulo (modifyAdminMenu sai cedo sem isso).
  const saude = groupedItems.saude;
  if (saude) {
    const ehProfissao = (it: ShellMenuItem) => EQUIPE_CLINICA.includes(it.label.trim().toLowerCase());
    const profissoes = saude.filter(ehProfissao);
    if (profissoes.length >= 2) {
      const pos = (it: ShellMenuItem) => EQUIPE_CLINICA.indexOf(it.label.trim().toLowerCase());
      groupedItems.saude = [
        ...saude.filter((it) => !ehProfissao(it)),
        { label: 'Equipe clínica', group: 'saude', children: [...profissoes].sort((a, b) => pos(a) - pos(b)) },
      ];
    }
  }
  // Ordem explícita por grupo (ver `ordem` em SIDEBAR_GROUPS). Estável: itens fora da lista
  // mantêm entre si a ordem em que chegaram, depois dos listados.
  for (const g of SIDEBAR_GROUPS) {
    const lista = groupedItems[g.key];
    if (!g.ordem || !lista) continue;
    const pos = (label: string) => {
      const i = g.ordem!.findIndex((o) => o.toLowerCase() === label.trim().toLowerCase());
      return i < 0 ? Number.MAX_SAFE_INTEGER : i;
    };
    groupedItems[g.key] = lista
      .map((item, i) => ({ item, i }))
      .sort((a, b) => pos(a.item.label) - pos(b.item.label) || a.i - b.i)
      .map(({ item }) => item);
  }

  // 5 grupos canon (autorizados) + MAIS fallback no fim (collapse fechado)
  // PR #1669 — filter MAIS ESTRITO pra evitar grupos órfãos sem anchors:
  // verifica que grupo tem PELO MENOS 1 item com url+label válidos (não é
  // header sem destination ou item invisible). Smoke 2026-05-26 17:50 mostrou
  // FINANÇAS/PRODUÇÃO/ESTOQUE/RH como labels SEM children renderizados —
  // grupos eram populated com items que SidebarMenuItem ignorava (url vazia).
  // Item que só tem filhos (dropdown, ou o Super Admin desde 2026-11-19) chega sem
  // href e também conta: sem isso, um grupo cujo único item é um dropdown sumia.
  const hasVisibleItem = (items: ShellMenuItem[] | undefined): boolean =>
    !!items && items.some((it) =>
      Boolean(it.label) && (Boolean(it.href) || (it.children ?? []).some((c) => Boolean(c.href))));
  const groupsToRender = [
    ...SIDEBAR_GROUPS.filter((g) => hasVisibleItem(groupedItems[g.key])),
    ...(hasVisibleItem(groupedItems.mais)
      ? [{ key: 'mais', label: 'MAIS', items: [] }]
      : []),
  ];

  // US-WA-083: counts reais via Inertia shared prop `shell.sidebar_counts`
  // (HandleInertiaRequests::sidebarCounts). Fallback pra 0 se shared
  // prop ainda não foi requisitada (lazy) ou se módulo desinstalado.
  // Wagner 2026-05-18: shared prop `shell.shortcuts` controla visibilidade
  // dos shortcuts topo baseado em módulos instalados por business.
  // UMA chamada de usePage() reaproveitada — somar uma segunda aumentaria a
  // contagem de react-hooks/rules-of-hooks (este componente ja tem 1 violacao
  // pre-existente: ha return condicional acima). O gate de lint pegou.
  const paginaAtual = usePage();
  const sharedShell = (paginaAtual.props as any)?.shell as {
    sidebar_counts?: SidebarCountsShared | null;
    shortcuts?: SidebarShortcutsShared | null;
  } | undefined;
  const counts = sharedShell?.sidebar_counts ?? { atendimento: 0, tarefas: 0, chat: 0, jana: 0 };
  const shortcuts = sharedShell?.shortcuts ?? undefined;

  // Landing resolvida UMA vez e compartilhada pelos dois modos de render —
  // se cada modo calculasse por conta, eles poderiam divergir em silêncio.
  const urlCorrente = paginaAtual.url ?? '';
  const landing: LandingEntry[] = (groupedItems[LANDING_GROUP] ?? []).map((item) => ({
    item,
    active: landingAtivo(item.href, urlCorrente),
  }));

  // ADR 0180 Fase 8 — dica visual do atalho `G X`. Chamada direta (não
  // `useMemo`) de propósito: esta função tem retorno antecipado acima, então
  // qualquer hook novo aqui seria condicional. O custo é irrelevante — hoje são
  // 14 atalhos declarados no `shell.menu` inteiro.
  const atalhosUsaveis = construirIndiceAtalhos(items).usaveis;

  if (mode === 'rail') {
    return (
      <SidebarMenuRail
        groupsToRender={groupsToRender}
        groupedItems={groupedItems}
        counts={counts}
        shortcuts={shortcuts}
        landing={landing}
        atalhosUsaveis={atalhosUsaveis}
      />
    );
  }

  return (
    <div className="sb-menu-grouped">
      {/* A landing entra DENTRO do bloco de atalhos, na 2ª posição — ver o
          comentário de ordem em SidebarShortcuts. Vem do `group => 'landing'`
          declarado no middleware; se o backend parar de declarar, o array é
          vazio e a entry some sozinha (degrada, não quebra). */}
      <SidebarShortcuts
        tarefasCount={counts.tarefas}
        janaCount={counts.jana}
        atendimentoCount={counts.atendimento}
        shortcuts={shortcuts}
        landing={landing}
      />
      {groupsToRender.map((g) => (
        <SidebarGroup
          key={g.key}
          groupKey={g.key}
          label={g.label}
          total={(groupedItems[g.key] ?? []).length}
          // PR #1674 — defaultOpen=true pra paridade prototipo Cowork.
          // Smoke real Wagner 2026-05-26 18h: grupos pareciam vazios porque user
          // tinha localStorage antigo persistido como collapsed. lsKey bump pra v2
          // (SidebarGroup) invalida prefs antigas + todos grupos abrem por default.
          // Items COM permissão renderizam dentro do body expandido.
          //
          // Exceção PLATAFORMA ([W] 2026-09-08): o design fecha ESTE grupo por
          // default e só ele — `sidebar.jsx` do Cowork abre o accordion com
          // `return entry.group !== "PLATAFORMA"`. Continua sendo preferência do
          // usuário depois do 1º clique (o localStorage vence o default).
          defaultOpen={g.key !== 'plataforma'}
          temAtivo={(groupedItems[g.key] ?? []).some(
            (it) => [it.href, ...(it.rotas ?? [])].some(rotaAtiva)
            || (it.ghosts ?? []).some((gh) => rotaAtiva(gh.href))
            || (it.children ?? []).some((c) => rotaAtiva(c.href))
          )}
        >
          {(groupedItems[g.key] ?? []).map((item, idx, irmaos) => (
            <SidebarMenuItem
              key={`${item.label}-${idx}`}
              item={item}
              atalhosUsaveis={atalhosUsaveis}
              irmaoMaisEspecifico={hrefMaisEspecifico(irmaos.flatMap((i) => [i.href, ...(i.rotas ?? [])]))}
            />
          ))}
        </SidebarGroup>
      ))}
    </div>
  );
}

// ── SidebarMenuRail (rail compacto — só ícones + flyout grupo) ──────────
// Espelha SidebarMenuRail do prototipo Cowork (sidebar.jsx:286-385).
// Wagner 2026-05-16: rail mode + cores hue por grupo.

function SidebarMenuRail({
  groupsToRender,
  groupedItems,
  counts,
  shortcuts,
  landing,
  atalhosUsaveis,
}: {
  groupsToRender: Array<{ key: string; label: string }>;
  groupedItems: Record<string, ShellMenuItem[]>;
  counts: SidebarCountsShared;
  shortcuts?: SidebarShortcutsShared;
  landing: LandingEntry[];
  atalhosUsaveis?: Set<string>;
}) {
  // Wagner 2026-05-22: Tarefas REMOVIDO, sequência IA → Visão geral → Atendimento
  //
  // [W] 2026-09-08: o 3º atalho saiu daqui junto com o do modo expandido (a
  // Forja virou item do grupo PLATAFORMA). Ele apontava `/team-mcp/team` com o
  // rótulo "Equipe" — divergente do expandido, que desde a fusão de 2026-06-16
  // apontava `/forja` com o rótulo "Forja": o rail nunca acompanhou aquela
  // mudança. Removendo os dois, os modos voltam a ser o mesmo menu.
  const showIa = shortcuts?.ia ?? true;
  const showAtendimento = shortcuts?.atendimento ?? true;
  const [flyout, setFlyout] = useState<string | null>(null);
  const [flyoutPos, setFlyoutPos] = useState<{ top: number; left: number }>({ top: 0, left: 0 });
  const flyoutRef = useRef<HTMLDivElement>(null);
  const anchorRefs = useRef<Record<string, HTMLButtonElement | null>>({});

  useEffect(() => {
    if (!flyout) return;
    const handler = (e: MouseEvent) => {
      const target = e.target as Node;
      if (flyoutRef.current?.contains(target)) return;
      const anchor = anchorRefs.current[flyout];
      if (anchor?.contains(target)) return;
      setFlyout(null);
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [flyout]);

  const openFlyout = (key: string) => {
    const anchor = anchorRefs.current[key];
    if (!anchor) { setFlyout(null); return; }
    const r = anchor.getBoundingClientRect();
    setFlyoutPos({ top: r.top, left: r.right + 6 });
    setFlyout(key);
  };

  // Thread 11 do playbook: a dica do rail é uma camada FIXA, não `::after`.
  // O pseudo absoluto projetava o rótulo além da coluna e virava overflow
  // horizontal do `.sb-body` — medido 2026-09-25 com o cockpit.css do main:
  // scrollWidth 224 × clientWidth 55; desligando o `::after`, 55 × 55. Tirar
  // com `overflow-x:hidden` clipava a própria dica. Mesmo padrão do flyout e
  // do `Sidebar` do protótipo (`.sb-rail-tip`).
  const railRef = useRef<HTMLDivElement>(null);
  const [tip, setTip] = useState<{ texto: string; top: number; left: number } | null>(null);
  useEffect(() => {
    const raiz = railRef.current;
    if (!raiz) return;
    const mostrar = (e: Event) => {
      const alvo = (e.target as Element | null)?.closest?.('[data-tip]');
      if (!alvo || !raiz.contains(alvo)) { setTip(null); return; }
      const r = alvo.getBoundingClientRect();
      setTip({ texto: alvo.getAttribute('data-tip') ?? '', top: r.top + r.height / 2, left: r.right + 8 });
    };
    const esconder = (e: Event) => {
      if ((e.target as Element | null)?.closest?.('[data-tip]')) setTip(null);
    };
    raiz.addEventListener('mouseover', mostrar);
    raiz.addEventListener('mouseout', esconder);
    raiz.addEventListener('focusin', mostrar);
    raiz.addEventListener('focusout', esconder);
    return () => {
      raiz.removeEventListener('mouseover', mostrar);
      raiz.removeEventListener('mouseout', esconder);
      raiz.removeEventListener('focusin', mostrar);
      raiz.removeEventListener('focusout', esconder);
    };
  }, []);

  return (
    <div className="sb-menu-rail" ref={railRef}>
      {showIa && (
        // Wagner 2026-05-25: rail collapsed IA aponta /ia/dashboard (espelha sb-shortcut acima).
        <a
          href="/ia/dashboard"
          className="sb-rail-btn"
          data-tip="Jana"
          aria-label="Jana"
          onClick={() => setFlyout(null)}
        >
          <Bot size={18} className="ic" />
          {!!counts.jana && <span className="sb-rail-dot-badge" />}
        </a>
      )}
      {/* Landing na 2ª posição, espelhando a ordem do design
          (`data.jsx`: chat → dash-legacy → inbox). Os DOIS modos precisam
          dela: só num, a entry sumiria ao colapsar o sidebar. */}
      {landing.map(({ item, active }, idx) => {
        const LandingIcon = findMenuIcon(item.label);
        return (
          <a
            key={`landing-rail-${item.label}-${idx}`}
            href={item.href ?? '#'}
            className={`sb-rail-btn${active ? ' active' : ''}`}
            aria-current={active ? 'page' : undefined}
            data-tip={item.label}
            aria-label={item.label}
            onClick={() => setFlyout(null)}
          >
            <LandingIcon size={18} className="ic" />
          </a>
        );
      })}
      {showAtendimento && (
        <a
          href="/atendimento"
          className="sb-rail-btn"
          data-tip="Atendimento"
          aria-label="Atendimento"
          onClick={() => setFlyout(null)}
        >
          <MessageCircle size={18} className="ic" />
          {!!counts.atendimento && <span className="sb-rail-dot-badge" />}
        </a>
      )}

      <div className="sb-rail-sep" />

      {groupsToRender.map((g) => {
        const hue = SIDEBAR_GROUP_HUE[g.key];
        const railStyle = hue !== undefined ? ({ ['--gh' as never]: String(hue) } as React.CSSProperties) : undefined;
        const isOpen = flyout === g.key;
        // Thread 11 do playbook: o botão usa o ícone do GRUPO — o mesmo do
        // cabeçalho do modo expandido (`SidebarGroup`) —, não o do 1º item.
        // Paridade `SidebarMenuRail` do protótipo (`meta.icon`). Grupo fora do
        // mapa cai em `Hash`, o mesmo fallback que o rail já usava.
        const Icon = GROUP_ICON_MAP[g.key] ?? Hash;
        // `.active` quando a tela atual está no grupo — mesmo detector
        // (`rotaAtiva`, item ou ghost) que abre o grupo no modo expandido.
        const temAtivo = (groupedItems[g.key] ?? []).some(
          (it) => [it.href, ...(it.rotas ?? [])].some(rotaAtiva)
            || (it.ghosts ?? []).some((gh) => rotaAtiva(gh.href))
            || (it.children ?? []).some((c) => rotaAtiva(c.href))
        );
        return (
          <button
            key={g.key}
            ref={(el) => { anchorRefs.current[g.key] = el; }}
            type="button"
            className={`sb-rail-btn sb-rail-group${temAtivo ? ' active' : ''}${isOpen ? ' open' : ''}`}
            data-tip={g.label}
            aria-label={g.label}
            style={railStyle}
            onClick={() => (isOpen ? setFlyout(null) : openFlyout(g.key))}
            aria-expanded={isOpen}
          >
            <Icon size={18} className="ic" />
          </button>
        );
      })}

      {flyout && (() => {
        const g = groupsToRender.find((x) => x.key === flyout);
        if (!g) return null;
        const hue = SIDEBAR_GROUP_HUE[g.key];
        const flyoutStyle: React.CSSProperties = {
          position: 'fixed',
          top: flyoutPos.top,
          left: flyoutPos.left,
          ...(hue !== undefined ? { ['--gh' as never]: String(hue) } : {}),
        };
        return (
          <div className="sb-rail-flyout" ref={flyoutRef} style={flyoutStyle}>
            <div className="sb-rail-flyout-h">
              {hue !== undefined && <span className="sb-group-dot" aria-hidden="true" />}
              <span className="sb-rail-flyout-l">{g.label}</span>
              <span className="sb-group-n">{groupedItems[g.key]?.length ?? 0}</span>
            </div>
            {(groupedItems[g.key] ?? []).map((item, idx, irmaos) => (
              <div key={`${item.label}-${idx}`} onClick={() => setFlyout(null)}>
                <SidebarMenuItem
                  item={item}
                  atalhosUsaveis={atalhosUsaveis}
                  irmaoMaisEspecifico={hrefMaisEspecifico(irmaos.flatMap((i) => [i.href, ...(i.rotas ?? [])]))}
                />
              </div>
            ))}
          </div>
        );
      })()}
      {/* A dica some com o flyout aberto do mesmo botão — no ::after isso
          era `.open[data-tip]::after { opacity: 0 }`. */}
      {tip && !flyout && (
        <div className="sb-rail-tip" role="presentation" style={{ top: tip.top, left: tip.left }}>
          {tip.texto}
        </div>
      )}
    </div>
  );
}

// ── SidebarUserMenu (popup completo: perfil/disponivel/aparencia/etc) ──

/** Presenças do protótipo (`sidebar.jsx` PRESENCAS) — ids iguais ao enum de
 *  `UserPreferencesController::PRESENCAS`. */
const PRESENCAS = [
  { id: 'disponivel', label: 'Disponível', cor: 'oklch(0.72 0.18 145)' },
  { id: 'ocupado', label: 'Ocupado', cor: 'oklch(0.62 0.20 25)' },
  { id: 'ausente', label: 'Ausente', cor: 'oklch(0.75 0.15 75)' },
  { id: 'invisivel', label: 'Invisível', cor: 'oklch(0.55 0.01 280)' },
] as const;
type PresencaId = (typeof PRESENCAS)[number]['id'];

/** `auth.user.ui_presence` sem exigir o contexto Inertia. O menu do rodapé era montável
 *  fora dele (specs `sidebarSair`/`sidebarMenuSemantics` renderizam o `SidebarFooter` puro)
 *  e passou a lançar "usePage must be used within the Inertia component" quando a presença
 *  entrou (#7960). Fora do Inertia a presença cai em `disponivel`. A ordem de hooks é
 *  estável: o `usePage` lê o contexto ANTES de lançar, então o `useContext` roda sempre. */
function usePresencaGuardada(): string | undefined {
  try {
    return (usePage().props as { auth?: { user?: { ui_presence?: string } | null } }).auth?.user?.ui_presence;
  } catch {
    return undefined;
  }
}

type UsoDoPlano = { pro: boolean; uso?: { respostas: number; franquia: number; parada?: boolean; conversa?: boolean } | null };

/** `jana.pro`/`jana.uso` do servidor. Fora do Inertia (specs do rodapé) volta vazio, como a presença. */
function usePlanoDaJana(): UsoDoPlano | null {
  try {
    const jana = (usePage().props as { jana?: { pro?: boolean; uso?: UsoDoPlano['uso'] } }).jana;
    return jana ? { pro: !!jana.pro, uso: jana.uso } : null;
  } catch {
    return null;
  }
}

/** O que a pessoa pode abrir da documentação (`shell.documentacao`). Sem resposta do servidor, nada aparece. */
function useDocumentacao(): { interna?: boolean; casos?: boolean } {
  try {
    return (usePage().props as { shell?: { documentacao?: { interna?: boolean; casos?: boolean } | null } }).shell?.documentacao ?? {};
  } catch {
    return {};
  }
}

/**
 * Anel de uso da IA no rodapé (UC-SB-24): enche com o que a empresa usou de IA no mês contra o limite
 * dela (uma conta só, do servidor: conversa da Jana e as outras funções). Laranja a partir de 90%,
 * vermelho cheio no limite. No menu recolhido fica em cima do avatar. Leva ao Plano.
 */
const COR_DO_ANEL = { ok: 'var(--accent)', alto: 'var(--color-warning)', esgotado: 'var(--color-destructive)' } as const;

/** A franquia é do mês: reinicia no dia 1 do mês seguinte ("1 jan"). */
function reiniciaEm(hoje = new Date()): string {
  return new Date(hoje.getFullYear(), hoje.getMonth() + 1, 1)
    .toLocaleDateString('pt-BR', { day: 'numeric', month: 'short' })
    .replace(' de ', ' ')
    .replace('.', '');
}

export function AnelDeUso({ respostas, franquia, parada = false, conversa = false, pro = true }: { respostas: number; franquia: number; parada?: boolean; conversa?: boolean; pro?: boolean }) {
  // [W] 2026-12-18 ("pode copiar", print do rodapé do Claude): passar o mouse ou focar o anel abre o
  // cartão de uso acima do rodapé, como no protótipo (`sidebar.jsx`, AnelDeUso). Substitui o title.
  const [aberto, setAberto] = useState(false);
  const fecha = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(() => () => { if (fecha.current) clearTimeout(fecha.current); }, []);
  const parte = parada || franquia <= 0 ? 1 : Math.min(respostas / franquia, 1);
  const nivel = parte >= 1 ? 'esgotado' : parte >= 0.9 ? 'alto' : 'ok';
  const volta = 2 * Math.PI * 14;
  const fmt = (n: number) => n.toLocaleString('pt-BR');
  const pct = Math.round(parte * 100);
  const texto = `Respostas da IA: ${fmt(respostas)} de ${fmt(franquia)} neste mês${parada ? ', limite atingido' : ''}`;
  const mostra = () => {
    if (fecha.current) clearTimeout(fecha.current);
    setAberto(true);
  };
  const esconde = () => {
    fecha.current = setTimeout(() => setAberto(false), 120);
  };
  return (
    <>
    <a
      className="sb-anel absolute right-4 top-1/2 block size-5.5 -translate-y-1/2 rounded-full p-0.5 hover:bg-[var(--sb-hover)] focus-visible:outline-2 focus-visible:outline-[var(--accent)] [.sb--rail_&]:static [.sb--rail_&]:translate-y-0"
      data-nivel={nivel}
      href="/ia/unica?lado=ajustes"
      aria-label={texto}
      aria-describedby={aberto ? 'sb-uso' : undefined}
      onMouseEnter={mostra}
      onMouseLeave={esconde}
      onFocus={mostra}
      onBlur={esconde}
      onKeyDown={(e) => {
        if (e.key === 'Escape') setAberto(false);
      }}
    >
      <svg viewBox="0 0 36 36" width="18" height="18" className="block" fill="none" strokeWidth="5" aria-hidden="true">
        <circle cx="18" cy="18" r="14" className="sb-anel-trilho" style={{ stroke: 'var(--sb-border)' }} />
        <circle
          cx="18"
          cy="18"
          r="14"
          className="sb-anel-uso"
          style={{ stroke: COR_DO_ANEL[nivel] }}
          strokeLinecap="round"
          strokeDasharray={`${(parte * volta).toFixed(1)} ${volta.toFixed(1)}`}
          transform="rotate(-90 18 18)"
        />
      </svg>
    </a>
    {aberto && (
      <div
        id="sb-uso"
        role="tooltip"
        data-contract="sb-uso"
        onMouseEnter={mostra}
        onMouseLeave={esconde}
        // Aberto, o cartão cobre a largura do menu; recolhido, sai ao lado dele.
        className="absolute bottom-[calc(100%+6px)] left-2 right-2 [.sb--rail_&]:bottom-0 [.sb--rail_&]:left-[calc(100%+14px)] [.sb--rail_&]:right-auto [.sb--rail_&]:w-60"
        style={{
          zIndex: 40, background: 'var(--sb-bg)',
          border: '1px solid var(--sb-border)', borderRadius: 10, boxShadow: '0 8px 24px rgb(0 0 0 / .35)', color: 'var(--sb-text)', fontSize: 12,
        }}
      >
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '10px 12px' }}>
          <span>{pro ? 'Uso da IA · Jana Pro' : 'Uso da IA'}</span>
          <a href="/ia/unica?lado=ajustes" style={{ color: 'var(--sb-text-hi)', fontWeight: 600, textDecoration: 'none', whiteSpace: 'nowrap' }}>
            Ver tudo →
          </a>
        </div>
        <div style={{ borderTop: '1px solid var(--sb-border)', padding: '10px 12px 12px' }}>
          <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 8 }}>
            <b style={{ color: 'var(--sb-text-hi)', fontWeight: 600, whiteSpace: 'nowrap' }}>Mensal · respostas da IA</b>
            <span style={{ whiteSpace: 'nowrap' }}>{pct}%</span>
          </div>
          <div style={{ marginTop: 8, height: 4, borderRadius: 2, background: 'var(--sb-border)', overflow: 'hidden' }}>
            <div style={{ width: `${pct}%`, height: '100%', borderRadius: 2, background: COR_DO_ANEL[nivel] }} />
          </div>
          <div style={{ marginTop: 6 }}>
            {fmt(respostas)} de {fmt(franquia)} · reinicia {reiniciaEm()}
          </div>
          {parada && (
            <div data-contract="sb-uso-parada" style={{ marginTop: 6, color: 'var(--sb-text-hi)' }}>
              {conversa ? `As funções com IA pararam até ${reiniciaEm()}. A conversa com a Jana` : `A IA parou até ${reiniciaEm()}. O resto do sistema`} funciona normalmente.
            </div>
          )}
        </div>
      </div>
    )}
    </>
  );
}

function SidebarUserMenu({
  open,
  onClose,
  nome,
  email,
  iniciais,
  superadminItems,
  userMenuItems,
  vibe,
  onVibe,
  menuPorRamo,
}: {
  menuPorRamo?: boolean | null;
  open: boolean;
  onClose: () => void;
  nome: string;
  email: string;
  iniciais: string;
  superadminItems: ShellMenuItem[];
  userMenuItems: ShellMenuItem[];
  vibe?: Vibe;
  onVibe?: (v: Vibe) => void;
}) {
  const ref = useRef<HTMLDivElement>(null);
  const documentacao = useDocumentacao();
  useEffect(() => {
    if (!open) return;
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) onClose();
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [open, onClose]);

  // Superadmin separado: header + children
  const headerSuper = superadminItems.find((i) => /^superadmin$/i.test(i.label.trim()));
  const childrenSuper = superadminItems.filter((i) => !/^superadmin$/i.test(i.label.trim()));
  const hasSuperadmin = !!(headerSuper || childrenSuper.length > 0);

  const [superExpanded, setSuperExpanded] = useState<boolean>(() => {
    if (typeof window === 'undefined') return false;
    return localStorage.getItem(LS.SUPER_EXPANDED) === '1';
  });
  useEffect(() => {
    localStorage.setItem(LS.SUPER_EXPANDED, superExpanded ? '1' : '0');
  }, [superExpanded]);

  // Tema mostrado no trigger: lido do DOM (o que o anti-flash/servidor aplicou) e
  // atualizado pela escolha feita no subpainel. NÃO monta o useTheme aqui: o menu
  // está sempre montado, e o efeito de montagem do hook, com `ui_theme` null,
  // re-sincroniza com o SO e TIRA o `.dark` que o servidor aplicou. O VRT pegou isso
  // (estado=dark virou claro em 5 telas, diff 74–85%). O hook só monta com a
  // cascata aberta, como já era no main.
  const [temaEfetivo, setTemaEfetivo] = useState<'light' | 'dark'>(lerTemaDoDom);
  useEffect(() => {
    if (open) setTemaEfetivo(lerTemaDoDom());
  }, [open]);

  // Presença (thread 13 · decisão [W] 2026-09-25): lida de `auth.user.ui_presence`
  // e gravada em `POST /user/preferences/presence` — a mesma forma do tema
  // (`useTheme.ts`). Otimista: o ponto muda na hora; falha de rede só significa
  // que não persiste entre sessões. Ninguém consome a presença ainda.
  const presencaInicial = usePresencaGuardada();
  const [presenca, setPresenca] = useState<PresencaId>(
    PRESENCAS.some((p) => p.id === presencaInicial) ? (presencaInicial as PresencaId) : 'disponivel',
  );
  const pres = PRESENCAS.find((p) => p.id === presenca) ?? PRESENCAS[0];
  const escolherPresenca = (id: PresencaId) => {
    setPresenca(id);
    const token =
      (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
    fetch('/user/preferences/presence', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': token,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify({ presence: id }),
    }).catch(() => {
      /* silencia — ver comentário acima */
    });
  };

  // Estado da cascata: qual sub-menu está ativo (null = só painel principal)
  const [activeSub, setActiveSub] = useState<'superadmin' | 'disponivel' | 'aparencia' | 'vibes' | null>(null);

  // Sair pede confirmação inline antes de encerrar (protótipo `sidebar.jsx` confSair).
  const [confirmaSair, setConfirmaSair] = useState(false);

  // Reset cascade quando fechar o menu
  useEffect(() => {
    if (!open) {
      setActiveSub(null);
      setConfirmaSair(false);
    }
  }, [open]);

  // Suprime warning de superExpanded não-usado (mantido por compat)
  void superExpanded; void setSuperExpanded;

  if (!open) return null;
  return (
    <div className="user-menu user-menu-cascade" ref={ref}>
      {/* PAINEL PRINCIPAL */}
      <div className="user-menu-main">
        <div className="user-menu-head">
          <span className="avatar">{iniciais}</span>
          <div className="meta">
            <b>{nome}</b>
            <small>{email}</small>
          </div>
        </div>
        <a href="/perfil" className="um-item">
          <User size={14} className="ic" />
          <span className="label">Meu perfil</span>
        </a>

        {/* User menu items extraídos do shell.menu (Gerenciamento de usuários,
            Configurações) — Wagner 2026-05-05 moveu pro footer */}
        {userMenuItems.map((item, idx) => {
          const lower = item.label.toLowerCase();
          const Icon = lower.startsWith('config') ? Settings : Users;
          return (
            <a
              key={`um-${idx}`}
              href={item.href ?? '#'}
              className="um-item"
              title={item.label}
            >
              <Icon size={14} className="ic" />
              <span className="label">{item.label}</span>
            </a>
          );
        })}

        {/* Volta da empresa ao menu anterior (ADR 0515): só a equipe vê. */}
        {menuPorRamo != null && (
          <button
            type="button"
            className="um-item"
            title="Vale para todas as pessoas desta empresa"
            onClick={() => {
              onClose();
              router.post('/menu-por-ramo', { ligar: !menuPorRamo }, { preserveScroll: true });
            }}
          >
            <Settings size={14} className="ic" />
            <span className="label text-left">{menuPorRamo ? 'Voltar a empresa ao menu anterior' : 'Voltar a empresa ao menu novo'}</span>
          </button>
        )}

        {/* Superadmin — abre cascata lateral à direita */}
        {hasSuperadmin && (
          <button
            type="button"
            className={`um-item um-cascade-trigger ${activeSub === 'superadmin' ? 'active' : ''}`}
            onClick={() => setActiveSub((s) => (s === 'superadmin' ? null : 'superadmin'))}
            aria-expanded={activeSub === 'superadmin'}
          >
            <ShieldAlert size={14} className="ic" />
            <span className="label">{headerSuper?.label ?? 'Superadmin'}</span>
            <ChevronRight size={12} className="um-cascade-arrow" />
          </button>
        )}

        <button
          type="button"
          className={`um-item um-cascade-trigger ${activeSub === 'disponivel' ? 'active' : ''}`}
          onClick={() => setActiveSub((s) => (s === 'disponivel' ? null : 'disponivel'))}
        >
          <span
            className="um-status"
            aria-hidden="true"
            style={{ background: pres.cor }}
          />
          <span className="label">{pres.label}</span>
          <ChevronRight size={12} className="um-cascade-arrow" />
        </button>

        <button
          type="button"
          className={`um-item um-cascade-trigger ${activeSub === 'aparencia' ? 'active' : ''}`}
          onClick={() => setActiveSub((s) => (s === 'aparencia' ? null : 'aparencia'))}
        >
          <Moon size={14} className="ic" />
          <span className="label">Aparência</span>
          {/* Valor atual no trigger (protótipo `sidebar.jsx` — `um-vibe-cur`). Reusa a
              classe `.kbd` do .um-item: mono 10.5px apagado, sem CSS novo. */}
          <span className="kbd">{temaEfetivo === 'dark' ? 'escuro' : 'claro'}</span>
          <ChevronRight size={12} className="um-cascade-arrow" />
        </button>

        {/* Modo de trabalho (Vibes) — promovido do TweaksPanel pra user dropdown.
            ADR UI-0008 §5: workspace/daylight/focus reescreve atmosfera do shell. */}
        {vibe !== undefined && onVibe && (
          <button
            type="button"
            className={`um-item um-cascade-trigger ${activeSub === 'vibes' ? 'active' : ''}`}
            onClick={() => setActiveSub((s) => (s === 'vibes' ? null : 'vibes'))}
          >
            <Palette size={14} className="ic" />
            <span className="label">Modo de trabalho</span>
            {/* Valor atual no trigger, como Aparência acima (protótipo `um-vibe-cur`). */}
            <span className="kbd">{vibe}</span>
            <ChevronRight size={12} className="um-cascade-arrow" />
          </button>
        )}

        <div className="um-sep" />
        {/* Este item abre a MESMA CommandPalette do ⌘K: dispara o keydown que o
            listener do AppShellV2 já trata, sem criar um segundo caminho de abertura. */}
        <button
          type="button"
          className="um-item"
          onClick={() => {
            onClose();
            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, metaKey: true, bubbles: true }));
          }}
        >
          <Keyboard size={14} className="ic" />
          <span className="label">Buscar tela</span>
          <span className="kbd" aria-hidden="true">⌘K</span>
        </button>
        {/* Sem kbd "⌘/": nenhum listener liga essa tecla (o AppShellV2 liga só ⌘K e ⌘\). */}
        <a href="/business/settings#pos" className="um-item" title="Configuração de atalhos: aba POS em Settings">
          <Keyboard size={14} className="ic" />
          <span className="label">Atalhos</span>
        </a>
        {/* Entrada da documentação interna: só para quem tem o nível Interno, que é quem a rota deixa
            entrar (DocumentacaoController::podeVer). Fica no rodapé porque não é item de módulo. */}
        {documentacao.interna && (
          <a href="/documentacao" className="um-item">
            <BookOpen size={14} className="ic" />
            <span className="label">Documentação</span>
          </a>
        )}
        {/* Filho da Documentação, como no protótipo (data.jsx FOOTER_LINKS, `sub: true`): recuo de
            28px e prefixo "› ". Tem permissão própria, então aparece sozinho, sem recuo, para quem
            não abre a documentação interna. */}
        {documentacao.casos && (
          <a href="/documentacao/casos-por-tela" className="um-item" style={documentacao.interna ? { paddingLeft: 28 } : undefined}>
            <BookOpen size={14} className="ic" />
            <span className="label">{documentacao.interna ? '› ' : ''}Casos de uso por tela</span>
          </a>
        )}
        {/* "Central de ajuda" saiu em 2026-11-04 ([W]): levava pra mesma /documentacao do
            item acima (não há central de ajuda própria — /ajuda/ dá 404), e o protótipo
            (data.jsx FOOTER_LINKS) não tem esse item. */}
        <div className="um-sep" />
        {confirmaSair ? (
          // Confirmação INLINE no próprio menu — sem modal (canon do Cockpit).
          // "Encerrar" é o logout REAL: o mesmo `GET /logout` → LoginController@logout
          // que o layout legado usa (header.blade.php). Continua sendo <a>, então
          // funciona sem JS. O protótipo faz `window.location.reload()` só porque lá
          // não há auth — stand-in declarado no playbook, não comportamento alvo.
          <div role="group" aria-label="Encerrar a sessão?" style={{ padding: '8px 10px 10px' }}>
            <p style={{ margin: '0 0 8px', fontSize: 12, color: 'var(--sb-text-dim)' }}>
              Encerrar a sessão?
            </p>
            <div style={{ display: 'flex', gap: 6 }}>
              <a
                href="/logout"
                className="um-item"
                style={{
                  flex: '1 1 auto', width: 'auto', justifyContent: 'center',
                  border: '1px solid var(--sb-border)', borderRadius: 6,
                  color: 'oklch(0.62 0.20 25)',
                }}
              >
                <LogOut size={14} className="ic" />
                <span className="label" style={{ flex: '0 0 auto' }}>Encerrar</span>
              </a>
              <button
                type="button"
                className="um-item"
                onClick={() => setConfirmaSair(false)}
                style={{
                  flex: '1 1 auto', width: 'auto', justifyContent: 'center',
                  border: '1px solid var(--sb-border)', borderRadius: 6,
                }}
              >
                <span className="label" style={{ flex: '0 0 auto' }}>Cancelar</span>
              </button>
            </div>
          </div>
        ) : (
          <button type="button" className="um-item" onClick={() => setConfirmaSair(true)}>
            <LogOut size={14} className="ic" />
            <span className="label">Sair</span>
          </button>
        )}
      </div>

      {/* SUBPAINEL CASCATA — desliza da direita quando activeSub != null */}
      {activeSub === 'superadmin' && hasSuperadmin && (
        <div className="user-menu-sub">
          <div className="um-sub-h">
            <ShieldAlert size={14} className="ic" />
            <span>{headerSuper?.label ?? 'Superadmin'}</span>
          </div>
          {childrenSuper.map((item, idx) => (
            <a
              key={`super-${idx}`}
              href={item.href ?? '#'}
              className="um-item"
              title={item.label}
            >
              <span className="ic dot" />
              <span className="label">{item.label}</span>
            </a>
          ))}
          {headerSuper && headerSuper.href && headerSuper.href !== '#' && (
            <a
              href={headerSuper.href}
              className="um-item"
              title="Acessar tela Superadmin"
            >
              <span className="ic dot" />
              <span className="label">Acessar Superadmin ›</span>
            </a>
          )}
        </div>
      )}

      {activeSub === 'disponivel' && (
        <div className="user-menu-sub">
          <div className="um-sub-h">
            <span style={{ display: 'inline-block', width: 8, height: 8, borderRadius: '50%', background: pres.cor }} />
            <span>Status</span>
          </div>
          {PRESENCAS.map((p) => {
            const active = presenca === p.id;
            return (
              <button
                key={p.id}
                type="button"
                className={`um-item ${active ? 'active' : ''}`}
                aria-pressed={active}
                onClick={() => escolherPresenca(p.id)}
              >
                <span className="um-status" aria-hidden="true" style={{ background: p.cor }} />
                <span className="label">{p.label}</span>
                {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
              </button>
            );
          })}
        </div>
      )}

      {activeSub === 'aparencia' && <ThemeSubpanel onEscolha={setTemaEfetivo} />}

      {activeSub === 'vibes' && vibe !== undefined && onVibe && (
        <VibesSubpanel vibe={vibe} onVibe={onVibe} />
      )}
    </div>
  );
}

// ── VibesSubpanel — Modo de trabalho (workspace/daylight/focus) ─────────
//
// Promove os 3 vibes do TweaksPanel pro user dropdown (recomendação P2 #7
// auditoria 2026-05-07). Mesma state vive no AppShellV2 — passada via prop.

function VibesSubpanel({
  vibe,
  onVibe,
}: {
  vibe: Vibe;
  onVibe: (v: Vibe) => void;
}) {
  const descriptions: Record<Vibe, string> = {
    workspace: 'Denso e formal — padrão',
    daylight:  'Tons quentes, mais ar',
    focus:     'Alto contraste, monocromático',
  };

  return (
    <div className="user-menu-sub">
      <div className="um-sub-h">
        <Palette size={14} className="ic" />
        <span>Modo de trabalho</span>
      </div>
      {VIBES.map((v) => {
        const active = vibe === v.id;
        return (
          <button
            key={v.id}
            type="button"
            className={`um-item um-cascade-trigger ${active ? 'active' : ''}`}
            onClick={() => onVibe(v.id)}
            aria-pressed={active}
            title={descriptions[v.id]}
          >
            <span
              className="ic"
              style={{
                width: 14,
                height: 14,
                borderRadius: '50%',
                background: vibeAccent(v.id),
                display: 'inline-block',
              }}
              aria-hidden
            />
            <span className="label">
              {v.label}
              <span style={{
                display: 'block',
                fontSize: '10.5px',
                color: 'var(--text-mute)',
                marginTop: 2,
                lineHeight: 1.2,
              }}>
                {descriptions[v.id]}
              </span>
            </span>
            {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
          </button>
        );
      })}
    </div>
  );
}

/** Cor visual do dot por vibe — usa oklch idêntico ao cockpit.css */
function vibeAccent(vibe: Vibe): string {
  switch (vibe) {
    case 'workspace': return 'oklch(0.55 0.15 295)'; // accent default roxo canon (ADR 0190 — era 220 azul)
    case 'daylight':  return 'oklch(0.72 0.13 60)';  // âmbar quente
    case 'focus':     return 'oklch(0.45 0.02 240)'; // cinza-azul dessaturado
  }
}

// ── ThemeSubpanel — plug do useTheme no subpainel Aparência (UI-0011) ─

function lerTemaDoDom(): 'light' | 'dark' {
  if (typeof document === 'undefined') return 'dark';
  return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

function ThemeSubpanel({ onEscolha }: { onEscolha: (t: 'light' | 'dark') => void }) {
  const { effective, setTheme } = useTheme();
  // Duas opções, Escuro primeiro — protótipo `sidebar.jsx` TEMAS (dark é o padrão do
  // projeto, [W] 2026-06-03). A opção "Sistema" saiu do menu: quem tem
  // `ui_theme = null` continua seguindo o SO até escolher.
  // O ✓ segue o tema EFETIVO, não o `mode`: o `mode` vem de `auth.user.ui_theme`
  // (prop) e o setTheme persiste por fetch sem reload do Inertia — ele fica velho
  // até a próxima visita, e o ✓ ficava no tema antigo depois do clique.
  // `effective` é da MESMA instância que chama setTheme, então acompanha o clique.
  const atual = effective;
  const options: Array<{
    key: 'light' | 'dark';
    label: string;
    desc: string;
    Icon: typeof Sun;
  }> = [
    { key: 'dark', label: 'Escuro', desc: 'Padrão do balcão', Icon: Moon },
    { key: 'light', label: 'Claro', desc: 'Escritório, luz alta', Icon: Sun },
  ];

  return (
    <div className="user-menu-sub">
      <div className="um-sub-h">
        <Moon size={14} className="ic" />
        <span>Aparência</span>
      </div>
      {options.map((o) => {
        const active = atual === o.key;
        return (
          <button
            key={o.key}
            type="button"
            className={`um-item um-cascade-trigger ${active ? 'active' : ''}`}
            onClick={() => {
              setTheme(o.key);
              onEscolha(o.key);
            }}
            aria-pressed={active}
            title={o.desc}
          >
            <o.Icon size={14} className="ic" />
            <span className="label">
              {o.label}
              <span style={{
                display: 'block',
                fontSize: '10.5px',
                color: 'var(--text-mute)',
                marginTop: 2,
                lineHeight: 1.2,
              }}>
                {o.desc}
              </span>
            </span>
            {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
          </button>
        );
      })}
    </div>
  );
}

// ── SidebarFooter (superadmin accordion + user dropdown) ────────────────

export function SidebarFooter({
  nome,
  email,
  cargo,
  iniciais,
  superadminItems,
  userMenuItems = [],
  vibe,
  onVibe,
  recolhido = false,
  menuPorRamo = null,
}: {
  nome: string;
  email: string;
  cargo: string;
  iniciais: string;
  /** Esta empresa está no menu por ramo (ADR 0515); nulo para quem não pode trocar. */
  menuPorRamo?: boolean | null;
  /** Menu recolhido: só o avatar, com o anel de uso em cima. */
  recolhido?: boolean;
  superadminItems: ShellMenuItem[];
  userMenuItems?: ShellMenuItem[];
  /** Vibes — quando ambos passados, exibe entrada "Modo de trabalho" no menu user. */
  vibe?: Vibe;
  onVibe?: (v: Vibe) => void;
}) {
  const [openUser, setOpenUser] = useState(false);
  // Plano no lugar do cargo (o cargo segue no menu da conta) e o anel de uso (UC-SB-24).
  const plano = usePlanoDaJana();

  // Sprint 0 (2026-04-27): items superadmin migraram pro user dropdown
  // (logo abaixo de "Meu perfil") — antes ficavam separados num accordion
  // standalone acima do user button, agora consolidados pra rodapé limpo.
  // 2026-05-07: Vibes (Modo de trabalho) também migrou pro user dropdown
  // (recomendação P2 #7 auditoria) — antes só ficava no Tweaks FAB.
  return (
    <div className="sb-user-wrap" data-contract="sb-rodape">
      {/* User dropdown — agora inclui Superadmin entre Meu perfil e Disponível */}
      <div
        className="sb-user"
        style={{ position: 'relative' }}
        // Escolheu uma tela: o menu da conta fecha (antes a recarga da página fechava).
        onClick={(e) => { if ((e.target as Element).closest('a[href]')) setOpenUser(false); }}
      >
        <SidebarUserMenu
          open={openUser}
          onClose={() => setOpenUser(false)}
          nome={nome}
          email={email}
          iniciais={iniciais}
          superadminItems={superadminItems}
          userMenuItems={userMenuItems}
          vibe={vibe}
          onVibe={onVibe}
          menuPorRamo={menuPorRamo}
        />
        <button
          className="sb-user-btn"
          type="button"
          // Espaço para o anel, que fica fora do botão (link dentro de botão não vale). Inline porque
          // o `.sb-user-btn` do cockpit.css está fora de @layer e venceria uma classe utilitária.
          style={plano?.uso && !recolhido ? { paddingRight: 40 } : undefined}
          onClick={() => setOpenUser((v) => !v)}
          // Nome acessível explícito: sem ele o botão só tem nome quando `nome`/`cargo` vêm
          // preenchidos — com usuário sem nome (o tenant de teste, 2026-09-23) o axe acusa
          // button-name CRITICAL. O rótulo contém o nome visível (WCAG 2.5.3 label-in-name).
          aria-label={nome ? `${nome} — menu da conta` : 'Menu da conta'}
          aria-haspopup="menu"
          aria-expanded={openUser}
        >
          <span className="avatar" aria-hidden="true">
            {iniciais}
          </span>
          <div className="who">
            {/* nome por extenso — o protótipo mostra "Wagner Rocha" (2026-09-11).
                `nomeCurto` existia pro rodapé de 26px, que empilhava nome e cargo
                na mesma linha; com o `.who` em coluna o nome inteiro cabe. */}
            {/* Com a Jana, o plano vai na linha de baixo no lugar do cargo (UC-SB-24). Estilo inline:
                as regras do `.who` no cockpit.css estão fora de @layer e venceriam uma utilitária. Cor --sb-text,
                como no protótipo: o --sb-text-dim dava 3,64:1 e o axe do E2E da tela única reprovava a 1440 px. */}
            <b title={nome} style={plano ? { display: 'block', overflow: 'hidden', textOverflow: 'ellipsis' } : undefined}>{nome}</b>
            {plano ? (
              <span className="sb-plano" style={{ display: 'block', marginTop: 3, color: 'var(--sb-text)', fontSize: 'var(--fs-2)' }}>
                {plano.pro ? 'Jana Pro' : 'Jana'}
              </span>
            ) : (
              <small>{cargo}</small>
            )}
            {/* O limite de IA fica à vista, sem depender de passar o mouse: no celular não há mouse. */}
            {plano?.uso && (
              <span className="sb-ia" style={{ display: 'block', marginTop: 3, color: 'var(--sb-text)', fontSize: 'var(--fs-2)' }}>
                IA: {plano.uso.respostas.toLocaleString('pt-BR')} de {plano.uso.franquia.toLocaleString('pt-BR')}
              </span>
            )}
          </div>
          <ChevronUp size={12} />
        </button>
        {plano?.uso && <AnelDeUso respostas={plano.uso.respostas} franquia={plano.uso.franquia} parada={plano.uso.parada} conversa={plano.uso.conversa} pro={plano.pro} />}
      </div>
    </div>
  );
}
/**
 * Alça flutuante de reabrir — só existe no modo `hidden`, quando a `<aside>`
 * inteira sai do DOM. Portada de `prototipo-ui/cowork/Wagner/sidebar.jsx`
 * (`SidebarReopenHandle`), não do bundle do Financeiro.
 *
 * É um `<button>` com nome acessível, e não um `<div>`: sem ela o único caminho
 * de volta seria o atalho ⌘⇧\ — e quem escondeu a sidebar pelo mouse não
 * necessariamente sabe o atalho. Ela é `position: fixed`, logo NÃO é grid item:
 * quem tira a coluna do grid é `.cockpit[data-sidebar="hidden"]` no `cockpit.css`.
 *
 * O `title` sai daqui como expressão JS (`{'...'}`), não como atributo literal:
 * em JSX um atributo `title="(⌘⇧\\)"` é texto HTML e chega ao DOM com as DUAS
 * barras — foi o que medi no próprio protótipo em 2026-09-11 (`title` renderizado
 * como `⌘⇧\\`). Aqui a barra é uma só, como no `.sb-collapse-handle` do shell.
 */
export function SidebarReopenHandle({ onOpen }: { onOpen: () => void }) {
  return (
    <button
      type="button"
      className="sb-reopen-handle"
      onClick={onOpen}
      title={'Mostrar sidebar (⌘⇧\\)'}
      aria-label="Mostrar sidebar"
    >
      <ChevronRight size={12} strokeWidth={2.2} />
    </button>
  );
}
