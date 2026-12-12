// FinCommentsThread — comentários do título na gaveta da Visão Unificada, gravados no servidor.
//
// Lê   `GET  /financeiro/unificado/{id}/comments` (UnificadoController::comments)
// Grava `POST /financeiro/unificado/{id}/comments` { body } (UnificadoController::addComment)
// Os dois só enxergam a empresa do usuário; o autor é quem está logado (o servidor decide).
//
// Antes (Onda 5 R1) os comentários ficavam só no navegador de quem escreveu (localStorage),
// sumiam em outro computador e saíam assinados com o nome de outra pessoa do time. Agora o
// que aparece é o que está gravado, com o nome de quem escreveu. Não há rota de excluir —
// por isso não há botão de excluir.

import { useCallback, useEffect, useState, type KeyboardEvent } from 'react';

export interface FinComment {
  id: number;
  body: string;
  author: string;
  when: string | null;
  when_iso?: string | null;
}

type Estado =
  | { fase: 'carregando' }
  | { fase: 'erro' }
  | { fase: 'ok'; comments: FinComment[] };

function xsrfToken(): string {
  if (typeof document === 'undefined') return '';
  return decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

interface FinCommentsThreadProps {
  tituloId: number;
}

export function FinCommentsThread({ tituloId }: FinCommentsThreadProps) {
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });
  const [text, setText] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erroEnvio, setErroEnvio] = useState<string | null>(null);

  useEffect(() => {
    let cancelado = false;
    setEstado({ fase: 'carregando' });
    setText('');
    setErroEnvio(null);
    (async () => {
      try {
        const resp = await fetch(`/financeiro/unificado/${tituloId}/comments`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
        });
        if (!resp.ok) throw new Error(String(resp.status));
        const data = await resp.json();
        if (cancelado) return;
        setEstado({ fase: 'ok', comments: Array.isArray(data?.comments) ? data.comments : [] });
      } catch {
        if (!cancelado) setEstado({ fase: 'erro' });
      }
    })();
    return () => { cancelado = true; };
  }, [tituloId]);

  const submit = useCallback(async () => {
    const body = text.trim();
    if (!body || enviando) return;
    setEnviando(true);
    setErroEnvio(null);
    try {
      const resp = await fetch(`/financeiro/unificado/${tituloId}/comments`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ body }),
      });
      if (!resp.ok) throw new Error(String(resp.status));
      const data = await resp.json();
      const novo: FinComment | undefined = data?.comment;
      if (novo) {
        // O servidor lista do mais novo para o mais antigo — o novo entra no topo.
        setEstado((prev) => ({ fase: 'ok', comments: [novo, ...(prev.fase === 'ok' ? prev.comments : [])] }));
      }
      setText('');
    } catch {
      setErroEnvio('Não foi possível salvar o comentário. Tente de novo.');
    } finally {
      setEnviando(false);
    }
  }, [text, enviando, tituloId]);

  const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) {
      e.preventDefault();
      void submit();
    }
  };

  const lista = estado.fase === 'ok' ? estado.comments : [];

  return (
    <div className="fin-comments" data-contract="comentarios-titulo">
      <div className="fin-comments-h">
        <h4>Comentários</h4>
        {estado.fase === 'ok' && <small>{lista.length === 0 ? 'nenhum ainda' : lista.length}</small>}
      </div>

      {estado.fase === 'carregando' && (
        <p className="text-[12.5px] text-muted-foreground" role="status">Carregando comentários…</p>
      )}
      {estado.fase === 'erro' && (
        <p className="text-[12.5px] text-muted-foreground" role="alert">
          Não foi possível carregar os comentários agora. Feche e abra o título de novo em instantes.
        </p>
      )}

      {lista.length > 0 && (
        <ul className="fin-comments-list">
          {lista.map((c) => (
            <li key={c.id} className="fin-comment">
              <span className="fin-comment-av" aria-hidden>{(c.author || '?').charAt(0).toUpperCase()}</span>
              <div className="fin-comment-body">
                <header>
                  <b>{c.author}</b>
                  {c.when && <time dateTime={c.when_iso ?? undefined}>{c.when}</time>}
                </header>
                <p>{c.body}</p>
              </div>
            </li>
          ))}
        </ul>
      )}

      {estado.fase !== 'erro' && (
        <div className="fin-comment-new" style={{ display: 'flex', flexDirection: 'column', gap: 6, width: '100%' }}>
          <label htmlFor={`fin-comment-${tituloId}`} className="sr-only">Novo comentário</label>
          <textarea
            id={`fin-comment-${tituloId}`}
            value={text}
            rows={3}
            maxLength={2000}
            onChange={(e) => setText(e.target.value)}
            onKeyDown={onKeyDown}
            placeholder='Ex.: "Conferi o valor com o cliente" · Ctrl+Enter envia'
            style={{ width: '100%', minHeight: 68, resize: 'vertical', boxSizing: 'border-box' }}
            aria-invalid={erroEnvio ? true : undefined}
            aria-describedby={erroEnvio ? `fin-comment-${tituloId}-erro` : undefined}
          />
          {erroEnvio && (
            <p id={`fin-comment-${tituloId}-erro`} role="alert" className="text-[12px] text-destructive">{erroEnvio}</p>
          )}
          <button type="button" onClick={() => void submit()} disabled={!text.trim() || enviando} style={{ alignSelf: 'flex-end' }}>
            {enviando ? 'Salvando…' : 'Comentar'}
          </button>
        </div>
      )}
    </div>
  );
}

export default FinCommentsThread;
