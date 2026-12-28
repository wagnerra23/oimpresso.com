import { useEffect, useRef, useState } from 'react';
import { buscarDevido, temAcrescimo, type Devido } from '@/Lib/multaEJuros';

/**
 * O que a venda deve no dia do pagamento, com multa e juros (GET /sells/{id}/a-receber, UC-VLOJ-592). `saleId` nulo = não
 * pergunta (chave desligada ou janela fechada). Só propõe valor quando há acréscimo: em dia, nada muda na tela.
 */
export default function useDevidoDaVenda(saleId: number | null, em: string, propor: (valor: number) => void) {
  const [devido, setDevido] = useState<Devido | null>(null);
  const [dispensar, mudar] = useState(false);
  const proporRef = useRef(propor);
  proporRef.current = propor;

  useEffect(() => {
    setDevido(null);
    mudar(false);
    if (saleId === null || !/^\d{4}-\d{2}-\d{2}$/.test(em)) return undefined;
    let vivo = true;
    buscarDevido(`/sells/${saleId}/a-receber?em=${em}`)
      .then((d) => {
        if (!vivo) return;
        setDevido(d);
        if (temAcrescimo(d)) proporRef.current(d.total);
      })
      .catch(() => undefined); // sem resposta, o servidor ainda confere ao gravar
    return () => {
      vivo = false;
    };
  }, [saleId, em]);

  const setDispensar = (v: boolean) => {
    mudar(v);
    if (devido) proporRef.current(v ? devido.principal : devido.total);
  };

  return { devido, dispensar, setDispensar };
}
