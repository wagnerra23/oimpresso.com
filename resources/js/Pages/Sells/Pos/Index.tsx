// Lista de POS (/pos) — playbook venda-menu, thread 01. MWART: RUNBOOK-pos.md (ADR 0104).
// Fonte de design: prototipo-ui/cowork/Wagner/venda-blade.jsx `TelaPos`; alvo medido em
// governance/design/targets/vendas--pos--index.secoes.json (header · tabs · filtros · lista ·
// toolbar · rodape). Charter e casos ao lado (UC-POS-01..13).
//
// Linhas e totais vêm de GET /sells-list-json?is_direct_sale=0 (SellController@inertiaList).
// O rodapé usa `totals` do servidor (filtro inteiro) — nada de valor é somado aqui.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Ban, Download, Eye, FileDown, FileText, Link2, Pencil, Plus, Printer, Search, Trash2, Truck, Undo2, Wallet } from 'lucide-react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import AbasVendas from '../_components/AbasVendas';
import StatusBadge from '@/Components/shared/StatusBadge';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Grid, Inline, Stack } from '@/Components/layout';
import { useAtalhoBusca } from '@/Hooks/useAtalhoBusca';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { fmtDataBr } from '@/Lib/datetime-br';
import { baixarPlanilha } from '@/Lib/planilha';
import { printSaleReceipt, type PrintSaleMode } from '@/Lib/printSaleReceipt';
import SaleSheet from '../_components/SaleSheet';
import BotaoAcoesLinha from '../_components/BotaoAcoesLinha';
import { FiltroPeriodo, FiltroSelect, type Opcao } from '../_components/FiltrosDaLista';
import { CabecalhoOrdenavel, TabelaCarregando } from '../_components/ListaSimplesApoio';
import { SEM_PERIODO, type Periodo } from '../_components/periodoDaLista';
import EditarRemessaSheet from '../Shipments/_components/EditarRemessaSheet';
import FiltroCliente, { type ClienteOpcao } from '../Shipments/_components/FiltroCliente';
import RodapeDoPos from './_components/RodapeDoPos';
import { SITUACOES_DO_POS, brl, colunasDoPos, rotulosDe, saldoDe, situacaoDe, type ChaveOrdem, type Coluna, type ColunasDaEmpresa, type Meta, type PosRow, type Totals } from './_components/pos';

export interface SellsPosIndexProps {
  permissions: {
    create: boolean; update: boolean; delete: boolean; payments: boolean; print: boolean;
    /** Sem editar a venda, mas com permissão de mexer no pagamento dela. */
    editPayment: boolean;
    shipping: boolean; return: boolean; export: boolean;
    /** `sell.view`. Quem só tem `sell.create` abre o POS, mas não vê a lista. */
    list: boolean;
  };
  urls: { list: string; create: string; clientes: string };
  filtros: { locais: Opcao[]; vendedores: Opcao[]; comissionados: Opcao[]; garcons: Opcao[]; tipos_servico: Opcao[]; envios: Opcao[] };
  colunas: ColunasDaEmpresa;
  remessa: { customLabels: Record<string, string>; camposObrigatorios: string[] };
  /** Hoje no fuso da empresa, AAAA-MM-DD. */
  hoje: string;
}

const SITUACOES_DO_FILTRO: Opcao[] = ['paid', 'due', 'partial', 'overdue'].map((id) => ({ id, nome: SITUACOES_DO_POS[id] ?? id }));
const POR_PAGINA = ['25', '50', '100', '200'];
const URLS_DA_REMESSA = { edit: '/sells/edit-shipping/', update: '/sells/update-shipping/', anexar: '/attach-medias-to-model', excluirAnexo: '/delete-media/' };
const JSON_AJAX = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

export default function SellsPosIndex({ permissions, urls, filtros, colunas, remessa, hoje }: SellsPosIndexProps) {
  const [rows, setRows] = useState<PosRow[]>([]);
  const [totals, setTotals] = useState<Totals | null>(null);
  const [meta, setMeta] = useState<Meta>({ current_page: 1, last_page: 1, total: 0 });
  const [loading, setLoading] = useState(permissions.list);
  const [erro, setErro] = useState<string | null>(null);
  const [f, setF] = useState<Record<string, string>>({});
  const [periodo, setPeriodo] = useState<Periodo>(SEM_PERIODO);
  const [cliente, setCliente] = useState<ClienteOpcao | null>(null);
  const [busca, setBusca] = useState('');
  const [buscaAplicada, setBuscaAplicada] = useState('');
  const [ordem, setOrdem] = useState<{ chave: ChaveOrdem; dir: 'asc' | 'desc' }>({ chave: 'transaction_date', dir: 'desc' });
  const [porPagina, setPorPagina] = useState('25');
  const [page, setPage] = useState(1);
  const [baixando, setBaixando] = useState(false);
  const [vendaAberta, setVendaAberta] = useState<number | null>(null);
  const [remessaAberta, setRemessaAberta] = useState<PosRow | null>(null);
  const campoBusca = useRef<HTMLInputElement>(null);
  const { pedir, dialogo } = useConfirmarAcao();
  useAtalhoBusca(campoBusca);

  const envios = useMemo(() => rotulosDe(filtros.envios), [filtros.envios]);
  const cols = useMemo(() => colunasDoPos(colunas, envios), [colunas, envios]);

  useEffect(() => {
    const t = setTimeout(() => { setBuscaAplicada(busca.trim()); setPage(1); }, 300);
    return () => clearTimeout(t);
  }, [busca]);

  const parametros = useCallback((pagina: number, quantos: string) => {
    const p = new URLSearchParams({ is_direct_sale: '0', page: String(pagina), per_page: quantos, sort: ordem.chave, dir: ordem.dir });
    Object.entries(f).forEach(([k, v]) => { if (v) p.set(k, v); });
    if (periodo.de) p.set('date_from', periodo.de);
    if (periodo.ate) p.set('date_to', `${periodo.ate} 23:59:59`);
    if (buscaAplicada) p.set('q', buscaAplicada);
    return p.toString();
  }, [f, periodo, buscaAplicada, ordem]);

  const buscar = useCallback(async (pagina: number, quantos: string) => {
    const res = await fetch(`${urls.list}?${parametros(pagina, quantos)}`, { headers: JSON_AJAX, credentials: 'same-origin' });
    if (!res.ok) throw new Error(res.status === 403 ? 'Seu papel não pode ver a lista de POS.' : 'Falha ao carregar a lista.');
    return (await res.json()) as { data?: PosRow[]; totals?: Totals; meta?: Meta };
  }, [urls.list, parametros]);

  // Só a última busca escreve na tela: sem isto, a resposta atrasada de um filtro antigo cobria a do novo.
  const vez = useRef(0);
  const carregar = useCallback(async () => {
    if (!permissions.list) return;
    const minha = ++vez.current;
    setLoading(true);
    setErro(null);
    try {
      const json = await buscar(page, porPagina);
      if (minha !== vez.current) return;
      setRows(json.data ?? []);
      setTotals(json.totals ?? null);
      setMeta(json.meta ?? { current_page: 1, last_page: 1, total: 0 });
    } catch (e) {
      if (minha !== vez.current) return;
      setRows([]);
      setTotals(null);
      setErro((e as Error).message);
    } finally {
      if (minha === vez.current) setLoading(false);
    }
  }, [permissions.list, buscar, page, porPagina]);

  useEffect(() => { void carregar(); }, [carregar]);

  const filtrar = (k: string, v: string) => { setF((x) => ({ ...x, [k]: v })); setPage(1); };
  const limpar = () => { setF({}); setPeriodo(SEM_PERIODO); setCliente(null); setBusca(''); setBuscaAplicada(''); setPage(1); };
  const filtrosAtivos = Object.values(f).some(Boolean) || periodo.de !== '' || periodo.ate !== '' || buscaAplicada !== '';

  const excluir = (r: PosRow) => pedir({
    titulo: `Excluir a venda ${r.invoice_no}?`,
    descricao: 'A venda sai da lista e o estoque dos itens volta. Não dá para desfazer.',
    rotuloConfirmar: 'Excluir',
    perigo: true,
    onConfirmar: async () => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const res = await fetch(`/pos/${r.id}`, { method: 'DELETE', headers: { ...JSON_AJAX, 'X-CSRF-TOKEN': csrf }, credentials: 'same-origin' }).catch(() => null);
      const json = await res?.json().catch(() => null);
      if (!res?.ok || !json || json.success === false || json.success === 0) { toast.error(json?.msg ?? 'Falha ao excluir a venda.'); return; }
      toast.success(json.msg ?? 'Venda excluída.');
      void carregar();
    },
  });

  const imprimir = (r: PosRow, mode: PrintSaleMode) => {
    printSaleReceipt({ printUrl: `/sells/${r.id}/print`, invoiceNo: r.invoice_no, mode }).catch((err) => {
      toast.error(err instanceof Error ? err.message : 'Erro ao gerar o recibo.');
    });
  };

  const copiarLink = async (r: PosRow) => {
    try {
      const res = await fetch(`/sells/invoice-url/${r.id}`, { headers: JSON_AJAX, credentials: 'same-origin' });
      if (!res.ok) throw new Error();
      const { url } = (await res.json()) as { url: string };
      await navigator.clipboard.writeText(url);
      toast.success(`Link da fatura ${r.invoice_no} copiado.`);
    } catch {
      toast.error('Não foi possível copiar o link da fatura.');
    }
  };

  /** O filtro inteiro, não só a página: o servidor entrega até 200 por vez. */
  const baixar = async () => {
    setBaixando(true);
    try {
      const todas: PosRow[] = [];
      for (let p = 1, ultima = 1; p <= ultima; p++) {
        const json = await buscar(p, '200');
        todas.push(...(json.data ?? []));
        ultima = json.meta?.last_page ?? 1;
      }
      const titulo = `Lista de POS${periodo.de || periodo.ate ? ` ${fmtDataBr(periodo.de)} a ${fmtDataBr(periodo.ate)}` : ''}`;
      baixarPlanilha(titulo, [{ titulo, colunas: cols.map((c) => c.rotulo), linhas: todas.map((r) => cols.map((c) => c.texto(r))) }]);
    } catch {
      toast.error('Não foi possível gerar a planilha.');
    } finally {
      setBaixando(false);
    }
  };

  const acoes = (r: PosRow) => (
    <AcoesVenda r={r} permissions={permissions} onVer={() => setVendaAberta(r.id)} onExcluir={() => excluir(r)}
      onImprimir={(m) => imprimir(r, m)} onRemessa={() => setRemessaAberta(r)} onLink={() => void copiarLink(r)} />
  );

  return (
    <>
      <Head title="Lista de POS" />
      <div className="flex-1 pb-8">
        <div data-contract="header">
          <PageHeader
            title="Lista de POS"
            subtitle="Vendas de balcão: o que se confere no fim do turno."
            actions={
              <>
                <Button variant="outline" size="sm" asChild><Link href="/sells">Todas as vendas</Link></Button>
                {permissions.create && (
                  <Button size="sm" asChild>
                    <a href={urls.create}><Plus className="h-4 w-4 mr-1" />Abrir POS</a>
                  </Button>
                )}
              </>
            }
            below={<AbasVendas ativa="pos" />}
          />
        </div>

        {!permissions.list ? (
          <EmptyState icon="lock" title="Seu papel abre o POS, mas não vê a lista" description="Para ver as vendas de balcão, peça ao administrador a permissão de ver vendas do POS." />
        ) : (
        <div className="w-full space-y-4 px-4 pt-5 sm:px-6">
          <Grid asChild min="sm" gap={3} className="rounded-lg border border-border bg-card p-4">
          <section data-contract="filtros" aria-label="Filtros">
            <FiltroPeriodo valor={periodo} hoje={hoje} onChange={(p) => { setPeriodo(p); setPage(1); }} />
            <FiltroSelect rotulo="Status do pagamento" valor={f.payment_status ?? ''} opcoes={SITUACOES_DO_FILTRO} onChange={(v) => filtrar('payment_status', v)} />
            <FiltroSelect rotulo="Local do negócio" valor={f.location_id ?? ''} opcoes={filtros.locais} onChange={(v) => filtrar('location_id', v)} />
            <FiltroCliente url={urls.clientes} valor={cliente} onChange={(c) => { setCliente(c); filtrar('customer_id', c ? String(c.id) : ''); }} />
            <FiltroSelect rotulo="Vendedor" valor={f.created_by ?? ''} opcoes={filtros.vendedores} onChange={(v) => filtrar('created_by', v)} />
            {filtros.comissionados.length > 0 && <FiltroSelect rotulo="Comissionado" valor={f.sales_cmsn_agnt ?? ''} opcoes={filtros.comissionados} onChange={(v) => filtrar('sales_cmsn_agnt', v)} />}
            {filtros.tipos_servico.length > 0 && <FiltroSelect rotulo="Tipo de serviço" valor={f.types_of_service_id ?? ''} opcoes={filtros.tipos_servico} onChange={(v) => filtrar('types_of_service_id', v)} />}
            {filtros.garcons.length > 0 && <FiltroSelect rotulo="Atendente" valor={f.service_staffs ?? ''} opcoes={filtros.garcons} onChange={(v) => filtrar('service_staffs', v)} />}
            <FiltroSelect rotulo="Status de envio" valor={f.shipping_status ?? ''} opcoes={filtros.envios} onChange={(v) => filtrar('shipping_status', v)} />
            <Inline gap={2} align="center" className="min-h-9 self-end text-sm">
              <Checkbox id="pos-assinaturas" checked={f.only_subscriptions === '1'} onCheckedChange={(v) => filtrar('only_subscriptions', v === true ? '1' : '')} />
              <label htmlFor="pos-assinaturas">Só assinaturas</label>
            </Inline>
          </section>
          </Grid>

          <section data-contract="lista" className="rounded-lg border border-border bg-card overflow-hidden">
            <Inline data-contract="toolbar" gap={3} wrap className="border-b border-border px-4 py-3">
              <div className="relative w-full max-w-sm">
                <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                <Input ref={campoBusca} variant="shadcn" value={busca} onChange={(e) => setBusca(e.target.value)}
                  placeholder="Buscar fatura ou cliente…" className="pl-9" aria-label="Buscar fatura ou cliente" />
              </div>
              {filtrosAtivos && <Button variant="ghost" size="sm" onClick={limpar}>Limpar filtros</Button>}
              <Inline gap={2} className="ml-auto text-xs text-muted-foreground">
                <span className="tabular-nums whitespace-nowrap">{meta.total} {meta.total === 1 ? 'venda' : 'vendas'}</span>
                <Select value={porPagina} onValueChange={(v) => { setPorPagina(v); setPage(1); }}>
                  <SelectTrigger size="sm" aria-label="Vendas por página"><SelectValue /></SelectTrigger>
                  <SelectContent>{POR_PAGINA.map((n) => <SelectItem key={n} value={n}>{n} por página</SelectItem>)}</SelectContent>
                </Select>
                {permissions.export && (
                  <Button variant="outline" size="sm" disabled={baixando || meta.total === 0} onClick={() => void baixar()}>
                    <Download className="mr-1 h-4 w-4" aria-hidden />{baixando ? 'Gerando…' : 'Baixar planilha'}
                  </Button>
                )}
              </Inline>
            </Inline>

            {loading ? (
              <TabelaCarregando rotulo="Carregando vendas de POS…" colunas={6} />
            ) : erro ? (
              <EmptyState variant="error" icon="alert-triangle" title="Não foi possível carregar" description={erro}
                action={<Button variant="outline" size="sm" onClick={() => void carregar()}>Tentar de novo</Button>} />
            ) : rows.length === 0 ? (
              <EmptyState variant="search" icon="search" title={filtrosAtivos ? 'Nada com esses filtros' : 'Nenhuma venda de POS'}
                description={filtrosAtivos ? 'Limpe um filtro ou amplie o período.' : 'As vendas feitas no POS aparecem aqui.'} />
            ) : (
              <>
                {/* Celular: um cartão por venda. A tabela tem mais de quinze colunas e não caberia. */}
                <ul className="divide-y divide-border md:hidden">
                  {rows.map((r) => (
                    <li key={r.id} data-state={r.is_overdue ? 'urgent' : undefined} className={`p-4 ${r.is_overdue ? 'border-l-[3px] border-l-destructive' : ''}`}>
                      <Inline gap={2} align="start">
                        <Stack gap={1} className="min-w-0 flex-1 text-sm">
                          <span className="break-words font-medium">{r.customer_name ?? 'Sem cliente'}</span>
                          <span className="text-xs text-muted-foreground">{cols[0]?.texto(r)} · <span className="font-mono">{r.invoice_no}</span></span>
                          <Inline gap={2} wrap>
                            <StatusBadge kind="payment" value={r.is_overdue ? 'overdue' : r.payment_status} label={SITUACOES_DO_POS[situacaoDe(r)]} />
                            <span className="text-xs text-muted-foreground">{[r.pos?.forma, r.location_name, r.pos?.tipo_servico].filter(Boolean).join(' · ')}</span>
                          </Inline>
                        </Stack>
                        <Stack gap={1} align="end" className="shrink-0 text-sm tabular-nums">
                          {acoes(r)}
                          <b>{brl.format(r.final_total)}</b>
                          {saldoDe(r) > 0 && <span className="text-xs text-muted-foreground">falta {brl.format(saldoDe(r))}</span>}
                        </Stack>
                      </Inline>
                    </li>
                  ))}
                </ul>
                <div className="hidden overflow-x-auto md:block" role="region" aria-label="Vendas do POS, role para o lado para ver todas as colunas">
                  <table className="w-full text-sm">
                    <thead className="bg-[var(--bg-2)] text-xs uppercase tracking-wide text-muted-foreground">
                      <tr className="border-b border-border text-left">
                        <th className="px-3 py-2 font-medium w-12"><span className="sr-only">Ação</span></th>
                        {cols.map((c) => c.ordem ? (
                          <CabecalhoOrdenavel key={c.rotulo} rotulo={c.rotulo} chave={c.ordem} ordem={ordem} alinhar={c.numero ? 'right' : 'left'} className="whitespace-nowrap px-3"
                            onOrdenar={(chave) => { setOrdem((o) => ({ chave, dir: o.chave === chave && o.dir === 'asc' ? 'desc' : 'asc' })); setPage(1); }} />
                        ) : (
                          <th key={c.rotulo} scope="col" className={`whitespace-nowrap px-3 py-2 font-medium${c.numero ? ' text-right' : ''}`}>{c.rotulo}</th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map((r) => (
                        <tr key={r.id} data-state={r.is_overdue ? 'urgent' : undefined}
                          className={`border-b border-border last:border-0 ${r.is_overdue ? 'border-l-[3px] border-l-destructive' : ''}`}>
                          <td className="px-3 py-2">{acoes(r)}</td>
                          {cols.map((c) => (
                            <td key={c.rotulo} className={c.numero ? 'whitespace-nowrap px-3 py-2 text-right tabular-nums' : 'max-w-60 px-3 py-2'}>
                              <Celula c={c} r={r} />
                            </td>
                          ))}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </>
            )}

            <RodapeDoPos totals={totals} meta={meta} page={page} onPagina={setPage} />
          </section>
        </div>
        )}
      </div>

      <SaleSheet saleId={vendaAberta} open={vendaAberta != null}
        onOpenChange={(open) => { if (!open) setVendaAberta(null); }} onSaleChanged={carregar} />
      <EditarRemessaSheet
        remessa={remessaAberta && { id: remessaAberta.id, fatura: remessaAberta.invoice_no, cliente: remessaAberta.customer_name ?? '' }}
        urls={URLS_DA_REMESSA} customLabels={remessa.customLabels} camposObrigatorios={remessa.camposObrigatorios}
        onClose={() => setRemessaAberta(null)} onSalvo={() => { setRemessaAberta(null); void carregar(); }} />
      {dialogo}
    </>
  );
}

function Celula({ c, r }: { c: Coluna; r: PosRow }) {
  const texto = c.texto(r);
  if (c.ordem === 'transaction_date') return <span className="whitespace-nowrap tabular-nums">{texto}</span>;
  if (c.ordem === 'payment_status') return <StatusBadge kind="payment" value={r.is_overdue ? 'overdue' : r.payment_status} label={texto} />;
  if (c.ordem === 'invoice_no') {
    const marcas = [...(r.has_return ? ['Com devolução'] : []), ...(r.pos?.marcas ?? [])];
    return (
      <Stack gap={1} align="start">
        <span className="font-mono text-xs">{texto}</span>
        {marcas.map((m) => <Badge key={m} variant="outline">{m}</Badge>)}
      </Stack>
    );
  }
  return texto === '' ? <span className="text-muted-foreground">—</span> : <span className="line-clamp-2 break-words" title={texto.length > 40 ? texto : undefined}>{texto}</span>;
}

function AcoesVenda({ r, permissions, onVer, onExcluir, onImprimir, onRemessa, onLink }: {
  r: PosRow; permissions: SellsPosIndexProps['permissions']; onVer: () => void; onExcluir: () => void;
  onImprimir: (mode: PrintSaleMode) => void; onRemessa: () => void; onLink: () => void;
}) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <BotaoAcoesLinha aria-label={`Ações da venda ${r.invoice_no}`} className="max-md:size-9" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start" className="w-60">
        <DropdownMenuItem onClick={onVer}><Eye className="mr-2 h-4 w-4" />Ver detalhe</DropdownMenuItem>
        {permissions.update && (
          <DropdownMenuItem asChild><a href={`/pos/${r.id}/edit`}><Pencil className="mr-2 h-4 w-4" />Editar venda</a></DropdownMenuItem>
        )}
        {permissions.editPayment && (
          <DropdownMenuItem asChild><a href={`/pos/payment/${r.id}`}><Wallet className="mr-2 h-4 w-4" />Editar pagamento</a></DropdownMenuItem>
        )}
        {permissions.shipping && <DropdownMenuItem onClick={onRemessa}><Truck className="mr-2 h-4 w-4" />Editar envio</DropdownMenuItem>}
        {r.pos?.documento && (
          <DropdownMenuItem asChild><a href={r.pos.documento} download><FileDown className="mr-2 h-4 w-4" />Baixar documento</a></DropdownMenuItem>
        )}
        <DropdownMenuSeparator />
        {permissions.print && (
          <>
            {/* /sells/{id}/print só responde a AJAX: o link com target="_blank" abria aba em branco. */}
            <DropdownMenuItem onClick={() => onImprimir('invoice')}><Printer className="mr-2 h-4 w-4" />Imprimir recibo</DropdownMenuItem>
            <DropdownMenuItem onClick={() => onImprimir('packing_slip')}><FileText className="mr-2 h-4 w-4" />Imprimir romaneio</DropdownMenuItem>
            <DropdownMenuItem onClick={() => onImprimir('delivery_note')}><FileText className="mr-2 h-4 w-4" />Imprimir nota de entrega</DropdownMenuItem>
          </>
        )}
        <DropdownMenuItem onClick={onLink}><Link2 className="mr-2 h-4 w-4" />Copiar link da fatura</DropdownMenuItem>
        <DropdownMenuSeparator />
        {saldoDe(r) > 0 && permissions.payments && (
          <DropdownMenuItem onClick={onVer}><Wallet className="mr-2 h-4 w-4" />Adicionar pagamento</DropdownMenuItem>
        )}
        {permissions.return && (
          <DropdownMenuItem asChild><Link href={`/vendas/devolucoes/venda/${r.id}`}><Undo2 className="mr-2 h-4 w-4" />Devolver venda</Link></DropdownMenuItem>
        )}
        <DropdownMenuSeparator />
        {permissions.delete ? (
          <DropdownMenuItem variant="destructive" onClick={onExcluir}><Trash2 className="mr-2 h-4 w-4" />Excluir</DropdownMenuItem>
        ) : (
          <DropdownMenuItem disabled title="Seu papel não tem sell.delete. Peça ao administrador.">
            <Ban className="mr-2 h-4 w-4" />Excluir (sem permissão sell.delete)
          </DropdownMenuItem>
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

SellsPosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
