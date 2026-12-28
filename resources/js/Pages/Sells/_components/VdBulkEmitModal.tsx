// VdBulkEmitModal — emitir NF-e de várias vendas, uma por vez, com o resultado de cada uma (UC-SELL-LOTE-01).
// Refs: memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md gap #4
//
// Cada venda chama a mesma rota da emissão de uma nota (`POST /nfe-brasil/transactions/{id}/emitir`, que
// já devolve a nota existente se a venda foi emitida). Até 2026-12-24 esta janela sorteava o resultado e
// inventava o protocolo: nenhuma nota saía.

import { useEffect, useRef, useState } from 'react';
import { X, Check, AlertCircle, Loader2, Circle } from 'lucide-react';
import { toast } from 'sonner';

export interface BulkEmitItem {
  id: number;
  invoice_no: string;
  customer_name: string | null;
  kind: 'nfe' | 'nfse';
}

type ItemStatus = 'pending' | 'running' | 'ok' | 'bad';
interface ItemState extends BulkEmitItem {
  status: ItemStatus;
  motivo?: string;
  protocolo?: string;
}

interface Props {
  open: boolean;
  items: BulkEmitItem[];
  onClose: () => void;
  onCompleted?: (okCount: number, badCount: number) => void;
}

/** Emite a NF-e de uma venda e traduz a resposta para a linha da lista. */
async function emitirNota(id: number): Promise<{ status: 'ok' | 'bad'; protocolo?: string; motivo?: string }> {
  try {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const res = await fetch(`/nfe-brasil/transactions/${id}/emitir`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ modelo: '55' }),
    });
    const json = await res.json().catch(() => ({}));
    const em = json?.emissao;
    if (res.ok && em?.status === 'autorizada') return { status: 'ok', protocolo: em.numero ? `NF-e ${em.numero}` : `nota ${em.id}` };
    if (res.ok && (em?.status === 'pendente' || em?.status === 'contingencia')) {
      return { status: 'bad', motivo: 'Enviada, sem resposta da SEFAZ ainda. Acompanhe em Notas Fiscais antes de emitir de novo.' };
    }
    if (res.status === 429) return { status: 'bad', motivo: 'Muitas notas em um minuto. Espere um pouco e emita esta de novo.' };
    return { status: 'bad', motivo: em?.motivo || json?.message || 'A nota não foi autorizada.' };
  } catch {
    return { status: 'bad', motivo: 'Sem conexão. Confira em Notas Fiscais se a nota saiu antes de emitir de novo.' };
  }
}

export default function VdBulkEmitModal({ open, items, onClose, onCompleted }: Props) {
  const [states, setStates] = useState<ItemState[]>([]);
  const [running, setRunning] = useState(false);
  const [finished, setFinished] = useState(false);
  const parar = useRef(false);

  useEffect(() => {
    if (open) {
      setStates(items.map((it) => ({ ...it, status: 'pending' })));
      setRunning(false);
      setFinished(false);
    }
    // Só ao abrir: a lista de vendas recarrega durante o lote e não pode apagar os resultados.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const okCount = states.filter((s) => s.status === 'ok').length;
  const badCount = states.filter((s) => s.status === 'bad').length;
  const runCount = states.filter((s) => s.status === 'running').length;
  const total = states.length;
  const done = okCount + badCount;
  const pctOk = total ? (okCount / total) * 100 : 0;
  const pctBad = total ? (badCount / total) * 100 : 0;

  const startBulk = async () => {
    setRunning(true);
    setFinished(false);
    parar.current = false;
    let ok = 0;
    let bad = 0;
    for (let i = 0; i < states.length; i++) {
      if (parar.current) break;
      const marca = (campos: Partial<ItemState>) => setStates((prev) => prev.map((s, idx) => (idx === i ? { ...s, ...campos } : s)));
      marca({ status: 'running' });
      const r = await emitirNota(states[i]!.id);
      marca(r);
      if (r.status === 'ok') {
        ok++;
        window.dispatchEvent(
          new CustomEvent(`oimpresso:venda-emitted-${states[i]!.kind}`, { detail: { saleId: states[i]!.id, protocolo: r.protocolo } }),
        );
      } else {
        bad++;
      }
    }
    setRunning(false);
    setFinished(true);
    if (bad === 0) toast.success(`Lote concluído: ${ok} autorizada${ok === 1 ? '' : 's'}.`);
    else toast.error(`Lote concluído: ${ok} autorizada${ok === 1 ? '' : 's'} e ${bad} com problema. Veja o motivo de cada uma.`);
    onCompleted?.(ok, bad);
  };

  const close = () => {
    if (!running) onClose();
  };

  if (!open) return null;

  return (
    <div
      className="vd-emit-bd"
      role="dialog"
      aria-modal="true"
      aria-labelledby="vd-bulk-title"
      onClick={(e) => {
        if (e.target === e.currentTarget) close();
      }}
    >
      <div className="vd-emit-modal vd-bulk-emit-modal">
        <header className="vd-emit-h">
          <div className="vd-emit-h-l">
            <h2 id="vd-bulk-title">
              Emitir NF-e · {total} venda{total === 1 ? '' : 's'}
            </h2>
            <small>
              {finished
                ? `Concluído · ${okCount} ok · ${badCount} falhas`
                : running
                  ? `Em execução · ${done}/${total}`
                  : 'As notas vão para a SEFAZ, uma por vez, quando você iniciar'}
            </small>
          </div>
          <button
            type="button"
            className="vd-emit-close"
            onClick={close}
            aria-label="Fechar"
          >
            <X size={18} />
          </button>
        </header>

        <div className="vd-emit-body">
          <div className="vd-bulk-emit-list">
            {states.map((s) => (
              <div key={s.id} className={`vd-bulk-row ${s.status}`}>
                <span className="vd-bulk-row-icon">
                  {s.status === 'pending' && <Circle size={14} />}
                  {s.status === 'running' && <Loader2 size={14} className="vd-emit-spin" />}
                  {s.status === 'ok' && <Check size={14} />}
                  {s.status === 'bad' && <AlertCircle size={14} />}
                </span>
                <div className="vd-bulk-row-main">
                  <b>
                    #{s.invoice_no} · {s.customer_name ?? 'Cliente'} ·{' '}
                    <span style={{ textTransform: 'uppercase', fontSize: 10 }}>
                      {s.kind}
                    </span>
                  </b>
                  {s.status === 'ok' && s.protocolo && (
                    <small>{s.protocolo} autorizada</small>
                  )}
                  {s.status === 'bad' && s.motivo && <small>{s.motivo}</small>}
                </div>
              </div>
            ))}
          </div>

          {total > 0 && (
            <>
              <div className="vd-bulk-progress-bar">
                <div className="vd-bulk-progress-fill ok" style={{ width: `${pctOk}%` }} />
                <div className="vd-bulk-progress-fill bad" style={{ width: `${pctBad}%` }} />
              </div>
              <div className="vd-bulk-progress-summary">
                <span><span className="dot ok" /> {okCount} ok</span>
                <span><span className="dot bad" /> {badCount} falhas</span>
                <span><span className="dot run" /> {runCount} rodando</span>
              </div>
            </>
          )}
        </div>

        <footer className="vd-emit-f">
          <div className="vd-emit-f-spacer" />
          {!running && !finished && (
            <button
              type="button"
              className="vd-emit-btn primary"
              onClick={startBulk}
              disabled={total === 0}
            >
              Emitir {total} nota{total === 1 ? '' : 's'}
            </button>
          )}
          {running && (
            <button type="button" className="vd-emit-btn" onClick={() => { parar.current = true; }}>
              <Loader2 size={14} className="vd-emit-spin" /> Parar depois desta
            </button>
          )}
          {finished && (
            <button type="button" className="vd-emit-btn" onClick={close}>
              Fechar
            </button>
          )}
        </footer>
      </div>
    </div>
  );
}
