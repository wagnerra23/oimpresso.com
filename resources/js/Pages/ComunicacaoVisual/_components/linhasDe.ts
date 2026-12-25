/** "3, 7-9" → [3, 7, 8, 9] */
export function linhasDe(texto: string): number[] {
  const n = texto.split(/[,;\s]+/).flatMap((t) => {
    const [a, b] = t.split('-').map(Number);
    if (!a || !Number.isInteger(a)) return [];
    return b && b >= a && b - a < 5000 ? Array.from({ length: b - a + 1 }, (_, i) => a + i) : [a];
  });
  return [...new Set(n)];
}
