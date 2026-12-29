// @memcofre
//   modulo: Copiloto / Chat
//   adrs: 0035, 0036, 0046, 0047, 0053
//   status: implementada (Sprint chat enterprise via assistant-ui v0.10)
//
// Integra @assistant-ui/react ao Copiloto. Usa ExternalStoreRuntime pra adaptar
// nosso endpoint SSE Laravel (/copiloto/conversas/{id}/mensagens/stream) ao
// modelo de runtime da lib. Recursos out-of-box:
//   - Streaming token-por-token (já era nosso, agora com UX rica)
//   - Markdown render + code blocks + botão Copy
//   - Edit user message + Regenerate assistant
//   - Auto-scroll, retry, attachments
//   - Stop button (interrupt)
//
// v0.10 da lib só exporta primitives (não Thread pré-cozido) — então a gente
// compõe nossa própria Thread aqui, com nossas classes Tailwind 4.

import {
  createContext, useCallback, useContext, useEffect, useMemo, useRef, useState,
  type ReactNode, type RefObject,
} from 'react';
import {
  AssistantRuntimeProvider,
  useExternalStoreRuntime,
  ThreadPrimitive,
  MessagePrimitive,
  ComposerPrimitive,
  useMessage,
  useThread,
  useThreadRuntime,
  type AppendMessage,
  type ThreadMessageLike,
} from '@assistant-ui/react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { ArrowDown, ArrowUp, Coins, Compass, Square, Target } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { registrosDoFim, type RegistroCitado } from './registrosDaResposta';
import { graficosDoEvento, type GraficoDaResposta } from './graficosDaResposta';
import { BotaoDeVoz, MenuDoMais, type AcaoDoMais } from './unica/VozEMaisDoCampo';
import { lerEmVoz } from './unica/voz';

// ---- Tipos do nosso backend Laravel -----------------------------------

interface MensagemBackend {
  id: number;
  role: 'user' | 'assistant' | 'system';
  content: string;
  created_at: string;
  /** Tela única, em Tudo: o assunto de onde a mensagem veio (UC-JUNICA-63). Sem assunto, sem selo. */
  assunto?: AssuntoDaMensagem | null;
}

/** O assunto de uma mensagem mostrada em Tudo. */
export type AssuntoDaMensagem = { id: number; nome: string; conversa_id: number };

/** Quem abre o assunto quando a pessoa toca no selo. */
const AbrirAssunto = createContext<((a: AssuntoDaMensagem) => void) | null>(null);

// Tela única (`compacto`): a conversa segue o protótipo `jana-unica-page.jsx` — coluna de 760 px no
// centro (`.in{max-width:760px;margin:0 auto}`), avatar 24 px quadrado (`.m>.av`), fala sem balão em
// 15 px (`--t3`). O chat antigo (`Chat.tsx`) usa os mesmos componentes e continua como era.
// Medido com o design-diff em 2026-12-18: produção alinhada à esquerda e campo com 988 px.
const NaTelaUnica = createContext(false);
/** Avatar da Jana nas mensagens da tela única, igual ao `Fala` de `unica/DecisaoNaConversa`. */
const AVATAR_UNICA = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-primary text-[length:var(--fs-3)] font-semibold text-primary-foreground';

/** Cartões que o motor montou para a mensagem de número `vez` desta visita. */
export type CartoesPedidos = { vez: number; ids: number[] };

const NENHUM_PEDIDO: CartoesPedidos = { vez: 0, ids: [] };


interface Props {
  conversaId: number;
  mensagensIniciais: MensagemBackend[];
  /** Sugestões de prompt iniciais (quando conversa vazia) */
  sugestoesIniciais?: string[];
  /** Tela única: as perguntas prontas do assunto aberto (UC-JUNICA-57); vazio = as de Tudo. */
  perguntasProntas?: readonly string[];
  /** Renderiza extras abaixo do Thread, antes do Composer (ex: cards) */
  /** Depois da última mensagem, dentro da rolagem (a abertura e a decisão, na tela única). Recebe
      quantas mensagens a pessoa mandou nesta visita (quem perguntou quer ler a resposta primeiro) e
      os cartões que o último pedido montou. */
  fimDaConversa?: (enviadas: number, pedidos: CartoesPedidos) => ReactNode;
  /** Logo abaixo da última resposta: os registros de que ela falou (`ligadas` do fim do stream).
      Sem esta prop, `ligadas` é ignorado. */
  registrosDaResposta?: (ligadas: RegistroCitado[]) => ReactNode;
  /** Logo abaixo da última resposta: o gráfico que a ferramenta devolveu (evento `grafico`, UC-JUNICA-74).
      Sem esta prop, o evento é ignorado. */
  graficosDaResposta?: (graficos: GraficoDaResposta[]) => ReactNode;
  /** A pessoa pediu um registro e veio um só (`abrir` no fim do stream): abre a tela dele (UC-JUNICA-31). */
  abrirSozinho?: (registro: RegistroCitado) => void;
  /** Sem os prompts grandes: só os chips de uma linha, também na conversa vazia. */
  compacto?: boolean;
  belowThread?: ReactNode;
  /** Enquanto a IA não responde (a faixa da tela única avisa o porquê): o campo e os chips ficam
      travados, para a pessoa não escrever algo que vai falhar (UC-JUNICA-25). */
  semResposta?: boolean;
  /** Tela única: o "+" do campo, só com o que a Jana atende (UC-JUNICA-51). Vazio, sem botão. */
  mais?: AcaoDoMais[];
  /** Tela única: microfone, quando o navegador tem ditado; a resposta ao que foi falado é lida em voz alta. */
  voz?: boolean;
  /** Linha abaixo do campo vinda de fora da conversa (a foto de nota, UC-JUNICA-65). A da voz tem a vez. */
  linhaDoCampo?: string | null;
  /** Tela única: o que o campo resolve sem a IA ("pare", "volte", "aprova"). Devolve a resposta, que
      aparece logo abaixo do campo, ou `null` para a mensagem seguir à Jana (UC-JUNICA-50). */
  comandos?: (texto: string) => string | null;
  /** Um pedido feito fora do campo (o "Peça uma tarefa" de Tarefas, UC-JUNICA-44): cada `vez` nova vira
      uma mensagem da pessoa na conversa, como se ela tivesse escrito aqui. */
  pedidoDeFora?: { vez: number; texto: string } | null;
  /** Quando a resposta termina (o fim do stream): a tela única relê o que a resposta pode ter mudado.
      `artefato` é o arquivo que a resposta guardou em Artefatos (UC-JUNICA-66), ou null. */
  aoTerminarResposta?: (fim: { artefato: number | null }) => void;
  /** Tela única, em Tudo: tocar no selo do assunto de uma mensagem abre o assunto (UC-JUNICA-63). */
  aoAbrirAssunto?: (assunto: AssuntoDaMensagem) => void;
}

/** Manda na conversa o pedido feito fora do campo. A vez de quando montou não reenvia. */
function PedidoDeFora({ pedido, semResposta }: { pedido?: { vez: number; texto: string } | null; semResposta: boolean }) {
  const thread = useThreadRuntime();
  const ultima = useRef(pedido?.vez ?? 0);
  useEffect(() => {
    if (!pedido || pedido.vez <= ultima.current) return;
    ultima.current = pedido.vez;
    if (semResposta || pedido.texto.trim() === '') return;
    thread.append(pedido.texto.trim());
  }, [pedido, semResposta, thread]);
  return null;
}

// ---- Mensagem interna ----------------------------------------------------

type ChatMessage = {
  id: string;
  role: 'user' | 'assistant' | 'system';
  content: string;
  createdAt: Date;
  assunto?: AssuntoDaMensagem | null;
};

const convertMessage = (m: ChatMessage): ThreadMessageLike => ({
  id: m.id,
  role: m.role,
  content: [{ type: 'text', text: m.content }],
  createdAt: m.createdAt,
  ...(m.assunto ? { metadata: { custom: { assunto: m.assunto } } } : {}),
});

const newId = () => `tmp-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

const fmtFromBackend = (m: MensagemBackend): ChatMessage => ({
  id: String(m.id),
  role: m.role === 'system' ? 'assistant' : m.role,
  content: m.content,
  createdAt: new Date(m.created_at),
  assunto: m.assunto ?? null,
});

function getCsrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

// ---- Componentes Compondo Thread ---------------------------------------

// ── Onda 3b da paridade × `jana-merge.jsx` §JmConversa ────────────────────
//
// Copy LITERAL do protótipo (`chat-jana.jsx`, o `ConverseComJana` que a âncora
// §JmConversa renderiza dentro de `.jm-conv-thread`). Dois espaços antes do
// parêntese são os do arquivo-fonte — copy é lei [W], inclusive o espaçamento.
export const COMPOSER_PLACEHOLDER =
  'Pergunte algo à Jana sobre vendas, OS, financeiro…  ( / para focar )';

// Os 3 chips de `data.suggestions` (`.jc-sugg-chip`), com os mesmos ícones.
// A âncora só os mostra com a thread já iniciada (`!empty`) — antes disso ela
// desenha os prompts grandes, que aqui são o `QuickPrompts`. Por isso os dois
// não competem: um é o vazio, o outro é a conversa em andamento.
export const SUGESTOES_RAPIDAS = [
  { Icone: Coins,   label: 'Quem deve mais?'      },
  { Icone: Compass, label: 'Onde estou perdendo?' },
  { Icone: Target,  label: 'Quais ações hoje?'    },
] as const;

// Os chips da tela única (âncora `jana-unica-page.jsx`, `.chips`): texto puro, acima do campo, e somem
// depois que a pessoa fala (UC-JUNICA-41).
export const SUGESTOES_TELA_UNICA = [
  'Como está o caixa da semana?',
  'Qual é a agenda de hoje?',
  'Como estão as metas?',
  'O que você fez à noite?',
] as const;

/**
 * Chips de uma linha da tela única: cada um manda a pergunta pelo mesmo `autoSend` do runtime.
 * Num assunto de partida vêm as perguntas dele (UC-JUNICA-57); fora disso, as de Tudo.
 */
function ChipsDaTelaUnica({ perguntas }: { perguntas?: readonly string[] }) {
  const lista = perguntas && perguntas.length > 0 ? perguntas : SUGESTOES_TELA_UNICA;
  return (
    <Inline gap={1} className="mb-2 gap-1.5 overflow-x-auto pb-0.5 [scrollbar-width:none]" data-jana-chips-tela-unica>
      {lista.map((pergunta) => (
        <ThreadPrimitive.Suggestion
          key={pergunta}
          prompt={pergunta}
          method="replace"
          autoSend
          className="min-h-[30px] flex-none whitespace-nowrap rounded-full border border-border px-3 py-[3px] text-[length:var(--fs-4)] text-muted-foreground transition hover:bg-muted hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
        >
          {pergunta}
        </ThreadPrimitive.Suggestion>
      ))}
    </Inline>
  );
}

const SUGESTOES_DEFAULT = [
  'Qual o faturamento de hoje?',
  'Top 5 clientes do mês',
  'Despesas vencendo nos próximos 7 dias',
  'Criar uma meta de faturamento mensal',
];

/**
 * Sugestões de pergunta — entry-point de descoberta pro user novo.
 * Mostradas SEMPRE que o user ainda não enviou nenhuma mensagem (mesmo que
 * o backend já tenha inserido um saudação inicial do CP). Antes ficavam só
 * em <ThreadPrimitive.Empty>, mas como o ChatController cria a conversa
 * com mensagem inicial automática, Empty nunca disparava em prod.
 *
 * Renderizadas inline DEPOIS das mensagens (Below thread, Above composer)
 * pra ficarem sempre visíveis enquanto user explora.
 */
function QuickPrompts({ sugestoes }: { sugestoes: string[] }) {
  return (
    <div className="px-4 pb-3 pt-1">
      <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground mb-2">
        Pergunte sobre
      </p>
      <div className="grid w-full grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4">
        {sugestoes.map((s) => (
          <ThreadPrimitive.Suggestion
            key={s}
            prompt={s}
            method="replace"
            autoSend
            className="rounded-lg border border-border bg-card px-3 py-2.5 text-left text-sm transition hover:bg-accent hover:text-accent-foreground focus:outline-none focus:ring-2 focus:ring-ring"
          >
            {s}
          </ThreadPrimitive.Suggestion>
        ))}
      </div>
    </div>
  );
}

/** O selo do assunto, na mensagem da pessoa em Tudo (protótipo: `bolha`, `.lk.de`). Tocar abre o assunto. */
function SeloDoAssunto() {
  const assunto = useMessage((m) => (m.metadata?.custom as { assunto?: AssuntoDaMensagem } | undefined)?.assunto ?? null);
  const abrir = useContext(AbrirAssunto);
  if (!assunto) return null;
  return (
    <Badge asChild variant="secondary" className="mb-1 block w-fit cursor-pointer">
      <button type="button" aria-label={`Abrir o assunto ${assunto.nome}`} data-contract="unica-selo-assunto" onClick={() => abrir?.(assunto)}>
        {assunto.nome}
      </button>
    </Badge>
  );
}

function UserMessage() {
  // A âncora que "Abrir conversa" do topo do assunto procura (UC-JUNICA-75).
  const id = useMessage((s) => s.id);
  const unica = useContext(NaTelaUnica);
  return (
    <MessagePrimitive.Root className="flex justify-end px-4 py-2" data-mensagem-id={id}>
      <div
        className={
          unica
            ? 'max-w-[80%] rounded-lg bg-primary/15 px-3.5 py-2 text-[length:var(--fs-5)] text-foreground whitespace-pre-wrap break-words'
            : 'max-w-[80%] rounded-lg rounded-br-sm bg-primary px-4 py-2 text-sm text-primary-foreground whitespace-pre-wrap break-words'
        }
      >
        <SeloDoAssunto />
        <MessagePrimitive.Parts />
      </div>
    </MessagePrimitive.Root>
  );
}

/**
 * Custom Text component que renderiza via ReactMarkdown + remark-gfm.
 *
 * Por que NÃO usar MarkdownTextPrimitive do @assistant-ui/react-markdown:
 *  - Não suporta GFM tables (formato Versão A do JANA Pro Brief tem várias)
 *  - Versão A foi aprovada Wagner 2026-05-12 ("encanta a demonstração")
 *
 * Recebe `{ text }` da MessagePrimitive.Parts. Renderiza com classes
 * prose-* customizadas pra tabelas (border + padding consistente).
 */
function MarkdownText({ text }: { text: string }) {
  return (
    <ReactMarkdown
      remarkPlugins={[remarkGfm]}
      components={{
        // Tabelas com border + padding
        table: ({ children }) => (
          <div className="my-3 overflow-x-auto rounded border border-border">
            <table className="w-full border-collapse text-xs">{children}</table>
          </div>
        ),
        thead: ({ children }) => <thead className="bg-muted/50">{children}</thead>,
        th: ({ children }) => (
          <th className="border border-border px-2 py-1.5 text-left font-semibold">
            {children}
          </th>
        ),
        td: ({ children }) => (
          <td className="border border-border px-2 py-1.5">{children}</td>
        ),
        // Headings hierárquicos
        h1: ({ children }) => (
          <h1 className="mt-3 mb-2 text-lg font-bold">{children}</h1>
        ),
        h2: ({ children }) => (
          <h2 className="mt-3 mb-1.5 text-base font-bold">{children}</h2>
        ),
        h3: ({ children }) => (
          <h3 className="mt-2 mb-1 text-sm font-semibold">{children}</h3>
        ),
        // Blockquote com border
        blockquote: ({ children }) => (
          <blockquote className="my-2 border-l-4 border-primary/60 bg-muted/30 py-1.5 pl-3 italic">
            {children}
          </blockquote>
        ),
        // Separator
        hr: () => <hr className="my-3 border-border" />,
        // Lists
        ul: ({ children }) => <ul className="my-2 ml-5 list-disc space-y-1">{children}</ul>,
        ol: ({ children }) => <ol className="my-2 ml-5 list-decimal space-y-1">{children}</ol>,
        // Links externos abrem em nova aba
        a: ({ href, children }) => (
          <a href={href} target="_blank" rel="noreferrer" className="text-primary underline">
            {children}
          </a>
        ),
      }}
    >
      {text}
    </ReactMarkdown>
  );
}

/**
 * Typing indicator — pulsing dots quando assistant message tá vazio
 * E thread tá running. UX: bubble vazio fica com "..." animado pra user
 * saber que tá processando (brief diário leva ~5-8s sem stream).
 */
function TypingIndicator() {
  return (
    <span className="inline-flex items-center gap-1 py-1" aria-label="Jana está pensando">
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-muted-foreground/60 [animation-delay:0ms]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-muted-foreground/60 [animation-delay:150ms]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-muted-foreground/60 [animation-delay:300ms]" />
      <span className="ml-2 text-xs text-muted-foreground">Jana está pensando…</span>
    </span>
  );
}

function AssistantMessageContent() {
  // Thread.isRunning é confiável em ExternalStoreRuntime (já passamos `isRunning`
  // no useExternalStoreRuntime). Message.status individual NÃO funciona em
  // external store sem streaming nativo (todas messages ficam status='complete').
  const isRunning = useThread((s) => s.isRunning);
  const hasText = useMessage((s) =>
    s.content.some(
      (p: any) => p.type === 'text' && typeof p.text === 'string' && p.text.length > 0
    )
  );

  // Bubble vazio enquanto thread roda → typing indicator
  if (isRunning && !hasText) {
    return <TypingIndicator />;
  }

  return (
    <div className="prose prose-sm dark:prose-invert max-w-none break-words leading-relaxed">
      <MessagePrimitive.Parts components={{ Text: MarkdownText }} />
    </div>
  );
}

function AssistantMessage() {
  if (useContext(NaTelaUnica)) {
    return (
      <MessagePrimitive.Root className="flex gap-2.5 px-4 py-2">
        <div aria-hidden className={AVATAR_UNICA}>J</div>
        <div className="min-w-0 flex-1 text-[length:var(--fs-5)]">
          <AssistantMessageContent />
        </div>
      </MessagePrimitive.Root>
    );
  }
  return (
    <MessagePrimitive.Root className="flex gap-3 px-4 py-3">
      <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
        J
      </div>
      <div className="flex-1 max-w-[85%] rounded-lg rounded-bl-sm bg-card border border-border px-4 py-2.5 text-sm">
        <AssistantMessageContent />
      </div>
    </MessagePrimitive.Root>
  );
}

function ScrollToBottomBtn() {
  return (
    <ThreadPrimitive.ScrollToBottom asChild>
      <button
        type="button"
        aria-label="Rolar pro fim"
        className="absolute bottom-3 right-6 z-10 flex h-9 w-9 items-center justify-center rounded-full border border-border bg-background shadow-md transition hover:bg-accent disabled:invisible"
      >
        <ArrowDown className="h-4 w-4" />
      </button>
    </ThreadPrimitive.ScrollToBottom>
  );
}

/**
 * Chips de sugestão abaixo do composer (`.jc-sugg` da âncora).
 *
 * UC-JPAIN-16 por analogia — *nenhum botão novo nasce clicável sem fazer nada*:
 * cada chip é um `ThreadPrimitive.Suggestion` com `autoSend`, o MESMO mecanismo
 * que o `QuickPrompts` acima já usa. Nenhum endpoint novo: clicar manda a
 * pergunta pelo `onNew` do runtime, que é quem fala com o `/mensagens/stream`.
 */
function SugestoesRapidas() {
  return (
    // `Inline` (ADR 0253) em vez de `flex` solto. `gap-[7px]` vence o token pelo
    // `twMerge`: a âncora mede 7px (`.jc-sugg{gap:7px}`), fora da escala.
    <Inline wrap className="mt-[11px] gap-[7px]" data-jana-sugestoes>
      {SUGESTOES_RAPIDAS.map(({ Icone, label }) => (
        <ThreadPrimitive.Suggestion
          key={label}
          prompt={label}
          method="replace"
          autoSend
          className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted px-3 py-1.5 text-[11.5px] font-medium text-muted-foreground transition hover:border-ring hover:bg-card hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
        >
          <Icone className="h-[13px] w-[13px]" aria-hidden />
          {label}
        </ThreadPrimitive.Suggestion>
      ))}
    </Inline>
  );
}

/**
 * `/` foca o composer, `Esc` desfoca — Charter §Goals (*"Atalhos teclado: `/`
 * foca composer (…) `Esc` desfoca"*) e §JmConversa da âncora, que carrega a
 * regra por escrito: *"os rótulos já prometem — atalho que não funciona é rótulo
 * mentindo"*. O placeholder passa a anunciar `( / para focar )`, então o binding
 * é obrigatório: sem ele o próprio texto do campo seria a promessa vazia que a
 * LC-15 cataloga.
 *
 * O alvo é buscado no DOM (e não por `ref` no `ComposerPrimitive.Input`) porque
 * quem renderiza o `<textarea>` é a lib; o wrapper é nosso e é estável.
 */
function useAtalhoFocoComposer(alvoRef: RefObject<HTMLDivElement | null>) {
  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      const ta = alvoRef.current?.querySelector('textarea') ?? null;
      if (!ta) return;
      const el = document.activeElement as HTMLElement | null;
      const digitando =
        !!el &&
        (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.isContentEditable);

      if (e.key === '/' && !digitando && !e.metaKey && !e.ctrlKey && !e.altKey) {
        e.preventDefault();
        ta.focus();
        return;
      }
      if (e.key === 'Escape' && el === ta) ta.blur();
    }
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [alvoRef]);
}

type VozDoCampo = { onLinha: (t: string | null) => void; onPelaVoz: () => void };

function Composer({ compacto, semResposta = false, mais = [], voz }: { compacto: boolean; semResposta?: boolean; mais?: AcaoDoMais[]; voz?: VozDoCampo }) {
  // No celular, focar sozinho abre o teclado por cima da decisão que a pessoa veio ver.
  const focar = !compacto || (typeof window !== 'undefined' && window.innerWidth >= 768);
  // Foco do campo = só a borda na cor de destaque, como o protótipo (`jana-tela-unica.html`,
  // `.campo:focus-within{border-color:var(--accent)}`). O anel de 2px com offset ficava
  // claro demais no tema escuro e gritava ao entrar no campo ([W] 2026-12-18).
  return (
    <ComposerPrimitive.Root
      className={
        compacto
          ? 'flex w-full items-center gap-0.5 rounded-lg border border-border bg-card p-1 transition-colors focus-within:border-primary [&_svg]:stroke-[1.8]'
          : 'relative flex w-full items-end gap-2 rounded-lg border border-border bg-card p-2 shadow-sm transition-colors focus-within:border-primary'
      }
    >
      {compacto && !semResposta && <MenuDoMais acoes={mais} />}
      <ComposerPrimitive.Input
        // A lib escuta o Esc no document inteiro, na captura, e dá preventDefault sempre que o runtime
        // sabe cancelar (o nosso sabe, sempre): o Esc de qualquer painel aberto (Ajustes, Artefatos)
        // chegava já marcado e não fechava nada (UC-JUNICA-24/54). Parar a resposta é o botão de parar.
        cancelOnEscape={false}
        autoFocus={focar && !semResposta}
        rows={1}
        disabled={semResposta}
        placeholder={semResposta ? 'A Jana não está respondendo agora' : compacto ? 'Pergunte ou peça algo' : COMPOSER_PLACEHOLDER}
        className={
          compacto
            ? 'min-h-9 max-h-[40vh] flex-1 resize-none bg-transparent px-2 py-1.5 text-[length:var(--fs-5)] leading-normal outline-none placeholder:text-muted-foreground'
            : 'min-h-[40px] max-h-[40vh] flex-1 resize-y bg-transparent px-2 py-2 text-sm leading-relaxed outline-none placeholder:text-muted-foreground'
        }
      />
      {compacto && !semResposta && voz && <BotaoDeVoz {...voz} />}
      {semResposta ? (
        <Inline asChild gap={0} justify="center" className="h-9 w-9 rounded-lg bg-primary text-primary-foreground disabled:cursor-not-allowed disabled:opacity-40">
          <button type="button" disabled aria-label="Enviar">
            <ArrowUp className="h-4 w-4" />
          </button>
        </Inline>
      ) : (
      <ThreadPrimitive.If running={false}>
        <ComposerPrimitive.Send asChild>
          <button
            type="submit"
            aria-label="Enviar"
            className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground transition hover:bg-primary/90 disabled:opacity-40 disabled:cursor-not-allowed"
          >
            <ArrowUp className="h-4 w-4" />
          </button>
        </ComposerPrimitive.Send>
      </ThreadPrimitive.If>
      )}
      <ThreadPrimitive.If running>
        <ComposerPrimitive.Cancel asChild>
          <button
            type="button"
            aria-label="Parar geração"
            className="flex h-9 w-9 items-center justify-center rounded-lg border border-border text-foreground transition hover:bg-accent"
          >
            <Square className="h-3.5 w-3.5" />
          </button>
        </ComposerPrimitive.Cancel>
      </ThreadPrimitive.If>
    </ComposerPrimitive.Root>
  );
}

// ---- Runtime Provider --------------------------------------------------

export function JanaAssistantUiChat({
  conversaId,
  mensagensIniciais,
  sugestoesIniciais,
  perguntasProntas,
  fimDaConversa,
  registrosDaResposta,
  graficosDaResposta,
  abrirSozinho,
  compacto = false,
  belowThread,
  semResposta = false,
  mais,
  voz = false,
  linhaDoCampo = null,
  comandos,
  pedidoDeFora,
  aoTerminarResposta,
  aoAbrirAssunto,
}: Props) {
  const [messages, setMessages] = useState<ChatMessage[]>(
    () => mensagensIniciais.map(fmtFromBackend),
  );
  const [isRunning, setIsRunning] = useState(false);
  const [enviadas, setEnviadas] = useState(0);
  const [pedidos, setPedidos] = useState(NENHUM_PEDIDO);
  const [citados, setCitados] = useState<RegistroCitado[]>([]);
  const [graficos, setGraficos] = useState<GraficoDaResposta[]>([]);
  const [linhaDaVoz, setLinhaDaVoz] = useState<string | null>(null);
  const pelaVoz = useRef(false);
  // Comando resolvido no campo (UC-JUNICA-50): vira troca de mensagens na conversa, como no protótipo, mas não é
  // guardado no servidor. Fica fora de `messages` porque o recarregamento das props (a pausa recarrega a página)
  // substitui `messages` inteiro; `depois` é quantas mensagens havia antes do comando, e é ali que a troca aparece.
  const [doCampo, setDoCampo] = useState<{ depois: number; msgs: ChatMessage[] }[]>([]);
  const abrirPedido = useRef(abrirSozinho);
  abrirPedido.current = abrirSozinho;
  const terminou = useRef(aoTerminarResposta);
  terminou.current = aoTerminarResposta;
  const ultimaVez = useRef(0);
  const abortRef = useRef<AbortController | null>(null);
  const composerRef = useRef<HTMLDivElement | null>(null);

  useAtalhoFocoComposer(composerRef);

  // Sync mensagens quando vier partial reload (após stream salvo no DB)
  useEffect(() => {
    setMessages(mensagensIniciais.map(fmtFromBackend));
  }, [mensagensIniciais]);

  // Outra conversa: os registros eram da resposta de lá.
  useEffect(() => {
    setCitados([]);
    setGraficos([]);
    setDoCampo([]);
  }, [conversaId]);

  // Cleanup: aborta stream em andamento se user sair da página
  useEffect(
    () => () => {
      abortRef.current?.abort();
    },
    [],
  );

  const onNew = useCallback(
    async (message: AppendMessage) => {
      const part = message.content[0];
      if (!part || part.type !== 'text') {
        toast.error('Tipo de mensagem não suportado.');
        return;
      }
      const userText = part.text;
      if (semResposta) return;
      const resposta = compacto ? comandos?.(userText) ?? null : null;
      if (resposta !== null) {
        const agora = new Date();
        setDoCampo((prev) => [
          ...prev,
          {
            depois: messages.length,
            msgs: [
              { id: newId(), role: 'user', content: userText, createdAt: agora },
              { id: newId(), role: 'assistant', content: resposta, createdAt: agora },
            ],
          },
        ]);
        // Comando falado: a resposta do campo também é lida em voz alta (UC-JUNICA-51).
        if (pelaVoz.current) lerEmVoz(resposta);
        pelaVoz.current = false;
        return;
      }

      const userMsgId = newId();
      const assistantMsgId = newId();
      setMessages((prev) => [
        ...prev,
        { id: userMsgId, role: 'user', content: userText, createdAt: new Date() },
        { id: assistantMsgId, role: 'assistant', content: '', createdAt: new Date() },
      ]);

      setIsRunning(true);
      const vez = ++ultimaVez.current;
      let montouCartao = false;
      setEnviadas(vez);
      setCitados([]);
      setGraficos([]);
      abortRef.current?.abort();
      const ctrl = new AbortController();
      abortRef.current = ctrl;

      try {
        const resp = await fetch(`/ia/conversas/${conversaId}/mensagens/stream`, {
          method: 'POST',
          signal: ctrl.signal,
          headers: {
            'Content-Type':     'application/json',
            'Accept':           'text/event-stream',
            'X-CSRF-TOKEN':     getCsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ content: userText }),
        });
        if (!resp.ok || !resp.body) throw new Error(`HTTP ${resp.status}`);

        const reader = resp.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        const falada = pelaVoz.current;
        pelaVoz.current = false;
        let resposta = '';

        while (true) {
          const { done, value } = await reader.read();
          if (done) break;
          buffer += decoder.decode(value, { stream: true });

          let idx: number;
          while ((idx = buffer.indexOf('\n\n')) !== -1) {
            const raw = buffer.slice(0, idx).trim();
            buffer = buffer.slice(idx + 2);
            if (!raw.startsWith('data:')) continue;
            const json = raw.replace(/^data:\s*/, '');
            try {
              const ev = JSON.parse(json);
              if (ev.type === 'end') terminou.current?.({ artefato: typeof ev.artefato === 'number' ? ev.artefato : null });
              if (ev.type === 'grafico' && graficosDaResposta) setGraficos(graficosDoEvento(ev.graficos));
              if (ev.type === 'end' && registrosDaResposta) {
                const ligadas = registrosDoFim(ev.ligadas);
                setCitados(ligadas);
                const pedido = ligadas.find((r) => r.abrir);
                if (pedido) abrirPedido.current?.(pedido);
              }
              if (ev.type === 'chunk' && typeof ev.content === 'string') {
                resposta += ev.content;
                setMessages((prev) =>
                  prev.map((m) =>
                    m.id === assistantMsgId
                      ? { ...m, content: m.content + ev.content }
                      : m,
                  ),
                );
              } else if (ev.type === 'end' && Array.isArray(ev.cartoes) && ev.cartoes.length > 0) {
                montouCartao = true;
                setPedidos({ vez, ids: ev.cartoes });
              } else if (ev.type === 'error') {
                toast.error(ev.message ?? 'Erro no streaming.');
              }
            } catch {
              // chunk parcial, ignora
            }
          }
        }
        if (falada) lerEmVoz(resposta);
      } catch (e: any) {
        if (e?.name !== 'AbortError') {
          toast.error('Erro ao enviar mensagem.');
        }
      } finally {
        setIsRunning(false);
        // Inertia partial reload pra trazer IDs reais do DB + sugestoesPendentes
        router.reload({
          only: ['mensagens', 'sugestoesPendentes', ...(montouCartao && fimDaConversa ? ['propostas', 'objetivos'] : [])],
          preserveScroll: true,
          preserveState: true,
        });
      }
    },
    [conversaId, fimDaConversa, semResposta, registrosDaResposta, graficosDaResposta, compacto, comandos, messages.length],
  );

  const onCancel = useCallback(async () => {
    abortRef.current?.abort();
    setIsRunning(false);
  }, []);

  const naConversa = useMemo(() => {
    if (doCampo.length === 0) return messages;
    const todas = [...messages];
    // Do fim para o começo, para que inserir uma troca não desloque a posição das anteriores.
    for (const t of [...doCampo].reverse()) todas.splice(Math.min(t.depois, messages.length), 0, ...t.msgs);
    return todas;
  }, [messages, doCampo]);

  const runtime = useExternalStoreRuntime({
    isRunning,
    messages: naConversa,
    convertMessage,
    onNew,
    onCancel,
  });

  const sugestoes = sugestoesIniciais ?? SUGESTOES_DEFAULT;

  // Mostra sugestões enquanto user ainda não enviou nada — onboarding fica visível
  // mesmo após mensagem automática do CP (backend cria conversa com saudação).
  const hasUserMessage = messages.some((m) => m.role === 'user');

  return (
    <AssistantRuntimeProvider runtime={runtime}>
      <NaTelaUnica.Provider value={compacto}>
      <AbrirAssunto.Provider value={aoAbrirAssunto ?? null}>
      <PedidoDeFora pedido={pedidoDeFora} semResposta={semResposta} />
      {/* `flex-1 min-h-0` é crítico: ancestor .main-body é flex-col com min-height:0
          mas SEM altura explícita; sem isso, nosso viewport infla pra altura do
          conteúdo (todas as mensagens) e empurra o composer pra fora da tela. */}
      <ThreadPrimitive.Root className="relative flex flex-1 flex-col bg-background min-h-0 overflow-hidden">
        {/* Tela única: a barra de rolagem não desloca a coluna (sem a reserva dos dois lados, a fala
            ficava 7 px à esquerda do campo, medido em 2026-12-18). Ícones com o traço do protótipo, 1,8. */}
        <ThreadPrimitive.Viewport
          className={compacto ? 'flex-1 min-h-0 overflow-y-auto [scrollbar-gutter:stable_both-edges] [scrollbar-width:thin] [scrollbar-color:var(--color-border)_transparent]' : 'flex-1 min-h-0 overflow-y-auto'}
        >
          {/* Na tela única, 760 px de conteúdo no centro: 792 = 760 + o px-4 de cada mensagem. */}
          <div className={compacto ? 'mx-auto w-full max-w-[792px]' : undefined}>
            <ThreadPrimitive.Messages
              components={{
                UserMessage,
                AssistantMessage,
              }}
            />
            {graficos.length > 0 && graficosDaResposta?.(graficos)}
            {citados.length > 0 && registrosDaResposta?.(citados)}
            {fimDaConversa?.(enviadas, pedidos)}
          </div>
          <div className="h-4" />
        </ThreadPrimitive.Viewport>

        {/* Logo acima do que vem depois da conversa: a altura do campo e dos chips varia, e a seta cobria o Enviar. */}
        <div className="relative h-0 shrink-0">
          <ScrollToBottomBtn />
        </div>

        {!compacto && !hasUserMessage && <QuickPrompts sugestoes={sugestoes} />}

        {belowThread}

        <div
          ref={composerRef}
          className="shrink-0 border-t border-border bg-background/80 px-4 py-3 backdrop-blur"
        >
          {/* `relative`: o menu do "+" abre acima de tudo isto (chips incluídos), como o `.faz` sobre o `.comp` do protótipo. */}
          <div className={compacto ? 'relative mx-auto w-full max-w-[760px]' : undefined}>
          {compacto && !hasUserMessage && !semResposta && <ChipsDaTelaUnica perguntas={perguntasProntas} />}
          <Composer
            compacto={compacto}
            semResposta={semResposta}
            mais={mais}
            voz={voz ? { onLinha: setLinhaDaVoz, onPelaVoz: () => { pelaVoz.current = true; } } : undefined}
          />
          {/* Onda 3b: chips só com a conversa em andamento — no vazio quem
              aparece é o `QuickPrompts`, como na âncora. Na tela única os chips são os de cima. */}
          {!compacto && hasUserMessage && !semResposta && <SugestoesRapidas />}
          {compacto && (linhaDaVoz ?? linhaDoCampo) !== null && (
            <p role="status" className="mt-1.5 text-center text-xs text-foreground" data-jana-linha-voz>
              {linhaDaVoz ?? linhaDoCampo}
            </p>
          )}
          {compacto && (linhaDaVoz ?? linhaDoCampo) === null && (
            <p className="mt-1.5 hidden text-center text-[11px] text-muted-foreground sm:block [@media(max-height:500px)]:hidden" data-jana-aviso-ia>
              A Jana é uma IA e pode errar. Confira antes de aprovar.
            </p>
          )}
          </div>
        </div>
      </ThreadPrimitive.Root>
      </AbrirAssunto.Provider>
      </NaTelaUnica.Provider>
    </AssistantRuntimeProvider>
  );
}
