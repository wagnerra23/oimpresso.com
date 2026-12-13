// @memcofre
//   componente: PainelDoAssistente (onda A — um painel do assistente em toda tela)
//   nota: Sheet à direita, montado UMA vez no AppShellV2 (ao lado da CommandPalette). O dono
//         pergunta à Jana sem sair da tela. A Jana só lê e explica: aprovar fica no cartão do
//         motor (DecisaoDoDono), nunca no chat. Respostas podem trazer links internos (ex.:
//         /forja/motor?cartao=ID) — viram <Link> do Inertia; links externos abrem em outra aba.
//   contrato: data-contract="painel-assistente" no SheetContent.

import { Link } from '@inertiajs/react';
import { Bot, MessageSquarePlus, SendHorizontal } from 'lucide-react';
import { Fragment, KeyboardEvent, ReactNode, useEffect, useRef, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import { Textarea } from '@/Components/ui/textarea';
import { cn } from '@/Lib/utils';
import {
  LIMITE_DA_PERGUNTA,
  type MensagemDoPainel,
  useConversaDoAssistente,
} from './useConversaDoAssistente';

// ── Links nas respostas ────────────────────────────────────────────────────
// Aceita `[texto](destino)` (markdown) e caminho/URL solto. Destino só passa se for caminho
// interno ("/algo", nunca "//host") ou http(s) — qualquer outro esquema vira texto puro.
// Sem lookbehind de regex (quebra o bundle inteiro em Safari antigo): o caractere antes do
// caminho solto entra no grupo 4 e é devolvido ao texto.
const PADRAO_LINK = /\[([^\]\n]{1,200})\]\(([^)\s]{1,500})\)|(https?:\/\/[^\s<>()]+)|(^|[\s("'])(\/[a-z][\w\-./]*(?:\?[\w\-.=&%]*)?)/gi;

function destinoSeguro(bruto: string): { tipo: 'interno' | 'externo'; href: string } | null {
  const href = bruto.replace(/[.,;:!?]+$/, '');
  if (href.startsWith('/') && !href.startsWith('//')) return { tipo: 'interno', href };
  if (/^https?:\/\//i.test(href)) {
    try {
      const url = new URL(href);
      // Link absoluto pro próprio sistema também navega pelo Inertia.
      if (typeof window !== 'undefined' && url.origin === window.location.origin) {
        return { tipo: 'interno', href: `${url.pathname}${url.search}${url.hash}` };
      }
      return { tipo: 'externo', href: url.toString() };
    } catch {
      return null;
    }
  }
  return null;
}

function TextoComLinks({ texto, aoNavegar }: { texto: string; aoNavegar: () => void }) {
  const partes: ReactNode[] = [];
  let ultimo = 0;
  for (const achado of texto.matchAll(PADRAO_LINK)) {
    const prefixo = achado[4] ?? '';
    const inicio = (achado.index ?? 0) + prefixo.length;
    const bruto = achado[2] ?? achado[3] ?? achado[5] ?? '';
    const destino = destinoSeguro(bruto);
    if (!destino) continue;
    const rotulo = achado[1] ?? bruto.replace(/[.,;:!?]+$/, '');
    if (inicio > ultimo) partes.push(texto.slice(ultimo, inicio));
    // Pontuação final grudada num link solto volta pro texto.
    const sobra = achado[1] === undefined ? bruto.slice(rotulo.length) : '';
    const classe = 'font-medium text-primary underline underline-offset-2 hover:no-underline';
    partes.push(
      destino.tipo === 'interno' ? (
        <Link key={`l${inicio}`} href={destino.href} className={classe} onClick={aoNavegar}>
          {rotulo}
        </Link>
      ) : (
        <a key={`l${inicio}`} href={destino.href} className={classe} target="_blank" rel="noopener noreferrer">
          {rotulo}
        </a>
      ),
    );
    if (sobra) partes.push(sobra);
    ultimo = (achado.index ?? 0) + achado[0].length;
  }
  if (ultimo < texto.length) partes.push(texto.slice(ultimo));
  return (
    <>
      {partes.map((p, i) => (
        <Fragment key={i}>{p}</Fragment>
      ))}
    </>
  );
}

function BolhaDaMensagem({ mensagem, aoNavegar }: { mensagem: MensagemDoPainel; aoNavegar: () => void }) {
  const doUsuario = mensagem.papel === 'usuario';
  return (
    <Inline justify={doUsuario ? 'end' : 'start'} align="start">
      <div
        className={cn(
          'max-w-[85%] rounded-lg px-3 py-2 text-sm leading-relaxed whitespace-pre-wrap break-words',
          doUsuario ? 'bg-primary text-primary-foreground' : 'bg-muted text-foreground',
          mensagem.falhou && 'border border-destructive/40',
        )}
      >
        {doUsuario ? mensagem.texto : <TextoComLinks texto={mensagem.texto} aoNavegar={aoNavegar} />}
        {mensagem.falhou && (
          <span className="mt-1 block text-xs text-muted-foreground">Resposta incompleta.</span>
        )}
      </div>
    </Inline>
  );
}

export default function PainelDoAssistente({
  open,
  onOpenChange,
  escopo,
}: {
  open: boolean;
  onOpenChange: (aberto: boolean) => void;
  /** Usuário + empresa (ex.: "12:3") — separa a conversa guardada no sessionStorage. */
  escopo: string;
}) {
  const { mensagens, pensando, erro, enviar, novaConversa } = useConversaDoAssistente(escopo);
  const [texto, setTexto] = useState('');
  const fimRef = useRef<HTMLDivElement>(null);
  const campoRef = useRef<HTMLTextAreaElement>(null);

  // Rola pro fim a cada pedaço novo da resposta.
  const ultimoTexto = mensagens[mensagens.length - 1]?.texto ?? '';
  useEffect(() => {
    if (open) fimRef.current?.scrollIntoView({ block: 'end' });
  }, [open, mensagens.length, ultimoTexto, pensando]);

  const mandar = () => {
    const pergunta = texto.trim();
    if (pergunta === '' || pensando) return;
    setTexto('');
    void enviar(pergunta);
  };

  const aoTeclar = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    // Enter envia; Shift+Enter quebra linha. Durante composição (acento/IME) não envia.
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      mandar();
    }
  };

  // Resposta já começou a chegar? Então o "Pensando…" sai e o texto aparece no lugar.
  const ultima = mensagens[mensagens.length - 1];
  const esperandoPrimeiroPedaco = pensando && ultima?.papel === 'usuario';

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="right"
        className="w-full gap-0 sm:max-w-md"
        data-contract="painel-assistente"
        onOpenAutoFocus={(e) => {
          e.preventDefault();
          campoRef.current?.focus();
        }}
      >
        <SheetHeader className="border-b pr-12">
          <Inline justify="between" gap={2}>
            <SheetTitle>
              <Inline gap={2} asChild>
                <span>
                  <Bot className="size-4" aria-hidden="true" />
                  Assistente
                </span>
              </Inline>
            </SheetTitle>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => {
                novaConversa();
                setTexto('');
                campoRef.current?.focus();
              }}
              disabled={mensagens.length === 0 && !pensando}
            >
              <MessageSquarePlus className="size-4" aria-hidden="true" />
              Nova conversa
            </Button>
          </Inline>
          <SheetDescription>Pergunte à Jana sem sair desta tela.</SheetDescription>
        </SheetHeader>

        <div className="flex-1 overflow-y-auto px-4 py-3" aria-live="polite">
          {mensagens.length === 0 && !pensando ? (
            <p className="text-sm text-muted-foreground">
              Pergunte, por exemplo: "O que tenho para decidir hoje?" ou "Por que este cartão está parado?"
            </p>
          ) : (
            <Stack gap={3}>
              {mensagens.map((m) => (
                <BolhaDaMensagem key={m.id} mensagem={m} aoNavegar={() => onOpenChange(false)} />
              ))}
              {esperandoPrimeiroPedaco && (
                <Inline justify="start">
                  <div className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground" role="status">
                    Pensando…
                  </div>
                </Inline>
              )}
            </Stack>
          )}
          <div ref={fimRef} />
        </div>

        <div className="border-t p-4">
          {erro && (
            <p role="alert" className="mb-2 text-sm text-destructive">
              {erro}
            </p>
          )}
          <Inline align="end" gap={2}>
            <Textarea
              ref={campoRef}
              value={texto}
              onChange={(e) => setTexto(e.target.value)}
              onKeyDown={aoTeclar}
              placeholder="Escreva sua pergunta"
              aria-label="Pergunta para o assistente"
              rows={2}
              maxLength={LIMITE_DA_PERGUNTA}
              className="min-h-[44px] flex-1 resize-none"
            />
            <Button type="button" onClick={mandar} disabled={pensando || texto.trim() === ''}>
              <SendHorizontal className="size-4" aria-hidden="true" />
              Enviar
            </Button>
          </Inline>
          <p className="mt-2 text-xs text-muted-foreground">Eu só leio e explico. Aprovar fica no cartão.</p>
        </div>
      </SheetContent>
    </Sheet>
  );
}

/**
 * Gatilho do painel. `sidebar`: item no pé da barra lateral, igual ao "Reclamar ou sugerir"
 * (mesma classe `sb-item`). `flutuante`: barra escondida — ícone no canto inferior esquerdo,
 * acima do "Reclamar ou sugerir" flutuante, longe dos botões de ação das telas (à direita).
 */
export function BotaoDoAssistente({
  variante = 'sidebar',
  compacto = false,
  onAbrir,
}: {
  variante?: 'sidebar' | 'flutuante';
  compacto?: boolean;
  onAbrir: () => void;
}) {
  const dica = 'Assistente — pergunte à Jana sem sair da tela (Ctrl+J)';
  if (variante === 'flutuante') {
    return (
      <Button
        type="button"
        variant="outline"
        size="icon"
        onClick={onAbrir}
        data-contract="shell-assistente"
        data-variante="flutuante"
        aria-label="Abrir assistente"
        aria-keyshortcuts="Control+J Meta+J"
        title={dica}
        className="fixed bottom-16 left-4 z-40 shadow-md"
      >
        <Bot className="size-4" aria-hidden="true" />
      </Button>
    );
  }
  return (
    <Button
      type="button"
      variant="ghost"
      className={cn('sb-item', compacto ? 'justify-center' : 'justify-start')}
      onClick={onAbrir}
      data-contract="shell-assistente"
      data-variante="sidebar"
      aria-label="Abrir assistente"
      aria-keyshortcuts="Control+J Meta+J"
      title={dica}
      style={compacto ? { padding: 0 } : undefined}
    >
      <Bot size={15} aria-hidden="true" style={{ flex: '0 0 auto' }} />
      {!compacto && <span>Assistente</span>}
    </Button>
  );
}
