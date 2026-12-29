// Dados e textos de Ajustes › Quem responde (UC-JUNICA-84). Ficam fora do componente para o
// Fast Refresh e para o teste lerem sem montar a tela.

export type AreaDoMotor = { area: string; rotulo: string; descricao: string; user_id: number | null };
export type QuemRespondeDados = { pro: boolean; areas: AreaDoMotor[]; equipe: { id: number; nome: string }[] };

/** Valor do "Você" no seletor: a área fica com o dono. */
export const VOCE = 'voce';

export function resumoDeQuemResponde(d: QuemRespondeDados): string {
  if (!d.pro) return 'Tudo vem para você';
  const n = d.areas.filter((a) => a.user_id !== null).length;
  if (n === 0) return 'Tudo vem para você';
  return n === 1 ? '1 área com alguém da equipe' : `${n} áreas com alguém da equipe`;
}

/** O que vai para `/forja/motor/responsaveis`: "Você" devolve a área ao dono (`user_id` vazio). */
export function corpoDaEscolha(area: string, valor: string): { area: string; user_id: number | null } {
  return { area, user_id: valor === VOCE ? null : Number(valor) };
}
