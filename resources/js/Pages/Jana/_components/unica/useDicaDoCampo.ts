// A dica dentro do campo da tela única (UC-JUNICA-41 e 57; âncora `jana-unica-page.jsx`, `dica` e `usaDica`).
// Uma por vez, em texto apagado: o Tab, ou o botão ao lado, preenche sem enviar. No celular o botão diz "Usar".

import { useComposer, useComposerRuntime } from '@assistant-ui/react';
import type { KeyboardEvent, MouseEvent } from 'react';

/** A dica de Tudo e da conversa nova. */
export const DICA_DE_TUDO = 'Como está o caixa da semana?';
export const ID_DA_DICA = 'jana-dica-do-campo';

/** A dica que o campo mostra agora (`null` com o campo já preenchido) e quem a usa. */
export function useDicaDoCampo(dica: string | null) {
  const composer = useComposerRuntime();
  const vazio = useComposer((c) => c.text === '');
  const aVista = vazio ? dica : null;

  const usar = (campo: HTMLTextAreaElement | null | undefined) => {
    if (!aVista) return;
    composer.setText(aVista);
    campo?.focus({ preventScroll: true });
  };

  return {
    vazio,
    aVista,
    // Só o Tab puro, com dica à vista. Nos outros casos o Tab segue mudando o foco.
    aoTeclar: (e: KeyboardEvent<HTMLTextAreaElement>) => {
      if (!aVista || e.key !== 'Tab' || e.shiftKey || e.ctrlKey || e.altKey || e.metaKey || e.nativeEvent.isComposing) return;
      e.preventDefault();
      usar(e.currentTarget);
    },
    aoTocar: (e: MouseEvent<HTMLButtonElement>) => usar(e.currentTarget.closest('form')?.querySelector('textarea')),
  };
}
