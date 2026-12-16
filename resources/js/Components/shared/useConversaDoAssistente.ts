// @memcofre
//   componente: useConversaDoAssistente (onda A — um painel do assistente em toda tela)
//   nota: fala com o chat da Jana que JÁ existe (Modules/Jana/Http/routes.php), sem rota nova:
//         - cria a conversa com POST /ia/conversas (o controller responde redirect pra
//           /ia/conversas/{id}; o fetch segue o redirect e o id sai de `resp.url`);
//         - manda a pergunta em POST /ia/conversas/{id}/mensagens/stream (SSE linha-a-linha,
//           o mesmo protocolo que Pages/Jana/_components/AssistantUiChat.tsx consome).
//         O AppShellV2 NÃO é layout persistente (cada página o monta de novo), então a conversa
//         (id + mensagens) mora no sessionStorage, com chave por usuário e empresa: trocar de
//         página não perde a conversa, e trocar de empresa/usuário não reaproveita a de outro.

import { useCallback, useEffect, useRef, useState } from 'react';

export type PapelDaMensagem = 'usuario' | 'assistente';

export interface MensagemDoPainel {
  id: string;
  papel: PapelDaMensagem;
  texto: string;
  /** Resposta que falhou ou veio pela metade — o painel mostra em tom de aviso. */
  falhou?: boolean;
}

interface EstadoGuardado {
  conversaId: number | null;
  mensagens: MensagemDoPainel[];
}

/** Estado em memória: lembra de qual chave do sessionStorage ele veio. */
interface EstadoDoPainel extends EstadoGuardado {
  chave: string;
}

/** Limite do backend (SendChatMessageRequest: max:5000). */
export const LIMITE_DA_PERGUNTA = 5000;
/** Quantas mensagens o sessionStorage guarda (as mais recentes). */
const MAX_GUARDADAS = 60;

const MSG_SEM_ACESSO = 'Seu usuário não tem acesso ao assistente.';
const MSG_MUITAS = 'Muitas perguntas agora; espere um minuto.';
const MSG_SESSAO = 'Sua sessão expirou. Recarregue a página e tente de novo.';
const MSG_SEM_CONEXAO = 'Sem conexão. Tente de novo.';
const MSG_FALHOU = 'Não foi possível responder agora. Tente de novo.';

/** Erro com texto já pronto pra mostrar ao usuário. */
class ErroDoPainel extends Error {
  constructor(
    message: string,
    /** Conversa não serve mais (de outro usuário/empresa, ou apagada): criar outra e tentar de novo. */
    readonly conversaInvalida = false,
  ) {
    super(message);
  }
}

function lerCsrf(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function novoId(): string {
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`;
}

function erroPorStatus(status: number): ErroDoPainel {
  if (status === 403) return new ErroDoPainel(MSG_SEM_ACESSO);
  if (status === 429) return new ErroDoPainel(MSG_MUITAS);
  if (status === 419 || status === 401) return new ErroDoPainel(MSG_SESSAO);
  return new ErroDoPainel(MSG_FALHOU);
}

function lerGuardado(chave: string): EstadoGuardado {
  const vazio: EstadoGuardado = { conversaId: null, mensagens: [] };
  if (typeof window === 'undefined') return vazio;
  try {
    const bruto = window.sessionStorage.getItem(chave);
    if (!bruto) return vazio;
    const dado = JSON.parse(bruto) as Partial<EstadoGuardado>;
    const conversaId = typeof dado.conversaId === 'number' && dado.conversaId > 0 ? dado.conversaId : null;
    const mensagens = Array.isArray(dado.mensagens)
      ? dado.mensagens.filter(
          (m): m is MensagemDoPainel =>
            !!m && typeof m.id === 'string' && typeof m.texto === 'string' && (m.papel === 'usuario' || m.papel === 'assistente'),
        )
      : [];
    return { conversaId, mensagens };
  } catch {
    return vazio;
  }
}

function guardar(chave: string, estado: EstadoGuardado): void {
  try {
    window.sessionStorage.setItem(
      chave,
      JSON.stringify({ conversaId: estado.conversaId, mensagens: estado.mensagens.slice(-MAX_GUARDADAS) }),
    );
  } catch {
    /* storage cheio ou bloqueado: a conversa só não sobrevive à troca de página */
  }
}

/**
 * POST /ia/conversas → 302 pra /ia/conversas/{id}. O fetch segue o redirect; o id vem da URL final.
 * Sem cabeçalho X-Inertia de propósito: a resposta final é HTML e só a URL interessa.
 */
async function criarConversa(primeiraPergunta: string, sinal: AbortSignal): Promise<number> {
  const titulo = primeiraPergunta.replace(/\s+/g, ' ').trim().slice(0, 60) || 'Nova conversa';
  const resp = await fetch('/ia/conversas', {
    method: 'POST',
    credentials: 'same-origin',
    signal: sinal,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'text/html',
      'X-CSRF-TOKEN': lerCsrf(),
    },
    body: JSON.stringify({ titulo }),
  });
  if (!resp.ok) throw erroPorStatus(resp.status);
  const achado = /\/ia\/conversas\/(\d+)(?:[/?#]|$)/.exec(resp.url);
  if (!achado) {
    // Redirect pra outro lugar (ex.: tela de login) = sessão caiu.
    throw new ErroDoPainel(MSG_SESSAO);
  }
  return Number(achado[1]);
}

/**
 * POST /ia/conversas/{id}/mensagens/stream — eventos `data: {json}\n\n`:
 * start · chunk{content} · end · error{message}.
 */
async function perguntarEmStream(
  conversaId: number,
  pergunta: string,
  sinal: AbortSignal,
  aoReceber: (pedaco: string) => void,
): Promise<void> {
  const resp = await fetch(`/ia/conversas/${conversaId}/mensagens/stream`, {
    method: 'POST',
    credentials: 'same-origin',
    signal: sinal,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'text/event-stream',
      'X-CSRF-TOKEN': lerCsrf(),
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify({ content: pergunta }),
  });
  if (resp.status === 404 || resp.status === 403) {
    // 404: conversa de outra empresa (escopo global) ou apagada. 403: conversa de outro usuário.
    // Em ambos, o caller cria uma conversa nova e tenta UMA vez; se a criação também der 403,
    // aí sim é falta de acesso ao assistente.
    throw new ErroDoPainel(resp.status === 404 ? MSG_FALHOU : MSG_SEM_ACESSO, true);
  }
  if (!resp.ok) throw erroPorStatus(resp.status);
  const tipo = resp.headers.get('Content-Type') ?? '';
  if (!resp.body || !tipo.includes('text/event-stream')) {
    // Validação recusada vira redirect HTML (o pedido aceita só event-stream), ou a sessão caiu.
    throw new ErroDoPainel(resp.redirected ? MSG_SESSAO : MSG_FALHOU);
  }

  const leitor = resp.body.getReader();
  const decodificador = new TextDecoder();
  let buffer = '';
  let terminou = false;
  let falha: string | null = null;

  while (true) {
    const { done, value } = await leitor.read();
    if (done) break;
    buffer += decodificador.decode(value, { stream: true });
    let fim: number;
    while ((fim = buffer.indexOf('\n\n')) !== -1) {
      const linha = buffer.slice(0, fim).trim();
      buffer = buffer.slice(fim + 2);
      if (!linha.startsWith('data:')) continue;
      try {
        const evento = JSON.parse(linha.replace(/^data:\s*/, '')) as { type?: string; content?: unknown; message?: unknown };
        if (evento.type === 'chunk' && typeof evento.content === 'string') {
          aoReceber(evento.content);
        } else if (evento.type === 'end') {
          terminou = true;
        } else if (evento.type === 'error') {
          falha = typeof evento.message === 'string' && evento.message !== '' ? evento.message : MSG_FALHOU;
        }
      } catch {
        // pedaço de JSON incompleto: ignora, como o chat da Jana
      }
    }
  }
  if (falha !== null) throw new ErroDoPainel(falha);
  if (!terminou) throw new ErroDoPainel(MSG_FALHOU);
}

/**
 * Estado da conversa do painel do assistente.
 *
 * @param escopo identifica usuário + empresa (ex.: "12:3"); muda a chave do sessionStorage.
 */
export function useConversaDoAssistente(escopo: string) {
  const chave = `oi.assistente.v1:${escopo}`;
  const [estado, setEstado] = useState<EstadoDoPainel>(() => ({ chave, ...lerGuardado(chave) }));
  const [pensando, setPensando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const abortRef = useRef<AbortController | null>(null);
  const estadoRef = useRef(estado);
  estadoRef.current = estado;

  // Escopo mudou (troca de empresa/usuário sem recarregar): carrega a conversa daquele escopo.
  useEffect(() => {
    if (estadoRef.current.chave === chave) return;
    abortRef.current?.abort();
    setEstado({ chave, ...lerGuardado(chave) });
    setErro(null);
    setPensando(false);
  }, [chave]);

  // Grava sempre na chave de onde o estado veio — nunca a conversa de um escopo na chave de outro.
  useEffect(() => {
    guardar(estado.chave, estado);
  }, [estado]);

  // Saiu da página (o shell desmonta a cada navegação): corta o stream. O backend guarda a parte
  // já respondida, e o que chegou até aqui já está no sessionStorage.
  useEffect(() => () => abortRef.current?.abort(), []);

  const enviar = useCallback(async (textoBruto: string) => {
    const pergunta = textoBruto.trim();
    if (pergunta === '' || pensando) return;
    if (pergunta.length > LIMITE_DA_PERGUNTA) {
      setErro(`Pergunta muito longa (máximo ${LIMITE_DA_PERGUNTA} caracteres).`);
      return;
    }

    const idPergunta = novoId();
    const idResposta = novoId();
    setErro(null);
    setPensando(true);
    setEstado((e) => ({
      ...e,
      mensagens: [...e.mensagens, { id: idPergunta, papel: 'usuario', texto: pergunta }],
    }));

    abortRef.current?.abort();
    const ctrl = new AbortController();
    abortRef.current = ctrl;

    const aoReceber = (pedaco: string) => {
      setEstado((e) => {
        const existe = e.mensagens.some((m) => m.id === idResposta);
        return {
          ...e,
          mensagens: existe
            ? e.mensagens.map((m) => (m.id === idResposta ? { ...m, texto: m.texto + pedaco } : m))
            : [...e.mensagens, { id: idResposta, papel: 'assistente', texto: pedaco }],
        };
      });
    };

    const tentar = async (conversaId: number | null): Promise<void> => {
      const id = conversaId ?? (await criarConversa(pergunta, ctrl.signal));
      if (id !== conversaId) setEstado((e) => ({ ...e, conversaId: id }));
      await perguntarEmStream(id, pergunta, ctrl.signal, aoReceber);
    };

    try {
      const atual = estadoRef.current.conversaId;
      try {
        await tentar(atual);
      } catch (e) {
        // Conversa guardada não vale mais: cria outra e tenta uma vez só.
        if (e instanceof ErroDoPainel && e.conversaInvalida && atual !== null) {
          setEstado((s) => ({ ...s, conversaId: null }));
          await tentar(null);
        } else {
          throw e;
        }
      }
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') return;
      const texto = e instanceof ErroDoPainel ? e.message : MSG_SEM_CONEXAO;
      setErro(texto);
      // Resposta que veio pela metade fica, marcada como incompleta.
      setEstado((s) => ({
        ...s,
        mensagens: s.mensagens.map((m) => (m.id === idResposta ? { ...m, falhou: true } : m)),
      }));
    } finally {
      if (abortRef.current === ctrl) {
        abortRef.current = null;
        setPensando(false);
      }
    }
  }, [pensando]);

  const novaConversa = useCallback(() => {
    abortRef.current?.abort();
    abortRef.current = null;
    setPensando(false);
    setErro(null);
    setEstado((e) => ({ chave: e.chave, conversaId: null, mensagens: [] }));
  }, []);

  return {
    conversaId: estado.conversaId,
    mensagens: estado.mensagens,
    pensando,
    erro,
    enviar,
    novaConversa,
  };
}
