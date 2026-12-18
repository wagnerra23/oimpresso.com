// UC-JUNICA-74 — o gráfico dentro da resposta da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render } from '@testing-library/react';
import GraficoNaConversa from '@/Pages/Jana/_components/unica/GraficoNaConversa';
import { graficosDoEvento } from '@/Pages/Jana/_components/graficosDaResposta';

afterEach(cleanup);

const caixa = {
  titulo: 'Saldo previsto, dia a dia',
  serie: [
    { rotulo: '14/12', valor: 130 },
    { rotulo: '17/12', valor: 10 },
    { rotulo: '21/12', valor: 60 },
  ],
};

describe('UC-JUNICA-74 · gráfico na resposta', () => {
  it('UC-JUNICA-74 · lê o evento `grafico` e descarta o que não é série de números', () => {
    expect(graficosDoEvento([caixa])).toEqual([caixa]);
    expect(graficosDoEvento(undefined)).toEqual([]);
    expect(graficosDoEvento([{ titulo: 'Um ponto', serie: [{ rotulo: 'a', valor: 1 }] }])).toEqual([]);
    expect(graficosDoEvento([{ titulo: 'Texto', serie: [{ rotulo: 'a', valor: '1' }, { rotulo: 'b', valor: 2 }] }])).toEqual([]);
    expect(graficosDoEvento([{ serie: caixa.serie }])).toEqual([]);
  });

  it('UC-JUNICA-74 · desenha o gráfico com o título e um resumo para leitor de tela com o dia mais baixo', () => {
    render(<GraficoNaConversa graficos={[caixa]} />);
    const bloco = document.querySelector('[data-contract="unica-grafico-da-resposta"]') as HTMLElement;
    expect(bloco.querySelector('figcaption')?.textContent).toBe('Saldo previsto, dia a dia');
    const img = bloco.querySelector('[aria-label^="Saldo previsto"]');
    expect(img).toBeTruthy();
    const rotulo = img!.getAttribute('aria-label') ?? '';
    expect(rotulo).toContain('14/12');
    expect(rotulo).toContain('21/12');
    expect(rotulo).toMatch(/o menor é .*10,00 em 17\/12/);
    expect(bloco.querySelector('svg')).toBeTruthy();
  });
});
