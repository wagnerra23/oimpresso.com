// Contas e tipos da reserva e do pedido. O servidor (App\Services\Loja\PedidosDaLoja) confere tudo de novo.
export interface PedidoLinha {
  id: number; numero: string; cliente: string; origem: string; etapa: string; etapa_nome: string; entrega: boolean; ate: string | null; vencido: boolean;
  total: number; sinal: number; falta: number;
}
export interface PedidoAberto extends PedidoLinha {
  itens: { nome: string; sku: string; quantidade: number; preco: number }[]; celular: string | null; endereco: string | null; frete: number; observacao: string | null; reservado_em: string;
  forma_combinada: string | null; forma_combinada_codigo: string | null; sinal_forma: string | null; sinal_destino: string | null;
  venda: { id: number; numero: string; paga: boolean } | null; mensagem: string;
}
export interface PecaDoPedido { variation_id: number; nome: string; quantidade: number; preco: number; estoque: number | null }

export const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const dia = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');
export const primeiro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';
const centavos = (v: number) => Math.round(v * 100);

export function contaDoPedido(pecas: PecaDoPedido[], frete: number, sinal: number) {
  const total = pecas.reduce((s, p) => s + centavos(p.quantidade * p.preco), 0) + centavos(frete);
  return { total: total / 100, falta: (total - centavos(sinal)) / 100, sinalPassa: centavos(sinal) > total };
}

/** Peça lida de novo soma na mesma linha. */
export function somarPecas(atuais: PecaDoPedido[], novas: PecaDoPedido[]): PecaDoPedido[] {
  const lista = atuais.map((p) => ({ ...p }));
  for (const n of novas) {
    const ja = lista.find((p) => p.variation_id === n.variation_id);
    if (ja) ja.quantidade += n.quantidade; else lista.push({ ...n });
  }
  return lista;
}
export const passaDoEstoque = (p: PecaDoPedido) => p.estoque !== null && p.quantidade > p.estoque;
