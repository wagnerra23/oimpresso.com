// VdBulkEmitModal — emitir as notas de várias vendas, uma por vez, com o resultado de cada uma (UC-SELL-LOTE-01).
// Cada venda recebe a nota dela: NF-e, NFS-e ou as duas (`emitirNotasDaVenda`, UC-SIDX-42).
// Refs: memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md gap #4
//
// Usa as mesmas rotas da emissão de uma nota, que já devolvem a nota existente se a venda foi emitida. Até 2026-12-24 esta janela sorteava o resultado e
// inventava o protocolo: nenhuma nota saía.

import { useEffect, useRef, useState } from 'react';
import { X, Check, AlertCircle, Loader2, Circle } from 'lucide-react';
import { toast } from 'sonner';

import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';

import { emitirNotasDaVenda } from './notaDaVenda';

export interface BulkEmitItem {
  id: number;
  invoice_no: string;
  customer_name: string | null;
}

type ItemStatus = 'pending' | 'running' | 'ok' | 'bad';
interface ItemState extends BulkEmitItem {
  status: ItemStatus;
  texto?: string;
  acao?: Acao | null;
}

interface Props {
  open: boolean;
  items: BulkEmitItem[];
  onClose: () => void;
  onCompleted?: (okCount: number, badCount: number) => void;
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
      const r = await emitirNotasDaVenda(states[i]!.id);
      const deuCerto = r.situacao === 'autorizada' || r.situacao === 'enviada';
      marca({ status: deuCerto ? 'ok' : 'bad', texto: r.situacao === 'autorizada' && !r.texto.includes('autorizada') ? `${r.texto} autorizada` : r.texto, acao: deuCerto ? null : r.acao });
      if (deuCerto) {
        ok++;
        window.dispatchEvent(
          new CustomEvent(r.situacao === 'enviada' ? 'oimpresso:venda-emitted-nfse' : 'oimpresso:venda-emitted-nfe', { detail: { saleId: states[i]!.id, protocolo: r.texto } }),
        );
      } else {
        bad++;
      }
    }
    setRunning(false);
    setFinished(true);
    if (bad === 0) toast.success(`Lote concluído: ${ok} venda${ok === 1 ? '' : 's'} com nota.`);
    else toast.error(`Lote concluído: ${ok} venda${ok === 1 ? '' : 's'} com nota e ${bad} com problema. Veja o motivo de cada uma.`);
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
              Emitir notas · {total} venda{total === 1 ? '' : 's'}
            </h2>
            <small>
              {finished
                ? `Concluído · ${okCount} ok · ${badCount} falhas`
                : running
                  ? `Em execução · ${done}/${total}`
                  : 'Mercadoria sai em NF-e e serviço em NFS-e. Uma venda por vez, quando você iniciar'}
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
                    #{s.invoice_no} · {s.customer_name ?? 'Cliente'}
                  </b>
                  {s.texto && <small>{s.texto} <AcaoDaRecusa acao={s.acao} /></small>}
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
              Emitir as notas de {total} venda{total === 1 ? '' : 's'}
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
