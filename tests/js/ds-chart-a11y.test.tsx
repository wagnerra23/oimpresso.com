// <Chart> do DS — extensões opt-in de 2026-12-10 (teclado, grade/eixo, cor por ponto, legenda,
// linha de referência, resumo) + a prova de que os consumidores atuais NÃO mudam.
//
// POR QUE ESTE ARQUIVO EXISTE: o Financeiro (Fluxo/DRE/Relatórios) desenha barras à mão porque o
// `Chart` só tinha hover de mouse. As extensões são todas por prop; o risco é o caminho padrão
// mudar sem ninguém ver (Home/Index, RecurringBilling, prontuários usam o Chart sem as props novas).
//
// A PROVA DE "NADA MUDA": `tests/js/fixtures/ChartOrigemMain.tsx` é a cópia byte a byte do
// `resources/js/Components/shared/Chart.tsx` de `origin/main` em d47fc4c581 (blob
// f95563dce3661aeb73a6ab646e8a0d3de9c70aec — confira com `git hash-object`). O teste renderiza os
// dois com as MESMAS props, sem as novas, e compara o markup inteiro (svg + camada de hover +
// tooltip), antes e depois de passar o mouse. O id do gradiente é aleatório nos dois e é
// normalizado. O literal sai do componente antigo em tempo de teste, não de uma transcrição à
// mão (o worktree que escreveu isto não tinha node_modules para gerar e colar um literal).
//
// O que ele NÃO cobre: foco visual e contraste (jsdom não calcula layout) — isso é o axe em
// browser real quando a tela do Financeiro adotar o gráfico.

import * as React from 'react';
import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup, fireEvent, act } from '@testing-library/react';
import axe from 'axe-core';
import { Chart, type ChartDatum, type ChartProps } from '@/Components/shared/Chart';
import { Chart as ChartOrigemMain } from './fixtures/ChartOrigemMain';

afterEach(cleanup);

const IMPACTFUL = new Set(['serious', 'critical']);

async function violacoesGraves(container: HTMLElement) {
  const { violations } = await axe.run(container, { resultTypes: ['violations'] });
  return violations
    .filter((v) => IMPACTFUL.has(v.impact ?? ''))
    .map((v) => `${v.impact}: ${v.id} — ${v.help}`);
}

/** Gradiente tem id aleatório (`cg` + 6 chars) nos dois componentes. */
const normaliza = (html: string) => html.replace(/cg[0-9a-z]{1,8}/g, 'cgID');

// Formato neutro (unidades), não moeda: valor monetário não vai para o git (regra Tier 0, brl-scan).
const fmtUn = (v: number) => `${v} un`;

// ───────────────────────────── 1. props ausentes = markup de antes ─────────────────────────────

const DATASETS: Array<[string, ChartDatum[]]> = [
  ['números', [3, 8, 5, 13, 21, 2]],
  ['objetos com rótulo', [
    { label: 'Jan', value: 1200 },
    { label: 'Fev', value: 900 },
    { label: 'Mar', value: 1750 },
    { label: 'Abr', value: 0 },
  ]],
  ['negativos', [-4, 10, -2, 7]],
  ['um ponto', [42]],
  ['vazio', []],
];

const VARIANTES: Array<Partial<ChartProps>> = [
  {},
  { type: 'line' },
  { type: 'bar' },
  { type: 'bar', highlightLast: true },
  { type: 'area', height: 220, color: 'var(--pos)', strokeWidth: 3, formatValue: fmtUn },
];

describe('Chart — sem as props novas o markup é o de origin/main', () => {
  for (const [nome, data] of DATASETS) {
    for (const v of VARIANTES) {
      it(`${nome} · ${JSON.stringify({ ...v, formatValue: v.formatValue ? 'fn' : undefined })}`, () => {
        const novo = render(<Chart data={data} {...v} />);
        const velho = render(<ChartOrigemMain data={data} {...v} />);
        // anti-vácuo: os dois renderizaram alguma coisa
        expect(novo.container.innerHTML.length).toBeGreaterThan(0);
        expect(normaliza(novo.container.innerHTML)).toBe(normaliza(velho.container.innerHTML));

        // hover: mesma camada, mesmo tooltip, mesmo destaque
        const colsNovo = novo.container.querySelectorAll('[role="presentation"] > [role="presentation"]');
        const colsVelho = velho.container.querySelectorAll('[role="presentation"] > [role="presentation"]');
        expect(colsNovo.length).toBe(colsVelho.length);
        if (colsNovo.length > 0) {
          const alvo = Math.floor(colsNovo.length / 2);
          fireEvent.mouseEnter(colsNovo[alvo]!);
          fireEvent.mouseEnter(colsVelho[alvo]!);
          expect(normaliza(novo.container.innerHTML)).toBe(normaliza(velho.container.innerHTML));
        }
        novo.unmount();
        velho.unmount();
      });
    }
  }

  it('o caminho padrão não é focável nem anuncia nada', () => {
    const { container } = render(<Chart type="bar" data={[1, 2, 3]} />);
    expect(container.querySelector('[tabindex]')).toBeNull();
    expect(container.querySelector('[aria-live]')).toBeNull();
    expect(container.querySelector('svg')?.getAttribute('role')).toBe('img');
    expect(container.querySelector('svg')?.getAttribute('aria-label')).toBe('Gráfico de barras com 3 pontos');
  });
});

// ───────────────────────────────────────── 2. teclado ─────────────────────────────────────────

const MESES: ChartDatum[] = [
  { label: 'Jan', value: 10 },
  { label: 'Fev', value: 25 },
  { label: 'Mar', value: 5 },
  { label: 'Abr', value: 40 },
];

function montarTeclado(extra: Partial<ChartProps> = {}) {
  const r = render(
    <Chart type="bar" data={MESES} keyboard ariaLabel="Saldo por mês" formatValue={fmtUn} {...extra} />,
  );
  const grupo = r.container.querySelector<HTMLElement>('[role="group"]');
  const vivo = r.container.querySelector<HTMLElement>('[aria-live="polite"]');
  // anti-vácuo
  expect(grupo).not.toBeNull();
  expect(vivo).not.toBeNull();
  return { ...r, grupo: grupo!, vivo: vivo! };
}

const tecla = (el: HTMLElement, key: string) => fireEvent.keyDown(el, { key });

describe('Chart — navegação por teclado (keyboard)', () => {
  it('grupo focável com nome, roledescription e dica descrita', () => {
    const { grupo, container } = montarTeclado();
    expect(grupo.getAttribute('tabindex')).toBe('0');
    expect(grupo.getAttribute('aria-label')).toBe('Saldo por mês');
    expect(grupo.getAttribute('aria-roledescription')).toBe('gráfico');
    const ids = (grupo.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean);
    expect(ids.length).toBeGreaterThan(0);
    for (const id of ids) expect(container.ownerDocument.getElementById(id)?.textContent).toBeTruthy();
    // o <svg> mantém o próprio aria-label
    expect(container.querySelector('svg')?.getAttribute('aria-label')).toBe('Gráfico de barras com 4 pontos');
  });

  it('foco destaca o 1º ponto e anuncia; ←/→/Home/End mudam destaque e texto', () => {
    const { grupo, vivo, container } = montarTeclado();
    expect(vivo.textContent).toBe('');

    act(() => grupo.focus());
    expect(vivo.textContent).toBe('Jan: 10 un (1 de 4)');
    // tooltip visual igual ao do hover
    expect(container.textContent).toContain('Jan · 10 un');

    tecla(grupo, 'ArrowRight');
    expect(vivo.textContent).toBe('Fev: 25 un (2 de 4)');
    expect(container.textContent).toContain('Fev · 25 un');

    tecla(grupo, 'End');
    expect(vivo.textContent).toBe('Abr: 40 un (4 de 4)');
    tecla(grupo, 'ArrowRight'); // não passa do último
    expect(vivo.textContent).toBe('Abr: 40 un (4 de 4)');

    tecla(grupo, 'ArrowLeft');
    expect(vivo.textContent).toBe('Mar: 5 un (3 de 4)');

    tecla(grupo, 'Home');
    expect(vivo.textContent).toBe('Jan: 10 un (1 de 4)');
    tecla(grupo, 'ArrowLeft'); // não passa do primeiro
    expect(vivo.textContent).toBe('Jan: 10 un (1 de 4)');
  });

  it('as setas impedem o scroll da página; outras teclas passam', () => {
    const { grupo } = montarTeclado();
    act(() => grupo.focus());
    expect(fireEvent.keyDown(grupo, { key: 'ArrowRight' })).toBe(false); // preventDefault
    expect(fireEvent.keyDown(grupo, { key: 'Tab' })).toBe(true);
  });

  it('o ponto em foco é o destacado na barra (os outros recuam)', () => {
    const { grupo, container } = montarTeclado();
    act(() => grupo.focus());
    tecla(grupo, 'ArrowRight');
    const fills = Array.from(container.querySelectorAll('svg rect')).map((r) => r.getAttribute('fill'));
    expect(fills[1]).toBe('var(--accent)');
    expect(fills[0]).toContain('color-mix');
    expect(fills[2]).toContain('color-mix');
  });

  it('describePoint troca o texto anunciado', () => {
    const { grupo, vivo } = montarTeclado({
      describePoint: (_i, v, l) => `${l}, saldo ${v}${v < 10 ? ', abaixo da margem' : ''}`,
    });
    act(() => grupo.focus());
    tecla(grupo, 'ArrowRight');
    tecla(grupo, 'ArrowRight');
    expect(vivo.textContent).toBe('Mar, saldo 5, abaixo da margem');
  });

  it('sair do foco apaga destaque e anúncio', () => {
    const { grupo, vivo } = montarTeclado();
    act(() => grupo.focus());
    expect(vivo.textContent).not.toBe('');
    act(() => grupo.blur());
    expect(vivo.textContent).toBe('');
  });

  it('highlightLast: o foco começa no último ponto', () => {
    const { grupo, vivo } = montarTeclado({ highlightLast: true });
    act(() => grupo.focus());
    expect(vivo.textContent).toBe('Abr: 40 un (4 de 4)');
  });

  it('linha: as setas movem o marcador (circle) junto', () => {
    const { container } = render(<Chart type="line" data={MESES} keyboard />);
    const grupo = container.querySelector<HTMLElement>('[role="group"]')!;
    act(() => grupo.focus());
    const cx0 = container.querySelector('svg circle')?.getAttribute('cx');
    tecla(grupo, 'ArrowRight');
    const cx1 = container.querySelector('svg circle')?.getAttribute('cx');
    expect(cx0).toBeTruthy();
    expect(cx1).toBeTruthy();
    expect(cx1).not.toBe(cx0);
  });
});

// ─────────────────────────────────────── 3. grade e eixo ───────────────────────────────────────

describe('Chart — grade e eixo de valor', () => {
  const DADOS = [0, 10, 20, 40];

  it('grid={4}: uma linha por marca redonda (0·10·20·30·40), com token de borda', () => {
    const { container } = render(<Chart type="bar" data={DADOS} grid={4} />);
    const linhas = container.querySelectorAll('[data-chart-grid] line');
    expect(linhas.length).toBe(5);
    for (const l of Array.from(linhas)) expect(l.getAttribute('stroke')).toBe('var(--border)');
    // a marca 40 (= máximo) cai no topo útil do viewBox (y = 6); a 0 no rodapé (y = 94)
    const ys = Array.from(linhas).map((l) => Number(l.getAttribute('y1')));
    expect(Math.min(...ys)).toBeCloseTo(6, 5);
    expect(Math.max(...ys)).toBeCloseTo(94, 5);
  });

  it('axis: rótulos pelo formatValue, ocultos do leitor de tela, na cor de texto', () => {
    const { container } = render(<Chart type="bar" data={DADOS} axis formatValue={fmtUn} />);
    const eixo = container.querySelector('[data-chart-axis]');
    expect(eixo?.getAttribute('aria-hidden')).toBe('true');
    const rotulos = Array.from(eixo!.querySelectorAll('span')).map((s) => s.textContent);
    expect(rotulos).toEqual(['0 un', '10 un', '20 un', '30 un', '40 un']);
    for (const s of Array.from(eixo!.querySelectorAll<HTMLElement>('span'))) {
      expect(s.style.color).toBe('var(--text-dim)');
    }
    // axis sozinho já liga a grade (mesmas marcas)
    expect(container.querySelectorAll('[data-chart-grid] line').length).toBe(5);
  });

  it('referenceLines: linha tracejada em token, e o domínio cresce para caber nela', () => {
    const { container } = render(
      <Chart type="bar" data={DADOS} referenceLines={[{ value: 100, label: '100 un mínimo' }]} />,
    );
    const ref = container.querySelector('[data-chart-ref]');
    expect(ref?.getAttribute('stroke')).toBe('var(--warn)');
    expect(ref?.getAttribute('stroke-dasharray')).toBe('4 3');
    // 100 virou o máximo do domínio → topo útil
    expect(Number(ref?.getAttribute('y1'))).toBeCloseTo(6, 5);
    expect(container.textContent).toContain('100 un mínimo');
  });
});

// ─────────────────────────────────── 4. cor por ponto + legenda ───────────────────────────────────

describe('Chart — cor por ponto e legenda', () => {
  // As 4 condições do Fluxo: passado · hoje · futuro · abaixo da margem
  const DIAS = [
    { label: '08/12', value: 500, passado: true },
    { label: '09/12', value: 300, passado: true },
    { label: '10/12', value: 250, hoje: true },
    { label: '11/12', value: 80 },
    { label: '12/12', value: 400 },
  ];
  const MARGEM = 100;
  const corDia = (i: number) => {
    const d = DIAS[i]!;
    if (d.value < MARGEM) return 'var(--warn)';
    if (d.passado) return 'var(--border)';
    if (d.hoje) return 'var(--accent)';
    return 'var(--text-mute)';
  };

  it('colorAt pinta cada barra com a cor da condição, sem esmaecer', () => {
    const { container } = render(
      <Chart type="bar" data={DIAS.map(({ label, value }) => ({ label, value }))} colorAt={corDia} />,
    );
    const fills = Array.from(container.querySelectorAll('svg rect')).map((r) => r.getAttribute('fill'));
    expect(fills).toEqual(['var(--border)', 'var(--border)', 'var(--accent)', 'var(--warn)', 'var(--text-mute)']);
    expect(container.querySelectorAll('svg rect[opacity]').length).toBe(0);
  });

  it('data[i].color tem precedência sobre colorAt', () => {
    const { container } = render(
      <Chart type="bar" data={[{ value: 1, color: 'var(--pos)' }, { value: 2 }]} colorAt={() => 'var(--neg)'} />,
    );
    const fills = Array.from(container.querySelectorAll('svg rect')).map((r) => r.getAttribute('fill'));
    expect(fills).toEqual(['var(--pos)', 'var(--neg)']);
  });

  it('com um ponto ativo, os outros recuam e o ativo ganha contorno', () => {
    const { container } = render(<Chart type="bar" data={DIAS} colorAt={corDia} keyboard />);
    const grupo = container.querySelector<HTMLElement>('[role="group"]')!;
    act(() => grupo.focus());
    tecla(grupo, 'ArrowRight'); // índice 1
    const rects = Array.from(container.querySelectorAll('svg rect'));
    expect(rects[1]!.getAttribute('stroke')).toBe('var(--text)');
    expect(rects[1]!.getAttribute('opacity')).toBeNull();
    expect(rects[0]!.getAttribute('opacity')).toBe('0.55');
  });

  it('legenda: um item de texto por condição, amostra com a mesma cor', () => {
    const legend = [
      { label: 'dias anteriores', color: 'var(--border)' },
      { label: 'hoje', color: 'var(--accent)' },
      { label: 'próximos dias', color: 'var(--text-mute)' },
      { label: 'abaixo da margem', color: 'var(--warn)' },
    ];
    const { container } = render(<Chart type="bar" data={DIAS} colorAt={corDia} legend={legend} />);
    const lista = container.querySelector('ul[aria-label="Legenda"]');
    expect(Array.from(lista!.querySelectorAll('li')).map((li) => li.textContent)).toEqual(legend.map((l) => l.label));
    const amostras = Array.from(lista!.querySelectorAll<HTMLElement>('[data-chart-swatch]'));
    expect(amostras.map((a) => a.style.background)).toEqual(legend.map((l) => l.color));
  });

  it('sem cor crua: todo fill/stroke do svg é var(--token), url(#gradiente) ou color-mix de token', () => {
    const { container } = render(
      <Chart
        type="bar"
        data={DIAS}
        colorAt={corDia}
        grid
        axis
        referenceLines={[{ value: MARGEM }]}
        keyboard
        legend={[{ label: 'hoje', color: 'var(--accent)' }]}
        summary="resumo"
      />,
    );
    const grupo = container.querySelector<HTMLElement>('[role="group"]')!;
    act(() => grupo.focus());
    const cores: string[] = [];
    container.querySelectorAll('svg *').forEach((el) => {
      for (const a of ['fill', 'stroke', 'stop-color']) {
        const v = el.getAttribute(a);
        if (v && v !== 'none') cores.push(v);
      }
    });
    expect(cores.length).toBeGreaterThan(0);
    for (const c of cores) expect(c).toMatch(/^(var\(--[a-z0-9-]+\)|url\(#|color-mix\(in oklch, var\(--)/);
  });
});

// ───────────────────────────────────────── 5. resumo ─────────────────────────────────────────

describe('Chart — resumo para leitor de tela', () => {
  it('sem teclado: o <svg> é descrito pelo resumo, e o aria-label se mantém', () => {
    const { container } = render(<Chart type="bar" data={[1, 2]} summary="Saldo sobe de 1 para 2." />);
    const svg = container.querySelector('svg')!;
    expect(svg.getAttribute('aria-label')).toBe('Gráfico de barras com 2 pontos');
    const id = svg.getAttribute('aria-describedby');
    expect(id).toBeTruthy();
    expect(container.ownerDocument.getElementById(id!)?.textContent).toBe('Saldo sobe de 1 para 2.');
  });

  it('com teclado: o grupo é descrito pelo resumo + a dica', () => {
    const { container } = render(<Chart type="bar" data={[1, 2]} summary="Resumo X." keyboard />);
    const grupo = container.querySelector('[role="group"]')!;
    const textos = (grupo.getAttribute('aria-describedby') ?? '')
      .split(' ')
      .map((id) => container.ownerDocument.getElementById(id)?.textContent);
    expect(textos[0]).toBe('Resumo X.');
    expect(textos[1]).toMatch(/setas/);
  });
});

// ─────────────────────────────────────────── 6. axe ───────────────────────────────────────────

describe('Chart — axe (serious/critical)', () => {
  it('padrão: zero violações graves', async () => {
    const { container } = render(<Chart data={[1, 3, 2]} />);
    expect(await violacoesGraves(container)).toEqual([]);
  });

  it('todas as extensões ligadas, antes e depois do foco: zero violações graves', async () => {
    const { container } = render(
      <Chart
        type="bar"
        data={MESES}
        keyboard
        ariaLabel="Saldo por mês"
        grid
        axis
        referenceLines={[{ value: 15, label: 'mínimo' }]}
        colorAt={(_i, v) => (v < 15 ? 'var(--warn)' : undefined)}
        legend={[{ label: 'abaixo do mínimo', color: 'var(--warn)' }]}
        summary="Saldo por mês, de Jan a Abr. Março fica abaixo do mínimo."
        formatValue={fmtUn}
      />,
    );
    expect(await violacoesGraves(container)).toEqual([]);
    const grupo = container.querySelector<HTMLElement>('[role="group"]')!;
    act(() => grupo.focus());
    tecla(grupo, 'ArrowRight');
    expect(await violacoesGraves(container)).toEqual([]);
  });
});
