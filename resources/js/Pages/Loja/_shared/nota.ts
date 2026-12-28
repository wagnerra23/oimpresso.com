// O que o servidor diz da nota de uma condicional ou transferência (App\Services\Loja\NotasDaLoja::ver).
import { qtd } from './texto';

export interface Conferencia { na_nota: number; chegou: number; contada: boolean; diferencas: { peca: string; na_nota: number; chegou: number }[] }
export interface Nota {
  situacao: 'nenhuma' | 'pronta' | 'incompleta' | 'falta' | 'fora' | 'emitida' | 'cancelada' | 'descartada';
  texto: string; numero: number | null; emitida_em: string | null; valor: number | null; cfop: string | null; pendencias: string[]; avisos: string[]; conferencia: Conferencia | null;
}

/** Vale a pena oferecer "Preparar nota"? A que está pronta se atualiza sozinha, e a transmitida não muda. */
export const podePreparar = (n: Nota | null) => n === null || ['nenhuma', 'incompleta', 'falta', 'cancelada', 'descartada'].includes(n.situacao);

export function frasesDaConferencia(c: Conferencia): string {
  if (!c.contada) return 'Recebida sem contar as peças.';
  if (c.diferencas.length === 0) return 'Quem recebeu contou, e confere com a nota.';
  return `Não confere com a nota: ${c.diferencas.map((d) => `${d.peca}, ${qtd(d.na_nota)} na nota e ${qtd(d.chegou)} na contagem`).join('; ')}.`;
}
