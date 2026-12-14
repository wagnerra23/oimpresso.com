// Wave 1 W1-A — MWART /sells/subscriptions (Assinaturas).
// US-SELL-SUBSCRIPTIONS-COWORK marker — Onda Cowork Sells/Subscriptions (visual reuse família Index).
// Refs: ADR 0104, ADR 0149 (pattern reuse Sells/Index), ADR 0110, ADR 0143 (FSM), ADR 0093.
//
// Vendas recorrentes (status=final + is_recurring=1) com start/stop toggle inline.
//
// Visual: wrapper outer reusa família .sells-cowork (tokens canon + filtros + paginação)
// e adiciona .sells-cowork-subscriptions (extensões mínimas: badge Assinatura, chip
// frequência, chip próxima fatura, status badge ativa/pausada). Sem mudar Controller /
// props / funcionalidade.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Pause, Play, Plus, Search } from 'lucide-react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import AbasVendas from './_components/AbasVendas';
import { Inline } from '@/Components/layout';
import {
  CabecalhoOrdenavel,
  ContagemLista,
  DicaAtalhos,
  ErroAoCarregar,
  TabelaCarregando,
} from './_components/ListaSimplesApoio';
import { CLASSE_LINHA_FOCAVEL, useAtalhosLista, useOrdenacao } from './_components/listaSimplesHooks';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import { fmtDataBr } from '@/Lib/datetime-br';

interface SubscriptionRow {
  id: number;
  /** Texto que o servidor já formatou no padrão de data do business (ex.: "02/06/2025"). */
  transaction_date: string;
  /** A mesma data em "aaaa-mm-dd" (`transaction_date_iso`) — base da exibição e da ordenação. */
  transaction_date_iso: string | null;
  invoice_no: string;
  subscription_no: string | null;
  customer_name: string | null;
  business_location: string;
  recur_stopped_on: string | null;
  /** `null` quando o servidor não mandou um número. */
  recur_interval: number | null;
  recur_interval_type: 'days' | 'months' | 'years' | string;
  recur_repetitions: number | null;
  invoices_count: number;
  last_generated: string | null;
  upcoming_invoice: string | null;
}

export interface SellsSubscriptionsPageProps {
  kpis: { total: number; active: number; stopped: number };
  filters: { customers?: Record<number, string> };
  permissions: { update: boolean; delete: boolean };
  urls: { datatable: string; toggle: string; back: string };
}

/**
 * Data de início sem `new Date()`: o texto do servidor vem no formato do business (d/m/Y), que
 * o navegador lê como m/d/Y — "02/06/2025" virava 6 de fevereiro e aparecia "06/02/25". Com a
 * data ISO, formata por string; sem ela, mostra o texto do servidor como veio.
 */
function dataInicio(r: Pick<SubscriptionRow, 'transaction_date' | 'transaction_date_iso'>): string {
  if (r.transaction_date_iso) return fmtDataBr(r.transaction_date_iso);
  return r.transaction_date || '—';
}

/** Número do intervalo: o `recur_interval_num` cru ou o número no começo do texto ("1Mês"). */
function numeroDoIntervalo(cru: unknown, texto: unknown): number | null {
  if (typeof cru === 'number' && Number.isFinite(cru)) return cru;
  const n = Number.parseInt(String(texto ?? ''), 10);
  return Number.isFinite(n) ? n : null;
}

function intervalLabel(value: number | null, type: string): string {
  const labels: Record<string, [string, string]> = {
    days: ['dia', 'dias'],
    months: ['mês', 'meses'],
    years: ['ano', 'anos'],
  };
  const rotulos = labels[type];
  if (value === null || !rotulos) return '—';
  return `${value} ${value === 1 ? rotulos[0] : rotulos[1]}`;
}

export default function SellsSubscriptions(props: SellsSubscriptionsPageProps) {
  const { kpis, urls, permissions } = props;
  const [rows, setRows] = useState<SubscriptionRow[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [search, setSearch] = useState<string>('');
  const [togglingId, setTogglingId] = useState<number | null>(null);
  // Pausar para a cobrança recorrente do cliente: pede confirmação (retomar não pede).
  const [aPausar, setAPausar] = useState<SubscriptionRow | null>(null);
  // PT-01 estado 6: falha de carga é erro com "tentar de novo", nunca "nenhuma assinatura".
  const [erro, setErro] = useState<string | null>(null);
  const buscaRef = useRef<HTMLInputElement>(null);
  const corpoRef = useRef<HTMLTableSectionElement>(null);

  const fetchSubscriptions = useCallback(async () => {
    setLoading(true);
    setErro(null);
    try {
      const res = await fetch(urls.datatable, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
      });
      if (!res.ok) throw new Error('Falha ao carregar');
      const json = await res.json();
      const items: SubscriptionRow[] = (json.data ?? []).map((r: Record<string, unknown>) => ({
        id: Number(r.id ?? r.DT_RowId ?? 0),
        transaction_date: String(r.transaction_date ?? ''),
        transaction_date_iso: typeof r.transaction_date_iso === 'string' ? r.transaction_date_iso : null,
        invoice_no: String(r.invoice_no ?? ''),
        subscription_no: r.subscription_no ? String(r.subscription_no) : null,
        customer_name: r.name ? String(r.name) : null,
        business_location: String(r.business_location ?? ''),
        recur_stopped_on: r.recur_stopped_on ? String(r.recur_stopped_on) : null,
        recur_interval: numeroDoIntervalo(r.recur_interval_num, r.recur_interval),
        recur_interval_type: String(r.recur_interval_type ?? 'months'),
        recur_repetitions: r.recur_repetitions != null ? Number(r.recur_repetitions) : null,
        invoices_count: 0,  // backend retorna como subscription_invoices HTML — não usar count exato aqui
        last_generated: null,
        // Pausada não tem próxima fatura: o servidor manda "" (não null).
        upcoming_invoice:
          typeof r.upcoming_invoice === 'string' && r.upcoming_invoice.trim() !== '' ? r.upcoming_invoice : null,
      }));
      setRows(items);
    } catch {
      setRows([]);
      const msg = 'Não foi possível carregar as assinaturas. Confira a conexão e tente de novo.';
      setErro(msg);
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  }, [urls.datatable]);

  useEffect(() => {
    fetchSubscriptions();
  }, [fetchSubscriptions]);

  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if (
        e.target instanceof HTMLInputElement ||
        e.target instanceof HTMLTextAreaElement
      ) {
        return;
      }
      if (e.key === 'n') {
        e.preventDefault();
        router.visit('/sells/create');
      }
      if (e.key === 'Escape') {
        e.preventDefault();
        router.visit(urls.back);
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [urls.back]);

  const toggleRecurring = async (id: number) => {
    if (!permissions.update || togglingId !== null) return;
    const alvo = rows.find((r) => r.id === id);
    const pausando = alvo ? !alvo.recur_stopped_on : true;
    const nome = alvo ? (alvo.subscription_no ?? alvo.invoice_no) : String(id);
    setTogglingId(id);
    try {
      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch(`${urls.toggle}/${id}`, {
        method: 'GET',  // controller toggleRecurringInvoices é GET legacy
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken,
        },
        credentials: 'same-origin',
      });
      const json = await res.json().catch(() => null);
      // O controller responde 200 com {success: 0} quando falha — status 200 sozinho não é sucesso.
      if (!res.ok || !json?.success) {
        toast.error(
          res.status === 403
            ? 'Seu perfil não tem permissão para pausar ou retomar assinatura. Peça ao administrador.'
            : `Não foi possível ${pausando ? 'pausar' : 'retomar'} a assinatura ${nome}. Tente de novo.`,
        );
        return;
      }
      toast.success(pausando ? `Assinatura ${nome} pausada.` : `Assinatura ${nome} retomada.`);
      await fetchSubscriptions();
      // Os KPIs ativas/pausadas vêm do servidor — recarrega só eles, como a lista de rascunhos.
      router.reload({ only: ['kpis'] });
    } catch {
      toast.error(`Erro de conexão ao ${pausando ? 'pausar' : 'retomar'} a assinatura ${nome}. Tente de novo.`);
    } finally {
      setTogglingId(null);
      setAPausar(null);
    }
  };

  const abrirAssinatura = useCallback((id: string) => router.visit(`/sells/${id}`), []);
  useAtalhosLista({ busca: buscaRef, tabela: corpoRef, onAbrir: abrirAssinatura });

  const filteredRows = search.trim()
    ? rows.filter(
        (r) =>
          r.invoice_no.toLowerCase().includes(search.toLowerCase()) ||
          (r.subscription_no ?? '').toLowerCase().includes(search.toLowerCase()) ||
          (r.customer_name ?? '').toLowerCase().includes(search.toLowerCase()),
      )
    : rows;

  const { ordenadas, ordem, alternar } = useOrdenacao(filteredRows, {
    data: (r) => r.transaction_date_iso ?? r.transaction_date,
    numero: (r) => r.subscription_no ?? r.invoice_no,
    cliente: (r) => r.customer_name ?? '',
    status: (r) => (r.recur_stopped_on ? 'pausada' : 'ativa'),
  });

  return (
    <>
      <Head title="Assinaturas" />

      <div className="sells-cowork sells-cowork-subscriptions">
        {/* Header — cabeçalho canônico + abas do módulo (protótipo venda-blade.jsx) */}
        <div data-contract="header">
          <PageHeader
            title="Assinaturas"
            subtitle={
              <>
                <span className="vd-sub-badge" aria-label="Tipo: Assinatura">Assinatura</span>{' '}
                Cobranças recorrentes — start/stop e acompanhar próxima fatura.
              </>
            }
            actions={
              <Button asChild>
                <Link href="/sells/create">
                  <Plus className="h-4 w-4 mr-2" />
                  Nova venda
                </Link>
              </Button>
            }
            below={<AbasVendas ativa="assinaturas" />}
          />
        </div>

        <div className="px-6 py-6 space-y-6">

        {/* KPIs */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <KpiCard label="Total" value={kpis.total} icon="repeat" tone="default" />
          <KpiCard label="Ativas" value={kpis.active} icon="play" tone="success" />
          <KpiCard label="Pausadas" value={kpis.stopped} icon="pause" tone="warning" />
        </div>

        {/* Search */}
        <Inline wrap gap={4} className="gap-y-2">
        <div className="relative w-full max-w-md">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          {/* variant=shadcn pra permitir pl-9 (ícone-prefix). Default cowork tem
              padding hardcoded `0 8px` que sobrepõe o pl-9 Tailwind — ícone fica
              em cima do texto. ADR UI-0015 default cowork 2026-05-27. */}
          <Input
            ref={buscaRef}
            variant="shadcn"
            type="search"
            aria-label="Buscar assinatura por número ou cliente"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Escape' && search) {
                e.stopPropagation();
                setSearch('');
              }
            }}
            placeholder="Buscar por nº ou cliente…  ( / )"
            className="pl-9"
          />
        </div>
        {!loading && !erro && (
          <ContagemLista mostrando={filteredRows.length} total={rows.length} singular="assinatura" plural="assinaturas" />
        )}
        <DicaAtalhos />
        </Inline>

        {/* Tabela */}
        <section className="rounded-lg border border-border bg-card overflow-hidden">
          {loading ? (
            <TabelaCarregando rotulo="Carregando assinaturas…" colunas={7} />
          ) : erro ? (
            <ErroAoCarregar mensagem={erro} onTentarDeNovo={fetchSubscriptions} />
          ) : filteredRows.length === 0 ? (
            <EmptyState
              icon="repeat"
              title={search ? 'Nenhuma assinatura encontrada' : 'Nenhuma assinatura ativa'}
              description={
                search
                  ? `Nada para "${search}". Busque pelo número da cobrança ou pelo nome do cliente.`
                  : 'Configure venda recorrente ao criar uma venda nova.'
              }
              action={
                search ? (
                  <Button variant="outline" onClick={() => setSearch('')}>
                    Limpar busca
                  </Button>
                ) : (
                  <Button asChild>
                    <Link href="/sells/create">
                      <Plus className="h-4 w-4 mr-2" />
                      Nova venda recorrente
                    </Link>
                  </Button>
                )
              }
            />
          ) : (
            <table className="w-full text-sm">
              <caption className="sr-only">Assinaturas — Enter na linha abre a venda recorrente</caption>
              <thead className="bg-[var(--bg-2)] text-xs text-muted-foreground uppercase tracking-wide">
                <tr className="border-b border-border">
                  <CabecalhoOrdenavel rotulo="Data início" chave="data" ordem={ordem} onOrdenar={alternar} className="px-5" />
                  <CabecalhoOrdenavel rotulo="Nº cobrança" chave="numero" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <CabecalhoOrdenavel rotulo="Cliente" chave="cliente" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <th scope="col" className="text-left px-3 py-2 font-medium">Intervalo</th>
                  <th scope="col" className="text-left px-3 py-2 font-medium">Próxima fatura</th>
                  <CabecalhoOrdenavel rotulo="Status" chave="status" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <th scope="col" className="text-right px-5 py-2 font-medium">Ações</th>
                </tr>
              </thead>
              <tbody ref={corpoRef}>
                {ordenadas.map((r, idx) => {
                  const isActive = !r.recur_stopped_on;
                  const numero = r.subscription_no ?? r.invoice_no;
                  return (
                    <tr
                      key={r.id}
                      tabIndex={0}
                      data-linha={r.id}
                      aria-label={`Assinatura ${numero}${r.customer_name ? `, ${r.customer_name}` : ''}, ${isActive ? 'ativa' : 'pausada'}`}
                      className={`border-b border-border last:border-0 ${idx % 2 === 1 ? 'bg-muted/20' : ''} ${CLASSE_LINHA_FOCAVEL}`}
                    >
                      <td className="px-5 py-3 tabular-nums">{dataInicio(r)}</td>
                      <td className="px-3 py-3 font-mono text-xs">
                        {r.subscription_no ?? r.invoice_no}
                      </td>
                      <td className="px-3 py-3">{r.customer_name ?? '—'}</td>
                      <td className="px-3 py-3">
                        <span className="vd-sub-freq" aria-label="Frequência de cobrança">
                          {intervalLabel(r.recur_interval, r.recur_interval_type)}
                        </span>
                      </td>
                      <td className="px-3 py-3">
                        {/* Sem data, sem chip: a classe `empty` que marcava esse caso é a do estado
                            vazio da página (`.cockpit .empty`, 40px de respiro) e virava um bloco. */}
                        {r.upcoming_invoice ? (
                          <span className="vd-sub-next" aria-label="Próxima fatura">
                            {r.upcoming_invoice}
                          </span>
                        ) : (
                          <span className="text-muted-foreground" aria-label="Sem próxima fatura">
                            —
                          </span>
                        )}
                      </td>
                      <td className="px-3 py-3">
                        {isActive ? (
                          <span className="vd-sub-status active">
                            <Play className="h-3 w-3" />
                            Ativa
                          </span>
                        ) : (
                          <span className="vd-sub-status paused">
                            <Pause className="h-3 w-3" />
                            Pausada
                          </span>
                        )}
                      </td>
                      <td className="px-5 py-3 text-right">
                        {permissions.update && (
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => (isActive ? setAPausar(r) : toggleRecurring(r.id))}
                            disabled={togglingId === r.id}
                            aria-label={`${isActive ? 'Pausar' : 'Retomar'} assinatura ${numero}`}
                          >
                            {togglingId === r.id ? (
                              isActive ? 'Pausando…' : 'Retomando…'
                            ) : isActive ? (
                              <>
                                <Pause className="h-3 w-3 mr-1" />
                                Pausar
                              </>
                            ) : (
                              <>
                                <Play className="h-3 w-3 mr-1" />
                                Retomar
                              </>
                            )}
                          </Button>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          )}
        </section>

        <AlertDialog
          open={aPausar !== null}
          onOpenChange={(aberto) => {
            if (!aberto && togglingId === null) setAPausar(null);
          }}
        >
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>
                Pausar a assinatura {aPausar ? (aPausar.subscription_no ?? aPausar.invoice_no) : ''}?
              </AlertDialogTitle>
              <AlertDialogDescription>
                {aPausar?.customer_name ? `${aPausar.customer_name} deixa` : 'O cliente deixa'} de receber
                novas faturas até você retomar. As faturas já geradas não mudam.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel disabled={togglingId !== null}>Cancelar</AlertDialogCancel>
              <Button onClick={() => aPausar && toggleRecurring(aPausar.id)} disabled={togglingId !== null}>
                {togglingId !== null ? 'Pausando…' : 'Pausar assinatura'}
              </Button>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>

        <Deferred data="customers" fallback={null}>
          <></>
        </Deferred>
        </div>
      </div>
    </>
  );
}

SellsSubscriptions.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
