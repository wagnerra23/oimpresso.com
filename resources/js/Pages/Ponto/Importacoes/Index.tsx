// @docvault
//   tela: /ponto/importacoes
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-009, US-PONT-010, US-PONT-011
//   rules: R-PONT-001
//   adrs: 0004
//   tests: Modules/PontoWr2/Tests/Feature/ImportacoesIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ArrowRight, Plus } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import Toolbar from '@/Components/shared/Toolbar';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { formatBytes } from '@/Lib/utils';

import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { useFiltrosNoServidor } from '@/Pages/Ponto/_shared/filtrosNoServidor';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { PageHeaderPrimary } from '@/Components/PageHeader';
import StatusBadge from '@/Components/shared/StatusBadge';
import EmptyState from '@/Components/shared/EmptyState';

interface Importacao {
  id: number;
  tipo: string;
  nome_arquivo: string;
  tamanho_bytes: number;
  estado: string;
  linhas_processadas: number;
  linhas_criadas: number;
  created_at: string | null;
  created_at_human: string | null;
  usuario: string | null;
}

interface Props {
  importacoes: {
    data: Importacao[];
    total: number;
    current_page: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  /** Busca, estado e ordem aplicados pelo SERVIDOR — valem para todas as páginas (onda F backend). */
  filtros?: { q: string | null; estado: string | null; ordem: 'recentes' | 'antigas' | 'arquivo' };
}

const FILTROS_PADRAO: NonNullable<Props['filtros']> = { q: null, estado: null, ordem: 'recentes' };
const ONLY_LISTA = ['importacoes', 'filtros'];

/**
 * Normaliza estado vindo do backend (ESTADO_PENDENTE etc.) para os values
 * mapeados no StatusBadge kind='importacao' (pendente/processando/sucesso/erro).
 */
function normalizeEstado(s: string): string {
  const raw = (s ?? '').replace('ESTADO_', '').toLowerCase();
  // O que o AfdParserService grava é CONCLUIDA / CONCLUIDA_COM_ERROS / FALHOU; `concluido` fica
  // por compatibilidade. Mesmo agrupamento do filtro do servidor (ImportacaoController::ESTADOS_DO_FILTRO).
  if (raw === 'concluido' || raw === 'concluida') return 'sucesso';
  if (raw === 'falhou' || raw === 'concluida_com_erros') return 'erro';
  return raw;
}

// Rótulo humano dos estados normalizados — o mesmo vocabulário do StatusBadge kind='importacao'.
const ESTADOS: Array<{ value: string; label: string }> = [
  { value: 'pendente', label: 'Pendente' },
  { value: 'processando', label: 'Processando' },
  { value: 'sucesso', label: 'Sucesso' },
  { value: 'erro', label: 'Erro' },
];

export default function ImportacoesIndex({ importacoes, filtros = FILTROS_PADRAO }: Props) {
  // Filtro por estado, busca pelo nome do arquivo e ordem vão ao SERVIDOR (onda F backend,
  // 2026-12-14): valem para todas as importações, e a paginação leva os filtros na query string.
  const { q, setQ, aplicar, limparTudo } = useFiltrosNoServidor('/ponto/importacoes', filtros, ONLY_LISTA);
  const estado = filtros.estado ?? '';
  const filtrando = !!(filtros.q || filtros.estado);
  const linhas = importacoes.data;
  const setEstado = (v: string) => aplicar({ estado: v || null });
  const limpar = () => limparTudo();

  return (
    <>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="importacoes" />
        <Inline gap={2} justify="end">
          <PageHeaderPrimary label="Nova importação" onClick={() => router.visit('/ponto/importacoes/novo')} />
        </Inline>

        {(importacoes.data.length > 0 || filtrando) && (
          <div className="overflow-hidden rounded-lg border border-border bg-card">
            <Toolbar label="Filtros das importações" bordered={false}>
              <Stack asChild gap={1} className="min-w-0 flex-[1_1_240px] text-xs text-muted-foreground">
              <label htmlFor="importacoes-busca">
                Buscar arquivo
                <Input
                  id="importacoes-busca"
                  type="search"
                  placeholder="Nome do arquivo AFD"
                  value={q}
                  onChange={(e) => setQ(e.target.value)}
                  onKeyDown={(e) => { if (e.key === 'Escape') setQ(''); }}
                  className="h-8"
                />
              </label>
              </Stack>
              <Inline role="group" aria-label="Estado da importação" gap={1} align="end" wrap>
                <Button
                  type="button"
                  size="sm"
                  variant={estado === '' ? 'default' : 'outline'}
                  aria-pressed={estado === ''}
                  className="h-8 text-xs"
                  onClick={() => setEstado('')}
                >
                  Todas
                </Button>
                {ESTADOS.map((e) => (
                  <Button
                    key={e.value}
                    type="button"
                    size="sm"
                    variant={estado === e.value ? 'default' : 'outline'}
                    aria-pressed={estado === e.value}
                    className="h-8 text-xs"
                    onClick={() => setEstado(estado === e.value ? '' : e.value)}
                  >
                    {e.label}
                  </Button>
                ))}
              </Inline>
              <Stack asChild gap={1} className="min-w-[150px] text-xs text-muted-foreground">
              <label htmlFor="importacoes-ordem">
                Ordenar por
                <Select value={filtros.ordem} onValueChange={(v) => aplicar({ ordem: v })}>
                  <SelectTrigger id="importacoes-ordem" className="h-8"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="recentes">Mais recentes</SelectItem>
                    <SelectItem value="antigas">Mais antigas</SelectItem>
                    <SelectItem value="arquivo">Nome do arquivo</SelectItem>
                  </SelectContent>
                </Select>
              </label>
              </Stack>
              {(filtrando || q) && (
                <Button type="button" size="sm" variant="ghost" className="h-8 self-end text-xs" onClick={limpar}>
                  Limpar
                </Button>
              )}
            </Toolbar>
            <p role="status" aria-live="polite" className="border-t border-border px-3 py-1.5 text-[11px] text-muted-foreground">
              {filtrando
                ? `${importacoes.total} importação(ões) encontrada(s) em todas as páginas`
                : `${importacoes.total} importação(ões)`}
            </p>
          </div>
        )}

        <Card data-contract="importacoes-historico-de-importacoes">
          <CardContent className="p-0">
            {importacoes.data.length === 0 && !filtrando ? (
              <EmptyState
                icon="file-up"
                title="Nenhuma importação"
                description="Exporte o arquivo AFD/AFDT no relógio de ponto (REP) e envie aqui — as marcações entram no espelho dos colaboradores."
                action={
                  <Button asChild size="sm">
                    <Link href="/ponto/importacoes/novo">
                      <Plus size={14} className="mr-1.5" /> Fazer primeira importação
                    </Link>
                  </Button>
                }
              />
            ) : linhas.length === 0 ? (
              <EmptyState
                icon="search-x"
                variant="search"
                title="Nenhum resultado"
                description="Nenhuma importação com esse filtro. Limpe a busca ou escolha outro estado."
                action={<Button size="sm" variant="outline" onClick={limpar}>Limpar filtros</Button>}
              />
            ) : (
              <div className="max-h-[70vh] overflow-auto">
                <table className="w-full text-sm">
                  <thead className="sticky top-0 z-[1] border-b border-border bg-muted text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium">Arquivo</th>
                      <th scope="col" className="text-left p-3 font-medium">Tipo</th>
                      <th scope="col" className="text-right p-3 font-medium">Tamanho</th>
                      <th scope="col" className="text-left p-3 font-medium">Estado</th>
                      <th scope="col" className="text-right p-3 font-medium">
                        Linhas <span className="sr-only">(marcações criadas de linhas lidas)</span>
                      </th>
                      <th scope="col" className="text-left p-3 font-medium">Por</th>
                      <th scope="col" className="text-left p-3 font-medium">Quando</th>
                      <th scope="col" className="text-right p-3 font-medium"><span className="sr-only">Ações</span></th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {linhas.map((i) => (
                      <tr key={i.id} className="hover:bg-accent/30">
                        <td className="p-3 font-mono text-xs">{i.nome_arquivo}</td>
                        <td className="p-3 text-xs">
                          <Badge variant="outline" className="text-[10px]">{i.tipo}</Badge>
                        </td>
                        <td className="p-3 text-right font-mono text-xs tabular-nums">{formatBytes(i.tamanho_bytes)}</td>
                        <td className="p-3">
                          <StatusBadge kind="importacao" value={normalizeEstado(i.estado)} />
                        </td>
                        <td className="p-3 text-right font-mono text-xs tabular-nums">
                          {i.linhas_criadas.toLocaleString('pt-BR')}
                          <small className="block font-sans text-[10.5px] text-muted-foreground">
                            de {i.linhas_processadas.toLocaleString('pt-BR')} lidas
                          </small>
                        </td>
                        <td className="p-3 text-xs text-muted-foreground">{i.usuario ?? '—'}</td>
                        <td className="p-3 text-xs text-muted-foreground" title={i.created_at ?? ''}>
                          {i.created_at_human ?? '—'}
                        </td>
                        <td className="p-3 text-right">
                          <Button size="sm" variant="outline" asChild>
                            <Link href={`/ponto/importacoes/${i.id}`} aria-label={`Ver importação ${i.nome_arquivo}`} className="text-xs gap-1">
                              Ver <ArrowRight size={12} aria-hidden />
                            </Link>
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {importacoes.last_page > 1 && (
              <Inline justify="between" className="border-t border-border p-3 text-xs">
                <span className="text-muted-foreground">
                  Página {importacoes.current_page} de {importacoes.last_page} · {importacoes.total} importações
                </span>
                <Inline asChild gap={1}><nav aria-label="Páginas de importações">
                  {importacoes.links.map((link, i) => (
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
                </nav></Inline>
              </Inline>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  );
}

ImportacoesIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Importações AFD" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Importações' }]}>
    {page}
  </AppShellV2>
);
