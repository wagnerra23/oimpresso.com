// O que a confirmação de uma etapa diz sobre a cobrança (UC-OSH-28). A previsão vem do servidor
// (`PrevisaoDaCobranca`), com a mesma regra de quem gera a venda (ServiceOrderObserver).

import type { Cobranca } from '@/Pages/Repair/_components/CobrancaDaOs';

export type CobrancaDaOficina = Cobranca & { concluida: boolean; entregue: boolean; tem_cliente: boolean };

export function motivoSemVenda(c: CobrancaDaOficina): string {
  if (!c.tem_cliente) {
    if (c.entregue) return 'Nenhuma cobrança foi gerada: a OS foi entregue sem cliente. Lance a venda em Vendas.';
    if (c.concluida) return 'Nenhuma cobrança foi gerada: a OS foi concluída sem cliente. Lance a venda em Vendas.';
    return 'A OS está sem cliente: sem ele, o serviço não pode ser concluído. Informe o cliente em Editar OS.';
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
    return 'Esta OS está sem cliente e não pode ser concluída. Informe o cliente em Editar OS.';
  }
  if (p.valor <= 0) {
    return `Esta OS não tem peça nem mão de obra com valor: a cobrança de ${p.cliente} sai zerada.`;
  }
  return `Gera a venda e o título de ${reais(p.valor)} para ${p.cliente} e baixa as peças do estoque.`;
}

/** Rótulo do botão que confirma a etapa que cobra (sem cliente o checklist trava antes de chegar aqui). */
export function rotuloDaConfirmacao(acao: string): string {
  return `${acao} e cobrar`;
}

/** O rótulo da ação vem gravado no fluxo da empresa; aqui ele sai em português de tela, sem abreviação nem travessão. */
export function rotuloDaAcao(rotulo: string): string {
  return rotulo.replace(/\s+[—–]\s+/g, ': ').replace(/\bpra\b/g, 'para');
}
