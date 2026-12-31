// A frase do aviso de meta, a mesma em Tarefas (AvisosDaJana.tsx) e na lista de assuntos (linhasDaLista.ts).
import type { AvisoDaJana } from './AvisosDaJana';

const pct = (n: number) => `${Math.abs(n).toFixed(0)}%`;

export function tituloDoAviso(a: AvisoDaJana): string {
  return `${a.meta} está ${pct(a.desvio_pct)} ${a.desvio_pct < 0 ? 'abaixo' : 'acima'} do previsto`;
}
