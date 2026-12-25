// InutilizacaoModal.tsx — modal pra inutilizar faixa numérica de NFe
// PR #5 Wave (Wave 5). Delega POST /fiscal/acoes/nfe/inutilizar (AcoesController).
//
// SEFAZ regras (CONFAZ Ajuste SINIEF 07/2005 Art. 14):
//   - Modelo: 55 (NFe B2B) ou 65 (NFC-e)
//   - Série: até 3 chars
//   - Faixa: numero_de ≤ numero_ate
//   - Justificativa: 15-255 chars
//
// Use quando há "buraco" no sequencial fiscal (NFe rejeitada/erro_envio que
// pegou número mas não autorizou) — fecha anualmente sem multa.

import { router } from '@inertiajs/react';
import { btnProps } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Eraser, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

interface InutilizacaoModalProps {
  open: boolean;
  onClose: () => void;
  defaultModelo?: '55' | '65';
  defaultSerie?: string;
  /** Faixa que a conferência do mês achou (UC-FNFE-121): já vem preenchida, a pessoa confere. */
  defaultDe?: string;
  defaultAte?: string;
}

export default function InutilizacaoModal({
  open,
  onClose,
  defaultModelo = '55',
  defaultSerie = '1',
  defaultDe = '',
  defaultAte = '',
}: InutilizacaoModalProps) {
  const [modelo, setModelo] = useState<'55' | '65'>(defaultModelo);
  const [serie, setSerie] = useState(defaultSerie);
  const [numeroDe, setNumeroDe] = useState('');
  const [numeroAte, setNumeroAte] = useState('');
  const [justificativa, setJustificativa] = useState('');
  const [busy, setBusy] = useState(false);
  // Inutilizar não tem volta: o 1º clique mostra o resumo (quantos números, série, modelo) e só
  // o 2º, com a caixa marcada, envia (auditoria Fiscal 2026-12-11, A3 · UC-FNFE-87).
  const [confirmando, setConfirmando] = useState(false);
  const [entendi, setEntendi] = useState(false);

  useEffect(() => {
    if (!open) return;
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !busy) onClose();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [open, onClose, busy]);

  useEffect(() => {
    if (open) {
      setModelo(defaultModelo);
      setSerie(defaultSerie);
      setNumeroDe(defaultDe);
      setNumeroAte(defaultAte);
      setJustificativa('');
      setConfirmando(false);
      setEntendi(false);
    }
  }, [open, defaultModelo, defaultSerie, defaultDe, defaultAte]);

  if (!open) return null;

  const nDe = parseInt(numeroDe, 10);
  const nAte = parseInt(numeroAte, 10);
  const faixaValida = !Number.isNaN(nDe) && !Number.isNaN(nAte) && nDe >= 1 && nAte >= nDe;
  const justValida = justificativa.trim().length >= 15 && justificativa.length <= 255;
  const podeEnviar = faixaValida && justValida && !busy;
  const quantos = faixaValida ? nAte - nDe + 1 : 0;
  const rotuloModelo = modelo === '65' ? 'NFC-e' : 'NF-e';

  const handleEnviar = () => {
    if (!podeEnviar || !confirmando || !entendi) return;
    setBusy(true);
    router.post(
      '/fiscal/acoes/nfe/inutilizar',
      {
        modelo,
        serie,
        numero_de: nDe,
        numero_ate: nAte,
        justificativa,
      },
      {
        preserveScroll: true,
        onFinish: () => {
          setBusy(false);
          onClose();
        },
      },
    );
  };

  return (
    <div className="fx-drawer-bg" onClick={() => !busy && onClose()}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label="Inutilizar faixa numérica"
        onClick={(e) => e.stopPropagation()}
        style={{
          background: 'var(--surface)',
          color: 'var(--text)',
          border: '1px solid var(--border)',
          borderRadius: 10,
          padding: 22,
          width: 520,
          maxWidth: '92vw',
          margin: '10vh auto',
          boxShadow: '0 12px 40px rgba(0,0,0,.2)',
        }}
      >
        <header style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 }}>
          <h3 style={{ margin: 0, fontSize: 16, fontWeight: 700, display: 'inline-flex', alignItems: 'center', gap: 8 }}>
            <Eraser size={16}/> Inutilizar faixa numérica
          </h3>
          <button
            type="button"
            className="fx-drawer-x"
            onClick={onClose}
            disabled={busy}
            aria-label="Fechar"
            style={{ background: 'transparent', border: 0, cursor: 'pointer' }}
          >
            <X size={16}/>
          </button>
        </header>
        <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 14px' }}>
          Fecha números que ficaram sem nota (uma nota recusada ou que não chegou à SEFAZ pegou o número
          e não foi autorizada). A SEFAZ registra que esses números não serão usados.
        </p>

        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr 1fr', gap: 10, marginBottom: 12 }}>
          <label htmlFor="inut-modelo" style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11.5, color: 'var(--fx-text-dim)' }}>
            Modelo
            <Select
              value={modelo}
              onValueChange={(v) => setModelo(v as '55' | '65')}
              disabled={busy}
            >
              <SelectTrigger id="inut-modelo" size="sm" className="w-full" aria-label="Modelo">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="55">55 (NF-e)</SelectItem>
                <SelectItem value="65">65 (NFC-e)</SelectItem>
              </SelectContent>
            </Select>
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11.5, color: 'var(--fx-text-dim)' }}>
            Série
            <input
              type="text"
              value={serie}
              onChange={(e) => setSerie(e.target.value.slice(0, 3))}
              disabled={busy}
              maxLength={3}
              style={{ padding: 8, fontSize: 12.5, border: '1px solid var(--fx-border)', borderRadius: 7, fontFamily: 'inherit' }}
            />
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11.5, color: 'var(--fx-text-dim)' }}>
            Número de
            <input
              type="number"
              value={numeroDe}
              onChange={(e) => setNumeroDe(e.target.value)}
              disabled={busy}
              min={1}
              placeholder="123"
              style={{ padding: 8, fontSize: 12.5, border: '1px solid var(--fx-border)', borderRadius: 7, fontFamily: 'inherit' }}
            />
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11.5, color: 'var(--fx-text-dim)' }}>
            Até
            <input
              type="number"
              value={numeroAte}
              onChange={(e) => setNumeroAte(e.target.value)}
              disabled={busy}
              min={Number.isNaN(nDe) ? 1 : nDe}
              placeholder="125"
              style={{ padding: 8, fontSize: 12.5, border: '1px solid var(--fx-border)', borderRadius: 7, fontFamily: 'inherit' }}
            />
          </label>
        </div>

        <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11.5, color: 'var(--fx-text-dim)', marginBottom: 6 }}>
          Motivo (de 15 a 255 letras, a SEFAZ exige)
          <textarea
            value={justificativa}
            onChange={(e) => setJustificativa(e.target.value.slice(0, 255))}
            placeholder="Ex: NFe nº 124 rejeitada por SEFAZ (cstat 539 duplicidade); número será inutilizado e retransmitido."
            rows={3}
            disabled={busy}
            style={{
              padding: 10,
              fontSize: 12.5,
              border: '1px solid var(--fx-border)',
              borderRadius: 7,
              fontFamily: 'inherit',
              resize: 'vertical',
            }}
          />
        </label>
        <div style={{ fontSize: 11, color: 'var(--fx-text-mute)', margin: '0 0 14px' }}>
          {justificativa.length}/255 ·{' '}
          {justificativa.trim().length < 15
            ? `faltam ${15 - justificativa.trim().length} letras`
            : 'pronto para enviar'}
          {!faixaValida && (numeroDe || numeroAte) && ' · o primeiro número precisa ser menor ou igual ao último'}
        </div>

        {confirmando && faixaValida && (
          <Stack gap={2} role="alert" data-contract="inutilizar-resumo" className="mb-3 rounded-md border border-warning bg-warning/10 p-3 text-[12.5px]">
            <b>
              Vai inutilizar {quantos === 1 ? `o número ${nDe}` : `${quantos} números, do ${nDe} ao ${nAte}`}, da série {serie} de {rotuloModelo}.
            </b>
            <span>Não tem volta: esses números nunca mais poderão ser usados em nota. Confira com o seu contador se a faixa está certa.</span>
            <Inline gap={2} align="center">
              <Checkbox
                id="inutilizar-entendi"
                checked={entendi}
                onCheckedChange={(v) => setEntendi(v === true)}
                disabled={busy}
              />
              <label htmlFor="inutilizar-entendi" className="text-[12.5px]">
                Entendi que não tem volta
              </label>
            </Inline>
          </Stack>
        )}

        <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
          <Button {...btnProps('ghost')} onClick={confirmando ? () => { setConfirmando(false); setEntendi(false); } : onClose} disabled={busy}>
            Voltar
          </Button>
          {confirmando ? (
            <Button {...btnProps('warn')} onClick={handleEnviar} disabled={!podeEnviar || !entendi}>
              {busy ? 'Enviando…' : `Inutilizar ${quantos === 1 ? '1 número' : `${quantos} números`}`}
            </Button>
          ) : (
            <Button {...btnProps('warn')} onClick={() => setConfirmando(true)} disabled={!podeEnviar}>
              Revisar e inutilizar
            </Button>
          )}
        </div>
      </div>
    </div>
  );
}
