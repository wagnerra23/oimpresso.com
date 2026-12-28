// ConversationThreadV4.tsx — coluna central da Caixa Unificada V4.
//
// Replica visual `.om-thread-c` / `.om-thread-h` / `.om-msgs` / `.om-bub`
// do Cowork (inbox-page.css L420-560):
//   - header com avatar + nome + canal chip + handle + status online/lastTouch
//   - banner amarelo "em homologação" pra preview channels
//   - mensagens agrupadas por dia ("Hoje" / "Ontem" / data BR)
//   - bubble verde-pastel pra me, branca pra them, dashed amarelo pra nota interna
//   - composer no rodapé (ComposerV4 separado)
//
// Empty state quando thread=null (mantém UX Cockpit V2 do legacy Inbox).

import { useEffect, useMemo, useRef, useState } from 'react';
import { Check, CheckCheck, ClipboardCheck, Link as LinkIcon, PanelRight, Star } from 'lucide-react';
import { router } from '@inertiajs/react';
import { cn } from '@/Lib/utils';
import { Stack } from '@/Components/layout';
import {
  type CaixaUnifMessage,
  type CaixaUnifThread,
  type ChannelCatalogItem,
  initials,
  avatarHue,
  rotuloDoCliente,
  dayGroupLabel,
  slaState,
  slaWaitedMin,
  slaWaitedShort,
  SLA_META,
  telefoneDe,
} from './helpers';
import ComposerV4 from './ComposerV4';
import { useInboxFavs } from './useInboxFavs';
import CaptureFeedbackSheet, { type CaptureFeedbackInput } from '@/Pages/Whatsapp/_components/CaptureFeedbackSheet';
import MediaFullscreenModal from '@/Pages/Whatsapp/_components/MediaFullscreenModal';
import type { ReadyTemplate } from '@/Pages/Whatsapp/_components/helpers';
import ContactPickerModal from '@/Pages/Whatsapp/_components/ContactPickerModal';
import MsgComments from './MsgComments';
import { useMsgComments } from './useMsgComments';
import { pedir } from './pedir';
import { toast } from 'sonner';

interface Props {
  thread: CaixaUnifThread;
  messages: CaixaUnifMessage[];
  channels: ChannelCatalogItem[];
  onResolve?: () => void;
  /** Contexto-drawer ([W] 2026-06-19) — abre o painel de Contexto como drawer lateral. */
  onOpenContext?: () => void;
  /** US-WA-303 — templates ready do business (picker do composer). */
  templates?: ReadyTemplate[];
  /** Quem mais está escrevendo nesta conversa (UC-CXU-65). */
  digitando?: string[];
  /** Funções ligadas na empresa (US-WA-335). */
  ligados?: string[];
}

export default function ConversationThreadV4({
  thread, messages: recentes, channels, onResolve, onOpenContext, templates = [], digitando = [], ligados = [],
}: Props) {
  const threadRef = useRef<HTMLDivElement>(null);

  // UC-CXU-30: a conversa abre nas mais novas; as antigas vêm de 100 em 100, só quando a pessoa pede.
  const [antigas, setAntigas] = useState<CaixaUnifMessage[]>([]);
  const [temAntigas, setTemAntigas] = useState(true);
  const [buscando, setBuscando] = useState(false);
  const idAberto = useRef(thread.id);
  idAberto.current = thread.id;
  useEffect(() => { setAntigas([]); setTemAntigas(true); }, [thread.id]);
  const messages = useMemo(() => {
    const naTela = new Set(recentes.map(m => m.id));
    return [...antigas.filter(m => !naTela.has(m.id)), ...recentes];
  }, [antigas, recentes]);
  const podeTerAntigas = temAntigas && (antigas.length > 0 || recentes.length >= 200);
  async function buscarAntigas() {
    const primeira = messages[0];
    if (!primeira || buscando) return;
    setBuscando(true);
    const caixa = threadRef.current;
    const alturaAntes = caixa?.scrollHeight ?? 0;
    const conversaPedida = thread.id;
    try {
      const r = await pedir<{ mensagens: CaixaUnifMessage[]; tem_mais: boolean }>(`${route('atendimento.conversa.antigas', thread.id)}?antes=${primeira.id}`);
      if (conversaPedida !== idAberto.current) return; // trocou de conversa enquanto buscava
      setAntigas(a => [...r.mensagens, ...a]);
      setTemAntigas(r.tem_mais);
      requestAnimationFrame(() => { if (caixa) caixa.scrollTop = caixa.scrollHeight - alturaAntes; });
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBuscando(false);
    }
  }
  const [reenviando, setReenviando] = useState<number | null>(null);
  async function reenviar(id: number) {
    setReenviando(id);
    try {
      await pedir(route('atendimento.conversa.reenviar', { id: thread.id, mensagem: id }), 'POST', {});
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setReenviando(null);
      router.reload({ only: ['messages', 'thread', 'conversations'] });
    }
  }

  // Wagner 2026-05-27 — Voice of Customer in-app capture (ADR UI-0016).
  // Botão hover-revealed em mensagens inbound abre Sheet 760px pré-preenchido.
  const [feedbackSheetOpen, setFeedbackSheetOpen] = useState(false);
  const [feedbackInput, setFeedbackInput] = useState<CaptureFeedbackInput>({ literal: '' });

  const openCaptureFeedback = (m: CaixaUnifMessage) => {
    setFeedbackInput({
      literal: m.body || '',
      source_message_id: m.id,
      conversation_id: thread.id,
      contact_id: thread.cliente?.contact_id ?? null,
      contact_name: thread.contact_name ?? null,
      contact_phone: telefoneDe(thread) || null,
      persona_slug: null,
      cliente_slug: null,
    });
    setFeedbackSheetOpen(true);
  };

  const channel = useMemo(
    () => channels.find(c => c.id === thread.channel_type),
    [channels, thread.channel_type],
  );

  // Polish V2 §4 — lightbox in-app (MediaFullscreenModal reusado) em vez de window.open
  const imageMessages = useMemo(
    () => messages.filter(m => m.type === 'image' && m.media_url),
    [messages],
  );
  const [lightboxIndex, setLightboxIndex] = useState<number | null>(null);

  // T2 (handoff 2026-06-19) — favoritos da thread (localStorage, port inbox-cur)
  const { isFav, toggleFav } = useInboxFavs();

  // T1 — IA (Resumir/Perguntar) movida pro ContextSidebarV4 (seção Inteligência)

  // Polish V2 §1 — SLA no header (direção da última msg não-nota vem das messages)
  const lastRealMsg = useMemo(
    () => [...messages].reverse().find(m => !m.is_internal_note),
    [messages],
  );
  const headerSla = slaState({
    last_message_direction: lastRealMsg?.direction ?? null,
    last_inbound_at: thread.last_inbound_at,
    queue: thread.queue,
  });

  // Auto-scroll para baixo no mount + nova msg
  useEffect(() => {
    if (threadRef.current) {
      threadRef.current.scrollTop = threadRef.current.scrollHeight;
    }
  }, [thread.id, recentes.length]);

  const isPreview = thread.preview_only;
  // Telefone real no lugar do LID (o LID não diz nada ao atendente).
  const telefone = telefoneDe(thread);

  // Vincular cliente à mão quando o telefone não casou (PATCH .../contact — o mesmo do Contexto).
  const [vincularAberto, setVincularAberto] = useState(false);
  function vincularCliente(contactId: number) {
    router.patch(
      route('atendimento.inbox.link_contact', thread.id),
      { contact_id: contactId },
      { preserveScroll: true, preserveState: true, only: ['thread', 'conversations'], onSuccess: () => setVincularAberto(false) },
    );
  }
  const isBlocked = thread.is_blocked;

  // Notas internas por-mensagem (port inbox-cur) — localStorage per-user, "só equipe vê".
  const msgComments = useMsgComments(thread.id);

  return (
    // Fix scroll incident 2026-05-28: era <main> sem h-full → <main> aninhado dentro
    // do <main> do AppShellV2 (HTML5 inválido) + filho overflow-auto sem altura de
    // referência → conteúdo empurrava layout 375px além viewport → `.cockpit` ancestor
    // tem overflow:hidden → cortado sem scrollbar. Fix: <div> semântico + h-full.
    <div
      // Fundo da thread: token neutro `bg-muted` (flipa nativo light/dark pelos tokens
      // canônicos — ADR 0281). Antes usava `bg-[oklch(0.97 0.013 145)]` (cor crua
      // arbitrária — viola "cor = token") + `dark:bg-muted/15`, par que não flipava no
      // toggle sem F5. Token único resolve a regra e o flip de uma vez.
      className="flex flex-col bg-muted/30 min-h-0 min-w-0 h-full"
      aria-label="Thread da conversa"
      role="region"
    >
      {/* Header */}
      <header className="flex flex-wrap items-center gap-x-3 gap-y-1.5 bg-card border-b px-4 py-2.5" data-contract="atend-thread-cabecalho">
        <div className="relative w-8 h-8 flex-shrink-0">
          <div
            className="w-8 h-8 rounded-full grid place-items-center text-white text-[10.5px] font-bold"
            style={{ background: `oklch(0.60 0.12 ${avatarHue(thread.contact_name || thread.customer_external_id)})` }}
            aria-hidden
          >
            {initials(thread.contact_name || thread.customer_external_id)}
          </div>
          {channel && (
            <span
              className="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 rounded-full grid place-items-center text-white text-[8px] font-bold border-2 border-card"
              style={{ background: `oklch(0.62 0.14 ${channel.hue})` }}
              aria-hidden
            >
              {channel.glyph}
            </span>
          )}
        </div>
        <div className="min-w-[12rem] flex-1" data-testid="caixa-unif-thread-identidade">
          <b
            className="block text-[13.5px] font-semibold truncate"
            data-testid="caixa-unif-thread-name"
          >
            {thread.contact_name || telefone || 'Sem nome'}
          </b>
          <div className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-muted-foreground mt-0.5">
            {channel && (
              // Cowork .om-chip — padding 1px 7px, font-weight 500, border-radius 99px (§438)
              // Luminosidade derivada dos tokens (--color-foreground/--color-border) pra
              // flipar com o tema: o fundo é `bg-card`, e texto com L fixo 0.35 sumia no
              // escuro (card L 0.30). Medido 2026-09-30 em prod: claro → texto 0.35 /
              // borda 0.75 sobre branco (igual ao design); escuro → texto 0.76 / borda 0.40.
              <span
                className="inline-block px-[7px] py-px text-[10.5px] font-medium border rounded-full bg-card"
                style={{
                  borderColor: `oklch(from var(--color-border) calc(l * 0.6 + 0.2) 0.08 ${channel.hue})`,
                  color: `oklch(from var(--color-foreground) calc(l * 0.5 + 0.28) 0.12 ${channel.hue})`,
                }}
              >
                {channel.short}{thread.channel_label ? ` · ${thread.channel_label}` : ''}
              </span>
            )}
            {telefone && <><span className="text-border">·</span><span className="font-mono">{telefone}</span></>}
            {thread.channel_handle && (
              <>
                <span className="text-border">·</span>
                <span className="font-mono text-[10.5px]">{thread.channel_handle}</span>
              </>
            )}
          </div>
          {/* Cliente em linha própria: na linha de cima ele disputava espaço com chip, telefone e
              handle e encolhia a 7px em 1280 (largura da ROTA LIVRE) e a 0 em 1024 — medido em
              produção 2026-12-21. O protótipo (inbox-page.jsx · om-thread-h) não posiciona o cliente. */}
          <div className="mt-0.5 flex min-w-0 text-[11px]">
            {thread.cliente ? (
              <span
                className="flex min-w-0 text-foreground"
                data-testid="caixa-unif-thread-cliente"
                title={`Cliente: ${rotuloDoCliente(thread.cliente)}`}
              >
                {/* Só o nome é cortado. O código do Delphi vinha no fim do mesmo texto e sumia em
                    1024 com nome longo (236px para 319px de texto, produção 2026-12-24). */}
                <span className="min-w-0 truncate" data-testid="caixa-unif-thread-cliente-nome">
                  {`Cliente: ${thread.cliente.nome}`}
                </span>
                {thread.cliente.codigo_delphi && (
                  <span className="shrink-0 whitespace-pre" data-testid="caixa-unif-thread-cliente-codigo">
                    {` · Delphi ${thread.cliente.codigo_delphi}`}
                  </span>
                )}
              </span>
            ) : (
              <button
                type="button"
                onClick={() => setVincularAberto(true)}
                disabled={isPreview}
                className="font-medium text-primary hover:underline disabled:opacity-45"
                data-testid="caixa-unif-thread-vincular-cliente"
                title="O telefone não casou com nenhum cliente — escolher o cliente à mão"
              >
                <LinkIcon size={11} aria-hidden className="mr-0.5 inline align-[-1px]" />
                Vincular cliente
              </button>
            )}
          </div>
        </div>
        {/* Onda 2 — pill SLA no header: 4 estados (fresh/aging/late/expired) +
            dot animado (pulsa em aging/late/expired) + tempo esperando. */}
        {headerSla && (() => {
          const m = SLA_META[headerSla];
          const waited = slaWaitedMin({
            last_message_direction: lastRealMsg?.direction ?? null,
            last_inbound_at: thread.last_inbound_at,
          });
          return (
            <span
              className={cn('ml-auto inline-block font-mono text-[9.5px] font-bold px-2 py-px rounded-full border flex-shrink-0', m.pill)}
              title={`SLA ${thread.queue.sla} da fila ${thread.queue.label} — ${m.label}`}
              data-testid="caixa-unif-thread-sla"
            >
              <span className={cn('inline-block w-1.5 h-1.5 rounded-full align-middle mr-1', m.dot, m.pulse && 'animate-pulse')} aria-hidden />
              {m.label}{waited != null ? ` ${slaWaitedShort(waited)}` : ''}
            </span>
          );
        })()}
        {/* T1 — Resumir/Perguntar movidos pro Contexto (seção Inteligência) */}
        {/* T2 — Favoritar (estrela no header · port inbox-cur · protótipo .om-fav-btn-h) */}
        <button
          type="button"
          onClick={() => toggleFav(thread.id)}
          className={cn(
            'inline-flex items-center px-2 py-1 rounded transition-colors flex-shrink-0 text-muted-foreground hover:text-foreground hover:bg-muted',
            headerSla === null && 'ml-auto',
          )}
          style={isFav(thread.id) ? { color: 'oklch(0.78 0.15 80)' } : undefined}
          title={isFav(thread.id) ? 'Remover dos favoritos' : 'Favoritar conversa'}
          aria-label={isFav(thread.id) ? 'Remover dos favoritos' : 'Favoritar conversa'}
          aria-pressed={isFav(thread.id)}
          data-testid="caixa-unif-thread-fav"
        >
          <Star size={13} fill={isFav(thread.id) ? 'currentColor' : 'none'} aria-hidden />
        </button>
        {/* Contexto-drawer — abre o painel de Contexto (some a coluna fixa · [W] 2026-06-19) */}
        {onOpenContext && (
          <button
            type="button"
            onClick={onOpenContext}
            className="inline-flex items-center gap-1 px-2 py-1 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors flex-shrink-0"
            title="Ver contexto da conversa"
            data-testid="caixa-unif-ctx-open"
          >
            <PanelRight size={12} aria-hidden /> Contexto
          </button>
        )}
        {!isPreview && !isBlocked && onResolve && (
          <button
            type="button"
            onClick={onResolve}
            className="inline-flex items-center gap-1 px-2.5 py-1 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors flex-shrink-0"
            data-testid="caixa-unif-resolve-btn"
          >
            <Check size={12} aria-hidden /> Resolver
          </button>
        )}
      </header>

      <ContactPickerModal
        open={vincularAberto}
        onOpenChange={setVincularAberto}
        searchRouteName="atendimento.inbox.contacts.search"
        onSelect={vincularCliente}
        customerPhone={telefone}
      />

      {/* Banner "em homologação" pra canal preview (Cowork .om-preview-banner — tokens OKLCH §467) */}
      {isPreview && channel && (
        <div
          className="mx-4 mt-2.5 px-3.5 py-2.5 rounded-lg text-[11.5px] flex flex-col gap-0.5 bg-warning-soft border border-warning/25"
          role="status"
          data-testid="caixa-unif-preview-banner"
        >
          <b className="block text-[12.5px] font-semibold text-warning-fg">
            {channel.label} · em homologação.
          </b>
          <span>
            Conexão deste canal ainda não foi ativada. Esta conversa é uma prévia.{' '}
            <a
              href={route('atendimento.channels.index')}
              className="underline text-info"
            >
              Ativar canal
            </a>
          </span>
        </div>
      )}

      {/* Banner contato bloqueado */}
      {isBlocked && (
        <div
          className="mx-4 mt-2.5 px-3.5 py-2.5 bg-destructive-soft border border-destructive/20 rounded-md text-[11.5px] text-destructive-fg"
          role="status"
          data-testid="caixa-unif-blocked-banner"
        >
          <b className="block text-[12.5px] font-semibold text-destructive-fg">
            Contato bloqueado.
          </b>
          <span>Mensagens deste número são descartadas. Desbloqueie pelo painel de Contexto.</span>
        </div>
      )}

      {/* Mensagens */}
      <div
        ref={threadRef}
        className="flex-1 overflow-auto cw-scroll-thin p-4 flex flex-col gap-1"
        data-testid="caixa-unif-messages"
        data-contract="atend-mensagens"
      >
        {podeTerAntigas && (
          <button type="button" onClick={buscarAntigas} disabled={buscando} className="self-center rounded-full border bg-card px-3 py-1 text-[11px] text-muted-foreground hover:text-foreground disabled:opacity-45" data-testid="caixa-unif-antigas">
            {buscando ? 'Buscando…' : 'Mensagens anteriores'}
          </button>
        )}
        {messages.length === 0 ? (
          <div className="flex-1 grid place-items-center text-muted-foreground text-[13px]">
            Sem mensagens nesta conversa ainda.
          </div>
        ) : (
          messages.map((m, i) => {
            const showDay = i === 0 || dayGroupLabel(messages[i - 1]!.created_at) !== dayGroupLabel(m.created_at);
            return (
              // Stack (flex-col · primitivo DS ADR 0253 · canon Cowork `.om-msg-wrap`):
              // sem pai flex o `self-start/self-end` + `ml-auto/mr-auto` da linha da
              // bolha vira no-op e as enviadas (outbound) encostavam à esquerda junto
              // das recebidas. Stack faz inbound→esquerda, outbound→direita.
              // gap={0}: espaçamento vem do `gap-1` do container + `my-3` do dia.
              <Stack key={m.id} gap={0} className="group/msg">
                {showDay && (
                  <div className="text-center my-3">
                    <span className="bg-card border rounded-full px-2.5 py-0.5 font-mono text-[10px] uppercase tracking-[0.08em] text-muted-foreground">
                      {dayGroupLabel(m.created_at)}
                    </span>
                  </div>
                )}
                {m.is_internal_note ? (
                  // Cowork .om-internal — âmbar-pastel + dashed. Dark-aware via tokens
                  // semânticos warning-soft/warning-fg (flipam no .dark); o corpo usa
                  // text-foreground pra manter contraste nos 2 temas (erradicado o
                  // "miolo branco no escuro" — mesma disciplina Produtos/Oficina/Fin).
                  <div className="self-center w-[92%] max-w-[560px] mx-auto my-1 rounded-lg px-3 py-2 bg-warning-soft border border-dashed border-warning/40">
                    <div className="flex items-center gap-2 mb-1">
                      <span className="text-[9.5px] uppercase tracking-[0.06em] font-semibold px-1.5 py-px rounded-full text-warning-fg bg-warning/20">
                        Nota interna
                      </span>
                      <small className="text-[10px] font-mono text-warning-fg/70">
                        {new Date(m.created_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })} ·
                        {m.sender_user_name ? ` ${m.sender_user_name} · ` : ' '}
                        só a equipe vê
                      </small>
                    </div>
                    <div className="text-[12.5px] whitespace-pre-wrap leading-[1.45] text-foreground">
                      {m.body}
                    </div>
                  </div>
                ) : (
                  <div
                    className={cn(
                      'group/bubble inline-flex items-start gap-1.5 max-w-[68%]',
                      m.direction === 'inbound' ? 'self-start mr-auto' : 'self-end ml-auto flex-row-reverse',
                    )}
                  >
                  {/* Wagner 2026-05-27 — botão capturar feedback (ADR UI-0016).
                      Hover-revealed em INBOUND quando body presente. */}
                  {m.direction === 'inbound' && (m.body || '').trim().length > 0 && (
                    <button
                      type="button"
                      onClick={() => openCaptureFeedback(m)}
                      className="opacity-0 group-hover/bubble:opacity-100 transition-opacity mt-1 inline-flex items-center justify-center h-6 w-6 rounded-md border border-border bg-card hover:bg-[var(--cw-accent-soft)] hover:border-[var(--cw-accent)] text-muted-foreground hover:text-[var(--cw-accent)] shrink-0"
                      title="Capturar feedback desta mensagem (Voice of Customer)"
                      aria-label="Capturar feedback"
                      data-testid="capture-feedback-btn"
                    >
                      <ClipboardCheck size={12} aria-hidden />
                    </button>
                  )}
                  <div
                    className={cn(
                      // Tokens Cowork canon (inbox-page.css §498): max-w 75%, padding 7px 11px, radius 10px, font 12.5px, line-height 1.45
                      'px-[11px] py-[7px] rounded-[10px] text-[12.5px] leading-[1.45] whitespace-pre-wrap break-words flex flex-col flex-1 min-w-0',
                      m.direction === 'inbound'
                        ? 'bg-card border border-border rounded-bl-[3px]'
                        : 'rounded-br-[3px]',
                    )}
                    style={
                      m.direction === 'outbound'
                        ? {
                            // Cowork .om-bub.me: oklch verde-pastel WA + texto verde-escuro
                            background: 'oklch(0.85 0.10 145)',
                            color: 'oklch(0.18 0.10 145)',
                          }
                        : undefined
                    }
                    data-testid={`caixa-unif-msg-${m.id}`}
                  >
                    {m.direction === 'outbound' && m.sender_user_name && (
                      <small
                        className="text-[9.5px] font-semibold mb-0.5"
                        style={{ color: 'oklch(0.35 0.10 145)' }}
                      >
                        {m.sender_user_name}
                      </small>
                    )}
                    {/* M6 fix 2026-05-28 — renderiza thumb/player quando media_url presente.
                        Antes UI mostrava body literal "[imagem]"/"[áudio]" pq backend
                        msgToUiArray não enviava media_url + frontend não checava. */}
                    {m.media_url && m.type === 'image' && (
                      // Polish V2 §4 — lightbox in-app em vez de aba nova.
                      // O <button> dá teclado/foco nativos ao "ampliar" (a11y).
                      <button
                        type="button"
                        onClick={() => setLightboxIndex(imageMessages.findIndex(im => im.id === m.id))}
                        aria-label={`Ampliar ${m.media_filename || 'imagem'}`}
                        className="block mb-1 rounded-md"
                      >
                        <img
                          src={m.media_thumbnail_url || m.media_url}
                          alt={m.media_filename || 'imagem'}
                          className="rounded-md max-w-full max-h-64 cursor-pointer object-cover"
                          loading="lazy"
                        />
                      </button>
                    )}
                    {m.media_url && m.type === 'video' && (
                      <video
                        src={m.media_url}
                        controls
                        preload="metadata"
                        className="rounded-md max-w-full max-h-64 mb-1"
                      />
                    )}
                    {m.media_url && m.type === 'audio' && (
                      <audio src={m.media_url} controls preload="metadata" className="max-w-full mb-1" />
                    )}
                    {m.media_url && (m.type === 'document' || m.type === 'pdf') && (
                      <a
                        href={m.media_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-2 px-2 py-1 rounded border bg-card hover:bg-muted/50 text-xs mb-1"
                      >
                        📄 {m.media_filename || 'documento'}
                        {m.media_size_bytes && (
                          <span className="text-muted-foreground text-[10px]">
                            ({(m.media_size_bytes / 1024).toFixed(0)} KB)
                          </span>
                        )}
                      </a>
                    )}
                    {m.subject && <b data-testid="assunto-do-email">{m.subject}</b>}
                    {/* Body texto (caption ou só texto) */}
                    {(m.body && m.body !== '[imagem]' && m.body !== '[vídeo]' && m.body !== '[áudio]' && m.body !== '[documento]') && (
                      <span>{m.body}</span>
                    )}
                    {!m.media_url && !m.body && (
                      <em className="text-muted-foreground">[mídia]</em>
                    )}
                    <small className="text-[9.5px] opacity-60 mt-[3px] font-mono inline-flex items-center gap-1 self-start">
                      {new Date(m.created_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}
                      {m.direction === 'outbound' && (
                        m.status === 'read' ? (
                          // azul-tick WA — oklch fixo (passa R1, sem família -NNN);
                          // fica sobre a bolha verde-WA que não flipa, legível nos 2 temas.
                          <CheckCheck size={10} style={{ color: 'oklch(0.55 0.18 250)' }} aria-label="Lida" />
                        ) : m.status === 'delivered' ? (
                          <CheckCheck size={10} aria-label="Entregue" />
                        ) : m.status === 'sent' ? (
                          <Check size={10} aria-label="Enviada" />
                        ) : null
                      )}
                    </small>
                  </div>
                  </div>
                )}
                {m.direction === 'outbound' && m.status === 'failed' && !m.is_internal_note && (
                  <div className="ml-auto mt-0.5 flex items-center gap-2 text-[11px] text-destructive" role="alert" data-testid={`caixa-unif-falhou-${m.id}`}>
                    <span title={m.failed_reason ?? undefined}>Não saiu: o cliente não recebeu.</span>
                    {m.type === 'text' && !isBlocked && !isPreview && (
                      <button type="button" onClick={() => reenviar(m.id)} disabled={reenviando !== null} className="font-medium underline disabled:opacity-45">{reenviando === m.id ? 'Enviando…' : 'Mandar de novo'}</button>
                    )}
                  </div>
                )}
                {!m.is_internal_note && (
                  <MsgComments
                    side={m.direction}
                    comments={msgComments.forMsg(m.id)}
                    onAdd={(t) => msgComments.add(m.id, t)}
                    onRemove={(idx) => msgComments.remove(m.id, idx)}
                  />
                )}
              </Stack>
            );
          })
        )}
      </div>

      {/* Wagner 2026-05-27 — Voice of Customer in-app capture (ADR UI-0016).
          Sheet 760px abre ao clicar botão "📋" em bubble inbound. */}
      <CaptureFeedbackSheet
        open={feedbackSheetOpen}
        onOpenChange={setFeedbackSheetOpen}
        input={feedbackInput}
      />

      {/* Polish V2 §4 — lightbox in-app (MediaFullscreenModal reusado US-WA-072) */}
      {lightboxIndex !== null && imageMessages.length > 0 && (
        <MediaFullscreenModal
          urls={imageMessages.map(m => m.media_url!)}
          filenames={imageMessages.map(m => m.media_filename ?? null)}
          currentIndex={Math.max(0, lightboxIndex)}
          onClose={() => setLightboxIndex(null)}
        />
      )}

      {digitando.length > 0 && (
        <p className="px-4 pb-1 text-[11.5px] font-medium text-warning-fg" role="status" data-testid="caixa-unif-digitando">
          {digitando.join(' e ')} {digitando.length === 1 ? 'está' : 'estão'} respondendo agora.
        </p>
      )}

      {/* Composer */}
      <ComposerV4
        conversationId={thread.id}
        isPreview={isPreview}
        isBlocked={isBlocked}
        channelShort={channel?.short ?? thread.channel_label ?? 'Canal'}
        channelLabel={thread.channel_label ?? ''}
        channelType={thread.channel_type}
        templates={templates}
        contactName={thread.contact_name}
        contactPhone={telefone}
        ligados={ligados}
      />
    </div>
  );
}
