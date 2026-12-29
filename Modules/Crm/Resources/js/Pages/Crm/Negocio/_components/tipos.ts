import type { Etapa } from '../../Funil/_components/FunilQuadro';

export interface NegocioCompleto {
  id: number; titulo: string; etapa: string; funil_id: number | null; valor: number; valor_confirmado: boolean; fechamento_previsto: string | null; versao: number;
  responsavel_id: string; motivo_perda: string | null; qualificacao: Record<string, string>; indicado_por_id: number | null; indicado_por: string | null;
  contato: { id: number; nome: string; telefone: string | null; email: string | null } | null;
}
export interface Tarefa { id: number; tipo: string; demonstracao: boolean; titulo: string; link: string | null; vence_em: string; atrasada: boolean; feita_em: string | null; resultado: string | null; responsavel: string | null }
export interface Pessoa { id?: number; nome: string; papel: string; email: string | null; telefone: string | null }
export interface Evento { tipo: string; texto: string; dados: Record<string, unknown> | null; quem: string | null; quando: string; mudancas?: Array<{ campo: string; de: string; para: string }> }
export interface OpcaoDaProposta { opcao: number; nome: string; mensal: number; unico: number; desconto: number }
export interface Proposta {
  id: number; numero: number; versao: number; titulo: string; situacao: string; opcoes: OpcaoDaProposta[]; desconto_pct: number; niveis_exigidos: number; valida_ate: string;
  aberturas: number; aberta_em: string | null; ultima_abertura_em: string | null; decidida_por: string | null; decidida_em: string | null; opcao_aceita: number | null; motivo: string | null; autor: string | null; autor_id: number;
}
export interface Contrato {
  id: number; aditivo: boolean; itens: Array<{ descricao: string; tipo: string; quantidade: number; preco: number; total: number; loja?: string | null }>; valor_mensal: number; valor_unico: number; mensal_com_aditivos: number;
  aditivos: Array<{ id: number; mensal: number; em: string }>; aceito_por: string | null; aceito_em: string | null; inicio: string | null; prometido: string | null; assinatura_id: number | null; cobra_hoje: number | null; mensalidade_cancelada_em?: string | null; mensalidade_diferente: boolean;
  assinado: { em: string; por: Array<{ nome: string; emissor: string }> } | null;
}
/** O contrato que nasce se ganhar agora, ou o que falta para ganhar. */
export interface GanhoPrevisto { falta: string | null; mensal: number; unico: number; pela_proposta: boolean }
export const COMO_ACEITOU: Record<string, string> = { telefone: 'Por telefone', whatsapp: 'Pelo WhatsApp', email: 'Por e-mail', pessoalmente: 'Pessoalmente', papel: 'Em papel assinado' };
export interface Ajuda { nota: { nota: number; motivos: string[] }; mensagem: string; chance: { casos: number; chance_pct: number } | null }
export type EtapaDoNegocio = Etapa;
/** O que mostrar e o que não prometer na demonstração do ramo (Ajustes de venda). */
export interface Roteiro { ramo: string; mostrar: string[]; nao_prometer: string[] }
export const PAPEIS: Record<string, string> = { decide: 'Quem decide', usa: 'Quem usa', paga: 'Quem paga', influencia: 'Quem influencia' };
export const PORTES: Record<string, string> = { micro: 'Até 5 pessoas', pequena: 'De 6 a 20', media: 'De 21 a 100', grande: 'Mais de 100' };
export const URGENCIAS: Record<string, string> = { agora: 'Agora', este_mes: 'Este mês', trimestre: 'Até três meses', sem_pressa: 'Sem pressa' };
