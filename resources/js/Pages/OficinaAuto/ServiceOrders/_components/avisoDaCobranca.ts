// O que a confirmação de uma etapa diz sobre a cobrança (UC-OSH-28). A previsão vem do servidor
// (`PrevisaoDaCobranca`), com a mesma regra de quem gera a venda (ServiceOrderObserver).

import type { Cobranca } from '@/Pages/Repair/_components/CobrancaDaOs';

export type CobrancaDaOficina = Cobranca & { concluida: boolean; entregue: boolean; tem_cliente: boolean };

export function motivoSemVenda(c: CobrancaDaOficina): string {
  if (!c.tem_cliente) {
    if (c.entregue) return 'Nenhuma cobrança foi gerada: a OS foi entregue sem cliente. Lance a venda em Vendas.';
    if (c.concluida) return 'Nenhuma cobrança foi gerada: a OS foi concluída sem cliente. Lance a venda em Vendas.';
    return 'A OS está sem cliente: sem ele, concluir o serviço não gera cobrança. Informe o cliente em Editar OS.';
  }
  return c.concluida ? 'Esta OS foi concluída e não gerou cobrança.' : 'A cobrança nasce ao concluir o serviço.';
}

export interface PrevisaoDeCobranca {
  cliente: string | null;
  valor: number;
}

const reais = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export function avisoDaCobranca(p: PrevisaoDeCobranca): string {
  if (p.cliente === null) {
    return 'Esta OS está sem cliente: seguir agora não gera cobrança nem baixa as peças do estoque. Informe o cliente em Editar OS antes.';
  }
  if (p.valor <= 0) {
    return `Esta OS não tem peça nem mão de obra com valor: a cobrança de ${p.cliente} sai zerada.`;
  }
  return `Gera a venda e o título de ${reais(p.valor)} para ${p.cliente} e baixa as peças do estoque.`;
}

/** Rótulo do botão que confirma: diz se vai cobrar ou não. */
export function rotuloDaConfirmacao(acao: string, p: PrevisaoDeCobranca): string {
  return p.cliente === null ? `${acao} sem cobrar` : `${acao} e cobrar`;
}
