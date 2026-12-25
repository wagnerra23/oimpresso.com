// @memcofre tela=/oficina-auto/ordens-servico module=OficinaAuto
// Ordens de serviço: todas as OS da oficina, inclusive as entregues.
// Forma: prototipo-ui/cowork/Wagner/oficina-page.jsx §Ordens, aprovado [W] 2026-12-22.
// Contrato em Index.charter.md + Index.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-index.md
//
//   Situação (com contagem) + busca + Mecânico → tabela paginada no servidor, com o total do filtro.
//
// A OS abre na mesma gaveta do Pátio. O que está na oficina agora se trabalha lá.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Search, X } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import ServiceOrderRichSheet from '../ProducaoOficina/_components/ServiceOrderRichSheet';
import TabelaDeOrdens, { type PaginaDeOrdens } from './_components/TabelaDeOrdens';

type Situacao = 'abertas' | 'atrasadas' | 'receber' | 'entregues' | 'todas';

const SITUACOES: ReadonlyArray<{ id: Situacao; label: string }> = [
  { id: 'abertas', label: 'Abertas' },
  { id: 'atrasadas', label: 'Atrasadas' },
  { id: 'receber', label: 'A receber' },
  { id: 'entregues', label: 'Entregues' },
  { id: 'todas', label: 'Todas' },
];

const ROTA = '/oficina-auto/ordens-servico';
const TODOS = 'todos';

interface Filtros {
  situacao: Situacao;
  q: string;
  mecanico: number | null;
}

interface Props {
  filters: Filtros;
  ordens?: { pagina: PaginaDeOrdens; total: number };
  /** null = a pessoa não vê contas a receber; a opção some */
  contagens?: Record<Situacao, number | null>;
  mecanicos?: Array<{ id: number; nome: string }>;
}

export default function ServiceOrdersIndex({ filters, ordens, contagens, mecanicos }: Props) {
  const [busca, setBusca] = useState(filters.q);
  const buscaRef = useRef<HTMLInputElement | null>(null);
  const [osAberta, setOsAberta] = useState<number | null>(null);

  const ir = useCallback((f: Filtros, page = 1) => {
    router.get(ROTA, {
      situacao: f.situacao === 'abertas' ? undefined : f.situacao,
      q: f.q || undefined,
      mecanico: f.mecanico ?? undefined,
      page: page > 1 ? page : undefined,
    }, { preserveState: true, preserveScroll: true, replace: true, only: ['ordens', 'filters'] });
  }, []);

  // O que está escrito na busca vale para qualquer filtro clicado antes dos 300 ms.
  const mudar = (parte: Partial<Filtros>) => ir({ ...filters, q: busca.trim(), ...parte });

  useEffect(() => {
    if (busca.trim() === filters.q) return;
    const t = setTimeout(() => ir({ ...filters, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  const verTodas = () => {
    setBusca('');
    ir({ situacao: 'todas', q: '', mecanico: null });
  };

  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      const alvo = e.target as HTMLElement | null;
      if (e.ctrlKey || e.metaKey || e.altKey || osAberta !== null) return;
      if (alvo?.closest('input, textarea, select, [contenteditable="true"], [role="dialog"], [role="listbox"]')) return;
      if (e.key === '/') { e.preventDefault(); buscaRef.current?.focus(); }
      if (e.key.toLowerCase() === 'n') { e.preventDefault(); router.visit(`${ROTA}/create`); }
    };
    window.addEventListener('keydown', tecla);
    return () => window.removeEventListener('keydown', tecla);
  }, [osAberta]);

  const recarregar = useCallback(() => { router.reload({ only: ['ordens', 'contagens'] }); }, []);

  return (
    <>
      <Head title="Ordens de serviço · Oficina Auto" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader
          title={useNomeNoMenu('Oficina Auto')}
          actions={<PageHeaderPrimary label="Nova OS" href={`${ROTA}/create`} title="Nova OS (N)" />}
          below={<ModuleTabs modulo="Oficina Auto" />}
        />

        <Inline wrap className="flex-none gap-x-4 gap-y-2 px-6 py-3">
          <Inline wrap gap={1} role="group" aria-label="Situação">
            {SITUACOES.filter((s) => s.id !== 'receber' || contagens?.receber !== null).map((s) => {
              const ativo = filters.situacao === s.id;
              return (
                <button
                  key={s.id}
                  type="button"
                  aria-pressed={ativo}
                  onClick={() => mudar({ situacao: s.id })}
                  data-testid={`ordens-situacao-${s.id}`}
                  className={
                    'min-h-8 whitespace-nowrap rounded-md border px-2.5 text-[13px] '
                    + (ativo ? 'border-border bg-card font-semibold text-foreground' : 'border-transparent text-muted-foreground hover:bg-muted')
                  }
                >
                  {s.label}
                  {contagens ? <span className="ml-1.5 font-normal tabular-nums text-muted-foreground">{contagens[s.id]}</span> : null}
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
              placeholder="Placa, veículo, cliente ou número"
              aria-label="Buscar por placa, veículo, cliente, serviço ou número"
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

          <Inline className="flex-none text-[13px] text-muted-foreground">
            <span id="ordens-mecanico">Mecânico</span>
            <Select
              value={filters.mecanico !== null ? String(filters.mecanico) : TODOS}
              onValueChange={(v) => mudar({ mecanico: v === TODOS ? null : Number(v) })}
              disabled={!mecanicos?.length}
            >
              <SelectTrigger size="sm" className="w-[150px]" aria-labelledby="ordens-mecanico"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value={TODOS}>Todos</SelectItem>
                {(mecanicos ?? []).map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}
              </SelectContent>
            </Select>
          </Inline>
        </Inline>

        <div className="min-h-0 flex-1 overflow-y-auto px-6 pb-6">
          <DeferredComErro data="ordens" fallback={<Skeleton className="h-80 w-full" />} titulo="Não foi possível carregar as ordens de serviço.">
            {ordens && ordens.pagina.total > 0 ? (
              <TabelaDeOrdens
                pagina={ordens.pagina}
                total={ordens.total}
                onAbrir={setOsAberta}
                onPagina={(p) => ir({ ...filters, q: busca.trim() }, p)}
              />
            ) : (
              <div className="space-y-2 py-16 text-center">
                <p className="text-sm font-semibold text-foreground">Nenhuma OS nesta situação</p>
                <p className="text-[13px] text-muted-foreground">Mude a situação ou limpe a busca.</p>
                <Button variant="outline" size="sm" onClick={verTodas}>Ver todas</Button>
              </div>
            )}
          </DeferredComErro>
        </div>
      </Stack>

      <ServiceOrderRichSheet
        serviceOrderId={osAberta}
        open={osAberta !== null}
        onOpenChange={(aberta) => { if (!aberta) setOsAberta(null); }}
        onOrderChanged={recarregar}
      />
    </>
  );
}

ServiceOrdersIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
