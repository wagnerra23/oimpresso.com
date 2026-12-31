// AcoesNota.tsx — as ações de uma NF-e/NFC-e autorizada ou rejeitada: Carta de correção (CC-e),
// Cancelar nota e Retransmitir. Estado, chamadas e janelas de confirmação ficam aqui para as duas
// gavetas que mostram uma nota usarem o MESMO caminho: a da aba NF-e · NFC-e (NotaDrawer) e a da
// aba Notas fiscais (NotaDrawerV2). Até 2026-12-11 só a primeira tinha as ações; a segunda mostrava
// os botões desabilitados ("Em breve") e não tinha Carta de correção.
//
// Código movido sem mudança de NotaDrawer.tsx (PR #5 e #6 Wave + R-NFE-044): mesmos endpoints
// (`/fiscal/acoes/nfe/{id}/cce|cancelar|retransmitir`), mesmas validações (15 caracteres) e a mesma
// pergunta do cancelamento (só a nota × a venda junto, decisão [W] 2026-10-26).

import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { btnProps } from '../_lib/botao-fiscal';
import { recusaDaVisita, type Recusa } from '../_lib/recusa-da-nota';
import RecusaDoRetransmitir from './RecusaDoRetransmitir';
import { Button } from '@/Components/ui/button';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';

/** O mínimo que as ações precisam saber da nota. `id` é o da emissão (`nfe_emissoes.id`). */
export interface NotaParaAcao {
  id: number;
  num: number | string;
  modelo: number;
  /** Situação por extenso, para a janela de retransmitir ("Status atual"). */
  statusLabel: string;
  motivo?: string | null;
}

export interface AcoesNota {
  abrirCce: () => void;
  abrirCancelar: () => void;
  abrirRetransmitir: () => void;
  busy: boolean;
  /** Nenhuma janela aberta: o ESC pode fechar a gaveta. */
  livre: boolean;
  /** As janelas de confirmação; renderize ao lado da gaveta. */
  modais: ReactNode;
}

export function useAcoesNota(nota: NotaParaAcao | null, onClose: () => void): AcoesNota {
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cceOpen, setCceOpen] = useState(false);
  const [retransmitOpen, setRetransmitOpen] = useState(false);
  // Retransmitir recusado antes do envio: a janela troca a pergunta pelo motivo e pelo botão que resolve.
  const [recusa, setRecusa] = useState<Recusa | null>(null);
  const [motivo, setMotivo] = useState('');
  // R-NFE-044 · decisão [W] 2026-10-26: ao cancelar, perguntar se a venda vai junto.
  const [escopo, setEscopo] = useState<'nota' | 'venda'>('nota');
  const [textoCce, setTextoCce] = useState('');
  // Aviso do que a carta não corrige; com ele na tela, o próximo envio confirma (função "carta" da empresa).
  const [avisoCce, setAvisoCce] = useState('');
  const [busy, setBusy] = useState(false);

  // ESC stack: quando algum modal nested aberto, DrawerBase NÃO escuta ESC
  // (closeOnEsc={noModalOpen}). Este useEffect só fecha o topo do stack
  // quando modal está aberto. Mantém comportamento pre-refactor.
  const noModalOpen = !cancelOpen && !cceOpen && !retransmitOpen;

  useEffect(() => {
    if (!nota || noModalOpen) return; // DrawerBase cuida do ESC quando livre
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        if (cancelOpen) setCancelOpen(false);
        else if (cceOpen) setCceOpen(false);
        else if (retransmitOpen) setRetransmitOpen(false);
      }
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [nota, noModalOpen, cancelOpen, cceOpen, retransmitOpen]);

  // Reset modal state quando trocar de nota
  useEffect(() => {
    setCancelOpen(false);
    setCceOpen(false);
    setRetransmitOpen(false);
    setRecusa(null);
    setMotivo('');
    setEscopo('nota');
    setTextoCce('');
    setAvisoCce('');
  }, [nota?.id]);

  const handleCancelar = () => {
    if (motivo.trim().length < 15) return;
    if (!nota) return;
    setBusy(true);
    router.post(`/fiscal/acoes/nfe/${nota.id}/cancelar`, { motivo, escopo }, {
      preserveScroll: true,
      onFinish: () => {
        setBusy(false);
        setCancelOpen(false);
        setMotivo('');
        setEscopo('nota');
        onClose();
      },
    });
  };

  // CC-e: o número da carta (nSeqEvento) é decidido no servidor a partir das cartas já
  // autorizadas (NfeCartaCorrecaoService::proximaSequencia). A tela mandava sempre 1 e a 2ª carta
  // da mesma nota nunca passava (auditoria Fiscal 2026-12-11, A1 · UC-FNFE-84).
  const handleCCe = () => {
    if (textoCce.trim().length < 15) return;
    if (!nota) return;
    setBusy(true);
    router.post(
      `/fiscal/acoes/nfe/${nota.id}/cce`,
      avisoCce !== '' ? { texto_correcao: textoCce, ciente: true } : { texto_correcao: textoCce },
      {
        preserveScroll: true,
        preserveState: true,
        onError: (erros) => setAvisoCce(erros.ciente ?? ''),
        onSuccess: () => {
          setCceOpen(false);
          setTextoCce('');
          setAvisoCce('');
          onClose();
        },
        onFinish: () => setBusy(false),
      },
    );
  };

  // PR #6 Wave: Retransmitir rejeitada/denegada/erro_envio
  const handleRetransmitir = () => {
    if (!nota) return;
    setBusy(true);
    router.post(`/fiscal/acoes/nfe/${nota.id}/retransmitir`, {}, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: (pagina) => {
        const recusada = recusaDaVisita(pagina);
        setRecusa(recusada);
        if (recusada) return; // a nota segue como estava: a gaveta fica aberta, com o motivo na frente
        setRetransmitOpen(false);
        onClose();
      },
      onFinish: () => setBusy(false),
    });
  };

  const fecharRecusa = useCallback(() => {
    setRecusa(null);
    setRetransmitOpen(false);
  }, []);

  const modais: ReactNode = nota ? (
    <>
      {/* Modal CCe — texto correção (PR #5 Wave) */}
      {cceOpen && (
        <div className="fx-drawer-bg" onClick={() => !busy && setCceOpen(false)}>
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Carta de Correção Eletrônica"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'var(--surface)',
              color: 'var(--text)',
              border: '1px solid var(--border)',
              borderRadius: 10,
              padding: 22,
              width: 480,
              maxWidth: '90vw',
              margin: '12vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Carta de Correção · NF-e {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 14px' }}>
              Descreva a correção (de 15 a 1000 letras · até 30 dias depois da autorização).
              Não pode alterar valores, base de cálculo, alíquota, emitente, destinatário, data, número ou série.
            </p>
            <textarea
              value={textoCce}
              onChange={(e) => setTextoCce(e.target.value.slice(0, 1000))}
              placeholder="Ex: Onde se lê 'Rua A, 123', leia-se 'Rua A, 1234'. Erro de digitação no endereço de entrega."
              rows={5}
              disabled={busy}
              autoFocus
              style={{
                width: '100%',
                padding: 10,
                fontSize: 12.5,
                border: '1px solid var(--fx-border)',
                borderRadius: 7,
                fontFamily: 'inherit',
                resize: 'vertical',
              }}
            />
            <div style={{ fontSize: 11, color: 'var(--fx-text-mute)', margin: '4px 0 14px' }}>
              {textoCce.length}/1000 · {textoCce.trim().length < 15 ? `faltam ${15 - textoCce.trim().length} letras` : 'pronto para enviar'}
            </div>
            {avisoCce && <p role="alert" className="text-sm text-destructive mb-3">{avisoCce}</p>}
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setCceOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button
                {...btnProps('warn')}
                onClick={handleCCe}
                disabled={busy || textoCce.trim().length < 15}
              >
                {busy ? 'Enviando…' : 'Enviar CC-e'}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Retransmitir confirm (PR #6 Wave) */}
      {retransmitOpen && recusa && (
        <RecusaDoRetransmitir
          titulo={`Retransmitir ${nota.modelo === 65 ? 'NFC-e' : 'NF-e'} ${nota.num}`}
          recusa={recusa}
          onFechar={fecharRecusa}
        />
      )}
      {retransmitOpen && !recusa && (
        <div className="fx-drawer-bg" onClick={() => !busy && setRetransmitOpen(false)}>
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Confirmar retransmissão"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'var(--surface)',
              color: 'var(--text)',
              border: '1px solid var(--border)',
              borderRadius: 10,
              padding: 22,
              width: 460,
              maxWidth: '90vw',
              margin: '15vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Retransmitir {nota.modelo === 65 ? 'NFC-e' : 'NF-e'} {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 10px' }}>
              Status atual: <b>{nota.statusLabel}</b>
              {nota.motivo && <> · {nota.motivo}</>}
            </p>
            <div style={{ background: 'var(--fx-bg-2, #fafafa)', borderRadius: 7, padding: 12, fontSize: 12.5, marginBottom: 14 }}>
              <b style={{ display: 'block', marginBottom: 4 }}>O que vai acontecer:</b>
              <ul style={{ margin: 0, paddingLeft: 18, lineHeight: 1.55 }}>
                <li>Uma nova nota, com um número novo, substitui esta.</li>
                <li>Os dados saem da venda como ela está agora: o que você corrigiu no cadastro entra.</li>
                <li>A nota nº {nota.num} fica guardada no histórico; o número dela fica sem uso e o contador pode inutilizá-lo depois.</li>
              </ul>
            </div>
            <p style={{ fontSize: 11.5, color: 'var(--fx-text-mute)', margin: '0 0 14px' }}>
              Se a recusa foi por cadastro (NCM, tributação ou dados do cliente), corrija antes de reenviar. Sem isso, a SEFAZ recusa de novo pelo mesmo motivo.
            </p>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setRetransmitOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button {...btnProps('primary')} onClick={handleRetransmitir} disabled={busy}>
                {busy ? 'Retransmitindo…' : 'Confirmar retransmissão'}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Modal cancel motivo */}
      {cancelOpen && (
        <div className="fx-drawer-bg" onClick={() => !busy && setCancelOpen(false)}>
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Confirmar cancelamento"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'var(--surface)',
              color: 'var(--text)',
              border: '1px solid var(--border)',
              borderRadius: 10,
              padding: 22,
              width: 440,
              maxWidth: '90vw',
              margin: '15vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Cancelar {nota.modelo === 65 ? 'NFC-e' : 'NF-e'} {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 14px' }}>
              Justificativa obrigatória (no mínimo 15 letras, a SEFAZ exige).
            </p>
            <RadioGroup
              value={escopo}
              onValueChange={(v) => setEscopo(v === 'venda' ? 'venda' : 'nota')}
              disabled={busy}
              aria-label="O que cancelar"
              data-contract="cancelar-escopo"
              style={{ display: 'grid', gap: 8, margin: '0 0 14px' }}
            >
              <label htmlFor="cancelar-escopo-nota" style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 12.5 }}>
                <RadioGroupItem value="nota" id="cancelar-escopo-nota" />
                <span>
                  <strong>Só a nota</strong> — a venda continua, para reemitir a nota.
                </span>
              </label>
              <label htmlFor="cancelar-escopo-venda" style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 12.5 }}>
                <RadioGroupItem value="venda" id="cancelar-escopo-venda" />
                <span>
                  <strong>A venda junto</strong> — a venda é cancelada (sai dos relatórios), o estoque volta e o
                  título sem pagamento é cancelado. Venda com dinheiro recebido não cancela: devolva ou remova os
                  pagamentos na própria venda antes.
                </span>
              </label>
            </RadioGroup>
            <textarea
              value={motivo}
              onChange={(e) => setMotivo(e.target.value)}
              placeholder="Ex: cliente desistiu pós-emissão, refaturado em V-NNNN"
              rows={3}
              disabled={busy}
              autoFocus
              style={{
                width: '100%',
                padding: 10,
                fontSize: 12.5,
                border: '1px solid var(--fx-border)',
                borderRadius: 7,
                fontFamily: 'inherit',
                resize: 'vertical',
              }}
            />
            <div style={{ fontSize: 11, color: 'var(--fx-text-mute)', margin: '4px 0 14px' }}>
              {motivo.length}/255 · {motivo.trim().length < 15 ? `faltam ${15 - motivo.trim().length} letras` : 'pronto para enviar'}
            </div>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setCancelOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button
                {...btnProps('danger')}
                onClick={handleCancelar}
                disabled={busy || motivo.trim().length < 15}
              >
                {busy ? 'Cancelando…' : escopo === 'venda' ? 'Cancelar nota e venda' : 'Cancelar só a nota'}
              </Button>
            </div>
          </div>
        </div>
      )}
    </>
  ) : null;

  return {
    abrirCce: () => setCceOpen(true),
    abrirCancelar: () => setCancelOpen(true),
    abrirRetransmitir: () => setRetransmitOpen(true),
    busy,
    livre: noModalOpen,
    modais,
  };
}
