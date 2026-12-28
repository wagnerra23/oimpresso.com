/** As contas da foto da peça, nos pixels. Servidor: FotoDaPecaTest.php (UC-VLOJ-579 a 581). */
import { describe, expect, it } from 'vitest';
import { avisoDoFundo, clarear, fundoBranco, retangulo } from '@/Pages/Loja/FotoDaPeca/_components/foto';

/** Foto 60 × 60: fundo dado por `fundo(x, y)`, peça no quadrado do meio (20 a 39). */
function foto(fundo: (x: number, y: number) => [number, number, number], peca: [number, number, number]): Uint8ClampedArray {
  const d = new Uint8ClampedArray(60 * 60 * 4);
  for (let y = 0; y < 60; y++) for (let x = 0; x < 60; x++) d.set([...(x >= 20 && x < 40 && y >= 20 && y < 40 ? peca : fundo(x, y)), 255], (y * 60 + x) * 4);
  return d;
}
const cor = (d: Uint8ClampedArray, x: number, y: number) => [...d.slice((y * 60 + x) * 4, (y * 60 + x) * 4 + 3)];

describe('Foto da peça', () => {
  it('UC-LFOTO-01 · o recorte tem o formato pedido, cabe na foto e acompanha a posição', () => {
    expect(retangulo(800, 600, { proporcao: 'quadrada', zoom: 2, x: 50, y: 50 })).toEqual({ x: 250, y: 150, w: 300, h: 300 });
    expect(retangulo(800, 600, { proporcao: 'original', zoom: 1, x: 50, y: 50 })).toEqual({ x: 0, y: 0, w: 800, h: 600 });
    expect(retangulo(800, 600, { proporcao: 'retrato', zoom: 1, x: 100, y: 0 })).toEqual({ x: 320, y: 0, w: 480, h: 600 });
  });

  it('UC-LFOTO-02 · parede com luz de um lado e sombra da peça fica branca; a peça não muda', () => {
    // A luz cai de 210 para 150 de um lado ao outro, e a sombra logo abaixo da peça é 20% mais escura.
    const d = foto((x, y) => { const v = (210 - x) * (y >= 40 && y < 45 && x >= 20 && x < 40 ? 0.8 : 1); return [v, v * 0.97, v * 0.92]; }, [30, 60, 150]);
    const r = fundoBranco(d, 60, 60, 35);
    expect(r.aviso).toBeNull();
    expect([cor(d, 2, 2), cor(d, 57, 57), cor(d, 30, 42)]).toEqual([[255, 255, 255], [255, 255, 255], [255, 255, 255]]);
    expect(cor(d, 30, 30)).toEqual([30, 60, 150]);
    expect(r.tirou).toBeCloseTo(1 - 400 / 3600, 2);
  });

  it('UC-LFOTO-02 · avisa quando o fundo é estampado, quando a peça tem a cor dele e quando não tirou nada', () => {
    expect(fundoBranco(foto((x) => (Math.floor(x / 6) % 2 ? [150, 105, 70] : [90, 50, 20]), [30, 60, 150]), 60, 60, 35).aviso).toContain('não é liso');
    expect(fundoBranco(foto(() => [215, 213, 210], [240, 238, 236]), 60, 60, 20).aviso).toContain('quase a cor do fundo');
    expect(avisoDoFundo(1, 0.95, 100)).toContain('Sumiu quase tudo');
    expect(avisoDoFundo(1, 0.01, 100)).toContain('Aumente a força');
  });

  it('UC-LFOTO-03 · a luz automática estica a foto escura; foto de uma cor só não muda', () => {
    const escura = foto(() => [40, 40, 40], [120, 120, 120]);
    clarear(escura, 0, true);
    expect([cor(escura, 1, 1)[0], cor(escura, 30, 30)[0]]).toEqual([0, 255]);
    const lisa = foto(() => [100, 100, 100], [110, 110, 110]);
    clarear(lisa, 0, true);
    expect(cor(lisa, 1, 1)).toEqual([100, 100, 100]);
    clarear(lisa, 25, false);
    expect(cor(lisa, 1, 1)[0]).toBeGreaterThan(100);
  });
});
