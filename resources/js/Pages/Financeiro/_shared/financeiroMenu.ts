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

/**
 * Subnav UNIFICADA do Financeiro — fidelidade ao protótipo Cowork aprovado por
 * [W] 2026-06-29 (ADR 0313, supersede_partial da 0180). A 0180 acoplava a barra
 * de abas aos ghosts da entry ATIVA do sidebar (cada tela do Financeiro mostrava
 * só as abas da própria entry). Agora TODA tela do Financeiro renderiza a MESMA
 * barra (a do protótipo). O sidebar segue com as 4 entries flat da 0180
 * (preservado) e `pickFinanceiroEntry` continua resolvendo a entry ativa só pra
 * escolher o PRIMARY contextual por página.
 *
 * Ordem = protótipo (7 primeiras). O restante vai pro overflow `⋯` — Contas a Pagar/
 * Receber, Categorias, Caixa, Extrato etc.
 *
 * Saíram da barra as abas que abrem tela de OUTRO módulo, com header e abas próprios
 * (a barra do Financeiro sumia ao clicar): "Assinaturas" (/recurring-billing, [W]
 * 2026-12-10) e "Gateway" (/settings/payment-gateways, [W] 2026-12-10). As duas seguem
 * na sidebar, e o Gateway também no botão "Gateways" da Cobrança.
 */
// Ícones por aba (fidelidade proto [W] 2026-07-10 — mandato "zerar diferenças"):
// espelham o MENU do protótipo (prototipo-ui/cowork/Wagner/data.jsx:116-121) traduzidos
// pro nome lucide (opt-in via PageHeaderGhost.icon). Conciliação e DRE dividem `doc` e
// Cobrança e Impostos dividem `receipt` porque o protótipo faz assim: trocar é decisão
// de forma, e a forma é do protótipo (UI-0029).
export const FINANCEIRO_SUBNAV_GHOSTS: PageHeaderGhost[] = [
  { key: 'unificado',         label: 'Financeiro',            href: '/financeiro/unificado',    icon: 'banknote' },
  { key: 'cobranca',          label: 'Cobrança',              href: '/financeiro/cobranca',     icon: 'receipt' },
  { key: 'fluxo',             label: 'Fluxo de caixa',        href: '/financeiro/fluxo',        icon: 'chart-column-increasing' },
  { key: 'conciliacao',       label: 'Conciliação',           href: '/financeiro/conciliacao',  icon: 'file' },
  { key: 'dre',               label: 'DRE / Relatórios',      href: '/financeiro/dre',          icon: 'file' },
  { key: 'plano-contas',      label: 'Plano de contas',       href: '/financeiro/plano-contas', icon: 'folder' },
  { key: 'impostos',          label: 'Impostos e obrigações', href: '/financeiro/impostos',     icon: 'receipt' },
  // — abaixo NÃO estão no protótipo: vão pro overflow `⋯` (quantas cabem: FinanceiroAbas).
  // Em DRE e em Relatórios, Relatórios sobe pra depois de "DRE / Relatórios" (`abasDaBarra`) —
  { key: 'contas-pagar',      label: 'Contas a Pagar',        href: '/financeiro/contas-pagar' },
  { key: 'contas-receber',    label: 'Contas a Receber',      href: '/financeiro/contas-receber' },
  { key: 'relatorios',        label: 'Relatórios',            href: '/financeiro/relatorios' },
  { key: 'categorias',        label: 'Categorias',            href: '/financeiro/categorias' },
  { key: 'despesas',          label: 'Despesas',              href: '/expenses' },
  { key: 'categorias-despesa', label: 'Categorias de despesa', href: '/expense-categories' },
  { key: 'exportacao-contabil', label: 'Contabilidade',        href: '/financeiro/exportacao-contabil' },
  { key: 'caixa',             label: 'Caixa',                 href: '/financeiro/caixa' },
  { key: 'extrato',           label: 'Extrato',               href: '/financeiro/extrato' },
  { key: 'contas-bancarias',  label: 'Contas Bancárias',      href: '/financeiro/contas-bancarias' },
  { key: 'contador',          label: 'Contador',              href: '/financeiro/configuracoes/contador' },
];

/** Telas da aba "DRE / Relatórios": nelas, Relatórios vai pra barra logo depois da DRE. */
const FAMILIA_DRE = new Set(['dre', 'relatorios']);

/** Entries do grupo FINANÇAS no menu do servidor (o mesmo filtro de `pickFinanceiroEntry`). */
function entriesFinancas(menu: FinMenuEntry[] | undefined): FinMenuEntry[] {
  return (menu ?? []).filter(
    (m) => m.group === 'fin-op' || m.group === 'financas' || m.label?.toLowerCase() === 'financeiro',
  );
}

/**
 * As abas da barra pra este menu e esta tela:
 *  - só as que o servidor mandou no menu do Financeiro. O `DataController` do Financeiro tira
 *    as que dariam 403 (cada aba declara a permissão da tela) e as de Despesas quando a flag
 *    `useV2FinanceiroDespesas` está desligada (aí /expenses redireciona pra outra tela). A aba
 *    da tela aberta fica sempre: quem está nela pode abri-la;
 *  - sem nenhuma entrada do Financeiro no menu (empresa sem o grupo na sidebar, como o tenant
 *    do E2E), a barra fica com a lista inteira, como era antes do filtro: o filtro só tira o que
 *    o servidor disse que não abre, nunca a barra toda;
 *  - em DRE e em Relatórios, Relatórios vai logo depois de "DRE / Relatórios", pra quem
 *    procura relatório achar ao lado da aba que tem o nome.
 */
export function abasDaBarra(menu: FinMenuEntry[] | undefined, active: string): PageHeaderGhost[] {
  const entradas = entriesFinancas(menu);
  const doServidor = new Set(entradas.flatMap((m) => (m.ghosts ?? []).map((g) => g.key)));
  const abas = entradas.length === 0
    ? [...FINANCEIRO_SUBNAV_GHOSTS]
    : FINANCEIRO_SUBNAV_GHOSTS.filter((g) => g.key === active || doServidor.has(g.key));
  if (!FAMILIA_DRE.has(active)) return abas;
  const relatorios = abas.find((g) => g.key === 'relatorios');
  if (!relatorios) return abas;
  const semRelatorios = abas.filter((g) => g !== relatorios);
  const posDre = semRelatorios.findIndex((g) => g.key === 'dre') + 1;
  return [...semRelatorios.slice(0, posDre), relatorios, ...semRelatorios.slice(posDre)];
}

/**
 * A barra ganha um slot a mais? Sim pra tela fora das 7 fixas (o slot é dela) e pra DRE, onde o
 * slot é de Relatórios: a aba fixa se chama "DRE / Relatórios" (rótulo do protótipo), mas os
 * relatórios do período moram em /financeiro/relatorios (ver `abasDaBarra`).
 */
export function financeiroAbaExtra(active: string): boolean {
  return FAMILIA_DRE.has(active) || !KEYS_FIXAS.includes(active);
}

// ── Barra em linha própria (FinanceiroAbas): quantas abas cabem antes do `⋯ Mais` ──
// Medido em produção 2026-12-09 a 1280px — ver o cabeçalho de FinanceiroAbas.tsx.
/** Abas fixas da barra: as 7 primeiras de FINANCEIRO_SUBNAV_GHOSTS. */
export const FIN_ABAS_FIXAS = 7;
/** Largura de cada aba fixa em px (ícone + rótulo, text-sm) — medida em produção 2026-12-09. */
const LARGURA_FIXA: Record<string, number> = {
  unificado: 110, cobranca: 103, fluxo: 130, conciliacao: 114, dre: 142, 'plano-contas': 140, impostos: 180,
};
/** Keys das 7 abas fixas, na ordem do protótipo. */
const KEYS_FIXAS = FINANCEIRO_SUBNAV_GHOSTS.slice(0, 7).map((g) => g.key);
/** Aba secundária (rótulo até ~22 caracteres, ex. "Categorias de despesa"). */
const LARGURA_SECUNDARIA = 190;
const GAP = 2;
const LARGURA_MAIS = 32;
/** Espaço da barra a 1280px com a sidebar aberta — usado antes da 1ª medição. */
export const FIN_LARGURA_BARRA_1280 = 965;

/**
 * Quantas abas mostrar antes do `⋯`, dado o espaço disponível. `fixas` = keys das abas fixas
 * que a barra tem pra esta pessoa (sem permissão, algumas saem: ver `abasDaBarra`).
 * Usada pelo `FinanceiroAbas` (mora aqui e não no .tsx: módulo de componente só exporta componente).
 */
export function financeiroAbasQueCabem(largura: number, secundaria: boolean, fixas: string[] = KEYS_FIXAS): number {
  const extra = secundaria ? LARGURA_SECUNDARIA + GAP : 0;
  let usado = LARGURA_MAIS;
  let cabem = 0;
  for (const key of fixas.filter((k) => k in LARGURA_FIXA)) {
    const w = LARGURA_FIXA[key] ?? 0;
    if (usado + w + GAP + extra > largura) break;
    usado += w + GAP;
    cabem++;
  }
  // `PageHeaderTabs` põe a aba ativa de fora no ÚLTIMO slot visível: com tela secundária,
  // um slot a mais é o dela. Mínimo 1 pra nunca esconder a aba ativa.
  return Math.max(1, secundaria ? cabem + 1 : cabem);
}
