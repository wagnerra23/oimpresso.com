// VdNfseEmitModal — Emit NFS-e 3-step modal (KB-9.75 Cowork bundle 2026-05-26 P0 gap #3).
// Refs:
//   - prototipo-ui/cowork/Wagner/vendas-flow.jsx:294 (canon, mesma estrutura NF-e)
//   - memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md gap #3
//
// Diferenças vs NF-e:
//   - SEM CFOP/NCM/CST (impostos NFS-e são via código serviço + ISS)
//   - código serviço (LC 116/2003 Lista de Serviços)
//   - alíquota ISS 2-5% (LC 116/2003 art. 8º-A)
//   - prefeitura webservice (não SEFAZ)
//
// Wire-up real (TRAVA-SEGUNDA CU-4, 2026-06-02): transmite via backend real
// `POST /nfse/transactions/{id}/emitir` (reusa NfseEmissaoService; defaults LC116/
// ISS vêm do NfseProviderConfig). Emissão é assíncrona (job) — homologação default.

import { useEffect, useState } from 'react';
import { X, AlertCircle, CheckCircle2, FileText, Send, Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import { validaIss, type ValidationResult } from '@/Lib/validacoesFiscaisBr';
import { emitirNfse } from './notaDaVenda';
import { hojeLocal } from './visaoSalva';

function dispatchEmittedNfse(saleId: number, rps: string) {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new CustomEvent('oimpresso:venda-emitted-nfse', { detail: { saleId, rps } }),
    );
  }
}

export interface NfseEmitItem {
  id: number;
  servico: string;
  codigoServico?: string; // Lista LC 116/2003; sem ele, vale o da configuração da empresa
  aliquotaIss?: number; // 2-5%; sem ela, vale a da configuração da empresa
  qtd: number;
  unit: number;
  subtotal: number;
}

export interface NfseEmitVenda {
  id: number;
  invoice_no: string;
  customer_name: string | null;
  customer_doc?: string | null;
  itemsList: NfseEmitItem[];
  total: number;
}

interface Props {
  open: boolean;
  venda: NfseEmitVenda | null;
  onClose: () => void;
  onSuccess?: (rps: string) => void;
}

type EmitStatus = 'idle' | 'transmitting' | 'authorized' | 'rejected' | 'contingency';

/** A parte de serviço de uma venda que também tem mercadoria: é só ela que a NFS-e leva (UC-NFSEM-20). */
interface ParteServico {
  itens: { descricao: string; quantidade: number; bruto: number; codigo_servico: string | null }[];
  total: number;
}

interface ValidatedItem extends NfseEmitItem {
  issValidation: ValidationResult;
}

function buildPreviewRps(venda: NfseEmitVenda, items: ValidatedItem[], parte: ParteServico | null): string {
  const total = parte?.total ?? items.reduce((s, it) => s + it.subtotal, 0);
  // Sem alíquota conhecida, o rascunho não inventa o ISS: quem calcula é a emissão (UC-VSHOW-44).
  const issTotal = items.every((it) => it.aliquotaIss != null)
    ? items.reduce((s, it) => s + it.subtotal * ((it.aliquotaIss ?? 0) / 100), 0)
    : null;
  return `<?xml version="1.0" encoding="UTF-8"?>
<EnviarLoteRpsEnvio xmlns="http://www.abrasf.org.br/nfse.xsd">
  <LoteRps Id="lote1" versao="2.04">
    <Cnpj>00000000000000</Cnpj>
    <InscricaoMunicipal>123456</InscricaoMunicipal>
    <QuantidadeRps>1</QuantidadeRps>
    <ListaRps>
      <Rps>
        <InfDeclaracaoPrestacaoServico>
          <Rps>
            <IdentificacaoRps>
              <Numero>${venda.invoice_no.replace(/\D/g, '').padStart(9, '0')}</Numero>
              <Serie>RPS</Serie>
              <Tipo>1</Tipo>
            </IdentificacaoRps>
            <Status>1</Status>
          </Rps>
          <DataEmissao>${new Date().toISOString()}</DataEmissao>
          <CompetenciaServico>${hojeLocal().slice(0, 7)}</CompetenciaServico>
          <Servico>
            ${items
              .map(
                (it) =>
                  (it.codigoServico ? `<ItemListaServico>${it.codigoServico}</ItemListaServico>\n            ` : '') +
                  `<Discriminacao>${it.servico}</Discriminacao>` +
                  (it.aliquotaIss != null ? `\n            <Aliquota>${(it.aliquotaIss / 100).toFixed(4)}</Aliquota>` : ''),
              )
              .join('\n            ')}
            <Valores>
              <ValorServicos>${total.toFixed(2)}</ValorServicos>${issTotal === null ? '' : `
              <ValorIss>${issTotal.toFixed(2)}</ValorIss>`}
            </Valores>
          </Servico>
          <Prestador>
            <CpfCnpj>
              <Cnpj>00000000000000</Cnpj>
            </CpfCnpj>
          </Prestador>
          <Tomador>
            <RazaoSocial>${venda.customer_name ?? 'Cliente'}</RazaoSocial>
          </Tomador>
        </InfDeclaracaoPrestacaoServico>
      </Rps>
    </ListaRps>
  </LoteRps>
</EnviarLoteRpsEnvio>`;
}

export default function VdNfseEmitModal({ open, venda, onClose, onSuccess }: Props) {
  const [step, setStep] = useState<1 | 2 | 3>(1);
  const [status, setStatus] = useState<EmitStatus>('idle');
  const [rps, setRps] = useState<string | null>(null);
  // Onda E: a mensagem real da prefeitura (antes só no toast; o painel dizia sempre "revise LC 116").
  const [detalhe, setDetalhe] = useState<string | null>(null);
  const [acao, setAcao] = useState<Acao | null>(null);

  const [parte, setParte] = useState<ParteServico | null>(null);
  const vendaId = open ? venda?.id ?? null : null;

  // Só pergunta: venda com mercadoria e serviço mostra aqui só o serviço, que é o que o servidor manda.
  useEffect(() => {
    setParte(null);
    if (vendaId === null) return;
    let vivo = true;
    fetch(`/nfe-brasil/api/transactions/${vendaId}/separacao`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((s) => { if (vivo && s?.separavel) setParte(s.servico); })
      .catch(() => { /* sem a separação, a janela mostra a venda; quem divide é o servidor */ });
    return () => { vivo = false; };
  }, [vendaId]);

  if (!open || !venda) return null;

  const doServico = parte?.itens.map((it, i): NfseEmitItem => ({ id: i, servico: it.descricao, codigoServico: it.codigo_servico ?? undefined, qtd: it.quantidade, unit: it.bruto, subtotal: it.bruto }));
  const items: ValidatedItem[] = (doServico ?? venda.itemsList).map((it) => ({
    ...it,
    issValidation: it.aliquotaIss == null ? { ok: true } : validaIss(it.aliquotaIss),
  }));

  const allValid = items.every((it) => it.issValidation.ok);
  const xml = buildPreviewRps(venda, items, parte);

  const handleTransmit = async () => {
    setStatus('transmitting');
    const r = await emitirNfse(venda.id); // código do serviço e ISS vêm do servidor
    setDetalhe(r.texto);
    setAcao(r.acao ?? null);
    if (r.situacao === 'enviada') {
      setRps(r.texto);
      setStatus('authorized');
      toast.success(r.texto);
      dispatchEmittedNfse(venda.id, r.texto);
      onSuccess?.(r.texto);
    } else if (r.situacao === 'sem_resposta') {
      setStatus('contingency');
      toast.info('A prefeitura não respondeu');
    } else {
      setStatus('rejected');
      toast.error(r.texto);
    }
  };

  const close = () => {
    setStep(1);
    setStatus('idle');
    setRps(null);
    onClose();
  };

  return (
    <div
      className="vd-emit-bd"
      role="dialog"
      aria-modal="true"
      aria-labelledby="vd-emit-nfse-title"
      onClick={(e) => {
        if (e.target === e.currentTarget) close();
      }}
    >
      <div className="vd-emit-modal">
        <header className="vd-emit-h">
          <div className="vd-emit-h-l">
            <h2 id="vd-emit-nfse-title">Emitir NFS-e · #{venda.invoice_no}</h2>
            <small>Tomador: {venda.customer_name ?? '—'}</small>
          </div>
          <button type="button" className="vd-emit-close" onClick={close} aria-label="Fechar">
            <X size={18} />
          </button>
        </header>

        <div className="vd-emit-steps">
          <div className={`vd-emit-step ${step >= 1 ? 'active' : ''} ${step > 1 ? 'done' : ''}`}>
            <span className="vd-emit-step-num">1</span>
            <span>Revisar serviços</span>
          </div>
          <div className="vd-emit-step-sep" />
          <div className={`vd-emit-step ${step >= 2 ? 'active' : ''} ${step > 2 ? 'done' : ''}`}>
            <span className="vd-emit-step-num">2</span>
            <span>Preview RPS</span>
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
                Conferência por serviço. O código e o ISS são os da configuração da NFS-e da empresa; o ISS vai de 2% a 5% (LC 116/2003).
              </p>
              {parte && (
                <p className="vd-emit-hint" data-contract="nfse-so-servico">
                  Esta venda também tem mercadoria. A NFS-e leva só o serviço, <strong className="tabular-nums">{new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(parte.total)}</strong>; a mercadoria sai na NF-e.
                </p>
              )}
              <table className="vd-emit-table">
                <thead>
                  <tr>
                    <th>Serviço</th>
                    <th>Código LC 116</th>
                    <th>ISS (%)</th>
                    <th>Qtd</th>
                    <th>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((it) => (
                    <tr key={it.id}>
                      <td>{it.servico}</td>
                      <td>
                        <span className="vd-emit-tag">{it.codigoServico ?? 'Da configuração'}</span>
                      </td>
                      <td className={it.issValidation.ok ? '' : 'has-error'}>
                        <span className="vd-emit-tag">
                          {it.aliquotaIss == null ? 'Da configuração' : `${it.aliquotaIss.toFixed(2)}%`}
                        </span>
                        {!it.issValidation.ok && (
                          <span className="vd-emit-err">{it.issValidation.motivo}</span>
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
                  Corrija alíquotas ISS fora do range 2-5% antes de avançar
                </div>
              )}
            </div>
          )}

          {step === 2 && (
            <div className="vd-emit-step2">
              <p className="vd-emit-hint">
                <FileText size={13} /> Rascunho do RPS só para conferir serviço e valor. O que vai para a prefeitura é montado na emissão.
              </p>
              <pre className="vd-emit-xml">{xml}</pre>
            </div>
          )}

          {step === 3 && (
            <div className="vd-emit-step3">
              {status === 'idle' && (
                <div className="vd-emit-confirm">
                  <Send size={32} />
                  <h3>Pronto pra transmitir</h3>
                  <p>Total: {new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(venda.total)}</p>
                  <p className="vd-emit-hint">RPS será enviado à Prefeitura. Após autorização, NFS-e é gerada e título entra no contas a receber.</p>
                </div>
              )}
              {status === 'transmitting' && (
                <div className="vd-emit-loading">
                  <Loader2 size={32} className="vd-emit-spin" />
                  <h3>Transmitindo à Prefeitura…</h3>
                  <p className="vd-emit-hint">Aguardando resposta do webservice municipal</p>
                </div>
              )}
              {status === 'authorized' && (
                <div className="vd-emit-result vd-emit-ok">
                  <CheckCircle2 size={32} />
                  {/* A resposta aqui é "recebida para processar", não a autorização: quem confirma é a
                      prefeitura, depois (auditoria Fiscal 2026-12-11). Sem frase de contas a receber sem fonte. */}
                  <h3>NFS-e enviada à prefeitura</h3>
                  <p>{rps}.</p>
                  <p className="vd-emit-hint">
                    A prefeitura confirma em seguida. Acompanhe em <a href="/fiscal/nfse">Notas de serviço</a>.
                  </p>
                </div>
              )}
              {status === 'rejected' && (
                <div className="vd-emit-result vd-emit-bad">
                  <AlertCircle size={32} />
                  <h3>A NFS-e não foi enviada</h3>
                  <p>{detalhe ?? 'Confira o código do serviço, a alíquota de ISS e o certificado.'}</p>
                  <AcaoDaRecusa acao={acao} className="vd-emit-btn primary" />
                </div>
              )}
              {status === 'contingency' && (
                <div className="vd-emit-result vd-emit-warn-r">
                  <AlertCircle size={32} />
                  <h3>A resposta não chegou</h3>
                  {/* Antes dizia "modo contingência ativado — RPS armazenado": nada era guardado e a
                      nota não sai sozinha depois (auditoria Fiscal 2026-12-11, A8). */}
                  <p>{detalhe}</p>
                  <AcaoDaRecusa acao={acao} className="vd-emit-btn" />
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
              onClick={() => setStep(2)}
              disabled={!allValid}
            >
              Avançar → Preview
            </button>
          )}
          {step === 2 && (
            <button type="button" className="vd-emit-btn" onClick={() => setStep(3)}>
              Avançar → Transmitir
            </button>
          )}
          {step === 3 && status === 'idle' && (
            <button type="button" className="vd-emit-btn primary" onClick={handleTransmit}>
              <Send size={14} /> Transmitir Prefeitura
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
