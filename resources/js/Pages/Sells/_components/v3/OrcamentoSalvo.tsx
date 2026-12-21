// O orçamento gravado, na mão do vendedor: PDF, WhatsApp e link (UC-V446 · UC-V448).
// Nada é enviado daqui: o WhatsApp abre com o texto pronto e quem manda é a pessoa. O papel e o link são do
// orçamento GRAVADO; mudança na tela só entra depois de salvar.
import { useState } from 'react';
import { Copy, FileText, MessageCircle } from 'lucide-react';

import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { linkWhatsApp, numeroWhatsApp } from '@/Lib/whatsapp';

/** Montado por App\Services\Sells\EnvioDoOrcamento. */
export type EnvioDoOrcamento = { pdf: string; texto: string; celular: string | null; autorizado: boolean };

export function OrcamentoSalvo({ saleId, envio, recemSalvo }: { saleId: number; envio: EnvioDoOrcamento | null; recemSalvo: boolean }) {
  const [copia, setCopia] = useState<'ok' | 'falhou' | null>(null);

  async function copiar(link: string) {
    try {
      await navigator.clipboard.writeText(link);
      setCopia('ok');
    } catch {
      setCopia('falhou');
    }
  }

  return (
    <Stack gap={2} className="border-t border-border pt-2">
      {recemSalvo && (
        <span role="status" className="block text-center text-[11.5px] leading-[1.35] text-success-fg">
          Orçamento salvo. Envie ao cliente ou transforme em venda.
        </span>
      )}
      <Button asChild variant="outline" size="sm" className="w-full">
        <a href={`/sells/${saleId}/orcamento.pdf`} target="_blank" rel="noopener">
          <FileText className="mr-1 h-3.5 w-3.5" aria-hidden /> PDF do orçamento salvo
        </a>
      </Button>
      {envio?.autorizado && (
        <Button asChild variant="outline" size="sm" className="w-full">
          <a href={linkWhatsApp(envio.celular, envio.texto)} target="_blank" rel="noopener noreferrer">
            <MessageCircle className="mr-1 h-3.5 w-3.5" aria-hidden /> Enviar por WhatsApp
          </a>
        </Button>
      )}
      <Inline gap={2}>
        {envio && (
          <Button type="button" aria-label={copia === 'ok' ? undefined : 'Copiar link do PDF'} variant="ghost" size="sm" className="flex-1" onClick={() => copiar(envio.pdf)}>
            <Copy className="mr-1 h-3.5 w-3.5" aria-hidden /> {copia === 'ok' ? 'Link copiado' : 'Copiar link'}
          </Button>
        )}
        {recemSalvo && (
          <Button asChild variant="ghost" size="sm" className="flex-1">
            <a href="/sells/create-v3">Nova venda</a>
          </Button>
        )}
      </Inline>
      {envio && (copia === 'falhou' || !envio.autorizado || !numeroWhatsApp(envio.celular)) && (
        <span className="block break-words text-center text-[11.5px] leading-[1.35] text-muted-foreground">
          {copia === 'falhou'
            ? `O navegador não deixou copiar. O link é ${envio.pdf}`
            : envio.autorizado
              ? 'Cliente sem celular no cadastro: escolha o contato no WhatsApp.'
              : 'O cadastro do cliente não autoriza mensagem por WhatsApp.'}
        </span>
      )}
    </Stack>
  );
}
