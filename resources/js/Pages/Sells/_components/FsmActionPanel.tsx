// Wire-up UI FSM — botões dinâmicos no drawer SaleSheet pra executar transições FSM.
// Refs: PR #637 (backend SaleFsmActionController), ADR 0129 §Service.

import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import {
  AlertTriangle,
  Check,
  CircleSlash,
  Loader2,
  Play,
  Zap,
  X,
} from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';

interface FsmStage {
  key: string;
  name: string;
  color: string | null;
  is_terminal?: boolean;
  /** Etapa final fora dos passos (Cancelado, Perdido). Ausente em backend antigo = false. */
  is_cancelled?: boolean;
}

/** Etapa do processo na trilha do painel "Etapa" (UC-SIDX-16). */
interface FsmTrilhaStage {
  key: string;
  name: string;
  is_terminal: boolean;
  is_cancelled: boolean;
}

interface FsmAction {
  key: string;
  label: string;
  target_stage: FsmStage | null;
  is_critical: boolean;
  requires_confirmation: boolean;
  /** Motor recusa sem motivo (ex.: "Marcar perdido"). Ausente em backend antigo = false. */
  exige_motivo?: boolean;
  has_side_effect: boolean;
  can_execute: boolean;
}

interface ActionsResponse {
  transaction_id: number;
  current_stage: FsmStage | null;
  actions: FsmAction[];
  in_pipeline: boolean;
  /** Processo da venda e trilha de etapas na ordem (UC-SIDX-16). Ausentes em backend antigo. */
  process?: { name: string } | null;
  stages?: FsmTrilhaStage[];
}

interface Props {
  saleId: number;
  enabled: boolean;
  /** Callback chamado após transição bem-sucedida — drawer pai refresh sheet-data + history */
  onTransition?: () => void;
  /**
   * 'lista' (padrão) = layout antigo, usado em Repair/Show.
   * 'etapa' = painel "Etapa" do protótipo (`prototipo-ui/cowork/Wagner/fsm-etapa.jsx`), usado no
   * topo da gaveta da venda: etapa atual + processo, trilha, "O que pode acontecer daqui".
   */
  variante?: 'lista' | 'etapa';
  /** Pergunta logo se cancela, com a mesma ação e a mesma permissão do botão daqui (UC-SIDX-43). */
  cancelarAoAbrir?: boolean;
}

/** A ação que leva a venda ao cancelamento, se ela existe nesta etapa. "Perdido" também encerra, então o nome desempata. */
function acaoDeCancelar(d: ActionsResponse): FsmAction | undefined {
  const encerra = new Set((d.stages ?? []).filter((s) => s.is_cancelled).map((s) => s.key));
  const candidatas = d.actions.filter((a) => a.target_stage && encerra.has(a.target_stage.key));
  return candidatas.find((a) => a.key.startsWith('cancelar')) ?? candidatas[0];
}

const STAGE_COLOR_MAP: Record<string, string> = {
  gray: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
  blue: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
  cyan: 'bg-cyan-100 text-cyan-700 dark:bg-cyan-900/40 dark:text-cyan-300',
  amber: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
  violet: 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300',
  indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
  emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
  green: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
  red: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
  slate: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
};

const stageBadge = (stage: FsmStage | null) => {
  if (!stage) return null;
  const classes = STAGE_COLOR_MAP[stage.color ?? 'gray'] ?? STAGE_COLOR_MAP.gray;
  return (
    <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ${classes}`}>
      {stage.name}
    </span>
  );
};

async function getCsrfToken(): Promise<string> {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

/**
 * Empty state quando venda ainda não tem current_stage_id (legada).
 * Mostra botão "Iniciar pipeline FSM" que chama o endpoint backend.
 */
function StartPipelineEmptyState({ saleId, onStarted }: { saleId: number; onStarted: () => void }) {
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const startPipeline = async () => {
    setStarting(true);
    setError(null);
    try {
      const csrf = await getCsrfToken();
      const res = await fetch(`/sells/${saleId}/fsm-start-pipeline`, {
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
      setError(e instanceof Error ? e.message : 'Não foi possível iniciar as etapas');
    } finally {
      setStarting(false);
    }
  };

  return (
    <div className="space-y-2">
      <p className="text-xs text-muted-foreground">
        Esta venda ainda não segue as etapas (orçamento, produção, faturamento).
        Ao iniciar, cada mudança de etapa fica registrada no histórico.
      </p>
      <Button
        size="sm"
        variant="outline"
        onClick={startPipeline}
        disabled={starting}
        className="text-xs max-sm:min-h-11"
      >
        {starting ? (
          <>
            <Loader2 size={12} className="mr-1 animate-spin" />
            Iniciando…
          </>
        ) : (
          <>
            <Play size={12} className="mr-1" />
            Iniciar etapas
          </>
        )}
      </Button>
      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}

const CANCELAR = 'O estoque volta e a conta a receber é cancelada. O cancelamento da nota e da cobrança em aberto é pedido em seguida. Se já entrou dinheiro ou a nota não pode mais ser cancelada, nada muda e o motivo aparece.';

/** O que o cancelamento da venda faz, em português. O do fluxo pronto não avisa o cliente (UC-VCAN-20). */
const O_QUE_CANCELAR_FAZ: Record<string, string | undefined> = {
  cancelar: CANCELAR,
  cancelar_venda: `${CANCELAR} O cliente pode receber um aviso.`,
};

export default function FsmActionPanel({ saleId, enabled, onTransition, variante = 'lista', cancelarAoAbrir = false }: Props) {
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
      const res = await fetch(`/api/sells/${saleId}/fsm-actions`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (res.status === 401 || res.status === 403) {
        setError('Você não tem permissão para ver as etapas desta venda');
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
  }, [saleId]);

  useEffect(() => {
    if (!enabled || !saleId) return;
    fetchActions();
  }, [enabled, saleId, fetchActions]);

  const jaPerguntou = useRef(false);
  useEffect(() => {
    if (!cancelarAoAbrir) {
      jaPerguntou.current = false;
      return;
    }
    if (!data || data.transaction_id !== saleId || jaPerguntou.current) return;
    jaPerguntou.current = true;
    const acao = acaoDeCancelar(data);
    if (acao?.can_execute) setConfirmAction(acao);
    else toast.error(acao ? 'Você não tem permissão para cancelar esta venda.' : 'Esta venda não pode ser cancelada na etapa em que está.');
  }, [cancelarAoAbrir, data, saleId]);

  const closeModal = () => {
    setConfirmAction(null);
    setMotivo('');
  };

  const executeAction = async (action: FsmAction) => {
    if (action.requires_confirmation || action.is_critical || action.exige_motivo) {
      setConfirmAction(action);
      return;
    }
    await doExecute(action.key, {});
  };

  const doExecute = async (actionKey: string, payload: Record<string, unknown>) => {
    setExecuting(true);
    try {
      const csrf = await getCsrfToken();
      const res = await fetch(`/sells/${saleId}/fsm-action`, {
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
      // Feedback de sucesso — usa label da action recém-executada (lookup no state atual)
      const executedLabel =
        data?.actions.find((a) => a.key === actionKey)?.label ?? actionKey;
      toast.success(`Etapa atualizada: ${executedLabel}`);
    } catch (e) {
      // Erro de rede / parse — substitui alert() legacy
      toast.error(e instanceof Error ? e.message : 'Não foi possível mudar a etapa');
    } finally {
      setExecuting(false);
    }
  };

  const confirmExecute = async () => {
    if (!confirmAction) return;
    const payload: Record<string, unknown> = {};
    if (motivo.trim() !== '') {
      payload.motivo = motivo.trim();
    }
    await doExecute(confirmAction.key, payload);
  };

  const modal = confirmAction && (
    <ConfirmarTransicao
      action={confirmAction}
      motivo={motivo}
      setMotivo={setMotivo}
      executing={executing}
      onCancel={closeModal}
      onConfirm={confirmExecute}
    />
  );

  if (variante === 'etapa') {
    return (
      <EtapaPainel
        loading={loading}
        error={error}
        data={data}
        executing={executing}
        onExecutar={executeAction}
        semPipeline={<StartPipelineEmptyState saleId={saleId} onStarted={fetchActions} />}
        modal={modal}
      />
    );
  }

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
    return <StartPipelineEmptyState saleId={saleId} onStarted={fetchActions} />;
  }

  const stage = data.current_stage;

  return (
    <div className="space-y-3">
      {stage && (
        <div className="flex items-center gap-2 text-sm">
          <span className="text-muted-foreground">Estágio atual:</span>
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
                {action.is_critical ? <AlertTriangle size={12} className="mr-1" /> : <Play size={12} className="mr-1" />}
                {action.label}
                {action.has_side_effect && <Zap size={12} className="ml-1 opacity-70" />}
              </Button>
            ))}
        </div>
      )}

      {data.actions.some((a) => ! a.can_execute) && (
        <p className="text-xs text-muted-foreground italic flex items-center gap-1">
          <CircleSlash size={12} />
          {data.actions.filter((a) => ! a.can_execute).length} ação(ões) oculta(s) por falta de permissão
        </p>
      )}

      {modal}
    </div>
  );
}

/** Confirmação de transição — mesmo modal dos dois layouts (motivo obrigatório/recomendado/opcional). */
function ConfirmarTransicao({
  action,
  motivo,
  setMotivo,
  executing,
  onCancel,
  onConfirm,
}: {
  action: FsmAction;
  motivo: string;
  setMotivo: (v: string) => void;
  executing: boolean;
  onCancel: () => void;
  onConfirm: () => void;
}) {
  const oCancelarFaz = O_QUE_CANCELAR_FAZ[action.key];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="bg-background border rounded-lg shadow-lg max-w-md w-full p-4 space-y-3">
        <Inline justify="between">
          <h3 className="font-semibold text-sm">{oCancelarFaz ? 'Cancelar esta venda?' : `Confirmar: ${action.label}`}</h3>
          <Button variant="ghost" size="sm" onClick={onCancel} disabled={executing} aria-label="Fechar">
            <X size={16} />
          </Button>
        </Inline>

        <div className="text-xs text-muted-foreground space-y-1">
          {action.is_critical && !oCancelarFaz && (
            <p className="text-warning flex items-center gap-1">
              <AlertTriangle size={12} />
              Ação crítica — requer autorização explícita
            </p>
          )}
          {action.has_side_effect && oCancelarFaz && <p className="text-foreground">{oCancelarFaz}</p>}
          {action.has_side_effect && !oCancelarFaz && (
            <p className="flex items-center gap-1">
              <Zap size={12} />
              Esta ação dispara efeitos colaterais (estoque, NFe, boletos, notificação)
            </p>
          )}
          {action.target_stage && !oCancelarFaz && (
            <p>
              Vai para a etapa: <strong>{action.target_stage.name}</strong>
            </p>
          )}
        </div>

        <div className="space-y-1">
          <Label htmlFor="motivo" className="text-xs">
            Motivo {action.exige_motivo ? '(obrigatório)' : action.is_critical ? '(recomendado)' : '(opcional)'}
          </Label>
          <Textarea
            id="motivo"
            value={motivo}
            onChange={(e) => setMotivo(e.target.value)}
            placeholder="Ex: Cliente solicitou via WhatsApp 14h32"
            rows={2}
            disabled={executing}
            className="text-xs"
          />
        </div>

        <Inline justify="end" gap={2} className="pt-1">
          <Button variant="outline" size="sm" onClick={onCancel} disabled={executing}>
            Voltar
          </Button>
          <Button
            variant={action.is_critical ? 'destructive' : 'default'}
            size="sm"
            onClick={onConfirm}
            disabled={executing || (Boolean(action.exige_motivo) && motivo.trim() === '')}
          >
            {executing ? (
              <>
                <Loader2 size={12} className="mr-1 animate-spin" />
                Executando…
              </>
            ) : (
              <>
                <Check size={12} className="mr-1" />
                {oCancelarFaz ? 'Cancelar a venda' : 'Confirmar'}
              </>
            )}
          </Button>
        </Inline>
      </div>
    </div>
  );
}

/** "Ir para Faturado" e "Cancelar" (para Cancelado) já dizem onde a venda vai parar: a seta repetiria a palavra. */
function jaDizOndeVai(acao: string, etapa: string): boolean {
  const raiz = etapa.trim().toLowerCase();
  return acao.toLowerCase().includes(raiz.length > 6 ? raiz.slice(0, -2) : raiz);
}

/**
 * Painel "Etapa" da gaveta da venda — porte do `OiEtapaPainel` do protótipo
 * (`prototipo-ui/cowork/Wagner/fsm-etapa.jsx` + `fsm-etapa.css`), com dado real do motor FSM:
 * etapa atual + processo + "Regras desta etapa" · trilha das etapas (as finais fora dos passos,
 * como Cancelado e Perdido, só aparecem quando são a atual) · "O que pode acontecer daqui" com
 * as ações que o usuário pode executar. As ações seguem executáveis aqui (o protótipo, em modo
 * leitura, só lista): na produção este é o único lugar da gaveta que move a venda de etapa.
 */
function EtapaPainel({
  loading,
  error,
  data,
  executing,
  onExecutar,
  semPipeline,
  modal,
}: {
  loading: boolean;
  error: string | null;
  data: ActionsResponse | null;
  executing: boolean;
  onExecutar: (a: FsmAction) => void;
  semPipeline: ReactNode;
  modal: ReactNode;
}) {
  const rotulo = 'text-[10.5px] font-semibold uppercase tracking-[0.05em] text-muted-foreground';
  const caixa = 'flex flex-col gap-2.5 rounded-lg border border-border bg-card px-3.5 py-3 text-[12.5px] text-foreground';

  if (loading) {
    return (
      <section className={caixa} aria-label="Etapa da venda" aria-busy="true">
        <Inline asChild gap={2}>
          <span className="text-xs text-muted-foreground">
            <Loader2 size={14} className="animate-spin" aria-hidden="true" />
            Carregando a etapa…
          </span>
        </Inline>
      </section>
    );
  }

  if (error) {
    return (
      <section className={caixa} aria-label="Etapa da venda">
        <p className="m-0 text-xs text-muted-foreground">{error}</p>
      </section>
    );
  }

  if (!data || !data.in_pipeline) {
    return (
      <section className={caixa} aria-label="Etapa da venda">
        <span className={rotulo}>Etapa</span>
        {semPipeline}
      </section>
    );
  }

  const atual = data.current_stage;
  const fimX = Boolean(atual?.is_cancelled);
  const trilha = (data.stages ?? []).filter((s) => !s.is_cancelled || s.key === atual?.key);
  const idx = trilha.findIndex((s) => s.key === atual?.key);
  const visiveis = data.actions.filter((a) => a.can_execute);
  const ocultas = data.actions.length - visiveis.length;

  return (
    <section className={caixa} aria-label={'Etapa do processo ' + (data.process?.name ?? 'da venda')}>
      <Inline wrap align="baseline" gap={1} className="gap-x-2">
        <span className={rotulo}>Etapa</span>
        <b className="text-[13.5px] font-semibold">{atual?.name ?? '—'}</b>
        {data.process?.name && <span className="text-muted-foreground">{data.process.name}</span>}
        <a
          href="/fluxos"
          className="ml-auto rounded px-1 py-0.5 text-[11.5px] font-medium text-primary hover:underline underline-offset-[3px] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        >
          Regras desta etapa
        </a>
      </Inline>

      {trilha.length > 0 && (
        <ol className="m-0 flex list-none flex-wrap gap-1 p-0" aria-label="Etapas do processo">
          {trilha.map((s, i) => {
            const agora = i === idx;
            const feito = !fimX && idx >= 0 && i < idx;
            return (
              <li
                key={s.key}
                aria-current={agora ? 'step' : undefined}
                className={
                  'whitespace-nowrap rounded-full border px-2 py-0.5 text-[11.5px] ' +
                  (agora && !fimX
                    ? 'border-primary bg-primary font-semibold text-primary-foreground'
                    : agora && fimX
                      ? 'border-destructive font-semibold text-destructive'
                      : feito
                        ? 'border-primary/30 text-foreground/80'
                        : 'border-border text-muted-foreground')
                }
              >
                {s.name}
              </li>
            );
          })}
        </ol>
      )}

      {fimX && (
        <p className="m-0 text-destructive">
          Encerrado em <b>{atual?.name}</b> — nenhuma ação sai daqui.
        </p>
      )}

      {visiveis.length > 0 && (
        <Stack className="gap-1.5 border-t border-border pt-2.5">
          <span className={rotulo}>O que pode acontecer daqui</span>
          <Inline wrap className="gap-1.5">
            {visiveis.map((a) => (
              <button
                key={a.key}
                type="button"
                onClick={() => onExecutar(a)}
                disabled={executing}
                title={a.target_stage ? `Leva a venda para ${a.target_stage.name}` : 'Ação que não muda a etapa'}
                className={
                  'inline-flex min-h-[28px] items-center gap-1 rounded-md border px-2.5 text-[12.5px] transition-colors disabled:cursor-not-allowed disabled:opacity-60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary ' +
                  (a.is_critical
                    ? 'border-destructive/40 text-destructive hover:bg-destructive/10'
                    : 'border-border text-foreground/80 hover:border-primary hover:text-primary')
                }
              >
                {a.label}
                {a.target_stage && !jaDizOndeVai(a.label, a.target_stage.name) ? ` → ${a.target_stage.name}` : ''}
                {a.has_side_effect && <Zap size={11} className="opacity-70" aria-label="dispara efeitos" />}
              </button>
            ))}
          </Inline>
        </Stack>
      )}

      {visiveis.length === 0 && !fimX && !atual?.is_terminal && (
        <p className="m-0 text-muted-foreground">Nenhuma ação nesta etapa.</p>
      )}
      {visiveis.length === 0 && !fimX && atual?.is_terminal && (
        <p className="m-0 text-muted-foreground">
          Fluxo concluído em <b>{atual.name}</b>.
        </p>
      )}

      {ocultas > 0 && (
        <p className="m-0 flex items-center gap-1 text-[11.5px] text-muted-foreground">
          <CircleSlash size={12} aria-hidden="true" />
          {ocultas} ação(ões) oculta(s) por falta de permissão
        </p>
      )}

      {modal}
    </section>
  );
}
