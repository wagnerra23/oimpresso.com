// UC-FBT-17 (pedido [W] 2026-12-11) — quais botões de documento o rodapé do título mostra.
//
// "Gerar boleto" só faz sentido quando o título vai ser pago por boleto, ou quando a forma
// ainda não foi escolhida. Título previsto para Pix, dinheiro, cartão etc. não oferece boleto.
// Boleto já emitido segue mostrando "Copiar boleto" (e o "PDF / 2ª via", UC-FBT-16), qualquer
// que seja a forma gravada depois.
//
// "Recibo" só aparece quando já entrou pagamento (quitado ou com baixa ativa). Antes, com o
// ícone de impressora em todo título aberto, ele era confundido com "imprimir boleto".
import type { MeioPagamento } from './forma-pagamento';

export interface TituloParaBotoes {
  kind: 'receivable' | 'payable';
  status: string;
  forma_pagamento: MeioPagamento | null;
  tem_baixa_ativa?: boolean;
  boleto: { linha_digitavel: string | null } | null;
}

const quitado = (t: TituloParaBotoes) => t.status === 'recebido' || t.status === 'pago';

/** Rodapé mostra "Copiar boleto" (boleto já emitido) ou "Gerar boleto" (null = nenhum dos dois). */
export function botaoBoleto(t: TituloParaBotoes): 'copiar' | 'gerar' | null {
  if (t.kind !== 'receivable' || quitado(t)) return null;
  if (t.boleto?.linha_digitavel) return 'copiar';
  if (t.forma_pagamento === null || t.forma_pagamento === 'boleto') return 'gerar';
  return null;
}

/** Recibo só depois que entrou pagamento. */
export function mostraRecibo(t: TituloParaBotoes): boolean {
  return quitado(t) || t.tem_baixa_ativa === true;
}
