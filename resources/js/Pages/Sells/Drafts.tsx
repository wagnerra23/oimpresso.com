// Wave 1 W1-A — MWART /sells/drafts (Rascunhos).
// Refs: ADR 0104, ADR 0149 (pattern reuse Sells/Index), ADR 0110 (Cockpit V2), ADR 0143 FSM, ADR 0093.
//
// Lista compacta de rascunhos (status=draft, sub_status NULL).
// Reusa SaleSheet drawer do Index pra ver detalhe/finalizar.
//
// US-SELL-DRAFTS-COWORK — Onda Cowork Sells/Drafts (2026-05-18).
// Visual reusa família Sells/Index (.sells-cowork) + extensões mínimas
// específicas (.sells-cowork-drafts) — badge "Rascunho", chip idade,
// botão "Continuar venda". Espelha pattern PR #1049 Sells/Quotations.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { FileText, Plus, Printer, Search, Trash2 } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import AbasVendas from './_components/AbasVendas';
import {
  CabecalhoOrdenavel,
  ContagemLista,
  DicaAtalhos,
  ErroAoCarregar,
  TabelaCarregando,
} from './_components/ListaSimplesApoio';
import { CLASSE_LINHA_FOCAVEL, useAtalhosLista, useOrdenacao } from './_components/listaSimplesHooks';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { Grid, Inline } from '@/Components/layout';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import BotaoAcoesLinha from './_components/BotaoAcoesLinha';

interface DraftRow {
  id: number;
  transaction_date: string;
  invoice_no: string;
  customer_name: string | null;
  business_location: string;
  total_items: number;
  total_quantity: number;
  added_by: string | null;
  /** Total gravado do rascunho (`transactions.final_total`, decimal cru do MySQL). */
  final_total: number;
}

export interface SellsDraftsPageProps {
  kpis: { total: number };
  filters: {
    businessLocations: Record<number, string>;
    customers?: Record<number, string>;  // deferred
    salesRepresentative: Record<number, string>;
  };
  /** `delete` = `draft.delete` (P-076 — Excluir no menu Ações da linha). */
  permissions: { view_all: boolean; view_own: boolean; delete?: boolean };
  urls: { datatable: string; back: string };
}

// O endpoint manda a quantidade já formatada em pt-BR (`format_quantity` → "1,0000"), e
// `Number("1,0000")` dava NaN na coluna Itens. Ponto é milhar, vírgula é decimal.
function quantidadePtBR(v: unknown): number {
  if (typeof v === 'number') return v;
  const n = Number(String(v ?? '').replace(/\./g, '').replace(',', '.'));
  return Number.isFinite(n) ? n : 0;
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

// `final_total` chega como decimal do MySQL ("389.7000") — ponto é decimal aqui, não milhar.
function valorDoBanco(v: unknown): number {
  const n = typeof v === 'number' ? v : Number(String(v ?? ''));
  return Number.isFinite(n) ? n : 0;
}

function formatDateTime(input: string): string {
  if (!input) return '';
  const d = new Date(input);
  if (Number.isNaN(d.getTime())) return input;
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
  }).format(d);
}

// Idade do rascunho em dias (sinal de abandono — quanto mais velho, mais quente).
// fresh: 0-2d · aging: 3-7d · stale: 8d+
function draftAgeDays(input: string): number | null {
  if (!input) return null;
  const d = new Date(input);
  if (Number.isNaN(d.getTime())) return null;
  const diffMs = Date.now() - d.getTime();
  return Math.max(0, Math.floor(diffMs / (1000 * 60 * 60 * 24)));
}

function draftAgeTone(days: number | null): 'fresh' | 'aging' | 'stale' {
  if (days === null || days <= 2) return 'fresh';
  if (days <= 7) return 'aging';
  return 'stale';
}

function draftAgeLabel(days: number | null): string {
  if (days === null) return '—';
  if (days === 0) return 'hoje';
  if (days === 1) return '1 dia';
  return `${days} dias`;
}

export default function SellsDrafts(props: SellsDraftsPageProps) {
  const { kpis, urls, permissions, filters } = props;
  const podeExcluir = Boolean(permissions?.delete);
  const [rows, setRows] = useState<DraftRow[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [search, setSearch] = useState<string>('');
  // Filtro de local (a prop já vinha do servidor e não era exposta). Sentinela '__todos__'
  // porque o Radix Select não aceita value vazio (§5 2026-06-29).
  const [local, setLocal] = useState<string>('__todos__');
  // PT-01 estado 6: falha de carga é erro com "tentar de novo", nunca "nenhum rascunho".
  const [erro, setErro] = useState<string | null>(null);
  const buscaRef = useRef<HTMLInputElement>(null);
  const corpoRef = useRef<HTMLTableSectionElement>(null);
  // P-076 — rascunho escolhido no menu Ações para excluir (abre a confirmação).
  const [aExcluir, setAExcluir] = useState<DraftRow | null>(null);
  const [excluindo, setExcluindo] = useState<boolean>(false);

  // Fetch DataTables endpoint AJAX legacy (preservado back-compat).
  const fetchDrafts = useCallback(async () => {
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
      // DataTables retorna {data: [...], recordsTotal, ...}
      const items: DraftRow[] = (json.data ?? []).map((r: Record<string, unknown>) => ({
        id: Number(r.id ?? r.DT_RowId ?? 0),
        transaction_date: String(r.transaction_date ?? ''),
        invoice_no: String(r.invoice_no ?? ''),
        customer_name: r.name ? String(r.name) : null,
        business_location: String(r.business_location ?? ''),
        total_items: quantidadePtBR(r.total_items),
        total_quantity: quantidadePtBR(r.total_quantity),
        added_by: r.added_by ? String(r.added_by) : null,
        final_total: valorDoBanco(r.final_total),
      }));
      setRows(items);
    } catch {
      setRows([]);
      const msg = 'Não foi possível carregar os rascunhos. Confira a conexão e tente de novo.';
      setErro(msg);
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  }, [urls.datatable]);

  useEffect(() => {
    fetchDrafts();
  }, [fetchDrafts]);

  // Atalho N pra criar venda nova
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

  const imprimir = async (r: DraftRow) => {
    try {
      await printSaleReceipt({ printUrl: `/sells/${r.id}/print`, invoiceNo: r.invoice_no });
    } catch (e) {
      toast.error(`Não foi possível imprimir o rascunho ${r.invoice_no}: ${(e as Error).message}`);
    }
  };

  // Mesmo endpoint da pílula Rascunhos de /sells: DELETE /sells/{id}
  // (SellController@destroy). Responde 200 com {success:false} quando recusa.
  const confirmarExclusao = async () => {
    if (!aExcluir) return;
    const r = aExcluir;
    setExcluindo(true);
    try {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const res = await fetch(`/sells/${r.id}`, {
        method: 'DELETE',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf,
        },
        credentials: 'same-origin',
      });
      const json = await res.json().catch(() => null);
      if (!res.ok || !json?.success) {
        toast.error(json?.msg ?? `Não foi possível excluir o rascunho ${r.invoice_no}.`);
        return;
      }
      toast.success(`Rascunho ${r.invoice_no} excluído.`);
      setAExcluir(null);
      // Lista e total vêm do servidor de novo — o total do topo não é contado no navegador.
      await fetchDrafts();
      router.reload({ only: ['kpis'] });
    } catch (e) {
      toast.error(`Erro ao excluir: ${(e as Error).message}`);
    } finally {
      setExcluindo(false);
    }
  };

  /* UC-V442: o rascunho abre na Venda V3, que tem desconto (inclusive em R$ por item) e recebe o
     pagamento ao transformar em venda — a ROTA LIVRE usa o rascunho como condicional. O que a V3
     ainda não edita (combo, subunidade, modificador) a própria rota manda para o editor atual. */
  const abrirRascunho = useCallback((id: string) => router.visit(`/sells/${id}/edit-v3`), []);
  useAtalhosLista({ busca: buscaRef, tabela: corpoRef, onAbrir: abrirRascunho });

  const locais = Object.values(filters?.businessLocations ?? {}).filter(Boolean);
  const porLocal = local === '__todos__' ? rows : rows.filter((r) => r.business_location === local);
  const filteredRows = search.trim()
    ? porLocal.filter(
        (r) =>
          r.invoice_no.toLowerCase().includes(search.toLowerCase()) ||
          (r.customer_name ?? '').toLowerCase().includes(search.toLowerCase()),
      )
    : porLocal;
  const filtrando = Boolean(search.trim()) || local !== '__todos__';

  const { ordenadas, ordem, alternar } = useOrdenacao(filteredRows, {
    data: (r) => r.transaction_date,
    numero: (r) => r.invoice_no,
    cliente: (r) => r.customer_name ?? '',
    local: (r) => r.business_location,
    itens: (r) => r.total_items,
    valor: (r) => r.final_total,
  });

  return (
    <>
      <Head title="Rascunhos de venda" />

      {/* US-SELL-DRAFTS-COWORK — wrapper duplo: família .sells-cowork (tokens canon)
          + extensão .sells-cowork-drafts (badge/idade/CTA-continuar específicos). */}
      <div className="sells-cowork sells-cowork-drafts">
        {/* Header — cabeçalho canônico + abas do módulo (protótipo venda-blade.jsx) */}
        <div data-contract="header">
          <PageHeader
            title="Rascunhos"
            subtitle={
              <>
                <span className="vd-draft-badge" aria-label="Status rascunho">
                  Rascunho
                </span>{' '}
                Vendas salvas como rascunho — finalizar depois.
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
            below={<AbasVendas ativa="rascunhos" />}
          />
        </div>

        <div className="px-6 py-6 space-y-6">

        {/* KPI */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <KpiCard
            label="Total rascunhos"
            value={kpis.total}
            icon="file-text"
            tone="default"
          />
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
            aria-label="Buscar rascunho por número ou cliente"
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
        {locais.length > 1 && (
          <Select value={local} onValueChange={setLocal}>
            <SelectTrigger className="w-56" aria-label="Filtrar por local">
              <SelectValue placeholder="Todos os locais" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__todos__">Todos os locais</SelectItem>
              {locais.map((nome) => (
                <SafeSelectItem key={nome} value={nome}>
                  {nome}
                </SafeSelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        {!loading && !erro && (
          <ContagemLista mostrando={filteredRows.length} total={rows.length} singular="rascunho" plural="rascunhos" />
        )}
        <DicaAtalhos />
        </Inline>

        {/* Tabela */}
        <section className="rounded-lg border border-border bg-card overflow-hidden">
          {loading ? (
            <TabelaCarregando rotulo="Carregando rascunhos…" colunas={8} />
          ) : erro ? (
            <ErroAoCarregar mensagem={erro} onTentarDeNovo={fetchDrafts} />
          ) : filteredRows.length === 0 ? (
            <EmptyState
              icon="file-text"
              title={filtrando ? 'Nenhum rascunho encontrado' : 'Nenhum rascunho'}
              description={
                filtrando
                  ? 'Nada com esse filtro. Busque pelo número ou pelo cliente, ou volte para todos os locais.'
                  : 'Comece uma venda nova — pode salvar como rascunho a qualquer momento.'
              }
              action={
                filtrando ? (
                  <Button
                    variant="outline"
                    onClick={() => {
                      setSearch('');
                      setLocal('__todos__');
                    }}
                  >
                    Limpar filtros
                  </Button>
                ) : (
                  <Button asChild>
                    <Link href="/sells/create">
                      <Plus className="h-4 w-4 mr-2" />
                      Nova venda
                    </Link>
                  </Button>
                )
              }
            />
          ) : (
            <table className="w-full text-sm">
              <caption className="sr-only">Rascunhos de venda — Enter na linha continua a venda</caption>
              <thead className="bg-[var(--bg-2)] text-xs text-muted-foreground uppercase tracking-wide">
                <tr className="border-b border-border">
                  <CabecalhoOrdenavel rotulo="Data" chave="data" ordem={ordem} onOrdenar={alternar} className="px-5" />
                  <th scope="col" className="text-left px-3 py-2 font-medium">Idade</th>
                  <CabecalhoOrdenavel rotulo="Nº rascunho" chave="numero" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <CabecalhoOrdenavel rotulo="Cliente" chave="cliente" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <CabecalhoOrdenavel rotulo="Local" chave="local" ordem={ordem} onOrdenar={alternar} className="px-3" />
                  <CabecalhoOrdenavel rotulo="Itens" chave="itens" ordem={ordem} onOrdenar={alternar} alinhar="right" className="px-3" />
                  <CabecalhoOrdenavel rotulo="Valor" chave="valor" ordem={ordem} onOrdenar={alternar} alinhar="right" className="px-3" />
                  <th scope="col" className="text-right px-5 py-2 font-medium">Ações</th>
                </tr>
              </thead>
              <tbody ref={corpoRef}>
                {ordenadas.map((r, idx) => {
                  const ageDays = draftAgeDays(r.transaction_date);
                  const ageTone = draftAgeTone(ageDays);
                  return (
                    <tr
                      key={r.id}
                      tabIndex={0}
                      data-linha={r.id}
                      aria-label={`Rascunho ${r.invoice_no}${r.customer_name ? `, ${r.customer_name}` : ''}`}
                      className={`border-b border-border last:border-0 ${idx % 2 === 1 ? 'bg-muted/20' : ''} ${CLASSE_LINHA_FOCAVEL}`}
                    >
                      <td className="px-5 py-3 tabular-nums">{formatDateTime(r.transaction_date)}</td>
                      <td className="px-3 py-3">
                        <span
                          className={`vd-draft-age ${ageTone}`}
                          aria-label={`Idade do rascunho: ${draftAgeLabel(ageDays)}`}
                        >
                          {draftAgeLabel(ageDays)}
                        </span>
                      </td>
                      <td className="px-3 py-3 font-mono text-xs">{r.invoice_no}</td>
                      <td className="px-3 py-3">{r.customer_name ?? '—'}</td>
                      <td className="px-3 py-3 text-muted-foreground">{r.business_location}</td>
                      <td className="px-3 py-3 text-right tabular-nums">{r.total_items}</td>
                      <td className="px-3 py-3 text-right tabular-nums">{BRL.format(r.final_total)}</td>
                      <td className="px-5 py-3 text-right">
                        <div className="inline-flex items-center justify-end gap-1.5">
                          <Link
                            href={`/sells/${r.id}/edit-v3`}
                            className="vd-draft-continue-btn"
                            aria-label={`Continuar venda ${r.invoice_no}`}
                          >
                            <FileText className="h-3 w-3" />
                            Continuar venda
                          </Link>
                          {/* P-076 — menu Ações (aprovado por [M] 2026-11-10): Imprimir · Excluir. */}
                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <BotaoAcoesLinha aria-label={`Ações do rascunho ${r.invoice_no}`} />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-64">
                              <DropdownMenuItem onSelect={() => imprimir(r)}>
                                <Printer className="h-4 w-4" />
                                Imprimir rascunho
                              </DropdownMenuItem>
                              <DropdownMenuSeparator />
                              {podeExcluir ? (
                                <DropdownMenuItem variant="destructive" onSelect={() => setAExcluir(r)}>
                                  <Trash2 className="h-4 w-4 mr-2" />
                                  Excluir rascunho
                                </DropdownMenuItem>
                              ) : (
                                <DropdownMenuItem disabled className="flex-col items-start gap-0.5">
                                  <span className="inline-flex items-center">
                                    <Trash2 className="h-4 w-4 mr-2" />
                                    Excluir rascunho
                                  </span>
                                  <span className="text-xs text-muted-foreground">
                                    Seu perfil não tem permissão para excluir rascunho. Peça ao administrador.
                                  </span>
                                </DropdownMenuItem>
                              )}
                            </DropdownMenuContent>
                          </DropdownMenu>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          )}
        </section>

        {/* P-076 — confirmação de exclusão: cliente, itens e valor, sem volta. */}
        <AlertDialog
          open={aExcluir !== null}
          onOpenChange={(aberto) => {
            if (!aberto && !excluindo) setAExcluir(null);
          }}
        >
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Excluir rascunho {aExcluir?.invoice_no}</AlertDialogTitle>
              <AlertDialogDescription>
                O rascunho será apagado. Não dá para desfazer.
              </AlertDialogDescription>
            </AlertDialogHeader>
            {aExcluir && (
              <Grid asChild gap={2} className="grid-cols-[auto_1fr] gap-x-4 rounded-md bg-muted/40 px-3 py-2.5 text-sm">
                <dl>
                  <dt className="text-muted-foreground">Cliente</dt>
                  <dd>{aExcluir.customer_name ?? '—'}</dd>
                  <dt className="text-muted-foreground">Itens</dt>
                  <dd className="tabular-nums">
                    {aExcluir.total_items} {aExcluir.total_items === 1 ? 'item' : 'itens'}
                  </dd>
                  <dt className="text-muted-foreground">Valor</dt>
                  <dd className="tabular-nums">{BRL.format(aExcluir.final_total)}</dd>
                </dl>
              </Grid>
            )}
            <AlertDialogFooter>
              <AlertDialogCancel disabled={excluindo}>Cancelar</AlertDialogCancel>
              <Button variant="destructive" onClick={confirmarExclusao} disabled={excluindo}>
                {excluindo ? 'Excluindo…' : 'Excluir rascunho'}
              </Button>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>

        {/* Deferred customers — pre-load dropdown grande pra filtros futuros */}
        <Deferred data="customers" fallback={null}>
          {/* customers props.filters.customers carregado pra autocomplete futuro */}
          <></>
        </Deferred>
        </div>
      </div>
    </>
  );
}

SellsDrafts.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
