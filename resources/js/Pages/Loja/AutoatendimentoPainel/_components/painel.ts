// O que o painel do autoatendimento recebe do servidor.
export interface Terminal { id: number; nome: string; loja: string; location_id: number; situacao: 'no_ar' | 'sem_sinal' | 'esperando' | 'desligado'; visto_em: string | null; chamando: boolean; conferir_a_cada: number; minutos: number; sacola_variation_id: number | null; sacola: string | null }
export interface Agora {
  chamadas: { id: number; onde: string; desde: string }[]; retiradas: { id: number; onde: string; peca: string }[];
  pedidos: { id: number; codigo: string; onde: string; total: number; conferir: boolean; expira_em: string }[];
}
export interface PedidoAberto {
  id: number; codigo: string | null; situacao: string; total: number; conferir: boolean; com_cpf: boolean; expira_em: string | null; motivo: string | null; venda_id: number | null;
  retiradas: { nome: string; por: string; quando: string }[]; itens: { nome: string; sku: string; quantidade: number; total: number }[];
}
export const SITUACAO_DO_TERMINAL: Record<Terminal['situacao'], string> = { no_ar: 'No ar', sem_sinal: 'Sem sinal', esperando: 'Esperando o código', desligado: 'Desligado' };
export const DO_PEDIDO: Record<string, string> = { montando: 'Passando as peças', aguardando: 'Esperando pagamento', pago: 'Pago', cancelado: 'Cancelado', expirado: 'Prazo acabou', abandonado: 'Desistiu' };
export const amostra = (n: number) => (n === 0 ? 'sem conferência' : n === 1 ? 'confere todos' : `confere 1 a cada ${n}`);
