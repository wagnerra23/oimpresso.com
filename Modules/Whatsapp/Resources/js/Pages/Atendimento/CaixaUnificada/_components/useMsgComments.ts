// useMsgComments — notas internas por-mensagem (port inbox-cur `useMsgComments`).
// localStorage per-user (SEM DB — mesmo anti-hook de useInboxFavs; charter §Anti-hooks:
// "favoritos localStorage SEM DB"). Escopo: { [convId]: { [idDaMensagem]: MsgComment[] } }.
// DB compartilhado entre a equipe = US futura (decisão registrada no charter 2026-06-18).

import { useEffect, useState } from 'react';

export interface MsgComment {
  author: string;
  text: string;
  when: string;
}

// v2: a chave é o id da mensagem. A v1 usava a posição na tela, e o comentário mudava de mensagem quando chegava outra.
const LS_KEY = 'oimpresso.inbox.msgComments.v2';
type Store = Record<string, Record<string, MsgComment[]>>;

export function useMsgComments(convId: number | null) {
  const [store, setStore] = useState<Store>(() => {
    try { return JSON.parse(localStorage.getItem(LS_KEY) || '{}'); } catch { return {}; }
  });
  useEffect(() => {
    try { localStorage.setItem(LS_KEY, JSON.stringify(store)); } catch { /* quota/private mode */ }
  }, [store]);

  const key = convId == null ? null : String(convId);

  const forMsg = (msgId: number): MsgComment[] => (key ? store[key]?.[String(msgId)] ?? [] : []);

  const add = (msgId: number, text: string) => {
    if (!key) return;
    const when = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    setStore(prev => {
      const conv = prev[key] ?? {};
      const list = conv[String(msgId)] ?? [];
      return { ...prev, [key]: { ...conv, [String(msgId)]: [...list, { author: 'você', text, when }] } };
    });
  };

  const remove = (msgId: number, i: number) => {
    if (!key) return;
    setStore(prev => {
      const conv = { ...(prev[key] ?? {}) };
      const list = (conv[String(msgId)] ?? []).filter((_, idx) => idx !== i);
      if (list.length) conv[String(msgId)] = list; else delete conv[String(msgId)];
      return { ...prev, [key]: conv };
    });
  };

  return { forMsg, add, remove };
}
