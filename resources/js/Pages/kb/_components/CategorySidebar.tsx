import * as React from 'react';
import { ChevronRight, Star } from 'lucide-react';
import type {
  KbCategory,
  KbNode,
  KbSubcategory,
} from '../_lib/types';
import { numBR, semMarcas } from '../_lib/helpers';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';

/**
 * CategorySidebar — coluna 1 do tri-pane
 *
 * Port do `kb-page.jsx::aside.kb-side` (Cowork [CC]).
 * Estrutura:
 *  - Categorias (com subcats expansíveis + contador)
 *  - Meus favoritos (top 8)
 *  - Recentes
 *  - Etiquetas populares (8, com "Ver mais")
 *  - Atalhos do teclado (recolhido)
 *
 * Tokens canon: hue dinâmico por categoria via inline style (oklch).
 * Nenhuma cor inventada — só lê do prop `category.hue`.
 */

interface Props {
  categories: KbCategory[];
  subcategories: KbSubcategory[];
  nodes: KbNode[]; // pra contar por categoria + derivar tags populares
  activeCategorySlug: string; // 'all' | category.slug
  activeSubcategorySlug: string | null;
  expandedCats: Record<string, boolean>;
  activeTag: string | null;
  favorites: number[];
  recent: number[];
  onPickCategory: (slug: string) => void;
  onPickSubcategory: (slug: string | null) => void;
  onToggleExpand: (slug: string) => void;
  onPickTag: (tag: string | null) => void;
  onPickNode: (id: number) => void;
  tagsTop: Array<{ tag: string; count: number }>;
}

const ALL_CAT_HUE = 240;
const ETIQUETAS_A_VISTA = 8;

// N (novo artigo) e A (perguntar à IA) entram quando a decisão B9 ligar essas vistas.
const ATALHOS = [
  { teclas: ['⌘K', '/'], acao: 'Buscar' },
  { teclas: ['J', 'K'], acao: 'Próximo / anterior' },
  { teclas: ['B'], acao: 'Favoritar' },
  { teclas: ['Esc'], acao: 'Fechar' },
];

export default function CategorySidebar({
  categories,
  subcategories,
  nodes,
  activeCategorySlug,
  activeSubcategorySlug,
  expandedCats,
  activeTag,
  favorites,
  recent,
  onPickCategory,
  onPickSubcategory,
  onToggleExpand,
  onPickTag,
  onPickNode,
  tagsTop,
}: Props) {
  // Contadores
  const countByCat = React.useMemo(() => {
    const m: Record<string, number> = { all: nodes.length };
    categories.forEach((c) => {
      m[c.slug] = nodes.filter((n) => n.category_id === c.id).length;
    });
    return m;
  }, [nodes, categories]);

  const countBySubcat = React.useCallback(
    (categoryId: number, subId: number): number =>
      nodes.filter((n) => n.category_id === categoryId && n.subcategory_id === subId)
        .length,
    [nodes],
  );

  const favNodes = React.useMemo(
    () =>
      favorites
        .map((id) => nodes.find((n) => n.id === id))
        .filter((n): n is KbNode => Boolean(n))
        .slice(0, 8),
    [favorites, nodes],
  );

  const recentNodes = React.useMemo(
    () =>
      recent
        .map((id) => nodes.find((n) => n.id === id))
        .filter((n): n is KbNode => Boolean(n))
        .slice(0, 6),
    [recent, nodes],
  );

  const [todasEtiquetas, setTodasEtiquetas] = React.useState(false);
  const etiquetas = todasEtiquetas
    ? tagsTop
    : tagsTop.filter((t, i) => i < ETIQUETAS_A_VISTA || t.tag === activeTag);

  const renderCat = (cat: KbCategory | null) => {
    const isAll = cat === null;
    const slug = isAll ? 'all' : cat.slug;
    const label = isAll ? 'Tudo' : cat.label;
    const hue = isAll ? ALL_CAT_HUE : cat.hue;
    const count = countByCat[slug] ?? 0;
    const subs = isAll ? [] : subcategories.filter((s) => s.category_id === cat.id);
    const hasSub = subs.length > 0;
    const expanded = expandedCats[slug] ?? false;
    const active = activeCategorySlug === slug;

    return (
      <li key={slug}>
        <button
          type="button"
          className={cn(
            'kb-side-btn w-full flex items-center gap-2 px-2 py-1.5 text-left text-[12.5px] rounded-r-md border-l-2 transition-colors',
            active
              ? 'kb-hue-border-l bg-muted text-foreground font-semibold'
              : 'border-l-transparent text-muted-foreground hover:bg-muted hover:text-foreground',
          )}
          style={{ '--kb-hue': hue } as React.CSSProperties}
          onClick={() => {
            if (hasSub) onToggleExpand(slug);
            onPickCategory(slug);
            onPickSubcategory(null);
          }}
          aria-pressed={active}
          aria-expanded={hasSub ? expanded : undefined}
        >
          {hasSub && (
            <ChevronRight
              size={12}
              className={cn(
                'shrink-0 text-muted-foreground transition-transform',
                expanded && 'rotate-90',
              )}
              aria-hidden
            />
          )}
          <span
            className="kb-hue-dot inline-block h-1.5 w-1.5 shrink-0 rounded-full"
            aria-hidden
          />
          <span className="flex-1 truncate">{label}</span>
          <span className="font-mono text-[10px] text-muted-foreground bg-muted px-1.5 py-px rounded-full">
            {numBR(count)}
          </span>
        </button>

        {hasSub && expanded && (
          <ul className="ml-5 mt-0.5 space-y-px">
            {subs.map((s) => {
              if (!cat) return null;
              const n = countBySubcat(cat.id, s.id);
              if (n === 0) return null;
              const subActive =
                activeCategorySlug === cat.slug && activeSubcategorySlug === s.slug;
              return (
                <li key={s.slug}>
                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation();
                      onPickCategory(cat.slug);
                      onPickSubcategory(subActive ? null : s.slug);
                    }}
                    className={cn(
                      'w-full flex items-center gap-2 px-2 py-1 text-[11.5px] text-left rounded-md',
                      subActive
                        ? 'bg-muted text-foreground font-medium'
                        : 'text-muted-foreground hover:text-foreground hover:bg-muted/60',
                    )}
                    aria-pressed={subActive}
                  >
                    <span className="flex-1 truncate">{s.label}</span>
                    <span className="font-mono text-[10px] text-muted-foreground">
                      {numBR(n)}
                    </span>
                  </button>
                </li>
              );
            })}
          </ul>
        )}
      </li>
    );
  };

  return (
    <aside
      className="kb-side flex flex-col gap-4 overflow-y-auto bg-muted/30 border-r border-border py-3"
      aria-label="Filtros de categoria"
    >
      {/* Categorias */}
      <section className="px-3">
        <h2 className="text-[9.5px] font-bold uppercase tracking-wider text-muted-foreground mb-2">
          Categorias
        </h2>
        <ul className="space-y-px list-none m-0 p-0">
          {renderCat(null)}
          {/* NOVO-B (charter §6): categoria sem documento para a empresa ativa não aparece. */}
          {categories
            .filter((c) => (countByCat[c.slug] ?? 0) > 0)
            .map((c) => renderCat(c))}
        </ul>
      </section>

      {/* Favoritos */}
      <section className="px-3">
        <h2 className="text-[9.5px] font-bold uppercase tracking-wider text-muted-foreground mb-2">
          Meus favoritos
        </h2>
        {favNodes.length === 0 ? (
          <p className="text-[11px] text-muted-foreground italic m-0 px-1">
            Marque artigos com a estrela ou tecla B.
          </p>
        ) : (
          <ul className="space-y-0.5 list-none m-0 p-0">
            {favNodes.map((n) => (
              <li key={n.id}>
                <button
                  type="button"
                  onClick={() => onPickNode(n.id)}
                  className="w-full flex items-start gap-1.5 px-2 py-1 text-left text-[11px] text-foreground/85 rounded-md hover:bg-muted"
                >
                  <Star
                    size={10}
                    fill="currentColor"
                    className="shrink-0 mt-0.5 text-warning"
                    aria-hidden
                  />
                  <span className="truncate flex-1">{semMarcas(n.title)}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>

      {/* Recentes */}
      <section className="px-3">
        <h2 className="text-[9.5px] font-bold uppercase tracking-wider text-muted-foreground mb-2">
          Recentes
        </h2>
        {recentNodes.length === 0 ? (
          <p className="text-[11px] text-muted-foreground italic m-0 px-1">
            Nenhum acesso ainda.
          </p>
        ) : (
          <ul className="space-y-0.5 list-none m-0 p-0">
            {recentNodes.map((n) => (
              <li key={n.id}>
                <button
                  type="button"
                  onClick={() => onPickNode(n.id)}
                  className="w-full flex flex-col items-start gap-0.5 px-2 py-1 text-left rounded-md hover:bg-muted"
                >
                  <span className="text-[11.5px] text-foreground/90 line-clamp-2 leading-tight">
                    {semMarcas(n.title)}
                  </span>
                  {n.read_time_min && (
                    <span className="text-[10px] font-mono text-muted-foreground">
                      {n.read_time_min}min
                    </span>
                  )}
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>

      {/* Tags cloud */}
      <section className="px-3">
        <h2 className="text-[9.5px] font-bold uppercase tracking-wider text-muted-foreground mb-2">
          Etiquetas populares
        </h2>
        <Inline gap={1} wrap>
          {etiquetas.map(({ tag, count }) => {
            const isActive = activeTag === tag;
            return (
              <button
                key={tag}
                type="button"
                onClick={() => onPickTag(isActive ? null : tag)}
                className={cn(
                  'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10.5px] font-medium',
                  isActive
                    ? 'border-primary/50 bg-primary/10 text-primary'
                    : 'border-border bg-card text-muted-foreground hover:border-primary/30 hover:text-foreground',
                )}
                aria-pressed={isActive}
              >
                {tag}
                <span className="font-mono text-[9.5px] text-muted-foreground/70">
                  {count}
                </span>
              </button>
            );
          })}
          {tagsTop.length > ETIQUETAS_A_VISTA && (
            <button
              type="button"
              onClick={() => setTodasEtiquetas((v) => !v)}
              aria-expanded={todasEtiquetas}
              className="px-1.5 py-0.5 text-[10.5px] font-medium text-primary hover:underline"
            >
              {todasEtiquetas ? 'Ver menos' : 'Ver mais'}
            </button>
          )}
        </Inline>
      </section>

      {/* Atalhos: uma linha, abre ao clicar. Só lista tecla que faz algo hoje. */}
      <details className="group px-3 mt-auto pt-2 border-t border-border/60" data-testid="kb-atalhos">
        <summary className="flex cursor-pointer list-none items-center gap-1 rounded-md py-1 text-[11px] text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden">
          <ChevronRight size={12} className="shrink-0 transition-transform group-open:rotate-90" aria-hidden />
          Atalhos do teclado
        </summary>
        <dl className="mt-1 grid grid-cols-[auto_1fr] gap-x-2 gap-y-1 text-[11px] m-0">
          {ATALHOS.map(({ teclas, acao }) => (
            <React.Fragment key={acao}>
              <dt className="flex gap-1">
                {teclas.map((t) => (
                  <kbd key={t} className="kb-kbd">{t}</kbd>
                ))}
              </dt>
              <dd className="text-muted-foreground m-0">{acao}</dd>
            </React.Fragment>
          ))}
        </dl>
      </details>
    </aside>
  );
}
