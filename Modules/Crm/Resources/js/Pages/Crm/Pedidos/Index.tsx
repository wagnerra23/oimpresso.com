// @memcofre
//   tela: /crm/order-request
//   module: Crm
//   stories: thread Crm/17 (OrderRequestController@listOrderRequests · Blade → Inertia)
//   permissao: so.view_all | so.view_own (as da grade da Blade)
//
// Pedidos que os clientes fizeram pelo portal, na lista da equipe. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: alvo crm--pedidos--index (A2) · prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Pedidos()
// Contrato: governance/design/contracts/crm-pedidos.contract.json
//
// Atrás da flag useV2CrmPedidos. Admin troca o status do pedido no seletor da própria linha (onda
// F-backend, UC-CRMPED-07 — PATCH /crm/order-request/{id}/status, só a coluna status). Valores só são
// MOSTRADOS: o total de cada pedido e a soma vêm prontos do servidor e não mudam com o status.
//
// Onda F de usabilidade (2026-12-14): blocos do CRM (CrmFiltros com contador, CrmCartao "x de y",
// busca de 190px na barra), status no selo do CRM, sem permissão explicando a quem pedir, estado vazio
// com "Limpar filtros" e carga adiada que falha com "Tentar de novo". A formatação do valor NÃO mudou
// (exibição de valor é janela do [W]).

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmBusca, CrmCartao, CrmFiltros, CrmLimparFiltros, CrmPilula, type TomPilula } from '../_components/CrmBlocos';
import { contarFiltros } from '../_components/filtros';
import { useCockpit } from '@/Hooks/useCockpit';
import { crmJson } from '../_components/crmJson';

const ROTA = '/crm/order-request';
const CLASSICO = `${ROTA}?classico=1`;
const TODOS = '__todos';
const CAMPOS_FILTRO = ['location_id', 'customer_id', 'status', 'start_date', 'end_date', 'q'];

interface Opcao { value: string; label: string }
interface Opcoes { locais: Opcao[]; clientes: Opcao[]; status: Opcao[] }
interface Pedido {
  id: number; data: string | null; numero: string; contato: string; local: string | null;
  status: string; restante: number | null; total: string;
}
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  pode_mudar_status?: boolean;
  opcoes?: Opcoes;
  pedidos?: { pode_ver: boolean; lista: PaginatorShape<Pedido> | null; total: string };
}

const TOM: Record<string, TomPilula> = { ordered: 'info', partial: 'warn', completed: 'ok' };
const MOEDA = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const brl = (v: string) => MOEDA.format(Number(v));
const rotulo = (lista: Opcao[] | undefined, v: string) => lista?.find((o) => o.value === v)?.label ?? v;

function filtrar(filtros: Filtros, mudanca: Filtros) {
  router.get(ROTA, { ...filtros, ...mudanca }, { preserveState: true, preserveScroll: true, replace: true });
}

function colunas(opcoes: Opcoes | undefined, mudarStatus: ((r: Pedido, status: string) => void) | null): ColumnDef<Pedido>[] {
  const texto = (header: string, acc: (r: Pedido) => ReactNode, width = 150): ColumnDef<Pedido> => ({
    id: header, header, cell: ({ row }) => acc(row.original) ?? '—', meta: { width },
  });

  return [
    texto('Data', (r) => <span className="font-mono">{r.data ?? '—'}</span>, 130),
    texto('Nº do pedido', (r) => <span className="font-mono">{r.numero}</span>),
    texto('Contato', (r) => r.contato || '—', 220),
    texto('Local', (r) => r.local, 140),
    texto('Status', (r) => (mudarStatus && opcoes?.status?.length
      ? <StatusDaLinha pedido={r} opcoes={opcoes.status} onMudar={mudarStatus} />
      : <CrmPilula tom={TOM[r.status] ?? 'mute'}>{rotulo(opcoes?.status, r.status)}</CrmPilula>), 180),
    texto('Quantidade restante', (r) => <span className="font-mono">{r.restante ?? '—'}</span>, 170),
    texto('Total', (r) => <span className="font-mono">{brl(r.total)}</span>, 140),
  ];
}

export default function PedidosIndex({ filtros, pode_mudar_status = false, opcoes, pedidos }: Props) {
  const lista = pedidos?.lista;
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);

  async function mudarStatus(r: Pedido, status: string) {
    setAviso(null);
    const resp = await crmJson<{ msg?: string }>(`/crm/order-request/${r.id}/status`, 'PATCH', { status });
    setAviso({
      ok: resp.ok,
      texto: resp.ok ? (resp.msg ?? 'Status atualizado.') : (resp.erros.status ?? resp.msg ?? `Não foi possível mudar o status do pedido ${r.numero}.`),
    });
    router.reload({ only: ['pedidos'] });
  }
  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Pedido de ordem" abas={false} />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmFiltros data-contract="crm-filtros" ativos={contarFiltros(filtros, ['location_id', 'customer_id', 'status', 'start_date', 'end_date'])}>
          <DeferredComErro data="opcoes" titulo="Não foi possível carregar os filtros." fallback={<Skeleton className="h-16 w-full" />}>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              <Filtro rotulo="Local do negócio" campo="location_id" lista={opcoes?.locais} filtros={filtros} />
              <Filtro rotulo="Cliente" campo="customer_id" lista={opcoes?.clientes} filtros={filtros} />
              <Filtro rotulo="Status" campo="status" lista={opcoes?.status} filtros={filtros} />
              <div className="flex flex-col gap-1">
                <Label>Intervalo de datas</Label>
                <div className="flex gap-2">
                  <Input type="date" aria-label="Início do intervalo" value={filtros.start_date ?? ''} onChange={(e) => filtrar(filtros, { start_date: e.target.value || undefined })} />
                  <Input type="date" aria-label="Fim do intervalo" value={filtros.end_date ?? ''} onChange={(e) => filtrar(filtros, { end_date: e.target.value || undefined })} />
                </div>
              </div>
            </div>
          </DeferredComErro>
        </CrmFiltros>

        <CrmCartao
          data-contract="crm-pedidos"
          titulo="Pedido de ordem"
          nota={lista ? `${lista.data.length} de ${lista.total}` : null}
          semPadding
        >
          <div className="flex flex-col gap-3 p-3">
            <div className="flex flex-wrap items-center gap-2" data-contract="crm-toolbar">
              <CrmBusca rota={ROTA} filtros={filtros} placeholder="Buscar por nº ou contato" />
              <div className="ml-auto flex flex-wrap items-center gap-2">
                <Button asChild variant="outline" size="sm" className={CRM_BOTAO}>
                  <a href={CLASSICO} title="Abre a lista na tela clássica">Tela clássica</a>
                </Button>
              </div>
            </div>
            {aviso ? <p role={aviso.ok ? 'status' : 'alert'} className={aviso.ok ? 'text-xs text-success' : 'text-xs text-destructive'}>{aviso.texto}</p> : null}
            {!pode_mudar_status ? <p className="text-xs text-muted-foreground">Só o administrador do negócio troca o status do pedido.</p> : null}

            <DeferredComErro data="pedidos" titulo="Não foi possível carregar os pedidos." fallback={<Skeleton className="h-64 w-full" />}>
              {pedidos && !pedidos.pode_ver ? (
                <p className="text-sm text-muted-foreground">
                  Sem permissão para ver pedidos de venda. Peça ao administrador do negócio a permissão de ver vendas.
                </p>
              ) : lista ? (
                <>
                  <DataTable<Pedido>
                    caption="Pedido de ordem"
                    columns={colunas(opcoes, pode_mudar_status ? mudarStatus : null)}
                    data={lista.data}
                    pagination={lista}
                    endpoint={ROTA}
                    filters={filtros}
                    showSearch={false}
                    emptyMessage={contarFiltros(filtros, CAMPOS_FILTRO)
                      ? 'Nada com esses filtros'
                      : 'Nenhum pedido chegou pelo portal ainda. Os pedidos aparecem aqui quando um contato pede pelo portal.'}
                    rowKey={(r) => r.id}
                    zebra={false}
                    tableWrapperClassName="overflow-hidden rounded-md border border-border"
                  />
                  {lista.data.length === 0 ? <CrmLimparFiltros rota={ROTA} filtros={filtros} campos={CAMPOS_FILTRO} /> : null}
                  <div className="flex items-center text-xs text-muted-foreground" data-contract="crm-rodape">
                    <span>Total dos pedidos filtrados</span>
                    <b className="ml-auto font-mono text-foreground">{brl(pedidos!.total)}</b>
                  </div>
                </>
              ) : null}
            </DeferredComErro>
          </div>
        </CrmCartao>
      </div>
    </div>
  );
}

/** Seletor de status na linha (só Admin). Grava ao escolher; a lista recarrega com o status do servidor. */
function StatusDaLinha({ pedido, opcoes, onMudar }: { pedido: Pedido; opcoes: Opcao[]; onMudar: (r: Pedido, status: string) => void }) {
  const cockpit = useCockpit();
  return (
    <Select value={pedido.status} onValueChange={(v) => { if (v !== pedido.status) onMudar(pedido, v); }}>
      <SelectTrigger aria-label={`Status do pedido ${pedido.numero}`} className="h-7 text-xs"><SelectValue /></SelectTrigger>
      <SelectContent container={cockpit}>
        {opcoes.map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
      </SelectContent>
    </Select>
  );
}

function Filtro({ rotulo: nome, campo, lista, filtros }: { rotulo: string; campo: string; lista?: Opcao[]; filtros: Filtros }) {
  const cockpit = useCockpit();
  return (
    <div className="flex flex-col gap-1">
      <Label>{nome}</Label>
      <Select value={filtros[campo] || TODOS} onValueChange={(v) => filtrar(filtros, { [campo]: v === TODOS ? undefined : v })}>
        <SelectTrigger aria-label={nome}><SelectValue /></SelectTrigger>
        <SelectContent container={cockpit}>
          <SelectItem value={TODOS}>Todos</SelectItem>
          {(lista ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </div>
  );
}

PedidosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
