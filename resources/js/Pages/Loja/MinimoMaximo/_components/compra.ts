// A compra sugerida de uma loja e o corpo de POST /purchase-requisition.
import { paraNumUf } from '@/Lib/numberPtBR';

export interface CompraSugerida {
  loja: { id: number; nome: string };
  pecas: number;
  linhas: { variation_id: number; product_id: number; produto: string; grade: string; sku: string; quantidade: number; posicao: number; minimo: number; maximo: number }[];
}

export function corpoDaRequisicao(c: CompraSugerida) {
  return { location_id: c.loja.id, delivery_date: '', purchases: c.linhas.map((l) => ({ product_id: l.product_id, variation_id: l.variation_id, quantity: paraNumUf(l.quantidade, 4) })) };
}
