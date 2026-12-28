import { useCallback, useEffect, useRef, useState } from 'react';
import { pedir } from '../recursos/api';

/** Lê uma rota GET. `url` nula = não lê. Só vale a última leitura pedida. */
export function useLeitura<T>(url: string | null): { dados: T | null; erro: string | null; reler: () => void } {
  const [dados, setDados] = useState<T | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const pedido = useRef(0);
  const abandonar = useCallback(() => { pedido.current++; }, []);
  const reler = useCallback(() => {
    if (url === null) return;
    const meu = ++pedido.current;
    setErro(null);
    pedir<T>(url).then((r) => { if (meu === pedido.current) setDados(r); })
      .catch((e) => { if (meu === pedido.current) setErro(e instanceof Error ? e.message : 'Não foi possível carregar.'); });
  }, [url]);
  useEffect(() => { setDados(null); reler(); return abandonar; }, [reler, abandonar]);
  return { dados, erro, reler };
}
