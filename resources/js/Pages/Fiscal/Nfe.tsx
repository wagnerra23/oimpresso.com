// @memcofre
//   tela: /fiscal/nfe
//   module: Fiscal (cockpit unificado)
//   status: em-implementacao
//   stories: US-FISCAL-001 (cockpit NF-e · NFC-e — sub-página 2 do design KB-9.75)
//   rules: R-FIN-001 (multi-tenant), R-SEFAZ-001 (prazo de cancelar do estado e do modelo)
//   adrs: 0093 (multi-tenant), 0104 (MWART), 0114 (cowork-loop), 0143 (FSM cancel cascade)
//   tests: Modules/Fiscal/Tests/Feature/NfeCockpitMultiTenantTest
//
// Origem: design Cowork "Oimpresso ERP — Chat" / fiscal-page.jsx §9 (FiscalNFePage), aprovado por [W] 2026-05-20.
// Persona: Eliana (contadora) + Wagner (operador fiscal).
// Tokens: var(--fis) — acento do Fiscal; desde 2026-09-01 é o roxo canônico do DS
//   oklch(0.55 0.15 295) (ADR 0235), não mais o hue 30 herdado do port. Mais
//   var(--ok), var(--warn), var(--bad). Definidos em resources/css/fiscal-cockpit.css.
// Não-duplica: lê Modules/NfeBrasil/Models/NfeEmissao via NfeCockpitController.

import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, router } from '@inertiajs/react';
import { Archive, Eraser, RefreshCw, Search, Truck } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import DensidadeToggle from './_components/DensidadeToggle';
import FxShell from './_components/FxShell';
import InutilizacaoModal from './_components/InutilizacaoModal';
import LoteSaidaModal, { type TipoSaidaLote } from './_components/LoteSaidaModal';
import { enviarLote } from './_lib/lote-saida';
import NotaDeOperacaoModal, { type OperacoesDaTela } from './_components/NotaDeOperacaoModal';
import NotaDrawer, { type NotaRow } from './_components/NotaDrawer';
import SendToContabilDrawer from './_components/SendToContabilDrawer';
import { chipCount, chipProps, type ChipTone } from './_lib/chip-filtro';
import {
  brl,
  formatDoc,
  juntarInfo,
  motivoAlemDoSelo,
  notaRecusada,
  prazoCancel,
  restaCurto,
  sefazPill,
  truncKey,
  type SefazCodesMap,
} from './_lib/fiscal-helpers';
import { useDensidadeFiscal } from './_lib/densidade-fiscal';

import '../../../css/fiscal-cockpit.css';

interface Filters {
  search: string;
  status: 'todas' | 'autorizadas' | 'rejeitadas' | 'processando' | 'canceladas' | 'inutilizadas' | 'cancelaveis';
  tab: 'todos' | 'saida_nfe' | 'saida_nfce';
  focus?: string;
  /** Cliente clicado na linha (UC-FNFE-93): só as notas desse cliente, pelo nome que a coluna mostra. */
  cliente?: string;
  por_pagina?: string;
}

interface Counts {
  total: number;
  nfe: number;
  nfce: number;
  autorizadas: number;
  rejeitadas: number;
  processando: number;
  canceladas: number;
  /** Substituídas por outra nota ou com o número inutilizado: o status gravado é o mesmo. */
  inutilizadas?: number;
  cancelaveis: number;
}

/**
 * Visões salvas do protótipo (`fiscal-data.jsx` FX_SAVED_VIEWS), na ordem dele. "Só serviço (NFS-e)" fica
 * de fora: a NFS-e tem tela própria. As contagens são as da empresa inteira, como no protótipo.
 */
const VISOES: { id: string; label: string; tab: Filters['tab']; status: Filters['status']; tone?: ChipTone; conta: (c: Counts) => number }[] = [
  { id: 'todas',       label: 'Todas',             tab: 'todos',      status: 'todas',       conta: (c) => c.total },
  { id: 'resolver',    label: 'Pra resolver hoje', tab: 'todos',      status: 'rejeitadas',  tone: 'danger', conta: (c) => c.rejeitadas },
  { id: 'janela24',    label: 'Dá para cancelar', tab: 'todos',      status: 'cancelaveis', tone: 'warn',   conta: (c) => c.cancelaveis },
  { id: 'processando', label: 'Aguardando SEFAZ',  tab: 'todos',      status: 'processando', conta: (c) => c.processando },
  { id: 'nfce',        label: 'Só balcão (NFC-e)', tab: 'saida_nfce', status: 'todas',       conta: (c) => c.nfce },
];

/** Pausa depois da última letra antes de pedir a lista: uma busca por palavra, não por tecla. */
const ESPERA_DA_BUSCA_MS = 350;

interface RowsPayload {
  data: NotaRow[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

interface NfeProps {
  filters: Filters;
  counts: Counts;
  sefazCodes: SefazCodesMap;
  rows?: RowsPayload;
  // Onda E · `?nota={id}` (destino do cartão "nota rejeitada" do gerente): a linha daquela nota,
  // lida no servidor com o filtro da empresa. Null quando não existe nesta empresa.
  notaFoco?: NotaRow | null;
  // Botão "Eventos" do topo (UC-FNFE-94): eventos e inutilizações dos últimos 30 dias (deferred).
  eventos30d?: number;
  // Nota que não é venda (UC-FNFE-120): null com a função desligada na empresa.
  operacoes?: OperacoesDaTela | null;
}

export default function Nfe({ filters: initialFilters, counts, sefazCodes, rows, notaFoco = null, eventos30d, operacoes = null }: NfeProps) {
  const [filters, setFilters] = useState<Filters>(initialFilters);
  // A gaveta já abre na nota pedida pelo link; fechar segue normal.
  const [opened, setOpened] = useState<NotaRow | null>(notaFoco);
  const [cursor, setCursor] = useState(0);
  // `?inutilizar=55-1-10-12` (conferência do mês, UC-FNFE-121): abre a janela com a faixa preenchida.
  const [faixa] = useState(() => /^(55|65)-(\d{1,3})-(\d+)-(\d+)$/.exec(new URLSearchParams(window.location.search).get('inutilizar') ?? ''));
  const [inutOpen, setInutOpen] = useState(faixa !== null);
  const [contabilOpen, setContabilOpen] = useState(false);
  const [operacaoOpen, setOperacaoOpen] = useState(false);
  // Seleção e lote (backend dos UC-FCKP-22..24): o mesmo backend e a mesma confirmação do Painel.
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [saida, setSaida] = useState<TipoSaidaLote | null>(null);
  const [loteBusy, setLoteBusy] = useState(false);
  const [loteMsg, setLoteMsg] = useState<string | null>(null);
  const toggleSel = (id: number) => setSelected((s) => {
    const n = new Set(s);
    if (n.has(id)) n.delete(id);
    else n.add(id);
    return n;
  });
  const toggleTodas = (ids: number[]) => setSelected((s) => (ids.every((id) => s.has(id)) ? new Set() : new Set(ids)));
  const abrirSaida = (tipo: TipoSaidaLote) => { setLoteMsg(null); setSaida(tipo); };
  const confirmarSaida = async () => {
    if (!saida || selected.size === 0) return;
    setLoteBusy(true);
    try {
      setLoteMsg(await enviarLote(saida, [...selected]));
    } finally {
      setLoteBusy(false);
      setSaida(null);
    }
  };
  const [density, setDensity] = useDensidadeFiscal();
  const visao = VISOES.find((v) => v.tab === filters.tab && v.status === filters.status) ?? null;

  const dataRows: NotaRow[] = rows?.data ?? [];

  const esperaDaBusca = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  useEffect(() => () => clearTimeout(esperaDaBusca.current), []);

  // Apply filter changes via partial reload (only:[rows]) — Inertia defer pattern
  const applyFilters = (next: Partial<Filters>, trocaNoHistorico = false) => {
    // O que foi digitado já está em `filters`: a busca que esperava não precisa mais sair.
    clearTimeout(esperaDaBusca.current);
    const merged = { ...filters, ...next };
    setFilters(merged);
    setCursor(0);
    // Nota marcada que sai da lista não pode continuar no lote (UC-FNFE-156).
    setSelected(new Set());
    router.visit('/fiscal/nfe', {
      data: merged as unknown as Record<string, string>,
      only: ['rows', 'counts', 'filters'],
      preserveState: true,
      preserveScroll: true,
      replace: trocaNoHistorico,
    });
  };

  // A lista acompanha o que se digita, como no Painel (UC-FNFE-158). Apagar o texto traz tudo de volta.
  // `replace`: o Voltar do navegador não passa por cada pedaço de palavra.
  const digitarBusca = (search: string) => {
    setFilters((f) => ({ ...f, search }));
    clearTimeout(esperaDaBusca.current);
    esperaDaBusca.current = setTimeout(() => applyFilters({ search }, true), ESPERA_DA_BUSCA_MS);
  };

  // Troca de página: só a lista volta do servidor, com os mesmos filtros. A página vai na URL
  // (?page=), então um F5 ou um link reabre a mesma página. Trocar filtro (applyFilters) não
  // manda `page`, e por isso volta para a primeira.
  const irParaPagina = (page: number) => {
    setCursor(0);
    router.visit('/fiscal/nfe', {
      data: { ...filters, page } as unknown as Record<string, string>,
      only: ['rows'],
      preserveState: true,
    });
  };

  // J/K navegação na lista (skill cockpit-runbook §3)
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null;
      const isTyping =
        target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable);
      if (isTyping) return;
      // Tecla dentro de gaveta ou modal é da gaveta: sem isto, Enter num botão focado da gaveta
      // "Enviar p/ contabilidade" era engolido pelo preventDefault e abria a nota do cursor.
      if (target instanceof Element && target.closest('[role="dialog"]')) return;
      // Caixa de filtro, aberta ou com o foco, usa setas e Enter para escolher a opção; em botão ou
      // link, Enter é o clique dele. Sem isto o Enter num filtro abria a nota do cursor (UC-FNFE-155).
      if (target instanceof Element && target.closest('[role="combobox"], [role="listbox"], [role="menu"]')) return;
      if (e.key === 'Enter' && target instanceof Element && target.closest('button, a[href]')) return;

      if (e.key === 'j' || e.key === 'ArrowDown') {
        e.preventDefault();
        setCursor(c => Math.min(dataRows.length - 1, c + 1));
      } else if (e.key === 'k' || e.key === 'ArrowUp') {
        e.preventDefault();
        setCursor(c => Math.max(0, c - 1));
      } else if (e.key === 'Enter' && dataRows[cursor]) {
        e.preventDefault();
        setOpened(dataRows[cursor]);
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [dataRows, cursor]);

  // Crumb dinâmico
  const crumb = useMemo(
    () =>
      // O total é o da empresa inteira, de qualquer data: não é "no mês".
      `Modelos 55 + 65 · ${counts.total} ${counts.total === 1 ? 'nota' : 'notas'} · ${counts.rejeitadas} ${counts.rejeitadas === 1 ? 'pede' : 'pedem'} ação`,
    [counts],
  );

  const envTone: 'ok' | 'warn' = counts.rejeitadas > 0 ? 'warn' : 'ok';
  const envLabel = `${counts.autorizadas} ${counts.autorizadas === 1 ? 'autorizada' : 'autorizadas'} · ${counts.processando} processando`;

  return (
    <>
      <Head title="Fiscal · NF-e · NFC-e" />

      <FxShell
        route="nfe"
        title="NF-e · NFC-e"
        crumb={crumb}
        env={envLabel}
        envTone={envTone}
        counts={{ nfe: counts.rejeitadas }}
        cheats={[
          { keys: ['J', 'K'], label: 'navegar' },
          { keys: ['⏎'],      label: 'abrir' },
          // `R` (reconsultar SEFAZ) e `X` (cancelar) foram removidos em 2026-09-04: estavam
          // anunciados aqui como "(em breve)" e não existe handler para nenhuma das duas — o
          // `keydown` desta tela trata só j/k/setas/Enter. O rótulo era honesto, mas a barra de
          // atalhos é onde o operador APRENDE as teclas: duas mortas ali ensinam errado, e ele
          // aperta e conclui que a tela travou. As duas AÇÕES existem e seguem intactas no
          // drawer (US-FISCAL-012/014). Reatalhar é decisão de produto: `X` abre um fluxo que
          // exige motivo de 15–255 chars, então não é uma tecla, é uma porta.
        ]}
        actions={
          <>
            {/* Saiu o "Importar XML" desabilitado com a dica "PR seguinte" (auditoria 2026-12-11 B1):
                botão morto. A nota de fornecedor chega sozinha em Manifestação; a de entrada é lançada em Compras. */}
            {/* Tom "warn" não existe como variante do Button, e NÃO uso `cowork-ghost`
                + utilitária de cor: `.cw-btn-*` mora unlayered e VENCE a Tailwind, que é
                layered (armadilha documentada em cowork-fields.css:168-176). Por isso
                aqui é `outline` + `size="cowork"` — ambos layered, então compõem. */}
            {/* Eventos e Enviar p/ contabilidade, na ordem do protótipo (UC-FNFE-94). */}
            <Button
              type="button"
              variant="cowork-ghost"
              onClick={() => router.visit('/fiscal/eventos')}
              title="Eventos fiscais e faixas inutilizadas dos últimos 30 dias"
              data-acao="ir-eventos"
            >
              <RefreshCw size={12} aria-hidden="true"/> Eventos
              {eventos30d !== undefined && (
                <b style={{ fontFamily: 'var(--font-mono)', fontSize: 'var(--fs-1)' }}>{eventos30d}</b>
              )}
            </Button>
            <Button
              type="button"
              variant="cowork-ghost"
              onClick={() => setContabilOpen(true)}
              title="Pacote mensal de XML para o contador"
              data-acao="enviar-contabilidade"
            >
              <Archive size={12} aria-hidden="true"/> Enviar p/ contabilidade
            </Button>
            <Button
              type="button"
              variant="outline"
              size="cowork"
              className="border-warning bg-warning text-white hover:bg-warning/90"
              onClick={() => setInutOpen(true)}
              title="Inutiliza faixa numérica de NFe (SEFAZ cstat=102 — fecha buracos fiscais)"
            >
              <Eraser size={12} aria-hidden="true"/> Inutilizar faixa
            </Button>
            {operacoes && (
              <Button type="button" variant="outline" size="cowork" onClick={() => setOperacaoOpen(true)} data-acao="nota-sem-venda">
                <Truck size={12} aria-hidden="true"/> Nota sem venda
              </Button>
            )}
            {/* Sem "Emitir": a nota de venda sai só pela venda (decisão do dono, 2026-12-03). A de cima é a que não tem venda. */}
          </>
        }
      >
        <>
            {/* Filtros chip-row */}
            <Inline gap={2} align="center" wrap className="mb-2" data-contract="fiscal-nfe-filters">
              {/* Busca na primitiva <Input> do DS. O espaço da lupa vem da utilitária
                  canon `.cw-input-icon-left` (cowork-fields.css), NÃO de `pl-*`: a
                  Tailwind é layered e perde pro `.cw-input` unlayered. Mesmo idioma de
                  Jana/Memoria.tsx e Cliente/Index.tsx. `InputGroup` não serve — ele é
                  addon em caixa AO LADO, não ícone DENTRO do campo. */}
              <div className="relative min-w-[240px] flex-1">
                <Search
                  size={13}
                  className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground"
                  aria-hidden="true"
                />
                <Input
                  type="search"
                  className="cw-input-icon-left"
                  placeholder="Buscar nº, cliente, CNPJ, chave…"
                  aria-label="Buscar notas por número, cliente, CPF/CNPJ, chave ou motivo SEFAZ"
                  value={filters.search}
                  onChange={(e) => digitarBusca(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') applyFilters({ search: filters.search });
                  }}
                />
              </div>
              {/* Tipo de nota numa caixa, como no protótipo (fiscal-page.jsx "Todos os tipos · N").
                  Substitui a fileira NF-e (55) · NFC-e (65) · Entrada (XML), que o protótipo não tem
                  — decisão do dono em 2026-12-01. "Todos" não filtra por modelo no Controller. */}
              <Select value={filters.tab} onValueChange={(v) => applyFilters({ tab: v as Filters['tab'] })}>
                <SelectTrigger size="sm" className="fx-select w-auto" aria-label="Filtrar por tipo">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="todos">Todos os tipos · {counts.total}</SelectItem>
                  <SelectItem value="saida_nfe">NF-e · {counts.nfe}</SelectItem>
                  <SelectItem value="saida_nfce">NFC-e · {counts.nfce}</SelectItem>
                </SelectContent>
              </Select>
              {/* Situação numa caixa, como no protótipo ("Todos status · N"). "Autorizadas" mora aqui: o
                  protótipo não tem chip para ela. */}
              <Select value={filters.status} onValueChange={(v) => applyFilters({ status: v as Filters['status'] })}>
                <SelectTrigger size="sm" className="fx-select w-auto" aria-label="Filtrar por situação">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="todas">Todos status · {counts.total}</SelectItem>
                  <SelectItem value="autorizadas">Autorizadas · {counts.autorizadas}</SelectItem>
                  <SelectItem value="rejeitadas">Rejeitadas · {counts.rejeitadas}</SelectItem>
                  <SelectItem value="cancelaveis">Dá para cancelar · {counts.cancelaveis}</SelectItem>
                  <SelectItem value="processando">Processando · {counts.processando}</SelectItem>
                  <SelectItem value="canceladas">Canceladas · {counts.canceladas}</SelectItem>
                  <SelectItem value="inutilizadas">Substituídas e inutilizadas · {counts.inutilizadas ?? 0}</SelectItem>
                </SelectContent>
              </Select>

              <DensidadeToggle value={density} onChange={setDensity} />
            </Inline>

            {/* Visões salvas do protótipo (fiscal-data.jsx FX_SAVED_VIEWS, sem "Só serviço", que é da
                NFS-e). Cada visão fixa tipo + situação e limpa a busca e o cliente; a ativa é a que bate com os dois.
                Tipo ou situação escolhidos nas caixas sem visão igual acendem "Filtro manual". */}
            <Inline gap={2} align="center" wrap className="mb-3" role="group" aria-label="Visões salvas" data-contract="visoes-salvas">
              {VISOES.map((v) => {
                const ativa = visao?.id === v.id;
                return (
                  <Button
                    key={v.id}
                    type="button"
                    {...chipProps(ativa, v.tone)}
                    aria-pressed={ativa}
                    onClick={() => applyFilters({ tab: v.tab, status: v.status, search: '', cliente: '' })}
                  >{v.label} <span className={chipCount(ativa)}>{v.conta(counts)}</span></Button>
                );
              })}
              {!visao && (
                <Button type="button" {...chipProps(true)} aria-pressed="true">
                  Filtro manual <span className={chipCount(true)}>{rows?.meta.total ?? '…'}</span>
                </Button>
              )}
            </Inline>

            {/* Tabela com Deferred (Inertia partial reload) */}
            <Deferred data="rows" fallback={
              <div className="fx-empty">
                <b>Carregando notas…</b>
                <small>Buscando as notas emitidas</small>
              </div>
            }>
              {filters.cliente && (
                <div className="fx-active-filter" data-contract="filtro-cliente">
                  <span>Filtrando por cliente:</span>
                  <b>{filters.cliente}</b>
                  <button type="button" onClick={() => applyFilters({ cliente: '' })} title="Limpar filtro" aria-label="Limpar filtro">×</button>
                </div>
              )}
              {dataRows.length === 0 ? (
                <div className="fx-empty">
                  <b>Nenhuma nota encontrada</b>
                  <small>Ajuste os filtros ou inicie uma emissão.</small>
                </div>
              ) : (
                <div className={`fx-density-${density}`}>
                {/* Wrapper da densidade: o CSS e `.fx-density-<x> .fx-table tbody td`
                    (DESCENDENTE), entao a classe precisa de um ancestral. Fica no mesmo
                    recuo do filho de proposito: reindentar o bloco inteiro por 2 espacos
                    reescreveria 66 linhas so de whitespace e colidiria com o PR 6726, que
                    edita a linha do `sefazPill` aqui dentro (medido: `git merge-tree`
                    conflitava; sem a reindentacao, mergeia limpo). */}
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
                {/* Forma do protótipo (fiscal-page.jsx FxNotasTable, medida em 2026-11-23): seleção,
                    Tipo, Número, Cliente / chave, Status, Prazo e Valor com as ações da linha. */}
                <div className="fx-table fx-cockpit-notas" data-keyboard="true">
                  <table>
                    <thead>
                      <tr>
                        <th style={{ width: 34 }}>
                          <Checkbox
                            checked={dataRows.length > 0 && dataRows.every((r) => selected.has(r.id))}
                            onCheckedChange={() => toggleTodas(dataRows.map((r) => r.id))}
                            aria-label="Selecionar todas"
                          />
                        </th>
                        <th style={{ width: 88 }}>Tipo</th>
                        <th style={{ width: 88 }}>Número</th>
                        {/* Cliente e Status repartem a sobra: com 168px fixos, em tela larga o motivo quebrava
                            em três linhas ao lado de um vão vazio (UC-FNFE-96). */}
                        <th style={{ width: '32%' }}>Cliente / chave</th>
                        <th>Status</th>
                        <th style={{ width: 132 }}>Prazo</th>
                        <th style={{ width: 190, textAlign: 'right' }}>Valor</th>
                      </tr>
                    </thead>
                    <tbody>
                      {dataRows.map((n, idx) => {
                        const sefaz = sefazPill(n, sefazCodes);
                        const cancel = prazoCancel(n);
                        const isFocus = idx === cursor;
                        return (
                          <tr
                            key={n.id}
                            className={[isFocus ? 'fx-row-focus' : '', opened?.id === n.id ? 'sel' : ''].filter(Boolean).join(' ')}
                            tabIndex={0}
                            aria-label={`Abrir ${n.modelo === 65 ? 'NFC-e' : 'NF-e'} ${n.num} · ${n.dest || '—'}`}
                            onClick={() => setOpened(n)}
                            onFocus={() => setCursor(idx)}
                            onKeyDown={(e) => {
                              if (e.key !== 'Enter' && e.key !== ' ') return;
                              // preventDefault: sem ele o Space ROLA a página (default do browser
                              // em elemento focável). stopPropagation: sem ele o Enter sobe pro
                              // handler global de window (o J/K acima) e o drawer abriria duas vezes.
                              e.preventDefault();
                              e.stopPropagation();
                              setOpened(n);
                            }}
                          >
                            <td onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
                              <Checkbox
                                checked={selected.has(n.id)}
                                onCheckedChange={() => toggleSel(n.id)}
                                aria-label={`Selecionar nota ${n.num}`}
                              />
                            </td>
                            <td>
                              <span className={`fx-tipo ${n.modelo === 65 ? 't-nfce' : 't-nfe'}`}>{n.modelo === 65 ? 'NFC-e' : 'NF-e'}</span>
                            </td>
                            <td className="num">
                              <b>{n.num}</b>
                              <small>série {n.serie}</small>
                            </td>
                            <td className="cli">
                              {n.dest && n.dest !== '—' ? (
                                <button
                                  type="button"
                                  className="fx-link"
                                  onClick={(e) => {
                                    e.stopPropagation();
                                    applyFilters({ cliente: n.dest });
                                  }}
                                  onKeyDown={(e) => e.stopPropagation()}
                                  aria-label={`Filtrar por ${n.dest}`}
                                >
                                  <b>{n.dest}</b>
                                </button>
                              ) : (
                                <b>—</b>
                              )}
                              <div>{juntarInfo(formatDoc(n.cnpj, n.cpf), n.uf ?? null)}</div>
                              <code className="fx-key" title={n.key ?? ''}>{truncKey(n.key)}</code>
                            </td>
                            <td>
                              <span className={`fx-sefaz ${sefaz.tone}`} title={sefaz.hint}>
                                <span className="lbl">{sefaz.label}</span>
                              </span>
                              {notaRecusada(n.status) && motivoAlemDoSelo(sefaz.label, n.motivo) && <div className="fx-rej">↳ {n.motivo}</div>}
                            </td>
                            <td>
                              {cancel ? (
                                <span className={`fx-timepill u-${cancel.urgency}`}>
                                  cancelar em <b>{restaCurto(cancel)}</b>
                                </span>
                              ) : notaRecusada(n.status) ? (
                                <span className="fx-timepill u-crit"><b>ação</b></span>
                              ) : (
                                <span style={{ color: 'var(--fx-text-mute)' }}>—</span>
                              )}
                            </td>
                            <td className="val">
                              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, justifyContent: 'flex-end' }}>
                                {n.status === 'autorizada' && (
                                  <span className="fx-row-actions">
                                    <button
                                      type="button"
                                      className="fx-row-act"
                                      aria-label={`Baixar XML da ${n.modelo === 65 ? 'NFC-e' : 'NF-e'} ${n.num}`}
                                      onClick={(e) => { e.stopPropagation(); void enviarLote('zip', [n.id]).then(setLoteMsg); }}
                                      onKeyDown={(e) => e.stopPropagation()}
                                    >XML</button>
                                    <a
                                      className="fx-row-act"
                                      href={`/nfe-brasil/emissoes/${n.id}/danfe-pdf`}
                                      target="_blank"
                                      rel="noopener"
                                      aria-label={`Abrir DANFE da ${n.modelo === 65 ? 'NFC-e' : 'NF-e'} ${n.num}`}
                                      onClick={(e) => e.stopPropagation()}
                                      onKeyDown={(e) => e.stopPropagation()}
                                    >PDF</a>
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

                {/* Rodapé de paginação na ordem e na copy do protótipo (fiscal-page.jsx §FxNotasPage,
                    o mesmo do Cockpit): "N–M de T" → por página → Anterior → página/total → Próxima.
                    A página vem do servidor (?page=), por isso o total é o da empresa, não o carregado.
                    O hint de teclado do protótipo fica de fora: o rodapé de atalhos da tela já mostra. */}
                {rows && (
                  <div className="fx-pager mt-3" data-contract="paginacao-notas">
                    <span>
                      {(rows.meta.current_page - 1) * rows.meta.per_page + 1}–{Math.min(rows.meta.current_page * rows.meta.per_page, rows.meta.total)}
                      {' de '}{rows.meta.total}
                    </span>
                    <Select value={String(rows.meta.per_page)} onValueChange={(v) => applyFilters({ por_pagina: v })}>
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
                      disabled={rows.meta.current_page <= 1}
                      onClick={() => irParaPagina(rows.meta.current_page - 1)}
                    >Anterior</Button>
                    <span className="fx-pager-n">{rows.meta.current_page} / {rows.meta.last_page}</span>
                    <Button
                      type="button"
                      variant="cowork-ghost"
                      disabled={rows.meta.current_page >= rows.meta.last_page}
                      onClick={() => irParaPagina(rows.meta.current_page + 1)}
                    >Próxima</Button>
                  </div>
                )}
                </div>
              )}
            </Deferred>
          </>
      </FxShell>

      <NotaDrawer nota={opened} sefazCodes={sefazCodes} onClose={() => setOpened(null)} />
      <LoteSaidaModal
        tipo={saida}
        qtd={selected.size}
        foraNfse={0}
        busy={loteBusy}
        onConfirm={confirmarSaida}
        onClose={() => setSaida(null)}
      />
      {operacoes && operacaoOpen && <NotaDeOperacaoModal operacoes={operacoes} onClose={() => setOperacaoOpen(false)} />}
      <InutilizacaoModal
        open={inutOpen}
        onClose={() => setInutOpen(false)}
        defaultModelo={faixa ? (faixa[1] as '55' | '65') : filters.tab === 'saida_nfce' ? '65' : '55'}
        defaultSerie={faixa?.[2]}
        defaultDe={faixa?.[3]}
        defaultAte={faixa?.[4]}
      />
      <SendToContabilDrawer open={contabilOpen} onClose={() => setContabilOpen(false)} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Nfe.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
