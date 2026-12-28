// Wire-up UI FSM ServiceOrder — botões dinâmicos no drawer ServiceOrderSheet
// pra executar transições FSM do reparo (Iniciar diagnóstico, Concluir etc · ADR 0265).
//
// Refs: Wave 7-A backend (ServiceOrderFsmActionController),
//       Pages/Sells/_components/FsmActionPanel.tsx (pattern canon pós-PR #717),
//       ADR 0129 §Service + ADR 0143 (FSM Pipeline LIVE prod biz=1).
//
// CRÍTICO React 19 — useMemo/useCallback nos handlers descendentes pra evitar
// re-render loop no modal de confirmação (lição PR #717 SaleSheet/FsmActionPanel).

import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Check,
  Loader2,
  Lock,
} from 'lucide-react';
import { toast } from 'sonner';
import { Inline } from '@/Components/layout';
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
import { avisoDaCobranca, rotuloDaAcao, rotuloDaConfirmacao, type PrevisaoDeCobranca } from './avisoDaCobranca';

interface FsmStage {
  key: string;
  name: string;
  color: string | null;
  is_terminal?: boolean;
}

// F3 OS-V2-5 — gate (checklist de etapa) da action, vindo do backend.
interface FsmActionGate {
  requirements: Array<{ key: string; label: string; type: string; ok: boolean; blocking: boolean }>;
  blocking_unmet: number;
  total: number;
  done: number;
  satisfied: boolean;
}

interface FsmAction {
  key: string;
  label: string;
  target_stage: FsmStage | null;
  is_critical: boolean;
  requires_confirmation: boolean;
  has_side_effect: boolean;
  can_execute: boolean;
  /** F3 OS-V2-5 — gate da transição (UI desabilita o botão quando não satisfeito). */
  gate?: FsmActionGate;
  /** Preenchida quando a etapa gera a venda da OS: a confirmação diz valor e cliente. */
  cobranca?: PrevisaoDeCobranca | null;
}

interface ActionsResponse {
  service_order_id: number;
  current_stage: FsmStage | null;
  actions: FsmAction[];
  in_pipeline: boolean;
}

interface Props {
  serviceOrderId: number;
  enabled: boolean;
  /** Callback chamado após transição bem-sucedida — drawer pai refresh sheet-data + history */
  onTransition?: () => void;
  /** Ação que já está no botão principal do próximo passo: aqui entram só as outras. */
  omitir?: string | null;
  /** Bump: a etapa mudou fora daqui. */
  refreshToken?: number;
}

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

// Ação DESTRUTIVA (Cancelar OS etc) ≠ ação crítica positiva (Concluir/Aprovar).
// Destrutiva é texto vermelho sem fundo: não compete com a ação primária da etapa.
function isDestructiveAction(action: FsmAction): boolean {
  return /cancel/i.test(action.key) || action.target_stage?.key === 'cancelada';
}

const DESTRUCTIVE_CLASS = 'text-destructive hover:bg-destructive/10 hover:text-destructive';

/**
 * Empty state quando OS ainda não tem current_stage_id (legada / pré-FSM).
 * Mostra botão "Iniciar o fluxo" que chama o endpoint backend Wave 7-A.
 */
function StartPipelineEmptyState({
  serviceOrderId,
  onStarted,
}: {
  serviceOrderId: number;
  onStarted: () => void;
}) {
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const startPipeline = useCallback(async () => {
    setStarting(true);
    setError(null);
    try {
      const csrf = getCsrfToken();
      const res = await fetch(`/oficina-auto/service-orders/${serviceOrderId}/fsm/start-pipeline`, {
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
      onStarted();
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Não foi possível iniciar o fluxo.');
    } finally {
      setStarting(false);
    }
  }, [serviceOrderId, onStarted]);

  return (
    <div className="mt-1 space-y-3">
      <p className="text-muted-foreground">
        No fluxo, ela passa pelas etapas do Pátio e cada mudança fica no histórico.
      </p>
      <Button type="button" size="sm" onClick={startPipeline} disabled={starting}>
        {starting ? <Loader2 size={13} className="animate-spin" aria-hidden /> : null}
        Iniciar o fluxo
      </Button>
      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}

export default function ServiceOrderFsmActionPanel({
  serviceOrderId,
  enabled,
  onTransition,
  omitir = null,
  refreshToken = 0,
}: Props) {
  const [data, setData] = useState<ActionsResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [confirmAction, setConfirmAction] = useState<FsmAction | null>(null);
  const [motivo, setMotivo] = useState('');
  const [executing, setExecuting] = useState(false);

  const fetchActions = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await fetch(`/oficina-auto/service-orders/${serviceOrderId}/fsm/actions`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (res.status === 401 || res.status === 403) {
        setError('Sem permissão para ver as ações desta etapa.');
        setData(null);
        return;
      }
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      setData(await res.json());
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Não foi possível carregar as ações da etapa.');
    } finally {
      setLoading(false);
    }
  }, [serviceOrderId]);

  useEffect(() => {
    if (!enabled || !serviceOrderId) return;
    void fetchActions();
  }, [enabled, serviceOrderId, fetchActions, refreshToken]);

  const closeModal = useCallback(() => {
    setConfirmAction(null);
    setMotivo('');
  }, []);

  const doExecute = useCallback(
    async (actionKey: string, payload: Record<string, unknown>) => {
      setExecuting(true);
      try {
        const csrf = getCsrfToken();
        const res = await fetch(`/oficina-auto/service-orders/${serviceOrderId}/fsm/execute`, {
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
          // Erro 4xx/5xx do backend — exibe motivo via toast (substitui alert() legacy)
          toast.error(json?.error ?? `HTTP ${res.status}`);
          return;
        }
        closeModal();
        await fetchActions();
        onTransition?.();
        // Feedback de sucesso — usa label da action recém-executada
        const executedLabel =
          data?.actions.find((a) => a.key === actionKey)?.label ?? actionKey;
        toast.success(actionKey === 'cancelar_os' ? 'OS cancelada.' : `A OS mudou de etapa: ${rotuloDaAcao(executedLabel)}`);
      } catch (e) {
        // Erro de rede / parse — substitui alert() legacy
        toast.error(e instanceof Error ? e.message : 'Erro ao executar transição');
      } finally {
        setExecuting(false);
      }
    },
    [serviceOrderId, data, fetchActions, onTransition, closeModal],
  );

  const executeAction = useCallback(
    async (action: FsmAction) => {
      if (action.requires_confirmation || action.is_critical) {
        setConfirmAction(action);
        return;
      }
      await doExecute(action.key, {});
    },
    [doExecute],
  );

  const confirmExecute = useCallback(async () => {
    if (!confirmAction) return;
    const payload: Record<string, unknown> = {};
    if (motivo.trim() !== '') {
      payload.motivo = motivo.trim();
    }
    await doExecute(confirmAction.key, payload);
  }, [confirmAction, motivo, doExecute]);

  // Memoizar listas derivadas pra estabilizar identidade entre renders
  // (evita re-render loop nos botões filhos — lição PR #717).
  const actionsExecutable = useMemo(
    () => (data?.actions ?? []).filter((a) => a.can_execute && a.key !== omitir),
    [data, omitir],
  );
  // O motivo do cadeado só aparecia no tooltip de um botão desabilitado: agora fica escrito.
  const travadas = actionsExecutable
    .filter((a) => a.gate && !a.gate.satisfied)
    .map((a) => ({
      key: a.key,
      label: a.label,
      falta: (a.gate?.requirements ?? []).filter((r) => r.blocking && !r.ok).map((r) => r.label).join(' · '),
    }));
  // Quem carrega à vista é o próximo passo, logo acima; aqui a lista só aparece quando existe.
  // Relendo: as ações da etapa anterior não valem mais, então não ficam à mostra.
  if (loading && !confirmAction) return null;
  if (error) return <p className="mt-2 text-xs text-muted-foreground">{error}</p>;

  if (!data || !data.in_pipeline) {
    return (
      <StartPipelineEmptyState
        serviceOrderId={serviceOrderId}
        onStarted={() => {
          void fetchActions();
          // Iniciar pipeline muda o estágio da OS — avisa o pai pro StageGate (checklist)
          // refetchar; sem isso ele fica stale até reabrir o drawer (E2E UC-11, run 27276374828).
          onTransition?.();
        }}
      />
    );
  }

  return (
    <div className="mt-2 space-y-2 empty:mt-0">
      {actionsExecutable.length > 0 && (
        <Inline wrap gap={2} role="group" aria-label="Outras ações da etapa">
          {actionsExecutable.map((action) => {
            // Gate não satisfeito desabilita o botão; o que falta fica escrito logo abaixo.
            const gateBlocked = action.gate ? !action.gate.satisfied : false;
            const destructive = isDestructiveAction(action);
            return (
              <Button
                key={action.key}
                type="button"
                size="sm"
                variant={destructive ? 'ghost' : 'outline'}
                onClick={() => executeAction(action)}
                disabled={executing || gateBlocked}
                title={action.target_stage ? `Move para: ${action.target_stage.name}` : 'Não muda a etapa'}
                className={destructive ? DESTRUCTIVE_CLASS : undefined}
              >
                {gateBlocked ? <Lock size={12} aria-hidden /> : null}
                {rotuloDaAcao(action.label)}
              </Button>
            );
          })}
        </Inline>
      )}

      {travadas.map((t) => (
        <p key={t.key} className="text-xs text-muted-foreground">
          Para “{rotuloDaAcao(t.label)}” falta: {t.falta}.
        </p>
      ))}

      {/* Dialog do DS, igual ao da folha do reparo: foco preso, Esc = Cancelar, e não fecha no meio
          da execução. Antes era um overlay à mão, que na gaveta do quadro ficava preso a ela. */}
      <Dialog open={confirmAction !== null} onOpenChange={(aberto) => !aberto && !executing && closeModal()}>
        {confirmAction && (
          <DialogContent className="max-w-md space-y-3">
            <DialogHeader>
              <DialogTitle className="text-sm">{rotuloDaAcao(confirmAction.label)}?</DialogTitle>
              <DialogDescription>
                {confirmAction.cobranca
                  ? avisoDaCobranca(confirmAction.cobranca)
                  : 'Confirme a mudança de etapa da OS.'}
                {confirmAction.target_stage && (
                  <>
                    {' '}
                    A OS vai para <strong>{confirmAction.target_stage.name}</strong>.
                  </>
                )}
              </DialogDescription>
            </DialogHeader>

            <div className="space-y-1">
              <Label htmlFor="motivo-os" className="text-xs">
                Motivo {isDestructiveAction(confirmAction) ? '(recomendado)' : '(opcional)'}
              </Label>
              <Textarea
                id="motivo-os"
                value={motivo}
                onChange={(e) => setMotivo(e.target.value)}
                placeholder="Fica registrado no histórico da OS"
                rows={2}
                disabled={executing}
                className="text-xs"
              />
            </div>

            <DialogFooter className="pt-1">
              <Button variant="outline" size="sm" onClick={closeModal} disabled={executing}>
                Voltar
              </Button>
              <Button
                variant={isDestructiveAction(confirmAction) ? 'destructive' : 'default'}
                size="sm"
                onClick={confirmExecute}
                disabled={executing}
              >
                {executing ? (
                  <>
                    <Loader2 size={12} className="mr-1 animate-spin" />
                    Executando…
                  </>
                ) : (
                  <>
                    <Check size={12} className="mr-1" />
                    {confirmAction.cobranca
                      ? rotuloDaConfirmacao(confirmAction.label)
                      : 'Confirmar'}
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
