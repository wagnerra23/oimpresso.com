// ServiceOrderStageGate — o próximo passo da OS (F3 OS-V2-5 · .ofd-proximo do protótipo).
//
// Diz o que falta para a PRÓXIMA etapa e a avança. A trava é do servidor
// (ServiceOrderFsmActionController::execute valida a MESMA regra): GET /fsm/gate lista os
// requisitos, POST /fsm/execute {action_key} avança. Quem tem can_override pode avançar sem
// completar, e isso fica registrado na trilha.
//
// Requisitos:
//   - auto   → puxados do sistema (DVI/fotos/itens/aprovação). Bloqueiam.
//   - manual → conferência humana (checkbox persistido local). Advisory, não bloqueia.
//   - `assinatura` (entrega, só quando a empresa exige — US-OFICINA-048) → pendente, abre o
//     quadro de assinatura abaixo da lista; salvar recarrega o gate.
//   - `cliente` (etapa que cobra, só quando falta) → leva a Editar OS; nem o gerente libera.
//
// CRÍTICO React 19 — useCallback nos handlers. Multi-tenant Tier 0 [ADR 0093]: backend escopa.

import { Fragment, useCallback, useEffect, useState, type ReactNode } from 'react';
import { Check, Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import { Link } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { Inline } from '@/Components/layout';
import { ConfirmarAcaoDialog } from '../../_components/ConfirmarAcaoDialog';
import { avisoDaCobranca, rotuloDaAcao, rotuloDaConfirmacao, type PrevisaoDeCobranca } from './avisoDaCobranca';
import ServiceOrderSignaturePad from './ServiceOrderSignaturePad';

interface GateRequirement {
  key: string;
  label: string;
  type: 'auto' | 'manual' | string;
  ok: boolean;
  blocking: boolean;
}

interface ForwardAction {
  key: string;
  label: string;
  is_critical: boolean;
  target_stage: { key: string; name: string; color: string | null } | null;
  /** Preenchida quando a etapa gera a venda: o avanço pede confirmação com valor e cliente. */
  cobranca?: PrevisaoDeCobranca | null;
  /** false = o papel do usuário não executa esta etapa. */
  can_execute?: boolean;
}

interface GateResponse {
  in_pipeline: boolean;
  current_stage: { key: string; name: string; color: string | null; is_terminal: boolean } | null;
  forward_action: ForwardAction | null;
  requirements: GateRequirement[];
  blocking_unmet: number;
  total: number;
  done: number;
  satisfied: boolean;
  can_override: boolean;
}

interface Props {
  serviceOrderId: number;
  enabled: boolean;
  /** Chamado após avançar a etapa — drawer pai refetch (status/itens/timeline). */
  onChanged?: () => void;
  /** Bump pra forçar refetch quando o pipeline muda FORA daqui (ex.: "Iniciar o
      fluxo" no FsmActionPanel) — sem isso o checklist fica stale até reabrir o drawer
      (bug pego pelo E2E UC-11, run 27276374828). */
  refreshToken?: number;
  /** "22/12 às 14:30", para a OS já entregue. */
  entregueEm?: string | null;
  /** Ação da vez ao lado do botão (reenviar link, abrir o título). */
  extra?: ReactNode;
  /** Demais ações da etapa; recebe a chave da que já está no botão principal. */
  outrasAcoes?: (principal: string | null) => ReactNode;
}

/** O que falta fazer, em verbo: o rótulo do botão às vezes conta o que já houve ("Peças chegaram"). */
const VERBO: Record<string, string> = {
  iniciar_diagnostico: 'iniciar o diagnóstico',
  enviar_orcamento: 'enviar o orçamento para aprovação',
  aprovar_pedir_pecas: 'pedir as peças',
  aprovar_executar: 'começar o serviço',
  pecas_chegaram: 'começar o serviço',
  concluir_servico: 'concluir o serviço',
  entregar: 'entregar ao cliente',
};

const CARTAO = 'rounded-lg border border-border bg-card p-4 text-[13px] shadow-xs';

function csrfToken(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

// Prefixo canônico multi-tenant Tier 0 (R3 · AP3): oimpresso.<modulo>.*
const stageGateKey = (osId: number) => `oimpresso.oficinaauto.stageGate.${osId}`;

// Checks manuais (advisory) persistidos por OS — não afetam o gate do servidor.
function readManual(osId: number): Record<string, boolean> {
  try {
    return JSON.parse(localStorage.getItem(stageGateKey(osId)) || '{}');
  } catch {
    return {};
  }
}

export default function ServiceOrderStageGate({ serviceOrderId, enabled, onChanged, refreshToken = 0, entregueEm, extra, outrasAcoes }: Props) {
  const [data, setData] = useState<GateResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [executing, setExecuting] = useState(false);
  const [manual, setManual] = useState<Record<string, boolean>>({});
  // Avanço que cobra o cliente esperando o "sim" (guarda se foi com override).
  const [aConfirmar, setAConfirmar] = useState<{ override: boolean } | null>(null);

  const fetchGate = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await fetch(`/oficina-auto/service-orders/${serviceOrderId}/fsm/gate`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (res.status === 403) {
        setError('Sem permissão para ver o próximo passo.');
        setData(null);
        return;
      }
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      setData((await res.json()) as GateResponse);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erro ao carregar checklist');
    } finally {
      setLoading(false);
    }
  }, [serviceOrderId]);

  useEffect(() => {
    if (!enabled || !serviceOrderId) return;
    setManual(readManual(serviceOrderId));
    void fetchGate();
  }, [enabled, serviceOrderId, fetchGate, refreshToken]);

  const setManualCheck = useCallback(
    (key: string, checked: boolean) => {
      setManual((prev) => {
        const next = { ...prev, [key]: checked };
        try {
          localStorage.setItem(stageGateKey(serviceOrderId), JSON.stringify(next));
        } catch {
          /* ignore quota */
        }
        return next;
      });
    },
    [serviceOrderId],
  );

  const advance = useCallback(
    async (actionKey: string, override: boolean) => {
      setExecuting(true);
      try {
        const res = await fetch(`/oficina-auto/service-orders/${serviceOrderId}/fsm/execute`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ action_key: actionKey, ...(override ? { override: true } : {}) }),
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          toast.error(json?.error ?? `HTTP ${res.status}`);
          // Re-sincroniza o gate (pode ter mudado o que falta).
          void fetchGate();
          return;
        }
        toast.success(override ? 'A OS mudou de etapa. Ficou registrado que o responsável liberou.' : 'A OS mudou de etapa.');
        await fetchGate();
        onChanged?.();
      } catch (e) {
        toast.error(e instanceof Error ? e.message : 'Falha ao avançar etapa.');
      } finally {
        setExecuting(false);
      }
    },
    [serviceOrderId, fetchGate, onChanged],
  );

  if (loading && !data) return <Skeleton className="h-32 w-full rounded-lg" />;

  const etapa = data?.current_stage ?? null;
  const forward = data?.forward_action ?? null;

  if (!error && data?.in_pipeline && !forward && etapa?.is_terminal) {
    const entregue = etapa.key === 'entregue';
    return (
      <section className={cn(CARTAO, entregue && 'border-success/45')}>
        <h3 className="text-sm font-semibold text-foreground">{entregue ? 'Veículo entregue' : etapa.name}</h3>
        <p className="mt-1 text-muted-foreground">
          {entregue && entregueEm ? `${entregueEm}. ` : ''}Esta OS está encerrada.
        </p>
      </section>
    );
  }

  // A conferência manual é lembrete local; quem trava é o servidor (data.satisfied).
  const items = (data?.requirements ?? []).map((r) => ({ ...r, feito: r.type === 'manual' ? !!manual[r.key] : r.ok }));
  const feitos = items.filter((i) => i.feito).length;
  const pronto = data?.satisfied ?? false;
  const faltam = data?.blocking_unmet ?? 0;
  const podeAvancar = forward !== null && forward.can_execute !== false;
  const previsao = forward?.cobranca ?? null;
  const avancar = (override: boolean) => {
    if (!forward) return;
    if (previsao) setAConfirmar({ override });
    else void advance(forward.key, override);
  };
  const acao = VERBO[forward?.key ?? ''] ?? (forward?.label ?? '').toLocaleLowerCase('pt-BR');
  const aConferir = items.some((i) => i.type === 'manual' && !i.feito);
  const titulo = error
    ? 'Próximo passo'
    : !data?.in_pipeline
      ? 'Esta OS ainda não entrou no fluxo'
      : !forward
        ? 'Sem próxima etapa'
        : pronto
          ? `${aConferir ? 'Confira antes de' : 'Tudo certo para'} ${acao}`
          : `${faltam === 1 ? 'Falta 1 item' : `Faltam ${faltam} itens`} para ${acao}`;

  return (
    <section className={cn(CARTAO, forward && pronto && 'border-success/45')} aria-label="Próximo passo">
      <h3 className="text-sm font-semibold text-foreground">{titulo}</h3>
      {error ? <p className="mt-1 text-muted-foreground">{error}</p> : null}

      {items.length > 0 && (
        <>
          <Inline gap={1} className="mt-3" aria-hidden>
            {items.map((it, i) => (
              <span key={it.key} className={cn('h-[3px] flex-1 rounded-sm', i < feitos ? 'bg-success' : 'bg-border')} />
            ))}
          </Inline>
          <ul className="mt-2.5">
            {items.map((it) => (
              <Inline asChild key={it.key} className={cn('min-h-7 pointer-coarse:min-h-11', it.feito ? 'text-muted-foreground' : 'text-foreground')}>
                <li>
                  {it.type === 'manual' ? (
                    <Checkbox
                      id={`gate-${serviceOrderId}-${it.key}`}
                      checked={it.feito}
                      onCheckedChange={(c) => setManualCheck(it.key, c === true)}
                      className="size-4 shrink-0"
                    />
                  ) : (
                    <span
                      aria-hidden
                      className={cn(
                        'grid size-4 shrink-0 place-items-center rounded-full border-[1.5px]',
                        it.feito ? 'border-success text-success-fg' : 'border-muted-foreground/60',
                      )}
                    >
                      {it.feito ? <Check size={10} strokeWidth={3} /> : null}
                    </span>
                  )}
                  {it.type === 'manual' ? (
                    <label htmlFor={`gate-${serviceOrderId}-${it.key}`} className="cursor-pointer">{it.label}</label>
                  ) : (
                    <span>
                      {it.label}
                      <span className="sr-only">{it.feito ? ', feito' : ', falta'}</span>
                    </span>
                  )}
                </li>
              </Inline>
            ))}
          </ul>
        </>
      )}

      {items.some((i) => i.key === 'cliente' && !i.ok) && (
        <Link
          href={`/oficina-auto/ordens-servico/${serviceOrderId}/edit`}
          className="mt-2 inline-block font-medium text-primary underline-offset-2 hover:underline"
        >
          Informar o cliente da OS
        </Link>
      )}
      {items.some((i) => i.key === 'assinatura' && !i.ok) && (
        <ServiceOrderSignaturePad serviceOrderId={serviceOrderId} onSaved={() => void fetchGate()} />
      )}

      {forward && !podeAvancar ? (
        <p className="mt-2 text-muted-foreground">Seu usuário não avança esta etapa.</p>
      ) : null}

      <Inline wrap className="mt-3 empty:hidden">
        {forward && podeAvancar ? (
          <Button
            type="button"
            size="sm"
            variant={pronto ? 'default' : 'outline'}
            disabled={!pronto || executing || loading}
            onClick={() => avancar(false)}
            data-testid="os-avancar-etapa"
          >
            {executing ? <Loader2 size={13} className="animate-spin" aria-hidden /> : null}
            {rotuloDaAcao(forward.label)}
          </Button>
        ) : null}
        {extra}
        {forward && podeAvancar && !pronto && data?.can_override ? (
          <Button type="button" size="sm" variant="ghost" disabled={executing} onClick={() => avancar(true)}>
            Avançar mesmo assim (responsável)
          </Button>
        ) : null}
      </Inline>

      {/* A chave troca com a etapa: as ações da etapa anterior somem na hora, em vez de esperar a nova leitura. */}
      <Fragment key={etapa?.key ?? 'fora'}>{outrasAcoes?.(forward?.key ?? null)}</Fragment>

      {forward && previsao && (
        <ConfirmarAcaoDialog
          largo
          aberto={aConfirmar !== null}
          titulo={`${rotuloDaAcao(forward.label)}?`}
          descricao={avisoDaCobranca(previsao)}
          confirmar={rotuloDaConfirmacao(forward.label)}
          onConfirmar={() => {
            const override = aConfirmar?.override ?? false;
            setAConfirmar(null);
            void advance(forward.key, override);
          }}
          onFechar={() => setAConfirmar(null)}
        />
      )}
    </section>
  );
}
