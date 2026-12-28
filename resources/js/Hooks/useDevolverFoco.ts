import { useCallback, useState } from 'react';

/**
 * Devolve o foco a quem abriu a gaveta ou janela, ao fechar (WCAG 2.4.3).
 *
 * O Sheet e o Dialog do DS só fazem isso sozinhos quando são abertos por um `SheetTrigger`/`DialogTrigger`.
 * Montados já abertos (`{aberto && <Gaveta/>}`), o Radix tenta focar um gatilho que não existe e o foco cai
 * no `<body>`. Chame no componente que é montado ao abrir e passe o retorno em `onCloseAutoFocus`.
 */
export function useDevolverFoco() {
  const [anterior] = useState(() => (document.activeElement instanceof HTMLElement ? document.activeElement : null));
  return useCallback((e: Event) => {
    if (!anterior?.isConnected) return;
    e.preventDefault();
    anterior.focus();
  }, [anterior]);
}
