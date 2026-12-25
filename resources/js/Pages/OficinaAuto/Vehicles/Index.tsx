// @memcofre tela=/oficina-auto/veiculos module=OficinaAuto
// Veículos: os carros e caminhões dos clientes que passam pela oficina.
// Forma: prototipo-ui/cowork/Wagner/oficina-page.jsx §Veiculos, aprovado [W] 2026-12-22.
// Contrato em Index.charter.md + Index.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-index.md
//
//   Mostrar (com contagem) + busca + Novo veículo → tabela paginada no servidor. A linha abre a ficha.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Plus, Search, X } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import TabelaDeVeiculos, { type PaginaDeVeiculos } from './_components/TabelaDeVeiculos';

type Mostrar = 'todos' | 'oficina' | 'vencida' | 'sem';

const OPCOES: ReadonlyArray<{ id: Mostrar; label: string }> = [
  { id: 'todos', label: 'Todos' },
  { id: 'oficina', label: 'Na oficina agora' },
  { id: 'vencida', label: 'Com revisão vencida' },
  { id: 'sem', label: 'Sem próxima revisão' },
];

const ROTA = '/oficina-auto/veiculos';
const NOVA_OS = '/oficina-auto/ordens-servico/create';

interface Filtros {
  mostrar: Mostrar;
  q: string;
}

interface Props {
  filters: Filtros;
  pode: { cadastrar: boolean };
  veiculos?: PaginaDeVeiculos;
  contagens?: Record<Mostrar, number>;
}

export default function VehiclesIndex({ filters, pode, veiculos, contagens }: Props) {
  const [busca, setBusca] = useState(filters.q);
  const buscaRef = useRef<HTMLInputElement | null>(null);

  const ir = useCallback((f: Filtros, page = 1) => {
    router.get(ROTA, {
      mostrar: f.mostrar === 'todos' ? undefined : f.mostrar,
      q: f.q || undefined,
      page: page > 1 ? page : undefined,
    }, { preserveState: true, preserveScroll: true, replace: true, only: ['veiculos', 'filters'] });
  }, []);

  useEffect(() => {
    if (busca.trim() === filters.q) return;
    const t = setTimeout(() => ir({ ...filters, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      const alvo = e.target as HTMLElement | null;
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (alvo?.closest?.('input, textarea, select, [contenteditable="true"], [role="dialog"]')) return;
      if (e.key === '/') { e.preventDefault(); buscaRef.current?.focus(); }
      if (e.key.toLowerCase() === 'n') { e.preventDefault(); router.visit(NOVA_OS); }
    };
    window.addEventListener('keydown', tecla);
    return () => window.removeEventListener('keydown', tecla);
  }, []);

  const novo = pode.cadastrar ? (
    <Button variant="outline" size="sm" asChild>
      <Link href={`${ROTA}/create`}><Plus size={13} aria-hidden />Novo veículo</Link>
    </Button>
  ) : null;
  const semFiltro = filters.mostrar === 'todos' && filters.q === '';

  return (
    <>
      <Head title="Veículos · Oficina Auto" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader
          title={useNomeNoMenu('Oficina Auto')}
          actions={<PageHeaderPrimary label="Nova OS" href={NOVA_OS} title="Nova OS (N)" />}
          below={<ModuleTabs modulo="Oficina Auto" />}
        />

        <Inline wrap className="flex-none gap-x-4 gap-y-2 px-6 py-3">
          <Inline wrap gap={1} role="group" aria-label="Mostrar">
            {OPCOES.map((o) => {
              const ativo = filters.mostrar === o.id;
              return (
                <button
                  key={o.id}
                  type="button"
                  aria-pressed={ativo}
                  onClick={() => ir({ mostrar: o.id, q: busca.trim() })}
                  data-testid={`veiculos-mostrar-${o.id}`}
                  className={
                    'min-h-8 whitespace-nowrap rounded-md border px-2.5 text-[13px] '
                    + (ativo ? 'border-border bg-card font-semibold text-foreground' : 'border-transparent text-muted-foreground hover:bg-muted')
                  }
                >
                  {o.label}
                  {contagens ? <span className="ml-1.5 font-normal tabular-nums text-muted-foreground">{contagens[o.id]}</span> : null}
                </button>
              );
            })}
          </Inline>

          <div className="relative min-w-0 flex-[1_1_220px]">
            <Search size={14} className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" aria-hidden />
            <Input
              ref={buscaRef}
              type="search"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              placeholder="Placa, modelo ou cliente"
              aria-label="Buscar por placa, modelo ou cliente"
              aria-keyshortcuts="/"
              className="h-[34px] !pl-8 !pr-8 [&::-webkit-search-cancel-button]:hidden"
            />
            {busca !== '' ? (
              <button
                type="button"
                className="absolute right-1.5 top-1/2 inline-grid h-6 w-6 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                onClick={() => setBusca('')}
                aria-label="Limpar busca"
              >
                <X size={12} aria-hidden />
              </button>
            ) : null}
          </div>
          {novo}
        </Inline>

        <div className="min-h-0 flex-1 overflow-y-auto px-6 pb-6">
          <DeferredComErro data="veiculos" fallback={<Skeleton className="h-80 w-full" />} titulo="Não foi possível carregar os veículos.">
            {veiculos && veiculos.total > 0 ? (
              <TabelaDeVeiculos pagina={veiculos} onPagina={(p) => ir({ ...filters, q: busca.trim() }, p)} />
            ) : (
              <div className="space-y-2 py-16 text-center">
                <p className="text-sm font-semibold text-foreground">{semFiltro ? 'Nenhum veículo cadastrado' : 'Nenhum veículo encontrado'}</p>
                <p className="text-[13px] text-muted-foreground">
                  {semFiltro ? 'Cadastre o primeiro para abrir uma OS.' : 'Confira a placa ou veja todos os veículos.'}
                </p>
                {semFiltro ? novo : (
                  <Button variant="outline" size="sm" onClick={() => { setBusca(''); ir({ mostrar: 'todos', q: '' }); }}>Ver todos</Button>
                )}
              </div>
            )}
          </DeferredComErro>
        </div>
      </Stack>
    </>
  );
}

VehiclesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
