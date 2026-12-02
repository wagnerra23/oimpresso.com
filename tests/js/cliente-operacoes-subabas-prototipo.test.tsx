// 2026-12-02 — aba Operações da gaveta do Cliente: sub-abas na HORIZONTAL, como o protótipo
// (prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdOperacoes). Até essa data eram um trilho vertical
// de 120px com ícones à esquerda (G-16). O que NÃO prova: px e cores (jsdom não resolve CSS).

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import OssTab from '@/Pages/Cliente/_drawer/OssTab';

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: [], success: true }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · Operações com sub-abas na horizontal', () => {
  it('UC-CIDX-35 · as 8 sub-abas ficam numa barra horizontal, sem ícone', () => {
    render(<OssTab contact={{ id: 1, name: 'Gráfica Teste' }} />);
    const barra = screen.getByRole('tablist', { name: 'Sub-abas operacionais' });
    expect(barra.getAttribute('aria-orientation')).toBeNull();
    const abas = screen.getAllByRole('tab');
    expect(abas.map((a) => a.textContent?.trim())).toEqual([
      'Extrato', 'Vendas', 'Pagamentos', 'Documentos', 'Pessoas', 'Assinaturas', 'Pontos', 'Auditoria',
    ]);
    expect(barra.querySelector('svg')).toBeNull();
  });

  it('UC-CIDX-35 · clicar numa sub-aba a marca como ativa e avisa o topo da gaveta', () => {
    const onSubTabChange = vi.fn();
    render(<OssTab contact={{ id: 2, name: 'Gráfica Teste' }} onSubTabChange={onSubTabChange} />);
    fireEvent.click(screen.getByRole('tab', { name: 'Pessoas' }));
    expect(screen.getByRole('tab', { name: 'Pessoas' }).getAttribute('aria-selected')).toBe('true');
    expect(onSubTabChange).toHaveBeenCalledWith('persons');
  });
});
