// ComunicacaoVisual/Ordens — OS da gráfica por etapa e o avanço até "Entregue".
// PT-01 Lista (UI-0013), carimbado por criar-tela.mjs. Contrato: Ordens.casos.md (UC-CVOSL).
//
// A regra de transição mora no servidor (OrdemController::proximas): a tela só mostra os botões
// das etapas que o servidor devolveu em `proximas` e exibe a recusa 422 quando ela vier.
// Avançar a etapa não muda o valor da OS.
import { useState, type ReactNode } from 'react';
import { Deferred, Link, router } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DataTable from '@/Components/shared/DataTable';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Skeleton } from '@/Components/ui/skeleton';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Inline } from '@/Components/layout';

export interface OrdemRow {
  id: number;
  numero: string;
  etapa: string;
  proximas: string[];
  prazo: string | null;
  concluida_em: string | null;
  orcamento: string | null;
  cliente: string | null;
  /** UC-CVMUD-14: dias que a peça pronta espera a retirada (só com a função "entregas" ligada). */
  pronta_ha_dias?: number | null;
  prateleira?: string | null;
  /** UC-CVDIA-01: dias parada esperando o cliente (null = andando). */
  parada_ha_dias?: number | null;
}

interface Filtros {
  etapa: string | null;
  todas: boolean;
  /** UC-CVPRZ-03: só as em aberto com o prazo prometido já passado. */
  atrasadas?: boolean;
  /** UC-CVPRZ-04: `prazo` = o que vence antes em cima; `recentes` = mais nova em cima. */
  ordem?: 'prazo' | 'recentes';
}

interface Props {
  filtros?: Filtros;
  /** Hoje no servidor (AAAA-MM-DD) — referência do "atrasada". */
  hoje?: string;
  podeAvancar?: boolean;
  contagem?: Record<string, number>;
  ordens?: OrdemRow[];
}

const ETAPAS: Array<[string, string]> = [
  ['arte', 'Arte'],
  ['producao', 'Produção'],
  ['finalizando', 'Acabamento'],
  ['entrega', 'Pronta para entrega'],
  ['instalacao', 'Instalação'],
  ['concluida', 'Entregue'],
  ['cancelada', 'Cancelada'],
];
/** A partir de quantos dias a peça pronta e não retirada chama atenção. */
const DIAS_ESPERANDO = 7;
const ROTULO: Record<string, string> = Object.fromEntries(ETAPAS);

/** Rótulo do botão que leva a OS para a etapa `para`. */
function rotuloAcao(para: string): string {
  return para === 'concluida' ? 'Marcar entregue' : para === 'entrega' ? 'Marcar pronta para entrega' : `Mandar para ${ROTULO[para] ?? para}`;
}

function dataBr(iso: string | null): string {
  if (!iso) return '—';
  const [a, m, d] = iso.split('-');
  return `${d}/${m}/${a}`;
}

/** OS em aberto com prazo prometido antes de hoje (mesma regra do servidor). */
function estaAtrasada(os: Pick<OrdemRow, 'prazo' | 'etapa'>, hoje: string | undefined): boolean {
  return !!hoje && !!os.prazo && os.prazo < hoje && os.etapa !== 'concluida' && os.etapa !== 'cancelada';
}

export default function Ordens({ filtros = { etapa: null, todas: false }, hoje, podeAvancar = false, contagem, ordens }: Props) {
  const [movendo, setMovendo] = useState<number | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const porPrazo = filtros.ordem === 'prazo';

  function filtrar(etapa: string | null, todas = false, atrasadas = false, ordem: 'prazo' | 'recentes' = porPrazo ? 'prazo' : 'recentes') {
    const query: Record<string, string> = {};
    if (etapa) query.etapa = etapa;
    if (todas) query.todas = '1';
    if (atrasadas) query.atrasadas = '1';
    if (ordem === 'prazo' && !atrasadas) query.ordem = 'prazo';
    router.get('/comunicacao-visual/ordens', query, { preserveState: true, preserveScroll: true });
  }

  function alternarOrdem() {
    filtrar(filtros.etapa, filtros.todas, !!filtros.atrasadas, porPrazo ? 'recentes' : 'prazo');
  }

  async function avancar(os: OrdemRow, para: string) {
    setMovendo(os.id);
    setErro(null);
    try {
      const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const res = await fetch(`/comunicacao-visual/api/os/${os.id}/etapa`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ etapa: para }),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok) throw new Error(data?.message || `Não consegui mudar a etapa agora (erro ${res.status}).`);
      router.reload({ only: ['ordens', 'contagem'] });
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha ao mudar a etapa.');
    } finally {
      setMovendo(null);
    }
  }

  const colunas: ColumnDef<OrdemRow>[] = [
    {
      // UC-CVOSF-01: o número abre a ficha da OS (peças, arquivos, produção, instalação).
      accessorKey: 'numero',
      header: 'OS',
      meta: { mono: true },
      cell: ({ row }) => (
        <Link href={`/comunicacao-visual/ordens/${row.original.id}`} className="text-primary underline-offset-2 hover:underline">
          {row.original.numero}
        </Link>
      ),
    },
    { id: 'cliente', header: 'Cliente', cell: ({ row }) => row.original.cliente ?? '—' },
    { id: 'orcamento', header: 'Orçamento', meta: { mono: true }, cell: ({ row }) => row.original.orcamento ?? 'Avulsa' },
    {
      id: 'etapa',
      header: 'Etapa',
      cell: ({ row }) => (
        <Inline gap={1} wrap>
          <Badge variant={row.original.etapa === 'concluida' ? 'success' : row.original.etapa === 'cancelada' ? 'neutral' : 'info'}>
            {ROTULO[row.original.etapa] ?? row.original.etapa}
          </Badge>
          {row.original.pronta_ha_dias != null && row.original.pronta_ha_dias > 0 && (
            <Badge variant={row.original.pronta_ha_dias >= DIAS_ESPERANDO ? 'warning' : 'neutral'} data-testid={`espera-${row.original.id}`}>
              Esperando há {row.original.pronta_ha_dias} {row.original.pronta_ha_dias === 1 ? 'dia' : 'dias'}
            </Badge>
          )}
          {row.original.parada_ha_dias != null && (
            <Badge variant={row.original.parada_ha_dias > DIAS_ESPERANDO ? 'warning' : 'neutral'}>
              Parada pelo cliente há {row.original.parada_ha_dias} {row.original.parada_ha_dias === 1 ? 'dia' : 'dias'}
            </Badge>
          )}
          {row.original.prateleira && <span className="text-xs text-muted-foreground">Prateleira {row.original.prateleira}</span>}
        </Inline>
      ),
    },
    {
      id: 'data',
      header: 'Prazo / entregue',
      meta: { mono: true },
      cell: ({ row }) =>
        row.original.concluida_em ? (
          dataBr(row.original.concluida_em)
        ) : (
          <Inline gap={1}>
            <span>{dataBr(row.original.prazo)}</span>
            {estaAtrasada(row.original, hoje) && (
              <Badge variant="danger" data-testid={`atrasada-${row.original.id}`}>
                Atrasada
              </Badge>
            )}
          </Inline>
        ),
    },
    {
      id: 'acoes',
      header: '',
      cell: ({ row }) =>
        podeAvancar && row.original.proximas.length > 0 ? (
          <Inline gap={1}>
            {row.original.proximas.map((para) => (
              <Button
                key={para}
                type="button"
                size="sm"
                variant={para === 'concluida' ? 'default' : 'outline'}
                disabled={movendo === row.original.id}
                onClick={() => avancar(row.original, para)}
              >
                {rotuloAcao(para)}
              </Button>
            ))}
          </Inline>
        ) : null,
    },
  ];

  const ativo = filtros.etapa ?? (filtros.atrasadas ? 'atrasadas' : filtros.todas ? 'todas' : 'abertas');

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader
          leading={<ClipboardList className="h-5 w-5 text-primary" aria-hidden="true" />}
          title="Ordens de serviço"
          subtitle="As OS que nasceram dos orçamentos aprovados, da arte até a entrega."
          below={<ModuleTabs modulo="Comunicação Visual" />}
        />
      </div>

      <div className="space-y-4 p-6">
        <div data-contract="filtros">
          <Inline gap={2} className="flex-wrap" role="group" aria-label="Filtrar por etapa">
            <Button type="button" size="sm" variant={ativo === 'abertas' ? 'default' : 'outline'} onClick={() => filtrar(null)}>
              Em aberto
            </Button>
            <Button
              type="button"
              size="sm"
              variant={ativo === 'atrasadas' ? 'default' : 'outline'}
              onClick={() => filtrar(null, false, true)}
            >
              Atrasadas
              {contagem?.atrasadas != null && <span className="ml-1.5 tabular-nums opacity-70">{contagem.atrasadas}</span>}
            </Button>
            {ETAPAS.map(([valor, rotulo]) => (
              <Button
                key={valor}
                type="button"
                size="sm"
                variant={ativo === valor ? 'default' : 'outline'}
                onClick={() => filtrar(valor)}
              >
                {rotulo}
                {contagem?.[valor] != null && <span className="ml-1.5 tabular-nums opacity-70">{contagem[valor]}</span>}
              </Button>
            ))}
            <Button type="button" size="sm" variant={ativo === 'todas' ? 'default' : 'outline'} onClick={() => filtrar(null, true)}>
              Todas
            </Button>
            {!filtros.atrasadas && (
              <Button type="button" size="sm" variant="ghost" aria-pressed={porPrazo} onClick={alternarOrdem}>
                {porPrazo ? 'Mais novas primeiro' : 'Prazo mais perto primeiro'}
              </Button>
            )}
          </Inline>
        </div>

        {erro && (
          <Alert variant="destructive">
            <AlertDescription>{erro}</AlertDescription>
          </Alert>
        )}

        <div data-contract="lista">
          <Deferred data="ordens" fallback={<Skeleton className="h-48 w-full" />}>
            <DataTable
              caption="Ordens de serviço da gráfica"
              columns={colunas}
              data={ordens ?? []}
              showSearch={false}
              emptyMessage="Nenhuma OS nesta etapa. A OS nasce quando um orçamento é aprovado."
            />
          </Deferred>
          <p className="mt-3 text-xs text-muted-foreground">
            A OS nasce em <Link href="/comunicacao-visual" className="underline">Orçamento</Link> ao aprovar; a instalação é
            agendada em <Link href="/comunicacao-visual/agenda" className="underline">Agenda de instalação</Link>.
          </p>
        </div>
      </div>
    </>
  );
}

Ordens.layout = (page: ReactNode) => (
  <AppShellV2
    title="Comunicação Visual"
    breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Ordens de serviço' }]}
  >
    {page}
  </AppShellV2>
);
