// Transferência sugerida entre lojas (remanejamento, recolhimento da coleção e reposição pelo mínimo): os tipos do
// que o servidor manda e o corpo de POST /stock-transfers, a mesma rota e o mesmo formato da tela "Nova transferência"
// (`itemTransferencia`). Nasce sempre pendente: nada sai da loja até alguém concluir na lista de transferências.
import { paraNumUf } from '@/Lib/numberPtBR';

export interface LinhaSugerida {
  variation_id: number;
  product_id: number;
  produto: string;
  grade: string;
  sku: string;
  unit_id: number | null;
  /** Nulo para quem não vê o custo: o servidor preenche ao gravar. */
  custo: number | null;
  quantidade: number;
  saldo_origem: number;
  vendeu_origem: number;
  /** Nulo no recolhimento: o destino não precisa ter vendido. */
  vendeu_destino: number | null;
}

export interface TransferenciaSugerida {
  origem: { id: number; nome: string };
  destino: { id: number; nome: string };
  pecas: number;
  linhas: LinhaSugerida[];
}

const CASAS = 4;

export function corpoDaTransferencia(t: TransferenciaSugerida, linhas: LinhaSugerida[], agora: string, observacao: string) {
  const total = linhas.reduce((soma, l) => soma + l.quantidade * (l.custo ?? 0), 0);
  return {
    transaction_date: agora,
    ref_no: '',
    status: 'pending',
    location_id: t.origem.id,
    transfer_location_id: t.destino.id,
    additional_notes: observacao,
    shipping_charges: '0',
    // `final_total` entra cru no banco: número com ponto, em 2 casas. Quantidade e custo passam por `num_uf`.
    final_total: Math.round(total * 100) / 100,
    products: linhas.map((l) => ({
      product_id: l.product_id,
      variation_id: l.variation_id,
      enable_stock: 1,
      quantity: paraNumUf(l.quantidade, CASAS),
      unit_price: paraNumUf(l.custo ?? 0, CASAS),
      product_unit_id: l.unit_id,
      base_unit_multiplier: '1',
    })),
  };
}

export const peca = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 2 });

/** POST em JSON com a sessão da pessoa. Erro do servidor vira a mensagem dele. */
export async function enviarJson<T = Record<string, unknown>>(url: string, corpo: unknown): Promise<T> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
    body: JSON.stringify(corpo),
  });
  const json = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(json.msg ?? json.message ?? `Não foi possível gravar (erro ${res.status}).`);
  return json as T;
}
