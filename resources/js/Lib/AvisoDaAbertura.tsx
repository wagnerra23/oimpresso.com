import { useEffect } from 'react';
import { showFlashToast, type PaginaComFlash } from '@/Lib/flashToast';

/**
 * O aviso que já vem na primeira página: endereço digitado, F5 ou redirecionamento de página inteira (UC-SHELL-42).
 * Fica DEPOIS do `<Toaster />`: ele só recebe o que chega depois de montado, e o aviso dado antes se perdia em silêncio.
 */
export function AvisoDaAbertura({ pagina }: { pagina?: PaginaComFlash }): null {
  useEffect(() => { showFlashToast(pagina); }, [pagina]);
  return null;
}
