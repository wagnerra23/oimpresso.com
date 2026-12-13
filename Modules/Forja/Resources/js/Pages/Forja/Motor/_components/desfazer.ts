// O que as telas do computador e do celular dividem na janela de desfazer (onda B).
//
// A contagem é só no navegador: o servidor manda até quando dá para desfazer (`ate`, ISO 8601)
// e não é consultado de novo. O servidor confere a janela outra vez no pedido de desfazer.

import { useEffect, useState } from 'react';

/** Segundos que faltam até `ate` (nunca negativo). */
export function falta(ate: string, agora: number): number {
  return Math.max(0, Math.floor((new Date(ate).getTime() - agora) / 1000));
}

/** "4:07": minutos e segundos que faltam. */
export function relogio(segundos: number): string {
  const m = Math.floor(segundos / 60);
  const s = segundos % 60;
  return `${m}:${String(s).padStart(2, '0')}`;
}

const HORA = new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' });

/** "14:35": a hora de Brasília em que a janela fecha, como na frase que o servidor devolve. */
export function horaDe(ate: string): string {
  return HORA.format(new Date(ate));
}

/** Agora, em milissegundos, atualizado a cada segundo enquanto `ligado` (sem pedido ao servidor). */
export function useAgora(ligado: boolean): number {
  const [agora, setAgora] = useState(() => Date.now());
  useEffect(() => {
    if (!ligado) return;
    const id = window.setInterval(() => setAgora(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, [ligado]);
  return agora;
}
