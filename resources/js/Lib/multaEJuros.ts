/**
 * O que a venda ou a cliente deve hoje, com a multa e os juros da loja (chave `juros_no_crediario`). Os números vêm do
 * servidor (App\Services\Loja\CobrancaDoAtraso); a tela só mostra e propõe o valor.
 */
export interface ParcelaDevida {
  vencimento: string;
  principal: number;
  dias: number;
  multa: number;
  juros: number;
  total: number;
}

export interface Devido {
  principal: number;
  multa: number;
  juros: number;
  total: number;
  parcelas: ParcelaDevida[];
  pode_dispensar: boolean;
}

export async function buscarDevido<T extends Devido = Devido>(url: string): Promise<T | null> {
  const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
  return r.ok ? ((await r.json()) as T) : null;
}

export const temAcrescimo = (d: Devido | null): d is Devido => d !== null && d.multa + d.juros > 0;
