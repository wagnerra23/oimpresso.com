import { useEffect } from 'react';

/**
 * Ctrl+Enter / ⌘+Enter grava, como o botão. Com janela aberta a tecla é da janela.
 * Sem lista de dependências de propósito: a gravação lê a tela do último render, e não a de quando o atalho ligou.
 */
export function useAtalhoGravar(gravar: () => void, ativo = true) {
  useEffect(() => {
    if (!ativo) return;
    const aoTeclar = (e: KeyboardEvent) => {
      if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey) || e.repeat || e.defaultPrevented) return;
      if (document.querySelector('[role="dialog"], [role="alertdialog"]')) return;
      e.preventDefault();
      gravar();
    };
    window.addEventListener('keydown', aoTeclar);
    return () => window.removeEventListener('keydown', aoTeclar);
  });
}
