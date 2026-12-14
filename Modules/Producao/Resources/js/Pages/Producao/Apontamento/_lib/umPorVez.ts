// Onda E (2026-12-14) · UC-PCAPA-04: um apontamento por vez. O estado `ocupado` desabilita os botões que gravam, mas
// dois toques no mesmo quadro de render veem o estado antigo; a trava em ref recusa o segundo envio antes do render.
import { useCallback, useRef, useState } from 'react';

export function useUmPorVez() {
  const trava = useRef(false);
  const [ocupado, setOcupado] = useState(false);
  const umPorVez = useCallback(async <T,>(fn: () => Promise<T>, recusado: T): Promise<T> => {
    if (trava.current) return recusado;
    trava.current = true;
    setOcupado(true);
    try {
      return await fn();
    } finally {
      trava.current = false;
      setOcupado(false);
    }
  }, []);
  return { ocupado, umPorVez };
}
