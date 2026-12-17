/** Selo do assunto nas mensagens de Tudo (UC-JUNICA-63). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';

const cobranca = { id: 3, nome: 'Cobrança', conversa_id: 21 };
const mensagens = [
  { id: 1, role: 'user' as const, content: 'Bom dia, Jana', created_at: '2026-12-17T09:00:00Z' },
  { id: 2, role: 'user' as const, content: 'Quem está devendo?', created_at: '2026-12-17T09:05:00Z', assunto: cobranca },
  { id: 3, role: 'assistant' as const, content: 'Três clientes estão com título vencido.', created_at: '2026-12-17T09:05:10Z', assunto: cobranca },
];

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-63: selo do assunto nas mensagens de Tudo', () => {
  it('UC-JUNICA-63: a mensagem da pessoa que veio de um assunto leva o selo com o nome dele', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={mensagens} compacto aoAbrirAssunto={() => undefined} />);
    const selos = screen.getAllByRole('button', { name: 'Abrir o assunto Cobrança' });
    expect(selos).toHaveLength(1);
    expect(selos[0]!.textContent).toBe('Cobrança');
    // O selo fica na mesma bolha da mensagem dele.
    expect(selos[0]!.parentElement?.textContent).toContain('Quem está devendo?');
  });

  it('UC-JUNICA-63: tocar no selo abre o assunto', () => {
    const abrir = vi.fn();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={mensagens} compacto aoAbrirAssunto={abrir} />);
    fireEvent.click(screen.getByRole('button', { name: 'Abrir o assunto Cobrança' }));
    expect(abrir).toHaveBeenCalledWith(cobranca);
  });

  it('UC-JUNICA-63: mensagem sem assunto não leva selo', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[mensagens[0]!]} compacto aoAbrirAssunto={() => undefined} />);
    expect(screen.getByText('Bom dia, Jana')).toBeTruthy();
    expect(document.querySelector('[data-contract="unica-selo-assunto"]')).toBeNull();
    expect(screen.queryByRole('button', { name: /Abrir o assunto/ })).toBeNull();
  });
});
