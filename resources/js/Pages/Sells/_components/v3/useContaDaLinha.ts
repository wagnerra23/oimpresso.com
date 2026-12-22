// Pede ao servidor a conta da linha da gráfica enquanto se digita (US-SELL-087 · UC-V443).

import { useEffect, useState } from 'react';
import type { ContaDaLinha, PedidoDaConta } from './grafica-dominio';

const URL_DA_CONTA = '/comunicacao-visual/api/venda/preco-da-linha';
const ESPERA_MS = 300;

type Situacao = { chave: string; conta: ContaDaLinha | null; erro: string | null };

/**
 * A conta do pedido atual. `conta` só existe quando a resposta é DESTE pedido: mudou a medida, a conta
 * antiga deixa de valer na hora, para nunca lançar valor de uma medida com a quantidade de outra.
 */
export function useContaDaLinha(pedido: PedidoDaConta | null): { conta: ContaDaLinha | null; erro: string | null; calculando: boolean } {
  const chave = pedido ? JSON.stringify(pedido) : '';
  const [s, setS] = useState<Situacao>({ chave: '', conta: null, erro: null });
  useEffect(() => {
    if (!chave) return;
    const ctrl = new AbortController();
    const t = setTimeout(async () => {
      try {
        const res = await fetch(URL_DA_CONTA, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
          },
          credentials: 'same-origin',
          signal: ctrl.signal,
          body: chave,
        });
        const d = (await res.json().catch(() => null)) as (ContaDaLinha & { message?: string; errors?: Record<string, string[]> }) | null;
        if (ctrl.signal.aborted) return;
        if (res.ok && d) setS({ chave, conta: d, erro: null });
        else setS({ chave, conta: null, erro: (d?.errors && Object.values(d.errors)[0]?.[0]) || d?.message || 'Não consegui calcular o preço agora.' });
      } catch {
        if (!ctrl.signal.aborted) setS({ chave, conta: null, erro: 'Sem conexão para calcular o preço.' });
      }
    }, ESPERA_MS);
    return () => {
      clearTimeout(t);
      ctrl.abort();
    };
  }, [chave]);
  const atual = chave !== '' && s.chave === chave;
  return { conta: atual ? s.conta : null, erro: atual ? s.erro : null, calculando: chave !== '' && !atual };
}
