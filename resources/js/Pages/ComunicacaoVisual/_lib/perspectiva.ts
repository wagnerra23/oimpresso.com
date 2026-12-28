export type Canto = [number, number];

/** Leva (u, v), de 0 a 1 na arte, para o ponto da foto, com a perspectiva dos quatro cantos (cima-esquerda, em sentido horário). */
export function projetar([a, b, c, d]: Canto[], u: number, v: number): Canto {
  const [x0, y0] = a!, [x1, y1] = b!, [x2, y2] = c!, [x3, y3] = d!;
  const [dx1, dx2, sx] = [x1 - x2, x3 - x2, x0 - x1 + x2 - x3];
  const [dy1, dy2, sy] = [y1 - y2, y3 - y2, y0 - y1 + y2 - y3];
  const det = dx1 * dy2 - dx2 * dy1;
  const g = det === 0 ? 0 : (sx * dy2 - dx2 * sy) / det;
  const h = det === 0 ? 0 : (dx1 * sy - sx * dy1) / det;
  const w = g * u + h * v + 1;
  return [((x1 - x0 + g * x1) * u + (x3 - x0 + h * x3) * v + x0) / w, ((y1 - y0 + g * y1) * u + (y3 - y0 + h * y3) * v + y0) / w];
}
