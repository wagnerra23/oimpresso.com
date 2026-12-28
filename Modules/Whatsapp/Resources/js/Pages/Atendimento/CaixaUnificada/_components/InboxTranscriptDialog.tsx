// InboxTranscriptDialog — transcript print-friendly da conversa (Polish V2 §7
// · inbox-out.jsx). window.print() com CSS @media print isolando o conteúdo.
//
// Notas internas FICAM FORA por default (toggle consciente — transcript vai
// pro cliente/arquivo; nota interna é da equipe). Header Oimpresso simples.

import { useRef, useState } from 'react';
import { Printer } from 'lucide-react';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Inline, Stack } from '@/Components/layout';
import { imprimir } from './imprimir';
import type { CaixaUnifMessage, CaixaUnifThread } from './helpers';

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  thread: CaixaUnifThread;
  messages: CaixaUnifMessage[];
}

export default function InboxTranscriptDialog({ open, onOpenChange, thread, messages }: Props) {
  const [includeNotes, setIncludeNotes] = useState(false);
  const visible = messages.filter(m => includeNotes || !m.is_internal_note);

  const folha = useRef<HTMLDivElement>(null);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg" data-testid="caixa-unif-transcript">
        <DialogHeader>
          <DialogTitle>Imprimir a conversa</DialogTitle>
          <DialogDescription>
            Para guardar em PDF, escolha "Salvar como PDF" na janela de impressão.
          </DialogDescription>
        </DialogHeader>

        <Inline gap={2} align="center" justify="between">
          <Inline gap={1} align="center">
            <Checkbox
              id="transcript-include-notes"
              checked={includeNotes}
              onCheckedChange={(v) => setIncludeNotes(v === true)}
              data-testid="caixa-unif-transcript-notes-toggle"
            />
            <label
              htmlFor="transcript-include-notes"
              className="text-[11.5px] text-muted-foreground cursor-pointer"
            >
              Incluir as notas internas da equipe
            </label>
          </Inline>
          <Button size="sm" onClick={() => imprimir(folha.current, `Conversa com ${thread.contact_name || 'cliente'}`)} className="gap-1.5" data-testid="caixa-unif-transcript-print">
            <Printer size={13} aria-hidden /> Imprimir / PDF
          </Button>
        </Inline>

        <div className="max-h-[55vh] overflow-y-auto border rounded-md p-4 bg-card" ref={folha}>
          <Stack gap={1} className="border-b pb-2 mb-3">
            <b className="text-[14px] font-semibold">Conversa de atendimento</b>
            <small className="text-[11px] text-muted-foreground">
              {[thread.contact_name, thread.phone_e164 ?? (thread.customer_external_id.includes('@') ? null : thread.customer_external_id)].filter(Boolean).join(' · ')}
              {thread.channel_label ? ` · ${thread.channel_label}` : ''}
            </small>
          </Stack>
          <Stack gap={2}>
            {visible.map(m => (
              <Stack key={m.id} gap={0}>
                <small className="text-[10px] font-mono text-muted-foreground">
                  {new Date(m.created_at).toLocaleString('pt-BR')}
                  {' · '}
                  {m.is_internal_note
                    ? `NOTA INTERNA${m.sender_user_name ? ` (${m.sender_user_name})` : ''}`
                    : m.direction === 'inbound'
                      ? (thread.contact_name || 'Cliente')
                      : (m.sender_user_name || 'Atendimento')}
                  {m.status === 'failed' ? ' · não foi enviada' : ''}
                </small>
                <span className="text-[12.5px] whitespace-pre-wrap break-words">
                  {m.body || (m.media_url ? '[mídia]' : '')}
                </span>
              </Stack>
            ))}
          </Stack>
        </div>
      </DialogContent>
    </Dialog>
  );
}
