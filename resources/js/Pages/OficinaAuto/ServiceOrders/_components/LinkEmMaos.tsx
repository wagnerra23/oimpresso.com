// O WhatsApp não mandou o link de aprovação: a pessoa copia o link e diz o código ao cliente (UC-OSH-39).
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { copiarTexto, linkDoWhatsapp } from '../../_components/automacao/copiar';
import type { AprovacaoEmMaos } from './acoesDaOs';

export default function LinkEmMaos({ link, codigo, motivo, celular }: AprovacaoEmMaos) {
  const conversa = linkDoWhatsapp(celular, `Seu orçamento está pronto. Veja e aprove por aqui: ${link}`);
  return (
    <div className="mt-3 rounded-md border border-border bg-muted/40 p-3" data-testid="aprovacao-em-maos">
      <p className="text-foreground">O sistema não mandou o link: {motivo}. Mande você.</p>
      <p className="mt-2 text-muted-foreground">
        Código que o cliente digita: <b className="font-mono text-base tracking-widest text-foreground">{codigo}</b>
      </p>
      <Inline gap={2} wrap className="mt-3">
        <Button type="button" size="sm" onClick={() => void copiarTexto(link, 'Link copiado.')}>Copiar link</Button>
        {conversa ? <Button size="sm" variant="outline" asChild><a href={conversa} target="_blank" rel="noopener noreferrer">Abrir no WhatsApp</a></Button> : null}
      </Inline>
      <p className="mt-2 text-xs text-muted-foreground">Mande o código em outra mensagem. Ele só aparece agora.</p>
    </div>
  );
}
