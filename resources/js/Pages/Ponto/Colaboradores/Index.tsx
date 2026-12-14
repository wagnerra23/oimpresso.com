// @docvault
//   tela: /ponto/colaboradores
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-004
//   rules: R-PONT-001, R-PONT-003
//   adrs: arq/0002
//   tests: Modules/PontoWr2/Tests/Feature/ColaboradoresIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { Search } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import PageFilters from '@/Components/shared/PageFilters';
import EmptyState from '@/Components/shared/EmptyState';
import { redigirDigitos } from '@/Lib/format-br';

interface C {
  id: number;
  matricula: string | null;
  cpf: string | null;
  pis: string | null;
  nome: string;
  email: string | null;
  escala: string | null;
  controla_ponto: boolean;
  usa_banco_horas: boolean;
  admissao: string | null;
  desligamento: string | null;
}

interface Props {
  colaboradores: {
    data: C[];
    total: number;
    current_page: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  search: string | null;
  situacao: 'sem-pis' | null;
  /** Ordem aplicada pelo SERVIDOR (onda F backend) — vale para todas as páginas. */
  ordem?: Ordem;
}

type Ordem = 'matricula' | 'nome' | 'admissao';
const ONLY_LISTA = ['colaboradores', 'search', 'situacao', 'ordem'];

// Situação da lista. Só "Sem PIS cadastrado" está construída (UC-COLIDX-04); as demais do
// charter (Ativos · Só quem controla ponto · Desligados) entram com UC e teste próprios.
const SITUACAO_TODOS = 'todos';

export default function ColaboradoresIndex({ colaboradores, search, situacao, ordem = 'matricula' }: Props) {
  const [q, setQ] = useState(search ?? '');
  const semPis = situacao === 'sem-pis';

  // D-14: partial reload — só re-busca o que muda com a busca/situação
  const recarregar = (termo: string, sit: string | null, ord: Ordem = ordem) => {
    const params: Record<string, string> = {};
    if (termo) params.q = termo;
    if (sit) params.situacao = sit;
    if (ord !== 'matricula') params.ordem = ord;
    router.get('/ponto/colaboradores', params, {
      preserveState: true, preserveScroll: true, replace: true, only: ONLY_LISTA,
    });
  };

  useEffect(() => {
    const h = setTimeout(() => {
      if (q !== (search ?? '')) recarregar(q, situacao);
    }, 350);
    return () => clearTimeout(h);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q, search]);

  const trocarSituacao = (v: string) => recarregar(q, v === SITUACAO_TODOS ? null : v);

  const activeChips = [
    ...(q ? [{ label: `Busca: "${q}"`, onRemove: () => setQ('') }] : []),
    ...(semPis ? [{ label: 'Situação: Sem PIS cadastrado', onRemove: () => trocarSituacao(SITUACAO_TODOS) }] : []),
  ];

  const hasFilters = activeChips.length > 0;
  const limparTudo = () => {
    setQ('');
    recarregar('', null, 'matricula');
  };

  return (
    <>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="colaboradores" />

        <PageFilters activeChips={activeChips} onReset={hasFilters ? limparTudo : undefined} cols={3}>
          <div className="col-span-full md:col-span-1">
            <label htmlFor="colaboradores-busca" className="text-xs font-medium text-muted-foreground mb-1 block">Busca</label>
            <div className="flex items-center gap-2 rounded-md border border-input bg-background px-3 py-1.5 focus-within:ring-2 focus-within:ring-ring">
              <Search size={14} className="text-muted-foreground shrink-0" aria-hidden />
              <Input
                id="colaboradores-busca"
                type="search"
                value={q}
                onChange={(e) => setQ(e.target.value)}
                onKeyDown={(e) => { if (e.key === 'Escape') setQ(''); }}
                placeholder="Matrícula, nome ou CPF…"
                className="h-7 border-0 bg-transparent p-0 text-sm shadow-none focus-visible:ring-0"
              />
            </div>
          </div>
          <div>
            {/* htmlFor/id: o SelectTrigger do Radix é um <button role="combobox"> sem nome
                acessível próprio — mesma associação explícita de Intercorrencias/Index. */}
            <label htmlFor="filtro-situacao" className="text-xs font-medium text-muted-foreground mb-1 block">Situação</label>
            <Select value={situacao ?? SITUACAO_TODOS} onValueChange={trocarSituacao}>
              <SelectTrigger id="filtro-situacao"><SelectValue placeholder="Situação" /></SelectTrigger>
              <SelectContent>
                <SelectItem value={SITUACAO_TODOS}>Todos</SelectItem>
                <SelectItem value="sem-pis">Sem PIS cadastrado</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <label htmlFor="colaboradores-ordem" className="text-xs font-medium text-muted-foreground mb-1 block">Ordenar por</label>
            <Select value={ordem} onValueChange={(v) => recarregar(q, situacao, v as Ordem)}>
              <SelectTrigger id="colaboradores-ordem"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="matricula">Matrícula</SelectItem>
                <SelectItem value="nome">Nome</SelectItem>
                <SelectItem value="admissao">Admissão mais recente</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </PageFilters>

        <Card data-contract="colaboradores-colaboradores">
          <CardContent className="p-0">
            {colaboradores.data.length === 0 ? (
              <EmptyState
                icon={hasFilters ? 'search-x' : 'users'}
                title={hasFilters ? 'Nenhum colaborador encontrado' : 'Nenhum colaborador cadastrado'}
                description={
                  hasFilters
                    ? q
                      ? `Nenhum resultado para "${q}". Tente outro termo ou limpe a busca.`
                      : 'Nenhum colaborador com esse filtro — todos têm PIS cadastrado.'
                    : 'Cadastre os funcionários no módulo de RH — eles aparecem aqui sozinhos, prontos para configurar o ponto.'
                }
                variant={hasFilters ? 'search' : 'default'}
                action={hasFilters ? (
                  <Button variant="outline" size="sm" onClick={limparTudo}>{q ? 'Limpar busca' : 'Limpar filtros'}</Button>
                ) : undefined}
              />
            ) : (
              <div className="max-h-[70vh] overflow-auto">
                <table className="w-full text-sm">
                  <thead className="sticky top-0 z-[1] border-b border-border bg-muted text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium">Matrícula</th>
                      <th scope="col" className="text-left p-3 font-medium">Nome</th>
                      <th scope="col" className="text-left p-3 font-medium">CPF / PIS</th>
                      <th scope="col" className="text-left p-3 font-medium">Escala</th>
                      <th scope="col" className="text-center p-3 font-medium">Ponto</th>
                      <th scope="col" className="text-center p-3 font-medium">BH</th>
                      <th scope="col" className="text-right p-3 font-medium"><span className="sr-only">Ações</span></th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {colaboradores.data.map((c) => (
                      <tr key={c.id} className="hover:bg-accent/30">
                        <td className="p-3 font-mono text-xs">{c.matricula ?? '—'}</td>
                        <td className="p-3">
                          <div className="font-medium">{c.nome}</div>
                          {c.email && <div className="text-[10px] text-muted-foreground">{c.email}</div>}
                        </td>
                        {/* D-COLAB-CPF ([W] 2026-09-14, "é liberado ser igual ao protótipo"): lista é
                            tela de varredura, então minimização de dado é o default (LGPD). CPF e PIS
                            inteiros só no form de edição (Edit.tsx). A forma — últimos 3 dígitos — vem
                            de `prototipo-ui/cowork/Wagner/ponto-telas.jsx`, soberano no eixo FORMA
                            (ADR UI-0029). NÃO é controle de acesso: esse é permissão, e segue sendo. */}
                        <td className="p-3 text-xs font-mono">
                          <div>{redigirDigitos(c.cpf)}</div>
                          {c.pis ? (
                            <div className="text-[10px] text-muted-foreground">PIS {redigirDigitos(c.pis)}</div>
                          ) : (
                            /* PIS ausente é ACIONÁVEL, não cosmético: o AFD da Portaria 671/2021 é
                               chaveado por PIS, então colaborador sem PIS não importa marcação. */
                            <div className="text-[10px] text-warning">PIS não cadastrado</div>
                          )}
                        </td>
                        <td className="p-3 text-xs">{c.escala ?? '—'}</td>
                        <td className="p-3 text-center">
                          {c.controla_ponto ? (
                            <Badge className="text-[10px]">Sim</Badge>
                          ) : (
                            <span className="text-xs text-muted-foreground">Não</span>
                          )}
                        </td>
                        <td className="p-3 text-center">
                          {c.usa_banco_horas ? (
                            <Badge variant="secondary" className="text-[10px]">Sim</Badge>
                          ) : (
                            <span className="text-xs text-muted-foreground">Não</span>
                          )}
                        </td>
                        <td className="p-3 text-right">
                          <Button size="sm" variant="outline" asChild>
                            <Link href={`/ponto/colaboradores/${c.id}/editar`} aria-label={`Configurar ponto de ${c.nome}`} className="text-xs">Config</Link>
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {colaboradores.last_page > 1 && (
              <div className="flex items-center justify-between border-t border-border p-3 text-xs">
                <span className="text-muted-foreground">
                  Página {colaboradores.current_page}/{colaboradores.last_page} · {colaboradores.total}
                </span>
                <div className="flex gap-1">
                  {colaboradores.links.map((link, i) => (
                    <Button
                      key={i}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      className="h-7 min-w-8 px-2 text-xs"
                      disabled={!link.url}
                      aria-current={link.active ? 'page' : undefined}
                      // D-14: partial reload — paginação só re-busca a página filtrada
                      onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ONLY_LISTA })}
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

ColaboradoresIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Colaboradores" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Colaboradores' }]}>
    {page}
  </AppShellV2>
);
