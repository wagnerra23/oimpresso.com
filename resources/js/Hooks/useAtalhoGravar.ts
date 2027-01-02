import { useEffect } from 'react';
import { toast } from 'sonner';

/**
 * Ctrl+Enter / ⌘+Enter grava, como o botão. Com janela aberta a tecla é da janela.
 * Sem lista de dependências de propósito: a gravação lê a tela do último render, e não a de quando o atalho ligou.
 * Na captura: com o foco numa lista ou numa caixa de marcar, o Enter era dela, e a venda não gravava.
 */
export function useAtalhoGravar(gravar: () => void, ativo = true) {
  useEffect(() => {
    if (!ativo) return;
    const aoTeclar = (e: KeyboardEvent) => {
      if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey) || e.repeat) return;
      if (document.querySelector('[role="dialog"], [role="alertdialog"]')) return;
      e.preventDefault();
      e.stopPropagation();
      // Cliente digitado e não escolhido: gravaria no cliente de antes, sem dizer.
      const busca = document.querySelector<HTMLInputElement>('[data-sem-escolha]');
      if (busca) {
        busca.focus();
        toast.warning('Escolha o cliente na lista ou apague o que digitou. Nada foi gravado.', { id: 'cliente-sem-escolha' });
        return;
      }
      gravar();
    };
    window.addEventListener('keydown', aoTeclar, true);
    return () => window.removeEventListener('keydown', aoTeclar, true);
  });
}
