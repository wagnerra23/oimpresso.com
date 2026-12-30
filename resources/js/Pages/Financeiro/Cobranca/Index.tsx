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
  Search, Plus, Upload, Copy, Settings, FilterX, ArrowLeftRight,
} from 'lucide-react';
import { CobrancaStatusBadge, GatewayTipoChip, OrigemChip } from './_components/atoms';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import FunnelStrip from './_components/FunnelStrip';
import DrawerCobranca from './_components/DrawerCobranca';
import SheetNovaCobranca from './_components/SheetNovaCobranca';
import SheetRemessaRetorno from './_components/SheetRemessaRetorno';
import { contaUnicaDoInter, type CredencialGateway } from './_lib/cobranca-textos';
import HojeNoInter from './_components/HojeNoInter';
import { oQueFaltaHoje, type ArquivosInter } from './_lib/arquivos-inter-hoje';
import CheatSheet from './_components/CheatSheet';
import AiResumoMes from './_components/AiResumoMes';
import PagamentosSemDestino, { type PagamentosSemDestinoProps } from './_components/PagamentosSemDestino';
import {
  brl, brlNoSign, cn, fmtDate, fmtDateRel, piiMask, lsGet, lsSet, copiar, acaoCopiar,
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
  /** Quem pode trocar arquivos com o banco: a faixa do dia e o atalho direto da tela guiada. */
  podeTrocarArquivos?: boolean;
  /** UC-COB-26 e 34: mostra o botão de cancelar no banco. */
  podeCancelarNoBanco?: boolean;
  arquivosInter?: ArquivosInter[];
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
  lembrete: { qtd: 0, desc: '3 dias antes do vencimento' },
  cobranca_ativa: { qtd: 0, desc: '1 a 5 dias após o vencimento' },
  vencido_5d: { qtd: 0, valor: 0 },
  protesto: { qtd: 0, desc: '30 dias ou mais' },
  mandatos_cancelados: 0,
};

const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

// "2026-09-23" → "Setembro 2026" (só lê a string; sem Date, sem fuso).
/** "1 cobrança" · "3 cobranças": o número com o substantivo no singular ou no plural. */
function qtdTexto(n: number, um: string, varios: string): string {
  return `${n} ${n === 1 ? um : varios}`;
}

function mesAnoDe(iso: string): string {
  const [ano, mes] = iso.split('-');
  const nome = MESES[Number(mes) - 1] ?? '';
  return nome ? `${nome.charAt(0).toUpperCase()}${nome.slice(1)} ${ano}` : iso;
}

function CobrancaPage({ cobrancas, kpis, funil, accounts = [], gateways = [], filtros, isSaasBusiness, today, pagamentosSemDestino, podeTrocarArquivos = false, podeCancelarNoBanco = false, arquivosInter }: Props) {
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

  // Estado vazio que diz o que fazer: quando há filtro ligado, o próprio vazio oferece limpar.
  // Só mexe em estado de tela (os mesmos setters dos filtros), nunca em dado.
  const filtrosAtivos = tabStatus !== 'all' || tipoFilter !== 'all' || gatewayFilter !== 'all'
    || accountFilter !== 'all' || origemFilter !== 'all' || !!busca || !!dateFrom || !!dateTo;
  const limparFiltros = useCallback(() => {
    setTabStatusLs('all'); setTipoFilterLs('all'); setGatewayFilterLs('all');
    setAccountFilterLs('all'); setOrigemFilterLs('all');
    setBusca(''); setDateFrom(''); setDateTo('');
  }, [setTabStatusLs, setTipoFilterLs, setGatewayFilterLs, setAccountFilterLs, setOrigemFilterLs]);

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
        // O detalhe e a "Nova cobrança" são Sheet do DS: o Esc é da camada de cima (lista aberta, calendário, gaveta).
        if (e.defaultPrevented || drawer || novaOpen) return;
        if (remessaOpen) { setRemessaOpen(false); e.preventDefault(); }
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

  // Só uma conta por arquivo, e é do Inter: o botão abre direto a tela guiada, sem a gaveta no meio.
  const contaInter = podeTrocarArquivos ? contaUnicaDoInter(gateways as unknown as CredencialGateway[]) : null;

  // KPI #4 contextual
  const kpiContextual = useMemo(() => {
    if (tipoFilter === 'pix_recv') {
      return { label: 'Mandatos ativos', value: kpis.mandatos_ativos, sub: 'contratos PIX Automático vigentes', icon: 'zap' };
    }
    if (origemFilter === 'subscription_license') {
      return { label: 'MRR cobrado este mês', value: brl(kpis.mrr_pago), sub: 'tenants pagos', icon: 'building' };
    }
    return null;
  }, [tipoFilter, origemFilter, kpis]);

  return (
    <div className="fin-cowork h-full bg-background flex flex-col font-sans pg-shell-scope">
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
        <PageHeader
          title="Cobrança"
          subtitle={breadcrumb}
          below={<div data-contract="cob-nav"><FinanceiroAbas active="cobranca" /></div>}
        >
          <Inline wrap gap={2} className="sm:ml-auto max-sm:w-full max-sm:justify-start">
            <Button variant="outline" size="sm" className="text-[12.5px]" onClick={() => setAiOpen(true)} title="Resumir cobranças deste mês — IA" aria-label="Resumir mês">
              <span aria-hidden="true">✦</span>
              <span>Resumir mês</span>
            </Button>
            <Button variant="outline" size="sm" className="text-[12.5px]" onClick={() => router.visit('/settings/payment-gateways')} title="Configurar gateways" aria-label="Gateways">
              <Settings />
              <span>Gateways</span>
            </Button>
            {contaInter ? (
              <Button variant="outline" size="sm" className="text-[12.5px]" onClick={() => router.visit(`/settings/payment-gateways/${contaInter}/cnab-retorno`)}>
                <ArrowLeftRight />
                <span>Arquivos do Inter</span>
              </Button>
            ) : (
              <Button variant="outline" size="sm" className="text-[12.5px]" onClick={() => setRemessaOpen(true)} aria-label="Remessa/Retorno">
                <Upload />
                <span>Remessa/Retorno</span>
              </Button>
            )}
            <PageHeaderPrimary label="Nova cobrança" onClick={() => setNovaOpen(true)} />
          </Inline>
        </PageHeader>
      </div>

      {/* UC-COB-24: o passo de hoje na troca de arquivos com o Inter — só aparece quando há o que fazer */}
      {podeTrocarArquivos && (
        <Deferred data="arquivosInter" fallback={null}>
          {arquivosInter?.some(c => oQueFaltaHoje(c)) ? (
            <Stack gap={3} className="px-4 md:px-6 pt-5"><HojeNoInter contas={arquivosInter} /></Stack>
          ) : null}
        </Deferred>
      )}

      {/* FUNIL */}
      <div className="px-4 md:px-6 pt-5" data-contract="cob-funil">
        <Deferred data="funil" fallback={<div className="h-[100px] bg-card border border-border rounded-md pg-skel" />}>
          <FunnelStrip funil={funil ?? FUNIL_FALLBACK} mesAno={mesAno} />
        </Deferred>
      </div>

      {/* US-FIN-089: boleto pago que não baixou nenhum título — só aparece quando há pendência */}
      <Deferred data="pagamentosSemDestino" fallback={null}>
        {pagamentosSemDestino && pagamentosSemDestino.qtd > 0 ? (
          <div className="px-4 md:px-6 pt-4">
            <PagamentosSemDestino dados={pagamentosSemDestino} contas={accounts} />
          </div>
        ) : null}
      </Deferred>

      {/* KPIs: 3 fixos + 1 contextual */}
      {/* "Em aberto" mora só no funil (1ª etapa, com quantidade e valor) — decisão [W] 2026-12-09. */}
      <div className={cn('px-4 md:px-6 pt-4 grid grid-cols-2 gap-3', kpiContextual && 'lg:grid-cols-3')} data-contract="cob-kpis">
        <Deferred data="kpis" fallback={<KpiSkeleton count={3} />}>
          <KpiCard size="compact" tone="success" className="[&_.text-muted-foreground]:text-foreground/75" label="Pago no mês" value={brl(kpis.pago_mes.valor)}
            description={`${qtdTexto(kpis.pago_mes.qtd, 'liquidação', 'liquidações')}${kpis.pago_mes.qtd > 0 ? ` · ticket ${brl(kpis.pago_mes.valor / kpis.pago_mes.qtd)}` : ''}`}
            icon="check" />
          <KpiCard size="compact" tone="danger" className="[&_.text-destructive-fg]:text-destructive-fg [&_.text-muted-foreground]:text-foreground/75" label="Vencido" value={brl(kpis.vencido.valor)}
            description={qtdTexto(kpis.vencido.qtd, 'cobrança', 'cobranças')}
            icon="alert-circle" />
          {/* O 3º cartão só aparece quando há dado para ele. Até 2026-12-11 o padrão era
              "Próx. janela remessa · hoje 18:30 · C6", fixo no código para toda empresa (UC-COB-16). */}
          {kpiContextual && (
            <KpiCard size="compact" tone="info" className="max-lg:col-span-2" label={kpiContextual.label} value={kpiContextual.value} description={kpiContextual.sub} icon={kpiContextual.icon} />
          )}
        </Deferred>
      </div>

      {/* FILTROS linha 1 */}
      <div className="px-4 md:px-6 pt-4 pb-2 flex items-center gap-2 flex-wrap" data-contract="cob-status">
        <div className="inline-flex max-w-full overflow-x-auto max-sm:flex-wrap bg-muted/80 rounded-md p-0.5 border border-border" aria-label="Filtrar por situação" role="group">
          {([
            { id: 'all',       label: 'Todos' },
            { id: 'emitida',   label: 'Em aberto' },
            { id: 'paga',      label: 'Pagas' },
            { id: 'vencida',   label: 'Vencidas' },
            { id: 'cancelada', label: 'Canceladas' },
            { id: 'erro',      label: 'Erro' },
          ] as const).map(t => (
            <button key={t.id} type="button" aria-pressed={tabStatus === t.id} onClick={() => setTabStatusLs(t.id)} className={cn(
              'h-7 px-3 rounded text-[12px] flex shrink-0 items-center gap-1.5 transition tabular-nums',
              tabStatus === t.id ? 'bg-card shadow-sm font-medium text-foreground' : 'text-muted-foreground hover:text-foreground',
            )}>
              <span>{t.label}</span>
              <span className={cn(
                'text-[11px] tabular-nums px-1 rounded',
                tabStatus === t.id ? 'bg-accent text-accent-foreground' : 'text-muted-foreground',
              )}>
                {statusCounts[t.id] ?? 0}
              </span>
            </button>
          ))}
        </div>

        <div className="relative w-full sm:w-auto sm:ml-auto">
          <Search className="absolute left-2 top-1/2 -translate-y-1/2 text-muted-foreground h-3.5 w-3.5" aria-hidden="true" />
          <input ref={buscaRef} value={busca} onChange={e => setBusca(e.target.value)}
            placeholder="cliente, doc, nosso nº, origem… (/ pra focar)"
            className="h-8 sm:h-7 w-full sm:w-[340px] pl-7 pr-7 bg-card border border-input rounded-md text-[12px] focus:outline-none focus:border-ring focus-visible:ring-2 focus-visible:ring-ring"
            aria-label="Buscar cobranças" />
          <kbd className="max-sm:hidden absolute right-2 top-1/2 -translate-y-1/2 text-[11px] font-mono text-muted-foreground px-1 border border-border rounded" aria-hidden="true">/</kbd>
        </div>
        {/* B6 "botões honestos" (2026-05-31): "Exportar" REMOVIDO — não existe
            rota de export de cobranças no CobrancaController/web.php. Reentra
            quando houver endpoint real (ex GET /financeiro/cobranca/export-csv). */}
      </div>

      {/* FILTROS linha 2 */}
      <div className="px-4 md:px-6 pb-3 flex items-center gap-2 flex-wrap" data-contract="cob-filtros">
        <div className="text-[11px] uppercase tracking-widest font-medium text-muted-foreground mr-1" id="cob-filtro-tipo">Tipo</div>
        <Segmented aria-labelledby="cob-filtro-tipo" className="max-w-full overflow-x-auto [&>button]:px-2.5!" value={tipoFilter} onValueChange={setTipoFilterLs}
          options={[
            { value: 'all',      label: 'Todos' },
            { value: 'boleto',   label: 'Boleto' },
            { value: 'pix',      label: 'PIX' },
            { value: 'pix_recv', label: 'PIX Aut.' },
            { value: 'card',     label: 'Cartão' },
          ]} />

        <div className="max-sm:hidden w-px h-5 bg-border mx-1" aria-hidden="true" />

        <Select value={gatewayFilter} onValueChange={v => setGatewayFilterLs(v)}>
          <SelectTrigger variant="shadcn" size="sm" className="text-[11.5px]" aria-label="Filtrar por gateway">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Todos gateways</SelectItem>
            {Object.values(DRIVERS).filter(d => !d.deprecated).map(d => <SelectItem key={d.key} value={d.key}>{d.nome}</SelectItem>)}
          </SelectContent>
        </Select>

        <div className="max-sm:hidden w-px h-5 bg-border mx-1" aria-hidden="true" />

        {/* F3b (2026-06-29 · [W]) — intervalo de vencimento (client-side, igual aos demais filtros desta tela). */}
        <div className="inline-flex items-center gap-1" role="group" aria-label="Filtrar por vencimento">
          <span className="text-[11px] uppercase tracking-widest font-medium text-muted-foreground mr-0.5">Vence</span>
          <input
            type="date"
            value={dateFrom}
            max={dateTo || undefined}
            onChange={e => setDateFrom(e.target.value)}
            className="h-7 px-2 bg-card border border-input rounded-md text-[11.5px] text-foreground focus:outline-none focus:border-ring"
            aria-label="Vencimento inicial"
            title="Vencimento de (vazio = sem limite)"
          />
          <span className="text-muted-foreground text-[11px]" aria-hidden>–</span>
          <input
            type="date"
            value={dateTo}
            min={dateFrom || undefined}
            onChange={e => setDateTo(e.target.value)}
            className="h-7 px-2 bg-card border border-input rounded-md text-[11.5px] text-foreground focus:outline-none focus:border-ring"
            aria-label="Vencimento final"
            title="Vencimento até (vazio = sem limite)"
          />
          {(dateFrom || dateTo) && (
            <button
              type="button"
              onClick={() => { setDateFrom(''); setDateTo(''); }}
              className="h-7 w-7 grid place-items-center text-muted-foreground hover:text-foreground"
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

        <Inline gap={1} align="center">
          <div className="text-[11px] uppercase tracking-widest font-medium text-muted-foreground mr-1" id="cob-filtro-origem">Origem</div>
          <Segmented aria-labelledby="cob-filtro-origem" className="[&>button]:px-2.5!" value={origemFilter} onValueChange={setOrigemFilterLs}
            options={[
              { value: 'all',     label: 'Todas' },
              { value: 'sale',    label: 'Venda' },
              { value: 'invoice', label: 'Recorrente' },
              ...(isSaasBusiness ? [{ value: 'subscription_license', label: 'SaaS Oimpresso' }] : []),
            ]} />
        </Inline>
      </div>

      {/* TABELA */}
      <div className="px-4 md:px-6 pb-6 flex-1 md:overflow-auto" data-contract="cob-lista">
        <Deferred data="cobrancas" fallback={<TableSkeleton />}>
          <div className="bg-card border border-border rounded-md overflow-hidden">
            {/* Abaixo de 768px a tabela vira lista de cartões: a mesma <tr>, com as colunas reordenadas por
                CSS — a ordem dos <td> não muda, e é dela que os testes de navegador leem. */}
            <table className="w-full text-[12.5px] tabular-nums max-md:block">
              <thead className="max-md:hidden">
                <tr className="text-[11px] uppercase tracking-widest text-muted-foreground border-b border-border bg-muted/60">
                  <th className="pl-5 pr-2 py-2 text-left font-medium w-[100px]">Vencimento</th>
                  <th className="px-2 py-2 text-left font-medium">Pagador / Origem</th>
                  <th className="px-2 py-2 text-left font-medium w-[110px] whitespace-nowrap">Tipo · Gateway</th>
                  <th className="px-2 py-2 text-left font-medium w-[180px]">Conta destino</th>
                  <th className="px-2 py-2 text-left font-medium w-[120px]">Nosso nº</th>
                  <th className="px-2 py-2 text-right font-medium w-[110px]">Valor</th>
                  <th className="px-2 py-2 text-left font-medium w-[110px]">Status</th>
                  <th className="pl-2 pr-5 py-2 text-right font-medium w-[100px]"></th>
                </tr>
              </thead>
              <tbody className="max-md:block">
                {filtered.length === 0 && (
                  <EmptyRow
                    setNovaOpen={() => setNovaOpen(true)}
                    cause={(cobrancas ?? []).length === 0 ? 'vazio' : gatewayFilter !== 'all' ? 'gateway' : 'filter'}
                    limpar={filtrosAtivos ? limparFiltros : undefined}
                  />
                )}
                {filtered.map((c, idx) => {
                  const acct = accounts.find(a => a.id === c.account_id);
                  const overdue = c.vencimento < today && c.status === 'emitida';
                  const isFocus = idx === focusIdx;
                  return (
                    <tr key={c.id} onClick={() => setDrawer(c)} tabIndex={0}
                      onKeyDown={e => { if (e.target === e.currentTarget && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); setDrawer(c); } }}
                      className={cn(
                      'border-b border-border hover:bg-muted/60 cursor-pointer outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring max-md:grid max-md:grid-cols-[minmax(0,1fr)_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3',
                      isFocus && 'bg-primary/5 ring-1 ring-inset ring-primary/30',
                    )}>
                      <td className="pl-5 pr-2 py-2.5 text-foreground max-md:order-3 max-md:p-0">
                        <div className="font-medium">{fmtDate(c.vencimento)}</div>
                        <div className={cn('text-[11px]', overdue ? 'text-destructive-fg' : 'text-muted-foreground')}>
                          {overdue
                            ? `${Math.round((new Date(today).getTime() - new Date(c.vencimento).getTime()) / 86400000)}d atraso`
                            : fmtDateRel(c.vencimento, today)}
                        </div>
                      </td>
                      <td className="px-2 py-2.5 max-md:order-1 max-md:min-w-0 max-md:p-0">
                        <div className="font-medium text-foreground truncate max-w-[300px]">{c.contato}</div>
                        <Inline wrap gap={1} className="mt-0.5">
                          {c.contato_doc && <span className="text-[11px] text-muted-foreground font-mono">{piiMask(c.contato_doc)}</span>}
                          {c.contato_doc && c.origem_type && ORIGENS[c.origem_type as OrigemType] && <span className="text-muted-foreground text-[11px]" aria-hidden="true">·</span>}
                          {c.origem_type && <OrigemChip tipo={c.origem_type as OrigemType} label={c.origem_label?.replace(/^[^·]+·\s*/, '') || ORIGENS[c.origem_type as OrigemType]?.label} />}
                        </Inline>
                      </td>
                      <td className="px-2 py-2.5 max-md:order-5 max-md:p-0"><GatewayTipoChip gateway={c.gateway} tipo={c.tipo} /></td>
                      <td className="px-2 py-2.5 text-muted-foreground max-md:hidden">
                        <div className="text-[11.5px] truncate">{acct?.name || <span className="text-muted-foreground">—</span>}</div>
                        {acct?.banco && <div className="text-[11px] text-muted-foreground">{acct.banco}{acct.agencia ? ` · Ag ${acct.agencia}` : ''}</div>}
                      </td>
                      <td className="px-2 py-2.5 font-mono text-[11px] text-muted-foreground truncate max-md:hidden">
                        {c.nosso_numero || (
                          c.tipo === 'pix_recv' ? <span className="text-muted-foreground">mandato #{c.id}</span>
                            : c.tipo?.startsWith('pix') ? <span className="text-muted-foreground">cob_{c.id}</span>
                            : <span className="text-muted-foreground">—</span>
                        )}
                      </td>
                      <td className="px-2 py-2.5 text-right font-semibold tabular-nums max-md:order-2 max-md:p-0">{brlNoSign(c.valor)}</td>
                      <td className="px-2 py-2.5 max-md:order-4 max-md:justify-self-end max-md:p-0">
                        <CobrancaStatusBadge status={c.status} />
                        {c.tipo === 'pix_recv' && c.status === 'emitida' && (
                          <div className="text-[11px] text-primary mt-0.5">mandato ativo</div>
                        )}
                      </td>
                      <td className="pl-2 pr-5 py-2.5 text-right max-md:hidden" onClick={e => e.stopPropagation()}>
                        <div className="pg-row-actions inline-flex items-center gap-0.5">
                          {/* UC-COB-18: copia o que o cliente usa para PAGAR — linha digitável do
                              boleto ou Pix copia e cola. Antes era "Copiar identificador" e copiava
                              o nosso número, que não serve para pagar. Sem código, sem botão. */}
                          {(() => {
                            const acao = acaoCopiar(c);
                            return acao ? (
                              <Button
                                variant="ghost"
                                size="icon-xs"
                                title={acao.rotulo}
                                aria-label={acao.rotulo}
                                onClick={() => copiar(acao.valor, acao.aviso)}
                              >
                                <Copy />
                              </Button>
                            ) : null;
                          })()}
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

      {drawer && <DrawerCobranca cob={drawer} accounts={accounts} today={today} podeCancelarNoBanco={podeCancelarNoBanco} onClose={() => setDrawer(null)} />}
      {novaOpen && <SheetNovaCobranca accounts={accounts} onClose={() => setNovaOpen(false)} />}
      {remessaOpen && <SheetRemessaRetorno gateways={gateways as unknown as CredencialGateway[]} onClose={() => setRemessaOpen(false)} />}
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
    <div className="bg-card border border-border rounded-md overflow-hidden">
      {Array.from({ length: 8 }).map((_, i) => (
        <div key={i} className="h-10 border-b border-border last:border-b-0 px-4 flex items-center gap-3">
          <div className="w-[100px] h-3 pg-skel" />
          <div className="flex-1 h-3 pg-skel" />
          <div className="w-[80px] h-3 pg-skel" />
          <div className="w-[100px] h-3 pg-skel" />
        </div>
      ))}
    </div>
  );
}

function EmptyRow({ setNovaOpen, cause, limpar }: {
  setNovaOpen: () => void;
  cause: 'vazio' | 'gateway' | 'filter';
  limpar?: () => void;
}) {
  const texto = {
    vazio:   { titulo: 'Nenhuma cobrança ainda', desc: 'Emita a primeira cobrança: boleto, PIX ou cartão, ligada a uma venda ou recorrência.' },
    gateway: { titulo: 'Nenhuma cobrança neste gateway', desc: 'Talvez este gateway não tenha credencial ativa. Confira a configuração ou limpe o filtro.' },
    filter:  { titulo: 'Nenhuma cobrança com esses filtros', desc: 'Limpe os filtros para ver todas as cobranças, ou crie uma nova.' },
  }[cause];
  return (
    <tr className="max-md:block">
      <td colSpan={8} className="max-md:block">
        <EmptyState
          icon={cause === 'vazio' ? 'receipt' : 'search-x'}
          variant={cause === 'vazio' ? 'default' : 'search'}
          title={texto.titulo}
          description={texto.desc}
          action={(
            <Inline wrap gap={2} justify="center">
              {limpar && (
                <Button variant="outline" size="sm" onClick={limpar}><FilterX />Limpar filtros</Button>
              )}
              {cause === 'gateway' && (
                <Button variant="outline" size="sm" className="text-[12.5px]" onClick={() => router.visit('/settings/payment-gateways')}>
                  <Settings />Configurar gateway
                </Button>
              )}
              <Button size="sm" onClick={setNovaOpen}><Plus />Nova cobrança</Button>
            </Inline>
          )}
        />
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
