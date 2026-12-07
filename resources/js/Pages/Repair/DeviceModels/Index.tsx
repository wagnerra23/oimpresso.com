// @memcofre tela=/repair/device-models module=Repair
// Blade T1 Migration C (2026-05-17) — port Device Models (Repair) Blade → Inertia/React.
// Expansão sprint 2.5: KPIs + filtros brand_id/device_id + Inertia::defer (RUNBOOK-inertia-defer-pattern).
// Charter: Index.charter.md. RUNBOOK: memory/requisitos/Repair/RUNBOOK-device-models.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, Deferred } from '@inertiajs/react';
import KpiCard from '@/Components/shared/KpiCard';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Icon } from '@/Components/Icon';
import { Inline } from '@/Components/layout';

interface ModelRow {
  id: number;
  name: string;
  device_id: number | null;
  brand_id: number | null;
  device_name: string | null;
  brand_name: string | null;
  has_checklist: boolean;
  /** Itens do checklist já quebrados — no legado é uma string separada por "|". */
  checklist_items: string[];
  /** Quantas folhas de OS já usaram este modelo. */
  job_sheets_count: number;
}

interface Kpis {
  total: number;
  brands: number;
  categories: number;
}

interface Filters {
  brand_id: number | null;
  device_id: number | null;
}

interface DropdownMap {
  [key: string]: string;
}

interface PageProps {
  filters: Filters;
  models?: ModelRow[];
  kpis?: Kpis;
  brands: DropdownMap;
  devices: DropdownMap;
}

const LS_PREFIX = 'oimpresso.repair.device_models.index';

function KpiSkeleton() {
  return (
    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
      {[0, 1, 2].map((i) => (
        <div key={i} className="rounded-lg border border-border bg-card p-4">
          <div className="h-3 w-20 bg-muted rounded animate-pulse" />
          <div className="h-7 w-12 mt-2 bg-muted rounded animate-pulse" />
        </div>
      ))}
    </div>
  );
}

function TableSkeleton() {
  return (
    <div className="rounded-lg border border-border bg-card p-6">
      <div className="space-y-2">
        {[0, 1, 2, 3].map((i) => (
          <div key={i} className="h-8 w-full bg-muted rounded animate-pulse" />
        ))}
      </div>
    </div>
  );
}

export default function DeviceModelsIndex({ filters, models, kpis, brands, devices }: PageProps) {
  const [brandFilter, setBrandFilter] = useState<string>(filters?.brand_id ? String(filters.brand_id) : '');
  const [deviceFilter, setDeviceFilter] = useState<string>(filters?.device_id ? String(filters.device_id) : '');

  // Hidrata filtros do localStorage só se ainda não houver querystring.
  useEffect(() => {
    if (filters?.brand_id || filters?.device_id) return;
    try {
      const b = localStorage.getItem(`${LS_PREFIX}.brand_id`);
      const d = localStorage.getItem(`${LS_PREFIX}.device_id`);
      if (b) setBrandFilter(b);
      if (d) setDeviceFilter(d);
    } catch {
      /* ignore */
    }
  }, [filters?.brand_id, filters?.device_id]);

  // O filtro aplica ao escolher (antes exigia clicar em "Filtrar" depois de cada escolha).
  const applyFilters = (marca: string, categoria: string) => {
    try {
      localStorage.setItem(`${LS_PREFIX}.brand_id`, marca);
      localStorage.setItem(`${LS_PREFIX}.device_id`, categoria);
    } catch {
      /* ignore */
    }
    // D-14: partial reload — só re-busca o que muda com filtro (models/filters).
    // brands/devices/kpis são por-business (closures/defer no controller) e nem rodam.
    router.get(
      '/repair/device-models',
      {
        brand_id: marca || undefined,
        device_id: categoria || undefined,
      },
      { preserveScroll: true, preserveState: true, replace: true, only: ['models', 'filters'] },
    );
  };

  const clearFilters = () => {
    setBrandFilter('');
    setDeviceFilter('');
    try {
      localStorage.removeItem(`${LS_PREFIX}.brand_id`);
      localStorage.removeItem(`${LS_PREFIX}.device_id`);
    } catch {
      /* ignore */
    }
    // D-14: partial reload — limpar filtro só re-busca models/filters.
    router.get('/repair/device-models', {}, { preserveScroll: true, preserveState: true, replace: true, only: ['models', 'filters'] });
  };

  const hasActiveFilters = Boolean(brandFilter || deviceFilter);

  return (
    <div className="container mx-auto p-4">
      {/* Header canon (ADR 0189/0190); saiu do shared congelado (ADR 0409) para receber a barra
          de abas do módulo, a mesma lista do sidebar ([W] 2026-11-06). */}
      <PageHeader
        leading={<Icon name="smartphone" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Modelos de Dispositivo (Repair)"
        subtitle="Catálogo compartilhado de modelos atendidos pela oficina — marca, categoria e checklist"
        below={<ModuleTabs modulo="Assistência técnica" />}
        actions={
          <Button asChild>
            <Link href="/repair/device-models/create">
              <Icon name="plus" className="mr-2 h-4 w-4" />
              Novo modelo
            </Link>
          </Button>
        }
      />

      <Deferred data="kpis" fallback={<KpiSkeleton />}>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
          <KpiCard label="Total de modelos" value={kpis?.total ?? 0} />
          <KpiCard label="Marcas ativas" value={kpis?.brands ?? 0} />
          <KpiCard label="Categorias" value={kpis?.categories ?? 0} />
        </div>
      </Deferred>

      <div className="rounded-lg border border-border bg-card p-3 mb-4">
        <div className="flex flex-wrap gap-2 items-end">
          <div className="flex flex-col">
            <label htmlFor="filter-brand" className="text-xs text-muted-foreground mb-1">
              Marca
            </label>
            <Select
              value={brandFilter || '__none__'}
              onValueChange={(v) => {
                const marca = v === '__none__' ? '' : v;
                setBrandFilter(marca);
                applyFilters(marca, deviceFilter);
              }}
            >
              <SelectTrigger id="filter-brand" variant="shadcn" size="sm" aria-label="Marca" className="min-w-40 text-sm">
                <SelectValue placeholder="Todas as marcas" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none__">Todas as marcas</SelectItem>
                {Object.entries(brands ?? {})
                  .filter(([id]) => Boolean(id))
                  .map(([id, name]) => (
                  <SelectItem key={id} value={id}>
                    {name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="flex flex-col">
            <label htmlFor="filter-device" className="text-xs text-muted-foreground mb-1">
              Categoria
            </label>
            <Select
              value={deviceFilter || '__none__'}
              onValueChange={(v) => {
                const categoria = v === '__none__' ? '' : v;
                setDeviceFilter(categoria);
                applyFilters(brandFilter, categoria);
              }}
            >
              <SelectTrigger id="filter-device" variant="shadcn" size="sm" aria-label="Categoria" className="min-w-40 text-sm">
                <SelectValue placeholder="Todas as categorias" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none__">Todas as categorias</SelectItem>
                {Object.entries(devices ?? {})
                  .filter(([id]) => Boolean(id))
                  .map(([id, name]) => (
                  <SelectItem key={id} value={id}>
                    {name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          {hasActiveFilters && (
            <Button type="button" size="sm" variant="outline" onClick={clearFilters}>
              Limpar
            </Button>
          )}
        </div>
      </div>

      {/* Hint do protótipo (região `Modelos`): quem abre este catálogo pela primeira vez
          não sabe onde o checklist reaparece, e é isso que dá sentido à coluna. */}
      <p className="text-xs text-muted-foreground">
        O checklist do modelo é o que aparece na folha ao escolher o equipamento.
      </p>

      <Deferred data="models" fallback={<TableSkeleton />}>
        {(models ?? []).length === 0 ? (
          <EmptyState
            icon="smartphone"
            title="Nenhum modelo cadastrado"
            description={
              hasActiveFilters
                ? 'Nenhum modelo bate com os filtros aplicados.'
                : 'Cadastre os modelos de dispositivos que sua oficina atende.'
            }
          />
        ) : (
          <div className="rounded-lg border border-border bg-card overflow-hidden">
            <table className="w-full">
              <thead className="bg-muted/50 text-left text-sm">
                <tr>
                  <th className="px-4 py-3 font-medium text-foreground">Modelo</th>
                  <th className="px-4 py-3 font-medium text-foreground">Marca</th>
                  <th className="px-4 py-3 font-medium text-foreground">Categoria</th>
                  <th className="px-4 py-3 font-medium text-foreground">Checklist de pré-reparo</th>
                  <th className="px-4 py-3 font-medium text-right text-foreground">Folhas</th>
                  <th className="px-4 py-3 font-medium w-24"></th>
                </tr>
              </thead>
              <tbody className="text-sm">
                {(models ?? []).map((m) => (
                  <tr
                    key={m.id}
                    className="border-t border-border hover:bg-accent/50 transition-colors focus-within:bg-accent/50"
                  >
                    <td className="px-4 py-3">
                      <div className="font-medium text-foreground">{m.name}</div>
                    </td>
                    <td className="px-4 py-3 text-foreground">
                      {m.brand_name ?? <span className="text-muted-foreground">—</span>}
                    </td>
                    <td className="px-4 py-3 text-foreground">
                      {m.device_name ?? <span className="text-muted-foreground">—</span>}
                    </td>
                    <td className="px-4 py-3">
                      {m.checklist_items.length > 0 ? (
                        <Inline wrap gap={1}>
                          {m.checklist_items.map((item) => (
                            <Badge key={item} variant="secondary" className="font-normal lowercase">
                              {item}
                            </Badge>
                          ))}
                        </Inline>
                      ) : (
                        <span className="text-muted-foreground" aria-label="Sem checklist">
                          —
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums">
                      {m.job_sheets_count > 0 ? (
                        <span className="font-mono text-foreground">{m.job_sheets_count}</span>
                      ) : (
                        <span
                          className="font-mono text-muted-foreground"
                          title="Nenhuma folha usou este modelo ainda"
                        >
                          0
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Button variant="ghost" size="sm" asChild>
                        <Link href={`/repair/device-models/${m.id}/edit`}>Editar</Link>
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Deferred>
    </div>
  );
}

DeviceModelsIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
