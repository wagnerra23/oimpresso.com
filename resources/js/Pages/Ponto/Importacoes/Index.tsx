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
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { formatBytes } from '@/Lib/utils';

import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { Inline } from '@/Components/layout';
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
}

/**
 * Normaliza estado vindo do backend (ESTADO_PENDENTE etc.) para os values
 * mapeados no StatusBadge kind='importacao' (pendente/processando/sucesso/erro).
 */
function normalizeEstado(s: string): string {
  const raw = (s ?? '').replace('ESTADO_', '').toLowerCase();
  if (raw === 'concluido') return 'sucesso';
  if (raw === 'falhou') return 'erro';
  return raw;
}

export default function ImportacoesIndex({ importacoes }: Props) {
  return (
    <>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="importacoes" />
        <Inline gap={2} justify="end">
          <PageHeaderPrimary label="Nova importação" onClick={() => router.visit('/ponto/importacoes/novo')} />
        </Inline>

        <Card data-contract="importacoes-historico-de-importacoes">
          <CardContent className="p-0">
            {importacoes.data.length === 0 ? (
              <EmptyState
                icon="file-up"
                title="Nenhuma importação"
                description="Faça upload do primeiro arquivo AFD/AFDT exportado do REP (relógio de ponto)."
                action={
                  <Button asChild size="sm">
                    <Link href="/ponto/importacoes/novo">
                      <Plus size={14} className="mr-1.5" /> Fazer primeira importação
                    </Link>
                  </Button>
                }
              />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="border-b border-border bg-muted/30 text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium">Arquivo</th>
                      <th scope="col" className="text-left p-3 font-medium">Tipo</th>
                      <th scope="col" className="text-right p-3 font-medium">Tamanho</th>
                      <th scope="col" className="text-left p-3 font-medium">Estado</th>
                      <th scope="col" className="text-right p-3 font-medium">Linhas</th>
                      <th scope="col" className="text-left p-3 font-medium">Por</th>
                      <th scope="col" className="text-left p-3 font-medium">Quando</th>
                      <th scope="col" className="text-right p-3 font-medium"><span className="sr-only">Ações</span></th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {importacoes.data.map((i) => (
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
                          {i.linhas_criadas}/{i.linhas_processadas}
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
              <div className="flex items-center justify-between border-t border-border p-3 text-xs">
                <span className="text-muted-foreground">
                  Página {importacoes.current_page}/{importacoes.last_page} · {importacoes.total}
                </span>
                <div className="flex gap-1">
                  {importacoes.links.map((link, i) => (
                    <Button
                      key={i}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      className="h-7 min-w-8 px-2 text-xs"
                      disabled={!link.url}
                      // D-14: partial reload — paginação só re-busca a página da lista
                      onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ['importacoes'] })}
                    >
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Button>
                  ))}
                </div>
              </div>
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
