/**
 * Paginação dos relatórios no desenho do `Pagination` do Design System (2026-12-03, Wagner: vale o DS).
 * Âncora: prototipo-ui/design-system/components/Pagination/Pagination.jsx — "Anterior"/"Próximo",
 * números com reticências, página atual marcada e o resumo "N–M de T".
 */
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { Paginacao } from '@/Pages/Relatorios/_shared/Paginacao';
import { paginasVisiveis } from '@/Pages/Relatorios/_shared/paginasVisiveis';

afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('Paginação dos relatórios · desenho do DS', () => {
  it('até 7 páginas mostra todas; acima disso usa reticências em volta da atual', () => {
    expect(paginasVisiveis(1, 5)).toEqual([1, 2, 3, 4, 5]);
    expect(paginasVisiveis(5, 20)).toEqual([1, '…', 4, 5, 6, '…', 20]);
    expect(paginasVisiveis(1, 20)).toEqual([1, 2, '…', 20]);
    expect(paginasVisiveis(20, 20)).toEqual([1, '…', 19, 20]);
  });

  it('mostra o resumo "N–M de T" a partir de por_pagina', () => {
    render(<Paginacao info={{ atual: 2, ultima: 5, total: 106, por_pagina: 25 }} irPara={vi.fn()} />);
    const nav = screen.getByRole('navigation', { name: 'Paginação' });
    expect(nav.textContent).toContain('26–50');
    expect(nav.textContent).toContain('de 106');
  });

  it('marca a página atual e navega pelos números, por Anterior e por Próximo', () => {
    const irPara = vi.fn();
    render(<Paginacao info={{ atual: 2, ultima: 3, total: 60, por_pagina: 25 }} irPara={irPara} />);
    expect(screen.getByRole('button', { name: '2' }).getAttribute('aria-current')).toBe('page');
    fireEvent.click(screen.getByRole('button', { name: '3' }));
    fireEvent.click(screen.getByRole('button', { name: 'Anterior' }));
    fireEvent.click(screen.getByRole('button', { name: 'Próximo' }));
    expect(irPara.mock.calls).toEqual([[3], [1], [3]]);
  });

  it('a página atual não carrega fundo nem borda transparentes que apaguem o destaque', () => {
    render(<Paginacao info={{ atual: 2, ultima: 3, total: 60, por_pagina: 25 }} irPara={vi.fn()} />);
    const atual = screen.getByRole('button', { name: '2' }).className.split(/\s+/);
    expect(atual).toContain('bg-[var(--accent)]');
    expect(atual).not.toContain('bg-transparent');
    expect(atual).not.toContain('border-[var(--border)]');
  });

  it('desabilita Anterior na primeira página e Próximo na última', () => {
    const { rerender } = render(<Paginacao info={{ atual: 1, ultima: 3, total: 60, por_pagina: 25 }} irPara={vi.fn()} />);
    expect((screen.getByRole('button', { name: 'Anterior' }) as HTMLButtonElement).disabled).toBe(true);
    rerender(<Paginacao info={{ atual: 3, ultima: 3, total: 60, por_pagina: 25 }} irPara={vi.fn()} />);
    expect((screen.getByRole('button', { name: 'Próximo' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('sem por_pagina cai no resumo antigo, e com uma página só mostra apenas a contagem', () => {
    const { rerender } = render(<Paginacao info={{ atual: 1, ultima: 2, total: 30 }} irPara={vi.fn()} />);
    expect(screen.getByRole('navigation', { name: 'Paginação' }).textContent).toContain('Página 1 de 2');
    rerender(<Paginacao info={{ atual: 1, ultima: 1, total: 7 }} irPara={vi.fn()} />);
    expect(screen.queryByRole('navigation')).toBeNull();
    expect(screen.getByText('7 registros')).toBeTruthy();
  });
});
