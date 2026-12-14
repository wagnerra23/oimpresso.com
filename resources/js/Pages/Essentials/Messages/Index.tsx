// @docvault
//   tela: /essentials/messages
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/MessagesIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { MessageCircle, Send, Trash2 } from 'lucide-react';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { PageHeader } from '@/Components/PageHeader';
import { Inline } from '@/Components/layout';
import { Card, CardContent } from '@/Components/ui/card';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

interface Message {
  id: number;
  user_id: number;
  message: string;
  location_id: number | null;
  sender_name: string;
  created_at: string | null;
  created_at_human: string | null;
}

interface LocationOption { id: number; label: string; }

interface Props {
  // messages e locations vêm via Inertia::defer — undefined no first render
  messages?: Message[];
  locations?: LocationOption[];
  can: { view: boolean; create: boolean };
  refreshInterval: number;
  me: number;
}

function initials(name: string): string {
  if (!name || name === '—') return '?';
  const parts = name.trim().split(/\s+/);
  const a = parts[0]?.[0] ?? '';
  const b = parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? '') : '';
  return (a + b).toUpperCase();
}

export default function MessagesIndex({
  messages: initialMessages,
  locations,
  can,
  refreshInterval,
  me,
}: Props) {
  const [messages, setMessages] = useState<Message[]>(initialMessages ?? []);
  const [deleteTarget, setDeleteTarget] = useState<Message | null>(null);
  const [filtroLocal, setFiltroLocal] = useState('ALL');
  const scrollRef = useRef<HTMLDivElement | null>(null);
  // Falhas seguidas da atualização automática. Antes o erro era engolido e o mural parecia
  // só "parado"; agora a tela diz que perdeu a conexão e oferece tentar de novo.
  const [falhas, setFalhas] = useState(0);
  const [tentarAgora, setTentarAgora] = useState(0);
  const tentativaFeita = useRef(0);

  // TODO inertia-v3: revisar timing reset (agora so no onFinish)
  const form = useForm<{ message: string; location_id: number | null }>({
    message: '',
    location_id: null,
  });

  const locationName = useMemo(() => {
    const map: Record<number, string> = {};
    (locations ?? []).forEach((l) => (map[l.id] = l.label));
    return map;
  }, [locations]);

  // Filtro de localidade do CABEÇALHO (essenciais-page.jsx:585-587). Atenção à inversão
  // semântica: o `Select` do compositor define a localidade da mensagem a ENVIAR; este
  // recorta o mural. Mesmo controle, propósitos opostos — são dois, não um.
  // Client-side porque o mural já chega inteiro (não é paginado).
  const visiveis = useMemo(
    () => (filtroLocal === 'ALL' ? messages : messages.filter((m) => String(m.location_id) === filtroLocal)),
    [messages, filtroLocal],
  );

  // Auto-scroll pra última mensagem em cada update
  useEffect(() => {
    const el = scrollRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [messages.length]);

  // Polling de novas mensagens (intervalo vindo do backend)
  useEffect(() => {
    if (!can.view && !can.create) return;
    const intervalMs = Math.max(5, refreshInterval) * 1000;

    const fetchNew = async () => {
      const last = messages[messages.length - 1]?.created_at ?? '';
      try {
        const res = await fetch(
          `/essentials/get-new-messages?last_chat_time=${encodeURIComponent(last)}`,
          { headers: { Accept: 'application/json' }, credentials: 'same-origin' }
        );
        if (!res.ok) {
          setFalhas((n) => n + 1);
          return;
        }
        const data = await res.json();
        setFalhas(0);
        if (Array.isArray(data?.messages) && data.messages.length > 0) {
          setMessages((prev) => {
            const existingIds = new Set(prev.map((m) => m.id));
            const appended = (data.messages as Message[]).filter((m) => !existingIds.has(m.id));
            return appended.length > 0 ? [...prev, ...appended] : prev;
          });
        }
      } catch {
        setFalhas((n) => n + 1);
      }
    };

    // Aba em segundo plano não consulta o servidor E não mantém relógio armado (Page
    // Visibility): o intervalo só existe com a aba visível. Ao voltar, busca na hora e rearma.
    // (Centrifugo ficou de fora: não há canal por business do Essentials nem publicação no
    // envio — o cliente/token do repo é do Whatsapp. Onda F-backend 2026-12-14.)
    let id: ReturnType<typeof setInterval> | null = null;
    const armar = () => {
      if (id === null) id = setInterval(() => void fetchNew(), intervalMs);
    };
    const desarmar = () => {
      if (id !== null) {
        clearInterval(id);
        id = null;
      }
    };
    const aoMudarVisibilidade = () => {
      if (document.visibilityState === 'visible') {
        void fetchNew();
        armar();
      } else {
        desarmar();
      }
    };
    if (tentarAgora !== tentativaFeita.current) {
      tentativaFeita.current = tentarAgora;
      void fetchNew();
    }
    if (document.visibilityState === 'visible') armar();
    document.addEventListener('visibilitychange', aoMudarVisibilidade);
    return () => {
      desarmar();
      document.removeEventListener('visibilitychange', aoMudarVisibilidade);
    };
  }, [messages, refreshInterval, can.view, can.create, tentarAgora]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!form.data.message.trim()) return;
    form.post('/essentials/messages', {
      preserveScroll: true,
      onSuccess: (page) => {
        // Backend faz redirect pra index e re-renderiza — pegamos props novos
        const newMessages = (page.props as { messages?: Message[] }).messages;
        if (newMessages) setMessages(newMessages);
        form.reset('message');
        toast.success('Mensagem enviada.');
      },
      // O texto fica no campo: dá para corrigir e reenviar sem redigitar.
      onError: () => toast.error('A mensagem não foi enviada. O texto continua no campo — tente de novo.'),
    });
  };

  const confirmDelete = () => {
    if (!deleteTarget) return;
    fetch(`/essentials/messages/${deleteTarget.id}`, {
      method: 'DELETE',
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
      },
      credentials: 'same-origin',
    })
      .then((res) => {
        if (res.ok || res.status === 302 || res.status === 409) {
          setMessages((prev) => prev.filter((m) => m.id !== deleteTarget.id));
          toast.success('Mensagem removida.');
        } else {
          toast.error('Falha ao remover.');
        }
      })
      .catch(() => toast.error('Falha ao remover.'))
      .finally(() => setDeleteTarget(null));
  };

  return (
    <>
      <div className="mx-auto max-w-4xl space-y-4 p-6">
        {/* h1 da página no PageHeader canon (antes o título era um CardTitle e a tela não tinha h1). */}
        <div data-contract="cabecalho-filtro">
          <PageHeader
            leading={<MessageCircle size={18} aria-hidden />}
            title="Mensagens"
            subtitle="Mural interno do negócio: uma mensagem por vez, com a localidade a que se refere. Sem conversa em grupo, sem mensagem privada."
            actions={
              can.view && (locations ?? []).length > 0 ? (
                <Select value={filtroLocal} onValueChange={setFiltroLocal}>
                  <SelectTrigger className="w-52" aria-label="Filtrar o mural por localidade">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ALL">Todas as localidades</SelectItem>
                    {(locations ?? []).map((l) => (
                      <SelectItem key={l.id} value={String(l.id)}>{l.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : undefined
            }
          />
        </div>
        <Card className="flex flex-col h-[calc(100vh-16rem)] min-h-96">

          {falhas >= 2 && (
            <div role="alert" className="border-b border-border bg-muted/60 px-4 py-2 text-sm">
              <Inline gap={2} align="center" justify="between" wrap>
                <span>Sem conexão com o mural — mensagens novas podem não aparecer. Tentando de novo sozinho.</span>
                <Button type="button" size="sm" variant="outline" onClick={() => setTentarAgora((n) => n + 1)}>
                  Tentar agora
                </Button>
              </Inline>
            </div>
          )}

          <CardContent className="flex-1 overflow-y-auto p-4" ref={scrollRef} aria-live="polite" aria-label="Mural de mensagens">
            {!can.view ? (
              <div className="py-8 text-center text-sm text-muted-foreground">
                Você não tem permissão para ver o mural. Peça a quem administra o RH para liberar
                a permissão de mensagens no seu perfil.
              </div>
            ) : visiveis.length === 0 ? (
              <div className="py-12 text-center text-sm text-muted-foreground" data-contract="vazio">
                {messages.length === 0
                  ? 'Ainda não há mensagens. Seja o primeiro a escrever.'
                  : 'Nenhuma mensagem desta localidade. Escolha "Todas as localidades" pra ver o mural inteiro.'}
              </div>
            ) : (
              <ul className="space-y-3">
                {visiveis.map((m) => {
                  const mine = m.user_id === me;
                  return (
                    <li key={m.id} className={`flex gap-2 items-start ${mine ? 'flex-row-reverse' : ''}`}>
                      <div className={`flex-shrink-0 size-9 rounded-full flex items-center justify-center text-xs font-semibold ${mine ? 'bg-primary text-primary-foreground' : 'bg-accent text-accent-foreground'}`}>
                        {initials(m.sender_name)}
                      </div>
                      <div className={`flex-1 max-w-md ${mine ? 'text-right' : ''}`}>
                        <div className="text-xs text-muted-foreground mb-1">
                          <strong>{mine ? 'Você' : m.sender_name}</strong>
                          {m.location_id && locationName[m.location_id] && (
                            <span className="ml-2 text-[10px] px-1.5 py-0.5 rounded bg-muted">
                              {locationName[m.location_id]}
                            </span>
                          )}
                          <span className="ml-2">{m.created_at_human}</span>
                          {mine && (
                            <Button
                              type="button"
                              size="icon-xs"
                              variant="ghost"
                              onClick={() => setDeleteTarget(m)}
                              className="ml-1 text-destructive/80 hover:text-destructive"
                              title="Remover"
                              aria-label="Remover minha mensagem"
                            >
                              <Trash2 size={12} aria-hidden />
                            </Button>
                          )}
                        </div>
                        <div
                          className={`inline-block px-3 py-2 rounded-lg text-sm max-w-full break-words whitespace-pre-wrap ${
                            mine ? 'bg-primary text-primary-foreground' : 'bg-muted'
                          }`}
                        >
                          {/* Segurança: render como TEXTO (React escapa) — NUNCA dangerouslySetInnerHTML
                              com conteúdo de usuário (era stored-XSS). <br> legado vira quebra de linha. */}
                          {m.message.replace(/<br\s*\/?>/gi, '\n')}
                        </div>
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </CardContent>

          {can.create && (
            <div className="border-t border-border p-3">
              <form onSubmit={submit} className="flex gap-2 items-end">
                <div className="flex-1">
                  <Textarea
                    rows={2}
                    value={form.data.message}
                    onChange={(e) => form.setData('message', e.target.value)}
                    placeholder="Escreva uma mensagem"
                    aria-label="Nova mensagem"
                    aria-describedby="msg-dica"
                    required
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        submit(e as unknown as FormEvent);
                      }
                    }}
                  />
                  {form.errors.message ? (
                    <p id="msg-dica" role="alert" className="text-xs text-destructive mt-1">{form.errors.message}</p>
                  ) : (
                    <p id="msg-dica" className="mt-1 text-xs text-muted-foreground">Enter envia · Shift+Enter quebra a linha</p>
                  )}
                </div>
                {(locations ?? []).length > 0 && (
                  <Select
                    value={form.data.location_id ? String(form.data.location_id) : 'ALL'}
                    onValueChange={(v) =>
                      form.setData('location_id', v === 'ALL' ? null : Number(v))
                    }
                  >
                    <SelectTrigger className="w-40" aria-label="Localidade da mensagem">
                      <SelectValue placeholder="Todas as lojas" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="ALL">Todas as lojas</SelectItem>
                      {(locations ?? []).map((l) => (
                        <SelectItem key={l.id} value={String(l.id)}>{l.label}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
                <Button type="submit" disabled={form.processing || !form.data.message.trim()} className="gap-1.5">
                  <Send size={14} aria-hidden /> {form.processing ? 'Enviando…' : 'Enviar'}
                </Button>
              </form>
            </div>
          )}
        </Card>
      </div>

      <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Remover mensagem?</AlertDialogTitle>
            <AlertDialogDescription>Essa ação não pode ser desfeita.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={confirmDelete}
              className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
            >
              Remover
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

MessagesIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Mensagens" breadcrumbItems={[{ label: 'Essentials' }, { label: 'Mensagens' }]}>
    {page}
  </AppShellV2>
);
