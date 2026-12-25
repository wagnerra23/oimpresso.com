// A ordem de confecção como o servidor manda, e a conta da mão de obra.
export interface OrdemDetalhe {
  id: number; situacao: string; observacao: string | null;
  itens: { id: number; nome: string; quantidade: number; voltou: number; perdida: number; resta: number; mao_de_obra: number }[];
  materiais: { variation_id: number; nome: string; unidade: string; saldo: number | null; quantidade: number; com_a_faccao: number; custo: number | null }[];
  retornos: { id: number; dia: string; valor: number; boas: number; perdidas: number; conta: string | null }[];
}
/** Onde ficam as fichas técnicas: o módulo está no plano? `url` só quando a pessoa pode abrir a tela delas. */
export interface Fichas { noPlano: boolean; url: string | null }
export type Volta = Record<number, { boas: number; perdidas: number }>;

/** O que a facção vai receber por este retorno, para a pessoa conferir antes de gravar. Quem grava faz a própria conta. */
export function maoDeObra(itens: OrdemDetalhe['itens'], volta: Volta): number {
  return Math.round(itens.reduce((s, i) => s + (volta[i.id]?.boas ?? 0) * i.mao_de_obra, 0) * 100) / 100;
}
