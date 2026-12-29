// @memcofre tela=/repair/producao-oficina module=Repair
// F3 baseada em prototipo-ui/cowork/Wagner/legado/producao-oficina/F1.html (MORTO 2026-08-13 — sem fonte no repo) — kanban
// 5 colunas Recepção→Diagnóstico→Aguardando peças→Em execução→Pronto.
// US-REPAIR-PROD-4 (2026-05-09): drag-and-drop entre colunas via HTML5 nativo.
//
// REFACTOR shared (audit 2026-05-10):
// - Tipos genéricos (code/item/usage_meter/slot/area/executor) — vertical
//   (OficinaAuto / ComunicacaoVisual / Vestuario) passa labelOverrides via
//   business.repair_settings.labels (props vindas do Controller).
// - Slot/area filters dinâmicos a partir de slot_config (vinda do Controller,
//   alimentada por business.repair_settings.slots[]). Default conservador
//   (B1..B4 + E1..E2) preserva UX atual quando biz não configurou ainda.

import { PageHeader } from '@/Components/PageHeader';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import AppShellV2 from '@/Layouts/AppShellV2';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { router, Link } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ExternalLink, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import VendaDerivadaCard, {
  type VendaDerivada,
} from '@/Components/shared/VendaDerivadaCard';

type Tone = 'slate' | 'blue' | 'amber' | 'violet' | 'emerald';

// Onda 5 — Integração Vendas × Oficina (ADR 0192).
// Quando OS está em coluna 'pronto' (= FSM `entregue_completo` · is_completed_status=true)
// AND tem Transaction derivada (source='oficina'), o Controller (Onda 2) anexa este
// shape ao card. Frontend renderiza card "Esta OS gerou venda" no drawer.
//
// Tipos VendaItem / VendaItemsSummary / VendaFiscal / VendaDerivada + componente
// VendaDerivadaCard agora vivem em @/Components/shared/VendaDerivadaCard.tsx
// (cross-módulo Repair + OficinaAuto · single source of truth pra FASE C+).

interface Card {
  id?: number;                    // presente em live data; ausente em mock (drag-drop só local)
  code: string;                   // genérico: placa (auto) | nº OS (com.visual) | código serviço (vestuario)
  item: string;                   // genérico: vehicle (auto) | arte/peça (com.visual) | roupa (vestuario)
  brand: string;                  // genérico já no BD
  usage_meter?: number | null;    // km (auto) | m² impresso (com.visual) | horas-máquina — pode ser null
  usage_unit?: string | null;     // 'km' | 'm²' | 'h' — vertical define
  executor: string | null;        // mecânico (auto) | designer (com.visual) | costureira (vestuario)
  executor_initials: string | null;
  wait?: string;
  slot?: string | null;           // box (auto) | mesa (vestuario) | bancada (com.visual)
  area?: string | null;           // elevador (auto) | área impressão (com.visual)
  eta?: string;
  pending_approval?: boolean;
  approved?: boolean;             // true quando coluna='pronto' (is_completed_status)
  status_label?: string;
  quote_total?: number;
  quote_items?: number;
  quote_status?: string;
  venda_derivada?: VendaDerivada | null;  // Onda 5 · ADR 0192
}

interface Column {
  id: string;
  label: string;
  tone: Tone;
  cards: Card[];
}

interface SlotGroup {
  key: string;            // 'slot' | 'area' | qualquer chave custom (ex: 'mesa', 'bancada')
  label: string;          // 'Box' | 'Elevador' | 'Mesa' | 'Bancada' | 'Máquina'
  options: string[];      // ['B1', 'B2', ...] — vertical configura
}

interface LabelOverrides {
  code?: string;          // 'Placa' (auto) | 'Nº OS' (com.visual) — null usa default genérico
  item?: string;          // 'Veículo' | 'Arte' | 'Peça'
  brand?: string;         // 'Marca' | 'Categoria'
  usage_meter?: string | null; // 'KM' | 'M²' — null omite render
  usage_unit?: string | null;
  executor?: string;      // 'Mecânico' | 'Designer' | 'Costureira'
}

interface PageProps {
  columns: Column[];
  totals: {
    os: number;
    pending_approval: number;
  };
  data_source?: 'live' | 'mock';
  slot_config: SlotGroup[];        // antes hardcoded BOXES/ELEVADORES; agora vem do Controller
  label_overrides: LabelOverrides; // labels específicos por vertical
}

// Faixa de 4px no topo da coluna, na cor do protótipo (repair-page.jsx · BoardColumn do DS):
// cinza na entrada e no diagnóstico, vermelho em "aguardando peças", azul em execução, verde no pronto.
const TONE_TOP: Record<Tone, string> = {
  slate: 'border-t-muted-foreground',
  blue: 'border-t-muted-foreground',
  amber: 'border-t-destructive',
  violet: 'border-t-info',
  emerald: 'border-t-success',
};

const TONE_BOX_BADGE: Record<Tone, string> = {
  slate: 'bg-muted text-muted-foreground',
  blue: 'bg-muted text-muted-foreground',
  amber: 'bg-destructive/10 text-destructive',
  violet: 'bg-info/10 text-info',
  emerald: 'bg-success/10 text-success',
};

// Formata medida de uso conforme unit configurada por vertical.
// Default: omitir se usage_meter null.
const formatUsage = (meter: number | null | undefined, unit: string | null | undefined) => {
  if (meter == null || meter === 0) return null;
  const u = unit ?? '';
  if (u === 'km') return `KM ${meter.toLocaleString('pt-BR')}`;
  if (u === 'm²' || u === 'm2') return `${meter.toLocaleString('pt-BR')} m²`;
  if (u === 'h') return `${meter.toLocaleString('pt-BR')} h`;
  return `${meter.toLocaleString('pt-BR')}${u ? ' ' + u : ''}`;
};

export default function ProducaoOficinaIndex({ columns, totals, data_source, slot_config, label_overrides }: PageProps) {
  // Filtros dinâmicos (1 por SlotGroup). Cada vertical configura quantos grupos quer.
  // Estado mantém um filter por group key — 'all' = sem filtro.
  const [slotFilters, setSlotFilters] = useState<Record<string, string>>(() =>
    Object.fromEntries(slot_config.map((g) => [g.key, 'all'])),
  );
  const [activeCard, setActiveCard] = useState<Card | null>(null);

  // US-REPAIR-PROD-4 — drag-and-drop state.
  // - localColumns: cópia editável (optimistic update visualiza drop antes do POST).
  // - dragging: card sendo arrastado (cardId+srcCol).
  // - hoverCol: coluna alvo destacada durante hover.
  const [localColumns, setLocalColumns] = useState<Column[]>(columns);
  const [dragging, setDragging] = useState<{ card: Card; srcColId: string } | null>(null);
  const [hoverCol, setHoverCol] = useState<string | null>(null);

  // Sincroniza state local quando props mudam (Inertia re-render após POST sucesso).
  useEffect(() => setLocalColumns(columns), [columns]);
  // "Abrir #venda" do card avisa por evento, e só a lista de Vendas escutava: aqui não fazia nada.
  useEffect(() => {
    const abrir = (e: Event) => {
      const id = (e as CustomEvent<{ venda_id?: number }>).detail?.venda_id;
      if (id) router.visit(`/sells/${id}`);
    };
    window.addEventListener('oimpresso:open-venda', abrir);
    return () => window.removeEventListener('oimpresso:open-venda', abrir);
  }, []);

  // Move card no state local (otimistic update). Para mock (card.id ausente)
  // só atualiza visualmente; pra live data dispara POST que persiste no backend.
  const handleDrop = (targetColId: string, card: Card, srcColId: string) => {
    setHoverCol(null);
    setDragging(null);

    if (targetColId === srcColId) return;

    // Move local (optimistic)
    setLocalColumns((prev) =>
      prev.map((c) => {
        if (c.id === srcColId) return { ...c, cards: c.cards.filter((x) => x !== card) };
        if (c.id === targetColId) return { ...c, cards: [card, ...c.cards] };
        return c;
      }),
    );

    // Live data → POST endpoint pra persistir.
    if (card.id && data_source === 'live') {
      router.post(
        `/repair/producao-oficina/${card.id}/move`,
        { column: targetColId },
        {
          preserveScroll: true,
          onError: () => {
            // Reverte optimistic update — re-sync com props originais.
            setLocalColumns(columns);
          },
        },
      );
    }
  };

  // Alternativa de teclado ao arrasto (WCAG 2.5.7 / 2.1.1 — UC-RPOE-06): Alt+← / Alt+→ no card
  // move para a coluna vizinha pelo MESMO caminho do soltar (handleDrop → mesmo endpoint).
  const [aviso, setAviso] = useState('');
  const moverPorTeclado = (card: Card, srcColId: string, direcao: -1 | 1) => {
    const idx = localColumns.findIndex((c) => c.id === srcColId);
    const alvo = localColumns[idx + direcao];
    if (idx < 0 || !alvo) {
      setAviso(direcao < 0 ? 'Já está na primeira coluna.' : 'Já está na última coluna.');
      return;
    }
    handleDrop(alvo.id, card, srcColId);
    setAviso(`${card.code} movida para ${alvo.label}.`);
  };

  const filtersActive = Object.values(slotFilters).some((v) => v !== 'all');

  const filteredColumns = useMemo(() => {
    if (!filtersActive) return localColumns;
    return localColumns.map((col) => ({
      ...col,
      cards: col.cards.filter((card) => {
        // Cada SlotGroup filtra contra a key correspondente do card (slot|area|custom).
        return slot_config.every((group) => {
          const filterValue = slotFilters[group.key];
          if (filterValue === 'all') return true;
          // Card pode ter key dinâmica conforme group.key (slot, area, mesa, bancada).
          const cardValue = (card as Record<string, unknown>)[group.key] as string | null | undefined;
          return cardValue === filterValue;
        });
      }),
    }));
  }, [localColumns, slotFilters, filtersActive, slot_config]);

  const filteredCounts = useMemo(() => {
    const all = filteredColumns.flatMap((c) => c.cards);
    return {
      os: all.length,
      pending: all.filter((c) => c.pending_approval).length,
    };
  }, [filteredColumns]);

  const noMenu = useAbasNoShell(); // menu por ramo (ADR 0511)

  const clearFilters = () => {
    setSlotFilters(Object.fromEntries(slot_config.map((g) => [g.key, 'all'])));
  };

  return (
    <div className="flex flex-col h-full text-foreground">
      {/* Barra de abas do módulo: a mesma lista do sidebar ([W] 2026-11-06, RUNBOOK-producao-oficina
          §F1). A tela não tem PageHeader; a barra ocupa uma faixa própria acima dos filtros. */}
      {noMenu ? <div className="flex-shrink-0"><PageHeader title="Bancada" /></div> : <div className="bg-card border-b border-border px-6 pt-2 flex-shrink-0">
        <ModuleTabs modulo="Assistência técnica" />
      </div>}
      {/* Filter bar — dinâmica conforme slot_config */}
      <div className="bg-card border-b border-border px-6 py-3 flex items-center gap-6 sticky top-0 z-10 flex-wrap">
        {slot_config.map((group, idx) => (
          <div key={group.key} className="flex items-center gap-2">
            {idx > 0 && <div className="w-px h-6 bg-border" />}
            <FilterChips
              label={group.label}
              options={['Todos', ...group.options]}
              value={slotFilters[group.key] ?? 'all'}
              onChange={(v) => setSlotFilters((prev) => ({ ...prev, [group.key]: v }))}
            />
          </div>
        ))}
        {filtersActive && (
          <button
            type="button"
            onClick={clearFilters}
            className="text-xs text-muted-foreground hover:text-foreground underline underline-offset-2"
          >
            Limpar filtros
          </button>
        )}
        {data_source === 'mock' && (
          <span
            title="Business sem repair_statuses ou job_sheets — mostrando dados de exemplo. Configure status em /repair/status pra ver dados reais."
            className="text-[10px] uppercase tracking-wide px-1.5 py-0.5 bg-muted text-muted-foreground rounded font-medium"
          >
            mock
          </span>
        )}
        <div className="ml-auto text-sm text-muted-foreground">
          {filtersActive ? (
            <>
              <span className="font-medium text-foreground">{filteredCounts.os}</span> de {totals.os} OS ·{' '}
              <span className="font-medium text-foreground">{filteredCounts.pending}</span> de{' '}
              {totals.pending_approval} aguardando aprovação
            </>
          ) : (
            <>
              <span className="font-medium text-foreground">{totals.os}</span> OS ·{' '}
              <span className="font-medium text-foreground">{totals.pending_approval}</span> aguardando aprovação
            </>
          )}
        </div>
      </div>

      {/* Kanban */}
      <div className="flex-1 p-6 overflow-hidden">
        <div className="grid grid-cols-5 gap-2.5 h-full">
          {filteredColumns.map((col) => (
            <KanbanColumn
              key={col.id}
              column={col}
              isHover={hoverCol === col.id}
              isDraggingFrom={dragging?.srcColId === col.id}
              labelOverrides={label_overrides}
              onCardClick={setActiveCard}
              onCardMove={(card, dir) => moverPorTeclado(card, col.id, dir)}
              onCardDragStart={(card) => setDragging({ card, srcColId: col.id })}
              onCardDragEnd={() => { setDragging(null); setHoverCol(null); }}
              onDragOver={(e) => {
                if (dragging) { e.preventDefault(); setHoverCol(col.id); }
              }}
              onDragLeave={() => {
                if (hoverCol === col.id) setHoverCol(null);
              }}
              onDrop={(e) => {
                e.preventDefault();
                if (dragging) handleDrop(col.id, dragging.card, dragging.srcColId);
              }}
            />
          ))}
        </div>
      </div>

      {/* Anúncio do movimento por teclado para leitor de tela. */}
      <p className="sr-only" role="status" aria-live="polite">{aviso}</p>

      {/* Drawer overlay */}
      {activeCard && <JobDrawer card={activeCard} labelOverrides={label_overrides} onClose={() => setActiveCard(null)} />}
    </div>
  );
}

ProducaoOficinaIndex.layout = (page: React.ReactNode) => <AppShellV2>{page}</AppShellV2>;

// ─── sub-components ─────────────────────────────────────────────────────────

function FilterChips({
  label,
  options,
  value,
  onChange,
}: {
  label: string;
  options: readonly string[];
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <div className="flex items-center gap-2">
      <span className="text-xs uppercase tracking-wide text-muted-foreground font-medium">{label}</span>
      <div className="flex gap-1">
        {options.map((opt) => {
          const slug = opt === 'Todos' ? 'all' : opt;
          const active = value === slug;
          return (
            <button
              key={opt}
              type="button"
              onClick={() => onChange(slug)}
              className={
                'px-2.5 py-1 text-sm rounded transition ' +
                (active
                  ? 'bg-foreground text-background'
                  : 'bg-muted text-foreground hover:bg-muted/70')
              }
            >
              {opt}
            </button>
          );
        })}
      </div>
    </div>
  );
}

function KanbanColumn({
  column,
  isHover,
  isDraggingFrom,
  labelOverrides,
  onCardClick,
  onCardMove,
  onCardDragStart,
  onCardDragEnd,
  onDragOver,
  onDragLeave,
  onDrop,
}: {
  column: Column;
  isHover: boolean;
  isDraggingFrom: boolean;
  labelOverrides: LabelOverrides;
  onCardClick: (c: Card) => void;
  onCardMove: (c: Card, direcao: -1 | 1) => void;
  onCardDragStart: (card: Card) => void;
  onCardDragEnd: () => void;
  onDragOver: (e: React.DragEvent) => void;
  onDragLeave: (e: React.DragEvent) => void;
  onDrop: (e: React.DragEvent) => void;
}) {
  const ringClass = isHover
    ? 'ring-2 ring-primary ring-offset-2 ring-offset-background'
    : isDraggingFrom
      ? 'opacity-70'
      : '';

  return (
    <section
      className={`bg-muted rounded-xl border-t-4 ${TONE_TOP[column.tone]} p-3 flex flex-col min-h-0 transition-shadow ${ringClass}`}
      onDragOver={onDragOver}
      onDragLeave={onDragLeave}
      onDrop={onDrop}
    >
      <header className="mb-3 flex items-center justify-between flex-shrink-0">
        <h3 className="text-[11px] font-semibold uppercase tracking-wide text-foreground">{column.label}</h3>
        <span className="text-xs font-mono text-muted-foreground">{column.cards.length}</span>
      </header>
      <div className="space-y-2 flex-1 overflow-y-auto">
        {column.cards.length === 0 ? (
          <div className="text-xs text-muted-foreground text-center py-8">
            {isHover ? 'Soltar aqui' : 'Nenhuma OS'}
          </div>
        ) : (
          column.cards.map((card) => (
            <JobCard
              key={card.code}
              card={card}
              tone={column.tone}
              labelOverrides={labelOverrides}
              onClick={() => onCardClick(card)}
              onMove={(dir) => onCardMove(card, dir)}
              onDragStart={() => onCardDragStart(card)}
              onDragEnd={onCardDragEnd}
            />
          ))
        )}
      </div>
    </section>
  );
}

function JobCard({
  card,
  tone,
  labelOverrides,
  onClick,
  onMove,
  onDragStart,
  onDragEnd,
}: {
  card: Card;
  tone: Tone;
  labelOverrides: LabelOverrides;
  onClick: () => void;
  onMove: (direcao: -1 | 1) => void;
  onDragStart: () => void;
  onDragEnd: () => void;
}) {
  const isPending = card.pending_approval;
  const isDone = card.approved;

  // Card do protótipo (TaskCard do DS): fundo de cartão, borda fina, canto 12, sombra leve.
  // OS aguardando aprovação mantém o destaque do charter, agora no token de alerta.
  const wrapperClass = isPending
    ? 'bg-warning/10 border border-warning/50 hover:border-warning'
    : 'bg-card border border-border hover:border-muted-foreground/40';

  // Slot/area badge — usa qualquer dos campos preenchidos (vertical define qual usa).
  const slotBadgeText = card.slot ?? card.area ?? null;
  const usageText = formatUsage(card.usage_meter, card.usage_unit);

  return (
    <div
      draggable
      onDragStart={(e) => {
        e.dataTransfer.effectAllowed = 'move';
        // Sentinel pra Firefox aceitar drag (sem isso onDragStart não dispara em alguns engines).
        e.dataTransfer.setData('text/plain', card.code);
        onDragStart();
      }}
      onDragEnd={onDragEnd}
      role="button"
      tabIndex={0}
      aria-label={`${card.code} · ${card.item} · ${card.brand}${isPending ? ' · aguardando aprovação' : ''}. Enter abre os detalhes; Alt+seta move de coluna.`}
      aria-keyshortcuts="Alt+ArrowLeft Alt+ArrowRight"
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          onClick();
        } else if (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
          e.preventDefault();
          onMove(e.key === 'ArrowLeft' ? -1 : 1);
        }
      }}
      className={`rounded-xl p-3 shadow-sm cursor-grab active:cursor-grabbing transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background ${wrapperClass} ${isDone ? 'opacity-90' : ''}`}
      onClick={onClick}
    >
      <div className="flex items-center justify-between mb-2">
        <span className="font-mono text-[13px] font-semibold text-foreground tracking-wider">{card.code}</span>
        {isPending ? (
          <span className="text-[10px] px-1.5 py-0.5 bg-warning text-warning-foreground rounded font-medium uppercase tracking-wide">
            Aprov?
          </span>
        ) : isDone ? (
          <span className="text-xs text-success">Aprovado</span>
        ) : slotBadgeText ? (
          <span className={`text-xs px-1.5 rounded ${TONE_BOX_BADGE[tone]}`}>{slotBadgeText}</span>
        ) : card.wait ? (
          <span className="text-xs text-muted-foreground">{card.wait}</span>
        ) : null}
      </div>
      <div className="text-xs text-foreground mb-1">
        {card.item} · {card.brand}
      </div>
      {usageText && <div className="text-xs text-muted-foreground">{usageText}</div>}
      {isPending && card.quote_total ? (
        <div className="mt-2 pt-2 border-t border-warning/40 text-[11px] text-foreground">
          R$ {card.quote_total.toLocaleString('pt-BR')}
          {card.quote_items ? ` · ${card.quote_items} ${labelOverrides.item ? `${labelOverrides.item.toLowerCase()}s` : 'itens'}` : ''}
          {card.quote_status ? ` · ${card.quote_status}` : ''}
        </div>
      ) : isDone ? (
        <div className="mt-2 pt-2 border-t border-border text-xs text-muted-foreground">
          {card.status_label}
        </div>
      ) : card.executor ? (
        <div className="mt-2 pt-2 border-t border-border flex items-center gap-1.5">
          <div
            className={`w-5 h-5 rounded-full grid place-items-center text-[10px] font-bold ${
              tone === 'violet' ? 'bg-info/15 text-info' : 'bg-muted-foreground/15 text-muted-foreground'
            }`}
          >
            {card.executor_initials}
          </div>
          <span className="text-xs text-muted-foreground">
            {card.executor}
            {card.eta ? ` · ETA ${card.eta}` : ''}
          </span>
        </div>
      ) : null}
    </div>
  );
}

function JobDrawer({ card, labelOverrides, onClose }: { card: Card; labelOverrides: LabelOverrides; onClose: () => void }) {
  const slotBadge = card.slot ?? card.area ?? null;
  const usageText = formatUsage(card.usage_meter, card.usage_unit);
  const fecharRef = useRef<HTMLButtonElement>(null);
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  // Foco vai para o Fechar ao abrir e volta para o card de origem ao fechar; Esc fecha.
  useEffect(() => {
    const origem = document.activeElement as HTMLElement | null;
    fecharRef.current?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onCloseRef.current();
    };
    window.addEventListener('keydown', onKey);
    return () => {
      window.removeEventListener('keydown', onKey);
      origem?.focus?.();
    };
  }, []);

  const fatos: Array<[string, string | null | undefined]> = [
    [labelOverrides.executor ?? 'Responsável', card.executor],
    ['Previsão', card.eta],
    ['Na etapa há', card.wait],
    ['Situação', card.status_label],
  ];
  const fatosPreenchidos = fatos.filter(([, v]) => v);

  return (
    <aside
      aria-label={`Detalhes de ${card.code}`}
      className="fixed top-0 right-0 h-full w-[480px] max-w-full bg-card border-l border-border shadow-2xl flex flex-col z-30"
    >
      <header className="px-5 py-4 border-b border-border flex items-center justify-between flex-shrink-0">
        <div>
          <div className="flex items-center gap-2 mb-0.5">
            <h2 className="font-mono text-lg font-bold text-foreground tracking-wider">{card.code}</h2>
            {slotBadge && (
              <span className="text-xs px-1.5 py-0.5 bg-info/10 text-info rounded">{slotBadge}</span>
            )}
          </div>
          <div className="text-sm text-muted-foreground">
            {card.item} · {card.brand}{usageText ? ` · ${usageText}` : ''}
          </div>
        </div>
        <Button ref={fecharRef} type="button" variant="ghost" size="icon" onClick={onClose} aria-label="Fechar detalhes">
          <X className="h-4 w-4" aria-hidden="true" />
        </Button>
      </header>

      {card.pending_approval && (
        <div className="px-5 py-3 bg-warning/10 border-b border-warning/40 flex-shrink-0">
          <div className="text-sm font-medium text-foreground">Aguarda aprovação do cliente</div>
          <div className="text-xs text-muted-foreground">
            {card.quote_items ? `${card.quote_items} ${labelOverrides.item ? `${labelOverrides.item.toLowerCase()}s` : 'itens'} no orçamento` : 'Orçamento enviado'}
            {card.quote_status ? ` · ${card.quote_status}` : ''}
          </div>
        </div>
      )}

      <div className="flex-1 overflow-y-auto">
        {/* Onda 5 (ADR 0192) — Integração Vendas × Oficina A1 KB-9.75.
            Card renderiza quando OS está em coluna 'pronto' (= FSM `entregue_completo` ·
            is_completed_status=true) AND o JobSheetObserver criou Transaction derivada
            (source='oficina'). Loose coupling via window.CustomEvent — Sells/Index
            (Worker A Onda 4) registra listener pra abrir drawer SaleSheet. */}
        {card.approved && card.venda_derivada && (
          <VendaDerivadaCard venda={card.venda_derivada} />
        )}

        <DrawerSection title="Resumo">
          {fatosPreenchidos.length > 0 ? (
            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
              {fatosPreenchidos.map(([rotulo, valor]) => (
                <div key={rotulo}>
                  <dt className="text-xs text-muted-foreground">{rotulo}</dt>
                  <dd className="text-foreground">{valor}</dd>
                </div>
              ))}
            </dl>
          ) : (
            <p className="text-sm text-muted-foreground">Sem responsável nem previsão registrados.</p>
          )}
        </DrawerSection>

        {/* Antes este drawer mostrava sintoma, fotos, peças e linha do tempo FICTÍCIOS (iguais
            para toda OS). O card não traz esses dados; eles vivem na folha da OS — o drawer agora
            diz isso e leva até lá, em vez de exibir conteúdo inventado. */}
        <DrawerSection title="Defeito, fotos, peças e histórico" last>
          <p className="text-sm text-muted-foreground mb-3">
            Ficam na folha da OS, com o que foi registrado de verdade.
          </p>
          {card.id ? (
            <Button asChild size="sm" variant="outline">
              <Link href={`/repair/job-sheet/${card.id}`}>
                <ExternalLink className="mr-1 h-4 w-4" aria-hidden="true" /> Abrir a folha da OS
              </Link>
            </Button>
          ) : (
            <p className="text-xs text-muted-foreground">
              Card de exemplo: cadastre os status em Status de reparo para ver as OS reais.
            </p>
          )}
        </DrawerSection>
      </div>
    </aside>
  );
}

function DrawerSection({
  title,
  children,
  last,
}: {
  title: string;
  children: React.ReactNode;
  last?: boolean;
}) {
  return (
    <section className={`px-5 py-4 ${last ? '' : 'border-b border-border'}`}>
      <h3 className="text-xs uppercase tracking-wide text-muted-foreground font-medium mb-2">{title}</h3>
      {children}
    </section>
  );
}
