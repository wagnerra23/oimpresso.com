import * as React from 'react';
import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight, MoreHorizontal } from 'lucide-react';
import { Icon } from '@/Components/Icon';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { SIDEBAR_GROUP_HUE } from '@/Components/cockpit/shared';
import { cn } from '@/Lib/utils';
import { Grid, Inline } from '@/Components/layout';
import { LETRA_DO_SISTEMA, useAbasNoShell, useAbasQueFaltam } from '@/Components/cockpit/menu-por-ramo/menu';

/**
 * PageHeaderTabs — slot action canônico do PageHeader (ADR 0180, 2026-05-21).
 *
 * Layout:
 *   [+ Novo X]  Unificado · Pagar · Receber · Caixa · ⋯ Mais
 *    ▲ primary  ▲ ghost tabs (ARIA tablist)
 *
 * Componentização:
 *   - `primary` → botão colorido com hue OKLCH do grupo (atalho kbd opcional N)
 *   - `ghosts` → tabs ARIA tablist (role=tab/tabpanel, keyboard nav)
 *   - overflow `⋯ Mais` se ghosts.length > maxVisible (default 5)
 *
 * Casa com PageHeader shared via slot `action`. Uso: primary action + tab
 * navigation — pra ações iguais de mesmo peso, o slot aceita botões soltos.
 *
 * Espelha contrato PHP da Fase 1 (App\Sidebar\SidebarMenuItem.primary/ghosts).
 *
 * Uso:
 *   <PageHeader
 *     title="Financeiro"
 *     icon="dollar-sign"
 *     action={
 *       <PageHeaderTabs
 *         primary={{ label: 'Novo título', href: '/financeiro/create', shortcut: 'N' }}
 *         ghosts={[
 *           { key: 'unificado', label: 'Unificado', href: '/financeiro?tab=unificado' },
 *           { key: 'pagar', label: 'Pagar', href: '/financeiro?tab=pagar' },
 *           { key: 'receber', label: 'Receber', href: '/financeiro?tab=receber' },
 *         ]}
 *         activeGhostKey="unificado"
 *         group="financas"
 *       />
 *     }
 *   />
 */
export interface PageHeaderPrimary {
  label: string;
  href: string;
  /** Atalho kbd canon (ex 'N'). Apenas display — listener global em Fase 8. */
  shortcut?: string;
  /**
   * O que o botão faz. `criar` (default) prefixa o rótulo com "+", o sinal de "novo registro".
   * `navegar` tira o "+": o botão só leva a outra tela, e o "+" prometeria uma criação que não
   * acontece (caso do "Painel do ponto", [W] 2026-09-29). Opt-in — quem não declara fica igual.
   */
  acao?: 'criar' | 'navegar';
}

export interface PageHeaderGhost {
  /** kebab-case (espelha App\Sidebar\SidebarGhost). */
  key: string;
  label: string;
  href: string;
  /** OPT-IN: item do menu a que a tela pertence; o ModuleTabs mostra só as abas da mesma área. */
  area?: string;
  /**
   * OPT-IN (fidelidade proto [W] 2026-07-10): nome de ícone lucide (kebab-case,
   * resolvido via `@/Components/Icon`). Sem `icon`, nada muda — telas que não
   * declaram ícone renderizam exatamente como antes. Proto: PageHeaderNav
   * (app.jsx) mostra `{Icon && <Icon size={12}/>}` por aba.
   */
  icon?: string;
  /**
   * OPT-IN: contagem exibida como pill numérico (`.cli-moduletopnav-n` do
   * protótipo cadastro). Base cinza; na aba ATIVA fica roxo (`--accent`) com
   * texto branco. Só renderiza se a tela declarar `badge` — telas sem contagem
   * (Financeiro/Ponto) não mudam.
   */
  badge?: number | string;
  /** OPT-IN: a contagem é de algo esperando a pessoa; sai em vermelho, também na aba ativa. */
  badgeAlerta?: boolean;
  /**
   * OPT-IN: o destino ainda responde a tela antiga (Blade), não Inertia. A aba navega
   * recarregando a página, como o item do sidebar. Sem isto, o `<Link>` do Inertia abria a
   * janela de erro com o HTML/JSON da resposta dentro (CRM, medido em produção 2026-11-25).
   * Quem declara é o DataController, que sabe se a tela nova está ligada para a empresa.
   */
  recarrega?: boolean;
}

/**
 * Item extra (não-navegacional) anexado ao overflow `⋯ Mais` depois dos ghosts
 * excedentes. Pra ações features-específicas que não cabem inline no header
 * (Wagner 2026-05-21 tweak Fase 5 — feature-buttons do Financeiro/Unificado).
 *
 * Renderiza-se como `<DropdownMenuItem onClick={...}>` (não link/href). Use
 * pra ações que abrem dialog/sheet/modal, não pra navegação entre páginas.
 */
export interface PageHeaderOverflowItem {
  key: string;
  label: string;
  icon?: React.ReactNode;
  onClick: () => void;
  title?: string;
}

interface Props {
  primary?: PageHeaderPrimary;
  ghosts?: PageHeaderGhost[];
  activeGhostKey?: string;
  /** Key do grupo do SIDEBAR_GROUP_HUE — define hue OKLCH do primary + ghost ativo. */
  group?: string;
  /** Callback opcional quando ghost é clicado. Default: navegação Inertia via href. */
  onGhostChange?: (key: string) => void;
  /** Quantos ghosts visíveis inline antes do overflow ⋯ Mais. Default 5. */
  maxVisible?: number;
  /**
   * Ações extras renderizadas dentro do overflow `⋯ Mais` (depois dos ghosts
   * excedentes, separadas por divider). Wagner 2026-05-21 tweak Fase 5.
   */
  extraOverflowItems?: PageHeaderOverflowItem[];
  /**
   * Métrica da aba. `default` é a do protótipo do **Clientes**
   * (`clientes-page.css` `.cli-moduletopnav-tab`), fixada por [W] em 2026-07-14 e travada
   * por `tests/pageHeaderTabsDensity.spec.tsx` — não mexa nela sem decisão [W]: são 6 áreas
   * (Financeiro, Forja, Governança, Jana, Patrimônio, Ponto) penduradas neste componente.
   *
   * Em 2026-09-23 [W] decidiu **36px (DS)** para a aba (D-PH-0923, item c — também é o alvo
   * de toque): as DUAS densidades passaram a `h-9` + `padding 0 14px` + `13px`, que é o `md`
   * do `TabBar` do DS e o que o `.cli-moduletopnav-tab` já mede. Até então o `default` era
   * `px-3 py-1.5 text-sm` (~30px) — registro datado, não apagado. Hoje as duas só diferem no
   * peso da aba INATIVA (400 × 500); esse eixo não entrou na decisão e segue como estava.
   *
   * `compact` existe porque a âncora da **Jana** (`jana-merge.jsx` §`JmTabs`) pede
   * `13px/500` com `padding 0 14px`, contra os `14px/400` + `px-3` do Clientes. Divergência
   * medida e registrada em `memory/requisitos/Jana/Index-visual-comparison.md`.
   *
   * ⚠️ **Por que parâmetro e não réplica local:** decisão [W] de 2026-09-18, escolhida sobre
   * as outras três opções que lhe foram apresentadas (deixar como está · componente de abas
   * próprio da Jana · rever o protótipo do Clientes). O `JanaSubNav` **delega inteiramente**
   * a este componente e não tem markup de aba próprio, então "réplica local" aqui custaria
   * duplicar a barra inteira — diferente do `JanaKpiCard`, que replicava um card.
   *
   * ⚠️ **Não vire eixo de opinião.** Um valor novo aqui só entra com âncora de protótipo que
   * o exija; `density` não é dial de gosto, é a forma que a fonte de design daquela área pede.
   */
  density?: 'default' | 'compact';
  /**
   * OPT-IN (Ponto W9, [W] 2026-09-28, ADR 0418): barra de abas com scroll horizontal TAMBÉM no
   * desktop, rolando até a aba ativa — é o que o protótipo do Ponto faz com as suas abas de área.
   * Sem a prop nada muda: o desktop segue `md:overflow-visible` (que existe pra não recortar o
   * menu `⋯ Mais`). Use só quando todas as abas ficam inline (`maxVisible` ≥ nº de abas).
   * Quando elas não cabem, uma seta aparece em cada ponta (UC-CVMENU-03, 2026-12-25): a barra de rolagem é
   * escondida e as últimas abas ficavam cortadas sem nenhum sinal. Cabendo todas, nada muda na barra.
   */
  scrollable?: boolean;
  /**
   * OPT-IN (painel de detalhe do produto, [F] 2026-10-14): cores do `.cli-moduletopnav-tab` do
   * protótipo de TELA em vez das do DS — texto da aba ativa `var(--text)`, hover `var(--text)`, e
   * fundo do contador inativo `var(--border-2)` (o DS usa `--bg-2`; ver o comentário do contador
   * abaixo). Sem a prop nada muda: `'default'` é o de sempre. ⚠️ Desde 2026-12-03 a cor da aba
   * INATIVA (`--text-dim`) é a mesma com e sem `tone` — ela saiu deste opt-in e foi para o
   * `TAB_DENSITY`, porque todas as âncoras a pedem; não ligue `tone` só para ganhar essa cor.
   */
  tone?: 'default' | 'prototype';
  /**
   * Fundo (pílula `--accent-soft` 50%) na aba ativa. Default `true`: é o do protótipo de cadastro
   * (`clientes-page.css`). O protótipo do CRM (`crm-blade.jsx`) marca a ativa SÓ pelo sublinhado,
   * sem fundo (medido em 2026-11-25, pendência CRM-11) — o CRM passa `false`.
   */
  activeFill?: boolean;
  /** Texto do botão das abas excedentes. Sem ele, só o ícone `⋯`. */
  rotuloDoMais?: string;
  /** Quem abre a aba no clique simples, na barra e no Mais. Sem ele, o `<Link>` do Inertia. */
  aoAbrir?: (href: string) => void;
  className?: string;
}

/**
 * Caixa da aba: 36px de altura (D-PH-0923, [W] 2026-09-23 — `TabBar` do DS, tamanho `md`).
 * `inline-flex` é obrigatório: `<a>` é inline e ignora `height`, então `h-9` sozinho seria inerte.
 */
const TAB_BOX = 'inline-flex items-center h-9 leading-none';

/**
 * Métrica por densidade (tamanho de fonte, padding e peso da INATIVA).
 *
 * Cor da aba INATIVA = `var(--text-dim)` nas duas densidades (2026-12-03). É o que todas as
 * âncoras medidas pedem: o `TabBar` do DS (`color: on ? --text : --text-dim`, que o `CliTabs` de
 * Patrimônio/Arquivos embrulha), o `.cli-moduletopnav-tab` de `clientes-page.css` (Clientes, Jana,
 * Produto) e as abas de módulo `.gov-tab`/`.fin-subnav-tab`. Até 2026-12-03 era
 * `text-muted-foreground` — registro datado, não apagado: claro oklch(0.55 0.012 90) → 0.50 0.01 80,
 * escuro 0.74 0.008 240 → 0.72 0.005 90 (tokens gerados de `resources/css/tokens/`).
 */
const TAB_DENSITY: Record<'default' | 'compact', { base: string; inactive: string }> = {
  default: { base: 'px-[14px] text-[13px]', inactive: 'text-[var(--text-dim)]' },
  compact: { base: 'px-[14px] text-[13px]', inactive: 'text-[var(--text-dim)] font-medium' },
};

/** Destino que ainda responde a tela antiga: abre recarregando, na barra e no Mais. `aoAbrir`, quando existe, decide sozinho. */
function abrirAba(ghost: PageHeaderGhost, e: { defaultPrevented: boolean; button: number; ctrlKey: boolean; metaKey: boolean; shiftKey: boolean; altKey: boolean; preventDefault: () => void }, aoAbrir?: (href: string) => void) {
  if (!(aoAbrir || ghost.recarrega) || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
  e.preventDefault();
  if (aoAbrir) aoAbrir(ghost.href);
  else window.location.assign(ghost.href);
}

/** A seta das abas (`w-9`), em px: a mesma altura da aba, alvo de toque de 36px. */
const LARGURA_DA_SETA = 36;

export default function PageHeaderTabs({
  primary,
  ghosts: todas = [],
  activeGhostKey,
  group,
  onGhostChange,
  maxVisible = 5,
  extraOverflowItems = [],
  density = 'default',
  scrollable = false,
  tone = 'default',
  activeFill = true,
  rotuloDoMais,
  aoAbrir,
  className,
}: Props) {
  const [maisAberto, setMaisAberto] = React.useState(false);
  // Menu por ramo (ADR 0511): a aba que a barra do lugar já mostra não se repete aqui.
  const ghosts = useAbasQueFaltam(todas);
  const abasNoShell = useAbasNoShell();
  const tomPrototipo = tone === 'prototype';
  const hue = group ? SIDEBAR_GROUP_HUE[group] : undefined;
  const hueStyle = hue !== undefined ? ({ '--gh': hue } as React.CSSProperties) : undefined;

  // ADR 0182 / Wagner 2026-05-21: auto-promove o ghost ativo pra zona visível
  // (inline) mesmo se ele estiver depois de maxVisible. Sem isso, telas como
  // Conciliação/DRE/Bancos ficavam com active escondido no overflow `⋯ Mais`
  // — usuário não sabia em qual ghost estava.
  const ghostsOrdered = (() => {
    if (!activeGhostKey) return ghosts;
    const activeIdx = ghosts.findIndex((g) => g.key === activeGhostKey);
    if (activeIdx < 0 || activeIdx < maxVisible) return ghosts;
    // Active está no overflow → move pra última posição visível (maxVisible-1)
    const reordered = [...ghosts];
    const [active] = reordered.splice(activeIdx, 1);
    // `activeIdx >= 0` acima garante a aba; o guard só existe pro `noUncheckedIndexedAccess`.
    if (!active) return ghosts;
    reordered.splice(maxVisible - 1, 0, active);
    return reordered;
  })();

  const visibleGhosts = ghostsOrdered.slice(0, maxVisible);
  const overflowGhosts = ghostsOrdered.slice(maxVisible);

  // ── Keyboard nav (left/right/home/end) ──────────────────────────────
  const tablistRef = React.useRef<HTMLDivElement>(null);

  // De que lado ainda há aba escondida. `null` = todas cabem, e as setas nem entram no DOM.
  const [escondidas, setEscondidas] = React.useState<{ antes: boolean; depois: boolean } | null>(null);
  const comSetas = escondidas !== null;

  // `scrollable`: traz a aba ativa pra dentro da faixa visível (protótipo do Ponto). Rola só o
  // container da barra — `scrollIntoView` rolaria a página inteira.
  React.useEffect(() => {
    if (!scrollable) return;
    const lista = tablistRef.current;
    const ativa = lista?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]');
    if (!lista || !ativa) return;
    const fora = ativa.offsetLeft < lista.scrollLeft
      || ativa.offsetLeft + ativa.offsetWidth > lista.scrollLeft + lista.clientWidth;
    if (fora) lista.scrollLeft = ativa.offsetLeft - (lista.clientWidth - ativa.offsetWidth) / 2;
  }, [scrollable, activeGhostKey, comSetas]);

  const totalDeAbas = visibleGhosts.length;
  React.useEffect(() => {
    const lista = tablistRef.current;
    if (!scrollable || !lista) return;
    const medir = () => {
      const sobra = lista.scrollWidth - lista.clientWidth;
      setEscondidas((atual) => {
        // Com as setas na tela a barra perde a largura das duas: elas só saem quando tudo caberia sem elas.
        if (sobra <= (atual ? 2 * LARGURA_DA_SETA : 0) + 1) return null;
        const novo = { antes: lista.scrollLeft > 1, depois: lista.scrollLeft < sobra - 1 };
        return atual && atual.antes === novo.antes && atual.depois === novo.depois ? atual : novo;
      });
    };
    medir();
    lista.addEventListener('scroll', medir, { passive: true });
    const vigia = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(medir);
    vigia?.observe(lista);
    return () => {
      lista.removeEventListener('scroll', medir);
      vigia?.disconnect();
    };
  }, [scrollable, totalDeAbas]);
  const correr = (lado: 1 | -1) => {
    const lista = tablistRef.current;
    if (lista) lista.scrollTo({ left: lista.scrollLeft + lado * lista.clientWidth * 0.7, behavior: 'smooth' });
  };
  // `HTMLElement`, não `HTMLAnchorElement`: o `<Link>` do Inertia tipa o evento como genérico
  // (ele pode renderizar outro elemento). Aqui só se usa `e.key` e `preventDefault()`.
  const onKeyDownTab = (e: React.KeyboardEvent<HTMLElement>, idx: number) => {
    const tabs = tablistRef.current?.querySelectorAll<HTMLAnchorElement>('[role="tab"]');
    if (!tabs?.length) return;
    let next = idx;
    switch (e.key) {
      case 'ArrowLeft':  next = (idx - 1 + tabs.length) % tabs.length; break;
      case 'ArrowRight': next = (idx + 1) % tabs.length; break;
      case 'Home':       next = 0; break;
      case 'End':        next = tabs.length - 1; break;
      default: return;
    }
    e.preventDefault();
    tabs[next]?.focus();
  };

  const barra = (
    <div
      className={cn('flex items-center gap-2 flex-wrap md:flex-nowrap', className)}
      style={hueStyle}
    >
      {/* ── Primary: + Novo X colorido com hue OKLCH do grupo ── */}
      {primary && (
        <Button
          asChild
          size="sm"
          style={
            hue !== undefined
              ? {
                  backgroundColor: `oklch(0.6 0.15 ${hue})`,
                  color: 'oklch(0.99 0 0)',
                }
              : undefined
          }
          className="font-medium shrink-0"
        >
          <Link href={primary.href}>
            <span>{primary.acao === 'navegar' ? '' : '+ '}{primary.label}</span>
            {primary.shortcut && (
              <kbd className="ml-2 px-1.5 py-0.5 text-[10px] font-mono rounded bg-black/20 border border-white/20">
                {primary.shortcut}
              </kbd>
            )}
          </Link>
        </Button>
      )}

      {/* ── Separador vertical entre primary e ghosts ── */}
      {primary && visibleGhosts.length > 0 && (
        <div className="hidden md:block w-px h-6 bg-border shrink-0" aria-hidden />
      )}

      {/* ── Ghost tabs ARIA tablist ── */}
      {/* O ⋯ Mais fica FORA do tablist: dentro dele, um <button> sem role=tab quebra a regra
          aria-required-children (axe CRITICAL medido na sub-nav do Financeiro, 2026-12-09).
          O par tablist + Mais divide a linha; o tablist encolhe e rola, o Mais fica visível. */}
      {(visibleGhosts.length > 0 || (abasNoShell && extraOverflowItems.length > 0)) && (
        <Inline gap={0} className="gap-0.5 min-w-0">
          {escondidas && <SetaDasAbas lado="antes" ativa={escondidas.antes} aoClicar={() => correr(-1)} />}
          {visibleGhosts.length > 0 && <div
            ref={tablistRef}
            role="tablist"
            aria-label="Visão da página"
            className={cn(
              'flex items-center gap-0.5 min-w-0',
              // Mobile: scroll-x snap quando ghosts não cabem (ADR 0180 mobile-aware)
              scrollable ? 'overflow-x-auto relative' : 'overflow-x-auto md:overflow-visible',
              'snap-x snap-mandatory md:snap-none',
              '[scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
            )}
          >
            {visibleGhosts.map((ghost, idx) => {
              const isActive = ghost.key === activeGhostKey;
              return (
                <Link
                  key={ghost.key}
                  href={ghost.href}
                  role="tab"
                  aria-selected={isActive}
                  tabIndex={isActive ? 0 : -1}
                  onKeyDown={(e) => onKeyDownTab(e, idx)}
                  onClick={(e) => {
                    if (onGhostChange) {
                      e.preventDefault();
                      onGhostChange(ghost.key);
                      return;
                    }
                    // O `<Link>` só deixa de interceptar quando o clique já veio com defaultPrevented
                    // (`shouldIntercept` do @inertiajs/core). Clique com Ctrl/Cmd/Shift ou botão do
                    // meio o Inertia já não intercepta: o navegador abre a aba nova sozinho.
                    abrirAba(ghost, e, aoAbrir);
                  }}
                  className={cn(
                    // Até 2026-09-23 o `inline-flex` só entrava com `icon`/`badge`, para não mexer
                    // na altura de toda tela (revisão coordenador 2026-07-10). A decisão D-PH-0923
                    // (aba 36px) mexe DE PROPÓSITO: agora a caixa é sempre `TAB_BOX`, e o gap só
                    // entra quando há ícone ou contador a espaçar.
                    TAB_BOX,
                    ghost.icon || ghost.badge != null ? 'gap-1.5' : '',
                    // Fiel ao protótipo `.cli-moduletopnav-tab`: slim, RETO (sem border-radius)
                    // e `-mb-px` pra o underline da aba ativa colar/sobrepor a linha da base.
                    TAB_DENSITY[density].base,
                    'whitespace-nowrap snap-start -mb-px',
                    'transition-colors border-b-2 border-transparent',
                    tomPrototipo ? 'hover:bg-accent hover:text-[var(--text)]' : 'hover:bg-accent hover:text-accent-foreground',
                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    // Fidelidade ao protótipo cadastro (`clientes-page.css` `.cli-moduletopnav-tab.active`)
                    // [W] 2026-07-14: aba ATIVA = texto foreground (var(--text) do protótipo, branco)
                    // + peso 600 + underline roxo `--accent` — o MESMO valor do botão
                    // PageHeaderPrimary (ADR 0190). NÃO `text-primary`/`border-b-primary`: o
                    // token `--primary` resolve pra oklch(0.70 …) e destoava do botão (2 roxos no
                    // header). `hue` segue só pro botão primary colorido (out of scope).
                    isActive
                      ? cn('text-foreground font-semibold', tomPrototipo && 'text-[var(--text)]')
                      : TAB_DENSITY[density].inactive,
                  )}
                  style={
                    isActive
                      ? {
                          // Fiel ao protótipo `.cli-moduletopnav-tab.active` (clientes-page.css):
                          // underline `var(--accent)` + pill `color-mix(--accent-soft 50%)`. Os tokens
                          // vivem na camada gerada do `.cockpit` (AppShellV2 embrulha todo o app —
                          // _generated-cockpit-{light,dark}.css). Antes eram literais hardcodados
                          // oklch(0.55 0.15 295); bindados no token pra o dark fluir de UM lugar só —
                          // `--accent-soft` escurece no dark (0.95→0.32) e o pill fica legível.
                          // Light idêntico p/ underline (var(--accent)==0.55 0.15 295); pill segue o
                          // protótipo (accent-soft 50%). Harness claro+escuro com tokens reais em [W].
                          borderBottomColor: 'var(--accent)',
                          backgroundColor: activeFill ? 'color-mix(in oklch, var(--accent-soft) 50%, transparent)' : undefined,
                        }
                      : undefined
                  }
                >
                  {ghost.icon && (
                    <Icon
                      name={ghost.icon}
                      size={13}
                      className="shrink-0"
                      // ícone roxo na aba ativa (`.cli-moduletopnav-tab.active svg{color:var(--accent)}`)
                      style={isActive ? { color: 'var(--accent)' } : undefined}
                      aria-hidden
                    />
                  )}
                  {ghost.label}
                  {ghost.badge != null && (
                    <span
                      className={cn(
                        'ml-1.5 inline-block rounded-full px-1.5 min-w-[18px] text-center text-[10.5px] leading-[1.4] font-semibold tabular-nums',
                        // `.cli-moduletopnav-n` do protótipo de tela tem `padding: 1px 6px`; o `TabBar` do DS,
                        // `0 6px`. Sem o 1px o contador sai 2px mais baixo que no protótipo (14,7 × 16,7px).
                        // Só com `tone="prototype"`, como o fundo `--border-2` abaixo: as outras telas seguem o DS.
                        tomPrototipo && 'py-px',
                      )}
                      // Pill do contador. Autoridade do token = componente `TabBar` do DS
                      // (`components/TabBar/TabBar.jsx`, ramo `t.count != null`): ativo
                      // `--accent`/`--accent-fg`, inativo `--bg-2`/`--text-dim`.
                      // Divergencia conhecida, resolvida a favor do DS: o proto de TELA
                      // `.cli-moduletopnav-n` (clientes-page.css:114) escreve `--border-2` no fundo
                      // inativo. Os dois arquivos foram lidos em 2026-09-04; o componente do DS manda
                      // sobre o CSS de uma tela. Se um dia o DS mudar, este ramo o segue.
                      // Historico: o ramo INATIVO nasceu no #4281 (2026-07-14) com os literais
                      // oklch(0.32 0.01 240)/oklch(0.70 0.01 240) — a resolucao DARK congelada, que
                      // no LIGHT saia quase preta (L 0.32) sobre tela clara. Bindado em token em
                      // 2026-09-04. (O `primary` acima segue com literal oklch por hue dinamico —
                      // fora do escopo; aqui o alvo e so o pill do contador.)
                      style={
                        ghost.badgeAlerta
                          ? { backgroundColor: 'var(--color-destructive-soft)', color: 'var(--color-destructive-fg)' }
                          : isActive
                          ? { backgroundColor: 'var(--accent)', color: 'var(--accent-fg)' }
                          : { backgroundColor: tomPrototipo ? 'var(--border-2)' : 'var(--bg-2)', color: 'var(--text-dim)' }
                      }
                    >
                      {/* Número com ponto de milhar, como o título ao lado ("13.428", não "13428"
                          — medição de Contatos 2026-11-25, A-11). Texto passa como veio. */}
                      {typeof ghost.badge === 'number' ? ghost.badge.toLocaleString('pt-BR') : ghost.badge}
                      {ghost.badgeAlerta && <span className="sr-only"> esperando você</span>}
                    </span>
                  )}
                </Link>
              );
            })}
          </div>}

          {escondidas && <SetaDasAbas lado="depois" ativa={escondidas.depois} aoClicar={() => correr(1)} />}

          {/* ── Overflow ⋯ Mais (ghosts excedentes + ações extras) — irmão do tablist ── */}
          {(overflowGhosts.length > 0 || extraOverflowItems.length > 0) && (
            <DropdownMenu open={maisAberto} onOpenChange={setMaisAberto}>
              <DropdownMenuTrigger asChild>
                <button
                  type="button"
                  className={cn(
                    'px-2 py-1.5 text-sm text-muted-foreground rounded-md',
                    'hover:bg-accent hover:text-accent-foreground shrink-0',
                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                  )}
                  aria-label={`Mais ${overflowGhosts.length + extraOverflowItems.length} opções`}
                >
                  {rotuloDoMais ? <span className="inline-flex items-center gap-1 text-[13px]">{rotuloDoMais}<ChevronDown size={14} aria-hidden /></span> : <MoreHorizontal size={16} />}
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className={cn('min-w-44', rotuloDoMais && LETRA_DO_SISTEMA)}>
                {overflowGhosts.map((ghost) => (
                  <DropdownMenuItem key={ghost.key} asChild>
                    <Link href={ghost.href} onClick={(e) => { abrirAba(ghost, e, aoAbrir); setMaisAberto(false); }}>
                      {ghost.icon && <Icon name={ghost.icon} size={13} className="mr-2 shrink-0" aria-hidden />}
                      {ghost.label}
                    </Link>
                  </DropdownMenuItem>
                ))}
                {overflowGhosts.length > 0 && extraOverflowItems.length > 0 && (
                  <DropdownMenuSeparator />
                )}
                {extraOverflowItems.map((item) => (
                  <DropdownMenuItem
                    key={item.key}
                    onClick={item.onClick}
                    title={item.title}
                  >
                    {item.icon && <span className="mr-2 inline-flex">{item.icon}</span>}
                    {item.label}
                  </DropdownMenuItem>
                ))}
              </DropdownMenuContent>
            </DropdownMenu>
          )}
        </Inline>
      )}
    </div>
  );

  // `scrollable` num grid de 1 coluna `minmax(0,1fr)`: sem ele o min-content da faixa (as 12 abas do Ponto,
  // ~1492px) sobe até o wrapper `mx-auto` da página — que dentro do `main` flex-coluna não
  // estica, vira fit-content — e a PÁGINA ganha rolagem horizontal. Medido em prod
  // (2026-09-29, /ponto/colaboradores, 1280): `main` 1020 × scrollWidth 1280 antes; 1020 × 1020
  // com o grid, a faixa rolando dentro dela (924 visíveis de 1492). O grid zera a contribuição
  // min-content e preserva a max-content, então o wrapper segue ocupando a largura disponível.
  // `<Grid cols={1}>` = `grid-cols-1` = `repeat(1, minmax(0, 1fr))` no Tailwind v4.
  return scrollable ? <Grid cols={1} gap={0}>{barra}</Grid> : barra;
}

/** Seta que corre a barra de abas. Fora do tablist, como o ⋯ Mais: botão dentro dele quebra a regra de ARIA. */
function SetaDasAbas({ lado, ativa, aoClicar }: { lado: 'antes' | 'depois'; ativa: boolean; aoClicar: () => void }) {
  const Seta = lado === 'antes' ? ChevronLeft : ChevronRight;
  return (
    <button
      type="button"
      onClick={aoClicar}
      disabled={!ativa}
      aria-label={lado === 'antes' ? 'Ver as abas anteriores' : 'Ver mais abas'}
      className={cn(
        'inline-flex h-9 w-9 shrink-0 items-center justify-center text-foreground hover:bg-accent disabled:opacity-25 disabled:hover:bg-transparent',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
      )}
    >
      <Seta size={18} aria-hidden />
    </button>
  );
}
