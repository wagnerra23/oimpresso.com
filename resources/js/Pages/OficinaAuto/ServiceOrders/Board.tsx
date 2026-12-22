// @memcofre tela=/oficina-auto/ordens-servico/board module=OficinaAuto
// Pátio: as OS de mecânica abertas, da recepção à retirada. Forma: protótipo oficina-page.jsx
// §Patio + oficina-fila.jsx, aprovado [W] 2026-12-22. Contrato em Board.charter.md + Board.casos.md.
//
//   Agora (o que pede ação) + busca + Colunas por + Quadro | Lista | Fila
//   Quadro: colunas do FSM oficina_mecanica_os, vindas do servidor. Box e Mecânico só reagrupam.
//
// Etapa só muda pelo servidor (ExecuteStageActionService, ADR 0143): o arraste e o botão do cartão
// pedem a mesma ação, com confirmação. Se a conferência tem pendência, os dois abrem a OS no que
// falta em vez de deixar a pessoa confirmar e receber a recusa.
//
// Altura: a raiz preenche o .main-body e só o miolo rola (o shell não rola; 2026-06-11).
// Handlers com useCallback: React 19 + dnd-kit, lição do PR #717.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Printer, Search, X } from 'lucide-react';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline } from '@/Components/layout';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import type { DropVerdict } from '@/Components/shared/kanbanDrag';
import { printOficinaFila, type FilaPrintRow } from '@/Lib/printOficinaFila';
import KanbanDndProvider from '@/Pages/OficinaAuto/ProducaoOficina/_components/KanbanDndProvider';
import DragConfirmDialog, { type PendingTransition } from '@/Pages/OficinaAuto/ProducaoOficina/_components/DragConfirmDialog';
import ServiceOrderRichSheet from '@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet';
import ServiceOrderKanbanColumn from './_components/board/ServiceOrderKanbanColumn';
import type { EtapaDoCartao, ServiceOrderCardData } from './_components/board/ServiceOrderKanbanCard';
import BoardLista, { type StageInfoMap } from './_components/board/BoardLista';
import BoardFila from './_components/board/BoardFila';
import PlacaVeiculo from './_components/board/PlacaVeiculo';
import { moveDoBotao, movePara, ROTULO_DA_ACAO, type AllowedMove } from './_components/board/etapas';
import { boxesEmUso, ATENCAO, faltaNaConferencia, textoDaFalta, TOM_TEXTO, type AtencaoKey } from './_components/board/patio';

interface BoardColumn {
  key: string;
  name: string;
  color: string | null;
  cards: ServiceOrderCardData[];
  count: number;
}

interface BoardKpis {
  total: number;
  recepcao: number;
  em_diagnostico: number;
  aguardando_aprovacao: number;
  aguardando_pecas: number;
  em_execucao: number;
  pronto_retirada: number;
  atrasadas: number;
  valor_em_curso: number;
  boxes_total: number;
}

interface Props {
  columns: BoardColumn[];
  kpis: BoardKpis;
  process_seeded: boolean;
  filters: { q: string; mecanico: number | null; box: string | null };
  filterOptions: { boxes: string[]; mecanicos: Array<{ id: number; nome: string }> };
}

type BoardFoco = 'etapa' | 'box' | 'mecanico';
type BoardView = 'quadro' | 'lista' | 'fila';

const ROTA = '/oficina-auto/ordens-servico/board';
const FOCO_STORAGE_KEY = 'oficinaBoard.foco';
const VIEW_STORAGE_KEY = 'oficinaBoard.view';
const BOARD_VIEWS: readonly string[] = ['quadro', 'lista', 'fila'];

const guardar = (chave: string, valor: string) => {
  try { window.localStorage.setItem(chave, valor); } catch { /* sem espaço ou bloqueado: a preferência só não fica salva */ }
};

/** ?view= vence a preferência salva. Valor que não existe mais (a antiga Grade) cai no Quadro. */
function initialBoardView(): BoardView {
  if (typeof window === 'undefined') return 'quadro';
  const daUrl = new URLSearchParams(window.location.search).get('view');
  const achado = [daUrl, window.localStorage.getItem(VIEW_STORAGE_KEY)].find((v) => v !== null && BOARD_VIEWS.includes(v));
  return (achado as BoardView | undefined) ?? 'quadro';
}

function initialFoco(): BoardFoco {
  const v = typeof window !== 'undefined' ? window.localStorage.getItem(FOCO_STORAGE_KEY) : null;
  return v === 'box' || v === 'mecanico' ? v : 'etapa';
}

/** Coluna exibida: etapa FSM, box ou mecânico. */
interface DisplayColumn {
  key: string;
  name: string;
  color: string | null;
  cards: ServiceOrderCardData[];
  capacity: string | null;
}

export default function ServiceOrdersBoard({ columns, process_seeded, filters, filterOptions }: Props) {
  const [searchInput, setSearchInput] = useState(filters.q ?? '');
  const searchRef = useRef<HTMLInputElement | null>(null);
  const [atencao, setAtencao] = useState<AtencaoKey | null>(null);
  const [focusedId, setFocusedId] = useState<number | null>(null);
  const [foco, setFocoState] = useState<BoardFoco>(initialFoco);
  const [view, setViewState] = useState<BoardView>(initialBoardView);

  const setFoco = useCallback((v: BoardFoco) => {
    setFocoState(v);
    setFocusedId(null);
    guardar(FOCO_STORAGE_KEY, v);
  }, []);

  const setView = useCallback((v: BoardView) => {
    setViewState(v);
    setFocusedId(null);
    guardar(VIEW_STORAGE_KEY, v);
    const url = new URL(window.location.href);
    url.searchParams.set('view', v);
    window.history.replaceState(window.history.state, '', url.toString());
  }, []);

  // Busca no servidor (placa, cliente, serviço, número). Mecânico e box podem vir pela URL.
  const buscar = useCallback((next: { q?: string; mecanico?: number | null; box?: string | null }) => {
    const params: Record<string, string | number> = { view };
    if (next.q) params.q = next.q;
    if (next.mecanico) params.mecanico = next.mecanico;
    if (next.box) params.box = next.box;
    router.get(ROTA, params, { preserveState: true, preserveScroll: true, replace: true });
  }, [view]);

  useEffect(() => {
    if (searchInput === (filters.q ?? '')) return;
    const t = setTimeout(() => buscar({ q: searchInput, mecanico: filters.mecanico, box: filters.box }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchInput]);

  const limparTudo = () => {
    setAtencao(null);
    setSearchInput('');
    if (filters.q || filters.mecanico || filters.box) buscar({});
  };

  const [openOsId, setOpenOsId] = useState<number | null>(null);
  const handleCardClick = useCallback((c: ServiceOrderCardData) => setOpenOsId(c.id), []);
  const handleSheetOpenChange = useCallback((open: boolean) => { if (!open) setOpenOsId(null); }, []);
  const reloadBoard = useCallback(() => { router.reload({ only: ['columns', 'kpis'] }); }, []);

  const [pending, setPending] = useState<PendingTransition | null>(null);
  const [loading, setLoading] = useState(false);

  /** Arraste e botão passam por aqui: com pendência abre a OS, sem pendência pede confirmação. */
  const pedirMudanca = useCallback((card: ServiceOrderCardData, from: string, move: AllowedMove) => {
    const falta = faltaNaConferencia(card);
    if (falta.length > 0) {
      toast.warning(textoDaFalta(falta));
      setOpenOsId(card.id);
      return;
    }
    setPending({
      subjectId: card.id, // o endpoint /fsm/execute usa o id da OS
      fromColumn: from,
      toColumn: move.toColumn,
      actionKey: move.actionKey,
      actionLabel: move.actionLabel,
      isCritical: move.isCritical,
      title: move.title,
      description: move.description,
      plate: card.plate ?? undefined,
      cliente_nome: card.cliente_nome,
      subjectLabel: 'Veículo',
    });
  }, []);

  // Etapa real de cada OS: vale para a Lista, a Fila, a impressão e as colunas por box/mecânico.
  const stageByCardId = useMemo<StageInfoMap>(() => {
    const m: StageInfoMap = new Map();
    columns.forEach((col, index) => col.cards.forEach((c) => m.set(c.id, { key: col.key, name: col.name, color: col.color, index })));
    return m;
  }, [columns]);

  const handleDragMove = useCallback((_id: number, from: string, to: string, card: ServiceOrderCardData) => {
    if (!card.in_pipeline) {
      toast.warning('OS sem pipeline iniciado: abra a OS para iniciar antes de mover.');
      return;
    }
    const move = movePara(from, to);
    if (!move) {
      const nome = (key: string) => columns.find((c) => c.key === key)?.name ?? key;
      toast.warning(`Transição não permitida (${nome(from)} → ${nome(to)}).`);
      return;
    }
    pedirMudanca(card, from, move);
  }, [columns, pedirMudanca]);

  /** 'blocked' = a coluna não recebe; 'confirm' = recebe, mas falta item na conferência. */
  const evaluateDrop = useCallback((from: string, to: string, card: ServiceOrderCardData): DropVerdict => {
    if (!movePara(from, to)) return 'blocked';
    return faltaNaConferencia(card).length > 0 ? 'confirm' : 'advance';
  }, []);

  const handleCardAction = useCallback((card: ServiceOrderCardData) => {
    const etapa = stageByCardId.get(card.id)?.key ?? '';
    const move = moveDoBotao(etapa);
    if (move) pedirMudanca(card, etapa, move);
    else setOpenOsId(card.id);
  }, [stageByCardId, pedirMudanca]);

  const handleConfirm = useCallback(async () => {
    if (!pending) return;
    setLoading(true);
    try {
      const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const res = await fetch(`/oficina-auto/service-orders/${pending.subjectId}/fsm/execute`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify({ action_key: pending.actionKey }),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) {
        toast.error(json?.error ?? `Falha HTTP ${res.status}`);
        return;
      }
      toast.success(`Etapa aplicada: ${pending.actionLabel}`);
      setPending(null);
      reloadBoard();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Erro ao mudar a etapa');
    } finally {
      setLoading(false);
    }
  }, [pending, reloadBoard]);

  const handleCancel = useCallback(() => { if (!loading) setPending(null); }, [loading]);

  const renderPreview = useCallback((c: ServiceOrderCardData) => (
    <div className="max-w-[240px] cursor-grabbing space-y-1.5 rounded-lg border border-primary bg-card p-3 text-[13px] text-foreground shadow-lg" role="presentation" aria-hidden>
      {c.plate ? <PlacaVeiculo placa={c.plate} /> : null}
      <p className="truncate font-semibold">{c.veiculo ?? 'Veículo'}</p>
    </div>
  ), []);

  const todos = useMemo(() => columns.flatMap((c) => c.cards), [columns]);
  const testa = ATENCAO.find((a) => a.id === atencao)?.testa;

  const displayColumns = useMemo<DisplayColumn[]>(() => {
    const filtra = (cards: ServiceOrderCardData[]) => (testa ? cards.filter(testa) : cards);
    if (foco === 'etapa') {
      return columns.map((col) => ({
        key: col.key,
        name: col.name,
        color: col.color,
        cards: filtra(col.cards),
        // Ocupação real: conta antes do filtro da faixa.
        capacity: col.key === 'em_execucao' && filterOptions.boxes.length > 0 ? `${boxesEmUso(col.cards, filterOptions.boxes)}/${filterOptions.boxes.length} boxes` : null,
      }));
    }
    const visiveis = filtra(todos);
    const grupo = (key: string, name: string, cards: ServiceOrderCardData[]): DisplayColumn => ({ key, name, color: null, cards, capacity: null });
    // "Sem box"/"Sem mecânico" recolhe também quem aponta para um box ou mecânico fora da lista:
    // nenhuma OS some do quadro ao trocar as colunas.
    if (foco === 'box') {
      return [
        ...filterOptions.boxes.map((b) => grupo(`box-${b}`, b, visiveis.filter((c) => c.box === b))),
        grupo('box-none', 'Sem box', visiveis.filter((c) => c.box === null || !filterOptions.boxes.includes(c.box))),
      ];
    }
    const conhecidos = new Set(filterOptions.mecanicos.map((m) => m.id));
    return [
      ...filterOptions.mecanicos.map((m) => grupo(`mec-${m.id}`, m.nome, visiveis.filter((c) => c.mechanic_id === m.id))),
      grupo('mec-none', 'Sem mecânico', visiveis.filter((c) => c.mechanic_id === null || !conhecidos.has(c.mechanic_id))),
    ];
  }, [columns, todos, foco, testa, filterOptions.boxes, filterOptions.mecanicos]);

  const visibleCards = useMemo(() => displayColumns.flatMap((c) => c.cards), [displayColumns]);

  const etapaDe = useCallback((c: ServiceOrderCardData): EtapaDoCartao | null => stageByCardId.get(c.id) ?? null, [stageByCardId]);
  const actionLabelFor = useCallback((c: ServiceOrderCardData) => ROTULO_DA_ACAO[stageByCardId.get(c.id)?.key ?? ''] ?? null, [stageByCardId]);

  // Teclado: N nova OS · / busca · setas andam pelos cartões · Enter abre · Esc solta o foco.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || openOsId !== null || pending !== null) return;
      const alvo = e.target instanceof HTMLElement ? e.target : null;
      if (e.key === 'Escape') { setFocusedId(null); return; }
      if (alvo?.closest('input, textarea, select, [contenteditable="true"], [role="dialog"], [role="listbox"]')) return;
      if (e.key === '/') { e.preventDefault(); searchRef.current?.focus(); return; }
      if (e.key.toLowerCase() === 'n') { e.preventDefault(); router.visit('/oficina-auto/ordens-servico/create'); return; }
      if (view !== 'quadro' || alvo?.closest('button, a, [role="combobox"]')) return;
      if (e.key === 'Enter') {
        if (focusedId !== null && visibleCards.some((c) => c.id === focusedId)) { e.preventDefault(); setOpenOsId(focusedId); }
        return;
      }
      const passo = ({ ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 } as Record<string, number>)[e.key];
      if (passo === undefined || visibleCards.length === 0) return;
      e.preventDefault();
      setFocusedId((prev) => {
        const i = visibleCards.findIndex((c) => c.id === prev);
        return visibleCards[i === -1 ? 0 : Math.min(visibleCards.length - 1, Math.max(0, i + passo))]?.id ?? prev;
      });
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [visibleCards, focusedId, openOsId, pending, view]);

  const handlePrintFila = () => {
    const rows: FilaPrintRow[] = visibleCards.map((c) => {
      const stage = stageByCardId.get(c.id);
      const prazo = c.expected_completion ? new Date(c.expected_completion) : null;
      return {
        number: c.number,
        etapa: stage?.name ?? '—',
        etapaIndex: stage?.index ?? 99,
        vehicle: c.veiculo,
        plate: c.plate,
        cliente: c.cliente_nome,
        mecanico: c.mechanic_name,
        box: c.box,
        prazo: prazo && !Number.isNaN(prazo.getTime()) ? prazo.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : null,
        valor: c.valor,
        atrasada: c.is_overdue,
      };
    });
    const filtro = [
      filters.q ? `busca "${filters.q}"` : null,
      ATENCAO.find((a) => a.id === atencao)?.label ?? null,
      filters.box ? `box ${filters.box}` : null,
    ].filter(Boolean).join(' · ');
    toast.info('Preparando impressão da fila…');
    printOficinaFila(rows, { filtro: filtro || null })
      .catch((e: unknown) => toast.error(e instanceof Error ? e.message : 'Falha ao imprimir a fila'));
  };

  const filtrado = atencao !== null || Boolean(filters.q || filters.mecanico || filters.box);

  return (
    <>
      <Head title="Pátio · Oficina Auto" />
      <div className="flex min-h-0 flex-1 flex-col bg-background">
        <PageHeader
          title="Oficina Auto"
          actions={
            <>
              <Button variant="ghost" size="sm" className="max-sm:hidden" onClick={handlePrintFila} data-testid="board-print-fila">
                <Printer className="mr-1.5 h-3.5 w-3.5" aria-hidden /> Imprimir fila
              </Button>
              <PageHeaderPrimary label="Nova OS" href="/oficina-auto/ordens-servico/create" title="Nova OS (N)" />
            </>
          }
          below={<ModuleTabs modulo="Oficina Auto" />}
        />

        {!process_seeded ? (
          <div className="flex-1 overflow-y-auto p-6"><EmptyProcessState /></div>
        ) : (
          <>
            <Inline wrap className="flex-none gap-x-5 gap-y-2 px-6 py-3">
              <Inline wrap gap={0} className="-ml-2.5" role="group" aria-label="Precisa de atenção agora">
                {ATENCAO.map((a) => {
                  const n = todos.filter(a.testa).length;
                  const ativo = atencao === a.id;
                  return (
                    <button
                      key={a.id}
                      type="button"
                      disabled={n === 0 && !ativo}
                      aria-pressed={ativo}
                      onClick={() => { setAtencao(ativo ? null : a.id); setFocusedId(null); }}
                      data-testid={`board-agora-${a.id}`}
                      className={
                        'inline-flex min-h-8 items-center gap-1.5 rounded-md border px-2.5 text-[13px] text-muted-foreground '
                        + (ativo ? 'border-primary bg-primary/10 text-foreground' : 'border-transparent enabled:hover:bg-muted')
                      }
                    >
                      <b className={'text-lg font-semibold tabular-nums tracking-tight ' + (n === 0 ? '' : a.tom === 'neutro' ? 'text-foreground' : TOM_TEXTO[a.tom])}>{n}</b>
                      {a.label}
                      {ativo ? <X size={11} aria-hidden /> : null}
                    </button>
                  );
                })}
              </Inline>

              <Inline wrap gap={3} className="min-w-0 flex-[1_1_440px]">
                <div className="relative min-w-0 flex-[1_1_200px]">
                  <Search size={14} className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" aria-hidden />
                  <Input
                    ref={searchRef}
                    type="search"
                    value={searchInput}
                    onChange={(e) => setSearchInput(e.target.value)}
                    placeholder="Placa, cliente, serviço ou número"
                    aria-label="Buscar por placa, cliente, serviço ou número"
                    aria-keyshortcuts="/"
                    className="h-[34px] !pl-8 !pr-8 [&::-webkit-search-cancel-button]:hidden"
                  />
                  {searchInput !== '' ? (
                    <button
                      type="button"
                      className="absolute right-1.5 top-1/2 inline-grid h-6 w-6 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                      onClick={() => setSearchInput('')}
                      aria-label="Limpar busca"
                      data-testid="board-search-clear"
                    >
                      <X size={12} aria-hidden />
                    </button>
                  ) : null}
                </div>

                {view === 'quadro' ? (
                  <Inline className="flex-none text-[13px] text-muted-foreground">
                    <span id="colunas-por" className="whitespace-nowrap">Colunas por</span>
                    <Select value={foco} onValueChange={(v) => setFoco(v as BoardFoco)}>
                      <SelectTrigger size="sm" className="w-[116px]" aria-labelledby="colunas-por" data-testid="board-colunas-por"><SelectValue /></SelectTrigger>
                      <SelectContent>
                        <SelectItem value="etapa">Etapa</SelectItem>
                        <SelectItem value="box" disabled={filterOptions.boxes.length === 0}>Box</SelectItem>
                        <SelectItem value="mecanico" disabled={filterOptions.mecanicos.length === 0}>Mecânico</SelectItem>
                      </SelectContent>
                    </Select>
                  </Inline>
                ) : null}

                <Segmented
                  value={view}
                  onValueChange={(v) => setView(v as BoardView)}
                  options={[{ value: 'quadro', label: 'Quadro' }, { value: 'lista', label: 'Lista' }, { value: 'fila', label: 'Fila' }]}
                  aria-label="Visualização"
                  className="flex-none"
                />
              </Inline>
            </Inline>

            <div className="min-h-0 flex-1 overflow-hidden">
              {visibleCards.length === 0 && (filtrado || view !== 'quadro') ? (
                <div className="space-y-2 px-6 py-16 text-center">
                  <p className="text-sm font-semibold text-foreground">Nenhuma OS encontrada</p>
                  <p className="text-[13px] text-muted-foreground">
                    {filtrado ? 'Confira a placa ou limpe a busca. OS entregue não aparece no Pátio.' : 'Não há OS aberta na oficina.'}
                  </p>
                  {filtrado ? <Button variant="outline" size="sm" onClick={limparTudo}>Limpar busca e filtro</Button> : null}
                </div>
              ) : view === 'lista' ? (
                <BoardLista rows={visibleCards} stageByCardId={stageByCardId} onRowClick={handleCardClick} />
              ) : view === 'fila' ? (
                <BoardFila rows={visibleCards} stageByCardId={stageByCardId} onOrderChanged={reloadBoard} />
              ) : (
                <div className="h-full overflow-x-auto px-6 pb-4">
                  <KanbanDndProvider<ServiceOrderCardData, string> onMove={handleDragMove} renderPreview={renderPreview} evaluateDrop={evaluateDrop}>
                    <div className="grid h-full grid-rows-[minmax(0,1fr)] gap-2" style={{ gridTemplateColumns: `repeat(${displayColumns.length}, minmax(186px, 1fr))` }}>
                      {displayColumns.map((col) => (
                        <ServiceOrderKanbanColumn
                          key={col.key}
                          stageKey={col.key}
                          name={col.name}
                          color={col.color}
                          cards={col.cards}
                          capacity={col.capacity}
                          focusedId={focusedId}
                          etapaDe={foco === 'etapa' ? null : etapaDe}
                          actionLabelFor={actionLabelFor}
                          onCardAction={handleCardAction}
                          onCardClick={handleCardClick}
                        />
                      ))}
                    </div>
                  </KanbanDndProvider>
                </div>
              )}
            </div>
          </>
        )}
      </div>

      <ServiceOrderRichSheet serviceOrderId={openOsId} open={openOsId !== null} onOpenChange={handleSheetOpenChange} onOrderChanged={reloadBoard} />
      <DragConfirmDialog pending={pending} loading={loading} onConfirm={handleConfirm} onCancel={handleCancel} />
    </>
  );
}

ServiceOrdersBoard.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

function EmptyProcessState() {
  return (
    <div className="rounded-lg border border-dashed border-border bg-card p-10 text-center max-w-lg mx-auto">
      <p className="text-sm font-medium text-foreground">Quadro ainda não configurado</p>
      <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
        O processo FSM <code className="font-mono">oficina_mecanica_os</code> não está cadastrado pra este negócio.
        Rode o seeder <code className="font-mono">OficinaAutoFsmSeeder</code> pra ativar as etapas do quadro.
      </p>
    </div>
  );
}
