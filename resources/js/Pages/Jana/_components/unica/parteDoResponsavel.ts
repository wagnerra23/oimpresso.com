// O que o servidor manda a quem o dono escolheu para responder por uma área (ADR 0506, UC-JUNICA-85):
// só os cartões das áreas dela. Chega depois da primeira pintura; `null` para quem não responde por nada.

import type { Cartao, MotivoRecusa } from './motor';

export type ParteDoResponsavel = {
  /** Os nomes das áreas, como o dono vê em Ajustes › Quem responde. */
  areas: string[];
  propostas: Cartao[];
  /** O que ela mesma decidiu ou adiou na semana (UC-JUNICA-94). */
  decididas?: Cartao[];
  motivosRecusa: MotivoRecusa[];
  envioLigado: boolean;
  emPausa: boolean;
};

/** "financeiro", "financeiro e fiscal", "financeiro, fiscal e produção". */
export function juntarAreas(areas: readonly string[]): string {
  const a = areas.map((x) => x.toLowerCase());
  return a.length > 1 ? `${a.slice(0, -1).join(', ')} e ${a[a.length - 1]}` : (a[0] ?? '');
}

/** A abertura da conversa de quem responde: pelo nome, contando só as decisões das áreas dela. */
export function aberturaDoResponsavel(nome: string, quantas: number, agora: Date = new Date()): string {
  const h = agora.getHours();
  const oi = `${h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite'}${nome ? `, ${nome}` : ''}!`;
  if (quantas === 0) return `${oi} Nada das suas áreas precisa de você agora.`;
  if (quantas === 1) return `${oi} Uma coisa precisa de você.`;
  return `${oi} ${quantas} coisas precisam de você. Trago uma de cada vez.`;
}
