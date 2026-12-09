// Financeiro/Cobranca/Index.tsx — F3 PaymentGateway UI Tela 1
// Port literal da pg-cobranca-page.jsx Cowork F1.5 (score 96/100) aprovado [W] 2026-05-19.
//
// Refs:
//  - prototipo-ui/cowork/Wagner/pg-cobranca-page.jsx (canonical visual-source)
//  - resources/js/Pages/Financeiro/Cobranca/Index.charter.md (Mission/Goals/Non-Goals/Anti-hooks)
//  - memory/requisitos/Financeiro/RUNBOOK-cobranca.md
//  - ADR 0144 + ADR 0170 PaymentGateway · ADR 0093 Tier 0 multi-tenant
//  - LICOES_F3_FINANCEIRO_REJEITADO.md (pre-flight aplicado)
//
// Cobranca substitui /financeiro/boletos. Persona Eliana[E] (financeiro escritório).
// Bundle CSS: resources/css/cowork-payment-gateway-bundle.css (regra Wagner 2026-05-18 bundle inteiro).

import AppShellV2 from '@/Layouts/AppShellV2';
import { router, Deferred } from '@inertiajs/react';
import { useBusiness, usePageProps } from '@/Hooks/usePageProps';
import {
  useCallback, useEffect, useMemo, useRef, useState, type ReactNode,
} from 'react';
import {
  Search, Plus, Upload, Copy, Settings, Webhook,
  Check, AlertCircle, Receipt, Zap, Building,
} from 'lucide-react';
import { Btn, StatusBadge, GatewayTipoChip, OrigemChip, KpiCard} from './_components/atoms';
import FinanceiroSubNav from '@/Pages/Financeiro/_shared/FinanceiroSubNav';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import FunnelStrip from './_components/FunnelStrip';
import DrawerCobranca from './_components/DrawerCobranca';
import SheetNovaCobranca from './_components/SheetNovaCobranca';
import SheetRemessaRetorno from './_components/SheetRemessaRetorno';
import CheatSheet from './_components/CheatSheet';
import AiResumoMes from './_components/AiResumoMes';
import PagamentosSemDestino, { type PagamentosSemDestinoProps } from './_components/PagamentosSemDestino';
import {
  brl, brlNoSign, cn, fmtDate, fmtDateRel, piiMask, lsGet, lsSet, copiar,
  DRIVERS, TIPOS, ORIGENS,
  type Cobranca, type Account, type Gateway, type CobrancaKpis, type CobrancaFunil,
  type CobrancaFiltros, type OrigemType,
} from './_lib/cobranca-shared';

interface Props {
  cobrancas: Cobranca[];
  kpis: CobrancaKpis;
  funil: CobrancaFunil;
  accounts: Account[];
  gateways: Gateway[];
  filtros: CobrancaFiltros;
  isSaasBusiness: boolean;
  today: string;
  pagamentosSemDestino?: PagamentosSemDestinoProps;
}

const KPI_FALLBACK: CobrancaKpis = {
  pago_mes: { qtd: 0, valor: 0 },
  vencido: { qtd: 0, valor: 0 },
  aberto: { qtd: 0, valor: 0 },
  mandatos_ativos: 0,
  mrr_pago: 0,
};

const FUNIL_FALLBACK: CobrancaFunil = {
  aberto: { qtd: 0, valor: 0 },
  lembrete: { qtd: 0, desc: '3d antes do vcto' },
  cobranca_ativa: { qtd: 0, desc: '1-5d após vcto' },
  vencido_5d: { qtd: 0, valor: 0 },
  protesto: { qtd: 0, desc: '30d+ (Onda 5)' },
  mandatos_cancelados: 0,
};

const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

// "2026-09-23" → "Setembro 2026" (só lê a string; sem Date, sem fuso).
function mesAnoDe(iso: string): string {
  const [ano, mes] = iso.split('-');
  const nome = MESES[Number(mes) - 1] ?? '';
  return nome ? `${nome.charAt(0).toUpperCase()}${nome.slice(1)} ${ano}` : iso;
}

function CobrancaPage({ cobrancas, kpis, funil, accounts = [], gateways = [], filtros, isSaasBusiness, today, pagamentosSemDestino }: Props) {
  // Hotfix Inertia::defer first paint: kpis/funil podem ser undefined até resolver.
  kpis = kpis ?? KPI_FALLBACK;
  funil = funil ?? FUNIL_FALLBACK;
  // Persistência localStorage namespace oimpresso.financeiro.cobranca.*
  const [tabStatus, setTabStatus] = useState(() => lsGet<string>('tab', filtros.status || 'all'));
  const [tipoFilter, setTipoFilter] = useState(() => lsGet<string>('tipo', filtros.tipo || 'all'));
  const [gatewayFilter, setGatewayFilter] = useState(() => lsGet<string>('gateway', filtros.gateway || 'all'));
  const [accountFilter, setAccountFilter] = useState(() => lsGet<string>('account', filtros.account_id ? String(filtros.account_id) : 'all'));
  const [origemFilter, setOrigemFilter] = useState(() => lsGet<string>('origem', filtros.origem || 'all'));
  const [busca, setBusca] = useState(filtros.busca || '');
  // F3b (2026-06-29 · [W]) — filtro de intervalo de vencimento, client-side
  // (consistente com busca/tipo/gateway que já filtram via useMemo). Session-only
  // como a busca (não persiste localStorage — é query transitória, não preferência).
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const setTabStatusLs = useCallback((v: string) => { setTabStatus(v); lsSet('tab', v); }, []);
  const setTipoFilterLs = useCallback((v: string) => { setTipoFilter(v); lsSet('tipo', v); }, []);
  const setGatewayFilterLs = useCallback((v: string) => { setGatewayFilter(v); lsSet('gateway', v); }, []);
  const setAccountFilterLs = useCallback((v: string) => { setAccountFilter(v); lsSet('account', v); }, []);
  const setOrigemFilterLs = useCallback((v: string) => { setOrigemFilter(v); lsSet('origem', v); }, []);

  const [drawer, setDrawer] = useState<Cobranca | null>(null);
  const [novaOpen, setNovaOpen] = useState(false);
  const [remessaOpen, setRemessaOpen] = useState(false);
  const [cheatOpen, setCheatOpen] = useState(false);
  const [aiOpen, setAiOpen] = useState(false);
  const [focusIdx, setFocusIdx] = useState(-1);
  const buscaRef = useRef<HTMLInputElement>(null);

  const tipoMatch = useCallback((t: string) => {
    if (tipoFilter === 'all') return true;
    if (tipoFilter === 'pix') return t === 'pix_cob' || t === 'pix_cobv';
    return t === tipoFilter;
  }, [tipoFilter]);

  // Hotfix: cobrancas é Inertia::defer — undefined no primeiro paint até resolver.
  // Sem o ?? [] o useMemo crasha com "Cannot read properties of undefined (reading 'filter')".
  const filtered = useMemo(() => {
    return (cobrancas ?? []).filter(c => {
      if (tabStatus !== 'all' && c.status !== tabStatus) return false;
      if (!tipoMatch(c.tipo)) return false;
      if (gatewayFilter !== 'all' && c.gateway !== gatewayFilter) return false;
      if (accountFilter !== 'all' && c.account_id !== parseInt(accountFilter, 10)) return false;
      if (origemFilter !== 'all' && c.origem_type !== origemFilter) return false;
      // F3b — intervalo de vencimento (strings ISO YYYY-MM-DD comparam lexicograficamente).
      if (dateFrom && c.vencimento < dateFrom) return false;
      if (dateTo && c.vencimento > dateTo) return false;
      if (busca) {
        const q = busca.toLowerCase();
        const hay = `${c.contato} ${c.contato_doc || ''} ${c.nosso_numero || ''} ${c.origem_label || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [cobrancas, tabStatus, tipoMatch, gatewayFilter, accountFilter, origemFilter, busca, dateFrom, dateTo]);

  const statusCounts = useMemo(() => {
    const list = cobrancas ?? [];
    const out: Record<string, number> = { all: list.length };
    (['emitida', 'paga', 'vencida', 'cancelada', 'erro'] as const).forEach(s => {
      out[s] = list.filter(c => c.status === s).length;
    });
    return out;
  }, [cobrancas]);

  // KB-9.75 atalhos teclado
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null;
      const inField = !!target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
      if (e.key === 'Escape') {
        if (drawer) { setDrawer(null); e.preventDefault(); }
        else if (novaOpen) { setNovaOpen(false); e.preventDefault(); }
        else if (remessaOpen) { setRemessaOpen(false); e.preventDefault(); }
        else if (cheatOpen) { setCheatOpen(false); e.preventDefault(); }
        else if (aiOpen) { setAiOpen(false); e.preventDefault(); }
        return;
      }
      if (inField || drawer || novaOpen || remessaOpen || cheatOpen || aiOpen) return;
      if (e.key === '/') { e.preventDefault(); buscaRef.current?.focus(); }
      else if (e.key === '?') { e.preventDefault(); setCheatOpen(true); }
      else if (e.key === 'j' || e.key === 'ArrowDown') { e.preventDefault(); setFocusIdx(i => Math.min(filtered.length - 1, i + 1)); }
      else if (e.key === 'k' || e.key === 'ArrowUp') { e.preventDefault(); setFocusIdx(i => Math.max(0, i - 1)); }
      else if (e.key === 'Enter' && focusIdx >= 0) {
        e.preventDefault();
        const c = filtered[focusIdx];
        if (c) setDrawer(c);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [drawer, novaOpen, remessaOpen, cheatOpen, aiOpen, focusIdx, filtered]);

  // FIN-5 (2026-09-23): o subtítulo segue o protótipo (pg-cobranca-page.jsx:118-124) — contexto
  // "Mês Ano · Empresa" + filtros ativos. A localização (Financeiro › Cobrança) já vem da sub-nav.
  // O mês sai de `today`, a data do SERVIDOR (a mesma que monta funil e KPIs), não do relógio do
  // navegador — na virada do mês os dois poderiam discordar.
  // Nome da empresa: MESMA fonte da sidebar (`shell.cockpit.businessNome`) com o `business.name` da
  // sessão só de reserva — idioma de `Patrimonio/Index.tsx:248-259`, que mediu o da sessão chegando
  // VAZIO no ambiente de teste (a 1ª captura desta tela saiu "Junho 2026" sem a empresa, igual).
  // Os dois hooks são chamados sempre (Rules of Hooks). Sem default: não se afirma tenant alheio.
  const shell = usePageProps().shell as ({ cockpit?: { businessNome?: string } } | undefined);
  const nomeDoShell = shell?.cockpit?.businessNome ?? null;
  const nomeDaSessao = useBusiness()?.name ?? null;
  const businessName = nomeDoShell ?? nomeDaSessao ?? '';
  const mesAno = mesAnoDe(today);
  const breadcrumb = useMemo(() => {
    const parts = [businessName ? `${mesAno} · ${businessName}` : mesAno];
    if (gatewayFilter !== 'all' && DRIVERS[gatewayFilter as keyof typeof DRIVERS]) {
      parts.push(DRIVERS[gatewayFilter as keyof typeof DRIVERS].nome);
    }
    if (tipoFilter !== 'all') {
      const tp = tipoFilter === 'pix' ? TIPOS.pix_cob : TIPOS[tipoFilter as keyof typeof TIPOS];
      if (tp) parts.push(tp.label);
    }
    return parts.join(' · ');
  }, [gatewayFilter, tipoFilter, mesAno, businessName]);

  // KPI #4 contextual
  const kpiContextual = useMemo(() => {
    if (tipoFilter === 'pix_recv') {
      return { label: 'Mandatos ativos', value: kpis.mandatos_ativos, sub: 'contratos PIX Automático vigentes', tone: 'violet' as const, icon: <Zap className="h-3 w-3" /> };
    }
    if (origemFilter === 'subscription_license') {
      return { label: 'MRR cobrado este mês', value: brl(kpis.mrr_pago), sub: 'tenants pagos', tone: 'fuchsia' as const, icon: <Building className="h-3 w-3" /> };
    }
    return null;
  }, [tipoFilter, origemFilter, kpis]);

  return (
    <div className="fin-cowork h-full bg-stone-50 flex flex-col font-sans pg-shell-scope">
      {/* BLOCO 1 — Header canon v3.8 via <PageHeader> componente compartilhado.
          Wave 2 (2026-05-25): refactor pra usar `<PageHeader>` de @/Components/PageHeader.
          Antes era inline JSX duplicado · agora 1 componente serve 13+ telas Financeiro.
          FinanceiroSubNav mantido; o primary migrou pro canon <PageHeaderPrimary>
          (ADR 0190) — o shim FinanceiroPrimaryButton emitia `.os-btn primary`, cuja
          única regra no CSS servido é escopada `.sells-cowork` → nunca casava. */}
      <div className="fin-curadoria vendas-aplus" data-contract="cob-cabecalho">
        {/* FIN-5: título e ações como no protótipo (pg-cobranca-page.jsx:148-160) — "Cobrança" sem
            sufixo; "Resumir mês", "Gateways" e "Remessa/Retorno" VISÍVEIS ao lado do primário, não mais
            escondidos no ⋯ da sub-nav. Mesmos handlers de antes. */}
        <PageHeader title="Cobrança" subtitle={breadcrumb}>
          <div className="flex-shrink-0 flex items-center gap-1.5 ml-auto">
            <div data-contract="cob-nav"><FinanceiroSubNav active="cobranca" hidePrimary /></div>
            <Btn variant="outline" onClick={() => setAiOpen(true)} title="Resumir cobranças deste mês — IA">
              <span aria-hidden="true">✦</span>
              Resumir mês
            </Btn>
            <Btn variant="outline" onClick={() => router.visit('/settings/payment-gateways')} title="Configurar gateways">
              <Settings size={13} />
              Gateways
            </Btn>
            <Btn variant="outline" onClick={() => setRemessaOpen(true)}>
              <Upload size={13} />
              Remessa/Retorno
            </Btn>
            <PageHeaderPrimary label="Nova cobrança" onClick={() => setNovaOpen(true)} />
          </div>
        </PageHeader>
      </div>

      {/* FUNIL */}
      <div className="px-6 pt-5" data-contract="cob-funil">
        <Deferred data="funil" fallback={<div className="h-[100px] bg-white border border-stone-200 rounded-md pg-skel" />}>
          <FunnelStrip funil={funil ?? FUNIL_FALLBACK} mesAno={mesAno} />
        </Deferred>
      </div>

      {/* US-FIN-089: boleto pago que não baixou nenhum título — só aparece quando há pendência */}
      <Deferred data="pagamentosSemDestino" fallback={null}>
        {pagamentosSemDestino && pagamentosSemDestino.qtd > 0 ? (
          <div className="px-6 pt-4">
            <PagamentosSemDestino dados={pagamentosSemDestino} contas={accounts} />
          </div>
        ) : null}
      </Deferred>

      {/* KPIs: 3 fixos + 1 contextual */}
      <div className="px-6 pt-4 grid grid-cols-4 gap-3" data-contract="cob-kpis">
        <Deferred data="kpis" fallback={<KpiSkeleton count={4} />}>
          <KpiCard tone="emerald" label="Pago no mês" value={brl(kpis.pago_mes.valor)}
            sub={`${kpis.pago_mes.qtd} liquidações${kpis.pago_mes.qtd > 0 ? ` · ticket ${brl(kpis.pago_mes.valor / kpis.pago_mes.qtd)}` : ''}`}
            icon={<Check className="h-3 w-3" />} />
          <KpiCard tone="rose" label="Vencido" value={brl(kpis.vencido.valor)}
            sub={`${kpis.vencido.qtd} cobranças`}
            icon={<AlertCircle className="h-3 w-3" />} />
          <KpiCard label="Em aberto" value={brl(kpis.aberto.valor)}
            sub={`${kpis.aberto.qtd} cobranças`}
            icon={<Receipt className="h-3 w-3" />} />
          {kpiContextual ? (
            <KpiCard tone={kpiContextual.tone} label={kpiContextual.label} value={kpiContextual.value} sub={kpiContextual.sub} icon={kpiContextual.icon} contextual />
          ) : (
            <KpiCard tone="dark" label="Próx. janela remessa" value="hoje 18:30"
              sub="C6 CNAB diário"
              icon={<Webhook className="h-3 w-3" />} />
          )}
        </Deferred>
      </div>

      {/* FILTROS linha 1 */}
      <div className="px-6 pt-4 pb-2 flex items-center gap-2 flex-wrap" data-contract="cob-status">
        <div className="inline-flex bg-stone-100/80 rounded-md p-0.5 border border-stone-200">
          {([
            { id: 'all',       label: 'Todos' },
            { id: 'emitida',   label: 'Em aberto' },
            { id: 'paga',      label: 'Pagas' },
            { id: 'vencida',   label: 'Vencidas' },
            { id: 'cancelada', label: 'Canceladas' },
            { id: 'erro',      label: 'Erro' },
          ] as const).map(t => (
            <button key={t.id} onClick={() => setTabStatusLs(t.id)} className={cn(
              'h-7 px-3 rounded text-[12px] flex items-center gap-1.5 transition tabular-nums',
              tabStatus === t.id ? 'bg-white shadow-sm font-medium text-stone-900' : 'text-stone-600 hover:text-stone-800',
            )}>
              <span>{t.label}</span>
              <span className={cn(
                'text-[10px] tabular-nums px-1 rounded',
                tabStatus === t.id ? 'bg-stone-200 text-stone-700' : 'text-stone-400',
              )}>
                {statusCounts[t.id] ?? 0}
              </span>
            </button>
          ))}
        </div>

        <div className="ml-auto relative">
          <Search className="absolute left-2 top-1/2 -translate-y-1/2 text-stone-400 h-3.5 w-3.5" />
          <input ref={buscaRef} value={busca} onChange={e => setBusca(e.target.value)}
            placeholder="cliente, doc, nosso nº, origem… (/ pra focar)"
            className="h-7 w-[280px] pl-7 pr-7 bg-white border border-stone-300 rounded-md text-[12px] focus:outline-none focus:border-stone-500 focus-visible:ring-2 focus-visible:ring-stone-400"
            aria-label="Buscar cobranças" />
          <kbd className="absolute right-2 top-1/2 -translate-y-1/2 text-[9.5px] font-mono text-stone-400 px-1 border border-stone-200 rounded">/</kbd>
        </div>
        {/* B6 "botões honestos" (2026-05-31): "Exportar" REMOVIDO — não existe
            rota de export de cobranças no CobrancaController/web.php. Reentra
            quando houver endpoint real (ex GET /financeiro/cobranca/export-csv). */}
      </div>

      {/* FILTROS linha 2 */}
      <div className="px-6 pb-3 flex items-center gap-2 flex-wrap" data-contract="cob-filtros">
        <div className="text-[10px] uppercase tracking-widest font-medium text-stone-400 mr-1">Tipo</div>
        <div className="inline-flex gap-1">
          {([
            { id: 'all',      label: 'Todos' },
            { id: 'boleto',   label: 'Boleto' },
            { id: 'pix',      label: 'PIX' },
            { id: 'pix_recv', label: 'PIX Aut.' },
            { id: 'card',     label: 'Cartão' },
          ] as const).map(t => (
            <button key={t.id} onClick={() => setTipoFilterLs(t.id)} className={cn(
              'h-6 px-2 rounded text-[11px] font-medium border transition',
              tipoFilter === t.id ? 'bg-stone-900 text-white border-stone-900' : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50',
            )}>{t.label}</button>
          ))}
        </div>

        <div className="w-px h-5 bg-stone-200 mx-1" />

        <Select value={gatewayFilter} onValueChange={v => setGatewayFilterLs(v)}>
          <SelectTrigger variant="shadcn" size="sm" className="text-[11.5px]" aria-label="Filtrar por gateway">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Todos gateways</SelectItem>
            {Object.values(DRIVERS).filter(d => !d.deprecated).map(d => <SelectItem key={d.key} value={d.key}>{d.nome}</SelectItem>)}
          </SelectContent>
        </Select>

        <div className="w-px h-5 bg-stone-200 mx-1" />

        {/* F3b (2026-06-29 · [W]) — intervalo de vencimento (client-side, igual aos demais filtros desta tela). */}
        <div className="inline-flex items-center gap-1" role="group" aria-label="Filtrar por vencimento">
          <span className="text-[10px] uppercase tracking-widest font-medium text-muted-foreground mr-0.5">Vence</span>
          <input
            type="date"
            value={dateFrom}
            max={dateTo || undefined}
            onChange={e => setDateFrom(e.target.value)}
            className="h-7 px-2 bg-white border border-input rounded-md text-[11.5px] text-foreground focus:outline-none focus:border-ring"
            aria-label="Vencimento inicial"
            title="Vencimento de (vazio = sem limite)"
          />
          <span className="text-muted-foreground text-[11px]" aria-hidden>–</span>
          <input
            type="date"
            value={dateTo}
            min={dateFrom || undefined}
            onChange={e => setDateTo(e.target.value)}
            className="h-7 px-2 bg-white border border-input rounded-md text-[11.5px] text-foreground focus:outline-none focus:border-ring"
            aria-label="Vencimento final"
            title="Vencimento até (vazio = sem limite)"
          />
          {(dateFrom || dateTo) && (
            <button
              type="button"
              onClick={() => { setDateFrom(''); setDateTo(''); }}
              className="h-7 w-6 grid place-items-center text-muted-foreground hover:text-foreground"
              title="Limpar intervalo de vencimento"
              aria-label="Limpar intervalo de vencimento"
            >
              ×
            </button>
          )}
        </div>

        <Select value={accountFilter} onValueChange={v => setAccountFilterLs(v)}>
          <SelectTrigger variant="shadcn" size="sm" className="text-[11.5px]" aria-label="Filtrar por conta destino">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Todas contas destino</SelectItem>
            {accounts.map(a => <SelectItem key={a.id} value={String(a.id)}>{a.name}</SelectItem>)}
          </SelectContent>
        </Select>

        <div className="w-px h-5 bg-stone-200 mx-1" />

        <div className="text-[10px] uppercase tracking-widest font-medium text-stone-400 mr-1">Origem</div>
        <div className="inline-flex gap-1">
          {([
            { id: 'all',     label: 'Todas' },
            { id: 'sale',    label: 'Venda' },
            { id: 'invoice', label: 'Recorrente' },
            isSaasBusiness ? { id: 'subscription_license', label: 'SaaS Oimpresso' } : null,
          ].filter((x): x is NonNullable<typeof x> => x !== null)).map(o => (
            <button key={o.id} onClick={() => setOrigemFilterLs(o.id)} className={cn(
              'h-6 px-2 rounded text-[11px] font-medium border transition',
              origemFilter === o.id ? 'bg-stone-700 text-white border-stone-700' : 'bg-white text-stone-600 border-stone-200 hover:bg-stone-50',
            )}>{o.label}</button>
          ))}
        </div>
      </div>

      {/* TABELA */}
      <div className="px-6 pb-6 flex-1 overflow-auto" data-contract="cob-lista">
        <Deferred data="cobrancas" fallback={<TableSkeleton />}>
          <div className="bg-white border border-stone-200 rounded-md overflow-hidden">
            <table className="w-full text-[12.5px] tabular-nums">
              <thead>
                <tr className="text-[10px] uppercase tracking-widest text-stone-500 border-b border-stone-200 bg-stone-50/60">
                  <th className="pl-5 pr-2 py-2 text-left font-medium w-[100px]">Vencimento</th>
                  <th className="px-2 py-2 text-left font-medium">Pagador / Origem</th>
                  <th className="px-2 py-2 text-left font-medium w-[110px]">Tipo · Gateway</th>
                  <th className="px-2 py-2 text-left font-medium w-[180px]">Conta destino</th>
                  <th className="px-2 py-2 text-left font-medium w-[120px]">Nosso nº</th>
                  <th className="px-2 py-2 text-right font-medium w-[110px]">Valor</th>
                  <th className="px-2 py-2 text-left font-medium w-[110px]">Status</th>
                  <th className="pl-2 pr-5 py-2 text-right font-medium w-[100px]"></th>
                </tr>
              </thead>
              <tbody>
                {filtered.length === 0 && <EmptyRow setNovaOpen={() => setNovaOpen(true)} cause={gatewayFilter !== 'all' ? 'gateway' : 'filter'} />}
                {filtered.map((c, idx) => {
                  const acct = accounts.find(a => a.id === c.account_id);
                  const overdue = c.vencimento < today && c.status === 'emitida';
                  const isFocus = idx === focusIdx;
                  return (
                    <tr key={c.id} onClick={() => setDrawer(c)} className={cn(
                      'border-b border-stone-100 hover:bg-stone-50/60 cursor-pointer',
                      isFocus && 'bg-primary/5 ring-1 ring-inset ring-primary/30',
                    )}>
                      <td className="pl-5 pr-2 py-2.5 text-stone-700">
                        <div className="font-medium">{fmtDate(c.vencimento)}</div>
                        <div className={cn('text-[10.5px]', overdue ? 'text-destructive' : 'text-stone-400')}>
                          {overdue
                            ? `${Math.round((new Date(today).getTime() - new Date(c.vencimento).getTime()) / 86400000)}d atraso`
                            : fmtDateRel(c.vencimento, today)}
                        </div>
                      </td>
                      <td className="px-2 py-2.5">
                        <div className="font-medium text-stone-900 truncate max-w-[300px]">{c.contato}</div>
                        <div className="flex items-center gap-1.5 mt-0.5">
                          {c.contato_doc && <span className="text-[10.5px] text-stone-400 font-mono">{piiMask(c.contato_doc)}</span>}
                          {c.origem_type && <span className="text-stone-300 text-[10px]">·</span>}
                          {c.origem_type && <OrigemChip tipo={c.origem_type as OrigemType} label={c.origem_label?.replace(/^[^·]+·\s*/, '') || ORIGENS[c.origem_type as OrigemType]?.label} />}
                        </div>
                      </td>
                      <td className="px-2 py-2.5"><GatewayTipoChip gateway={c.gateway} tipo={c.tipo} /></td>
                      <td className="px-2 py-2.5 text-stone-600">
                        <div className="text-[11.5px] truncate">{acct?.name || <span className="text-stone-400">—</span>}</div>
                        {acct?.banco && <div className="text-[10px] text-stone-400">{acct.banco}{acct.agencia ? ` · Ag ${acct.agencia}` : ''}</div>}
                      </td>
                      <td className="px-2 py-2.5 font-mono text-[11px] text-stone-600 truncate">
                        {c.nosso_numero || (
                          c.tipo === 'pix_recv' ? <span className="text-stone-400">mandato #{c.id}</span>
                            : c.tipo?.startsWith('pix') ? <span className="text-stone-400">cob_{c.id}</span>
                            : <span className="text-stone-400">—</span>
                        )}
                      </td>
                      <td className="px-2 py-2.5 text-right font-semibold tabular-nums">{brlNoSign(c.valor)}</td>
                      <td className="px-2 py-2.5">
                        <StatusBadge status={c.status} />
                        {c.tipo === 'pix_recv' && c.status === 'emitida' && (
                          <div className="text-[10px] text-violet-700 mt-0.5">mandato ativo</div>
                        )}
                      </td>
                      <td className="pl-2 pr-5 py-2.5 text-right" onClick={e => e.stopPropagation()}>
                        <div className="pg-row-actions inline-flex items-center gap-0.5">
                          {/* B6 "botões honestos" (2026-05-31): só "Copiar identificador"
                              fica (ação real via clipboard). "Baixar PDF" e "Mais ações"
                              REMOVIDOS — não há rota de PDF nem menu de ações backed. */}
                          <button
                            type="button"
                            title="Copiar identificador"
                            className="pg-action-btn"
                            aria-label="Copiar identificador"
                            onClick={() => copiar(
                              c.nosso_numero || c.linha_digitavel || c.pix_emv,
                              'Identificador copiado',
                            )}
                          >
                            <Copy className="h-3 w-3" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </Deferred>
      </div>

      {drawer && <DrawerCobranca cob={drawer} accounts={accounts} today={today} onClose={() => setDrawer(null)} />}
      {novaOpen && <SheetNovaCobranca accounts={accounts} onClose={() => setNovaOpen(false)} />}
      {remessaOpen && <SheetRemessaRetorno onClose={() => setRemessaOpen(false)} />}
      {cheatOpen && <CheatSheet onClose={() => setCheatOpen(false)} />}
      {aiOpen && <AiResumoMes kpis={kpis} cobs={cobrancas ?? []} onClose={() => setAiOpen(false)} />}
    </div>
  );
}

function KpiSkeleton({ count = 4 }: { count?: number }) {
  return <>{Array.from({ length: count }).map((_, i) => <div key={i} className="h-[90px] pg-skel rounded-md" />)}</>;
}

function TableSkeleton() {
  return (
    <div className="bg-white border border-stone-200 rounded-md overflow-hidden">
      {Array.from({ length: 8 }).map((_, i) => (
        <div key={i} className="h-10 border-b border-stone-100 last:border-b-0 px-4 flex items-center gap-3">
          <div className="w-[100px] h-3 pg-skel" />
          <div className="flex-1 h-3 pg-skel" />
          <div className="w-[80px] h-3 pg-skel" />
          <div className="w-[100px] h-3 pg-skel" />
        </div>
      ))}
    </div>
  );
}

function EmptyRow({ setNovaOpen, cause }: { setNovaOpen: () => void; cause: 'gateway' | 'filter' }) {
  return (
    <tr>
      <td colSpan={8} className="py-12 text-center">
        <div className="inline-flex flex-col items-center gap-3">
          <Receipt className="h-6 w-6 text-stone-400" />
          <div>
            <div className="text-[13px] font-medium text-stone-700">Nenhuma cobrança encontrada</div>
            <div className="text-[11.5px] text-stone-500 mt-0.5">
              {cause === 'gateway' ? 'Talvez este gateway não tenha credencial ativa.' : 'Tente outro filtro ou crie uma nova cobrança.'}
            </div>
          </div>
          <div className="flex gap-2 mt-1">
            {cause === 'gateway' && (
              <Btn variant="outline" onClick={() => router.visit('/settings/payment-gateways')}>
                <Settings className="h-3 w-3" />Configurar gateway
              </Btn>
            )}
            <Btn variant="primary" onClick={setNovaOpen}><Plus className="h-3 w-3" />Nova cobrança</Btn>
          </div>
        </div>
      </td>
    </tr>
  );
}

CobrancaPage.layout = (page: ReactNode) => (
  <AppShellV2
    title="Financeiro — Cobrança"
    breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Cobrança' }]}
  >
    {page}
  </AppShellV2>
);

export default CobrancaPage;
