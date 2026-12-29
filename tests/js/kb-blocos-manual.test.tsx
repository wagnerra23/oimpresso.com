// @covers-us US-KB-015
// UC-KBV2-17 — o leitor desenha os blocos que os manuais usam: tabela, código e parágrafo com quebra de linha.
import { describe, it, expect } from 'vitest';
import * as React from 'react';
import { render, screen } from '@testing-library/react';
import BlockRenderer from '../../resources/js/Pages/kb/_components/BlockRenderer';

describe('UC-KBV2-17 — manual na /kb', () => {
  it('tabela tem cabeçalho e linhas', () => {
    render(<BlockRenderer blocks={[{ kind: 'table', rows: [['Função', 'OImpresso'], ['API', '√']] }]} />);
    expect(screen.getByRole('columnheader', { name: 'OImpresso' })).toBeTruthy();
    expect(screen.getByRole('cell', { name: '√' })).toBeTruthy();
  });

  it('código aparece como texto, com o recuo, e não vira marcação', () => {
    const { container } = render(<BlockRenderer blocks={[{ kind: 'code', t: '  <Tag>\n    x' }]} />);
    expect(container.querySelector('pre')?.textContent).toBe('  <Tag>\n    x');
    expect(container.querySelector('tag')).toBeNull();
  });

  it('parágrafo mantém a quebra de linha', () => {
    const { container } = render(<BlockRenderer blocks={[{ kind: 'para', t: 'um\ndois' }]} />);
    expect(container.querySelector('p')?.className).toContain('whitespace-pre-line');
  });
});
