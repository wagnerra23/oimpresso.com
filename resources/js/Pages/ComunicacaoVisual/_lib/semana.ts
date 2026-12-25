// Data e hora saem do texto ISO do servidor, sem conversão para o fuso do navegador.
export const diaDe = (isoHora: string) => isoHora.slice(0, 10);

/** Oito horas marcadas enchem o dia de uma pessoa. */
const DIA_CHEIO = 8 * 60;
const minutosDe = (iso: string) => Number(iso.slice(11, 13)) * 60 + Number(iso.slice(14, 16));
/** Minutos deste dia que o serviço ocupa. O que atravessa o dia inteiro conta das 8h às 18h; o que tem hora, a hora dele. */
export function ocupaNoDia(s: { inicio: string; fim: string }, dia: string): number {
  if (diaDe(s.inicio) > dia || diaDe(s.fim) < dia) return 0;
  const de = diaDe(s.inicio) === dia ? minutosDe(s.inicio) : 8 * 60;
  const ate = diaDe(s.fim) === dia ? minutosDe(s.fim) : 18 * 60;
  return Math.max(0, ate - de);
}
/** "Livre", quanto ainda cabe, ou "Cheio". */
export function folga(minutos: number): [string, 'success' | 'info' | 'warning'] {
  if (minutos <= 0) return ['Livre', 'success'];
  if (minutos >= DIA_CHEIO) return ['Cheio', 'warning'];
  const resta = DIA_CHEIO - minutos;
  return [`Livre por ${Math.floor(resta / 60)}h${resta % 60 ? String(resta % 60).padStart(2, '0') : ''}`, 'info'];
}
