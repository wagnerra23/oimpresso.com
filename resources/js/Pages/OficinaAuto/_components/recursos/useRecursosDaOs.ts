// O que as funções ligadas sabem da OS. Relê a cada mudança (`versao`) e só vale a última leitura pedida.
import { useCallback, useEffect, useRef, useState } from 'react';
import { pedir } from './api';
import type { RecursosDaOs } from './tipos';

export function useRecursosDaOs(osId: number, ligado: boolean, versao: number): { dados: RecursosDaOs | null; falhou: boolean; reler: () => void } {
  const [dados, setDados] = useState<RecursosDaOs | null>(null);
  const [falhou, setFalhou] = useState(false);
  const pedido = useRef(0);

  const reler = useCallback(() => {
    if (!ligado) return;
    const meu = ++pedido.current;
    pedir<RecursosDaOs>(`ordens-servico/${osId}/recursos`)
      .then((r) => { if (meu === pedido.current) { setDados(r); setFalhou(false); } })
      .catch(() => { if (meu === pedido.current) setFalhou(true); });
  }, [osId, ligado]);

  const abandonar = useCallback(() => { pedido.current++; }, []);
  useEffect(() => { reler(); return abandonar; }, [reler, abandonar, versao]);

  return { dados, falhou, reler };
}
