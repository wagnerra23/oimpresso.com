// O que cada pedido do extrato quer dizer, em uma frase.
import { brl, dia } from '../../_shared/texto';

export interface Linha {
  pedido: string; venda_id: number | null; numero: string | null; dia: string; vendido: number; devolvido: number; bruto: number; comissao: number; comissao_certa: number | null; comissao_dif: number;
  frete: number; liquido: number; outros: number; pago_em: string | null; situacao: string; diferenca: number;
}

export function explicar(l: Linha): string {
  if (l.situacao === 'nao_pago') return `Vendido em ${dia(l.dia)} e sem repasse no extrato.`;
  if (l.situacao === 'no_prazo') return `Vendido em ${dia(l.dia)}. O canal ainda está no prazo.`;
  if (l.situacao === 'devolvido') return l.liquido > 0.01 ? `Voltou, mas o canal deixou ${brl(l.liquido)}: confira se vão tirar.` : l.liquido < -0.01 ? `Voltou, e o canal cobrou ${brl(-l.liquido)}.` : 'Voltou e o canal acertou.';
  if (l.situacao === 'valor') return `O extrato diz ${brl(l.bruto)} e a venda ${l.devolvido > 0 ? 'sem o devolvido ' : ''}foi ${brl(l.vendido - l.devolvido)}.`;
  if (l.situacao === 'comissao') return `Cobraram ${brl(l.comissao)} e o combinado dá ${brl(l.comissao_certa ?? 0)}: ${brl(Math.abs(l.comissao_dif))} a ${l.comissao_dif > 0 ? 'mais' : 'menos'}.`;
  return `Comissão ${brl(l.comissao)}, frete ${brl(l.frete)}${Math.abs(l.outros) > 0.01 ? `, outros descontos ${brl(l.outros)}` : ''}.`;
}
