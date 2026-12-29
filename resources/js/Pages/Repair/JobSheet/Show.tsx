// @memcofre tela=/repair/job-sheet/{id} module=Repair
// Wave 3 B6 MWART — JobSheet Show port Blade → Inertia.
// FSM Panel integrado (ADR 0143) — usa endpoints REPAIR próprios via wrapper.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, Deferred } from '@inertiajs/react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import {
  AlertTriangle,
  Check,
  CircleSlash,
  Edit3,
  FileText,
  Loader2,
  Play,
  Printer,
  Wrench,
  Zap,
} from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import EmptyState from '@/Components/shared/EmptyState';
import { TimelineAtividades } from '../_components/TimelineAtividades';
import { Inline } from '@/Components/layout';
import { CobrancaDaOs, type Cobranca } from '@/Pages/Repair/_components/CobrancaDaOs';

interface FsmStage {
  key: string;
  name: string;
  color: string | null;
  is_terminal?: boolean;
}

interface FsmAction {
  key: string;
  label: string;
  target_stage: FsmStage | null;
  is_critical: boolean;
  requires_confirmation: boolean;
  has_side_effect: boolean;
  can_execute: boolean;
}

interface FsmActionsResponse {
  job_sheet_id: number;
  current_stage: FsmStage | null;
  actions: FsmAction[];
  in_pipeline: boolean;
}

interface JobSheetPayload {
  id: number;
  job_sheet_no: string | null;
  contact_id: number | null;
  contact_name: string | null;
  service_type: string | null;
  brand_name: string | null;
  device_name: string | null;
  device_model_name: string | null;
  serial_no: string | null;
  security_pwd: string | null;
  security_pattern: string | null;
  delivery_date: string | null;
  estimated_cost: number | null;
  estimated_cost_formatted: string | null;
  defects: string | null;
  product_condition: string | null;
  product_configuration: string | null;
  status: {
    id: number | null;
    name: string | null;
    color: string | null;
  };
  technician: { id: number | null; name: string | null };
  business_location: { id: number | null; name: string | null };
  comment_by_ss: string | null;
  checklist: string[] | null;
  current_stage_id: number | null;
  created_at: string | null;
  updated_at: string | null;
}

interface Props {
  job_sheet: JobSheetPayload;
  parts?: Array<{ id: number; variation_name: string; quantity: number; unit_price?: number | null; unit?: string | null }>;
  activities?: Array<{ id: number; description: string; causer: string | null; created_at: string }>;
  anexos?: Array<{ id: number; url: string; name: string; mime: string | null }>;
  fsm: {
    in_pipeline: boolean;
    endpoints: {
      actions: string;
      execute: string;
      start_pipeline: string;
    };
  };
  permissions: {
    edit: boolean;
    delete: boolean;
    print: boolean;
  };
  /** Venda que a entrega gerou → título no Financeiro (UC-JSS-09). */
  cobranca?: Cobranca & { concluida: boolean };
}

// Nome de cor que a etapa traz do seed FSM → token semântico do DS (sem paleta crua). Cores sem
// equivalente semântico (cyan/violet/indigo/purple…) caem no neutro ou no primary.
const STAGE_COLOR_MAP: Record<string, string> = {
  gray: 'bg-muted text-muted-foreground',
  slate: 'bg-muted text-foreground',
  zinc: 'bg-muted text-foreground',
  blue: 'bg-primary/10 text-primary',
  cyan: 'bg-primary/10 text-primary',
  violet: 'bg-primary/10 text-primary',
  indigo: 'bg-primary/10 text-primary',
  purple: 'bg-primary/10 text-primary',
  amber: 'bg-warning-soft text-warning-fg',
  orange: 'bg-warning-soft text-warning-fg',
  emerald: 'bg-success-soft text-success-fg',
  green: 'bg-success-soft text-success-fg',
  red: 'bg-destructive-soft text-destructive-fg',
  rose: 'bg-destructive-soft text-destructive-fg',
};

function stageBadge(stage: FsmStage | null) {
  if (!stage) return null;
  const classes = STAGE_COLOR_MAP[stage.color ?? 'gray'] ?? STAGE_COLOR_MAP.gray;
  return (
    <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ${classes}`}>
      {stage.name}
    </span>
  );
}

async function getCsrfToken(): Promise<string> {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

/**
 * Wrapper FsmActionPanel pra JobSheet — usa endpoints REPAIR próprios.
 * Pattern espelha `resources/js/Pages/Sells/_components/FsmActionPanel.tsx`.
 */
function JobSheetFsmPanel({ jobSheetId, endpoints, inPipelineInitial }: {
  jobSheetId: number;
  endpoints: Props['fsm']['endpoints'];
  inPipelineInitial: boolean;
}) {
  const [data, setData] = useState<FsmActionsResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [executing, setExecuting] = useState(false);
  const [confirmAction, setConfirmAction] = useState<FsmAction | null>(null);
  const [motivo, setMotivo] = useState('');
  const [starting, setStarting] = useState(false);

  const fetchActions = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await fetch(endpoints.actions, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (res.status === 401 || res.status === 403) {
        setError('Sem permissão pra ver transições FSM');
        setData(null);
        return;
      }
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      setData(await res.json());
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erro ao carregar transições');
    } finally {
      setLoading(false);
    }
  }, [endpoints.actions]);

  useEffect(() => {
    fetchActions();
  }, [fetchActions]);

  const startPipeline = async () => {
    setStarting(true);
    setError(null);
    try {
      const csrf = await getCsrfToken();
      const res = await fetch(endpoints.start_pipeline, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({}),
      });
      const json = await res.json();
      if (!res.ok) {
        setError(json?.error ?? `HTTP ${res.status}`);
        return;
      }
      await fetchActions();
      toast.success('Pipeline FSM iniciado');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erro ao iniciar pipeline');
    } finally {
      setStarting(false);
    }
  };

  const doExecute = async (actionKey: string, payload: Record<string, unknown>) => {
    setExecuting(true);
    try {
      const csrf = await getCsrfToken();
      const res = await fetch(endpoints.execute, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ action_key: actionKey, payload }),
      });
      const json = await res.json();
      if (!res.ok) {
        toast.error(json?.error ?? `HTTP ${res.status}`);
        return;
      }
      setConfirmAction(null);
      setMotivo('');
      await fetchActions();
      router.reload({ only: ['job_sheet', 'activities'] });
      const executedLabel = data?.actions.find((a) => a.key === actionKey)?.label ?? actionKey;
      toast.success(`Transição aplicada: ${executedLabel}`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Erro ao executar transição');
    } finally {
      setExecuting(false);
    }
  };

  const executeAction = async (action: FsmAction) => {
    if (action.requires_confirmation || action.is_critical) {
      setConfirmAction(action);
      return;
    }
    await doExecute(action.key, {});
  };

  if (loading) {
    return (
      <div className="flex items-center gap-2 text-xs text-muted-foreground">
        <Loader2 size={14} className="animate-spin" />
        Carregando ações…
      </div>
    );
  }

  if (error) {
    return <p className="text-xs text-muted-foreground italic">{error}</p>;
  }

  if (!data || !data.in_pipeline) {
    return (
      <div className="space-y-2">
        <p className="text-xs text-muted-foreground">
          Esta OS ainda não está em pipeline FSM (Recebido → Diagnóstico → Execução → Entregue).
          Inicie pra rastrear o ciclo completo via timeline auditável.
        </p>
        <Button
          size="sm"
          variant="outline"
          onClick={startPipeline}
          disabled={starting}
          className="text-xs"
        >
          {starting ? (
            <>
              <Loader2 size={12} className="mr-1 animate-spin" />
              Iniciando…
            </>
          ) : (
            <>
              <Play size={12} className="mr-1" />
              Iniciar pipeline FSM
            </>
          )}
        </Button>
      </div>
    );
  }

  const stage = data.current_stage;

  return (
    <div className="space-y-3">
      {stage && (
        <div className="flex items-center gap-2 text-sm">
          <span className="text-muted-foreground">Estágio FSM atual:</span>
          {stageBadge(stage)}
          {stage.is_terminal && (
            <span className="text-xs italic text-muted-foreground">(terminal)</span>
          )}
        </div>
      )}

      {data.actions.length === 0 ? (
        <p className="text-xs text-muted-foreground italic">
          Nenhuma transição disponível neste estágio.
        </p>
      ) : (
        <div className="flex flex-wrap gap-2">
          {data.actions
            .filter((a) => a.can_execute)
            .map((action) => (
              <Button
                key={action.key}
                size="sm"
                variant={action.is_critical ? 'destructive' : 'default'}
                onClick={() => executeAction(action)}
                disabled={executing}
                title={
                  action.target_stage
                    ? `Move pra: ${action.target_stage.name}`
                    : 'Ação que não transita stage'
                }
                className="text-xs"
              >
                {action.is_critical ? (
                  <AlertTriangle size={12} className="mr-1" />
                ) : (
                  <Play size={12} className="mr-1" />
                )}
                {action.label}
                {action.has_side_effect && <Zap size={12} className="ml-1 opacity-70" />}
              </Button>
            ))}
        </div>
      )}

      {data.actions.some((a) => !a.can_execute) && (
        <p className="text-xs text-muted-foreground italic flex items-center gap-1">
          <CircleSlash size={12} />
          {data.actions.filter((a) => !a.can_execute).length} ação(ões) oculta(s) por falta de permissão
        </p>
      )}

      {/* Dialog do DS (antes era um overlay fixo feito à mão: sem foco preso, sem Esc, sem
          role=dialog). Fechar por Esc/fora = Cancelar, e não fecha no meio da execução. */}
      <Dialog
        open={confirmAction !== null}
        onOpenChange={(aberto) => {
          if (!aberto && !executing) {
            setConfirmAction(null);
            setMotivo('');
          }
        }}
      >
        {confirmAction && (
          <DialogContent className="max-w-md space-y-3">
            <DialogHeader>
              <DialogTitle className="text-sm">Confirmar: {confirmAction.label}</DialogTitle>
              <DialogDescription className="sr-only">
                Confirme a mudança de etapa da OS. O motivo fica na trilha.
              </DialogDescription>
            </DialogHeader>
            <div className="text-xs text-muted-foreground space-y-1">
              {confirmAction.is_critical && (
                <p className="text-warning-fg flex items-center gap-1">
                  <AlertTriangle size={12} /> Ação crítica
                </p>
              )}
              {confirmAction.has_side_effect && (
                <p className="flex items-center gap-1">
                  <Zap size={12} /> Dispara efeitos colaterais (estoque, WhatsApp)
                </p>
              )}
              {confirmAction.target_stage && (
                <p>
                  Move estágio pra: <strong>{confirmAction.target_stage.name}</strong>
                </p>
              )}
            </div>
            <div className="space-y-1">
              <Label htmlFor="motivo" className="text-xs">
                Motivo {confirmAction.is_critical ? '(recomendado)' : '(opcional)'}
              </Label>
              <Textarea
                id="motivo"
                value={motivo}
                onChange={(e) => setMotivo(e.target.value)}
                placeholder="Ex: Cliente confirmou via WhatsApp 14h"
                rows={2}
                disabled={executing}
                className="text-xs"
              />
            </div>
            <DialogFooter className="pt-1">
              <Button
                variant="outline"
                size="sm"
                onClick={() => {
                  setConfirmAction(null);
                  setMotivo('');
                }}
                disabled={executing}
              >
                Cancelar
              </Button>
              <Button
                variant={confirmAction.is_critical ? 'destructive' : 'default'}
                size="sm"
                onClick={() =>
                  doExecute(confirmAction.key, motivo.trim() ? { motivo: motivo.trim() } : {})
                }
                disabled={executing}
              >
                {executing ? (
                  <>
                    <Loader2 size={12} className="mr-1 animate-spin" /> Executando…
                  </>
                ) : (
                  <>
                    <Check size={12} className="mr-1" /> Confirmar
                  </>
                )}
              </Button>
            </DialogFooter>
          </DialogContent>
        )}
      </Dialog>
    </div>
  );
}

export default function JobSheetShow({ job_sheet, fsm, permissions, parts, anexos, activities, cobranca }: Props) {
  const statusBadge =
    job_sheet.status && job_sheet.status.name
      ? stageBadge({
          key: '',
          name: job_sheet.status.name,
          color: job_sheet.status.color,
        })
      : null;

  return (
    <>
      <div className="container mx-auto p-4 space-y-4">
        <PageHeader
          leading={<Icon name="clipboard-list" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
          title={`OS #${job_sheet.job_sheet_no ?? job_sheet.id}`}
          subtitle={job_sheet.contact_name ?? 'Sem cliente'}
          actions={
            <div className="flex gap-2">
              {permissions.edit && (
                <Button variant="outline" size="sm" asChild>
                  <Link href={`/repair/job-sheet/${job_sheet.id}/edit`}>
                    <Edit3 className="mr-1 h-4 w-4" /> Editar
                  </Link>
                </Button>
              )}
              {permissions.edit && (
                <Button variant="outline" size="sm" asChild>
                  <Link href={`/repair/job-sheet/add-parts/${job_sheet.id}`}>
                    <Wrench className="mr-1 h-4 w-4" /> Adicionar peças
                  </Link>
                </Button>
              )}
              {permissions.print && (
                <Button variant="outline" size="sm" asChild>
                  <a href={`/repair/job-sheet/print/${job_sheet.id}`} target="_blank" rel="noopener noreferrer">
                    <Printer className="mr-1 h-4 w-4" /> Imprimir
                  </a>
                </Button>
              )}
            </div>
          }
        />

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <div className="lg:col-span-2 space-y-4">
            <section className="rounded-lg border bg-card p-4 space-y-3">
              <h2 className="text-sm font-semibold flex items-center gap-2">
                <Wrench className="h-4 w-4" /> Detalhes da OS
              </h2>
              <dl className="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm">
                <div>
                  <dt className="text-xs text-muted-foreground">Status</dt>
                  <dd>{statusBadge ?? <span className="italic text-muted-foreground">—</span>}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Tipo de serviço</dt>
                  <dd>{job_sheet.service_type ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Aparelho</dt>
                  <dd>
                    {[job_sheet.brand_name, job_sheet.device_name, job_sheet.device_model_name]
                      .filter(Boolean)
                      .join(' · ') || '—'}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Nº de série</dt>
                  <dd>{job_sheet.serial_no ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Prazo de entrega</dt>
                  <dd>{job_sheet.delivery_date ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Valor estimado</dt>
                  <dd>{job_sheet.estimated_cost_formatted ?? '—'}</dd>
                </div>
                <div className="col-span-2 md:col-span-3">
                  <dt className="text-xs text-muted-foreground">Defeitos relatados</dt>
                  <dd className="whitespace-pre-wrap">{job_sheet.defects ?? '—'}</dd>
                </div>
                <div className="col-span-2 md:col-span-3">
                  <dt className="text-xs text-muted-foreground">Condição do produto</dt>
                  <dd className="whitespace-pre-wrap">{job_sheet.product_condition ?? '—'}</dd>
                </div>
              </dl>
            </section>

            {job_sheet.checklist && job_sheet.checklist.length > 0 && (
              <section className="rounded-lg border bg-card p-4 space-y-2">
                <h2 className="text-sm font-semibold">Checklist</h2>
                <ul className="text-sm space-y-1">
                  {job_sheet.checklist.map((item, idx) => (
                    <li key={idx} className="flex items-center gap-2">
                      <Check className="h-3 w-3 text-success-fg" />
                      {item}
                    </li>
                  ))}
                </ul>
              </section>
            )}

            <section className="rounded-lg border bg-card p-4 space-y-2">
              <h2 className="text-sm font-semibold flex items-center gap-2">
                <Wrench className="h-4 w-4" /> Peças usadas
              </h2>
              <Deferred data="parts" fallback={
                <p className="text-xs text-muted-foreground italic">Carregando peças…</p>
              }>
                <PartsTable pecas={parts} />
              </Deferred>
            </section>

            <section className="rounded-lg border bg-card p-4 space-y-2">
              <h2 className="text-sm font-semibold flex items-center gap-2">
                <FileText className="h-4 w-4" /> Anexos
              </h2>
              <Deferred data="anexos" fallback={
                <p className="text-xs text-muted-foreground italic">Carregando anexos…</p>
              }>
                <AnexosList anexos={anexos} />
              </Deferred>
            </section>

            <section className="rounded-lg border bg-card p-4 space-y-2">
              <h2 className="text-sm font-semibold">Histórico</h2>
              <Deferred data="activities" fallback={
                <p className="text-xs text-muted-foreground italic">Carregando histórico…</p>
              }>
                <TimelineAtividades atividades={activities} vazio="Histórico aparece após ações na OS." testId="jobsheet-timeline" />
              </Deferred>
            </section>
          </div>

          {/* No celular a etapa (ação do técnico) vem logo abaixo do cabeçalho, antes do conteúdo
              longo; a partir de lg volta para a coluna da direita. */}
          <aside aria-label="Etapa da OS" className="space-y-4 order-first lg:order-none lg:sticky lg:top-4 lg:self-start">
            <section className="rounded-lg border bg-card p-4 space-y-3">
              <h2 className="text-sm font-semibold flex items-center gap-2">
                <Play className="h-4 w-4" aria-hidden="true" /> Etapa da OS
              </h2>
              <JobSheetFsmPanel
                jobSheetId={job_sheet.id}
                endpoints={fsm.endpoints}
                inPipelineInitial={fsm.in_pipeline}
              />
            </section>
            {cobranca && (
              <section className="rounded-lg border bg-card p-4" data-contract="jobsheet-cobranca">
                <CobrancaDaOs
                  cobranca={cobranca}
                  semVenda={
                    cobranca.concluida
                      ? 'Esta OS foi concluída e não gerou cobrança.'
                      : 'A cobrança nasce quando a OS chega ao status de concluída.'
                  }
                  semValor="A OS foi concluída sem serviço nem peça a cobrar: a cobrança ficou zerada."
                />
              </section>
            )}
          </aside>
        </div>
      </div>
    </>
  );
}

// As três listas abaixo recebiam as props deferidas do controller e desenhavam sempre o vazio.
function PartsTable({ pecas }: { pecas?: Props['parts'] }) {
  if (!pecas || pecas.length === 0) {
    return <EmptyState icon="package" title="Sem peças" description="Adicione peças pelo botão de peças da OS." />;
  }
  return (
    <ul className="divide-y text-sm" data-testid="jobsheet-pecas">
      {pecas.map((p) => (
        <Inline asChild key={p.id} gap={3} justify="between" className="py-1.5">
        <li>
          <span className="min-w-0 break-words">{p.variation_name || 'Peça'}</span>
          <span className="shrink-0 tabular-nums text-muted-foreground">
            {p.quantity.toLocaleString('pt-BR')} {p.unit ?? ''}
          </span>
        </li>
        </Inline>
      ))}
    </ul>
  );
}

function AnexosList({ anexos }: { anexos?: Props['anexos'] }) {
  if (!anexos || anexos.length === 0) {
    return <EmptyState icon="paperclip" title="Sem anexos" description="Anexe fotos ou documentos da OS." />;
  }
  return (
    <ul className="space-y-1 text-sm" data-testid="jobsheet-anexos">
      {anexos.map((a) => (
        <li key={a.id}>
          <a href={a.url} target="_blank" rel="noopener noreferrer" className="text-primary underline-offset-2 hover:underline">
            {a.name}
          </a>
        </li>
      ))}
    </ul>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
JobSheetShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
