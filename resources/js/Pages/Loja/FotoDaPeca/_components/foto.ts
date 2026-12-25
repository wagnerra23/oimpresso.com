// As contas da foto, sem tela: recorte, clareza e fundo branco. Trabalham nos pixels (RGBA) do canvas, no aparelho da pessoa.
export type Proporcao = 'original' | 'quadrada' | 'retrato';
export interface Recorte { proporcao: Proporcao; zoom: number; x: number; y: number }
export interface Retangulo { x: number; y: number; w: number; h: number }
export interface Fundo { liso: number; tirou: number; aviso: string | null }

const RAZAO: Record<Proporcao, number | null> = { original: null, quadrada: 1, retrato: 4 / 5 };

/** O maior retângulo da proporção que cabe na foto, encolhido pelo zoom (1 a 4) e levado para x e y (0 a 100). */
export function retangulo(largura: number, altura: number, r: Recorte): Retangulo {
  const razao = RAZAO[r.proporcao] ?? largura / altura;
  const cheio = largura / altura > razao ? { w: altura * razao, h: altura } : { w: largura, h: largura / razao };
  const zoom = Math.min(4, Math.max(1, r.zoom));
  const w = Math.max(1, Math.round(cheio.w / zoom));
  const h = Math.max(1, Math.round(cheio.h / zoom));
  return { x: Math.round(((largura - w) * r.x) / 100), y: Math.round(((altura - h) * r.y) / 100), w, h };
}

const luz = (d: Uint8ClampedArray, i: number) => 0.299 * d[i]! + 0.587 * d[i + 1]! + 0.114 * d[i + 2]!;

/** Clareia (−50 a 50). `automatica` estica do mais escuro ao mais claro, deixando de fora 1% de cada ponta. */
export function clarear(d: Uint8ClampedArray, quanto: number, automatica: boolean): void {
  let baixo = 0;
  let alto = 255;
  if (automatica) {
    const h = new Uint32Array(256);
    for (let i = 0; i < d.length; i += 4) h[Math.round(luz(d, i))]!++;
    const ponta = d.length / 4 / 100;
    for (let s = 0; baixo < 255 && (s += h[baixo]!) <= ponta; baixo++);
    for (let s = 0; alto > 0 && (s += h[alto]!) <= ponta; alto--);
    // Foto quase de uma cor só: esticar só faria aparecer granulado.
    if (alto - baixo < 40) { baixo = 0; alto = 255; }
  }
  const gama = 2 ** (-quanto / 50);
  const tabela = new Uint8ClampedArray(256);
  for (let v = 0; v < 256; v++) tabela[v] = 255 * Math.min(1, Math.max(0, (v - baixo) / (alto - baixo))) ** gama;
  for (let i = 0; i < d.length; i += 4) { d[i] = tabela[d[i]!]!; d[i + 1] = tabela[d[i + 1]!]!; d[i + 2] = tabela[d[i + 2]!]!; }
}

/** O plano (a + b·x + c·y) que melhor passa pela cor da borda em um canal: acompanha a luz que vem de um lado da foto. */
function plano(pontos: { x: number; y: number; v: number }[]): [number, number, number] {
  const n = pontos.length;
  const mx = pontos.reduce((s, p) => s + p.x, 0) / n;
  const my = pontos.reduce((s, p) => s + p.y, 0) / n;
  const mv = pontos.reduce((s, p) => s + p.v, 0) / n;
  let xx = 0; let yy = 0; let xy = 0; let xv = 0; let yv = 0;
  for (const p of pontos) { const x = p.x - mx; const y = p.y - my; const v = p.v - mv; xx += x * x; yy += y * y; xy += x * y; xv += x * v; yv += y * v; }
  const det = xx * yy - xy * xy;
  if (Math.abs(det) < 1e-9) return [mv, 0, 0];
  const b = (xv * yy - yv * xy) / det;
  const c = (yv * xx - xv * xy) / det;
  return [mv - b * mx - c * my, b, c];
}

/**
 * Deixa branco o fundo: parte das bordas da foto e anda enquanto a cor for parecida com a do fundo (`tolerancia`, 5 a 100).
 * A cor esperada acompanha a luz de um lado para o outro, e a sombra da peça conta como fundo mais escuro.
 * Só serve para fundo liso. O que tem a cor do fundo e encosta nele some junto, e o que está cercado pela peça fica.
 */
export function fundoBranco(d: Uint8ClampedArray, w: number, h: number, tolerancia: number): Fundo {
  const n = w * h;
  const borda: number[] = [];
  for (let x = 0; x < w; x++) borda.push(x, (h - 1) * w + x);
  for (let y = 1; y < h - 1; y++) borda.push(y * w, y * w + w - 1);
  let planos: [number, number, number][] = [];
  // Quão longe a cor do pixel está do fundo esperado ali. Mais escura com o mesmo tom é sombra, e pesa menos.
  const longe = (p: number) => {
    const x = p % w;
    const y = (p - x) / w;
    const e = planos.map(([a, b, c]) => Math.max(1, a + b * x + c * y));
    const v = [d[p * 4]!, d[p * 4 + 1]!, d[p * 4 + 2]!];
    const ee = e[0]! ** 2 + e[1]! ** 2 + e[2]! ** 2;
    const k = Math.min(1, Math.max(0.6, (v[0]! * e[0]! + v[1]! * e[1]! + v[2]! * e[2]!) / ee));
    return Math.hypot(v[0]! - k * e[0]!, v[1]! - k * e[1]!, v[2]! - k * e[2]!) + (1 - k) * Math.sqrt(ee) * 0.35;
  };
  // Duas passadas: a segunda sem o que não é fundo, para a peça que encosta na borda não puxar a cor.
  let usados = borda;
  for (let volta = 0; volta < 3; volta++) {
    const amostra = usados.filter((_, i) => i % Math.max(1, Math.floor(usados.length / 1500)) === 0);
    planos = [0, 1, 2].map((c) => plano(amostra.map((p) => ({ x: p % w, y: Math.floor(p / w), v: d[p * 4 + c]! }))));
    const perto = borda.map((p) => [p, longe(p)] as const).sort((x, y) => x[1] - y[1]);
    usados = perto.slice(0, Math.ceil(perto.length * 0.7)).map(([p]) => p);
  }
  const liso = borda.filter((p) => longe(p) <= 22).length / borda.length;

  const fundo = new Uint8Array(n);
  const fila = new Int32Array(n);
  let fim = 0;
  for (const p of borda) if (!fundo[p] && longe(p) <= tolerancia) { fundo[p] = 1; fila[fim++] = p; }
  for (let i = 0; i < fim; i++) {
    const p = fila[i]!;
    const x = p % w;
    for (const q of [x > 0 ? p - 1 : -1, x < w - 1 ? p + 1 : -1, p - w, p + w]) {
      if (q >= 0 && q < n && !fundo[q] && longe(q) <= tolerancia) { fundo[q] = 1; fila[fim++] = q; }
    }
  }
  // Quanto a cor do que ficou passa do limite do fundo. Pouco = peça branca em parede clara, e parte dela foi junto.
  const ficou: number[] = [];
  for (let p = 0; p < n; p += 7) if (!fundo[p]) ficou.push(longe(p));
  ficou.sort((a, b) => a - b);
  const contraste = ficou.length ? ficou[ficou.length >> 1]! : 0;
  // O pixel da beirada mistura peça e fundo: clareia na medida do quanto parece fundo, para não sobrar contorno.
  for (let p = 0; p < n; p++) {
    if (fundo[p]) continue;
    const x = p % w;
    if ((x > 0 && fundo[p - 1]) || (x < w - 1 && fundo[p + 1]) || (p >= w && fundo[p - w]) || (p + w < n && fundo[p + w])) {
      const mistura = Math.max(0, 1 - (longe(p) - tolerancia) / Math.max(20, tolerancia)) * 0.7;
      for (let c = 0; c < 3; c++) d[p * 4 + c] = d[p * 4 + c]! + (255 - d[p * 4 + c]!) * mistura;
    }
  }
  for (let i = 0; i < fim; i++) { const p = fila[i]! * 4; d[p] = 255; d[p + 1] = 255; d[p + 2] = 255; }
  const tirou = fim / n;
  return { liso, tirou, aviso: avisoDoFundo(liso, tirou, contraste - tolerancia) };
}

export function avisoDoFundo(liso: number, tirou: number, folga: number): string | null {
  if (liso < 0.8) return 'O fundo desta foto não é liso, e o fundo branco não vai ficar bom. Tire a foto em cima de um lençol ou papel de uma cor só, ou use só o recorte e a clareza.';
  if (tirou > 0.9) return 'Sumiu quase tudo: a peça tem a cor do fundo. Diminua a força ou fotografe em um fundo de outra cor.';
  if (tirou >= 0.05 && folga < 45) return 'A peça tem quase a cor do fundo, e parte dela pode ter sumido. Compare com a original, ou fotografe em um fundo de outra cor.';
  if (tirou < 0.05) return 'Quase nada do fundo saiu. Aumente a força.';
  return null;
}
