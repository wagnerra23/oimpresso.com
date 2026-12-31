import { useEffect, useState } from 'react';

/** O que o servidor diz de uma peça que tem reserva de outra venda ou OS (`App\Services\Estoque\PecaReservada`). */
export interface ReservaDaPeca {
  disponivel: number;
  reservado: number;
  /** Até aqui a venda vai sem mexer na reserva de ninguém. */
  limite: number;
  /** "7 disponíveis, 3 reservadas" */
  texto: string;
  aviso: string;
}

export type Reservas = Record<string, ReservaDaPeca>;

const NENHUMA: Reservas = {};

/** O que esta venda já segura e por isso não conta contra ela. */
export interface PropriaVenda {
  venda?: number | null;
  os?: number | null;
  origem?: string | null;
}

export function enderecoDasReservas(loja: number, variacoes: number[], propria: PropriaVenda = {}): string {
  const q = new URLSearchParams({ location_id: String(loja) });
  variacoes.forEach((v) => q.append('variacoes[]', String(v)));
  if (propria.venda) q.set('venda_id', String(propria.venda));
  if (propria.os) q.set('os_id', String(propria.os));
  if (propria.origem) q.set('origem', propria.origem);
  return `/sells/pecas-reservadas?${q.toString()}`;
}

/**
 * As peças do carrinho com reserva de outro, na loja da venda. Refaz quando muda a loja ou o conjunto de peças.
 * Sem reserva, sem internet ou sem resposta: vazio, e a tela fica como sempre. Não muda valor nem estoque.
 */
export function usePecasReservadas(loja: number | null, variacoes: Array<number | null | undefined>, propria: PropriaVenda = {}): Reservas {
  const ids = [...new Set(variacoes.filter((v): v is number => Number(v) > 0))].sort((a, b) => a - b);
  const url = loja && ids.length > 0 ? enderecoDasReservas(loja, ids, propria) : '';
  const [lido, setLido] = useState<{ loja: number | null; pecas: Reservas }>({ loja: null, pecas: NENHUMA });

  useEffect(() => {
    if (!url) return;
    const ctrl = new AbortController();
    void (async () => {
      try {
        const res = await fetch(url, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: ctrl.signal,
        });
        const corpo = res.ok ? ((await res.json()) as { pecas?: Reservas } | null) : null;
        if (!ctrl.signal.aborted) setLido({ loja, pecas: corpo?.pecas ?? NENHUMA });
      } catch {
        if (!ctrl.signal.aborted) setLido({ loja, pecas: NENHUMA });
      }
    })();
    return () => ctrl.abort();
    // `url` já leva a loja, as peças e a própria venda.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [url]);

  return url && lido.loja === loja ? lido.pecas : NENHUMA;
}
