import { useSyncExternalStore } from 'react';

const tela = (px: number) => (typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia(`(max-width: ${px - 1}px)`) : null);

/** `true` quando a janela é mais estreita que `px` (padrão: abaixo de 768, onde uma tabela larga vira cartão). Sem matchMedia vale a tela larga. */
export function useTelaEstreita(px = 768): boolean {
  return useSyncExternalStore(
    (avisar) => {
      const t = tela(px);
      t?.addEventListener?.('change', avisar);
      return () => t?.removeEventListener?.('change', avisar);
    },
    () => tela(px)?.matches ?? false,
    () => false,
  );
}
