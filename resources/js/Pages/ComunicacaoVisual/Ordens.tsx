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
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Recusa } from './_components/campo';
import { ETAPAS, paradaHa, perguntaDeSeguir, ROTULO_ETAPA, rotuloAcao } from './_lib/etapa';
import { useTelaEstreita } from '@/Hooks/useTelaEstreita';
import { Inline, Stack } from '@/Components/layout';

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
  /** Por que a próxima etapa seria recusada: a lista diz e leva à ficha, em vez de oferecer o botão. */
  segura?: string | null;
  /** O orçamento cobrou instalação: o destaque é instalar, não entregar no balcão. */
  vai_instalar?: boolean;
  /** 'agendar' = em Instalação sem ida marcada; 'aberta' = ida por concluir, e entregar seria recusado. */
  instalacao?: 'agendar' | 'aberta' | null;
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

/** A partir de quantos dias a peça pronta e não retirada chama atenção. */
const DIAS_ESPERANDO = 7;
const SEM_OS = 'Nenhuma OS nesta etapa. A OS nasce quando um orçamento é aprovado.';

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
  const estreita = useTelaEstreita();
  const tamanho = estreita ? 'default' : 'sm'; // no celular o dedo precisa de alvo maior
  const { pedir, dialogo } = useConfirmarAcao();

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

  async function avancar(os: OrdemRow, para: string, mesmoAssim = false) {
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
        body: JSON.stringify({ etapa: para, ...(mesmoAssim ? { mesmo_assim: true } : {}) }),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok && data?.confirmar === true) { // falta receber ou refazer algo: a pessoa decide (UC-CVFIC-04)
        pedir(perguntaDeSeguir(para, data.message, () => void avancar(os, para, true)));
        return;
      }
      if (!res.ok) throw new Error(data?.message || `Não consegui mudar a etapa agora (erro ${res.status}).`);
      router.reload({ only: ['ordens', 'contagem'] });
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha ao mudar a etapa.');
    } finally {
      setMovendo(null);
    }
  }

  const numero = (os: OrdemRow) => (
    <Link href={`/comunicacao-visual/ordens/${os.id}`} className="whitespace-nowrap text-primary underline-offset-2 hover:underline">
      {os.numero}
    </Link>
  );
  const situacao = (os: OrdemRow) => (
    <Inline gap={1} wrap>
      <Badge variant={os.etapa === 'concluida' ? 'success' : os.etapa === 'cancelada' ? 'neutral' : 'info'}>{ROTULO_ETAPA[os.etapa] ?? os.etapa}</Badge>
      {os.pronta_ha_dias != null && os.pronta_ha_dias > 0 && (
        <Badge variant={os.pronta_ha_dias >= DIAS_ESPERANDO ? 'warning' : 'neutral'} data-testid={`espera-${os.id}`}>
          Esperando há {os.pronta_ha_dias} {os.pronta_ha_dias === 1 ? 'dia' : 'dias'}
        </Badge>
      )}
      {os.parada_ha_dias != null && <Badge variant={os.parada_ha_dias > DIAS_ESPERANDO ? 'warning' : 'neutral'}>Parada pelo cliente {paradaHa(os.parada_ha_dias)}</Badge>}
      {os.prateleira && <span className="text-xs text-muted-foreground">Prateleira {os.prateleira}</span>}
    </Inline>
  );
  const prazo = (os: OrdemRow) =>
    os.concluida_em ? (
      dataBr(os.concluida_em)
    ) : (
      <Inline gap={1}>
        <span>{dataBr(os.prazo)}</span>
        {estaAtrasada(os, hoje) && <Badge variant="danger" data-testid={`atrasada-${os.id}`}>Atrasada</Badge>}
      </Inline>
    );
  // Uma ação em destaque por OS: com instalação vendida, é instalar.
  const acoes = (os: OrdemRow) => {
    if (!podeAvancar || os.proximas.length === 0) return null;
    if (os.segura) {
      return (
        <Inline gap={2} wrap>
          <span className="text-sm text-muted-foreground">{os.segura}</span>
          <Button type="button" size={tamanho} variant="outline" asChild>
            <Link href={`/comunicacao-visual/ordens/${os.id}`}>Resolver</Link>
          </Button>
        </Inline>
      );
    }
    const destaque = os.instalacao === 'agendar' ? null : os.vai_instalar && os.proximas.includes('instalacao') ? 'instalacao' : 'concluida';
    const oferece = os.instalacao === 'aberta' ? os.proximas.filter((para) => para !== 'concluida') : os.proximas;
    return (
      <Inline gap={1} wrap>
        {os.instalacao === 'agendar' && <Button size={tamanho} asChild><Link href={`/comunicacao-visual/agenda?os=${os.id}`}>Agendar instalação</Link></Button>}
        {os.instalacao === 'aberta' && <Button size={tamanho} asChild><Link href={`/comunicacao-visual/ordens/${os.id}`}>Ver a instalação</Link></Button>}
        {oferece.map((para) => (
          <Button key={para} type="button" size={tamanho} variant={para === destaque ? 'default' : 'outline'} disabled={movendo === os.id} onClick={() => void avancar(os, para)}>
            {rotuloAcao(para)}
          </Button>
        ))}
      </Inline>
    );
  };

  const colunas: ColumnDef<OrdemRow>[] = [
    // UC-CVOSF-01: o número abre a ficha da OS (peças, arquivos, produção, instalação).
    { accessorKey: 'numero', header: 'OS', meta: { mono: true }, cell: ({ row }) => numero(row.original) },
    { id: 'cliente', header: 'Cliente', cell: ({ row }) => row.original.cliente ?? '—' },
    { id: 'orcamento', header: 'Orçamento', meta: { mono: true }, cell: ({ row }) => <span className="whitespace-nowrap">{row.original.orcamento ?? 'Avulsa'}</span> },
    { id: 'etapa', header: 'Etapa', cell: ({ row }) => situacao(row.original) },
    { id: 'data', header: 'Prazo / entregue', meta: { mono: true }, cell: ({ row }) => prazo(row.original) },
    { id: 'acoes', header: '', cell: ({ row }) => acoes(row.original) },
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

        <Recusa erro={erro} contrato="erro" />
        {dialogo}

        <div data-contract="lista">
          <Deferred data="ordens" fallback={<Skeleton className="h-48 w-full" />}>
            {estreita ? (
              // No celular cada OS é um cartão: prazo e botão à vista, sem rolar de lado (UC-CVFIC-16).
              (ordens ?? []).length === 0 ? <p className="text-sm text-muted-foreground">{SEM_OS}</p> : (
                <Stack asChild gap={3}>
                  <ul aria-label="Ordens de serviço da gráfica">
                    {(ordens ?? []).map((os) => (
                      <li key={os.id} className="rounded-lg border border-border bg-card p-4">
                        <Stack gap={2}>
                          <Inline justify="between" gap={2} className="font-mono text-sm">{numero(os)}{prazo(os)}</Inline>
                          <span className="font-medium">{os.cliente ?? 'Cliente não informado'}</span>
                          {situacao(os)}
                          {acoes(os)}
                        </Stack>
                      </li>
                    ))}
                  </ul>
                </Stack>
              )
            ) : (
              <DataTable caption="Ordens de serviço da gráfica" columns={colunas} data={ordens ?? []} showSearch={false} emptyMessage={SEM_OS} />
            )}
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
