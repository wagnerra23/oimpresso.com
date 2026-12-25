/** Horas para digitar: o horário comum da loja e as que já têm número. */
export function horasDoDia(gravadas: Record<string, number>): number[] {
  const h = new Set(Array.from({ length: 13 }, (_, i) => i + 9));
  Object.keys(gravadas).forEach((x) => h.add(Number(x)));
  return [...h].sort((a, b) => a - b);
}
