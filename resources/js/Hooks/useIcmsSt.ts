// ICMS-ST no total da venda (US-SELL-078 · UC-VST-07 a 10). A CONTA é do servidor (`POST /sells/icms-st`, a mesma da
// NF-e): aqui só se pede, se mostra e se manda junto da venda o que foi mostrado. Ao gravar, o servidor refaz a conta e
// recusa se der outro valor.
// Mora em Hooks porque a venda em uso e a V3 consultam o mesmo ST, e nenhuma importa arquivo da outra (UC-V303).
import { useEffect, useMemo, useState } from 'react';

/** Corpo EXATO de SellIcmsStController, sem business_id vindo do navegador. */
export type ConsultaSt = {
  location_id: number | null;
  contact_id: number | null;
  itens: { variation_id: number; quantidade: number; valor_unitario: number }[];
  total_sem_st: number;
  frete: number;
};
export type CotacaoSt = { chave: string; valor: number };

export function chaveConsultaSt(consulta: ConsultaSt): string {
  return JSON.stringify(consulta);
}

/** O retorno usa decimal de máquina, NÃO parseBR ("1.234" aqui é 1,234). */
export function receberCotacaoSt(consulta: ConsultaSt, resposta: { icms_st: string }): CotacaoSt {
  if (!/^\d+\.\d{2}$/.test(resposta.icms_st)) throw new Error('Resposta de ICMS ST inválida.');
  return { chave: chaveConsultaSt(consulta), valor: Number(resposta.icms_st) };
}

function csrf(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

/** Os campos que vão com a venda. Vazio quando a empresa não tem ST: o pedido sai igual ao de sempre. */
export function camposDoIcmsSt(ativo: boolean, valor: number): { icms_st_valor?: number } {
  return ativo ? { icms_st_valor: valor } : {};
}

/** `ativo` = a empresa tem alíquota interna cadastrada (`IcmsStDaVenda::podeTer`). Sem ela o ST é sempre 0 e nada é pedido. */
export function useIcmsSt(ativo: boolean, consulta: ConsultaSt) {
  const temItem = consulta.itens.length > 0 && consulta.total_sem_st > 0;
  const pedido = useMemo(() => (ativo && temItem ? JSON.stringify(consulta) : ''), [ativo, temItem, consulta]);
  const [resposta, setResposta] = useState({ pedido: '', valor: 0, erro: false });

  useEffect(() => {
    if (pedido === '') return;
    const cancela = new AbortController();
    const espera = setTimeout(() => {
      fetch('/sells/icms-st', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        credentials: 'same-origin', body: pedido, signal: cancela.signal,
      })
        .then((r) => (r.ok ? (r.json() as Promise<{ icms_st: string }>) : Promise.reject(new Error(String(r.status)))))
        .then((r) => setResposta({ pedido, valor: receberCotacaoSt(JSON.parse(pedido) as ConsultaSt, r).valor, erro: false }))
        // Sem resposta o valor é 0 e a tela avisa. Se havia ST, o servidor recusa ao gravar e diz o valor.
        .catch(() => { if (!cancela.signal.aborted) setResposta({ pedido, valor: 0, erro: true }); });
    }, 200);
    return () => { clearTimeout(espera); cancela.abort(); };
  }, [pedido]);

  return {
    // Enquanto o valor novo não chega, vale o anterior na tela e o botão de salvar espera (`calculando`).
    valor: pedido === '' ? 0 : resposta.valor,
    calculando: pedido !== '' && resposta.pedido !== pedido,
    erro: pedido !== '' && resposta.erro,
  };
}
