// Seleção da entry do grupo FINANÇAS pra montar o sub-nav do Financeiro.
//
// ADR 0180 (2026-05-26) dividiu o grupo FINANÇAS em 4 entries FLAT (Caixa / Cobrança /
// Financeiro / Cobrança Recorrente), cada uma com seus próprios ghosts e keys ÚNICAS.
// O `.find(group === 'financas')` antigo (em FinanceiroSubNav) pegava SEMPRE a 1ª entry
// do grupo (Caixa) → toda página de Cobrança/Financeiro (Unificado, Fluxo, DRE, Impostos,
// Plano de Contas, Contas a Pagar…) renderizava as abas do CAIXA e não destacava nada.
// Regressão silenciosa desde o split (só as 4 telas do próprio Caixa funcionavam, por
// sorte de ser a 1ª). Detectada em prod 2026-06-16 (WR2 Sistemas vs cache antigo do ROTA LIVRE).
//
// Módulo PURO (só `import type` → zero runtime React) pra ser testável direto:
// tests/financeiroSubNav.spec.ts.

import type { PageHeaderGhost, PageHeaderPrimary } from '@/Components/shared/PageHeaderTabs';

export type FinMenuEntry = {
  label: string;
  group?: string;
  primary?: PageHeaderPrimary;
  ghosts?: PageHeaderGhost[];
};

/**
 * Seleciona a entry DONA do `active` (a que tem um ghost com esse key — keys são únicas
 * por entry pós-ADR 0180); fallback: a entry "Financeiro" (hub) e, por último, a 1ª do
 * grupo FINANÇAS. Devolve `undefined` se não há entry de FINANÇAS (ex sem permissão).
 */
export function pickFinanceiroEntry(
  menu: FinMenuEntry[] | undefined,
  active: string,
): FinMenuEntry | undefined {
  const fin = (menu ?? []).filter(
    (m) => m.group === 'fin-op' || m.group === 'financas' || m.label?.toLowerCase() === 'financeiro',
  );
  return (
    fin.find((m) => m.ghosts?.some((g) => g.key === active)) ??
    fin.find((m) => m.label?.toLowerCase() === 'financeiro') ??
    fin[0]
  );
}

/*
 * Abas do Financeiro por ASSUNTO ([W] 2026-12-10, "Reorganizar"). Antes (ADR 0313) toda tela
 * do Financeiro mostrava a mesma barra do protótipo, que misturava operar (Cobrança), analisar
 * (DRE), o banco (Conciliação) e configurar (Plano de contas). Agora:
 *   - a sidebar diz o assunto: Caixa (o PDV, sem abas) · Financeiro · Banco;
 *   - a barra mostra as abas do assunto da tela aberta (`abasDaBarra`);
 *   - a configuração do Financeiro sai das abas e vai para o botão "Configurar" (`configurarDaBarra`).
 * O servidor (`Modules/Financeiro/Http/Controllers/DataController.php`) manda as mesmas
 * entradas, sem as abas que dariam 403; aqui fica só a ordem, o rótulo e o ícone de cada aba.
 *
 * Ícones: os do protótipo (data.jsx), traduzidos pro nome lucide (PageHeaderGhost.icon).
 */
const aba = (key: string, label: string, href: string, icon?: string): PageHeaderGhost =>
  icon ? { key, label, href, icon } : { key, label, href };

/** Financeiro: operar e analisar. */
export const ABAS_FINANCEIRO: PageHeaderGhost[] = [
  aba('unificado', 'Lançamentos', '/financeiro/unificado', 'banknote'),
  aba('cobranca', 'Cobrança', '/financeiro/cobranca', 'receipt'),
  aba('fluxo', 'Fluxo de caixa', '/financeiro/fluxo', 'chart-column-increasing'),
  aba('dre', 'DRE', '/financeiro/dre', 'file'),
  aba('relatorios', 'Relatórios', '/financeiro/relatorios', 'file'),
  aba('impostos', 'Impostos e obrigações', '/financeiro/impostos', 'receipt'),
  // Some quando a Receber for redirecionada para a aba "A receber" da Unificada.
  aba('contas-receber', 'Contas a Receber', '/financeiro/contas-receber'),
  // Só vem do servidor com a flag `useV2FinanceiroDespesas` ligada (sem ela, /expenses redireciona).
  aba('despesas', 'Despesas', '/expenses'),
  aba('exportacao-contabil', 'Contabilidade', '/financeiro/exportacao-contabil'),
];

/** Banco: o que o banco diz, o casamento com os títulos e as contas. */
export const ABAS_BANCO: PageHeaderGhost[] = [
  aba('extrato', 'Extrato', '/financeiro/extrato', 'list'),
  aba('conciliacao', 'Conciliação', '/financeiro/conciliacao', 'file'),
  aba('contas-bancarias', 'Contas bancárias', '/financeiro/contas-bancarias', 'landmark'),
];

/** Configuração do Financeiro: fica no botão "Configurar", não nas abas. */
export const CONFIGURAR_FINANCEIRO: PageHeaderGhost[] = [
  aba('plano-contas', 'Plano de contas', '/financeiro/plano-contas', 'folder'),
  aba('categorias', 'Categorias', '/financeiro/categorias', 'folder'),
  aba('categorias-despesa', 'Categorias de despesa', '/expense-categories', 'folder'),
  aba('gateway', 'Gateway de pagamento', '/settings/payment-gateways', 'credit-card'),
  aba('contador', 'Contador', '/financeiro/configuracoes/contador', 'user'),
];

/** Todas as telas do Financeiro (o Caixa não tem barra: é a gaveta do PDV, sozinho na sidebar). */
export const FINANCEIRO_SUBNAV_GHOSTS: PageHeaderGhost[] = [
  ...ABAS_FINANCEIRO,
  ...ABAS_BANCO,
  aba('caixa', 'Caixa', '/financeiro/caixa'),
  ...CONFIGURAR_FINANCEIRO,
];

export type FinanceiroAssunto = 'financeiro' | 'banco' | 'caixa';

const KEYS_BANCO = new Set(ABAS_BANCO.map((g) => g.key));
const KEYS_CONFIGURAR = new Set(CONFIGURAR_FINANCEIRO.map((g) => g.key));

/** O assunto da tela aberta. Tela que não está em lista nenhuma é do Financeiro. */
export function assuntoDe(active: string): FinanceiroAssunto {
  if (active === 'caixa') return 'caixa';
  return KEYS_BANCO.has(active) ? 'banco' : 'financeiro';
}

/** Entries do grupo FINANÇAS no menu do servidor (o mesmo filtro de `pickFinanceiroEntry`). */
function entriesFinancas(menu: FinMenuEntry[] | undefined): FinMenuEntry[] {
  return (menu ?? []).filter(
    (m) => m.group === 'fin-op' || m.group === 'financas' || m.label?.toLowerCase() === 'financeiro',
  );
}

function keysDoServidor(menu: FinMenuEntry[] | undefined): Set<string> {
  return new Set(entriesFinancas(menu).flatMap((m) => (m.ghosts ?? []).map((g) => g.key)));
}

/**
 * As abas da barra pra este menu e esta tela: as do assunto da tela aberta, só as que o servidor
 * mandou (ele tira as que dariam 403 e a de Despesas com a flag desligada). A aba aberta fica
 * sempre: quem está nela pode abri-la. Numa tela de configuração (Plano de contas…), a barra é a
 * do Financeiro e a tela aberta entra no fim, marcada. O Caixa não tem barra (lista vazia).
 */
export function abasDaBarra(menu: FinMenuEntry[] | undefined, active: string): PageHeaderGhost[] {
  const assunto = assuntoDe(active);
  if (assunto === 'caixa') return [];
  const doServidor = keysDoServidor(menu);
  const lista = assunto === 'banco' ? ABAS_BANCO : ABAS_FINANCEIRO;
  const abas = lista.filter((g) => g.key === active || doServidor.has(g.key));
  const config = CONFIGURAR_FINANCEIRO.find((g) => g.key === active);
  return config ? [...abas, config] : abas;
}

/** Itens do botão "Configurar": só na barra do Financeiro, e só os que o servidor mandou. */
export function configurarDaBarra(menu: FinMenuEntry[] | undefined, active: string): PageHeaderGhost[] {
  if (assuntoDe(active) !== 'financeiro') return [];
  const doServidor = keysDoServidor(menu);
  return CONFIGURAR_FINANCEIRO.filter((g) => doServidor.has(g.key));
}

/** A tela aberta é de configuração? (o botão "Configurar" fica marcado) */
export function ehConfiguracao(active: string): boolean {
  return KEYS_CONFIGURAR.has(active);
}

// ── Barra em linha própria (FinanceiroAbas): quantas abas cabem antes do `⋯ Mais` ──
// Larguras medidas em produção 2026-12-09 a 1280px (ícone + rótulo, text-sm): "Financeiro"
// 110px, "Impostos e obrigações" 180px. A estimativa abaixo passa por esses pontos; se o
// estilo da aba mudar, re-meça — errar pra menos põe o `⋯` fora da tela (bug de 2026-12-09).
const GAP = 2;
const LARGURA_MAIS = 32;
/** Botão "Configurar" à direita da barra (ícone + rótulo). */
export const LARGURA_CONFIGURAR = 120;
/** Espaço da barra a 1280px com a sidebar aberta — usado antes da 1ª medição. */
export const FIN_LARGURA_BARRA_1280 = 965;

/** Largura estimada de uma aba: padding + ícone + ~7,4px por caractere. */
export function larguraAba(g: Pick<PageHeaderGhost, 'label' | 'icon'>): number {
  return Math.round((g.icon ? 30 : 12) + 7.4 * g.label.length);
}

/**
 * Quantas abas mostrar antes do `⋯`, dado o espaço disponível. `PageHeaderTabs` põe a aba ativa
 * de fora no ÚLTIMO slot visível; aí a conta reserva a largura dela. Mínimo 1: nunca esconde a ativa.
 * Usada pelo `FinanceiroAbas` (mora aqui e não no .tsx: módulo de componente só exporta componente).
 */
export function financeiroAbasQueCabem(largura: number, abas: PageHeaderGhost[], active: string, reservado = 0): number {
  const total = abas.reduce((t, g) => t + larguraAba(g) + GAP, reservado);
  if (total <= largura) return Math.max(1, abas.length);
  // Sobra aba pro `⋯`: conta com o `⋯` reservado.
  let usado = reservado + LARGURA_MAIS + GAP;
  let cabem = 0;
  for (const g of abas) {
    const w = larguraAba(g) + GAP;
    if (usado + w > largura) break;
    usado += w;
    cabem++;
  }
  const idx = abas.findIndex((g) => g.key === active);
  const ultimo = abas[cabem - 1];
  const ativa = abas[idx];
  // A ativa de fora toma o último slot: tira mais um se a troca estoura o espaço.
  if (idx >= cabem && ultimo && ativa && usado - larguraAba(ultimo) + larguraAba(ativa) > largura) cabem--;
  return Math.max(1, cabem);
}
