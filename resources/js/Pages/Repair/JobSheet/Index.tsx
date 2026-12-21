// @memcofre tela=/repair/job-sheet module=Repair
// Sprint 2.5 / MWART-0002 — port Job Sheet Repair Blade → Inertia/React.
// Score-up 2026-05-31 (board 52 "stub: placeholder DataTables + cards só contam"):
//   placeholder → tabela real. Mantém o contrato REAL do controller
//   (filters/flags/datatable_url) e busca a lista no MESMO endpoint DataTables
//   AJAX (request()->ajax() em JobSheetController@index) — sem inventar prop.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Input } from '@/Components/ui/input';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { Icon } from '@/Components/Icon';
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';

interface DropdownOption {
  [key: string]: string;
}

interface PageProps {
  filters: {
    business_locations: DropdownOption;
    customers: DropdownOption;
    status_dropdown: DropdownOption;
    service_staffs: DropdownOption;
  };
  flags: {
    is_user_service_staff: boolean;
    show_serial_no: boolean;
    enable_brand_in_job_sheet: boolean;
  };
  datatable_url: string;
}

// Shape de cada linha do endpoint DataTables (subset do SELECT do controller).
interface JobSheetRow {
  id: number;
  job_sheet_no: string | null;
  customer: string | null;
  device: string | null;
  device_model: string | null;
  brand: string | null;
  /** Nome puro do status. A coluna `status` do endpoint é o HTML do Blade e não entra aqui. */
  status_nome: string | null;
  status_color: string | null;
  technecian: string | null;
  location: string | null;
  created_at: string | null;
}

const ALL = '__all__';

/**
 * Recorte (abas) da lista — decisão [W] 2026-10-02 "A tela ganha as abas" (UC-JSIDX-07).
 * O filtro é do BACKEND (`recorte` no mesmo endpoint DataTables): "Concluídas" = status com
 * `is_completed_status`; "Entrega vencida" = pendente com prazo de entrega num dia anterior a
 * hoje. "Pendentes" é o default e é o que a tela sempre mostrou.
 */
type Recorte = 'pendentes' | 'concluidas' | 'vencidas' | 'todas';
const RECORTES: Array<{ key: Recorte; label: string }> = [
  { key: 'pendentes', label: 'Pendentes' },
  { key: 'concluidas', label: 'Concluídas' },
  { key: 'vencidas', label: 'Entrega vencida' },
  { key: 'todas', label: 'Todas' },
];

export default function JobSheetIndex({ filters, flags, datatable_url }: PageProps) {
  const [rows, setRows] = useState<JobSheetRow[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(false);
  const [loc, setLoc] = useState<string>(ALL);
  const [status, setStatus] = useState<string>(ALL);
  const [customer, setCustomer] = useState<string>(ALL);
  const [recorte, setRecorte] = useState<Recorte>('pendentes');
  // Busca local por nº da OS, cliente ou aparelho sobre o que já veio do servidor (o endpoint
  // DataTables não muda). "/" leva o foco até ela.
  const [busca, setBusca] = useState('');
  const buscaRef = useRef<HTMLInputElement>(null);
  // Incrementa para refazer a busca depois de erro (botão "Tentar de novo").
  const [tentativa, setTentativa] = useState(0);

  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
      const alvo = e.target as HTMLElement | null;
      if (alvo && (alvo.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(alvo.tagName))) return;
      e.preventDefault();
      buscaRef.current?.focus();
    }
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  useEffect(() => {
    let alive = true;
    setLoading(true);
    setError(false);
    const params = new URLSearchParams({ draw: '1', start: '0', length: '200', recorte });
    if (loc !== ALL) params.set('location_id', loc);
    if (status !== ALL) params.set('status_id', status);
    if (customer !== ALL) params.set('contact_id', customer);

    fetch(`${datatable_url}?${params.toString()}`, {
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((json) => {
        if (!alive) return;
        setRows(Array.isArray(json?.data) ? json.data : []);
      })
      .catch(() => alive && setError(true))
      .finally(() => alive && setLoading(false));

    return () => {
      alive = false;
    };
  }, [datatable_url, loc, status, customer, recorte, tentativa]);

  const termo = busca.trim().toLowerCase();
  const visiveis = useMemo(() => {
    if (!termo) return rows;
    return rows.filter((r) =>
      [r.job_sheet_no, r.customer, r.device, r.brand, r.device_model]
        .filter(Boolean)
        .some((v) => String(v).toLowerCase().includes(termo)),
    );
  }, [rows, termo]);

  const hasFilters = loc !== ALL || status !== ALL || customer !== ALL || termo !== '';
  // Vazio num recorte que não é o default também é "sem resultado no filtro", não base vazia.
  const semResultadoNoFiltro = hasFilters || recorte !== 'pendentes';
  const locOpts = useMemo(() => Object.entries(filters.business_locations), [filters]);
  const statusOpts = useMemo(() => Object.entries(filters.status_dropdown), [filters]);
  const customerOpts = useMemo(() => Object.entries(filters.customers), [filters]);

  return (
    <div className="container mx-auto space-y-5 p-4">
      {/* Header canon (@/Components/PageHeader, ADR 0189/0190): título 22px = --fs-7 (o shared
          deprecated fixava 24px) — thread 02 do playbook Repair, 2026-10-02. */}
      <div data-contract="repair-jobsheet-header">
        <PageHeader
          below={<ModuleTabs modulo="Assistência técnica" />}
          leading={<Icon name="clipboard-list" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
          title="Ordens de serviço"
          subtitle="Gestão de OS de reparo por status, cliente, equipe e local."
          actions={
            <Button asChild>
              <Link href="/repair/job-sheet/create">Nova OS</Link>
            </Button>
          }
        />
      </div>

      {/* Recorte — abas do protótipo (rota rep-folhas). Trocar de aba refaz a busca no backend. */}
      <div data-contract="repair-jobsheet-recorte">
        <PageHeaderTabs
          activeGhostKey={recorte}
          ghosts={RECORTES.map((r) => ({ key: r.key, label: r.label, href: `?recorte=${r.key}` }))}
          onGhostChange={(k) => setRecorte(k as Recorte)}
        />
      </div>

      {/* Filtros — usam os dropdowns reais que o controller já manda */}
      <div
        data-contract="repair-jobsheet-filtros"
        className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-3"
      >
        <Input
          ref={buscaRef}
          type="search"
          value={busca}
          onChange={(e) => setBusca(e.target.value)}
          placeholder="Nº da OS, cliente ou aparelho  ( / )"
          aria-label="Buscar OS por número, cliente ou aparelho"
          aria-keyshortcuts="/"
          className="h-9 w-64"
        />
        <FilterSelect label="Local" value={loc} onChange={setLoc} options={locOpts} allLabel="Todos os locais" />
        <FilterSelect label="Status" value={status} onChange={setStatus} options={statusOpts} allLabel="Todos os status" />
        <FilterSelect label="Cliente" value={customer} onChange={setCustomer} options={customerOpts} allLabel="Todos os clientes" />
        {hasFilters && (
          <Button
            variant="ghost"
            size="sm"
            onClick={() => {
              setLoc(ALL);
              setStatus(ALL);
              setCustomer(ALL);
              setBusca('');
            }}
          >
            Limpar
          </Button>
        )}
        {flags.is_user_service_staff && (
          <span className="ml-auto text-xs text-muted-foreground">
            Você vê apenas as OS atribuídas a você.
          </span>
        )}
      </div>

      <div data-contract="repair-jobsheet-lista" className="overflow-hidden rounded-lg border border-border">
        {loading ? (
          <div className="space-y-2 p-4" aria-busy="true">
            {Array.from({ length: 6 }).map((_, i) => (
              <div key={i} className="h-9 animate-pulse rounded bg-muted/60" />
            ))}
          </div>
        ) : error ? (
          <EmptyState
            icon="alert-circle"
            variant="error"
            title="Não foi possível carregar as OS"
            description="A conexão com o servidor falhou. Os filtros continuam como estavam."
            action={
              <Button variant="outline" onClick={() => setTentativa((n) => n + 1)}>
                Tentar de novo
              </Button>
            }
          />
        ) : visiveis.length === 0 ? (
          <EmptyState
            icon="wrench"
            variant={semResultadoNoFiltro ? 'search' : 'default'}
            title={semResultadoNoFiltro ? 'Nenhuma OS no filtro' : 'Nenhuma ordem de serviço'}
            description={
              semResultadoNoFiltro
                ? 'Troque a aba ou ajuste os filtros para ver mais resultados.'
                : 'As OS de reparo criadas aparecerão aqui.'
            }
          />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-muted/50 text-left text-xs uppercase text-muted-foreground">
              <tr>
                <th className="px-4 py-3">OS</th>
                <th className="px-4 py-3">Cliente</th>
                <th className="px-4 py-3">Aparelho</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Técnico</th>
                <th className="px-4 py-3">Local</th>
              </tr>
            </thead>
            <tbody>
              {visiveis.map((r) => {
                const device = r.device || [r.brand, r.device_model].filter(Boolean).join(' ') || '—';
                return (
                  <tr key={r.id} className="border-t border-border hover:bg-muted/30">
                    <td className="px-4 py-3 font-mono text-xs">
                      <Link href={`/repair/job-sheet/${r.id}`} className="text-primary hover:underline">
                        {r.job_sheet_no ?? `#${r.id}`}
                      </Link>
                    </td>
                    <td className="px-4 py-3">{r.customer ?? '—'}</td>
                    <td className="px-4 py-3">{device}</td>
                    <td className="px-4 py-3">
                      {r.status_nome ? (
                        <span className="inline-flex items-center gap-1.5">
                          {/* Cor que a empresa deu ao status (cadastro de status); sem cor, primary. */}
                          <span
                            className="h-2 w-2 rounded-full bg-primary"
                            style={r.status_color ? { backgroundColor: r.status_color } : undefined}
                            aria-hidden
                          />
                          {r.status_nome}
                        </span>
                      ) : (
                        '—'
                      )}
                    </td>
                    <td className="px-4 py-3 text-muted-foreground">{r.technecian?.trim() || '—'}</td>
                    <td className="px-4 py-3 text-muted-foreground">{r.location ?? '—'}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
      </div>

      {!loading && !error && rows.length > 0 && (
        <p data-contract="repair-jobsheet-rodape" className="text-xs text-muted-foreground">
          {termo ? `${visiveis.length} de ${rows.length} OS` : `${rows.length} OS exibida(s)`}
          {rows.length >= 200 ? ' — a lista traz no máximo 200 OS; use as abas ou os filtros para achar as outras.' : '.'}
        </p>
      )}
    </div>
  );
}

function FilterSelect({
  label,
  value,
  onChange,
  options,
  allLabel,
}: {
  label: string;
  value: string;
  onChange: (v: string) => void;
  options: Array<[string, string]>;
  allLabel: string;
}) {
  if (options.length === 0) return null;
  return (
    <Select value={value} onValueChange={onChange}>
      <SelectTrigger className="h-9 w-[180px]" aria-label={label}>
        <SelectValue placeholder={allLabel} />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value={ALL}>{allLabel}</SelectItem>
        {options.filter(([id]) => Boolean(id)).map(([id, name]) => (
          <SelectItem key={id} value={id}>
            {name}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}

JobSheetIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
