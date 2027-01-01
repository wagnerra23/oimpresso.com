// @memcofre
//   tela: /fiscal
//   module: Fiscal (cockpit unificado)
//   status: em-implementacao (Wave Cowork "Notas Fiscais" visual)
//   stories: US-FISCAL-002 (Cockpit sub-página 1 do design KB-9.75)
//   rules: R-FIN-001 (multi-tenant), R-FISCAL-001 (HasBusinessScope ADR 0093)
//   adrs: 0093, 0094, 0101, 0104, 0114
//   tests: Modules/Fiscal/Tests/Feature/CockpitMultiTenantTest
//
// Origem: design Cowork fiscal-page.jsx §3 FiscalCockpit + KpiRibbon + NotasUnifiedTab.
// Substitui o visual 6-KPI grid + quick links pelo padrão "Notas Fiscais"
// (header chips + ribbon estreito + tabela unificada NF-e/NFC-e/NFS-e).

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import {
  Archive, RefreshCw, Scale,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';

import AlertasFiscais, { type AlertaFiscal } from './_components/AlertasFiscais';
import DensidadeToggle from './_components/DensidadeToggle';
import EventosDrawer, { type EventoFiscal } from './_components/EventosDrawer';
import FxShell from './_components/FxShell';
import LoteSaidaModal, { type TipoSaidaLote } from './_components/LoteSaidaModal';
import { enviarLote } from './_lib/lote-saida';
import NFSeDrawer, { type NFSeDrawerData, type RecusaDaNfse } from './_components/NFSeDrawer';
import { sefazLabel } from './_lib/sefaz-codes';
import NotaDrawerV2, { type NotaDrawerData } from './_components/NotaDrawerV2';
import RibbonSpark from './_components/RibbonSpark';
import SavedViewsChips from './_components/SavedViewsChips';
import { SeloProcedencia } from './_components/SeloProcedencia';
import SendToContabilDrawer from './_components/SendToContabilDrawer';
import { brl, juntarInfo, percentual, truncKey } from './_lib/fiscal-helpers';
import { useDensidadeFiscal } from './_lib/densidade-fiscal';
import { type MapaProcedencia } from './_lib/procedencia';
import { Inline } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import RecusaDoRetransmitir from './_components/RecusaDoRetransmitir';
import { recusaDaVisita, type Recusa } from './_lib/recusa-da-nota';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

import '../../../css/fiscal-cockpit.css';

interface Kpis {
  /** Mês contado, "2026-12". Ausente só em número guardado antes desta versão. */
  mes?: string;
  emitidas: number;
  autorizadas: number;
  autorizadasPct: number;
  rejeitadas: number;
  faturamentoFiscal: number;
  dfeAguardando: number;
  certificadoValidadeDias: number | null;
}

interface Sparklines {
  emitidas: number[];
  autorizadas: number[];
  rejeitadas: number[];
  faturamento: number[];
}

type Tipo = 'NF-e' | 'NFC-e' | 'NFS-e';
type StatusKind = 'sefaz' | 'nfse';

interface NotaRow {
  id: string;
  tipo: Tipo;
  kind: 'nfe' | 'nfse';
  num: string;
  serie: string | null;
  when: string;
  emittedAtIso?: string | null;
  prazoMinutos?: number | null;
  cliente: string;
  doc: string;
  uf: string;
  venda: string | null;
  ref: string | null;
  keyOrCode: string;
  iss?: number;
  status: number | string;
  statusKind: StatusKind;
  rejMsg: string | null;
  /** Só na NFS-e recusada: o texto e os botões que resolvem. */
  recusa?: RecusaDaNfse | null;
  /** Só na NFS-e: recusada e ainda sem outra no lugar. É o que "Pra resolver hoje" conta. */
  emAberto?: boolean;
  modelo: number | null;
  /** Só NF-e e NFC-e: a situação gravada e a venda da nota. */
  situacao?: string | null;
  transactionId?: number | null;
  value: number;
  prazoCancel: { label: string; urgency: 'ok' | 'warn' | 'crit' } | null;
  prazoCce: { label: string; urgency: 'ok' | 'warn' | 'crit' } | null;
  // UC-FCKP-26 · ações da linha (NotasUnifiedService). null = a ação não existe para esta nota.
  acoes?: {
    xmlLoteId?: number | null;
    xmlUrl?: string | null;
    pdfUrl: string | null;
    retransmitirUrl: string | null;
  };
  // Detalhes opcionais (carregados sob demanda no PR seguinte; hoje vêm
  // do mockNotasUnificadas do CockpitController quando presentes)
  itens?: Array<{ nome: string; codigo: string; qtd: number; vl: number }>;
  boleto?: { id: string; venc: string; valor: number; status: 'pago' | 'pendente' | 'vencido' } | null;
  arquivos?: Array<{ tipo: string; nome: string; tamanho: string; status: string }>;
  emails?: Array<{ tipo: string; para: string; quando: string; status: string }>;
  auditoria?: Array<{ quando: string; autor: string; acao: string }>;
  eventos?: Array<{
    id: string | number;
    tipo: string;
    sequencia?: number;
    descricao: string;
    emit: string;
    autor: string;
    sefaz: number;
  }>;
  // NFS-e específicos
  codServ?: string;
  competencia?: string;
  cnpj?: string | null;
  cpf?: string | null;
}

interface SavedViewCounts {
  todas: number;
  resolver: number;
  janela24: number;
  processando: number;
  nfse: number;
  nfce: number;
}

interface SefazStatus {
  uf: string;
  operacional: boolean;
  tom?: 'ok' | 'warn' | 'bad';
  label: string;
}

interface CockpitProps {
  kpis: Kpis;
  /** Notas de serviço recusadas que ainda pedem alguém; os `kpis` só contam NF-e e NFC-e. */
  nfseEmAberto?: number;
  /** NF-e e NFC-e que pedem ação, de qualquer data: o mesmo conjunto de "Pra resolver hoje" em /fiscal/nfe. */
  nfeEmAberto?: number;
  sparklines: Sparklines;
  alerts: AlertaFiscal[];
  notas: NotaRow[];
  savedViewCounts: SavedViewCounts;
  sefazStatus: SefazStatus;
  // Onda 2 — drawers do header (Eventos + Enviar p/ contabilidade)
  eventosSemana?: EventoFiscal[];
  // CU-FISC-16 — procedência por superfície, declarada em CockpitController::procedencia().
  procedencia?: MapaProcedencia;
  // Atalho para a seção Naturezas de operação da Tributação; null = sem flag ou sem permissão.
  naturezasUrl?: string | null;
}

type ViewId = 'todas' | 'resolver' | 'janela24' | 'processando' | 'nfse' | 'nfce' | 'custom';
type TipoFilter = 'todos' | Tipo;
type StatusFilter = 'todos' | 'autorizadas' | 'rejeitadas' | 'processando' | 'cancelaveis';


function isRejected(n: NotaRow): boolean {
  if (n.statusKind === 'sefaz') return ['rejeitada', 'denegada', 'erro_envio'].includes(n.situacao ?? '');
  return n.emAberto ?? n.status === 'rejeitada';
}
function isProcessing(n: NotaRow): boolean {
  return n.statusKind === 'sefaz' ? ['pendente', 'enviando', 'contingencia'].includes(n.situacao ?? '') : n.status === 'processando';
}
function isAuthorized(n: NotaRow): boolean {
  if (n.statusKind === 'sefaz') return n.status === 100;
  return n.status === 'autorizada' || n.status === 'emitida';
}

const SAVED_VIEWS: Array<{ id: Exclude<ViewId, 'custom'>; label: string; tipo: TipoFilter; status: StatusFilter; tone?: 'ok' | 'warn' | 'bad' }> = [
  { id: 'todas',       label: 'Todas',                tipo: 'todos', status: 'todos' },
  { id: 'resolver',    label: 'Pra resolver hoje',    tipo: 'todos', status: 'rejeitadas',  tone: 'bad' },
  { id: 'janela24',    label: 'Dá para cancelar',    tipo: 'todos', status: 'cancelaveis', tone: 'warn' },
  { id: 'processando', label: 'Aguardando SEFAZ',     tipo: 'todos', status: 'processando' },
  { id: 'nfse',        label: 'Só serviço (NFS-e)',   tipo: 'NFS-e', status: 'todos' },
  { id: 'nfce',        label: 'Só balcão (NFC-e)',    tipo: 'NFC-e', status: 'todos' },
];

// Adaptadores NotaRow → drawer data (extraem campos do tipo unificado).
function mapToNotaDrawerData(n: NotaRow): NotaDrawerData {
  return {
    id: n.id,
    num: n.num,
    serie: n.serie ?? '1',
    modelo: (n.modelo ?? 55) as 55 | 65,
    key: n.keyOrCode,
    status: typeof n.status === 'number' ? n.status : 0,
    rejMsg: n.rejMsg,
    dest: n.cliente,
    cnpj: n.cnpj ?? null,
    cpf: n.cpf ?? null,
    uf: n.uf,
    venda: n.venda,
    when: n.when,
    emittedAtIso: n.emittedAtIso ?? null,
    prazoMinutos: n.prazoMinutos ?? null,
    value: n.value,
    situacao: n.situacao ?? null,
    transactionId: n.transactionId ?? null,
    itens: n.itens,
    boleto: n.boleto,
    arquivos: n.arquivos,
    emails: n.emails,
    auditoria: n.auditoria,
    eventos: n.eventos,
  };
}

function mapToNFSeDrawerData(n: NotaRow): NFSeDrawerData {
  // `nfse_emissoes.status`: a recusada é `erro`. Até 31/12/2026 ela caía no padrão e a gaveta dizia "Autorizada".
  const DO_BANCO: Record<string, NFSeDrawerData['status']> = {
    autorizada: 'autorizada', emitida: 'autorizada', rejeitada: 'rejeitada', erro: 'rejeitada', cancelada: 'cancelada',
  };
  const status = DO_BANCO[String(n.status)] ?? 'processando';
  return {
    id: n.id,
    num: n.num,
    competencia: n.competencia ?? n.when,
    tomador: n.cliente,
    cnpj: n.cnpj ?? null,
    cpf: n.cpf ?? null,
    municipio: n.uf ? String(n.uf) : '',
    iss: n.iss ?? 0,
    codServ: n.codServ ?? n.keyOrCode,
    ref: n.ref,
    when: n.when,
    status,
    rejMsg: n.rejMsg,
    recusa: n.recusa,
    value: n.value,
    xmlUrl: n.acoes?.xmlUrl ?? null,
    pdfUrl: n.acoes?.pdfUrl ?? null,
  };
}

export default function Cockpit({
  kpis, nfseEmAberto = 0, nfeEmAberto = 0, sparklines, alerts, notas, savedViewCounts, sefazStatus,
  eventosSemana = [],
  procedencia,
  naturezasUrl = null,
}: CockpitProps) {
  const goto = (path: string) => router.visit(path);
  const { pedir, dialogo } = useConfirmarAcao();
  const [recusada, setRecusada] = useState<{ titulo: string; recusa: Recusa } | null>(null);
  const fecharRecusada = useCallback(() => setRecusada(null), []);

  // Filtros locais (PR seguinte: sync via URL + server-side filter).
  const [search, setSearch] = useState('');
  const [tipo, setTipo] = useState<TipoFilter>('todos');
  const [status, setStatus] = useState<StatusFilter>('todos');
  const [view, setView] = useState<ViewId>('todas');
  const [density, setDensity] = useDensidadeFiscal();
  // Onda 3 · o default 8 e as opções 8/25/50 vêm do protótipo (fiscal-page.jsx), não de palpite.
  const [pagina, setPagina] = useState(1);
  const [porPagina, setPorPagina] = useState(8);
  const [selected, setSelected] = useState<Set<string>>(new Set());
  // Barra de lote (UC-FCKP-21..23): a ação só vale para NF-e/NFC-e — o id da linha é `nfe-<id da emissão>`.
  const [saida, setSaida] = useState<TipoSaidaLote | null>(null);
  const [loteBusy, setLoteBusy] = useState(false);
  const [loteMsg, setLoteMsg] = useState<string | null>(null);
  const idsLote = useMemo(
    () => [...selected].filter((id) => id.startsWith('nfe-')).map((id) => Number(id.slice(4))).filter((n) => n > 0),
    [selected],
  );
  const abrirSaida = (tipo: TipoSaidaLote) => { setLoteMsg(null); setSaida(tipo); };
  const confirmarSaida = async () => {
    if (!saida || idsLote.length === 0) return;
    setLoteBusy(true);
    try {
      setLoteMsg(await enviarLote(saida, idsLote));
    } finally {
      setLoteBusy(false);
      setSaida(null);
    }
  };
  const [clienteFilter, setClienteFilter] = useState<string | null>(null);

  // Drawer focus (id da nota aberta). Resolve qual drawer abrir pelo tipo.
  const [openedId, setOpenedId] = useState<string | null>(null);
  const openedNota = useMemo(() => notas.find((n) => n.id === openedId) ?? null, [notas, openedId]);
  const openedNfe = openedNota && openedNota.kind === 'nfe'
    ? mapToNotaDrawerData(openedNota)
    : null;
  const openedNfse = openedNota && openedNota.kind === 'nfse'
    ? mapToNFSeDrawerData(openedNota)
    : null;

  // Onda 2 — drawers do header chip (Eventos + Enviar p/ contabilidade)
  const [eventosOpen, setEventosOpen] = useState(false);
  const [contabilOpen, setContabilOpen] = useState(false);

  const applyView = (vid: Exclude<ViewId, 'custom'>) => {
    const v = SAVED_VIEWS.find((x) => x.id === vid);
    if (!v) return;
    setView(v.id);
    setTipo(v.tipo);
    setStatus(v.status);
    setClienteFilter(null);
    setSearch('');
  };

  const handleManualFilter = (kind: 'tipo' | 'status', val: string) => {
    if (kind === 'tipo') setTipo(val as TipoFilter);
    if (kind === 'status') setStatus(val as StatusFilter);
    if (view !== 'custom') setView('custom');
  };

  const filtrados = useMemo<NotaRow[]>(() => {
    let r = notas;
    if (tipo !== 'todos') r = r.filter((n) => n.tipo === tipo);
    if (status === 'autorizadas') r = r.filter(isAuthorized);
    if (status === 'rejeitadas')  r = r.filter(isRejected);
    if (status === 'processando') r = r.filter(isProcessing);
    if (status === 'cancelaveis') r = r.filter((n) => n.kind === 'nfe' && n.prazoCancel != null);
    if (clienteFilter) r = r.filter((n) => n.cliente === clienteFilter);
    if (search) {
      const s = search.toLowerCase();
      const sNum = s.replace(/\D/g, '');
      r = r.filter((n) =>
        n.num.includes(s) ||
        n.cliente.toLowerCase().includes(s) ||
        (sNum.length >= 3 && ((n.keyOrCode ?? '').includes(sNum) || (n.doc ?? '').replace(/\D/g, '').includes(sNum)))
      );
    }
    return r;
  }, [notas, tipo, status, clienteFilter, search]);

  // Onda 3 · paginação CLIENT-SIDE, espelhando `FxNotasPage` de fiscal-page.jsx.
  //
  // O universo paginado é `filtrados` — a lista JÁ carregada e filtrada —, NUNCA um total
  // de banco. `NotasUnifiedService::LIMITE` corta a fonte em 50 antes de ela chegar aqui
  // (o docblock de lá declara: "é resumo; a lista completa vive em /fiscal/nfe"), e não
  // existe contagem total escopada por business para servir de denominador honesto:
  // `contadores()['todas']` conta a MESMA lista truncada. Por isso o rodapé fala de
  // "resultados carregados" e não promete um total do negócio — ver UC-FCKP-09.
  const paginas = Math.max(1, Math.ceil(filtrados.length / porPagina));
  const rows = useMemo<NotaRow[]>(
    () => filtrados.slice((pagina - 1) * porPagina, pagina * porPagina),
    [filtrados, pagina, porPagina],
  );

  // Limpa seleção e volta pra página 1 quando filtra ou troca o tamanho da página: sem
  // isso o operador fica numa página que não existe mais, com seleção de linhas que ele
  // não vê. `porPagina` entra nas deps de propósito (vem do protótipo).
  useEffect(() => {
    setSelected(new Set());
    setPagina(1);
  }, [tipo, status, search, clienteFilter, porPagina]);

  const toggleSel = (id: string) => {
    const next = new Set(selected);
    if (next.has(id)) next.delete(id); else next.add(id);
    setSelected(next);
  };
  const selectAll = () => {
    if (selected.size === rows.length) setSelected(new Set());
    else setSelected(new Set(rows.map((r) => r.id)));
  };

  // O popmenu "+ Emitir" saiu em 2026-12-03: a emissão de NF-e, NFC-e e NFS-e é feita só pelas
  // vendas (decisão do dono). Os três itens levavam às listas, não a uma emissão.

  // Cada nota uma vez, de qualquer data, como o chip "Pra resolver hoje" (UC-FCKP-33 e 35): o alerta da
  // NF-e recusada não soma, e `kpis.rejeitadas` é só o número do mês na faixa.
  const totalRej = nfeEmAberto + nfseEmAberto + alerts.filter((a) => a.level === 'crit' && !a.contada).length;
  // O mês que o servidor contou (CockpitController). Uma constante só, para o título e o rodapé
  // dos números não discordarem entre si.
  const [anoDoMes, mesDoAno] = (kpis.mes ?? '').split('-').map(Number);
  const nomeDoMes = anoDoMes && mesDoAno
    ? new Date(anoDoMes, mesDoAno - 1, 1).toLocaleDateString('pt-BR', { month: 'long' }) : 'mês atual';
  const periodo = {
    titulo: `${nomeDoMes.charAt(0).toUpperCase()}${nomeDoMes.slice(1)}${anoDoMes ? ` ${anoDoMes}` : ''}`,
    curto: anoDoMes ? `${nomeDoMes}/${anoDoMes}` : nomeDoMes,
  };
  const crumb = `${periodo.titulo} · ${kpis.emitidas} notas · ${totalRej} requerem ação`;

  // KPI "Certif. A1" — `certificadoValidadeDias` é NEGATIVO quando o cert já venceu.
  // Até 2026-09-04 o valor era interpolado cru (`${dias}d`), e um cert vencido há 28
  // dias renderizava o literal "-28d" com o rótulo "renovar". Mesma origem do vão
  // que existia em CockpitController::computeAlerts() — ver UC-FCKP-10.
  const certDias = kpis.certificadoValidadeDias;
  const certVencido = certDias != null && certDias < 0;
  const certValor = certDias == null ? '—' : certVencido ? 'vencido' : `${certDias}d`;
  const certNota = certDias == null
    ? 'sem certificado'
    : certVencido
      ? `há ${Math.abs(certDias)}d`
      : certDias <= 30
        ? 'renovar'
        : 'vigente';

  return (
    <>
      <Head title="Fiscal · Notas Fiscais" />

      <FxShell
        route="fiscal"
        title="Notas Fiscais"
        crumb={crumb}
        env={sefazStatus.label}
        envTone={sefazStatus.tom ?? (sefazStatus.operacional ? 'ok' : 'bad')}
        envSelo={<SeloProcedencia mapa={procedencia} chave="sefaz" />}
        procedencia={procedencia}
        // Contagens nas abas, como o `FxSubnav` do protótipo: notas por modelo, eventos e
        // DF-e a manifestar — os mesmos números que esta tela já mostra no ribbon e no topo.
        counts={{
          nfe: notas.filter((n) => n.kind === 'nfe').length,
          nfse: notas.filter((n) => n.kind === 'nfse').length,
          fiscal_eventos: eventosSemana.length,
          dfe: kpis.dfeAguardando,
        }}
        cheats={[
          { keys: ['⌘', 'K'], label: 'buscar' },
          { keys: ['J', 'K'], label: 'navegar' },
          { keys: ['?'], label: 'mais atalhos' },
        ]}
        actions={
          <>
            <Button type="button" variant="cowork-ghost" onClick={() => setEventosOpen(true)}>
              <RefreshCw size={12} /> Eventos
              <SeloProcedencia mapa={procedencia} chave="eventos" />
              {eventosSemana.length > 0 && (
                <span className="ml-1 text-[10px] font-bold text-muted-foreground">{eventosSemana.length}</span>
              )}
            </Button>
            {naturezasUrl && (
              <Button
                type="button"
                variant="cowork-ghost"
                onClick={() => goto(naturezasUrl)}
                data-acao="naturezas-operacao"
              >
                <Scale size={12} /> Naturezas de operação
              </Button>
            )}
            <Button
              type="button"
              variant="cowork-ghost"
              onClick={() => setContabilOpen(true)}
              title="Pacote mensal de XML para o contador"
            >
              <Archive size={12} /> Enviar p/ contabilidade
              <SeloProcedencia mapa={procedencia} chave="contabil" />
            </Button>
          </>
        }
      >
        {/* KPI ribbon estreito (substitui fx-kpis-cockpit 6-card grid) */}
        <div className="fx-ribbon" data-contract="fiscal-cockpit-kpis" role="region" aria-label="KPIs fiscais">
          <span className="fx-ribbon-item">
            <small>Emitidas<SeloProcedencia mapa={procedencia} chave="kpis" /><SeloProcedencia mapa={procedencia} chave="spark" /></small>
            <b>{kpis.emitidas}</b>
            <em>{periodo.curto}</em>
            <RibbonSpark data={sparklines.emitidas} />
          </span>
          <span className="fx-ribbon-item">
            <small>Autorizadas</small>
            <b className="ok-text">{kpis.autorizadas}</b>
            <em>{kpis.autorizadasPct}%</em>
            <RibbonSpark data={sparklines.autorizadas} />
          </span>
          <span className="fx-ribbon-item">
            <small>Rejeitadas</small>
            <b className={kpis.rejeitadas > 0 ? 'emph' : ''}>{kpis.rejeitadas}</b>
            {kpis.rejeitadas > 0 && <em className="down">requer ação</em>}
            <RibbonSpark data={sparklines.rejeitadas} />
          </span>
          <span className="fx-ribbon-item">
            <small>DF-e p/ manifestar</small>
            <b>{kpis.dfeAguardando}</b>
            <em>prazo 90d</em>
          </span>
          <span className="fx-ribbon-item">
            <small>Certif. A1</small>
            <b className={certVencido ? 'emph' : ''}>{certValor}</b>
            <em className={certVencido ? 'down' : ''}>{certNota}</em>
          </span>
          <span className="fx-ribbon-item">
            <small>Faturado fiscal</small>
            <b>{brl(kpis.faturamentoFiscal).replace('R$ ', 'R$ ')}</b>
            <em>{periodo.curto}</em>
          </span>
          {/* CTA como painel de altura cheia, encostado à direita (`.fx-ribbon-cta` do protótipo). */}
          <button type="button" className="fx-ribbon-cta" onClick={() => goto('/fiscal/sped')}>
            Fechar mês →
          </button>
        </div>

        {/* Fila de alertas — o que o ribbon conta em "requerem ação", item a item.
            Só renderiza quando há alerta; zero alertas = nó ausente. */}
        {alerts.length > 0 && (
          <Inline justify="end">
            <SeloProcedencia mapa={procedencia} chave="alerts" />
          </Inline>
        )}
        <AlertasFiscais alerts={alerts} />

        {/* Toolbar minimalista — search + 3 selects + density */}
        <div className="fx-notas-toolbar">
          <div className="fx-search">
            <svg
              width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"
              aria-hidden="true"
            >
              <circle cx="11" cy="11" r="8" /><path d="m21 21-4.3-4.3" />
            </svg>
            <Input
              type="search"
              placeholder="Buscar nº, cliente, CNPJ, chave…"
              aria-label="Buscar notas por número, cliente, CNPJ ou chave"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>

          <SeloProcedencia mapa={procedencia} chave="notas" />
          <SeloProcedencia mapa={procedencia} chave="viewCounts" />

          <Select value={tipo} onValueChange={(v) => handleManualFilter('tipo', v)}>
            <SelectTrigger size="sm" className="fx-select w-auto" aria-label="Filtrar por tipo">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos os tipos · {notas.length}</SelectItem>
              <SelectItem value="NF-e">NF-e · {notas.filter((n) => n.tipo === 'NF-e').length}</SelectItem>
              <SelectItem value="NFC-e">NFC-e · {notas.filter((n) => n.tipo === 'NFC-e').length}</SelectItem>
              <SelectItem value="NFS-e">NFS-e · {notas.filter((n) => n.tipo === 'NFS-e').length}</SelectItem>
            </SelectContent>
          </Select>

          <Select value={status} onValueChange={(v) => handleManualFilter('status', v)}>
            <SelectTrigger size="sm" className="fx-select w-auto" aria-label="Filtrar por status">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos status · {notas.length}</SelectItem>
              <SelectItem value="autorizadas">Autorizadas · {notas.filter(isAuthorized).length}</SelectItem>
              <SelectItem value="rejeitadas">Rejeitadas · {notas.filter(isRejected).length}</SelectItem>
              <SelectItem value="cancelaveis">Dá para cancelar · {notas.filter((n) => n.kind === 'nfe' && n.prazoCancel != null).length}</SelectItem>
              <SelectItem value="processando">Processando · {notas.filter(isProcessing).length}</SelectItem>
            </SelectContent>
          </Select>

          <DensidadeToggle value={density} onChange={setDensity} />
        </div>

        {/* Visões salvas numa fileira própria, abaixo da busca — no protótipo elas não
            dividem linha com os filtros (`.fx-toolbar` + `.fx-chips`). */}
        {/* Onda 3 C — SavedViewsChips (substitui o <select> por chips horizontais Linear-style) */}
        <SavedViewsChips
          views={SAVED_VIEWS.map((v) => ({
            id: v.id,
            label: v.label,
            count: savedViewCounts[v.id] ?? 0,
            tone: v.tone ?? null,
          }))}
          value={view}
          onChange={(id) => applyView(id as Exclude<ViewId, 'custom'>)}
          customCount={rows.length}
          isCustom={view === 'custom'}
        />

        {/* Chip de cliente filtrado */}
        {clienteFilter && (
          <div className="fx-active-filter">
            <span>Filtrando por cliente:</span>
            <b>{clienteFilter}</b>
            <button onClick={() => setClienteFilter(null)} title="Limpar filtro" aria-label="Limpar filtro">×</button>
          </div>
        )}

        {/* Bulk action bar */}
        {selected.size > 0 && (
          <div className="fx-bulk-bar" role="region" aria-label="Ações em lote">
            <span><b>{selected.size}</b> nota{selected.size > 1 ? 's' : ''} selecionada{selected.size > 1 ? 's' : ''}</span>
            <Button type="button" variant="cowork-ghost" onClick={() => abrirSaida('zip')}>Baixar XMLs (ZIP)</Button>
            <Button type="button" variant="cowork-ghost" onClick={() => abrirSaida('pdf')}>Baixar DANFEs (PDF)</Button>
            <Button type="button" variant="cowork-ghost" onClick={() => abrirSaida('email')}>Reenviar por e-mail</Button>
            <Button type="button" variant="cowork-ghost" onClick={() => setSelected(new Set())}>Limpar seleção</Button>
            {loteMsg && <span role="status" data-contract="lote-resultado">{loteMsg}</span>}
          </div>
        )}
        {/* XML baixado da linha (UC-FCKP-26) sem nota marcada: a barra não aparece, a frase sim. */}
        {selected.size === 0 && loteMsg && (
          <div role="status" data-contract="lote-resultado" style={{ fontSize: 12.5, color: 'var(--fx-text-mute)', margin: '6px 0' }}>{loteMsg}</div>
        )}
        <LoteSaidaModal
          tipo={saida}
          qtd={idsLote.length}
          foraNfse={selected.size - idsLote.length}
          busy={loteBusy}
          onConfirm={confirmarSaida}
          onClose={() => setSaida(null)}
        />

        {/* Tabela unificada */}
        {rows.length === 0 ? (
          <div className="fx-empty">
            <b>Nenhuma nota pra esses filtros</b>
            <small>Tente outro preset ou limpe a busca.</small>
          </div>
        ) : (
          <div className={`fx-density-${density}`}>
            <div className="fx-table fx-cockpit-notas">
              <table>
                <thead>
                  <tr>
                    <th style={{ width: 36 }}>
                      <Checkbox
                        checked={selected.size === rows.length && rows.length > 0}
                        onCheckedChange={selectAll}
                        aria-label="Selecionar todas"
                      />
                    </th>
                    <th style={{ width: 90 }}>Tipo</th>
                    <th style={{ width: 80 }}>Número</th>
                    <th>Cliente / chave</th>
                    <th style={{ width: 160 }}>Status</th>
                    <th style={{ width: 130 }}>Prazo</th>
                    <th style={{ width: 130, textAlign: 'right' }}>Valor</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((n) => {
                    const tipoCls = n.tipo === 'NF-e' ? 't-nfe' : n.tipo === 'NFC-e' ? 't-nfce' : 't-nfse';
                    const rejected = isRejected(n);
                    return (
                      <tr
                        key={n.id}
                        onClick={() => setOpenedId(n.id)}
                        className={openedId === n.id ? 'fx-row-focus sel' : ''}
                        style={{ cursor: 'pointer' }}
                        title="Click pra abrir detalhes (drawer)"
                        tabIndex={0}
                        aria-label={`Abrir ${n.tipo} ${n.num} · ${n.cliente || '—'}`}
                        onKeyDown={(e) => {
                          if (e.key !== 'Enter' && e.key !== ' ') return;
                          // preventDefault: sem ele o Space ROLA a página (default do browser em
                          // elemento focável) e o operador perde de vista a linha que abriu.
                          // stopPropagation: MEDIDO em 2026-09-04 — hoje nenhum listener de
                          // `window` desta tela vê Enter/Space (o do `FxShell` só reage aos
                          // dígitos 1-7 de `FX_PAGES.short`; o do `CmdKPalette`, a ⌘K e Escape),
                          // então ele não é o que faz o caso passar. Fica porque o charter prevê
                          // J/K nesta tela numa onda seguinte, e é ele que evita a abertura dupla
                          // quando os dois caminhos virem a mesma tecla — como já acontece no
                          // `Nfe.tsx`, onde o handler global existe.
                          e.preventDefault();
                          e.stopPropagation();
                          setOpenedId(n.id);
                        }}
                      >
                        <td onClick={(e) => e.stopPropagation()}>
                          <Checkbox
                            checked={selected.has(n.id)}
                            onCheckedChange={() => toggleSel(n.id)}
                            aria-label={`Selecionar nota ${n.num}`}
                          />
                        </td>
                        <td><span className={`fx-tipo ${tipoCls}`}>{n.tipo}</span></td>
                        <td className="fx-mono num">
                          <b>{n.num}</b>
                          {n.serie && <small>série {n.serie}</small>}
                          {!n.serie && <small>{n.when.split(' ')[0]}</small>}
                        </td>
                        <td className="cli">
                          <button
                            type="button"
                            className="fx-link"
                            onClick={(e) => {
                              e.stopPropagation();
                              setClienteFilter(n.cliente);
                            }}
                            onKeyDown={(e) => e.stopPropagation()}
                            aria-label={`Filtrar por ${n.cliente}`}
                          >
                            <b>{n.cliente}</b>
                          </button>
                          <div>
                            {juntarInfo(n.doc, n.uf)}
                            {n.venda && <> · <span className="fx-link">{n.venda}</span></>}
                            {n.ref && !n.venda && <> · <span className="fx-link">{n.ref}</span></>}
                          </div>
                          {n.keyOrCode && (
                            <code className="fx-key" title={n.keyOrCode}>
                              {n.kind === 'nfe' ? truncKey(n.keyOrCode) : `cód. ${n.keyOrCode}`}
                              {n.kind === 'nfse' && n.iss && ` · ${percentual(n.iss)} ISS`}
                            </code>
                          )}
                        </td>
                        <td>
                          {n.statusKind === 'sefaz' ? (
                            <>
                              <span className={`fx-sefaz ${isAuthorized(n) ? 'ok' : rejected ? 'bad' : 'warn'}`}>
                                <span className="lbl">
                                  {n.status ? sefazLabel(n.status) : 'Aguardando a SEFAZ'}
                                </span>
                              </span>
                              {n.rejMsg && <div className="fx-rej">↳ {n.rejMsg}</div>}
                            </>
                          ) : (
                            <>
                              <span className={`fx-sefaz ${isAuthorized(n) ? 'ok' : rejected || n.status === 'erro' ? 'bad' : 'warn'}`}>
                                <span className="lbl">
                                  {n.status === 'erro' ? 'Recusada' : String(n.status).charAt(0).toUpperCase() + String(n.status).slice(1)}
                                </span>
                              </span>
                              {n.rejMsg && <div className="fx-rej">↳ {n.rejMsg}</div>}
                            </>
                          )}
                        </td>
                        <td>
                          {n.prazoCancel ? (
                            <span className={`fx-timepill u-${n.prazoCancel.urgency}`}>
                              <RefreshCw size={9} /> cancelar em <b>{n.prazoCancel.label}</b>
                            </span>
                          ) : n.prazoCce ? (
                            <span className={`fx-timepill u-${n.prazoCce.urgency}`}>
                              CC-e <b>{n.prazoCce.label}</b>
                            </span>
                          ) : rejected ? (
                            <span className="fx-timepill u-crit"><b>ação</b></span>
                          ) : (
                            <span style={{ color: 'var(--fx-text-mute)' }}>—</span>
                          )}
                        </td>
                        <td className="val">
                          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, justifyContent: 'flex-end' }}>
                            {/* UC-FCKP-26 · cada ação só aparece quando o servidor diz que o arquivo existe
                                e a pessoa passa no gate da rota (NotasUnifiedService::acoesNfe / nfse). */}
                            {(n.acoes?.xmlLoteId || n.acoes?.xmlUrl || n.acoes?.pdfUrl || n.acoes?.retransmitirUrl) && (
                              <span className="fx-row-actions" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
                                {n.acoes?.xmlLoteId ? (
                                  <button
                                    type="button"
                                    className="fx-row-act"
                                    aria-label={`Baixar XML da ${n.tipo} ${n.num}`}
                                    onClick={() => { const id = n.acoes?.xmlLoteId; if (id) void enviarLote('zip', [id]).then(setLoteMsg); }}
                                  >XML</button>
                                ) : n.acoes?.xmlUrl ? (
                                  <a className="fx-row-act" href={n.acoes.xmlUrl} aria-label={`Baixar XML da ${n.tipo} ${n.num}`}>XML</a>
                                ) : null}
                                {n.acoes?.pdfUrl && (
                                  <a
                                    className="fx-row-act"
                                    href={n.acoes.pdfUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={`${n.kind === 'nfe' ? 'Abrir DANFE' : 'Abrir PDF'} da ${n.tipo} ${n.num}`}
                                  >PDF</a>
                                )}
                                {n.acoes?.retransmitirUrl && (
                                  <button
                                    type="button"
                                    className="fx-row-act danger"
                                    aria-label={`Retransmitir ${n.tipo} ${n.num}`}
                                    title="Retransmitir à SEFAZ"
                                    onClick={() => {
                                      const url = n.acoes?.retransmitirUrl;
                                      if (!url) return;
                                      pedir({
                                        titulo: `Retransmitir a ${n.tipo} ${n.num} à SEFAZ?`,
                                        descricao: 'A nota é enviada de novo. Se a rejeição foi por cadastro (cliente, produto ou tributação), corrija antes — senão ela volta rejeitada.',
                                        rotuloConfirmar: 'Retransmitir',
                                        onConfirmar: () => router.post(url, {}, {
                                          preserveScroll: true,
                                          preserveState: true,
                                          onSuccess: (pagina) => {
                                            const recusa = recusaDaVisita(pagina);
                                            if (recusa) setRecusada({ titulo: `Retransmitir ${n.tipo} ${n.num}`, recusa });
                                          },
                                        }),
                                      });
                                    }}
                                  >↻</button>
                                )}
                              </span>
                            )}
                            <span>{brl(n.value)}</span>
                          </span>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* Onda 3 · rodapé de paginação. Ordem e copy vêm de fiscal-page.jsx §FxNotasPage.
            O hint "J/K navega · ↵ abre · N emite" do protótipo NÃO entra: no protótipo o
            cockpit e a lista de NF-e são o MESMO componente, então o atalho valia para os
            dois; em produção são telas separadas e a Onda 2 (PR 6707) entregou o teclado só
            (o número vai sem cerquilha de propósito: seus dígitos são todos hex válidos e
            esta linha é CONTINUAÇÃO de comentário JSX, que o skip do `ui:lint` declaradamente
            não cobre — o falso-positivo R1 catalogado no docblock de `UiLintCommand`)
            no Nfe.tsx. Anunciar aqui um atalho que esta tela não tem seria copy mentindo. */}
        {filtrados.length > 0 && (
          <div className="fx-pager" data-contract="paginacao-notas">
            <span>
              {(pagina - 1) * porPagina + 1}–{Math.min(pagina * porPagina, filtrados.length)}
              {' de '}{filtrados.length} carregadas
            </span>

            <Select value={String(porPagina)} onValueChange={(v) => setPorPagina(Number(v))}>
              <SelectTrigger size="sm" className="fx-select w-auto" aria-label="Notas por página">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="8">8 por página</SelectItem>
                <SelectItem value="25">25 por página</SelectItem>
                <SelectItem value="50">50 por página</SelectItem>
              </SelectContent>
            </Select>

            <Button
              type="button"
              variant="cowork-ghost"
              disabled={pagina <= 1}
              onClick={() => setPagina((p) => Math.max(1, p - 1))}
            >
              Anterior
            </Button>
            <span className="fx-pager-n">{pagina} / {paginas}</span>
            <Button
              type="button"
              variant="cowork-ghost"
              disabled={pagina >= paginas}
              onClick={() => setPagina((p) => Math.min(paginas, p + 1))}
            >
              Próxima
            </Button>
          </div>
        )}
      </FxShell>

      {/* Drawer NFe/NFCe (slide-in 480px com 7 seções + receita SEFAZ) */}
      <NotaDrawerV2
        nota={openedNfe}
        onClose={() => setOpenedId(null)}
        onQuickFilterCliente={setClienteFilter}
        downloads={openedNota?.kind === 'nfe' ? {
          baixarXml: openedNota.acoes?.xmlLoteId
            ? () => { const id = openedNota.acoes?.xmlLoteId; if (id) void enviarLote('zip', [id]).then(setLoteMsg); }
            : undefined,
          danfeUrl: openedNota.acoes?.pdfUrl ?? null,
        } : undefined}
      />

      {/* Drawer NFSe (versão leve — sem chave 44d, com cód serviço/ISS) */}
      <NFSeDrawer
        nota={openedNfse}
        onClose={() => setOpenedId(null)}
      />

      {/* Drawer Eventos (chip 'Eventos' do header — Onda 2 D) */}
      <EventosDrawer
        open={eventosOpen}
        eventos={eventosSemana}
        onClose={() => setEventosOpen(false)}
      />

      {/* Drawer Enviar p/ contabilidade (chip do header — Onda 2 D) */}
      <SendToContabilDrawer
        open={contabilOpen}
        onClose={() => setContabilOpen(false)}
      />
      {dialogo}
      {recusada && <RecusaDoRetransmitir {...recusada} onFechar={fecharRecusada} />}
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Cockpit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
