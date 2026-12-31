// Trabalho — a lista ÚNICA do hub Forja.
//
// @memcofre
//   tela: /forja/trabalho
//   module: Forja
//   adrs: 0070 (Jira-style) · 0093 (Tier 0) · 0253 (primitivos) · 0388 (réplica primeiro) · UI-0013
//   permissao: jana.mcp.usage.all
//   paridade: prototipo-ui/cowork/Wagner/forja-page.jsx — view `trabalho`, sub-visão `lista`
//
// ── PARIDADE §11 ONDA 4 (2026-09-02) — a tela é a do protótipo ──────────────
// Decisão [W]: *"pode fazer igual ao protótipo e revogar todo o resto"*. A lei é a
// ADR 0388 ("réplica primeiro"): o protótipo é o contrato de LAYOUT, e a
// conformidade do DS vira item em `INCONSISTENCIAS-replica.md`, não veto.
//
// O que a sonda mediu em 2026-09-02 (`forja-cockpit-visual-comparison.md`) e o
// que esta onda fecha:
//
//   D2 filtros em 1 linha × 3   → agora são as MESMAS três barras do protótipo
//                                 (`fj-frentebar` · `fj-toolbar` · `fj-filterbar2`)
//   D2 linha com 3 colunas × 13 → a `fj-row` densa, com os slots que têm dado real
//   D4 KPI valor 22px × 17px    → `tf-kpi-v` do bundle (17px), no lugar do KpiCard canon
//   D8 KPI é DIV × BUTTON       → o KPI VOLTA A FILTRAR: clicar recorta a lista
//   D6 primary 0,55 × 0,70      → herdado do `[data-theme="dark"] .fj-page` (Onda 2.1)
//
// ── O QUE MUDOU DE VOCABULÁRIO, e por que não é regressão de DS ─────────────
// Saíram `PageHeader`, `KpiGrid`/`KpiCard` e os primitivos `Grid`/`Inline`/`Stack`
// desta tela; entraram as classes `fj-`/`tf-` do `cowork-forja-bundle.css`. Isso
// é a ADR 0388 aplicada: onde existe âncora de design, a aparência é a dela. O
// header canon continua em `<ForjaHub>` (Onda 2), que é o dono do topo em TODAS
// as telas do hub — não foi tocado aqui.
//
// ── O QUE NÃO VEIO DO PROTÓTIPO, e por que é decisão, não esquecimento ──────
// Cada item abaixo está no charter §"Diferenças declaradas" e na lista de
// inconsistências. Nenhum é "não deu tempo": todos os quatro exigem
// COMPORTAMENTO novo, e a ADR 0388 é licença de aparência (D-5, textual:
// "usar 'é réplica' para tocar comportamento (rota, permissão, dado, cálculo)").
//
//   · checkbox + `.fj-bulkbar`  → mutação em massa; sem endpoint, e o charter
//                                 proíbe escrita fora do `TaskCrudService` (FSM)
//   · `Perguntar ✦`             → abre o painel de IA, que não existe
//     (`Papéis` SAIU desta lista em 2026-09-03: o painel virou
//      `_components/ForjaRunbook.tsx` e o botão está montado na `fj-toolbar`.
//      O painel é leitura pura, derivada de `trabalhoTokens.ts` — sem query,
//      sem escrita, logo sem a afordância falsa que motivou a ausência.)
//   · `carry ×N` e `frescor`    → campos que `mcp_tasks` não tem
//   · atalhos `j`/`k`/`↵`/`?`   → a hint do rodapé sairia anunciando teclado que
//                                 esta tela não escuta (afordância falsa, LC-15)
//
// ── ESTADO QUE MORA NO NAVEGADOR, igual ao protótipo ────────────────────────
// Favorito, fixado, visões salvas, densidade e grupos colapsados são
// `localStorage` — no protótipo TAMBÉM são (linhas 787-830 do `forja-page.jsx`).
// Não viram coluna nem user-pref no banco: o Non-Goal do charter ("rank híbrido
// com pin PERSISTIDO... depende de user-pref gravada") segue valendo inteiro.
// Filtro, ordem, agrupamento, KPI-filtro e papel viajam na URL — assim o link
// carrega a vista, e o D1 (partial reload) continua sendo o que o §11 pede.

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import ForjaHub from '../../team-mcp/Forja/_components/ForjaHub';
import TrabalhoQuadro, { type EixoQuadro } from './_components/TrabalhoQuadro';
import TrabalhoLista, { type TarefaLista } from './_components/TrabalhoLista';
import ForjaRunbook from './_components/ForjaRunbook';
import { PAPEIS as PAPEL_INFO, STATUS_FJ as STATUS_INFO } from './_components/trabalhoTokens';
import { SITUACAO } from '../Desenvolvimento/_components/comum';
import FilaPorResultado from './_components/FilaPorResultado';
import GavetaDaTarefa from './_components/GavetaDaTarefa';
import MudarVarias from './_components/MudarVarias';
import NovaTarefa from './_components/NovaTarefa';
import PlanilhaDaLista from './_components/PlanilhaDaLista';
import type { RecursosDaTela } from './_components/tarefaNaTela';
import { Search, Star as StarIcon } from 'lucide-react';

interface Kpis {
  total: number; ativas: number; p0: number; fazendo: number;
  bloqueadas: number; sem_dono: number; atrasadas: number;
  /** Quantas a lista carregou; menor que `total` quando ela foi cortada (UC-TRAB-20). */
  mostradas: number;
  /** Quantas o cartão ou o papel escolhido achou, antes do corte. Sem recorte, é o total. */
  encontradas?: number;
}
const KPIS_VAZIO: Kpis = { total: 0, ativas: 0, p0: 0, fazendo: 0, bloqueadas: 0, sem_dono: 0, atrasadas: 0, mostradas: 0 };

interface Props {
  titulo: string;
  subtitle: string;
  filtros: Record<string, unknown>;
  sorts: string[];
  statuses: string[];
  /** Allowlists do backend — espelhá-las aqui criaria 2ª declaração pra divergir. */
  grupos: string[];
  papeis: string[];
  /** Fases do pipeline (`ForjaQuadroService`) — só o rótulo, pro selo da linha. */
  fases?: { key: string; label: string }[];
  /** Lidos pelo <ForjaHub>, que leva ao Planejamento só o que ele entende. */
  filtrosGantt?: string[];
  agents?: string[];
  tasks?: TarefaLista[];
  kpis?: Kpis;
  frentes?: Record<number, string>;
  /** Nulo com tudo desligado: a lista é só de leitura, como sempre foi (US-FORJA-030). */
  recursos?: RecursosDaTela | null;
  dono?: boolean;
}

const ORDEM_LABEL: Record<string, string> = {
  rank: 'mais importantes', execucao: 'situação', recent: 'recentes', due: 'vencimento', title: 'título', id: 'número',
};
const GRUPO_LABEL: Record<string, string> = {
  status: 'Situação', onda: 'Etapa', papel: 'Quem', prioridade: 'Prioridade', modulo: 'Módulo',
};
/** O que o total está contando: sem filtro, só as abertas. */
const QUAIS: Record<string, string> = { abertas: 'abertas', done: 'concluídas' };
/** Rótulo do chip que aparece quando o KPI-filtro está ligado (`hfLabel` do protótipo). */
const SAUDE_LABEL: Record<string, string> = { p0: 'urgentes', fazendo: 'fazendo', bloqueadas: 'paradas' };

/** Leitura tolerante de `localStorage` — o protótipo faz o mesmo try/catch. */
function lerLocal<T>(chave: string, fallback: T): T {
  try {
    const cru = localStorage.getItem(chave);
    return cru ? (JSON.parse(cru) as T) : fallback;
  } catch { return fallback; }
}
function gravarLocal(chave: string, valor: unknown): void {
  try { localStorage.setItem(chave, JSON.stringify(valor)); } catch { /* modo privado, cota: seguir sem persistir */ }
}

// `titulo`, `subtitle` e `statuses` seguem no contrato do controller mas NÃO são
// lidos aqui (o `subtitle` porque a nota da barra usa a copy LITERAL do protótipo):
// o título da tela é o `h1 Forja` do `<ForjaHub>` (o protótipo não repete título
// dentro da view), e `statuses` alimenta o filtro por status, que esta onda não
// desenha — o recorte por estado é o KPI-filtro. Tirá-los do controller seria
// mudar contrato de dados por causa de layout; ficam declarados em `Props`.
export default function Trabalho({
  filtros, sorts, grupos, papeis, fases = [], tasks = [], kpis = KPIS_VAZIO,
  agents = [], recursos = null, dono = false,
}: Props) {
  const [busca, setBusca] = useState(String(filtros.q ?? ''));
  const ordem = String(filtros.sort ?? 'rank');
  const visao = String(filtros.visao ?? 'lista');
  const eixo = String(filtros.eixo ?? 'execucao') as EixoQuadro;
  const grupo = String(filtros.grupo ?? 'status');
  const saude = filtros.saude ? String(filtros.saude) : null;
  const situacao = filtros.status ? String(filtros.status) : filtros.q ? 'busca' : 'abertas';
  const papelAtivo = filtros.papel ? String(filtros.papel) : null;

  // ─── Estado do viewer (localStorage), igual ao protótipo ───
  const [denso, setDenso] = useState(() => lerLocal('oimpresso.forja.denso', false));
  const [favOnly, setFavOnly] = useState(false);
  const [favoritos, setFavoritos] = useState<Set<string>>(() => new Set(lerLocal<string[]>('oimpresso.forja.fav', [])));
  const [fixados, setFixados] = useState<Set<string>>(() => new Set(lerLocal<string[]>('oimpresso.forja.pin', [])));
  const [visoes, setVisoes] = useState<{ name: string; qs: string }[]>(() => lerLocal('oimpresso.forja.views', []));
  const [colapsados, setColapsados] = useState<Set<string>>(() => new Set());
  const [runbookAberto, setRunbookAberto] = useState(false);

  // ─── A tarefa na tela (US-FORJA-030), só com a função ligada ───
  const naTela = !!recursos?.tarefa;
  const [aberta, setAberta] = useState<string | null>(() => (naTela ? new URLSearchParams(window.location.search).get('tarefa') : null));
  const [criando, setCriando] = useState(false);
  const [marcadas, setMarcadas] = useState<Set<string>>(() => new Set());
  const [porResultado, setPorResultado] = useState(false);

  useEffect(() => { gravarLocal('oimpresso.forja.denso', denso); }, [denso]);
  useEffect(() => { gravarLocal('oimpresso.forja.fav', [...favoritos]); }, [favoritos]);
  useEffect(() => { gravarLocal('oimpresso.forja.pin', [...fixados]); }, [fixados]);
  useEffect(() => { gravarLocal('oimpresso.forja.views', visoes); }, [visoes]);

  const alternar = useCallback((set: Set<string>, id: string): Set<string> => {
    const novo = new Set(set);
    if (novo.has(id)) novo.delete(id); else novo.add(id);
    return novo;
  }, []);

  /**
   * Recarrega só o que muda — cabeçalho e controles ficam.
   *
   * Vale pra TODO controle que recorta ou reordena (busca, ordem, agrupamento,
   * KPI-filtro, papel, visão): é o D1 do §11 — um GET Inertia parcial, sem full
   * reload, com a vista inteira na URL.
   */
  const aplicar = useCallback((patch: Record<string, string | null>) => {
    const query: Record<string, string> = {};
    for (const [k, v] of Object.entries({ ...filtros, ...patch })) {
      if (v !== null && v !== undefined && v !== '') query[k] = String(v);
    }
    router.get('/forja/trabalho', query, {
      preserveState: true, preserveScroll: true,
      only: ['tasks', 'kpis', 'filtros', 'agents'],
    });
  }, [filtros]);

  /** Liga/desliga o KPI-filtro — clicar o cartão aceso o apaga (toggle do protótipo). */
  const alternarSaude = useCallback((chave: string) => {
    aplicar({ saude: saude === chave ? null : chave });
  }, [aplicar, saude]);

  const submeterBusca = useCallback((e: React.FormEvent) => {
    e.preventDefault();
    aplicar({ q: busca });
  }, [aplicar, busca]);

  /** Salva a vista atual (a query string) — `localStorage`, como no protótipo. */
  const salvarVisao = useCallback(() => {
    const qs = window.location.search.replace(/^\?/, '');
    const name = `visão ${visoes.length + 1}`;
    setVisoes((v) => [...v, { name, qs }]);
  }, [visoes.length]);

  const faseLabel = useCallback((fase: string) => fases.find((f) => f.key === fase)?.label.replace(/^F[\d.]+\s+/, ''), [fases]);

  // ─── A lista que a tela desenha ───
  // O backend já recortou por busca/status/saúde/papel e ordenou. Aqui sobra o
  // que é DO VIEWER: o filtro de favoritos e o pin furando a fila.
  const visiveis = useMemo(
    () => (favOnly ? tasks.filter((t) => favoritos.has(t.task_id)) : tasks),
    [tasks, favOnly, favoritos],
  );

  const ordenadas = useMemo(() => {
    if (fixados.size === 0) return visiveis;
    // Estável: `sort` do V8 preserva a ordem do backend dentro de cada bloco.
    return [...visiveis].sort((a, b) => Number(fixados.has(b.task_id)) - Number(fixados.has(a.task_id)));
  }, [visiveis, fixados]);

  /**
   * Agrupamento — os cinco do protótipo. Ordem de inserção, como lá
   * (`Object.entries` do `groups`): o primeiro grupo é o do trabalho mais
   * bem-ranqueado, não o maior.
   */
  const gruposLista = useMemo(() => {
    const chaveDe = (t: TarefaLista): string => {
      switch (grupo) {
        case 'onda':       return t.forja_onda ?? 'Sem etapa';
        case 'papel':      return t.forja_papel ? `[${t.forja_papel}] ${PAPEL_INFO[t.forja_papel]?.nome ?? ''}`.trim() : 'Sem ninguém';
        case 'prioridade': return t.priority.toUpperCase();
        case 'modulo':     return t.module ?? 'Sem módulo';
        default:           return STATUS_INFO[t.status]?.label ?? SITUACAO[t.status] ?? t.status;
      }
    };
    const mapa = new Map<string, TarefaLista[]>();
    for (const t of ordenadas) {
      const k = chaveDe(t);
      const atual = mapa.get(k);
      if (atual) atual.push(t); else mapa.set(k, [t]);
    }
    return [...mapa.entries()];
  }, [ordenadas, grupo]);

  const totais = useMemo(() => ({
    n: ordenadas.length,
    p0: ordenadas.filter((t) => t.priority === 'p0').length,
    bloqueados: ordenadas.filter((t) => t.is_blocked || t.blocked_by.length > 0).length,
  }), [ordenadas]);

  const isLista = visao === 'lista';
  const encontradas = kpis.encontradas ?? kpis.total;

  return (
    <AppShellV2 title="Equipe" breadcrumbItems={[{ label: 'Plataforma' }, { label: 'Equipe' }]}>
      <ForjaHub active={isLista ? 'trabalho' : 'quadro'} ajustes={dono} novaTarefa={naTela && recursos?.pode.fazer ? () => setCriando(true) : undefined} />

      {/* `.fj-page` é o root do protótipo — e é o escopo onde o `--accent` dark
          vale 0,70 (bloco da Onda 2.1 no bundle). Sem ele, esta tela voltaria ao
          0,55 da fundação, que é o D6 de todas as rodadas de comparação. */}
      <div className="fj-page" data-testid="trabalho-page">
        <div className="fj-frentebar" data-contract="forja.trabalho.visao">
          {/* Lista, Quadro e Planejamento são as abas da Equipe (ADR 0507); o <ForjaHub> leva os filtros. */}
          <span className="fj-frente-note">
            <b className="mono">{kpis.total}</b> {QUAIS[situacao] ?? ''} ao todo, de toda a equipe
          </span>
          {/* A tela abre só com as abertas (UC-TRAB-25); a concluída fica a um clique, ou na busca. */}
          <button type="button" className="fj-gb-btn" onClick={() => aplicar({ status: situacao === 'done' ? null : 'done' })} data-testid="trabalho-concluidas">
            {situacao === 'done' ? 'voltar para as abertas' : 'ver as concluídas'}
          </button>
        </div>

        {/* KPI que FILTRA (D8): `<button>`, não `<div>`. No protótipo o número diz
            o tamanho do problema e o clique mostra quais são — por isso os valores
            vêm do POOL, nunca do recorte que eles mesmos aplicam. */}
        <div className="fj-kpirow" data-testid="trabalho-kpis" data-contract="forja.trabalho.kpis">
          <button type="button" className="tf-kpi" disabled>
            <span className="tf-kpi-v">{kpis.total}</span><span className="tf-kpi-l">Total</span>
          </button>
          <button type="button" onClick={() => alternarSaude('p0')} aria-pressed={saude === 'p0'}
            className={'tf-kpi click ' + (kpis.p0 ? 'bad' : 'ok') + (saude === 'p0' ? ' on' : '')} data-testid="trabalho-kpi-p0">
            <span className="tf-kpi-v">{kpis.p0}</span><span className="tf-kpi-l">Urgentes</span>
          </button>
          <button type="button" onClick={() => alternarSaude('fazendo')} aria-pressed={saude === 'fazendo'}
            className={'tf-kpi click' + (saude === 'fazendo' ? ' on' : '')} data-testid="trabalho-kpi-fazendo">
            <span className="tf-kpi-v">{kpis.fazendo}</span><span className="tf-kpi-l">Fazendo</span>
          </button>
          <button type="button" onClick={() => alternarSaude('bloqueadas')} aria-pressed={saude === 'bloqueadas'}
            className={'tf-kpi click ' + (kpis.bloqueadas ? 'warn' : 'ok') + (saude === 'bloqueadas' ? ' on' : '')} data-testid="trabalho-kpi-bloqueadas">
            <span className="tf-kpi-v">{kpis.bloqueadas}</span><span className="tf-kpi-l">Paradas</span>
          </button>
          <span className="fj-kpirow-note">toque num número para ver só essas</span>
        </div>

        <div className="fj-toolbar" data-contract="forja.trabalho.toolbar">
          <div className="fj-groupby">
            <span className="fj-groupby-lbl">{isLista ? 'Agrupar' : 'Mostrar'}</span>
            {isLista
              ? grupos.map((g) => (
                <button key={g} type="button" onClick={() => aplicar({ grupo: g })} aria-pressed={grupo === g}
                  className={'fj-gb-btn' + (grupo === g ? ' active' : '')} data-testid={`trabalho-grupo-${g}`}>
                  {GRUPO_LABEL[g] ?? g}
                </button>
              ))
              : (['pipeline', 'execucao'] as EixoQuadro[]).map((e) => (
                <button key={e} type="button" onClick={() => aplicar({ eixo: e })} aria-pressed={eixo === e}
                  className={'fj-gb-btn' + (eixo === e ? ' active' : '')} data-testid={`trabalho-eixo-${e}`}
                  title={e === 'execucao' ? 'Em que situação está cada tarefa' : 'Em que etapa está cada tela nova'}>
                  {e === 'execucao' ? 'Por situação' : 'Telas por etapa'}
                </button>
              ))}

            {isLista && <span className="fj-groupby-lbl" style={{ marginLeft: 8 }}>Ordem</span>}
            {isLista && sorts.map((s) => (
              <button key={s} type="button" onClick={() => aplicar({ sort: s })} aria-pressed={ordem === s}
                className={'fj-gb-btn' + (ordem === s ? ' active' : '')} data-testid={`trabalho-ordem-${s}`}
                title={s === 'rank' ? 'estado do trabalho, depois prioridade' : undefined}>
                {ORDEM_LABEL[s] ?? s}
              </button>
            ))}
            {isLista && (
              <button type="button" className="fj-gb-btn" onClick={() => setDenso((x) => !x)} data-testid="trabalho-densidade">
                {denso ? 'linhas: juntas' : 'linhas: normais'}
              </button>
            )}
            <button type="button" onClick={() => setFavOnly((f) => !f)} aria-pressed={favOnly}
              className={'fj-gb-btn fj-fav-toggle' + (favOnly ? ' active' : '')} title="Só favoritos" data-testid="trabalho-favoritos">
              <StarIcon className={'fj-fav-glyph' + (favOnly ? ' on' : '')} size={13} fill={favOnly ? 'currentColor' : 'none'} aria-hidden />
              favoritos
            </button>
            {/* "Papéis" — o botão que a lista de ausências acima citava. Abre painel
                de LEITURA, sem query e sem escrita: nada aqui muda de estado no
                servidor, então não há afordância falsa a criar. */}
            <button type="button" className="fj-gb-btn" onClick={() => setRunbookAberto(true)}
              aria-haspopup="dialog" aria-expanded={runbookAberto} data-testid="trabalho-papeis">
              Papéis
            </button>
            {isLista && recursos?.fila && (
              <button type="button" className={'fj-gb-btn' + (porResultado ? ' active' : '')} aria-pressed={porResultado} onClick={() => setPorResultado((v) => !v)} data-testid="trabalho-por-resultado">
                o que fazer primeiro
              </button>
            )}
            {isLista && naTela && recursos && <PlanilhaDaLista pode={recursos.pode.decidir} />}
            {saude && (
              <button type="button" className="fj-fchip" onClick={() => aplicar({ saude: null })} data-testid="trabalho-chip-saude">
                {SAUDE_LABEL[saude] ?? saude} ✕
              </button>
            )}
          </div>

          {/* Sem a DSL do protótipo (`is:p0 @CL ~FA-1 tipo:bug`): o backend busca
              por título, id, dono e módulo. Anunciar sintaxe que ele ignora seria
              afordância falsa — o placeholder diz o que a busca de fato faz. */}
          <form className="fj-search" onSubmit={submeterBusca}>
            <Search size={12} aria-hidden />
            <input value={busca} onChange={(e) => setBusca(e.target.value)}
              placeholder="Buscar por título, id, dono ou módulo…" data-testid="trabalho-busca" />
          </form>
        </div>

        <div className="fj-filterbar2" data-contract="forja.trabalho.filtros">
          <span className="fj-groupby-lbl">Papel</span>
          <button type="button" onClick={() => aplicar({ papel: null })} aria-pressed={!papelAtivo}
            className={'fj-gb-btn' + (!papelAtivo ? ' active' : '')} data-testid="trabalho-papel-todos">todos</button>
          {papeis.map((p) => (
            <button key={p} type="button" onClick={() => aplicar({ papel: papelAtivo === p ? null : p })}
              aria-pressed={papelAtivo === p} className={'fj-gb-btn' + (papelAtivo === p ? ' active' : '')}
              title={PAPEL_INFO[p] ? `${PAPEL_INFO[p].nome} — ${PAPEL_INFO[p].desc}` : undefined}
              data-testid={`trabalho-papel-${p}`}>[{p}]</button>
          ))}

          {recursos && recursos.equipes.length > 1 && (
            <>
              <span className="fj-fb-sep" />
              <span className="fj-groupby-lbl">Equipe</span>
              {[{ id: 0, nome: 'todas' }, ...recursos.equipes].map((e) => (
                <button key={e.id} type="button" onClick={() => aplicar({ equipe: e.id ? String(e.id) : null })} aria-pressed={Number(filtros.equipe ?? 0) === e.id}
                  className={'fj-gb-btn' + (Number(filtros.equipe ?? 0) === e.id ? ' active' : '')} data-testid={`trabalho-equipe-${e.id}`}>{e.nome}</button>
              ))}
            </>
          )}

          {isLista && (
            <>
              <span className="fj-fb-sep" />
              <span className="fj-groupby-lbl">Visões</span>
              {visoes.map((v, i) => (
                <button key={`${v.name}-${i}`} type="button" className="fj-view-chip" title="aplicar visão"
                  onClick={() => router.get(`/forja/trabalho?${v.qs}`)}>
                  {v.name}
                  <span className="fj-view-x" role="button" tabIndex={0} aria-label={`Remover ${v.name}`}
                    onClick={(e) => { e.stopPropagation(); setVisoes((s) => s.filter((_, j) => j !== i)); }}
                    onKeyDown={(e) => { if (e.key === 'Enter') { e.stopPropagation(); setVisoes((s) => s.filter((_, j) => j !== i)); } }}>✕</span>
                </button>
              ))}
              <button type="button" className="fj-view-save" onClick={salvarVisao} data-testid="trabalho-salvar-visao">+ salvar visão</button>
            </>
          )}
        </div>

        {kpis.mostradas < encontradas && (
          <p role="status" className="px-3 py-2 text-sm text-muted-foreground" data-testid="trabalho-corte">
            Mostrando as primeiras {kpis.mostradas.toLocaleString('pt-BR')} de {encontradas.toLocaleString('pt-BR')} tarefas. Busque para ver as outras.
          </p>
        )}

        {isLista && porResultado ? (
          <FilaPorResultado equipe={filtros.equipe ? String(filtros.equipe) : null} abrir={naTela ? setAberta : undefined} />
        ) : isLista ? (
          <TrabalhoLista
            abrir={naTela ? setAberta : undefined}
            marcadas={marcadas} onMarcar={naTela && recursos?.pode.fazer ? (id) => setMarcadas((c) => alternar(c, id)) : undefined}
            tarefas={ordenadas} grupos={gruposLista} denso={denso}
            colapsados={colapsados} onColapsar={(g) => setColapsados((c) => alternar(c, g))}
            favoritos={favoritos} onFavoritar={(id) => setFavoritos((c) => alternar(c, id))}
            fixados={fixados} onFixar={(id) => setFixados((c) => alternar(c, id))}
            agents={agents} nomes={recursos?.nomes} faseLabel={faseLabel}
          />
        ) : (
          <TrabalhoQuadro
            tasks={ordenadas} eixo={eixo} agents={agents} nomes={recursos?.nomes}
            favoritos={favoritos} onFavoritar={(id) => setFavoritos((c) => alternar(c, id))}
          />
        )}

        <div className="fj-totalbar" data-testid="trabalho-total">
          {/* A ÚNICA região viva da tela. Filtrar (KPI, papel, busca, ★) troca a
              lista inteira sem mover o foco — sem isto o leitor de tela não é
              avisado de nada, e a pessoa fica sem saber se o clique fez efeito.
              `role="status"` já implica `aria-live="polite"`; o atributo vai
              explícito porque a medição que motivou este PR contou `aria-live`.
              Fica NESTE span, não na barra: `role="status"` é atômico, e na
              barra inteira todo pin re-anunciaria os quatro números. Aqui só o
              que muda com o filtro é anunciado. */}
          <span role="status" aria-live="polite"><b>{totais.n}</b> tarefas</span>
          <span><b>{totais.p0}</b> urgentes</span>
          <span><b>{totais.bloqueados}</b> paradas</span>
          <span className="fj-total-rank" title="Ordem vem do backend (rank = estado do trabalho, depois prioridade). Fixado fura a fila.">
            ordem: {ORDEM_LABEL[ordem] ?? ordem}
            {fixados.size > 0 && <b> + {fixados.size} fixado{fixados.size > 1 ? 's' : ''}</b>}
          </span>
        </div>

        {runbookAberto && <ForjaRunbook onClose={() => setRunbookAberto(false)} />}
        {naTela && recursos && (
          <>
            {aberta && <GavetaDaTarefa key={aberta} id={aberta} recursos={recursos} fechar={() => setAberta(null)} abrir={setAberta} />}
            {criando && <NovaTarefa recursos={recursos} fechar={() => setCriando(false)} criada={setAberta} />}
            <MudarVarias ids={[...marcadas]} recursos={recursos} limpar={() => setMarcadas(new Set())} />
          </>
        )}
      </div>
    </AppShellV2>
  );
}
