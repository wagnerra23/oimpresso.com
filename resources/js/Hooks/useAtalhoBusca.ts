import { useEffect, type RefObject } from 'react';

/**
 * Atalho "/" para focar a busca de uma lista — o mesmo gesto do Linear, do GitHub e das
 * listas que já o fazem inline aqui (Comissionados/Index, Financeiro/Cobranca/Index).
 *
 * Ignora a tecla quando o foco já está num campo de texto (senão o "/" não pode ser digitado)
 * e quando há modificador (Ctrl/Cmd+/ é de outros atalhos). Não faz mais nada: navegar, filtrar
 * e limpar continuam sendo da tela.
 */
export function useAtalhoBusca(alvo: RefObject<HTMLInputElement | null>): void {
  useEffect(() => {
    const aoTeclar = (e: KeyboardEvent) => {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
      const el = e.target as HTMLElement | null;
      if (el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable)) return;
      if (!alvo.current) return;
      e.preventDefault();
      alvo.current.focus();
    };
    document.addEventListener('keydown', aoTeclar);
    return () => document.removeEventListener('keydown', aoTeclar);
  }, [alvo]);
}
