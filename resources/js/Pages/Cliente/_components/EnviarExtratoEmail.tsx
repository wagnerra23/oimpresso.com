// Envio do extrato do cliente por e-mail — modal compartilhado pela aba Extrato da ficha antiga
// (`_show/LedgerTab`) e pela página cheia do extrato (`Cliente/Ledger`). Saiu do LedgerTab em
// 2026-12-16, quando o Extrato da gaveta passou à forma do protótipo (resumo + "Abrir extrato
// completo") e o envio por e-mail foi para a página cheia, como o protótipo indica.
//
// Contrato (UC-CIDX-12): manda os nomes que ContactController::sendLedger lê — `to_email`,
// `ledger_format` — e trata o 200 com {success: 0, msg} como falha. Assunto e texto vêm do modelo
// "Enviar razão" da empresa, que o servidor completa. Tier 0: o servidor filtra por business_id.

import { useId, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

export interface FiltrosExtrato {
  startDate?: string;
  endDate?: string;
  format?: string;
  locationId?: string;
}

export interface EnviarExtratoEmailProps {
  contactId: number;
  contactName: string;
  filtros: FiltrosExtrato;
  emailInicial?: string | null;
  onClose: () => void;
}

const errorMessage = (e: unknown): string => {
  if (e instanceof Error) return e.message;
  if (typeof e === 'string') return e;
  return 'erro desconhecido';
};

export default function EnviarExtratoEmail({
  contactId,
  contactName,
  filtros,
  emailInicial,
  onClose,
}: EnviarExtratoEmailProps) {
  const campoId = useId();
  const [emailValue, setEmailValue] = useState(emailInicial ?? '');
  const [emailSending, setEmailSending] = useState(false);
  const [emailFeedback, setEmailFeedback] = useState<string | null>(null);

  const sendLedgerEmail = async () => {
    if (!emailValue) return;
    setEmailSending(true);
    setEmailFeedback(null);
    try {
      const csrfMeta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
      const csrf = csrfMeta?.content ?? '';
      const formData = new FormData();
      formData.append('contact_id', String(contactId));
      // Nomes que ContactController::sendLedger lê (os mesmos do modal Blade).
      formData.append('to_email', emailValue);
      if (filtros.startDate) formData.append('start_date', filtros.startDate);
      if (filtros.endDate) formData.append('end_date', filtros.endDate);
      if (filtros.format) formData.append('ledger_format', filtros.format);
      if (filtros.locationId) formData.append('location_id', filtros.locationId);

      const res = await fetch('/contacts/send-ledger', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: {
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'application/json',
        },
      });
      // O servidor responde 200 com {success: 0, msg} quando o envio falha.
      const json = await res.json().catch(() => null);
      if (!res.ok || !json?.success) throw new Error(json?.msg ?? `HTTP ${res.status}`);
      setEmailFeedback('Extrato enviado por e-mail.');
      setTimeout(onClose, 1500);
    } catch (e) {
      setEmailFeedback(`Falha: ${errorMessage(e)}`);
    } finally {
      setEmailSending(false);
    }
  };

  return (
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- fundo do modal: clicar fora fecha; Cancelar fecha pelo teclado
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-foreground/50 p-4"
      onClick={onClose}
      data-testid="ledger-email-modal"
    >
      {/* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- só impede o clique de fechar o modal */}
      <div
        className="rounded-lg border border-border bg-background p-6 w-full max-w-md shadow-lg"
        onClick={(e) => e.stopPropagation()}
      >
        <h3 className="text-base font-semibold text-foreground mb-3">Enviar extrato para {contactName}</h3>
        <label htmlFor={campoId} className="text-xs font-medium text-muted-foreground mb-1.5 block">E-mail destinatário</label>
        <Input
          id={campoId}
          type="email"
          value={emailValue}
          onChange={(e) => setEmailValue(e.target.value)}
          placeholder="cliente@exemplo.com"
          autoFocus
          aria-label="E-mail destinatário"
        />
        {emailFeedback && (
          <p className={'text-xs mt-2 ' + (emailFeedback.startsWith('Falha') ? 'text-destructive-fg' : 'text-success-fg')}>
            {emailFeedback}
          </p>
        )}
        <div className="flex justify-end gap-2 mt-4">
          <Button variant="outline" onClick={onClose} disabled={emailSending}>
            Cancelar
          </Button>
          <Button onClick={sendLedgerEmail} disabled={emailSending || !emailValue}>
            {emailSending ? 'Enviando…' : 'Enviar'}
          </Button>
        </div>
      </div>
    </div>
  );
}
