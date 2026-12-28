// A compra sugerida de uma loja e o corpo de POST /purchase-requisition.
import { paraNumUf } from '@/Lib/numberPtBR';

export interface CompraSugerida {
  loja: { id: number; nome: string };
  pecas: number;
  linhas: { variation_id: number; product_id: number; produto: string; grade: string; sku: string; quantidade: number; posicao: number; minimo: number; maximo: number }[];
}

/** Serve também ao aviso de tamanho acabando: só olha loja, peça e quantidade. */
export function corpoDaRequisicao(c: { loja: { id: number }; linhas: { product_id: number; variation_id: number; quantidade: number }[] }) {
  return { location_id: c.loja.id, delivery_date: '', purchases: c.linhas.map((l) => ({ product_id: l.product_id, variation_id: l.variation_id, quantity: paraNumUf(l.quantidade, 4) })) };
}
