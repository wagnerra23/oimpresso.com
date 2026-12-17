/** Selo do assunto nas mensagens de Tudo (UC-JUNICA-63). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';

const EM_TUDO = [
  { id: 1, role: 'user', content: 'Quem está devendo?', created_at: '2026-12-17T09:00:00Z', assunto: { conversa_id: 21, nome: 'Cobrança' } },
  { id: 2, role: 'assistant', content: 'Dois clientes estão devendo.', created_at: '2026-12-17T09:00:05Z', assunto: { conversa_id: 21, nome: 'Cobrança' } },
  { id: 3, role: 'user', content: 'Qual é a agenda de hoje?', created_at: '2026-12-17T09:10:00Z', assunto: null },
] as const;

const selos = () => Array.from(document.querySelectorAll('[data-contract="selo-do-assunto"]'));

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-63: selo do assunto nas mensagens de Tudo', () => {
  it('UC-JUNICA-63: a mensagem da pessoa que veio de um assunto leva o nome dele; a de Tudo não leva selo', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={EM_TUDO as never} compacto aoAbrirAssunto={vi.fn()} />);
    expect(selos().map((s) => s.textContent)).toEqual(['Cobrança']);
    // O selo fica dentro da mensagem que pertence ao assunto, não na de Tudo.
    expect(selos()[0]!.parentElement?.textContent).toContain('Quem está devendo?');
    expect(screen.getByText('Qual é a agenda de hoje?').parentElement?.textContent).not.toContain('Cobrança');
  });

  it('UC-JUNICA-63: tocar no selo abre o assunto pela conversa dele', () => {
    const abrir = vi.fn();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={EM_TUDO as never} compacto aoAbrirAssunto={abrir} />);
    fireEvent.click(screen.getByRole('button', { name: 'Abrir o assunto Cobrança' }));
    expect(abrir).toHaveBeenCalledWith(21);
  });

  it('UC-JUNICA-63: sem quem abra o assunto (dentro de um assunto, ou fora da tela única), nenhuma mensagem leva selo', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={EM_TUDO as never} compacto />);
    expect(selos()).toEqual([]);
    expect(screen.getByText('Quem está devendo?')).toBeTruthy();
  });
});
