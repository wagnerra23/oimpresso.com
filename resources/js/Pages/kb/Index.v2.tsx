// @memcofre
//   tela: /kb (port tri-pane do Cowork [CC]); /kb/v2 e /sops são 302 para /kb
//   module: KB
//   stories: ONDA 2 KB-Unificado (BRIEFING.md, ADR 0149 proposal)
//   charter: resources/js/Pages/kb/Index.v2.charter.md
//   adrs: 0039 (cockpit), 0093 (multi-tenant Tier 0), 0104 (MWART), 0114 (gate visual)
//
// V2 ONDA 2 — port do protótipo Cowork prototipo-ui/cowork/Wagner/kb-page.jsx
// pra Inertia React 19 + TS estrito + AppShellV2 + tokens canon OKLCH hue 240.
//
// Desde 2026-12-17 ([W]: "Fica a v2") é a única tela do KB: a antiga (kb/Index.tsx) saiu.
//
// Backend (ONDA 1 — 2026-07-29): /kb servido por KbController@indexV2 (dado real) e
// o LEITOR do corpo por GET /kb/nodes/{slug} (KbNodeController@show → JOIN
// mcp_memory_documents.content_md), consumido pelo NodeReader via `useKbNodeBody`.
// Trilhas e árvores de decisão chegam do controller como props adiadas (paths, decision_trees).
// Só sem props (fora do controller: storybook/dev) a página cai nos MOCK_*.

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Inline } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import * as React from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import {
  Search,
  Map as MapIcon,
  Wrench,
  HeartPulse,
  Network,
  BookOpen,
} from 'lucide-react';

import CategorySidebar from './_components/CategorySidebar';
import NodeList from './_components/NodeList';
import NodeReader from './_components/NodeReader';
import KbCommandPalette from './_components/KbCommandPalette';
import PathsDialog from './_components/PathsDialog';
import TroubleshooterDialog from './_components/TroubleshooterDialog';
import HealthPanel from './_components/HealthPanel';

import {
  computeMockKpis,
  computeMockTagsTop,
  deriveSubcategoryId,
  MOCK_CATEGORIES,
  MOCK_NODES,
  MOCK_PATHS,
  MOCK_SUBCATEGORIES,
  MOCK_TROUBLESHOOTERS,
} from './_lib/mockData';
import type {
  KbCategory,
  KbIndexProps,
  KbNode,
} from './_lib/types';
import { fromDecisionTree } from './_lib/arvoreDeDecisao';
import { findCategoryBySlug, fuzzyMatch, numBR } from './_lib/helpers';
import { useKbFavorites } from './_lib/useKbFavorites';
import { useKbRecent } from './_lib/useKbRecent';
import { useKbKeyboardNav } from './_lib/useKbKeyboardNav';

import '../../../css/kb.css';

type SortOption = 'recent' | 'popular' | 'helpful' | 'outdated';

// ──────────────────────────────────────────────────────────────────
// Página
// ──────────────────────────────────────────────────────────────────

function KbIndexV2(props: KbIndexProps) {
  // ── Resolver props vs mock fallback ─────────────────────────────
  const usingMock = !props.nodes;
  const categories: KbCategory[] = props.categories ?? MOCK_CATEGORIES;
  const subcategories = props.subcategories ?? MOCK_SUBCATEGORIES;
  // Vindo do controller, nunca cai em exemplo: `undefined` = ainda carregando (Inertia::defer),
  // `[]` = a empresa não tem trilha/árvore. O MOCK_* só vale fora do controller (usingMock).
  const paths = usingMock ? MOCK_PATHS : props.paths;
  const troubleshooters = React.useMemo(
    () => (usingMock ? MOCK_TROUBLESHOOTERS : props.decision_trees?.map(fromDecisionTree)),
    [usingMock, props.decision_trees],
  );
  const baseNodes: KbNode[] = (props.nodes?.data as KbNode[]) ?? MOCK_NODES;
  const pinnedNodes = props.pinned ?? baseNodes.filter((n) => n.pinned);
  const can = props.can ?? {
    write: true,
    publish_path: true,
    publish_troubleshoot: true,
    ai_ask: true,
    graph_view: true,
    favorite: true,
    comment: true,
  };

  // KPIs e tags top — vêm do server ou são computados
  const kpis = props.kpis ?? computeMockKpis(baseNodes);
  // Filtro, ⌘K e contagens só enxergam o que veio. Se o servidor tem mais, a tela diz (US-KB-008).
  const totalNoServidor = props.nodes?.total ?? baseNodes.length;
  const listaIncompleta = totalNoServidor > baseNodes.length;
  const tagsTop = props.tags_top ?? computeMockTagsTop(baseNodes, 16);

  // ── Estado de UI ────────────────────────────────────────────────
  const filtersInit = props.filters ?? {};
  const [searchInput, setSearchInput] = React.useState(filtersInit.q ?? '');
  const [activeCategorySlug, setActiveCategorySlug] = React.useState<string>(
    filtersInit.category ?? 'all',
  );
  const [activeSubcategorySlug, setActiveSubcategorySlug] = React.useState<
    string | null
  >(filtersInit.subcategory ?? null);
  const [activeTag, setActiveTag] = React.useState<string | null>(
    filtersInit.tag ?? null,
  );
  const [sortBy, setSortBy] = React.useState<SortOption>(
    (filtersInit.sort as SortOption) ?? 'recent',
  );
  const [expandedCats, setExpandedCats] = React.useState<Record<string, boolean>>(
    {},
  );
  const [activeNodeId, setActiveNodeId] = React.useState<number | null>(null);

  const [paletteOpen, setPaletteOpen] = React.useState(false);
  const [pathsOpen, setPathsOpen] = React.useState(false);
  const [troubleOpen, setTroubleOpen] = React.useState(false);
  const [healthOpen, setHealthOpen] = React.useState(false);
  // "Perguntar ao KB" e "Novo SOP" (composer) ficam fora até a decisão B9 de [W] sobre quais
  // vistas do protótipo entram: o botão existia e não abria nada (charter §6, sem botão morto).

  // Mobile pane (cats | list | reader)
  const [mobileView, setMobileView] = React.useState<'cats' | 'list' | 'reader'>(
    'list',
  );

  const { favs, isFav, toggleFav } = useKbFavorites();
  const { recent, pushRecent } = useKbRecent();

  const searchInputRef = React.useRef<HTMLInputElement | null>(null);

  // ── Debounce da busca (350ms) — V1 client-side ───────────────────
  // Quando backend Agent A entregar, trocar pra `router.get('/kb/v2', { q })`
  // com `preserveScroll/preserveState/only:['nodes']`.
  const [debouncedQuery, setDebouncedQuery] = React.useState(searchInput);
  React.useEffect(() => {
    const t = setTimeout(() => setDebouncedQuery(searchInput), 350);
    return () => clearTimeout(t);
  }, [searchInput]);

  // ── Filtragem client-side em mock mode ──────────────────────────
  // Quando props.nodes vier, lista já vem filtrada do server. Mantemos
  // filtragem local APENAS pro sort secundário + tag filter (que server
  // pode ainda não suportar).
  const filteredNodes = React.useMemo<KbNode[]>(() => {
    let xs = baseNodes.filter((n) => n.status !== 'deleted');

    if (activeCategorySlug !== 'all') {
      const cat = findCategoryBySlug(categories, activeCategorySlug);
      if (cat) xs = xs.filter((n) => n.category_id === cat.id);
    }

    if (activeSubcategorySlug) {
      // derivação client-side via auto_match (mockData helper)
      xs = xs.filter((n) => {
        const derived = deriveSubcategoryId(n, subcategories);
        if (derived === null) return false;
        const sub = subcategories.find((s) => s.id === derived);
        return sub?.slug === activeSubcategorySlug;
      });
    }

    if (activeTag) {
      xs = xs.filter((n) => (n.tags ?? []).includes(activeTag));
    }

    if (debouncedQuery.trim()) {
      xs = xs.filter((n) => fuzzyMatch(n, debouncedQuery));
    }

    // sort: pinned topo sempre, depois critério
    return [...xs].sort((a, b) => {
      if (a.pinned && !b.pinned) return -1;
      if (b.pinned && !a.pinned) return 1;
      switch (sortBy) {
        case 'popular':
          return b.reads_count - a.reads_count;
        case 'helpful':
          return b.helpful_count - a.helpful_count;
        case 'outdated':
          return b.outdated_votes - a.outdated_votes;
        default:
          return (
            new Date(b.updated_at ?? 0).getTime() -
            new Date(a.updated_at ?? 0).getTime()
          );
      }
    });
  }, [
    baseNodes,
    activeCategorySlug,
    activeSubcategorySlug,
    activeTag,
    debouncedQuery,
    sortBy,
    categories,
    subcategories,
  ]);

  const activeNode = activeNodeId
    ? baseNodes.find((n) => n.id === activeNodeId) ?? null
    : null;

  const activeIdx = activeNode
    ? filteredNodes.findIndex((n) => n.id === activeNode.id)
    : -1;

  const prevNode = activeIdx > 0 ? filteredNodes[activeIdx - 1] : null;
  const nextNode =
    activeIdx >= 0 && activeIdx < filteredNodes.length - 1
      ? filteredNodes[activeIdx + 1]
      : null;

  // ── Cat heading label ──────────────────────────────────────────
  const categoryHeadingLabel =
    activeCategorySlug === 'all'
      ? 'Tudo'
      : findCategoryBySlug(categories, activeCategorySlug)?.label ?? 'Tudo';

  // ── Handlers ─────────────────────────────────────────────────
  const openNode = React.useCallback(
    (id: number) => {
      setActiveNodeId(id);
      pushRecent(id);
      setMobileView('reader');
      // TODO[CL]: ONDA 1 — POST /kb/nodes/{id}/view pra contador real
    },
    [pushRecent],
  );

  const closeNode = React.useCallback(() => {
    setActiveNodeId(null);
  }, []);

  const focusSearchInput = React.useCallback(() => {
    searchInputRef.current?.focus();
    searchInputRef.current?.select();
  }, []);

  const closeAllOverlays = React.useCallback(() => {
    setPaletteOpen(false);
    setPathsOpen(false);
    setTroubleOpen(false);
    setHealthOpen(false);
  }, []);

  const pickByRef = React.useCallback(
    (ref: string) => {
      // Match #kb-{slug} pra slug do node
      const matchSlug = baseNodes.find((n) => n.slug === ref || n.slug.endsWith(ref));
      if (matchSlug) {
        openNode(matchSlug.id);
        return;
      }
      // Compat antigo Cowork: #a1 → tenta achar id="kb-a1-*"
      const compat = baseNodes.find((n) => n.slug.startsWith(`kb-${ref}-`));
      if (compat) {
        openNode(compat.id);
        return;
      }
      toast.info(`Referência não encontrada: ${ref}`);
    },
    [baseNodes, openNode],
  );

  const onPickTag = React.useCallback((tag: string | null) => {
    setActiveTag(tag);
    setActiveNodeId(null);
  }, []);

  // ── Keyboard nav ─────────────────────────────────────────────
  useKbKeyboardNav({
    paletteOpen,
    troubleOpen,
    aiOpen: false,
    pathsOpen,
    healthOpen,
    composerOpen: false,
    onOpenPalette: () => setPaletteOpen(true),
    onFocusSearch: focusSearchInput,
    onCloseAll: () => {
      if (paletteOpen || troubleOpen || pathsOpen || healthOpen) {
        closeAllOverlays();
      } else if (activeNode) {
        closeNode();
      }
    },
    onNext: () => {
      if (filteredNodes.length === 0) return;
      const i = activeIdx;
      const next = filteredNodes[Math.min(filteredNodes.length - 1, i + 1)];
      if (next) openNode(next.id);
    },
    onPrev: () => {
      if (filteredNodes.length === 0) return;
      const i = activeIdx;
      const prev = filteredNodes[Math.max(0, i === -1 ? 0 : i - 1)];
      if (prev) openNode(prev.id);
    },
    onEnter: () => {
      if (!activeNode && filteredNodes[0]) openNode(filteredNodes[0].id);
    },
    onToggleFav: () => {
      if (activeNode) {
        toggleFav(activeNode.id);
        toast.success(
          isFav(activeNode.id)
            ? 'Removido dos favoritos'
            : 'Adicionado aos favoritos',
        );
      }
    },
    canWrite: can.write,
    canAiAsk: can.ai_ask,
    hasActiveNode: !!activeNode,
  });

  // ── Ações ─────────────────────────────────────────────────────
  // Charter §6: NUNCA afirmar sucesso de ação que não aconteceu. Voto útil/desatualizado e
  // anexar à OS não têm backend → não são renderizados (NodeReader esconde sem o handler).
  // Re-verificar tem rota real (kb.nodes.reverify): o sucesso só aparece depois do 2xx.
  const [reverifying, setReverifying] = React.useState(false);
  const reverify = async (slug: string) => {
    if (reverifying) return;
    setReverifying(true);
    try {
      const csrf =
        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const res = await fetch(`/kb/nodes/${encodeURIComponent(slug)}/reverify`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf,
        },
      });
      if (!res.ok) throw new Error(String(res.status));
      toast.success('Documento confirmado como válido hoje');
      router.reload({ only: ['nodes'] });
    } catch {
      toast.error('Não foi possível re-verificar. Nada foi gravado.');
    } finally {
      setReverifying(false);
    }
  };
  const summarizeAI = (id: number) => {
    // TODO[CL]: ONDA 4 — POST /kb/ai/summarize/{slug}
    toast.info('Resumo IA — em breve (ONDA 4)');
  };
  const onPresent = () => {
    // TODO[CL]: ONDA 5 — KBPresenter slides
    toast.info('Modo apresentação — em breve (ONDA 5)');
  };
  const onPrint = () => {
    // TODO[CL]: ONDA 5 — KBPrintSOP modal
    toast.info('Imprimir SOP — em breve (ONDA 5)');
  };
  const onHistory = () => {
    // TODO[CL]: ONDA 3 — GET /kb/nodes/{slug}/versions + restore
    toast.info('Histórico de versões — em breve (ONDA 3)');
  };
  const onEdit = () => {
    // Composer depende da decisão B9 — só avisa, não muda estado.
    toast.info('Composer — em breve (ONDA 3)');
  };

  // ──────────────────────────────────────────────────────────────
  return (
    <div className="flex flex-col gap-3 px-4 py-3 min-h-0 h-[calc(100vh-3.5rem)]">
      <PageHeader
        leading={<BookOpen className="size-5 text-muted-foreground" aria-hidden="true" />}
        title="Procedimentos Operacionais Padrão"
        subtitle={
          usingMock
            ? `${numBR(baseNodes.length)} SOPs · ${numBR(kpis.total_reads)} leituras · ${numBR(kpis.total_os_linked)} OS vinculadas · MOCK (Agent A pendente)`
            : `${numBR(Math.max(kpis.total, totalNoServidor))} SOPs · ${numBR(kpis.total_reads)} leituras · ${numBR(kpis.total_os_linked)} OS vinculadas`
        }
        actions={
          <div className="flex items-center gap-1.5 flex-wrap">
            <Button
              variant="ghost"
              size="sm"
              className="h-8 text-xs"
              onClick={() => setPathsOpen(true)}
            >
              <MapIcon size={13} className="mr-1.5" />
              Trilhas
            </Button>
            <Button
              variant="ghost"
              size="sm"
              className="h-8 text-xs"
              onClick={() => setHealthOpen(true)}
            >
              <HeartPulse size={13} className="mr-1.5" />
              Dashboard
            </Button>
            <Button
              variant="ghost"
              size="sm"
              className="h-8 text-xs"
              onClick={() => setTroubleOpen(true)}
            >
              <Wrench size={13} className="mr-1.5" />
              Troubleshooter
            </Button>
            {can.graph_view && (
              <Button
                variant="ghost"
                size="sm"
                className="h-8 text-xs"
                onClick={() => {
                  // TODO[CL]: ONDA 5 — router.visit('/kb/graph')
                  toast.info('Visualização-grafo — ONDA 5');
                }}
              >
                <Network size={13} className="mr-1.5" />
                Grafo
              </Button>
            )}
            <Button
              variant="ghost"
              size="sm"
              className="h-8 text-xs"
              onClick={() => setPaletteOpen(true)}
            >
              <kbd className="kb-kbd mr-1.5">⌘K</kbd>
              Buscar
            </Button>
          </div>
        }
      />

      {/* KPIs movidos pro modal "Dashboard" (botão na header acima).
          Wagner 2026-05-17: cards no topo ocupavam ~150px sem ROI suficiente;
          Mais lido + Recentemente atualizados + Precisam revisão ja sao
          cobertos pelos 4 quadrantes do HealthPanel; Pinados é menor. */}

      {/* Search bar (always-on, separado do command palette ⌘K) + empresa ativa (NOVO-A).
          Rótulo de leitura: a troca de empresa vive no CompanyPicker da Sidebar. */}
      <Inline gap={3}>
      <div className="relative flex-1 min-w-0">
        <Search
          size={14}
          className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none"
          aria-hidden
        />
        <Input
          ref={searchInputRef}
          placeholder="Filtrar SOPs por título, etiqueta ou autor (/, debounce 350ms)..."
          value={searchInput}
          onChange={(e) => setSearchInput(e.target.value)}
          className="h-9 pl-9 text-sm"
          aria-label="Buscar SOPs"
        />
        {searchInput && (
          <button
            type="button"
            onClick={() => setSearchInput('')}
            className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground text-sm"
            title="Limpar busca"
            aria-label="Limpar busca"
          >
            ×
          </button>
        )}
      </div>
      {props.business?.name ? (
        <p
          className="shrink-0 text-xs text-muted-foreground max-w-[40%] truncate m-0"
          data-testid="kb-buscando-em"
          title={`Buscando em ${props.business.name}`}
        >
          Buscando em <span className="font-medium text-foreground">{props.business.name}</span>
        </p>
      ) : null}
      </Inline>

      {listaIncompleta ? (
        <p role="status" className="m-0 text-xs text-warning-fg" data-testid="kb-lista-incompleta">
          Lista e busca cobrem {numBR(baseNodes.length)} de {numBR(totalNoServidor)} documentos, os
          atualizados por último.
        </p>
      ) : null}

      {/* Tri-pane */}
      <div
        className="kb-tri rounded-md border border-border overflow-hidden flex-1 min-h-0"
        data-mobile-view={mobileView}
      >
        <CategorySidebar
          categories={categories}
          subcategories={subcategories}
          nodes={baseNodes}
          activeCategorySlug={activeCategorySlug}
          activeSubcategorySlug={activeSubcategorySlug}
          expandedCats={expandedCats}
          activeTag={activeTag}
          favorites={favs}
          recent={recent}
          onPickCategory={(slug) => {
            setActiveCategorySlug(slug);
            setActiveNodeId(null);
          }}
          onPickSubcategory={setActiveSubcategorySlug}
          onToggleExpand={(slug) =>
            setExpandedCats((prev) => ({ ...prev, [slug]: !prev[slug] }))
          }
          onPickTag={onPickTag}
          onPickNode={openNode}
          tagsTop={tagsTop}
        />

        <NodeList
          nodes={filteredNodes}
          categories={categories}
          activeNodeId={activeNodeId}
          onPickNode={openNode}
          sortBy={sortBy}
          onChangeSort={setSortBy}
          activeTag={activeTag}
          onClearTag={() => setActiveTag(null)}
          onClearAllFilters={() => {
            setActiveCategorySlug('all');
            setActiveSubcategorySlug(null);
            setActiveTag(null);
            setSearchInput('');
          }}
          categoryHeadingLabel={categoryHeadingLabel}
        />

        <NodeReader
          node={activeNode}
          allNodes={baseNodes}
          categories={categories}
          prevNode={prevNode}
          nextNode={nextNode}
          isFavorite={activeNode ? isFav(activeNode.id) : false}
          onClose={closeNode}
          onPrev={() => prevNode && openNode(prevNode.id)}
          onNext={() => nextNode && openNode(nextNode.id)}
          onToggleFav={() => activeNode && toggleFav(activeNode.id)}
          onReverify={
            can.write && !usingMock ? () => activeNode && reverify(activeNode.slug) : undefined
          }
          reverifying={reverifying}
          onSummarizeAI={() => activeNode && summarizeAI(activeNode.id)}
          onPresent={onPresent}
          onPrint={onPrint}
          onHistory={onHistory}
          onEdit={onEdit}
          onPickRelated={openNode}
          onPickByRef={pickByRef}
          onPickTag={onPickTag}
          pinned={pinnedNodes}
          canWrite={can.write}
          canAiAsk={can.ai_ask}
        />
      </div>

      {/* Overlays */}
      <KbCommandPalette
        open={paletteOpen}
        onOpenChange={setPaletteOpen}
        nodes={baseNodes}
        categories={categories}
        onPickNode={openNode}
      />

      <PathsDialog
        open={pathsOpen}
        onOpenChange={setPathsOpen}
        paths={paths}
        nodes={baseNodes}
        onPickNode={openNode}
      />

      <TroubleshooterDialog
        open={troubleOpen}
        onOpenChange={setTroubleOpen}
        troubleshooters={troubleshooters}
        onPickByRef={pickByRef}
      />

      <HealthPanel
        open={healthOpen}
        onOpenChange={setHealthOpen}
        nodes={baseNodes}
        onPickNode={openNode}
      />

      {/* Perguntar ao KB e Composer: aguardam a decisão B9 de [W] (vistas do protótipo). */}
    </div>
  );
}

KbIndexV2.layout = (page: React.ReactNode) => (
  <AppShellV2 title="SOPs" breadcrumbItems={[{ label: 'Conhecimento' }, { label: 'SOPs' }]}>
    {page}
  </AppShellV2>
);

export default KbIndexV2;

// Tipos consumíveis por Agent A:
//   - import type { KbIndexProps, KbNode, Paginator, KbCategory, KbFilters }
//     from '@/Pages/kb/_lib/types'
// Mock data exposto via:
//   - import { MOCK_NODES, MOCK_CATEGORIES, MOCK_PATHS, MOCK_TROUBLESHOOTERS }
//     from '@/Pages/kb/_lib/mockData'
