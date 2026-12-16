// @docvault
//   tela: /ponto/banco-horas
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-002
//   rules: R-PONT-001
//   adrs: arq/0001
//   tests: Modules/PontoWr2/Tests/Feature/BancoHorasIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useMemo, type ReactNode } from 'react';
import { ArrowDown, ArrowRight, ArrowUp, ArrowUpDown } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import { cn, formatMinutes } from '@/Lib/utils';

import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import PontoErroCarga from '@/Pages/Ponto/_shared/PontoErroCarga';
import { useFalhaDoDeferido } from '@/Pages/Ponto/_shared/falhaDoDeferido';
import { useFiltrosNoServidor } from '@/Pages/Ponto/_shared/filtrosNoServidor';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';

interface Saldo {
  colaborador_id: number;
  matricula: string | null;
  nome: string;
  saldo_minutos: number;
  atualizado_em: string | null;
}

interface Paginated {
  data: Saldo[];
  total: number;
  current_page: number;
  last_page: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface Totais {
  credito_total: number;
  debito_total: number;
  colaboradores_credito: number;
  colaboradores_debito: number;
}

type Ordem = 'saldo_desc' | 'saldo_asc' | 'nome' | 'matricula';

interface Filtros {
  q: string | null;
  ordem: Ordem;
}

interface Props {
  // saldos e totais vêm via Inertia::defer — undefined no first render
  saldos?: Paginated;
  totais?: Totais;
  /** Busca e ordem aplicadas pelo SERVIDOR — valem para todas as páginas (onda F backend). */
  filtros?: Filtros;
}

const FILTROS_PADRAO: Filtros = { q: null, ordem: 'saldo_desc' };
// `totais` fica fora: é o agregado da empresa inteira e não muda com a busca.
const ONLY_LISTA = ['saldos', 'filtros'];

const botaoOrdem = 'inline-flex items-center gap-1 rounded hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

const TOTAIS_FALLBACK: Totais = {
  credito_total: 0, debito_total: 0, colaboradores_credito: 0, colaboradores_debito: 0,
};

export default function BancoHorasIndex({ saldos, totais, filtros = FILTROS_PADRAO }: Props) {
  // Guardas defensivas (defesa dupla com o <Deferred>): props deferidas são
  // undefined no first render.
  const t = totais ?? TOTAIS_FALLBACK;
  const dados = saldos?.data;
  const rows = useMemo(() => dados ?? [], [dados]);
  const { falhou, tentarDeNovo } = useFalhaDoDeferido(['saldos', 'totais'], saldos === undefined);

  // Busca por nome/matrícula e ordem vão ao SERVIDOR (onda F backend, 2026-12-14): valem para todos
  // os saldos, não só a página. Nada de cálculo — o saldo exibido é o que o ledger gravou.
  const { q, setQ, aplicar } = useFiltrosNoServidor('/ponto/banco-horas', filtros, ONLY_LISTA);
  const filtrando = !!filtros.q;
  const ordem = filtros.ordem;
  // O cabeçalho "Saldo atual" alterna maior → menor → maior primeiro (o servidor sempre ordena).
  const proximaOrdem = () => aplicar({ ordem: ordem === 'saldo_desc' ? 'saldo_asc' : 'saldo_desc' });
  const ariaSort = ordem === 'saldo_asc' ? 'ascending' : ordem === 'saldo_desc' ? 'descending' : 'none';
    return (
    <>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="banco-horas" />

        <Deferred
          data={['saldos', 'totais']}
          fallback={falhou ? (
            <PontoErroCarga titulo="Não foi possível carregar o banco de horas" tentarDeNovo={tentarDeNovo} />
          ) : (
            <div className="space-y-4">
              <Grid cols={4} gap={3}>
                {Array.from({ length: 4 }).map((_, i) => (
                  <Skeleton key={i} className="h-24 w-full" />
                ))}
              </Grid>
              <Skeleton className="h-64 w-full" />
            </div>
          )}
        >
        <KpiGrid cols={4}>
          <KpiCard
            label="Crédito total"
            value={formatMinutes(t.credito_total)}
            icon="trending-up"
            tone="success"
          />
          <KpiCard
            label="Débito total"
            value={formatMinutes(t.debito_total)}
            icon="trending-down"
            tone="danger"
          />
          <KpiCard
            label="Com crédito"
            value={t.colaboradores_credito}
            icon="users"
            tone="success"
            description="Colaboradores com saldo positivo"
          />
          <KpiCard
            label="Com débito"
            value={t.colaboradores_debito}
            icon="users"
            tone="danger"
            description="Colaboradores com saldo negativo"
          />
        </KpiGrid>

        <Card data-contract="bancohoras-saldos-por-colaborador">
          <CardContent className="p-0">
            {(rows.length > 0 || filtrando) && (
              <Inline gap={2} align="end" wrap className="border-b border-border p-3">
                <Stack asChild gap={1} className="min-w-0 flex-[1_1_240px] text-xs text-muted-foreground">
                <label htmlFor="bh-busca">
                  Buscar colaborador
                  <Input
                    id="bh-busca"
                    type="search"
                    placeholder="Nome ou matrícula"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    onKeyDown={(e) => { if (e.key === 'Escape') setQ(''); }}
                    className="h-8"
                  />
                </label>
                </Stack>
                <p role="status" aria-live="polite" className="pb-1.5 text-[11px] text-muted-foreground">
                  {filtrando
                    ? `${saldos?.total ?? 0} encontrado(s) em todos os saldos · os totais acima são da empresa toda`
                    : `${saldos?.total ?? 0} colaborador(es) com saldo`}
                </p>
              </Inline>
            )}
            {rows.length === 0 && !filtrando ? (
              <EmptyState
                icon="piggy-bank"
                title="Nenhum saldo registrado"
                description="O saldo aparece aqui quando a apuração diária registra crédito ou débito de quem usa banco de horas. Confira em Colaboradores quem tem o banco de horas ligado."
                action={
                  <Button asChild size="sm" variant="outline">
                    <Link href="/ponto/colaboradores">Ir para Colaboradores</Link>
                  </Button>
                }
              />
            ) : rows.length === 0 ? (
              <EmptyState
                icon="search-x"
                variant="search"
                title="Nenhum resultado"
                description={`Nenhum colaborador com “${filtros.q ?? ''}” no nome ou na matrícula.`}
                action={<Button size="sm" variant="outline" onClick={() => { setQ(''); aplicar({ q: null }); }}>Limpar busca</Button>}
              />
            ) : (
              <div className="max-h-[70vh] overflow-auto">
                <table className="w-full text-sm">
                  <thead className="sticky top-0 z-[1] border-b border-border bg-muted text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium" aria-sort={ordem === 'matricula' ? 'ascending' : 'none'}>
                        <button type="button" onClick={() => aplicar({ ordem: 'matricula' })} className={botaoOrdem} title="Ordenar pela matrícula">
                          Matrícula {ordem === 'matricula' ? <ArrowUp size={12} aria-hidden /> : <ArrowUpDown size={12} aria-hidden />}
                        </button>
                      </th>
                      <th scope="col" className="text-left p-3 font-medium" aria-sort={ordem === 'nome' ? 'ascending' : 'none'}>
                        <button type="button" onClick={() => aplicar({ ordem: 'nome' })} className={botaoOrdem} title="Ordenar pelo nome">
                          Colaborador {ordem === 'nome' ? <ArrowUp size={12} aria-hidden /> : <ArrowUpDown size={12} aria-hidden />}
                        </button>
                      </th>
                      <th scope="col" className="text-right p-3 font-medium" aria-sort={ariaSort}>
                        <button
                          type="button"
                          onClick={proximaOrdem}
                          className={botaoOrdem}
                          title="Ordenar pelo saldo"
                        >
                          Saldo atual
                          {ordem === 'saldo_desc' ? <ArrowDown size={12} aria-hidden /> : ordem === 'saldo_asc' ? <ArrowUp size={12} aria-hidden /> : <ArrowUpDown size={12} aria-hidden />}
                        </button>
                      </th>
                      <th scope="col" className="text-left p-3 font-medium">Atualizado</th>
                      <th scope="col" className="text-right p-3 font-medium">Ações</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rows.map((s) => (
                      <tr key={s.colaborador_id} className="hover:bg-accent/30 transition-colors">
                        <td className="p-3 font-mono text-xs">{s.matricula ?? '—'}</td>
                        <td className="p-3 font-medium">{s.nome}</td>
                        <td className={cn(
                          'p-3 text-right font-mono font-semibold tabular-nums',
                          s.saldo_minutos > 0 && 'text-success-fg',
                          s.saldo_minutos < 0 && 'text-destructive',
                        )}>
                          {formatMinutes(s.saldo_minutos)}
                          {/* a cor não é a única marca: o leitor de tela ouve se é crédito ou débito */}
                          {s.saldo_minutos !== 0 && (
                            <span className="sr-only">{s.saldo_minutos > 0 ? ' (crédito)' : ' (débito)'}</span>
                          )}
                        </td>
                        <td className="p-3 text-xs text-muted-foreground">{s.atualizado_em ?? '—'}</td>
                        <td className="p-3 text-right">
                          <Button size="sm" variant="outline" asChild>
                            <Link href={`/ponto/banco-horas/${s.colaborador_id}`} aria-label={`Movimentos do banco de horas de ${s.nome}`} className="text-xs gap-1">
                              Movimentos <ArrowRight size={12} aria-hidden />
                            </Link>
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {(saldos?.last_page ?? 1) > 1 && (
              <Inline justify="between" className="border-t border-border p-3 text-xs">
                <span className="text-muted-foreground">
                  Página {saldos?.current_page ?? 1} de {saldos?.last_page ?? 1} · {saldos?.total ?? 0} saldo(s)
                </span>
                <Inline asChild gap={1}><nav aria-label="Páginas de saldos">
                  {(saldos?.links ?? []).map((link, i) => (
                    <Button
                      key={i}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      className="h-7 min-w-8 px-2 text-xs"
                      disabled={!link.url}
                      aria-current={link.active ? 'page' : undefined}
                      // D-14: partial reload — paginação só re-busca `saldos`; `totais`
                      // (agregado por business, defer) não muda com a página e nem roda
                      onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ONLY_LISTA })}
                    >
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Button>
                  ))}
                </nav></Inline>
              </Inline>
            )}
          </CardContent>
        </Card>
        </Deferred>
      </div>
    </>
  );
}

BancoHorasIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Banco de Horas" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Banco de Horas' }]}>
    {page}
  </AppShellV2>
);
