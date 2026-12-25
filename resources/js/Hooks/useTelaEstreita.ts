import { useSyncExternalStore } from 'react';

/** `true` quando a janela é mais estreita que `px` (padrão: abaixo de 768, onde uma tabela larga vira cartão). */
export function useTelaEstreita(px = 768): boolean {
  const consulta = `(max-width: ${px - 1}px)`;
  return useSyncExternalStore(
    (avisar) => {
      const tela = window.matchMedia(consulta);
      tela.addEventListener('change', avisar);
      return () => tela.removeEventListener('change', avisar);
    },
    () => window.matchMedia(consulta).matches,
    () => false,
  );
}
