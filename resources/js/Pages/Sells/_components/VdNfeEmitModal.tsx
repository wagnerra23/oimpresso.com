// VdNfeEmitModal — Emit NF-e 3-step modal (KB-9.75 Cowork bundle 2026-05-26 P0 gap #2).
// Refs:
//   - prototipo-ui/cowork/Wagner/vendas-flow.jsx:294 (canon)
//   - memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md gap #2
//
// Wire-up real (TRAVA-SEGUNDA CU-4, 2026-06-02): a transmissão chama o backend
// real `POST /nfe-brasil/transactions/{id}/emitir` (modelo 55 NF-e B2B; NFC-e 65
// está fora do núcleo). Emite no ambiente configurado do business (homologação
// default). O step 1 é client-side; o 2 lê a prévia do servidor (2026-12-24: antes era um XML inventado).
//
// Steps:
//   1. Review fiscal (CFOP/NCM/CST validações inline + impostos calculados)
//   2. Prévia: o XML real, montado no servidor pelo código da emissão, e os avisos antes de enviar
//   3. Transmissão (POST real → autorizada/pendente/rejeitada conforme SEFAZ)

import { useState } from 'react';
import NaturezaLancamentoSelect from './NaturezaLancamentoSelect';
import { NATUREZA_PADRAO, operacaoIdDaEscolha, useNaturezasLancamento } from './naturezaLancamento';
import { X, AlertCircle, CheckCircle2, FileText, Send, Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import {
  validaNcm,
  validaCfop,
  validaCst,
  type ValidationResult,
} from '@/Lib/validacoesFiscaisBr';

// Hub canon `oimpressoToast` (PR #1643) opcional — usa sonner direto pra não criar
// dependência cross-PR. Dispatch `oimpresso:venda-emitted-nfe` continua canônico
// (gap #14 namespace events do r4 visual-comparison).
function dispatchEmitted(saleId: number, protocolo: string) {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new CustomEvent('oimpresso:venda-emitted-nfe', { detail: { saleId, protocolo } }),
    );
  }
}

export interface NfeEmitItem {
  id: number;
  produto: string;
  ncm?: string;
  cfop?: string;
  cst?: string;
  qtd: number;
  unit: number;
  subtotal: number;
}

export interface NfeEmitVenda {
  id: number;
  invoice_no: string;
  customer_name: string | null;
  customer_doc?: string | null;
  uf_emitente?: string;
  uf_destinatario?: string;
  itemsList: NfeEmitItem[];
  total: number;
}

interface Props {
  open: boolean;
  venda: NfeEmitVenda | null;
  onClose: () => void;
  /** Callback após autorização — Show.tsx refresh + dispatch oimpresso:venda-emitted-nfe */
  onSuccess?: (protocolo: string) => void;
}

type EmitStatus = 'idle' | 'transmitting' | 'authorized' | 'rejected' | 'contingency';

interface ValidatedItem extends NfeEmitItem {
  ncmValidation: ValidationResult;
  cfopValidation: ValidationResult;
  cstValidation: ValidationResult;
}

interface Previa { xml: string | null; avisos: string[]; message?: string; acao?: Acao | null }

export default function VdNfeEmitModal({ open, venda, onClose, onSuccess }: Props) {
  const [step, setStep] = useState<1 | 2 | 3>(1);
  const [status, setStatus] = useState<EmitStatus>('idle');
  const [protocolo, setProtocolo] = useState<string | null>(null);
  // Onda E: o que a SEFAZ (ou a falha) disse, e a nota gravada — para mostrar o motivo real e levar
  // à gaveta da nota em /fiscal/nfe, em vez de uma frase genérica.
  const [detalhe, setDetalhe] = useState<string | null>(null);
  const [emissaoId, setEmissaoId] = useState<number | null>(null);
  const [acao, setAcao] = useState<Acao | null>(null);
  const [semResposta, setSemResposta] = useState<'pendente' | 'falha'>('falha');
  const naturezas = useNaturezasLancamento(open);
  const [natureza, setNatureza] = useState(NATUREZA_PADRAO);
  const [previa, setPrevia] = useState<Previa | null>(null);

  if (!open || !venda) return null;

  const items: ValidatedItem[] = venda.itemsList.map((it) => ({
    ...it,
    ncmValidation: validaNcm(it.ncm ?? ''),
    cfopValidation: validaCfop(it.cfop ?? '', {
      ufEmitente: venda.uf_emitente,
      ufDestinatario: venda.uf_destinatario,
    }),
    cstValidation: validaCst(it.cst ?? ''),
  }));

  const allValid = items.every(
    (it) => it.ncmValidation.ok && it.cfopValidation.ok && it.cstValidation.ok,
  );

  // O XML vem do servidor, montado pelo mesmo código da emissão, sem gastar número nem enviar (UC-VSHOW-41).
  const verPrevia = async () => {
    setPrevia(null);
    setStep(2);
    const op = operacaoIdDaEscolha(natureza);
    try {
      const res = await fetch(`/nfe-brasil/api/transactions/${venda.id}/previa${op !== null ? `?operacao_id=${op}` : ''}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const json = await res.json();
      setPrevia({ xml: json.xml ?? null, avisos: json.avisos ?? [], message: json.message, acao: json.acao ?? null });
    } catch {
      setPrevia({ xml: null, avisos: [], message: 'Não foi possível montar a prévia.' });
    }
  };

  const handleTransmit = async () => {
    setStatus('transmitting');
    try {
      const csrf =
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const res = await fetch(`/nfe-brasil/transactions/${venda.id}/emitir`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        // NF-e B2B (produto); NFC-e 65 fora do núcleo. Natureza padrão = sem operacao_id.
        body: JSON.stringify(
          operacaoIdDaEscolha(natureza) !== null
            ? { modelo: '55', operacao_id: operacaoIdDaEscolha(natureza) }
            : { modelo: '55' },
        ),
      });
      const json = await res.json().catch(() => ({}));
      const em = json?.emissao;
      setEmissaoId(typeof em?.id === 'number' ? em.id : null);
      setDetalhe(em?.explicacao ? `${em.explicacao.titulo}. ${em.explicacao.passo}` : (typeof em?.motivo === 'string' && em.motivo ? em.motivo : (json?.message || null)));
      setAcao(em?.explicacao?.acao ?? json?.acao ?? null);

      if (res.ok && em?.status === 'autorizada') {
        const prot = em.chave_44 || em.numero || String(em.id);
        setProtocolo(prot);
        setStatus('authorized');
        toast.success(`NF-e autorizada · ${em.numero ? 'nº ' + em.numero : prot}`);
        dispatchEmitted(venda.id, prot);
        onSuccess?.(prot);
      } else if (res.ok && em?.status === 'pendente') {
        setSemResposta('pendente');
        setStatus('contingency');
        toast.info('NF-e transmitida · aguardando autorização da SEFAZ');
      } else {
        setStatus('rejected');
        toast.error(json?.message || em?.explicacao?.titulo || 'A nota não saiu');
      }
    } catch {
      setSemResposta('falha');
      setDetalhe(null);
      setStatus('contingency');
      toast.info('Falha de comunicação com a SEFAZ · tente novamente');
    }
  };

  const close = () => {
    setStep(1);
    setStatus('idle');
    setProtocolo(null);
    setNatureza(NATUREZA_PADRAO);
    onClose();
  };

  return (
    <div
      className="vd-emit-bd"
      role="dialog"
      aria-modal="true"
      aria-labelledby="vd-emit-title"
      onClick={(e) => {
        if (e.target === e.currentTarget) close();
      }}
    >
      <div className="vd-emit-modal">
        <header className="vd-emit-h">
          <div className="vd-emit-h-l">
            <h2 id="vd-emit-title">Emitir NF-e · #{venda.invoice_no}</h2>
            <small>Cliente: {venda.customer_name ?? '—'}</small>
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

        <div className="vd-emit-steps">
          <div className={`vd-emit-step ${step >= 1 ? 'active' : ''} ${step > 1 ? 'done' : ''}`}>
            <span className="vd-emit-step-num">1</span>
            <span>Revisar fiscal</span>
          </div>
          <div className="vd-emit-step-sep" />
          <div className={`vd-emit-step ${step >= 2 ? 'active' : ''} ${step > 2 ? 'done' : ''}`}>
            <span className="vd-emit-step-num">2</span>
            <span>Preview XML</span>
          </div>
          <div className="vd-emit-step-sep" />
          <div className={`vd-emit-step ${step >= 3 ? 'active' : ''}`}>
            <span className="vd-emit-step-num">3</span>
            <span>Transmissão</span>
          </div>
        </div>

        <div className="vd-emit-body">
          {step === 1 && (
            <div className="vd-emit-step1">
              <p className="vd-emit-hint">
                Conferência fiscal por item. Corrija valores em vermelho antes de prosseguir.
              </p>
              <table className="vd-emit-table">
                <thead>
                  <tr>
                    <th>Produto</th>
                    <th>NCM</th>
                    <th>CFOP</th>
                    <th>CST</th>
                    <th>Qtd</th>
                    <th>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((it) => (
                    <tr key={it.id}>
                      <td>{it.produto}</td>
                      <td className={it.ncmValidation.ok ? '' : 'has-error'}>
                        <span className="vd-emit-tag">{it.ncm ?? '—'}</span>
                        {!it.ncmValidation.ok && (
                          <span className="vd-emit-err">{it.ncmValidation.motivo}</span>
                        )}
                      </td>
                      <td className={it.cfopValidation.ok ? '' : 'has-error'}>
                        <span className="vd-emit-tag">{it.cfop ?? '—'}</span>
                        {!it.cfopValidation.ok && (
                          <span className="vd-emit-err">{it.cfopValidation.motivo}</span>
                        )}
                      </td>
                      <td className={it.cstValidation.ok ? '' : 'has-error'}>
                        <span className="vd-emit-tag">{it.cst ?? '—'}</span>
                        {!it.cstValidation.ok && (
                          <span className="vd-emit-err">{it.cstValidation.motivo}</span>
                        )}
                      </td>
                      <td className="vd-emit-tab-num">{it.qtd}</td>
                      <td className="vd-emit-tab-num">
                        {new Intl.NumberFormat('pt-BR', {
                          style: 'currency',
                          currency: 'BRL',
                        }).format(it.subtotal)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
              {!allValid && (
                <div className="vd-emit-warn">
                  <AlertCircle size={14} />
                  Corrija os campos em vermelho antes de avançar
                </div>
              )}
            </div>
          )}

          {step === 2 && (
            <div className="vd-emit-step2">
              <p className="vd-emit-hint">
                <FileText size={13} /> Prévia da nota, montada agora pelo sistema. O número sai na transmissão.
              </p>
              {previa === null && <p className="vd-emit-hint" role="status">Montando a prévia…</p>}
              {previa?.avisos.map((a) => (
                <div key={a} className="vd-emit-warn" role="alert"><AlertCircle size={14} /> {a}</div>
              ))}
              {previa?.message && (
                <div className="vd-emit-warn" role="alert"><AlertCircle size={14} /> {previa.message} <AcaoDaRecusa acao={previa.acao} /></div>
              )}
              {previa?.xml && <pre className="vd-emit-xml">{previa.xml.replace(/></g, '>\n<')}</pre>}
            </div>
          )}

          {step === 3 && (
            <div className="vd-emit-step3">
              {status === 'idle' && (
                <div className="vd-emit-confirm">
                  <Send size={32} />
                  <h3>Pronto pra transmitir</h3>
                  <p>Total: {new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(venda.total)}</p>
                  <p className="vd-emit-hint">A NF será enviada à SEFAZ. Após autorização, título entra no contas a receber.</p>
                  <NaturezaLancamentoSelect naturezas={naturezas} value={natureza} onChange={setNatureza} />
                </div>
              )}
              {status === 'transmitting' && (
                <div className="vd-emit-loading">
                  <Loader2 size={32} className="vd-emit-spin" />
                  <h3>Transmitindo à SEFAZ…</h3>
                  <p className="vd-emit-hint">Aguardando resposta do webservice</p>
                </div>
              )}
              {status === 'authorized' && (
                <div className="vd-emit-result vd-emit-ok">
                  <CheckCircle2 size={32} />
                  <h3>NF-e autorizada</h3>
                  <p>Protocolo: <code>{protocolo}</code></p>
                </div>
              )}
              {status === 'rejected' && (
                <div className="vd-emit-result vd-emit-bad">
                  <AlertCircle size={32} />
                  <h3>NF-e não autorizada</h3>
                  <p>{detalhe ?? 'A SEFAZ recusou a nota. Confira o cadastro do cliente, do produto e a tributação.'}</p>
                  <AcaoDaRecusa acao={acao} className="vd-emit-btn primary" />
                  {emissaoId !== null && (
                    <p className="vd-emit-hint">
                      <a href={`/fiscal/nfe?tab=todos&status=rejeitadas&nota=${emissaoId}`}>Abrir a nota em Notas Fiscais</a> para ver o que fazer e reenviar.
                    </p>
                  )}
                </div>
              )}
              {status === 'contingency' && (
                <div className="vd-emit-result vd-emit-warn-r">
                  <AlertCircle size={32} />
                  {/* Antes: "Modo contingência ativado — XML armazenado". Não havia contingência nem XML
                      guardado neste caminho (auditoria Fiscal 2026-12-11, A8). */}
                  {semResposta === 'pendente' ? (
                    <>
                      <h3>Nota enviada, sem resposta ainda</h3>
                      <p>A SEFAZ ainda não respondeu. Acompanhe a situação em Notas Fiscais antes de emitir de novo.</p>
                    </>
                  ) : (
                    <>
                      <h3>SEFAZ indisponível</h3>
                      <p>A nota não foi enviada. Tente de novo em alguns minutos.</p>
                    </>
                  )}
                </div>
              )}
            </div>
          )}
        </div>

        <footer className="vd-emit-f">
          {step > 1 && status === 'idle' && (
            <button
              type="button"
              className="vd-emit-btn-ghost"
              onClick={() => setStep((s) => (s - 1) as 1 | 2 | 3)}
            >
              ← Voltar
            </button>
          )}
          <div className="vd-emit-f-spacer" />
          {step === 1 && (
            <button
              type="button"
              className="vd-emit-btn"
              onClick={() => void verPrevia()}
              disabled={!allValid}
            >
              Avançar → Preview
            </button>
          )}
          {step === 2 && (
            <button
              type="button"
              className="vd-emit-btn"
              onClick={() => setStep(3)}
              disabled={!previa?.xml}
            >
              Avançar → Transmitir
            </button>
          )}
          {step === 3 && status === 'idle' && (
            <button type="button" className="vd-emit-btn primary" onClick={handleTransmit}>
              <Send size={14} /> Transmitir SEFAZ
            </button>
          )}
          {step === 3 && (status === 'authorized' || status === 'rejected' || status === 'contingency') && (
            <button type="button" className="vd-emit-btn" onClick={close}>
              Fechar
            </button>
          )}
        </footer>
      </div>
    </div>
  );
}
