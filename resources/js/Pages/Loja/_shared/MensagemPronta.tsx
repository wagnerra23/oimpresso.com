// Texto pronto para o cliente: copiar ou abrir no WhatsApp. O sistema não envia nada.
import { useState } from 'react';
import { Copy, MessageCircle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { linkWhatsApp } from '@/Lib/whatsapp';

export default function MensagemPronta({ texto, celular }: { texto: string; celular?: string | null }) {
  const [aviso, setAviso] = useState('');
  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(texto);
      setAviso('Mensagem copiada.');
    } catch {
      setAviso('Não deu para copiar. Selecione o texto e copie.');
    }
  };
  return (
    <Stack gap={2} align="stretch" data-testid="mensagem-pronta">
      <p className="text-sm font-medium">Mensagem para o cliente</p>
      <p className="whitespace-pre-line rounded-md border border-border p-3 text-sm">{texto}</p>
      <Inline gap={2} wrap>
        <Button type="button" variant="outline" size="sm" onClick={() => void copiar()}><Copy className="mr-1 h-4 w-4" aria-hidden="true" /> Copiar</Button>
        <Button asChild variant="outline" size="sm">
          <a href={linkWhatsApp(celular, texto)} target="_blank" rel="noopener noreferrer"><MessageCircle className="mr-1 h-4 w-4" aria-hidden="true" /> Abrir no WhatsApp</a>
        </Button>
      </Inline>
      <p role="status" className="text-xs text-muted-foreground">{aviso || 'Nada é enviado sozinho: quem manda é você.'}</p>
    </Stack>
  );
}
