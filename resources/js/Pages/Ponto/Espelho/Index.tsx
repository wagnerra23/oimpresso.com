// @docvault
//   tela: /ponto/espelho
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-007
//   rules: R-PONT-001, R-PONT-005
//   adrs: ui/0001
//   tests: Modules/PontoWr2/Tests/Feature/EspelhoIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import PontoErroCarga from '@/Pages/Ponto/_shared/PontoErroCarga';
import { useFalhaDoDeferido } from '@/Pages/Ponto/_shared/falhaDoDeferido';
import { Deferred, Link, router } from '@inertiajs/react';
import { useMemo, type ReactNode } from 'react';
import { AlertTriangle, Database, X } from 'lucide-react';
import { useFiltrosNoServidor } from '@/Pages/Ponto/_shared/filtrosNoServidor';
import { Inline } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import Toolbar from '@/Components/shared/Toolbar';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';

interface Colaborador {
  id: number;
  matricula: string | null;
  cpf: string | null;
  nome: string;
  email: string | null;
  /** Dias do mês com apuração em DIVERGENCIA — lido do que a apuração gravou (onda F backend). */
  divergencias?: number;
}

interface Filtros {
  q: string | null;
  ordem: 'matricula' | 'nome' | 'divergencias';
  divergencia: boolean;
}

const FILTROS_PADRAO: Filtros = { q: null, ordem: 'matricula', divergencia: false };

interface Paginated {
  data: Colaborador[];
  total: number;
  current_page: number;
  last_page: number;
  from?: number | null;
  to?: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface Props {
  // colaboradores vem via Inertia::defer — undefined no first render
  colaboradores?: Paginated;
  mes: string;
  /** Filtros aplicados pelo SERVIDOR (busca, só com divergência, ordem) — valem para todas as páginas. */
  filtros?: Filtros;
}

const ONLY_LISTA = ['colaboradores', 'mes', 'filtros'];

// Forma da `table.pt-tbl` do protótipo (ponto-page.css:58-68), só com tokens:
// th 11px uppercase .07em em --text-dim (--text-mute reprova AA), td 12.5px,
// sub-linha 10.5px, hover accent 5%.
const th = 'whitespace-nowrap border-b border-border px-2.5 py-2 text-left text-[11px] font-semibold uppercase tracking-[0.07em] text-[var(--text-dim)]';
const td = 'px-2.5 py-[7px] align-middle';

export default function EspelhoIndex({ colaboradores, mes, filtros = FILTROS_PADRAO }: Props) {
  // Guarda defensiva (defesa dupla com o <Deferred>): colaboradores é undefined
  // no first render.
  const dados = colaboradores?.data;
  const rows = useMemo(() => dados ?? [], [dados]);
  const total = colaboradores?.total ?? 0;
  const { falhou, tentarDeNovo } = useFalhaDoDeferido('colaboradores', colaboradores === undefined);

  // Busca, "só com divergência" e ordem vão ao SERVIDOR (onda F backend, 2026-12-14): valem para
  // todas as páginas, e a paginação leva os filtros na query string.
  const { q, setQ, aplicar, limparTudo } = useFiltrosNoServidor(
    '/ponto/espelho', { ...filtros, mes }, ONLY_LISTA,
  );
  const filtrando = !!(filtros.q || filtros.divergencia);
  // A contagem de divergências depende do mês: trocar o mês recarrega a lista também.
  const onMesChange = (novoMes: string) => aplicar({ mes: novoMes });

  return (
    <>
      {/* `ponto-root` e `pt-body` são ganchos de medição — os seletores do ALVO em
          governance/design/targets/ponto--espelho--index.secoes.json. Não têm CSS próprio. */}
      <div className="ponto-root mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="espelho" />

        <div className="pt-body space-y-4">
          {/* BARRA — `window.PtBarra` do protótipo: Toolbar do DS dentro da própria moldura.
              "Só com divergência" e a ordem vêm da apuração já gravada (onda F backend). Escala
              do protótipo segue fora: o controller não tem esse parâmetro (thread 33). */}
          <div className="overflow-hidden rounded-xl border border-border bg-card">
            <Toolbar label="Filtros do espelho" bordered={false}>
              <label htmlFor="mes" className="flex min-w-[150px] flex-col gap-1 text-xs text-muted-foreground">
                Mês de referência
                <Input
                  id="mes"
                  type="month"
                  value={mes}
                  onChange={(e) => onMesChange(e.target.value)}
                  className="h-8 w-40"
                />
              </label>
              <label htmlFor="espelho-busca" className="flex min-w-0 flex-[1_1_260px] flex-col gap-1 text-xs text-muted-foreground">
                Buscar
                <Input
                  id="espelho-busca"
                  type="search"
                  placeholder="Nome ou matrícula"
                  value={q}
                  onChange={(e) => setQ(e.target.value)}
                  onKeyDown={(e) => { if (e.key === 'Escape') setQ(''); }}
                  aria-describedby="espelho-busca-ajuda"
                  className="h-8"
                />
                <span id="espelho-busca-ajuda" className="text-[11px] text-[var(--text-dim)]">
                  Procura em todos os colaboradores. Esc limpa a busca.
                </span>
              </label>
              <label htmlFor="espelho-ordem" className="flex min-w-[170px] flex-col gap-1 text-xs text-muted-foreground">
                Ordenar por
                <Select value={filtros.ordem} onValueChange={(v) => aplicar({ ordem: v })}>
                  <SelectTrigger id="espelho-ordem" className="h-8"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="matricula">Matrícula</SelectItem>
                    <SelectItem value="nome">Nome</SelectItem>
                    <SelectItem value="divergencias">Mais divergências no mês</SelectItem>
                  </SelectContent>
                </Select>
              </label>
              <Button
                type="button"
                variant={filtros.divergencia ? 'default' : 'outline'}
                size="sm"
                className="self-end"
                aria-pressed={filtros.divergencia}
                onClick={() => aplicar({ divergencia: !filtros.divergencia })}
              >
                <AlertTriangle size={14} aria-hidden /> Só com divergência
              </Button>
              {(filtrando || q) && (
                <Button type="button" variant="outline" size="sm" className="self-end" onClick={() => limparTudo({ mes })}>
                  <X size={14} aria-hidden /> Limpar
                </Button>
              )}
            </Toolbar>
          </div>

          {/* LISTA — Card "Colaboradores" do protótipo, paginado no SERVIDOR (W11, ADR 0418). */}
          <div>
          <Deferred
            data="colaboradores"
            fallback={falhou
              ? <PontoErroCarga titulo="Não foi possível carregar os colaboradores" tentarDeNovo={tentarDeNovo} />
              : <Skeleton className="h-64 w-full" />}
          >
            <section aria-labelledby="espelho-colaboradores-titulo">
              <Card flush className="gap-3 py-4">
                <CardHeader>
                  <CardTitle
                    as="h2"
                    id="espelho-colaboradores-titulo"
                    badge={filtrando ? `(${total} encontrados)` : `(${total} ativos)`}
                  >
                    <Inline gap={2} align="center" className="min-w-0">
                      <Database size={15} aria-hidden />
                      <span>Colaboradores</span>
                    </Inline>
                  </CardTitle>
                </CardHeader>
                <CardContent>
                  {rows.length === 0 && !filtrando ? (
                    <EmptyState
                      icon="Users"
                      title="Nenhum colaborador com controle de ponto ativo"
                      description="O espelho é gerado para quem tem cadastro de ponto. Cadastre os colaboradores e as escalas para ver o espelho do mês."
                      action={
                        <Button asChild size="sm">
                          <Link href="/ponto/colaboradores">Ir para Colaboradores</Link>
                        </Button>
                      }
                    />
                  ) : rows.length === 0 ? (
                    <EmptyState
                      icon="search-x"
                      variant="search"
                      title="Nenhum resultado"
                      description={filtros.q
                        ? `Nenhum colaborador com “${filtros.q}” no nome ou na matrícula${filtros.divergencia ? ' e com divergência no mês' : ''}. Tente outro termo ou limpe os filtros.`
                        : 'Nenhum colaborador com divergência na apuração deste mês.'}
                      action={
                        <Button type="button" size="sm" variant="outline" onClick={() => limparTudo({ mes })}>
                          Limpar filtros
                        </Button>
                      }
                    />
                  ) : (
                    <div className="overflow-x-auto">
                      <table className="w-full text-[12.5px]">
                        <thead>
                          <tr>
                            <th scope="col" className={`${th} w-[92px]`}>Matrícula</th>
                            <th scope="col" className={th}>Colaborador</th>
                            <th scope="col" className={th}>CPF</th>
                            <th scope="col" className={th}>Divergências no mês</th>
                            <th scope="col" className={`${th} w-[120px] text-right`}>Ação</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                          {rows.map((c) => (
                            <tr key={c.id} className="transition-colors hover:bg-[color-mix(in_oklch,var(--accent)_5%,transparent)]">
                              <td className={`${td} font-mono text-[11.5px]`}>{c.matricula ?? '—'}</td>
                              <td className={td}>
                                <b className="font-semibold">{c.nome}</b>
                                <small className="block text-[10.5px] text-[var(--text-dim)]">{c.email ?? 'sem e-mail'}</small>
                              </td>
                              <td className={`${td} font-mono text-[11.5px]`}>{c.cpf ?? '—'}</td>
                              <td className={td}>
                                {/* Contagem da apuração JÁ gravada (estado DIVERGENCIA) — a mesma do
                                    aviso do espelho do colaborador. Ícone + texto: a cor não é a única marca. */}
                                {(c.divergencias ?? 0) > 0 ? (
                                  <Inline gap={1} align="center" className="text-warning">
                                    <AlertTriangle size={13} aria-hidden />
                                    <span>{c.divergencias} {c.divergencias === 1 ? 'dia' : 'dias'}</span>
                                  </Inline>
                                ) : (
                                  <span className="text-[var(--text-dim)]">Nenhuma</span>
                                )}
                              </td>
                              <td className={`${td} text-right`}>
                                <Button size="sm" asChild>
                                  <Link href={`/ponto/espelho/${c.id}?mes=${mes}`} aria-label={`Ver espelho de ${c.nome}`} className="text-xs">
                                    Ver espelho
                                  </Link>
                                </Button>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}

                  {/* Rodapé sempre visível, como o Pager do protótipo. Sem seletor de tamanho de
                      página: o servidor pagina em 25 (charter §Goals). */}
                  {total > 0 && (
                    <div className="flex items-center justify-between gap-2 border-t border-border px-3 pt-3 text-xs">
                      <span className="text-muted-foreground" role="status" aria-live="polite">
                        Mostrando <b>{colaboradores?.from ?? 0}</b>–<b>{colaboradores?.to ?? 0}</b> de <b>{total}</b> colaboradores
                      </span>
                      {(colaboradores?.last_page ?? 1) > 1 && (
                        <nav aria-label="Páginas de colaboradores" className="flex gap-1">
                          {(colaboradores?.links ?? []).map((link, i) => (
                            <Button
                              key={i}
                              variant={link.active ? 'default' : 'outline'}
                              size="sm"
                              className="h-7 min-w-8 px-2 text-xs"
                              disabled={!link.url}
                              aria-current={link.active ? 'page' : undefined}
                              // D-14: partial reload — paginação só re-busca a página da lista
                              onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ONLY_LISTA })}
                            >
                              <span dangerouslySetInnerHTML={{ __html: link.label }} />
                            </Button>
                          ))}
                        </nav>
                      )}
                    </div>
                  )}
                </CardContent>
              </Card>
            </section>
          </Deferred>
          </div>
        </div>
      </div>
    </>
  );
}

EspelhoIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Espelho de Ponto" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Espelho' }]}>
    {page}
  </AppShellV2>
);
