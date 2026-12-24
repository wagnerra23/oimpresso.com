// Próxima revisão do veículo: o servidor decide a situação; aqui só o texto.
import type { Tom } from '../../ServiceOrders/_components/board/patio';

export interface Revisao {
  km: number | null;
  /** AAAA-MM-DD */
  data: string | null;
  /** quilômetros que faltam; negativo = passou. null quando não há km para comparar */
  falta: number | null;
  situacao: 'vencida' | 'perto' | 'ok';
}

export const TOM_DA_REVISAO: Record<Revisao['situacao'], Tom> = { vencida: 'neg', perto: 'warn', ok: 'neutro' };

export const kmBr = (n: number) => `${n.toLocaleString('pt-BR')} km`;

/** Data sem hora: monta pelo texto para o fuso não voltar um dia. */
export const diaBr = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');

/** O km marcado; sem km, a data. */
export const alvoDaRevisao = (r: Revisao): string => (r.km !== null ? kmBr(r.km) : r.data ? diaBr(r.data) : 'Não definida');

/** A segunda linha da ficha: "ou em 10/01/2027. Faltam 2.700 km." */
export function detalheDaRevisao(r: Revisao): string {
  const partes: string[] = [];
  if (r.km !== null && r.data) partes.push(`ou em ${diaBr(r.data)}.`);
  if (r.falta !== null) partes.push(r.falta < 0 ? `Passou ${kmBr(-r.falta)}.` : `Faltam ${kmBr(r.falta)}.`);
  // Vencida sem ter passado do km: foi a data.
  if (r.situacao === 'vencida' && (r.falta === null || r.falta >= 0)) partes.push('A data já passou.');
  return partes.join(' ');
}
