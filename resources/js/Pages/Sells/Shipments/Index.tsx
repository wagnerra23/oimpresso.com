// Sells/Shipments/Index — Remessas (thread 02 do playbook venda-menu · PT-01 Lista).
// Fonte de design: prototipo-ui/cowork/Wagner/venda-blade.jsx · TelaRemessas (alvo medido em
// governance/design/targets/vendas--remessas--index.*). Dados: o MESMO DataTables do Blade
// (GET /sells?only_shipments=true); edição pelo drawer PT-02 que salva no updateShipping existente.
// Casos ao lado: UC-REM-01..13.
// Refs: ADR 0104 (MWART) · ADR 0093 (multi-tenant) · RUNBOOK memory/requisitos/Sells/RUNBOOK-shipments.md
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import AbasVendas from '../_components/AbasVendas';
import EmptyState from '@/Components/shared/EmptyState';
import StatusBadge from '@/Components/shared/StatusBadge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { printSaleReceipt, type PrintSaleMode } from '@/Lib/printSaleReceipt';
import { Grid, Inline, Stack } from '@/Components/layout';
import EditarRemessaSheet from './_components/EditarRemessaSheet';
import FiltroCliente, { type ClienteOpcao } from './_components/FiltroCliente';
import BotaoAcoesLinha from '../_components/BotaoAcoesLinha';
import { FiltroPeriodo, FiltroSelect, type Opcao } from '../_components/FiltrosDaLista';
import { TabelaCarregando } from '../_components/ListaSimplesApoio';
import { SEM_PERIODO, type Periodo } from '../_components/periodoDaLista';

type Opcoes = Record<string, string>;

export interface ShipmentsPageProps {
  shippingStatuses: Opcoes;
  customLabels: Opcoes;
  /** Campos próprios que a empresa marcou como obrigatórios. */
  camposObrigatorios: string[];
  /** O módulo de atendentes (garçons) está ligado. */
  colunaGarcom: boolean;
  /** Hoje no fuso da empresa, AAAA-MM-DD. */
  hoje: string;
  filters: {
    businessLocations: Opcoes;
    salesRepresentative: Opcoes;
    deliveryPersons: Opcoes;
    serviceStaffs: Opcoes;
  };
  permissions: { print: boolean; view_sell: boolean };
  urls: { datatable: string; edit: string; update: string; clientes: string; anexar: string; excluirAnexo: string };
}

export interface Remessa {
  id: number;
  data: string;
  fatura: string;
  cliente: string;
  contato: string;
  local: string;
  entregador: string;
  envio: string | null;
  pagamento: string | null;
  detalhes: string;
  garcom: string;
  documento: string | null;
  extras: Opcoes;
}

const POR_PAGINA = 25;
const VAZIO = '—';

/** Toda coluna do JSON legado vem como HTML, também o nome ("D&#039;Ávila &amp; Filhos"): o texto sai por DOMParser, que não executa script. */
function texto(v: unknown): string {
  const s = v == null ? '' : String(v);
  if (!/[<&]/.test(s)) return s.replace(/\s+/g, ' ').trim();
  return (new DOMParser().parseFromString(s, 'text/html').body.textContent ?? '').replace(/\s+/g, ' ').trim();
}

function celula(v: string): string {
  return v === '' ? VAZIO : v;
}

const opcoes = (mapa: Opcoes): Opcao[] => Object.entries(mapa).filter(([id]) => id !== '').map(([id, nome]) => ({ id, nome: nome.replace(/\s+/g, ' ').trim() }));

const PAGAMENTOS: Opcoes = { paid: 'Pago', due: 'Devido', partial: 'Parcial', overdue: 'Vencido', 'partial-overdue': 'Parcial vencido' };
const PAGAMENTOS_DO_FILTRO = opcoes(PAGAMENTOS).filter((o) => o.id !== 'partial-overdue');

export default function ShipmentsIndex(props: ShipmentsPageProps) {
  const { shippingStatuses, customLabels, camposObrigatorios, colunaGarcom, hoje, filters, permissions, urls } = props;
  const [f, setF] = useState<Record<string, string>>({});
  const [periodo, setPeriodo] = useState<Periodo>(SEM_PERIODO);
  const [busca, setBusca] = useState('');
  const [buscaAplicada, setBuscaAplicada] = useState('');
  const [pagina, setPagina] = useState(0);
  const [linhas, setLinhas] = useState<Remessa[]>([]);
  const [total, setTotal] = useState(0);
  const [estado, setEstado] = useState<'carregando' | 'pronto' | 'erro'>('carregando');
  const [alvo, setAlvo] = useState<Remessa | null>(null);
  const [cliente, setCliente] = useState<ClienteOpcao | null>(null);

  const chaveDoRotulo = useMemo(() => {
    const m: Opcoes = {};
    Object.entries(shippingStatuses).forEach(([k, l]) => { m[l] = k; });
    return m;
  }, [shippingStatuses]);

  useEffect(() => {
    const t = window.setTimeout(() => { setBuscaAplicada(busca.trim()); setPagina(0); }, 300);
    return () => window.clearTimeout(t);
  }, [busca]);

  // Só a última busca escreve na tela: a resposta atrasada de um filtro antigo não cobre a do novo.
  const vez = useRef(0);
  const carregar = useCallback(async () => {
    setEstado('carregando');
    const p = new URLSearchParams({
      only_shipments: 'true', draw: '1', start: String(pagina * POR_PAGINA), length: String(POR_PAGINA),
      'columns[0][data]': 'transaction_date', 'columns[0][name]': 'transaction_date', 'columns[0][searchable]': 'false', 'columns[0][orderable]': 'true',
      'columns[1][data]': 'invoice_no', 'columns[1][name]': 'invoice_no', 'columns[1][searchable]': 'true', 'columns[1][orderable]': 'false',
      'columns[2][data]': 'conatct_name', 'columns[2][name]': 'conatct_name', 'columns[2][searchable]': 'true', 'columns[2][orderable]': 'false',
      'order[0][column]': '0', 'order[0][dir]': 'desc', 'search[value]': buscaAplicada, 'search[regex]': 'false',
    });
    Object.entries(f).forEach(([k, v]) => { if (v) p.set(k, v); });
    if (periodo.de || periodo.ate) { // o servidor só filtra com as duas datas: a que falta fica aberta
      p.set('start_date', periodo.de || '1900-01-01');
      p.set('end_date', periodo.ate || '2999-12-31');
    }
    const minha = ++vez.current;
    try {
      const res = await fetch(`${urls.datatable}?${p.toString()}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!res.ok) throw new Error(String(res.status));
      const json = await res.json();
      if (minha !== vez.current) return;
      setLinhas((json.data ?? []).map((r: Record<string, unknown>) => {
        const extras: Opcoes = {};
        Object.keys(customLabels).forEach((k) => { extras[k] = texto(r[k]); });
        return {
          id: Number(r.DT_RowId),
          data: fmtDataHoraBr(String(r.data_hora ?? '')),
          fatura: texto(r.invoice_no_text ?? r.invoice_no),
          cliente: texto(r.conatct_name ?? r.name),
          contato: texto(r.mobile),
          local: texto(r.business_location),
          entregador: texto(r.delivery_person),
          envio: chaveDoRotulo[texto(r.shipping_status)] ?? null,
          pagamento: /data-orig-value="([a-z_-]+)"/.exec(String(r.payment_status ?? ''))?.[1] ?? null,
          detalhes: texto(r.shipping_details),
          garcom: texto(r.waiter),
          documento: typeof r.documento === 'string' && r.documento !== '' ? r.documento : null,
          extras,
        };
      }));
      setTotal(Number(json.recordsFiltered ?? 0));
      setEstado('pronto');
    } catch {
      if (minha !== vez.current) return;
      setLinhas([]);
      setEstado('erro');
    }
  }, [buscaAplicada, chaveDoRotulo, customLabels, f, pagina, periodo, urls.datatable]);

  useEffect(() => { carregar(); }, [carregar]);

  const filtrar = (k: string, v: string) => { setF((x) => ({ ...x, [k]: v })); setPagina(0); };

  const limpar = () => { setF({}); setPeriodo(SEM_PERIODO); setCliente(null); setBusca(''); setBuscaAplicada(''); setPagina(0); };
  const filtrosAtivos = Object.values(f).some(Boolean) || periodo.de !== '' || periodo.ate !== '' || buscaAplicada !== '';

  const imprimir = async (r: Remessa, mode: PrintSaleMode) => {
    try {
      await printSaleReceipt({ printUrl: `/sells/${r.id}/print`, invoiceNo: r.fatura, mode });
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Não foi possível gerar a impressão.');
    }
  };

  const acoes = (r: Remessa) => (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <BotaoAcoesLinha aria-label={`Ações da remessa ${r.fatura}`} className="max-md:size-9" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start">
        <DropdownMenuItem onSelect={() => setAlvo(r)}>Editar remessa e anexos</DropdownMenuItem>
        {permissions.print && (
          <>
            <DropdownMenuItem onSelect={() => imprimir(r, 'packing_slip')}>Imprimir romaneio</DropdownMenuItem>
            <DropdownMenuItem onSelect={() => imprimir(r, 'delivery_note')}>Imprimir nota de entrega</DropdownMenuItem>
            <DropdownMenuItem onSelect={() => imprimir(r, 'invoice')}>Imprimir recibo</DropdownMenuItem>
          </>
        )}
        {r.documento && permissions.view_sell && <DropdownMenuItem asChild><a href={r.documento} download>Baixar documento da venda</a></DropdownMenuItem>}
        {permissions.view_sell && <DropdownMenuItem asChild><Link href={`/sells/${r.id}`}>Ver venda</Link></DropdownMenuItem>}
      </DropdownMenuContent>
    </DropdownMenu>
  );
  const envio = (r: Remessa) => (r.envio ? <StatusBadge kind="os" value={r.envio} label={shippingStatuses[r.envio]} /> : VAZIO);
  const pagamento = (r: Remessa) => (r.pagamento ? <StatusBadge kind="payment" value={r.pagamento === 'partial-overdue' ? 'overdue' : r.pagamento} label={PAGAMENTOS[r.pagamento]} /> : VAZIO);

  const paginas = Math.max(1, Math.ceil(total / POR_PAGINA));

  return (
    <>
      <Head title="Remessas" />
      {/* Cabeçalho de ponta a ponta, fora do respiro do corpo — como nas outras telas de Vendas.
          Dentro do `p-6` ele ganhava recuo dobrado e a linha de baixo não ia de ponta a ponta. */}
      <div data-contract="cabecalho">
        <PageHeader
          title="Remessas"
          subtitle="Fila de entrega: quem leva, em que status e com qual documento."
          below={<AbasVendas ativa="remessas" />}
        />
      </div>

      <Stack gap={4} className="p-4 sm:p-6">
        <Grid asChild min="sm" gap={3} className="rounded-lg border border-border bg-card p-4">
        <section data-contract="filtros">
          <FiltroPeriodo valor={periodo} hoje={hoje} onChange={(p) => { setPeriodo(p); setPagina(0); }} />
          <FiltroSelect rotulo="Status de envio" valor={f.shipping_status ?? ''} opcoes={opcoes(shippingStatuses)} onChange={(v) => filtrar('shipping_status', v)} />
          <FiltroSelect rotulo="Entregador" valor={f.delivery_person ?? ''} opcoes={opcoes(filters.deliveryPersons)} onChange={(v) => filtrar('delivery_person', v)} />
          <FiltroSelect rotulo="Local do negócio" valor={f.location_id ?? ''} opcoes={opcoes(filters.businessLocations)} onChange={(v) => filtrar('location_id', v)} />
          {/* Busca no servidor: a lista inteira de clientes travava o navegador (ver FiltroCliente). */}
          <FiltroCliente
            url={urls.clientes}
            valor={cliente}
            onChange={(c) => { setCliente(c); filtrar('customer_id', c ? String(c.id) : ''); }}
          />
          <FiltroSelect rotulo="Usuário" valor={f.created_by ?? ''} opcoes={opcoes(filters.salesRepresentative)} onChange={(v) => filtrar('created_by', v)} />
          <FiltroSelect rotulo="Status do pagamento" valor={f.payment_status ?? ''} opcoes={PAGAMENTOS_DO_FILTRO} onChange={(v) => filtrar('payment_status', v)} />
          {Object.keys(filters.serviceStaffs).length > 0 && (
            <FiltroSelect rotulo="Atendente" valor={f.service_staffs ?? ''} opcoes={opcoes(filters.serviceStaffs)} onChange={(v) => filtrar('service_staffs', v)} />
          )}
        </section>
        </Grid>

        <section data-contract="lista" className="overflow-hidden rounded-lg border border-border bg-card">
          <Inline data-contract="toolbar" gap={3} wrap className="border-b border-border p-3">
            <Input value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Buscar fatura ou cliente…" className="max-w-sm" aria-label="Buscar fatura ou cliente" />
            {filtrosAtivos && <Button variant="ghost" size="sm" onClick={limpar}>Limpar filtros</Button>}
            <span className="ml-auto text-xs text-muted-foreground tabular-nums">{total} {total === 1 ? 'remessa' : 'remessas'}</span>
          </Inline>
          {estado === 'carregando' && <TabelaCarregando rotulo="Carregando remessas…" colunas={6} />}
          {estado === 'erro' && (
            <EmptyState variant="error" icon="alert-triangle" title="Não foi possível carregar as remessas"
              action={<Button variant="outline" size="sm" onClick={carregar}>Tentar de novo</Button>} />
          )}
          {estado === 'pronto' && linhas.length === 0 && (
            <EmptyState variant="search" icon="truck" title="Nenhuma remessa com esses filtros" description="Limpe um filtro ou amplie o período." />
          )}
          {estado === 'pronto' && linhas.length > 0 && (
            <>
            {/* Celular: um cartão por entrega, que é como o entregador usa. */}
            <ul className="divide-y divide-border md:hidden">
              {linhas.map((r) => (
                <li key={r.id} className="p-4">
                  <Inline gap={2} align="start">
                    <Stack gap={1} className="min-w-0 flex-1 text-sm">
                      <span className="break-words font-medium">{celula(r.cliente)}</span>
                      <span className="text-xs text-muted-foreground">{r.data} · <span className="font-mono">{r.fatura}</span></span>
                      <Inline gap={2} wrap>{envio(r)}{pagamento(r)}</Inline>
                      {r.detalhes && <span className="break-words text-xs">{r.detalhes}</span>}
                      <span className="text-xs text-muted-foreground">{[r.entregador && `Entregador: ${r.entregador}`, r.local].filter(Boolean).join(' · ')}</span>
                      {r.contato && <a href={`tel:${r.contato.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-9 items-center text-sm text-primary underline-offset-2 hover:underline">{r.contato}</a>}
                    </Stack>
                    {acoes(r)}
                  </Inline>
                </li>
              ))}
            </ul>
            <div className="hidden overflow-x-auto md:block" role="region" aria-label="Remessas, role para o lado para ver todas as colunas">
              <table className="w-full text-sm">
                <thead className="bg-[var(--bg-2)] text-xs uppercase tracking-wide text-muted-foreground">
                  <tr className="border-b border-border text-left">
                    <th className="px-3 py-2 font-medium">Ação</th>
                    <th className="px-3 py-2 font-medium">Data</th>
                    <th className="px-3 py-2 font-medium">Nº da fatura</th>
                    <th className="px-3 py-2 font-medium">Cliente</th>
                    <th className="px-3 py-2 font-medium">Contato</th>
                    <th className="px-3 py-2 font-medium">Local</th>
                    <th className="px-3 py-2 font-medium">Entregador</th>
                    <th className="px-3 py-2 font-medium">Status de envio</th>
                    <th className="px-3 py-2 font-medium">Detalhes de envio</th>
                    {Object.entries(customLabels).map(([k, l]) => <th key={k} className="px-3 py-2 font-medium">{l}</th>)}
                    <th className="px-3 py-2 font-medium">Status do pagamento</th>
                    {colunaGarcom && <th className="px-3 py-2 font-medium">Atendente</th>}
                  </tr>
                </thead>
                <tbody>
                  {linhas.map((r) => (
                    <tr key={r.id} className="border-b border-border last:border-0">
                      <td className="px-3 py-2">{acoes(r)}</td>
                      <td className="whitespace-nowrap px-3 py-2 tabular-nums">{celula(r.data)}</td>
                      <td className="px-3 py-2 font-mono text-xs">{celula(r.fatura)}</td>
                      <td className="px-3 py-2">{celula(r.cliente)}</td>
                      <td className="px-3 py-2 font-mono text-xs">{celula(r.contato)}</td>
                      <td className="px-3 py-2 text-muted-foreground">{celula(r.local)}</td>
                      <td className="px-3 py-2">{celula(r.entregador)}</td>
                      <td className="px-3 py-2">{envio(r)}</td>
                      <td className="px-3 py-2">{celula(r.detalhes)}</td>
                      {Object.keys(customLabels).map((k) => <td key={k} className="px-3 py-2">{celula(r.extras[k] ?? '')}</td>)}
                      <td className="px-3 py-2">{pagamento(r)}</td>
                      {colunaGarcom && <td className="px-3 py-2">{celula(r.garcom)}</td>}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </>
          )}
          <Inline data-contract="rodape" wrap gap={3} className="border-t border-border p-3 text-xs text-muted-foreground">
            <span>Status de envio e entregador são da própria venda: mudar aqui atualiza a venda, não cria documento novo.</span>
            <span className="ml-auto tabular-nums">Página {pagina + 1} de {paginas}</span>
            <Button variant="outline" size="sm" disabled={pagina === 0} onClick={() => setPagina((x) => x - 1)}>Anterior</Button>
            <Button variant="outline" size="sm" disabled={pagina + 1 >= paginas} onClick={() => setPagina((x) => x + 1)}>Próxima</Button>
          </Inline>
        </section>
      </Stack>

      <EditarRemessaSheet
        remessa={alvo}
        urls={urls}
        customLabels={customLabels}
        camposObrigatorios={camposObrigatorios}
        onClose={() => setAlvo(null)}
        onSalvo={() => { setAlvo(null); carregar(); }}
      />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ShipmentsIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Remessas" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Remessas' }]}>{page}</AppShellV2>
);
